<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use App\Services\EventShop;
use App\Services\RealEstateShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Spideli Real Estate on the website, the client's side (App\Services\RealEstateShop), built like the Event pages:
 *  - home: the Real Estate section's home (HomeController sends "Real Estate Service" here): banners, search, properties;
 *  - GET  /real-estate/property/{id}            the property page; a signed-in customer asks for a visit / to rent / to buy;
 *  - POST /real-estate/property/{id}/request    saves the request (re_requests, status "new");
 *  - GET  /my-property-requests                 the customer's requests, their answers, Cancel while new.
 * Nothing is paid on the website (the owner or the agency answers).
 */
class RealEstateShopController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['home', 'show']);
    }

    public function home(Request $request)
    {
        $sectionId = (string)($_COOKIE['section_id'] ?? '');
        $error = null;
        $properties = $types = $banners = $projects = [];
        try {
            $properties = RealEstateShop::properties($sectionId);
            $types = RealEstateShop::types();
            $banners = EventShop::banners($sectionId);
            $projects = \App\Services\RealEstateProjectShop::projects($sectionId);   // RE6: construction projects and pre-sales
        } catch (\Throwable $e) {
            Log::warning('Real Estate home: ' . $e->getMessage());
            $error = trans('lang.re_read_error');
        }
        $f = [
            'purpose' => in_array($request->query('purpose'), ['rent', 'sale'], true) ? $request->query('purpose') : '',
            'type' => isset($types[$request->query('type')]) ? (string)$request->query('type') : '',
            'city' => mb_substr(trim((string)$request->query('city', '')), 0, 60),
            'min' => is_numeric($request->query('min')) ? (float)$request->query('min') : null,
            'max' => is_numeric($request->query('max')) ? (float)$request->query('max') : null,
            'rooms' => is_numeric($request->query('rooms')) ? max(0, (int)$request->query('rooms')) : 0,
        ];
        $filtered = $f['purpose'] !== '' || $f['type'] !== '' || $f['city'] !== '' || $f['min'] !== null || $f['max'] !== null || $f['rooms'] > 0;
        $list = array_filter($properties, function ($p) use ($f) { return self::matches($p, $f); });
        return view('home_page.real_estate_home', [
            'properties' => $list,
            'featured' => $filtered ? [] : array_filter($properties, function ($p) { return !empty($p['featured']); }),
            'types' => $types,
            'banners' => $banners,
            'f' => $f,
            'filtered' => $filtered,
            'currencies' => $this->currencies(array_merge(array_values($properties), array_values($projects))),
            'projects' => $filtered ? [] : $projects,
            'error' => $error,
        ]);
    }

    /** Whether a property matches the home page's search. */
    public static function matches(array $p, array $f)
    {
        $purpose = (string)($p['purpose'] ?? '');
        if ($f['purpose'] === 'rent' && !in_array($purpose, ['rent', 'both'], true)) {
            return false;
        }
        if ($f['purpose'] === 'sale' && !in_array($purpose, ['sale', 'both'], true)) {
            return false;
        }
        if ($f['type'] !== '' && ($p['typeId'] ?? '') !== $f['type']) {
            return false;
        }
        if ($f['city'] !== '' && mb_stripos(($p['city'] ?? '') . ' ' . ($p['district'] ?? '') . ' ' . ($p['title'] ?? ''), $f['city']) === false) {
            return false;
        }
        if ($f['rooms'] > 0 && (int)($p['features']['bedrooms'] ?? 0) < $f['rooms']) {
            return false;
        }
        if ($f['min'] !== null || $f['max'] !== null) {
            // the price searched: the rent when looking for a rental, the sale price when buying, else either
            $prices = [];
            if ($f['purpose'] !== 'sale' && in_array($purpose, ['rent', 'both'], true) && is_numeric($p['rent']['amount'] ?? null)) {
                $prices[] = (float)$p['rent']['amount'];
            }
            if ($f['purpose'] !== 'rent' && in_array($purpose, ['sale', 'both'], true) && empty($p['sale']['onRequest']) && is_numeric($p['sale']['price'] ?? null)) {
                $prices[] = (float)$p['sale']['price'];
            }
            $in = array_filter($prices, function ($v) use ($f) {
                return ($f['min'] === null || $v >= $f['min']) && ($f['max'] === null || $v <= $f['max']);
            });
            if (!$in) {
                return false;
            }
        }
        return true;
    }

    public function show($id)
    {
        try {
            $d = RealEstateShop::property($id);
        } catch (\Throwable $e) {
            return $this->result(false, $this->message($e, 're_unavailable'));
        }
        return response()->view('realestate.show', $d + [
            'kinds' => RealEstateShop::kindsFor($d['property']),
            'error' => session('re_error'),
            'sent' => session('re_sent'),
        ]);
    }

    public function request(Request $request, $id)
    {
        $kind = (string)$request->input('kind', '');
        try {
            RealEstateShop::request($id, $this->customerId(), $kind, [
                'message' => (string)$request->input('message', ''),
                'slots' => (array)$request->input('slots', []),
                'offeredPrice' => (string)$request->input('offeredPrice', ''),
            ]);
        } catch (\Throwable $e) {
            return redirect()->to(route('re.property', $id) . '#request')->with('re_error', $this->message($e, 're_request_failed'))->withInput();
        }
        return redirect()->route('re.my-requests')->with('re_ok', trans('lang.re_request_sent_' . (in_array($kind, RealEstateShop::KINDS, true) ? $kind : 'visit')));
    }

    public function myRequests()
    {
        try {
            $rows = RealEstateShop::myRequests($this->customerId());
            $reservations = \App\Services\RealEstateProjectShop::myReservations($this->customerId());   // RE6: pre-sale reservations
        } catch (\Throwable $e) {
            Log::warning('My property requests: ' . $e->getMessage());
            return $this->result(false, trans('lang.re_read_error'));
        }
        $currencies = $this->currencies(array_map(function ($r) { return ['currency' => $r['currency'] ?? '']; }, array_merge(array_values($rows), array_values($reservations))));
        return view('realestate.my_requests', ['rows' => $rows, 'reservations' => $reservations, 'currencies' => $currencies, 'ok' => session('re_ok'), 'error' => session('re_error')]);
    }

    public function cancel($requestId)
    {
        try {
            RealEstateShop::cancel($requestId, $this->customerId());
        } catch (\Throwable $e) {
            return redirect()->route('re.my-requests')->with('re_error', $this->message($e, 're_request_failed'));
        }
        return redirect()->route('re.my-requests')->with('re_ok', trans('lang.re_request_cancelled'));
    }

    // ------------------------------------------------------------------------------------------------------------

    /** The signed-in customer's Firestore id (users/{id}). */
    protected function customerId()
    {
        $user = VendorUsers::where('email', Auth::user()->email)->first();
        abort_if(!$user || !$user->uuid, 403);
        return $user->uuid;
    }

    /** currency code => its currencies document (symbol, position, decimals), for the prices shown. */
    protected function currencies($rows)
    {
        $out = [];
        try {
            $codes = [];
            foreach ($rows as $r) {
                if (!empty($r['currency'])) {
                    $codes[strtoupper($r['currency'])] = true;
                }
            }
            if ($codes) {
                foreach (EventShop::query('currencies') as $c) {
                    $code = strtoupper((string)($c['code'] ?? ''));
                    if (isset($codes[$code])) {
                        $out[$code] = $c;
                        $out[$code]['decimal_degits'] = EventShop::decimals($code);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Real Estate currencies: ' . $e->getMessage());
        }
        return $out;
    }

    protected function message(\Throwable $e, $fallback)
    {
        if (!$e instanceof \RuntimeException) {
            Log::warning('Real Estate: ' . $e->getMessage());
            return trans('lang.' . $fallback);
        }
        return $e->getMessage();
    }

    protected function result($ok, $message)
    {
        return response()->view('realestate.result', ['ok' => (bool)$ok, 'message' => $message]);
    }
}
