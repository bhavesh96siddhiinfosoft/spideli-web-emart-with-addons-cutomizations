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
            'publishNeedsVerification' => true, 'bookingNeedsVerification' => false, 'freeCancelHours' => 24,
            // F101: true = the suggested price only pre-fills the field; any seat price above 0 (admin switch on the section)
            'priceIsSuggestion' => false];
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
        [$commission, $rate] = self::bookingCommission(\App\Support\SectionRegion::forRegion($section, (string)($ride['regionId'] ?? '')), $subTotal, $code);   // F113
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

    /* ------------------------------------------------------------ parcels on rides, the Quishiba way (OF3 b; D12–D16, D22–D26)
     * A ride offers several item types (Spideli's parcel categories), each with its unit (per kg, per item, per bag of N kg set
     * by the admin), its price and its quantity: ride.parcelOffers [{categoryId, price, quantity}] (app), parcelBooked
     * {categoryId: quantity} (server). Senders may also post requests (carpool_parcel_requests) that travellers answer with
     * offers on their rides (carpool_parcel_offers); accepting an offer pays it and makes an accepted parcel. */

    const PARCEL_CODES = 'carpool_parcel_codes';
    const PARCEL_UNITS = ['kg', 'item', 'bag'];
    const REQUEST_ID = '/^cpr_[0-9]+_[a-z0-9]{10}$/';
    const OFFER_ID = '/^cpo_[0-9]+_[a-z0-9]{10}$/';

    /** The section's parcel settings (carpoolSettings.parcel), cleaned as the admin's Carpool::parcelSettings(). */
    public static function parcelSettings(array $section = null)
    {
        $p = is_array($section['carpoolSettings']['parcel'] ?? null) ? $section['carpoolSettings']['parcel'] : [];
        $num = function ($v) { return is_numeric($v) && $v >= 0 ? (float)$v : null; };
        $perKg = [];
        foreach ((array)($p['pricePerKg'] ?? []) as $rid => $l) {
            if (is_string($rid) && preg_match(self::DOC, $rid) && is_array($l) && ($num($l['min'] ?? null) !== null || $num($l['max'] ?? null) !== null)) {
                $perKg[$rid] = ['min' => $num($l['min'] ?? null), 'max' => $num($l['max'] ?? null)];
            }
        }
        $units = [];
        foreach ((array)($p['units'] ?? []) as $cid => $u) {
            if (is_string($cid) && preg_match(self::DOC, $cid) && is_array($u) && in_array($u['unit'] ?? '', self::PARCEL_UNITS, true)) {
                $bag = ($u['unit'] === 'bag' && is_numeric($u['bagKg'] ?? null) && $u['bagKg'] > 0) ? (float)$u['bagKg'] : null;
                $units[$cid] = ['unit' => $u['unit'] === 'bag' && $bag === null ? 'item' : $u['unit'], 'bagKg' => $bag];
            }
        }
        $limits = [];
        foreach ((array)($p['priceLimits'] ?? []) as $rid => $byCat) {
            foreach (is_string($rid) && preg_match(self::DOC, $rid) && is_array($byCat) ? $byCat : [] as $cid => $l) {
                if (is_string($cid) && preg_match(self::DOC, $cid) && is_array($l) && ($num($l['min'] ?? null) !== null || $num($l['max'] ?? null) !== null)) {
                    $limits[$rid][$cid] = ['min' => $num($l['min'] ?? null), 'max' => $num($l['max'] ?? null)];
                }
            }
        }
        // the item types of Carpool > Parcel item types replace the section's old lists (user, 10 Dec): they come first
        return self::itemTypes() + [
            'enabled' => ($p['enabled'] ?? false) === true,
            'maxWeightKg' => is_numeric($p['maxWeightKg'] ?? null) && $p['maxWeightKg'] > 0 ? (float)$p['maxWeightKg'] : 20.0,
            'commissionType' => in_array($p['commissionType'] ?? '', ['percentage', 'fixed'], true) ? $p['commissionType'] : 'percentage',
            'commission' => is_numeric($p['commission'] ?? null) && $p['commission'] >= 0 ? (float)$p['commission'] : 10.0,
            'categoryIds' => array_values(array_filter((array)($p['categoryIds'] ?? []), function ($x) { return is_string($x) && preg_match(self::DOC, $x); })),
            'units' => $units, 'priceLimits' => $limits, 'pricePerKg' => $perKg,
        ];
    }

    const ITEM_TYPES = 'carpool_item_types';

    /**
     * Carpool > Parcel item types (admin, user 10 Dec; replaces the section's lists): the ACTIVE item types, by order then
     * name, as the parcel settings' categoryIds / units / priceLimits / titles / icons. Unknown icons show a box.
     */
    public static function itemTypes()
    {
        $rows = EventShop::query(self::ITEM_TYPES, ['publish' => true], 500);
        uasort($rows, function ($a, $b) {
            return [(int)($a['order'] ?? 0), mb_strtolower((string)($a['title'] ?? ''))] <=> [(int)($b['order'] ?? 0), mb_strtolower((string)($b['title'] ?? ''))];
        });
        $out = ['categoryIds' => [], 'units' => [], 'priceLimits' => [], 'titles' => [], 'icons' => [], 'maxKg' => []];
        $num = function ($v) { return is_numeric($v) && $v >= 0 ? (float)$v : null; };
        foreach ($rows as $id => $t) {
            $id = (string)$id;
            $title = trim((string)($t['title'] ?? ''));
            if (!preg_match(self::DOC, $id) || $title === '' || ($t['publish'] ?? null) !== true) {
                continue;
            }
            $unit = in_array($t['unit'] ?? '', self::PARCEL_UNITS, true) ? $t['unit'] : 'kg';
            $bag = $unit === 'bag' && is_numeric($t['bagKg'] ?? null) && $t['bagKg'] > 0 ? (float)$t['bagKg'] : null;
            $out['categoryIds'][] = $id;
            $out['units'][$id] = ['unit' => $unit === 'bag' && $bag === null ? 'item' : $unit, 'bagKg' => $bag];
            // the maximum weight per parcel of a per-kg type (user, 10 Dec: moved from the section to the item type)
            $out['maxKg'][$id] = is_numeric($t['maxWeightKg'] ?? null) && $t['maxWeightKg'] > 0 ? (float)$t['maxWeightKg'] : null;
            $out['titles'][$id] = $title;
            $out['icons'][$id] = preg_match('/^fa-[a-z0-9-]{1,40}$/', (string)($t['icon'] ?? '')) ? $t['icon'] : 'fa-cube';
            foreach ((array)($t['priceLimits'] ?? []) as $rid => $l) {
                if (is_string($rid) && preg_match(self::DOC, $rid) && is_array($l) && ($num($l['min'] ?? null) !== null || $num($l['max'] ?? null) !== null)) {
                    $out['priceLimits'][$rid][$id] = ['min' => $num($l['min'] ?? null), 'max' => $num($l['max'] ?? null)];
                }
            }
        }
        return $out;
    }

    /** The heaviest parcel of a per-kg item type: its own maximum, else the section's old one (20 kg by default). */
    public static function maxKgOf(array $parcel, $categoryId)
    {
        $m = $parcel['maxKg'][(string)$categoryId] ?? null;
        return $m !== null ? (float)$m : (float)($parcel['maxWeightKg'] ?? 20.0);
    }

    /** An item type's icon (Font Awesome class), a box when unknown. */
    public static function iconOf(array $parcel, $categoryId)
    {
        return $parcel['icons'][(string)$categoryId] ?? 'fa-cube';
    }

    /** An item type's unit (per kg when the admin set nothing). */
    public static function unitOf(array $parcel, $categoryId)
    {
        return $parcel['units'][(string)$categoryId] ?? ['unit' => 'kg', 'bagKg' => null];
    }

    /** Whether a price per unit is allowed for an item type in a region (D23; a per-kg type falls back on the first pass's limits). */
    public static function priceAllowed(array $parcel, $regionId, $categoryId, $price)
    {
        $l = $parcel['priceLimits'][(string)$regionId][(string)$categoryId]
            ?? (self::unitOf($parcel, $categoryId)['unit'] === 'kg' ? ($parcel['pricePerKg'][(string)$regionId] ?? null) : null);
        return !$l || (($l['min'] === null || $price + 0.0001 >= $l['min']) && ($l['max'] === null || $price <= $l['max'] + 0.0001));
    }

    /** The item types a sender may choose: the active ones of Carpool > Parcel item types. [id => title] */
    public static function parcelCategories(array $parcel)
    {
        // Carpool > Parcel item types (user, 10 Dec): the active ones, in the admin's order
        return is_array($parcel['titles'] ?? null) ? $parcel['titles'] : [];
    }

    /**
     * The ride's item types on offer (allowed, price within the limits, room left):
     * [categoryId => ['categoryId', 'title', 'unit', 'bagKg', 'price', 'quantity', 'booked', 'free']].
     */
    public static function rideParcelOffers(array $ride, array $parcel, array $categories)
    {
        if (!$parcel['enabled']) {
            return [];
        }
        $booked = is_array($ride['parcelBooked'] ?? null) ? $ride['parcelBooked'] : [];
        $out = [];
        foreach ((array)($ride['parcelOffers'] ?? []) as $o) {
            $cid = (string)($o['categoryId'] ?? '');
            if (!isset($categories[$cid]) || !is_numeric($o['price'] ?? null) || $o['price'] < 0 || !is_numeric($o['quantity'] ?? null) || $o['quantity'] <= 0
                || !self::priceAllowed($parcel, (string)($ride['regionId'] ?? ''), $cid, (float)$o['price'])) {
                continue;
            }
            $u = self::unitOf($parcel, $cid);
            $b = is_numeric($booked[$cid] ?? null) ? (float)$booked[$cid] : 0.0;
            $out[$cid] = ['categoryId' => $cid, 'title' => $categories[$cid], 'icon' => self::iconOf($parcel, $cid), 'unit' => $u['unit'], 'bagKg' => $u['bagKg'], 'maxKg' => self::maxKgOf($parcel, $cid), 'price' => (float)$o['price'],
                'quantity' => (float)$o['quantity'], 'booked' => $b, 'free' => max(0.0, round((float)$o['quantity'] - $b, 2))];
        }
        return $out;
    }

    /** "4 kg", "2 item(s)", "1 bag(s) of 23 kg". */
    public static function qtyText($qty, $unit, $bagKg = null)
    {
        $n = rtrim(rtrim(number_format((float)$qty, 2, '.', ''), '0'), '.');
        if ($unit === 'bag') {
            return trans('lang.cp_qty_bag', ['n' => $n, 'kg' => rtrim(rtrim(number_format((float)$bagKg, 1, '.', ''), '0'), '.')]);
        }
        return trans($unit === 'item' ? 'lang.cp_qty_item' : 'lang.cp_qty_kg', ['n' => $n]);
    }

    /** A quantity in its unit: kg to 0.1 kg (at most the max per parcel), items and bags whole; null when not valid. */
    public static function cleanQty($unit, $q, $max, array $parcel, $categoryId = null)
    {
        if (!is_numeric($q)) {
            return null;
        }
        $q = $unit === 'kg' ? round((float)$q, 1) : (float)(int)$q;
        $limit = $unit === 'kg' ? min($max, self::maxKgOf($parcel, $categoryId)) : $max;
        return $q >= ($unit === 'kg' ? 0.1 : 1) && $q <= $limit + 0.0001 ? $q : null;
    }

    /** The section's parcel commission on a parcel's price: percentage, or fixed per parcel; never above the price (D13). */
    public static function parcelCommission(array $parcel, $total, $currency)
    {
        $rate = ['type' => $parcel['commissionType'], 'commission' => $parcel['commission']];
        $amount = $rate['type'] === 'percentage' ? $total * $rate['commission'] / 100 : $rate['commission'];
        return [round(min($amount, max(0.0, (float)$total)), self::decimals($currency)), $rate];
    }

    /** The rides with parcel offers going $q['from'] -> $q['to'] (on $q['date']; with room for $q['quantity'] of $q['categoryId']). */
    public static function searchParcels($sectionId, array $q, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $section = self::section($sectionId);
        $parcel = $section ? self::parcelSettings($section) : null;
        if (!$parcel || !$parcel['enabled']) {
            return [];
        }
        $cats = self::parcelCategories($parcel);
        $radius = (float)self::settings($section)['searchRadiusKm'];
        $tz = new \DateTimeZone(config('app.timezone'));
        $out = [];
        foreach (self::upcoming($sectionId, $now) as $id => $r) {
            $offers = self::rideParcelOffers($r, $parcel, $cats);
            if (!empty($q['categoryId'])) {
                $o = $offers[$q['categoryId']] ?? null;
                if (!$o || (is_numeric($q['quantity'] ?? null) && $o['free'] + 0.0001 < (float)$q['quantity'])) {
                    continue;
                }
            }
            $offers = array_filter($offers, function ($o) { return $o['free'] > 0; });
            if (!$offers) {
                continue;
            }
            if (!empty($q['date']) && \DateTimeImmutable::createFromInterface($r['departureAt'])->setTimezone($tz)->format('Y-m-d') !== $q['date']) {
                continue;
            }
            $fit = self::fit($r, $q['from'] ?? null, $q['to'] ?? null, $radius);
            if ($fit) {
                $out[] = ['id' => $id, 'ride' => $r, 'pickup' => $fit[0], 'dropoff' => $fit[1], 'offers' => $offers];
            }
        }
        return $out;
    }

    /**
     * What a sender would pay to send $quantity of item type $categoryId from point $i to point $j of a ride, or a
     * RuntimeException whose message is shown. With $customerId (booking), the customer's own checks too.
     */
    public static function parcelOffer($rideId, $i, $j, $categoryId, $quantity, $customerId = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $ride = preg_match(self::DOC, (string)$rideId) ? self::get('carpool_rides/' . $rideId) : null;
        $section = $ride ? self::section($ride['sectionId'] ?? '') : null;
        if (!$ride || !$section || ($ride['status'] ?? '') !== 'published' || !($ride['departureAt'] ?? null) instanceof \DateTimeInterface
            || $ride['departureAt']->getTimestamp() <= $now->getTimestamp()) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $parcel = self::parcelSettings($section);
        $offers = self::rideParcelOffers($ride, $parcel, self::parcelCategories($parcel));
        $offers = array_filter($offers, function ($o) { return $o['free'] > 0; });
        if (!$offers) {
            throw new \RuntimeException(trans('lang.cp_no_parcel_space'));
        }
        $o = $offers[(string)$categoryId] ?? reset($offers);
        $pts = self::points($ride);
        $i = is_numeric($i) ? (int)$i : 0;
        $j = is_numeric($j) ? (int)$j : count($pts) - 1;
        if ($i < 0 || $j <= $i || $j > count($pts) - 1) {
            throw new \RuntimeException(trans('lang.cp_part_invalid'));
        }
        $qty = self::cleanQty($o['unit'], $quantity, $o['free'], $parcel, $o['categoryId']);
        if ($qty === null) {
            throw new \RuntimeException(trans('lang.cp_qty_invalid', ['max' => self::qtyText($o['unit'] === 'kg' ? min($o['free'], self::maxKgOf($parcel, $o['categoryId'])) : $o['free'], $o['unit'], $o['bagKg'])]));
        }
        [$code, $cur, $rname] = self::regionCurrency((string)($ride['regionId'] ?? ''));
        if ($code === '' || (($ride['currency'] ?? '') !== '' && strtoupper((string)$ride['currency']) !== $code)) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $total = round($o['price'] * $qty, self::decimals($code));
        [$commission, $rate] = self::parcelCommission($parcel, $total, $code);
        $customer = null;
        if ($customerId !== null) {
            $customer = self::parcelCustomer($customerId, $ride, $section);
        }
        $ride['id'] = (string)$rideId;
        return ['ride' => $ride, 'rideId' => (string)$rideId, 'section' => $section, 'parcel' => $parcel, 'settings' => self::settings($section), 'points' => $pts,
            'pickupIndex' => $i, 'dropoffIndex' => $j, 'pickup' => $pts[$i], 'dropoff' => $pts[$j], 'offers' => $offers, 'offer' => $o, 'quantity' => $qty,
            'total' => $total, 'commission' => $commission, 'rate' => $rate, 'currency' => $code, 'currencyData' => $cur, 'regionId' => (string)($ride['regionId'] ?? ''),
            'regionName' => $rname, 'sectionId' => (string)$section['id'], 'customer' => $customer];
    }

    /** The customer sending a parcel on a ride: exists, is not its traveller, approved documents when Verify Booking is on. */
    protected static function parcelCustomer($customerId, array $ride, array $section)
    {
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
        return $customer;
    }

    /** The parcel's details from a form: [contents, receiver {name, phone}, errors]. */
    public static function parcelDetails(array $in)
    {
        $e = [];
        $contents = mb_substr(trim(preg_replace("/\r\n?/", "\n", (string)($in['contents'] ?? ''))), 0, 500);
        if ($contents === '') {
            $e[] = trans('lang.cp_err_contents');
        }
        $name = mb_substr(trim((string)($in['receiverName'] ?? '')), 0, 80);
        $phone = trim((string)($in['receiverPhone'] ?? ''));
        if ($name === '' || !preg_match('/^\+?[0-9 ]{6,20}$/', $phone)) {
            $e[] = trans('lang.cp_err_receiver');
        }
        return [$contents, ['name' => $name, 'phone' => preg_replace('/\s+/', ' ', $phone)], $e];
    }

    /** Writes a parcel checkout (carpool_checkouts, kind parcel) and starts the payment. Returns ['checkoutId', 'redirect' => url|null]. */
    protected static function openParcelCheckout(array $doc, $method, array $customer, $reason)
    {
        $ms = (int)floor(microtime(true) * 1000);
        $id = 'cpc_' . $ms . '_' . self::random(10);
        $doc = ['id' => $id, 'kind' => 'parcel', 'bookingId' => 'cpb_' . $ms . '_' . self::random(10), 'method' => $method,
            'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website'] + $doc;
        $r = self::http()->post(self::base() . '/carpool_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_book_failed'));
        }
        return ['checkoutId' => $id, 'redirect' => $method === 'wallet' ? null : self::startGateway($method, $id, $doc['amount'], $doc['currency'], $customer, $reason)];
    }

    /** A parcel booked on a ride's item type (D13, D22). */
    public static function parcelCheckout($rideId, $i, $j, $categoryId, $quantity, array $details, $customerId, $method)
    {
        $o = self::parcelOffer($rideId, $i, $j, $categoryId, $quantity, $customerId);
        [$contents, $receiver, $errors] = self::parcelDetails($details);
        if ($errors) {
            throw new \RuntimeException(implode(' ', $errors));
        }
        if (!isset(self::methods(['currency' => $o['currency'], 'regionId' => $o['regionId']])[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $d = self::decimals($o['currency']);
        $place = function ($p) { return ['name' => $p['name'], 'latitude' => $p['latitude'], 'longitude' => $p['longitude']]; };
        $it = $o['offer'];
        return self::openParcelCheckout([
            'rideId' => $o['rideId'], 'driverId' => (string)($o['ride']['driverId'] ?? ''), 'customerId' => (string)$customerId,
            'categoryId' => $it['categoryId'], 'categoryTitle' => $it['title'], 'unit' => $it['unit'], 'bagKg' => $it['bagKg'], 'quantity' => $o['quantity'],
            'unitPrice' => $it['price'], 'weightKg' => $it['unit'] === 'kg' ? $o['quantity'] : ($it['unit'] === 'bag' ? round($o['quantity'] * $it['bagKg'], 2) : null),
            'pickupIndex' => $o['pickupIndex'], 'dropoffIndex' => $o['dropoffIndex'], 'pickup' => $place($o['pickup']), 'dropoff' => $place($o['dropoff']),
            'contents' => $contents, 'receiver' => $receiver, 'subTotal' => self::money($o['total'], $d), 'commission' => self::money($o['commission'], $d),
            'commissionRate' => $o['rate'], 'amount' => self::money($o['total'], $d), 'currency' => $o['currency'], 'regionId' => $o['regionId'], 'sectionId' => $o['sectionId'],
            'departureAt' => \DateTimeImmutable::createFromInterface($o['ride']['departureAt'])->setTimezone(new \DateTimeZone('UTC')),
        ], $method, $o['customer'] ?: [], 'Spideli parcel: ' . mb_substr($o['pickup']['name'] . ' - ' . $o['dropoff']['name'], 0, 80));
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
            case 'wave': return Wave::start(self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'kratos': return KratosPay::start(self::FLOW, $amount, $currency, $reason, $who, $ok, $ko);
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

    /* ------------------------------------------------------------ senders' requests and travellers' offers (D24, D25) */

    /** open | accepted | cancelled | expired (an open request past its last date). */
    public static function requestState(array $r, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $st = in_array($r['status'] ?? 'open', ['open', 'accepted', 'cancelled'], true) ? ($r['status'] ?? 'open') : 'open';
        $to = ($r['dateTo'] ?? null) instanceof \DateTimeInterface ? $r['dateTo'] : null;
        return $st === 'open' && $to && $to->getTimestamp() < $now->getTimestamp() ? 'expired' : $st;
    }

    /** The open requests of a section (only those of $regionId when given), the newest first. [id => request] */
    public static function openRequests($sectionId, \DateTimeInterface $now = null, $regionId = '')
    {
        if (!preg_match(self::DOC, (string)$sectionId)) {
            return [];
        }
        $rows = array_filter(EventShop::query('carpool_parcel_requests', ['sectionId' => (string)$sectionId, 'status' => 'open'], 500), function ($r) use ($now, $regionId) {
            return self::requestState($r, $now) === 'open' && ((string)$regionId === '' || (string)($r['regionId'] ?? '') === (string)$regionId);
        });
        uasort($rows, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $rows;
    }

    public static function ts($v)
    {
        return $v instanceof \DateTimeInterface ? $v->getTimestamp() : 0;
    }

    /** The regions a section's requests may be in: [regionId => name], the section's regions with a currency. */
    public static function sectionRegions(array $section)
    {
        $out = [];
        foreach (array_filter((array)($section['regionIds'] ?? []), function ($x) { return is_string($x) && preg_match(self::DOC, $x); }) as $rid) {
            [$code, , $name] = self::regionCurrency($rid);
            if ($code !== '') {
                $out[$rid] = $name ?: $rid;
            }
        }
        return $out;
    }

    /** The dial code of a country (ISO code, e.g. IN -> 91), from the site's country list (public/countriesdata.json); '' unknown. */
    public static function dialCode($iso)
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            $list = json_decode((string)@file_get_contents(public_path('countriesdata.json')), true);
            foreach (is_array($list) ? $list : [] as $c) {
                if (is_array($c) && preg_match('/^[A-Z]{2}$/', (string)($c['code'] ?? '')) && preg_match('/^[0-9]{1,4}$/', (string)($c['phoneCode'] ?? ''))) {
                    $map[$c['code']] = (string)$c['phoneCode'];
                }
            }
        }
        return $map[strtoupper((string)$iso)] ?? '';
    }

    /**
     * The signed-in customer's region for a shipping request (user, 10 Dec: shown, not chosen): one of the Carpool section's
     * regions that the customer belongs to (users.regionIds), else the one of their country (users.countryISOCode = the
     * region's countryCode); null when none. ['id', 'name', 'currency', 'country' (ISO), 'dialCode' (e.g. "91")].
     */
    public static function userRegion(array $user = null, array $section = null, $visitorRegion = '', $chosen = '')
    {
        if (!$user || !$section) {
            return null;
        }
        // which of the section's regions (user, 11 Dec: carpooling works in every region the admin set on the section):
        // 1. one of the account's regions; 2. the region chosen in the site's header (cookie active_region_id); 3. the
        // account's country (ISO code, then its phone code) = a region's country; 4. the only region of the section;
        // 5. the region the customer picks on the form among the section's regions ($chosen); else none.
        $regions = self::sectionRegions($section);
        $pick = null;
        foreach ((array)($user['regionIds'] ?? []) as $rid) {
            if (is_string($rid) && isset($regions[$rid])) {
                $pick = $rid;
                break;
            }
        }
        if ($pick === null && is_string($visitorRegion) && isset($regions[$visitorRegion])) {
            $pick = $visitorRegion;
        }
        $docs = [];
        if ($pick === null) {
            $iso = strtoupper((string)($user['countryISOCode'] ?? ''));
            $phone = preg_match('/^\+?([0-9]{1,4})$/', (string)($user['countryCode'] ?? ''), $m) ? $m[1] : '';
            $byPhone = null;
            foreach (array_keys($regions) as $rid) {
                $docs[$rid] = self::get('regions/' . $rid) ?: [];
                $rc = strtoupper((string)($docs[$rid]['countryCode'] ?? ''));
                if ($iso !== '' && $rc === $iso) {
                    $pick = $rid;
                    break;
                }
                if ($byPhone === null && $phone !== '' && $rc !== '' && self::dialCode($rc) === $phone) {
                    $byPhone = $rid;
                }
            }
            $pick = $pick ?? $byPhone;
        }
        if ($pick === null && count($regions) === 1) {
            $pick = array_key_first($regions);
        }
        if ($pick === null && is_string($chosen) && isset($regions[$chosen])) {
            $pick = $chosen;
        }
        if ($pick === null) {
            return null;
        }
        $doc = $docs[$pick] ?? (self::get('regions/' . $pick) ?: []);
        $country = strtoupper((string)($doc['countryCode'] ?? ''));
        $dial = self::dialCode($country);
        if ($dial === '' && preg_match('/^\+?([0-9]{1,4})$/', (string)($user['countryCode'] ?? ''), $m)) {
            $dial = $m[1];   // the region has no country: the customer's own dial code
        }
        [$code] = self::regionCurrency($pick);
        return ['id' => $pick, 'name' => $regions[$pick], 'currency' => $code, 'country' => $country, 'dialCode' => $dial];
    }

    /**
     * A sender posts a request (D24): from, to (places), the date window, the item type and quantity, the contents, the
     * receiver, an optional budget. Returns the request id, or [errors].
     */
    public static function createRequest($sectionId, $customerId, array $in, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $section = self::section($sectionId);
        $parcel = $section ? self::parcelSettings($section) : null;
        if (!$parcel || !$parcel['enabled']) {
            throw new \RuntimeException(trans('lang.cp_ride_unavailable'));
        }
        $e = [];
        $place = function ($k) use ($in) {
            $lat = $in[$k . 'Lat'] ?? null;
            $lng = $in[$k . 'Lng'] ?? null;
            $name = mb_substr(trim((string)($in[$k . 'Name'] ?? '')), 0, 120);
            return is_numeric($lat) && is_numeric($lng) && abs($lat) <= 90 && abs($lng) <= 180 && $name !== '' ? ['name' => $name, 'latitude' => (float)$lat, 'longitude' => (float)$lng] : null;
        };
        $from = $place('from');
        $to = $place('to');
        if (!$from || !$to) {
            $e[] = trans('lang.cp_choose_place');
        }
        $tz = new \DateTimeZone(config('app.timezone'));
        $d1 = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($in['dateFrom'] ?? ''), $tz);
        $d2 = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($in['dateTo'] ?? ''), $tz);
        $today = $now->setTimezone($tz)->setTime(0, 0);
        if (!$d1 || !$d2 || $d2 < $d1 || $d2 < $today || $d2 > $today->modify('+1 year')) {
            $e[] = trans('lang.cp_err_dates');
        }
        $cats = self::parcelCategories($parcel);
        $cid = (string)($in['categoryId'] ?? '');
        $u = self::unitOf($parcel, $cid);
        $qty = isset($cats[$cid]) ? self::cleanQty($u['unit'], $in['quantity'] ?? null, $u['unit'] === 'kg' ? self::maxKgOf($parcel, $cid) : 50, $parcel, $cid) : null;
        if (!isset($cats[$cid])) {
            $e[] = trans('lang.cp_err_category');
        } elseif ($qty === null) {
            $e[] = trans('lang.cp_qty_invalid', ['max' => self::qtyText($u['unit'] === 'kg' ? self::maxKgOf($parcel, $cid) : 50, $u['unit'], $u['bagKg'])]);
        }
        // the region is the customer's (not chosen); the receiver's phone gets the region's dial code (user, 10 Dec)
        $region = self::userRegion(preg_match(self::DOC, (string)$customerId) ? (self::get('users/' . $customerId) ?: null) : null, $section,
            (string)($_COOKIE['active_region_id'] ?? ''), (string)($in['regionId'] ?? ''));
        $raw = trim((string)($in['receiverPhone'] ?? ''));
        if ($region && $region['dialCode'] !== '' && strpos($raw, '+' . $region['dialCode']) === 0) {
            $raw = substr($raw, strlen($region['dialCode']) + 1);   // typed with its "+code" anyway: not twice
        }
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if ($region && $region['dialCode'] !== '') {
            $in['receiverPhone'] = $digits !== '' && strlen($digits) >= 5 && strlen($digits) <= 14 ? '+' . $region['dialCode'] . ' ' . $digits : 'bad';
        }
        [$contents, $receiver, $de] = self::parcelDetails($in);
        $e = array_merge($e, $de);
        $rid = $region ? $region['id'] : '';
        [$code] = $rid !== '' ? self::regionCurrency($rid) : [''];
        $budget = trim((string)($in['budget'] ?? ''));
        if ($budget !== '' && (!is_numeric($budget) || $budget <= 0 || $budget > 100000000)) {
            $e[] = trans('lang.cp_err_budget');
        }
        if ($rid === '' || $code === '') {
            $e[] = trans('lang.cp_err_no_region');
        }
        if ($e) {
            return array_values(array_unique($e));
        }
        $ms = (int)floor(microtime(true) * 1000);
        $id = 'cpr_' . $ms . '_' . self::random(10);
        $utc = new \DateTimeZone('UTC');
        $doc = ['id' => $id, 'senderId' => (string)$customerId, 'sectionId' => (string)$sectionId, 'regionId' => $rid, 'currency' => $code, 'from' => $from, 'to' => $to,
            'dateFrom' => $d1->setTimezone($utc), 'dateTo' => $d2->setTime(23, 59, 59)->setTimezone($utc), 'categoryId' => $cid, 'categoryTitle' => $cats[$cid], 'categoryIcon' => self::iconOf($parcel, $cid),
            'unit' => $u['unit'], 'bagKg' => $u['bagKg'], 'quantity' => $qty, 'contents' => $contents, 'receiver' => $receiver,
            'budget' => $budget === '' ? null : round((float)$budget, self::decimals($code)), 'status' => 'open', 'source' => 'website',
            'createdAt' => $now->setTimezone($utc), 'updatedAt' => $now->setTimezone($utc)];
        $r = self::http()->post(self::base() . '/carpool_parcel_requests?documentId=' . $id, ['fields' => array_map([self::class, 'encode'], $doc)]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_book_failed'));
        }
        return $id;
    }

    /** The request and its offers (the newest first). */
    public static function requestWithOffers($requestId)
    {
        $r = preg_match(self::REQUEST_ID, (string)$requestId) || preg_match(self::DOC, (string)$requestId) ? self::get('carpool_parcel_requests/' . $requestId) : null;
        if (!$r) {
            throw new \RuntimeException(trans('lang.cp_unknown'));
        }
        $r['id'] = (string)$requestId;
        $offers = EventShop::query('carpool_parcel_offers', ['requestId' => (string)$requestId], 200);
        uasort($offers, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return [$r, $offers];
    }

    /** A traveller's published rides of a section, departing later (to make an offer on). [id => ride] */
    public static function travellerRides($sectionId, $uid, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (!preg_match(self::DOC, (string)$uid) || !preg_match(self::DOC, (string)$sectionId)) {
            return [];
        }
        return array_filter(EventShop::query('carpool_rides', ['driverId' => (string)$uid, 'status' => 'published'], 200), function ($r) use ($sectionId, $now) {
            return ($r['sectionId'] ?? '') === $sectionId && ($r['departureAt'] ?? null) instanceof \DateTimeInterface && $r['departureAt']->getTimestamp() > $now->getTimestamp();
        });
    }

    /**
     * A traveller makes (or replaces) an offer on an open request, on one of their published rides (D24, D25): the total
     * price for the request's quantity, within the limits per unit, and a note. Returns the offer id.
     */
    public static function makeOffer($requestId, $uid, $rideId, $price, $note, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        [$r, $offers] = self::requestWithOffers($requestId);
        $section = self::section($r['sectionId'] ?? '');
        if (!$section || self::requestState($r, $now) !== 'open') {
            throw new \RuntimeException(trans('lang.cp_request_not_open'));
        }
        if ((string)$uid === (string)($r['senderId'] ?? '')) {
            throw new \RuntimeException(trans('lang.cp_own_request'));
        }
        $me = preg_match(self::DOC, (string)$uid) ? self::get('users/' . $uid) : null;
        if (!$me || (self::settings($section)['publishNeedsVerification'] && ($me['carpoolDocumentVerify'] ?? null) !== true)) {
            throw new \RuntimeException(trans('lang.cp_offer_needs_verification'));
        }
        $rides = self::travellerRides($r['sectionId'], $uid, $now);
        if (!isset($rides[(string)$rideId])) {
            throw new \RuntimeException(trans('lang.cp_offer_choose_ride'));
        }
        $parcel = self::parcelSettings($section);
        $d = self::decimals((string)($r['currency'] ?? ''));
        $price = is_numeric($price) ? round((float)$price, $d) : 0;
        $qty = is_numeric($r['quantity'] ?? null) && $r['quantity'] > 0 ? (float)$r['quantity'] : 1.0;
        if ($price <= 0 || !self::priceAllowed($parcel, (string)($r['regionId'] ?? ''), (string)($r['categoryId'] ?? ''), $price / $qty)) {
            throw new \RuntimeException(trans('lang.cp_offer_price_invalid'));
        }
        foreach ($offers as $oid => $o) {   // one offer per traveller: an older pending one is withdrawn
            if (($o['travellerId'] ?? '') === (string)$uid && ($o['status'] ?? '') === 'pending') {
                self::patch('carpool_parcel_offers/' . $oid, ['status' => 'withdrawn', 'updatedAt' => $now->setTimezone(new \DateTimeZone('UTC'))]);
            }
        }
        $id = 'cpo_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $utc = $now->setTimezone(new \DateTimeZone('UTC'));
        $res = self::http()->post(self::base() . '/carpool_parcel_offers?documentId=' . $id, ['fields' => array_map([self::class, 'encode'], [
            'id' => $id, 'requestId' => (string)$requestId, 'travellerId' => (string)$uid, 'rideId' => (string)$rideId, 'price' => $price,
            'currency' => (string)($r['currency'] ?? ''), 'note' => mb_substr(trim((string)$note), 0, 300), 'status' => 'pending', 'source' => 'website',
            'createdAt' => $utc, 'updatedAt' => $utc,
        ])]);
        if (!$res->successful()) {
            throw new \RuntimeException(trans('lang.cp_book_failed'));
        }
        return $id;
    }

    /** The traveller withdraws their pending offer. */
    public static function withdrawOffer($offerId, $uid)
    {
        $o = preg_match(self::OFFER_ID, (string)$offerId) || preg_match(self::DOC, (string)$offerId) ? self::get('carpool_parcel_offers/' . $offerId) : null;
        if (!$o || (string)($o['travellerId'] ?? '') !== (string)$uid || ($o['status'] ?? '') !== 'pending') {
            throw new \RuntimeException(trans('lang.cp_unknown'));
        }
        self::patch('carpool_parcel_offers/' . $offerId, ['status' => 'withdrawn', 'updatedAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]);
        return (string)($o['requestId'] ?? '');
    }

    /** The sender closes their open request. */
    public static function closeRequest($requestId, $uid)
    {
        [$r] = self::requestWithOffers($requestId);
        if ((string)($r['senderId'] ?? '') !== (string)$uid || ($r['status'] ?? 'open') !== 'open') {
            throw new \RuntimeException(trans('lang.cp_request_not_open'));
        }
        self::patch('carpool_parcel_requests/' . $requestId, ['status' => 'cancelled', 'cancelledBy' => 'sender', 'updatedAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]);
    }

    /** The sender accepts an offer and pays it (D24): the checkout of an accepted parcel on the traveller's ride. */
    public static function offerCheckout($requestId, $offerId, $customerId, $method, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        [$r, $offers] = self::requestWithOffers($requestId);
        if ((string)($r['senderId'] ?? '') !== (string)$customerId || self::requestState($r, $now) !== 'open') {
            throw new \RuntimeException(trans('lang.cp_request_not_open'));
        }
        $o = $offers[(string)$offerId] ?? null;
        if (!$o || ($o['status'] ?? '') !== 'pending') {
            throw new \RuntimeException(trans('lang.cp_offer_gone'));
        }
        $ride = preg_match(self::DOC, (string)($o['rideId'] ?? '')) ? self::get('carpool_rides/' . $o['rideId']) : null;
        $section = self::section($r['sectionId'] ?? '');
        if (!$ride || !$section || ($ride['status'] ?? '') !== 'published' || !($ride['departureAt'] ?? null) instanceof \DateTimeInterface
            || $ride['departureAt']->getTimestamp() <= $now->getTimestamp() || (string)($ride['driverId'] ?? '') !== (string)($o['travellerId'] ?? '')) {
            throw new \RuntimeException(trans('lang.cp_offer_gone'));
        }
        $customer = self::parcelCustomer($customerId, $ride, $section);
        $cur = (string)($r['currency'] ?? '');
        if (!isset(self::methods(['currency' => $cur, 'regionId' => (string)($r['regionId'] ?? '')])[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $d = self::decimals($cur);
        $total = round((float)$o['price'], $d);
        [$commission, $rate] = self::parcelCommission(self::parcelSettings($section), $total, $cur);
        $qty = (float)($r['quantity'] ?? 0);
        return self::openParcelCheckout([
            'rideId' => (string)$o['rideId'], 'driverId' => (string)$o['travellerId'], 'customerId' => (string)$customerId, 'requestId' => (string)$requestId, 'offerId' => (string)$offerId,
            'categoryId' => (string)($r['categoryId'] ?? ''), 'categoryTitle' => (string)($r['categoryTitle'] ?? ''), 'unit' => (string)($r['unit'] ?? 'kg'), 'bagKg' => $r['bagKg'] ?? null,
            'quantity' => $qty, 'unitPrice' => $qty > 0 ? round($total / $qty, 2) : $total,
            'weightKg' => ($r['unit'] ?? 'kg') === 'kg' ? $qty : (($r['unit'] ?? '') === 'bag' ? round($qty * (float)($r['bagKg'] ?? 0), 2) : null),
            'pickupIndex' => null, 'dropoffIndex' => null, 'pickup' => $r['from'] ?? [], 'dropoff' => $r['to'] ?? [], 'contents' => (string)($r['contents'] ?? ''),
            'receiver' => is_array($r['receiver'] ?? null) ? $r['receiver'] : ['name' => '', 'phone' => ''],
            'subTotal' => self::money($total, $d), 'commission' => self::money($commission, $d), 'commissionRate' => $rate, 'amount' => self::money($total, $d),
            'currency' => $cur, 'regionId' => (string)($r['regionId'] ?? ''), 'sectionId' => (string)($r['sectionId'] ?? ''),
            'departureAt' => \DateTimeImmutable::createFromInterface($ride['departureAt'])->setTimezone(new \DateTimeZone('UTC')),
        ], $method, $customer, 'Spideli parcel: ' . mb_substr(self::placeName($r['from'] ?? '') . ' - ' . self::placeName($r['to'] ?? ''), 0, 80));
    }

    public static function placeName($p)
    {
        return is_array($p) ? trim((string)($p['name'] ?? '')) : (string)$p;
    }

    /** Public cards of people (first name, initials, photo, rating) for the Quishiba-style lists: [uid => card]. */
    public static function peopleOf(array $ids)
    {
        $out = [];
        foreach (array_slice(array_values(array_unique(array_filter(array_map('strval', $ids), function ($x) { return preg_match(self::DOC, $x); }))), 0, 100) as $uid) {
            $c = self::driverCard(self::get('users/' . $uid) ?: []);
            $c['initials'] = mb_strtoupper(mb_substr($c['firstName'] ?: '?', 0, 2));
            $out[$uid] = $c;
        }
        return $out;
    }

    /** The customer's own requests, the newest first. */
    public static function myRequests($customerId)
    {
        if (!preg_match(self::DOC, (string)$customerId)) {
            return [];
        }
        $rows = EventShop::query('carpool_parcel_requests', ['senderId' => (string)$customerId], 200);
        uasort($rows, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $rows;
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
            case 'wave': $url = Wave::start(self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
            case 'kratos': $url = KratosPay::start(self::FLOW, $amount, $o['currency'], $reason, $who, $ok, $ko); break;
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
        $catId = (string)($c['categoryId'] ?? '');
        $qty = $isParcel ? (float)($c['quantity'] ?? 0) : 0.0;
        $fromOffer = $isParcel && !empty($c['offerId']) && !empty($c['requestId']);   // D24: an offer accepted on a request
        $reqPath = $fromOffer ? 'carpool_parcel_requests/' . $c['requestId'] : '';
        $offerPath = $fromOffer ? 'carpool_parcel_offers/' . $c['offerId'] : '';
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
            $read = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => array_merge([
                self::name('carpool_checkouts/' . $id), self::name('carpool_rides/' . $rideId), self::name('users/' . $uid),
            ], $fromOffer ? [self::name($reqPath), self::name($offerPath)] : [])])->json();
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
            if ($fromOffer) {   // the request still open and the offer still pending: no room check (the traveller offered it)
                $req = $docs[$reqPath] ?? null;
                $off = $docs[$offerPath] ?? null;
                $room = $req && ($req['status'] ?? '') === 'open' && $off && ($off['status'] ?? '') === 'pending';
            } elseif ($isParcel) {   // room left on the ride's offer for this item type
                $offerQty = 0.0;
                foreach ((array)($ride['parcelOffers'] ?? []) as $po) {
                    if ((string)($po['categoryId'] ?? '') === $catId && is_numeric($po['quantity'] ?? null)) {
                        $offerQty = (float)$po['quantity'];
                    }
                }
                $bookedMap = is_array($ride['parcelBooked'] ?? null) ? $ride['parcelBooked'] : [];
                $room = $offerQty - (float)($bookedMap[$catId] ?? 0) + 0.0001 >= $qty;
            } else {
                $room = self::freeSeats($ride ?: []) >= $seats;
            }
            $seatsOk = $ride && ($ride['status'] ?? '') === 'published' && $dep > time() && $room;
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
                $extra = $isParcel ? ['kind' => 'parcel', 'categoryId' => $catId, 'categoryTitle' => (string)($c['categoryTitle'] ?? ''),
                    'unit' => in_array($c['unit'] ?? '', self::PARCEL_UNITS, true) ? $c['unit'] : 'kg', 'bagKg' => is_numeric($c['bagKg'] ?? null) ? (float)$c['bagKg'] : null,
                    'quantity' => $qty, 'unitPrice' => (float)($c['unitPrice'] ?? 0), 'weightKg' => is_numeric($c['weightKg'] ?? null) ? (float)$c['weightKg'] : null,
                    'contents' => (string)($c['contents'] ?? ''), 'receiver' => is_array($c['receiver'] ?? null) ? $c['receiver'] : ['name' => '', 'phone' => ''],
                    'deliveryCodeAttempts' => 0] + ($fromOffer ? ['requestId' => (string)$c['requestId'], 'offerId' => (string)$c['offerId']] : []) : [];
                $writes[] = ['update' => ['name' => self::name('carpool_bookings/' . $bookingId), 'fields' => array_map([self::class, 'encode'], $extra + [
                    'id' => $bookingId, 'rideId' => $rideId, 'passengerId' => $uid, 'driverId' => (string)($ride['driverId'] ?? $c['driverId'] ?? ''),
                    'sectionId' => (string)($c['sectionId'] ?? ''), 'regionId' => (string)($c['regionId'] ?? ''), 'currency' => $cur, 'seats' => $isParcel ? null : $seats,
                    'pickup' => is_array($c['pickup'] ?? null) ? $c['pickup'] : [], 'dropoff' => is_array($c['dropoff'] ?? null) ? $c['dropoff'] : [],
                    'pickupIndex' => is_numeric($c['pickupIndex'] ?? null) ? (int)$c['pickupIndex'] : null, 'dropoffIndex' => is_numeric($c['dropoffIndex'] ?? null) ? (int)$c['dropoffIndex'] : null,
                    'seatPrice' => self::money((float)($c['seatPrice'] ?? 0), $d), 'subTotal' => self::money((float)($c['subTotal'] ?? $amount), $d),
                    'commission' => self::money((float)($c['commission'] ?? 0), $d), 'commissionRate' => is_array($c['commissionRate'] ?? null) ? $c['commissionRate'] : ['type' => 'fixed', 'commission' => 0],
                    'total' => self::money($amount, $d), 'departureAt' => $ride['departureAt'],
                    'status' => $fromOffer ? 'accepted' : 'requested', 'paymentStatus' => 'paid', 'paymentMethod' => (string)$c['method'], 'paymentReference' => $ref,
                    'checkoutId' => $id, 'source' => 'website',
                ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$t('paidAt'), $t('createdAt'), $t('updatedAt')]];
                if ($fromOffer && !is_array($ride['parcelOffers'] ?? null)) {
                    // mirrors the admin's Carpool::releaseFields(), which gives this back on a cancel or refund
                    $rideField = is_numeric($c['weightKg'] ?? null) ? ['bookedKg' => round((float)($ride['bookedKg'] ?? 0) + (float)$c['weightKg'], 2)] : [];
                } elseif ($isParcel) {
                    $bookedMap = is_array($ride['parcelBooked'] ?? null) ? $ride['parcelBooked'] : [];
                    $bookedMap[$catId] = round((float)($bookedMap[$catId] ?? 0) + $qty, 2);
                    $rideField = ['parcelBooked' => $bookedMap];
                } else {
                    $rideField = ['bookedSeats' => (int)($ride['bookedSeats'] ?? 0) + $seats];
                }
                if ($rideField) {
                    $writes[] = ['update' => ['name' => self::name('carpool_rides/' . $rideId), 'fields' => array_map([self::class, 'encode'], $rideField)],
                        'updateMask' => ['fieldPaths' => array_keys($rideField)], 'currentDocument' => ['exists' => true], 'updateTransforms' => [$t('updatedAt')]];
                }
                if ($fromOffer) {   // D24: the offer accepted, the request answered
                    $writes[] = ['update' => ['name' => self::name($offerPath), 'fields' => array_map([self::class, 'encode'], ['status' => 'accepted', 'bookingId' => $bookingId])],
                        'updateMask' => ['fieldPaths' => ['status', 'bookingId']], 'currentDocument' => ['exists' => true], 'updateTransforms' => [$t('updatedAt')]];
                    $writes[] = ['update' => ['name' => self::name($reqPath), 'fields' => array_map([self::class, 'encode'], ['status' => 'accepted', 'acceptedOfferId' => (string)$c['offerId'], 'bookingId' => $bookingId])],
                        'updateMask' => ['fieldPaths' => ['status', 'acceptedOfferId', 'bookingId']], 'currentDocument' => ['exists' => true], 'updateTransforms' => [$t('updatedAt')]];
                }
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
                if ($fromOffer && $final === 'completed') {   // the other pending offers of the request are declined
                    try {
                        foreach (EventShop::query('carpool_parcel_offers', ['requestId' => (string)$c['requestId'], 'status' => 'pending'], 200) as $oid => $o) {
                            self::patch('carpool_parcel_offers/' . $oid, ['status' => 'declined']);
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Carpool: other offers not declined: ' . $e->getMessage());
                    }
                }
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
