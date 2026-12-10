<?php

namespace App\Services;

/**
 * Spideli Real Estate RE6 on the website (client's answers 10 Dec, D18 / D19; user 10 Dec, D34-D36; spec R12): construction
 * projects and their pre-sale units. A visitor sees the public projects of the Real Estate section; a signed-in customer asks
 * to reserve an available unit; the agency (or the owner) confirms it in the Store panel and records the deposit paid to it
 * outside Spideli (D19). Nothing is paid here.
 *
 * D35: public = title, place, description, photos, overall progress, expected completion, status and the units; never the
 * budget, the spending, the stages' notes or the updates (those collections are not read here).
 * D36 / admin: a project is public when not cancelled, not hidden by the admin and, for an agency's project for an owner,
 * accepted by that owner (the admin's RealEstateProject::isPublic, the Store's RealEstateProjects).
 *
 *   re_projects/{id}        read: the public fields only
 *   re_presale_units/{id}   projectId, typeId, title, area, bedrooms, price, currency, status available | reserved | sold
 *   re_reservations/{id}    created here: rsv_…, status "requested"; the customer may cancel a "requested" one
 */
class RealEstateProjectShop extends RealEstateRentShop
{
    const DOC_ID = '/^[A-Za-z0-9_-]{1,64}$/';
    const RESERVATION_ID = '/^rsv_[0-9]+_[a-z0-9]{10}$/';
    const PHOTO = '#^https://firebasestorage\.googleapis\.com/[^\s"<>]+$#';
    const STATUSES = ['active', 'completed', 'cancelled'];
    const UNIT_STATUSES = ['available', 'reserved', 'sold'];
    const RESERVATION_STATUSES = ['requested', 'confirmed', 'refused', 'cancelled'];
    const OPEN = ['requested', 'confirmed'];

    /* ------------------------------------------------------------ the rules (same as the admin and the Store) */

    public static function state(array $p)
    {
        return in_array($p['status'] ?? '', self::STATUSES, true) ? $p['status'] : 'active';
    }

    public static function ownerState(array $p)
    {
        if ((string)($p['ownerId'] ?? '') === '' || (string)($p['agencyId'] ?? '') === '') {
            return '';
        }
        return in_array($p['ownerStatus'] ?? '', ['pending', 'accepted', 'refused'], true) ? $p['ownerStatus'] : 'pending';
    }

    public static function isPublic(array $p)
    {
        $o = self::ownerState($p);
        return self::state($p) !== 'cancelled' && empty($p['hidden']) && ($o === '' || $o === 'accepted');
    }

    public static function unitState(array $u)
    {
        return in_array($u['status'] ?? '', self::UNIT_STATUSES, true) ? $u['status'] : 'available';
    }

    /** Only what spideli.com may show of a project (D35). */
    public static function publicFields(array $p, $id)
    {
        return [
            'id' => $id,
            'title' => (string)($p['title'] ?? ''),
            'city' => (string)($p['city'] ?? ''),
            'address' => is_string($p['address'] ?? null) ? $p['address'] : '',
            'description' => (string)($p['description'] ?? ''),
            'photos' => self::publicPhotos($p['photos'] ?? []),
            'progress' => max(0, min(100, (int)($p['progress'] ?? 0))),
            'expectedEnd' => is_string($p['expectedEnd'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $p['expectedEnd']) ? $p['expectedEnd'] : '',
            'status' => self::state($p),
            'currency' => strtoupper((string)($p['currency'] ?? '')),
            'sectionId' => (string)($p['sectionId'] ?? ''),
            'regionId' => (string)($p['regionId'] ?? ''),
            'agencyId' => (string)($p['agencyId'] ?? ''),
            'ownerId' => (string)($p['ownerId'] ?? ''),
            'createdAt' => $p['createdAt'] ?? null,
        ];
    }

    public static function publicPhotos($list)
    {
        return array_values(array_filter((array)$list, function ($u) { return is_string($u) && preg_match(self::PHOTO, $u); }));
    }

    /* ------------------------------------------------------------ reading */

    /**
     * The public projects of a Real Estate section, in progress first then the latest, each with its units' summary:
     * [id => public fields + units {available, total, from (lowest available price)}].
     */
    public static function projects($sectionId)
    {
        if (!preg_match(self::DOC_ID, (string)$sectionId)) {
            return [];
        }
        $rows = [];
        foreach (EventShop::query('re_projects', ['sectionId' => $sectionId], 1000) as $id => $p) {
            if (self::isPublic($p)) {
                $rows[$id] = self::publicFields($p, $id) + ['units' => ['available' => 0, 'total' => 0, 'from' => null]];
            }
        }
        if ($rows) {
            foreach (EventShop::query('re_presale_units', ['sectionId' => $sectionId], 5000) as $u) {
                $pid = (string)($u['projectId'] ?? '');
                if (!isset($rows[$pid])) {
                    continue;
                }
                $rows[$pid]['units']['total']++;
                if (self::unitState($u) === 'available') {
                    $rows[$pid]['units']['available']++;
                    if (is_numeric($u['price'] ?? null) && ($rows[$pid]['units']['from'] === null || (float)$u['price'] < $rows[$pid]['units']['from'])) {
                        $rows[$pid]['units']['from'] = (float)$u['price'];
                    }
                }
            }
        }
        uasort($rows, function ($a, $b) {
            return ((int)($b['status'] === 'active')) <=> ((int)($a['status'] === 'active'))
                ?: RealEstateShop::ts($b['createdAt']) <=> RealEstateShop::ts($a['createdAt']);
        });
        return $rows;
    }

    /**
     * A public project's page: [project (public fields), manager {kind agency|owner, name, logo, verified}, units [id => unit],
     * types, currency, currencyData], or a RuntimeException.
     */
    public static function project($id)
    {
        if (!preg_match(self::DOC_ID, (string)$id)) {
            throw new \RuntimeException(trans('lang.rps_unavailable'));
        }
        $raw = self::get('re_projects/' . $id);
        if (!$raw || !self::isPublic($raw)) {
            throw new \RuntimeException(trans('lang.rps_unavailable'));
        }
        $p = self::publicFields($raw, $id);
        $manager = ['kind' => 'owner', 'name' => '', 'logo' => '', 'verified' => false];
        if (preg_match(self::DOC_ID, $p['agencyId'])) {
            $a = self::get('re_agencies/' . $p['agencyId']) ?: [];
            $manager = ['kind' => 'agency', 'name' => (string)($a['name'] ?? ''), 'logo' => (string)($a['logo'] ?? ''), 'verified' => ($a['isDocumentVerify'] ?? false) === true];
        } elseif (preg_match(self::DOC_ID, $p['ownerId'])) {
            $o = self::get('users/' . $p['ownerId']) ?: [];
            // privacy: the owner's first name only, never the contact details
            $manager['name'] = trim((string)($o['firstName'] ?? ''));
            $manager['verified'] = ($o['isDocumentVerify'] ?? false) === true || ($o['isAutoVerify'] ?? false) === true;
        }
        $units = EventShop::query('re_presale_units', ['projectId' => $id], 1000);
        uasort($units, function ($a, $b) { return strnatcasecmp((string)($a['title'] ?? ''), (string)($b['title'] ?? '')); });
        $code = $p['currency'];
        $currency = null;
        if (preg_match(self::DOC_ID, $p['regionId'])) {
            $region = self::get('regions/' . $p['regionId']);
            $currency = $region && !empty($region['currencyId']) ? self::get('currencies/' . $region['currencyId']) : null;
            $code = strtoupper((string)($currency['code'] ?? $code));
        }
        return ['project' => $p, 'manager' => $manager, 'units' => $units, 'types' => RealEstateShop::types(), 'currency' => $code,
            'currencyData' => ($currency ?: []) + ['decimal_degits' => self::decimals($code)]];
    }

    /** The customer's reservations, latest first, with the unit and the project: [id => reservation]. */
    public static function myReservations($customerId)
    {
        if (!preg_match(self::DOC_ID, (string)$customerId)) {
            return [];
        }
        $rows = EventShop::query('re_reservations', ['clientId' => (string)$customerId], 500);
        foreach ($rows as $id => $r) {
            $u = preg_match(self::DOC_ID, (string)($r['unitId'] ?? '')) ? (self::get('re_presale_units/' . $r['unitId']) ?: []) : [];
            $p = preg_match(self::DOC_ID, (string)($r['projectId'] ?? '')) ? (self::get('re_projects/' . $r['projectId']) ?: []) : [];
            $rows[$id]['unit'] = ['title' => (string)($u['title'] ?? ''), 'price' => $u['price'] ?? null, 'currency' => strtoupper((string)($u['currency'] ?? ($r['currency'] ?? '')))];
            $rows[$id]['project'] = ['title' => (string)($p['title'] ?? ''), 'city' => (string)($p['city'] ?? ''), 'photo' => (string)(self::publicPhotos($p['photos'] ?? [])[0] ?? ''),
                'public' => $p ? self::isPublic($p) : false];
            $rows[$id]['currency'] = $rows[$id]['unit']['currency'];
        }
        uasort($rows, function ($a, $b) { return RealEstateShop::ts($b['createdAt'] ?? null) <=> RealEstateShop::ts($a['createdAt'] ?? null); });
        return $rows;
    }

    /* ------------------------------------------------------------ writing */

    /**
     * A customer asks to reserve an available unit of a public project in progress (D34). Not the project's owner nor one
     * of its agency's people; one open request per customer and unit. Returns the new reservation id.
     */
    public static function reserve($projectId, $unitId, $customerId, $message)
    {
        if (!preg_match(self::DOC_ID, (string)$customerId)) {
            throw new \RuntimeException(trans('lang.re_sign_in_needed'));
        }
        $d = self::project($projectId);
        $p = $d['project'];
        if ($p['status'] !== 'active') {
            throw new \RuntimeException(trans('lang.rps_closed'));
        }
        $u = is_string($unitId) && isset($d['units'][$unitId]) ? $d['units'][$unitId] : null;
        if (!$u) {
            throw new \RuntimeException(trans('lang.rps_choose_unit'));
        }
        if (self::unitState($u) !== 'available') {
            throw new \RuntimeException(trans('lang.rps_unit_taken'));
        }
        $me = self::get('users/' . $customerId) ?: [];
        $agency = $p['agencyId'] !== '' ? (self::get('re_agencies/' . $p['agencyId']) ?: []) : [];
        if ($customerId === $p['ownerId'] || ($p['agencyId'] !== '' && ((string)($me['agencyId'] ?? '') === $p['agencyId'] || (string)($agency['authorId'] ?? '') === $customerId))) {
            throw new \RuntimeException(trans('lang.rps_own'));
        }
        foreach (EventShop::query('re_reservations', ['clientId' => $customerId, 'unitId' => $unitId], 50) as $r) {
            if (in_array($r['status'] ?? '', self::OPEN, true)) {
                throw new \RuntimeException(trans('lang.rps_already'));
            }
        }
        $id = 'rsv_' . (int)round(microtime(true) * 1000) . '_' . self::random(10);
        $doc = [
            'id' => $id,
            'unitId' => $unitId,
            'unitTitle' => (string)($u['title'] ?? ''),
            'projectId' => $projectId,
            'projectTitle' => $p['title'],
            'agencyId' => $p['agencyId'],
            'ownerId' => $p['ownerId'],
            'sectionId' => $p['sectionId'],
            'regionId' => $p['regionId'],
            'price' => $u['price'] ?? null,
            'currency' => strtoupper((string)($u['currency'] ?? $d['currency'])),
            'clientId' => $customerId,
            'clientName' => trim((string)($me['firstName'] ?? '') . ' ' . (string)($me['lastName'] ?? '')),
            'message' => mb_substr(trim((string)$message), 0, 1000),
            'status' => 'requested',
            'deposit' => null,
            'answer' => '',
            'source' => 'website',
        ];
        $r = self::http()->post(self::base() . ':commit', ['writes' => [[
            'update' => ['name' => self::name('re_reservations/' . $id), 'fields' => array_map([self::class, 'encode'], $doc)],
            'currentDocument' => ['exists' => false],
            'updateTransforms' => [['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME'],
                ['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME']],
        ]]]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.re_request_failed'));
        }
        return $id;
    }

    /** The customer cancels their own reservation request while it is still "requested" (a confirmed one: the agency cancels it). */
    public static function cancel($reservationId, $customerId)
    {
        if (!preg_match(self::RESERVATION_ID, (string)$reservationId)) {
            throw new \RuntimeException(trans('lang.re_request_unknown'));
        }
        $path = 're_reservations/' . $reservationId;
        self::transact(function ($read) use ($path, $customerId) {
            $r = $read([$path])[$path];
            if (!$r || ($r['clientId'] ?? '') !== (string)$customerId) {
                throw new \RuntimeException(trans('lang.re_request_unknown'));
            }
            if (($r['status'] ?? '') !== 'requested') {
                throw new \RuntimeException(trans('lang.re_request_cannot_cancel'));
            }
            return ['result' => true, 'writes' => [self::update($path, ['status' => 'cancelled', 'answer' => '', 'cancelledBy' => 'client'], ['updatedAt', 'cancelledAt'])]];
        });
    }
}
