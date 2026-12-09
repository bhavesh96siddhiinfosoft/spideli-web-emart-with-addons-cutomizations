<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\RealEstateEstimate;
use App\Services\RealEstateShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Real Estate, the paid estimate on the website (user, 9 Dec; App\Services\RealEstateEstimate):
 *  - GET  /real-estate/estimate                         the agencies of the Real Estate section that take estimates;
 *  - GET  /real-estate/estimate/{agencyId}              the description form, the price and the payment methods;
 *  - POST /real-estate/estimate/{agencyId}              pays: by wallet at once, otherwise starts the gateway;
 *  - GET  /real-estate/estimate/checkout/{id}/done      the gateway's success page: creates the paid request;
 *  - GET  /real-estate/estimate/checkout/{id}/failed    the gateway's failure page.
 * Every checkout is read back for the signed-in client only.
 */
class RealEstateEstimateController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function agencies()
    {
        $sectionId = (string)($_COOKIE['section_id'] ?? '');
        $error = null;
        $agencies = [];
        try {
            $agencies = RealEstateEstimate::agencies($sectionId);
        } catch (\Throwable $e) {
            Log::warning('Real Estate estimate agencies: ' . $e->getMessage());
            $error = trans('lang.re_read_error');
        }
        return view('realestate.estimate_agencies', compact('agencies', 'error'));
    }

    public function show($agencyId)
    {
        try {
            $offer = RealEstateEstimate::estimateOffer($agencyId);
            $methods = RealEstateEstimate::methods($offer);
            $types = RealEstateShop::types();
            $customer = RealEstateEstimate::get('users/' . $this->customerId()) ?: [];
        } catch (\Throwable $e) {
            return $this->result(false, $this->message($e, 're_est_unavailable'));
        }
        return view('realestate.estimate', [
            'offer' => $offer, 'methods' => $methods, 'types' => $types,
            'balance' => is_numeric($customer['wallet_amount'] ?? null) ? (float)$customer['wallet_amount'] : 0.0,
            'error' => session('re_est_error'), 'errors_list' => session('re_est_errors', []),
        ]);
    }

    public function pay(Request $request, $agencyId)
    {
        $customerId = $this->customerId();
        try {
            [$of, $message, $errors] = RealEstateEstimate::describe($request->all(), RealEstateShop::types());
            if ($errors) {
                return redirect()->route('re.estimate.show', $agencyId)->withInput()->with('re_est_errors', $errors);
            }
            $c = RealEstateEstimate::estimateCheckout($agencyId, $customerId, (string)$request->input('method', ''), $of, $message);
        } catch (\Throwable $e) {
            return redirect()->route('re.estimate.show', $agencyId)->withInput()->with('re_est_error', $this->message($e, 're_est_unavailable'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = RealEstateEstimate::estimateComplete($c['checkoutId'], $customerId);
        } catch (\Throwable $e) {
            RealEstateEstimate::failEstimate($c['checkoutId'], $customerId, $e->getMessage());
            return redirect()->route('re.estimate.show', $agencyId)->withInput()->with('re_est_error', $this->message($e, 're_est_failed'));
        }
        return $this->success($done);
    }

    public function done(Request $request, $id)
    {
        $customerId = $this->customerId();
        try {
            $c = RealEstateEstimate::loadEstimate($id, $customerId);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.re_est_unknown'));
        }
        if (($c['status'] ?? '') === 'completed') {
            return $this->success($c);
        }
        $paid = RealEstateEstimate::estimateProof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            $done = RealEstateEstimate::estimateComplete($id, $customerId, $paid);
        } catch (\Throwable $e) {
            // Paid at the gateway but not completed here: kept as paid_not_credited for the admin.
            Log::error('Real Estate estimate paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            RealEstateEstimate::failEstimate($id, $customerId, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.re_est_paid_not_done'));
        }
        return $this->success($done);
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        RealEstateEstimate::failEstimate($id, $this->customerId(), $why);
        return $this->result(false, $why);
    }

    /** The signed-in client's Firestore id (users/{id}). */
    protected function customerId()
    {
        $user = VendorUsers::where('email', Auth::user()->email)->first();
        abort_if(!$user || !$user->uuid, 403);
        return $user->uuid;
    }

    protected function message(\Throwable $e, $fallback)
    {
        if (!$e instanceof \RuntimeException) {
            Log::warning('Real Estate estimate: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function success(array $c)
    {
        $by = ($c['answerBy'] ?? null) instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($c['answerBy'])->setTimezone(new \DateTimeZone(config('app.timezone')))->format('d M Y') : '';
        return $this->result(true, trans('lang.re_est_done', ['date' => $by]));
    }

    protected function result($ok, $message)
    {
        return response()->view('realestate.estimate_result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
