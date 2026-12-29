/*
 * F96 (page speed, phase 2): the list pages ask Firestore for their whole collection again on every page change,
 * sort and search key. This keeps the answer to a list query in memory for 30 seconds, and shares one request when
 * the same query is asked several times at once (the table and its counters).
 *
 * - Only queries and collections (Query.get / CollectionReference.get) are kept; a single document (doc().get) is
 *   always read fresh, so live screens such as the driver maps keep updating.
 * - Any save clears the memory at once: Firestore set / update / delete / add, batches, transactions, and any
 *   non-GET request to the panel itself (jQuery ajax, XHR or fetch).
 * - get({source: 'server'}) or get({source: 'cache'}) is never kept ({source: 'default'}, used by GeoFirestore, is).
 *   Leaving the page empties the memory.
 * Works with Firebase 9 compat (admin, Store panel) and Firebase 7 (provider panel). Identical copy in each panel.
 */
(function () {
    'use strict';
    var fb = window.firebase;
    if (!fb || !fb.firestore || !fb.firestore.Query || !fb.firestore.Query.prototype) return;
    var F = fb.firestore, QP = F.Query.prototype;
    if (QP.__spideliQueryCache) return;          // installed already (a page that loads the SDK again replaces it)

    var TTL = 30000, MAX = 40, kept = [];

    function now() { return Date.now(); }
    function clear() { kept = []; }

    var realGet = QP.get;
    QP.get = function (options) {
        // get({source: 'server' | 'cache'}) asks for something special: never kept. GeoFirestore passes
        // {source: 'default'}, the normal read, which is kept like get().
        if (options && options.source && options.source !== 'default') return realGet.apply(this, arguments);
        var t = now(), self = this, i, e;
        for (i = kept.length - 1; i >= 0; i--) {
            e = kept[i];
            if (t - e.at >= TTL) { kept.splice(i, 1); continue; }
            var same = false;
            try { same = e.query.isEqual(self); } catch (err) { same = false; }
            if (same) return e.answer;
        }
        e = { query: self, at: t };
        e.answer = realGet.apply(self, arguments).then(null, function (err) {
            var k = kept.indexOf(e);
            if (k !== -1) kept.splice(k, 1);      // a failed read is asked again next time
            throw err;
        });
        kept.push(e);
        if (kept.length > MAX) kept.shift();
        return e.answer;
    };
    QP.__spideliQueryCache = true;

    // Every write clears the memory, before it starts and once it is done.
    function clearing(proto, name) {
        if (!proto || typeof proto[name] !== 'function') return;
        var real = proto[name];
        proto[name] = function () {
            clear();
            var out = real.apply(this, arguments);
            if (out && typeof out.then === 'function') {
                out.then(clear, clear);
            }
            return out;
        };
    }
    clearing(F.DocumentReference && F.DocumentReference.prototype, 'set');
    clearing(F.DocumentReference && F.DocumentReference.prototype, 'update');
    clearing(F.DocumentReference && F.DocumentReference.prototype, 'delete');
    clearing(F.CollectionReference && F.CollectionReference.prototype, 'add');
    clearing(F.WriteBatch && F.WriteBatch.prototype, 'commit');
    clearing(F.Firestore && F.Firestore.prototype, 'runTransaction');

    // A save through the panel's own server (a non-GET request to this site: jQuery ajax, XHR or fetch) clears it
    // too. Firebase's own traffic goes to Google's servers and is not counted.
    function ownSave(method, url) {
        if (String(method || 'GET').toUpperCase() === 'GET') return false;
        try { return new URL(String(url), window.location.href).origin === window.location.origin; } catch (err) { return true; }
    }
    if (window.XMLHttpRequest && XMLHttpRequest.prototype) {
        var X = XMLHttpRequest.prototype, realOpen = X.open, realSend = X.send;
        X.open = function (method, url) {
            this.__spideliSave = ownSave(method, url);
            return realOpen.apply(this, arguments);
        };
        X.send = function () {
            if (this.__spideliSave) {
                clear();
                this.addEventListener('loadend', clear);
            }
            return realSend.apply(this, arguments);
        };
    }
    if (typeof window.fetch === 'function') {
        var realFetch = window.fetch;
        window.fetch = function (input, init) {
            var method = (init && init.method) || (input && input.method) || 'GET';
            var url = (input && input.url) || input;
            var save = ownSave(method, url);
            if (save) clear();
            var out = realFetch.apply(this, arguments);
            if (save && out && typeof out.then === 'function') out.then(clear, clear);
            return out;
        };
    }

    window.spideliQueryCache = { clear: clear, size: function () { return kept.length; } };
})();
