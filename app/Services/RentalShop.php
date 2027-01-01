<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Car Rental marketplace, WEBSITE step (client's point 79, answers 28 Dec 2026; decisions R1-R14 in the admin's
 * docs/CAR-RENTAL-PLAN.md). It replaces the old Rental service pages (type + package). What a customer does on spideli.com in a
 * Rental section:
 *
 *  - search(): the published vehicles (approved by Spideli, on offer, their owner approved and switched on) of the section and
 *    the customer's region, free on the dates asked (no blocked day, no open booking), filtered (with / without driver, type,
 *    gearbox, fuel, seats, max price) and sorted by price, distance or newest (R6);
 *  - a vehicle's page: photos, features, prices, the next 60 days' calendar, the reviews (R13);
 *  - book (R7): with or without driver (R1), by the day or the hour, the purpose and the destination, the driving licence for
 *    self-drive, delivery for the owner's fee (R9), the deposit for self-drive (R11). Paid at once by Spideli wallet or the
 *    region's #92 gateways (flow "car_rental", checkout rental_checkouts/{rck_...}) and HELD by Spideli (R10). On completion,
 *    ONE transaction: the vehicle and its owner read again, each day of the rental checked (blocks, and the day locks
 *    rental_taken/{listingId}_{Ymd} of open bookings) and locked, the booking rental_bookings/{RNT-XXXXXX} written "requested"
 *    with its answer time (R8; "accepted" at once with instant booking); a payment made at a gateway for days taken meanwhile
 *    goes back to the customer's wallet;
 *  - My car rentals: the bookings, cancel before pick-up (R12: free until the region's hours, else one day / hour kept for the
 *    owner, applied by the admin's job), pay the extras the owner added (R14), review after the return (R13).
 * The money after the payment (refunds, the owner's share, the deposit) is moved only by the admin's job (rental:market).
 */
class RentalShop extends CommoditiesShop
{
    const FLAG = 'rental-service';
    const SERVICE = 'Rental Service';
    const FLOW = 'car_rental';
    const CHECKOUT_ID = '/^rck_[0-9]+_[a-z0-9]{10}$/';
    const CODE = '/^RNT-[A-Z0-9]{6}$/';
    const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const PURPOSES = ['personal', 'business', 'event', 'airport', 'moving', 'tourism', 'other'];
    const GEARBOXES = ['automatic', 'manual'];
    const FUELS = ['petrol', 'diesel', 'hybrid', 'electric', 'gas'];
    const STATES = ['requested', 'accepted', 'refused', 'expired', 'cancelled', 'picked_up', 'returned', 'disputed', 'completed'];
    const OPEN = ['requested', 'accepted', 'picked_up', 'returned', 'disputed'];
    const MAX_DAYS = 60;
    const MAX_HOURS = 72;
    const MAX_AHEAD_DAYS = 180;

    /* ------------------------------------------------------------ section, settings, time zone */

    public static function section($sectionId)
    {
        $s = preg_match(self::DOC, (string)$sectionId) ? self::get('sections/' . $sectionId) : null;
        return $s && ($s['serviceTypeFlag'] ?? '') === self::FLAG && ($s['isActive'] ?? true) !== false ? $s + ['id' => (string)$sectionId] : null;
    }

    /** The region's Car Rental settings (as the admin's App\Helpers\Rental::clean). */
    public static function settings($regionId)
    {
        $s = preg_match(self::DOC, (string)$regionId) ? (self::get('rental_settings/' . $regionId) ?: []) : [];
        $int = function ($k, $min, $max, $def) use ($s) { return is_numeric($s[$k] ?? null) ? max($min, min($max, (int)$s[$k])) : $def; };
        return ['acceptMinutes' => $int('acceptMinutes', 5, 2880, 120), 'freeCancelHours' => $int('freeCancelHours', 0, 720, 48),
            'damageHours' => $int('damageHours', 1, 168, 24), 'hourMin' => $int('hourMin', 1, 24, 2)];
    }

    /** The region's time zone (its country's), else the site's. */
    public static function zone($regionId)
    {
        $tz = (string)config('app.timezone');
        try {
            $r = preg_match(self::DOC, (string)$regionId) ? (self::get('regions/' . $regionId) ?: []) : [];
            $cc = strtoupper((string)($r['countryCode'] ?? ''));
            $zones = preg_match('/^[A-Z]{2}$/', $cc) ? \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $cc) : [];
            $tz = $zones[0] ?? $tz;
        } catch (\Throwable $e) {
        }
        return new \DateTimeZone($tz);
    }

    /* ------------------------------------------------------------ vehicles */

    /** The vehicle's owner is approved and switched on: [ok, owner uid (paid / told), company or null]. */
    public static function ownerOf(array $l)
    {
        if (($l['ownerType'] ?? '') === 'company') {
            $c = preg_match(self::DOC, (string)($l['companyId'] ?? '')) ? self::get('rental_companies/' . $l['companyId']) : null;
            $ok = $c && ($c['isActive'] ?? true) !== false && ($c['verification']['status'] ?? '') === 'approved' && ($c['isDocumentVerify'] ?? false) === true;
            return [$ok, (string)($c['authorId'] ?? ''), $c];
        }
        $u = preg_match(self::DOC, (string)($l['ownerId'] ?? '')) ? self::get('users/' . $l['ownerId']) : null;
        return [$u && ($u['active'] ?? true) !== false && ($u['role'] ?? '') === 'driver', (string)($l['ownerId'] ?? ''), null];
    }

    /** A vehicle customers may book: published by Spideli and on offer (its owner is checked by ownerOf). */
    public static function onOffer(array $l = null)
    {
        return $l && ($l['status'] ?? '') === 'approved' && ($l['active'] ?? true) !== false;
    }

    public static function listing($id)
    {
        $l = preg_match(self::DOC, (string)$id) ? self::get('rental_listings/' . $id) : null;
        return $l ? $l + ['id' => (string)$id] : null;
    }

    public static function vehicleName(array $l)
    {
        $n = trim((string)($l['makeName'] ?? '') . ' ' . (string)($l['modelName'] ?? ''));
        return trim($n . (!empty($l['year']) ? ' (' . $l['year'] . ')' : '')) ?: (string)($l['id'] ?? '');
    }

    /** The price per day for the chosen offer, or null when not offered. */
    public static function dayPrice(array $l, $withDriver)
    {
        $p = $withDriver ? ($l['prices']['dayWithDriver'] ?? null) : ($l['prices']['dayNoDriver'] ?? null);
        $on = $withDriver ? !empty($l['withDriver']) : !empty($l['withoutDriver']);
        return $on && is_numeric($p) && (float)$p > 0 ? (float)$p : null;
    }

    public static function hourPrice(array $l)
    {
        $p = $l['prices']['hour'] ?? null;
        return is_numeric($p) && (float)$p > 0 ? (float)$p : null;
    }

    /** The lowest price per day shown on a card. */
    public static function fromPrice(array $l)
    {
        $p = array_filter([self::dayPrice($l, false), self::dayPrice($l, true)]);
        return $p ? min($p) : null;
    }

    /** The local days [Y-m-d] a rental [start, end) touches, in the zone. */
    public static function days(\DateTimeInterface $start, \DateTimeInterface $end, \DateTimeZone $zone)
    {
        $out = [];
        $d = \DateTimeImmutable::createFromInterface($start)->setTimezone($zone)->setTime(0, 0);
        $last = \DateTimeImmutable::createFromInterface($end)->setTimezone($zone)->modify('-1 second');
        for ($i = 0; $i < 400 && $d <= $last; $i++, $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }
        return $out;
    }

    /** The days taken on a vehicle: ['Y-m-d' => 'blocked' | 'booked'], from its blocks and its open bookings. */
    public static function takenDays($listingId, \DateTimeZone $zone)
    {
        $out = [];
        foreach (EventShop::query('rental_blocks', ['listingId' => (string)$listingId], 2000) as $b) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['date'] ?? ''))) {
                $out[$b['date']] = 'blocked';
            }
        }
        foreach (EventShop::query('rental_bookings', ['listingId' => (string)$listingId], 2000) as $b) {
            if (in_array($b['status'] ?? '', self::OPEN, true) && ($b['startAt'] ?? null) instanceof \DateTimeInterface && ($b['endAt'] ?? null) instanceof \DateTimeInterface) {
                foreach (self::days($b['startAt'], $b['endAt'], $zone) as $d) {
                    $out[$d] = 'booked';
                }
            }
        }
        return $out;
    }

    /**
     * The section's published vehicles in the region (when known), free on [from, to) when given, filtered and sorted:
     * [id => listing + ['owner' => [ok, uid, company], 'distance' => km|null]].
     */
    public static function search($sectionId, $regionId, array $f, \DateTimeInterface $from = null, \DateTimeInterface $to = null, array $near = null)
    {
        $out = [];
        $owners = [];
        foreach (EventShop::query('rental_listings', ['sectionId' => (string)$sectionId, 'status' => 'approved'], 2000) as $id => $l) {
            $l['id'] = $id;
            if (!self::onOffer($l) || ($regionId && ($l['regionId'] ?? '') !== $regionId)) {
                continue;
            }
            $key = ($l['ownerType'] ?? '') . ':' . (($l['ownerType'] ?? '') === 'company' ? ($l['companyId'] ?? '') : ($l['ownerId'] ?? ''));
            $owners[$key] = $owners[$key] ?? self::ownerOf($l);
            if (!$owners[$key][0]) {
                continue;
            }
            if (($f['driver'] ?? '') === 'without' && self::dayPrice($l, false) === null || ($f['driver'] ?? '') === 'with' && self::dayPrice($l, true) === null) {
                continue;
            }
            if (!empty($f['type']) && ($l['vehicleTypeId'] ?? '') !== $f['type'] || !empty($f['gearbox']) && ($l['gearbox'] ?? '') !== $f['gearbox']
                || !empty($f['fuel']) && ($l['fuel'] ?? '') !== $f['fuel'] || !empty($f['seats']) && (int)($l['seats'] ?? 0) < (int)$f['seats']) {
                continue;
            }
            $price = ($f['driver'] ?? '') === 'with' ? self::dayPrice($l, true) : (($f['driver'] ?? '') === 'without' ? self::dayPrice($l, false) : self::fromPrice($l));
            if (!empty($f['maxPrice']) && ($price === null || $price > (float)$f['maxPrice'])) {
                continue;
            }
            if (!empty($f['city']) && !self::same((string)($l['location']['city'] ?? ''), (string)$f['city']) && stripos(\App\Support\SearchText::norm((string)($l['location']['address'] ?? '')), \App\Support\SearchText::norm((string)$f['city'])) === false) {
                continue;
            }
            $l['owner'] = $owners[$key];
            $l['price'] = $price;
            $l['distance'] = $near && is_numeric($l['location']['latitude'] ?? null) && is_numeric($l['location']['longitude'] ?? null)
                ? self::km($near[0], $near[1], (float)$l['location']['latitude'], (float)$l['location']['longitude']) : null;
            $out[$id] = $l;
        }
        if ($from && $to && $out) {
            $zone = self::zone($regionId ?: (string)(reset($out)['regionId'] ?? ''));
            $want = array_flip(self::days($from, $to, $zone));
            if (count($want) <= 31) {
                foreach (array_keys($want) as $day) {
                    foreach (EventShop::query('rental_blocks', ['date' => $day], 5000) as $b) {
                        unset($out[(string)($b['listingId'] ?? '')]);
                    }
                }
            }
            foreach (EventShop::query('rental_bookings', ['sectionId' => (string)$sectionId], 5000) as $b) {
                $lid = (string)($b['listingId'] ?? '');
                if (isset($out[$lid]) && in_array($b['status'] ?? '', self::OPEN, true) && ($b['startAt'] ?? null) instanceof \DateTimeInterface
                    && ($b['endAt'] ?? null) instanceof \DateTimeInterface && $b['startAt'] < $to && $b['endAt'] > $from) {
                    unset($out[$lid]);
                }
            }
        }
        $sort = $f['sort'] ?? 'price';
        uasort($out, function ($a, $b) use ($sort) {
            if ($sort === 'distance') {
                return ($a['distance'] ?? INF) <=> ($b['distance'] ?? INF);
            }
            if ($sort === 'newest') {
                return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null);
            }
            return ($a['price'] ?? INF) <=> ($b['price'] ?? INF);
        });
        return $out;
    }

    public static function same($a, $b)
    {
        return \App\Support\SearchText::norm((string)$a) === \App\Support\SearchText::norm((string)$b);
    }

    public static function km($lat1, $lng1, $lat2, $lng2)
    {
        $r = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }

    /** The admin's lists: [types [id => name], features [id => name], cities of the published vehicles]. */
    public static function lists($sectionId)
    {
        $types = $features = $cities = [];
        foreach (EventShop::query('rental_vehicle_type', [], 200) as $id => $t) {
            $types[$id] = (string)($t['name'] ?? $id);
        }
        asort($types);
        foreach (EventShop::query('rental_features', [], 500) as $id => $x) {
            if (($x['active'] ?? true) !== false) {
                $features[$id] = (string)($x['name'] ?? $id);
            }
        }
        foreach (EventShop::query('rental_listings', ['sectionId' => (string)$sectionId, 'status' => 'approved'], 2000) as $l) {
            $c = trim((string)($l['location']['city'] ?? ''));
            if ($c !== '') {
                $cities[\App\Support\SearchText::norm($c)] = $c;
            }
        }
        asort($cities);
        return [$types, $features, array_values($cities)];
    }

    public static function reviews($listingId)
    {
        $out = [];
        foreach (EventShop::query('rental_bookings', ['listingId' => (string)$listingId], 2000) as $b) {
            if (is_numeric($b['review']['rating'] ?? null)) {
                $out[] = $b['review'] + ['name' => trim(explode(' ', (string)($b['customerName'] ?? ''))[0] ?? '')];
            }
        }
        usort($out, function ($a, $b) { return self::ts($b['at'] ?? null) <=> self::ts($a['at'] ?? null); });
        return array_slice($out, 0, 20);
    }

    /* ------------------------------------------------------------ the offer (R1, R7, R9, R11) */

    /**
     * What a booking costs, checked against the vehicle (read now). $in: withDriver (bool), unit day|hour, date (Y-m-d), time
     * (HH:MM) in the region's zone, days | hours, purpose, destination, licence (a Firebase Storage link, self-drive), delivery,
     * deliveryAddress. Returns the offer, or throws a RuntimeException with the message to show.
     */
    public static function quote($listingId, array $in, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $l = self::listing($listingId);
        if (!self::onOffer($l)) {
            throw new \RuntimeException(trans('lang.rmw_not_available'));
        }
        [$ownerOk, $ownerUid, $company] = self::ownerOf($l);
        if (!$ownerOk || $ownerUid === '') {
            throw new \RuntimeException(trans('lang.rmw_not_available'));
        }
        $settings = self::settings((string)($l['regionId'] ?? ''));
        $zone = self::zone((string)($l['regionId'] ?? ''));
        $withDriver = !empty($in['withDriver']);
        $unit = ($in['unit'] ?? 'day') === 'hour' ? 'hour' : 'day';
        $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['date'] ?? '')) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($in['time'] ?? ''))
            ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $in['date'] . ' ' . $in['time'], $zone) : false;
        if (!$start || $start < \DateTimeImmutable::createFromInterface($now)->modify('+1 hour') || $start > \DateTimeImmutable::createFromInterface($now)->modify('+' . self::MAX_AHEAD_DAYS . ' days')) {
            throw new \RuntimeException(trans('lang.rmw_err_start', ['n' => self::MAX_AHEAD_DAYS]));
        }
        if ($unit === 'day') {
            $units = (int)($in['days'] ?? 0);
            $unitPrice = self::dayPrice($l, $withDriver);
            if ($unitPrice === null) {
                throw new \RuntimeException(trans('lang.rmw_err_offer'));
            }
            if ($units < 1 || $units > self::MAX_DAYS) {
                throw new \RuntimeException(trans('lang.rmw_err_days', ['n' => self::MAX_DAYS]));
            }
            $end = $start->modify('+' . ($units * 24) . ' hours');
        } else {
            $units = (int)($in['hours'] ?? 0);
            $unitPrice = self::hourPrice($l);
            $min = max((int)$settings['hourMin'], (int)($l['prices']['hourMin'] ?? 0));
            if ($unitPrice === null || ($withDriver ? empty($l['withDriver']) : empty($l['withoutDriver']))) {
                throw new \RuntimeException(trans('lang.rmw_err_offer'));
            }
            if ($units < $min || $units > self::MAX_HOURS) {
                throw new \RuntimeException(trans('lang.rmw_err_hours', ['min' => $min, 'max' => self::MAX_HOURS]));
            }
            $end = $start->modify('+' . $units . ' hours');
        }
        $purpose = (string)($in['purpose'] ?? '');
        $destination = mb_substr(trim((string)($in['destination'] ?? '')), 0, 200);
        if (!in_array($purpose, self::PURPOSES, true) || $destination === '') {
            throw new \RuntimeException(trans('lang.rmw_err_purpose'));
        }
        $licence = '';
        if (!$withDriver) {
            $licence = trim((string)($in['licence'] ?? ''));
            if ($licence === '' || strlen($licence) > 1000 || !preg_match('#^https://firebasestorage\.googleapis\.com/#', $licence)) {
                throw new \RuntimeException(trans('lang.rmw_err_licence'));
            }
        }
        $delivery = !empty($in['delivery']) && !empty($l['delivery']);
        $deliveryAddress = $delivery ? mb_substr(trim((string)($in['deliveryAddress'] ?? '')), 0, 300) : '';
        if ($delivery && $deliveryAddress === '') {
            throw new \RuntimeException(trans('lang.rmw_err_delivery'));
        }
        [$code, $cur] = self::currencyOf((string)($l['regionId'] ?? ''));
        $d = self::decimals($code);
        $price = round($unitPrice * $units, $d);
        $deliveryFee = $delivery && is_numeric($l['prices']['deliveryFee'] ?? null) ? round((float)$l['prices']['deliveryFee'], $d) : 0;
        $deposit = !$withDriver && is_numeric($l['prices']['deposit'] ?? null) ? round((float)$l['prices']['deposit'], $d) : 0;   // P2: self-drive only
        $total = round($price + $deliveryFee, $d);
        return ['listing' => $l, 'ownerUid' => $ownerUid, 'company' => $company, 'settings' => $settings, 'zone' => $zone, 'withDriver' => $withDriver, 'unit' => $unit,
            'units' => $units, 'unitPrice' => $unitPrice, 'price' => $price, 'deliveryFee' => $deliveryFee, 'total' => $total, 'deposit' => $deposit,
            'amount' => round($total + $deposit, $d), 'startAt' => $start->setTimezone(new \DateTimeZone('UTC')), 'endAt' => $end->setTimezone(new \DateTimeZone('UTC')),
            'purpose' => $purpose, 'destination' => $destination, 'licence' => $licence, 'deliveryAddress' => $deliveryAddress,
            'currency' => $code, 'currencyData' => $cur, 'regionId' => (string)($l['regionId'] ?? ''), 'days' => self::days($start, $end, $zone)];
    }

    /* ------------------------------------------------------------ checkout */

    /**
     * Opens a booking checkout: ['checkoutId', 'redirect' => gateway url | null (wallet: complete it at once)]. $extra from the
     * app API (F110: source "app", requestId, appPayKeyHash): an app checkout never starts the gateway here (/app-pay/{id} does).
     */
    public static function bookCheckout($listingId, array $in, $uid, $method, array $extra = [])
    {
        $o = self::quote($listingId, $in);
        if ($o['ownerUid'] === (string)$uid) {
            throw new \RuntimeException(trans('lang.rmw_err_own'));
        }
        $taken = self::takenDays($listingId, $o['zone']);
        foreach ($o['days'] as $day) {
            if (isset($taken[$day])) {
                throw new \RuntimeException(trans('lang.rmw_err_taken', ['day' => $day]));
            }
        }
        $d = self::decimals($o['currency']);
        $fields = ['kind' => 'book', 'listingId' => (string)$listingId, 'withDriver' => $o['withDriver'], 'unit' => $o['unit'], 'units' => $o['units'],
            'unitPrice' => self::money($o['unitPrice'], $d), 'price' => self::money($o['price'], $d), 'deliveryFee' => self::money($o['deliveryFee'], $d),
            'total' => self::money($o['total'], $d), 'deposit' => self::money($o['deposit'], $d), 'amount' => self::money($o['amount'], $d),
            'startAt' => $o['startAt'], 'endAt' => $o['endAt'], 'days' => $o['days'], 'purpose' => $o['purpose'], 'destination' => $o['destination'],
            'licence' => $o['licence'], 'deliveryAddress' => $o['deliveryAddress'], 'sectionId' => (string)($o['listing']['sectionId'] ?? '')];
        return self::openCheckout($uid, $method, $o, $fields, 'Spideli car rental ' . self::vehicleName($o['listing']), $extra);
    }

    /** The extras the owner added and the customer has not paid (R14): one checkout for all of them. */
    public static function extrasCheckout($bookingId, $uid, $method, array $extra = [])
    {
        $b = self::booking($bookingId, $uid);
        if (!$b) {
            throw new \RuntimeException(trans('lang.rmw_unknown'));
        }
        [$ids, $sum] = self::unpaidExtras($b);
        if (!$ids) {
            throw new \RuntimeException(trans('lang.rmw_no_extras'));
        }
        [$code, $cur] = self::currencyOf((string)($b['regionId'] ?? ''));
        $o = ['currency' => $code, 'currencyData' => $cur, 'regionId' => (string)($b['regionId'] ?? '')];
        return self::openCheckout($uid, $method, $o, ['kind' => 'extras', 'bookingId' => (string)$bookingId, 'extraIds' => $ids,
            'amount' => self::money($sum, self::decimals($code)), 'listingId' => (string)($b['listingId'] ?? '')], 'Spideli car rental extras ' . $bookingId, $extra);
    }

    /** [ids, sum] of the extras not paid yet. */
    public static function unpaidExtras(array $b)
    {
        $ids = [];
        $sum = 0.0;
        foreach ((array)($b['extras'] ?? []) as $x) {
            if (is_array($x) && empty($x['paid']) && is_numeric($x['amount'] ?? null) && (float)$x['amount'] > 0) {
                $ids[] = (string)($x['id'] ?? '');
                $sum += (float)$x['amount'];
            }
        }
        return [$ids, $sum];
    }

    /** Creates rental_checkouts/{rck_...} and starts the gateway (null redirect for the wallet). */
    protected static function openCheckout($uid, $method, array $offer, array $fields, $reason, array $extra = [])
    {
        $methods = self::methods(['currency' => $offer['currency'], 'regionId' => $offer['regionId']]);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $customer = preg_match(self::DOC, (string)$uid) ? self::get('users/' . $uid) : null;
        if (!$customer) {
            throw new \RuntimeException(trans('lang.rmw_failed'));
        }
        $id = 'rck_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $name = trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? ''));
        $doc = $extra + $fields + ['id' => $id, 'customerId' => (string)$uid, 'customerName' => $name, 'method' => $method, 'currency' => $offer['currency'],
            'regionId' => $offer['regionId'], 'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website'];
        $r = self::http()->post(self::base() . '/rental_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.rmw_failed'));
        }
        if ($method === 'wallet' || ($doc['source'] ?? '') === 'app') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => $name, 'email' => (string)($customer['email'] ?? ''), 'phone' => (string)($customer['phoneNumber'] ?? '')];
        $ok = route('rmw.checkout.done', $id);
        $ko = route('rmw.checkout.failed', $id);
        $amount = (float)$fields['amount'];
        $cur = $offer['currency'];
        switch ($method) {
            case 'mycoolpay': $url = MyCoolPay::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'mypvit': $url = MyPVit::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'sebpay_cm': $url = Sebpay::start('cm', self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'sebpay_gn': $url = Sebpay::start('gn', self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'wave': $url = Wave::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'kratos': $url = KratosPay::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'pispi': $url = PiSpi::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            default: throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        return ['checkoutId' => $id, 'redirect' => $url];
    }

    public static function loadCheckoutOf($id, $uid)
    {
        $c = preg_match(self::CHECKOUT_ID, (string)$id) ? self::get('rental_checkouts/' . $id) : null;
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$uid) {
            throw new \RuntimeException(trans('lang.rmw_checkout_unknown'));
        }
        return $c;
    }

    public static function proof($gateway, array $query)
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

    public static function newCode()
    {
        return 'RNT-' . self::random(6, self::CODE_CHARS);
    }

    /** A whole document written (created or replaced), with no condition: the day locks (read in the same transaction). */
    protected static function put($path, array $fields)
    {
        return ['update' => ['name' => self::name($path), 'fields' => array_map([self::class, 'encode'], $fields)]];
    }

    /**
     * Completes a checkout once, in one transaction. Returns the checkout as it ends: "completed" (with bookingId) or
     * "refunded_full" (paid at a gateway, but the days were taken or the vehicle withdrawn meanwhile: the amount to the
     * customer's wallet).
     */
    public static function completeRental($id, $uid, array $paid = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $c = self::loadCheckoutOf($id, $uid);
        if (in_array($c['status'] ?? '', ['completed', 'refunded_full'], true)) {
            return $c;
        }
        $cur = (string)$c['currency'];
        $d = self::decimals($cur);
        $amount = round((float)$c['amount'], $d);
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $amount) > 0.001) {
                Log::warning('Car rental: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.rmw_checkout_expired'));
        }
        $reference = (string)($paid['reference'] ?? '');
        $isBook = ($c['kind'] ?? 'book') === 'book';
        // read outside the transaction (it does not change the money): the vehicle's owner and settings
        $listing = self::listing((string)($c['listingId'] ?? ''));
        $owner = $listing ? self::ownerOf($listing) : [false, '', null];
        $settings = $listing ? self::settings((string)($listing['regionId'] ?? '')) : self::settings('');
        $res = self::transact(function ($read) use ($id, $c, $uid, $cur, $d, $amount, $byWallet, $reference, $now, $isBook, $owner, $settings) {
            $lid = (string)($c['listingId'] ?? '');
            $paths = ['rental_checkouts/' . $id, 'users/' . $uid, 'rental_listings/' . $lid];
            $days = $isBook ? array_values((array)($c['days'] ?? [])) : [];
            foreach ($days as $day) {
                $paths[] = 'rental_blocks/' . $lid . '_' . str_replace('-', '', $day);
                $paths[] = 'rental_taken/' . $lid . '_' . str_replace('-', '', $day);
            }
            if (!$isBook) {
                $paths[] = 'rental_bookings/' . $c['bookingId'];
            }
            $docs = $read($paths);
            $now2 = $docs['rental_checkouts/' . $id];
            $customer = $docs['users/' . $uid];
            if (!$now2 || !$customer) {
                throw new \RuntimeException(trans('lang.rmw_checkout_unknown'));
            }
            if (in_array($now2['status'] ?? '', ['completed', 'refunded_full'], true)) {
                return ['writes' => [], 'result' => $now2];
            }
            $l = $docs['rental_listings/' . $lid];
            $ok = true;
            $booking = null;
            if ($isBook) {
                $ok = self::onOffer($l) && $owner[0] && ($c['startAt'] ?? null) instanceof \DateTimeInterface && $c['startAt'] > $now;
                // each day: not blocked, and not held by an open booking (a lock of a booking no longer open is free again)
                $holders = [];
                foreach ($days as $day) {
                    $k = $lid . '_' . str_replace('-', '', $day);
                    if ($docs['rental_blocks/' . $k]) {
                        $ok = false;
                    }
                    $t = $docs['rental_taken/' . $k];
                    if ($t && preg_match(self::DOC, (string)($t['bookingId'] ?? ''))) {
                        $holders[(string)$t['bookingId']] = true;
                    }
                }
                if ($ok && $holders) {
                    foreach ($read(array_map(function ($h) { return 'rental_bookings/' . $h; }, array_keys($holders))) as $hb) {
                        if ($hb && in_array($hb['status'] ?? '', self::OPEN, true)) {
                            $ok = false;
                        }
                    }
                }
            } else {
                $booking = $docs['rental_bookings/' . $c['bookingId']];
                [$ids] = $booking ? self::unpaidExtras($booking) : [[]];
                $ok = $booking && (string)($booking['customerId'] ?? '') === (string)$uid && $ids === array_values((array)$c['extraIds']);
            }
            $balance = self::number($customer['wallet_amount'] ?? 0);
            $writes = [];
            if (!$ok) {
                if ($byWallet) {
                    throw new \RuntimeException(trans($isBook ? 'lang.rmw_taken_meanwhile' : 'lang.rmw_extras_changed'));
                }
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance + $amount, $d));
                $writes[] = self::create('wallet/rmw_refund_' . $id, ['id' => 'rmw_refund_' . $id, 'user_id' => (string)$uid, 'amount' => self::money($amount, $d), 'isTopUp' => true,
                    'note' => 'Car rental payment refunded', 'payment_method' => 'Wallet', 'payment_status' => 'success', 'transactionUser' => 'customer',
                    'serviceType' => self::FLAG, 'order_id' => $id], ['date']);
                $writes[] = self::update('rental_checkouts/' . $id, ['status' => 'refunded_full', 'paymentReference' => $reference], ['completedAt']);
                return ['writes' => $writes, 'result' => array_merge($now2, ['status' => 'refunded_full'])];
            }
            if ($byWallet) {
                if ($balance + 0.0001 < $amount) {
                    throw new \RuntimeException(trans('lang.rmw_insufficient'));
                }
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance - $amount, $d));
            }
            $code = $isBook ? self::newCode() : (string)$c['bookingId'];
            if ($byWallet && $amount > 0) {
                $writes[] = self::create('wallet/' . $id . '_c', ['id' => $id . '_c', 'user_id' => (string)$uid, 'amount' => self::money($amount, $d), 'isTopUp' => false,
                    'note' => $isBook ? 'Car rental' : 'Car rental extras', 'payment_method' => 'Wallet', 'payment_status' => 'success', 'transactionUser' => 'user',
                    'serviceType' => self::FLAG, 'order_id' => $code], ['date']);
            }
            if ($isBook) {
                $instant = !empty($l['instantBooking']);
                $acceptBy = \DateTimeImmutable::createFromInterface($now)->modify('+' . (int)$settings['acceptMinutes'] . ' minutes');
                $deposit = round((float)($c['deposit'] ?? 0), $d);
                $writes[] = self::create('rental_bookings/' . $code, [
                    'id' => $code, 'code' => $code, 'listingId' => $lid, 'ownerType' => (string)($l['ownerType'] ?? ''), 'ownerId' => (string)($l['ownerId'] ?? ''),
                    'companyId' => ($l['ownerType'] ?? '') === 'company' ? (string)($l['companyId'] ?? '') : '', 'vehicleName' => self::vehicleName($l + ['id' => $lid]),
                    'customerId' => (string)$uid, 'customerName' => (string)($c['customerName'] ?? ''), 'regionId' => (string)($l['regionId'] ?? ''),
                    'sectionId' => (string)($l['sectionId'] ?? ''), 'currency' => $cur, 'withDriver' => (bool)$c['withDriver'], 'unit' => (string)$c['unit'],
                    'units' => (int)$c['units'], 'unitPrice' => $c['unitPrice'], 'price' => $c['price'], 'deliveryFee' => $c['deliveryFee'], 'total' => $c['total'],
                    'deposit' => self::money($deposit, $d), 'depositStatus' => $deposit > 0 ? 'held' : 'none', 'paymentStatus' => 'paid',
                    'payment' => ['method' => (string)$c['method'], 'reference' => $reference, 'amount' => self::money($amount, $d), 'checkoutId' => $id],
                    'status' => $instant ? 'accepted' : 'requested', 'acceptBy' => $acceptBy, 'instant' => $instant,
                    'startAt' => $c['startAt'], 'endAt' => $c['endAt'], 'days' => $days, 'purpose' => (string)$c['purpose'], 'destination' => (string)$c['destination'],
                    'licence' => (string)$c['licence'] !== '' ? ['url' => (string)$c['licence']] : null,
                    'delivery' => (string)$c['deliveryAddress'] !== '' ? ['address' => (string)$c['deliveryAddress']] : null,
                    'extras' => [], 'channel' => ($c['source'] ?? '') === 'app' ? 'app' : 'website',   // F110
                ], ['createdAt', 'updatedAt']);
                foreach ($days as $day) {
                    $writes[] = self::put('rental_taken/' . $lid . '_' . str_replace('-', '', $day), ['listingId' => $lid, 'date' => $day, 'bookingId' => $code]);
                }
            } else {
                $extras = array_values((array)($booking['extras'] ?? []));
                foreach ($extras as $i => $x) {
                    if (in_array((string)($x['id'] ?? ''), (array)$c['extraIds'], true)) {
                        $extras[$i]['paid'] = true;
                        $extras[$i]['paidAt'] = \DateTimeImmutable::createFromInterface($now);
                        $extras[$i]['checkoutId'] = $id;
                    }
                }
                $writes[] = self::update('rental_bookings/' . $code, ['extras' => $extras], ['updatedAt']);
            }
            $writes[] = self::update('rental_checkouts/' . $id, ['status' => 'completed', 'bookingId' => $code, 'paymentReference' => $reference], ['completedAt']);
            return ['writes' => $writes, 'result' => array_merge($now2, ['status' => 'completed', 'bookingId' => $code])];
        });
        if ($isBook && ($res['status'] ?? '') === 'completed' && ($c['status'] ?? '') !== 'completed') {
            RentalNotify::newBooking((string)$res['bookingId'], $owner[1]);
        }
        return $res;
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not recorded here). */
    public static function failRental($id, $uid, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadCheckoutOf($id, $uid);
            if (!in_array($c['status'] ?? '', ['completed', 'refunded_full', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('rental_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Car rental checkout not marked failed: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------ My car rentals */

    public static function state(array $b)
    {
        return in_array($b['status'] ?? '', self::STATES, true) ? $b['status'] : 'requested';
    }

    public static function bookings($uid)
    {
        $rows = EventShop::query('rental_bookings', ['customerId' => (string)$uid], 500);
        uasort($rows, function ($a, $b) { return self::ts($b['startAt'] ?? null) <=> self::ts($a['startAt'] ?? null); });
        return $rows;
    }

    public static function booking($id, $uid)
    {
        $b = preg_match(self::DOC, (string)$id) ? self::get('rental_bookings/' . $id) : null;
        return $b && (string)($b['customerId'] ?? '') === (string)$uid ? $b + ['id' => (string)$id] : null;
    }

    /** What cancelling now means (R12): ['free' => bool, 'kept' => amount kept for the owner, 'back' => amount back]. */
    public static function cancelTerms(array $b, array $settings, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $start = $b['startAt'] ?? null;
        $free = !$start instanceof \DateTimeInterface || $now->getTimestamp() <= $start->getTimestamp() - 3600 * (int)$settings['freeCancelHours'];
        $total = (float)($b['total'] ?? 0);
        $kept = $free ? 0 : min((float)($b['unitPrice'] ?? 0), (float)($b['price'] ?? $total), $total);
        return ['free' => $free, 'kept' => $kept, 'back' => $total - $kept + (float)($b['deposit'] ?? 0)];
    }

    /** R12: the customer cancels before pick-up; the admin's job refunds (all, or all but one day / hour). */
    public static function cancel($id, $uid, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return self::transact(function ($read) use ($id, $uid, $now) {
            $b = $read(['rental_bookings/' . $id])['rental_bookings/' . $id];
            if (!$b || (string)($b['customerId'] ?? '') !== (string)$uid) {
                throw new \RuntimeException(trans('lang.rmw_unknown'));
            }
            if (!in_array(self::state($b), ['requested', 'accepted'], true)) {
                throw new \RuntimeException(trans('lang.rmw_cannot_cancel'));
            }
            return ['result' => true, 'writes' => [self::update('rental_bookings/' . $id, ['status' => 'cancelled', 'cancelledBy' => 'customer',
                'cancelledAt' => \DateTimeImmutable::createFromInterface($now)], ['updatedAt'])]];
        });
    }

    /** R13: one review after the return (1 to 5 stars and a comment); the vehicle's average follows. */
    public static function review($id, $uid, $rating, $comment, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $rating = (int)$rating;
        if ($rating < 1 || $rating > 5) {
            throw new \RuntimeException(trans('lang.rmw_err_rating'));
        }
        return self::transact(function ($read) use ($id, $uid, $rating, $comment, $now) {
            $b = $read(['rental_bookings/' . $id])['rental_bookings/' . $id];
            if (!$b || (string)($b['customerId'] ?? '') !== (string)$uid) {
                throw new \RuntimeException(trans('lang.rmw_unknown'));
            }
            if (!in_array(self::state($b), ['returned', 'disputed', 'completed'], true) || !empty($b['review'])) {
                throw new \RuntimeException(trans('lang.rmw_cannot_review'));
            }
            $lid = (string)($b['listingId'] ?? '');
            $l = $read(['rental_listings/' . $lid])['rental_listings/' . $lid];
            $writes = [self::update('rental_bookings/' . $id, ['review' => ['rating' => $rating, 'comment' => mb_substr(trim((string)$comment), 0, 1000),
                'at' => \DateTimeImmutable::createFromInterface($now)]], ['updatedAt'])];
            if ($l) {
                $n = (int)($l['reviewsCount'] ?? 0);
                $avg = is_numeric($l['rating'] ?? null) ? (float)$l['rating'] : 0.0;
                $writes[] = self::update('rental_listings/' . $lid, ['rating' => round(($avg * $n + $rating) / ($n + 1), 2), 'reviewsCount' => $n + 1]);
            }
            return ['result' => true, 'writes' => $writes];
        });
    }

    public static function when($at, \DateTimeZone $zone, $format = 'd M Y, H:i')
    {
        return $at instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($at)->setTimezone($zone)->format($format) : '';
    }
}
