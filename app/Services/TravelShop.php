<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Spideli Travel, WEBSITE step (client's answers 22 Dec 2026, decisions T1-T18 in the admin's docs/TRAVEL-PLAN.md; the
 * companies work in the Store panel, Spideli in the admin's Travel Management). What a customer does on spideli.com in a
 * Travel section:
 *
 *  - search(): the departures of a day from a city to a city (T4 direct routes), of approved and switched-on companies, in
 *    the customer's region, with the seats left per class (T16: no seat map; each passenger gets the next number);
 *  - book (T6): a class and 1 to 10 passengers, paid by Spideli wallet or the region's #92 gateways (flow "travel_ticket",
 *    checkout tr_checkouts/{trk_...}). On completion, ONE transaction: the seats taken on the departure (read again), the
 *    ticket tr_bookings/{TRV-XXXXXX} (its code is its QR code), and the company paid at once (T2): its owner's wallet gets
 *    the price minus Spideli's commission (T9: the company's own rate, else the region's; percentage of the price or a fixed
 *    amount per passenger); a payment made at a gateway for seats gone meanwhile goes back to the customer's wallet;
 *  - the ticket is sent by push, e-mail, SMS and WhatsApp (T8; TravelNotify);
 *  - My trips: the tickets and their QR code; cancel a ticket to come (T10: no refund, the seats are freed, it can be
 *    rebooked until the end of its validity), rebook it, or move it to another departure of the same route (T12, as many
 *    times as wanted, within the validity): the company's fee (T13) and, when the new price is higher, the difference
 *    (T17: nothing back when lower) are paid the same way and shared as a sale (fees go to the company minus commission).
 */
class TravelShop extends CommoditiesShop
{
    const FLAG = 'travel-service';
    const SERVICE = 'Travel Service';
    const FLOW = 'travel_ticket';
    const CHECKOUT_ID = '/^trk_[0-9]+_[a-z0-9]{10}$/';
    const CODE = '/^TRV-[A-Z0-9]{6}$/';
    const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const STATES = ['booked', 'boarded', 'open', 'expired', 'refunded'];
    const FEE_TYPES = ['percentage', 'fixed'];
    const MAX_PASSENGERS = 10;

    /* ------------------------------------------------------------ section, companies, settings */

    /** The Travel section (switched on), or null. */
    public static function section($sectionId)
    {
        $s = preg_match(self::DOC, (string)$sectionId) ? self::get('sections/' . $sectionId) : null;
        return $s && ($s['serviceTypeFlag'] ?? '') === self::FLAG && ($s['isActive'] ?? true) !== false ? $s + ['id' => (string)$sectionId] : null;
    }

    public static function companyOk(array $c = null)
    {
        return $c && ($c['isActive'] ?? true) !== false && ($c['verification']['status'] ?? '') === 'approved' && ($c['isDocumentVerify'] ?? false) === true;
    }

    /** The section's approved, switched-on companies: [id => company]. */
    public static function companies($sectionId)
    {
        $out = [];
        foreach (EventShop::query('tr_companies', ['sectionId' => (string)$sectionId], 1000) as $id => $c) {
            if (self::companyOk($c)) {
                $out[$id] = $c + ['id' => $id];
            }
        }
        return $out;
    }

    /** The region's Travel settings (as the admin's Travel::settings): commission, validityDays, zone. */
    public static function settings($regionId)
    {
        $s = preg_match(self::DOC, (string)$regionId) ? (self::get('tr_settings/' . $regionId) ?: []) : [];
        $c = is_array($s['commission'] ?? null) ? $s['commission'] : [];
        return [
            'commission' => in_array($c['type'] ?? '', self::FEE_TYPES, true) && is_numeric($c['commission'] ?? null) && $c['commission'] >= 0
                ? ['type' => $c['type'], 'commission' => (float)$c['commission']] : ['type' => 'percentage', 'commission' => 0.0],
            'validityDays' => is_numeric($s['validityDays'] ?? null) ? max(1, min(730, (int)$s['validityDays'])) : 90,
        ];
    }

    /** Spideli's rate for a company (T9): its own, else its region's. */
    public static function travelRate(array $company, array $settings)
    {
        $c = is_array($company['adminCommission'] ?? null) ? $company['adminCommission'] : null;
        if ($c && in_array($c['type'] ?? '', self::FEE_TYPES, true) && is_numeric($c['commission'] ?? null)) {
            return ['type' => $c['type'], 'commission' => (float)$c['commission']];
        }
        return $settings['commission'];
    }

    /** Spideli's commission on an amount for $n passengers: a percentage of it, or a fixed amount per passenger; never above it. */
    public static function commissionFor(array $rate, $amount, $n, $currency)
    {
        $v = $rate['type'] === 'percentage' ? (float)$amount * (float)$rate['commission'] / 100 : (float)$rate['commission'] * max(1, (int)$n);
        return round(min((float)$amount, max(0, $v)), self::decimals($currency));
    }

    public static function ticketValidityDays(array $company, array $settings)
    {
        return is_numeric($company['validityDays'] ?? null) && (int)$company['validityDays'] > 0 ? (int)$company['validityDays'] : (int)$settings['validityDays'];
    }

    /** A company fee {type, value} (T13), or null. */
    public static function fee($rule)
    {
        return is_array($rule) && in_array($rule['type'] ?? '', self::FEE_TYPES, true) && is_numeric($rule['value'] ?? null) && (float)$rule['value'] >= 0
            ? ['type' => $rule['type'], 'value' => (float)$rule['value']] : null;
    }

    public static function feeOn($rule, $amount, $currency)
    {
        $r = self::fee($rule);
        if (!$r) {
            return 0.0;
        }
        return round($r['type'] === 'percentage' ? (float)$amount * $r['value'] / 100 : $r['value'], self::decimals($currency));
    }

    /* ------------------------------------------------------------ search */

    public static function place($p)
    {
        if (!is_array($p)) {
            return (string)$p;
        }
        return trim((string)($p['city'] ?? '') . (!empty($p['place']) ? ' (' . $p['place'] . ')' : ''));
    }

    public static function city($p)
    {
        return trim((string)(is_array($p) ? ($p['city'] ?? '') : $p));
    }

    public static function same($a, $b)
    {
        return \App\Support\SearchText::norm($a) === \App\Support\SearchText::norm($b);   // F87: "Yaoundé" = "Yaounde"
    }

    /** The cities served in the section (and region): [from cities, to cities, [from => [to, ...]]], each sorted. */
    public static function cities($sectionId, $regionId = null)
    {
        $companies = self::companies($sectionId);
        $from = $to = $pairs = [];
        foreach (EventShop::query('tr_routes', ['sectionId' => (string)$sectionId], 2000) as $r) {
            if (($r['active'] ?? false) !== true || !isset($companies[$r['companyId'] ?? '']) || ($regionId && ($r['regionId'] ?? '') !== $regionId)) {
                continue;
            }
            $a = self::city($r['from'] ?? '');
            $b = self::city($r['to'] ?? '');
            if ($a === '' || $b === '') {
                continue;
            }
            $from[\App\Support\SearchText::norm($a)] = $a;   // F87
            $to[\App\Support\SearchText::norm($b)] = $b;
            $pairs[$a][$b] = $b;
        }
        natcasesort($from);
        natcasesort($to);
        ksort($pairs, SORT_NATURAL | SORT_FLAG_CASE);
        return [array_values($from), array_values($to), array_map('array_values', $pairs)];
    }

    /** The section's routes on sale (approved, switched-on companies; the region's when given): [id => route + company]. */
    public static function liveRoutes($sectionId, $regionId = null)
    {
        $companies = self::companies($sectionId);
        $out = [];
        foreach (EventShop::query('tr_routes', ['sectionId' => (string)$sectionId], 2000) as $id => $r) {
            $c = $companies[$r['companyId'] ?? ''] ?? null;
            if (($r['active'] ?? false) !== true || !$c || ($regionId && ($r['regionId'] ?? '') !== $regionId)
                || self::city($r['from'] ?? '') === '' || self::city($r['to'] ?? '') === '') {
                continue;
            }
            $out[$id] = $r + ['id' => $id, 'company' => $c];
        }
        return $out;
    }

    /**
     * The home's route cards (user, 22 Dec: as the food and property cards): one per company route, by cities then company:
     * [id => [from, to, fromCity, toCity, durationMin, times [H:i], everyDay, minPrice, currency, regionId, company]].
     */
    public static function routeCards($sectionId, $regionId = null)
    {
        $out = [];
        foreach (self::liveRoutes($sectionId, $regionId) as $id => $r) {
            $prices = [];
            foreach ((array)($r['classes'] ?? []) as $c) {
                if (is_array($c) && is_numeric($c['price'] ?? null)) {
                    $prices[] = (float)$c['price'];
                }
            }
            $times = [];
            $every = true;
            foreach ((array)($r['times'] ?? []) as $t) {
                if (is_array($t) && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', (string)($t['time'] ?? ''))) {
                    $times[] = $t['time'];
                    $days = (array)($t['days'] ?? []);
                    $every = $every && (!$days || count(array_unique($days)) >= 7);
                }
            }
            sort($times);
            $out[$id] = ['id' => $id, 'from' => $r['from'], 'to' => $r['to'], 'fromCity' => self::city($r['from']), 'toCity' => self::city($r['to']),
                'durationMin' => (int)($r['durationMin'] ?? 0), 'times' => $times, 'everyDay' => $every, 'minPrice' => $prices ? min($prices) : null,
                'currency' => (string)($r['currency'] ?? ''), 'regionId' => (string)($r['regionId'] ?? ''), 'company' => $r['company']];
        }
        uasort($out, function ($a, $b) {
            return strnatcasecmp($a['fromCity'] . '|' . $a['toCity'] . '|' . ($a['company']['name'] ?? ''), $b['fromCity'] . '|' . $b['toCity'] . '|' . ($b['company']['name'] ?? ''));
        });
        return $out;
    }

    /**
     * The cities for the search boxes (user, 22 Dec: Select2 with search): side "from" or "to", matching $q in the city or in a
     * stop of that city (place, address); "to" only where the chosen "from" goes. [['id' => city, 'text' => city, 'places' => '...']].
     */
    public static function placeOptions(array $routes, $side, $q = '', $from = '')
    {
        $side = $side === 'to' ? 'to' : 'from';
        $q = \App\Support\SearchText::norm($q);   // F87
        $out = [];
        foreach ($routes as $r) {
            if ($side === 'to' && $from !== '' && !self::same(self::city($r['from'] ?? ''), $from)) {
                continue;
            }
            $p = (array)($r[$side] ?? []);
            $city = self::city($p);
            $stops = array_values(array_filter([trim((string)($p['place'] ?? ''))]));
            $hay = \App\Support\SearchText::norm($city . ' ' . implode(' ', $stops) . ' ' . (string)($p['address'] ?? ''));
            if ($q !== '' && mb_strpos($hay, $q) === false) {
                continue;
            }
            $k = \App\Support\SearchText::norm($city);
            $out[$k] = $out[$k] ?? ['id' => $city, 'text' => $city, 'places' => []];
            foreach ($stops as $s) {
                $out[$k]['places'][mb_strtolower($s)] = $s;
            }
        }
        ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values(array_map(function ($o) { $o['places'] = implode(' · ', array_values($o['places'])); return $o; }, array_slice($out, 0, 50, true)));
    }

    /** The departure's booked map with $delta seats in one class (never below 0), every class kept. */
    public static function booked(array $dep, $key, $delta)
    {
        $out = [];
        foreach ((array)($dep['classes'] ?? []) as $c) {
            $out[(string)$c['key']] = (int)(($dep['booked'] ?? [])[$c['key']] ?? 0);
        }
        $out[(string)$key] = max(0, (int)($out[(string)$key] ?? 0) + (int)$delta);
        return $out;
    }

    /** The seats left per class: [key => n]. */
    public static function seatsLeft(array $dep)
    {
        $out = [];
        foreach ((array)($dep['classes'] ?? []) as $c) {
            $out[(string)($c['key'] ?? '')] = max(0, (int)($c['seats'] ?? 0) - (int)(($dep['booked'] ?? [])[$c['key'] ?? ''] ?? 0));
        }
        return $out;
    }

    /** A departure open for sale now: scheduled, to come, its company approved and switched on. */
    public static function onSale(array $dep = null, array $company = null, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return $dep && ($dep['status'] ?? '') === 'scheduled' && ($dep['departAt'] ?? null) instanceof \DateTimeInterface && $dep['departAt'] > $now && self::companyOk($company);
    }

    /** The departures of a day (Y-m-d, local) from a city to a city, on sale, in the region: [id => departure + company], by time. */
    public static function search($sectionId, $regionId, $from, $to, $date, \DateTimeInterface $now = null)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
            return [];
        }
        $companies = self::companies($sectionId);
        $out = [];
        foreach (EventShop::query('tr_departures', ['sectionId' => (string)$sectionId, 'date' => (string)$date], 2000) as $id => $d) {
            $c = $companies[$d['companyId'] ?? ''] ?? null;
            if (!self::onSale($d, $c, $now) || ($regionId && ($d['regionId'] ?? '') !== $regionId)
                || ($from !== '' && !self::same(self::city($d['from'] ?? ''), $from)) || ($to !== '' && !self::same(self::city($d['to'] ?? ''), $to))) {
                continue;
            }
            $out[$id] = $d + ['id' => $id, 'company' => $c, 'left' => self::seatsLeft($d)];
        }
        uasort($out, function ($a, $b) { return self::ts($a['departAt'] ?? null) <=> self::ts($b['departAt'] ?? null); });
        return $out;
    }

    /** One departure with its company (a visitor may look). Null when unknown. */
    public static function departure($id)
    {
        $d = preg_match(self::DOC, (string)$id) ? self::get('tr_departures/' . $id) : null;
        if (!$d) {
            return null;
        }
        $c = preg_match(self::DOC, (string)($d['companyId'] ?? '')) ? (self::get('tr_companies/' . $d['companyId']) ?: null) : null;
        return $d + ['id' => (string)$id, 'company' => $c ? $c + ['id' => (string)$d['companyId']] : null, 'left' => self::seatsLeft($d)];
    }

    /* ------------------------------------------------------------ booking */

    /** The passengers from the form: [{name, phone}], 1 to 10 with a name each; or a RuntimeException. */
    public static function passengers($rows)
    {
        $out = [];
        foreach (array_values((array)$rows) as $p) {
            $name = is_array($p) ? mb_substr(trim((string)($p['name'] ?? '')), 0, 80) : '';
            if ($name !== '') {
                $out[] = ['name' => $name, 'phone' => mb_substr(preg_replace('/[^0-9+ ]/', '', (string)($p['phone'] ?? '')), 0, 20)];
            }
        }
        if (!$out || count($out) > self::MAX_PASSENGERS) {
            throw new \RuntimeException(trans('lang.trw_err_passengers', ['max' => self::MAX_PASSENGERS]));
        }
        return $out;
    }

    /** What a booking costs: [dep, company, class, passengers, amount, commission, companyShare, currency, currencyData, regionId]. */
    public static function bookingOffer($departureId, $classKey, $rows)
    {
        $dep = self::departure($departureId);
        if (!$dep || !self::onSale($dep, $dep['company'])) {
            throw new \RuntimeException(trans('lang.trw_not_on_sale'));
        }
        $class = null;
        foreach ((array)($dep['classes'] ?? []) as $c) {
            if (($c['key'] ?? '') === (string)$classKey) {
                $class = $c;
            }
        }
        if (!$class) {
            throw new \RuntimeException(trans('lang.trw_err_class'));
        }
        $pax = self::passengers($rows);
        if (($dep['left'][$class['key']] ?? 0) < count($pax)) {
            throw new \RuntimeException(trans('lang.trw_err_seats', ['n' => (int)($dep['left'][$class['key']] ?? 0)]));
        }
        [$code, $cur] = self::regionCurrency((string)($dep['regionId'] ?? ''));
        if ($code === '' || ($dep['currency'] ?? $code) !== $code) {
            throw new \RuntimeException(trans('lang.trw_not_on_sale'));
        }
        $d = self::decimals($code);
        $amount = round((float)$class['price'] * count($pax), $d);
        $commission = self::commissionFor(self::travelRate($dep['company'], self::settings((string)$dep['regionId'])), $amount, count($pax), $code);
        return ['dep' => $dep, 'company' => $dep['company'], 'class' => $class, 'passengers' => $pax, 'amount' => $amount, 'commission' => $commission,
            'companyShare' => round($amount - $commission, $d), 'currency' => $code, 'currencyData' => $cur, 'regionId' => (string)$dep['regionId']];
    }

    /**
     * Opens a booking checkout: ['checkoutId', 'redirect' => gateway url | null (wallet: complete it at once)].
     * F102: $extra from the app API (source "app", requestId, appPayKeyHash): the gateway is then started by /app-pay/{id}.
     */
    public static function bookCheckout($departureId, $classKey, $rows, $uid, $method, array $extra = [])
    {
        $offer = self::bookingOffer($departureId, $classKey, $rows);
        $d = self::decimals($offer['currency']);
        return self::openCheckout($uid, $method, $offer, [
            'kind' => 'book', 'departureId' => (string)$departureId, 'classKey' => (string)$offer['class']['key'], 'passengers' => $offer['passengers'],
            'amount' => self::money($offer['amount'], $d), 'commission' => self::money($offer['commission'], $d), 'companyShare' => self::money($offer['companyShare'], $d),
            'companyId' => (string)$offer['company']['id'], 'sectionId' => (string)($offer['dep']['sectionId'] ?? ''),
        ] + $extra, 'Spideli Travel ' . self::city($offer['dep']['from'] ?? '') . ' - ' . self::city($offer['dep']['to'] ?? ''));
    }

    /** Creates tr_checkouts/{trk_...} and starts the gateway (null redirect for the wallet). */
    protected static function openCheckout($uid, $method, array $offer, array $fields, $reason)
    {
        $methods = self::methods($offer);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $customer = preg_match(self::DOC, (string)$uid) ? self::get('users/' . $uid) : null;
        if (!$customer) {
            throw new \RuntimeException(trans('lang.trw_failed'));
        }
        $id = 'trk_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $name = trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? ''));
        $doc = $fields + ['id' => $id, 'customerId' => (string)$uid, 'customerName' => $name, 'method' => $method, 'currency' => $offer['currency'],
            'regionId' => $offer['regionId'], 'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website'];
        $r = self::http()->post(self::base() . '/tr_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.trw_failed'));
        }
        if ($method === 'wallet' || ($doc['source'] ?? '') === 'app') {   // F102: the app's in-app browser starts the gateway
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => $name, 'email' => (string)($customer['email'] ?? ''), 'phone' => (string)($customer['phoneNumber'] ?? '')];
        $ok = route('trw.checkout.done', $id);
        $ko = route('trw.checkout.failed', $id);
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
        $c = preg_match(self::CHECKOUT_ID, (string)$id) ? self::get('tr_checkouts/' . $id) : null;
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$uid) {
            throw new \RuntimeException(trans('lang.trw_checkout_unknown'));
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
        return 'TRV-' . self::random(6, self::CODE_CHARS);
    }

    /**
     * Completes a checkout once (a booking or a ticket change), in one transaction. Returns the checkout as it ends: "completed"
     * (with bookingId) or "refunded_full" (paid at a gateway, but the seats were gone: the amount to the customer's wallet).
     */
    public static function completeTravel($id, $uid, array $paid = null, \DateTimeInterface $now = null)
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
                Log::warning('Travel: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.trw_checkout_expired'));
        }
        $reference = (string)($paid['reference'] ?? '');
        $res = self::transact(function ($read) use ($id, $c, $uid, $cur, $d, $amount, $byWallet, $reference, $now) {
            $isMove = ($c['kind'] ?? 'book') === 'move';
            $paths = ['tr_checkouts/' . $id, 'users/' . $uid, 'tr_departures/' . $c['departureId'], 'tr_companies/' . $c['companyId']];
            if ($isMove) {
                $paths[] = 'tr_bookings/' . $c['bookingId'];
            }
            $docs = $read($paths);
            $now2 = $docs['tr_checkouts/' . $id];
            $customer = $docs['users/' . $uid];
            if (!$now2 || !$customer) {
                throw new \RuntimeException(trans('lang.trw_checkout_unknown'));
            }
            if (in_array($now2['status'] ?? '', ['completed', 'refunded_full'], true)) {
                return ['writes' => [], 'result' => $now2];
            }
            $dep = $docs['tr_departures/' . $c['departureId']];
            $company = $docs['tr_companies/' . $c['companyId']];
            $booking = $isMove ? $docs['tr_bookings/' . $c['bookingId']] : null;
            $pax = $isMove ? array_values((array)($booking['passengers'] ?? [])) : array_values((array)$c['passengers']);
            [$class, $left] = [null, 0];
            foreach ((array)($dep['classes'] ?? []) as $cl) {
                if (($cl['key'] ?? '') === (string)$c['classKey']) {
                    $class = $cl;
                    $left = max(0, (int)$cl['seats'] - (int)(($dep['booked'] ?? [])[$cl['key']] ?? 0));
                }
            }
            $ok = self::onSale($dep, $company, $now) && $class && $left >= count($pax) && ($dep['companyId'] ?? '') === (string)$c['companyId'];
            if ($isMove) {
                $ok = $ok && $booking && (string)($booking['customerId'] ?? '') === (string)$uid && in_array(self::state($booking, $now), ['booked', 'open'], true)
                    && (string)($booking['departureId'] ?? '') === (string)$c['fromDepartureId'] && ($dep['routeId'] ?? '') === ($booking['routeId'] ?? '')
                    && (!(($booking['validUntil'] ?? null) instanceof \DateTimeInterface) || $dep['departAt'] <= $booking['validUntil']);
            }
            $balance = self::number($customer['wallet_amount'] ?? 0);
            $writes = [];
            if (!$ok) {
                if ($byWallet) {
                    throw new \RuntimeException(trans($isMove ? 'lang.trw_move_gone' : 'lang.trw_sold_out_meanwhile'));
                }
                // paid at the gateway, but the seats (or the ticket) changed meanwhile: the full amount to the customer's wallet
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance + $amount, $d));
                $writes[] = self::create('wallet/trw_refund_' . $id, ['id' => 'trw_refund_' . $id, 'user_id' => (string)$uid, 'amount' => self::money($amount, $d), 'isTopUp' => true,
                    'note' => 'Travel payment refunded', 'payment_method' => 'Wallet', 'payment_status' => 'success', 'transactionUser' => 'customer',
                    'serviceType' => self::FLAG, 'order_id' => $id], ['date']);
                $writes[] = self::update('tr_checkouts/' . $id, ['status' => 'refunded_full', 'paymentReference' => $reference], ['completedAt']);
                return ['writes' => $writes, 'result' => array_merge($now2, ['status' => 'refunded_full'])];
            }
            if ($byWallet) {
                if ($balance + 0.0001 < $amount) {
                    throw new \RuntimeException(trans('lang.trw_insufficient'));
                }
                $balance -= $amount;
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance, $d));
            }
            $code = $isMove ? (string)$c['bookingId'] : self::newCode();
            if ($byWallet && $amount > 0) {
                $writes[] = self::create('wallet/' . $id . '_c', ['id' => $id . '_c', 'user_id' => (string)$uid, 'amount' => self::money($amount, $d), 'isTopUp' => false,
                    'note' => $isMove ? 'Travel ticket change' : 'Travel ticket', 'payment_method' => 'Wallet', 'payment_status' => 'success', 'transactionUser' => 'user',
                    'serviceType' => self::FLAG, 'order_id' => $code], ['date']);
            }
            // T2: the company is paid at once (its owner's wallet), the price minus Spideli's commission
            $share = round((float)$c['companyShare'], $d);
            $owner = preg_match(self::DOC, (string)($company['authorId'] ?? '')) ? (string)$company['authorId'] : '';
            if ($share > 0 && $owner !== '') {
                $ou = $read(['users/' . $owner])['users/' . $owner];
                if (!$ou) {
                    throw new \RuntimeException(trans('lang.trw_failed'));
                }
                $writes[] = self::setField('users/' . $owner, 'wallet_amount', self::money(self::number($ou['wallet_amount'] ?? 0) + $share, $d));
                $writes[] = self::create('wallet/' . $id . '_s', ['id' => $id . '_s', 'user_id' => $owner, 'amount' => self::money($share, $d), 'isTopUp' => true,
                    'note' => $isMove ? 'Travel ticket change' : 'Travel ticket sale', 'payment_method' => 'Wallet', 'payment_status' => 'success', 'transactionUser' => 'company',
                    'serviceType' => self::FLAG, 'order_id' => $code], ['date']);
            }
            // the seats: each passenger the next number of the departure (T16)
            $next = max(1, (int)($dep['nextNumber'] ?? 1));
            $numbered = [];
            foreach ($pax as $i => $p) {
                $numbered[] = ['number' => $next + $i, 'name' => (string)($p['name'] ?? ''), 'phone' => (string)($p['phone'] ?? ''), 'class' => $class['key'], 'className' => (string)$class['name']];
            }
            // the whole booked map (read in this transaction): the website's update() does not nest dotted field names
            $writes[] = self::update('tr_departures/' . $c['departureId'], ['booked' => self::booked($dep, $class['key'], count($pax)), 'nextNumber' => $next + count($pax)], ['updatedAt']);
            $commission = round((float)$c['commission'], $d);
            $common = ['departureId' => (string)$c['departureId'], 'departureDate' => (string)($dep['date'] ?? ''), 'departureTime' => (string)($dep['time'] ?? ''),
                'departAt' => $dep['departAt'], 'passengers' => $numbered];
            if ($isMove) {
                $old = (string)$booking['departureId'];
                if (self::state($booking, $now) === 'booked') {   // reschedule: the seats of the old departure are freed
                    $od = $read(['tr_departures/' . $old])['tr_departures/' . $old];
                    if ($od && ($od['status'] ?? '') === 'scheduled') {
                        $writes[] = self::update('tr_departures/' . $old, ['booked' => self::booked($od, $class['key'], -count($pax))], ['updatedAt']);
                    }
                }
                $history = array_values((array)($booking['history'] ?? []));
                $history[] = ['kind' => (string)$c['moveKind'], 'at' => \DateTimeImmutable::createFromInterface($now), 'by' => 'customer', 'from' => $old,
                    'to' => (string)$c['departureId'], 'toLabel' => trim(($dep['date'] ?? '') . ' ' . ($dep['time'] ?? '')), 'fee' => self::money((float)$c['fee'], $d),
                    'diff' => self::money((float)$c['diff'], $d), 'paidAt' => 'online', 'method' => (string)$c['method']];
                $writes[] = self::update('tr_bookings/' . $code, $common + ['status' => 'booked', 'amount' => self::money((float)$c['newAmount'], $d),
                    'paidTotal' => self::money(self::number($booking['paidTotal'] ?? $booking['amount'] ?? 0) + $amount, $d),
                    'commission' => self::money(self::number($booking['commission'] ?? 0) + $commission, $d),
                    'companyShare' => self::money(self::number($booking['companyShare'] ?? 0) + $share, $d),
                    'companyShareTotal' => self::money(self::number($booking['companyShareTotal'] ?? $booking['companyShare'] ?? 0) + $share, $d),
                    'history' => $history], ['updatedAt']);
            } else {
                $settings = self::settings((string)($dep['regionId'] ?? ''));
                $valid = \DateTimeImmutable::createFromInterface($now)->modify('+' . self::ticketValidityDays($company, $settings) . ' days');
                $writes[] = self::create('tr_bookings/' . $code, $common + [
                    'id' => $code, 'code' => $code, 'companyId' => (string)$c['companyId'], 'companyName' => (string)($company['name'] ?? ''),
                    'sectionId' => (string)($dep['sectionId'] ?? ''), 'regionId' => (string)($dep['regionId'] ?? ''), 'currency' => $cur, 'routeId' => (string)($dep['routeId'] ?? ''),
                    'from' => $dep['from'] ?? [], 'to' => $dep['to'] ?? [], 'classKey' => $class['key'], 'className' => (string)$class['name'], 'unitPrice' => $class['price'],
                    'amount' => self::money($amount, $d), 'paidTotal' => self::money($amount, $d), 'commission' => self::money($commission, $d),
                    'companyShare' => self::money($share, $d), 'companyShareTotal' => self::money($share, $d), 'channel' => (($c['source'] ?? '') === 'app' ? 'app' : 'website'), 'status' => 'booked',
                    'customerId' => (string)$uid, 'customerName' => (string)($c['customerName'] ?? ''), 'paymentMethod' => (string)$c['method'],
                    'paymentReference' => $reference, 'checkoutId' => $id, 'validUntil' => $valid, 'history' => [],
                ], ['createdAt', 'updatedAt']);
            }
            $writes[] = self::update('tr_checkouts/' . $id, ['status' => 'completed', 'bookingId' => $code, 'paymentReference' => $reference], ['completedAt']);
            return ['writes' => $writes, 'result' => array_merge($now2, ['status' => 'completed', 'bookingId' => $code])];
        });
        if (($res['status'] ?? '') === 'completed' && ($c['status'] ?? '') !== 'completed') {
            try {
                TravelNotify::ticket((string)$res['bookingId'], ($c['kind'] ?? 'book') === 'move' ? 'changed' : 'booked');
            } catch (\Throwable $e) {
                Log::warning('Travel ticket not sent: ' . $e->getMessage());
            }
        }
        return $res;
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not recorded here). */
    public static function failTravel($id, $uid, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadCheckoutOf($id, $uid);
            if (!in_array($c['status'] ?? '', ['completed', 'refunded_full', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('tr_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Travel checkout not marked failed: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------ My trips */

    /** A ticket's state for its customer: booked, boarded, open (cancelled or missed, to rebook), expired, refunded. */
    public static function state(array $b, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $s = in_array($b['status'] ?? '', self::STATES, true) ? $b['status'] : 'booked';
        if (in_array($s, ['booked', 'open'], true) && ($b['validUntil'] ?? null) instanceof \DateTimeInterface && $b['validUntil'] < $now
            && !($s === 'booked' && ($b['departAt'] ?? null) instanceof \DateTimeInterface && $b['departAt'] > $now)) {
            return 'expired';
        }
        return $s;
    }

    /** A booked ticket whose departure has gone without boarding (T10: it can still be rebooked within its validity). */
    public static function missed(array $b, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return self::state($b, $now) === 'booked' && ($b['departAt'] ?? null) instanceof \DateTimeInterface && $b['departAt'] < $now;
    }

    public static function trips($uid)
    {
        $rows = EventShop::query('tr_bookings', ['customerId' => (string)$uid], 500);
        uasort($rows, function ($a, $b) { return self::ts($b['departAt'] ?? null) <=> self::ts($a['departAt'] ?? null); });
        return $rows;
    }

    public static function trip($code, $uid)
    {
        $b = preg_match(self::CODE, (string)$code) ? self::get('tr_bookings/' . $code) : null;
        if (!$b || (string)($b['customerId'] ?? '') !== (string)$uid) {
            throw new \RuntimeException(trans('lang.trw_ticket_unknown'));
        }
        return $b + ['id' => (string)$code];
    }

    /** Cancels a ticket to come (T10): no refund; it stays to rebook until the end of its validity; its seats are freed. */
    public static function cancel($code, $uid, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        self::trip($code, $uid);
        return self::transact(function ($read) use ($code, $uid, $now) {
            $b = $read(['tr_bookings/' . $code])['tr_bookings/' . $code];
            if (!$b || (string)($b['customerId'] ?? '') !== (string)$uid || self::state($b, $now) !== 'booked' || self::missed($b, $now)) {
                throw new \RuntimeException(trans('lang.trw_cannot_cancel'));
            }
            $dep = $read(['tr_departures/' . $b['departureId']])['tr_departures/' . $b['departureId']];
            $writes = [];
            $n = count((array)($b['passengers'] ?? []));
            if ($dep && ($dep['status'] ?? '') === 'scheduled') {
                $writes[] = self::update('tr_departures/' . $b['departureId'], ['booked' => self::booked($dep, (string)$b['classKey'], -$n)], ['updatedAt']);
            }
            $history = array_values((array)($b['history'] ?? []));
            $history[] = ['kind' => 'cancel', 'at' => \DateTimeImmutable::createFromInterface($now), 'by' => 'customer', 'from' => (string)$b['departureId']];
            $writes[] = self::update('tr_bookings/' . $code, ['status' => 'open', 'history' => $history], ['updatedAt']);
            return ['writes' => $writes, 'result' => true];
        });
    }

    /** What moving a ticket to a departure costs (T10/T12/T17): ['kind', 'fee', 'diff', 'total', 'newAmount', 'commission', 'share']. */
    public static function moveCost(array $b, array $dep, array $company, \DateTimeInterface $now = null)
    {
        $cur = (string)($b['currency'] ?? '');
        $d = self::decimals($cur);
        $kind = self::state($b, $now) === 'booked' && !self::missed($b, $now) ? 'reschedule' : 'rebook';
        $fee = self::feeOn($company[$kind === 'reschedule' ? 'rescheduleFee' : 'rebookingFee'] ?? null, $b['amount'] ?? 0, $cur);
        $price = 0;
        foreach ((array)($dep['classes'] ?? []) as $c) {
            if (($c['key'] ?? '') === ($b['classKey'] ?? '')) {
                $price = (float)$c['price'];
            }
        }
        $n = count((array)($b['passengers'] ?? []));
        $newTotal = round($price * $n, $d);
        $diff = round(max(0, $newTotal - (float)($b['amount'] ?? 0)), $d);
        $total = round($fee + $diff, $d);
        // fees go to the company minus Spideli's commission (the same rate as a sale)
        $commission = self::commissionFor(self::travelRate($company, self::settings((string)($b['regionId'] ?? ''))), $total, $n, $cur);
        return ['kind' => $kind, 'fee' => $fee, 'diff' => $diff, 'total' => $total, 'newAmount' => round(max((float)($b['amount'] ?? 0), $newTotal), $d),
            'commission' => $commission, 'share' => round($total - $commission, $d)];
    }

    /** The departures a ticket can move to: the same route, to come, with the seats, before the end of its validity. */
    public static function moveOptions($code, $uid, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $b = self::trip($code, $uid);
        if (!in_array(self::state($b, $now), ['booked', 'open'], true)) {
            throw new \RuntimeException(trans('lang.trw_cannot_move'));
        }
        $company = preg_match(self::DOC, (string)($b['companyId'] ?? '')) ? (self::get('tr_companies/' . $b['companyId']) ?: []) : [];
        $n = count((array)($b['passengers'] ?? []));
        $out = [];
        foreach (EventShop::query('tr_departures', ['routeId' => (string)($b['routeId'] ?? '')], 2000) as $id => $d) {
            if ($id === ($b['departureId'] ?? '') || !self::onSale($d, $company, $now) || (($b['validUntil'] ?? null) instanceof \DateTimeInterface && $d['departAt'] > $b['validUntil'])
                || (self::seatsLeft($d)[$b['classKey'] ?? ''] ?? 0) < $n) {
                continue;
            }
            $out[$id] = $d + ['id' => $id, 'left' => self::seatsLeft($d)[$b['classKey']], 'cost' => self::moveCost($b, $d, $company, $now)];
        }
        uasort($out, function ($x, $y) { return self::ts($x['departAt'] ?? null) <=> self::ts($y['departAt'] ?? null); });
        return ['booking' => $b, 'company' => $company, 'options' => array_slice($out, 0, 200, true)];
    }

    /**
     * Moves a ticket: nothing to pay = done at once (wallet checkout of 0); otherwise a checkout of the fee + difference.
     * ['checkoutId', 'redirect'].
     */
    public static function moveCheckout($code, $uid, $departureId, $method)
    {
        $o = self::moveOptions($code, $uid);
        $dep = $o['options'][(string)$departureId] ?? null;
        if (!$dep) {
            throw new \RuntimeException(trans('lang.trw_move_gone'));
        }
        $b = $o['booking'];
        $cost = $dep['cost'];
        [$cc, $curData] = self::regionCurrency((string)($b['regionId'] ?? ''));
        $d = self::decimals((string)$b['currency']);
        $offer = ['currency' => (string)$b['currency'], 'currencyData' => $curData, 'regionId' => (string)($b['regionId'] ?? '')];
        if ($cost['total'] <= 0) {
            $method = 'wallet';
        }
        return self::openCheckout($uid, $method, $offer, [
            'kind' => 'move', 'bookingId' => (string)$code, 'fromDepartureId' => (string)$b['departureId'], 'departureId' => (string)$departureId,
            'classKey' => (string)$b['classKey'], 'moveKind' => $cost['kind'], 'fee' => self::money($cost['fee'], $d), 'diff' => self::money($cost['diff'], $d),
            'newAmount' => self::money($cost['newAmount'], $d), 'amount' => self::money($cost['total'], $d), 'commission' => self::money($cost['commission'], $d),
            'companyShare' => self::money($cost['share'], $d), 'companyId' => (string)$b['companyId'], 'sectionId' => (string)($b['sectionId'] ?? ''),
        ], 'Spideli Travel ' . $code);
    }

    /* ------------------------------------------------------------ display */

    public static function duration($min)
    {
        $min = (int)$min;
        return $min > 0 ? intdiv($min, 60) . 'h' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT) : '';
    }

    /** The arrival time of a departure (local HH:MM, +1 when the next day). */
    public static function arrival(array $dep)
    {
        if (!preg_match('/^(\d{2}):(\d{2})$/', (string)($dep['time'] ?? ''), $m) || (int)($dep['durationMin'] ?? 0) <= 0) {
            return '';
        }
        $t = (int)$m[1] * 60 + (int)$m[2] + (int)$dep['durationMin'];
        $days = intdiv($t, 1440);
        $t %= 1440;
        return str_pad((string)intdiv($t, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)($t % 60), 2, '0', STR_PAD_LEFT) . ($days ? ' +' . $days : '');
    }
}
