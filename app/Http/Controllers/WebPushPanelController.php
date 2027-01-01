<?php

namespace App\Http\Controllers;

use App\Services\FirebaseIdToken;
use App\Services\WebPushPanel;
use Illuminate\Http\Request;

/**
 * F83: POST /api/web-push/panel, called by the Store and Provider panels (same domain) with the signed-in user's Firebase
 * ID token (Authorization: Bearer …) and {action: subscribe|unsubscribe|test, panel: store|provider, token}.
 * Answers {ok, code}; the panels show their own text for each code:
 *   saved | removed | sent | no_browser | sign_in | off | not_designated | wrong_panel | bad_request | failed
 */
class WebPushPanelController extends Controller
{
    public function handle(Request $request)
    {
        $action = (string)$request->input('action', '');
        $panel = (string)$request->input('panel', '');
        if (!in_array($action, ['subscribe', 'unsubscribe', 'test'], true) || !in_array($panel, WebPushPanel::PANELS, true)) {
            return $this->say(false, 'bad_request', 422);
        }
        if (!preg_match('/^Bearer\s+(\S+)$/', (string)$request->header('Authorization', ''), $m)) {
            return $this->say(false, 'sign_in', 401);
        }
        try {
            $uid = FirebaseIdToken::verify($m[1]);
        } catch (\Throwable $e) {
            return $this->say(false, 'sign_in', 401);
        }
        $token = (string)$request->input('token', '');
        try {
            if ($action === 'unsubscribe') {   // always allowed: removing one's own browser
                if (WebPushPanel::validToken($token)) {
                    WebPushPanel::forget($token, $panel);
                }
                return $this->say(true, 'removed');
            }
            if (!WebPushPanel::enabled()) {
                return $this->say(false, 'off', 409);
            }
            $who = WebPushPanel::allowed($uid, $panel);
            if (!$who['ok']) {
                return $this->say(false, $who['reason'], 403);
            }
            if ($action === 'test') {
                $base = rtrim((string)$request->input('panelUrl', ''), '/');
                $url = preg_match('#^https://spideli\.com/(store_panel|provider_panel)$#', $base) ? $base . '/dashboard' : '';
                $sent = WebPushPanel::test($panel, $uid, mb_substr((string)$request->input('title', 'Spideli'), 0, 120), mb_substr((string)$request->input('body', ''), 0, 240), $url);   // the user's own browsers only
                return $this->say($sent > 0, $sent > 0 ? 'sent' : 'no_browser');
            }
            if (!WebPushPanel::validToken($token)) {
                return $this->say(false, 'bad_request', 422);
            }
            WebPushPanel::save($token, $panel, $uid, array_filter(['vendorId' => $who['vendorId'],
                'browser' => mb_substr((string)$request->userAgent(), 0, 160)], 'strlen'));
            return $this->say(true, 'saved');
        } catch (\Throwable $e) {
            report($e);
            return $this->say(false, 'failed', 500);
        }
    }

    protected function say($ok, $code, $status = 200)
    {
        return response()->json(['ok' => $ok, 'code' => $code], $status);
    }
}
