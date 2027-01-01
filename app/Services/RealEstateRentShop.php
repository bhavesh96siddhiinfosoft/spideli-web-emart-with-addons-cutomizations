<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Spideli Real Estate RE5, WEBSITE step (client's answers 10 Dec D11 / D12; user 10 Dec D21-D25; admin
 * App\Helpers\RealEstateRent): the tenant's side of a lease.
 *
 *  - leases($uid) / lease($id, $uid): the leases where the signed-in customer is the tenant (re_leases.tenantId) and their
 *    monthly rents (re_rents/{leaseId}_{yyyy-mm}, created by the admin's daily job);
 *  - answer(): the tenant accepts (active; the published property becomes "rented") or refuses a lease waiting for them;
 *  - rentCheckout() / rentComplete(): pays a due or late rent by Spideli wallet or the region's #92 gateways (flow
 *    "realestate_rent", checkout re_rent_checkouts/{rrc_...}); the rent is SPLIT AT ONCE (D21) in ONE Firestore
 *    transaction: the tenant's wallet debit (wallet only), Spideli's commission kept (D5: the managing agency's own rate,
 *    else the Real Estate section's), the agency's management fee (the running mandate's feePercent) to the agency owner's
 *    wallet, the rest to the property owner's wallet (an agency's own property: the rest to the agency), the wallet lines
 *    wallet/{rentId}_t|_a|_o (fixed ids: never twice), the rent "paid" with its split, the checkout "completed";
 *  - declare(): a rent paid OUTSIDE Spideli is declared by the tenant with a proof (photo / PDF), "declared" until the
 *    agency or the owner confirms it (D23; the commission is then owed by the manager, D25).
 * The deposit is only recorded on the lease (D22): nothing is paid for it here.
 */
class RealEstateRentShop extends RealEstateEstimate
{
    const FLOW = 'realestate_rent';
    const CHECKOUT_ID = '/^rrc_[0-9]+_[a-z0-9]{10}$/';
    const PROOF = '#^https://firebasestorage\.googleapis\.com/[^\s"<>]+$#';
    const LEASE_STATUSES = ['pending', 'active', 'refused', 'ended', 'cancelled'];
    const RENT_STATUSES = ['due', 'late', 'declared', 'paid'];
    const UNPAID = ['due', 'late'];
    const RUNNING_MANDATE = ['active', 'ending'];

    public static function leaseState(array $l)
    {
        return in_array($l['status'] ?? '', self::LEASE_STATUSES, true) ? $l['status'] : 'pending';
    }

    public static function rentState(array $r)
    {
        return in_array($r['status'] ?? '', self::RENT_STATUSES, true) ? $r['status'] : 'due';
    }

    /* ------------------------------------------------------------ reading */

    /**
     * The tenant's leases, waiting ones first, then the latest: [id => lease + ['rents' => [...], 'currencyData' => [...],
     * 'unpaid' => n, 'late' => n]].
     */
    public static function leases($tenantId)
    {
        if (!preg_match(self::DOC, (string)$tenantId)) {
            return [];
        }
        $leases = EventShop::query('re_leases', ['tenantId' => (string)$tenantId], 200);
        $rents = EventShop::query('re_rents', ['tenantId' => (string)$tenantId], 2000);
        $cur = [];
        foreach ($leases as $id => &$l) {
            $l['id'] = $id;
            $l['rents'] = [];
            $l['unpaid'] = $l['late'] = 0;
            $rid = (string)($l['regionId'] ?? '');
            if (!isset($cur[$rid])) {
                $cur[$rid] = self::regionCurrency($rid)[1];
            }
            $l['currencyData'] = $cur[$rid];
        }
        unset($l);
        foreach ($rents as $rid => $r) {
            $lid = (string)($r['leaseId'] ?? '');
            if (isset($leases[$lid])) {
                $leases[$lid]['rents'][$rid] = $r + ['id' => $rid];
                $st = self::rentState($r);
                $leases[$lid]['unpaid'] += in_array($st, self::UNPAID, true) ? 1 : 0;
                $leases[$lid]['late'] += $st === 'late' ? 1 : 0;
            }
        }
        foreach ($leases as &$l) {
            uasort($l['rents'], function ($a, $b) { return strcmp((string)($b['period'] ?? ''), (string)($a['period'] ?? '')); });
        }
        unset($l);
        uasort($leases, function ($a, $b) {
            return ((int)(self::leaseState($b) === 'pending')) <=> ((int)(self::leaseState($a) === 'pending'))
                ?: self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null);
        });
        return $leases;
    }

    /** One lease of the tenant, with its rents, or a RuntimeException. */
    public static function lease($id, $tenantId)
    {
        $all = preg_match(self::DOC, (string)$id) ? self::leases($tenantId) : [];
        if (!isset($all[$id])) {
            throw new \RuntimeException(trans('lang.re_rent_unknown_lease'));
        }
        return $all[$id];
    }

    /**
     * A rent's due day as the tenant reads it ("05 Jan 2027"): its month and the lease's due day, so it does not depend on a
     * time zone (the admin's job stores dueDate at midnight of the admin panel's zone).
     */
    public static function dueText(array $rent, array $lease)
    {
        $day = is_numeric($lease['dueDay'] ?? null) ? max(1, min(28, (int)$lease['dueDay'])) : 1;
        $d = preg_match('/^\d{4}-\d{2}$/', (string)($rent['period'] ?? '')) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $rent['period'] . '-' . sprintf('%02d', $day)) : false;
        return $d ? $d->format('d M Y') : '';
    }

    protected static function ts($v)
    {
        return $v instanceof \DateTimeInterface ? $v->getTimestamp() : 0;
    }

    /* ------------------------------------------------------------ the transaction helper */

    /**
     * Runs $fn($read, $tx) in a Firestore transaction; $read(paths) returns [path => fields|null]. $fn returns
     * ['writes' => [...], 'result' => x]; no writes = rolled back. Retries a contention twice.
     */
    protected static function transact(callable $fn)
    {
        $http = self::http();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                throw new \RuntimeException(trans('lang.re_rent_failed'));
            }
            $read = function (array $paths) use ($http, $tx) {
                $out = array_fill_keys($paths, null);
                $rows = $http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => array_map([self::class, 'name'], $paths)])->json();
                foreach ((array)$rows as $row) {
                    if (isset($row['found'])) {
                        $out[substr($row['found']['name'], strlen(self::name('')))] = self::fields($row['found']);
                    }
                }
                return $out;
            };
            try {
                $res = $fn($read);
            } catch (\Throwable $e) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                throw $e;
            }
            if (empty($res['writes'])) {
                $http->post(self::base() . ':rollback', ['transaction' => $tx]);
                return $res['result'] ?? null;
            }
            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => $res['writes']]);
            if ($r->successful()) {
                return $res['result'] ?? null;
            }
            if ($r->status() !== 409 && $r->status() !== 400) {
                break;
            }
        }
        throw new \RuntimeException(trans('lang.re_rent_failed'));
    }

    /** An update of some fields (with server time stamps), on an existing document. */
    protected static function update($path, array $fields, array $stamps = [])
    {
        return ['update' => ['name' => self::name($path), 'fields' => array_map([self::class, 'encode'], $fields)],
            'updateMask' => ['fieldPaths' => array_values(array_merge(array_keys($fields)))], 'currentDocument' => ['exists' => true],
            'updateTransforms' => array_map(function ($f) { return ['fieldPath' => $f, 'setToServerValue' => 'REQUEST_TIME']; }, $stamps)];
    }

    /** A new document (fails if it exists: money lines cannot be written twice). */
    protected static function create($path, array $fields, array $stamps = [])
    {
        return ['update' => ['name' => self::name($path), 'fields' => array_map([self::class, 'encode'], $fields)], 'currentDocument' => ['exists' => false],
            'updateTransforms' => array_map(function ($f) { return ['fieldPath' => $f, 'setToServerValue' => 'REQUEST_TIME']; }, $stamps)];
    }

    /* ------------------------------------------------------------ accept / refuse */

    /** The tenant accepts or refuses a lease waiting for them. Returns the new status, or a RuntimeException. */
    public static function answer($id, $tenantId, $accept)
    {
        if (!preg_match(self::DOC, (string)$id)) {
            throw new \RuntimeException(trans('lang.re_rent_unknown_lease'));
        }
        return self::transact(function ($read) use ($id, $tenantId, $accept) {
            $l = $read(['re_leases/' . $id])['re_leases/' . $id];
            if (!$l || (string)($l['tenantId'] ?? '') !== (string)$tenantId) {
                throw new \RuntimeException(trans('lang.re_rent_unknown_lease'));
            }
            if (self::leaseState($l) !== 'pending') {
                throw new \RuntimeException(trans('lang.re_rent_lease_answered'));
            }
            $status = $accept ? 'active' : 'refused';
            $writes = [self::update('re_leases/' . $id, ['status' => $status], [$accept ? 'acceptedAt' : 'refusedAt', 'updatedAt'])];
            $pid = (string)($l['propertyId'] ?? '');
            if ($accept && preg_match(self::DOC, $pid)) {
                $p = $read(['re_properties/' . $pid])['re_properties/' . $pid];
                if ($p && ($p['status'] ?? '') === 'published') {   // R8: the property is "Rented" (and leaves the listings)
                    $writes[] = self::update('re_properties/' . $pid, ['status' => 'rented', 'leaseId' => $id], ['rentedAt', 'updatedAt']);
                }
            }
            return ['writes' => $writes, 'result' => $status];
        });
    }

    /* ------------------------------------------------------------ paying a rent */

    /** A rent the tenant may pay now: [rent, lease, amount, currency, currencyData, regionId], or a RuntimeException. */
    public static function payable($rentId, $tenantId)
    {
        $r = preg_match(self::DOC, (string)$rentId) ? self::get('re_rents/' . $rentId) : null;
        if (!$r || (string)($r['tenantId'] ?? '') !== (string)$tenantId) {
            throw new \RuntimeException(trans('lang.re_rent_unknown'));
        }
        if (!in_array(self::rentState($r), self::UNPAID, true)) {
            throw new \RuntimeException(trans('lang.re_rent_not_payable'));
        }
        $l = preg_match(self::DOC, (string)($r['leaseId'] ?? '')) ? self::get('re_leases/' . $r['leaseId']) : null;
        if (!$l || (string)($l['tenantId'] ?? '') !== (string)$tenantId || !in_array(self::leaseState($l), ['active', 'ended'], true)) {
            throw new \RuntimeException(trans('lang.re_rent_not_payable'));
        }
        $regionId = (string)($l['regionId'] ?? '');
        [$code, $cur] = self::regionCurrency($regionId);
        $currency = strtoupper((string)($r['currency'] ?? ''));
        if ($code === '' || $code !== $currency || !is_numeric($r['amount'] ?? null) || (float)$r['amount'] <= 0) {
            throw new \RuntimeException(trans('lang.re_rent_not_payable'));
        }
        $r['id'] = $rentId;
        $l['id'] = (string)$r['leaseId'];
        return ['rent' => $r, 'lease' => $l, 'amount' => round((float)$r['amount'], self::decimals($code)), 'currency' => $code, 'currencyData' => $cur, 'regionId' => $regionId];
    }

    /** Opens a checkout. Returns ['checkoutId', 'redirect' => url|null]; by wallet the caller completes it at once. */
    public static function rentCheckout($rentId, $tenantId, $method)
    {
        $offer = self::payable($rentId, $tenantId);
        $methods = self::methods($offer);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $customer = self::get('users/' . $tenantId);
        if (!$customer) {
            throw new \RuntimeException(trans('lang.re_rent_unknown'));
        }
        $ms = (int)floor(microtime(true) * 1000);
        $id = 'rrc_' . $ms . '_' . self::random(10);
        $doc = ['id' => $id, 'rentId' => (string)$rentId, 'leaseId' => (string)$offer['lease']['id'], 'customerId' => (string)$tenantId, 'method' => $method,
            'amount' => self::money($offer['amount'], self::decimals($offer['currency'])), 'currency' => $offer['currency'], 'regionId' => $offer['regionId'],
            'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website'];
        $r = self::http()->post(self::base() . '/re_rent_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.re_rent_failed'));
        }
        if ($method === 'wallet') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? '')),
            'email' => (string)($customer['email'] ?? ''), 'phone' => (string)($customer['phoneNumber'] ?? '')];
        $ok = route('re.rent.done', $id);
        $ko = route('re.rent.failed', $id);
        $reason = 'Spideli rent ' . (string)($offer['rent']['period'] ?? '') . ': ' . mb_substr((string)($offer['lease']['propertyTitle'] ?? ''), 0, 50);
        $amount = $offer['amount'];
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

    /** The checkout, for its own customer only, or a RuntimeException. */
    public static function loadRent($id, $tenantId)
    {
        if (!preg_match(self::CHECKOUT_ID, (string)$id)) {
            throw new \RuntimeException(trans('lang.re_rent_unknown'));
        }
        $c = self::get('re_rent_checkouts/' . $id);
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$tenantId) {
            throw new \RuntimeException(trans('lang.re_rent_unknown'));
        }
        return $c;
    }

    /** The gateway's proof for this checkout (its success-page token), or false. */
    public static function rentProof($gateway, array $query)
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

    /**
     * D21: who gets what of a rent. $agency / $mandate may be null. Returns ['commission', 'agencyShare', 'ownerShare', 'rate',
     * 'feePercent', 'agencyPaid' (bool: the agency is paid), 'ownerPaid'] or a RuntimeException when nobody can be paid.
     *  - an owner's property managed by an agency under a running mandate: commission (the agency's rate, else the section's),
     *    the mandate's fee % to the agency, the rest to the owner;
     *  - an owner's property without a running mandate: commission (the section's rate), the rest to the owner;
     *  - an agency's own property (no owner): commission (the agency's rate, else the section's), the rest to the agency.
     */
    public static function split($amount, array $lease, array $agency = null, array $mandate = null, array $section = null, $currency = '')
    {
        $d = self::decimals($currency);
        $hasOwner = preg_match(self::DOC, (string)($lease['ownerId'] ?? '')) === 1;
        $agencyId = (string)($lease['agencyId'] ?? '');
        $running = $agency && $mandate && $agencyId !== '' && in_array($mandate['status'] ?? '', self::RUNNING_MANDATE, true)
            && (string)($mandate['agencyId'] ?? '') === $agencyId && (string)($mandate['propertyId'] ?? '') === (string)($lease['propertyId'] ?? '');
        if (!$hasOwner && !($agency && $agencyId !== '')) {
            throw new \RuntimeException(trans('lang.re_rent_no_payee'));
        }
        $agencyInvolved = $hasOwner ? $running : true;
        $rate = self::rate($agencyInvolved ? $agency : [], $section);
        $commission = self::commissionOn($rate, $amount, $currency);
        $fee = 0.0;
        $feePercent = null;
        if ($hasOwner && $running && is_numeric($mandate['feePercent'] ?? null)) {
            $feePercent = max(0.0, min(100.0, (float)$mandate['feePercent']));
            $fee = min(round($amount * $feePercent / 100, $d), round($amount - $commission, $d));
        }
        $rest = round($amount - $commission - $fee, $d);
        return $hasOwner
            ? ['commission' => $commission, 'agencyShare' => $fee, 'ownerShare' => $rest, 'rate' => $rate, 'feePercent' => $feePercent, 'agencyPaid' => $fee > 0, 'ownerPaid' => $rest > 0]
            : ['commission' => $commission, 'agencyShare' => $rest, 'ownerShare' => 0.0, 'rate' => $rate, 'feePercent' => null, 'agencyPaid' => $rest > 0, 'ownerPaid' => false];
    }

    /**
     * Completes a checkout once, in one Firestore transaction (see the class comment). $paid is the gateway's confirmed
     * payment (null for a wallet checkout). Returns the checkout as completed (with the period and the property).
     */
    public static function rentComplete($id, $tenantId, array $paid = null)
    {
        $c = self::loadRent($id, $tenantId);
        if (($c['status'] ?? '') === 'completed') {
            return $c;
        }
        $cur = (string)$c['currency'];
        $d = self::decimals($cur);
        $amount = round((float)$c['amount'], $d);
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $amount) > 0.001) {
                Log::warning('Real Estate rent: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.re_rent_expired'));
        }
        $rentId = (string)$c['rentId'];
        $reference = (string)($paid['reference'] ?? '');
        // D26: the repairs of this property that may be waiting (re-read and checked inside the transaction)
        $before = self::get('re_rents/' . $rentId) ?: [];
        $repairIds = preg_match(self::DOC, (string)($before['propertyId'] ?? '')) ? array_keys(EventShop::query('re_repairs', ['propertyId' => (string)$before['propertyId']], 500)) : [];
        return self::transact(function ($read) use ($id, $c, $tenantId, $rentId, $cur, $d, $amount, $byWallet, $reference, $repairIds) {
            $docs = $read(['re_rent_checkouts/' . $id, 're_rents/' . $rentId, 're_leases/' . $c['leaseId'], 'users/' . $tenantId]);
            $now = $docs['re_rent_checkouts/' . $id];
            if (!$now) {
                throw new \RuntimeException(trans('lang.re_rent_unknown'));
            }
            if (($now['status'] ?? '') === 'completed') {
                return ['writes' => [], 'result' => $now];   // a second return: already done
            }
            $rent = $docs['re_rents/' . $rentId];
            $lease = $docs['re_leases/' . $c['leaseId']];
            if (!$rent || !$lease || (string)($rent['tenantId'] ?? '') !== (string)$tenantId || !in_array(self::rentState($rent), self::UNPAID, true)
                || abs((float)($rent['amount'] ?? -1) - $amount) > 0.001 || strtoupper((string)($rent['currency'] ?? '')) !== $cur) {
                throw new \RuntimeException(trans('lang.re_rent_not_payable'));   // paid, declared or changed meanwhile
            }
            $agencyId = (string)($lease['agencyId'] ?? '');
            $more = [];
            if (preg_match(self::DOC, $agencyId)) {
                $more[] = 're_agencies/' . $agencyId;
            }
            if (preg_match(self::DOC, (string)($lease['mandateId'] ?? ''))) {
                $more[] = 're_mandates/' . $lease['mandateId'];
            }
            if (preg_match(self::DOC, (string)($lease['sectionId'] ?? ''))) {
                $more[] = 'sections/' . $lease['sectionId'];
            }
            $x = $more ? $read($more) : [];
            $agency = $x['re_agencies/' . $agencyId] ?? null;
            $mandate = $x['re_mandates/' . ($lease['mandateId'] ?? '')] ?? null;
            $section = $x['sections/' . ($lease['sectionId'] ?? '')] ?? null;
            $s = self::split($amount, $lease, $agency, $mandate, $section, $cur);

            // D26 (user, 10 Dec): approved repairs the agency paid are taken from the owner's share and paid to the agency
            $repairs = [];
            if ($s['ownerPaid'] && $repairIds && preg_match(self::DOC, $agencyId) && preg_match(self::DOC, (string)($rent['ownerId'] ?? ''))) {
                $waiting = [];
                foreach ($read(array_map(function ($x) { return 're_repairs/' . $x; }, $repairIds)) as $path => $r) {
                    if ($r && ($r['status'] ?? '') === 'approved' && (float)($r['remaining'] ?? 0) > 0 && (string)($r['agencyId'] ?? '') === $agencyId
                        && (string)($r['ownerId'] ?? '') === (string)$rent['ownerId'] && (string)($r['propertyId'] ?? '') === (string)($rent['propertyId'] ?? '')) {
                        $waiting[] = $r + ['id' => substr($path, strlen('re_repairs/'))];
                    }
                }
                usort($waiting, function ($x, $y) { return self::ts($x['approvedAt'] ?? null) <=> self::ts($y['approvedAt'] ?? null) ?: strcmp($x['id'], $y['id']); });
                $left = $s['ownerShare'];
                foreach ($waiting as $r) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = round(min((float)$r['remaining'], $left), $d);
                    if ($take > 0) {
                        $repairs[] = [$r, $take];
                        $left = round($left - $take, $d);
                    }
                }
            }
            $repairTotal = round(array_sum(array_map(function ($x) { return $x[1]; }, $repairs)), $d);
            $ownerShare = round($s['ownerShare'] - $repairTotal, $d);

            // what each person is paid: [uid => [role, [[suffix, amount, note], ...]]]
            $pay = [];
            $period = (string)($rent['period'] ?? '');
            if ($s['agencyPaid'] || $repairTotal > 0) {
                $holder = (string)($agency['authorId'] ?? '');
                $lines = [];
                if ($s['agencyPaid']) {
                    $lines[] = ['a', $s['agencyShare'], ($s['ownerPaid'] ? 'Real Estate rent management fee ' : 'Real Estate rent ') . $period];
                }
                if ($repairTotal > 0) {
                    $lines[] = ['r', $repairTotal, 'Real Estate repair reimbursement ' . $period];
                }
                $pay[$holder] = ['agency', $lines];
            }
            if ($ownerShare > 0) {
                $pay[(string)$lease['ownerId']] = ['owner', [['o', $ownerShare, 'Real Estate rent ' . $period]]];
            }
            $uids = array_values(array_filter(array_keys($pay), function ($u) { return preg_match(self::DOC, (string)$u); }));
            $users = $uids ? $read(array_map(function ($u) { return 'users/' . $u; }, $uids)) : [];
            $writes = [];
            $tenant = $docs['users/' . $tenantId];
            if (!$tenant) {
                throw new \RuntimeException(trans('lang.re_rent_unknown'));
            }
            if ($byWallet) {
                $balance = self::number($tenant['wallet_amount'] ?? 0);
                if ($balance + 0.0001 < $amount) {
                    throw new \RuntimeException(trans('lang.re_rent_insufficient'));
                }
                $writes[] = self::setField('users/' . $tenantId, 'wallet_amount', self::money($balance - $amount, $d));
                $writes[] = self::create('wallet/' . $rentId . '_t', ['id' => $rentId . '_t', 'user_id' => (string)$tenantId, 'amount' => self::money($amount, $d),
                    'isTopUp' => false, 'note' => 'Real Estate rent ' . $period, 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'user', 'serviceType' => RealEstateShop::FLAG, 'order_id' => $rentId], ['date']);
            }
            foreach ($pay as $uid => [$who, $lines]) {
                $uid = (string)$uid;
                $u = $users['users/' . $uid] ?? null;
                if (!$u || $uid === (string)$tenantId || ($who === 'agency' && ($u['role'] ?? '') !== 'agency')) {
                    throw new \RuntimeException(trans('lang.re_rent_no_payee'));
                }
                $total = round(array_sum(array_map(function ($l) { return $l[1]; }, $lines)), $d);
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money(self::number($u['wallet_amount'] ?? 0) + $total, $d));
                foreach ($lines as [$suffix, $share, $note]) {
                    $writes[] = self::create('wallet/' . $rentId . '_' . $suffix, ['id' => $rentId . '_' . $suffix, 'user_id' => $uid, 'amount' => self::money($share, $d),
                        'isTopUp' => true, 'note' => $note, 'payment_method' => 'Real Estate rent', 'payment_status' => 'success',
                        'transactionUser' => $who === 'agency' ? 'agency' : 'driver', 'serviceType' => RealEstateShop::FLAG, 'order_id' => $rentId], ['date']);
                }
            }
            $now2 = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $repairLines = [];
            foreach ($repairs as [$r, $take]) {
                $remaining = round(max(0.0, (float)$r['remaining'] - $take), $d);
                $ded = is_array($r['deductions'] ?? null) ? array_values($r['deductions']) : [];
                $ded[] = ['rentId' => $rentId, 'period' => $period, 'amount' => self::money($take, $d), 'via' => 'spideli', 'at' => $now2];
                $writes[] = self::update('re_repairs/' . $r['id'], ['remaining' => self::money($remaining, $d), 'deductions' => $ded, 'status' => $remaining > 0 ? 'approved' : 'settled']
                    + ($remaining > 0 ? [] : ['settledAt' => $now2]), ['updatedAt']);
                $repairLines[] = ['repairId' => $r['id'], 'title' => (string)($r['title'] ?? ''), 'amount' => self::money($take, $d), 'via' => 'spideli'];
            }
            $method = (string)$c['method'];
            $writes[] = self::update('re_rents/' . $rentId, ['status' => 'paid', 'paidVia' => 'spideli', 'paymentMethod' => $method, 'paymentReference' => $reference,
                'checkoutId' => $id, 'split' => ['commission' => self::money($s['commission'], $d), 'agencyShare' => self::money($s['agencyShare'], $d),
                    'ownerShare' => self::money($ownerShare, $d), 'rate' => ['type' => $s['rate']['type'], 'commission' => $s['rate']['commission']],
                    'feePercent' => $s['feePercent'], 'repairs' => self::money($repairTotal, $d)]] + ($repairLines ? ['repairs' => $repairLines] : []), ['paidAt', 'updatedAt']);
            $writes[] = self::update('re_rent_checkouts/' . $id, ['status' => 'completed', 'paymentReference' => $reference], ['completedAt']);
            return ['writes' => $writes, 'result' => array_merge($now, ['status' => 'completed', 'period' => (string)($rent['period'] ?? ''),
                'propertyTitle' => (string)($rent['propertyTitle'] ?? $lease['propertyTitle'] ?? '')])];
        });
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not completed here). */
    public static function failRent($id, $tenantId, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadRent($id, $tenantId);
            if (!in_array($c['status'] ?? '', ['completed', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('re_rent_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Real Estate rent checkout not marked failed: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------ paid outside (D11 +, D23) */

    /** The declaration form: [fields, errors]. */
    public static function declaration(array $in)
    {
        $e = [];
        $method = mb_substr(trim((string)($in['method'] ?? '')), 0, 60);
        $reference = mb_substr(trim((string)($in['reference'] ?? '')), 0, 100);
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 500);
        $proof = trim((string)($in['proof'] ?? ''));
        if ($method === '') {
            $e[] = trans('lang.re_rent_err_method');
        }
        $tz = new \DateTimeZone(config('app.timezone'));
        $on = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($in['paidOn'] ?? ''), $tz);
        if (!$on || $on->format('Y-m-d') !== (string)($in['paidOn'] ?? '') || $on > new \DateTimeImmutable('now', $tz) || $on < new \DateTimeImmutable('-2 years', $tz)) {
            $e[] = trans('lang.re_rent_err_date');
        }
        if ($proof === '' || strlen($proof) > 1000 || !preg_match(self::PROOF, $proof)) {
            $e[] = trans('lang.re_rent_err_proof');
        }
        return [['paymentMethod' => $method, 'paymentReference' => $reference, 'declarationNote' => $note, 'paidOn' => $on ? $on->format('Y-m-d') : '',
            'proof' => ['url' => $proof]], $e];
    }

    /** The tenant declares a due / late rent paid outside Spideli, with a proof: "declared" until the manager answers. */
    public static function declare($rentId, $tenantId, array $fields)
    {
        if (!preg_match(self::DOC, (string)$rentId)) {
            throw new \RuntimeException(trans('lang.re_rent_unknown'));
        }
        return self::transact(function ($read) use ($rentId, $tenantId, $fields) {
            $r = $read(['re_rents/' . $rentId])['re_rents/' . $rentId];
            if (!$r || (string)($r['tenantId'] ?? '') !== (string)$tenantId) {
                throw new \RuntimeException(trans('lang.re_rent_unknown'));
            }
            if (!in_array(self::rentState($r), self::UNPAID, true)) {
                throw new \RuntimeException(trans('lang.re_rent_not_payable'));
            }
            return ['writes' => [self::update('re_rents/' . $rentId, $fields + ['status' => 'declared', 'declaredBy' => 'tenant', 'rejectReason' => ''],
                ['declaredAt', 'updatedAt'])], 'result' => true];
        });
    }

    /* ------------------------------------------------------------ repairs and complaints (RE5, R11) */

    const TICKET_ID = '/^rtk_[0-9]+_[a-z0-9]{10}$/';
    const TICKET_KINDS = ['repair', 'complaint'];
    const TICKET_STATUSES = ['open', 'in_progress', 'solved', 'closed'];
    const TICKET_PHOTOS = 6;
    const MESSAGE_PHOTOS = 4;

    public static function ticketState(array $t)
    {
        return in_array($t['status'] ?? '', self::TICKET_STATUSES, true) ? $t['status'] : 'open';
    }

    /** The tenant's reports (of one lease when given), open ones first, then the newest: [id => ticket]. */
    public static function tickets($tenantId, $leaseId = null)
    {
        if (!preg_match(self::DOC, (string)$tenantId)) {
            return [];
        }
        $rows = EventShop::query('re_tickets', ['tenantId' => (string)$tenantId], 500);
        if ($leaseId !== null) {
            $rows = array_filter($rows, function ($t) use ($leaseId) { return (string)($t['leaseId'] ?? '') === (string)$leaseId; });
        }
        uasort($rows, function ($a, $b) {
            $oa = (int)in_array(self::ticketState($a), ['open', 'in_progress'], true);
            $ob = (int)in_array(self::ticketState($b), ['open', 'in_progress'], true);
            return $ob <=> $oa ?: self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null);
        });
        return $rows;
    }

    /** One report of the tenant, or a RuntimeException. */
    public static function ticket($id, $tenantId)
    {
        $t = preg_match(self::TICKET_ID, (string)$id) ? self::get('re_tickets/' . $id) : null;
        if (!$t || (string)($t['tenantId'] ?? '') !== (string)$tenantId) {
            throw new \RuntimeException(trans('lang.re_tk_unknown'));
        }
        return $t + ['id' => $id];
    }

    /** Storage photo links, checked: [links, error or null]. */
    protected static function photos($list, $max)
    {
        $out = [];
        $err = null;
        foreach ((array)$list as $u) {
            if (!is_string($u) || $u === '') {
                continue;
            }
            if (strlen($u) > 1000 || !preg_match(self::PROOF, $u)) {
                $err = trans('lang.re_tk_err_photo');
                continue;
            }
            if (!in_array($u, $out, true)) {
                $out[] = $u;
            }
        }
        if (count($out) > $max) {
            $err = trans('lang.re_tk_err_photos_max', ['n' => $max]);
        }
        return [array_slice($out, 0, $max), $err];
    }

    /** The report form: [fields, errors]. */
    public static function ticketForm(array $in)
    {
        $e = [];
        $kind = in_array($in['kind'] ?? '', self::TICKET_KINDS, true) ? $in['kind'] : '';
        if ($kind === '') {
            $e[] = trans('lang.re_tk_err_kind');
        }
        $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 120);
        if ($title === '') {
            $e[] = trans('lang.re_tk_err_title');
        }
        $desc = mb_substr(trim((string)($in['description'] ?? '')), 0, 2000);
        if ($desc === '') {
            $e[] = trans('lang.re_tk_err_description');
        }
        [$photos, $pe] = self::photos($in['photos'] ?? [], self::TICKET_PHOTOS);
        if ($pe) {
            $e[] = $pe;
        }
        return [['kind' => $kind, 'title' => $title, 'description' => $desc, 'photos' => $photos, 'urgency' => ($in['urgency'] ?? '') === 'urgent' ? 'urgent' : 'normal'], $e];
    }

    /** The tenant reports a repair or a complaint on an active lease of theirs. Returns the ticket id. */
    public static function createTicket($tenantId, $leaseId, array $f)
    {
        if (!preg_match(self::DOC, (string)$leaseId)) {
            throw new \RuntimeException(trans('lang.re_rent_unknown_lease'));
        }
        $id = 'rtk_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        return self::transact(function ($read) use ($tenantId, $leaseId, $f, $id) {
            $docs = $read(['re_leases/' . $leaseId, 'users/' . $tenantId]);
            $l = $docs['re_leases/' . $leaseId];
            if (!$l || (string)($l['tenantId'] ?? '') !== (string)$tenantId) {
                throw new \RuntimeException(trans('lang.re_rent_unknown_lease'));
            }
            if (self::leaseState($l) !== 'active') {
                throw new \RuntimeException(trans('lang.re_tk_err_lease'));
            }
            $u = $docs['users/' . $tenantId] ?: [];
            return ['result' => $id, 'writes' => [self::create('re_tickets/' . $id, $f + [
                'id' => $id, 'leaseId' => (string)$leaseId, 'propertyId' => (string)($l['propertyId'] ?? ''), 'propertyTitle' => (string)($l['propertyTitle'] ?? ''),
                'tenantId' => (string)$tenantId, 'tenantName' => mb_substr(trim(($u['firstName'] ?? '') . ' ' . ($u['lastName'] ?? '')), 0, 120),
                'ownerId' => (string)($l['ownerId'] ?? ''), 'agencyId' => (string)($l['agencyId'] ?? ''), 'sectionId' => (string)($l['sectionId'] ?? ''),
                'regionId' => (string)($l['regionId'] ?? ''), 'status' => 'open', 'messages' => [], 'repairId' => '', 'source' => 'website',
            ], ['createdAt', 'updatedAt'])]];
        });
    }

    /**
     * The tenant writes in the thread (text and / or photos); a "solved" report goes back to "open". A closed one takes no
     * more messages. Returns true; RuntimeException otherwise.
     */
    public static function reply($tenantId, $id, $text, $photos)
    {
        $text = mb_substr(trim((string)$text), 0, 2000);
        [$photos, $pe] = self::photos($photos, self::MESSAGE_PHOTOS);
        if ($pe) {
            throw new \RuntimeException($pe);
        }
        if ($text === '' && !$photos) {
            throw new \RuntimeException(trans('lang.re_tk_err_message'));
        }
        $t = self::ticket($id, $tenantId);
        return self::transact(function ($read) use ($tenantId, $id, $text, $photos) {
            $docs = $read(['re_tickets/' . $id, 'users/' . $tenantId]);
            $t = $docs['re_tickets/' . $id];
            if (!$t || (string)($t['tenantId'] ?? '') !== (string)$tenantId) {
                throw new \RuntimeException(trans('lang.re_tk_unknown'));
            }
            if (self::ticketState($t) === 'closed') {
                throw new \RuntimeException(trans('lang.re_tk_err_closed'));
            }
            $u = $docs['users/' . $tenantId] ?: [];
            $m = is_array($t['messages'] ?? null) ? array_values($t['messages']) : [];
            $m[] = ['at' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), 'by' => 'tenant', 'name' => trim((string)($u['firstName'] ?? '')), 'text' => $text, 'photos' => $photos];
            return ['result' => true, 'writes' => [self::update('re_tickets/' . $id, ['messages' => $m] + (self::ticketState($t) === 'solved' ? ['status' => 'open'] : []), ['updatedAt'])]];
        });
    }

    /** The tenant closes their report (nothing more to do). */
    public static function closeTicket($tenantId, $id)
    {
        self::ticket($id, $tenantId);
        return self::transact(function ($read) use ($tenantId, $id) {
            $t = $read(['re_tickets/' . $id])['re_tickets/' . $id];
            if (!$t || (string)($t['tenantId'] ?? '') !== (string)$tenantId) {
                throw new \RuntimeException(trans('lang.re_tk_unknown'));
            }
            if (self::ticketState($t) === 'closed') {
                throw new \RuntimeException(trans('lang.re_tk_err_closed'));
            }
            return ['result' => true, 'writes' => [self::update('re_tickets/' . $id, ['status' => 'closed', 'closedBy' => 'tenant'], ['closedAt', 'updatedAt'])]];
        });
    }
}
