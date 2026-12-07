/**
 * F33: a black badge with a cross beside the name of an account that was deleted.
 * - every link to an account's page (users, drivers, owners, vendors, providers, workers, stores) that shows a name;
 * - any element marked with spideliMarkAccount(selector, id, collection).
 * Deleted = the profile no longer exists, or isDeleted / ownerDeleted; a store also when its owner no longer exists.
 * Read from the server only: what could not be read is never shown as deleted. Demo accounts are left alone.
 * A store's badge when the store does not say whether it is verified: <span data-spideli-owner="uid"> is replaced by the
 * badge of its owner (spideliStoreBadge).
 * Config: window.SPIDELI_ACCOUNTS = { pages: [[url with ":id", collection], ...], deleted: text, badge: html (optional) }.
 */
(function () {
    var config = window.SPIDELI_ACCOUNTS || { pages: [], deleted: 'Deleted account' };
    var pages = config.pages.map(function (p) {
        var path = new URL(p[0], window.location.href).pathname.split(/:id|%3Aid/i)[0];
        return { path: path, collection: p[1] };
    });
    var BADGES = '.spideli-verified-badge, .spideli-unverified-badge, .spideli-deleted-badge, .verified-icon, .unverified-icon';
    var SKIP = '.nav, .nav-tabs, .menu-tab, .left-sidebar, .sidebar-nav, .topbar, .breadcrumb, .action-btn, .dropdown-menu, .dt-buttons, .dataTables_paginate';
    var known = {};      // "collection/id" -> true (deleted) | false
    var verified = {};   // uid -> true | false
    var failed = {};     // "collection/id" -> number of failed reads
    var timer = null;
    var busy = false;
    var again = false;

    window.spideliDeletedBadge = function () {
        var safe = String(config.deleted).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        if (config.badge) { return config.badge.replace(/\{title\}/g, safe); }
        return ' <i class="mdi mdi-close-circle spideli-deleted-badge" role="img" aria-label="' + safe + '" title="' + safe + '"></i>';
    };

    /** The badge of a store: green, grey, black (its owner deleted the account), or looked up from its owner. */
    window.spideliStoreBadge = function (store) {
        if (!store) { return ''; }
        if (store.ownerDeleted === true) { return window.spideliDeletedBadge(); }
        if (typeof store.isDocumentVerify === 'boolean') { return spideliVerifiedBadge(store.isDocumentVerify); }
        return valid(String(store.author || '')) ? '<span data-spideli-owner="' + store.author + '"></span>' : '';
    };

    /** F46 (client, 7 Dec 2026): the store's company logo (vendors.logo), a small square before its name. '' when it has none. */
    window.spideliStoreLogo = function (store, size) {
        var url = store && typeof store.logo === 'string' ? store.logo : '';
        if (!/^https:\/\//i.test(url)) { return ''; }
        var px = size || 24;
        return '<img class="spideli-store-logo" alt="" src="' + url.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;') +
            '" onerror="this.remove()" style="width:' + px + 'px;height:' + px + 'px;object-fit:contain;border-radius:4px;' +
            'background:#fff;border:1px solid #eee;vertical-align:middle;margin-right:6px;">';
    };

    /** Marks a name that is not a link (an order's page). Call it after the name was written. inside = the badge goes in the element. */
    window.spideliMarkAccount = function (selector, id, collection, inside) {
        document.querySelectorAll(selector).forEach(function (el) {
            el.querySelectorAll(':scope > .spideli-deleted-badge').forEach(function (b) { b.remove(); });
            if (el.nextElementSibling && el.nextElementSibling.matches('.spideli-deleted-badge')) { el.nextElementSibling.remove(); }
            el.setAttribute('data-spideli-account', (collection || 'users') + '/' + (id || ''));
            if (inside) { el.setAttribute('data-spideli-inside', '1'); }
        });
        schedule();
    };

    function valid(id) {
        return /^[A-Za-z0-9_-]{4,128}$/.test(id) && !/^(null|undefined|demo.*)$/i.test(id);
    }

    function keyOf(el) {
        var mark = el.getAttribute('data-spideli-account');
        if (mark) {
            return valid(mark.split('/')[1] || '') ? mark : '';
        }
        var href = el.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) {
            return '';
        }
        var path;
        try { path = new URL(href, window.location.href).pathname; } catch (e) { return ''; }
        for (var i = 0; i < pages.length; i++) {
            if (pages[i].path.length > 1 && path.indexOf(pages[i].path) === 0) {
                var id = path.slice(pages[i].path.length).replace(/\/$/, '');
                return valid(id) ? pages[i].collection + '/' + id : '';
            }
        }
        return '';
    }

    function candidates() {
        var out = [];
        document.querySelectorAll('.page-wrapper a[href], [data-spideli-account]').forEach(function (el) {
            var marked = el.hasAttribute('data-spideli-account');
            var next = el.nextElementSibling;
            if (next && next.matches(BADGES)) { return; }
            if (marked && el.querySelector(':scope > .spideli-deleted-badge')) { return; }
            if (!marked) {
                if (el.closest(SKIP) || el.querySelector('i, img, svg, button')) { return; }
                if (!el.textContent.trim() && el.children.length) { return; }
            }
            var key = keyOf(el);
            if (key) { out.push([el, key]); }
        });
        return out;
    }

    function paint(list) {
        list.forEach(function (x) {
            if (known[x[1]] !== true) { return; }
            if (!x[0].textContent.trim()) { x[0].textContent = config.deleted; }
            x[0].insertAdjacentHTML(x[0].hasAttribute('data-spideli-inside') ? 'beforeend' : 'afterend', window.spideliDeletedBadge());
        });
    }

    /** The stores' badges waiting for their owner. */
    function paintOwners() {
        var wait = [];
        document.querySelectorAll('[data-spideli-owner]').forEach(function (el) {
            var uid = el.getAttribute('data-spideli-owner');
            if (known['users/' + uid] === undefined) { wait.push(uid); return; }
            el.outerHTML = known['users/' + uid] ? window.spideliDeletedBadge() : spideliVerifiedBadge(verified[uid] === true);
        });
        return wait;
    }

    /** id -> data (null = no such document); throws when it cannot be read. */
    async function read(collection, ids) {
        var db = firebase.firestore();
        var out = {};
        ids.forEach(function (id) { out[id] = null; });
        for (var i = 0; i < ids.length; i += 10) {
            var snap = await db.collection(collection).where(firebase.firestore.FieldPath.documentId(), 'in', ids.slice(i, i + 10)).get({ source: 'server' });
            snap.docs.forEach(function (d) { out[d.id] = d.data() || {}; });
        }
        return out;
    }

    async function check(collection, ids) {
        var keys = ids.map(function (id) { return collection + '/' + id; });
        try {
            var docs = await read(collection, ids);
            var state = {};
            ids.forEach(function (id) { state[id] = !docs[id] || docs[id].isDeleted === true || docs[id].ownerDeleted === true; });
            if (collection === 'vendors') {   // a store whose owner is gone
                var owners = {};
                ids.forEach(function (id) { if (!state[id] && typeof docs[id].author === 'string' && valid(docs[id].author)) { owners[docs[id].author] = true; } });
                var people = await read('users', Object.keys(owners));
                ids.forEach(function (id) {
                    var author = docs[id] && docs[id].author;
                    if (!state[id] && owners[author]) { state[id] = !people[author] || people[author].isDeleted === true; }
                });
            }
            ids.forEach(function (id) {
                known[collection + '/' + id] = state[id];
                if (collection === 'users') { verified[id] = !!docs[id] && docs[id].isDocumentVerify === true; }
            });
        } catch (e) {
            keys.forEach(function (k) { failed[k] = (failed[k] || 0) + 1; });
            console.warn('Accounts could not be checked', e && (e.code || e.message));
        }
    }

    async function scan() {
        if (busy) { again = true; return; }
        if (!window.firebase || !firebase.apps || !firebase.apps.length) { return; }
        busy = true;
        try {
            var list = candidates();
            paint(list);
            var todo = {};
            list.forEach(function (x) {
                if (known[x[1]] === undefined && (failed[x[1]] || 0) < 3) {
                    var p = x[1].split('/');
                    (todo[p[0]] = todo[p[0]] || {})[p[1]] = true;
                }
            });
            paintOwners().forEach(function (uid) { if ((failed['users/' + uid] || 0) < 3) { (todo.users = todo.users || {})[uid] = true; } });
            var collections = Object.keys(todo);
            if (collections.length) {
                await Promise.all(collections.map(function (c) { return check(c, Object.keys(todo[c])); }));
                paint(candidates());
                paintOwners();
            }
        } catch (e) {
            console.warn('Accounts could not be checked', e);
        }
        busy = false;
        if (again) { again = false; schedule(); }
    }

    function schedule() {
        if (timer) { return; }   // at most once every 400 ms, even on a page that never stops changing
        timer = setTimeout(function () { timer = null; scan(); }, 400);
    }
    window.spideliScanAccounts = scan;

    /* At once, not on DOMContentLoaded: a slow outside script can hold that back for many seconds. */
    function start() {
        new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
        schedule();
    }
    if (document.body) { start(); } else { document.addEventListener('DOMContentLoaded', start); }
})();
