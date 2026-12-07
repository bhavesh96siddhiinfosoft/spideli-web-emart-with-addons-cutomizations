/* F52 (client, 7 Dec 2026): an "Attached Document" on e-commerce and multivendor orders (a prescription for the pharmacy).
 * vendor_orders.attachment = { url, name, type, size, uploadedAt } (or missing / null). One photo (JPG, PNG, WEBP) or PDF, at
 * most 5 MB, uploaded to Firebase Storage order_attachments/{uid}/{ms}_{rand}.{ext} as soon as it is chosen.
 * sections.orderAttachment = "off" | "optional" | "required"; missing = "optional" in multivendor / e-commerce sections.
 * Identical copy in the admin, website and store panels (public/js/spideli-order-attachment.js). No jQuery needed.
 *
 *   SpideliAttachment.mode(section)                        off / optional / required
 *   SpideliAttachment.html(att, openText)                  the document as safe HTML (a link; a small preview for a photo)
 *   var p = SpideliAttachment.picker(box, { uid, mode })   the checkout field: p.value(), p.busy(), p.problem()
 */
(function () {
    'use strict';
    var MAX = 5 * 1024 * 1024;
    var TYPES = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'application/pdf': 'pdf' };
    var MODES = ['off', 'optional', 'required'];

    function eligible(section) {
        section = section || {};
        var flag = String(section.serviceTypeFlag || ''), type = String(section.serviceType || '');
        return flag === 'delivery-service' || flag === 'ecommerce-service' || type === 'Multivendor Delivery Service' || type === 'Ecommerce Service';
    }

    function mode(section) {
        if (!eligible(section)) { return 'off'; }
        var m = section && section.orderAttachment;
        return MODES.indexOf(m) !== -1 ? m : 'optional';
    }

    function check(file) {
        if (!file) { return ''; }
        if (!TYPES[file.type]) { return 'type'; }
        if (file.size > MAX) { return 'size'; }
        return '';
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function size(n) {
        n = Number(n) || 0;
        return n >= 1048576 ? (Math.round(n / 104857.6) / 10) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
    }

    /* A stored attachment, or null when it is missing or not a usable https link. */
    function clean(att) {
        if (!att || typeof att !== 'object' || typeof att.url !== 'string' || !/^https:\/\//i.test(att.url)) { return null; }
        return att;
    }

    function html(att, openText) {
        att = clean(att);
        if (!att) { return ''; }
        var isImage = /^image\//.test(String(att.type || ''));
        var name = att.name || 'document';
        var out = '<span class="spideli-attachment">';
        if (isImage) {
            out += '<a href="' + esc(att.url) + '" target="_blank" rel="noopener"><img src="' + esc(att.url) + '" alt="" style="max-width:120px;max-height:120px;border:1px solid #ddd;border-radius:4px;display:block;margin-bottom:4px;"></a>';
        }
        out += '<a href="' + esc(att.url) + '" target="_blank" rel="noopener">' + (isImage ? '' : '📄 ') + esc(name) + '</a>';
        if (att.size) { out += ' <small class="text-muted">(' + esc(size(att.size)) + ')</small>'; }
        if (openText) { out += ' · <a href="' + esc(att.url) + '" target="_blank" rel="noopener">' + esc(openText) + '</a>'; }
        return out + '</span>';
    }

    /* The checkout field. box: an element holding input[type=file] and .att-status; texts in its data-* attributes. */
    function picker(box, opts) {
        opts = opts || {};
        var input = box.querySelector('input[type="file"]');
        var status = box.querySelector('.att-status');
        var t = function (k) { return box.getAttribute('data-' + k) || ''; };
        var state = { value: null, busy: false, error: '', m: opts.mode || 'optional' };

        function show() {
            if (!status) { return; }
            if (state.busy) {
                status.innerHTML = '<span class="text-muted">' + esc(t('uploading')) + '</span>';
            } else if (state.value) {
                status.innerHTML = html(state.value) + ' <a href="#" class="att-remove text-danger ml-2">' + esc(t('remove')) + '</a>';
                var rm = status.querySelector('.att-remove');
                if (rm) {
                    rm.addEventListener('click', function (e) {
                        e.preventDefault();
                        state.value = null; state.error = '';
                        if (input) { input.value = ''; }
                        show();
                    });
                }
            } else {
                status.innerHTML = state.error ? '<span class="text-danger">' + esc(state.error) + '</span>' : '';
            }
        }

        function upload(file) {
            var ext = TYPES[file.type];
            var path = 'order_attachments/' + (opts.uid || 'guest') + '/' + Date.now() + '_' + Math.random().toString(36).slice(2, 10) + '.' + ext;
            var storage = opts.storage || (window.firebase && firebase.storage());
            return storage.ref(path).put(file, { contentType: file.type }).then(function (snap) {
                return snap.ref.getDownloadURL();
            }).then(function (url) {
                return { url: url, name: String(file.name || ('document.' + ext)).slice(0, 120), type: file.type, size: file.size, uploadedAt: new Date().toISOString() };
            });
        }

        if (input) {
            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                state.error = '';
                if (!file) { return; }
                var p = check(file);
                if (p) {
                    input.value = '';
                    state.error = t(p === 'type' ? 'type-error' : 'size-error');
                    show();
                    return;
                }
                state.busy = true; state.value = null;
                show();
                upload(file).then(function (att) {
                    state.busy = false; state.value = att;
                    show();
                }).catch(function () {
                    state.busy = false; state.error = t('upload-error');
                    input.value = '';
                    show();
                });
            });
        }
        show();
        return {
            value: function () { return state.value; },
            busy: function () { return state.busy; },
            /* '' when the order may go on, else the message to show */
            problem: function () {
                if (state.busy) { return t('wait'); }
                if (state.m === 'required' && !state.value) { return t('required'); }
                return '';
            }
        };
    }

    window.SpideliAttachment = { MAX: MAX, TYPES: TYPES, eligible: eligible, mode: mode, check: check, clean: clean, html: html, picker: picker, size: size };
})();
