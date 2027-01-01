<?php

namespace App\Services;

use App\Helpers\FirestoreHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * F78 (client point 79): Kratos Pay (kratospay.com/en/developers/docs), shared by every checkout of the website, like the
 * #92 gateways. Cameroon, XAF.
 *
 *  - settings/kratos_settings: apiKey (sk_test_ = test server, sk_live_ = production), applicationId, webhookSecret,
 *    providers (mastercard = bank card Mastercard / Visa, orange_money_cm, mtn_momo_cm), regionIds, isEnabled.
 *  - start() keeps the payment in the session and sends the customer to our page /kratos/pay, where they choose a card or
 *    Mobile Money (with their number); pay() creates the transaction (POST {base}/transactions, type collection, Bearer
 *    key + X-Application-ID, idempotency_key = our reference). A card goes to Kratos Pay's checkout_url; Mobile Money
 *    waits for the customer to confirm on their phone.
 *  - Our return page asks Kratos Pay for the transaction (GET /transactions/{uuid}) and accepts it only when "success"
 *    for the same uuid, amount and currency (never from the redirect alone).
 *  - The webhook is signed: X-Signature = hex HMAC-SHA256(webhook secret, X-Timestamp + "." + raw body), within 5
 *    minutes; kept in kratos_transactions/{reference}.
 */
class KratosPay
{
    const LIVE = 'https://api.kratospay.com/api/v1';
    const TEST = 'https://dev-aggregator-api.kratospay.com/api/v1';
    const CURRENCY = 'XAF';
    const SESSION = 'kratos_payment';
    const PROVIDERS = ['mastercard', 'orange_money_cm', 'mtn_momo_cm'];
    const MOBILE = ['orange_money_cm', 'mtn_momo_cm'];
    const PHONE = '/^6[0-9]{8}$/';   // a Cameroon mobile number, without +237
    const WEBHOOK_TOLERANCE = 300;

    public static function settings()
    {
        try {
            return FirestoreHelper::getDocument('settings/kratos_settings');
        } catch (\Throwable $e) {
            Log::warning('Kratos Pay settings could not be read: ' . $e->getMessage());
            return null;
        }
    }

    public static function enabled(array $s = null)
    {
        return $s && (($s['isEnabled'] ?? null) === true || ($s['enable'] ?? null) === true)
            && trim((string)($s['apiKey'] ?? '')) !== '' && trim((string)($s['applicationId'] ?? '')) !== '';
    }

    /** sk_test_ keys go to the test server, sk_live_ keys to production (Kratos refuses a key of the other environment). */
    public static function baseUrl(array $s)
    {
        return strpos(trim((string)($s['apiKey'] ?? '')), 'sk_test_') === 0 ? self::TEST : self::LIVE;
    }

    /** The methods offered, in the admin's order: the saved list limited to the known ones (all when none saved). */
    public static function providers(array $s = null)
    {
        $saved = array_values(array_intersect(self::PROVIDERS, (array)($s['providers'] ?? [])));
        return $saved ?: self::PROVIDERS;
    }

    protected static function call(array $s, $method, $path, array $body = null)
    {
        $req = Http::acceptJson()->timeout(30)->withHeaders([
            'Authorization' => 'Bearer ' . trim((string)$s['apiKey']),
            'X-Application-ID' => trim((string)$s['applicationId']),
        ]);
        $r = $method === 'POST' ? $req->post(self::baseUrl($s) . $path, $body ?? []) : $req->get(self::baseUrl($s) . $path);
        $json = $r->json();
        if (!$r->successful() || !is_array($json) || ($json['success'] ?? null) !== true || !is_array($json['data'] ?? null)) {
            // Never log the key: the error code, message and request id only.
            Log::warning('Kratos Pay API refused', ['http' => $r->status(), 'code' => is_array($json) ? ($json['error']['code'] ?? null) : null,
                'message' => is_array($json) ? ($json['error']['message'] ?? null) : null, 'request' => is_array($json) ? ($json['meta']['request_id'] ?? null) : null, 'path' => $path]);
            return null;
        }
        return $json['data'];
    }

    /**
     * Starts a payment for the current checkout and returns our page where the customer chooses a card or Mobile Money.
     * Same arguments as MyCoolPay::start().
     */
    public static function start($flow, $amount, $currency, $reason, array $customer, $successUrl, $failUrl)
    {
        $s = self::settings();
        if (!self::enabled($s)) {
            throw new \RuntimeException(trans('lang.kratos_unavailable'));
        }
        if (strtoupper((string)$currency) !== self::CURRENCY) {
            throw new \RuntimeException(trans('lang.mycoolpay_wrong_currency', ['currency' => strtoupper((string)$currency)]));
        }
        $amount = (int)round((float)$amount);   // XAF has no decimals
        if ($amount <= 0) {
            throw new \RuntimeException(trans('lang.mycoolpay_wrong_amount'));
        }
        $reference = 'SPDK-' . strtoupper(bin2hex(random_bytes(8)));
        Session::put(self::SESSION, [
            'flow' => $flow, 'reference' => $reference, 'amount' => $amount, 'currency' => self::CURRENCY, 'reason' => mb_substr((string)$reason, 0, 80),
            'email' => (string)($customer['email'] ?? ''), 'successUrl' => $successUrl, 'failUrl' => $failUrl, 'uuid' => null, 'provider' => null,
            'confirmToken' => bin2hex(random_bytes(16)), 'confirmed' => false, 'startedAt' => time(),
        ]);
        Session::save();
        return route('kratos.pay');
    }

    /**
     * Creates the transaction for the pending payment with the customer's choice. Returns ['uuid', 'checkoutUrl' (card) |
     * null (Mobile Money: confirm on the phone)], or throws a RuntimeException with the message to show.
     */
    public static function pay($provider, $phone = '')
    {
        $p = Session::get(self::SESSION);
        $s = self::settings();
        if (!$p || !self::enabled($s)) {
            throw new \RuntimeException(trans('lang.kratos_unavailable'));
        }
        if (!in_array($provider, self::providers($s), true)) {
            throw new \RuntimeException(trans('lang.kratos_choose_method'));
        }
        $mobile = in_array($provider, self::MOBILE, true);
        $phone = preg_replace('/\D/', '', (string)$phone);
        if (strlen($phone) === 12 && strpos($phone, '237') === 0) {
            $phone = substr($phone, 3);   // +237 6XXXXXXXX
        }
        if ($mobile && !preg_match(self::PHONE, $phone)) {
            throw new \RuntimeException(trans('lang.kratos_phone_invalid'));
        }
        $body = [
            'type' => 'collection',
            'provider' => $provider,
            'amount' => (int)$p['amount'],
            'currency' => self::CURRENCY,
            // a new key per attempt (a refused Mobile Money request can be tried again with another number)
            'idempotency_key' => $p['reference'] . '-' . ((int)($p['attempts'] ?? 0) + 1),
            'metadata' => ['description' => (string)$p['reason'], 'flow' => (string)$p['flow'], 'reference' => (string)$p['reference'], 'source' => 'website'],
        ];
        if ($mobile) {
            $body['phone_number'] = $phone;
        } else {
            $body['return_url'] = route('kratos.return');
        }
        $data = self::call($s, 'POST', '/transactions', $body);
        $checkout = (string)($data['checkout_url'] ?? '');
        if (!$data || empty($data['uuid']) || (!$mobile && !preg_match('#^https://#', $checkout))) {
            throw new \RuntimeException(trans('lang.kratos_start_failed'));
        }
        $p['uuid'] = (string)$data['uuid'];
        $p['provider'] = $provider;
        $p['attempts'] = (int)($p['attempts'] ?? 0) + 1;
        $p['checks'] = 0;
        Session::put(self::SESSION, $p);
        Session::save();
        self::record($p['reference'], ['flow' => $p['flow'], 'amount' => (int)$p['amount'], 'currency' => self::CURRENCY, 'status' => 'pending',
            'uuid' => $p['uuid'], 'provider' => $provider, 'kratosReference' => (string)($data['reference'] ?? ''), 'userEmail' => (string)$p['email'],
            'source' => 'website', 'sandbox' => self::baseUrl($s) === self::TEST]);
        return ['uuid' => $p['uuid'], 'checkoutUrl' => $mobile ? null : $checkout];
    }

    /** The transaction as Kratos Pay knows it, or null. */
    public static function retrieve($uuid)
    {
        $s = self::settings();
        if (!$s || trim((string)($s['apiKey'] ?? '')) === '' || !preg_match('/^[A-Za-z0-9-]{8,64}$/', (string)$uuid)) {
            return null;
        }
        return self::call($s, 'GET', '/transactions/' . rawurlencode($uuid));
    }

    /** Kratos Pay's transaction proves the pending payment: a success collection, same uuid, amount and currency. */
    public static function proves(array $tx = null, array $pending = null)
    {
        if (!$tx || !$pending || empty($pending['uuid'])) {
            return false;
        }
        return strtolower((string)($tx['status'] ?? '')) === 'success'
            && (string)($tx['uuid'] ?? '') === (string)$pending['uuid']
            && (!isset($tx['type']) || $tx['type'] === 'collection')
            && strtoupper((string)($tx['currency'] ?? '')) === self::CURRENCY
            && abs((float)($tx['amount'] ?? -1) - (float)$pending['amount']) < 0.01;
    }

    /** X-Signature = hex HMAC-SHA256(secret, X-Timestamp + "." + raw body); the timestamp within 5 minutes. */
    public static function verifyWebhook($rawBody, $signature, $timestamp, $secret, $now = null)
    {
        $secret = trim((string)$secret);
        if (!is_string($signature) || $signature === '' || $secret === '' || !ctype_digit((string)$timestamp)
            || abs(($now ?? time()) - (int)$timestamp) > self::WEBHOOK_TOLERANCE) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $timestamp . '.' . (string)$rawBody, $secret), strtolower(trim($signature)));
    }

    /** Once, for $flow's success page: the confirmed payment, or false. */
    public static function confirmed($token, $flow)
    {
        $p = Session::get(self::SESSION);
        if (!$p || empty($p['confirmed']) || ($p['flow'] ?? '') !== $flow || !is_string($token) || !hash_equals((string)$p['confirmToken'], $token)) {
            return false;
        }
        Session::forget(self::SESSION);
        Session::save();
        return $p;
    }

    /* --------------------------------------- server-side Firestore (a trace) */

    protected static function accessToken()
    {
        return Cache::remember('kratos_sa_token', 3000, function () {
            $client = new \Google_Client();
            $client->setAuthConfig(storage_path('app/firebase/credentials.json'));
            $client->addScope('https://www.googleapis.com/auth/datastore');
            $client->refreshTokenWithAssertion();
            $t = $client->getAccessToken()['access_token'] ?? '';
            if ($t === '') {
                throw new \RuntimeException('no service account token');
            }
            return $t;
        });
    }

    public static function record($reference, array $fields)
    {
        if (!preg_match('/^[A-Za-z0-9_-]{6,100}$/', (string)$reference)) {
            return;
        }
        try {
            $projectId = json_decode(file_get_contents(storage_path('app/firebase/credentials.json')), true)['project_id'] ?? '';
            $enc = [];
            foreach ($fields as $k => $v) {
                $enc[$k] = is_bool($v) ? ['booleanValue' => $v] : (is_int($v) ? ['integerValue' => (string)$v]
                    : (is_float($v) ? ['doubleValue' => $v] : ($v === null ? ['nullValue' => null] : ['stringValue' => (string)$v])));
            }
            $enc['updatedAt'] = ['timestampValue' => gmdate('Y-m-d\TH:i:s\Z')];
            $mask = implode('&', array_map(function ($k) { return 'updateMask.fieldPaths=' . rawurlencode($k); }, array_keys($enc)));
            Http::withToken(self::accessToken())->timeout(10)->patch('https://firestore.googleapis.com/v1/projects/' . $projectId
                . '/databases/(default)/documents/kratos_transactions/' . $reference . '?' . $mask, ['fields' => $enc]);
        } catch (\Throwable $e) {
            Log::warning('Kratos Pay transaction not recorded: ' . $e->getMessage());
        }
    }
}
