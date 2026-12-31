<?php

namespace App\Http\Controllers;

use App\Services\AppPaymentError;
use App\Services\AppPayments;
use App\Services\FirebaseIdToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * F102: the Spideli app pays for event tickets and Travel one-way tickets inside the app (App\Services\AppPayments).
 *  JSON API (routes/api.php, Authorization: Bearer <Firebase ID token>): methods, start, show.
 *  Pages for the app's in-app browser (routes/web.php): open (starts the gateway), done / failed (the gateway's return
 *  pages), back (the return page the app watches: /app/return/{id}).
 * Answers: {"status": "okay", …} or {"status": "error", "code", "message"} with the HTTP status of APP-SPEC-F102 §6.
 */
class AppPaymentsController extends Controller
{
    protected function lang(Request $request)
    {
        $l = (string)$request->input('lang', '');
        if (in_array($l, ['en', 'fr', 'ar'], true)) {
            app()->setLocale($l);
        }
    }

    protected function uid(Request $request)
    {
        $h = (string)$request->header('Authorization', '');
        if (!preg_match('/^Bearer\s+(\S+)$/', $h, $m)) {
            throw new AppPaymentError(401, 'sign_in');
        }
        try {
            return FirebaseIdToken::verify($m[1]);
        } catch (\RuntimeException $e) {
            throw new AppPaymentError($e->getMessage() === 'try_again' ? 503 : 401, $e->getMessage() === 'try_again' ? 'try_again' : 'sign_in');
        }
    }

    protected function answer(callable $fn)
    {
        try {
            return response()->json(['status' => 'okay'] + $fn());
        } catch (AppPaymentError $e) {
            return $this->error($e->httpStatus, $e->errorCode, $e->extra);
        } catch (\Throwable $e) {
            Log::error('App payments API', ['error' => $e->getMessage()]);
            return $this->error(503, 'try_again');
        }
    }

    protected function error($http, $code, array $extra = [])
    {
        $key = 'lang.apw_err_' . $code;
        $message = trans($key, ['left' => $extra['left'] ?? '', 'max' => $extra['max'] ?? '', 'day' => $extra['day'] ?? '']);
        return response()->json(['status' => 'error', 'code' => $code, 'message' => $message === $key ? trans('lang.apw_err_try_again') : $message] + $extra, $http);
    }

    public function methods(Request $request)
    {
        $this->lang($request);
        return $this->answer(function () use ($request) {
            return AppPayments::apiMethods($this->uid($request), (array)$request->json()->all());
        });
    }

    public function start(Request $request)
    {
        $this->lang($request);
        return $this->answer(function () use ($request) {
            return AppPayments::apiStart($this->uid($request), (array)$request->json()->all());
        });
    }

    /** F103: "I'm interested" in a Commodities post. */
    public function commodityInterest(Request $request)
    {
        $this->lang($request);
        return $this->answer(function () use ($request) {
            return AppPayments::commodityInterest($this->uid($request), (array)$request->json()->all());
        });
    }

    public function show(Request $request, $id)
    {
        $this->lang($request);
        return $this->answer(function () use ($request, $id) {
            return AppPayments::show($this->uid($request), (string)$id);
        });
    }

    /* ---- F100: Real Estate visit fees (the payment itself is kind "re_visit_fee" of /start) ---- */

    /** A RuntimeException of RealEstateVisitShop: 404 for an unknown request, else 409 not_possible with its message. */
    protected function visitAction(Request $request, callable $fn)
    {
        $this->lang($request);
        try {
            $uid = $this->uid($request);
            return response()->json(['status' => 'okay'] + $fn($uid));
        } catch (AppPaymentError $e) {
            return $this->error($e->httpStatus, $e->errorCode, $e->extra);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === trans('lang.re_request_unknown')) {
                return $this->error(404, 'not_found');
            }
            return response()->json(['status' => 'error', 'code' => 'not_possible', 'message' => $e->getMessage()], 409);
        } catch (\Throwable $e) {
            Log::error('App payments API (visit)', ['error' => $e->getMessage()]);
            return $this->error(503, 'try_again');
        }
    }

    public function visitProof(Request $request, $id)
    {
        return $this->visitAction($request, function ($uid) use ($request, $id) {
            \App\Services\RealEstateVisitShop::sendProof($id, $uid, (string)$request->input('proofUrl', ''), (string)$request->input('note', ''));
            return ['propertyRequestId' => (string)$id, 'paymentStatus' => 'proof_sent'];
        });
    }

    public function visitCancel(Request $request, $id)
    {
        return $this->visitAction($request, function ($uid) use ($id) {
            return ['propertyRequestId' => (string)$id, 'terms' => \App\Services\RealEstateVisitShop::cancelVisit($id, $uid)];
        });
    }

    public function visitReport(Request $request, $id)
    {
        return $this->visitAction($request, function ($uid) use ($request, $id) {
            \App\Services\RealEstateVisitShop::reportNoShow($id, $uid, (string)$request->input('reason', ''));
            return ['propertyRequestId' => (string)$id, 'reported' => true];
        });
    }

    /* ---- the in-app browser ---- */

    public function open(Request $request, $id)
    {
        try {
            return redirect(AppPayments::open((string)$id, (string)$request->query('k', '')));
        } catch (\Throwable $e) {
            if (!$e instanceof \RuntimeException) {
                Log::warning('App payment not opened: ' . $e->getMessage(), ['checkout' => $id]);
            }
            return redirect()->route('app-pay.return', ['id' => $id, 'state' => 'not_open']);
        }
    }

    public function done(Request $request, $id)
    {
        $state = AppPayments::done((string)$id, $request->query());
        return redirect()->route('app-pay.return', ['id' => $id, 'state' => $state === 'refunded_full' ? 'refunded_sold_out' : $state]);
    }

    public function failed($id)
    {
        AppPayments::failed((string)$id, (string)session('mycoolpay_error', trans('lang.mycoolpay_not_paid')));
        return redirect()->route('app-pay.return', ['id' => $id, 'state' => 'failed']);
    }

    /** The page the app watches (returnUrlPrefix): only says to go back to the app. */
    public function back(Request $request, $id)
    {
        $state = (string)$request->query('state', '');
        $ok = in_array($state, ['completed'], true);
        return response()->view('payment.app_return', ['ok' => $ok, 'state' => $state]);
    }
}
