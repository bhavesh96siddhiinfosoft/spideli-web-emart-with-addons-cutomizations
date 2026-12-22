<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\EventShop;
use App\Services\TravelShop as Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Travel on the website (App\Services\TravelShop; the companies work in the Store panel, Spideli in the admin):
 *  - home (HomeController, service "Travel Service"): search from / to / date, the departures of that day with the seats left;
 *  - GET  /travel/departure/{id}            a departure (anyone); POST .../book: book and pay (wallet or gateway);
 *  - GET  /travel/checkout/{id}/done|failed the gateways' return pages;
 *  - GET  /travel/my-tickets[/{code}]       My tickets and a ticket with its QR code; POST .../cancel; GET|POST .../change.
 */
class TravelShopController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['home', 'departure', 'places']);
    }

    protected function section()
    {
        return Shop::section((string)($_COOKIE['section_id'] ?? ''));
    }

    /** The customer's region in the section (the account's; the header's for a visitor), or null. */
    protected function region(array $section, array $user = null)
    {
        $visitor = (string)($_COOKIE['active_region_id'] ?? '');
        if ($user) {
            return Shop::userRegion($user, $section, $visitor);
        }
        $regions = Shop::regions($section);
        return isset($regions[$visitor]) ? ['id' => $visitor, 'name' => $regions[$visitor]] : null;
    }

    /** Today (Y-m-d) in the region's country, else the site's zone. */
    protected function today($regionId)
    {
        $tz = config('app.timezone');
        try {
            $r = $regionId ? (Shop::get('regions/' . $regionId) ?: []) : [];
            $cc = strtoupper((string)($r['countryCode'] ?? ''));
            $zones = preg_match('/^[A-Z]{2}$/', $cc) ? \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $cc) : [];
            $tz = $zones[0] ?? $tz;
        } catch (\Throwable $e) {
        }
        return (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
    }

    public function home(Request $request)
    {
        $section = $this->section();
        $error = null;
        $region = null;
        $from = $to = $pairs = $rows = $banners = $cards = [];
        $today = date('Y-m-d');
        try {
            if (!$section) {
                throw new \RuntimeException('no section');
            }
            $user = Auth::check() ? (Shop::get('users/' . $this->customerId()) ?: null) : null;
            $region = $this->region($section, $user);
            [$from, $to, $pairs] = Shop::cities($section['id'], $region['id'] ?? null);
            $cards = Shop::routeCards($section['id'], $region['id'] ?? null);
            $today = $this->today($region['id'] ?? '');
            $banners = EventShop::banners($section['id']);
        } catch (\Throwable $e) {
            Log::warning('Travel home: ' . $e->getMessage());
            $error = trans('lang.trw_read_error');
        }
        $f = ['from' => mb_substr(trim((string)$request->query('from', '')), 0, 80), 'to' => mb_substr(trim((string)$request->query('to', '')), 0, 80),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$request->query('date')) && (string)$request->query('date') >= $today ? (string)$request->query('date') : $today];
        $searched = $f['from'] !== '' || $f['to'] !== '';
        if ($section && !$error && $searched) {
            try {
                $rows = Shop::search($section['id'], $region['id'] ?? null, $f['from'], $f['to'], $f['date']);
            } catch (\Throwable $e) {
                Log::warning('Travel search: ' . $e->getMessage());
                $error = trans('lang.trw_read_error');
            }
        }
        return view('home_page.travel_home', ['from' => $from, 'to' => $to, 'pairs' => $pairs, 'rows' => $rows, 'f' => $f, 'searched' => $searched, 'today' => $today,
            'region' => $region, 'banners' => $banners, 'cards' => $cards, 'currencies' => $this->currencies(array_merge(array_values($rows), array_values($cards))), 'error' => $error]);
    }

    /** The search boxes' cities (Select2, user 22 Dec): JSON {results: [{id, text, places}]} for the section and region of the home. */
    public function places(Request $request)
    {
        $results = [];
        try {
            $section = $this->section();
            if ($section) {
                $user = Auth::check() ? (Shop::get('users/' . $this->customerId()) ?: null) : null;
                $region = $this->region($section, $user);
                $rid = (string)($region['id'] ?? '');
                $routes = \Illuminate\Support\Facades\Cache::remember('trw_routes_' . $section['id'] . '_' . $rid, 60, function () use ($section, $rid) {
                    return Shop::liveRoutes($section['id'], $rid !== '' ? $rid : null);
                });
                $results = Shop::placeOptions($routes, (string)$request->query('side'), mb_substr((string)$request->query('q', ''), 0, 60), mb_substr(trim((string)$request->query('from', '')), 0, 80));
            }
        } catch (\Throwable $e) {
            Log::warning('Travel places: ' . $e->getMessage());
        }
        return response()->json(['results' => $results]);
    }

    public function departure($id)
    {
        $dep = null;
        try {
            $dep = Shop::departure($id);
        } catch (\Throwable $e) {
            Log::warning('Travel departure: ' . $e->getMessage());
        }
        if (!$dep) {
            return redirect('/')->with('trw_error', trans('lang.trw_not_on_sale'));
        }
        $uid = Auth::check() ? $this->customerId() : null;
        $user = $uid ? (Shop::get('users/' . $uid) ?: []) : null;
        [$code, $cur] = Shop::currencyOf((string)($dep['regionId'] ?? ''));
        $methods = $uid ? Shop::methods(['currency' => $code, 'regionId' => (string)($dep['regionId'] ?? '')]) : [];
        return view('travel.departure', ['dep' => $dep, 'onSale' => Shop::onSale($dep, $dep['company']), 'user' => $user, 'methods' => $methods,
            'currency' => $code, 'currencyData' => $cur, 'balance' => $user ? (float)($user['wallet_amount'] ?? 0) : 0, 'error' => session('trw_error')]);
    }

    public function book(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::bookCheckout($id, (string)$request->input('classKey'), (array)$request->input('passengers', []), $uid, (string)$request->input('method'));
        } catch (\Throwable $e) {
            return redirect()->route('trw.departure', $id)->withInput()->with('trw_error', $this->message($e));
        }
        return $this->finish($c, $uid, function () use ($id) { return redirect()->route('trw.departure', $id)->withInput(); });
    }

    /** By wallet the checkout is completed now; a gateway takes the customer away. */
    protected function finish(array $c, $uid, callable $back)
    {
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = Shop::completeTravel($c['checkoutId'], $uid);
        } catch (\Throwable $e) {
            Shop::failTravel($c['checkoutId'], $uid, $e->getMessage());
            return $back()->with('trw_error', $this->message($e));
        }
        return redirect()->route('trw.trip', $done['bookingId'])->with('trw_ok', trans(($done['kind'] ?? 'book') === 'move' ? 'lang.trw_changed_ok' : 'lang.trw_booked_ok'));
    }

    public function done(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::loadCheckoutOf($id, $uid);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.trw_checkout_unknown'));
        }
        if (($c['status'] ?? '') === 'completed') {
            return redirect()->route('trw.trip', $c['bookingId'])->with('trw_ok', trans('lang.trw_booked_ok'));
        }
        if (($c['status'] ?? '') === 'refunded_full') {
            return $this->result(false, trans('lang.trw_refunded_full'));
        }
        $paid = Shop::proof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            $done = Shop::completeTravel($id, $uid, $paid);
        } catch (\Throwable $e) {
            // Paid at the gateway but not recorded here: kept as paid_not_credited for the admin.
            Log::error('Travel ticket paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            Shop::failTravel($id, $uid, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.trw_paid_not_done'));
        }
        if (($done['status'] ?? '') === 'refunded_full') {
            return $this->result(false, trans('lang.trw_refunded_full'));
        }
        return redirect()->route('trw.trip', $done['bookingId'])->with('trw_ok', trans(($c['kind'] ?? 'book') === 'move' ? 'lang.trw_changed_ok' : 'lang.trw_booked_ok'));
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        Shop::failTravel($id, $this->customerId(), $why);
        return $this->result(false, $why);
    }

    /* ------------------------------------------------------------ My tickets */

    public function trips()
    {
        $uid = $this->customerId();
        $rows = [];
        $error = null;
        try {
            $rows = Shop::trips($uid);
        } catch (\Throwable $e) {
            Log::warning('Travel trips: ' . $e->getMessage());
            $error = trans('lang.trw_read_error');
        }
        return view('travel.trips', ['rows' => $rows, 'currencies' => $this->currencies($rows), 'error' => $error]);
    }

    public function trip($code)
    {
        try {
            $b = Shop::trip($code, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('trw.trips')->with('trw_error', $this->message($e));
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return view('travel.trip', ['b' => $b, 'state' => Shop::state($b, $now), 'missed' => Shop::missed($b, $now), 'currencies' => $this->currencies([$b]),
            'ok' => session('trw_ok'), 'error' => session('trw_error')]);
    }

    public function cancel($code)
    {
        try {
            Shop::cancel($code, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('trw.trip', $code)->with('trw_error', $this->message($e));
        }
        return redirect()->route('trw.trip', $code)->with('trw_ok', trans('lang.trw_cancelled_ok'));
    }

    public function moveForm($code)
    {
        $uid = $this->customerId();
        try {
            $o = Shop::moveOptions($code, $uid);
        } catch (\Throwable $e) {
            return redirect()->route('trw.trip', $code)->with('trw_error', $this->message($e));
        }
        $user = Shop::get('users/' . $uid) ?: [];
        [$cc, $cur] = Shop::currencyOf((string)($o['booking']['regionId'] ?? ''));
        return view('travel.change', $o + ['methods' => Shop::methods(['currency' => $cc, 'regionId' => (string)($o['booking']['regionId'] ?? '')]), 'currency' => $cc,
            'currencyData' => $cur, 'balance' => (float)($user['wallet_amount'] ?? 0), 'error' => session('trw_error')]);
    }

    public function move(Request $request, $code)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::moveCheckout($code, $uid, (string)$request->input('departureId'), (string)$request->input('method', 'wallet'));
        } catch (\Throwable $e) {
            return redirect()->route('trw.move', $code)->with('trw_error', $this->message($e));
        }
        return $this->finish($c, $uid, function () use ($code) { return redirect()->route('trw.move', $code); });
    }

    /* ------------------------------------------------------------ helpers */

    protected function currencies(array $rows)
    {
        $out = [];
        $seen = [];
        foreach ($rows as $r) {
            $rid = (string)($r['regionId'] ?? '');
            if ($rid === '' || isset($seen[$rid])) {
                continue;
            }
            $seen[$rid] = true;
            [$code, $cur] = Shop::currencyOf($rid);
            if ($code !== '') {
                $out[$code] = $cur;
            }
        }
        return $out;
    }

    protected function customerId()
    {
        $user = VendorUsers::where('email', Auth::user()->email)->first();
        abort_if(!$user || !$user->uuid, 403);
        return $user->uuid;
    }

    protected function message(\Throwable $e)
    {
        if (!$e instanceof \RuntimeException) {
            Log::warning('Travel: ' . $e->getMessage());
            return trans('lang.trw_failed');
        }
        return $e->getMessage();
    }

    protected function result($ok, $message)
    {
        return response()->view('travel.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
