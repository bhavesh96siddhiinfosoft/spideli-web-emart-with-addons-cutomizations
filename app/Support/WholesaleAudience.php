<?php

namespace App\Support;

use App\Helpers\FirestoreHelper;
use Illuminate\Support\Facades\Cache;

/**
 * F93 (client, 28 Dec 2026): who gets the stores' wholesale prices, set in the admin (Settings > Wholesale prices):
 * settings/wholesale.audience "everyone" or "business" (approved business accounts only, the rule of 30 Sep).
 * FAILS CLOSED: a missing or unreadable setting means business accounts only, as before.
 */
class WholesaleAudience
{
    public static function everyone()
    {
        return Cache::remember('spideli_wholesale_audience', 60, function () {
            try {
                $doc = FirestoreHelper::getDocument('settings/wholesale');
                return is_array($doc) && ($doc['audience'] ?? '') === 'everyone' ? 'everyone' : 'business';
            } catch (\Throwable $e) {
                return 'business';
            }
        }) === 'everyone';
    }

    /** Whether wholesale prices need an approved business account on every product (the platform rule). */
    public static function businessOnlyPlatformWide()
    {
        return !self::everyone();
    }
}
