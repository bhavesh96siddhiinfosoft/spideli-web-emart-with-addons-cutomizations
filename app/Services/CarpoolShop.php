<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Spideli Carpool (second client document, OF3 a, built from Poolmate), WEBSITE step (decisions D3, D5, D8–D11; admin
 * docs/CARPOOL-POOLMATE-INTEGRATION-PLAN.txt and APP-SPEC-CARPOOL-PEOPLE.md). Customers publish rides in the app; on
 * spideli.com a customer finds a ride, books seats and pays them (wallet or the region's #92 gateways), sees My trips and
 * cancels. Only this server writes a booking's money (subTotal, commission, total, paymentStatus) and bookedSeats.
 *
 *  1. search(): the published rides of the Carpool section, departing later, with free seats, whose start / stop-over / end
 *     lie within the section's searchRadiusKm of the searched places, in order (Poolmate's search);
 *  2. offer(): the price of the chosen part of the route (the legs' prices x seats) and the commission (the section's
 *     admin commission, on the passenger's price: a percentage, or a fixed amount per booking, never above the price);
 *  3. checkout(): carpool_checkouts/{cpc_...} ties the payment to the ride, the part, the seats and the passenger; by wallet
 *     it completes at once, otherwise the gateway runs (flow "carpool_booking");
 *  4. complete(): ONE Firestore transaction: the wallet debit + wallet/{bookingId}_c (wallet only), the booking
 *     carpool_bookings/{cpb_...} (status "requested", paymentStatus "paid": held), the ride's bookedSeats, the checkout
 *     "completed". If the seats went in the meantime: by wallet nothing is taken; a gateway payment goes to the wallet;
 *  5. cancel(): the passenger cancels (status "cancelled", cancelledBy "passenger", cancelledAt = server time); the admin job
 *     carpool:money refunds it if it was at least freeCancelHours before departure (D9), frees the seats, and later pays the
 *     driver for the accepted seats of completed rides (D8).
 */
class CarpoolShop extends ProviderSubscription
{
    const FLAG = 'carpool-service';
    const SERVICE = 'Carpool Service';
    const FLOW = 'carpool_booking';
    const CHECKOUT_ID = '/^cpc_[0-9]+_[a-z0-9]{10}$/';
    const BOOKING_ID = '/^cpb_[0-9]+_[a-z0-9]{10}$/';
    const DOC = '/^[A-Za-z0-9_-]{1,128}$/';
    const MAX_SEATS = 8;
    const OPEN = ['requested', 'accepted'];
    /** Poolmate's travel preferences, as codes (texts lang.cp_pref_{topic}_{code}). */
    const PREFERENCES = [
        'chattiness' => ['love', 'comfortable', 'quiet'],
        'music' => ['playlist', 'mood', 'silence'],
        'pets' => ['welcome', 'conditional', 'no'],
        'smoking' => ['fine', 'breaks_ok', 'no'],
    ];

    /* ------------------------------------------------------------ section and settings */

    public static function defaults()
    {
        return ['searchRadiusKm' => 10, 'priceVariationPercent' => 30, 'hoursBetweenRides' => 2,
            'publishNeedsVerification' => true, 'bookingNeedsVerification' => false, 'freeCancelHours' => 24];
    }

    /** The Carpool section (active), or null. */
    public static function section($sectionId)
    {
        $s = preg_match(self::DOC, (string)$sectionId) ? self::get('sections/' . $sectionId) : null;
        return $s && ($s['serviceTypeFlag'] ?? '') === self::FLAG && ($s['isActive'] ?? true) !== false ? $s + ['id' => (string)$sectionId] : null;
    }

    /** The section's carpoolSettings with the defaults for what is not saved (as the admin's Carpool::settings). */
    public static function settings(array $section = null)
    {
        $s = is_array($section['carpoolSettings'] ?? null) ? $section['carpoolSettings'] : [];
        $out = [];
        foreach (self::defaults() as $k => $v) {
            $out[$k] = is_bool($v) ? (array_key_exists($k, $s) ? $s[$k] === true : $v) : (is_numeric($s[$k] ?? null) ? $s[$k] + 0 : $v);
        }
        return $out;
    }

    /* ------------------------------------------------------------ rides and the search */

    /** The published rides of a section departing after $now, the soonest first. [id => ride] */
    public static function upcoming($sectionId, \DateTimeInterface $now)
    {
        if (!preg_match(self::DOC, (string)$sectionId)) {
            return [];
        }
        $rows = array_filter(EventShop::query('carpool_rides', ['sectionId' => (string)$sectionId, 'status' => 'published'], 1000), function ($r) use ($now) {
            return ($r['departureAt'] ?? null) instanceof \DateTimeInterface && $r['departureAt']->getTimestamp() > $now->getTimestamp();
        });
        uasort($rows, function ($a, $b) { return $a['departureAt']->getTimestamp() <=> $b['departureAt']->getTimestamp(); });
        return $rows;
    }

    /** The ride's points in order: start, stop-overs, end. [['name', 'latitude', 'longitude']] */
    public static function points(array $ride)
    {
        $pts = [];
        foreach (array_merge([$ride['from'] ?? null], array_values((array)($ride['stopOvers'] ?? [])), [$ride['to'] ?? null]) as $p) {
            $p = is_array($p) ? $p : ['name' => (string)$p];
            $pts[] = ['name' => trim((string)($p['name'] ?? ($p['address'] ?? ''))),
                'latitude' => is_numeric($p['latitude'] ?? null) ? (float)$p['latitude'] : null,
                'longitude' => is_numeric($p['longitude'] ?? null) ? (float)$p['longitude'] : null];
        }
        return $pts;
    }

    /** Distance in km between two points (haversine), or null when one has no coordinates. */
    public static function km($a, $b)
    {
        if (!isset($a['latitude'], $a['longitude'], $b['latitude'], $b['longitude'])) {
            return null;
        }
        $r = 6371.0;
        $dLat = deg2rad($b['latitude'] - $a['latitude']);
        $dLng = deg2rad($b['longitude'] - $a['longitude']);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a['latitude'])) * cos(deg2rad($b['latitude'])) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /**
     * Where a searched trip fits the ride: [pickup index, drop-off index], the closest points within the radius and in
     * order; the whole ride when nothing is searched; null when it does not fit.
     */
    public static function fit(array $ride, array $from = null, array $to = null, $radiusKm = 10)
    {
        $pts = self::points($ride);
        $n = count($pts);
        if ($n < 2) {
            return null;
        }
        $best = function ($place, $start, $end) use ($pts, $radiusKm) {
            $bi = null;
            $bd = null;
            for ($k = $start; $k <= $end; $k++) {
                $d = self::km($place, $pts[$k]);
                if ($d !== null && $d <= $radiusKm && ($bd === null || $d < $bd)) {
                    $bi = $k;
                    $bd = $d;
                }
            }
            return $bi;
        };
        $i = $from ? $best($from, 0, $n - 2) : 0;
        if ($i === null) {
            return null;
        }
        $j = $to ? $best($to, $i + 1, $n - 1) : $n - 1;
        return $j === null ? null : [$i, $j];
    }

    /** The price of one seat from point $i to point $j: the sum of the legs' prices (or the whole ride's), or null. */
    public static function seatPrice(array $ride, $i, $j)
    {
        $n = count(self::points($ride));
        if (!is_int($i) || !is_int($j) || $i < 0 || $j <= $i || $j > $n - 1) {
            return null;
        }
        $legs = array_values((array)($ride['legs'] ?? []));
        if (count($legs) === $n - 1) {
            $sum = 0.0;
            for ($k = $i; $k < $j; $k++) {
                if (!is_numeric($legs[$k]['price'] ?? null) || $legs[$k]['price'] < 0) {
                    return null;
                }
                $sum += (float)$legs[$k]['price'];
            }
            return $sum;
        }
        return $i === 0 && $j === $n - 1 && is_numeric($ride['pricePerSeat'] ?? null) && $ride['pricePerSeat'] >= 0 ? (float)$ride['pricePerSeat'] : null;
    }

    public static function freeSeats(array $ride)
    {
        return max(0, (int)($ride['totalSeats'] ?? 0) - (int)($ride['bookedSeats'] ?? 0));
    }

    /** Women-only rides are shown to women only (users.gender; unknown = not shown, as Poolmate). */
    public static function isWoman(array $user = null)
    {
        return in_array(strtolower(trim((string)($user['gender'] ?? ''))), ['female', 'f', 'woman', 'femme', 'w'], true);
    }

    /**
     * The search: [['id', 'ride', 'pickup' => i, 'dropoff' => j, 'seatPrice']]. $q = from {name, latitude, longitude} |
     * null, to | null, date 'Y-m-d' | '', seats.
     */
    public static function search($sectionId, array $q, array $user = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $section = self::section($sectionId);
        if (!$section) {
            return [];
        }
        $radius = (float)self::settings($section)['searchRadiusKm'];
        $seats = max(1, min(self::MAX_SEATS, (int)($q['seats'] ?? 1)));
        $tz = new \DateTimeZone(config('app.timezone'));
        $out = [];
        foreach (self::upcoming($sectionId, $now) as $id => $r) {
            if (self::freeSeats($r) < $seats || (!empty($r['womenOnly']) && !self::isWoman($user))) {
                continue;
            }
            if (!empty($q['date']) && \DateTimeImmutable::createFromInterface($r['departureAt'])->setTimezone($tz)->format('Y-m-d') !== $q['date']) {
                continue;
            }
            $fit = self::fit($r, $q['from'] ?? null, $q['to'] ?? null, $radius);
            $price = $fit ? self::seatPrice($r, $fit[0], $fit[1]) : null;
            if ($price === null) {
                continue;
            }
            $out[] = ['id' => $id, 'ride' => $r, 'pickup' => $fit[0], 'dropoff' => $fit[1], 'seatPrice' => $price];
        }
        return $out;
    }

    /* ------------------------------------------------------------ the offer */

    /** The section's admin commission on a booking's price: percentage, or fixed per booking; never above the price. */
    public static function bookingCommission(array $section, $total, $currency)
    {
        $sc = is_array($section['adminCommision'] ?? null) ? $section['adminCommision'] : null;
        $rate = ['type' => 'fixed', 'commission' => 0.0];
        if ($sc && self::on($sc['enable'] ?? null) && is_numeric($sc['commission'] ?? null)) {
            $rate = ['type' => stripos((string)($sc['type'] ?? ''), 'percent') !== false ? 'percentage' : 'fixed', 'commission' => max(0.0, (float)$sc['commission'])];
        }
        $amount = $rate['type'] === 'percentage' ? $total * $rate['commission'] / 100 : $rate['commission'];
        return [round(min($amount, max(0.0, (float)$total)), self::decimals($currency)), $rate];
    }

    /** The driver's public card: first name, photo, rating, bio, preferences. */
    public static function driverCard(array $u = null)
    {
        $u = $u ?: [];
        $prefs = [];
        $p = is_array($u['carpoolPreferences'] ?? null) ? $u['carpoolPreferences'] : [];
        foreach (self::PREFERENCES as $topic => $codes) {
            if (in_array($p[$topic] ?? null, $codes, true)) {
                $prefs[$topic] = trans('lang.cp_pref_' . $topic . '_' . $p[$topic]);
            }
        }
        $count = (int)($u['carpoolReviewCount'] ?? 0);
        $photo = (string)($u['profilePictureURL'] ?? '');
        return ['firstName' => trim((string)($u['firstName'] ?? '')), 'photo' => preg_match('#^https://#', $photo) ? $photo : '',
            'rating' => $count > 0 && is_numeric($u['carpoolReviewSum'] ?? null) ? round((float)$u['carpoolReviewSum'] / $count, 1) : null,
            'reviews' => $count, 'bio' => mb_substr((string)($u['carpoolBio'] ?? ''), 0, 500), 'preferences' => $prefs,
            'verified' => ($u['carpoolDocumentVerify'] ?? null) === true];
    }

    /**
     * What a customer would pay for $seats seats from point $i to point $j of a ride, or a RuntimeException whose message
     * is shown. With $customerId (booking), the customer's own checks too.
     */
    public static function rideOffer($rideId, $i, $j, $seats, $customerId = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $ride = preg_match(self::DOC, (string)$rideId) ? self::get('carpool_rides/' . $rideId) : null;
        $section = $ride ? self::section($ride['sectionId'] ?? '') : null;
        if (!$ride || !$section || ($ride['status'] ?? '') !== 'published' || !($ride['departureAt'] ?? null) instanceof \DateTimeInterface
            || $ride['departureAt']->getTimestamp() <= $now->getTimestamp()) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $pts = self::points($ride);
        $i = is_numeric($i) ? (int)$i : 0;
        $j = is_numeric($j) ? (int)$j : count($pts) - 1;
        $seatPrice = self::seatPrice($ride, $i, $j);
        if ($seatPrice === null) {
            throw new \RuntimeException(trans('lang.cp_part_invalid'));
        }
        $seats = is_numeric($seats) ? (int)$seats : 1;
        if ($seats < 1 || $seats > self::MAX_SEATS || $seats > self::freeSeats($ride)) {
            throw new \RuntimeException(trans('lang.cp_seats_unavailable', ['n' => self::freeSeats($ride)]));
        }
        [$code, $cur, $rname] = self::regionCurrency((string)($ride['regionId'] ?? ''));
        if ($code === '' || (($ride['currency'] ?? '') !== '' && strtoupper((string)$ride['currency']) !== $code)) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $d = self::decimals($code);
        $seatPrice = round($seatPrice, $d);
        $subTotal = round($seatPrice * $seats, $d);
        [$commission, $rate] = self::bookingCommission($section, $subTotal, $code);
        $settings = self::settings($section);
        $customer = null;
        if ($customerId !== null) {
            $customer = preg_match(self::DOC, (string)$customerId) ? self::get('users/' . $customerId) : null;
            if (!$customer) {
                throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
            }
            if ((string)$customerId === (string)($ride['driverId'] ?? '')) {
                throw new \RuntimeException(trans('lang.cp_own_ride'));
            }
            if ($settings['bookingNeedsVerification'] && ($customer['carpoolDocumentVerify'] ?? null) !== true) {
                throw new \RuntimeException(trans('lang.cp_needs_verification'));
            }
            if (!empty($ride['womenOnly']) && !self::isWoman($customer)) {
                throw new \RuntimeException(trans('lang.cp_women_only'));
            }
            foreach (EventShop::query('carpool_bookings', ['passengerId' => (string)$customerId, 'rideId' => (string)$rideId], 50) as $b) {
                if (in_array($b['status'] ?? '', self::OPEN, true) && ($b['kind'] ?? '') !== 'parcel') {   // a parcel sent on the ride does not count
                    throw new \RuntimeException(trans('lang.cp_already_booked'));
                }
            }
        }
        $ride['id'] = (string)$rideId;
        return ['ride' => $ride, 'rideId' => (string)$rideId, 'section' => $section, 'settings' => $settings, 'points' => $pts,
            'pickupIndex' => $i, 'dropoffIndex' => $j, 'pickup' => $pts[$i], 'dropoff' => $pts[$j], 'seats' => $seats,
            'seatPrice' => $seatPrice, 'subTotal' => $subTotal, 'commission' => $commission, 'rate' => $rate, 'total' => $subTotal,
            'currency' => $code, 'currencyData' => $cur, 'regionId' => (string)($ride['regionId'] ?? ''), 'regionName' => $rname,
            'sectionId' => (string)$section['id'], 'customer' => $customer];
    }

    /** [code, currencies document, region name] of a region ('' when unknown). */
    protected static function regionCurrency($regionId)
    {
        $region = preg_match(self::DOC, (string)$regionId) ? self::get('regions/' . $regionId) : null;
        $cur = $region && !empty($region['currencyId']) && preg_match(self::DOC, (string)$region['currencyId']) ? self::get('currencies/' . $region['currencyId']) : null;
        $code = strtoupper((string)($cur['code'] ?? ''));
        return [preg_match('/^[A-Z]{3}$/', $code) ? $code : '', $cur ?: [], (string)($region['name'] ?? '')];
    }

    /* ------------------------------------------------------------ parcels on rides (OF3 b, user 9 Dec; D12–D16) */

    const PARCEL_CODES = 'carpool_parcel_codes';

    /** The section's parcel settings (carpoolSettings.parcel), cleaned as the admin's Carpool::parcelSettings(). */
    public static function parcelSettings(array $section = null)
    {
        $p = is_array($section['carpoolSettings']['parcel'] ?? null) ? $section['carpoolSettings']['parcel'] : [];
        $limits = [];
        foreach ((array)($p['pricePerKg'] ?? []) as $rid => $l) {
            if (is_string($rid) && preg_match(self::DOC, $rid) && is_array($l)) {
                $min = is_numeric($l['min'] ?? null) && $l['min'] >= 0 ? (float)$l['min'] : null;
                $max = is_numeric($l['max'] ?? null) && $l['max'] >= 0 ? (float)$l['max'] : null;
                if ($min !== null || $max !== null) {
                    $limits[$rid] = ['min' => $min, 'max' => $max];
                }
            }
        }
        return [
            'enabled' => ($p['enabled'] ?? false) === true,
            'maxWeightKg' => is_numeric($p['maxWeightKg'] ?? null) && $p['maxWeightKg'] > 0 ? (float)$p['maxWeightKg'] : 20.0,
            'commissionType' => in_array($p['commissionType'] ?? '', ['percentage', 'fixed'], true) ? $p['commissionType'] : 'percentage',
            'commission' => is_numeric($p['commission'] ?? null) && $p['commission'] >= 0 ? (float)$p['commission'] : 10.0,
            'categoryIds' => array_values(array_filter((array)($p['categoryIds'] ?? []), function ($x) { return is_string($x) && preg_match(self::DOC, $x); })),
            'pricePerKg' => $limits,
        ];
    }

    /** The parcel categories a sender may choose: Spideli's published ones, only those the admin ticked (none = all). [id => title] */
    public static function parcelCategories(array $parcel)
    {
        $out = [];
        foreach (EventShop::query('parcel_categories', ['publish' => true], 300) as $id => $c) {
            if (!$parcel['categoryIds'] || in_array($id, $parcel['categoryIds'], true)) {
                $out[$id] = (string)($c['title'] ?? $id);
            }
        }
        asort($out);
        return $out;
    }

    public static function parcelFreeKg(array $ride)
    {
        $max = is_numeric($ride['parcelSpace']['maxKg'] ?? null) ? (float)$ride['parcelSpace']['maxKg'] : 0.0;
        $booked = is_numeric($ride['bookedKg'] ?? null) ? (float)$ride['bookedKg'] : 0.0;
        return max(0.0, round($max - $booked, 2));
    }

    /** The ride's price per kg when it offers parcel space within the admin's limits for its region (D12), else null. */
    public static function parcelPricePerKg(array $ride, array $parcel)
    {
        $ps = is_array($ride['parcelSpace'] ?? null) ? $ride['parcelSpace'] : null;
        if (!$parcel['enabled'] || !$ps || !is_numeric($ps['maxKg'] ?? null) || $ps['maxKg'] <= 0 || !is_numeric($ps['pricePerKg'] ?? null) || $ps['pricePerKg'] < 0) {
            return null;
        }
        $price = (float)$ps['pricePerKg'];
        $l = $parcel['pricePerKg'][(string)($ride['regionId'] ?? '')] ?? null;
        if ($l && (($l['min'] !== null && $price < $l['min']) || ($l['max'] !== null && $price > $l['max']))) {
            return null;
        }
        return $price;
    }

    /** The section's parcel commission on a parcel's price: percentage, or fixed per parcel; never above the price (D13). */
    public static function parcelCommission(array $parcel, $total, $currency)
    {
        $rate = ['type' => $parcel['commissionType'], 'commission' => $parcel['commission']];
        $amount = $rate['type'] === 'percentage' ? $total * $rate['commission'] / 100 : $rate['commission'];
        return [round(min($amount, max(0.0, (float)$total)), self::decimals($currency)), $rate];
    }

    /** The rides that can carry a parcel of $q['weightKg'] from $q['from'] to $q['to'] (on $q['date']). */
    public static function searchParcels($sectionId, array $q, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $section = self::section($sectionId);
        if (!$section) {
            return [];
        }
        $parcel = self::parcelSettings($section);
        if (!$parcel['enabled']) {
            return [];
        }
        $weight = is_numeric($q['weightKg'] ?? null) ? (float)$q['weightKg'] : 1.0;
        $radius = (float)self::settings($section)['searchRadiusKm'];
        $tz = new \DateTimeZone(config('app.timezone'));
        $out = [];
        foreach (self::upcoming($sectionId, $now) as $id => $r) {
            $perKg = self::parcelPricePerKg($r, $parcel);
            if ($perKg === null || self::parcelFreeKg($r) + 0.0001 < $weight) {
                continue;
            }
            if (!empty($q['date']) && \DateTimeImmutable::createFromInterface($r['departureAt'])->setTimezone($tz)->format('Y-m-d') !== $q['date']) {
                continue;
            }
            $fit = self::fit($r, $q['from'] ?? null, $q['to'] ?? null, $radius);
            if ($fit) {
                $out[] = ['id' => $id, 'ride' => $r, 'pickup' => $fit[0], 'dropoff' => $fit[1], 'pricePerKg' => $perKg, 'price' => round($perKg * $weight, self::decimals((string)($r['currency'] ?? '')))];
            }
        }
        return $out;
    }

    /**
     * What a sender would pay to send $weightKg from point $i to point $j of a ride, or a RuntimeException whose message is
     * shown. With $customerId (booking), the customer's own checks too.
     */
    public static function parcelOffer($rideId, $i, $j, $weightKg, $customerId = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $ride = preg_match(self::DOC, (string)$rideId) ? self::get('carpool_rides/' . $rideId) : null;
        $section = $ride ? self::section($ride['sectionId'] ?? '') : null;
        if (!$ride || !$section || ($ride['status'] ?? '') !== 'published' || !($ride['departureAt'] ?? null) instanceof \DateTimeInterface
            || $ride['departureAt']->getTimestamp() <= $now->getTimestamp()) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $parcel = self::parcelSettings($section);
        $perKg = self::parcelPricePerKg($ride, $parcel);
        if ($perKg === null) {
            throw new \RuntimeException(trans('lang.cp_no_parcel_space'));
        }
        $pts = self::points($ride);
        $i = is_numeric($i) ? (int)$i : 0;
        $j = is_numeric($j) ? (int)$j : count($pts) - 1;
        if ($i < 0 || $j <= $i || $j > count($pts) - 1) {
            throw new \RuntimeException(trans('lang.cp_part_invalid'));
        }
        $free = self::parcelFreeKg($ride);
        $maxKg = min($parcel['maxWeightKg'], $free);
        $w = is_numeric($weightKg) ? round((float)$weightKg, 1) : 0.0;
        if ($w < 0.1 || $w > $maxKg + 0.0001) {
            throw new \RuntimeException(trans('lang.cp_weight_invalid', ['max' => rtrim(rtrim(number_format($maxKg, 1, '.', ''), '0'), '.')]));
        }
        [$code, $cur, $rname] = self::regionCurrency((string)($ride['regionId'] ?? ''));
        if ($code === '' || (($ride['currency'] ?? '') !== '' && strtoupper((string)$ride['currency']) !== $code)) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $d = self::decimals($code);
        $total = round($perKg * $w, $d);
        [$commission, $rate] = self::parcelCommission($parcel, $total, $code);
        $customer = null;
        if ($customerId !== null) {
            $customer = preg_match(self::DOC, (string)$customerId) ? self::get('users/' . $customerId) : null;
            if (!$customer) {
                throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
            }
            if ((string)$customerId === (string)($ride['driverId'] ?? '')) {
                throw new \RuntimeException(trans('lang.cp_own_ride'));
            }
            if (self::settings($section)['bookingNeedsVerification'] && ($customer['carpoolDocumentVerify'] ?? null) !== true) {
                throw new \RuntimeException(trans('lang.cp_needs_verification'));
            }
        }
        $ride['id'] = (string)$rideId;
        return ['ride' => $ride, 'rideId' => (string)$rideId, 'section' => $section, 'parcel' => $parcel, 'settings' => self::settings($section), 'points' => $pts,
            'pickupIndex' => $i, 'dropoffIndex' => $j, 'pickup' => $pts[$i], 'dropoff' => $pts[$j], 'weightKg' => $w, 'maxKg' => $maxKg, 'freeKg' => $free,
            'pricePerKg' => $perKg, 'total' => $total, 'commission' => $commission, 'rate' => $rate, 'currency' => $code, 'currencyData' => $cur,
            'regionId' => (string)($ride['regionId'] ?? ''), 'regionName' => $rname, 'sectionId' => (string)$section['id'], 'customer' => $customer];
    }

    /** The parcel's details from a form: [categoryId, categoryTitle, contents, receiver {name, phone}, errors]. */
    public static function parcelDetails(array $in, array $categories)
    {
        $e = [];
        $cat = (string)($in['categoryId'] ?? '');
        if (!isset($categories[$cat])) {
            $e[] = trans('lang.cp_err_category');
        }
        $contents = mb_substr(trim((string)($in['contents'] ?? '')), 0, 300);
        if ($contents === '') {
            $e[] = trans('lang.cp_err_contents');
        }
        $name = mb_substr(trim((string)($in['receiverName'] ?? '')), 0, 80);
        $phone = trim((string)($in['receiverPhone'] ?? ''));
        if ($name === '' || !preg_match('/^\+?[0-9 ]{6,20}$/', $phone)) {
            $e[] = trans('lang.cp_err_receiver');
        }
        return [$cat, $categories[$cat] ?? '', $contents, ['name' => $name, 'phone' => preg_replace('/\s+/', ' ', $phone)], $e];
    }

    /** Opens a parcel checkout (D13, D16). Returns ['checkoutId', 'redirect' => url|null]. */
    public static function parcelCheckout($rideId, $i, $j, $weightKg, array $details, $customerId, $method)
    {
        $o = self::parcelOffer($rideId, $i, $j, $weightKg, $customerId);
        [$cat, $catTitle, $contents, $receiver, $errors] = self::parcelDetails($details, self::parcelCategories($o['parcel']));
        if ($errors) {
            throw new \RuntimeException(implode(' ', $errors));
        }
        $methods = self::methods(['currency' => $o['currency'], 'regionId' => $o['regionId']]);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $ms = (int)floor(microtime(true) * 1000);
        $id = 'cpc_' . $ms . '_' . self::random(10);
        $d = self::decimals($o['currency']);
        $place = function ($p) { return ['name' => $p['name'], 'latitude' => $p['latitude'], 'longitude' => $p['longitude']]; };
        $doc = [
            'id' => $id, 'kind' => 'parcel', 'bookingId' => 'cpb_' . $ms . '_' . self::random(10), 'rideId' => $o['rideId'], 'driverId' => (string)($o['ride']['driverId'] ?? ''),
            'customerId' => (string)$customerId, 'method' => $method, 'weightKg' => $o['weightKg'], 'pricePerKg' => $o['pricePerKg'],
            'pickupIndex' => $o['pickupIndex'], 'dropoffIndex' => $o['dropoffIndex'], 'pickup' => $place($o['pickup']), 'dropoff' => $place($o['dropoff']),
            'categoryId' => $cat, 'categoryTitle' => $catTitle, 'contents' => $contents, 'receiver' => $receiver,
            'subTotal' => self::money($o['total'], $d), 'commission' => self::money($o['commission'], $d), 'commissionRate' => $o['rate'],
            'amount' => self::money($o['total'], $d), 'currency' => $o['currency'], 'regionId' => $o['regionId'], 'sectionId' => $o['sectionId'],
            'departureAt' => \DateTimeImmutable::createFromInterface($o['ride']['departureAt'])->setTimezone(new \DateTimeZone('UTC')),
            'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website',
        ];
        $r = self::http()->post(self::base() . '/carpool_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_book_failed'));
        }
        if ($method === 'wallet') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        return ['checkoutId' => $id, 'redirect' => self::startGateway($method, $id, $doc['amount'], $o['currency'], $o['customer'] ?: [],
            'Spideli parcel: ' . mb_substr($o['pickup']['name'] . ' - ' . $o['dropoff']['name'], 0, 80))];
    }

    /** Starts a #92 gateway for a carpool checkout; returns its payment page. */
    protected static function startGateway($method, $id, $amount, $currency, array $c, $reason)
    {
        $who = ['name' => trim(($c['firstName'] ?? '') . ' ' . ($c['lastName'] ?? '')), 'email' => (string)($c['email'] ?? ''), 'phone' => (string)($c['phoneNumber'] ?? '')];
        $ok = route('carpool.done', $id);
        $ko = route('carpool.failed', $id);
        switch ($method) {
            case 'mycoolpay': return MyCoolPay::start(self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'mypvit': return MyPVit::start(self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'sebpay_cm': return Sebpay::start('cm', self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'sebpay_gn': return Sebpay::start('gn', self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'pispi': return PiSpi::start(self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
        }
        throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
    }

    /** The delivery code of a parcel, for its sender only (D14); '' otherwise. */
    public static function deliveryCode($bookingId, $customerId)
    {
        $c = preg_match(self::DOC, (string)$bookingId) ? self::get(self::PARCEL_CODES . '/' . $bookingId) : null;
        return $c && (string)($c['senderId'] ?? '') === (string)$customerId && is_string($c['code'] ?? null) ? $c['code'] : '';
    }

    /* ------------------------------------------------------------ checkout */

    /** Opens a checkout. Returns ['checkoutId', 'redirect' => url|null]; by wallet the caller completes it at once. */
    public static function bookingCheckout($rideId, $i, $j, $seats, $customerId, $method)
    {
        $o = self::rideOffer($rideId, $i, $j, $seats, $customerId);
        $methods = self::methods(['currency' => $o['currency'], 'regionId' => $o['regionId']]);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $ms = (int)floor(microtime(true) * 1000);
        $id = 'cpc_' . $ms . '_' . self::random(10);
        $d = self::decimals($o['currency']);
        $place = function ($p) { return ['name' => $p['name'], 'latitude' => $p['latitude'], 'longitude' => $p['longitude']]; };
        $doc = [
            'id' => $id, 'bookingId' => 'cpb_' . $ms . '_' . self::random(10), 'rideId' => $o['rideId'], 'driverId' => (string)($o['ride']['driverId'] ?? ''),
            'customerId' => (string)$customerId, 'method' => $method, 'seats' => $o['seats'], 'pickupIndex' => $o['pickupIndex'], 'dropoffIndex' => $o['dropoffIndex'],
            'pickup' => $place($o['pickup']), 'dropoff' => $place($o['dropoff']), 'seatPrice' => self::money($o['seatPrice'], $d),
            'subTotal' => self::money($o['subTotal'], $d), 'commission' => self::money($o['commission'], $d), 'commissionRate' => $o['rate'],
            'amount' => self::money($o['total'], $d), 'currency' => $o['currency'], 'regionId' => $o['regionId'], 'sectionId' => $o['sectionId'],
            'departureAt' => \DateTimeImmutable::createFromInterface($o['ride']['departureAt'])->setTimezone(new \DateTimeZone('UTC')),
            'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website',
        ];
        $r = self::http()->post(self::base() . '/carpool_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_book_failed'));
        }
        if ($method === 'wallet') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $c = $o['customer'] ?: [];
        $who = ['name' => trim(($c['firstName'] ?? '') . ' ' . ($c['lastName'] ?? '')), 'email' => (string)($c['email'] ?? ''), 'phone' => (string)($c['phoneNumber'] ?? '')];
        $ok = route('carpool.done', $id);
        $ko = route('carpool.failed', $id);
        $reason = 'Spideli carpool: ' . mb_substr($o['pickup']['name'] . ' - ' . $o['dropoff']['name'], 0, 80);
        $amount = $doc['amount'];
        switch ($method) {
            case 'mycoolpay': $url = MyCoolPay::start(self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
            case 'mypvit': $url = MyPVit::start(self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
            case 'sebpay_cm': $url = Sebpay::start('cm', self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
            case 'sebpay_gn': $url = Sebpay::start('gn', self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
            case 'pispi': $url = PiSpi::start(self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
            default: throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        return ['checkoutId' => $id, 'redirect' => $url];
    }

    /** The checkout, for its own customer only, or a RuntimeException. */
    public static function loadBooking($id, $customerId)
    {
        $c = preg_match(self::CHECKOUT_ID, (string)$id) ? self::get('carpool_checkouts/' . $id) : null;
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$customerId) {
            throw new \RuntimeException(trans('lang.cp_unknown'));
        }
        return $c;
    }

    /** The gateway's proof for this checkout (its success-page token), or false. */
    public static function proof($gateway, array $query)
    {
        switch ($gateway) {
            case 'mycoolpay': $p = MyCoolPay::confirmed($query['mycoolpay_token'] ?? null, self::FLOW); break;
            case 'mypvit': $p = MyPVit::confirmed($query['mypvit_token'] ?? null, self::FLOW); break;
            case 'sebpay_cm': case 'sebpay_gn': $p = Sebpay::confirmed($query['sebpay_token'] ?? null, self::FLOW); break;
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
     * Completes a checkout once, in one Firestore transaction. Returns the checkout with its final status: "completed"
     * (bookingId) or, for a gateway payment whose seats went meanwhile, "refunded_to_wallet".
     */
    public static function completeBooking($id, $customerId, array $paid = null)
    {
        $c = self::loadBooking($id, $customerId);
        if (in_array($c['status'] ?? '', ['completed', 'refunded_to_wallet'], true)) {
            return $c;
        }
        $cur = (string)$c['currency'];
        $amount = (float)$c['amount'];
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $amount) > 0.001) {
                Log::warning('Carpool: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.cp_checkout_expired'));
        }
        $bookingId = (string)$c['bookingId'];
        $rideId = (string)$c['rideId'];
        $uid = (string)$c['customerId'];
        $isParcel = ($c['kind'] ?? '') === 'parcel';   // OF3 b
        $seats = $isParcel ? 0 : (int)$c['seats'];
        $weight = $isParcel ? (float)($c['weightKg'] ?? 0) : 0.0;
        $code = $isParcel ? str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT) : '';   // D14: the receiver's delivery code
        $http = self::http();
        $d = self::decimals($cur);
        $ref = (string)($paid['reference'] ?? '');
        $t = function ($f) { return ['fieldPath' => $f, 'setToServerValue' => 'REQUEST_TIME']; };

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                throw new \RuntimeException(trans('lang.cp_book_failed'));
            }
            $read = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [
                self::name('carpool_checkouts/' . $id), self::name('carpool_rides/' . $rideId), self::name('users/' . $uid),
            ]])->json();
            $docs = [];
            foreach ((array)$read as $row) {
                if (isset($row['found'])) {
                    $docs[substr($row['found']['name'], strlen(self::name('')))] = self::fields($row['found']);
                }
            }
            $now = $docs['carpool_checkouts/' . $id] ?? null;
            if (!$now) {
                throw new \RuntimeException(trans('lang.cp_unknown'));
            }
            if (in_array($now['status'] ?? '', ['completed', 'refunded_to_wallet'], true)) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                return $now;   // a second return: already done
            }
            $customer = $docs['users/' . $uid] ?? null;
            $ride = $docs['carpool_rides/' . $rideId] ?? null;
            if (!$customer) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                throw new \RuntimeException(trans('lang.cp_book_failed'));
            }
            $balance = self::number($customer['wallet_amount'] ?? 0);
            $dep = $ride && ($ride['departureAt'] ?? null) instanceof \DateTimeInterface ? $ride['departureAt']->getTimestamp() : 0;
            $seatsOk = $ride && ($ride['status'] ?? '') === 'published' && $dep > time()
                && ($isParcel ? self::parcelFreeKg($ride) + 0.0001 >= $weight : self::freeSeats($ride) >= $seats);
            $writes = [];
            if (!$seatsOk) {
                if ($byWallet) {
                    $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                    throw new \RuntimeException(trans($isParcel ? 'lang.cp_space_gone' : 'lang.cp_seats_gone'));
                }
                // paid at the gateway, but the seats went meanwhile: the money goes to the passenger's Spideli wallet
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance + $amount, $d));
                $writes[] = ['update' => ['name' => self::name('wallet/' . $id . '_r'), 'fields' => array_map([self::class, 'encode'], [
                    'id' => $id . '_r', 'user_id' => $uid, 'amount' => self::money($amount, $d), 'isTopUp' => true,
                    'note' => $isParcel ? 'Carpool payment returned: parcel space no longer available' : 'Carpool payment returned: seats no longer available', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'user', 'order_id' => $id, 'serviceType' => self::FLAG,
                ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$t('date')]];
                $writes[] = ['update' => ['name' => self::name('carpool_checkouts/' . $id), 'fields' => array_map([self::class, 'encode'], [
                    'status' => 'refunded_to_wallet', 'paymentReference' => $ref,
                ])], 'updateMask' => ['fieldPaths' => ['status', 'paymentReference']], 'currentDocument' => ['exists' => true], 'updateTransforms' => [$t('completedAt')]];
                $final = 'refunded_to_wallet';
            } else {
                if ($byWallet) {
                    if ($balance + 0.0001 < $amount) {
                        $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                        throw new \RuntimeException(trans('lang.cp_insufficient'));
                    }
                    $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance - $amount, $d));
                    $writes[] = ['update' => ['name' => self::name('wallet/' . $bookingId . '_c'), 'fields' => array_map([self::class, 'encode'], [
                        'id' => $bookingId . '_c', 'user_id' => $uid, 'amount' => self::money($amount, $d), 'isTopUp' => false,
                        'note' => $isParcel ? 'Carpool parcel' : 'Carpool seat', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                        'transactionUser' => 'user', 'order_id' => $bookingId, 'serviceType' => self::FLAG,
                    ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$t('date')]];
                }
                $extra = $isParcel ? ['kind' => 'parcel', 'weightKg' => $weight, 'pricePerKg' => (float)($c['pricePerKg'] ?? 0), 'categoryId' => (string)($c['categoryId'] ?? ''),
                    'categoryTitle' => (string)($c['categoryTitle'] ?? ''), 'contents' => (string)($c['contents'] ?? ''),
                    'receiver' => is_array($c['receiver'] ?? null) ? $c['receiver'] : ['name' => '', 'phone' => ''], 'deliveryCodeAttempts' => 0] : [];
                $writes[] = ['update' => ['name' => self::name('carpool_bookings/' . $bookingId), 'fields' => array_map([self::class, 'encode'], $extra + [
                    'id' => $bookingId, 'rideId' => $rideId, 'passengerId' => $uid, 'driverId' => (string)($ride['driverId'] ?? $c['driverId'] ?? ''),
                    'sectionId' => (string)($c['sectionId'] ?? ''), 'regionId' => (string)($c['regionId'] ?? ''), 'currency' => $cur, 'seats' => $isParcel ? null : $seats,
                    'pickup' => is_array($c['pickup'] ?? null) ? $c['pickup'] : [], 'dropoff' => is_array($c['dropoff'] ?? null) ? $c['dropoff'] : [],
                    'pickupIndex' => (int)($c['pickupIndex'] ?? 0), 'dropoffIndex' => (int)($c['dropoffIndex'] ?? 0),
                    'seatPrice' => self::money((float)($c['seatPrice'] ?? 0), $d), 'subTotal' => self::money((float)($c['subTotal'] ?? $amount), $d),
                    'commission' => self::money((float)($c['commission'] ?? 0), $d), 'commissionRate' => is_array($c['commissionRate'] ?? null) ? $c['commissionRate'] : ['type' => 'fixed', 'commission' => 0],
                    'total' => self::money($amount, $d), 'departureAt' => $ride['departureAt'],
                    'status' => 'requested', 'paymentStatus' => 'paid', 'paymentMethod' => (string)$c['method'], 'paymentReference' => $ref,
                    'checkoutId' => $id, 'source' => 'website',
                ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$t('paidAt'), $t('createdAt'), $t('updatedAt')]];
                $rideField = $isParcel ? ['bookedKg' => round((is_numeric($ride['bookedKg'] ?? null) ? (float)$ride['bookedKg'] : 0.0) + $weight, 2)]
                    : ['bookedSeats' => (int)($ride['bookedSeats'] ?? 0) + $seats];
                $writes[] = ['update' => ['name' => self::name('carpool_rides/' . $rideId), 'fields' => array_map([self::class, 'encode'], $rideField)],
                    'updateMask' => ['fieldPaths' => array_keys($rideField)], 'currentDocument' => ['exists' => true], 'updateTransforms' => [$t('updatedAt')]];
                if ($isParcel) {   // D14: the code's only copy, where no app but the sender's can read it
                    $writes[] = ['update' => ['name' => self::name(self::PARCEL_CODES . '/' . $bookingId), 'fields' => array_map([self::class, 'encode'], [
                        'code' => $code, 'bookingId' => $bookingId, 'senderId' => $uid, 'rideId' => $rideId,
                    ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$t('createdAt')]];
                }
                $writes[] = ['update' => ['name' => self::name('carpool_checkouts/' . $id), 'fields' => array_map([self::class, 'encode'], [
                    'status' => 'completed', 'paymentReference' => $ref,
                ])], 'updateMask' => ['fieldPaths' => ['status', 'paymentReference']], 'currentDocument' => ['exists' => true], 'updateTransforms' => [$t('completedAt')]];
                $final = 'completed';
            }
            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => $writes]);
            if ($r->successful()) {
                return array_merge($now, ['status' => $final, 'paymentReference' => $ref], $isParcel && $final === 'completed' ? ['deliveryCode' => $code] : []);
            }
            if ($r->status() !== 409 && $r->status() !== 400) {
                break;
            }
        }
        Log::error('Carpool booking could not be completed', ['checkout' => $id]);
        throw new \RuntimeException(trans('lang.cp_book_failed'));
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not completed here). */
    public static function failBooking($id, $customerId, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadBooking($id, $customerId);
            if (!in_array($c['status'] ?? '', ['completed', 'refunded_to_wallet', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('carpool_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Carpool checkout not marked failed: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------ My trips and cancelling */

    /** The customer's bookings with their rides, the next departures first, then the past ones. */
    public static function myTrips($customerId)
    {
        if (!preg_match(self::DOC, (string)$customerId)) {
            return [];
        }
        $rows = EventShop::query('carpool_bookings', ['passengerId' => (string)$customerId], 500);
        $rides = [];
        foreach (array_unique(array_filter(array_map(function ($b) { return (string)($b['rideId'] ?? ''); }, $rows))) as $rid) {
            if (preg_match(self::DOC, $rid)) {
                $rides[$rid] = self::get('carpool_rides/' . $rid);
            }
        }
        $out = [];
        foreach ($rows as $id => $b) {
            $out[$id] = ['booking' => $b, 'ride' => $rides[$b['rideId'] ?? ''] ?? null];
        }
        $ts = function ($x) { $d = $x['ride']['departureAt'] ?? ($x['booking']['departureAt'] ?? null); return $d instanceof \DateTimeInterface ? $d->getTimestamp() : 0; };
        $now = time();
        uasort($out, function ($a, $b) use ($ts, $now) {
            $fa = $ts($a) > $now;
            $fb = $ts($b) > $now;
            if ($fa !== $fb) {
                return $fa ? -1 : 1;
            }
            return $fa ? $ts($a) <=> $ts($b) : $ts($b) <=> $ts($a);
        });
        return $out;
    }

    /** Whether cancelling now is refunded (D9): at least freeCancelHours before departure. */
    public static function refundedIfCancelled(array $ride, array $section = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $dep = ($ride['departureAt'] ?? null) instanceof \DateTimeInterface ? $ride['departureAt']->getTimestamp() : 0;
        $hours = (float)self::settings($section)['freeCancelHours'];
        return $now->getTimestamp() <= $dep - (int)round($hours * 3600);
    }

    /** Whether the passenger may still cancel: open booking, ride not started / closed, not departed. */
    public static function cancellable(array $b, array $ride = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return in_array($b['status'] ?? '', self::OPEN, true) && $ride && ($ride['status'] ?? '') === 'published'
            && ($ride['departureAt'] ?? null) instanceof \DateTimeInterface && $ride['departureAt']->getTimestamp() > $now->getTimestamp();
    }

    /**
     * The passenger cancels a booking (one transaction): status "cancelled", cancelledBy "passenger", cancelledAt = server
     * time. The admin job moves the money (D8, D9). Returns whether it will be refunded.
     */
    public static function cancel($bookingId, $customerId)
    {
        if (!preg_match(self::BOOKING_ID, (string)$bookingId) && !preg_match(self::DOC, (string)$bookingId)) {
            throw new \RuntimeException(trans('lang.cp_unknown'));
        }
        $http = self::http();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                throw new \RuntimeException(trans('lang.cp_cancel_failed'));
            }
            $read = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [self::name('carpool_bookings/' . $bookingId)]])->json();
            $b = null;
            foreach ((array)$read as $row) {
                if (isset($row['found'])) {
                    $b = self::fields($row['found']);
                }
            }
            if (!$b || (string)($b['passengerId'] ?? '') !== (string)$customerId) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                throw new \RuntimeException(trans('lang.cp_unknown'));
            }
            $rid = (string)($b['rideId'] ?? '');
            $ride = null;
            if (preg_match(self::DOC, $rid)) {
                foreach ((array)$http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [self::name('carpool_rides/' . $rid)]])->json() as $row) {
                    if (isset($row['found'])) {
                        $ride = self::fields($row['found']);
                    }
                }
            }
            if (!self::cancellable($b, $ride)) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                throw new \RuntimeException(trans('lang.cp_cannot_cancel'));
            }
            $refund = ($b['paymentStatus'] ?? '') === 'paid' && self::refundedIfCancelled($ride, self::section($ride['sectionId'] ?? ''));
            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => [[
                'update' => ['name' => self::name('carpool_bookings/' . $bookingId), 'fields' => array_map([self::class, 'encode'], [
                    'status' => 'cancelled', 'cancelledBy' => 'passenger', 'cancelReason' => 'passenger',
                ])], 'updateMask' => ['fieldPaths' => ['status', 'cancelledBy', 'cancelReason']], 'currentDocument' => ['exists' => true],
                'updateTransforms' => [['fieldPath' => 'cancelledAt', 'setToServerValue' => 'REQUEST_TIME'], ['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME']],
            ]]]);
            if ($r->successful()) {
                return $refund;
            }
            if ($r->status() !== 409 && $r->status() !== 400) {
                break;
            }
        }
        throw new \RuntimeException(trans('lang.cp_cancel_failed'));
    }

    /** A time in the site's timezone. */
    public static function display($at, $format = 'D d M Y, H:i')
    {
        return $at instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone(config('app.timezone')))->format($format) : '';
    }
}
