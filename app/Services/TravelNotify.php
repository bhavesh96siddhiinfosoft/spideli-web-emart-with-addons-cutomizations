<?php

namespace App\Services;

use App\Mail\SetEmailData;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Spideli Travel (T8, client's answers 22 Dec): the ticket goes to the customer by push, e-mail, SMS and WhatsApp when it is
 * bought or changed. Each channel is tried on its own and never stops the sale; what happened is written on the ticket
 * (tr_bookings.notices.{event}). Always also an in-app notice (users/{uid}/notifications).
 *  - push: the customer's fcmToken, FCM v1 with the service account (as the other website pushes);
 *  - e-mail: the site's mailer (App\Mail\SetEmailData, as the other e-mails);
 *  - SMS: the admin's SMS gateway (settings/SMSGateway, as the parcel SMS), when switched on;
 *  - WhatsApp (T18): Meta's WhatsApp Cloud API with the admin's settings/whatsapp_settings (blank and off until the client
 *    sends the keys): the approved template, with 4 body values: {{1}} ticket code, {{2}} route, {{3}} departure (date and
 *    time), {{4}} passenger numbers.
 */
class TravelNotify extends FinanceTopup
{
    public static function ticket($code, $event = 'booked')
    {
        $b = self::get('tr_bookings/' . $code);
        if (!$b || !preg_match('/^[A-Za-z0-9_-]{1,128}$/', (string)($b['customerId'] ?? ''))) {
            return [];
        }
        $u = self::get('users/' . $b['customerId']) ?: [];
        $route = TravelShop::city($b['from'] ?? '') . ' - ' . TravelShop::city($b['to'] ?? '');
        $when = trim(($b['departureDate'] ?? '') . ' ' . ($b['departureTime'] ?? ''));
        $numbers = implode(', ', array_map(function ($p) { return (string)($p['number'] ?? ''); }, (array)($b['passengers'] ?? [])));
        $title = $event === 'changed' ? 'Your ticket was changed' : 'Your travel ticket';
        $text = 'Spideli Travel ' . $code . ': ' . $route . ', ' . $when . ', seat number(s) ' . $numbers . '. Show this code (or its QR code) when boarding.';
        $link = route('trw.trip', $code);
        $out = [];

        try {
            self::http()->post(self::base() . '/users/' . $b['customerId'] . '/notifications?documentId=' . self::random(20), ['fields' => array_map([self::class, 'encode'], [
                'type' => 'tr_ticket_' . $event, 'title' => $title, 'body' => $text, 'category' => 'account', 'source' => 'travel', 'read' => false,
                'createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), 'data' => ['type' => 'tr_ticket_' . $event, 'bookingId' => $code],
            ])]);
            $out['inapp'] = 'sent';
        } catch (\Throwable $e) {
            $out['inapp'] = 'failed';
        }
        $out['push'] = self::push((string)($u['fcmToken'] ?? ''), $title, $text, ['type' => 'tr_ticket_' . $event, 'bookingId' => $code]);
        $out['email'] = self::email((string)($u['email'] ?? ''), $title . ' ' . $code, self::emailBody($b, $code, $route, $when, $link));
        $phone = self::phone((string)($u['countryCode'] ?? ''), (string)($u['phoneNumber'] ?? ''));
        $out['sms'] = self::sms($phone, $text);
        $out['whatsapp'] = self::whatsapp($phone, [$code, $route, $when, $numbers]);
        try {
            // only notices.{event} changes (nested field, explicit mask)
            self::http()->patch(self::base() . '/tr_bookings/' . $code . '?updateMask.fieldPaths=' . rawurlencode('notices.' . $event) . '&currentDocument.exists=true',
                ['fields' => ['notices' => self::encode([$event => $out])]]);
        } catch (\Throwable $e) {
            Log::warning('Travel notices not recorded: ' . $e->getMessage());
        }
        return $out;
    }

    /** The phone in international digits ("237690000001"), or ''. */
    public static function phone($countryCode, $number)
    {
        $n = preg_replace('/\D+/', '', (string)$number);
        $cc = preg_replace('/\D+/', '', (string)$countryCode);
        if ($n === '') {
            return '';
        }
        if ($cc !== '' && strpos($n, $cc) !== 0) {
            $n = $cc . ltrim($n, '0');
        }
        return strlen($n) >= 8 ? $n : '';
    }

    public static function push($token, $title, $body, array $data)
    {
        if ($token === '' || !\Storage::disk('local')->has('firebase/credentials.json')) {
            return 'skipped';
        }
        try {
            // the service account's messaging token, kept 50 minutes (as the Firestore one)
            $access = \Illuminate\Support\Facades\Cache::remember('travel_fcm_token', 3000, function () {
                $client = new \Google_Client();
                $client->setAuthConfig(storage_path('app/firebase/credentials.json'));
                $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
                $client->refreshTokenWithAssertion();
                $t = $client->getAccessToken()['access_token'] ?? '';
                if ($t === '') {
                    throw new \RuntimeException('no messaging token');
                }
                return $t;
            });
            $r = Http::withToken($access)->timeout(15)->post('https://fcm.googleapis.com/v1/projects/' . self::projectId() . '/messages:send', ['message' => [
                'token' => $token, 'notification' => ['title' => $title, 'body' => $body], 'data' => array_map('strval', $data),
            ]]);
            return $r->successful() ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            Log::warning('Travel push: ' . $e->getMessage());
            return 'failed';
        }
    }

    public static function email($to, $subject, $html)
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'skipped';
        }
        try {
            Mail::to($to)->send(new SetEmailData($subject, $html));
            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('Travel e-mail: ' . $e->getMessage());
            return 'failed';
        }
    }

    protected static function emailBody(array $b, $code, $route, $when, $link)
    {
        $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
        $rows = '';
        foreach ((array)($b['passengers'] ?? []) as $p) {
            $rows .= '<tr><td style="padding:4px 8px">' . $e($p['number'] ?? '') . '</td><td style="padding:4px 8px">' . $e($p['name'] ?? '') . '</td><td style="padding:4px 8px">' . $e($p['className'] ?? '') . '</td></tr>';
        }
        return '<p>Spideli Travel</p><h2 style="margin:0 0 8px">' . $e($code) . '</h2><p><strong>' . $e($route) . '</strong><br>' . $e($when)
            . ' · ' . $e($b['companyName'] ?? '') . '</p><table style="border-collapse:collapse" border="1"><tr><th style="padding:4px 8px">No.</th><th style="padding:4px 8px">Name</th><th style="padding:4px 8px">Class</th></tr>'
            . $rows . '</table><p>Show the code or the QR code of your ticket when boarding: <a href="' . $e($link) . '">' . $e($link) . '</a></p>';
    }

    public static function sms($phone, $text)
    {
        if ($phone === '') {
            return 'skipped';
        }
        try {
            $s = self::get('settings/SMSGateway') ?: [];
            if (empty($s['apiKey']) || ($s['isEnabled'] ?? true) === false) {
                return 'off';
            }
            $base = rtrim((string)($s['apiUrl'] ?? ''), '/') ?: 'https://obitsms.com/api/v2';
            $r = Http::timeout(20)->get($base . '/bulksms', ['key_api' => $s['apiKey'], 'sender' => $s['senderId'] ?? 'SPIDELI', 'destination' => $phone, 'message' => mb_substr($text, 0, 300)]);
            $body = $r->json();
            return is_array($body) && (($body['success'] ?? false) === true || ($body['code'] ?? null) == 900) ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            Log::warning('Travel SMS: ' . $e->getMessage());
            return 'failed';
        }
    }

    /** WhatsApp Cloud API (T18): a template message with its body values; 'off' while the admin's settings are blank or off. */
    public static function whatsapp($phone, array $values)
    {
        if ($phone === '') {
            return 'skipped';
        }
        try {
            $s = self::get('settings/whatsapp_settings') ?: [];
            if (($s['isEnabled'] ?? false) !== true || !preg_match('/^[0-9]{5,40}$/', (string)($s['phoneNumberId'] ?? '')) || trim((string)($s['accessToken'] ?? '')) === ''
                || !preg_match('/^[a-z0-9_]{1,512}$/', (string)($s['templateName'] ?? ''))) {
                return 'off';
            }
            $version = preg_match('/^v[0-9]{1,3}\.[0-9]{1,2}$/', (string)($s['apiVersion'] ?? '')) ? $s['apiVersion'] : 'v21.0';
            $r = Http::withToken(trim((string)$s['accessToken']))->timeout(20)->post('https://graph.facebook.com/' . $version . '/' . $s['phoneNumberId'] . '/messages', [
                'messaging_product' => 'whatsapp', 'to' => $phone, 'type' => 'template',
                'template' => ['name' => $s['templateName'], 'language' => ['code' => (string)($s['templateLanguage'] ?? '') ?: 'en'],
                    'components' => [['type' => 'body', 'parameters' => array_map(function ($v) { return ['type' => 'text', 'text' => mb_substr((string)$v, 0, 200)]; }, $values)]]],
            ]);
            return $r->successful() ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            Log::warning('Travel WhatsApp: ' . $e->getMessage());
            return 'failed';
        }
    }
}
