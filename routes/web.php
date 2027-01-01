<?php

use App\Http\Controllers\AllVendorsController;
use App\Http\Controllers\Auth\AjaxController;
use App\Http\Controllers\BrandsController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CmsController;
use App\Http\Controllers\ContactUsController;
use App\Http\Controllers\DiveinVendorController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\FavoritesController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LangController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\OffersController;
use App\Http\Controllers\OnDemandCheckoutController;
use App\Http\Controllers\OnDemandOrderController;
use App\Http\Controllers\OnDemandController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ParcelController;
use App\Http\Controllers\PayExtraChargeController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RentalController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SendEmailController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\MyCoolPayController;
use App\Http\Controllers\MyPVitController;
use App\Http\Controllers\SebpayController;
use App\Http\Controllers\WaveController;
use App\Http\Controllers\KratosPayController;
use App\Http\Controllers\PiSpiController;
use App\Http\Controllers\FinanceTopupController;
use App\Http\Controllers\TrendingController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\PayLaterServiceChargeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('set-location', [HomeController::class, 'setLocation'])->name('set-location');
Route::get('login', [LoginController::class, 'login'])->name('login');
Route::get('signup', [LoginController::class, 'signup'])->name('signup');
Route::get('search', [SearchController::class, 'index'])->name('search');
Route::get('privacy', [CmsController::class, 'privacypolicy'])->name('privacy');
Route::get('terms', [CmsController::class, 'termsofuse'])->name('terms');
Route::get('deliveryofsupport', [CmsController::class, 'deliveryofsupport'])->name('deliveryofsupport');
Route::get('lang/change', [LangController::class, 'change'])->name('changeLang');
Route::post('takeaway', [PaymentController::class, 'takeawayOption'])->name('takeaway');

Route::get('parcel/{id}', [ParcelController::class, 'parcel'])->name('parcel');
Route::get('parcel_checkout', [ParcelController::class, 'parcelCheckout'])->name('parcel_checkout');
Route::post('parcel_cart', [ParcelController::class, 'parcelCart'])->name('parcel_cart');
Route::post('parcel_select_carrier', [ParcelController::class, 'selectParcelCarrier'])->name('parcel_select_carrier');
Route::post('parcel_owner_push', [ParcelController::class, 'parcelOwnerPush'])->name('parcel_owner_push');
Route::post('parcel_order_proccessing', [ParcelController::class, 'parcelOrderProccessing'])->name('parcel_order_proccessing');
Route::get('process_parcel_order_pay', [ParcelController::class, 'processParcelOrderPay'])->name('process_parcel_order_pay');
Route::post('parcel_razorpay_payment', [ParcelController::class, 'parcelRazorpayPayment'])->name('parcel_razorpay_payment');
Route::get('parcel_success', [ParcelController::class, 'parcelSuccess'])->name('parcel_success');
Route::post('process_parcel_stripe', [ParcelController::class, 'processParcelStripePayment'])->name('process_parcel_stripe');
Route::post('apply_parcel_coupon', [ParcelController::class, 'applyParcelCoupon'])->name('apply_parcel_coupon');
Route::post('remove_parcel_coupon', [ParcelController::class, 'removeParcelCoupon'])->name('remove_parcel_coupon');
Route::post('process_parcel_paypal', [ParcelController::class, 'processParcelPaypalPayment'])->name('process_parcel_paypal');
Route::get('parcel_notify', [ParcelController::class, 'parcelNotify'])->name('parcel_notify');
Route::post('parcel_order_complete', [ParcelController::class, 'parcelOrderComplete'])->name('parcel_order_complete');
Route::post('send-parcel-sms', [ParcelController::class, 'sendParcelSms'])->name('send_parcel_sms');
Route::get('parcel_orders', [ParcelController::class, 'parcelOrders'])->name('parcel_orders');
/* Public parcel tracking - the QR code on a receipt points here. No auth and
 * no location guard: the person scanning is the receiver, not the customer. */
Route::get('track-parcel', [App\Http\Controllers\ParcelTrackingController::class, 'lookup'])->name('parcel_tracking_lookup');
Route::get('track-parcel/{id}', [App\Http\Controllers\ParcelTrackingController::class, 'track'])->name('parcel_tracking');

Route::post('find-rental-cars', [RentalController::class, 'findRentalCars'])->name('find_rental_cars');
Route::get('rental-success', [RentalController::class, 'rentalSuccess'])->name('rental_success');
Route::post('rental-order-proccessing', [RentalController::class, 'rentalOrderProccessing'])->name('rental_order_proccessing');
Route::get('process-rental-order-pay', [RentalController::class, 'processRentalOrderPay'])->name('process_rental_order_pay');
Route::post('rental-razorpay-payment', [RentalController::class, 'rentalRazorpayPayment'])->name('rental_razorpay_payment');
Route::post('rental-order-complete', [RentalController::class, 'rentalOrderComplete'])->name('rental_order_complete');
Route::get('rental-notify', [RentalController::class, 'rentalNotify'])->name('rental_notify');
Route::post('process-rental-stripe', [RentalController::class, 'processRentalStripePayment'])->name('process_rental_stripe');
Route::post('process-rental-paypal', [RentalController::class, 'processRentalPaypalPayment'])->name('process_rental_paypal');
Route::post('apply-rental-coupon', [RentalController::class, 'applyRentalCoupon'])->name('apply_rental_coupon');
Route::post('remove-rental-coupon', [RentalController::class, 'removeRentalCoupon'])->name('remove_rental_coupon');
Route::get('rental-cars-checkout', [RentalController::class, 'rentalCarsCheckout'])->name('rental_cars_checkout');
Route::get('rental-orders', [RentalController::class, 'RentalOrders'])->name('rental_orders');
Route::get('rental-orders-detail/{id}', [RentalController::class, 'RentalOrdersDetails'])->name('rental_orders_detail');

Route::get('my_order', [OrderController::class, 'index'])->name('my_order');
Route::get('completed_order', [OrderController::class, 'completedOrders'])->name('completed_order');
Route::get('pending_order', [OrderController::class, 'pendingOrder'])->name('pending_order');
Route::get('cancelled_order', [OrderController::class, 'cancelledOrder'])->name('cancelled_order');
Route::get('rejected_order', [OrderController::class, 'rejectedOrder'])->name('rejected_order');
Route::get('my_dinein', [OrderController::class, 'myDinein'])->name('my_dinein');
Route::get('dinein', [OrderController::class, 'dinein'])->name('dinein');
Route::get('contact-us', [ContactUsController::class, 'index'])->name('contact_us');
Route::get('trending', [TrendingController::class, 'index'])->name('trending');
Route::get('category/{id}', [VendorController::class, 'categoryDetail'])->name('category_detail');
Route::get('vendor-detail/{id}', [VendorController::class, 'index'])->name('vendor');
Route::get('cart', [ProductController::class, 'cart'])->name('cart');
Route::post('add-to-cart', [ProductController::class, 'addToCart'])->name('add-to-cart');
Route::post('reorder-add-to-cart', [ProductController::class, 'reorderaddToCart'])->name('reorder-add-to-cart');
Route::post('update-cart', [ProductController::class, 'update'])->name('update-cart');
Route::post('remove-from-cart', [ProductController::class, 'remove'])->name('remove-from-cart');
Route::post('change-quantity-cart', [ProductController::class, 'changeQuantityCart'])->name('change-quantity-cart');
Route::post('change-addon-quantity-cart', [ProductController::class, 'changeAddonQuantityCart'])->name('change-addon-quantity-cart');
Route::post('apply-coupon', [ProductController::class, 'applyCoupon'])->name('apply-coupon');
Route::post('remove-coupon', [ProductController::class, 'removeCoupon'])->name('remove-coupon');
Route::get('checkout', [CheckoutController::class, 'checkout'])->name('checkout');
Route::post('order-complete', [ProductController::class, 'orderComplete'])->name('order-complete');
Route::post('order-tip-add', [ProductController::class, 'orderTipAdd'])->name('order-tip-add');
Route::post('order-delivery-option', [ProductController::class, 'orderDeliveryOption'])->name('order-delivery-option');
Route::get('pay', [CheckoutController::class, 'proccesstopay'])->name('pay');
Route::post('order-proccessing', [CheckoutController::class, 'orderProccessing'])->name('order-proccessing');
Route::post('stripepaymentcallback', [PaymentController::class, 'stripePaymentcallback'])->name('stripepaymentcallback');
Route::post('process-stripe', [CheckoutController::class, 'processStripePayment'])->name('process-stripe');
Route::post('process-paypal', [CheckoutController::class, 'processPaypalPayment'])->name('process-paypal');
Route::post('razorpaypayment', [CheckoutController::class, 'razorpaypayment'])->name('razorpaypayment');
Route::get('success', [CheckoutController::class, 'success'])->name('success');
// #92 MyCoolPay: the links set in the MyCoolPay merchant space (see App\Services\MyCoolPay).
Route::get('mycoolpay/return/{result}', [MyCoolPayController::class, 'back'])->where('result', 'success|cancel|failure')->name('mycoolpay.return');
Route::post('mycoolpay/callback/{token}', [MyCoolPayController::class, 'callback'])->where('token', '[a-f0-9]{40}')->name('mycoolpay.callback');
// #92 MyPVIT (PVit): the links registered in the PVit merchant space > Urls (see App\Services\MyPVit).
Route::get('mypvit/return/{result}', [MyPVitController::class, 'back'])->where('result', 'success|failure')->name('mypvit.return');
Route::post('mypvit/callback/{token}', [MyPVitController::class, 'callback'])->where('token', '[a-f0-9]{40}')->name('mypvit.callback');
Route::get('mypvit/handoff', [MyPVitController::class, 'handoff'])->name('mypvit.handoff');
Route::get('mypvit/status/{reference}', [MyPVitController::class, 'status'])->where('reference', '[A-Za-z0-9]{6,20}')->name('mypvit.status');
// #92 Sebpay: the return and callback links sent with each payment (see App\Services\Sebpay).
Route::get('sebpay/{country}/return', [SebpayController::class, 'back'])->where('country', 'cm|gn')->name('sebpay.return');
Route::post('sebpay/{country}/callback/{token}', [SebpayController::class, 'callback'])->where(['country' => 'cm|gn', 'token' => '[a-f0-9]{40}'])->name('sebpay.callback');
// F78 Wave: the return link sent with each checkout session, and the webhook registered in the Wave Business portal (see App\Services\Wave).
Route::get('wave/return', [WaveController::class, 'back'])->name('wave.return');
Route::post('wave/webhook', [WaveController::class, 'webhook'])->middleware('throttle:120,1')->name('wave.webhook');
// F78 Kratos Pay: the customer chooses a card or Mobile Money on our page; the return link; the signed webhook (see App\Services\KratosPay).
Route::get('kratos/pay', [KratosPayController::class, 'choose'])->name('kratos.pay');
Route::post('kratos/pay', [KratosPayController::class, 'pay'])->middleware('throttle:20,1')->name('kratos.pay.submit');
Route::get('kratos/return', [KratosPayController::class, 'back'])->name('kratos.return');
Route::get('kratos/cancel', [KratosPayController::class, 'cancel'])->name('kratos.cancel');
Route::post('kratos/webhook', [KratosPayController::class, 'webhook'])->middleware('throttle:120,1')->name('kratos.webhook');
// #92: PI-SPI (the customer gives their alias on our page, then accepts in their bank app)
Route::get('pispi/pay', [PiSpiController::class, 'pay'])->name('pispi.pay');
Route::post('pispi/request', [PiSpiController::class, 'request'])->middleware('throttle:20,1')->name('pispi.request');
Route::get('pispi/status', [PiSpiController::class, 'status'])->middleware('throttle:60,1')->name('pispi.status');
Route::get('pispi/cancel', [PiSpiController::class, 'cancel'])->name('pispi.cancel');
// Finance F14: a Spideli Finance top-up opened from the app, paid with the client's gateways (no Finance screen here)
Route::get('finance/topup/{id}', [FinanceTopupController::class, 'start'])->where('id', '[A-Za-z0-9_-]{8,64}')->middleware('throttle:30,1')->name('finance.topup.start');
Route::get('finance/topup/{id}/done', [FinanceTopupController::class, 'done'])->where('id', '[A-Za-z0-9_-]{8,64}')->name('finance.topup.done');
Route::get('finance/topup/{id}/failed', [FinanceTopupController::class, 'failed'])->where('id', '[A-Za-z0-9_-]{8,64}')->name('finance.topup.failed');
// #114: a client subscribes to a provider's plan (wallet or the client's gateways), signed in
// F5: the Event Service - event pages, buying tickets (wallet or the region's gateways), the customer's tickets.
Route::get('events/{id}', [App\Http\Controllers\EventShopController::class, 'show'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('events.show');
Route::post('events/{id}/buy', [App\Http\Controllers\EventShopController::class, 'buy'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('events.buy');
Route::get('event-checkout/{id}/done', [App\Http\Controllers\EventShopController::class, 'done'])->where('id', 'evc_[0-9]+_[a-z0-9]{10}')->name('event-checkout.done');
Route::get('event-checkout/{id}/failed', [App\Http\Controllers\EventShopController::class, 'failed'])->where('id', 'evc_[0-9]+_[a-z0-9]{10}')->name('event-checkout.failed');
Route::get('my-tickets', [App\Http\Controllers\EventShopController::class, 'myTickets'])->name('my-tickets');
Route::get('my-tickets/{orderId}', [App\Http\Controllers\EventShopController::class, 'order'])->where('orderId', '[A-Za-z0-9_-]{1,64}')->name('my-tickets.order');
// Spideli Real Estate (second client document): property pages and the client's requests (visit, rent, buy); nothing is paid here.
Route::get('real-estate/property/{id}', [App\Http\Controllers\RealEstateShopController::class, 'show'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('re.property');
Route::post('real-estate/property/{id}/request', [App\Http\Controllers\RealEstateShopController::class, 'request'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.request');
Route::get('my-property-requests', [App\Http\Controllers\RealEstateShopController::class, 'myRequests'])->name('re.my-requests');
Route::post('my-property-requests/{id}/cancel', [App\Http\Controllers\RealEstateShopController::class, 'cancel'])->where('id', 'rer_[0-9]+_[a-z0-9]{10}')->middleware('throttle:20,1')->name('re.cancel');
// F100: Real Estate visit fees: pay to confirm a planned visit, or a proof of an outside payment; cancel (24 h rule); report a no-show (72 h)
Route::get('my-property-requests/{id}/visit-fee', [App\Http\Controllers\RealEstateVisitController::class, 'page'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('re.visit');
Route::post('my-property-requests/{id}/visit-fee', [App\Http\Controllers\RealEstateVisitController::class, 'pay'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.visit.pay');
Route::post('my-property-requests/{id}/visit-fee/proof', [App\Http\Controllers\RealEstateVisitController::class, 'proof'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.visit.proof');
Route::post('my-property-requests/{id}/visit-cancel', [App\Http\Controllers\RealEstateVisitController::class, 'cancel'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.visit.cancel');
Route::post('my-property-requests/{id}/visit-report', [App\Http\Controllers\RealEstateVisitController::class, 'report'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.visit.report');
Route::get('real-estate/visit-fee/{id}/done', [App\Http\Controllers\RealEstateVisitController::class, 'done'])->where('id', 'rvc_[0-9]+_[a-z0-9]{10}')->name('re.visit.done');
Route::get('real-estate/visit-fee/{id}/failed', [App\Http\Controllers\RealEstateVisitController::class, 'failed'])->where('id', 'rvc_[0-9]+_[a-z0-9]{10}')->name('re.visit.failed');
// Real Estate RE6 (client, 10 Dec): construction projects and pre-sales; a signed-in customer asks to reserve a unit (nothing is paid here).
Route::get('real-estate/projects', [App\Http\Controllers\RealEstateProjectShopController::class, 'index'])->name('re.projects');
Route::get('real-estate/project/{id}', [App\Http\Controllers\RealEstateProjectShopController::class, 'show'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('re.project');
Route::post('real-estate/project/{id}/reserve', [App\Http\Controllers\RealEstateProjectShopController::class, 'reserve'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.reserve');
Route::post('my-property-requests/reservation/{id}/cancel', [App\Http\Controllers\RealEstateProjectShopController::class, 'cancel'])->where('id', 'rsv_[0-9]+_[a-z0-9]{10}')->middleware('throttle:20,1')->name('re.reservation.cancel');
// Real Estate: the paid estimate (user, 9 Dec): choose an agency, describe the property, pay (wallet or the region's gateways)
Route::get('real-estate/estimate', [App\Http\Controllers\RealEstateEstimateController::class, 'agencies'])->name('re.estimate');
Route::get('real-estate/estimate/checkout/{id}/done', [App\Http\Controllers\RealEstateEstimateController::class, 'done'])->where('id', 'rec_[0-9]+_[a-z0-9]{10}')->name('re.estimate.done');
Route::get('real-estate/estimate/checkout/{id}/failed', [App\Http\Controllers\RealEstateEstimateController::class, 'failed'])->where('id', 'rec_[0-9]+_[a-z0-9]{10}')->name('re.estimate.failed');
Route::get('real-estate/estimate/{agencyId}', [App\Http\Controllers\RealEstateEstimateController::class, 'show'])->where('agencyId', '[A-Za-z0-9_-]{1,64}')->name('re.estimate.show');
Route::post('real-estate/estimate/{agencyId}', [App\Http\Controllers\RealEstateEstimateController::class, 'pay'])->where('agencyId', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.estimate.pay');
// Real Estate RE5 (client, 10 Dec): the tenant's leases and monthly rent (accept, pay with the wallet or a gateway, declare paid outside)
Route::get('my-rentals', [App\Http\Controllers\RealEstateRentController::class, 'index'])->name('re.rentals');
Route::get('my-rentals/rent/{rentId}', [App\Http\Controllers\RealEstateRentController::class, 'rent'])->where('rentId', '[A-Za-z0-9_-]{1,64}')->name('re.rent');
Route::post('my-rentals/rent/{rentId}/pay', [App\Http\Controllers\RealEstateRentController::class, 'pay'])->where('rentId', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.rent.pay');
Route::post('my-rentals/rent/{rentId}/declare', [App\Http\Controllers\RealEstateRentController::class, 'declare'])->where('rentId', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.rent.declare');
Route::get('my-rentals/{id}', [App\Http\Controllers\RealEstateRentController::class, 'show'])->where('id', '[A-Za-z0-9_-]{1,64}')->name('re.rentals.show');
Route::post('my-rentals/{id}/answer', [App\Http\Controllers\RealEstateRentController::class, 'answer'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.rentals.answer');
// RE5 repairs (R11): the tenant reports a repair or a complaint and follows the messages
Route::post('my-rentals/{id}/report', [App\Http\Controllers\RealEstateRentController::class, 'report'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('re.rentals.report');
Route::get('my-rentals/report/{ticketId}', [App\Http\Controllers\RealEstateRentController::class, 'ticket'])->where('ticketId', 'rtk_[0-9]+_[a-z0-9]{10}')->name('re.ticket');
Route::post('my-rentals/report/{ticketId}/reply', [App\Http\Controllers\RealEstateRentController::class, 'ticketReply'])->where('ticketId', 'rtk_[0-9]+_[a-z0-9]{10}')->middleware('throttle:30,1')->name('re.ticket.reply');
Route::post('my-rentals/report/{ticketId}/close', [App\Http\Controllers\RealEstateRentController::class, 'ticketClose'])->where('ticketId', 'rtk_[0-9]+_[a-z0-9]{10}')->middleware('throttle:20,1')->name('re.ticket.close');
Route::get('real-estate/rent/checkout/{id}/done', [App\Http\Controllers\RealEstateRentController::class, 'done'])->where('id', 'rrc_[0-9]+_[a-z0-9]{10}')->name('re.rent.done');
Route::get('real-estate/rent/checkout/{id}/failed', [App\Http\Controllers\RealEstateRentController::class, 'failed'])->where('id', 'rrc_[0-9]+_[a-z0-9]{10}')->name('re.rent.failed');
// Carpool (OF3 a, user 9 Dec): find a ride, book and pay seats (wallet or the region's gateways), My trips; publishing stays in the app.
Route::get('carpool/ride/{id}', [App\Http\Controllers\CarpoolShopController::class, 'ride'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('carpool.ride');
Route::post('carpool/ride/{id}/book', [App\Http\Controllers\CarpoolShopController::class, 'book'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.book');
Route::get('carpool/checkout/{id}/done', [App\Http\Controllers\CarpoolShopController::class, 'done'])->where('id', 'cpc_[0-9]+_[a-z0-9]{10}')->name('carpool.done');
Route::get('carpool/checkout/{id}/failed', [App\Http\Controllers\CarpoolShopController::class, 'failed'])->where('id', 'cpc_[0-9]+_[a-z0-9]{10}')->name('carpool.failed');
Route::get('my-trips', [App\Http\Controllers\CarpoolShopController::class, 'myTrips'])->name('carpool.my-trips');
Route::post('my-trips/{id}/cancel', [App\Http\Controllers\CarpoolShopController::class, 'cancel'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.cancel');
// Carpool parcels the Quishiba way (user, 10 Dec): senders' requests and travellers' offers
// Carpool (user, 11 Dec): publish a ride on the website, as the Poolmate web (Add vehicle, then the 4 steps)
Route::post('carpool/vehicles', [App\Http\Controllers\CarpoolShopController::class, 'vehicleStore'])->middleware('throttle:10,1')->name('carpool.vehicles.store');
// Carpool profile (user, 11 Dec, as the Poolmate web; only in the Carpool section): documents, vehicles, preferences
Route::get('carpool/profile', [App\Http\Controllers\CarpoolShopController::class, 'profile'])->name('carpool.profile');
Route::post('carpool/profile/documents', [App\Http\Controllers\CarpoolShopController::class, 'profileDocuments'])->middleware('throttle:10,1')->name('carpool.profile.documents');
Route::post('carpool/profile', [App\Http\Controllers\CarpoolShopController::class, 'profileSave'])->middleware('throttle:20,1')->name('carpool.profile.save');
Route::post('carpool/profile/vehicles/{id?}', [App\Http\Controllers\CarpoolShopController::class, 'profileVehicle'])->where('id', 'cpv_[0-9]+_[a-z0-9]{10}|[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.profile.vehicle');
Route::post('carpool/profile/vehicles/{id}/delete', [App\Http\Controllers\CarpoolShopController::class, 'profileVehicleDelete'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.profile.vehicle.delete');
Route::post('carpool/publish', [App\Http\Controllers\CarpoolShopController::class, 'publish'])->middleware('throttle:10,1')->name('carpool.publish');
Route::get('carpool/requests/more', [App\Http\Controllers\CarpoolShopController::class, 'requestsMore'])->middleware('throttle:60,1')->name('carpool.requests.more');   // View more (6 at a time)
Route::get('carpool/requests/new', [App\Http\Controllers\CarpoolShopController::class, 'requestNew'])->name('carpool.requests.new');
Route::post('carpool/requests', [App\Http\Controllers\CarpoolShopController::class, 'requestStore'])->middleware('throttle:10,1')->name('carpool.requests.store');
Route::get('carpool/requests/{id}', [App\Http\Controllers\CarpoolShopController::class, 'requestShow'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('carpool.requests.show');
Route::post('carpool/requests/{id}/offer', [App\Http\Controllers\CarpoolShopController::class, 'offerStore'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.offers.store');
Route::post('carpool/requests/{id}/close', [App\Http\Controllers\CarpoolShopController::class, 'requestClose'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.requests.close');
Route::post('carpool/requests/{id}/offers/{offerId}/accept', [App\Http\Controllers\CarpoolShopController::class, 'offerAccept'])->where(['id' => '[A-Za-z0-9_-]{1,128}', 'offerId' => '[A-Za-z0-9_-]{1,128}'])->middleware('throttle:20,1')->name('carpool.offers.accept');
Route::post('carpool/offers/{id}/withdraw', [App\Http\Controllers\CarpoolShopController::class, 'offerWithdraw'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('carpool.offers.withdraw');
// Car Rental marketplace (client's point 79, answers 28 Dec; admin docs/CAR-RENTAL-PLAN.md): the home is HomeController ("Rental Service")
Route::get('car-rental/vehicle/{id}', [App\Http\Controllers\RentalShopController::class, 'vehicle'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('rmw.vehicle');
Route::post('car-rental/vehicle/{id}/book', [App\Http\Controllers\RentalShopController::class, 'book'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('rmw.book');
Route::get('car-rental/checkout/{id}/done', [App\Http\Controllers\RentalShopController::class, 'done'])->where('id', 'rck_[0-9]+_[a-z0-9]{10}')->name('rmw.checkout.done');
Route::get('car-rental/checkout/{id}/failed', [App\Http\Controllers\RentalShopController::class, 'failed'])->where('id', 'rck_[0-9]+_[a-z0-9]{10}')->name('rmw.checkout.failed');
Route::get('car-rental/my-rentals', [App\Http\Controllers\RentalShopController::class, 'bookings'])->name('rmw.bookings');
Route::get('car-rental/my-rentals/{id}', [App\Http\Controllers\RentalShopController::class, 'booking'])->where('id', 'RNT-[A-Z0-9]{6}')->name('rmw.booking');
Route::post('car-rental/my-rentals/{id}/cancel', [App\Http\Controllers\RentalShopController::class, 'cancel'])->where('id', 'RNT-[A-Z0-9]{6}')->middleware('throttle:20,1')->name('rmw.cancel');
Route::post('car-rental/my-rentals/{id}/extras', [App\Http\Controllers\RentalShopController::class, 'payExtras'])->where('id', 'RNT-[A-Z0-9]{6}')->middleware('throttle:20,1')->name('rmw.extras');
Route::post('car-rental/my-rentals/{id}/review', [App\Http\Controllers\RentalShopController::class, 'review'])->where('id', 'RNT-[A-Z0-9]{6}')->middleware('throttle:20,1')->name('rmw.review');
// Spideli Travel (client's answers 22 Dec; admin docs/TRAVEL-PLAN.md): the home is HomeController ("Travel Service")
// F102: the app's in-app browser: starts the gateway of an app checkout, the gateway's return pages, the page the app watches
Route::get('app-pay/{id}', [App\Http\Controllers\AppPaymentsController::class, 'open'])->where('id', '(evc|trk|rvc|cmk|rck)_[0-9]+_[a-z0-9]{10}')->middleware('throttle:30,1')->name('app-pay.open');
Route::get('app-pay/{id}/done', [App\Http\Controllers\AppPaymentsController::class, 'done'])->where('id', '(evc|trk|rvc|cmk|rck)_[0-9]+_[a-z0-9]{10}')->name('app-pay.done');
Route::get('app-pay/{id}/failed', [App\Http\Controllers\AppPaymentsController::class, 'failed'])->where('id', '(evc|trk|rvc|cmk|rck)_[0-9]+_[a-z0-9]{10}')->name('app-pay.failed');
Route::get('app/return/{id}', [App\Http\Controllers\AppPaymentsController::class, 'back'])->where('id', '(evc|trk|rvc|cmk|rck)_[0-9]+_[a-z0-9]{10}')->name('app-pay.return');
// F98: a signed-in customer's region choice, kept on the account (users/{uid}.selectedRegionId)
Route::get('region-choice', [App\Http\Controllers\RegionChoiceController::class, 'show'])->middleware('throttle:30,1')->name('region.choice');
Route::post('region-choice', [App\Http\Controllers\RegionChoiceController::class, 'save'])->middleware('throttle:20,1')->name('region.choice.save');
Route::get('travel/places', [App\Http\Controllers\TravelShopController::class, 'places'])->middleware('throttle:120,1')->name('trw.places');
Route::get('travel/departure/{id}', [App\Http\Controllers\TravelShopController::class, 'departure'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('trw.departure');
Route::post('travel/departure/{id}/book', [App\Http\Controllers\TravelShopController::class, 'book'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('trw.book');
Route::get('travel/checkout/{id}/done', [App\Http\Controllers\TravelShopController::class, 'done'])->where('id', 'trk_[0-9]+_[a-z0-9]{10}')->name('trw.checkout.done');
Route::get('travel/checkout/{id}/failed', [App\Http\Controllers\TravelShopController::class, 'failed'])->where('id', 'trk_[0-9]+_[a-z0-9]{10}')->name('trw.checkout.failed');
Route::get('travel/my-tickets', [App\Http\Controllers\TravelShopController::class, 'trips'])->name('trw.trips');
Route::get('travel/my-tickets/{code}', [App\Http\Controllers\TravelShopController::class, 'trip'])->where('code', 'TRV-[A-Z0-9]{6}')->name('trw.trip');
Route::post('travel/my-tickets/{code}/cancel', [App\Http\Controllers\TravelShopController::class, 'cancel'])->where('code', 'TRV-[A-Z0-9]{6}')->middleware('throttle:20,1')->name('trw.cancel');
Route::get('travel/my-tickets/{code}/change', [App\Http\Controllers\TravelShopController::class, 'moveForm'])->where('code', 'TRV-[A-Z0-9]{6}')->name('trw.move');
Route::post('travel/my-tickets/{code}/change', [App\Http\Controllers\TravelShopController::class, 'move'])->where('code', 'TRV-[A-Z0-9]{6}')->middleware('throttle:20,1')->name('trw.move.save');
// Spideli Commodities (second client document, Part 2; client's answers 16 Dec): the home is HomeController ("Commodities Service")
Route::get('commodities/item/{id}', [App\Http\Controllers\CommoditiesShopController::class, 'show'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('com.item');
Route::post('commodities/item/{id}/interest', [App\Http\Controllers\CommoditiesShopController::class, 'interest'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('com.interest');
Route::get('commodities/post', [App\Http\Controllers\CommoditiesShopController::class, 'create'])->name('com.post');
Route::post('commodities/post', [App\Http\Controllers\CommoditiesShopController::class, 'store'])->middleware('throttle:10,1')->name('com.post.store');
Route::get('commodities/post/{id}/edit', [App\Http\Controllers\CommoditiesShopController::class, 'edit'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('com.edit');   // user, 16 Dec
Route::post('commodities/post/{id}', [App\Http\Controllers\CommoditiesShopController::class, 'update'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:10,1')->name('com.update');
Route::get('my-commodities', [App\Http\Controllers\CommoditiesShopController::class, 'mine'])->name('com.mine');
Route::post('my-commodities/{id}/withdraw', [App\Http\Controllers\CommoditiesShopController::class, 'withdraw'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('com.withdraw');
Route::post('my-commodities/{id}/extend', [App\Http\Controllers\CommoditiesShopController::class, 'extend'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('com.extend');
Route::get('commodities/documents', [App\Http\Controllers\CommoditiesShopController::class, 'documents'])->name('com.documents');
Route::post('commodities/documents', [App\Http\Controllers\CommoditiesShopController::class, 'documentsSave'])->middleware('throttle:10,1')->name('com.documents.save');
Route::get('commodities/deal/{id}/pay', [App\Http\Controllers\CommoditiesShopController::class, 'deal'])->where('id', '[A-Za-z0-9_-]{1,128}')->name('com.deal');
Route::post('commodities/deal/{id}/pay', [App\Http\Controllers\CommoditiesShopController::class, 'pay'])->where('id', '[A-Za-z0-9_-]{1,128}')->middleware('throttle:20,1')->name('com.deal.pay');
Route::get('commodities/deal/checkout/{id}/done', [App\Http\Controllers\CommoditiesShopController::class, 'done'])->where('id', 'cmk_[0-9]+_[a-z0-9]{10}')->name('com.deal.done');
Route::get('commodities/deal/checkout/{id}/failed', [App\Http\Controllers\CommoditiesShopController::class, 'failed'])->where('id', 'cmk_[0-9]+_[a-z0-9]{10}')->name('com.deal.failed');

Route::post('store-subscription/{planId}', [App\Http\Controllers\StoreSubscriptionController::class, 'buy'])->where('planId', '[A-Za-z0-9_-]{8,64}')->middleware('throttle:20,1')->name('store-subscription.buy');
Route::get('provider-subscription/{planId}', [App\Http\Controllers\ProviderSubscriptionController::class, 'show'])->where('planId', '[A-Za-z0-9_-]{8,64}')->name('provider-subscription.show');
Route::post('provider-subscription/{planId}', [App\Http\Controllers\ProviderSubscriptionController::class, 'pay'])->where('planId', '[A-Za-z0-9_-]{8,64}')->middleware('throttle:20,1')->name('provider-subscription.pay');
Route::post('provider-subscription/{planId}/wallet', [App\Http\Controllers\ProviderSubscriptionController::class, 'buyWithWallet'])->where('planId', '[A-Za-z0-9_-]{8,64}')->middleware('throttle:20,1')->name('provider-subscription.wallet');
Route::get('provider-subscription/checkout/{id}/done', [App\Http\Controllers\ProviderSubscriptionController::class, 'done'])->where('id', 'psc_[0-9]+_[a-z0-9]{10}')->name('provider-subscription.done');
Route::get('provider-subscription/checkout/{id}/failed', [App\Http\Controllers\ProviderSubscriptionController::class, 'failed'])->where('id', 'psc_[0-9]+_[a-z0-9]{10}')->name('provider-subscription.failed');
Route::get('failed', [CheckoutController::class, 'failed'])->name('failed');
Route::get('notify', [CheckoutController::class, 'notify'])->name('notify');
Route::get('transactions', [TransactionController::class, 'index'])->name('transactions');
Route::get('offers', [OffersController::class, 'index'])->name('offers');
Route::get('profile', [ProfileController::class, 'index'])->name('profile');
/* Business account application - the customer half of APP-SPEC-ADMIN.md 18.
 * The app could already apply and the admin could already approve; the website
 * had no way in at all. */
Route::get('business-account', [App\Http\Controllers\BusinessAccountController::class, 'index'])->name('business_account');
/* Saved mobile money numbers - the customer half of APP-SPEC-CUSTOMER-APP 7.
 * A store, not a checkout step: no gateway in this panel collects a number. */
Route::get('payment-methods', [App\Http\Controllers\PaymentMethodController::class, 'index'])->name('payment_methods');
Route::get('favorite-stores', [FavoritesController::class, 'index'])->name('favorites');
Route::get('favorite-products', [FavoritesController::class, 'favProduct'])->name('favorites.product');

Route::get('vendors', [AllVendorsController::class, 'index'])->name('vendors');
Route::get('vendors/category/{id}', [AllVendorsController::class, 'VendorsbyCategory'])->name('vendorsbycategory');
Route::get('brands', [BrandsController::class, 'index'])->name('brands');
Route::get('categories', [VendorController::class, 'categoryList'])->name('categorylist');
Route::get('products/{type}/{id}', [ProductController::class, 'productList'])->name('productlist');
Route::get('products', [ProductController::class, 'productListAll'])->name('productlist.all');
Route::get('product/{id}', [ProductController::class, 'productDetail'])->name('productdetail');
Route::get('dinein', [DiveinVendorController::class, 'index'])->name('dineinVendors');
Route::get('dyiningvendor', [DiveinVendorController::class, 'dyiningvendor'])->name('dyiningvendor');
Route::post('sendnotification', [VendorController::class, 'sendnotification'])->name('sendnotification');
Route::post('setToken', [AjaxController::class, 'setToken'])->name('setToken');
Route::post('logout', [AjaxController::class, 'logout'])->name('logout');
Route::post('newRegister', [AjaxController::class, 'newRegister'])->name('newRegister');
Route::post('checkEmail', [App\Http\Controllers\Auth\AjaxController::class, 'checkEmail'])->name('checkEmail');
Route::post('sendemail/send', [SendEmailController::class, 'send'])->name('sendContactUsMail');
Route::get('my_order/{id}', [OrderController::class, 'edit'])->name('orderDetails');
Route::post('add-cart-note', [OrderController::class, 'addCartNote'])->name('add-cart-note');
Route::get('page/{slug}', [CmsController::class, 'index'])->name('page');
Route::post('send-email', [App\Http\Controllers\SendEmailController::class, 'sendMail'])->name('sendMail');
Route::get('forgot-password', [App\Http\Controllers\LoginController::class, 'forgotPassword'])->name('forgot-password');
Route::post('remove-cart-data', [PaymentController::class, 'removeCartData'])->name('remove-cart-data');
Route::get('check-cart-data', [PaymentController::class, 'checkCartData'])->name('check-cart-data');
Route::get('buy-gift-card', [App\Http\Controllers\GiftCardController::class, 'index'])->name('customize.giftcard');
Route::post('gift-card-processing', [App\Http\Controllers\GiftCardController::class, 'giftCardProcessing'])->name('giftcard.processing');
Route::get('pay-giftcard', [App\Http\Controllers\GiftCardController::class, 'proccesstopay'])->name('giftcard.pay');
Route::get('gift-card-success', [App\Http\Controllers\GiftCardController::class, 'success'])->name('giftcard.success');
Route::get('giftcards', [App\Http\Controllers\GiftCardController::class, 'giftcards'])->name('giftcards');

/* Customer subscriptions - the plan that lifts the free order-history limit. */
Route::get('subscription-plans', [App\Http\Controllers\SubscriptionController::class, 'index'])->name('subscription.plans');
Route::post('giftcard-razorpaypayment', [App\Http\Controllers\GiftCardController::class, 'razorpaypayment'])->name('giftcard.razorpaypayment');
Route::post('giftcard-stripepayment', [App\Http\Controllers\GiftCardController::class, 'processStripePayment'])->name('giftcard.stripepayment');
Route::post('giftcard-paypalpayment', [App\Http\Controllers\GiftCardController::class, 'processPaypalPayment'])->name('giftcard.paypalpayment');
Route::get('delivery-address', [App\Http\Controllers\DeliveryAddressController::class, 'index'])->name('delivery-address.index');
Route::get('service/{id}', [OnDemandController::class, 'index'])->name('service');
Route::get('provider/{id}', [OnDemandController::class, 'index'])->name('provider');
Route::get('ondemand-categories', [OnDemandController::class, 'categoryList'])->name('ondemand.categorylist');
Route::get('ondemand-provider/{id}', [OnDemandController::class, 'providerDetail'])->name('ondemand-providerdetail');
Route::get('ondemand-services', [OnDemandController::class, 'servicesList'])->name('ondemand-services');
Route::get('services/category/{id}', [OnDemandController::class, 'servicesByCategory'])->name('ServicebyCategory');
Route::post('ondemand-cart', [OnDemandController::class, 'onDemandCart'])->name('ondemand-cart');
Route::get('ondemand-checkout', [OnDemandController::class, 'onDemandCheckout'])->name('ondemand-checkout');
Route::post('set-extra-charge', [OnDemandController::class, 'setExtraCharge'])->name('set-extra-charge');
Route::post('set-task-charge', [OnDemandController::class, 'setTaskCharge'])->name('set-task-charge');   // point 88
Route::get('pay-extra-charge', [OnDemandController::class, 'payExtraCharge'])->name('pay-extra-charge');
Route::post('set-service-charge', [PayLaterServiceChargeController::class, 'setServiceCharge'])->name('set-service-charge');
Route::get('pay-service-charge', [PayLaterServiceChargeController::class, 'payServiceCharge'])->name('pay-service-charge');
Route::post('change-service-quantity-cart', [OnDemandController::class, 'changeQuantityCart'])->name('change-service-quantity-cart');
Route::post('apply-service-coupon', [OnDemandController::class, 'applyCoupon'])->name('apply-service-coupon');
Route::post('remove-service-coupon', [OnDemandController::class, 'removeCoupon'])->name('remove-service-coupon');
Route::post('remove-service-from-cart', [OnDemandController::class, 'remove'])->name('remove-service-from-cart');
Route::post('service-order-proccessing', [OnDemandCheckoutController::class, 'orderProccessing'])->name('service-order-proccessing');
Route::get('omdemand-pay', [OnDemandCheckoutController::class, 'proccesstopay'])->name('ondemand-pay');
Route::post('ondemand-razorpay-payment', [OnDemandCheckoutController::class, 'razorpaypayment'])->name('ondemand-razorpay-payment');
Route::post('ondemand-process-stripe', [OnDemandCheckoutController::class, 'processStripePayment'])->name('ondemand-process-stripe');
Route::post('ondemand-process-paypal', [OnDemandCheckoutController::class, 'processPaypalPayment'])->name('ondemand-process-paypal');
Route::get('ondemand-success', [OnDemandCheckoutController::class, 'success'])->name('ondemand-success');
Route::get('ondemand-failed', [OnDemandCheckoutController::class, 'failed'])->name('ondemand-failed');
Route::post('ondemand-order-complete', [OnDemandCheckoutController::class, 'orderComplete'])->name('ondemand-order-complete');
Route::get('my-bookings', [OnDemandOrderController::class, 'index'])->name('my-bookings');
Route::get('completed-booking', [OnDemandOrderController::class, 'completedBookings'])->name('completed-booking');
Route::get('pending-booking', [OnDemandOrderController::class, 'pendingBookings'])->name('pending-booking');
Route::get('cancelled-booking', [OnDemandOrderController::class, 'cancelledBookings'])->name('cancelled-booking');
Route::get('accepted-booking', [OnDemandOrderController::class, 'acceptedBookings'])->name('accepted-booking');
Route::get('ongoing-booking', [OnDemandOrderController::class, 'ongoingBookings'])->name('ongoing-booking');
Route::post('extra-pay-proccessing', [PayExtraChargeController::class, 'orderProccessing'])->name('extra-pay-proccessing');
Route::get('extra-pay', [PayExtraChargeController::class, 'proccesstopay'])->name('extra-pay');
Route::get('extra-pay-success', [PayExtraChargeController::class, 'success'])->name('extra-pay-success');
Route::get('extra-pay-failed', [PayExtraChargeController::class, 'failed'])->name('extra-pay-failed');
Route::post('extra-pay-razorpay', [PayExtraChargeController::class, 'razorpaypayment'])->name('extra-pay-razorpay');
Route::post('extra-pay-stripe', [PayExtraChargeController::class, 'processStripePayment'])->name('extra-pay-stripe');
Route::post('extra-pay-paypal', [PayExtraChargeController::class, 'processPaypalPayment'])->name('extra-pay-paypal');
Route::get('ondemand-search', [SearchController::class, 'onDemandSearch'])->name('ondemand-search');
Route::get('favorite-providers', [FavoritesController::class, 'favProvider'])->name('favorites.provider');
Route::get('favorite-services', [FavoritesController::class, 'favService'])->name('favorites.service');
Route::post('apply-service-charge-coupon', [PayLaterServiceChargeController::class, 'applyCoupon'])->name('apply-service-charge-coupon');
Route::post('remove-service-charge-coupon', [PayLaterServiceChargeController::class, 'removeCoupon'])->name('remove-service-charge-coupon');
Route::post('service-charge-proccessing', [PayLaterServiceChargeController::class, 'orderProccessing'])->name('service-charge-proccessing');
Route::get('service-charge-pay', [PayLaterServiceChargeController::class, 'proccesstopay'])->name('service-charge-pay');
Route::get('service-charge-success', [PayLaterServiceChargeController::class, 'success'])->name('service-charge-success');
Route::get('service-charge-failed', [PayLaterServiceChargeController::class, 'failed'])->name('service-charge-failed');
Route::post('service-charge-razorpay', [PayLaterServiceChargeController::class, 'razorpaypayment'])->name('service-charge-razorpay');
Route::post('service-charge-stripe', [PayLaterServiceChargeController::class, 'processStripePayment'])->name('service-charge-stripe');
Route::post('service-charge-paypal', [PayLaterServiceChargeController::class, 'processPaypalPayment'])->name('service-charge-paypal');
Route::post('store-firebase-service', [HomeController::class,'storeServiceFile'])->name('storeServiceFile');

Route::get('pay-wallet', [App\Http\Controllers\TransactionController::class, 'proccesstopaywallet'])->name('pay-wallet');
Route::post('wallet-proccessing', [App\Http\Controllers\TransactionController::class, 'walletProccessing'])->name('wallet-proccessing');
Route::post('wallet-process-stripe', [App\Http\Controllers\TransactionController::class, 'processStripePayment'])->name('wallet-process-stripe');
Route::post('wallet-process-paypal', [App\Http\Controllers\TransactionController::class, 'processPaypalPayment'])->name('wallet-process-paypal');
Route::post('razorpaywalletpayment', [App\Http\Controllers\TransactionController::class, 'razorpaypayment'])->name('razorpaywalletpayment');
Route::post('wallet-process-mercadopago', [App\Http\Controllers\TransactionController::class, 'processMercadoPagoPayment'])->name('wallet-process-mercadopago');
Route::get('wallet-success', [App\Http\Controllers\TransactionController::class, 'success'])->name('wallet-success');
Route::get('wallet-notify', [App\Http\Controllers\TransactionController::class, 'notify'])->name('wallet-notify');