<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * F102 (client points 102-103; the app developer's APP-SPEC-F102-IN-APP-PAY-EVENTS-TRAVEL.md, option B): the Spideli app
 * pays inside the app for event tickets and Travel one-way tickets. The app calls a JSON API with the customer's Firebase
 * ID token; this server prices and checks everything and writes the documents exactly as the website's pages do (the
 * EventShop / TravelShop code behind them). The app never sends a price and never writes a checkout, ticket, booking,
 * wallet line or balance.
 *
 *  POST /api/app-payments/methods   the item priced by the server, and the payment methods (wallet with its balance)
 *  POST /api/app-payments/start     pays: by wallet at once; by a gateway, answers a paymentUrl (our /app-pay/{id} page,
 *                                   opened in the app's in-app browser: it starts the gateway in that browser's session,
 *                                   and the gateway comes back to /app-pay/{id}/done, which completes the checkout and
 *                                   goes to /app/return/{id})
 *  GET  /api/app-payments/{id}      the checkout's state and result
 *
 * requestId: the same requestId from the same customer within 24 h gets the first answer, never a second payment
 * (app_payment_requests/{apr_hash}, server only). One open payment per customer and event / departure.
 * Travel: one-way only (return journeys, client point 96, are on hold): a return answers 409 return_not_valid.
 * F100: kind re_visit_fee (Real Estate visit fees). F103 (client point 103): kind com_deal (pay a Commodities deal) and
 * POST /api/app-payments/commodities/interest ("I'm interested", commodityInterest()).
 * F110 (client point 110): kinds car_rental (book and pay a vehicle) and car_rental_extras (pay the extras the owner added).
 */
class AppPayments extends RealEstateRentShop
{
    const KINDS = ['event_tickets', 'travel_booking', 're_visit_fee', 'com_deal', 'car_rental', 'car_rental_extras'];   // re_visit_fee: F100; com_deal: F103; car_rental(_extras): F110
    const RENTAL_FIELDS = ['withDriver', 'unit', 'date', 'time', 'days', 'hours', 'purpose', 'destination', 'licence', 'delivery', 'deliveryAddress'];
    const GATEWAY_KEYS = ['mycoolpay', 'mypvit', 'sebpay_cm', 'sebpay_gn', 'pispi', 'wave', 'kratos'];
    const REQUEST_ID = '/^[A-Za-z0-9-]{8,64}$/';
    const REQUEST_TTL = 86400;
    const MAX_HOLDER = 80;

    public static function err($http, $code, array $extra = [])
    {
        return new AppPaymentError($http, $code, $extra);
    }

    /* ------------------------------------------------------------ the customer */

    /** users/{uid} exists, is a customer and is active; else 403 not_allowed. */
    public static function customer($uid)
    {
        $u = preg_match('/^[A-Za-z0-9_-]{1,128}$/', (string)$uid) ? self::get('users/' . $uid) : null;
        if (!$u || ($u['role'] ?? '') !== 'customer' || ($u['active'] ?? false) !== true || ($u['isDeleted'] ?? false) === true) {
            throw self::err(403, 'not_allowed');
        }
        return $u;
    }

    /* ------------------------------------------------------------ the items */

    /** Events: [offer, holderNames, item json]. $start: the /start body (holder names checked). */
    protected static function eventItem(array $in, array $customer, $start)
    {
        $eventId = (string)($in['eventId'] ?? '');
        try {
            $d = EventShop::event($eventId);
        } catch (\RuntimeException $e) {
            throw self::err(404, 'not_found');
        }
        if (!in_array($d['state'], ['available', 'almost_sold_out'], true)) {
            throw self::err(409, 'event_not_on_sale');
        }
        if (!preg_match('/^[A-Z]{3}$/', $d['currency'])) {
            throw self::err(422, 'region_unknown');
        }
        $rows = $in['items'] ?? null;
        if (!is_array($rows) || !$rows || count($rows) > 20) {
            throw self::err(422, 'bad_request');
        }
        $quantities = [];
        $holders = [];
        $buyer = mb_substr(trim((string)($in['buyerName'] ?? '')), 0, self::MAX_HOLDER);
        if ($buyer === '') {
            $buyer = trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? ''));
        }
        foreach ($rows as $row) {
            $tid = is_array($row) ? (string)($row['ticketTypeId'] ?? '') : '';
            $q = is_array($row) ? ($row['quantity'] ?? null) : null;
            if ($tid === '' || !is_int($q) || $q < 1 || isset($quantities[$tid])) {
                throw self::err(422, 'bad_request');
            }
            $t = $d['types'][$tid] ?? null;
            if (!$t || !$t['isActive']) {
                throw self::err(422, 'bad_request');
            }
            if ($q > $t['left']) {
                throw self::err(409, 'not_enough_tickets', ['ticketTypeId' => $tid, 'left' => (int)$t['left']]);
            }
            $quantities[$tid] = $q;
            if ($start) {
                $names = $row['holderNames'] ?? [];
                if (!is_array($names) || count($names) > $q) {
                    throw self::err(422, 'bad_request');
                }
                $list = [];
                for ($i = 0; $i < $q; $i++) {
                    $n = isset($names[$i]) ? trim((string)$names[$i]) : '';
                    if (mb_strlen($n) > self::MAX_HOLDER) {
                        throw self::err(422, 'bad_request');
                    }
                    $list[] = $n !== '' ? $n : $buyer;
                }
                $holders[$tid] = $list;
            }
        }
        $max = max(1, (int)($d['event']['maxPerOrder'] ?? 10));
        if (array_sum($quantities) > $max) {
            throw self::err(422, 'bad_request', ['max' => $max]);
        }
        try {
            $offer = EventShop::ticketOffer($eventId, $quantities);
        } catch (\RuntimeException $e) {
            throw self::err(409, 'event_not_on_sale');
        }
        $item = ['kind' => 'event_tickets', 'eventId' => $offer['eventId'], 'title' => (string)($offer['event']['title'] ?? ''),
            'currency' => $offer['currency'], 'regionId' => $offer['regionId'],
            'lines' => array_map(function ($it) {
                return ['ticketTypeId' => $it['ticketTypeId'], 'name' => $it['name'], 'unitPrice' => $it['price'], 'quantity' => $it['quantity'], 'amount' => $it['amount']];
            }, $offer['items']),
            'amount' => $offer['total']];
        return [$offer + ['amount' => $offer['total']], $holders, $item, $buyer];
    }

    /** Travel one-way: [offer, rows, item json]. $start: passengers are the list; else their number. */
    protected static function travelItem(array $in, $start)
    {
        if (!empty($in['trip']) && $in['trip'] !== 'one_way' || !empty($in['returnDepartureId']) || !empty($in['returnOpen'])) {
            throw self::err(409, 'return_not_valid');   // return journeys (client point 96) are not available yet
        }
        $departureId = (string)($in['departureId'] ?? '');
        $dep = preg_match(self::DOC, $departureId) ? TravelShop::departure($departureId) : null;
        $section = $dep && preg_match(self::DOC, (string)($dep['sectionId'] ?? '')) ? self::get('sections/' . $dep['sectionId']) : null;
        if (!$dep || ($section['serviceTypeFlag'] ?? '') !== TravelShop::FLAG) {
            throw self::err(404, 'not_found');
        }
        if (!TravelShop::onSale($dep, $dep['company'])) {
            throw self::err(409, 'departure_not_on_sale');
        }
        $classKey = (string)($in['classKey'] ?? '');
        $class = null;
        foreach ((array)($dep['classes'] ?? []) as $c) {
            if (($c['key'] ?? '') === $classKey) {
                $class = $c;
            }
        }
        if (!$class) {
            throw self::err(422, 'bad_request');
        }
        if ($start) {
            $rows = $in['passengers'] ?? null;
            if (!is_array($rows) || !$rows || count($rows) > TravelShop::MAX_PASSENGERS) {
                throw self::err(422, 'bad_request');
            }
            foreach ($rows as $p) {
                if (!is_array($p) || trim((string)($p['name'] ?? '')) === '' || mb_strlen(trim((string)$p['name'])) > 80) {
                    throw self::err(422, 'bad_request');
                }
            }
            $count = count($rows);
        } else {
            $count = $in['passengers'] ?? null;
            if (!is_int($count) || $count < 1 || $count > TravelShop::MAX_PASSENGERS) {
                throw self::err(422, 'bad_request');
            }
            $rows = array_fill(0, $count, ['name' => 'Passenger', 'phone' => '']);
        }
        $left = (int)($dep['left'][$classKey] ?? 0);
        if ($left < $count) {
            throw self::err(409, 'not_enough_seats', ['left' => $left]);
        }
        try {
            $offer = TravelShop::bookingOffer($departureId, $classKey, $rows);
        } catch (\RuntimeException $e) {
            throw self::err(409, 'departure_not_on_sale');
        }
        $at = $dep['departAt'] ?? null;
        $item = ['kind' => 'travel_booking', 'departureId' => $departureId, 'from' => TravelShop::city($dep['from'] ?? ''), 'to' => TravelShop::city($dep['to'] ?? ''),
            'departAt' => $at instanceof \DateTimeInterface ? $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : null,
            'companyName' => (string)($dep['company']['name'] ?? ''), 'classKey' => $classKey, 'className' => (string)($class['name'] ?? $classKey),
            'passengers' => $count, 'tripType' => 'one_way', 'unitPrice' => $class['price'] + 0, 'amount' => $offer['amount'],
            'currency' => $offer['currency'], 'regionId' => $offer['regionId']];
        return [$offer, $offer['passengers'], $item];
    }

    /** F100: a Real Estate visit fee: [offer, item json]. */
    protected static function visitItem($uid, array $in)
    {
        $rid = (string)($in['propertyRequestId'] ?? '');
        try {
            $r = RealEstateVisitShop::ownVisit($rid, $uid);
        } catch (\RuntimeException $e) {
            throw self::err(404, 'not_found');
        }
        try {
            $offer = RealEstateVisitShop::visitOffer($rid, $uid);
        } catch (\RuntimeException $e) {
            throw self::err(409, 'visit_not_payable');
        }
        $iso = function ($d) { return $d instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($d)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : null; };
        $item = ['kind' => 're_visit_fee', 'propertyRequestId' => $rid, 'propertyId' => (string)($r['propertyId'] ?? ''), 'propertyTitle' => (string)($offer['property']['title'] ?? ''),
            'visitAt' => $iso($offer['visitAt']), 'payBy' => $iso($offer['payBy']), 'amount' => $offer['amount'], 'currency' => $offer['currency'], 'regionId' => $offer['regionId']];
        return [$offer, $item];
    }

    /** F103: a Commodities deal the customer (the buyer) pays through Spideli: [offer, item json]. */
    protected static function dealItem($uid, array $in)
    {
        $dealId = (string)($in['dealId'] ?? '');
        $d = preg_match(CommoditiesShop::DOC, $dealId) ? self::get('com_deals/' . $dealId) : null;
        if (!$d || (string)($d['buyerId'] ?? '') !== (string)$uid) {
            throw self::err(404, 'not_found');
        }
        try {
            $offer = CommoditiesShop::payable($dealId, $uid);
        } catch (\RuntimeException $e) {
            throw self::err(409, 'deal_not_payable');
        }
        $item = ['kind' => 'com_deal', 'dealId' => $dealId, 'itemId' => (string)($d['itemId'] ?? ''), 'itemCode' => (string)($d['itemCode'] ?? ''),
            'title' => (string)($offer['item']['title'] ?? ''), 'amount' => $offer['amount'], 'currency' => $offer['currency'], 'regionId' => $offer['regionId']];
        return [$offer, $item];
    }

    /** F110: a vehicle booking priced by the server (the website's quote): [offer, input, item json]. */
    protected static function rentalItem($uid, array $in, \DateTimeInterface $now = null)
    {
        $listingId = (string)($in['listingId'] ?? '');
        if (!preg_match(CommoditiesShop::DOC, $listingId) || !RentalShop::listing($listingId)) {
            throw self::err(404, 'not_found');
        }
        $input = [];
        foreach (self::RENTAL_FIELDS as $k) {
            if (array_key_exists($k, $in)) {
                if (!is_scalar($in[$k]) && $in[$k] !== null) {
                    throw self::err(422, 'bad_request');
                }
                $input[$k] = $in[$k];
            }
        }
        try {
            $o = RentalShop::quote($listingId, $input, $now);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === trans('lang.rmw_not_available')) {
                throw self::err(409, 'vehicle_not_available');
            }
            throw self::err(422, 'invalid', ['errors' => [$e->getMessage()]]);
        }
        if ($o['ownerUid'] === (string)$uid) {
            throw self::err(409, 'own_vehicle');
        }
        $taken = RentalShop::takenDays($listingId, $o['zone']);
        foreach ($o['days'] as $day) {
            if (isset($taken[$day])) {
                throw self::err(409, 'days_taken', ['day' => $day]);
            }
        }
        $iso = function ($d) { return $d instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($d)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : null; };
        $item = ['kind' => 'car_rental', 'listingId' => $listingId, 'vehicleName' => RentalShop::vehicleName($o['listing']), 'withDriver' => $o['withDriver'],
            'unit' => $o['unit'], 'units' => $o['units'], 'unitPrice' => $o['unitPrice'], 'price' => $o['price'], 'deliveryFee' => $o['deliveryFee'],
            'deposit' => $o['deposit'], 'total' => $o['total'], 'amount' => $o['amount'], 'currency' => $o['currency'], 'regionId' => $o['regionId'],
            'startAt' => $iso($o['startAt']), 'endAt' => $iso($o['endAt']), 'days' => array_values($o['days']), 'instantBooking' => !empty($o['listing']['instantBooking'])];
        return [$o, $input, $item];
    }

    /** F110: the extras the owner added to the customer's booking and not paid: [offer, item json]. */
    protected static function rentalExtrasItem($uid, array $in)
    {
        $code = (string)($in['bookingCode'] ?? '');
        $b = preg_match(RentalShop::CODE, $code) ? RentalShop::booking($code, $uid) : null;
        if (!$b) {
            throw self::err(404, 'not_found');
        }
        [$ids, $sum] = RentalShop::unpaidExtras($b);
        if (!$ids) {
            throw self::err(409, 'no_extras');
        }
        [$cur, $curData] = RentalShop::currencyOf((string)($b['regionId'] ?? ''));
        $sum = round($sum, self::decimals($cur));
        $lines = [];
        foreach ((array)($b['extras'] ?? []) as $x) {
            if (is_array($x) && in_array((string)($x['id'] ?? ''), $ids, true)) {
                $lines[] = ['id' => (string)$x['id'], 'kind' => (string)($x['kind'] ?? ''), 'qty' => $x['qty'] ?? null, 'unitPrice' => $x['unitPrice'] ?? null, 'amount' => $x['amount'] ?? null];
            }
        }
        $offer = ['amount' => $sum, 'currency' => $cur, 'currencyData' => $curData, 'regionId' => (string)($b['regionId'] ?? '')];
        return [$offer, ['kind' => 'car_rental_extras', 'bookingCode' => $code, 'vehicleName' => (string)($b['vehicleName'] ?? ''), 'extras' => $lines,
            'amount' => $sum, 'currency' => $cur, 'regionId' => $offer['regionId']]];
    }

    /** Every method with available / reason; the wallet with the balance. */
    protected static function methodList(array $offer, array $customer)
    {
        $offered = ProviderSubscription::methods($offer);
        $balance = self::number($customer['wallet_amount'] ?? 0);
        $out = [['method' => 'wallet', 'available' => $balance + 0.0001 >= (float)$offer['amount'], 'balance' => $balance, 'currency' => $offer['currency']]
            + ($balance + 0.0001 >= (float)$offer['amount'] ? [] : ['reason' => 'wallet_low'])];
        foreach (self::GATEWAY_KEYS as $gw) {
            if (isset($offered[$gw])) {
                $out[] = ['method' => $gw, 'available' => true];
                continue;
            }
            $s = self::get('settings/' . self::GATEWAYS[$gw][0]) ?: [];
            $on = ($s['isEnabled'] ?? null) === true || ($s['enable'] ?? null) === true;
            $out[] = ['method' => $gw, 'available' => false, 'reason' => $on ? 'not_available' : 'not_set_up'];
        }
        return $out;
    }

    protected static function item($uid, array $in, $start)
    {
        $kind = (string)($in['kind'] ?? '');
        if (!in_array($kind, self::KINDS, true)) {
            throw self::err(422, 'bad_request');
        }
        $customer = self::customer($uid);
        if ($kind === 'event_tickets') {
            [$offer, $holders, $item, $buyer] = self::eventItem($in, $customer, $start);
            return compact('kind', 'customer', 'offer', 'holders', 'item', 'buyer');
        }
        if ($kind === 're_visit_fee') {
            [$offer, $item] = self::visitItem($uid, $in);
            return compact('kind', 'customer', 'offer', 'item');
        }
        if ($kind === 'com_deal') {
            [$offer, $item] = self::dealItem($uid, $in);
            return compact('kind', 'customer', 'offer', 'item');
        }
        if ($kind === 'car_rental') {
            [$offer, $input, $item] = self::rentalItem($uid, $in);
            return compact('kind', 'customer', 'offer', 'input', 'item');
        }
        if ($kind === 'car_rental_extras') {
            [$offer, $item] = self::rentalExtrasItem($uid, $in);
            return compact('kind', 'customer', 'offer', 'item');
        }
        [$offer, $rows, $item] = self::travelItem($in, $start);
        return compact('kind', 'customer', 'offer', 'rows', 'item');
    }

    /* ------------------------------------------------------------ the API */

    public static function apiMethods($uid, array $in)
    {
        $x = self::item($uid, $in, false);
        return ['item' => $x['item'], 'methods' => self::methodList($x['offer'], $x['customer'])];
    }

    public static function apiStart($uid, array $in)
    {
        $requestId = (string)($in['requestId'] ?? '');
        if (!preg_match(self::REQUEST_ID, $requestId)) {
            throw self::err(422, 'bad_request');
        }
        $rid = 'apr_' . substr(hash('sha256', $uid . '|' . $requestId), 0, 40);
        $earlier = self::get('app_payment_requests/' . $rid);
        if ($earlier && time() - self::ts($earlier['createdAt'] ?? null) < self::REQUEST_TTL) {
            if (!empty($earlier['checkoutId'])) {
                return self::show($uid, (string)$earlier['checkoutId'], (string)($earlier['payKey'] ?? ''));
            }
            if (!empty($earlier['errorCode'])) {
                throw self::err((int)($earlier['errorHttp'] ?? 409), (string)$earlier['errorCode'], (array)($earlier['errorExtra'] ?? []));
            }
            throw self::err(409, 'try_again');   // the first call is still running
        }
        $x = self::item($uid, $in, true);
        $method = (string)($in['method'] ?? '');
        $offered = ProviderSubscription::methods($x['offer']);
        if ($method !== 'wallet' && !in_array($method, self::GATEWAY_KEYS, true) || !isset($offered[$method])) {
            throw self::err(422, 'method_not_offered');
        }
        if ($method === 'wallet' && self::number($x['customer']['wallet_amount'] ?? 0) + 0.0001 < (float)$x['offer']['amount']) {
            throw self::err(409, 'wallet_low');
        }
        $open = self::openPayment($uid, $x);
        if ($open) {
            throw self::err(409, 'payment_in_progress', ['checkoutId' => $open]);
        }
        // reserve the requestId (a second identical call waits for this one)
        if ($earlier) {
            self::http()->delete(self::base() . '/app_payment_requests/' . $rid);
        }
        $payKey = self::random(32);
        $r = self::http()->post(self::base() . '/app_payment_requests?documentId=' . $rid, ['fields' => array_map([self::class, 'encode'], [
            'uid' => (string)$uid, 'requestId' => $requestId, 'kind' => $x['kind'], 'method' => $method, 'payKey' => $payKey,
            'createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        ])]);
        if (!$r->successful()) {
            throw self::err(409, 'try_again');
        }
        $extra = ['source' => 'app', 'requestId' => $requestId, 'appPayKeyHash' => hash('sha256', $payKey)];
        try {
            if ($x['kind'] === 're_visit_fee') {
                $out = RealEstateVisitShop::visitCheckout($x['item']['propertyRequestId'], $uid, $method, $extra);
            } elseif ($x['kind'] === 'com_deal') {
                $out = CommoditiesShop::dealCheckout($x['item']['dealId'], $uid, $method, $extra);
            } elseif ($x['kind'] === 'car_rental') {
                $out = RentalShop::bookCheckout($x['item']['listingId'], $x['input'], $uid, $method, $extra);
            } elseif ($x['kind'] === 'car_rental_extras') {
                $out = RentalShop::extrasCheckout($x['item']['bookingCode'], $uid, $method, $extra);
            } elseif ($x['kind'] === 'event_tickets') {
                $out = EventShop::eventCheckout($x['offer']['eventId'], array_map(function ($it) { return $it['quantity']; },
                    array_column($x['offer']['items'], null, 'ticketTypeId')), $uid, $method, $extra + ['holderNames' => $x['holders'], 'buyerName' => $x['buyer']]);
            } else {
                $out = TravelShop::bookCheckout($x['item']['departureId'], $x['item']['classKey'], $x['rows'], $uid, $method, $extra);
            }
        } catch (\RuntimeException $e) {
            self::requestError($rid, 409, 'try_again');
            throw self::err(409, 'try_again');
        }
        $id = $out['checkoutId'];
        self::patch('app_payment_requests/' . $rid, ['checkoutId' => $id]);
        if ($method === 'wallet') {
            try {
                if ($x['kind'] === 'event_tickets') {
                    EventShop::completeEvent($id, $uid);
                } elseif ($x['kind'] === 're_visit_fee') {
                    RealEstateVisitShop::completeVisit($id, $uid);
                } elseif ($x['kind'] === 'com_deal') {
                    CommoditiesShop::dealComplete($id, $uid);
                } elseif ($x['kind'] === 'car_rental' || $x['kind'] === 'car_rental_extras') {
                    RentalShop::completeRental($id, $uid);
                } else {
                    TravelShop::completeTravel($id, $uid);
                }
            } catch (\RuntimeException $e) {
                // nothing was taken (the wallet is debited only in the completing transaction)
                self::failAny($x['kind'], $id, $uid, $e->getMessage());
            }
        }
        return self::show($uid, $id, $payKey);
    }

    /** An app checkout still open (created / paying, not expired) for the same customer and event / departure. */
    protected static function openPayment($uid, array $x)
    {
        if ($x['kind'] === 're_visit_fee') {
            $rows = EventShop::query('re_visit_checkouts', ['customerId' => (string)$uid, 'reRequestId' => (string)$x['item']['propertyRequestId']], 100);
        } elseif ($x['kind'] === 'com_deal') {
            $rows = EventShop::query('com_checkouts', ['customerId' => (string)$uid, 'dealId' => (string)$x['item']['dealId']], 100);
        } elseif ($x['kind'] === 'car_rental') {
            $rows = array_filter(EventShop::query('rental_checkouts', ['customerId' => (string)$uid, 'listingId' => (string)$x['item']['listingId']], 100),
                function ($c) { return ($c['kind'] ?? 'book') === 'book'; });
        } elseif ($x['kind'] === 'car_rental_extras') {
            $rows = EventShop::query('rental_checkouts', ['customerId' => (string)$uid, 'bookingId' => (string)$x['item']['bookingCode']], 100);
        } else {
            $rows = $x['kind'] === 'event_tickets'
                ? EventShop::query('event_checkouts', ['customerId' => (string)$uid, 'eventId' => (string)$x['offer']['eventId']], 100)
                : EventShop::query('tr_checkouts', ['customerId' => (string)$uid, 'departureId' => (string)$x['item']['departureId']], 100);
        }
        foreach ($rows as $id => $c) {
            if (($c['source'] ?? '') === 'app' && in_array($c['status'] ?? '', ['created', 'paying'], true)
                && time() - self::ts($c['createdAt'] ?? null) < self::CHECKOUT_MAX_AGE) {
                return (string)$id;
            }
        }
        return null;
    }

    protected static function requestError($rid, $http, $code)
    {
        try {
            self::patch('app_payment_requests/' . $rid, ['errorHttp' => (int)$http, 'errorCode' => (string)$code]);
        } catch (\Throwable $e) {
        }
    }

    /** The checkout's kind from its id, or null. */
    public static function kindOf($id)
    {
        if (preg_match(EventShop::CHECKOUT_ID, (string)$id)) {
            return 'event_tickets';
        }
        if (preg_match(TravelShop::CHECKOUT_ID, (string)$id)) {
            return 'travel_booking';
        }
        if (preg_match(RealEstateVisitShop::VISIT_CHECKOUT_ID, (string)$id)) {
            return 're_visit_fee';
        }
        if (preg_match(CommoditiesShop::CHECKOUT_ID, (string)$id)) {
            return 'com_deal';
        }
        if (preg_match(RentalShop::CHECKOUT_ID, (string)$id)) {
            return 'car_rental';   // car_rental_extras: told by the checkout's own kind (appCheckout)
        }
        return null;
    }

    /** The collection of a kind's checkouts. */
    protected static function checkoutCollection($kind)
    {
        return ['event_tickets' => 'event_checkouts', 'travel_booking' => 'tr_checkouts', 're_visit_fee' => 're_visit_checkouts', 'com_deal' => 'com_checkouts',
            'car_rental' => 'rental_checkouts', 'car_rental_extras' => 'rental_checkouts'][$kind] ?? '';
    }

    /** Marks a checkout of any kind failed (or paid_not_credited). */
    protected static function failAny($kind, $id, $uid, $why, $status = 'failed', $ref = '')
    {
        if ($kind === 'event_tickets') {
            EventShop::failEventCheckout($id, $uid, $why, $status, $ref);
        } elseif ($kind === 're_visit_fee') {
            RealEstateVisitShop::failVisit($id, $uid, $why, $status, $ref);
        } elseif ($kind === 'com_deal') {
            CommoditiesShop::failDeal($id, $uid, $why, $status, $ref);
        } elseif ($kind === 'car_rental' || $kind === 'car_rental_extras') {
            RentalShop::failRental($id, $uid, $why, $status, $ref);
        } else {
            TravelShop::failTravel($id, $uid, $why, $status, $ref);
        }
    }

    protected static function appCheckout($id)
    {
        $kind = self::kindOf($id);
        $c = $kind ? self::get(self::checkoutCollection($kind) . '/' . $id) : null;
        if ($c && $kind === 'car_rental' && ($c['kind'] ?? 'book') === 'extras') {
            $kind = 'car_rental_extras';
        }
        return $c ? [$kind, $c] : [null, null];
    }

    /** GET /{id}: the payer's own app checkout; $payKey only to repeat the paymentUrl of /start. */
    public static function show($uid, $id, $payKey = '')
    {
        [$kind, $c] = self::appCheckout($id);
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$uid || ($c['source'] ?? '') !== 'app') {
            throw self::err(404, 'checkout_not_found');
        }
        $status = (string)($c['status'] ?? '');
        $created = self::ts($c['createdAt'] ?? null);
        $expires = $created + self::CHECKOUT_MAX_AGE;
        $out = ['kind' => $kind, 'checkoutId' => (string)$id, 'method' => (string)($c['method'] ?? '')];
        if ($status === 'completed') {
            $out['state'] = 'completed';
            if ($kind === 'event_tickets') {
                $out['result'] = ['orderId' => (string)($c['orderId'] ?? ''), 'ticketIds' => array_values((array)((self::get('event_orders/' . ($c['orderId'] ?? '')) ?: [])['ticketIds'] ?? []))];
            } elseif ($kind === 're_visit_fee') {
                $out['result'] = ['propertyRequestId' => (string)($c['reRequestId'] ?? '')];
            } elseif ($kind === 'com_deal') {
                $out['result'] = ['dealId' => (string)($c['dealId'] ?? '')];
            } elseif ($kind === 'car_rental' || $kind === 'car_rental_extras') {
                $out['result'] = ['bookingCode' => (string)($c['bookingId'] ?? '')];
            } else {
                $out['result'] = ['code' => (string)($c['bookingId'] ?? '')];
            }
        } elseif ($status === 'refunded_sold_out' || $status === 'refunded_full') {
            $out['state'] = 'refunded_sold_out';
            $out['failureReason'] = ['travel_booking' => 'seats_gone', 're_visit_fee' => 'visit_not_payable', 'car_rental' => 'days_taken', 'car_rental_extras' => 'extras_changed'][$kind] ?? 'sold_out';
        } elseif ($status === 'paid_not_credited') {
            $out['state'] = 'paid_not_credited';
        } elseif ($status === 'failed') {
            $out['state'] = 'failed';
            $out['failureReason'] = (string)($c['failureReason'] ?? '');
        } elseif ($status === 'paying' && time() >= $expires) {
            $out['state'] = 'failed';
            $out['failureReason'] = 'expired';
        } else {
            $out['state'] = $status === 'paying' ? 'paying' : 'created';
            $out['expiresAt'] = gmdate('Y-m-d\TH:i:s\Z', $expires);
            if ($status === 'paying' && $payKey !== '' && hash_equals((string)($c['appPayKeyHash'] ?? ''), hash('sha256', $payKey))) {
                $out['paymentUrl'] = route('app-pay.open', ['id' => $id, 'k' => $payKey]);
                $out['returnUrlPrefix'] = url('app/return') . '/';
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------ F103: "I'm interested" in a Commodities post */

    /**
     * The same checks and the same one-transaction write as the website's post page (CommoditiesShop::interest): a published
     * post, not one's own, documents approved, once per customer and post; the post's interestCount + 1 and a notice to its
     * owner. Returns ['interestId', 'itemId', 'interestCount'].
     */
    public static function commodityInterest($uid, array $in)
    {
        self::customer($uid);
        $itemId = (string)($in['itemId'] ?? '');
        $item = preg_match(CommoditiesShop::DOC, $itemId) ? self::get('com_items/' . $itemId) : null;
        if (!$item) {
            throw self::err(404, 'not_found');
        }
        if (!CommoditiesShop::published($item)) {
            throw self::err(409, 'post_not_open');
        }
        $form = ['price' => $in['price'] ?? '', 'quantity' => $in['quantity'] ?? '', 'message' => $in['message'] ?? ''];
        foreach ($form as $k => $v) {
            if (!is_scalar($v) && $v !== null) {
                throw self::err(422, 'bad_request');
            }
            $form[$k] = (string)$v;
        }
        [$f, $errors] = CommoditiesShop::interestForm($item, $form);
        if ($errors) {
            throw self::err(422, 'invalid', ['errors' => $errors]);
        }
        $codes = [trans('lang.cm_not_open') => [409, 'post_not_open'], trans('lang.cm_own_post') => [409, 'own_post'],
            trans('lang.cm_need_documents') => [409, 'documents_needed'], trans('lang.cm_already_interested') => [409, 'already_interested']];
        try {
            $iid = CommoditiesShop::interest($itemId, $uid, $f, 'app');
        } catch (AppPaymentError $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            if (isset($codes[$e->getMessage()])) {
                throw self::err($codes[$e->getMessage()][0], $codes[$e->getMessage()][1]);
            }
            throw self::err(503, 'try_again');
        }
        return ['interestId' => $iid, 'itemId' => $itemId, 'interestCount' => max(0, (int)($item['interestCount'] ?? 0)) + 1];
    }

    /* ------------------------------------------------------------ the in-app browser pages */

    /** /app-pay/{id}?k=…: the gateway's page url for an app checkout still paying (checked by its key). */
    public static function open($id, $key)
    {
        [$kind, $c] = self::appCheckout($id);
        if (!$c || ($c['source'] ?? '') !== 'app' || !hash_equals((string)($c['appPayKeyHash'] ?? ''), hash('sha256', (string)$key))) {
            throw new \RuntimeException(trans('lang.apw_unknown'));
        }
        if (($c['status'] ?? '') !== 'paying' || time() - self::ts($c['createdAt'] ?? null) >= self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.apw_not_open'));
        }
        $customer = self::get('users/' . $c['customerId']) ?: [];
        $who = ['name' => trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? '')), 'email' => (string)($customer['email'] ?? ''),
            'phone' => (string)($customer['phoneNumber'] ?? '')];
        $flow = ['event_tickets' => EventShop::EVENT_FLOW, 'travel_booking' => TravelShop::FLOW, 're_visit_fee' => RealEstateVisitShop::VISIT_FLOW, 'com_deal' => CommoditiesShop::FLOW,
            'car_rental' => RentalShop::FLOW, 'car_rental_extras' => RentalShop::FLOW][$kind];
        $amount = (float)($kind === 'event_tickets' ? $c['total'] : $c['amount']);
        $reason = ['event_tickets' => 'Spideli tickets: ' . mb_substr((string)($c['eventTitle'] ?? ''), 0, 60), 'travel_booking' => 'Spideli Travel',
            're_visit_fee' => 'Spideli visit: ' . mb_substr((string)($c['propertyTitle'] ?? ''), 0, 60), 'com_deal' => 'Spideli Commodities ' . (string)($c['itemCode'] ?? ''),
            'car_rental' => 'Spideli car rental', 'car_rental_extras' => 'Spideli car rental extras ' . (string)($c['bookingId'] ?? '')][$kind];
        $ok = route('app-pay.done', $id);
        $ko = route('app-pay.failed', $id);
        $cur = (string)$c['currency'];
        switch ((string)$c['method']) {
            case 'mycoolpay': return MyCoolPay::start($flow, $amount, $cur, $reason, $who, $ok, $ko);
            case 'mypvit': return MyPVit::start($flow, $amount, $cur, $reason, $who, $ok, $ko);
            case 'sebpay_cm': return Sebpay::start('cm', $flow, $amount, $cur, $reason, $who, $ok, $ko);
            case 'sebpay_gn': return Sebpay::start('gn', $flow, $amount, $cur, $reason, $who, $ok, $ko);
            case 'wave': return Wave::start($flow, $amount, $cur, $reason, $who, $ok, $ko);
            case 'kratos': return KratosPay::start($flow, $amount, $cur, $reason, $who, $ok, $ko);
            case 'pispi': return PiSpi::start($flow, $amount, $cur, $reason, $who, $ok, $ko);
        }
        throw new \RuntimeException(trans('lang.apw_unknown'));
    }

    /** The gateway's success page: completes the checkout (as the website's done pages). Returns its final status. */
    public static function done($id, array $query)
    {
        [$kind, $c] = self::appCheckout($id);
        if (!$c || ($c['source'] ?? '') !== 'app') {
            return 'unknown';
        }
        $uid = (string)$c['customerId'];
        if (in_array($c['status'] ?? '', ['completed', 'refunded_sold_out', 'refunded_full'], true)) {
            return (string)$c['status'];
        }
        switch ($kind) {
            case 'event_tickets': $paid = EventShop::eventProof((string)$c['method'], $query); break;
            case 're_visit_fee': $paid = RealEstateVisitShop::visitProof((string)$c['method'], $query); break;
            case 'com_deal': $paid = CommoditiesShop::dealProof((string)$c['method'], $query); break;
            case 'car_rental': case 'car_rental_extras': $paid = RentalShop::proof((string)$c['method'], $query); break;
            default: $paid = TravelShop::proof((string)$c['method'], $query);
        }
        if (!$paid) {
            return 'not_confirmed';
        }
        try {
            switch ($kind) {
                case 'event_tickets': $done = EventShop::completeEvent($id, $uid, $paid); break;
                case 're_visit_fee': $done = RealEstateVisitShop::completeVisit($id, $uid, $paid); break;
                case 'com_deal': $done = CommoditiesShop::dealComplete($id, $uid, $paid); break;
                case 'car_rental': case 'car_rental_extras': $done = RentalShop::completeRental($id, $uid, $paid); break;
                default: $done = TravelShop::completeTravel($id, $uid, $paid);
            }
            return (string)($done['status'] ?? 'completed');
        } catch (\Throwable $e) {
            // paid at the gateway but not completed here: kept for the admin, never charged twice
            Log::error('App payment paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            self::failAny($kind, $id, $uid, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return 'paid_not_credited';
        }
    }

    /** The gateway's failure page. */
    public static function failed($id, $why)
    {
        [$kind, $c] = self::appCheckout($id);
        if (!$c || ($c['source'] ?? '') !== 'app') {
            return;
        }
        self::failAny($kind, $id, (string)$c['customerId'], $why);
    }
}
