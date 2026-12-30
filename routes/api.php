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
Route::post('/app-payments/methods', [App\Http\Controllers\AppPaymentsController::class, 'methods'])->middleware('throttle:60,1')->name('app-payments.methods');
Route::post('/app-payments/start', [App\Http\Controllers\AppPaymentsController::class, 'start'])->middleware('throttle:20,1')->name('app-payments.start');
Route::get('/app-payments/{id}', [App\Http\Controllers\AppPaymentsController::class, 'show'])->where('id', '(evc|trk)_[0-9]+_[a-z0-9]{10}')->middleware('throttle:60,1')->name('app-payments.show');
