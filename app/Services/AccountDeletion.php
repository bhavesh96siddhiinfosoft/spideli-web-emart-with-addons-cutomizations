<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * F30 (client), step 2: an account deleted from an app, or by its owner from
 * the store / provider panel (POST /api/delete-user with a Firebase ID token).
 *
 *  - who: the person themself - but never an employee, a store's delivery man,
 *    a company's driver or a provider's worker: only the store owner, the
 *    company, the provider may delete those;
 *  - the person themself signed in less than 10 minutes ago;
 *  - nothing unfinished: the same rules as the admin
 *    (App\Finance\AccountDeletion there): Finance, main wallet, payouts,
 *    orders in progress; and no driver, worker or staff left behind;
 *  - the history (orders, wallet, payouts) stays. A vendor's stores are closed
 *    and a provider's services unpublished, not deleted.
 *
 * Reads are made in parallel, with only the fields needed. Any read that fails
 * stops the deletion.
 */
class AccountDeletion extends FinanceTopup
{
    const RECENT_SECONDS = 600;
    const UID = '/^[A-Za-z0-9_\-:.]{1,128}$/';
    const FINISHED = ['Order Completed', 'Order Cancelled', 'Order Rejected', 'Order Delivered', 'Completed', 'Cancelled', 'Rejected'];
    const PAYOUT_DONE = ['Success', 'Reject', 'Rejected', 'Failed', 'Paid'];
    const LOAN_OPEN = ['guarantor_pending', 'submitted', 'under_review', 'voting', 'funding', 'agreement_pending', 'active', 'overdue', 'defaulted'];
    const ORDERS = [
        ['vendor_orders', 'authorID'], ['vendor_orders', 'driverID'], ['vendor_orders', 'driverId'],
        ['parcel_orders', 'authorID'], ['parcel_orders', 'driverID'], ['parcel_orders', 'driverId'],
        ['rental_orders', 'authorID'], ['rental_orders', 'driverID'], ['rental_orders', 'driverId'],
        ['rides', 'authorID'], ['rides', 'driverID'], ['rides', 'driverId'],
        ['provider_orders', 'authorID'], ['provider_orders', 'provider.author'], ['provider_orders', 'workerId'],
    ];
    const PAYOUTS = [['payouts', 'vendorID'], ['driver_payouts', 'driverID'], ['driver_payouts', 'driverId']];

    /* ------------------------------------------------------------- reads */

    /** key => [collection, [field, op, value], limit, fields] -> key => [[id, data], ...]; throws when one fails. */
    public static function queryMany(array $queries)
    {
        self::http();   // the token
        $token = Cache::get('finance_topup_sa_token');
        $ops = ['==' => 'EQUAL', 'in' => 'IN', 'array-contains' => 'ARRAY_CONTAINS'];
        $out = [];
        foreach (array_chunk($queries, 45, true) as $chunk) {
            $responses = Http::pool(function ($pool) use ($chunk, $ops, $token) {
                $requests = [];
                foreach ($chunk as $key => [$collection, [$field, $op, $value], $limit, $fields]) {
                    $q = ['from' => [['collectionId' => $collection]], 'limit' => $limit,
                        'where' => ['fieldFilter' => ['field' => ['fieldPath' => $field], 'op' => $ops[$op], 'value' => self::encode($value)]],
                        'select' => ['fields' => array_map(function ($f) { return ['fieldPath' => $f]; }, array_values(array_unique(array_merge($fields, [$field]))))]];
                    $requests[] = $pool->as((string)$key)->withToken($token)->acceptJson()->timeout(30)->post(self::base() . ':runQuery', ['structuredQuery' => $q]);
                }
                return $requests;
            });
            foreach ($chunk as $key => $_) {
                $r = $responses[(string)$key] ?? null;
                if (!$r instanceof \Illuminate\Http\Client\Response || !$r->successful()) {
                    throw new \RuntimeException('Firestore query failed (' . $key . ')');
                }
                $out[$key] = [];
                foreach ($r->json() ?? [] as $row) {
                    if (!empty($row['document'])) {
                        $out[$key][] = [basename($row['document']['name']), self::fields($row['document'])];
                    }
                }
            }
        }
        return $out;
    }

    /** ['collection' =>, 'data' =>] of an account, or null when it has no profile. */
    public static function profile($uid)
    {
        if (!preg_match(self::UID, (string)$uid)) {
            return null;
        }
        foreach (['users', 'providers_workers'] as $collection) {
            $d = self::get($collection . '/' . $uid);
            if ($d !== null) {
                return ['collection' => $collection, 'data' => $d];
            }
        }
        return null;
    }

    /* --------------------------------------------------------------- who */

    /** Null when $caller may delete $uid, else the refusal's code. */
    public static function refusal($caller, $uid, array $profile = null)
    {
        $d = $profile['data'] ?? [];
        $worker = ($profile['collection'] ?? '') === 'providers_workers';
        $driver = !$worker && ($d['role'] ?? '') === 'driver' && empty($d['isOwner']);
        if ($caller === $uid) {
            if ($worker) {
                return 'worker_self';
            }
            if (($d['role'] ?? '') === 'employee') {
                return 'employee_self';
            }
            if ($driver && (string)($d['ownerId'] ?? '') !== '' && $d['ownerId'] !== $uid) {
                return 'company_driver_self';
            }
            if ($driver && (string)($d['vendorID'] ?? '') !== '') {
                return 'store_driver_self';
            }
            return null;
        }
        if (!$profile) {
            return 'not_allowed';
        }
        if ($worker) {
            return (string)($d['providerId'] ?? '') === $caller ? null : 'not_allowed';
        }
        if ($driver && (string)($d['ownerId'] ?? '') !== '') {
            return $d['ownerId'] === $caller ? null : 'not_allowed';
        }
        if (($driver || ($d['role'] ?? '') === 'employee') && preg_match(self::UID, (string)($d['vendorID'] ?? ''))) {
            $store = self::get('vendors/' . $d['vendorID']);
            return $store && (string)($store['author'] ?? '') === $caller ? null : 'not_allowed';
        }
        return 'not_allowed';
    }

    /* ------------------------------------------------- what is unfinished */

    /** [['code' =>, 'text' =>], ...] - empty when the account may be deleted. */
    public static function blockers($uid, array $profile = null)
    {
        $d = $profile['data'] ?? [];
        $in = function (array $s, $code) { return function (array $r) use ($s, $code) { return in_array($r['status'] ?? '', $s, true) ? $code : null; }; };
        $notIn = function (array $s, $code) { return function (array $r) use ($s, $code) { $x = (string)($r['status'] ?? ''); return $x !== '' && !in_array($x, $s, true) ? $code : null; }; };
        $finance = [
            'accounts' => ['financial_accounts', 'userId', '==', ['balance', 'currency', 'kind'], function (array $r) {
                return (int)($r['balance'] ?? 0) > 0 ? [($r['kind'] ?? '') === 'pocket' ? 'pocket' : 'finance_wallet', ['amount' => self::amount((int)$r['balance'], (string)($r['currency'] ?? ''))]] : null;
            }],
            'withdrawals' => ['wallet_operations', 'userId', '==', ['status'], $in(['pending'], 'withdrawal')],
            'transfers' => ['money_transfers', 'senderId', '==', ['status'], $in(['processing'], 'transfer')],
            'bills' => ['utility_payment_requests', 'userId', '==', ['status'], $in(['processing'], 'bill')],
            'penalties' => ['tontine_penalties', 'userId', '==', ['status'], $in(['owed'], 'penalty')],
            'savingsOut' => ['savings_withdrawals', 'userId', '==', ['status'], $in(['requested'], 'savings_withdrawal')],
            'topups' => ['finance_topups', 'userId', '==', ['status'], $in(['paying', 'paid_not_credited'], 'topup')],
            'loans' => ['loan_applications', 'borrowerId', '==', ['status'], $in(self::LOAN_OPEN, 'loan')],
            'lender' => ['loan_applications', 'lenderIds', 'array-contains', ['status'], $in(['funding', 'agreement_pending', 'active', 'overdue'], 'lender')],
            'guarantor' => ['loan_applications', 'guarantor.userId', '==', ['status', 'guarantor.status'], function (array $r) {
                return ($r['guarantor']['status'] ?? '') === 'accepted' && in_array($r['status'] ?? '', self::LOAN_OPEN, true) ? 'guarantor' : null;
            }],
            'guarantorDebt' => ['loan_guarantor_debts', 'borrowerId', '==', ['status'], $in(['owed'], 'guarantor_debt')],   // F35
            'tontines' => ['tontines', 'memberIds', 'array-contains', ['status', 'name'], function (array $r) {
                return in_array($r['status'] ?? '', ['forming', 'active', 'suspended'], true) ? ['tontine', ['name' => (string)($r['name'] ?? '')]] : null;
            }],
            'savings' => ['savings_goals', 'memberIds', 'array-contains', ['status', 'name', 'savedAmount'], function (array $r) {
                return ($r['status'] ?? '') !== 'cancelled' && (int)($r['savedAmount'] ?? 0) > 0 ? ['savings', ['name' => (string)($r['name'] ?? '')]] : null;
            }],
            'holdings' => ['investment_holdings', 'userId', '==', ['units'], function (array $r) { return (float)($r['units'] ?? 0) > 0 ? 'investment' : null; }],
            'investIn' => ['investment_subscriptions', 'userId', '==', ['status'], $notIn(['completed', 'rejected', 'cancelled', 'failed', 'refunded'], 'investment')],
            'investOut' => ['investment_redemptions', 'userId', '==', ['status'], $notIn(['settled', 'completed', 'rejected', 'cancelled', 'failed'], 'investment')],
            'policies' => ['insurance_policies', 'userId', '==', ['status'], $in(['pending_activation', 'active', 'renewal_due', 'cancellation_requested'], 'insurance')],
            'claims' => ['insurance_claims', 'userId', '==', ['status'], $notIn(['paid', 'rejected', 'closed', 'cancelled'], 'insurance')],
            'financing' => ['financing_applications', 'ownerId', '==', ['status'], $notIn(['closed', 'rejected', 'cancelled', 'draft'], 'financing')],
            'cards' => ['virtual_cards', 'userId', '==', ['status'], $notIn(['terminated', 'closed', 'failed', 'rejected'], 'card')],
        ];
        $q = [];
        foreach ($finance as $k => [$collection, $field, $op, $fields]) {
            $q['f|' . $k] = [$collection, [$field, $op, $uid], 300, $fields];
        }
        foreach (self::ORDERS as $k => [$collection, $field]) {
            $q['o|' . $k] = [$collection, [$field, '==', $uid], 5000, ['status']];
        }
        foreach (self::PAYOUTS as $k => [$collection, $field]) {
            $q['p|' . $k] = [$collection, [$field, '==', $uid], 3000, ['paymentStatus']];
        }
        // the accounts and stores that would be left behind
        $q['d|stores'] = ['vendors', ['author', '==', $uid], 60, ['title']];
        $q['d|drivers'] = ['users', ['ownerId', '==', $uid], 2, ['role']];
        $q['d|workers'] = ['providers_workers', ['providerId', '==', $uid], 1, ['providerId']];
        $rows = self::queryMany($q);

        $found = [];   // code => params
        $orders = [];
        $payouts = [];
        foreach ($rows as $key => $list) {
            [$type, $k] = explode('|', $key);
            foreach ($list as [$id, $r]) {
                if ($type === 'f') {
                    $x = $finance[$k][4]($r);
                    if ($x !== null) {
                        $found[is_array($x) ? $x[0] : $x][] = is_array($x) ? $x[1] : [];
                    }
                } elseif ($type === 'o') {
                    $s = (string)($r['status'] ?? '');
                    if ($s !== '' && !in_array($s, self::FINISHED, true)) {
                        $orders[self::ORDERS[$k][0] . $id] = true;
                    }
                } elseif ($type === 'p' && self::payoutOpen($r)) {
                    $payouts[self::PAYOUTS[$k][0] . $id] = true;
                } elseif ($key === 'd|drivers' && $id !== $uid) {
                    $found['has_drivers'] = [[]];
                } elseif ($key === 'd|workers') {
                    $found['has_workers'] = [[]];
                }
            }
        }
        $stores = array_column($rows['d|stores'], 0);
        if ($stores) {
            $sq = [];
            foreach (array_chunk($stores, 30) as $i => $chunk) {
                $sq["o$i"] = ['vendor_orders', ['vendorID', 'in', $chunk], 10000, ['status']];
                $sq["p$i"] = ['payouts', ['vendorID', 'in', $chunk], 5000, ['paymentStatus']];
                $sq["s$i"] = ['users', ['vendorID', 'in', $chunk], 300, ['role']];
            }
            foreach (self::queryMany($sq) as $key => $list) {
                foreach ($list as [$id, $r]) {
                    $s = (string)($r['status'] ?? '');
                    if ($key[0] === 'o' && $s !== '' && !in_array($s, self::FINISHED, true)) {
                        $orders['vendor_orders' . $id] = true;
                    } elseif ($key[0] === 'p' && self::payoutOpen($r)) {
                        $payouts['payouts' . $id] = true;
                    } elseif ($key[0] === 's' && $id !== $uid && in_array($r['role'] ?? '', ['employee', 'driver'], true)) {
                        $found['has_staff'] = [[]];
                    }
                }
            }
        }
        $wallet = round((float)($d['wallet_amount'] ?? 0), 2);
        if ($wallet > 0) {
            $found['wallet'] = [['amount' => $wallet]];
        } elseif ($wallet < 0) {
            $found['wallet_debt'] = [['amount' => abs($wallet)]];
        }
        if ($payouts) {
            $found['payouts'] = [['n' => count($payouts)]];
        }
        if ($orders) {
            $found['orders'] = [['n' => count($orders)]];
        }
        $out = [];
        foreach ($found as $code => $all) {
            foreach ($all as $params) {
                $text = trans('lang.del_' . $code, $params);
                $out[$code . $text] = ['code' => $code, 'text' => $text];
            }
        }
        return array_values($out);
    }

    private static function payoutOpen(array $r)
    {
        $s = (string)($r['paymentStatus'] ?? '');
        return $s !== '' && !in_array($s, self::PAYOUT_DONE, true);
    }

    private static function amount($minor, $cur)
    {
        $dec = in_array($cur, self::ZERO_DECIMAL, true) ? 0 : 2;
        return number_format($minor / (10 ** $dec), $dec) . ' ' . $cur;
    }

    /* ------------------------------------------------------------ delete */

    /**
     * The sign-in first (so a failure can be tried again: the profile still
     * says who owns it), then what the account leaves open, then the profile.
     */
    public static function delete($uid, array $profile = null)
    {
        (new FirebaseAccounts())->deleteSignIn($uid);
        if (!$profile) {
            return;
        }
        if ($profile['collection'] === 'users') {
            $rows = self::queryMany(['stores' => ['vendors', ['author', '==', $uid], 60, ['title']], 'services' => ['providers_services', ['author', '==', $uid], 500, ['publish']]]);
            foreach ($rows['stores'] as [$id]) {
                self::patch('vendors/' . $id, ['reststatus' => false, 'ownerDeleted' => true]);
            }
            foreach ($rows['services'] as [$id]) {
                self::patch('providers_services/' . $id, ['publish' => false, 'ownerDeleted' => true]);
            }
        }
        $r = self::http()->delete(self::base() . '/' . $profile['collection'] . '/' . rawurlencode($uid));
        if (!$r->successful()) {
            throw new \RuntimeException('The profile could not be deleted (' . $r->status() . ')');
        }
    }
}
