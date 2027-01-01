<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Spideli Real Estate, the paid estimate, WEBSITE step (client 8 Dec: "a charge is required"; user 9 Dec: wallet + the
 * region's #92 gateways, the money HELD until the agency answers, refunds to the Spideli wallet; admin REAL-ESTATE-SPEC D7).
 * A signed-in client chooses an agency of the Real Estate section (approved, with an estimate price), describes the
 * property and pays the agency's price:
 *
 *  1. estimateOffer($agencyId): the agency, its price in its region's currency, the commission (the agency's own rate,
 *     else the section's when on, else none: the admin's RealEstate::commissionRate), the agency's share, the days to answer;
 *  2. estimateCheckout(): re_estimate_checkouts/{rec_...} ties the payment to the agency, the client, the amount and the
 *     description (and the future request id); by wallet it completes at once, otherwise the gateway runs (flow
 *     "realestate_estimate");
 *  3. estimateComplete(): ONE Firestore transaction: the client's wallet debit + wallet/{requestId}_c (wallet only), the
 *     request re_requests/{requestId} (kind "estimate", paymentStatus "paid", status "new", paidAt, answerBy) and the
 *     checkout "completed". A second return finds it completed and writes nothing.
 * The agency's share is paid when it answers (Store panel); a refusal or no answer in time refunds the client's wallet.
 */
class RealEstateEstimate extends ProviderSubscription
{
    const FLOW = 'realestate_estimate';
    const CHECKOUT_ID = '/^rec_[0-9]+_[a-z0-9]{10}$/';
    const DOC = '/^[A-Za-z0-9_-]{1,64}$/';
    /** Estimate photos (user, 9 Dec): Firebase Storage links uploaded from the form, at most 6. */
    const PHOTO = '#^https://firebasestorage\.googleapis\.com/[^\s"<>]+$#';
    const MAX_PHOTOS = 6;

    /* ------------------------------------------------------------ the agencies and the offer */

    /** Whether an agency takes paid estimates: switched on, approved by the admin, with an estimate price. */
    public static function takesEstimates(array $a = null)
    {
        return $a && ($a['isActive'] ?? true) !== false && ($a['verification']['status'] ?? '') === 'approved'
            && is_numeric($a['estimatePrice'] ?? null) && (float)$a['estimatePrice'] > 0;
    }

    /** The agencies of a Real Estate section a client may ask: [id => [name, logo, city, verified, price, currency, currencyData, regionName]]. */
    public static function agencies($sectionId)
    {
        if (!preg_match(self::DOC, (string)$sectionId)) {
            return [];
        }
        $regions = [];
        $out = [];
        foreach (EventShop::query('re_agencies', ['sectionId' => (string)$sectionId], 500) as $id => $a) {
            if (!self::takesEstimates($a)) {
                continue;
            }
            $rid = (string)($a['regionId'] ?? '');
            if (!isset($regions[$rid])) {
                $regions[$rid] = self::regionCurrency($rid);
            }
            [$code, $cur, $rname] = $regions[$rid];
            if ($code === '') {
                continue;
            }
            $out[$id] = ['id' => $id, 'name' => (string)($a['name'] ?? ''), 'logo' => (string)($a['logo'] ?? ''), 'city' => (string)($a['city'] ?? ''),
                'verified' => ($a['isDocumentVerify'] ?? false) === true, 'price' => round((float)$a['estimatePrice'], self::decimals($code)),
                'currency' => $code, 'currencyData' => $cur, 'regionName' => $rname];
        }
        uasort($out, function ($x, $y) { return strcasecmp($x['name'], $y['name']); });
        return $out;
    }

    /** [code, currencies document, region name] of a region ('' when unknown). */
    protected static function regionCurrency($regionId)
    {
        $region = preg_match(self::DOC, (string)$regionId) ? self::get('regions/' . $regionId) : null;
        $cur = $region && !empty($region['currencyId']) && preg_match(self::DOC, (string)$region['currencyId']) ? self::get('currencies/' . $region['currencyId']) : null;
        $code = strtoupper((string)($cur['code'] ?? ''));
        return [preg_match('/^[A-Z]{3}$/', $code) ? $code : '', $cur ?: [], (string)($region['name'] ?? '')];
    }

    /**
     * The admin's commission rule (RealEstate::commissionRate): the agency's own rate; else the Real Estate section's
     * admin commission when it is switched on; else none. ['type' => percentage|fixed, 'commission' => number].
     */
    public static function rate(array $agency, array $section = null)
    {
        $own = is_array($agency['adminCommission'] ?? null) ? $agency['adminCommission'] : null;
        if ($own && in_array($own['type'] ?? '', ['percentage', 'fixed'], true) && is_numeric($own['commission'] ?? null)) {
            return ['type' => $own['type'], 'commission' => (float)$own['commission']];
        }
        $section = \App\Support\SectionRegion::forRegion($section, (string)($agency['regionId'] ?? ''));   // F113: the agency's region
        $sc = is_array($section['adminCommision'] ?? null) ? $section['adminCommision'] : null;
        if ($sc && self::on($sc['enable'] ?? null) && is_numeric($sc['commission'] ?? null)) {
            return ['type' => stripos((string)($sc['type'] ?? ''), 'percent') !== false ? 'percentage' : 'fixed', 'commission' => (float)$sc['commission']];
        }
        return ['type' => 'fixed', 'commission' => 0.0];
    }

    /** The commission on a price, in the currency's unit, never above the price (the admin's RealEstate::commissionOn). */
    public static function commissionOn(array $rate, $price, $currency)
    {
        $price = max(0.0, (float)$price);
        $v = max(0.0, (float)$rate['commission']);
        $amount = $rate['type'] === 'percentage' ? $price * $v / 100 : $v;
        return round(min($amount, $price), self::decimals($currency));
    }

    /** The agency a client may pay for an estimate now, or a RuntimeException whose message is shown. */
    public static function estimateOffer($agencyId)
    {
        $a = preg_match(self::DOC, (string)$agencyId) ? self::get('re_agencies/' . $agencyId) : null;
        if (!self::takesEstimates($a)) {
            throw new \RuntimeException(trans('lang.re_est_unavailable'));
        }
        $section = preg_match(self::DOC, (string)($a['sectionId'] ?? '')) ? self::get('sections/' . $a['sectionId']) : null;
        if (!$section || ($section['serviceTypeFlag'] ?? '') !== RealEstateShop::FLAG || ($section['isActive'] ?? true) === false) {
            throw new \RuntimeException(trans('lang.re_est_unavailable'));
        }
        $regionId = (string)($a['regionId'] ?? '');
        [$code, $cur, $rname] = self::regionCurrency($regionId);
        if ($code === '') {
            throw new \RuntimeException(trans('lang.re_est_unavailable'));
        }
        $d = self::decimals($code);
        $price = round((float)$a['estimatePrice'], $d);
        $rate = self::rate($a, $section);
        $commission = self::commissionOn($rate, $price, $code);
        $s = preg_match(self::DOC, $regionId) ? (self::get('re_settings/' . $regionId) ?: []) : [];
        $days = max(1, min(60, (int)($s['estimateAnswerDays'] ?? 7)));
        $a['id'] = $agencyId;
        return ['agency' => $a, 'agencyId' => $agencyId, 'price' => $price, 'commission' => $commission, 'rate' => $rate,
            'agencyEarning' => round($price - $commission, $d), 'days' => $days, 'currency' => $code, 'currencyData' => $cur,
            'regionId' => $regionId, 'regionName' => $rname, 'sectionId' => (string)$a['sectionId']];
    }

    /** The description of the property to estimate: [estimateOf, message, errors]. */
    public static function describe(array $in, array $types)
    {
        $e = [];
        $typeId = (string)($in['typeId'] ?? '');
        if (!isset($types[$typeId])) {
            $e[] = trans('lang.re_est_err_type');
        }
        $city = mb_substr(trim((string)($in['city'] ?? '')), 0, 80);
        $address = mb_substr(trim((string)($in['address'] ?? '')), 0, 300);
        if ($city === '' || $address === '') {
            $e[] = trans('lang.re_est_err_where');
        }
        $num = function ($k, $whole) use ($in, &$e) {
            $v = trim((string)($in[$k] ?? ''));
            if ($v === '') {
                return null;
            }
            if (!is_numeric($v) || $v < 0 || $v > 10000000) {
                $e[] = trans('lang.re_est_err_number');
                return null;
            }
            return $whole ? (int)$v : (floor((float)$v) == (float)$v ? (int)$v : round((float)$v, 2));
        };
        $photos = [];
        foreach ((array)($in['photos'] ?? []) as $u) {
            if (!is_string($u) || $u === '') {
                continue;
            }
            if (strlen($u) > 1000 || !preg_match(self::PHOTO, $u)) {
                $e[] = trans('lang.re_est_err_photo');
                continue;
            }
            if (!in_array($u, $photos, true)) {
                $photos[] = $u;
            }
        }
        if (count($photos) > self::MAX_PHOTOS) {
            $e[] = trans('lang.re_est_err_photos_max', ['n' => self::MAX_PHOTOS]);
        }
        $of = ['typeId' => $typeId, 'city' => $city, 'address' => $address, 'area' => $num('area', false), 'landArea' => $num('landArea', false),
            'bedrooms' => $num('bedrooms', true), 'photos' => array_slice($photos, 0, self::MAX_PHOTOS)];
        return [$of, mb_substr(trim((string)($in['message'] ?? '')), 0, 1000), array_values(array_unique($e))];
    }

    /* ------------------------------------------------------------ checkout */

    /** Opens a checkout. Returns ['checkoutId', 'redirect' => url|null]; by wallet the caller completes it at once. */
    public static function estimateCheckout($agencyId, $customerId, $method, array $estimateOf, $message)
    {
        $offer = self::estimateOffer($agencyId);
        $methods = self::methods($offer);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $customer = preg_match(self::DOC, (string)$customerId) ? self::get('users/' . $customerId) : null;
        if (!$customer) {
            throw new \RuntimeException(trans('lang.re_est_unavailable'));
        }
        if ((string)$customerId === (string)($offer['agency']['authorId'] ?? '') || in_array($customer['role'] ?? '', ['agency', 'agency_agent'], true)) {
            throw new \RuntimeException(trans('lang.re_est_own'));
        }
        $ms = (int)floor(microtime(true) * 1000);
        $id = 'rec_' . $ms . '_' . self::random(10);
        $doc = [
            'id' => $id, 'requestId' => 'rer_' . $ms . '_' . self::random(10), 'agencyId' => $offer['agencyId'], 'customerId' => (string)$customerId,
            'method' => $method, 'amount' => $offer['price'], 'currency' => $offer['currency'], 'commission' => $offer['commission'],
            'commissionRate' => ['type' => $offer['rate']['type'], 'commission' => $offer['rate']['commission']], 'agencyEarning' => $offer['agencyEarning'],
            'days' => $offer['days'], 'regionId' => $offer['regionId'], 'sectionId' => $offer['sectionId'], 'estimateOf' => $estimateOf,
            'message' => (string)$message, 'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website',
        ];
        $r = self::http()->post(self::base() . '/re_estimate_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.re_est_unavailable'));
        }
        if ($method === 'wallet') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? '')),
            'email' => (string)($customer['email'] ?? ''), 'phone' => (string)($customer['phoneNumber'] ?? '')];
        $ok = route('re.estimate.done', $id);
        $ko = route('re.estimate.failed', $id);
        $reason = 'Spideli estimate: ' . mb_substr((string)($offer['agency']['name'] ?? ''), 0, 60);
        $amount = $offer['price'];
        switch ($method) {
            case 'mycoolpay': $url = MyCoolPay::start(self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'mypvit': $url = MyPVit::start(self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'sebpay_cm': $url = Sebpay::start('cm', self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'sebpay_gn': $url = Sebpay::start('gn', self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'wave': $url = Wave::start(self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'kratos': $url = KratosPay::start(self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'pispi': $url = PiSpi::start(self::FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            default: throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        return ['checkoutId' => $id, 'redirect' => $url];
    }

    /** The checkout, for its own customer only, or a RuntimeException. */
    public static function loadEstimate($id, $customerId)
    {
        if (!preg_match(self::CHECKOUT_ID, (string)$id)) {
            throw new \RuntimeException(trans('lang.re_est_unknown'));
        }
        $c = self::get('re_estimate_checkouts/' . $id);
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$customerId) {
            throw new \RuntimeException(trans('lang.re_est_unknown'));
        }
        return $c;
    }

    /** The gateway's proof for this checkout (its success-page token), or false. */
    public static function estimateProof($gateway, array $query)
    {
        switch ($gateway) {
            case 'mycoolpay': $p = MyCoolPay::confirmed($query['mycoolpay_token'] ?? null, self::FLOW); break;
            case 'mypvit': $p = MyPVit::confirmed($query['mypvit_token'] ?? null, self::FLOW); break;
            case 'sebpay_cm': case 'sebpay_gn': $p = Sebpay::confirmed($query['sebpay_token'] ?? null, self::FLOW); break;
            case 'wave': $p = Wave::confirmed($query['wave_token'] ?? null, self::FLOW); break;
            case 'kratos': $p = KratosPay::confirmed($query['kratos_token'] ?? null, self::FLOW); break;
            case 'pispi': $p = PiSpi::confirmed($query['pispi_token'] ?? null, self::FLOW); break;
            default: $p = false;
        }
        if (!is_array($p)) {
            return false;
        }
        $p['reference'] = (string)($p['reference'] ?? $p['transactionRef'] ?? '');
        return $p;
    }

    /* ------------------------------------------------------------ complete */

    /**
     * Completes a checkout once, in one Firestore transaction: the request is created paid (the money held). $paid is the
     * gateway's confirmed payment (null for a wallet checkout). Returns the checkout as completed (requestId).
     */
    public static function estimateComplete($id, $customerId, array $paid = null)
    {
        $c = self::loadEstimate($id, $customerId);
        if (($c['status'] ?? '') === 'completed') {
            return $c;
        }
        $cur = (string)$c['currency'];
        $amount = (float)$c['amount'];
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $amount) > 0.001) {
                Log::warning('Real Estate estimate: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.re_est_expired'));
        }
        $reqId = (string)$c['requestId'];
        $http = self::http();
        $d = self::decimals($cur);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $answerBy = $now->modify('+' . max(1, (int)($c['days'] ?? 7)) . ' days');

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                throw new \RuntimeException(trans('lang.re_est_failed'));
            }
            $read = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [
                self::name('re_estimate_checkouts/' . $id), self::name('users/' . $c['customerId']),
            ]])->json();
            $docs = [];
            foreach ((array)$read as $row) {
                if (isset($row['found'])) {
                    $docs[substr($row['found']['name'], strlen(self::name('')))] = self::fields($row['found']);
                }
            }
            $now = $docs['re_estimate_checkouts/' . $id] ?? null;
            if (!$now) {
                throw new \RuntimeException(trans('lang.re_est_unknown'));
            }
            if (($now['status'] ?? '') === 'completed') {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                return $now;   // a second return: already done
            }
            $customer = $docs['users/' . $c['customerId']] ?? null;
            if (!$customer) {
                throw new \RuntimeException(trans('lang.re_est_unavailable'));
            }
            $writes = [];
            $stamp = ['fieldPath' => 'date', 'setToServerValue' => 'REQUEST_TIME'];
            if ($byWallet) {
                $balance = self::number($customer['wallet_amount'] ?? 0);
                if ($balance + 0.0001 < $amount) {
                    $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                    throw new \RuntimeException(trans('lang.re_est_insufficient'));
                }
                $writes[] = self::setField('users/' . $c['customerId'], 'wallet_amount', self::money($balance - $amount, $d));
                $writes[] = ['update' => ['name' => self::name('wallet/' . $reqId . '_c'), 'fields' => array_map([self::class, 'encode'], [
                    'id' => $reqId . '_c', 'user_id' => (string)$c['customerId'], 'amount' => self::money($amount, $d), 'isTopUp' => false,
                    'note' => 'Real Estate estimate', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'user', 'order_id' => $reqId,
                ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$stamp]];
            }
            $method = (string)$c['method'];
            $writes[] = ['update' => ['name' => self::name('re_requests/' . $reqId), 'fields' => array_map([self::class, 'encode'], [
                'id' => $reqId, 'kind' => 'estimate', 'propertyId' => '', 'agencyId' => (string)$c['agencyId'], 'ownerId' => '', 'agentId' => '',
                'clientId' => (string)$c['customerId'], 'sectionId' => (string)($c['sectionId'] ?? ''), 'regionId' => (string)($c['regionId'] ?? ''),
                'currency' => $cur, 'message' => (string)($c['message'] ?? ''), 'preferredSlots' => [], 'offeredPrice' => null,
                'estimateOf' => is_array($c['estimateOf'] ?? null) ? $c['estimateOf'] : ['typeId' => '', 'city' => '', 'address' => ''],
                'price' => self::money($amount, $d), 'commission' => self::money((float)$c['commission'], $d),
                'agencyEarning' => self::money((float)$c['agencyEarning'], $d),
                'commissionRate' => is_array($c['commissionRate'] ?? null) ? $c['commissionRate'] : ['type' => 'fixed', 'commission' => 0],
                'paymentMethod' => $method, 'paymentReference' => (string)($paid['reference'] ?? ''), 'paymentStatus' => 'paid',
                'answerBy' => $answerBy, 'status' => 'new', 'source' => 'website', 'checkoutId' => $id,
            ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [
                ['fieldPath' => 'paidAt', 'setToServerValue' => 'REQUEST_TIME'],
                ['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME'],
                ['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME'],
            ]];
            $writes[] = ['update' => ['name' => self::name('re_estimate_checkouts/' . $id), 'fields' => array_map([self::class, 'encode'], [
                'status' => 'completed', 'paymentReference' => (string)($paid['reference'] ?? ''),
            ])], 'updateMask' => ['fieldPaths' => ['status', 'paymentReference']],
                'currentDocument' => ['exists' => true], 'updateTransforms' => [['fieldPath' => 'completedAt', 'setToServerValue' => 'REQUEST_TIME']]];

            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => $writes]);
            if ($r->successful()) {
                return array_merge($now, ['status' => 'completed', 'requestId' => $reqId, 'answerBy' => $answerBy]);
            }
            if ($r->status() !== 409 && $r->status() !== 400) {
                break;
            }
        }
        Log::error('Real Estate estimate could not be completed', ['checkout' => $id]);
        throw new \RuntimeException(trans('lang.re_est_failed'));
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not completed here). */
    public static function failEstimate($id, $customerId, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadEstimate($id, $customerId);
            if (!in_array($c['status'] ?? '', ['completed', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('re_estimate_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Real Estate estimate checkout not marked failed: ' . $e->getMessage());
        }
    }
}
