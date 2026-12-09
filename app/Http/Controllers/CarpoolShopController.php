<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\CarpoolShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Carpool on the website (OF3 a, decisions D3, D5, D8–D11; App\Services\CarpoolShop):
 *  - GET  /  (Carpool section)               the search (from, to, date, seats) and the rides found / coming;
 *  - GET  /carpool/ride/{id}                 the ride: route, driver, car, the part and seats, the price, the payment;
 *  - POST /carpool/ride/{id}/book            pays (signed in): by wallet at once, otherwise starts the gateway;
 *  - GET  /carpool/checkout/{id}/done|failed the gateway's return pages;
 *  - GET  /my-trips, POST /my-trips/{id}/cancel   the customer's bookings, cancelling.
 * Publishing rides stays in the app (D5).
 */
class CarpoolShopController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['home', 'ride']);
    }

    public function home(Request $request)
    {
        $sectionId = (string)($_COOKIE['section_id'] ?? '');
        $q = self::searchQuery($request);
        $error = null;
        $results = [];
        $section = null;
        try {
            $section = CarpoolShop::section($sectionId);
            $user = Auth::check() ? (CarpoolShop::get('users/' . $this->customerId()) ?: null) : null;
            $results = $section ? CarpoolShop::search($sectionId, $q, $user) : [];
        } catch (\Throwable $e) {
            Log::warning('Carpool home: ' . $e->getMessage());
            $error = trans('lang.cp_read_error');
        }
        return view('carpool.home', ['q' => $q, 'results' => $results, 'error' => $error, 'currencies' => self::currencies($results),
            'searched' => $q['from'] || $q['to'] || $q['date'] !== '']);
    }

    public function ride(Request $request, $id)
    {
        $seats = $request->query('seats', 1);
        try {
            $offer = CarpoolShop::rideOffer($id, $request->query('from', 0), $request->query('to', null), $seats);
        } catch (\Throwable $e) {
            try {   // a part or seats no longer possible: show the whole ride with one seat
                $offer = CarpoolShop::rideOffer($id, 0, null, 1);
            } catch (\Throwable $e2) {
                return $this->result(false, $this->message($e2, 'cp_ride_unavailable'));
            }
        }
        $driver = CarpoolShop::driverCard(CarpoolShop::get('users/' . ($offer['ride']['driverId'] ?? '')) ?: []);
        $methods = [];
        $balance = 0.0;
        if (Auth::check()) {
            $methods = CarpoolShop::methods(['currency' => $offer['currency'], 'regionId' => $offer['regionId']]);
            $me = CarpoolShop::get('users/' . $this->customerId()) ?: [];
            $balance = is_numeric($me['wallet_amount'] ?? null) ? (float)$me['wallet_amount'] : 0.0;
        }
        return view('carpool.ride', ['offer' => $offer, 'driver' => $driver, 'methods' => $methods, 'balance' => $balance,
            'refundable' => CarpoolShop::refundedIfCancelled($offer['ride'], $offer['section']), 'error' => session('cp_error')]);
    }

    public function book(Request $request, $id)
    {
        $customerId = $this->customerId();
        $back = function ($msg) use ($id, $request) {
            return redirect()->route('carpool.ride', ['id' => $id, 'from' => $request->input('from'), 'to' => $request->input('to'), 'seats' => $request->input('seats')])
                ->with('cp_error', $msg);
        };
        try {
            $c = CarpoolShop::bookingCheckout($id, $request->input('from'), $request->input('to'), $request->input('seats'), $customerId, (string)$request->input('method', ''));
        } catch (\Throwable $e) {
            return $back($this->message($e, 'cp_book_failed'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = CarpoolShop::completeBooking($c['checkoutId'], $customerId);
        } catch (\Throwable $e) {
            CarpoolShop::failBooking($c['checkoutId'], $customerId, $e->getMessage());
            return $back($this->message($e, 'cp_book_failed'));
        }
        return $this->finished($done);
    }

    public function done(Request $request, $id)
    {
        $customerId = $this->customerId();
        try {
            $c = CarpoolShop::loadBooking($id, $customerId);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.cp_unknown'));
        }
        if (in_array($c['status'] ?? '', ['completed', 'refunded_to_wallet'], true)) {
            return $this->finished($c);
        }
        $paid = CarpoolShop::proof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            $done = CarpoolShop::completeBooking($id, $customerId, $paid);
        } catch (\Throwable $e) {
            // paid at the gateway but not recorded here: kept as paid_not_credited (the admin's Rides page lists it)
            Log::error('Carpool paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            CarpoolShop::failBooking($id, $customerId, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.cp_paid_not_done'));
        }
        return $this->finished($done);
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        CarpoolShop::failBooking($id, $this->customerId(), $why);
        return $this->result(false, $why);
    }

    public function myTrips()
    {
        $error = null;
        $trips = [];
        try {
            $trips = CarpoolShop::myTrips($this->customerId());
        } catch (\Throwable $e) {
            Log::warning('Carpool my trips: ' . $e->getMessage());
            $error = trans('lang.cp_read_error');
        }
        $sections = [];
        foreach ($trips as $t) {
            $sid = (string)($t['ride']['sectionId'] ?? '');
            if ($sid !== '' && !array_key_exists($sid, $sections)) {
                $sections[$sid] = CarpoolShop::section($sid);
            }
        }
        $currencies = [];
        foreach ($trips as $t) {
            $code = (string)($t['booking']['currency'] ?? '');
            if ($code !== '' && !isset($currencies[$code])) {
                $currencies[$code] = self::currencyData($code);
            }
        }
        return view('carpool.my_trips', ['trips' => $trips, 'sections' => $sections, 'currencies' => $currencies, 'error' => $error]);
    }

    public function cancel($id)
    {
        try {
            $refund = CarpoolShop::cancel($id, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('carpool.my-trips')->with('cp_error', $this->message($e, 'cp_cancel_failed'));
        }
        return redirect()->route('carpool.my-trips')->with('cp_ok', trans($refund ? 'lang.cp_cancelled_refund' : 'lang.cp_cancelled_no_refund'));
    }

    /* ------------------------------------------------------------ helpers */

    /** The search from the query: from / to {name, latitude, longitude} | null, date 'Y-m-d' | '', seats 1–8. */
    public static function searchQuery(Request $request)
    {
        $place = function ($k) use ($request) {
            $lat = $request->query($k . 'Lat');
            $lng = $request->query($k . 'Lng');
            if (!is_numeric($lat) || !is_numeric($lng) || abs($lat) > 90 || abs($lng) > 180) {
                return null;
            }
            return ['name' => mb_substr(trim((string)$request->query($k . 'Name', '')), 0, 120), 'latitude' => (float)$lat, 'longitude' => (float)$lng];
        };
        $date = (string)$request->query('date', '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return ['from' => $place('from'), 'to' => $place('to'), 'date' => $d && $d->format('Y-m-d') === $date ? $date : '',
            'seats' => max(1, min(CarpoolShop::MAX_SEATS, (int)$request->query('seats', 1)))];
    }

    protected static function currencies(array $results)
    {
        $out = [];
        foreach ($results as $r) {
            $code = strtoupper((string)($r['ride']['currency'] ?? ''));
            if ($code !== '' && !isset($out[$code])) {
                $out[$code] = self::currencyData($code);
            }
        }
        return $out;
    }

    protected static function currencyData($code)
    {
        foreach (\App\Services\EventShop::query('currencies', ['code' => (string)$code], 1) as $c) {
            return $c;
        }
        return [];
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
            Log::warning('Carpool: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function finished(array $c)
    {
        if (($c['status'] ?? '') === 'refunded_to_wallet') {
            return $this->result(false, trans('lang.cp_seats_gone_refunded'));
        }
        return $this->result(true, trans('lang.cp_booked'));
    }

    protected function result($ok, $message)
    {
        return response()->view('carpool.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
