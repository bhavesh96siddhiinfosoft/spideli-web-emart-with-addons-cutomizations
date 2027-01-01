<?php

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\VendorUsers;
use App\Models\User;
use Razorpay\Api\Api;
use Xendit\Configuration;
use Xendit\Invoice\InvoiceApi;
use Xendit\Invoice\CreateInvoiceRequest;
use Xendit\XenditSdkException;
use GuzzleHttp\Client;
use Session;

class CheckoutController extends Controller
{
    public function __construct()
    {
        self::requireLocation();
        $this->middleware('auth');
    }
    
    public function checkout()
    {
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $cart = Session::get('cart', []);
        // F106: the products of a store made inactive meanwhile leave the cart, and the customer is told
        $goneStores = \App\Services\StoreAvailability::dropInactive($cart);
        if (Session::get('takeawayOption') == "true") {
            $cart['delivery_option'] = 'takeaway';
            $cart['deliverycharge'] = 0;
            $cart['deliveryCharge'] = 0;
            $cart['tip_amount'] = 0;
        } else {
            $this->recalculateCartDeliveryCharge($cart);
        }
        
        $cart = $this->calculateTax($cart);
        
        Session::put('cart', $cart);
        Session::save();
        
        $errorMessage = (string)Session::get('payment_error', '');
        if ($goneStores) {
            $errorMessage = trim($errorMessage . ' ' . trans('lang.store_unavailable_removed', ['stores' => implode(', ', array_filter($goneStores))]));
        }
        return view('checkout.checkout', ['is_checkout' => 1, 'cart' => $cart, 'id' => $user->uuid, 'errorMessage' => $errorMessage]);
    }
   
    public function calculateTax($cart){

        $cart['taxBreakdownGrouped'] = [
            'item' => [],
            'order' => [],
            'delivery' => [],
            'packaging' => [],
            'platform' => []
        ];

        if(!isset($cart['vendor'])) return;

        $vendor_id = $cart['vendor']['id'];
        
        // Item subtotal before discount
        $itemSubtotal = 0;
        foreach ($cart['item'][$vendor_id] as $item) {
            $itemSubtotal += \App\Support\OrderLineAddons::cartLineTotal($item);
        }
        /* #115: several stores: the whole cart, and the discounts split by store (MultiStoreCart::summary). */
        $multiStore = \App\Services\MultiStoreCart::active($cart) ? \App\Services\MultiStoreCart::summary($cart) : null;
        if ($multiStore) {
            $itemSubtotal = 0;
            foreach ($cart['item'] as $msItems) {
                foreach ((array)$msItems as $item) {
                    $itemSubtotal += \App\Support\OrderLineAddons::cartLineTotal($item);
                }
            }
        }
        
        // Calculate discount (coupon + special offer)
        $discount_amount = 0;
        if (!empty($cart['coupon'])) {
            if ($cart['coupon']['discountType'] === 'Fix Price') {
                $discount_amount = min($cart['coupon']['discount'], $itemSubtotal);
            } else {
                $discount_amount = min(($itemSubtotal * $cart['coupon']['discount']) / 100, $itemSubtotal);
            }
        }

        // Recalculate special offer based on current subtotal! (FIX)
        $specialOfferDiscount = 0;
        if (!empty($cart['specialOfferType'])) {
            if ($cart['specialOfferType'] === 'percentage') {
                $specialOfferDiscount = ($itemSubtotal * $cart['specialOfferDiscountVal']) / 100;
            } else {
                $specialOfferDiscount = min($cart['specialOfferDiscountVal'], $itemSubtotal);
            }
        }

        $totalDiscount = $discount_amount + $specialOfferDiscount;
        if ($multiStore) {   // #115
            $totalDiscount = $multiStore['totals']['couponDiscount'] + $multiStore['totals']['specialDiscount'];
        }

        $totalTax = 0;

        // Prepare admin-enabled product taxes
        $globalProductTaxes = [];
        foreach ($cart['taxesByScope']['product'] ?? [] as $tax) {
            if ($tax['enable'] ?? false) {
                $globalProductTaxes[$tax['id']] = $tax;
            }
        }

        // PRODUCT-LEVEL TAX
        if ($cart['taxScope'] === 'product') {
            foreach ($cart['item'] as $vendorItemsKey => $vendorItems) {
                foreach ($vendorItems as $itemKey => $item) {
                    $itemGross = \App\Support\OrderLineAddons::cartLineTotal($item);
                    $itemDiscount = ($itemSubtotal > 0) ? ($itemGross / $itemSubtotal) * $totalDiscount : 0;
                    $itemTaxable = max(0, $itemGross - $itemDiscount);
                    $itemTaxes = [];
                    foreach ($item['taxSetting'] ?? [] as $itemTax) {
                        if (($itemTax['scope'] ?? 'product') === 'product' && isset($globalProductTaxes[$itemTax['id']])) {
                            $adminTax = $globalProductTaxes[$itemTax['id']];
                            if ($adminTax['type'] === 'percentage') {
                                $taxAmount = $this->applyTax($itemTaxable, $adminTax);
                            } else {
                                $taxAmount = $adminTax['tax'] * $item['quantity'];
                            }
                            $totalTax += $taxAmount;
                            $cart['taxBreakdownGrouped']['item'][$adminTax['title']] =
                                ($cart['taxBreakdownGrouped']['item'][$adminTax['title']] ?? 0) + $taxAmount;
                            $itemTaxes[] = ($adminTax['type'] ?? 'percentage') === 'percentage'
                                ? "{$adminTax['title']} ({$adminTax['tax']}%)"
                                : "{$adminTax['title']} (" . $this->formatCurrency($taxAmount, $cart['currencyData']) . ")";
                        }
                    }
                    if (empty($itemTaxes)) {
                        $cart['taxBreakdownGrouped']['item']['none'] = ($cart['taxBreakdownGrouped']['item']['none'] ?? 0) + 0;
                    }
                    $cart['item'][$vendorItemsKey][$itemKey]['taxLabel'] = implode(', ', array_unique($itemTaxes));
                }
            }
        }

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

        // DELIVERY, PACKAGING, PLATFORM TAXES
        $extraScopes = ['delivery', 'packaging', 'platform'];
        foreach ($extraScopes as $scope) {
            $charge = $scope == "delivery" ? ($cart['deliverycharge'] ?? 0) : ($cart[$scope . 'Charge'] ?? 0);
            foreach ($cart['taxesByScope'][$scope] ?? [] as $tax) {
                if (!isset($cart['taxBreakdownGrouped'][$scope][$tax['title']])) {
                    $cart['taxBreakdownGrouped'][$scope][$tax['title']] = 0;
                }
                $taxAmount = ($charge > 0) ? $this->applyTax($charge, $tax) : 0;
                $totalTax += $taxAmount;
                $cart['taxBreakdownGrouped'][$scope][$tax['title']] += $taxAmount;
            }
        }

        $cart['tax_amount'] = $totalTax;

        return $cart;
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

    public function formatCurrency($amount, $currency = []) {
        $symbol = $currency['symbol'] ?? '';
        $decimals = $currency['decimal_degits'] ?? 2;
        $symbolAtRight = filter_var($currency['symbolAtRight'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $formatted = number_format($amount, $decimals);

        return $symbolAtRight
            ? $formatted . ' ' . $symbol
            : $symbol . $formatted;
    }

    public function proccesstopay()
    {
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $cart = Session::get('cart', []);
        if (@$cart['cart_order']) {
            if ($cart['cart_order']['payment_method'] == 'razorpay') {
                $razorpaySecret = $cart['cart_order']['razorpaySecret'];
                $razorpayKey = $cart['cart_order']['razorpayKey'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $formatted_price = $cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $cart['cart_order']['currencyData']['decimal_degits']);
                return view('checkout.razorpay', ['is_checkout' => 1, 'cart' => $cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'razorpaySecret' => $razorpaySecret, 'razorpayKey' => $razorpayKey, 'cart_order' => $cart['cart_order'], 'formatted_price' => $formatted_price]);

            } else if ($cart['cart_order']['payment_method'] == 'payfast') {
                $payfast_merchant_key = $cart['cart_order']['payfast_merchant_key'];
                $payfast_merchant_id = $cart['cart_order']['payfast_merchant_id'];
                $payfast_isSandbox = $cart['cart_order']['payfast_isSandbox'];
                $payfast_return_url = route('success');
                $payfast_notify_url = route('notify');
                $payfast_cancel_url = route('pay');
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $formatted_price = $cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $cart['cart_order']['currencyData']['decimal_degits']);
                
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
                return view('checkout.payfast', [
                    'amount' => $amount,
                    'pfHost' => $pfHost,
                    'data' => $data,
                    'payfast_merchant_key' => $payfast_merchant_key,
                    'payfast_merchant_id' => $payfast_merchant_id,
                    'payfast_return_url' => $payfast_return_url,
                    'payfast_notify_url' => $payfast_notify_url,
                    'payfast_cancel_url' => $payfast_cancel_url,
                    'item_name' => 'Test',
                    'formatted_price' => $formatted_price,
                ]);

            }else if($cart['cart_order']['payment_method']=='xendit'){

                $xendit_enable = $cart['cart_order']['xendit_enable'];
                $xendit_apiKey = $cart['cart_order']['xendit_apiKey'];
                if (isset($xendit_enable) && $xendit_enable == true) {
                    $total_pay = $cart['cart_order']['total_pay'];
                    $currency = $cart['cart_order']['currencyData']['code'];
                    $fail_url = route('pay');
                    $success_url = route('success');
                    Configuration::setXenditKey($xendit_apiKey);
                    $token = uniqid();
                    $success_url = $success_url . '?xendit_token=' . $token;
                    Session::put('xendit_payment_token', $token);
                    Session::save();
                    $apiInstance = new InvoiceApi();

                    $amount = (int) $total_pay * 1000;
                    $create_invoice_request = new CreateInvoiceRequest([
                        'external_id' => $token,
                        'description' => '#' . $token . ' Order place',
                        'amount' => $amount,
                        'invoice_duration' => 300,
                        'currency' => 'IDR',
                        'success_redirect_url' => $success_url,
                        'failure_redirect_url' => $fail_url,
                    ]);
                    try {
                        $result = $apiInstance->createInvoice($create_invoice_request);
                        return redirect($result['invoice_url']);
                    } catch (XenditSdkException $e) {
                        return response()->json(
                            [
                                'message' => 'Exception when calling InvoiceApi->createInvoice: ' . $e->getMessage(),
                                'error' => $e->getFullError(),
                            ],
                            500,
                        );
                    }
                }

            } else if ($cart['cart_order']['payment_method'] == 'mycoolpay') {
                // #92: MyCoolPay (App\Services\MyCoolPay); the private key stays on the server.
                try {
                    return redirect()->away(\App\Services\MyCoolPay::start('checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($cart['cart_order']['payment_method'] == 'mypvit') {
                // #92: MyPVIT (App\Services\MyPVit); the secret key and password stay on the server.
                try {
                    return redirect()->away(\App\Services\MyPVit::start('checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($cart['cart_order']['payment_method'] == 'sebpay_cm') {
                // #92: Sebpay Cameroun (App\Services\Sebpay); the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\Sebpay::start('cm', 'checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($cart['cart_order']['payment_method'] == 'sebpay_gn') {
                // #92: Sebpay Guinée (App\Services\Sebpay); the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\Sebpay::start('gn', 'checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($cart['cart_order']['payment_method'] == 'wave') {
                // Wave, F78 (App\Services\Wave); the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\Wave::start('checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($cart['cart_order']['payment_method'] == 'kratos') {
                // Kratos Pay, F78 (App\Services\KratosPay): card or Orange / MTN MoMo, chosen on our page; the keys stay on the server.
                try {
                    return redirect()->away(\App\Services\KratosPay::start('checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
} else if ($cart['cart_order']['payment_method'] == 'pispi') {
                // #92: PI-SPI (App\Services\PiSpi): our page takes the customer's alias; the credentials stay on the server.
                try {
                    return redirect(\App\Services\PiSpi::start('checkout', $cart['cart_order']['total_pay'], $cart['cart_order']['currencyData']['code'] ?? '', 'Spideli order',
                        ['name' => $cart['cart_order']['authorName'] ?? '', 'email' => \Illuminate\Support\Facades\Auth::user()->email ?? ''],
                        route('success'), route('checkout')));
                } catch (\Throwable $e) {
                    return redirect()->route('checkout')->with('mycoolpay_error', $e->getMessage());
                }
            } else if($cart['cart_order']['payment_method']=='midtrans'){

                $midtrans_enable = $cart['cart_order']['midtrans_enable'];
                $midtrans_serverKey = $cart['cart_order']['midtrans_serverKey'];
                $midtrans_isSandbox = $cart['cart_order']['midtrans_isSandbox'];
                if (isset($midtrans_enable) && isset($midtrans_serverKey) && $midtrans_enable == true) {
                    if ($midtrans_isSandbox == true)
                        $url = 'https://api.sandbox.midtrans.com/v1/payment-links';
                    else
                        $url = 'https://api.midtrans.com/v1/payment-links';
                    $total_pay = $cart['cart_order']['total_pay'];
                    $currency = $cart['cart_order']['currencyData']['code'];
                    $fail_url = route('pay');
                    $success_url = route('success');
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
            } else if($cart['cart_order']['payment_method']=='orangepay'){

                  $orangepay_enable = $cart['cart_order']['orangepay_enable'];
                $orangepay_isSandbox = $cart['cart_order']['orangepay_isSandbox'];
                Session::put('orangepay_isSandbox', $orangepay_isSandbox);
                Session::save();
                $orangepay_clientId = $cart['cart_order']['orangepay_clientId'];
                $orangepay_clientSecret = $cart['cart_order']['orangepay_clientSecret'];
                $orangepay_merchantKey = $cart['cart_order']['orangepay_merchantKey'];
                $token = $this->getAccessToken($orangepay_clientId,$orangepay_clientSecret);
                Session::put('orangepay_access_token', $token);
                Session::save();
                if (isset($token) && $token != null && isset($orangepay_enable) && isset($orangepay_clientId) && $orangepay_enable == true) {
                    if ($orangepay_isSandbox == true){
                            $url = 'https://api.orange.com/orange-money-webpay/dev/v1/webpayment';
                    }
                    else{
                        $url = 'https://api.orange.com/orange-money-webpay/cm/v1/webpayment';
                    }
                    $total_pay = $cart['cart_order']['total_pay'];
                    $currency = ($orangepay_isSandbox == true) ? 'OUV' : $cart['cart_order']['currencyData']['code'];
                    $orangepay_token = uniqid();
                    // $fail_url = route('wallet.pay');
                    // $success_url = route('wallet.success');
                    $successPage = route('success');
                    $cancelPage  = route('pay');
                    // $success_url = $success_url . '?orangepay_token=' . $orangepay_token;
                    // $notify_url = $success_url . '?orangepay_token=' . $orangepay_token;
                    $success_url = $successPage . '?orangepay_token=' . $orangepay_token;
                    $cancel_url  = $cancelPage  . '?orangepay_token=' . $orangepay_token;   // ← same token, different base URL
                    $notif_url   = $success_url;
                    Session::put('orangepay_payment_token', $orangepay_token);
                    Session::save();
                    $payload = [
                        'merchant_key' => $orangepay_merchantKey, 
                        'currency' => $currency,  
                        'order_id' => $orangepay_token,
                        'amount' => (int)($total_pay),
                        'return_url'       => $success_url,     // success → goes to wallet.success
                        'cancel_url'       => $cancel_url,      // cancel/fail → goes back to wallet.pay
                        'notif_url'        => $notif_url,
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

            } else if ($cart['cart_order']['payment_method'] == 'paystack') {

                $paystack_public_key = $cart['cart_order']['paystack_public_key'];
                $paystack_secret_key = $cart['cart_order']['paystack_secret_key'];
                $paystack_isSandbox = $cart['cart_order']['paystack_isSandbox'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                \Paystack\Paystack::init($paystack_secret_key);
                $payment = \Paystack\Transaction::initialize([
                    'email' => $email,
                    'amount' => (int)($total_pay * 100),
                    'callback_url' => route('success')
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

            } else if ($cart['cart_order']['payment_method'] == 'flutterwave') {

                $currency = "USD";
                if (@$cart['cart_order']['currencyData']['code']) {
                    $currency = $cart['cart_order']['currencyData']['code'];
                }
                $flutterWave_secret_key = $cart['cart_order']['flutterWave_secret_key'];
                $flutterWave_public_key = $cart['cart_order']['flutterWave_public_key'];
                $flutterWave_isSandbox = $cart['cart_order']['flutterWave_isSandbox'];
                $flutterWave_encryption_key = $cart['cart_order']['flutterWave_encryption_key'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $formatted_price = $cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $cart['cart_order']['currencyData']['decimal_degits']);
                Session::put('flutterwave_pay', 1);
                Session::save();
                $token = uniqid();
                Session::put('flutterwave_pay_tx_ref', $token);
                Session::save();
                return view('checkout.flutterwave', ['is_checkout' => 1, 'cart' => $cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'flutterWave_secret_key' => $flutterWave_secret_key, 'flutterWave_public_key' => $flutterWave_public_key, 'flutterWave_isSandbox' => $flutterWave_isSandbox, 'flutterWave_encryption_key' => $flutterWave_encryption_key, 'token' => $token, 'cart_order' => $cart['cart_order'], 'currency' => $currency, 'formatted_price' => $formatted_price]);

            } else if ($cart['cart_order']['payment_method'] == 'mercadopago') {
                $currency = 'USD';
                if (@$cart['cart_order']['currencyData']['code']) {
                    $currency = $cart['cart_order']['currencyData']['code'];
                }
                $mercadopago_public_key = $cart['cart_order']['mercadopago_public_key'];
                $mercadopago_access_token = $cart['cart_order']['mercadopago_access_token'];
                $mercadopago_isSandbox = $cart['cart_order']['mercadopago_isSandbox'];
                $mercadopago_isEnabled = $cart['cart_order']['mercadopago_isEnabled'];
                $quantity = $cart['cart_order']['quantity'];
                $id = $cart['cart_order']['id'];
                $total_pay = $cart['cart_order']['total_pay'];
                $items['title'] = $id;
                $items['quantity'] = 1;
                $items['unit_price'] = floatval($total_pay);
                $fields[] = $items;
                $item['items'] = $fields;
                $item['back_urls']['failure'] = route('pay');
                $item['back_urls']['pending'] = route('notify');
                $item['back_urls']['success'] = route('success');
                $item['auto_return'] = 'all';
                Session::put('mercadopago_pay', 1);
                Session::save();
                $url = 'https://api.mercadopago.com/checkout/preferences';
                $data = ['Accept: application/json', 'Authorization:Bearer ' . $mercadopago_access_token];
                $post_data = json_encode($item);
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization:Bearer ' . $mercadopago_access_token]);
                $response = curl_exec($ch);
                if ($response === false) {
                    $error = curl_error($ch);
                    curl_close($ch);
                    Session::put('payment_error', 'Unable to initialize payment, credentials are invalid or not authorized. Please check credentials, environment (sandbox/live), and account region.');
                    return redirect()->route('checkout');
                }
                curl_close($ch);
                $mercadopago = json_decode($response);
                if (!isset($mercadopago->id)) {
                    Session::put('payment_error', 'Unable to initialize payment, credentials are invalid or not authorized. Please check credentials, environment (sandbox/live), and account region.');
                    return redirect()->route('checkout');
                }
                Session::put('mercadopago_preference_id', $mercadopago->id);
                Session::save();
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                if ($mercadopago_isSandbox == 'true') {
                    $payment_url = $mercadopago->sandbox_init_point;
                } else {
                    $payment_url = $mercadopago->init_point;
                }
                echo "<script>
                    location.href = '" . $payment_url . "';
                </script>";
                exit();

            } else if ($cart['cart_order']['payment_method'] == 'stripe') {

                $stripeKey = $cart['cart_order']['stripeKey'];
                $stripeSecret = $cart['cart_order']['stripeSecret'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $address_line1 = $cart['cart_order']['address_line1'];
                $address_line2 = $cart['cart_order']['address_line2'];
                $address_zipcode = $cart['cart_order']['address_zipcode'];
                $address_city = $cart['cart_order']['address_city'];
                $address_country = $cart['cart_order']['address_country'];
                $stripeSecret = $cart['cart_order']['stripeSecret'];
                $stripeKey = $cart['cart_order']['stripeKey'];
                $isStripeSandboxEnabled = $cart['cart_order']['isStripeSandboxEnabled'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $formatted_price = $cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $cart['cart_order']['currencyData']['decimal_degits']);
                return view('checkout.stripe', ['is_checkout' => 1, 'cart' => $cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'stripeSecret' => $stripeSecret, 'stripeKey' => $stripeKey, 'cart_order' => $cart['cart_order'], 'formatted_price' => $formatted_price]);
            } else if ($cart['cart_order']['payment_method'] == 'paypal') {
                $paypalKey = $cart['cart_order']['paypalKey'];
                $paypalSecret = $cart['cart_order']['paypalSecret'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $address_line1 = $cart['cart_order']['address_line1'];
                $address_line2 = $cart['cart_order']['address_line2'];
                $address_zipcode = $cart['cart_order']['address_zipcode'];
                $address_city = $cart['cart_order']['address_city'];
                $address_country = $cart['cart_order']['address_country'];
                $paypalSecret = $cart['cart_order']['paypalSecret'];
                $paypalKey = $cart['cart_order']['paypalKey'];
                $ispaypalSandboxEnabled = $cart['cart_order']['ispaypalSandboxEnabled'];
                $authorName = $cart['cart_order']['authorName'];
                $total_pay = $cart['cart_order']['total_pay'];
                $formatted_price = $cart['cart_order']['currencyData']['symbol'] . number_format($total_pay, $cart['cart_order']['currencyData']['decimal_degits']);
                return view('checkout.paypal', ['is_checkout' => 1, 'cart' => $cart, 'id' => $user->uuid, 'email' => $email, 'authorName' => $authorName, 'amount' => $total_pay, 'paypalSecret' => $paypalSecret, 'paypalKey' => $paypalKey, 'cart_order' => $cart['cart_order'], 'formatted_price' => $formatted_price]);
            }

        } else {
            return redirect()->route('checkout');
        }
    }

    public function processStripePayment(Request $request)
    {
        $email = Auth::user()->email;
        $input = $request->all();
        $cart = Session::get('cart', []);
        if (@$cart['cart_order'] && $input['token_id']) {
            if ($cart['cart_order']['stripeKey'] && $cart['cart_order']['stripeSecret']) {
                $currency = "usd";
                if (@$cart['cart_order']['currency']) {
                    $currency = $cart['cart_order']['currency'];
                }
                $stripeSecret = $cart['cart_order']['stripeSecret'];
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
                        'amount' => ($cart['cart_order']['total_pay'] * 1000),
                        'currency' => $currency,
                        'payment_method' => 'pm_card_visa',
                        'description' => 'Emart Order',
                    ]);
                    $cart['payment_status'] = true;
                    Session::put('cart', $cart);
                    Session::put('success', 'Payment successful');
                    Session::save();
                    $res = array('status' => true, 'data' => $charge, 'message' => 'success');
                    echo json_encode($res);
                    exit;
                } catch (Exception $e) {
                    $cart['payment_status'] = false;
                    Session::put('cart', $cart);
                    Session::put('error', $e->getMessage());
                    Session::save();
                    $res = array('status' => false, 'message' => $e->getMessage());
                    echo json_encode($res);
                    exit;
                }
            }
        }
    }
    public function processMercadoPagoPayment(Request $request)
    {
        $email = Auth::user()->email;
        $input = $request->all();
        $cart = Session::get('cart', []);
        if (@$cart['cart_order'] && $input['token_id']) {
            if ($cart['cart_order']['PublicKey'] && $cart['cart_order']['AccessToken']) {
                $currency = "usd";
                if (@$cart['cart_order']['currency']) {
                    $currency = $cart['cart_order']['currency'];
                }
                $mercadopagoAccess = $cart['cart_order']['AccessToken'];
                $name = $input['name'];
                $urladdress = "https://api.mercadopago.com/checkout/preferences";
                $data = "PublicKey=" . $request->input('PublicKey') . "&AccessToken=" . $request->input('AccessToken') . "&amount=" . $request->input('amount');
            }
        }
    }
    
    public function processPaypalPayment(Request $request)
    {
        $email = Auth::user()->email;
        $input = $request->all();
        $cart = Session::get('cart', []);
        if (@$cart['cart_order']) {
            if ($cart['cart_order']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
                $res = array('status' => true, 'data' => array(), 'message' => 'success');
                echo json_encode($res);
                exit;
            }
        }
        $cart['payment_status'] = false;
        Session::put('cart', $cart);
        Session::put('error', 'Faild Payment');
        Session::save();
        $res = array('status' => false, 'message' => 'Faild Payment');
        echo json_encode($res);
        exit;
    }
    
    public function razorpaypayment(Request $request)
    {
        $input = $request->all();
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $cart = Session::get('cart', []);
        $api_secret = $cart['cart_order']['razorpaySecret'];
        $api_key = $cart['cart_order']['razorpayKey'];
        $api = new Api($api_key, $api_secret);
        $payment = $api->payment->fetch($input['razorpay_payment_id']);
        if (count($input) && !empty($input['razorpay_payment_id'])) {
            try {
                if($payment['status'] !== 'captured'){
                    $response = $api->payment->fetch($input['razorpay_payment_id'])->capture(array('amount' => $payment['amount']));
                }
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::save();
            } catch (Exception $e) {
                Session::put('error', $e->getMessage());
                return $e->getMessage();
            }
        }
        Session::put('success', 'Payment successful');
        return redirect()->route('success');
    }
    
    public function notify()
    {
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
    
    public function success()
    {
        $requestUri = $_SERVER['REQUEST_URI'];
        if (strpos($requestUri, 'status_code=') !== false || strpos($requestUri, '&midtrans_token') !== false) {
            $fixedUri = preg_replace('/[?&]status_code=[^&]+/', '', $requestUri);
            $fixedUri = preg_replace('/&/', '?', $fixedUri, 1);
            return redirect($fixedUri);
        }
        $cart = Session::get('cart', []);
        $order_json = array();
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        if (isset($_GET['xendit_token'])) {
            $xendit_payment = Session::get('xendit_payment_token');
            if ($xendit_payment == $_GET['xendit_token']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['midtrans_token'])) {
            
            $midtrans_payment = Session::get('midtrans_payment_token');
            if ($midtrans_payment === $_GET['midtrans_token']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['mycoolpay_token'])) {
            
            $mycoolpay_paid = \App\Services\MyCoolPay::confirmed($_GET['mycoolpay_token'], 'checkout');   // #92: proven with MyCoolPay
            if ($mycoolpay_paid) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['mypvit_token'])) {
            
            $mypvit_paid = \App\Services\MyPVit::confirmed($_GET['mypvit_token'], 'checkout');   // #92: proven with PVit's status API
            if ($mypvit_paid) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['sebpay_token'])) {
            
            $sebpay_paid = \App\Services\Sebpay::confirmed($_GET['sebpay_token'], 'checkout');   // #92: proven with Sebpay (session approved)
            if ($sebpay_paid) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['wave_token'])) {
            
            $wave_paid = \App\Services\Wave::confirmed($_GET['wave_token'], 'checkout');   // F78: proven with Wave (session complete and succeeded)
            if ($wave_paid) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['kratos_token'])) {
            
            $kratos_paid = \App\Services\KratosPay::confirmed($_GET['kratos_token'], 'checkout');   // F78: proven with Kratos Pay (transaction success)
            if ($kratos_paid) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['pispi_token'])) {
            
            $pispi_paid = \App\Services\PiSpi::confirmed($_GET['pispi_token'], 'checkout');   // #92: proven with PI-SPI (request IRREVOCABLE)
            if ($pispi_paid) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['orangepay_token'])) {
          
             $submittedToken = $_GET['orangepay_token'];
            $sessionToken   = Session::get('orangepay_payment_token');

            if ($sessionToken !== $submittedToken) {
                session()->flash('error', 'Invalid or expired payment token.');
                return redirect()->route('wallet.pay');
            }

            $payToken           = Session::get('orangepay_payment_check_token');
            $accessToken        = Session::get('orangepay_access_token');
            $isSandbox          = Session::get('orangepay_isSandbox');

            if (!$payToken || !$accessToken) {
                session()->flash('error', 'Payment verification data missing.');
                return redirect()->route('wallet.pay');
            }

            $statusUrl = $isSandbox
                ? 'https://api.orange.com/orange-money-webpay/dev/v1/transactionstatus'
                : 'https://api.orange.com/orange-money-webpay/cm/v1/transactionstatus';

            try {
                $client = new Client();

                $response = $client->post($statusUrl, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $accessToken,
                    ],
                    'form_params' => [              // ← this is the key change
                        'pay_token' => $payToken,
                    ],
                ]);

                $result = json_decode($response->getBody()->getContents(), true);

                if (isset($result['status']) && strtoupper($result['status']) === 'SUCCESS') {
                    $cart = Session::get('wallet_cart', []);
                    $cart['payment_status'] = true;
                    Session::put('wallet_cart', $cart);
                    Session::put('success', 'Payment completed successfully via Orange Money');
                    Session::save();

                    // Proceed to render success view
                } else {
                    $errorMsg = $result['message'] ?? $result['status'] ?? 'Unknown status';
                    session()->flash('error', 'Payment not successful: ' . $errorMsg);
                    return redirect()->route('wallet.index');
                }
            } catch (\GuzzleHttp\Exception\ClientException $e) {
                $responseBody = $e->hasResponse() ? (string) $e->getResponse()->getBody() : '';
                session()->flash('error', 'Orange verification failed: ' . $responseBody);
                return redirect()->route('checkout');
            } catch (\Exception $e) {
                session()->flash('error', 'Error contacting Orange: ' . $e->getMessage());
                return redirect()->route('checkout');
            }
        }
        
        if (isset($_GET['token'])) {
            $payfast_payment = Session::get('payfast_payment_token');
            if ($payfast_payment == $_GET['token']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['reference'])) {
            $paystack_reference = Session::get('paystack_reference');
            $paystack_access_code = Session::get('paystack_access_code');
            if ($paystack_reference == $_GET['reference']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            }
        }
        if (isset($_GET['tx_ref']) && isset($_GET['status'])) {   
            $flutterwave_pay_tx_ref = Session::get('flutterwave_pay_tx_ref');
            if ($_GET['status'] == 'successful' && $flutterwave_pay_tx_ref == $_GET['tx_ref']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            } else {
                return redirect()->route('checkout');
            }
        }
        if (isset($_GET['preference_id']) && isset($_GET['payment_id']) && isset($_GET['status'])) {
            $mercadopago_preference_id = Session::get('mercadopago_preference_id');
            if ($_GET['status'] == 'approved' && $mercadopago_preference_id == $_GET['preference_id']) {
                $cart['payment_status'] = true;
                Session::put('cart', $cart);
                Session::put('success', 'Payment successful');
                Session::save();
            } else {
                return redirect()->route('checkout');
            }
        }
        $payment_method = (@$cart['cart_order']['payment_method']) ? $cart['cart_order']['payment_method'] : 'cod';
        return view('checkout.success', ['cart' => $cart, 'id' => $user->uuid, 'email' => $email, 'payment_method' => $payment_method]);
    }
    
    public function orderProccessing(Request $request)
    {
        $cart_order = $request->all();
        $email = Auth::user()->email;
        $user = VendorUsers::where('email', $email)->first();
        $cart = Session::get('cart', []);
        $cart['cart_order'] = $cart_order;
        Session::put('cart', $cart);
        Session::save();
        $res = array('status' => true);
        echo json_encode($res);
        exit;
    }

    public function distance($lat1, $lon1, $lat2, $lon2, $unit)
    {
        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        $dist = acos($dist);
        $dist = rad2deg($dist);
        $miles = $dist * 60 * 1.1515;
        $unit = strtoupper($unit);
        if ($unit == "KM") {
            return ($miles * 1.609344);
        }  else {
            return $miles;
        }
    }

    public function recalculateCartDeliveryCharge(&$cart)
    {
        /* #115: a cart with several stores: each store's charge with its own rules and position, then added. */
        if (\App\Services\MultiStoreCart::active($cart)) {
            \App\Services\MultiStoreCart::applyDelivery($cart, $_COOKIE,
                Session::get('takeawayOption') === "true" || ($cart['delivery_option'] ?? '') === 'takeaway');
            return;
        }
        /* Point 103: set again below only when traffic pricing applies. */
        unset($cart['deliveryTrafficPricing']);

        $address_lat = @$_COOKIE['address_lat'];
        $address_lng = @$_COOKIE['address_lng'];
        $vendor_latitude = $cart['vendor_latitude'] ?? @$_COOKIE['vendor_latitude'];
        $vendor_longitude = $cart['vendor_longitude'] ?? @$_COOKIE['vendor_longitude'];
        $distanceType = $cart['distanceType'] ?? @$_COOKIE['distanceType'] ?? 'km';
        $selfDelivery = filter_var($cart['isSelfDelivery'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $isCustomization = filter_var(
            $cart['is_delivery_charge_customization'] ?? (@$_COOKIE['is_delivery_charge_customization'] === 'true'),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($isCustomization) {
            $kmradius = 0;
            if ($address_lat && $address_lng && $vendor_latitude && $vendor_longitude) {
                $kmradius = $this->distance($address_lat, $address_lng, $vendor_latitude, $vendor_longitude, $distanceType);
            }
            $cart['deliverykm'] = $kmradius;

            // Maximum delivery charge among products in cart
            $maxDeliveryCharge = null;
            if (!empty($cart['item']) && is_array($cart['item'])) {
                foreach ($cart['item'] as $vId => $items) {
                    if (is_array($items)) {
                        foreach ($items as $pId => $itemData) {
                            $tiers = $itemData['delivery_charges'] ?? [];
                            if (!empty($tiers) && is_array($tiers)) {
                                $itemCharge = $this->calculateTierDeliveryCharge($tiers, $kmradius);
                                if ($maxDeliveryCharge === null || $itemCharge > $maxDeliveryCharge) {
                                    $maxDeliveryCharge = $itemCharge;
                                }
                            }
                        }
                    }
                }
            }

            if ($maxDeliveryCharge !== null) {
                $cart['deliverychargemain'] = round($maxDeliveryCharge, 2);
            } else {
                $cart['deliverychargemain'] = 0;
            }
        } else {
            // Global setting (Screenshot 1) / flat ecommerce delivery charge
            if (isset($_COOKIE['service_type']) && $_COOKIE['service_type'] == "Ecommerce Service" && isset($_COOKIE['ecommerce_delivery_charge'])) {
                $cart['deliverychargemain'] = @$_COOKIE['ecommerce_delivery_charge'];
                $cart['deliverykm'] = '';
            } else {
                $deliveryChargemain = @$_COOKIE['deliveryChargemain'];
                if (@$deliveryChargemain && @$address_lat && @$address_lng && @$vendor_latitude && @$vendor_longitude) {
                    $deliveryChargemain = json_decode($deliveryChargemain);
                    if (!empty($deliveryChargemain)) {
                        $delivery_charges_per_km = (float)($deliveryChargemain->delivery_charges_per_km ?? 0);
                        $minimum_delivery_charges = (float)($deliveryChargemain->minimum_delivery_charges ?? 0);
                        $minimum_delivery_charges_within_km = (float)($deliveryChargemain->minimum_delivery_charges_within_km ?? 0);
                        $kmradius = $this->distance($address_lat, $address_lng, $vendor_latitude, $vendor_longitude, $distanceType);
                        if ($minimum_delivery_charges_within_km >= $kmradius) {
                            $cart['deliverychargemain'] = $minimum_delivery_charges;
                        } else {
                            $cart['deliverychargemain'] = round(($kmradius * $delivery_charges_per_km), 2);
                        }
                        $cart['deliverykm'] = $kmradius;

                        /* Point 103: the time part and the busy multiplier, on
                           the region's charge only - a store's own charge (the
                           admin's settings carry vendor_can_modify, a store's
                           own do not) stays as it is. */
                        if (property_exists($deliveryChargemain, 'vendor_can_modify')) {
                            [$cart['deliverychargemain'], $cart['deliveryTrafficPricing']] = \App\Services\TrafficPricing::forDelivery(
                                (float) $cart['deliverychargemain'], (float) $kmradius, (string) $distanceType, $delivery_charges_per_km,
                                (string) ($cart['vendor']['id'] ?? ''), $vendor_latitude, $vendor_longitude, $address_lat, $address_lng);
                        }
                    }
                }
            }
        }

        $cart['delivery_option'] = Session::get('takeawayOption') === "true" ? "takeaway" : ($cart['delivery_option'] ?? "delivery");
        $cart['deliverycharge'] = ($cart['delivery_option'] === 'delivery' && !$selfDelivery) ? ($cart['deliverychargemain'] ?? 0) : 0;
        $cart['deliveryCharge'] = $cart['deliverycharge'];
    }

    public function calculateTierDeliveryCharge($tiers, $kmradius)
    {
        if (empty($tiers) || !is_array($tiers)) {
            return 0;
        }

        // Sort tiers by minimum_delivery_charges_within_km ascending
        usort($tiers, function ($a, $b) {
            $aWithin = (float)($a['minimum_delivery_charges_within_km'] ?? $a['minimumDeliveryChargesWithinKm'] ?? 0);
            $bWithin = (float)($b['minimum_delivery_charges_within_km'] ?? $b['minimumDeliveryChargesWithinKm'] ?? 0);
            return $aWithin <=> $bWithin;
        });

        foreach ($tiers as $tier) {
            $withinKm = (float)($tier['minimum_delivery_charges_within_km'] ?? $tier['minimumDeliveryChargesWithinKm'] ?? 0);
            $minCharge = (float)($tier['minimum_delivery_charges'] ?? $tier['minimumDeliveryCharges'] ?? 0);
            if ($kmradius <= $withinKm) {
                return $minCharge;
            }
        }

        $lastTier = end($tiers);
        $perKm = (float)($lastTier['delivery_charges_per_km'] ?? $lastTier['deliveryChargesPerKm'] ?? 0);
        return round($kmradius * $perKm, 2);
    }
}
