<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * F100 (client point 100, answers 30 Dec; admin docs/RE-VISIT-FEES-PLAN.md V1-V8, P1-P7): the client's side of the Real
 * Estate visit fees. The Store panel wrote on a planned visit (re_requests, kind visit, status visit_planned):
 *   visitFee     {amount, currency, commission, commissionPercent, payeeType, payeeUid}
 *   visitPayment {status unpaid|paid|proof_sent|paid_outside|refunded, payBy, ...}
 * Here the client:
 *  - pays it to confirm the visit (V4): Spideli wallet or the region's gateways, through re_visit_checkouts/{rvc_...}
 *    (flow "realestate_visit_fee"); completeVisit() is ONE Firestore transaction: the client's wallet debited (wallet only),
 *    the payee's share credited at once (V2), visitPayment "paid"; if the visit can no longer be paid when a gateway
 *    confirms (cancelled, paid, refused meanwhile), the amount goes back to the client's wallet;
 *  - or sends a proof of an outside payment (V5): visitPayment "proof_sent" (the agency / owner accepts or refuses it);
 *  - cancels a planned visit (V7): paid through Spideli and 24 h or more before the visit = refunded in full (the payee's
 *    share taken back, P2), less than 24 h = nothing back; unpaid or paid outside = no money moves;
 *  - reports that the agency / owner did not come (V8, P4), within 72 h after the visit time: the admin decides.
 * Wallet lines have fixed ids: re_visit_{requestId}_c (client) / _p (payee) at payment; re_visit_refund_{requestId}_c / _p
 * at a refund (the same ids as the Store panel's and the admin's refunds: never refunded twice).
 */
class RealEstateVisitShop extends RealEstateRentShop
{
    const VISIT_FLOW = 'realestate_visit_fee';
    const VISIT_CHECKOUT_ID = '/^rvc_[0-9]+_[a-z0-9]{10}$/';
    const REQUEST = '/^[A-Za-z0-9_-]{1,64}$/';
    const CLIENT_REFUND_HOURS = 24;   // V7
    const REPORT_HOURS = 72;          // V8 / P4

    /* ------------------------------------------------------------ reading */

    public static function visitAt(array $r)
    {
        $v = $r['answer']['visitAt'] ?? null;
        return $v instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($v) : null;
    }

    public static function hasFee(array $r)
    {
        return ($r['kind'] ?? '') === 'visit' && is_numeric($r['visitFee']['amount'] ?? null) && (float)$r['visitFee']['amount'] > 0;
    }

    public static function payStatus(array $r)
    {
        $s = (string)($r['visitPayment']['status'] ?? 'unpaid');
        return in_array($s, ['unpaid', 'paid', 'proof_sent', 'paid_outside', 'refunded'], true) ? $s : 'unpaid';
    }

    /** The deadline to pay or send a proof (written by the Store panel). */
    public static function payBy(array $r)
    {
        $v = $r['visitPayment']['payBy'] ?? null;
        return $v instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($v) : null;
    }

    /** Whether the client may pay now (or send a proof): planned, with a fee, unpaid, before the deadline. */
    public static function canPay(array $r, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $by = self::payBy($r);
        return self::hasFee($r) && ($r['status'] ?? '') === 'visit_planned' && self::payStatus($r) === 'unpaid' && $by && $by > $now;
    }

    /** V7: what cancelling a planned visit does now: 'free' (nothing paid), 'refund', 'no_refund', 'outside', or null (cannot). */
    public static function cancelTerms(array $r, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (($r['kind'] ?? '') !== 'visit' || ($r['status'] ?? '') !== 'visit_planned') {
            return null;
        }
        $at = self::visitAt($r);
        if ($at && $at <= $now) {
            return null;   // the visit time is past: report a no-show instead
        }
        switch (self::hasFee($r) ? self::payStatus($r) : 'unpaid') {
            case 'paid':
                return $at && $at->getTimestamp() - $now->getTimestamp() >= self::CLIENT_REFUND_HOURS * 3600 ? 'refund' : 'no_refund';
            case 'paid_outside':
                return 'outside';
            default:
                return 'free';
        }
    }

    /** V8: whether the client may report now that nobody came. */
    public static function canReport(array $r, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $at = self::visitAt($r);
        return self::hasFee($r) && in_array(self::payStatus($r), ['paid', 'paid_outside'], true) && in_array($r['status'] ?? '', ['visit_planned', 'done'], true)
            && empty($r['visitReport']['at']) && $at && $at <= $now && $now->getTimestamp() - $at->getTimestamp() <= self::REPORT_HOURS * 3600;
    }

    /** The client's own visit request with a fee, or a RuntimeException. */
    public static function ownVisit($requestId, $customerId)
    {
        $r = preg_match(self::REQUEST, (string)$requestId) ? self::get('re_requests/' . $requestId) : null;
        if (!$r || (string)($r['clientId'] ?? '') !== (string)$customerId || ($r['kind'] ?? '') !== 'visit') {
            throw new \RuntimeException(trans('lang.re_request_unknown'));
        }
        return $r + ['id' => (string)$requestId];
    }

    /** What paying the fee of this visit costs now (amount, currency...), or a RuntimeException. */
    public static function visitOffer($requestId, $customerId)
    {
        $r = self::ownVisit($requestId, $customerId);
        if (!self::canPay($r)) {
            throw new \RuntimeException(trans('lang.re_visit_not_payable'));
        }
        $regionId = (string)($r['regionId'] ?? '');
        [$code, $cur] = self::regionCurrency($regionId);
        $currency = strtoupper((string)($r['visitFee']['currency'] ?? ''));
        if ($code === '' || $code !== $currency) {
            throw new \RuntimeException(trans('lang.re_visit_not_payable'));
        }
        $p = preg_match(self::REQUEST, (string)($r['propertyId'] ?? '')) ? (self::get('re_properties/' . $r['propertyId']) ?: []) : [];
        return ['request' => $r, 'property' => $p, 'amount' => round((float)$r['visitFee']['amount'], self::decimals($code)), 'currency' => $code,
            'currencyData' => $cur, 'regionId' => $regionId, 'payBy' => self::payBy($r), 'visitAt' => self::visitAt($r)];
    }

    /* ------------------------------------------------------------ paying */

    /**
     * Opens a checkout: ['checkoutId', 'redirect' => gateway url | null (wallet: complete it at once)]. $extra from the app
     * API (source "app", requestId, appPayKeyHash): an app checkout never starts the gateway here (/app-pay/{id} does).
     */
    public static function visitCheckout($requestId, $customerId, $method, array $extra = [])
    {
        $offer = self::visitOffer($requestId, $customerId);
        if (!isset(self::methods($offer)[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $customer = self::get('users/' . $customerId) ?: [];
        $id = 'rvc_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $doc = $extra + [
            'id' => $id, 'reRequestId' => (string)$requestId, 'customerId' => (string)$customerId, 'method' => $method,
            'amount' => $offer['amount'], 'currency' => $offer['currency'], 'regionId' => $offer['regionId'],
            'propertyTitle' => (string)($offer['property']['title'] ?? ''), 'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website',
        ];
        $r = self::http()->post(self::base() . '/re_visit_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.re_visit_pay_failed'));
        }
        if ($method === 'wallet' || ($doc['source'] ?? '') === 'app') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? '')), 'email' => (string)($customer['email'] ?? ''),
            'phone' => (string)($customer['phoneNumber'] ?? '')];
        return ['checkoutId' => $id, 'redirect' => self::startGateway($method, $offer['amount'], $offer['currency'], $doc['propertyTitle'], $who,
            route('re.visit.done', $id), route('re.visit.failed', $id))];
    }

    public static function startGateway($method, $amount, $currency, $title, array $who, $ok, $ko)
    {
        $reason = 'Spideli visit: ' . mb_substr((string)$title, 0, 60);
        switch ($method) {
            case 'mycoolpay': return MyCoolPay::start(self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'mypvit': return MyPVit::start(self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'sebpay_cm': return Sebpay::start('cm', self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'sebpay_gn': return Sebpay::start('gn', self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'wave': return Wave::start(self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'kratos': return KratosPay::start(self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
            case 'pispi': return PiSpi::start(self::VISIT_FLOW, $amount, $currency, $reason, $who, $ok, $ko);
        }
        throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
    }

    public static function loadVisitCheckout($id, $customerId)
    {
        $c = preg_match(self::VISIT_CHECKOUT_ID, (string)$id) ? self::get('re_visit_checkouts/' . $id) : null;
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$customerId) {
            throw new \RuntimeException(trans('lang.re_visit_checkout_unknown'));
        }
        return $c;
    }

    public static function visitProof($gateway, array $query)
    {
        switch ($gateway) {
            case 'mycoolpay': $p = MyCoolPay::confirmed($query['mycoolpay_token'] ?? null, self::VISIT_FLOW); break;
            case 'mypvit': $p = MyPVit::confirmed($query['mypvit_token'] ?? null, self::VISIT_FLOW); break;
            case 'sebpay_cm': case 'sebpay_gn': $p = Sebpay::confirmed($query['sebpay_token'] ?? null, self::VISIT_FLOW); break;
            case 'wave': $p = Wave::confirmed($query['wave_token'] ?? null, self::VISIT_FLOW); break;
            case 'kratos': $p = KratosPay::confirmed($query['kratos_token'] ?? null, self::VISIT_FLOW); break;
            case 'pispi': $p = PiSpi::confirmed($query['pispi_token'] ?? null, self::VISIT_FLOW); break;
            default: $p = false;
        }
        if (!is_array($p)) {
            return false;
        }
        $p['reference'] = (string)($p['reference'] ?? $p['transactionRef'] ?? '');
        return $p;
    }

    /** A write that changes only the given (dotted) fields of an existing document, the nested ones too. */
    protected static function patchWrite($path, array $dotted, array $stamps = [])
    {
        $nested = [];
        foreach ($dotted as $k => $v) {
            $ref = &$nested;
            $parts = explode('.', $k);
            foreach ($parts as $i => $p) {
                if ($i === count($parts) - 1) {
                    $ref[$p] = $v;
                } else {
                    $ref[$p] = isset($ref[$p]) && is_array($ref[$p]) ? $ref[$p] : [];
                    $ref = &$ref[$p];
                }
            }
            unset($ref);
        }
        return ['update' => ['name' => self::name($path), 'fields' => array_map([self::class, 'encode'], $nested)],
            'updateMask' => ['fieldPaths' => array_keys($dotted)], 'currentDocument' => ['exists' => true],
            'updateTransforms' => array_map(function ($f) { return ['fieldPath' => $f, 'setToServerValue' => 'REQUEST_TIME']; }, $stamps)];
    }

    /**
     * Completes a checkout once, in ONE transaction. $paid: the gateway's confirmed payment (null by wallet). Returns the
     * checkout as it ends: "completed", or "refunded_full" (paid at a gateway, but the visit could no longer be paid).
     */
    public static function completeVisit($id, $customerId, array $paid = null)
    {
        $c = self::loadVisitCheckout($id, $customerId);
        if (in_array($c['status'] ?? '', ['completed', 'refunded_full'], true)) {
            return $c;
        }
        $cur = (string)$c['currency'];
        $d = self::decimals($cur);
        $amount = round((float)$c['amount'], $d);
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $amount) > 0.001) {
                Log::warning('Real Estate visit fee: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - self::ts($c['createdAt'] ?? null) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.re_visit_checkout_expired'));
        }
        $reference = (string)($paid['reference'] ?? '');
        $rid = (string)$c['reRequestId'];
        return self::transact(function ($read) use ($id, $c, $rid, $cur, $d, $amount, $byWallet, $reference) {
            $docs = $read(['re_visit_checkouts/' . $id, 're_requests/' . $rid, 'users/' . $c['customerId']]);
            $now2 = $docs['re_visit_checkouts/' . $id];
            $r = $docs['re_requests/' . $rid];
            $client = $docs['users/' . $c['customerId']];
            if (!$now2 || !$client) {
                throw new \RuntimeException(trans('lang.re_visit_checkout_unknown'));
            }
            if (in_array($now2['status'] ?? '', ['completed', 'refunded_full'], true)) {
                return ['writes' => [], 'result' => $now2];
            }
            $balance = self::number($client['wallet_amount'] ?? 0);
            $line = ['payment_status' => 'success', 'serviceType' => RealEstateShop::FLAG];
            // the visit can still be paid? (a gateway payment may confirm after a deadline, a cancel or another payment)
            $payable = $r && (string)($r['clientId'] ?? '') === (string)$c['customerId'] && ($r['status'] ?? '') === 'visit_planned'
                && self::payStatus($r) === 'unpaid' && self::hasFee($r) && abs((float)$r['visitFee']['amount'] - $amount) < 0.001;
            if (!$payable) {
                if ($byWallet) {
                    throw new \RuntimeException(trans('lang.re_visit_not_payable'));
                }
                return ['result' => array_merge($now2, ['status' => 'refunded_full']), 'writes' => [
                    self::setField('users/' . $c['customerId'], 'wallet_amount', self::money($balance + $amount, $d)),
                    self::create('wallet/re_visit_rf_' . $id, $line + ['id' => 're_visit_rf_' . $id, 'user_id' => (string)$c['customerId'],
                        'amount' => self::money($amount, $d), 'isTopUp' => true, 'note' => 'Real Estate visit fee refunded (the visit could not be paid any more)',
                        'payment_method' => 'Wallet', 'transactionUser' => 'user', 'order_id' => $rid], ['date']),
                    self::update('re_visit_checkouts/' . $id, ['status' => 'refunded_full', 'paymentReference' => $reference], ['completedAt']),
                ]];
            }
            if ($byWallet && $balance + 0.0001 < $amount) {
                throw new \RuntimeException(trans('lang.event_insufficient'));
            }
            $fee = $r['visitFee'];
            $share = round($amount - (float)($fee['commission'] ?? 0), $d);
            $payee = (string)($fee['payeeUid'] ?? '');
            $owner = preg_match(self::REQUEST, $payee) ? $read(['users/' . $payee])['users/' . $payee] : null;
            if (!$owner) {
                throw new \RuntimeException(trans('lang.re_visit_pay_failed'));
            }
            $writes = [];
            if ($byWallet) {
                $writes[] = self::setField('users/' . $c['customerId'], 'wallet_amount', self::money($balance - $amount, $d));
                $writes[] = self::create('wallet/re_visit_' . $rid . '_c', $line + ['id' => 're_visit_' . $rid . '_c', 'user_id' => (string)$c['customerId'],
                    'amount' => self::money($amount, $d), 'isTopUp' => false, 'note' => 'Real Estate visit fee', 'payment_method' => 'Wallet',
                    'transactionUser' => 'user', 'order_id' => $rid], ['date']);
            }
            $writes[] = self::setField('users/' . $payee, 'wallet_amount', self::money(self::number($owner['wallet_amount'] ?? 0) + $share, $d));
            $writes[] = self::create('wallet/re_visit_' . $rid . '_p', $line + ['id' => 're_visit_' . $rid . '_p', 'user_id' => $payee,
                'amount' => self::money($share, $d), 'isTopUp' => true, 'note' => 'Real Estate visit fee received', 'payment_method' => (string)$c['method'],
                'transactionUser' => 'driver', 'order_id' => $rid], ['date']);
            $writes[] = self::patchWrite('re_requests/' . $rid, ['visitPayment.status' => 'paid', 'visitPayment.method' => (string)$c['method'],
                'visitPayment.reference' => $reference, 'visitPayment.checkoutId' => $id, 'visitPayment.paidAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))], ['updatedAt']);
            $writes[] = self::update('re_visit_checkouts/' . $id, ['status' => 'completed', 'paymentReference' => $reference], ['completedAt']);
            return ['writes' => $writes, 'result' => array_merge($now2, ['status' => 'completed'])];
        });
    }

    /** Marks an unfinished checkout failed (or paid_not_credited). */
    public static function failVisit($id, $customerId, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadVisitCheckout($id, $customerId);
            if (!in_array($c['status'] ?? '', ['completed', 'refunded_full', 'paid_not_credited'], true)) {
                self::patch('re_visit_checkouts/' . $id, ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200), 'paymentReference' => (string)$paymentReference]);
            }
        } catch (\Throwable $e) {
            Log::warning('Real Estate visit checkout not marked failed: ' . $e->getMessage(), ['checkout' => $id]);
        }
    }

    /* ------------------------------------------------------------ proof, cancel, report */

    /** V5: the client paid outside Spideli and sends a proof (a Firebase Storage link) with a note. */
    public static function sendProof($requestId, $customerId, $url, $note)
    {
        $r = self::ownVisit($requestId, $customerId);
        if (!self::canPay($r)) {
            throw new \RuntimeException(trans('lang.re_visit_not_payable'));
        }
        $url = trim((string)$url);
        if ($url === '' || strlen($url) > 1000 || !preg_match(self::PROOF, $url)) {
            throw new \RuntimeException(trans('lang.re_visit_err_proof'));
        }
        $note = mb_substr(trim((string)$note), 0, 300);
        // checked again inside a transaction: a payment made at the same moment is never overwritten by the proof
        self::transact(function ($read) use ($requestId, $url, $note) {
            $r = $read(['re_requests/' . $requestId])['re_requests/' . $requestId];
            if (!$r || !self::canPay($r)) {
                throw new \RuntimeException(trans('lang.re_visit_not_payable'));
            }
            return ['result' => true, 'writes' => [self::patchWrite('re_requests/' . $requestId, [
                'visitPayment.status' => 'proof_sent',
                'visitPayment.proof' => ['url' => $url, 'note' => $note, 'sentAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))],
            ], ['updatedAt'])]];
        });
    }

    /** V7: the client cancels a planned visit. Returns the terms applied ('free', 'refund', 'no_refund', 'outside'). */
    public static function cancelVisit($requestId, $customerId)
    {
        $res = self::transact(function ($read) use ($requestId, $customerId) {
            $r = $read(['re_requests/' . $requestId])['re_requests/' . $requestId];
            if (!$r || (string)($r['clientId'] ?? '') !== (string)$customerId) {
                throw new \RuntimeException(trans('lang.re_request_unknown'));
            }
            $terms = self::cancelTerms($r);
            if ($terms === null) {
                throw new \RuntimeException(trans('lang.re_request_cannot_cancel'));
            }
            $writes = [self::patchWrite('re_requests/' . $requestId, ['status' => 'cancelled', 'cancelledBy' => 'client'], ['updatedAt', 'cancelledAt'])];
            if ($terms === 'refund') {
                $fee = $r['visitFee'];
                $cur = (string)($fee['currency'] ?? '');
                $d = self::decimals($cur);
                $amount = round((float)$fee['amount'], $d);
                $share = round($amount - (float)($fee['commission'] ?? 0), $d);
                $payee = (string)($fee['payeeUid'] ?? '');
                $u = $read(['users/' . $customerId, 'users/' . $payee]);
                if (!$u['users/' . $customerId] || !$u['users/' . $payee]) {
                    throw new \RuntimeException(trans('lang.re_visit_pay_failed'));
                }
                $line = ['payment_method' => 'Wallet', 'payment_status' => 'success', 'order_id' => (string)$requestId, 'serviceType' => RealEstateShop::FLAG];
                $writes[] = self::setField('users/' . $customerId, 'wallet_amount', self::money(self::number($u['users/' . $customerId]['wallet_amount'] ?? 0) + $amount, $d));
                $writes[] = self::setField('users/' . $payee, 'wallet_amount', self::money(self::number($u['users/' . $payee]['wallet_amount'] ?? 0) - $share, $d));
                $writes[] = self::create('wallet/re_visit_refund_' . $requestId . '_c', $line + ['id' => 're_visit_refund_' . $requestId . '_c', 'user_id' => (string)$customerId,
                    'amount' => self::money($amount, $d), 'isTopUp' => true, 'transactionUser' => 'user', 'note' => 'Real Estate visit fee refunded'], ['date']);
                $writes[] = self::create('wallet/re_visit_refund_' . $requestId . '_p', $line + ['id' => 're_visit_refund_' . $requestId . '_p', 'user_id' => $payee,
                    'amount' => self::money($share, $d), 'isTopUp' => false, 'transactionUser' => 'driver', 'note' => 'Real Estate visit fee taken back (refund)'], ['date']);
                $writes[] = self::patchWrite('re_requests/' . $requestId, ['visitPayment.status' => 'refunded', 'visitPayment.refundReason' => 'client_cancelled',
                    'visitPayment.refundedAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]);
            }
            return ['writes' => $writes, 'result' => $terms];
        });
        return $res;
    }

    /** V8: the client reports that the agency / owner did not come (the admin decides). */
    public static function reportNoShow($requestId, $customerId, $reason)
    {
        $r = self::ownVisit($requestId, $customerId);
        if (!self::canReport($r)) {
            throw new \RuntimeException(trans('lang.re_visit_cannot_report'));
        }
        $reason = mb_substr(trim((string)$reason), 0, 1000);
        if ($reason === '') {
            throw new \RuntimeException(trans('lang.re_visit_report_reason_needed'));
        }
        $res = self::http()->post(self::base() . ':commit', ['writes' => [self::patchWrite('re_requests/' . $requestId, [
            'visitReport' => ['reason' => $reason, 'at' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))],
        ], ['updatedAt'])]]);
        if (!$res->successful()) {
            throw new \RuntimeException(trans('lang.re_visit_pay_failed'));
        }
    }
}
