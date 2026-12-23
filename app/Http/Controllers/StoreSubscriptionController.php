<?php

namespace App\Http\Controllers;

use App\Services\StoreSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** POST /store-subscription/{planId}: the signed-in customer buys a store's plan from their wallet. Answers JSON. */
class StoreSubscriptionController extends ProviderSubscriptionController
{
    public function buy(Request $request, $planId)
    {
        $customerId = $this->customerId();
        try {
            $done = StoreSubscription::buy($planId, $customerId, $request->input('price'));
        } catch (\DomainException $e) {
            return response()->json(['ok' => false, 'code' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('Store subscription: ' . $e->getMessage());
            return response()->json(['ok' => false, 'code' => 'FAILED']);
        }
        return response()->json(['ok' => true, 'subscriptionId' => $done['subscriptionId'], 'expiry' => $done['expiry'] ? $done['expiry']->format(DATE_ATOM) : null]);
    }
}
