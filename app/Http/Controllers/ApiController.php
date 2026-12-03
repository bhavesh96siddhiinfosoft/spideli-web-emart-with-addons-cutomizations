<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Exception;
use App\Models\VendorUsers;
use App\Models\User;
use App\Services\AccountDeletion;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    public function deleteUserFromDb(Request $request) {

        /* Point 84: a call with the Firebase ID token gets the whole delete - the
         * sign-in (so the email can sign up again), the profile (hard delete, as
         * the admin) and the rows below; since F30 only after the checks. */
        if ($request->bearerToken()) {
            return $this->deleteSignedInUser($request);
        }

        $validator = Validator::make($request->all(), [
            'uuid' => 'required|exists:vendor_users,uuid',  
        ]);
    
        if ($validator->fails()) {
            return response()->json([
                'status' => 'okay',
                'message' => $validator->errors()->first(), 
            ], 400);
        }
    
        /* F30: without a sign-in, only what is left of an account already deleted is removed (the panels delete the profile
         * first). It used to remove anybody's login from their id alone. */
        if (!$this->accountIsGone((string)$request->input('uuid'))) {
            return response()->json(['status' => 'error', 'message' => 'This account still exists: sign in to delete it.'], 403);
        }

        DB::beginTransaction();
    
        try {
            $vendorUser = VendorUsers::where('uuid', $request->uuid)->first();
            if ($vendorUser) {
                $user_id = $vendorUser->user_id;  
                $user = User::find($user_id);
                if ($user) {
                    $user->delete();  
                } else {
                    return response()->json([
                        'status' => 'okay',
                        'message' => 'User not found with the provided user_id.',
                    ], 404);
                }
                $vendorUser->delete();
            } else {
                return response()->json([
                    'status' => 'okay',
                    'message' => 'No associated vendor user found with the provided UUID.',
                ], 404);
            }

            DB::commit();
    
            return response()->json([
                'status' => 'okay',
                'message' => 'User and associated records deleted successfully.',
            ], 200);
    
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete user. ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * F30: the signed-in user deletes their own account, or an owner (store,
     * company, provider) one of theirs. The token says who asks. "uuid" = the
     * account (default: their own); "check" = only say whether it may be
     * deleted; "lang" = en, fr or ar for the messages.
     * Answers: 200 okay; 401 sign_in / reauth_required; 403 not allowed;
     * 409 blocked, with the reasons; 503 / 500 nothing was deleted, try again.
     */
    private function deleteSignedInUser(Request $request)
    {
        $lang = strtolower(substr((string)($request->input('lang') ?: $request->header('Accept-Language')), 0, 2));
        if (in_array($lang, ['en', 'fr', 'ar'], true)) {
            app()->setLocale($lang);
        }
        $no = function ($status, $code, array $more = []) {
            return response()->json(['status' => 'error', 'code' => $code, 'message' => trans('lang.del_' . $code)] + $more, $status);
        };
        try {
            $claims = (new \App\Services\FirebaseAccounts())->verifiedClaims($request->bearerToken());
        } catch (Exception $e) {
            return $no(503, 'try_again');
        }
        if (!$claims) {
            return $no(401, 'sign_in');
        }
        $caller = (string)$claims['sub'];
        $uid = $request->filled('uuid') ? (string)$request->input('uuid') : $caller;
        if (!preg_match(AccountDeletion::UID, $uid)) {
            return $no(403, 'not_allowed');
        }
        try {
            $profile = AccountDeletion::profile($uid);
            if ($why = AccountDeletion::refusal($caller, $uid, $profile)) {
                return $no(403, $why);
            }
            if ($blockers = AccountDeletion::blockers($uid, $profile)) {
                return $no(409, 'blocked', ['blockers' => $blockers]);
            }
        } catch (\Throwable $e) {
            report($e);
            return $no(503, 'try_again');
        }
        // identity: somebody deleting themself has just signed in
        $fresh = $caller !== $uid || (int)($claims['auth_time'] ?? 0) >= time() - AccountDeletion::RECENT_SECONDS;
        if ($request->boolean('check')) {
            return response()->json(['status' => 'okay', 'allowed' => true, 'reauth' => !$fresh], 200);
        }
        if (!$fresh) {
            return $no(401, 'reauth_required');
        }
        try {
            AccountDeletion::delete($uid, $profile);
        } catch (\Throwable $e) {
            report($e);
            return $no(500, 'try_again');
        }
        \Log::info('Account deleted', ['uid' => $uid, 'by' => $caller === $uid ? 'self' : $caller, 'role' => $profile['data']['role'] ?? ($profile['collection'] ?? '-')]);

        /* The website's own rows, when this user ever signed in here. */
        DB::transaction(function () use ($uid) {
            $vendorUser = VendorUsers::where('uuid', $uid)->first();
            if ($vendorUser) {
                User::where('id', $vendorUser->user_id)->delete();
                $vendorUser->delete();
            }
        });

        return response()->json(['status' => 'okay', 'message' => trans('lang.del_done')], 200);
    }

    /** F30: true only when Firestore says there is no such user and no such worker (404). Any doubt = false. */
    private function accountIsGone($uid)
    {
        if (!preg_match('/^[A-Za-z0-9_\-:.]{6,128}$/', $uid)) {
            return false;
        }
        $base = 'https://firestore.googleapis.com/v1/projects/' . env('FIREBASE_PROJECT_ID') . '/databases/' . env('FIREBASE_PROJECT_DB', '(default)') . '/documents/';
        try {
            foreach (['users/', 'providers_workers/'] as $collection) {
                $r = \Illuminate\Support\Facades\Http::timeout(10)->get($base . $collection . rawurlencode($uid));
                if ($r->status() !== 404 || $r->json('error.status') !== 'NOT_FOUND') {
                    return false;
                }
            }
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }
}
