<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\RealEstateVisitShop as Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * F100: the client's Real Estate visit fees (App\Services\RealEstateVisitShop), signed in:
 *  - GET  /my-property-requests/{id}/visit-fee          the page: the fee and its deadline, pay, or send a proof
 *  - POST /my-property-requests/{id}/visit-fee          pay (wallet at once, or the gateway)
 *  - POST /my-property-requests/{id}/visit-fee/proof    a proof of an outside payment
 *  - GET  /real-estate/visit-fee/{rvc}/done|failed       the gateway's return pages
 *  - POST /my-property-requests/{id}/visit-cancel       cancel a planned visit (24 h refund rule)
 *  - POST /my-property-requests/{id}/visit-report       nobody came (within 72 h)
 */
class RealEstateVisitController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    protected function customerId()
    {
        $user = VendorUsers::where('email', Auth::user()->email)->first();
        abort_if(!$user || !$user->uuid, 403);
        return $user->uuid;
    }

    protected function message(\Throwable $e, $fallback)
    {
        if (!$e instanceof \RuntimeException) {
            Log::warning('Real Estate visit fee: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function back($ok, $message)
    {
        return redirect()->route('re.my-requests')->with($ok ? 're_ok' : 're_error', $message);
    }

    public function page($id)
    {
        try {
            $offer = Visit::visitOffer($id, $this->customerId());
            $methods = Visit::methods($offer);
            $customer = Visit::get('users/' . $this->customerId()) ?: [];
        } catch (\Throwable $e) {
            return $this->back(false, $this->message($e, 're_visit_not_payable'));
        }
        return view('realestate.visit_fee', ['offer' => $offer, 'methods' => $methods,
            'balance' => is_numeric($customer['wallet_amount'] ?? null) ? (float)$customer['wallet_amount'] : 0.0, 'error' => session('re_error')]);
    }

    public function pay(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Visit::visitCheckout($id, $uid, (string)$request->input('method', ''));
        } catch (\Throwable $e) {
            return redirect()->route('re.visit', $id)->with('re_error', $this->message($e, 're_visit_pay_failed'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            Visit::completeVisit($c['checkoutId'], $uid);
        } catch (\Throwable $e) {
            Visit::failVisit($c['checkoutId'], $uid, $e->getMessage());
            return redirect()->route('re.visit', $id)->with('re_error', $this->message($e, 're_visit_pay_failed'));
        }
        return $this->back(true, trans('lang.re_visit_paid_ok'));
    }

    public function done(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Visit::loadVisitCheckout($id, $uid);
        } catch (\Throwable $e) {
            return $this->back(false, trans('lang.re_visit_checkout_unknown'));
        }
        if (in_array($c['status'] ?? '', ['completed', 'refunded_full'], true)) {
            return $this->ended($c);
        }
        $paid = Visit::visitProof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->back(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            $done = Visit::completeVisit($id, $uid, $paid);
        } catch (\Throwable $e) {
            Log::error('Real Estate visit fee paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            Visit::failVisit($id, $uid, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->back(false, trans('lang.re_visit_paid_not_done'));
        }
        return $this->ended($done);
    }

    protected function ended(array $c)
    {
        return ($c['status'] ?? '') === 'refunded_full' ? $this->back(false, trans('lang.re_visit_refunded_full')) : $this->back(true, trans('lang.re_visit_paid_ok'));
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        Visit::failVisit($id, $this->customerId(), $why);
        return $this->back(false, $why);
    }

    public function proof(Request $request, $id)
    {
        try {
            Visit::sendProof($id, $this->customerId(), (string)$request->input('proof', ''), (string)$request->input('note', ''));
        } catch (\Throwable $e) {
            return redirect()->route('re.visit', $id)->withInput()->with('re_error', $this->message($e, 're_visit_pay_failed'));
        }
        return $this->back(true, trans('lang.re_visit_proof_sent_ok'));
    }

    public function cancel($id)
    {
        try {
            $terms = Visit::cancelVisit($id, $this->customerId());
        } catch (\Throwable $e) {
            return $this->back(false, $this->message($e, 're_request_failed'));
        }
        return $this->back(true, trans('lang.re_visit_cancelled_' . $terms));
    }

    public function report(Request $request, $id)
    {
        try {
            Visit::reportNoShow($id, $this->customerId(), (string)$request->input('reason', ''));
        } catch (\Throwable $e) {
            return $this->back(false, $this->message($e, 're_request_failed'));
        }
        return $this->back(true, trans('lang.re_visit_report_sent_ok'));
    }
}
