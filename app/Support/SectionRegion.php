<?php

namespace App\Support;

/**
 * F113 (client point 113, 31 Dec): a section's money amounts per region. A section serves regions in several currencies
 * (GNF, INR, XAF, XOF on live), so one platform fee of 100 was 100 INR in India and 100 GNF in Guinea. The section's page
 * now has "Amounts per region":
 *
 *   sections/{id}.regionAmounts = { regionId: { platformFee, referralAmount, adminCommission, productServiceCommission } }
 *
 * each optional (missing / empty = the section's own amount, as before). The admin and the product / service commissions
 * take the region's amount only when the section's type is "fixed" (a percentage is the same in every currency).
 *
 * The website's copy of the admin's App\Helpers\SectionRegion (keep the two identical).
 *
 * forRegion() returns the section as it applies in a region (the same keys, the amounts replaced), so every reader keeps
 * its code and only passes the section through it. The same rule is spideliSectionForRegion() in the panels' layouts
 * (admin, Store) and the website's footer, and in the apps (APP-SPEC-F113).
 */
class SectionRegion
{
    const KEYS = ['platformFee', 'referralAmount', 'adminCommission', 'productServiceCommission'];

    /** An amount given for a region: a number >= 0 (a numeric string too); else null (not given). */
    public static function amount($v)
    {
        if ($v === null || $v === '' || is_bool($v) || !is_numeric($v) || (float)$v < 0) {
            return null;
        }
        return $v + 0;
    }

    /** The region's amounts of a section: [key => number] for the ones given. */
    public static function amountsOf(array $section = null, $regionId = '')
    {
        $a = is_array($section['regionAmounts'][(string)$regionId] ?? null) ? $section['regionAmounts'][(string)$regionId] : [];
        $out = [];
        foreach (self::KEYS as $k) {
            if (($v = self::amount($a[$k] ?? null)) !== null) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /** $v in the type the section already stores ($old a string -> a string; else a number). */
    private static function like($old, $v)
    {
        return is_string($old) ? (string)$v : $v;
    }

    /** The section as it applies in a region (null stays null; no region or no amount = the section unchanged). */
    public static function forRegion(array $section = null, $regionId = '')
    {
        if (!$section || (string)$regionId === '') {
            return $section;
        }
        $a = self::amountsOf($section, $regionId);
        if (!$a) {
            return $section;
        }
        if (isset($a['platformFee']) && is_array($section['platformFee'] ?? null)) {
            $section['platformFee']['fee'] = self::like($section['platformFee']['fee'] ?? '', $a['platformFee']);
        }
        if (isset($a['referralAmount'])) {
            $section['referralAmount'] = self::like($section['referralAmount'] ?? '', $a['referralAmount']);
        }
        if (isset($a['adminCommission']) && is_array($section['adminCommision'] ?? null) && ($section['adminCommision']['type'] ?? '') === 'fixed') {
            $section['adminCommision']['commission'] = self::like($section['adminCommision']['commission'] ?? 0, $a['adminCommission']);
        }
        if (isset($a['productServiceCommission']) && is_array($section['productServiceCommission'] ?? null)
            && ($section['productServiceCommission']['type'] ?? '') === 'fixed') {
            $section['productServiceCommission']['commission'] = self::like($section['productServiceCommission']['commission'] ?? 0, $a['productServiceCommission']);
        }
        return $section;
    }
}
