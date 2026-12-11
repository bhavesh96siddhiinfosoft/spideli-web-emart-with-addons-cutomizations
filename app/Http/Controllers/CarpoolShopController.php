<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\CarpoolProfile;
use App\Services\CarpoolPublish;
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
        $this->middleware('auth')->except(['home', 'ride', 'requestShow', 'requestsMore']);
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
            // the parcel tab's item types are needed in BOTH modes: the page opens on "Find a ride" and the "Send a parcel"
            // tab is switched in the browser (user, 10 Dec: the item type list was empty)
            $parcel = $section ? CarpoolShop::parcelSettings($section) : null;
            $parcelOn = $parcel && $parcel['enabled'];
            $categories = $parcelOn ? CarpoolShop::parcelCategories($parcel) : [];
            if ($q['mode'] === 'parcel') {   // OF3 b, the Quishiba way: the trips with item types, and the senders' requests
                $results = $section ? CarpoolShop::searchParcels($sectionId, $q) : [];
                $all = $section ? CarpoolShop::openRequests($sectionId, null, self::visitorRegion()) : [];
                $requests = array_slice($all, 0, self::REQUESTS_PAGE, true);
                $requestsMore = count($all) > self::REQUESTS_PAGE;
                $people = CarpoolShop::peopleOf(array_merge(array_map(function ($r) { return (string)($r['ride']['driverId'] ?? ''); }, $results), array_column($requests, 'senderId')));
            } else {
                $results = $section ? CarpoolShop::search($sectionId, $q, $user) : [];
            }
            // Publish a ride on the website (user, 11 Dec, as the Poolmate web): the driver's cars, the vehicle types, the car
            // catalogue for "Add vehicle", whether they may publish, and "My published rides" under the tab
            if ($section && $user) {
                $uid = $this->customerId();
                $pub = ['vehicles' => CarpoolPublish::vehicles($uid), 'types' => CarpoolPublish::vehicleTypes($sectionId), 'catalogue' => CarpoolPublish::catalogue(),
                    'can' => CarpoolPublish::canPublish($user, $section), 'myRides' => CarpoolPublish::myRides($uid), 'settings' => CarpoolShop::settings($section),
                    'prefs' => is_array($user['carpoolPreferences'] ?? null) ? $user['carpoolPreferences'] : [], 'woman' => CarpoolShop::isWoman($user),
                    'region' => CarpoolShop::userRegion($user, $section, self::visitorRegion()), 'regionChoices' => CarpoolShop::sectionRegions($section), 'uid' => $uid];
            }
        } catch (\Throwable $e) {
            Log::warning('Carpool home: ' . $e->getMessage());
            $error = trans('lang.cp_read_error');
        }
        $cur = self::currencies($results);
        foreach (array_merge(array_values($requests ?? []), array_values($pub['myRides'] ?? [])) as $rq) {
            $code = strtoupper((string)($rq['currency'] ?? ''));
            if ($code !== '' && !isset($cur[$code])) {
                $cur[$code] = self::currencyData($code);
            }
        }
        return view('carpool.home', ['q' => $q, 'results' => $results, 'error' => $error, 'currencies' => $cur,
            'searched' => $q['from'] || $q['to'] || $q['date'] !== '', 'parcelOn' => $parcelOn ?? false,
            'categories' => $categories ?? [], 'requests' => $requests ?? [], 'people' => $people ?? [], 'requestsMore' => $requestsMore ?? false,
            'pub' => $pub ?? null, 'pane' => $request->query('pane') === 'publish' ? 'publish' : '', 'pubOk' => session('cp_pub_ok'), 'pubErrors' => session('cp_pub_errors', [])]);
    }

    /** "Add vehicle" on the Publish a ride tab (JSON): the new car, or the errors. */
    public function vehicleStore(Request $request)
    {
        $section = CarpoolShop::section((string)($_COOKIE['section_id'] ?? ''));
        if (!$section) {
            return response()->json(['errors' => [trans('lang.cp_ride_unavailable')]], 422);
        }
        try {
            $res = CarpoolPublish::addVehicle($this->customerId(), $section, $request->all());
        } catch (\Throwable $e) {
            return response()->json(['errors' => [$this->message($e, 'cp_pub_failed')]], 422);
        }
        if (!isset($res[1]) || !is_array($res[1])) {
            return response()->json(['errors' => $res], 422);
        }
        [$id, $car] = $res;
        return response()->json(['id' => $id, 'label' => trim($car['makeName'] . ' ' . $car['modelName']) . ' · ' . $car['plateNumber'], 'seats' => $car['seats'], 'vehicleTypeId' => $car['vehicleTypeId']]);
    }

    /**
     * The carpool profile (user, 11 Dec, as the Poolmate web; only in the Carpool section): Verification (the carpool documents),
     * Vehicles, Preferences. ?tab=docs|vehicles|prefs.
     */
    public function profile(Request $request)
    {
        $section = CarpoolShop::section((string)($_COOKIE['section_id'] ?? ''));
        if (!$section) {
            return $this->result(false, trans('lang.cp_prof_only_carpool'));
        }
        $uid = $this->customerId();
        try {
            $user = CarpoolShop::get('users/' . $uid) ?: [];
            $data = ['uid' => $uid, 'user' => $user, 'state' => CarpoolProfile::state($user), 'types' => CarpoolProfile::documentTypes(), 'mine' => CarpoolProfile::myDocuments($uid),
                'vehicles' => CarpoolProfile::vehicles($uid), 'vtypes' => CarpoolProfile::vehicleTypes($section['id']), 'catalogue' => CarpoolProfile::catalogue(),
                'needsDocs' => CarpoolShop::settings($section)['publishNeedsVerification'], 'region' => CarpoolShop::userRegion($user, $section, self::visitorRegion()),
                'regionChoices' => CarpoolShop::sectionRegions($section)];
        } catch (\Throwable $e) {
            Log::warning('Carpool profile: ' . $e->getMessage());
            return $this->result(false, trans('lang.cp_read_error'));
        }
        $tab = in_array($request->query('tab'), ['docs', 'vehicles', 'prefs'], true) ? $request->query('tab') : (session('cp_prof_tab') ?: 'docs');
        return view('carpool.profile', $data + ['tab' => $tab, 'ok' => session('cp_prof_ok'), 'errors_list' => session('cp_prof_errors', [])]);
    }

    /** Verification tab: "Submit for verification". */
    public function profileDocuments(Request $request)
    {
        return $this->profileDo('docs', function ($uid) use ($request) {
            $n = CarpoolProfile::submitDocuments($uid, ['front' => (array)$request->input('front', []), 'back' => (array)$request->input('back', [])]);
            return is_int($n) ? trans('lang.cp_docs_sent') : $n;
        });
    }

    /** Preferences tab: bio, gender, travel preferences. */
    public function profileSave(Request $request)
    {
        return $this->profileDo('prefs', function ($uid) use ($request) {
            $r = CarpoolProfile::saveProfile($uid, $request->all());
            return $r === true ? trans('lang.cp_prof_saved') : $r;
        });
    }

    /** Vehicles tab: add (no id) or edit a car. */
    public function profileVehicle(Request $request, $id = null)
    {
        return $this->profileDo('vehicles', function ($uid, $section) use ($request, $id) {
            $r = CarpoolProfile::addVehicle($uid, $section, $request->all(), $id);
            return isset($r[1]) && is_array($r[1]) ? trans($id ? 'lang.cp_veh_updated' : 'lang.cp_veh_added') : $r;
        });
    }

    /** Vehicles tab: delete a car (not one a ride to come uses). */
    public function profileVehicleDelete($id)
    {
        return $this->profileDo('vehicles', function ($uid) use ($id) {
            $r = CarpoolProfile::deleteVehicle($uid, $id);
            return $r === true ? trans('lang.cp_veh_deleted') : $r;
        });
    }

    /** Runs a profile action for the signed-in customer in the Carpool section; back to the tab with the message or the errors. */
    protected function profileDo($tab, callable $fn)
    {
        $section = CarpoolShop::section((string)($_COOKIE['section_id'] ?? ''));
        $back = route('carpool.profile', ['tab' => $tab]);
        if (!$section) {
            return redirect()->to($back)->with('cp_prof_errors', [trans('lang.cp_prof_only_carpool')]);
        }
        try {
            $res = $fn($this->customerId(), $section);
        } catch (\Throwable $e) {
            return redirect()->to($back)->withInput()->with('cp_prof_errors', [$this->message($e, 'cp_pub_failed')]);
        }
        return is_array($res) ? redirect()->to($back)->withInput()->with('cp_prof_errors', $res) : redirect()->to($back)->with('cp_prof_ok', $res);
    }

    /** Publish a ride (Poolmate's step 4): back to the Publish tab with "My published rides", or with the errors. */
    public function publish(Request $request)
    {
        $section = CarpoolShop::section((string)($_COOKIE['section_id'] ?? ''));
        $back = url('/') . '?pane=publish#cp_card';
        if (!$section) {
            return redirect()->to($back)->with('cp_pub_errors', [trans('lang.cp_ride_unavailable')]);
        }
        $in = $request->all();
        $in['stops'] = json_decode((string)$request->input('stopsJson', '[]'), true) ?: [];
        $in['legKm'] = json_decode((string)$request->input('legKmJson', '[]'), true) ?: [];
        $in['legMin'] = json_decode((string)$request->input('legMinJson', '[]'), true) ?: [];
        try {
            $res = CarpoolPublish::publish($this->customerId(), $section, $in);
        } catch (\Throwable $e) {
            return redirect()->to($back)->withInput()->with('cp_pub_errors', [$this->message($e, 'cp_pub_failed')]);
        }
        if (is_array($res)) {
            return redirect()->to($back)->withInput()->with('cp_pub_errors', $res);
        }
        return redirect()->to(url('/') . '?pane=publish#cp_my_rides')->with('cp_pub_ok', trans('lang.cp_pub_done'));
    }

    /** Shipping requests shown at a time on the home, and per "View more" (user, 10 Dec, as on Quishiba). */
    const REQUESTS_PAGE = 6;

    /** The visitor's region as the site's region detection keeps it (cookie active_region_id); '' = unknown, show all. */
    public static function visitorRegion()
    {
        $r = (string)($_COOKIE['active_region_id'] ?? '');
        return preg_match(CarpoolShop::DOC, $r) ? $r : '';
    }

    /** "View more": the next shipping requests' cards from ?offset, as HTML, and the next offset (null = no more). */
    public function requestsMore(Request $request)
    {
        $offset = max(0, min(5000, (int)$request->query('offset', 0)));
        $sectionId = (string)($_COOKIE['section_id'] ?? '');
        $html = '';
        $next = null;
        try {
            $section = CarpoolShop::section($sectionId);
            $all = $section ? CarpoolShop::openRequests($sectionId, null, self::visitorRegion()) : [];
            $page = array_slice($all, $offset, self::REQUESTS_PAGE, true);
            $people = CarpoolShop::peopleOf(array_column($page, 'senderId'));
            $cur = [];
            foreach ($page as $rq) {
                $code = strtoupper((string)($rq['currency'] ?? ''));
                if ($code !== '' && !isset($cur[$code])) {
                    $cur[$code] = self::currencyData($code);
                }
            }
            foreach ($page as $rid => $rq) {
                $html .= view('carpool._request_card', ['rid' => $rid, 'rq' => $rq, 'people' => $people, 'currencies' => $cur])->render();
            }
            $next = $offset + count($page) < count($all) ? $offset + count($page) : null;
        } catch (\Throwable $e) {
            Log::warning('Carpool requests more: ' . $e->getMessage());
        }
        return response()->json(['html' => $html, 'next' => $next]);
    }

    public function ride(Request $request, $id)
    {
        if ($request->query('mode') === 'parcel') {
            return $this->parcelRide($request, $id);
        }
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

    /** OF3 b: the ride page for sending a parcel (category, weight, contents, receiver, price, payment). */
    protected function parcelRide(Request $request, $id)
    {
        try {
            $offer = CarpoolShop::parcelOffer($id, $request->query('from', 0), $request->query('to', null), $request->query('type'), $request->query('qty', 1));
        } catch (\Throwable $e) {
            try {   // a part or quantity no longer possible: the whole ride, 1 of its first item type
                $offer = CarpoolShop::parcelOffer($id, 0, null, $request->query('type'), 1);
            } catch (\Throwable $e2) {
                try {
                    $offer = CarpoolShop::parcelOffer($id, 0, null, null, 1);
                } catch (\Throwable $e3) {
                    return $this->result(false, $this->message($e3, 'cp_ride_unavailable'));
                }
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
        return view('carpool.ride_parcel', ['offer' => $offer, 'driver' => $driver, 'methods' => $methods, 'balance' => $balance, 'error' => session('cp_error')]);
    }

    public function book(Request $request, $id)
    {
        if ($request->input('kind') === 'parcel') {
            return $this->bookParcel($request, $id);
        }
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

    /** OF3 b: pays a parcel (D13, D16): by wallet at once, otherwise the gateway. */
    protected function bookParcel(Request $request, $id)
    {
        $customerId = $this->customerId();
        $back = function ($msg) use ($id, $request) {
            return redirect()->route('carpool.ride', ['id' => $id, 'mode' => 'parcel', 'from' => $request->input('from'), 'to' => $request->input('to'), 'type' => $request->input('type'), 'qty' => $request->input('qty')])
                ->withInput()->with('cp_error', $msg);
        };
        try {
            $c = CarpoolShop::parcelCheckout($id, $request->input('from'), $request->input('to'), $request->input('type'), $request->input('qty'),
                $request->only(['contents', 'receiverName', 'receiverPhone']), $customerId, (string)$request->input('method', ''));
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
        $codes = [];   // OF3 b (D14): the delivery code of each parcel still on its way, for its sender
        foreach ($trips as $bid => $t) {
            if (($t['booking']['kind'] ?? '') === 'parcel' && in_array($t['booking']['status'] ?? '', ['requested', 'accepted'], true)) {
                $codes[$bid] = CarpoolShop::deliveryCode($bid, $this->customerId());
            }
        }
        $myRequests = [];
        try {
            $myRequests = CarpoolShop::myRequests($this->customerId());
        } catch (\Throwable $e) {
            Log::warning('Carpool my requests: ' . $e->getMessage());
        }
        return view('carpool.my_trips', ['trips' => $trips, 'sections' => $sections, 'currencies' => $currencies, 'error' => $error, 'codes' => $codes, 'myRequests' => $myRequests]);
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

    /* ------------------------------------------------------------ senders' requests and travellers' offers (OF3 b, D24, D25) */

    public function requestNew()
    {
        $section = CarpoolShop::section((string)($_COOKIE['section_id'] ?? ''));
        $parcel = $section ? CarpoolShop::parcelSettings($section) : null;
        if (!$parcel || !$parcel['enabled']) {
            return $this->result(false, trans('lang.cp_ride_unavailable'));
        }
        $categories = CarpoolShop::parcelCategories($parcel);
        $units = $maxKg = $icons = [];
        foreach ($categories as $cid => $t) {
            $units[$cid] = CarpoolShop::unitOf($parcel, $cid);
            $maxKg[$cid] = CarpoolShop::maxKgOf($parcel, $cid);
            $icons[$cid] = CarpoolShop::iconOf($parcel, $cid);
        }
        // the customer's region, shown (not chosen), and its dial code for the receiver's phone (user, 10 Dec)
        // (user, 11 Dec) with the header's region and, when nothing matches, a choice among the section's regions
        $region = CarpoolShop::userRegion(CarpoolShop::get('users/' . $this->customerId()) ?: null, $section, self::visitorRegion(), (string)old('regionId', (string)request()->query('regionId', '')));
        return view('carpool.request_new', ['categories' => $categories, 'units' => $units, 'maxKg' => $maxKg, 'icons' => $icons, 'region' => $region,
            'regionChoices' => $region ? [] : CarpoolShop::sectionRegions($section),
            'errors_list' => session('cp_errors', [])]);
    }

    public function requestStore(Request $request)
    {
        try {
            $res = CarpoolShop::createRequest((string)($_COOKIE['section_id'] ?? ''), $this->customerId(), $request->all());
        } catch (\Throwable $e) {
            return redirect()->route('carpool.requests.new')->withInput()->with('cp_errors', [$this->message($e, 'cp_book_failed')]);
        }
        if (is_array($res)) {
            return redirect()->route('carpool.requests.new')->withInput()->with('cp_errors', $res);
        }
        return redirect()->route('carpool.requests.show', $res)->with('cp_ok', trans('lang.cp_request_posted'));
    }

    public function requestShow($id)
    {
        try {
            [$req, $offers] = CarpoolShop::requestWithOffers($id);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.cp_unknown'));
        }
        $me = Auth::check() ? $this->customerId() : null;
        $mine = $me !== null && (string)($req['senderId'] ?? '') === (string)$me;
        $section = CarpoolShop::section($req['sectionId'] ?? '');
        $rides = $methods = [];
        $balance = 0.0;
        $canOffer = false;
        $myOffer = null;
        if ($me !== null && !$mine && $section) {
            $rides = CarpoolShop::travellerRides($req['sectionId'], $me);
            $u = CarpoolShop::get('users/' . $me) ?: [];
            $canOffer = !CarpoolShop::settings($section)['publishNeedsVerification'] || ($u['carpoolDocumentVerify'] ?? null) === true;
            foreach ($offers as $oid => $o) {
                if (($o['travellerId'] ?? '') === $me && ($o['status'] ?? '') === 'pending') {
                    $myOffer = $o + ['id' => $oid];
                }
            }
        }
        if ($mine) {
            $methods = CarpoolShop::methods(['currency' => (string)($req['currency'] ?? ''), 'regionId' => (string)($req['regionId'] ?? '')]);
            $u = CarpoolShop::get('users/' . $me) ?: [];
            $balance = is_numeric($u['wallet_amount'] ?? null) ? (float)$u['wallet_amount'] : 0.0;
        }
        $people = CarpoolShop::peopleOf(array_merge([(string)($req['senderId'] ?? '')], array_column($offers, 'travellerId')));
        $offerRides = [];
        foreach (array_unique(array_filter(array_column($offers, 'rideId'))) as $rid) {
            if (preg_match(CarpoolShop::DOC, (string)$rid)) {
                $offerRides[$rid] = CarpoolShop::get('carpool_rides/' . $rid);
            }
        }
        return view('carpool.request', ['req' => $req, 'offers' => $offers, 'mine' => $mine, 'rides' => $rides, 'canOffer' => $canOffer, 'myOffer' => $myOffer,
            'methods' => $methods, 'balance' => $balance, 'people' => $people, 'offerRides' => $offerRides, 'currency' => self::currencyData((string)($req['currency'] ?? '')),
            'state' => CarpoolShop::requestState($req), 'signedIn' => $me !== null]);
    }

    public function offerStore(Request $request, $id)
    {
        try {
            CarpoolShop::makeOffer($id, $this->customerId(), (string)$request->input('rideId'), $request->input('price'), (string)$request->input('note', ''));
        } catch (\Throwable $e) {
            return redirect()->route('carpool.requests.show', $id)->withInput()->with('cp_error', $this->message($e, 'cp_book_failed'));
        }
        return redirect()->route('carpool.requests.show', $id)->with('cp_ok', trans('lang.cp_offer_sent'));
    }

    public function offerWithdraw($id)
    {
        try {
            $rid = CarpoolShop::withdrawOffer($id, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('carpool.my-trips')->with('cp_error', $this->message($e, 'cp_unknown'));
        }
        return redirect()->route('carpool.requests.show', $rid)->with('cp_ok', trans('lang.cp_offer_withdrawn_ok'));
    }

    public function requestClose($id)
    {
        try {
            CarpoolShop::closeRequest($id, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('carpool.requests.show', $id)->with('cp_error', $this->message($e, 'cp_unknown'));
        }
        return redirect()->route('carpool.my-trips')->with('cp_ok', trans('lang.cp_request_closed_ok'));
    }

    /** The sender accepts an offer and pays it (D24): by wallet at once, otherwise the gateway; then an accepted parcel. */
    public function offerAccept(Request $request, $id, $offerId)
    {
        $customerId = $this->customerId();
        try {
            $c = CarpoolShop::offerCheckout($id, $offerId, $customerId, (string)$request->input('method', ''));
        } catch (\Throwable $e) {
            return redirect()->route('carpool.requests.show', $id)->with('cp_error', $this->message($e, 'cp_book_failed'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = CarpoolShop::completeBooking($c['checkoutId'], $customerId);
        } catch (\Throwable $e) {
            CarpoolShop::failBooking($c['checkoutId'], $customerId, $e->getMessage());
            return redirect()->route('carpool.requests.show', $id)->with('cp_error', $this->message($e, 'cp_book_failed'));
        }
        return $this->finished($done);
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
        $w = $request->query('weight');
        return ['from' => $place('from'), 'to' => $place('to'), 'date' => $d && $d->format('Y-m-d') === $date ? $date : '',
            'seats' => max(1, min(CarpoolShop::MAX_SEATS, (int)$request->query('seats', 1))),
            'mode' => $request->query('mode') === 'parcel' ? 'parcel' : 'ride',
            'weightKg' => is_numeric($w) && $w >= 0.1 && $w <= 500 ? round((float)$w, 1) : 1.0,
            'categoryId' => preg_match(CarpoolShop::DOC, (string)$request->query('type', '')) ? (string)$request->query('type') : '',
            'quantity' => is_numeric($request->query('qty')) && $request->query('qty') > 0 && $request->query('qty') <= 500 ? (float)$request->query('qty') : null,
            'tab' => $request->query('tab') === 'requests' ? 'requests' : 'trips'];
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
        $parcel = ($c['kind'] ?? '') === 'parcel';
        if (($c['status'] ?? '') === 'refunded_to_wallet') {
            return $this->result(false, trans($parcel ? 'lang.cp_space_gone_refunded' : 'lang.cp_seats_gone_refunded'));
        }
        if ($parcel) {   // D14: the sender sees the receiver's code at once (and in My trips)
            $code = (string)($c['deliveryCode'] ?? '') ?: CarpoolShop::deliveryCode((string)($c['bookingId'] ?? ''), $this->customerId());
            return response()->view('carpool.result', ['ok' => true, 'message' => trans('lang.cp_parcel_booked'), 'code' => $code, 'title' => trans('lang.cp_parcel_booked_title')]);
        }
        return $this->result(true, trans('lang.cp_booked'));
    }

    protected function result($ok, $message)
    {
        return response()->view('carpool.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
