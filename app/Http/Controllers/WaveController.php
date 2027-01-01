<?php

namespace App\Http\Controllers;

use App\Services\Wave;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * F78: Wave's return page and webhook.
 *  - /wave/return: the customer comes back from Wave (success_url, or error_url with ?failed=1); the session is asked to
 *    Wave server-to-server and accepted only when complete and succeeded for the same reference, amount and currency.
 *  - /wave/webhook: Wave's signed events (Wave-Signature), kept in wave_transactions/{reference}.
 */
class WaveController extends Controller
{
    const MAX_WAIT_CHECKS = 24;   // about 2 minutes at one check every 5 seconds

    public function back(Request $request)
    {
        $p = Session::get(Wave::SESSION);
        if (!$p) {
            return redirect('/')->with('mycoolpay_error', trans('lang.wave_no_pending'));
        }
        $session = Wave::retrieve($p['sessionId']);
        if (Wave::proves($session, $p)) {
            $p['confirmed'] = true;
            Session::put(Wave::SESSION, $p);
            Session::save();
            Wave::record($p['reference'], ['status' => 'succeeded', 'confirmedBy' => 'website_return', 'transactionId' => (string)($session['transaction_id'] ?? '')]);
            $url = $p['successUrl'];
            return redirect($url . (strpos($url, '?') === false ? '?' : '&') . 'wave_token=' . $p['confirmToken']);
        }
        $checkout = (string)($session['checkout_status'] ?? '');
        $payment = (string)($session['payment_status'] ?? '');
        $pending = !$session || ($checkout === 'open' && $payment !== 'cancelled') || ($checkout === 'complete' && $payment === 'processing');
        if ($pending && !$request->boolean('failed')) {
            $p['checks'] = (int)($p['checks'] ?? 0) + 1;
            Session::put(Wave::SESSION, $p);
            Session::save();
            if ($p['checks'] <= self::MAX_WAIT_CHECKS) {
                return response()->view('payment.waiting', ['retryUrl' => route('wave.return'), 'text' => trans('lang.wave_waiting_text')]);
            }
        }
        $paidMismatch = $checkout === 'complete' && $payment === 'succeeded';
        if ($paidMismatch) {
            Log::warning('Wave: a succeeded payment did not match its checkout', ['ref' => $p['reference'], 'flow' => $p['flow']]);
        }
        $message = $paidMismatch ? trans('lang.mycoolpay_mismatch') : ($pending && !$request->boolean('failed') ? trans('lang.mypvit_still_pending') : trans('lang.mycoolpay_not_paid'));
        Wave::record($p['reference'], ['status' => $payment ?: ($checkout ?: 'unknown'), 'returned' => true]);
        Session::forget(Wave::SESSION);
        Session::save();
        return redirect($p['failUrl'] ?: '/')->with('mycoolpay_error', $message);
    }

    public function webhook(Request $request)
    {
        $s = Wave::settings() ?: [];
        $raw = (string)$request->getContent();
        if (!Wave::verifyWebhook($raw, $request->header(Wave::SIGNATURE_HEADER), (string)($s['webhookSecret'] ?? ''))) {
            Log::warning('Wave webhook refused: bad signature', ['ip' => $request->ip()]);
            return response()->json(['received' => false], 401);
        }
        $event = json_decode($raw, true) ?: [];
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $reference = (string)($data['client_reference'] ?? '');
        if ($reference !== '' && in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.payment_failed'], true)) {
            Wave::record($reference, [
                'status' => (string)($data['payment_status'] ?? ''),
                'checkoutStatus' => (string)($data['checkout_status'] ?? ''),
                'transactionId' => (string)($data['transaction_id'] ?? ''),
                'webhookEvent' => (string)($event['type'] ?? ''),
                'webhookEventId' => (string)($event['id'] ?? ''),
                'webhookAmount' => (string)($data['amount'] ?? ''),
                'webhookCurrency' => (string)($data['currency'] ?? ''),
                'webhookVerified' => true,
                'webhookAt' => gmdate('c'),
            ]);
        }
        return response()->json(['received' => true], 200);
    }
}
