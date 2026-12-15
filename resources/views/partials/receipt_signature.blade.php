{{--
    F65 (client, 15 Dec 2026): Spideli's signature on every receipt. The same file in the admin, website, store and
    provider panels. The admin sets it in Settings > Receipt signature (settings/receipt_signature: enabled, name,
    title, image as a PNG / JPEG data URL). A receipt page puts <div class="spideli-receipt-signature"></div> where the
    block goes and includes this file; nothing shows while the setting is off or empty.
--}}
<script type="text/javascript">
    /* The block's HTML for a setting, or '' when it is off or empty. The image must be a PNG / JPEG data URL (the
     * admin stores nothing else), the texts are escaped. */
    function spideliReceiptSignatureHtml(s) {
        if (!s || s.enabled !== true) { return ''; }
        var esc = function (v) { return String(v || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); };
        var img = /^data:image\/(png|jpeg);base64,[A-Za-z0-9+\/=]+$/.test(String(s.image || '')) ? s.image : '';
        var name = String(s.name || '').trim(), title = String(s.title || '').trim();
        if (!img && !name) { return ''; }
        /* Inline styles: the print buttons copy only the receipt's HTML into the page they print. */
        return '<div class="srs-block" style="margin-top:24px;text-align:right;page-break-inside:avoid">' +
            (img ? '<img class="srs-img" alt="" src="' + img + '" style="max-height:80px;max-width:220px;display:inline-block">' : '') +
            (name ? '<div class="srs-name" style="font-weight:600;margin-top:4px">' + esc(name) + '</div>' : '') +
            (title ? '<div class="srs-title" style="font-size:12px;color:#555">' + esc(title) + '</div>' : '') +
            '</div>';
    }

    /* Reads the setting once per page (a promise; null when it cannot be read). */
    var spideliReceiptSignaturePromise = null;
    function spideliReceiptSignatureLoad() {
        if (!spideliReceiptSignaturePromise) {
            spideliReceiptSignaturePromise = (typeof firebase === 'undefined' || !firebase.firestore)
                ? Promise.resolve(null)
                : firebase.firestore().collection('settings').doc('receipt_signature').get()
                    .then(function (d) { return d.exists ? d.data() : null; })
                    .catch(function () { return null; });
        }
        return spideliReceiptSignaturePromise;
    }

    /* Fills every .spideli-receipt-signature on the page. */
    function spideliReceiptSignatureFill() {
        return spideliReceiptSignatureLoad().then(function (s) {
            var html = spideliReceiptSignatureHtml(s);
            var els = document.querySelectorAll('.spideli-receipt-signature');
            for (var i = 0; i < els.length; i++) { els[i].innerHTML = html; }
            return s;
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', spideliReceiptSignatureFill); } else { spideliReceiptSignatureFill(); }
</script>
