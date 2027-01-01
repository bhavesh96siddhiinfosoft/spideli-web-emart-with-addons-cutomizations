<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * F5: event tickets on the website (the Event Service). The admin registers the events (events/{id}, with their
 * ticket types and quotas), categories, organizers and banners; here a signed-in customer browses them and buys
 * tickets, by wallet or one of the region's gateways (#92), the user's decisions of 30 Nov:
 *
 *  1. ticketOffer($eventId, $quantities): the chosen ticket types, checked against what is on sale and the per-purchase
 *     limit, priced from the event (never from the browser), with Spideli's commission taken from the price;
 *  2. checkout(): a server-side event_checkouts/{id} ties the payment to the customer, the tickets and the amount; by
 *     wallet it completes at once, otherwise the gateway runs (flow "event_tickets");
 *  3. complete(): ONE Firestore transaction that re-reads the event: the quota is checked again, the types' `sold`
 *     go up, the event_orders/{id} and one event_tickets/{id} per ticket (with its QR code) are written, the wallet
 *     is debited (wallet only) and the checkout is completed. If a type sold out while the customer was paying at a
 *     gateway, the amount goes to their wallet instead and the checkout is "refunded_sold_out".
 *
 * Firestore is reached with the service account (REST, the helpers of FinanceTopup / ProviderSubscription).
 */
class EventShop extends ProviderSubscription
{
    const EVENT_FLOW = 'event_tickets';
    const FLAG = 'event-service';
    const ALMOST_SOLD_OUT = 0.10;
    const CHECKOUT_ID = '/^evc_[0-9]+_[a-z0-9]{10}$/';
    const DOC_ID = '/^[A-Za-z0-9_-]{1,64}$/';

    /* ------------------------------------------------------------ reading */

    /** Documents of a collection whose fields equal the given values: [id => fields]. */
    public static function query($collection, array $equal = [], $limit = 500)
    {
        $q = ['from' => [['collectionId' => $collection]], 'limit' => $limit];
        $filters = [];
        foreach ($equal as $field => $value) {
            $filters[] = ['fieldFilter' => ['field' => ['fieldPath' => $field], 'op' => 'EQUAL', 'value' => self::encode($value)]];
        }
        if (count($filters) === 1) {
            $q['where'] = $filters[0];
        } elseif ($filters) {
            $q['where'] = ['compositeFilter' => ['op' => 'AND', 'filters' => $filters]];
        }
        $r = self::http()->post(self::base() . ':runQuery', ['structuredQuery' => $q]);
        if (!$r->successful()) {
            throw new \RuntimeException('Firestore query failed (' . $r->status() . ')');
        }
        $out = [];
        foreach ((array)$r->json() as $row) {
            if (!empty($row['document'])) {
                $out[basename($row['document']['name'])] = self::fields($row['document']) + ['id' => basename($row['document']['name'])];
            }
        }
        return $out;
    }

    /** The published events of an Event section that have not ended, featured first, then by date. */
    public static function events($sectionId)
    {
        if (!preg_match(self::DOC_ID, (string)$sectionId)) {
            return [];
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $events = array_filter(self::query('events', ['sectionId' => $sectionId], 1000), function ($e) use ($now) {
            return ($e['isPublished'] ?? false) === true && self::availability($e, $now) !== 'ended';
        });
        uasort($events, function ($a, $b) {
            $fa = !empty($a['isFeatured']); $fb = !empty($b['isFeatured']);
            if ($fa !== $fb) {
                return $fa ? -1 : 1;
            }
            $x = $a['startAt'] ?? null; $y = $b['startAt'] ?? null;
            return ($x instanceof \DateTimeInterface ? $x->getTimestamp() : PHP_INT_MAX) <=> ($y instanceof \DateTimeInterface ? $y->getTimestamp() : PHP_INT_MAX);
        });
        return $events;
    }

    /** The active categories, in their order. */
    public static function categories()
    {
        $c = array_filter(self::query('event_categories'), function ($c) { return ($c['isActive'] ?? true) !== false; });
        uasort($c, function ($a, $b) {
            return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)) ?: strcasecmp((string)($a['title'] ?? ''), (string)($b['title'] ?? ''));
        });
        return $c;
    }

    /** The section's published banners: [position => [banner, ...]] (top, middle, bottom...). */
    public static function banners($sectionId)
    {
        $out = [];
        if (!preg_match(self::DOC_ID, (string)$sectionId)) {
            return $out;
        }
        $rows = array_filter(self::query('banner_items', ['sectionId' => $sectionId]), function ($b) { return ($b['is_publish'] ?? false) === true; });
        uasort($rows, function ($a, $b) { return ((int)($a['set_order'] ?? 0)) <=> ((int)($b['set_order'] ?? 0)); });
        foreach ($rows as $b) {
            $out[(string)($b['position'] ?? 'top') ?: 'top'][] = $b;
        }
        return $out;
    }

    /** The link a banner opens on the website, or null. */
    public static function bannerLink(array $b)
    {
        $type = (string)($b['redirect_type'] ?? '');
        $id = (string)($b['redirect_id'] ?? '');
        if ($type === 'event' && preg_match(self::DOC_ID, $id)) {
            return route('events.show', $id);
        }
        if ($type === 'external_link' && preg_match('#^https?://#i', $id)) {
            return $id;
        }
        return null;
    }

    /** A published event with its organizer, region currency and status, or a RuntimeException. */
    public static function event($eventId)
    {
        if (!preg_match(self::DOC_ID, (string)$eventId)) {
            throw new \RuntimeException(trans('lang.event_unavailable'));
        }
        $e = self::get('events/' . $eventId);
        if (!$e || ($e['isPublished'] ?? false) !== true) {
            throw new \RuntimeException(trans('lang.event_unavailable'));
        }
        $e['id'] = $eventId;
        $organizer = preg_match(self::DOC_ID, (string)($e['organizerId'] ?? '')) ? self::get('event_organizers/' . $e['organizerId']) : null;
        $region = preg_match(self::DOC_ID, (string)($e['regionId'] ?? '')) ? self::get('regions/' . $e['regionId']) : null;
        $currency = $region && !empty($region['currencyId']) ? self::get('currencies/' . $region['currencyId']) : null;
        $code = strtoupper((string)($currency['code'] ?? ($e['currency'] ?? '')));
        return [
            'event' => $e,
            'organizer' => $organizer ?: [],
            'currency' => $code,
            'currencyData' => ($currency ?: []) + ['decimal_degits' => self::decimals($code)],
            'state' => self::availability($e),
            'types' => self::types($e),
        ];
    }

    /** Up to $n other published, not ended events of the same category. */
    public static function similar(array $event, $n = 6)
    {
        if (!preg_match(self::DOC_ID, (string)($event['categoryId'] ?? ''))) {
            return [];
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $rows = array_filter(self::query('events', ['categoryId' => $event['categoryId']], 200), function ($e) use ($event, $now) {
            return $e['id'] !== $event['id'] && ($e['isPublished'] ?? false) === true && self::availability($e, $now) !== 'ended';
        });
        return array_slice($rows, 0, $n, true);
    }

    /* ------------------------------------------------------------ rules (as the admin's App\Helpers\EventTickets) */

    /** canceled, postponed, ended, sold_out, almost_sold_out or available. */
    public static function availability(array $e, \DateTimeInterface $now = null)
    {
        $status = $e['status'] ?? 'active';
        if ($status === 'canceled' || $status === 'postponed') {
            return $status;
        }
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $end = $e['endAt'] ?? ($e['startAt'] ?? null);
        if ($end instanceof \DateTimeInterface && $end < $now) {
            return 'ended';
        }
        $total = 0;
        $left = 0;
        foreach (self::types($e) as $t) {
            if ($t['isActive']) {
                $total += $t['quantity'];
                $left += $t['left'];
            }
        }
        if ($total <= 0 || $left <= 0) {
            return 'sold_out';
        }
        return $left <= max(1, (int)ceil($total * self::ALMOST_SOLD_OUT)) ? 'almost_sold_out' : 'available';
    }

    /** Ticket types sorted by their order: [id, name, price, quantity, sold, left, isActive, onSale]. */
    public static function types(array $e)
    {
        $out = [];
        foreach ((array)($e['ticketTypes'] ?? []) as $id => $t) {
            if (!is_array($t)) {
                continue;
            }
            $q = (int)($t['quantity'] ?? 0);
            $s = (int)($t['sold'] ?? 0);
            $active = ($t['isActive'] ?? true) !== false;
            $out[(string)$id] = ['id' => (string)$id, 'name' => (string)($t['name'] ?? ''), 'price' => is_numeric($t['price'] ?? null) ? $t['price'] + 0 : 0,
                'quantity' => $q, 'sold' => $s, 'left' => max(0, $q - $s), 'order' => (int)($t['order'] ?? 0), 'isActive' => $active,
                'onSale' => $active && $s < $q];
        }
        uasort($out, function ($a, $b) { return $a['order'] <=> $b['order'] ?: strcmp($a['name'], $b['name']); });
        return $out;
    }

    /** Lowest price still on sale (else of any active type); null with none. */
    public static function fromPrice(array $ticketTypes)
    {
        $onSale = [];
        $active = [];
        foreach (self::types(['ticketTypes' => $ticketTypes]) as $t) {
            if ($t['isActive']) {
                $active[] = $t['price'];
                if ($t['onSale']) {
                    $onSale[] = $t['price'];
                }
            }
        }
        $p = $onSale ?: $active;
        return $p ? min($p) : null;
    }

    /** The event's own commission, else the Event section's admin commission: ['type', 'value']. */
    public static function commissionRule(array $e)
    {
        $c = $e['commission'] ?? null;
        if (is_array($c) && in_array($c['type'] ?? '', ['percentage', 'fixed'], true)) {
            return ['type' => $c['type'], 'value' => (float)($c['value'] ?? 0)];
        }
        $section = preg_match(self::DOC_ID, (string)($e['sectionId'] ?? '')) ? self::get('sections/' . $e['sectionId']) : null;
        $section = \App\Support\SectionRegion::forRegion($section, (string)($e['regionId'] ?? ''));   // F113: the event's region
        $s = $section['adminCommision'] ?? null;
        if (is_array($s) && self::on($s['enable'] ?? null) && in_array($s['type'] ?? '', ['percentage', 'fixed'], true)) {
            return ['type' => $s['type'], 'value' => (float)($s['commission'] ?? 0)];
        }
        return ['type' => 'percentage', 'value' => 0.0];
    }

    /** Commission on one ticket: percentage of the price, or a fixed amount never above the price. */
    public static function commissionOn($price, array $rule, $currency)
    {
        $price = (float)$price;
        $c = $rule['type'] === 'fixed' ? min($price, max(0.0, $rule['value'])) : $price * max(0.0, min(100.0, $rule['value'])) / 100;
        return round($c, self::decimals($currency));
    }

    /* ------------------------------------------------------------ the offer */

    /**
     * What the customer is buying: $quantities = [typeId => n]. Prices come from the event. RuntimeException with a
     * message for the customer when it cannot be sold.
     */
    public static function ticketOffer($eventId, array $quantities)
    {
        $d = self::event($eventId);
        $e = $d['event'];
        if (!in_array($d['state'], ['available', 'almost_sold_out'], true)) {
            throw new \RuntimeException(trans('lang.event_not_on_sale'));
        }
        if (!preg_match('/^[A-Z]{3}$/', $d['currency'])) {
            throw new \RuntimeException(trans('lang.event_unavailable'));
        }
        $rule = self::commissionRule($e);
        $items = [];
        $count = 0;
        $total = 0.0;
        $commission = 0.0;
        $dec = self::decimals($d['currency']);
        foreach ($quantities as $typeId => $n) {
            if (!is_numeric($n) || (int)$n != $n || (int)$n < 0) {
                throw new \RuntimeException(trans('lang.event_bad_quantity'));
            }
            $n = (int)$n;
            if ($n === 0) {
                continue;
            }
            $t = $d['types'][(string)$typeId] ?? null;
            if (!$t || !$t['onSale']) {
                throw new \RuntimeException(trans('lang.event_type_unavailable'));
            }
            if ($n > $t['left']) {
                throw new \RuntimeException(trans('lang.event_not_enough_left', ['name' => $t['name'], 'left' => $t['left']]));
            }
            $amount = round($t['price'] * $n, $dec);
            $c = self::commissionOn($t['price'], $rule, $d['currency']) * $n;
            $items[] = ['ticketTypeId' => $t['id'], 'name' => $t['name'], 'price' => $t['price'], 'quantity' => $n, 'amount' => $amount,
                'commission' => round($c, $dec)];
            $count += $n;
            $total += $amount;
            $commission += $c;
        }
        $max = max(1, (int)($e['maxPerOrder'] ?? 10));
        if ($count === 0) {
            throw new \RuntimeException(trans('lang.event_choose_tickets'));
        }
        if ($count > $max) {
            throw new \RuntimeException(trans('lang.event_too_many', ['max' => $max]));
        }
        $total = round($total, $dec);
        $commission = round(min($commission, $total), $dec);
        return $d + [
            'eventId' => $e['id'], 'items' => $items, 'quantity' => $count, 'total' => $total, 'commission' => $commission,
            'organizerAmount' => round($total - $commission, $dec), 'rule' => $rule,
            'regionId' => (string)($e['regionId'] ?? ''), 'sectionId' => (string)($e['sectionId'] ?? ''), 'organizerId' => (string)($e['organizerId'] ?? ''),
        ];
    }

    /** Wallet, then each gateway on for the event's region that takes its currency: [key => label]. */
    public static function methods(array $offer)
    {
        $m = parent::methods($offer);
        $m['wallet'] = trans('lang.event_pay_wallet');
        return $m;
    }

    /* ------------------------------------------------------------ checkout */

    /**
     * Opens a checkout: ['checkoutId', 'redirect' => gateway url | null (wallet: complete it at once)].
     * F102: $extra comes from the app API (AppPayments): source "app", requestId, holderNames {typeId: [names]}, buyerName,
     * appPayKeyHash. An app checkout never starts the gateway here: the app's in-app browser opens /app-pay/{id}, which does.
     */
    public static function eventCheckout($eventId, array $quantities, $customerId, $method, array $extra = [])
    {
        $offer = self::ticketOffer($eventId, $quantities);
        $methods = self::methods($offer);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.event_method_unavailable'));
        }
        $customer = preg_match(self::DOC_ID, (string)$customerId) ? self::get('users/' . $customerId) : null;
        if (!$customer) {
            throw new \RuntimeException(trans('lang.event_unavailable'));
        }
        $id = 'evc_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $name = trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? ''));
        $doc = [
            'id' => $id, 'eventId' => $offer['eventId'], 'eventTitle' => (string)($offer['event']['title'] ?? ''), 'customerId' => (string)$customerId,
            'customerName' => $name, 'method' => $method, 'items' => $offer['items'], 'quantity' => $offer['quantity'],
            'total' => $offer['total'], 'commission' => $offer['commission'], 'organizerAmount' => $offer['organizerAmount'],
            'commissionRule' => $offer['rule'], 'currency' => $offer['currency'], 'regionId' => $offer['regionId'],
            'sectionId' => $offer['sectionId'], 'organizerId' => $offer['organizerId'],
            'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website',
        ];
        $doc = $extra + $doc;   // F102: the app's fields (source "app", requestId, holderNames...)
        $r = self::http()->post(self::base() . '/event_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.event_unavailable'));
        }
        if ($method === 'wallet' || ($doc['source'] ?? '') === 'app') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => $name, 'email' => (string)($customer['email'] ?? ''), 'phone' => (string)($customer['phoneNumber'] ?? '')];
        $ok = route('event-checkout.done', $id);
        $ko = route('event-checkout.failed', $id);
        $reason = 'Spideli tickets: ' . mb_substr((string)($offer['event']['title'] ?? ''), 0, 60);
        $amount = $offer['total'];
        switch ($method) {
            case 'mycoolpay': $url = MyCoolPay::start(self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'mypvit': $url = MyPVit::start(self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'sebpay_cm': $url = Sebpay::start('cm', self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'sebpay_gn': $url = Sebpay::start('gn', self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'wave': $url = Wave::start(self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'kratos': $url = KratosPay::start(self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            case 'pispi': $url = PiSpi::start(self::EVENT_FLOW, $amount, $offer['currency'], $reason, $who, $ok, $ko); break;
            default: throw new \RuntimeException(trans('lang.event_method_unavailable'));
        }
        return ['checkoutId' => $id, 'redirect' => $url];
    }

    /** The checkout, for its own customer only. */
    public static function loadEventCheckout($id, $customerId)
    {
        if (!preg_match(self::CHECKOUT_ID, (string)$id)) {
            throw new \RuntimeException(trans('lang.event_checkout_unknown'));
        }
        $c = self::get('event_checkouts/' . $id);
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$customerId) {
            throw new \RuntimeException(trans('lang.event_checkout_unknown'));
        }
        return $c;
    }

    /** The gateway's proof for this checkout, or false. */
    public static function eventProof($gateway, array $query)
    {
        switch ($gateway) {
            case 'mycoolpay': $p = MyCoolPay::confirmed($query['mycoolpay_token'] ?? null, self::EVENT_FLOW); break;
            case 'mypvit': $p = MyPVit::confirmed($query['mypvit_token'] ?? null, self::EVENT_FLOW); break;
            case 'sebpay_cm': case 'sebpay_gn': $p = Sebpay::confirmed($query['sebpay_token'] ?? null, self::EVENT_FLOW); break;
            case 'wave': $p = Wave::confirmed($query['wave_token'] ?? null, self::EVENT_FLOW); break;
            case 'kratos': $p = KratosPay::confirmed($query['kratos_token'] ?? null, self::EVENT_FLOW); break;
            case 'pispi': $p = PiSpi::confirmed($query['pispi_token'] ?? null, self::EVENT_FLOW); break;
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
     * Completes a checkout once, in one Firestore transaction. $paid: the gateway's confirmed payment (null by wallet).
     * Returns the checkout as it ends: status "completed" (with orderId) or "refunded_sold_out".
     */
    public static function completeEvent($id, $customerId, array $paid = null)
    {
        $c = self::loadEventCheckout($id, $customerId);
        if (in_array($c['status'] ?? '', ['completed', 'refunded_sold_out'], true)) {
            return $c;
        }
        $cur = (string)$c['currency'];
        $total = (float)$c['total'];
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $total) > 0.001) {
                Log::warning('Event tickets: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.event_checkout_expired'));
        }
        $http = self::http();
        $d = self::decimals($cur);
        $suffix = substr($id, 4);
        $orderId = 'evo_' . $suffix;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                throw new \RuntimeException(trans('lang.event_buy_failed'));
            }
            $read = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [
                self::name('event_checkouts/' . $id), self::name('events/' . $c['eventId']), self::name('users/' . $c['customerId']),
            ]])->json();
            $docs = [];
            foreach ((array)$read as $row) {
                if (isset($row['found'])) {
                    $docs[substr($row['found']['name'], strlen(self::name('')))] = self::fields($row['found']);
                }
            }
            $now = $docs['event_checkouts/' . $id] ?? null;
            $event = $docs['events/' . $c['eventId']] ?? null;
            $customer = $docs['users/' . $c['customerId']] ?? null;
            if (!$now || !$customer) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                throw new \RuntimeException(trans('lang.event_checkout_unknown'));
            }
            if (in_array($now['status'] ?? '', ['completed', 'refunded_sold_out'], true)) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                return $now;   // a second return: already done
            }
            $balance = self::number($customer['wallet_amount'] ?? 0);
            $stamp = ['fieldPath' => 'date', 'setToServerValue' => 'REQUEST_TIME'];
            $writes = [];

            // the quota again, on the event as it is now
            $types = is_array($event['ticketTypes'] ?? null) ? $event['ticketTypes'] : [];
            $short = !$event || ($event['status'] ?? 'active') !== 'active' || ($event['isPublished'] ?? false) !== true;
            foreach ((array)$c['items'] as $it) {
                $tid = (string)($it['ticketTypeId'] ?? '');
                $t = $types[$tid] ?? null;
                if (!is_array($t) || ($t['isActive'] ?? true) === false || (int)($t['sold'] ?? 0) + (int)$it['quantity'] > (int)($t['quantity'] ?? 0)) {
                    $short = true;
                } else {
                    $types[$tid]['sold'] = (int)($t['sold'] ?? 0) + (int)$it['quantity'];
                }
            }
            if ($short) {
                if ($byWallet) {   // nothing was taken: just refuse
                    $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                    throw new \RuntimeException(trans('lang.event_sold_out_meanwhile'));
                }
                // paid at the gateway, but the tickets are gone: the full amount to the customer's wallet
                $writes[] = self::setField('users/' . $c['customerId'], 'wallet_amount', self::money($balance + $total, $d));
                $writes[] = ['update' => ['name' => self::name('wallet/refund_event_' . $id), 'fields' => array_map([self::class, 'encode'], [
                    'id' => 'refund_event_' . $id, 'user_id' => (string)$c['customerId'], 'amount' => self::money($total, $d), 'isTopUp' => true,
                    'note' => 'Event tickets refunded', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'customer', 'order_id' => $id, 'serviceType' => self::FLAG,
                ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$stamp]];
                $writes[] = self::checkoutUpdate($id, ['status' => 'refunded_sold_out', 'paymentReference' => (string)($paid['reference'] ?? '')]);
                $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => $writes]);
                if ($r->successful()) {
                    return array_merge($now, ['status' => 'refunded_sold_out']);
                }
                if ($r->status() !== 409 && $r->status() !== 400) {
                    break;
                }
                continue;
            }

            if ($byWallet) {
                if ($balance + 0.0001 < $total) {
                    $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                    throw new \RuntimeException(trans('lang.event_insufficient'));
                }
                $writes[] = self::setField('users/' . $c['customerId'], 'wallet_amount', self::money($balance - $total, $d));
                $writes[] = ['update' => ['name' => self::name('wallet/' . $id . '_c'), 'fields' => array_map([self::class, 'encode'], [
                    'id' => $id . '_c', 'user_id' => (string)$c['customerId'], 'amount' => self::money($total, $d), 'isTopUp' => false,
                    'note' => 'Event tickets', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'user', 'order_id' => $orderId, 'serviceType' => self::FLAG,
                ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [$stamp]];
            }

            $sold = 0;
            foreach ($types as $t) {
                $sold += (int)($t['sold'] ?? 0);
            }
            $writes[] = ['update' => ['name' => self::name('events/' . $c['eventId']), 'fields' => array_map([self::class, 'encode'], [
                'ticketTypes' => $types, 'ticketsSold' => $sold, 'fromPrice' => self::fromPrice($types),
            ])], 'updateMask' => ['fieldPaths' => ['ticketTypes', 'ticketsSold', 'fromPrice']], 'currentDocument' => ['exists' => true]];

            $ticketIds = [];
            $n = 0;
            $method = (string)$c['method'];
            foreach ((array)$c['items'] as $it) {
                for ($i = 0; $i < (int)$it['quantity']; $i++) {
                    $n++;
                    $tid = 'evt_' . $suffix . '_' . $n;
                    $code = strtoupper(self::random(10, 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'));
                    $ticketIds[] = $tid;
                    $writes[] = ['update' => ['name' => self::name('event_tickets/' . $tid), 'fields' => array_map([self::class, 'encode'], [
                        'id' => $tid, 'orderId' => $orderId, 'eventId' => (string)$c['eventId'], 'eventTitle' => (string)($c['eventTitle'] ?? ''),
                        'ticketTypeId' => (string)$it['ticketTypeId'], 'ticketTypeName' => (string)$it['name'], 'price' => $it['price'],
                        // F102: the app may name each ticket's holder (holderNames {typeId: [names]}); else the buyer
                        'userId' => (string)$c['customerId'], 'holderName' => (string)($c['holderNames'][(string)$it['ticketTypeId']][$i] ?? ($c['customerName'] ?? '')), 'code' => $code,
                        'qrValue' => 'SPDEVT:' . $tid . ':' . $code, 'status' => 'valid', 'regionId' => (string)($c['regionId'] ?? ''),
                        'sectionId' => (string)($c['sectionId'] ?? ''),
                    ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME']]];
                }
            }
            $writes[] = ['update' => ['name' => self::name('event_orders/' . $orderId), 'fields' => array_map([self::class, 'encode'], [
                'id' => $orderId, 'eventId' => (string)$c['eventId'], 'eventTitle' => (string)($c['eventTitle'] ?? ''),
                'sectionId' => (string)($c['sectionId'] ?? ''), 'regionId' => (string)($c['regionId'] ?? ''), 'organizerId' => (string)($c['organizerId'] ?? ''),
                'userId' => (string)$c['customerId'], 'customerName' => (string)($c['customerName'] ?? ''),
                'items' => array_map(function ($it) { unset($it['commission']); return $it; }, (array)$c['items']),
                'quantity' => (int)$c['quantity'], 'total' => self::money($total, $d), 'commission' => self::money((float)$c['commission'], $d),
                'organizerAmount' => self::money((float)$c['organizerAmount'], $d), 'currency' => $cur,
                'paymentMethod' => $method, 'paymentReference' => (string)($paid['reference'] ?? ''), 'status' => 'paid',
                'ticketIds' => $ticketIds, 'checkoutId' => $id, 'source' => (string)($c['source'] ?? 'website'),
            ])], 'currentDocument' => ['exists' => false], 'updateTransforms' => [['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME']]];
            $writes[] = self::checkoutUpdate($id, ['status' => 'completed', 'orderId' => $orderId, 'paymentReference' => (string)($paid['reference'] ?? '')]);

            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => $writes]);
            if ($r->successful()) {
                return array_merge($now, ['status' => 'completed', 'orderId' => $orderId]);
            }
            if ($r->status() !== 409 && $r->status() !== 400) {
                break;
            }
        }
        Log::error('Event tickets could not be completed', ['checkout' => $id]);
        throw new \RuntimeException(trans('lang.event_buy_failed'));
    }

    protected static function checkoutUpdate($id, array $fields)
    {
        return ['update' => ['name' => self::name('event_checkouts/' . $id), 'fields' => array_map([self::class, 'encode'], $fields)],
            'updateMask' => ['fieldPaths' => array_keys($fields)], 'currentDocument' => ['exists' => true],
            'updateTransforms' => [['fieldPath' => 'completedAt', 'setToServerValue' => 'REQUEST_TIME']]];
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not completed here). */
    public static function failEventCheckout($id, $customerId, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadEventCheckout($id, $customerId);
            if (!in_array($c['status'] ?? '', ['completed', 'refunded_sold_out', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('event_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Event checkout not marked failed: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------ the customer's tickets */

    /** The customer's orders, newest first, each with its event and tickets. */
    public static function myOrders($customerId)
    {
        if (!preg_match(self::DOC_ID, (string)$customerId)) {
            return [];
        }
        $orders = self::query('event_orders', ['userId' => (string)$customerId], 500);
        $tickets = self::query('event_tickets', ['userId' => (string)$customerId], 2000);
        $events = [];
        foreach ($orders as &$o) {
            $eid = (string)($o['eventId'] ?? '');
            if (!array_key_exists($eid, $events)) {
                $events[$eid] = preg_match(self::DOC_ID, $eid) ? self::get('events/' . $eid) : null;
            }
            $o['event'] = $events[$eid] ?: [];
            $o['tickets'] = array_values(array_filter($tickets, function ($t) use ($o) { return ($t['orderId'] ?? '') === $o['id']; }));
        }
        unset($o);
        uasort($orders, function ($a, $b) {
            $x = $a['createdAt'] ?? null; $y = $b['createdAt'] ?? null;
            return ($y instanceof \DateTimeInterface ? $y->getTimestamp() : 0) <=> ($x instanceof \DateTimeInterface ? $x->getTimestamp() : 0);
        });
        return $orders;
    }

    /** One of the customer's orders with its event and tickets, or a RuntimeException. */
    public static function myOrder($orderId, $customerId)
    {
        if (!preg_match(self::DOC_ID, (string)$orderId)) {
            throw new \RuntimeException(trans('lang.event_order_unknown'));
        }
        $o = self::get('event_orders/' . $orderId);
        if (!$o || (string)($o['userId'] ?? '') !== (string)$customerId) {
            throw new \RuntimeException(trans('lang.event_order_unknown'));
        }
        $o['id'] = $orderId;
        $o['event'] = preg_match(self::DOC_ID, (string)($o['eventId'] ?? '')) ? (self::get('events/' . $o['eventId']) ?: []) : [];
        $o['tickets'] = array_values(array_filter(self::query('event_tickets', ['orderId' => $orderId], 200), function ($t) use ($customerId) {
            return (string)($t['userId'] ?? '') === (string)$customerId;
        }));
        usort($o['tickets'], function ($a, $b) { return strnatcmp($a['id'], $b['id']); });
        return $o;
    }

    /** A date in the event's local time. */
    public static function localDate($at, $tz, $format = 'D d M Y, H:i')
    {
        if (!$at instanceof \DateTimeInterface) {
            return '';
        }
        try {
            $zone = new \DateTimeZone($tz ?: config('app.timezone'));
        } catch (\Throwable $e) {
            $zone = new \DateTimeZone(config('app.timezone'));
        }
        return \DateTimeImmutable::createFromInterface($at)->setTimezone($zone)->format($format);
    }
}
