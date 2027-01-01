<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::post('/delete-user', [App\Http\Controllers\ApiController::class, 'deleteUserFromDb'])->name('deleteUserFromDb');

// F102: the Spideli app pays for event tickets and Travel one-way tickets (Authorization: Bearer <Firebase ID token>)
// F83: the Store / Provider panels save or remove a browser for notifications, or send a test (Firebase ID token)
Route::post('/web-push/panel', [App\Http\Controllers\WebPushPanelController::class, 'handle'])->middleware('throttle:30,1')->name('web-push.panel');
Route::post('/app-payments/methods', [App\Http\Controllers\AppPaymentsController::class, 'methods'])->middleware('throttle:60,1')->name('app-payments.methods');
Route::post('/app-payments/start', [App\Http\Controllers\AppPaymentsController::class, 'start'])->middleware('throttle:20,1')->name('app-payments.start');
// F103: "I'm interested" in a Commodities post, from the app (pay a deal = kind com_deal of /start)
Route::post('/app-payments/commodities/interest', [App\Http\Controllers\AppPaymentsController::class, 'commodityInterest'])->middleware('throttle:20,1')->name('app-payments.commodities.interest');
Route::get('/app-payments/{id}', [App\Http\Controllers\AppPaymentsController::class, 'show'])->where('id', '(evc|trk|rvc|cmk|rck)_[0-9]+_[a-z0-9]{10}')->middleware('throttle:60,1')->name('app-payments.show');
// F100: Real Estate visit fees from the app: a proof of an outside payment, cancel a planned visit (24 h rule), report a no-show (72 h)
Route::post('/app-payments/re-visit/{id}/proof', [App\Http\Controllers\AppPaymentsController::class, 'visitProof'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('app-payments.re-visit.proof');
Route::post('/app-payments/re-visit/{id}/cancel', [App\Http\Controllers\AppPaymentsController::class, 'visitCancel'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('app-payments.re-visit.cancel');
Route::post('/app-payments/re-visit/{id}/report', [App\Http\Controllers\AppPaymentsController::class, 'visitReport'])->where('id', '[A-Za-z0-9_-]{1,64}')->middleware('throttle:20,1')->name('app-payments.re-visit.report');
