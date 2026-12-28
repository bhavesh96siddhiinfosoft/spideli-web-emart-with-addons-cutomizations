<?php

namespace App\Http\Controllers;

use App\Services\EventShop;
use App\Services\RentalShop as Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Car Rental marketplace on the website (client's point 79; App\Services\RentalShop; the owners work in the driver app and the
 * Store panel, Spideli in the admin). It replaces the old Rental pages (type + package):
 *  - home (HomeController, service "Rental Service"): search (where, pick-up date and time, days or hours, with / without
 *    driver, filters, sort) and the vehicles free then;
 *  - GET  /car-rental/vehicle/{id}               a vehicle (anyone); POST .../book: book and pay (wallet or gateway);
 *  - GET  /car-rental/checkout/{id}/done|failed  the gateways' return pages;
 *  - GET  /car-rental/my-rentals[/{id}]          My car rentals; POST .../cancel, .../extras (pay them), .../review.
 * The shared helpers (customer id, region, currencies, messages) are the Travel controller's.
 */
class RentalShopController extends TravelShopController
{
    public function __construct()
    {
        $this->middleware('auth')->except(['home', 'vehicle']);
    }

    protected function section()
    {
        return Shop::section((string)($_COOKIE['section_id'] ?? ''));
    }

    /** The search: [filters, from (UTC) or null, to (UTC) or null]. */
    protected function filters(Request $request, \DateTimeZone $zone, $today)
    {
        $f = ['city' => mb_substr(trim((string)$request->query('city', '')), 0, 80),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$request->query('date')) && (string)$request->query('date') >= $today ? (string)$request->query('date') : '',
            'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$request->query('time')) ? (string)$request->query('time') : '09:00',
            'unit' => $request->query('unit') === 'hour' ? 'hour' : 'day',
            'days' => max(1, min(Shop::MAX_DAYS, (int)$request->query('days', 1))), 'hours' => max(1, min(Shop::MAX_HOURS, (int)$request->query('hours', 4))),
            'driver' => in_array($request->query('driver'), ['with', 'without'], true) ? $request->query('driver') : '',
            'type' => preg_match(Shop::DOC, (string)$request->query('type')) ? (string)$request->query('type') : '',
            'gearbox' => in_array($request->query('gearbox'), Shop::GEARBOXES, true) ? $request->query('gearbox') : '',
            'fuel' => in_array($request->query('fuel'), Shop::FUELS, true) ? $request->query('fuel') : '',
            'seats' => max(0, min(60, (int)$request->query('seats', 0))), 'maxPrice' => is_numeric($request->query('maxPrice')) ? max(0, (float)$request->query('maxPrice')) : '',
            'sort' => in_array($request->query('sort'), ['price', 'distance', 'newest'], true) ? $request->query('sort') : 'price'];
        $from = $to = null;
        if ($f['date'] !== '') {
            $from = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $f['date'] . ' ' . $f['time'], $zone);
            $to = $from ? $from->modify('+' . ($f['unit'] === 'hour' ? $f['hours'] : $f['days'] * 24) . ' hours') : null;
        }
        return [$f, $from, $to];
    }

    public function home(Request $request)
    {
        $section = $this->section();
        $error = null;
        $region = null;
        $rows = $banners = $types = $features = $cities = [];
        $today = date('Y-m-d');
        $f = [];
        try {
            if (!$section) {
                throw new \RuntimeException('no section');
            }
            $user = Auth::check() ? (Shop::get('users/' . $this->customerId()) ?: null) : null;
            $region = $this->region($section, $user);
            $zone = Shop::zone($region['id'] ?? '');
            $today = (new \DateTimeImmutable('now', $zone))->format('Y-m-d');
            [$f, $from, $to] = $this->filters($request, $zone, $today);
            [$types, $features, $cities] = Shop::lists($section['id']);
            $near = is_numeric($_COOKIE['address_lat'] ?? null) && is_numeric($_COOKIE['address_lng'] ?? null) ? [(float)$_COOKIE['address_lat'], (float)$_COOKIE['address_lng']] : null;
            $rows = Shop::search($section['id'], $region['id'] ?? null, $f, $from, $to, $near);
            $banners = EventShop::banners($section['id']);
        } catch (\Throwable $e) {
            Log::warning('Car rental home: ' . $e->getMessage());
            $error = trans('lang.rmw_read_error');
            $f = $f ?: $this->filters($request, new \DateTimeZone(config('app.timezone')), $today)[0];
        }
        return view('home_page.rental_market_home', ['rows' => $rows, 'f' => $f, 'today' => $today, 'region' => $region, 'banners' => $banners, 'types' => $types,
            'features' => $features, 'cities' => $cities, 'currencies' => $this->currencies(array_values($rows)), 'error' => $error]);
    }

    public function vehicle(Request $request, $id)
    {
        $l = null;
        try {
            $l = Shop::listing($id);
            $ok = Shop::onOffer($l) && Shop::ownerOf($l)[0];
        } catch (\Throwable $e) {
            Log::warning('Car rental vehicle: ' . $e->getMessage());
            $ok = false;
        }
        if (!$ok) {
            return redirect('/')->with('rmw_error', trans('lang.rmw_not_available'));
        }
        $zone = Shop::zone((string)($l['regionId'] ?? ''));
        $settings = Shop::settings((string)($l['regionId'] ?? ''));
        $uid = Auth::check() ? $this->customerId() : null;
        $user = $uid ? (Shop::get('users/' . $uid) ?: []) : null;
        [$code, $cur] = Shop::currencyOf((string)($l['regionId'] ?? ''));
        $methods = $uid ? Shop::methods(['currency' => $code, 'regionId' => (string)($l['regionId'] ?? '')]) : [];
        $taken = $reviews = $features = $types = [];
        try {
            $taken = Shop::takenDays($id, $zone);
            $reviews = Shop::reviews($id);
            [$types, $features] = Shop::lists((string)($l['sectionId'] ?? ''));
        } catch (\Throwable $e) {
            Log::warning('Car rental vehicle lists: ' . $e->getMessage());
        }
        $today = (new \DateTimeImmutable('now', $zone))->format('Y-m-d');
        $owner = Shop::ownerOf($l);
        return view('rental_market.vehicle', ['l' => $l, 'owner' => $owner, 'zone' => $zone, 'settings' => $settings, 'user' => $user, 'uid' => $uid, 'methods' => $methods,
            'currency' => $code, 'currencyData' => $cur, 'balance' => $user ? (float)($user['wallet_amount'] ?? 0) : 0, 'taken' => $taken, 'reviews' => $reviews,
            'features' => $features, 'types' => $types, 'today' => $today, 'q' => $request->query(), 'error' => session('rmw_error')]);
    }

    public function book(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::bookCheckout($id, $request->only(['withDriver', 'unit', 'date', 'time', 'days', 'hours', 'purpose', 'destination', 'licence', 'delivery', 'deliveryAddress']),
                $uid, (string)$request->input('method'));
        } catch (\Throwable $e) {
            return redirect()->route('rmw.vehicle', $id)->withInput()->with('rmw_error', $this->message($e));
        }
        return $this->finishRental($c, $uid, function () use ($id) { return redirect()->route('rmw.vehicle', $id)->withInput(); });
    }

    /** By wallet the checkout is completed now; a gateway takes the customer away. */
    protected function finishRental(array $c, $uid, callable $back)
    {
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = Shop::completeRental($c['checkoutId'], $uid);
        } catch (\Throwable $e) {
            Shop::failRental($c['checkoutId'], $uid, $e->getMessage());
            return $back()->with('rmw_error', $this->message($e));
        }
        return redirect()->route('rmw.booking', $done['bookingId'])->with('rmw_ok', trans(($done['kind'] ?? 'book') === 'extras' ? 'lang.rmw_extras_paid_ok' : 'lang.rmw_booked_ok'));
    }

    public function done(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::loadCheckoutOf($id, $uid);
        } catch (\Throwable $e) {
            return $this->rentalResult(false, trans('lang.rmw_checkout_unknown'));
        }
        if (($c['status'] ?? '') === 'completed') {
            return redirect()->route('rmw.booking', $c['bookingId'])->with('rmw_ok', trans('lang.rmw_booked_ok'));
        }
        if (($c['status'] ?? '') === 'refunded_full') {
            return $this->rentalResult(false, trans('lang.rmw_refunded_full'));
        }
        $paid = Shop::proof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->rentalResult(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            $done = Shop::completeRental($id, $uid, $paid);
        } catch (\Throwable $e) {
            // Paid at the gateway but not recorded here: kept as paid_not_credited for the admin.
            Log::error('Car rental paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            Shop::failRental($id, $uid, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->rentalResult(false, trans('lang.rmw_paid_not_done'));
        }
        if (($done['status'] ?? '') === 'refunded_full') {
            return $this->rentalResult(false, trans('lang.rmw_refunded_full'));
        }
        return redirect()->route('rmw.booking', $done['bookingId'])->with('rmw_ok', trans(($c['kind'] ?? 'book') === 'extras' ? 'lang.rmw_extras_paid_ok' : 'lang.rmw_booked_ok'));
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        Shop::failRental($id, $this->customerId(), $why);
        return $this->rentalResult(false, $why);
    }

    /* ------------------------------------------------------------ My car rentals */

    public function bookings()
    {
        $rows = [];
        $error = null;
        try {
            $rows = Shop::bookings($this->customerId());
        } catch (\Throwable $e) {
            Log::warning('Car rental bookings: ' . $e->getMessage());
            $error = trans('lang.rmw_read_error');
        }
        return view('rental_market.bookings', ['rows' => $rows, 'currencies' => $this->currencies($rows), 'error' => $error]);
    }

    public function booking($id)
    {
        $uid = $this->customerId();
        $b = Shop::booking($id, $uid);
        if (!$b) {
            return redirect()->route('rmw.bookings')->with('rmw_error', trans('lang.rmw_unknown'));
        }
        $l = Shop::listing((string)($b['listingId'] ?? ''));
        $zone = Shop::zone((string)($b['regionId'] ?? ''));
        $settings = Shop::settings((string)($b['regionId'] ?? ''));
        $user = Shop::get('users/' . $uid) ?: [];
        [$code, $cur] = Shop::currencyOf((string)($b['regionId'] ?? ''));
        $owner = null;
        if ($l && in_array(Shop::state($b), ['accepted', 'picked_up', 'returned', 'disputed', 'completed'], true)) {
            [, $ouid, $company] = Shop::ownerOf($l);
            $ou = $ouid !== '' ? (Shop::get('users/' . $ouid) ?: []) : [];
            $owner = ['name' => $company ? (string)($company['name'] ?? '') : trim(($ou['firstName'] ?? '') . ' ' . ($ou['lastName'] ?? '')),
                'phone' => $company ? trim((string)($company['phone']['countryCode'] ?? '') . ' ' . (string)($company['phone']['phoneNumber'] ?? '')) : trim(($ou['countryCode'] ?? '') . ' ' . ($ou['phoneNumber'] ?? ''))];
        }
        return view('rental_market.booking', ['b' => $b, 'l' => $l, 'zone' => $zone, 'settings' => $settings, 'owner' => $owner, 'terms' => Shop::cancelTerms($b, $settings),
            'extras' => Shop::unpaidExtras($b), 'methods' => Shop::methods(['currency' => $code, 'regionId' => (string)($b['regionId'] ?? '')]),
            'currency' => $code, 'currencyData' => $cur, 'balance' => (float)($user['wallet_amount'] ?? 0), 'currencies' => $this->currencies([$b]),
            'ok' => session('rmw_ok'), 'error' => session('rmw_error')]);
    }

    public function cancel($id)
    {
        try {
            Shop::cancel($id, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('rmw.booking', $id)->with('rmw_error', $this->message($e));
        }
        return redirect()->route('rmw.booking', $id)->with('rmw_ok', trans('lang.rmw_cancelled_ok'));
    }

    public function payExtras(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::extrasCheckout($id, $uid, (string)$request->input('method', 'wallet'));
        } catch (\Throwable $e) {
            return redirect()->route('rmw.booking', $id)->with('rmw_error', $this->message($e));
        }
        return $this->finishRental($c, $uid, function () use ($id) { return redirect()->route('rmw.booking', $id); });
    }

    public function review(Request $request, $id)
    {
        try {
            Shop::review($id, $this->customerId(), $request->input('rating'), (string)$request->input('comment', ''));
        } catch (\Throwable $e) {
            return redirect()->route('rmw.booking', $id)->with('rmw_error', $this->message($e));
        }
        return redirect()->route('rmw.booking', $id)->with('rmw_ok', trans('lang.rmw_review_ok'));
    }

    protected function rentalResult($ok, $message)
    {
        return response()->view('rental_market.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
