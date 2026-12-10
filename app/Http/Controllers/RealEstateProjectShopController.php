<?php

namespace App\Http\Controllers;

use App\Services\RealEstateProjectShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Real Estate RE6 on the website (App\Services\RealEstateProjectShop): construction projects and pre-sales.
 *  - GET  /real-estate/projects                         the public projects of the Real Estate section;
 *  - GET  /real-estate/project/{id}                     a project: the public basics (D35) and its units;
 *  - POST /real-estate/project/{id}/reserve             a signed-in customer asks to reserve an available unit (D34);
 *  - POST /my-property-requests/reservation/{id}/cancel the customer cancels a request still waiting.
 * The reservations are listed in "My property requests". Nothing is paid here: the deposit is paid to the agency (or the
 * owner) outside Spideli once they confirm (D19).
 */
class RealEstateProjectShopController extends RealEstateShopController
{
    public function __construct()
    {
        $this->middleware('auth')->except(['index', 'show']);
    }

    public function index()
    {
        $sectionId = (string)($_COOKIE['section_id'] ?? '');
        $error = null;
        $projects = [];
        try {
            $projects = RealEstateProjectShop::projects($sectionId);
        } catch (\Throwable $e) {
            Log::warning('Real Estate projects: ' . $e->getMessage());
            $error = trans('lang.re_read_error');
        }
        return view('realestate.projects', ['projects' => $projects, 'currencies' => $this->currencies($projects), 'error' => $error]);
    }

    public function show($id)
    {
        try {
            $d = RealEstateProjectShop::project($id);
        } catch (\Throwable $e) {
            return $this->result(false, $this->message($e, 'rps_unavailable'));
        }
        return response()->view('realestate.project', $d + ['error' => session('re_error')]);
    }

    public function reserve(Request $request, $id)
    {
        try {
            RealEstateProjectShop::reserve($id, (string)$request->input('unitId', ''), $this->customerId(), (string)$request->input('message', ''));
        } catch (\Throwable $e) {
            return redirect()->to(route('re.project', $id) . '#reserve')->with('re_error', $this->message($e, 're_request_failed'))->withInput();
        }
        return redirect()->to(route('re.my-requests') . '#my_reservations')->with('re_ok', trans('lang.rps_sent'));
    }

    public function cancel($reservationId)
    {
        try {
            RealEstateProjectShop::cancel($reservationId, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->to(route('re.my-requests') . '#my_reservations')->with('re_error', $this->message($e, 're_request_failed'));
        }
        return redirect()->to(route('re.my-requests') . '#my_reservations')->with('re_ok', trans('lang.rps_cancelled'));
    }
}
