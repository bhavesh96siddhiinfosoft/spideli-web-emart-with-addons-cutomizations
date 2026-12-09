<?php

namespace App\Services;

/**
 * Spideli Real Estate on the website (second client document, RE3 / RE7; admin spec docs/REAL-ESTATE-SPEC.txt): the
 * client side only. A visitor browses the published properties of a Real Estate section; a signed-in customer asks for
 * a visit, to rent or to buy (with an offered price), and follows / cancels those requests. Nothing is paid here: the
 * owner or the agency answers (the admin follows the requests in Real Estate > Requests).
 *
 * Data (written by the admin and the owners' / agencies' tools; read here with the service account):
 *   re_properties/{id}      only status "published" is shown; the proof of ownership (private/ownership) is never read
 *   re_property_types/{id}  names {en, fr, ar}
 *   re_agencies/{id}        public fields only (name, logo, city, verified)
 *   users/{ownerId}         an owner of the existing Owners module: only the first name and the verified mark are shown
 *   re_requests/{id}        created here (status "new"); the customer may cancel a "new" one
 *
 * The Firestore REST helpers are those of FinanceTopup / ProviderSubscription; queries reuse EventShop::query (equality
 * filters only, so no composite index is needed).
 */
class RealEstateShop extends ProviderSubscription
{
    const FLAG = 'real-estate-service';
    const SERVICE = 'Real Estate Service';
    const DOC_ID = '/^[A-Za-z0-9_-]{1,64}$/';
    const REQUEST_ID = '/^rer_[0-9]+_[a-z0-9]{10}$/';
    const KINDS = ['visit', 'rent', 'buy'];
    const OPEN = ['new', 'in_progress', 'visit_planned'];
    const PURPOSES = ['rent', 'sale', 'both'];

    /* ------------------------------------------------------------ reading */

    /** The published properties of a Real Estate section: featured first, then the latest published. */
    public static function properties($sectionId)
    {
        if (!preg_match(self::DOC_ID, (string)$sectionId)) {
            return [];
        }
        $rows = EventShop::query('re_properties', ['sectionId' => $sectionId, 'status' => 'published'], 1000);
        uasort($rows, function ($a, $b) {
            return ((int)!empty($b['featured'])) <=> ((int)!empty($a['featured']))
                ?: self::ts($b['publishedAt'] ?? null) <=> self::ts($a['publishedAt'] ?? null);
        });
        return $rows;
    }

    /** The active property types, in their order: [id => type]. */
    public static function types()
    {
        $t = array_filter(EventShop::query('re_property_types'), function ($t) { return ($t['isActive'] ?? true) !== false; });
        uasort($t, function ($a, $b) { return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)); });
        return $t;
    }

    /** A type's name in the site's language (English when missing). */
    public static function typeName(array $type = null)
    {
        if (!$type) {
            return '';
        }
        $names = (array)($type['names'] ?? []);
        $lang = substr((string)app()->getLocale(), 0, 2);
        return (string)($names[$lang] ?? '') !== '' ? (string)$names[$lang] : (string)($names['en'] ?? '');
    }

    /**
     * A published property with what its page shows: [property, type, lister {kind: owner|agency, name, logo, city,
     * verified}, currency, currencyData], or a RuntimeException.
     */
    public static function property($id)
    {
        if (!preg_match(self::DOC_ID, (string)$id)) {
            throw new \RuntimeException(trans('lang.re_unavailable'));
        }
        $p = self::get('re_properties/' . $id);
        if (!$p || ($p['status'] ?? '') !== 'published') {
            throw new \RuntimeException(trans('lang.re_unavailable'));
        }
        $p['id'] = $id;
        $type = preg_match(self::DOC_ID, (string)($p['typeId'] ?? '')) ? self::get('re_property_types/' . $p['typeId']) : null;
        $lister = ['kind' => 'owner', 'name' => '', 'logo' => '', 'city' => '', 'verified' => false];
        if (($p['managedBy'] ?? '') === 'agency' && preg_match(self::DOC_ID, (string)($p['agencyId'] ?? ''))) {
            $a = self::get('re_agencies/' . $p['agencyId']) ?: [];
            $lister = ['kind' => 'agency', 'name' => (string)($a['name'] ?? ''), 'logo' => (string)($a['logo'] ?? ''), 'city' => (string)($a['city'] ?? ''),
                'verified' => ($a['isDocumentVerify'] ?? false) === true];
        } elseif (preg_match(self::DOC_ID, (string)($p['ownerId'] ?? ''))) {
            $o = self::get('users/' . $p['ownerId']) ?: [];
            // privacy: the owner's first name only, never the contact details
            $lister['name'] = trim((string)($o['firstName'] ?? ''));
            $lister['verified'] = ($o['isDocumentVerify'] ?? false) === true || ($o['isAutoVerify'] ?? false) === true;
        }
        $code = strtoupper((string)($p['currency'] ?? ''));
        $currency = null;
        if (preg_match(self::DOC_ID, (string)($p['regionId'] ?? ''))) {
            $region = self::get('regions/' . $p['regionId']);
            $currency = $region && !empty($region['currencyId']) ? self::get('currencies/' . $region['currencyId']) : null;
            $code = strtoupper((string)($currency['code'] ?? $code));
        }
        return ['property' => $p, 'type' => $type ?: [], 'lister' => $lister, 'currency' => $code,
            'currencyData' => ($currency ?: []) + ['decimal_degits' => self::decimals($code)]];
    }

    /** Which requests a property takes: visit always; rent / buy by its purpose. */
    public static function kindsFor(array $p)
    {
        $purpose = (string)($p['purpose'] ?? '');
        $kinds = ['visit'];
        if (in_array($purpose, ['rent', 'both'], true)) {
            $kinds[] = 'rent';
        }
        if (in_array($purpose, ['sale', 'both'], true)) {
            $kinds[] = 'buy';
        }
        return $kinds;
    }

    /** The customer's requests, latest first, with the property's title and city: [id => request]. */
    public static function myRequests($customerId)
    {
        $rows = EventShop::query('re_requests', ['clientId' => (string)$customerId], 500);
        foreach ($rows as $id => $r) {
            if (preg_match(self::DOC_ID, (string)($r['propertyId'] ?? ''))) {
                $p = self::get('re_properties/' . $r['propertyId']) ?: [];
                $rows[$id]['property'] = ['title' => (string)($p['title'] ?? ''), 'city' => (string)($p['city'] ?? ''),
                    'photo' => (string)(is_array($p['photos'] ?? null) && $p['photos'] ? reset($p['photos']) : ''), 'published' => ($p['status'] ?? '') === 'published'];
            }
            if (($r['kind'] ?? '') === 'estimate' && preg_match(self::DOC_ID, (string)($r['agencyId'] ?? ''))) {
                $rows[$id]['agencyName'] = (string)((self::get('re_agencies/' . $r['agencyId']) ?: [])['name'] ?? '');   // the paid estimate's agency
            }
        }
        uasort($rows, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $rows;
    }

    /* ------------------------------------------------------------ writing */

    /**
     * A customer's request on a published property: kind visit / rent / buy (as the property allows), a message, two
     * preferred visit slots (dates from today), an offered price for a purchase. One open request per kind and property.
     * Returns the new request id; RuntimeException with the reason otherwise.
     */
    public static function request($propertyId, $customerId, $kind, array $in)
    {
        $d = self::property($propertyId);
        $p = $d['property'];
        if (!in_array($kind, self::kindsFor($p), true)) {
            throw new \RuntimeException(trans('lang.re_request_kind_refused'));
        }
        if (!preg_match(self::DOC_ID, (string)$customerId)) {
            throw new \RuntimeException(trans('lang.re_sign_in_needed'));
        }
        if (in_array($customerId, [(string)($p['ownerId'] ?? ''), (string)($p['agentId'] ?? '')], true)) {
            throw new \RuntimeException(trans('lang.re_request_own'));
        }
        foreach (EventShop::query('re_requests', ['clientId' => $customerId, 'propertyId' => $propertyId], 100) as $r) {
            if (($r['kind'] ?? '') === $kind && in_array($r['status'] ?? '', self::OPEN, true)) {
                throw new \RuntimeException(trans('lang.re_request_already'));
            }
        }
        $message = mb_substr(trim((string)($in['message'] ?? '')), 0, 1000);
        $slots = [];
        $today = (new \DateTimeImmutable('now', new \DateTimeZone(config('app.timezone'))))->format('Y-m-d');
        foreach (array_slice((array)($in['slots'] ?? []), 0, 2) as $s) {
            $date = (string)($s['date'] ?? '');
            $time = (string)($s['time'] ?? '');
            if ($date === '' && $time === '') {
                continue;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $today || ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time))) {
                throw new \RuntimeException(trans('lang.re_request_bad_slot'));
            }
            $slots[] = ['date' => $date, 'time' => $time];
        }
        if ($kind === 'visit' && !$slots) {
            throw new \RuntimeException(trans('lang.re_request_slot_needed'));
        }
        $offered = null;
        if ($kind === 'buy' && trim((string)($in['offeredPrice'] ?? '')) !== '') {
            $v = str_replace([' ', ','], '', (string)$in['offeredPrice']);
            if (!is_numeric($v) || (float)$v <= 0 || (float)$v > 1e13) {
                throw new \RuntimeException(trans('lang.re_request_bad_price'));
            }
            $offered = self::decimals($d['currency']) === 0 ? (int)round((float)$v) : round((float)$v, 2);
        }
        $id = 'rer_' . (int)round(microtime(true) * 1000) . '_' . self::random(10);
        $doc = [
            'id' => $id,
            'kind' => $kind,
            'propertyId' => $propertyId,
            'sectionId' => (string)($p['sectionId'] ?? ''),
            'regionId' => (string)($p['regionId'] ?? ''),
            'currency' => $d['currency'],
            'clientId' => $customerId,
            'ownerId' => (string)($p['ownerId'] ?? ''),
            'agencyId' => (string)($p['agencyId'] ?? ''),
            'agentId' => (string)($p['agentId'] ?? ''),
            'message' => $message,
            'preferredSlots' => $slots,
            'offeredPrice' => $offered,
            'status' => 'new',
            'source' => 'website',
        ];
        $r = self::http()->post(self::base() . ':commit', ['writes' => [[
            'update' => ['name' => self::name('re_requests/' . $id), 'fields' => array_map([self::class, 'encode'], $doc)],
            'currentDocument' => ['exists' => false],
            'updateTransforms' => [['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME'],
                ['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME']],
        ]]]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.re_request_failed'));
        }
        return $id;
    }

    /** The customer cancels one of their own requests while it is still "new". */
    public static function cancel($requestId, $customerId)
    {
        if (!preg_match(self::REQUEST_ID, (string)$requestId)) {
            throw new \RuntimeException(trans('lang.re_request_unknown'));
        }
        $r = self::get('re_requests/' . $requestId);
        if (!$r || ($r['clientId'] ?? '') !== (string)$customerId) {
            throw new \RuntimeException(trans('lang.re_request_unknown'));
        }
        if (($r['status'] ?? '') !== 'new' || ($r['kind'] ?? '') === 'estimate') {
            // a paid estimate is not cancelled: the agency answers it, or the client is refunded (user, 9 Dec)
            throw new \RuntimeException(trans('lang.re_request_cannot_cancel'));
        }
        $res = self::http()->post(self::base() . ':commit', ['writes' => [[
            'update' => ['name' => self::name('re_requests/' . $requestId), 'fields' => ['status' => self::encode('cancelled')]],
            'updateMask' => ['fieldPaths' => ['status']],
            'currentDocument' => ['exists' => true],
            'updateTransforms' => [['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME'],
                ['fieldPath' => 'cancelledAt', 'setToServerValue' => 'REQUEST_TIME']],
        ]]]);
        if (!$res->successful()) {
            throw new \RuntimeException(trans('lang.re_request_failed'));
        }
    }

    /* ------------------------------------------------------------ helpers */

    public static function ts($v)
    {
        return $v instanceof \DateTimeInterface ? $v->getTimestamp() : 0;
    }

    /** A price for display, in the region's currency (no decimals for XAF, XOF, GNF, RWF). */
    public static function price($v, array $currencyData, $code)
    {
        if (!is_numeric($v)) {
            return '';
        }
        return !empty($currencyData['symbol']) ? formatCurrency($v, $currencyData) : number_format((float)$v, self::decimals($code)) . ' ' . $code;
    }
}
