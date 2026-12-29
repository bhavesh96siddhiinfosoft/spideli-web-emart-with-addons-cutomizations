<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\RegionChoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * F98: a signed-in customer's region choice, kept on their account (users/{uid}.selectedRegionId).
 * The choice itself is made in the browser (footer: region list); these two calls only read and save it.
 */
class RegionChoiceController extends Controller
{
    protected function customerId()
    {
        if (!Auth::check()) {
            return null;
        }
        $user = VendorUsers::where('email', Auth::user()->email)->first();
        return ($user && $user->uuid) ? (string)$user->uuid : null;
    }

    /** GET: the region saved on the account ('' if none). Asked once per session by the footer. */
    public function show()
    {
        $uid = $this->customerId();
        if (!$uid) {
            return response()->json(['regionId' => ''], 401);
        }
        try {
            return response()->json(['regionId' => RegionChoice::saved($uid)]);
        } catch (\Throwable $e) {
            return response()->json(['regionId' => ''], 503);
        }
    }

    /** POST regionId: saves the choice on the account. */
    public function save(Request $request)
    {
        $uid = $this->customerId();
        if (!$uid) {
            return response()->json(['ok' => false], 401);
        }
        try {
            $rid = RegionChoice::save($uid, (string)$request->input('regionId', ''));
            return response()->json(['ok' => true, 'regionId' => $rid]);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false], 503);
        }
    }
}
