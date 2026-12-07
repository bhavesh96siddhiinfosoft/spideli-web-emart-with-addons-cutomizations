/* F51 (client, 7 Dec 2026): each app has its own Terms and Conditions and Privacy Policy, written in the admin
 * (settings/termsAndConditions.terms_and_condition[_driver|_store|_provider], settings/privacyPolicy.privacy_policy[...]).
 * An empty text of an app = the Customers text (the field without a suffix).
 * Identical copy in the website, store and provider panels (public/js/spideli-legal.js). No jQuery needed.
 *
 *   spideliLegal.pick(data, 'terms_and_condition', 'store')   the HTML to show
 *   spideliLegal.check()                                       false (and shows the message) while the sign-up box is not ticked
 *   <a data-legal="terms|privacy">                             inside .spideli-accept-terms: opens the text in a window
 */
(function () {
    'use strict';
    var DOCS = { terms: ['termsAndConditions', 'terms_and_condition'], privacy: ['privacyPolicy', 'privacy_policy'] };
    var SUFFIX = { customer: '', driver: '_driver', store: '_store', provider: '_provider' };

    function isEmpty(html) {
        var s = String(html || '');
        if (/<img\b/i.test(s)) { return false; }
        return s.replace(/<[^>]*>/g, '').replace(/&nbsp;| /g, ' ').trim() === '';
    }

    function pick(data, base, forApp) {
        data = data || {};
        var own = data[base + (SUFFIX[forApp] || '')];
        if (typeof own === 'string' && !isEmpty(own)) { return own; }
        return typeof data[base] === 'string' ? data[base] : '';
    }

    function overlay(title, html, closeText) {
        var old = document.getElementById('spideli-legal-overlay');
        if (old) { old.remove(); }
        var wrap = document.createElement('div');
        wrap.id = 'spideli-legal-overlay';
        wrap.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px;';
        var box = document.createElement('div');
        box.style.cssText = 'background:#fff;color:#222;max-width:860px;width:100%;max-height:90vh;display:flex;flex-direction:column;border-radius:8px;box-shadow:0 8px 30px rgba(0,0,0,.3);text-align:left;';
        var head = document.createElement('div');
        head.style.cssText = 'display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid #eee;';
        var h = document.createElement('strong');
        h.textContent = title;
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn btn-sm btn-secondary spideli-legal-close';
        close.textContent = closeText || '×';
        head.appendChild(h);
        head.appendChild(close);
        var body = document.createElement('div');
        body.className = 'spideli-legal-body';
        body.style.cssText = 'overflow:auto;padding:16px;';
        body.innerHTML = html;   // written by the admin in the panel's editor, as the website's own pages show it
        box.appendChild(head);
        box.appendChild(body);
        wrap.appendChild(box);
        var done = function () { wrap.remove(); };
        close.addEventListener('click', done);
        wrap.addEventListener('click', function (e) { if (e.target === wrap) { done(); } });
        document.body.appendChild(wrap);
    }

    function open(kind, forApp, title, closeText) {
        var d = DOCS[kind];
        if (!d || !window.firebase) { return; }
        firebase.firestore().collection('settings').doc(d[0]).get().then(function (snap) {
            overlay(title, pick(snap.exists ? snap.data() : {}, d[1], forApp), closeText);
        }).catch(function () {
            overlay(title, '', closeText);
        });
    }

    function check() {
        var box = document.querySelector('.spideli-accept-terms');
        if (!box) { return true; }
        var cb = box.querySelector('input[type="checkbox"]');
        var err = box.querySelector('.accept-terms-error');
        if (cb && cb.checked) {
            if (err) { err.style.display = 'none'; }
            return true;
        }
        if (err) { err.style.display = 'block'; }
        if (box.scrollIntoView) { box.scrollIntoView({ block: 'center' }); }
        return false;
    }

    function start() {
        var box = document.querySelector('.spideli-accept-terms');
        if (!box) { return; }
        var forApp = box.getAttribute('data-for') || 'customer';
        box.querySelectorAll('[data-legal]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                open(a.getAttribute('data-legal'), forApp, a.textContent, box.getAttribute('data-close'));
            });
        });
        var cb = box.querySelector('input[type="checkbox"]');
        if (cb) {
            cb.addEventListener('change', function () {
                var err = box.querySelector('.accept-terms-error');
                if (err && cb.checked) { err.style.display = 'none'; }
            });
        }
    }

    window.spideliLegal = { pick: pick, isEmpty: isEmpty, open: open, check: check, SUFFIX: SUFFIX };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
