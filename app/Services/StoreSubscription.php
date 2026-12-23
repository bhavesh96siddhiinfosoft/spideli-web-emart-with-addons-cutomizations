<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * A customer buys a plan a STORE sells (vendor_subscription_plans) from their wallet, on the server (user, 23 Dec).
 * Until then the browser did it and the store's share was only written on the payment, never paid to the store.
 *
 * ONE Firestore transaction: the customer's debit and wallet line, the store's credit (vendors/{id}.wallet_amount and
 * the owner's users/{uid}.wallet_amount, moved together as everywhere else) and its wallet line,
 * vendor_subscriptions/{id} and vendor_subscription_payments/{id}. The plan, the price and the commission are read
 * here; the browser only says which plan and which price it showed.
 */
class StoreSubscription extends ProviderSubscription
{
    /** Codes the page knows: GONE, PRICE_CHANGED, HELD, OWN, INSUFFICIENT, FAILED. */
    protected static function stop($code)
    {
        return new \DomainException($code);
    }

    /** Returns ['subscriptionId' => id, 'expiry' => DateTimeImmutable|null], or throws a DomainException(code). */
    public static function buy($planId, $customerId, $shownPrice)
    {
        $okId = '/^[A-Za-z0-9_-]{1,64}$/';
        $plan = preg_match(self::ID, (string)$planId) ? self::get('vendor_subscription_plans/' . $planId) : null;
        $storeId = (string)($plan['vendorID'] ?? '');
        $store = preg_match($okId, $storeId) ? self::get('vendors/' . $storeId) : null;
        $ownerId = (string)($store['author'] ?? '');
        $price = is_numeric($plan['price'] ?? null) ? (float)$plan['price'] : -1.0;
        $days = is_numeric($plan['expiryDay'] ?? null) ? (int)$plan['expiryDay'] : 0;
        if (!$plan || ($plan['isEnable'] ?? null) !== true || !$store || !preg_match($okId, $ownerId) || $price < 0 || ($days < 1 && $days !== -1)) {
            throw self::stop('GONE');
        }
        if (!preg_match($okId, (string)$customerId)) {
            throw self::stop('FAILED');
        }
        if ($customerId === $ownerId) {
            throw self::stop('OWN');
        }
        if (!is_numeric($shownPrice) || abs((float)$shownPrice - $price) > 0.001) {
            throw self::stop('PRICE_CHANGED');
        }
        $regionId = (string)(($plan['regionId'] ?? '') ?: ($store['regionId'] ?? ''));
        $region = preg_match($okId, $regionId) ? self::get('regions/' . $regionId) : null;
        $currency = $region && !empty($region['currencyId']) ? self::get('currencies/' . $region['currencyId']) : null;
        $cur = strtoupper((string)($currency['code'] ?? ''));
        $d = self::decimals($cur);
        $amount = round($price, $d);
        $c = self::commission($store, (string)($store['section_id'] ?? ''), $amount, $cur);
        $earning = round($amount - $c['amount'], $d);
        $plan['id'] = $planId;

        $key = (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $subId = 'vs_' . $key;
        $payId = 'vsp_' . $key;
        $http = self::http();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                throw self::stop('FAILED');
            }
            $back = function ($code) use ($http, $tx) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                return self::stop($code);
            };
            $read = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [
                self::name('users/' . $customerId), self::name('vendors/' . $storeId), self::name('users/' . $ownerId),
            ]])->json();
            $docs = [];
            foreach ((array)$read as $row) {
                if (isset($row['found'])) {
                    $docs[substr($row['found']['name'], strlen(self::name('')))] = self::fields($row['found']);
                }
            }
            $customer = $docs['users/' . $customerId] ?? null;
            $storeNow = $docs['vendors/' . $storeId] ?? null;
            if (!$customer || !$storeNow) {
                throw $back('FAILED');
            }
            // read inside the transaction, so a double click or a second tab cannot buy the same plan twice
            $held = $http->post(self::base() . ':runQuery', ['transaction' => $tx, 'structuredQuery' => [
                'from' => [['collectionId' => 'vendor_subscriptions']],
                'where' => ['compositeFilter' => ['op' => 'AND', 'filters' => [
                    ['fieldFilter' => ['field' => ['fieldPath' => 'customerId'], 'op' => 'EQUAL', 'value' => ['stringValue' => (string)$customerId]]],
                    ['fieldFilter' => ['field' => ['fieldPath' => 'planId'], 'op' => 'EQUAL', 'value' => ['stringValue' => (string)$planId]]],
                ]]],
            ]]);
            if (!$held->successful()) {
                throw $back('FAILED');
            }
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            foreach ((array)$held->json() as $row) {
                $s = empty($row['document']) ? null : self::fields($row['document']);
                if ($s && ($s['status'] ?? 'active') !== 'cancelled' && (!(($s['expiryDate'] ?? null) instanceof \DateTimeInterface) || $s['expiryDate'] > $now)) {
                    throw $back('HELD');
                }
            }
            $balance = self::number($customer['wallet_amount'] ?? 0);
            if ($balance + 0.0001 < $amount) {
                throw $back('INSUFFICIENT');
            }
            $expiry = $days === -1 ? null : $now->modify('+' . $days . ' days');
            $created = [['fieldPath' => 'createdAt', 'setToServerValue' => 'REQUEST_TIME']];
            $new = function ($path, array $fields, array $stamp) {
                return ['update' => ['name' => self::name($path), 'fields' => array_map([self::class, 'encode'], $fields)],
                    'currentDocument' => ['exists' => false], 'updateTransforms' => $stamp];
            };
            $dated = [['fieldPath' => 'date', 'setToServerValue' => 'REQUEST_TIME']];
            $writes = [];
            if ($amount > 0) {
                $writes[] = self::setField('users/' . $customerId, 'wallet_amount', self::money($balance - $amount, 2));
                $writes[] = $new('wallet/' . $subId . '_c', [
                    'id' => $subId . '_c', 'user_id' => (string)$customerId, 'amount' => self::money($amount, $d), 'isTopUp' => false,
                    'note' => 'Store subscription purchase', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'user', 'order_id' => $subId,
                ], $dated);
            }
            if ($earning > 0) {
                $writes[] = self::setField('vendors/' . $storeId, 'wallet_amount', self::money(self::number($storeNow['wallet_amount'] ?? 0) + $earning, 2));
                if (isset($docs['users/' . $ownerId])) {
                    $writes[] = self::setField('users/' . $ownerId, 'wallet_amount', self::money(self::number($docs['users/' . $ownerId]['wallet_amount'] ?? 0) + $earning, 2));
                }
                $writes[] = $new('wallet/' . $subId . '_s', [
                    'id' => $subId . '_s', 'user_id' => $ownerId, 'vendorID' => $storeId, 'amount' => self::money($earning, $d), 'isTopUp' => true,
                    'note' => 'Customer subscription', 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'vendor', 'order_id' => $subId,
                ], $dated);
            }
            $writes[] = $new('vendor_subscriptions/' . $subId, [
                'id' => $subId, 'planId' => (string)$planId, 'vendorID' => $storeId, 'customerId' => (string)$customerId, 'plan' => $plan,
                'startDate' => $now, 'expiryDate' => $expiry, 'status' => 'active', 'paymentId' => $payId, 'regionId' => $regionId,
            ], $created);
            $writes[] = $new('vendor_subscription_payments/' . $payId, [
                'id' => $payId, 'subscriptionId' => $subId, 'planId' => (string)$planId, 'vendorID' => $storeId, 'customerId' => (string)$customerId,
                'amount' => self::money($amount, $d), 'currency' => $cur, 'adminCommission' => self::money($c['amount'], $d),
                'adminCommissionType' => $c['type'], 'adminCommissionRate' => (float)$c['rate'], 'vendorEarning' => self::money($earning, $d),
                'walletCredited' => true, 'payment_method' => 'Wallet', 'status' => 'paid', 'regionId' => $regionId,
            ], $created);
            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => $writes]);
            if ($r->successful()) {
                return ['subscriptionId' => $subId, 'expiry' => $expiry];
            }
            if ($r->status() !== 409) {
                break;
            }
        }
        Log::error('Store subscription could not be completed', ['plan' => $planId]);
        throw self::stop('FAILED');
    }
}
