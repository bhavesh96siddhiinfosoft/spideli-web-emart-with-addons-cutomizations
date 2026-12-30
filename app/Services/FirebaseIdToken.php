<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * F102: checks a Firebase ID token sent by the Spideli app (Authorization: Bearer <token>), as the Admin SDK's
 * verifyIdToken(token, checkRevoked = true) does:
 *  - signed RS256 by Google's securetoken keys (kid in the header), not expired, not issued in the future;
 *  - aud = the project id, iss = https://securetoken.google.com/{project}, sub = the user id (1-128 characters);
 *  - the account is not disabled and the token was issued after the account's last sign-out of every device
 *    (Identity Toolkit accounts:lookup, validSince), read with the service account.
 * Returns the uid, or throws \RuntimeException('sign_in').
 */
class FirebaseIdToken
{
    const CERTS = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    const LOOKUP = 'https://identitytoolkit.googleapis.com/v1/projects/%s/accounts:lookup';

    public static function projectId()
    {
        return json_decode(file_get_contents(storage_path('app/firebase/credentials.json')), true)['project_id'] ?? '';
    }

    /** Google's signing certificates [kid => PEM], cached as long as Google allows (Cache-Control max-age). */
    protected static function certificates($fresh = false)
    {
        if (!$fresh && ($c = Cache::get('f102_securetoken_certs'))) {
            return $c;
        }
        $r = Http::timeout(10)->get(self::CERTS);
        $certs = $r->successful() ? $r->json() : null;
        if (!is_array($certs) || !$certs) {
            throw new \RuntimeException('sign_in');
        }
        $ttl = preg_match('/max-age=(\d+)/', (string)$r->header('Cache-Control'), $m) ? max(60, min(86400, (int)$m[1])) : 3600;
        Cache::put('f102_securetoken_certs', $certs, $ttl);
        return $certs;
    }

    /** The uid of a valid token; \RuntimeException('sign_in') otherwise. */
    public static function verify($token, $checkRevoked = true)
    {
        $token = trim((string)$token);
        $parts = explode('.', $token);
        if (count($parts) !== 3 || strlen($token) > 4096) {
            throw new \RuntimeException('sign_in');
        }
        $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
            throw new \RuntimeException('sign_in');
        }
        $certs = self::certificates();
        if (!isset($certs[$header['kid']])) {
            $certs = self::certificates(true);   // Google rotates its keys
        }
        if (!isset($certs[$header['kid']])) {
            throw new \RuntimeException('sign_in');
        }
        try {
            JWT::$leeway = 60;
            $claims = (array)JWT::decode($token, new Key($certs[$header['kid']], 'RS256'));
        } catch (\Throwable $e) {
            throw new \RuntimeException('sign_in');
        }
        $project = self::projectId();
        $uid = (string)($claims['sub'] ?? '');
        if ($project === '' || ($claims['aud'] ?? '') !== $project || ($claims['iss'] ?? '') !== 'https://securetoken.google.com/' . $project
            || $uid === '' || strlen($uid) > 128 || (int)($claims['auth_time'] ?? PHP_INT_MAX) > time() + 60) {
            throw new \RuntimeException('sign_in');
        }
        if ($checkRevoked) {
            self::notRevoked($uid, (int)($claims['iat'] ?? 0));
        }
        return $uid;
    }

    /** The account exists, is not disabled, and was not signed out everywhere after the token was issued. */
    protected static function notRevoked($uid, $issuedAt)
    {
        $r = Http::withToken(self::serviceToken())->acceptJson()->timeout(10)
            ->post(sprintf(self::LOOKUP, self::projectId()), ['localId' => [$uid]]);
        if (!$r->successful()) {
            throw new \RuntimeException('try_again');
        }
        $u = $r->json('users.0');
        if (!is_array($u) || !empty($u['disabled'])) {
            throw new \RuntimeException('sign_in');
        }
        $validSince = (int)($u['validSince'] ?? 0);
        if ($validSince > 0 && $issuedAt < $validSince) {
            throw new \RuntimeException('sign_in');
        }
    }

    protected static function serviceToken()
    {
        return Cache::remember('f102_identitytoolkit_sa_token', 3000, function () {
            $client = new \Google_Client();
            $client->setAuthConfig(storage_path('app/firebase/credentials.json'));
            $client->addScope('https://www.googleapis.com/auth/cloud-platform');
            $client->refreshTokenWithAssertion();
            $t = $client->getAccessToken()['access_token'] ?? '';
            if ($t === '') {
                throw new \RuntimeException('try_again');
            }
            return $t;
        });
    }
}
