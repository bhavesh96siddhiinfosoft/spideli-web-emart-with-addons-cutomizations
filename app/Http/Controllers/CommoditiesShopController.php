<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\CommoditiesShop as Shop;
use App\Services\EventShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Commodities on the website (App\Services\CommoditiesShop; the operator's side is the admin):
 *  - home (HomeController, service "Commodities Service"): Available / Needs, search, the published posts;
 *  - GET  /commodities/item/{id}                  a post (anyone); POST .../interest: "I'm interested";
 *  - GET  /commodities/post, POST                 post an offer or a need (approved documents only);
 *  - GET  /my-commodities                         my posts, my interests, my deals; POST /my-commodities/{id}/withdraw|extend;
 *  - GET  /commodities/documents, POST            the Commodities documents (C1);
 *  - GET  /commodities/deal/{id}/pay, POST        pay a deal through Spideli (wallet or gateway); the gateways' return pages
 *                                                 /commodities/deal/checkout/{id}/done|failed.
 */
class CommoditiesShopController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['home', 'show']);
    }

    /** The section chosen in the header, or null. */
    protected function section()
    {
        return Shop::section((string)($_COOKIE['section_id'] ?? ''));
    }

    public function home(Request $request)
    {
        $section = $this->section();
        $items = $banners = [];
        $cats = $products = [];
        $error = null;
        $user = null;
        $region = null;
        try {
            if (!$section) {
                throw new \RuntimeException('no section');
            }
            if (Auth::check()) {
                $user = Shop::get('users/' . $this->customerId()) ?: null;
            }
            // the customer's region (user, 16 Dec): the account's, else the region chosen in the header; none = every region
            $region = $this->region($section, $user);
            $items = array_filter(Shop::browse($section['id']), function ($c) use ($region) { return !$region || ($c['regionId'] ?? '') === $region['id']; });
            [$cats, $products] = Shop::products();
            $banners = EventShop::banners($section['id']);
        } catch (\Throwable $e) {
            Log::warning('Commodities home: ' . $e->getMessage());
            $error = trans('lang.cm_read_error');
        }
        $f = [
            'side' => in_array($request->query('side'), Shop::SECTIONS, true) ? $request->query('side') : 'available',
            'kind' => in_array($request->query('kind'), Shop::KINDS, true) ? $request->query('kind') : '',
            'product' => isset($products[$request->query('product')]) ? (string)$request->query('product') : '',
            'q' => mb_substr(trim((string)$request->query('q', '')), 0, 60),
        ];
        $counts = ['available' => 0, 'needs' => 0];
        foreach ($items as $c) {
            $counts[$c['section'] ?? 'available'] = ($counts[$c['section'] ?? 'available'] ?? 0) + 1;
        }
        return view('home_page.commodities_home', [
            'items' => array_filter($items, function ($c) use ($f) { return Shop::matches($c, $f); }),
            'counts' => $counts, 'cats' => $cats, 'products' => $products, 'banners' => $banners, 'f' => $f,
            'filtered' => $f['kind'] !== '' || $f['product'] !== '' || $f['q'] !== '',
            'currencies' => $this->currencies($items), 'docState' => $user ? Shop::docState($user) : null, 'region' => $region, 'error' => $error,
        ]);
    }

    public function show($id)
    {
        $uid = Auth::check() ? $this->customerId() : null;
        try {
            $data = Shop::item($id, $uid);
            $user = $uid ? (Shop::get('users/' . $uid) ?: []) : null;
        } catch (\Throwable $e) {
            return redirect('/')->with('cm_error', $this->message($e, 'cm_unknown'));
        }
        return view('commodities.item', $data + ['docState' => $user !== null ? Shop::docState($user) : null, 'currencies' => $this->currencies([$data['item']]),
            'ok' => session('cm_ok'), 'error' => session('cm_error'), 'errors_list' => session('cm_errors', [])]);
    }

    public function interest(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $item = Shop::item($id, $uid)['item'];
            [$f, $errors] = Shop::interestForm($item, $request->all());
            if ($errors) {
                return redirect()->route('com.item', $id)->withInput()->with('cm_errors', $errors);
            }
            Shop::interest($id, $uid, $f);
        } catch (\Throwable $e) {
            return redirect()->route('com.item', $id)->withInput()->with('cm_error', $this->message($e, 'cm_failed'));
        }
        return redirect()->route('com.item', $id)->with('cm_ok', trans('lang.cm_interest_sent'));
    }

    /* ------------------------------------------------------------ posting */

    public function create()
    {
        $section = $this->section();
        if (!$section) {
            return $this->result(false, trans('lang.cm_only_section'));
        }
        $uid = $this->customerId();
        try {
            $user = Shop::get('users/' . $uid) ?: [];
            [$cats, $products] = Shop::products();
            $region = $this->region($section, $user);
        } catch (\Throwable $e) {
            Log::warning('Commodities post form: ' . $e->getMessage());
            return $this->result(false, trans('lang.cm_read_error'));
        }
        return view('commodities.post', ['uid' => $uid, 'docState' => Shop::docState($user), 'cats' => $cats, 'products' => $products, 'region' => $region,
            'item' => null, 'extend' => false, 'error' => session('cm_error'), 'errors_list' => session('cm_errors', [])]);
    }

    /** The customer's region in the section (from the account; the header's region for a visitor), or null. */
    protected function region(array $section, array $user = null)
    {
        $visitor = (string)($_COOKIE['active_region_id'] ?? '');
        if ($user) {
            return Shop::userRegion($user, $section, $visitor);
        }
        $regions = Shop::regions($section);
        return isset($regions[$visitor]) ? ['id' => $visitor, 'name' => $regions[$visitor]] : null;
    }

    public function store(Request $request)
    {
        $section = $this->section();
        if (!$section) {
            return $this->result(false, trans('lang.cm_only_section'));
        }
        $uid = $this->customerId();
        try {
            [, $products] = Shop::products();
            $region = $this->region($section, Shop::get('users/' . $uid) ?: []);
            if (!$region) {
                return redirect()->route('com.post')->withInput()->with('cm_error', trans('lang.cm_no_user_region'));
            }
            // the region is the account's (user, 16 Dec): never the one sent by the form
            [$f, $errors] = Shop::postForm(['regionId' => $region['id']] + $request->except('regionId'), [$region['id'] => $region['name']], $products, $uid);
            if ($errors) {
                return redirect()->route('com.post')->withInput()->with('cm_errors', $errors);
            }
            [, $code] = Shop::post($section['id'], $uid, $f);
        } catch (\Throwable $e) {
            return redirect()->route('com.post')->withInput()->with('cm_error', $this->message($e, 'cm_failed'));
        }
        return redirect()->route('com.mine')->with('cm_ok', trans('lang.cm_posted', ['code' => $code]));
    }

    /* ------------------------------------------------------------ editing a post (user, 16 Dec) */

    /** The post form filled with the customer's post; ?extend=1 (the Extend button) proposes a new "Valid until" date. */
    public function edit(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $item = Shop::editable($id, $uid);
            $user = Shop::get('users/' . $uid) ?: [];
            [$cats, $products] = Shop::products();
            $regions = ($s = Shop::section((string)($item['sectionId'] ?? ''))) ? Shop::regions($s) : [];
        } catch (\Throwable $e) {
            return redirect()->route('com.mine')->with('cm_error', $this->message($e, 'cm_unknown'));
        }
        $rid = (string)($item['regionId'] ?? '');
        return view('commodities.post', ['uid' => $uid, 'docState' => Shop::docState($user), 'cats' => $cats, 'products' => $products,
            'region' => ['id' => $rid, 'name' => $regions[$rid] ?? $rid], 'item' => $item, 'extend' => (bool)$request->query('extend'),
            'days' => Shop::validityDays($rid), 'error' => session('cm_error'), 'errors_list' => session('cm_errors', [])]);
    }

    public function update(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $item = Shop::editable($id, $uid);
            [, $products] = Shop::products();
            $rid = (string)($item['regionId'] ?? '');
            if (($item['kind'] ?? '') === 'product' && !isset($products[$item['productId'] ?? '']) && (string)$request->input('productId') === (string)($item['productId'] ?? '')) {
                $products[$item['productId']] = ['name' => (string)($item['productName'] ?? ''), 'categoryId' => '', 'units' => array_values(array_filter([(string)($item['unit'] ?? '')]))];   // its product since switched off: kept
            }
            // the section (Available / Needs), the kind and the region stay the post's own
            [$f, $errors] = Shop::postForm(['section' => $item['section'] ?? '', 'kind' => $item['kind'] ?? '', 'regionId' => $rid] + $request->except(['section', 'kind', 'regionId']),
                [$rid => $rid], $products, $uid, null, array_values(array_filter((array)($item['photos'] ?? []), 'is_string')));
            if ($errors) {
                return redirect()->route('com.edit', $id)->withInput()->with('cm_errors', $errors);
            }
            unset($f['section'], $f['kind'], $f['regionId']);
            $status = Shop::saveEdit($id, $uid, $f);
        } catch (\Throwable $e) {
            return redirect()->route('com.edit', $id)->withInput()->with('cm_error', $this->message($e, 'cm_failed'));
        }
        return redirect()->route('com.mine')->with('cm_ok', trans($status === 'waiting' ? 'lang.cm_updated_waiting' : 'lang.cm_updated_open'));
    }

    /* ------------------------------------------------------------ My Commodities */

    public function mine(Request $request)
    {
        $uid = $this->customerId();
        $items = $interests = $deals = [];
        $error = session('cm_error');
        $user = [];
        try {
            $user = Shop::get('users/' . $uid) ?: [];
            $items = Shop::myItems($uid);
            $interests = Shop::myInterests($uid);
            $deals = Shop::myDeals($uid);
        } catch (\Throwable $e) {
            Log::warning('My Commodities: ' . $e->getMessage());
            $error = trans('lang.cm_read_error');
        }
        $tab = in_array($request->query('tab'), ['posts', 'interests', 'deals'], true) ? $request->query('tab') : 'posts';
        $all = array_merge(array_values($items), array_filter(array_column($interests, 'item')), array_values($deals));
        return view('commodities.mine', ['items' => $items, 'interests' => $interests, 'deals' => $deals, 'tab' => $tab, 'docState' => Shop::docState($user),
            'currencies' => $this->currencies($all), 'ok' => session('cm_ok'), 'error' => $error]);
    }

    public function withdraw($id)
    {
        return $this->own(function ($uid) use ($id) { Shop::withdraw($id, $uid); return trans('lang.cm_withdrawn'); });
    }

    public function extend($id)
    {
        return $this->own(function ($uid) use ($id) { Shop::extend($id, $uid); return trans('lang.cm_extended'); });
    }

    private function own(callable $do)
    {
        try {
            $msg = $do($this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('com.mine')->with('cm_error', $this->message($e, 'cm_failed'));
        }
        return redirect()->route('com.mine')->with('cm_ok', $msg);
    }

    /* ------------------------------------------------------------ documents (C1) */

    public function documents()
    {
        $uid = $this->customerId();
        try {
            $user = Shop::get('users/' . $uid) ?: [];
            $types = Shop::documentTypes();
            $mine = Shop::myDocuments($uid);
        } catch (\Throwable $e) {
            Log::warning('Commodities documents: ' . $e->getMessage());
            return $this->result(false, trans('lang.cm_read_error'));
        }
        return view('commodities.documents', ['uid' => $uid, 'state' => Shop::docState($user), 'types' => $types, 'mine' => $mine,
            'ok' => session('cm_ok'), 'errors_list' => session('cm_errors', [])]);
    }

    public function documentsSave(Request $request)
    {
        try {
            $n = Shop::submitDocuments($this->customerId(), ['front' => (array)$request->input('front', []), 'back' => (array)$request->input('back', [])]);
        } catch (\Throwable $e) {
            return redirect()->route('com.documents')->with('cm_errors', [$this->message($e, 'cm_failed')]);
        }
        return is_int($n) ? redirect()->route('com.documents')->with('cm_ok', trans('lang.cm_docs_sent'))
            : redirect()->route('com.documents')->with('cm_errors', $n);
    }

    /* ------------------------------------------------------------ paying a deal (C10) */

    public function deal($id)
    {
        $uid = $this->customerId();
        try {
            $offer = Shop::payable($id, $uid);
            $methods = Shop::methods($offer);
            $customer = Shop::get('users/' . $uid) ?: [];
        } catch (\Throwable $e) {
            return redirect()->route('com.mine', ['tab' => 'deals'])->with('cm_error', $this->message($e, 'cm_deal_unknown'));
        }
        return view('commodities.pay', ['offer' => $offer, 'methods' => $methods,
            'balance' => is_numeric($customer['wallet_amount'] ?? null) ? (float)$customer['wallet_amount'] : 0.0, 'error' => session('cm_error')]);
    }

    public function pay(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::dealCheckout($id, $uid, (string)$request->input('method', ''));
        } catch (\Throwable $e) {
            return redirect()->route('com.deal', $id)->with('cm_error', $this->message($e, 'cm_failed'));
        }
        if ($c['redirect'] !== null) {
            return redirect($c['redirect']);
        }
        try {
            Shop::dealComplete($c['checkoutId'], $uid);
        } catch (\Throwable $e) {
            Shop::failDeal($c['checkoutId'], $uid, $e->getMessage());
            return redirect()->route('com.deal', $id)->with('cm_error', $this->message($e, 'cm_failed'));
        }
        return $this->result(true, trans('lang.cm_paid_ok'));
    }

    public function done(Request $request, $id)
    {
        $uid = $this->customerId();
        try {
            $c = Shop::loadDeal($id, $uid);
        } catch (\Throwable $e) {
            return $this->result(false, trans('lang.cm_deal_unknown'));
        }
        if (($c['status'] ?? '') === 'completed') {
            return $this->result(true, trans('lang.cm_paid_ok'));
        }
        $paid = Shop::dealProof((string)($c['method'] ?? ''), $request->query());
        if (!$paid) {
            return $this->result(false, trans('lang.provider_sub_not_confirmed'));
        }
        try {
            Shop::dealComplete($id, $uid, $paid);
        } catch (\Throwable $e) {
            // Paid at the gateway but not recorded here: kept as paid_not_credited for the admin.
            Log::error('Commodities deal paid but not completed', ['checkout' => $id, 'error' => $e->getMessage()]);
            Shop::failDeal($id, $uid, $e->getMessage(), 'paid_not_credited', (string)($paid['reference'] ?? ''));
            return $this->result(false, trans('lang.cm_paid_not_done'));
        }
        return $this->result(true, trans('lang.cm_paid_ok'));
    }

    public function failed($id)
    {
        $why = (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid'));
        Shop::failDeal($id, $this->customerId(), $why);
        return $this->result(false, $why);
    }

    /* ------------------------------------------------------------ helpers */

    /** The currencies documents of the posts' / deals' regions, by code. */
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

    protected function message(\Throwable $e, $fallback)
    {
        if (!$e instanceof \RuntimeException) {
            Log::warning('Commodities: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function result($ok, $message)
    {
        return response()->view('commodities.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
