<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\EventShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * F5: the Event Service on the website (App\Services\EventShop).
 *  - home: the Event section's home (HomeController sends "Event Service" here): banners, categories, events;
 *  - GET  /events/{id}                      the event page; signed-in customers choose tickets and how to pay;
 *  - POST /events/{id}/buy                  pays: by wallet at once, otherwise starts the gateway;
 *  - GET  /event-checkout/{id}/done|failed  the gateway's success / failure page;
 *  - GET  /my-tickets, /my-tickets/{order}  the customer's orders and their QR tickets.
 * Buying needs the website sign-in (as #114); the app's own page comes later, once the app developer confirms.
 */
class EventShopController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['home', 'show']);
    }

    public function home(Request $request)
    {
        $sectionId = (string)($_COOKIE['section_id'] ?? '');
        $error = null;
        $events = $categories = $banners = [];
        try {
            $events = EventShop::events($sectionId);
            $categories = EventShop::categories();
            $banners = EventShop::banners($sectionId);
        } catch (\Throwable $e) {
            Log::warning('Events home: ' . $e->getMessage());
            $error = trans('lang.event_read_error');
        }
        $category = (string)$request->query('category', '');
        $q = trim((string)$request->query('q', ''));
        $only = in_array($request->query('list'), ['featured', 'week'], true) ? $request->query('list') : '';   // "See All" of a section
        $weekEnd = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('+7 days');
        $thisWeek = function ($e) use ($weekEnd) {
            return ($e['startAt'] ?? null) instanceof \DateTimeInterface && $e['startAt'] <= $weekEnd;
        };
        $list = array_filter($events, function ($e) use ($category, $q, $only, $thisWeek) {
            if ($category !== '' && ($e['categoryId'] ?? '') !== $category) {
                return false;
            }
            if (($only === 'featured' && empty($e['isFeatured'])) || ($only === 'week' && !$thisWeek($e))) {
                return false;
            }
            return $q === '' || mb_stripos(($e['title'] ?? '') . ' ' . ($e['venueName'] ?? '') . ' ' . ($e['categoryName'] ?? ''), $q) !== false;
        });
        return view('home_page.event_home', [
            'events' => $list,
            'featured' => array_filter($events, function ($e) { return !empty($e['isFeatured']); }),
            'week' => array_filter($events, $thisWeek),
            'only' => $only,
            'categories' => $categories,
            'banners' => $banners,
            'category' => $category,
            'q' => $q,
            'currencies' => $this->currencies($events),
            'error' => $error,
        ]);
    }

    public function show($id)
    {
        try {
            $d = EventShop::event($id);
            $similar = EventShop::similar($d['event']);
        } catch (\Throwable $e) {
            return $this->result(false, $this->message($e, 'event_unavailable'));
        }
        $methods = [];
        $balance = 0.0;
        if (Auth::check() && in_array($d['state'], ['available', 'almost_sold_out'], true)) {
            try {
                $methods = EventShop::methods(['currency' => $d['currency'], 'regionId' => (string)($d['event']['regionId'] ?? '')]);
                $customer = EventShop::get('users/' . $this->customerId()) ?: [];
                $balance = is_numeric($customer['wallet_amount'] ?? null) ? (float)$customer['wallet_amount'] : 0.0;
            } catch (\Throwable $e) {
                Log::warning('Event page methods: ' . $e->getMessage());
            }
        }
        return response()->view('events.show', $d + [
            'similar' => $similar, 'methods' => $methods, 'balance' => $balance,
            'currencies' => $this->currencies($similar), 'error' => session('event_error'),
        ]);
    }

    public function buy(Request $request, $id)
    {
        $method = (string)$request->input('method', '');
        $qty = (array)$request->input('qty', []);
        $customerId = $this->customerId();
        try {
            $c = EventShop::eventCheckout($id, $qty, $customerId, $method);
        } catch (\Throwable $e) {
            return redirect()->route('events.show', $id)->with('event_error', $this->message($e, 'event_unavailable'))->withInput();
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            $done = EventShop::completeEvent($c['checkoutId'], $customerId);
        } catch (\Throwable $e) {
            EventShop::failEventCheckout($c['checkoutId'], $customerId, $e->getMessage());
            return redirect()->route('events.show', $id)->with('event_error', $this->message($e, 'event_buy_failed'))->withInput();
        }
        return $this->finished($done);
    }

    public function done(Request $request, $id)
    {
        $customerId = $this->customerId();
        try {
            $c = EventShop::loadEventCheckout($id, $customerId);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.event_checkout_unknown'));
        }
        if (in_array($c['status'] ?? '', ['completed', 'refunded_sold_out'], true)) {
            return $this->finished($c);
        }
        $paid = EventShop::eventProof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.event_not_confirmed'));
        }
        try {
            $done = EventShop::completeEvent($id, $customerId, $paid);
        } catch (\Throwable $e) {
            // paid at the gateway but not completed here: kept as paid_not_credited for the admin
            Log::error('Event tickets paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            EventShop::failEventCheckout($id, $customerId, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.event_paid_not_done'));
        }
        return $this->finished($done);
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        EventShop::failEventCheckout($id, $this->customerId(), $why);
        return $this->result(false, $why);
    }

    public function myTickets()
    {
        try {
            $orders = EventShop::myOrders($this->customerId());
        } catch (\Throwable $e) {
            Log::warning('My tickets: ' . $e->getMessage());
            return $this->result(false, trans('lang.event_read_error'));
        }
        return view('events.my_tickets', ['orders' => $orders, 'currencies' => $this->currencies(array_column($orders, 'event'))]);
    }

    public function order($orderId)
    {
        try {
            $o = EventShop::myOrder($orderId, $this->customerId());
        } catch (\Throwable $e) {
            return $this->result(false, $this->message($e, 'event_order_unknown'));
        }
        return view('events.order', ['order' => $o, 'currencies' => $this->currencies([$o['event'] + ['currency' => $o['currency'] ?? '']]),
            'justBought' => (bool)session('event_just_bought')]);
    }

    // ------------------------------------------------------------------------------------------------------------

    protected function finished(array $c)
    {
        if (($c['status'] ?? '') === 'refunded_sold_out') {
            return $this->result(false, trans('lang.event_refunded_sold_out'));
        }
        return redirect()->route('my-tickets.order', $c['orderId'])->with('event_just_bought', true);
    }

    /** The signed-in customer's Firestore id (users/{id}). */
    protected function customerId()
    {
        $user = VendorUsers::where('email', Auth::user()->email)->first();
        abort_if(!$user || !$user->uuid, 403);
        return $user->uuid;
    }

    /** currency code => its currencies document (symbol, position, decimals), for the prices shown. */
    protected function currencies($events)
    {
        $out = [];
        try {
            $codes = [];
            foreach ($events as $e) {
                if (!empty($e['currency'])) {
                    $codes[strtoupper($e['currency'])] = true;
                }
            }
            if ($codes) {
                foreach (EventShop::query('currencies') as $c) {
                    $code = strtoupper((string)($c['code'] ?? ''));
                    if (isset($codes[$code])) {
                        $out[$code] = $c + ['decimal_degits' => EventShop::decimals($code)];
                        $out[$code]['decimal_degits'] = EventShop::decimals($code);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Event currencies: ' . $e->getMessage());
        }
        return $out;
    }

    protected function message(\Throwable $e, $fallback)
    {
        if (!$e instanceof \RuntimeException) {
            Log::warning('Event tickets: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function result($ok, $message)
    {
        return response()->view('events.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
