<?php

namespace App\Services;

/**
 * F98: the region a signed-in customer chose, kept on their account so the website and the app agree.
 *
 *   users/{uid}.selectedRegionId    the published region the customer chose (from the list shown when their area is
 *                                   not covered, or from "Change region")
 *   users/{uid}.selectedRegionAt    server time of the choice
 *   users/{uid}.regionIds           the chosen region is added (never removed), as the app does for the Finance
 *                                   region (spec 97)
 *
 * Read and written with the service account, in one Firestore transaction, so a choice never loses a region the app
 * added at the same moment. Only a published region can be chosen.
 */
class RegionChoice extends RealEstateRentShop
{
    const REGION = '/^[A-Za-z0-9_-]{1,128}$/';

    /** A published region document, or null. */
    protected static function publishedRegion($regionId)
    {
        if (!preg_match(self::REGION, (string)$regionId)) {
            return null;
        }
        $r = self::get('regions/' . $regionId);
        return ($r && ($r['publish'] ?? true) !== false) ? $r : null;
    }

    /** The region saved on the account ('' if none, or if it is no longer published). */
    public static function saved($uid)
    {
        if (!preg_match(self::REGION, (string)$uid)) {
            return '';
        }
        $u = self::get('users/' . $uid);
        $rid = (string)($u['selectedRegionId'] ?? '');
        return ($rid !== '' && self::publishedRegion($rid)) ? $rid : '';
    }

    /** Saves the choice on the account. Returns the region id; RuntimeException if the region or the user is unknown. */
    public static function save($uid, $regionId)
    {
        if (!preg_match(self::REGION, (string)$uid) || !preg_match(self::REGION, (string)$regionId)) {
            throw new \RuntimeException(trans('lang.rgc_unknown_region'));
        }
        return self::transact(function ($read) use ($uid, $regionId) {
            $docs = $read(['users/' . $uid, 'regions/' . $regionId]);
            $user = $docs['users/' . $uid];
            $region = $docs['regions/' . $regionId];
            if (!$region || ($region['publish'] ?? true) === false) {
                throw new \RuntimeException(trans('lang.rgc_unknown_region'));
            }
            if (!$user) {
                throw new \RuntimeException(trans('lang.rgc_no_account'));
            }
            $ids = array_values(array_filter((array)($user['regionIds'] ?? []), 'is_string'));
            if (!in_array($regionId, $ids, true)) {
                $ids[] = $regionId;
            }
            return [
                'writes' => [self::update('users/' . $uid, ['selectedRegionId' => $regionId, 'regionIds' => $ids], ['selectedRegionAt'])],
                'result' => $regionId,
            ];
        });
    }
}
