<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Helpers\FirestoreHelper;
use Illuminate\Support\Facades\Cache;

class FirebaseMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        // F96: read the maintenance switch at most once a minute, not on every page
        // (switching maintenance on or off shows within a minute).
        $maintenance_settings = Cache::remember('f96_maintenance_settings', 60, function () {
            return ['doc' => FirestoreHelper::getDocument('settings/maintenance_settings')];
        })['doc'] ?? null;
        if (!empty($maintenance_settings)) {
            if ($maintenance_settings['isMaintenanceModeForCustomer'] === true) {
                return response()->view('maintenance');
            }
        }
        return $next($request);
    }
}
