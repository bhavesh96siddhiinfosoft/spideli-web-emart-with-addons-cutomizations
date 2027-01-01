<?php

namespace App\Http\Controllers;

use App\Services\KratosPay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * F78: Kratos Pay's pages.
 *  - GET /kratos/pay: the customer chooses a bank card or Mobile Money (with their number) for the pending payment.
 *  - POST /kratos/pay: creates the transaction: a card goes to Kratos Pay's checkout page; Mobile Money waits on our page.
 *  - GET /kratos/return: the transaction is asked to Kratos Pay server-to-server and accepted only when "success" for the
 *    same uuid, amount and currency; while pending, the waiting page asks again.
 *  - GET /kratos/cancel: back to the checkout.
 *  - POST /kratos/webhook: Kratos Pay's signed events (X-Signature, X-Timestamp), kept in kratos_transactions/{reference}.
 */
class KratosPayController extends Controller
{
    const MAX_WAIT_CHECKS = 36;   // about 3 minutes at one check every 5 seconds (Mobile Money waits for the customer)

    public function choose()
    {
        $p = Session::get(KratosPay::SESSION);
        if (!$p || !empty($p['confirmed'])) {
            return redirect('/')->with('mycoolpay_error', trans('lang.kratos_no_pending'));
        }
        return view('payment.kratos', ['amount' => (int)$p['amount'], 'providers' => KratosPay::providers(KratosPay::settings()), 'error' => session('kratos_error')]);
    }

    public function pay(Request $request)
    {
        try {
            $r = KratosPay::pay((string)$request->input('provider', ''), (string)$request->input('phone', ''));
        } catch (\Throwable $e) {
            return redirect()->route('kratos.pay')->withInput()->with('kratos_error', $e instanceof \RuntimeException ? $e->getMessage() : trans('lang.kratos_start_failed'));
        }
        return $r['checkoutUrl'] ? redirect()->away($r['checkoutUrl']) : redirect()->route('kratos.return');
    }

    public function back()
    {
        $p = Session::get(KratosPay::SESSION);
        if (!$p || empty($p['uuid'])) {
            return redirect('/')->with('mycoolpay_error', trans('lang.kratos_no_pending'));
        }
        $tx = KratosPay::retrieve($p['uuid']);
        if (KratosPay::proves($tx, $p)) {
            $p['confirmed'] = true;
            Session::put(KratosPay::SESSION, $p);
            Session::save();
            KratosPay::record($p['reference'], ['status' => 'success', 'confirmedBy' => 'website_return', 'kratosReference' => (string)($tx['reference'] ?? '')]);
            $url = $p['successUrl'];
            return redirect($url . (strpos($url, '?') === false ? '?' : '&') . 'kratos_token=' . $p['confirmToken']);
        }
        $status = strtolower((string)($tx['status'] ?? ''));
        $pending = !$tx || in_array($status, ['pending', 'processing', 'awaiting_confirmation', ''], true);
        if ($pending) {
            $p['checks'] = (int)($p['checks'] ?? 0) + 1;
            Session::put(KratosPay::SESSION, $p);
            Session::save();
            if ($p['checks'] <= self::MAX_WAIT_CHECKS) {
                $mobile = in_array($p['provider'] ?? '', KratosPay::MOBILE, true);
                return response()->view('payment.waiting', ['retryUrl' => route('kratos.return'),
                    'text' => $mobile ? trans('lang.kratos_waiting_phone') : trans('lang.kratos_waiting_card')]);
            }
        }
        if ($status === 'success') {
            Log::warning('Kratos Pay: a successful payment did not match its checkout', ['ref' => $p['reference'], 'flow' => $p['flow']]);
        }
        $message = $status === 'success' ? trans('lang.mycoolpay_mismatch') : ($pending ? trans('lang.mypvit_still_pending') : trans('lang.mycoolpay_not_paid'));
        KratosPay::record($p['reference'], ['status' => $status ?: 'unknown', 'returned' => true]);
        Session::forget(KratosPay::SESSION);
        Session::save();
        return redirect($p['failUrl'] ?: '/')->with('mycoolpay_error', $message);
    }

    public function cancel()
    {
        $p = Session::get(KratosPay::SESSION);
        Session::forget(KratosPay::SESSION);
        Session::save();
        return redirect(($p['failUrl'] ?? '') ?: '/')->with('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
    }

    public function webhook(Request $request)
    {
        $s = KratosPay::settings() ?: [];
        $raw = (string)$request->getContent();
        if (!KratosPay::verifyWebhook($raw, $request->header('X-Signature'), $request->header('X-Timestamp'), (string)($s['webhookSecret'] ?? ''))) {
            Log::warning('Kratos Pay webhook refused: bad signature', ['ip' => $request->ip()]);
            return response()->json(['received' => false], 401);
        }
        $event = json_decode($raw, true) ?: [];
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $reference = (string)($data['metadata']['reference'] ?? '');
        if ($reference !== '') {
            KratosPay::record($reference, [
                'status' => strtolower((string)($data['status'] ?? '')),
                'webhookEvent' => (string)($event['event'] ?? ''),
                'uuid' => (string)($data['uuid'] ?? ''),
                'kratosReference' => (string)($data['reference'] ?? ''),
                'webhookAmount' => is_numeric($data['amount'] ?? null) ? $data['amount'] + 0 : null,
                'webhookCurrency' => (string)($data['currency'] ?? ''),
                'webhookVerified' => true,
                'webhookAt' => gmdate('c'),
            ]);
        }
        return response()->json(['received' => true], 200);
    }
}
