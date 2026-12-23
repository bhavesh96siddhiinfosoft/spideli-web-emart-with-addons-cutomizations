<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\ProviderSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * #114: a signed-in client buys a provider's plan (App\Services\ProviderSubscription).
 *  - GET  /provider-subscription/{planId}            the plan, the price and the payment methods;
 *  - POST /provider-subscription/{planId}            pays: by wallet at once, otherwise starts the gateway;
 *  - POST /provider-subscription/{planId}/wallet     the plan cards of the site: pays by wallet, answers JSON;
 *  - GET  /provider-subscription/checkout/{id}/done  the gateway's success page: completes the subscription;
 *  - GET  /provider-subscription/checkout/{id}/failed the gateway's failure page.
 * Every checkout is read back for the signed-in client only.
 */
class ProviderSubscriptionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show($planId)
    {
        try {
            $offer = ProviderSubscription::offer($planId);
            if ($held = ProviderSubscription::held('provider_subscriptions', 'providerId', $offer['providerId'], $this->customerId())) {
                return $this->result(false, $held['until'] ? trans('lang.subscription_other_until', ['date' => $held['until']->format('d M Y')]) : trans('lang.subscription_other_never'));
            }
            $methods = ProviderSubscription::methods($offer);
            $customer = ProviderSubscription::get('users/' . $this->customerId()) ?: [];
        } catch (\Throwable $e) {
            return $this->result(false, $this->message($e, 'provider_sub_unavailable'));
        }
        return response()->view('provider_subscription.show', [
            'offer' => $offer, 'methods' => $methods,
            'balance' => is_numeric($customer['wallet_amount'] ?? null) ? (float)$customer['wallet_amount'] : 0.0,
            'error' => session('provider_sub_error'),
        ]);
    }

    public function pay(Request $request, $planId)
    {
        $method = (string)$request->input('method', '');
        $customerId = $this->customerId();
        try {
            $c = ProviderSubscription::checkout($planId, $customerId, $method);
        } catch (\Throwable $e) {
            return redirect()->route('provider-subscription.show', $planId)->with('provider_sub_error', $this->message($e, 'provider_sub_unavailable'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = ProviderSubscription::complete($c['checkoutId'], $customerId);
        } catch (\Throwable $e) {
            ProviderSubscription::failCheckout($c['checkoutId'], $customerId, $e->getMessage());
            return redirect()->route('provider-subscription.show', $planId)->with('provider_sub_error', $this->message($e, 'provider_sub_failed'));
        }
        return $this->success($done);
    }

    /** Same answer as store-subscription.buy: {ok, expiry} or {ok: false, code}. */
    public function buyWithWallet(Request $request, $planId)
    {
        $customerId = $this->customerId();
        $no = function ($code) { return response()->json(['ok' => false, 'code' => $code]); };
        try {
            $offer = ProviderSubscription::offer($planId);
        } catch (\Throwable $e) {
            return $no($e instanceof \RuntimeException ? 'GONE' : 'FAILED');
        }
        $shown = $request->input('price');
        if (!is_numeric($shown) || abs((float)$shown - (float)$offer['plan']['price']) > 0.001) {
            return $no('PRICE_CHANGED');
        }
        $id = null;
        try {
            $id = ProviderSubscription::checkout($planId, $customerId, 'wallet')['checkoutId'];
            $done = ProviderSubscription::complete($id, $customerId);
        } catch (\Throwable $e) {
            if ($id) {
                ProviderSubscription::failCheckout($id, $customerId, $e->getMessage());
            }
            $codes = [trans('lang.store_subscription_held') => 'HELD', trans('lang.provider_sub_own_plan') => 'OWN', trans('lang.provider_sub_insufficient') => 'INSUFFICIENT'];
            if (!isset($codes[$e->getMessage()])) {
                Log::error('Provider subscription by wallet: ' . $e->getMessage());
            }
            return $no($codes[$e->getMessage()] ?? 'FAILED');
        }
        return response()->json(['ok' => true, 'subscriptionId' => $done['subscriptionId'], 'expiry' => $done['expiryDate']->format(DATE_ATOM), 'sellerName' => $offer['providerName']]);
    }

    public function done(Request $request, $id)
    {
        $customerId = $this->customerId();
        try {
            $c = ProviderSubscription::loadCheckout($id, $customerId);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.provider_sub_unknown'));
        }
        if (($c['status'] ?? '') === 'completed') {
            return $this->success($c);
        }
        $paid = ProviderSubscription::gatewayProof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            $done = ProviderSubscription::complete($id, $customerId, $paid);
        } catch (\Throwable $e) {
            // Paid at the gateway but not completed here: kept as paid_not_credited for the admin.
            Log::error('Provider subscription paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            ProviderSubscription::failCheckout($id, $customerId, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.provider_sub_paid_not_done'));
        }
        return $this->success($done);
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        ProviderSubscription::failCheckout($id, $this->customerId(), $why);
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
            Log::warning('Provider subscription: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function success(array $c)
    {
        $plan = is_array($c['plan'] ?? null) ? $c['plan'] : [];
        $expiry = ($c['expiryDate'] ?? null) instanceof \DateTimeInterface ? $c['expiryDate']->format('d M Y') : '';
        return $this->result(true, trans('lang.provider_sub_done', ['plan' => (string)($plan['title'] ?? ''), 'date' => $expiry]));
    }

    protected function result($ok, $message)
    {
        return response()->view('provider_subscription.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
