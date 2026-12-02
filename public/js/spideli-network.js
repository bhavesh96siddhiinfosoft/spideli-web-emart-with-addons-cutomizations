/**
 * F27: a lost connection during a transaction. The same file in the four panels; each page's layout gives its settings
 * in window.SPIDELI_NET (views/layouts/network.blade.php):
 *   tx      pattern of the addresses that make a transaction (payment, order)
 *   check   pattern of the addresses that only ask a status (nothing to pay twice)
 *   watch   true: also watch the page's spinner after a click (saves made directly in Firestore never fail offline)
 *   payout  selector of the admin's payout buttons
 *   texts   the messages
 * A request whose answer never came is never called "failed": it may have gone through.
 *
 * It works on XMLHttpRequest itself, because pages load jQuery more than once.
 */
(function () {
    if (window.SpideliNet) { return; }
    var C = window.SPIDELI_NET || {}, T = C.texts || {};
    var TX = C.tx ? new RegExp(C.tx, 'i') : null, CHECK = C.check ? new RegExp(C.check, 'i') : null;
    var TIMEOUT = C.timeout || 60000, SPINNER_LIMIT = C.spinnerLimit || 60000, OFFLINE_LIMIT = C.offlineLimit || 6000;
    var SPINNERS = '#overlay, #data-table_processing, .data-table_processing, #data-table_processing_order';
    var leaving = false, dialog = null, banner = null, lastPayout = '';

    function offline() { return navigator.onLine === false; }
    function ready(f) { if (document.body) { f(); } else { document.addEventListener('DOMContentLoaded', f); } }
    function visible(el) { return el.offsetWidth > 0 && el.offsetHeight > 0 && getComputedStyle(el).visibility !== 'hidden'; }
    function spinners() { return Array.prototype.filter.call(document.querySelectorAll(SPINNERS), visible); }
    function hideSpinners() { spinners().forEach(function (el) { el.style.display = 'none'; }); }

    /* ---------------------------------------------------------------- what the user sees */

    function message(title, text) {
        ready(function () {
            hideSpinners();
            if (!dialog) {
                dialog = document.createElement('div');
                dialog.id = 'spideli_net_dialog';
                dialog.setAttribute('role', 'alertdialog');
                dialog.setAttribute('aria-modal', 'true');
                dialog.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;z-index:2147483647;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:16px';
                var box = document.createElement('div');
                box.style.cssText = 'background:#fff;color:#222;border-radius:12px;max-width:420px;width:100%;padding:24px;box-shadow:0 10px 40px rgba(0,0,0,.25);font-size:15px;line-height:1.5;text-align:center';
                ['h4', 'p', 'button'].forEach(function (tag) { box.appendChild(document.createElement(tag)); });
                box.children[0].style.cssText = 'font-size:18px;font-weight:700;margin:0 0 10px;color:#222';
                box.children[1].style.cssText = 'margin:0 0 18px;color:#444';
                box.children[2].type = 'button';
                box.children[2].style.cssText = 'border:0;border-radius:8px;background:#222;color:#fff;padding:10px 28px;font-size:15px;cursor:pointer';
                box.children[2].onclick = function () { dialog.style.display = 'none'; };
                dialog.appendChild(box);
                document.body.appendChild(dialog);
            }
            var b = dialog.firstChild;
            b.children[0].textContent = title || '';
            b.children[1].textContent = text || '';
            b.children[2].textContent = T.ok || 'OK';
            dialog.style.display = 'flex';
            b.children[2].focus();
        });
    }
    function nothingSent() { message(T.offlineTitle, T.nothingSent); }
    function unknown() { message(T.unknownTitle, T.unknown); }
    function retry() { message(T.offlineTitle, T.retry); }

    function showBanner(on) {
        ready(function () {
            if (!banner) {
                banner = document.createElement('div');
                banner.id = 'spideli_net_banner';
                banner.setAttribute('role', 'status');
                banner.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:2147483646;padding:10px 16px;text-align:center;font-size:14px;color:#fff;display:none';
                document.body.appendChild(banner);
            }
            if (on) {
                banner.textContent = T.offline || '';
                banner.style.background = '#b3261e';
                banner.style.display = 'block';
            } else if (banner.style.display === 'block') {
                banner.textContent = T.back || '';
                banner.style.background = '#1b7f3b';
                setTimeout(function () { if (!offline()) { banner.style.display = 'none'; } }, 4000);
            }
        });
    }
    window.addEventListener('offline', function () { showBanner(true); });
    window.addEventListener('online', function () { showBanner(false); });
    if (offline()) { showBanner(true); }
    window.addEventListener('beforeunload', function () { leaving = true; setTimeout(function () { leaving = false; }, 5000); });
    window.addEventListener('pagehide', function () { leaving = true; });
    window.addEventListener('pageshow', function () { leaving = false; });

    /* ---------------------------------------------------------------- transaction requests */

    function path(url) {
        var a = document.createElement('a');
        a.href = url;
        return a.host && a.host !== location.host ? '' : a.pathname;
    }
    function kind(method, url) {
        if (String(method || 'GET').toUpperCase() === 'GET') { return ''; }
        var p = path(url);
        return p === '' ? '' : (CHECK && CHECK.test(p) ? 'check' : (TX && TX.test(p) ? 'tx' : ''));
    }
    var XHR = window.XMLHttpRequest.prototype, open = XHR.open, send = XHR.send;
    XHR.open = function (method, url, async) {
        this._spideliKind = kind(method, url);
        this._spideliAsync = async !== false;
        return open.apply(this, arguments);
    };
    XHR.send = function () {
        var xhr = this, k = xhr._spideliKind, payout = '';
        if (!k) { return send.apply(xhr, arguments); }
        if (offline()) {   // nothing leaves the browser: say so, and let the page's own error handling run
            if (k === 'tx') { forgetPayout(); nothingSent(); } else { retry(); }
            setTimeout(function () { xhr.dispatchEvent(new Event('error')); xhr.dispatchEvent(new Event('loadend')); }, 0);
            return;
        }
        if (xhr._spideliAsync && !xhr.timeout) { xhr.timeout = TIMEOUT; }
        if (k === 'tx') { payout = rememberPayout(); }
        var lost = function () {
            if (leaving) { return; }
            if (k === 'tx') { unknown(); } else { retry(); }
        };
        xhr.addEventListener('error', lost);
        xhr.addEventListener('timeout', function (e) {
            lost();
            if (!xhr.ontimeout && xhr.onerror) { xhr.onerror(e); }   // jQuery before 3.3 does not know timeouts: let the page's error handling run
        });
        xhr.addEventListener('load', function () {
            if (xhr.status >= 500 || xhr.status === 429 || xhr.status === 419 || xhr.status === 408) { lost(); return; }
            if (payout) { answerPayout(payout, xhr.responseText); }
        });
        return send.apply(xhr, arguments);
    };

    /* a form that makes a transaction (wallet top-up, event tickets): not sent while offline */
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (offline() && f && f.tagName === 'FORM' && kind(f.getAttribute('method'), f.action) === 'tx') {
            e.preventDefault();
            e.stopImmediatePropagation();
            nothingSent();
        }
    }, true);

    /* ---------------------------------------------------------------- the page's spinner */

    if (C.watch) {
        var clicked = !!C.armed, since = 0, offlineSince = 0, told = false;
        document.addEventListener('click', function (e) { if (!dialog || !dialog.contains(e.target)) { clicked = true; told = false; } }, true);
        setInterval(function () {
            var now = Date.now(), busy = spinners().length > 0;
            since = busy ? (since || now) : 0;
            offlineSince = busy && offline() ? (offlineSince || now) : 0;
            if (!busy) { told = false; return; }
            if (told || !clicked || leaving) { return; }
            if ((offlineSince && now - offlineSince >= OFFLINE_LIMIT) || now - since >= SPINNER_LIMIT) {
                told = true;
                unknown();
                since = offlineSince = 0;
            }
        }, 500);
    }

    /* ---------------------------------------------------------------- payouts (admin) */

    function key(id) { return 'spideliPayout:' + id; }
    function store(id, v) { try { if (v) { localStorage.setItem(key(id), v); } else { localStorage.removeItem(key(id)); } } catch (e) { } }
    function stored(id) { try { return localStorage.getItem(key(id)); } catch (e) { return null; } }
    var busyPayout = {};
    function rememberPayout() { if (lastPayout) { store(lastPayout, String(Date.now())); } return lastPayout; }
    function forgetPayout() { if (lastPayout) { delete busyPayout[lastPayout]; } }
    function answerPayout(id, text) {
        var ok = true;
        try { ok = JSON.parse(text).success !== false; } catch (e) { }
        delete busyPayout[id];
        if (!ok) { store(id, ''); }   // refused for certain: it may be sent again
    }
    if (C.payout) {
        window.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest(C.payout) : null;
            if (!a) { return; }
            var stop = function () { e.preventDefault(); e.stopImmediatePropagation(); };
            if (offline()) { stop(); nothingSent(); return; }
            if (busyPayout[a.id]) { stop(); return; }
            if (stored(a.id) && !window.confirm(T.payoutAgain || '')) { stop(); return; }
            lastPayout = a.id;
            busyPayout[a.id] = true;
            setTimeout(function () { delete busyPayout[a.id]; }, TIMEOUT + 15000);
        }, true);
    }

    window.SpideliNet = { offline: offline, nothingSent: nothingSent, unknown: unknown, retry: retry, hideSpinners: hideSpinners };
})();
