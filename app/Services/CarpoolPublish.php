<?php

namespace App\Services;

/**
 * Carpool (OF3 a): a driver publishes a ride ON THE WEBSITE (user, 11 Dec: "as the Poolmate web"), with Poolmate's four steps:
 *   1. from, to (Google places), date and time, one of the driver's cars (or "Add vehicle": carpool_vehicles, as the app);
 *   2. the stop-overs, in order;
 *   3. the passenger options: seats offered, women only, at most 2 in the back, luggage;
 *   4. the price per seat for each part of the route (pre-filled with the suggested price, within the section's price
 *      variation), the travel preferences (saved on the profile if asked), a note; then Publish.
 * The ride is written as the app writes it (APP-SPEC-CARPOOL-PEOPLE §2.5), with the same rules: carpoolDocumentVerify when the
 * section's publishNeedsVerification, hoursBetweenRides between the driver's departures, totalSeats <= the car's seats - 1,
 * each leg's price within suggested +- priceVariationPercent (the suggested price per seat = the leg's km x the price per km of
 * the car's vehicle type, `carpool_vehicle_types.pricePerKm` (admin Carpool > Vehicle Type, D30); no type / no price = any price > 0).
 * F101: with the section's carpoolSettings.priceIsSuggestion on, the suggested price only pre-fills: any price > 0.
 * The legs' km and minutes come from Google directions in the browser; the server checks them against the straight distance.
 * Parcel room stays in the app / the Send a parcel flow (user, 11 Dec). Rides are not paid here.
 */
class CarpoolPublish extends CarpoolShop
{
    const RIDE_ID = '/^cpt_[0-9]+_[a-z0-9]{10}$/';
    const MAX_STOPS = 5;
    const MAX_LUGGAGE = 5;

    /* ------------------------------------------------------------ what the forms need */

    /** The driver's cars (carpool_vehicles of the user), the newest first. [id => car] */
    public static function vehicles($uid)
    {
        if (!preg_match(self::DOC, (string)$uid)) {
            return [];
        }
        $rows = EventShop::query('carpool_vehicles', ['userId' => (string)$uid], 50);
        uasort($rows, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $rows;
    }

    /** The vehicle types of the Carpool section (Vehicle Type screen), active ones, by name. [id => type] */
    /**
     * Carpool's own vehicle types (admin Carpool > Vehicle Type, user 11 Dec D30, as Poolmate; no longer the section's
     * vehicle_type), active ones, by order then name. [id => type {name, pricePerKm, …}] ($sectionId kept for the callers.)
     */
    public static function vehicleTypes($sectionId = null)
    {
        $rows = array_filter(EventShop::query('carpool_vehicle_types', [], 500), function ($t) { return ($t['active'] ?? true) !== false && trim((string)($t['name'] ?? '')) !== ''; });
        uasort($rows, function ($a, $b) { return [(int)($a['order'] ?? 0), mb_strtolower((string)($a['name'] ?? ''))] <=> [(int)($b['order'] ?? 0), mb_strtolower((string)($b['name'] ?? ''))]; });
        return $rows;
    }

    /**
     * Carpool's own catalogue (admin Carpool > Vehicle Brand / Vehicle Model, D30; no longer Car Make / Car Model): [brands
     * [id => name], models [id => [name, makeId]]], active ones (a model of an inactive brand left out).
     */
    public static function catalogue()
    {
        $makes = $models = [];
        foreach (EventShop::query('carpool_vehicle_brands', [], 2000) as $id => $m) {
            if (($m['active'] ?? true) !== false && trim((string)($m['name'] ?? '')) !== '') {
                $makes[$id] = trim((string)$m['name']);
            }
        }
        asort($makes, SORT_NATURAL | SORT_FLAG_CASE);
        foreach (EventShop::query('carpool_vehicle_models', [], 5000) as $id => $m) {
            $mk = (string)($m['brandId'] ?? '');
            if (($m['active'] ?? true) !== false && isset($makes[$mk]) && trim((string)($m['name'] ?? '')) !== '') {
                $models[$id] = ['name' => trim((string)$m['name']), 'makeId' => $mk];
            }
        }
        uasort($models, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
        return [$makes, $models];
    }

    /** The price per km of a carpool vehicle type (the suggested price per seat per km), or null. */
    public static function pricePerKm(array $types, $typeId)
    {
        $v = $types[(string)$typeId]['pricePerKm'] ?? null;
        return is_numeric($v) && $v > 0 ? (float)$v : null;
    }

    /** A car photo the customer uploaded to their own folder in Storage (carpool_vehicles/{uid}/). */
    public static function ownPhoto($url, $uid)
    {
        return is_string($url) && preg_match('#^https://firebasestorage\.googleapis\.com/v0/b/[^/?\#]+/o/carpool_vehicles%2F' . preg_quote(rawurlencode((string)$uid), '#') . '%2F[^\s"<>]+$#', $url);
    }

    const MAX_CAR_PHOTOS = 3;

    /** The driver's rides still to come or under way (published / ongoing), the soonest first. [id => ride] */
    public static function myRides($uid, \DateTimeInterface $now = null)
    {
        if (!preg_match(self::DOC, (string)$uid)) {
            return [];
        }
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $rows = array_filter(EventShop::query('carpool_rides', ['driverId' => (string)$uid], 500), function ($r) use ($now) {
            $st = (string)($r['status'] ?? '');
            return ($st === 'ongoing') || ($st === 'published' && ($r['departureAt'] ?? null) instanceof \DateTimeInterface && $r['departureAt']->getTimestamp() > $now->getTimestamp() - 3 * 3600);
        });
        uasort($rows, function ($a, $b) { return self::ts($a['departureAt'] ?? null) <=> self::ts($b['departureAt'] ?? null); });
        return $rows;
    }

    /** Whether the customer may publish now: [ok, reason text key or ''] (Poolmate's "Verify Publish"). */
    public static function canPublish(array $user = null, array $section = null)
    {
        if ($user === null || !$section) {
            return [false, 'cp_pub_sign_in'];
        }
        if (self::settings($section)['publishNeedsVerification'] && ($user['carpoolDocumentVerify'] ?? null) !== true) {
            return [false, ($user['carpoolDocumentVerify'] ?? null) === false ? 'cp_pub_docs_pending' : 'cp_pub_docs_needed'];
        }
        return [true, ''];
    }

    /* ------------------------------------------------------------ writing */

    /**
     * "Add vehicle" (Poolmate's step 1 button and the carpool profile): a car of the customer, as the app writes it; with $editId
     * (the profile's Edit) that car of the customer is updated instead. Returns [id, car] or [errors].
     */
    public static function addVehicle($uid, array $section, array $in, $editId = null)
    {
        $e = [];
        $old = null;
        if ($editId !== null) {
            $old = preg_match(self::DOC, (string)$editId) ? self::get('carpool_vehicles/' . $editId) : null;
            if (!$old || (string)($old['userId'] ?? '') !== (string)$uid) {
                return [trans('lang.cp_pub_err_vehicle')];
            }
        }
        $types = self::vehicleTypes($section['id'] ?? '');
        [$makes, $models] = self::catalogue();
        $typeId = (string)($in['vehicleTypeId'] ?? '');
        if ($types && !isset($types[$typeId])) {
            $e[] = trans('lang.cp_veh_err_type');
        }
        $makeId = (string)($in['makeId'] ?? '');
        $modelId = (string)($in['modelId'] ?? '');
        if (!isset($makes[$makeId])) {
            $e[] = trans('lang.cp_veh_err_make');
        } elseif (!isset($models[$modelId]) || $models[$modelId]['makeId'] !== $makeId) {
            $e[] = trans('lang.cp_veh_err_model');
        }
        $plate = mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string)($in['plateNumber'] ?? ''))));
        if ($plate === '' || mb_strlen($plate) > 20 || !preg_match('/^[\p{L}\p{N} -]+$/u', $plate)) {
            $e[] = trans('lang.cp_veh_err_plate');
        }
        $color = mb_substr(trim((string)($in['color'] ?? '')), 0, 30);
        if ($color === '') {
            $e[] = trans('lang.cp_veh_err_color');
        }
        $year = (int)($in['year'] ?? 0);
        $maxYear = (int)gmdate('Y') + 1;
        if ($year < 1980 || $year > $maxYear) {
            $e[] = trans('lang.cp_veh_err_year', ['max' => $maxYear]);
        }
        $seats = (int)($in['seats'] ?? 0);
        if ($seats < 2 || $seats > 9) {
            $e[] = trans('lang.cp_veh_err_seats');
        }
        // the car's photos (Poolmate asks for at least one): uploaded in the browser to Storage carpool_vehicles/{uid}/
        $photos = array_values(array_unique(array_filter(array_map('strval', (array)($in['photos'] ?? [])), function ($u) use ($uid) { return self::ownPhoto($u, $uid); })));
        if (!$photos && $old && !array_key_exists('photos', $in)) {
            $photos = array_values(array_filter((array)($old['photos'] ?? []), 'is_string'));
        }
        if (!$photos) {
            $e[] = trans('lang.cp_veh_err_photo');
        } elseif (count($photos) > self::MAX_CAR_PHOTOS) {
            $e[] = trans('lang.cp_veh_err_photos_max', ['n' => self::MAX_CAR_PHOTOS]);
        }
        $region = self::userRegion(self::get('users/' . $uid) ?: null, $section, (string)($_COOKIE['active_region_id'] ?? ''), (string)($in['regionId'] ?? ($old['regionId'] ?? '')));
        if (!$region) {
            $e[] = trans('lang.cp_pub_err_region');
        }
        if ($e) {
            return array_values(array_unique($e));
        }
        $id = $old ? (string)$editId : 'cpv_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $car = ['id' => $id, 'userId' => (string)$uid, 'regionId' => $region['id'], 'vehicleTypeId' => $typeId, 'makeId' => $makeId, 'makeName' => $makes[$makeId],
            'modelId' => $modelId, 'modelName' => $models[$modelId]['name'], 'plateNumber' => $plate, 'color' => $color, 'year' => $year, 'seats' => $seats, 'photos' => $photos,
            'source' => 'website'];
        if ($old) {
            unset($car['id'], $car['userId'], $car['source']);
            $r = self::http()->post(self::base() . ':commit', ['writes' => [['update' => ['name' => self::name('carpool_vehicles/' . $id), 'fields' => array_map([self::class, 'encode'], $car)],
                'updateMask' => ['fieldPaths' => array_keys($car)], 'currentDocument' => ['exists' => true],
                'updateTransforms' => [['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME']]]]]);
            if (!$r->successful()) {
                throw new \RuntimeException(trans('lang.cp_pub_failed'));
            }
            return [$id, $car + $old];
        }
        self::create('carpool_vehicles/' . $id, $car);
        return [$id, $car];
    }

    /**
     * Publish a ride (step 4's button). $in: fromName/fromLat/fromLng, toName/toLat/toLng, stops [{name, lat, lng}], date
     * "Y-m-d", time "H:i", vehicleId, seats, womenOnly, maxTwoInBack, luggage, legKm [], legMin [], prices [], notes,
     * preferences {topic: code}, savePreferences. Returns the ride id, or [errors].
     */
    public static function publish($uid, array $section, array $in, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $user = preg_match(self::DOC, (string)$uid) ? (self::get('users/' . $uid) ?: null) : null;
        [$ok, $why] = self::canPublish($user, $section);
        if (!$ok) {
            return [trans('lang.' . $why)];
        }
        $set = self::settings($section);
        $e = [];
        // the route: from, the stop-overs, to (Google places: a name and coordinates each)
        $place = function ($name, $lat, $lng) {
            $name = mb_substr(trim((string)$name), 0, 120);
            return $name !== '' && is_numeric($lat) && is_numeric($lng) && abs((float)$lat) <= 90 && abs((float)$lng) <= 180 && !((float)$lat == 0 && (float)$lng == 0)
                ? ['name' => $name, 'address' => $name, 'latitude' => (float)$lat, 'longitude' => (float)$lng] : null;
        };
        $from = $place($in['fromName'] ?? '', $in['fromLat'] ?? null, $in['fromLng'] ?? null);
        $to = $place($in['toName'] ?? '', $in['toLat'] ?? null, $in['toLng'] ?? null);
        if (!$from || !$to) {
            $e[] = trans('lang.cp_choose_place');
        }
        $stops = [];
        foreach (array_slice(array_values((array)($in['stops'] ?? [])), 0, self::MAX_STOPS + 1) as $s) {
            $p = is_array($s) ? $place($s['name'] ?? '', $s['lat'] ?? null, $s['lng'] ?? null) : null;
            if ($p) {
                $stops[] = $p;
            }
        }
        if (count($stops) > self::MAX_STOPS) {
            $e[] = trans('lang.cp_pub_err_stops', ['n' => self::MAX_STOPS]);
            $stops = array_slice($stops, 0, self::MAX_STOPS);
        }
        // the departure (the site's time zone, as every carpool date shown on the website)
        $tz = new \DateTimeZone(config('app.timezone'));
        $dep = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string)($in['date'] ?? '') . ' ' . (string)($in['time'] ?? ''), $tz);
        if (!$dep || $dep->format('Y-m-d H:i') !== (string)($in['date'] ?? '') . ' ' . (string)($in['time'] ?? '')) {
            $e[] = trans('lang.cp_pub_err_date');
            $dep = null;
        } elseif ($dep->getTimestamp() < $now->getTimestamp() + 30 * 60) {
            $e[] = trans('lang.cp_pub_err_past');
        } elseif ($dep->getTimestamp() > $now->getTimestamp() + 180 * 86400) {
            $e[] = trans('lang.cp_pub_err_far');
        }
        // the car
        $vehicleId = (string)($in['vehicleId'] ?? '');
        $car = preg_match(self::DOC, $vehicleId) ? self::get('carpool_vehicles/' . $vehicleId) : null;
        if (!$car || (string)($car['userId'] ?? '') !== (string)$uid) {
            $e[] = trans('lang.cp_pub_err_vehicle');
            $car = null;
        }
        $maxSeats = $car ? max(1, (int)($car['seats'] ?? 5) - 1) : self::MAX_SEATS;
        $seats = (int)($in['seats'] ?? 0);
        if ($seats < 1 || $seats > min($maxSeats, self::MAX_SEATS)) {
            $e[] = trans('lang.cp_pub_err_seats', ['n' => min($maxSeats, self::MAX_SEATS)]);
        }
        $luggage = (int)($in['luggage'] ?? 0);
        if ($luggage < 0 || $luggage > self::MAX_LUGGAGE) {
            $e[] = trans('lang.cp_pub_err_luggage');
        }
        $womenOnly = !empty($in['womenOnly']);
        if ($womenOnly && !self::isWoman($user)) {
            $e[] = trans('lang.cp_pub_err_women');
        }
        // the legs: km and minutes from Google directions (checked against the straight distance), the price per seat
        $types = self::vehicleTypes($section['id'] ?? '');
        $perKm = $car ? self::pricePerKm($types, $car['vehicleTypeId'] ?? '') : null;
        $var = max(0, min(100, (float)$set['priceVariationPercent'])) / 100;
        $pts = $from && $to ? array_merge([$from], $stops, [$to]) : [];
        $legs = [];
        $legKm = array_values((array)($in['legKm'] ?? []));
        $legMin = array_values((array)($in['legMin'] ?? []));
        $prices = array_values((array)($in['prices'] ?? []));
        $code = '';
        $region = self::userRegion($user, $section, (string)($_COOKIE['active_region_id'] ?? ''), (string)($car['regionId'] ?? ''));
        if ($region) {
            $code = $region['currency'];
        }
        if (!$region || $code === '') {
            $e[] = trans('lang.cp_pub_err_region');
        }
        $zero = in_array($code, ['XAF', 'XOF', 'GNF', 'RWF'], true);
        for ($i = 0; $pts && $i < count($pts) - 1; $i++) {
            $straight = self::km($pts[$i], $pts[$i + 1]);
            $km = is_numeric($legKm[$i] ?? null) ? round((float)$legKm[$i], 1) : null;
            if ($km === null || $km <= 0 || $km < $straight * 0.9 - 1 || $km > $straight * 3 + 10) {
                $e[] = trans('lang.cp_pub_err_route');
                break;
            }
            $min = is_numeric($legMin[$i] ?? null) ? max(1, (int)round((float)$legMin[$i])) : max(1, (int)round($km));   // ~60 km/h when unknown
            $price = is_numeric($prices[$i] ?? null) ? (float)$prices[$i] : null;
            $price = $price === null ? null : ($zero ? (float)round($price) : round($price, 2));
            if ($price === null || $price <= 0 || $price > 100000000) {
                $e[] = trans('lang.cp_pub_err_price');
                break;
            }
            if ($perKm !== null && empty($set['priceIsSuggestion'])) {   // F101: no range when the price is only a suggestion
                $sug = $km * $perKm;
                $lo = $sug * (1 - $var);
                $hi = $sug * (1 + $var);
                if ($price < floor($lo) || $price > ceil($hi)) {
                    $e[] = trans('lang.cp_pub_err_price_range', ['from' => $pts[$i]['name'], 'to' => $pts[$i + 1]['name'],
                        'min' => number_format(floor($lo), $zero ? 0 : 2), 'max' => number_format(ceil($hi), $zero ? 0 : 2), 'cur' => $code]);
                    break;
                }
            }
            $legs[] = ['from' => $pts[$i]['name'], 'to' => $pts[$i + 1]['name'], 'distanceKm' => $km, 'durationMin' => $min, 'price' => $price];
        }
        // hoursBetweenRides: not too close to another departure of the driver's
        if ($dep && !$e) {
            $gap = (float)$set['hoursBetweenRides'] * 3600;
            foreach (EventShop::query('carpool_rides', ['driverId' => (string)$uid], 500) as $r) {
                if (in_array($r['status'] ?? '', ['published', 'ongoing'], true) && ($r['departureAt'] ?? null) instanceof \DateTimeInterface
                    && abs($r['departureAt']->getTimestamp() - $dep->getTimestamp()) < $gap) {
                    $e[] = trans('lang.cp_pub_err_gap', ['h' => rtrim(rtrim(number_format((float)$set['hoursBetweenRides'], 1), '0'), '.')]);
                    break;
                }
            }
        }
        $prefs = [];
        foreach (self::PREFERENCES as $topic => $codes) {
            if (in_array($in['preferences'][$topic] ?? null, $codes, true)) {
                $prefs[$topic] = $in['preferences'][$topic];
            }
        }
        if ($e) {
            return array_values(array_unique($e));
        }
        $id = 'cpt_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $ride = [
            'id' => $id, 'driverId' => (string)$uid, 'sectionId' => (string)$section['id'], 'regionId' => $region['id'], 'currency' => $code,
            'from' => $from, 'to' => $to, 'stopOvers' => $stops, 'legs' => $legs,
            'pricePerSeat' => $zero ? (float)round(array_sum(array_column($legs, 'price'))) : round(array_sum(array_column($legs, 'price')), 2),
            'distanceKm' => round(array_sum(array_column($legs, 'distanceKm')), 1), 'durationMin' => (int)array_sum(array_column($legs, 'durationMin')),
            'departureAt' => $dep->setTimezone(new \DateTimeZone('UTC')), 'totalSeats' => $seats, 'bookedSeats' => 0,
            'womenOnly' => $womenOnly, 'maxTwoInBack' => !empty($in['maxTwoInBack']), 'luggage' => $luggage, 'notes' => mb_substr(trim((string)($in['notes'] ?? '')), 0, 500),
            'vehicleId' => $vehicleId, 'vehicle' => ['makeName' => (string)($car['makeName'] ?? ''), 'modelName' => (string)($car['modelName'] ?? ''),
                'plateNumber' => (string)($car['plateNumber'] ?? ''), 'color' => (string)($car['color'] ?? ''), 'seats' => (int)($car['seats'] ?? 0)],
            'status' => 'published', 'source' => 'website',
        ];
        $writes = [self::createWrite('carpool_rides/' . $id, $ride)];
        if ($prefs && !empty($in['savePreferences'])) {   // "Save as default" (Poolmate): the profile's preferences
            $writes[] = ['update' => ['name' => self::name('users/' . $uid), 'fields' => ['carpoolPreferences' => self::encode($prefs)]],
                'updateMask' => ['fieldPaths' => ['carpoolPreferences']], 'currentDocument' => ['exists' => true]];
        }
        $r = self::http()->post(self::base() . ':commit', ['writes' => $writes]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_pub_failed'));
        }
        return $id;
    }

    /* ------------------------------------------------------------ helpers */

    protected static function createWrite($path, array $fields)
    {
        return ['update' => ['name' => self::name($path), 'fields' => array_map([self::class, 'encode'], $fields)], 'currentDocument' => ['exists' => false],
            'updateTransforms' => [['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME'], ['fieldPath' => 'updatedAt', 'setToServerValue' => 'REQUEST_TIME']]];
    }

    protected static function create($path, array $fields)
    {
        $r = self::http()->post(self::base() . ':commit', ['writes' => [self::createWrite($path, $fields)]]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_pub_failed'));
        }
    }
}
