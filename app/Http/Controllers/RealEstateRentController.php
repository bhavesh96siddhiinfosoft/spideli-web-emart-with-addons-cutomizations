<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\RealEstateRentShop as Rent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Real Estate RE5 on the website, the tenant's side (App\Services\RealEstateRentShop):
 *  - GET  /my-rentals                                  the tenant's leases (waiting ones first) and their rents;
 *  - GET  /my-rentals/{id}                             one lease: terms, deposit (recorded only), rents;
 *  - POST /my-rentals/{id}/answer                      accept or refuse a lease waiting for the tenant;
 *  - GET  /my-rentals/rent/{rentId}                    a due / late rent: pay it (wallet or the region's gateways) or
 *                                                      declare it paid outside with a proof;
 *  - POST /my-rentals/rent/{rentId}/pay                pays: by wallet at once, otherwise starts the gateway;
 *  - POST /my-rentals/rent/{rentId}/declare            declares it paid outside (the agency / owner confirms);
 *  - GET  /real-estate/rent/checkout/{id}/done|failed  the gateway's return pages;
 *  - POST /my-rentals/{id}/report                      report a repair or a complaint (R11), with photos;
 *  - GET  /my-rentals/report/{ticketId}                the report and its messages; POST .../reply, POST .../close.
 * Every lease, rent and checkout is read back for the signed-in tenant only.
 */
class RealEstateRentController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $leases = [];
        $error = session('re_rent_error');
        try {
            $leases = Rent::leases($this->customerId());
        } catch (\Throwable $e) {
            Log::warning('Real Estate rentals: ' . $e->getMessage());
            $error = trans('lang.re_read_error');
        }
        return view('realestate.rentals', ['leases' => $leases, 'error' => $error, 'ok' => session('re_rent_ok')]);
    }

    public function show($id)
    {
        try {
            $lease = Rent::lease($id, $this->customerId());
            $tickets = Rent::tickets($this->customerId(), $id);
        } catch (\Throwable $e) {
            return redirect()->route('re.rentals')->with('re_rent_error', $this->message($e, 're_rent_unknown_lease'));
        }
        return view('realestate.rental', ['l' => $lease, 'tickets' => $tickets, 'error' => session('re_rent_error'), 'ok' => session('re_rent_ok'),
            'tkErrors' => session('re_tk_errors', [])]);
    }

    public function answer(Request $request, $id)
    {
        $accept = $request->input('decision') === 'accept';
        try {
            Rent::answer($id, $this->customerId(), $accept);
        } catch (\Throwable $e) {
            return redirect()->route('re.rentals.show', $id)->with('re_rent_error', $this->message($e, 're_rent_failed'));
        }
        return redirect()->route('re.rentals.show', $id)->with('re_rent_ok', trans($accept ? 'lang.re_rent_lease_accepted' : 'lang.re_rent_lease_refused'));
    }

    public function rent($rentId)
    {
        try {
            $offer = Rent::payable($rentId, $this->customerId());
            $methods = Rent::methods($offer);
            $customer = Rent::get('users/' . $this->customerId()) ?: [];
        } catch (\Throwable $e) {
            return redirect()->route('re.rentals')->with('re_rent_error', $this->message($e, 're_rent_unknown'));
        }
        return view('realestate.rent_pay', [
            'offer' => $offer, 'methods' => $methods,
            'balance' => is_numeric($customer['wallet_amount'] ?? null) ? (float)$customer['wallet_amount'] : 0.0,
            'error' => session('re_rent_error'), 'errors_list' => session('re_rent_errors', []),
        ]);
    }

    public function pay(Request $request, $rentId)
    {
        $tenantId = $this->customerId();
        try {
            $c = Rent::rentCheckout($rentId, $tenantId, (string)$request->input('method', ''));
        } catch (\Throwable $e) {
            return redirect()->route('re.rent', $rentId)->with('re_rent_error', $this->message($e, 're_rent_failed'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = Rent::rentComplete($c['checkoutId'], $tenantId);
        } catch (\Throwable $e) {
            Rent::failRent($c['checkoutId'], $tenantId, $e->getMessage());
            return redirect()->route('re.rent', $rentId)->with('re_rent_error', $this->message($e, 're_rent_failed'));
        }
        return $this->paid($done);
    }

    public function declare(Request $request, $rentId)
    {
        [$fields, $errors] = Rent::declaration($request->all());
        if ($errors) {
            return redirect()->route('re.rent', $rentId)->withInput()->with('re_rent_errors', $errors);
        }
        try {
            $offer = Rent::payable($rentId, $this->customerId());
            Rent::declare($rentId, $this->customerId(), $fields);
        } catch (\Throwable $e) {
            return redirect()->route('re.rent', $rentId)->withInput()->with('re_rent_error', $this->message($e, 're_rent_failed'));
        }
        return redirect()->route('re.rentals.show', $offer['lease']['id'])->with('re_rent_ok', trans('lang.re_rent_declared_ok'));
    }

    public function done(Request $request, $id)
    {
        $tenantId = $this->customerId();
        try {
            $c = Rent::loadRent($id, $tenantId);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.re_rent_unknown'));
        }
        if (($c['status'] ?? '') === 'completed') {
            return $this->paid($c);
        }
        $paid = Rent::rentProof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.provider_sub_not_confirmed'), $c['leaseId'] ?? null);
        }
        try {
            $done = Rent::rentComplete($id, $tenantId, $paid);
        } catch (\Throwable $e) {
            // Paid at the gateway but not recorded here: kept as paid_not_credited for the admin.
            Log::error('Real Estate rent paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            Rent::failRent($id, $tenantId, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.re_rent_paid_not_done'), $c['leaseId'] ?? null);
        }
        return $this->paid($done);
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        $tenantId = $this->customerId();
        Rent::failRent($id, $tenantId, $why);
        try {
            $leaseId = Rent::loadRent($id, $tenantId)['leaseId'] ?? null;
        } catch (\Throwable $e) {
            $leaseId = null;
        }
        return $this->result(false, $why, $leaseId);
    }

    /* ------------------------------------------------------------ repairs and complaints (RE5, R11) */

    public function report(Request $request, $id)
    {
        [$fields, $errors] = Rent::ticketForm($request->all());
        if ($errors) {
            return redirect()->route('re.rentals.show', $id)->withInput()->with('re_tk_errors', $errors)->with('re_tk_open', true);
        }
        try {
            $tid = Rent::createTicket($this->customerId(), $id, $fields);
        } catch (\Throwable $e) {
            return redirect()->route('re.rentals.show', $id)->withInput()->with('re_rent_error', $this->message($e, 're_rent_failed'))->with('re_tk_open', true);
        }
        return redirect()->route('re.ticket', $tid)->with('re_rent_ok', trans('lang.re_tk_sent'));
    }

    public function ticket($ticketId)
    {
        try {
            $t = Rent::ticket($ticketId, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('re.rentals')->with('re_rent_error', $this->message($e, 're_tk_unknown'));
        }
        return view('realestate.ticket', ['t' => $t, 'error' => session('re_rent_error'), 'ok' => session('re_rent_ok')]);
    }

    public function ticketReply(Request $request, $ticketId)
    {
        try {
            Rent::reply($this->customerId(), $ticketId, (string)$request->input('text', ''), (array)$request->input('photos', []));
        } catch (\Throwable $e) {
            return redirect()->route('re.ticket', $ticketId)->withInput()->with('re_rent_error', $this->message($e, 're_rent_failed'));
        }
        return redirect()->route('re.ticket', $ticketId)->with('re_rent_ok', trans('lang.re_tk_replied'));
    }

    public function ticketClose($ticketId)
    {
        try {
            Rent::closeTicket($this->customerId(), $ticketId);
        } catch (\Throwable $e) {
            return redirect()->route('re.ticket', $ticketId)->with('re_rent_error', $this->message($e, 're_rent_failed'));
        }
        return redirect()->route('re.ticket', $ticketId)->with('re_rent_ok', trans('lang.re_tk_closed'));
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
            Log::warning('Real Estate rent: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function paid(array $c)
    {
        return $this->result(true, trans('lang.re_rent_paid_ok', ['period' => (string)($c['period'] ?? ''), 'property' => (string)($c['propertyTitle'] ?? '')]), $c['leaseId'] ?? null);
    }

    protected function result($ok, $message, $leaseId = null)
    {
        return response()->view('realestate.rent_result', ['ok' => (bool)$ok, 'message' => $message,
            'leaseId' => is_string($leaseId) && preg_match(Rent::DOC, $leaseId) ? $leaseId : null]);
    }
}
