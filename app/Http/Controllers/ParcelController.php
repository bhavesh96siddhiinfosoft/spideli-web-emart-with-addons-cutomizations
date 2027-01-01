<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VendorUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Razorpay\Api\Api;
use Session;
use Xendit\Configuration;
use Xendit\Invoice\InvoiceApi;
use Xendit\Invoice\CreateInvoiceRequest;
use Xendit\XenditSdkException;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use App\Helpers\FirestoreHelper;
use App\Services\ParcelPricing;
use App\Services\TrafficPricing;

class ParcelController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        self::requireLocation();
        $this->middleware('auth');
    }

    public function parcel($id)
    {
        return view('parcel.parcel')->with('id', $id);
    }

    public function parcelOrders()
    {
        return view('parcel.parcel_orders');
    }

    public function parcelCheckout()
    {
        $parcel_cart = Session::get('parcel_cart', []);

        /* No parcel to pay for - back to the booking form, never a crash.
         *
         * The checkout used to assume a filled cart and failed with
         * "Undefined array key parcelDeliveryCharge" whenever it had none:
         * opened directly or in a new session; REFRESHED AFTER AN ORDER
         * (parcelOrderComplete() empties the cart on purpose); or reached
         * after the booking form said no delivery was available (parcelCart()
         * clears the cart before pricing). */
        if (!is_array($parcel_cart) || !array_key_exists('parcelDeliveryCharge', $parcel_cart)) {
            $categoryId = Session::get('parcel_last_category', '');
            return $categoryId !== ''
                ? redirect()->route('parcel', $categoryId)
                : redirect(url('/'));
        }

        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        return view('parcel.parcel_checkout', ['parcel_cart' => $parcel_cart, 'id' => $user->uuid, 'errorMessage' => Session::get('payment_error', '')]);
    }

    public function parcelCart(Request $request)
    {
        Session::put('parcel_cart', []);
        Session::save();
        
        $req = $request->all();
        $parcel_cart = Session::get('parcel_cart', []);

        $parcelCategoryId = $req['parcelCategoryId'];
        /* Remembered so an empty checkout can send the customer back to the
           right booking form - see parcelCheckout(). */
        Session::put('parcel_last_category', (string) $parcelCategoryId);
        $section_id = $req['section_id'];
        $parcelType = $req['parcelType'];
        $senderAddress = $req['senderAddress'];
        $senderName = $req['senderName'];
        $senderPhone = $req['senderPhone'];
        $senderParcelWeight = $req['senderParcelWeight'];
        $senderParcelWeightName = $req['senderParcelWeightName'];
        $senderNote = $req['senderNote'];
        $receiverNote = $req['receiverNote'];
        $senderZoneId = $req['senderZoneId'];
        $receiverAddress = $req['receiverAddress'];
        $receiverName = $req['receiverName'];
        $receiverPhone = $req['receiverPhone'];
        $sender_address_lng = $req['sender_address_lng'];
        $sender_address_lat = $req['sender_address_lat'];
        $receiver_address_lng = $req['receiver_address_lng'];
        $receiver_address_lat = $req['receiver_address_lat'];
        $receiverZoneId = $req['receiverZoneId'];
        $delivery_charge = $req['delivery_charge'];
        $isSchedule = $req['isSchedule'];
        $discount = $req['discount'];
        
        $parcelDeliveryCharge = 0;
        $kmradius = 0;
        /* Point 41: the distance is needed for every option now, not only the
         * weight-band price, so it is worked out whenever both ends are known. */
        if (@$sender_address_lng && @$sender_address_lat && @$receiver_address_lng && @$receiver_address_lat) {
            $mapType = $req['mapType'] ?? 'google';
            if($mapType == 'google'){
                $kmradius = $this->distance($sender_address_lat, $sender_address_lng, $receiver_address_lat, $receiver_address_lng, );
            }else{
                $kmradius = $this->getDrivingDistance($sender_address_lat, $sender_address_lng, $receiver_address_lat, $receiver_address_lng);
            }
            if (!empty($delivery_charge)) {
                $parcelDeliveryCharge = round($kmradius * $delivery_charge);
            }
        }

        $parcel_cart['parcelDeliveryCharge'] = $parcelDeliveryCharge;
        $parcel_cart['parcelDeliveryKM'] = $kmradius;
        $parcel_cart['decimal_degits'] = $req['decimal_degits'] ?? 2;
        $parcel_cart['currencyData'] = $req['currencyData'] ?? [];
        $parcel_cart['taxScope'] = $req['taxScope'] ?? 'order';
        $parcel_cart['taxesByScope'] = $req['taxesByScope'] ?? [];
        $parcel_cart['taxSetting'] = $parcel_cart['taxScope'] == "order" ? ($parcel_cart['taxesByScope']['order'] ?? []) : [];
        $parcel_cart['platformCharge'] = $req['platformCharge'] ?? 0;

        $parcel_cart['section_id'] = $section_id;
        $parcel_cart['parcelType'] = $parcelType;
        $parcel_cart['parcelCategoryId'] = $parcelCategoryId;
        $parcel_cart['senderAddress'] = $senderAddress;
        $parcel_cart['senderName'] = $senderName;
        $parcel_cart['senderPhone'] = $senderPhone;
        $parcel_cart['senderParcelWeight'] = $senderParcelWeight;
        $parcel_cart['senderParcelWeightName'] = $senderParcelWeightName;
        $parcel_cart['senderNote'] = $senderNote;
        $parcel_cart['receiverNote'] = $receiverNote;
        $parcel_cart['receiverAddress'] = $receiverAddress;
        $parcel_cart['receiverName'] = $receiverName;
        $parcel_cart['receiverPhone'] = $receiverPhone;
        $parcel_cart['sender_address_lat'] = $sender_address_lat;
        $parcel_cart['sender_address_lng'] = $sender_address_lng;
        $parcel_cart['senderZoneId'] = $senderZoneId;
        $parcel_cart['receiver_address_lng'] = $receiver_address_lng;
        $parcel_cart['receiver_address_lat'] = $receiver_address_lat;
        $parcel_cart['receiverZoneId'] = $receiverZoneId;
        $parcel_cart['deliveryCharge'] = $delivery_charge;
        $parcel_cart['coupon'] = [];
        $parcel_cart['parcelImages'] = $req['parcelImages'];
        $parcel_cart['isSchedule'] = $isSchedule;
        $parcel_cart['senderPickupDateTime'] = $req['senderPickupDateTime'];
        $parcel_cart['receiverPickupDateTime'] = $req['receiverPickupDateTime'];
        $parcel_cart['decimal_degits'] = $req['decimal_degits'];

        /* ---- Point 41: what the app asks, and every price the customer can
         * choose from. See App\Services\ParcelPricing. ------------------- */
        $parcel_cart['parcelDetails'] = $this->parcelDetailsFromRequest($req);
        $quotes = $this->parcelQuotes($parcel_cart, $kmradius);

        if (empty($quotes)) {
            /* Nothing can take this parcel - e.g. "Other country" in a region
             * with no carrier that delivers abroad. Said plainly, rather than
             * a checkout with nothing to pay for. */
            echo json_encode([
                'status' => false,
                'message' => trans('lang.parcel_no_option_available'),
            ]);
            exit;
        }

        $parcel_cart['parcelQuotes'] = $quotes;
        $parcel_cart = $this->applyParcelQuote($parcel_cart, $quotes[0]);

        $parcel_cart = $this->calculateTax($parcel_cart);

        Session::put('parcel_cart', $parcel_cart);
        Session::save();

        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $res = array('status' => true, 'html' => view('parcel.parcel_checkout', ['parcel_cart' => $parcel_cart, 'id' => $user->uuid])->render());
        echo json_encode($res);
        exit;
    }

    /* Point 41 - the customer changes carrier on the checkout. Only a quote
     * already worked out on the server for this cart can be chosen, so the
     * browser never sends a price. */
    public function selectParcelCarrier(Request $request)
    {
        $parcel_cart = Session::get('parcel_cart', []);
        $key = (string) $request->input('key', '');

        foreach ($parcel_cart['parcelQuotes'] ?? [] as $quote) {
            if (($quote['key'] ?? null) === $key) {
                $parcel_cart = $this->applyParcelQuote($parcel_cart, $quote);
                $parcel_cart = $this->calculateTax($parcel_cart);
                Session::put('parcel_cart', $parcel_cart);
                Session::save();

                return response()->json(['status' => true]);
            }
        }

        return response()->json(['status' => false], 422);
    }

    /* The parcel details the app asks for, cleaned. Nothing here is trusted
     * as a price - only as a description of the parcel. */
    private function parcelDetailsFromRequest(array $req): array
    {
        $num = function ($value) {
            $n = ParcelPricing::num($value);
            return ($n !== null && $n > 0) ? $n : null;
        };
        $method = function ($value) {
            return in_array($value, ParcelPricing::METHODS, true) ? $value : 'home';
        };
        $place = function ($value) {
            $value = is_array($value) ? $value : [];
            return [
                'city' => trim((string) ($value['city'] ?? '')),
                'countryCode' => strtoupper(trim((string) ($value['countryCode'] ?? ''))),
                'country' => trim((string) ($value['country'] ?? '')),
            ];
        };

        $l = $num($req['dimensions']['l'] ?? null);
        $w = $num($req['dimensions']['w'] ?? null);
        $h = $num($req['dimensions']['h'] ?? null);

        $pickupMethod = $method($req['pickupMethod'] ?? 'home');
        $deliveryMethod = $method($req['deliveryMethod'] ?? 'home');

        return [
            'regionId' => trim((string) ($req['regionId'] ?? '')),
            'shipmentType' => ($req['shipmentType'] ?? 'parcel') === 'mail' ? 'mail' : 'parcel',
            'scope' => in_array($req['scope'] ?? '', ParcelPricing::SCOPES, true) ? $req['scope'] : 'city',
            'weightKg' => $num($req['weightKg'] ?? null),
            'dimensions' => ($l && $w && $h) ? ['l' => $l, 'w' => $w, 'h' => $h] : null,
            'declaredValue' => trim((string) ($req['declaredValue'] ?? '')),
            'contentDescription' => trim((string) ($req['contentDescription'] ?? '')),
            'pickupMethod' => $pickupMethod,
            'deliveryMethod' => $deliveryMethod,
            'dropoffPointId' => $pickupMethod === 'pickup_point' ? trim((string) ($req['dropoffPointId'] ?? '')) : '',
            'pickupPointId' => $deliveryMethod === 'pickup_point' ? trim((string) ($req['pickupPointId'] ?? '')) : '',
            'dropoffPointName' => $pickupMethod === 'pickup_point' ? trim((string) ($req['dropoffPointName'] ?? '')) : '',
            'pickupPointName' => $deliveryMethod === 'pickup_point' ? trim((string) ($req['pickupPointName'] ?? '')) : '',
            'origin' => $place($req['origin'] ?? []),
            'destination' => $place($req['destination'] ?? []),
        ];
    }

    /* Every option for this cart, priced from what is live in Firestore. The
     * region, the carriers and the bands are read here, on the server. */
    private function parcelQuotes(array $cart, $km): array
    {
        $details = $cart['parcelDetails'];
        $region = $details['regionId'] !== '' ? FirestoreHelper::getDocument('regions/' . $details['regionId']) : null;
        $carriers = FirestoreHelper::getCollection('delivery_carriers?pageSize=300') ?: [];
        $bands = FirestoreHelper::getCollection('parcel_weight?pageSize=300') ?: [];

        /* W8 - the commission on a delivery company's price (all three
           switches, see ParcelPricing::commissionRule()). */
        $sectionId = (string) ($cart['section_id'] ?? '');
        $commission = ParcelPricing::commissionRule(
            FirestoreHelper::getDocument('settings/AdminCommission') ?: null,
            FirestoreHelper::getDocument('settings/ParcelPricing') ?: null,
            // F113: the section's amounts of the parcel's region
            \App\Support\SectionRegion::forRegion($sectionId !== '' ? (FirestoreHelper::getDocument('sections/' . $sectionId) ?: null) : null, (string)($details['regionId'] ?? ''))
        );

        /* Point 103: the busy multiplier for the pickup point, now, and the
         * trip time with traffic from Google - asked only when a price per
         * minute is set somewhere, so Google is not called for nothing. */
        $trafficSettings = TrafficPricing::settingsFor($region ?: null, 'parcel');
        $multiplier = TrafficPricing::multiplierNow($region ?: null, 'parcel',
            $cart['sender_address_lat'] ?? null, $cart['sender_address_lng'] ?? null);
        $minutes = null;
        if ($this->parcelHasPerMinute($region ?: null, $carriers, $details['regionId'])) {
            $minutes = TrafficPricing::tripMinutes($cart['sender_address_lat'] ?? null, $cart['sender_address_lng'] ?? null,
                $cart['receiver_address_lat'] ?? null, $cart['receiver_address_lng'] ?? null);
        }

        return ParcelPricing::quotes([
            'minutes' => $minutes,
            'multiplier' => $multiplier,
            'trafficSettings' => $trafficSettings,
            'commission' => $commission,
            'regionId' => $details['regionId'],
            'scope' => $details['scope'],
            'km' => (float) $km,
            'weightKg' => $details['weightKg'],
            'dimensions' => $details['dimensions'],
            'selectedBandId' => $cart['senderParcelWeight'] ?? null,
            'pickupMethod' => $details['pickupMethod'],
            'deliveryMethod' => $details['deliveryMethod'],
            'currency' => $cart['currencyData']['code'] ?? '',
        ], $region, $carriers, $bands);
    }

    /* Point 103: whether the region or a carrier there charges per minute. */
    private function parcelHasPerMinute(?array $region, array $carriers, string $regionId): bool
    {
        if ((ParcelPricing::num($region['parcelPricing']['perMinuteCharge'] ?? null) ?? 0) > 0) {
            return true;
        }
        foreach ($carriers as $carrier) {
            if ((ParcelPricing::num($carrier['regionPricing'][$regionId]['perMinuteCharge'] ?? null) ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /* Makes one quote the cart's price. subTotal stays the BASE price, as in
     * the app; the door / pickup-point charges and the fixed charge are kept
     * apart (parcelExtras) and added to the total in calculateTax(). */
    private function applyParcelQuote(array $cart, array $quote): array
    {
        $details = $cart['parcelDetails'] ?? [];

        $cart['parcelSelectedKey'] = $quote['key'];
        $cart['parcelDeliveryCharge'] = $quote['priceBreakdown']['carrierPrice'];
        $cart['parcelExtras'] = $quote['extras'];
        $cart['priceBreakdown'] = $quote['priceBreakdown'];

        /* The band actually charged - moved up if the parcel was heavier
         * than the one chosen - is what the order records. */
        if (!empty($quote['band'])) {
            $cart['senderParcelWeightName'] = $quote['band']['title'];
            $cart['deliveryCharge'] = $quote['band']['delivery_charge'];
        }

        /* Exactly the fields the app writes on parcel_orders. Added to the
         * order by BOTH write paths - cash/wallet on the checkout page, and
         * online payments on the success page. */
        $cart['parcelOrderFields'] = [
            'shipmentType' => $details['shipmentType'] ?? 'parcel',
            'scope' => $details['scope'] ?? 'city',
            'weightKg' => $details['weightKg'] ?? null,
            'dimensions' => $details['dimensions'] ?? null,
            'declaredValue' => $details['declaredValue'] ?? '',
            'contentDescription' => $details['contentDescription'] ?? '',
            'pickupMethod' => $details['pickupMethod'] ?? 'home',
            'deliveryMethod' => $details['deliveryMethod'] ?? 'home',
            'dropoffPointId' => $details['dropoffPointId'] ?? '',
            'pickupPointId' => $details['pickupPointId'] ?? '',
            'carrierId' => $quote['carrierId'],
            'carrierName' => $quote['carrierName'],
            /* PARCEL-MANAGEMENT-FLOW.md 1.4: a company parcel names its owner
               twice, as the app writes it - the company app looks for its
               parcels by these. Empty for Spideli drivers. */
            'carrierOwnerId' => $quote['carrierOwnerId'] ?? '',
            'companyOwnerId' => $quote['carrierOwnerId'] ?? '',
            'regionId' => $details['regionId'] ?? '',
            'origin' => $details['origin'] ?? null,
            'destination' => $details['destination'] ?? null,
        ];
        /* Point 103: how the carriage price was reached - only when a price
           per minute or the region's traffic pricing is in play. */
        if (!empty($quote['trafficPricing'])) {
            $cart['parcelOrderFields']['trafficPricing'] = $quote['trafficPricing'];
        }

        return $cart;
    }
   
    /**
     * The push to a delivery company's owner when a parcel is booked with it
     * (PARCEL-MANAGEMENT-FLOW.md 7.2, row 1). The data `type` is what the
     * company app opens its Orders screen on - the generic push route sends
     * fixed data, so this one exists. The text comes from the admin's
     * `carrier_parcel_order` template, read by the page.
     */
    public function parcelOwnerPush(Request $request)
    {
        $token = (string) $request->input('fcm', '');
        $orderId = (string) $request->input('orderId', '');
        if ($token === '' || $orderId === '' || !\Storage::disk('local')->has('firebase/credentials.json')) {
            return response()->json(['success' => false]);
        }

        $client = new \Google_Client();
        $client->setAuthConfig(storage_path('app/firebase/credentials.json'));
        $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
        $client->refreshTokenWithAssertion();
        $accessToken = $client->getAccessToken()['access_token'] ?? '';
        if ($accessToken === '') {
            return response()->json(['success' => false]);
        }

        $payload = [
            'message' => [
                'token' => $token,
                'notification' => [
                    'title' => (string) $request->input('title', ''),
                    'body' => (string) $request->input('message', ''),
                ],
                'data' => [
                    'type' => 'carrier_parcel_order',
                    'orderId' => $orderId,
                    'trackingNumber' => (string) $request->input('trackingNumber', ''),
                ],
                'android' => ['notification' => ['channel_id' => 'driver_jobs']],
            ],
        ];

        $ch = curl_init('https://fcm.googleapis.com/v1/projects/' . env('FIREBASE_PROJECT_ID') . '/messages:send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $accessToken]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        $result = curl_exec($ch);
        curl_close($ch);

        return response()->json(['success' => $result !== false]);
    }

    function distance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371;

        $lat1 = deg2rad(floatval($lat1));
        $lon1 = deg2rad(floatval($lon1));
        $lat2 = deg2rad(floatval($lat2));
        $lon2 = deg2rad(floatval($lon2));

        $latDiff = $lat2 - $lat1;
        $lonDiff = $lon2 - $lon1;

        $a = sin($latDiff / 2) ** 2 + cos($lat1) * cos($lat2) * sin($lonDiff / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    function getDrivingDistance($lat1, $lon1, $lat2, $lon2)
    {
        $url = "https://router.project-osrm.org/route/v1/driving/$lon1,$lat1;$lon2,$lat2?overview=full&geometries=geojson";
        $response = file_get_contents($url);
        $data = json_decode($response, true);
        return $data['routes'][0]['distance'] / 1000; // km
    }

    public function applyParcelCoupon(Request $request)
    {
        if ($request->coupon_code) {
            $parcel_cart = Session::get('parcel_cart');
            $parcel_cart['coupon']['coupon_code'] = $request->coupon_code;
            $parcel_cart['coupon']['coupon_id'] = $request->coupon_id;
            $parcel_cart['coupon']['discount'] = $request->discount;
            $parcel_cart['coupon']['discountType'] = $request->discountType;
            $total_item_price = $parcel_cart['parcelDeliveryCharge'];
            
            $discount_amount = 0;
            if (@$parcel_cart['coupon'] && $parcel_cart['coupon']['discountType']) {
                $discountType = $parcel_cart['coupon']['discountType'];
                $coupon_code = $parcel_cart['coupon']['coupon_code'];
                $coupon_id = @$parcel_cart['coupon']['coupon_id'];
                $discount = $parcel_cart['coupon']['discount'];
                if ($discountType == "Fix Price") {
                    $discount_amount = $parcel_cart['coupon']['discount'];
                    if ($discount_amount > $total_item_price) {
                        $discount_amount = $total_item_price;
                    }
                } else {
                    $discount_amount = $parcel_cart['coupon']['discount'];
                    $discount_amount = round((($total_item_price * $discount_amount) / 100), 2);
                    if ($discount_amount > $total_item_price) {
                        $discount_amount = $total;
                    }
                }
            }
            
            $parcel_cart['coupon']['discount_amount'] = $discount_amount;
            
            $parcel_cart = $this->calculateTax($parcel_cart);
            Session::put('parcel_cart', $parcel_cart);
            Session::save();
           
            $email = Auth::user()->email;
            $user = VendorUsers::where('email', $email)->first();
            $res = array('status' => true, 'html' => view('parcel.parcel_checkout', ['parcel_cart' => $parcel_cart, 'id' => $user->uuid])->render());
            echo json_encode($res);
            exit;
        }
    }

    public function removeParcelCoupon(Request $request)
    {
        $parcel_cart = Session::get('parcel_cart');
        $parcel_cart['coupon'] = [];
        
        $parcel_cart = $this->calculateTax($parcel_cart);
        Session::put('parcel_cart', $parcel_cart);
        Session::save();
        
        exit;
    }

    public function calculateTax($cart){

        $cart['taxBreakdownGrouped'] = [
            'order' => [],
            'platform' => []
        ];
        
        // Item subtotal before discount
        $itemSubtotal = $cart['parcelDeliveryCharge'];
        
        // Calculate discount
        $discount_amount = 0;
        if (!empty($cart['coupon'])) {
            if ($cart['coupon']['discountType'] === 'Fix Price') {
                $discount_amount = min($cart['coupon']['discount'], $itemSubtotal);
            } else {
                $discount_amount = min(($itemSubtotal * $cart['coupon']['discount']) / 100, $itemSubtotal);
            }
        }

        $totalDiscount = $discount_amount;

        // Item subtotal after discount
        $finalSubtotal = $totalDiscount > 0 ? $itemSubtotal - $totalDiscount : $itemSubtotal;

        $totalTax = 0;

        // ORDER-LEVEL TAX
        if ($cart['taxScope'] === 'order') {
            $orderTaxable = max(0, $itemSubtotal - $totalDiscount);
            foreach ($cart['taxesByScope']['order'] ?? [] as $tax) {
                if ($tax['enable'] ?? true) {
                    $taxAmount = $this->applyTax($orderTaxable, $tax);
                    $totalTax += $taxAmount;
                    $cart['taxBreakdownGrouped']['order'][$tax['title']] =
                        ($cart['taxBreakdownGrouped']['order'][$tax['title']] ?? 0) + $taxAmount;
                }
            }
        }

        // PLATFORM TAXES
        $extraScopes = ['platform'];
        foreach ($extraScopes as $scope) {
            $charge = $cart[$scope . 'Charge'] ?? 0;
            foreach ($cart['taxesByScope'][$scope] ?? [] as $tax) {
                if (!isset($cart['taxBreakdownGrouped'][$scope][$tax['title']])) {
                    $cart['taxBreakdownGrouped'][$scope][$tax['title']] = 0;
                }
                $taxAmount = ($charge > 0) ? $this->applyTax($charge, $tax) : 0;
                $totalTax += $taxAmount;
                $cart['taxBreakdownGrouped'][$scope][$tax['title']] += $taxAmount;
            }
        }

        $cart['tax_total_amount'] = $totalTax;
        /* Point 41: door / pickup-point and fixed charges are added after tax,
         * untaxed - the tax stays on subTotal, as in the app and the admin. */
        $cart['total_pay'] = $finalSubtotal + $cart['platformCharge'] + $totalTax + (float) ($cart['parcelExtras'] ?? 0);

        return $cart;
    }

    public function parcelOrderProccessing(Request $request)
    {
        $cart_order = $request->all();
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $parcel_cart = Session::get('parcel_cart', []);
        $parcel_cart['cart_order'] = $cart_order;
        Session::put('parcel_cart', $parcel_cart);
        Session::save();
        $res = array('status' => true);
        echo json_encode($res);
        exit;
    }

    public function processParcelOrderPay()
    {
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $parcel_cart = Session::get('parcel_cart', []);
        if (@$parcel_cart['cart_order']) {
            if ($parcel_cart['cart_order']['payment_method'] == 'razorpay') {
                $razorpaySecret = $parcel_cart['cart_order']['razorpaySecret'];
                $razorpayKey = $parcel_cart['cart_order']['razorpayKey'];
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $formatted_price = $parcel_cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $parcel_cart['cart_order']['currencyData']['decimal_degits']);
                return view('parcel.razorpay', ['is_checkout' => 1, 'parcel_cart' => $parcel_cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'razorpaySecret' => $razorpaySecret, 'razorpayKey' => $razorpayKey, 'cart_order' => $parcel_cart['cart_order'], 'formatted_price' => $formatted_price]);
            } else if ($parcel_cart['cart_order']['payment_method'] == 'payfast') {
                $payfast_merchant_key = $parcel_cart['cart_order']['payfast_merchant_key'];
                $payfast_merchant_id = $parcel_cart['cart_order']['payfast_merchant_id'];
                $payfast_isSandbox = $parcel_cart['cart_order']['payfast_isSandbox'];
                $payfast_return_url = route('parcel_success');
                $payfast_notify_url = route('parcel_notify');
                $payfast_cancel_url = route('process_parcel_order_pay');
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $formatted_price = $parcel_cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $parcel_cart['cart_order']['currencyData']['decimal_degits']);
                
                $token = uniqid();
                Session::put('payfast_payment_token', $token);
                Session::save();
                $payfast_return_url = $payfast_return_url . '?token=' . $token;
                $amount = number_format($total_pay, 2, '.', '');
                $data = [
                    'merchant_id' => $payfast_merchant_id,
                    'merchant_key' => $payfast_merchant_key,
                    'return_url' => $payfast_return_url,
                    'cancel_url' => $payfast_cancel_url,
                    'notify_url' => $payfast_notify_url,
                    'name_first' => $authorName,
                    'm_payment_id' => $token,
                    'amount' => $amount,
                    'item_name' => 'Test',
                ];
                $signature = $this->generateSignature($data);
                $data['signature'] = $signature;
                $pfHost = $payfast_isSandbox == 'true' ? 'sandbox.payfast.co.za' : 'www.payfast.co.za';
                return view('parcel.payfast', [
                    'amount' => $amount,
                    'pfHost' => $pfHost,
                    'data' => $data,
                    'payfast_merchant_key' => $payfast_merchant_key,
                    'payfast_merchant_id' => $payfast_merchant_id,
                    'payfast_return_url' => $payfast_return_url,
                    'payfast_notify_url' => $payfast_notify_url,
                    'payfast_cancel_url' => $payfast_cancel_url,
                    'formatted_price' => $formatted_price,
                ]);
            } else if ($parcel_cart['cart_order']['payment_method'] == 'paystack') {
                $paystack_public_key = $parcel_cart['cart_order']['paystack_public_key'];
                $paystack_secret_key = $parcel_cart['cart_order']['paystack_secret_key'];
                $paystack_isSandbox = $parcel_cart['cart_order']['paystack_isSandbox'];
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                
                \Paystack\Paystack::init($paystack_secret_key);
                $payment = \Paystack\Transaction::initialize([
                    'email' => $email,
                    'amount' => (int)($total_pay * 100),
                    'callback_url' => route('parcel_success'),
                ]);
                Session::put('paystack_authorization_url', $payment->authorization_url);
                Session::put('paystack_access_code', $payment->access_code);
                Session::put('paystack_reference', $payment->reference);
                Session::save();
                if ($payment->authorization_url) {
                    $script = "<script>window.location = '" . $payment->authorization_url . "';</script>";
                    echo $script;
                    exit;
                } else {
                    $script = "<script>window.location = '" . url('') . "';</script>";
                    echo $script;
                    exit;
                }
            } else if ($parcel_cart['cart_order']['payment_method'] == 'flutterwave') {
                $currency = "USD";
                if (@$parcel_cart['cart_order']['currencyData']['code']) {
                    $currency = $parcel_cart['cart_order']['currencyData']['code'];
                }
                $flutterWave_secret_key = $parcel_cart['cart_order']['flutterWave_secret_key'];
                $flutterWave_public_key = $parcel_cart['cart_order']['flutterWave_public_key'];
                $flutterWave_isSandbox = $parcel_cart['cart_order']['flutterWave_isSandbox'];
                $flutterWave_encryption_key = $parcel_cart['cart_order']['flutterWave_encryption_key'];
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $formatted_price = $parcel_cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $parcel_cart['cart_order']['currencyData']['decimal_degits']);
                Session::put('flutterwave_pay', 1);
                Session::save();
                $token = uniqid();
                Session::put('flutterwave_pay_tx_ref', $token);
                Session::save();
                return view('parcel.flutterwave', ['is_checkout' => 1, 'parcel_cart' => $parcel_cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'flutterWave_secret_key' => $flutterWave_secret_key, 'flutterWave_public_key' => $flutterWave_public_key, 'flutterWave_isSandbox' => $flutterWave_isSandbox, 'flutterWave_encryption_key' => $flutterWave_encryption_key, 'token' => $token, 'cart_order' => $parcel_cart['cart_order'], 'currency' => $currency, 'formatted_price' => $formatted_price]);
            } else if ($parcel_cart['cart_order']['payment_method'] == 'mercadopago') {
                $currency = "USD";
                if (@$parcel_cart['cart_order']['currencyData']['code']) {
                    $currency = $parcel_cart['cart_order']['currencyData']['code'];
                }
                $mercadopago_public_key = $parcel_cart['cart_order']['mercadopago_public_key'];
                $mercadopago_access_token = $parcel_cart['cart_order']['mercadopago_access_token'];
                $mercadopago_isSandbox = $parcel_cart['cart_order']['mercadopago_isSandbox'];
                $mercadopago_isEnabled = $parcel_cart['cart_order']['mercadopago_isEnabled'];
                $id = $parcel_cart['cart_order']['id'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $items['title'] = $id;
                $items['quantity'] = 1;
                $items['unit_price'] = floatval($total_pay);
                $fields[] = $items;
                $item['items'] = $fields;
                $item['back_urls']['failure'] = route('process_parcel_order_pay');
                $item['back_urls']['pending'] = route('parcel_notify');
                $item['back_urls']['success'] = route('parcel_success');
                $item['auto_return'] = 'all';
                Session::put('mercadopago_pay', 1);
                Session::save();
                $url = "https://api.mercadopago.com/checkout/preferences";
                $data = array('Accept: application/json', 'Authorization:Bearer ' . $mercadopago_access_token);
                $post_data = json_encode($item);
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", "Authorization:Bearer " . $mercadopago_access_token));
                $response = curl_exec($ch);
                if ($response === false) {
                    $error = curl_error($ch);
                    curl_close($ch);
                    Session::put('payment_error', 'Unable to initialize payment, credentials are invalid or not authorized. Please check credentials, environment (sandbox/live), and account region.');
                    return redirect()->route('parcel_checkout');
                }
                curl_close($ch);
                $mercadopago = json_decode($response);
                if (!isset($mercadopago->id)) {
                    Session::put('payment_error', 'Unable to initialize payment, credentials are invalid or not authorized. Please check credentials, environment (sandbox/live), and account region.');
                    return redirect()->route('parcel_checkout');
                }
                Session::put('mercadopago_preference_id', $mercadopago->id);
                Session::save();
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                if ($mercadopago_isSandbox == "true") {
                    $payment_url = $mercadopago->sandbox_init_point;
                } else {
                    $payment_url = $mercadopago->init_point;
                }
                echo "<script>location.href = '" . $payment_url . "';</script>";
                exit;
            } else if ($parcel_cart['cart_order']['payment_method'] == 'stripe') {
                $stripeKey = $parcel_cart['cart_order']['stripeKey'];
                $stripeSecret = $parcel_cart['cart_order']['stripeSecret'];
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $senderAddress = $parcel_cart['cart_order']['senderAddress'];
                $stripeSecret = $parcel_cart['cart_order']['stripeSecret'];
                $stripeKey = $parcel_cart['cart_order']['stripeKey'];
                $isStripeSandboxEnabled = $parcel_cart['cart_order']['isStripeSandboxEnabled'];
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $formatted_price = $parcel_cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $parcel_cart['cart_order']['currencyData']['decimal_degits']);
                return view('parcel.stripe', ['is_checkout' => 1, 'parcel_cart' => $parcel_cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'stripeSecret' => $stripeSecret, 'stripeKey' => $stripeKey, 'cart_order' => $parcel_cart['cart_order'], 'senderAddress' => $senderAddress, 'formatted_price' => $formatted_price]);
            } else if ($parcel_cart['cart_order']['payment_method'] == 'paypal') {
                $paypalSecret = $parcel_cart['cart_order']['paypalSecret'];
                $paypalKey = $parcel_cart['cart_order']['paypalKey'];
                $ispaypalSandboxEnabled = $parcel_cart['cart_order']['ispaypalSandboxEnabled'];
                $authorName = $parcel_cart['cart_order']['authorName'];
                $total_pay = $parcel_cart['cart_order']['total_pay'];
                $formatted_price = $parcel_cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $parcel_cart['cart_order']['currencyData']['decimal_degits']);
                return view('parcel.paypal', ['is_checkout' => 1, 'parcel_cart' => $parcel_cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'paypalSecret' => $paypalSecret, 'paypalKey' => $paypalKey, 'cart_order' => $parcel_cart['cart_order'], 'formatted_price' => $formatted_price]);
            }else if($parcel_cart['cart_order']['payment_method']=='xendit'){
                $xendit_enable=$parcel_cart['cart_order']['xendit_enable'];
                $xendit_apiKey=$parcel_cart['cart_order']['xendit_apiKey'];
                if (isset($xendit_enable) && $xendit_enable == true) {
                    $total_pay = $parcel_cart['cart_order']['total_pay'];
                    $currency = "IDR";
                    $fail_url = route('process_parcel_order_pay');
                    $success_url = route('parcel_success');
                    Configuration::setXenditKey($xendit_apiKey);
                    $token = uniqid();
                    $success_url = $success_url . '?xendit_token=' . $token;
                    Session::put('xendit_payment_token', $token);
                    Session::save();
                    $apiInstance = new InvoiceApi();
                    $create_invoice_request = new CreateInvoiceRequest([
                        'external_id' => $token,
                        'description' => '#'.$token.' Order place',
                        'amount' => (int)($total_pay)*1000,
                        'invoice_duration' => 300,
                        'currency' => $currency,
                        'success_redirect_url' => $success_url,
                        'failure_redirect_url' => $fail_url
                    ]);
                    try {
                        $result = $apiInstance->createInvoice($create_invoice_request);
                        return redirect($result['invoice_url']);
                    } catch (XenditSdkException $e) {
                        return response()->json([
                            'message' => 'Exception when calling InvoiceApi->createInvoice: ' . $e->getMessage(),
                            'error' => $e->getFullError(),
                        ], 500);
                    }
                }
            } else if ($parcel_cart['cart_order']['payment_method'] == 'mycoolpay') {
                // #92: MyCoolPay (App\Services\MyCoolPay); the private key stays on the server.
                try {
                    return redirect()->away(\App\Services\MyCoolPay::start('parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($parcel_cart['cart_order']['payment_method'] == 'mypvit') {
                // #92: MyPVIT (App\Services\MyPVit); the secret key and password stay on the server.
                try {
                    return redirect()->away(\App\Services\MyPVit::start('parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($parcel_cart['cart_order']['payment_method'] == 'sebpay_cm') {
                // #92: Sebpay Cameroun (App\Services\Sebpay); the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\Sebpay::start('cm', 'parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($parcel_cart['cart_order']['payment_method'] == 'sebpay_gn') {
                // #92: Sebpay Guinée (App\Services\Sebpay); the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\Sebpay::start('gn', 'parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($parcel_cart['cart_order']['payment_method'] == 'wave') {
                // Wave, F78 (App\Services\Wave); the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\Wave::start('parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($parcel_cart['cart_order']['payment_method'] == 'kratos') {
                // Kratos Pay, F78 (App\Services\KratosPay): card or Orange / MTN MoMo, chosen on our page; the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\KratosPay::start('parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($parcel_cart['cart_order']['payment_method'] == 'pispi') {
                // #92: PI-SPI (App\Services\PiSpi): our page takes the customer's alias; the credentials stay on the server.
                try {
                    return redirect(\App\Services\PiSpi::start('parcel', $parcel_cart['cart_order']['total_pay'], $parcel_cart['cart_order']['currencyData']['code'] ?? '', 'Spideli parcel',
                        ['name' => $parcel_cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('parcel_success'), route('parcel_checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('parcel_checkout')->with('mycoolpay_error', $e->getMessage());
                }
            } else if($parcel_cart['cart_order']['payment_method']=='midtrans'){
                $midtrans_enable = $parcel_cart['cart_order']['midtrans_enable'];
                $midtrans_serverKey = $parcel_cart['cart_order']['midtrans_serverKey'];
                $midtrans_isSandbox = $parcel_cart['cart_order']['midtrans_isSandbox'];
                if (isset($midtrans_enable) && isset($midtrans_serverKey) && $midtrans_enable == true) {
                    if ($midtrans_isSandbox == true)
                        $url = 'https://api.sandbox.midtrans.com/v1/payment-links';
                    else
                        $url = 'https://api.midtrans.com/v1/payment-links';

                    $total_pay = $parcel_cart['cart_order']['total_pay'];
                    $currency = $parcel_cart['cart_order']['currencyData']['code'];
                    $fail_url = route('process_parcel_order_pay');
                    $success_url = route('parcel_success');
                    $token = uniqid();
                    $success_url = $success_url . '?midtrans_token=' . $token;
                    Session::put('midtrans_payment_token', $token);
                    Session::save();
                    $payload = [
                        'transaction_details' => [
                            'order_id' => $token,
                            'gross_amount' => (int)($total_pay)*1000,
                        ],
                        'usage_limit' => 1,
                        'callbacks'=> [
                            'error'=> $fail_url,
                            'unfinish'=> $fail_url,
                            'close'=> $fail_url,
                            'finish' => $success_url,
                        ]
                    ];
                    try {
                        $client = new Client();
                        $response = $client->post($url, [
                            'headers' => [
                                'Accept' => 'application/json',
                                'Content-Type' => 'application/json',
                                'Authorization' => 'Basic ' . base64_encode($midtrans_serverKey)
                            ],
                            'body' => json_encode($payload)
                        ]);
                        $responseBody = json_decode($response->getBody(), true);
                        if (isset($responseBody['payment_url'])) {
                            return redirect($responseBody['payment_url']);
                        } else {
                            return response()->json(['error' => 'Failed to generate payment link'], 500);
                        }
                    } catch (\Exception $e) {
                        return response()->json(['error' => $e->getMessage()], 500);
                    }
                }
            } else if($parcel_cart['cart_order']['payment_method']=='orangepay'){
                $orangepay_enable = $parcel_cart['cart_order']['orangepay_enable'];
                $orangepay_isSandbox = $parcel_cart['cart_order']['orangepay_isSandbox'];
                Session::put('orangepay_isSandbox', $orangepay_isSandbox);
                Session::save();
                $orangepay_clientId = $parcel_cart['cart_order']['orangepay_clientId'];
                $orangepay_clientSecret = $parcel_cart['cart_order']['orangepay_clientSecret'];
                $orangepay_merchantKey = $parcel_cart['cart_order']['orangepay_merchantKey'];
                $token = $this->getAccessToken($orangepay_clientId,$orangepay_clientSecret);
                Session::put('orangepay_access_token', $token);
                Session::save();

                if (isset($token) && $token != null && isset($orangepay_enable) && isset($orangepay_clientId) && $orangepay_enable == true) {
                    if ($orangepay_isSandbox == true)
                        $url = 'https://api.orange.com/orange-money-webpay/dev/v1/webpayment';
                    else
                        $url = 'https://api.orange.com/orange-money-webpay/cm/v1/webpayment';

                    $total_pay = $parcel_cart['cart_order']['total_pay'];
                    $currency = ($orangepay_isSandbox == true) ? 'OUV' : $parcel_cart['cart_order']['currencyData']['code'];
                    $orangepay_token = uniqid();
                    $fail_url = route('process_parcel_order_pay');
                    $success_url = route('parcel_success');
                    $success_url = $success_url . '?orangepay_token=' . $orangepay_token;
                    $notify_url = $success_url . '?orangepay_token=' . $orangepay_token;
                    Session::put('orangepay_payment_token', $orangepay_token);
                    Session::save();
                    $payload = [
                        'merchant_key' => $orangepay_merchantKey,
                        'currency' => $currency,
                        'order_id' => $orangepay_token,
                        'amount' => (int)($total_pay),
                        'return_url' => $success_url,
                        'cancel_url' => $fail_url,
                        'notif_url' => $notify_url,
                        'lang' => 'en',
                        'reference' => $orangepay_token,
                    ];
                    try {
                        $client = new Client();
                        $response = $client->post($url, [
                            'headers' => [
                                'Authorization' => 'Bearer ' . $token,
                                'Content-Type' => 'application/json',
                            ],
                            'body' => json_encode($payload),
                        ]);
                        $responseBody = json_decode($response->getBody(), true);
                        if (isset($responseBody['payment_url'])) {
                            Session::put('orangepay_payment_check_token', $responseBody['pay_token']);
                            Session::save();
                            return redirect($responseBody['payment_url']);
                        } else {
                            return response()->json(['error' => 'Payment request failed']);
                        }
                    } catch (\Exception $e) {
                        return response()->json(['error' => $e->getMessage()]);
                    }
                }
            }
        } else {
            return redirect()->route('parcel_checkout');
        }
    }

    public function parcelRazorpayPayment(Request $request)
    {
        $input = $request->all();
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $parcel_cart = Session::get('parcel_cart', []);
        $api_secret = $parcel_cart['cart_order']['razorpaySecret'];
        $api_key = $parcel_cart['cart_order']['razorpayKey'];
        $api = new Api($api_key, $api_secret);
        $payment = $api->payment->fetch($input['razorpay_payment_id']);
        if (count($input) && !empty($input['razorpay_payment_id'])) {
            try {
                if($payment['status'] !== 'captured'){
                    $response = $api->payment->fetch($input['razorpay_payment_id'])->capture(array('amount' => $payment['amount']));
                }
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::save();
            } catch (Exception $e) {
                Session::put('error', $e->getMessage());
                return $e->getMessage();
            }
        }
        Session::put('success', 'Payment successful');
        return redirect()->route('parcel_success');
    }

    public function processParcelStripePayment(Request $request)
    {
        $email = Auth::user()->email;
        $input = $request->all();
        $parcel_cart = Session::get('parcel_cart', []);
        if (@$parcel_cart['cart_order'] && $input['token_id']) {
            if ($parcel_cart['cart_order']['stripeKey'] && $parcel_cart['cart_order']['stripeSecret']) {
                $currency = "usd";
                if (@$parcel_cart['cart_order']['currency']) {
                    $currency = $parcel_cart['cart_order']['currency'];
                }
                $stripeSecret = $parcel_cart['cart_order']['stripeSecret'];
                $stripe = new \Stripe\StripeClient($stripeSecret);
                $name = $input['name'];
                $address_line1 = $input['address_line1'];
                $address_line2 = $input['address_line2'];
                $address_city = $input['address_city'];
                $address_state = $input['address_state'];
                $address_country = $input['address_country'];
                $address_zipcode = $input['address_zipcode'];
                try {
                    $charge = $stripe->paymentIntents->create([
                        'amount' => ($parcel_cart['cart_order']['total_pay'] * 1000),
                        'currency' => $currency,
                        'payment_method' => 'pm_card_visa',
                        'description' => 'Emart Parcel Order',
                    ]);
                    $parcel_cart['payment_status'] = true;
                    Session::put('parcel_cart', $parcel_cart);
                    Session::put('success', 'Payment successful');
                    Session::save();
                    $res = array('status' => true, 'data' => $charge, 'message' => 'success');
                    echo json_encode($res);
                    exit;
                } catch (Exception $e) {
                    $parcel_cart['payment_status'] = false;
                    Session::put('parcel_cart', $parcel_cart);
                    Session::put('error', $e->getMessage());
                    Session::save();
                    $res = array('status' => false, 'message' => $e->getMessage());
                    echo json_encode($res);
                    exit;
                }
            }
        }
    }

    public function processParcelPaypalPayment(Request $request)
    {
        $email = Auth::user()->email;
        $input = $request->all();
        $parcel_cart = Session::get('parcel_cart', []);
        if (@$parcel_cart['cart_order']) {
            if ($parcel_cart['cart_order']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
                $res = array('status' => true, 'data' => array(), 'message' => 'success');
                echo json_encode($res);
                exit;
            }
        }
        $parcel_cart['payment_status'] = false;
        Session::put('parcel_cart', $parcel_cart);
        Session::put('error', 'Faild Payment');
        Session::save();
        $res = array('status' => false, 'message' => 'Faild Payment');
        echo json_encode($res);
        exit;
    }

    public function parcelNotify() {
        if ($_POST) {
            $pfData = $_POST;
            if (@$pfData['payment_status']) {
                Session::put('payfast_payment', $pfData);
                Session::save();
            }
        }
    }

    public function generateSignature($data) {
        $getString = http_build_query($data, '', '&', PHP_QUERY_RFC3986);
        return md5( $getString );
    } 

    private function getAccessToken($clientId, $clientSecret)
    {
        $authUrl = 'https://api.orange.com/oauth/v3/token';
        $client = new Client();

        try {
            $response = $client->post($authUrl, [
                'headers' => [
                    'Authorization' => 'Basic ' . base64_encode($clientId . ':' . $clientSecret),
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                'form_params' => [
                    'grant_type' => 'client_credentials',
                ],
            ]);

            $body = json_decode($response->getBody(), true);

            return $body['access_token'] ?? null;
        } catch (\Exception $e) {
            return $e->getMessage();
        }
    }
    public function parcelSuccess()
    {
        $requestUri = $_SERVER['REQUEST_URI'];
        if (strpos($requestUri, 'status_code=') !== false || strpos($requestUri, '&midtrans_token') !== false) {
            $fixedUri = preg_replace('/[?&]status_code=[^&]+/', '', $requestUri);
            $fixedUri = preg_replace('/&/', '?', $fixedUri, 1);
            return redirect($fixedUri);
        }
        $parcel_cart = Session::get('parcel_cart', []);
        $order_json = array();
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();

        if (isset($_GET['xendit_token'])) {
            $xendit_payment = Session::get('xendit_payment_token');
            if ($xendit_payment == $_GET['xendit_token']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }

        if (isset($_GET['midtrans_token'])) {
            $midtrans_payment = Session::get('midtrans_payment_token');
            if ($midtrans_payment === $_GET['midtrans_token']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['mycoolpay_token'])) {
            $mycoolpay_paid = \App\Services\MyCoolPay::confirmed($_GET['mycoolpay_token'], 'parcel');   // #92: proven with MyCoolPay
            if ($mycoolpay_paid) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['mypvit_token'])) {
            $mypvit_paid = \App\Services\MyPVit::confirmed($_GET['mypvit_token'], 'parcel');   // #92: proven with PVit's status API
            if ($mypvit_paid) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['sebpay_token'])) {
            $sebpay_paid = \App\Services\Sebpay::confirmed($_GET['sebpay_token'], 'parcel');   // #92: proven with Sebpay (session approved)
            if ($sebpay_paid) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['wave_token'])) {
            $wave_paid = \App\Services\Wave::confirmed($_GET['wave_token'], 'parcel');   // F78: proven with Wave (session complete and succeeded)
            if ($wave_paid) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['kratos_token'])) {
            $kratos_paid = \App\Services\KratosPay::confirmed($_GET['kratos_token'], 'parcel');   // F78: proven with Kratos Pay (transaction success)
            if ($kratos_paid) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['pispi_token'])) {
            $pispi_paid = \App\Services\PiSpi::confirmed($_GET['pispi_token'], 'parcel');   // #92: proven with PI-SPI (request IRREVOCABLE)
            if ($pispi_paid) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }

        if (isset($_GET['orangepay_token'])) {
            $orangepay_token = Session::get('orangepay_payment_token');
            if ($orangepay_token === $_GET['orangepay_token']) {
                $orangepay_access_token = Session::get('orangepay_access_token');
                $payToken = session('orangepay_payment_check_token');
                $orangepay_isSandbox = session('orangepay_isSandbox');
                $fail_url = route('process_parcel_order_pay');
                if (!$payToken && !$orangepay_access_token) {
                    return response()->json(['error' => 'Payment token not found in session']);
                }
                $url = ($orangepay_isSandbox == false) ? 'https://api.orange.com/orange-money-webpay/cm/v1/transactionstatus' : 'https://api.orange.com/orange-money-webpay/dev/v1/transactionstatus';

                try {
                    $client = new Client();
                    $payload = ['pay_token' => $payToken];

                    $response = $client->post($url, [
                        'headers' => [
                            'Authorization' => 'Bearer ' . $orangepay_access_token,
                            'Content-Type' => 'application/json',
                        ],
                        'body' => json_encode($payload),
                    ]);

                    $responseBody = json_decode($response->getBody(), true);

                    if (isset($responseBody['status']) && $responseBody['status'] == 'SUCCESS') {
                        $parcel_cart['payment_status'] = true;
                        Session::put('parcel_cart', $parcel_cart);
                        Session::put('success', 'Payment successful');
                        Session::save();
                    } else {
                        return redirect($fail_url);
                    }
                } catch (\Exception $e) {
                    return response()->json(['error' => $e->getMessage()]);
                }
            }
        }

        if (isset($_GET['token'])) {
            $payfast_payment = Session::get('payfast_payment_token');
            if ($payfast_payment == $_GET['token']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['reference'])) {
            $paystack_reference = Session::get('paystack_reference');
            $paystack_access_code = Session::get('paystack_access_code');
            if ($paystack_reference == $_GET['reference']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['transaction_id']) && isset($_GET['tx_ref']) && isset($_GET['status'])) {
            $flutterwave_pay_tx_ref = Session::get('flutterwave_pay_tx_ref');
            if ($_GET['status'] == 'successful' && $flutterwave_pay_tx_ref == $_GET['tx_ref']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            } else {
                return redirect()->route('checkout');
            }
        }
        if (isset($_GET['preference_id']) && isset($_GET['payment_id']) && isset($_GET['status'])) {
            $mercadopago_preference_id = Session::get('mercadopago_preference_id');
            if ($_GET['status'] == 'approved' && $mercadopago_preference_id == $_GET['preference_id']) {
                $parcel_cart['payment_status'] = true;
                Session::put('parcel_cart', $parcel_cart);
                Session::put('success', 'Payment successful');
                Session::save();
            } else {
                return redirect()->route('checkout');
            }
        }
        $payment_method = (@$parcel_cart['cart_order']['payment_method']) ? $parcel_cart['cart_order']['payment_method'] : 'cod';
        return view('parcel.success', ['parcel_cart' => $parcel_cart, 'id' => $user->uuid, 'email' => $email, 'payment_method' => $payment_method]);
    }

    public function parcelOrderComplete(Request $request)
    {
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $parcel_cart = array();
        Session::put('parcel_cart', []);
        Session::put('success', 'Your order has been successful!');
        Session::save();
        $res = array('status' => true, 'order_complete' => true, 'html' => view('parcel.success', ['parcel_cart' => $parcel_cart, 'order_complete' => true, 'is_checkout' => 1, 'id' => $user->uuid])->render());
        echo json_encode($res);
        exit;
    }

    public function applyTax($amount, $tax) {
        if (!$tax['enable']) return 0;
        if ($tax['type'] === 'percentage') {
            return ($amount * $tax['tax']) / 100;
        }
        if ($tax['type'] === 'fix') {
            return $tax['tax'];
        }
        return 0;
    }

    public function sendParcelSms(Request $request)
    {
        $orderId = $request->input('order_id');
        if (empty($orderId)) {
            return response()->json(['success' => false, 'message' => 'Order ID required']);
        }

        try {
            $order = FirestoreHelper::getDocument("parcel_orders/{$orderId}");
            if (empty($order)) {
                return response()->json(['success' => false, 'message' => 'Order not found']);
            }

            // Only send if the sender opted in
            if (empty($order['sendReceiverSms'])) {
                return response()->json(['success' => false, 'message' => 'Receiver SMS not requested']);
            }

            // Prevent duplicate SMS sends
            if (!empty($order['smsSent']['placed'])) {
                return response()->json(['success' => true, 'message' => 'SMS already sent']);
            }

            $settings = FirestoreHelper::getDocument('settings/SMSGateway');
            if (empty($settings) || empty($settings['apiKey']) || ($settings['isEnabled'] ?? true) === false) {
                return response()->json(['success' => false, 'message' => 'SMS gateway not configured or disabled']);
            }

            $receiverPhone = $order['receiver']['phone'] ?? '';
            $destination = self::normaliseNumber($receiverPhone);
            if ($destination === '') {
                return response()->json(['success' => false, 'message' => 'Invalid destination phone number']);
            }

            $senderName = $order['sender']['name'] ?? 'Sender';
            $senderPhone = $order['sender']['phone'] ?? '';
            $receiverName = $order['receiver']['name'] ?? 'Receiver';

            $template = $settings['parcelNotificationTemplate'] ?? "Bonjour {receiver}, un colis vous a ete envoye par {sender} ({sender_phone}). Ref: {order_id} - Spideli";
            $message = str_replace(
                ['{receiver}', '{sender}', '{sender_phone}', '{order_id}'],
                [$receiverName, $senderName, $senderPhone, $orderId],
                $template
            );

            $baseUrl = rtrim($settings['apiUrl'] ?? '', '/');
            if ($baseUrl === '') {
                $baseUrl = 'https://obitsms.com/api/v2';
            }

            $response = Http::timeout(20)->get($baseUrl . '/bulksms', [
                'key_api' => $settings['apiKey'],
                'sender' => $settings['senderId'] ?? 'SPIDELI',
                'destination' => $destination,
                'message' => $message,
            ]);

            $body = $response->json();
            $sent = is_array($body) && (($body['success'] ?? false) === true || ($body['code'] ?? null) == 900);

            // Record in order so it is not sent again
            FirestoreHelper::setDocument("parcel_orders/{$orderId}", [
                'smsSent' => [
                    'placed' => true,
                    'timestamp' => now()->toIso8601String(),
                    'destination' => $destination,
                    'status' => $sent ? 'success' : 'failed',
                ]
            ]);

            return response()->json([
                'success' => $sent,
                'body' => $body,
            ]);
        } catch (\Throwable $e) {
            \Log::error('sendParcelSms failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    private static function normaliseNumber($number)
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if ($digits === null || $digits === '') {
            return '';
        }
        // Prepend Cameroon country code 237 if 9 digits starting with 6 or 2
        if (strlen($digits) === 9 && in_array(substr($digits, 0, 1), ['6', '2'])) {
            $digits = '237' . $digits;
        }
        return $digits;
    }
}
