<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * F83 (client document point 84), Store and Provider panels: a browser of a store or provider user that accepted
 * notifications is kept in web_push_tokens, like the admin's (admin App\Support\WebPush), so the admin's every-minute
 * job can reach it. The Store panel (spideli.com/store_panel) and the Provider panel (spideli.com/provider_panel) call
 * the website because the Provider panel has no server key; both send the user's Firebase ID token.
 *
 *  - Allowed ("the users designated to monitor them"): store panel = the store's owner (users.role vendor), or an
 *    employee (role employee) whose enabled role (vendor_employee_roles/{employeePermissionId}) has the permission
 *    "Browser Notifications"; provider panel = the provider (role provider).
 *  - web_push_tokens/{sha256(panel|token)}: {token, panel, userId, vendorId (employee's store), browser, createdAt,
 *    lastSeenAt}: the same key as the admin's records (one browser has ONE Firebase token for every panel of the domain).
 *  - Only while settings/notification_setting has webPushEnabled and a valid public key.
 */
class WebPushPanel extends EventShop
{
    const TOKENS = 'web_push_tokens';
    const PANELS = ['store', 'provider'];
    const STAFF_PERMISSION = 'Browser Notifications';

    public static function enabled()
    {
        $s = self::get('settings/notification_setting') ?: [];
        return ($s['webPushEnabled'] ?? false) === true && (bool)preg_match('/^B[A-Za-z0-9_-]{80,100}$/', (string)($s['webPushVapidKey'] ?? ''));
    }

    public static function validToken($token)
    {
        return is_string($token) && strlen($token) >= 100 && strlen($token) <= 4096 && preg_match('/^[A-Za-z0-9_:\-.]+$/', $token);
    }

    public static function id($token, $panel)
    {
        return hash('sha256', $panel . '|' . (string)$token);
    }

    /**
     * Whether this account may get this panel's notices: ['ok' => bool, 'reason' => 'not_designated'|'wrong_panel', 'vendorId'].
     */
    public static function allowed($uid, $panel)
    {
        $u = self::get('users/' . $uid) ?: [];
        $role = (string)($u['role'] ?? '');
        if ($panel === 'provider') {
            return ['ok' => $role === 'provider', 'reason' => 'wrong_panel', 'vendorId' => ''];
        }
        if ($role === 'vendor') {
            return ['ok' => true, 'reason' => '', 'vendorId' => (string)($u['vendorID'] ?? '')];
        }
        if ($role !== 'employee') {
            return ['ok' => false, 'reason' => 'wrong_panel', 'vendorId' => ''];
        }
        $roleId = (string)($u['employeePermissionId'] ?? '');
        $r = $roleId !== '' && preg_match('/^[A-Za-z0-9_-]{1,128}$/', $roleId) ? (self::get('vendor_employee_roles/' . $roleId) ?: []) : [];
        $ok = false;
        if ($r && ($r['isEnable'] ?? true) !== false) {
            foreach ((array)($r['permissions'] ?? []) as $p) {
                if (is_array($p) && ($p['title'] ?? '') === self::STAFF_PERMISSION && ($p['isActive'] ?? false) === true) {
                    $ok = true;
                }
            }
        }
        return ['ok' => $ok, 'reason' => 'not_designated', 'vendorId' => (string)($u['vendorID'] ?? '')];
    }

    /** Keeps (or refreshes) one browser: creates the record or updates it (no "must exist" condition). */
    public static function save($token, $panel, $uid, array $extra = [])
    {
        $path = self::TOKENS . '/' . self::id($token, $panel);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $fields = array_merge(['token' => $token, 'panel' => $panel, 'userId' => (string)$uid, 'lastSeenAt' => $now], $extra);
        if (!self::get($path)) {
            $fields['createdAt'] = $now;
        }
        $mask = implode('&', array_map(function ($k) { return 'updateMask.fieldPaths=' . rawurlencode($k); }, array_keys($fields)));
        $r = self::http()->patch(self::base() . '/' . $path . '?' . $mask, ['fields' => array_map([self::class, 'encode'], $fields)]);
        if (!$r->successful()) {
            throw new \RuntimeException('Firestore write failed (' . $r->status() . ')');
        }
    }

    public static function forget($token, $panel)
    {
        $r = self::http()->delete(self::base() . '/' . self::TOKENS . '/' . self::id($token, $panel));
        if (!$r->successful() && $r->status() !== 404) {
            throw new \RuntimeException('Firestore delete failed (' . $r->status() . ')');
        }
    }

    /** A test notice to this account's browsers of this panel; returns how many FCM accepted. */
    public static function test($panel, $uid, $title, $body, $url)
    {
        $sent = 0;
        foreach (self::query(self::TOKENS, ['panel' => $panel, 'userId' => (string)$uid], 20) as $t) {
            if (!self::validToken($t['token'] ?? null)) {
                continue;
            }
            $r = Http::withToken(self::fcmToken())->timeout(15)->post('https://fcm.googleapis.com/v1/projects/' . self::projectId() . '/messages:send', [
                'message' => ['token' => $t['token'], 'webpush' => ['headers' => ['TTL' => '3600', 'Urgency' => 'high'],
                    'data' => ['title' => (string)$title, 'body' => (string)$body, 'url' => (string)$url, 'tag' => 'test']]],
            ]);
            if ($r->successful()) {
                $sent++;
            } else {
                Log::warning('Web push test not sent', ['http' => $r->status(), 'status' => $r->json('error.status')]);
            }
        }
        return $sent;
    }

    protected static function fcmToken()
    {
        return Cache::remember('webpush_fcm_token', 3000, function () {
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
    }
}
