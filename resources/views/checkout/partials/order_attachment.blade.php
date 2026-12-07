{{-- F52 (client, 7 Dec 2026): the "Attached Document" of an e-commerce / multivendor order (a prescription for the pharmacy).
     The section decides: sections.orderAttachment off / optional / required (missing = optional). Script: js/spideli-order-attachment.js.
     window.spideliOrderAttachment = the field (or null when off); spideliAttachmentValue() = what to save on the order. --}}
<div class="add-note order-attachment-box mt-3" style="display:none"
     data-uploading="{{ trans('lang.order_attachment_uploading') }}" data-remove="{{ trans('lang.order_attachment_remove') }}"
     data-type-error="{{ trans('lang.order_attachment_type') }}" data-size-error="{{ trans('lang.order_attachment_size') }}"
     data-upload-error="{{ trans('lang.order_attachment_upload_error') }}" data-wait="{{ trans('lang.order_attachment_wait') }}"
     data-required="{{ trans('lang.order_attachment_required') }}">
    <h3>{{ trans('lang.order_attachment') }} <small class="att-optional text-muted">({{ trans('lang.order_attachment_optional') }})</small><span class="att-req text-danger" style="display:none"> *</span></h3>
    <input type="file" id="order_attachment_file" accept="image/jpeg,image/png,image/webp,application/pdf">
    <div class="small text-muted mt-1">{{ trans('lang.order_attachment_help') }}</div>
    <div class="att-status small mt-1"></div>
</div>
<script src="{{ asset('js/spideli-order-attachment.js') }}?v=1"></script>
<script type="text/javascript">
    window.spideliOrderAttachment = null;
    function spideliAttachmentValue() {
        return (window.spideliOrderAttachment && window.spideliOrderAttachment.value()) || null;
    }
    window.spideliOrderAttachmentReady = (async function () {
        var box = document.querySelector('.order-attachment-box');
        var sid = (typeof getCookie === 'function') ? getCookie('section_id') : '';
        if (!box || !sid || !window.SpideliAttachment) { return null; }
        try {
            var snap = await firebase.firestore().collection('sections').doc(sid).get();
            var m = SpideliAttachment.mode(snap.exists ? snap.data() : {});
            if (m === 'off') { return null; }
            box.style.display = '';
            if (m === 'required') { box.querySelector('.att-optional').style.display = 'none'; box.querySelector('.att-req').style.display = ''; }
            var uid = (typeof cuser_id !== 'undefined' && cuser_id) ? cuser_id : ((firebase.auth().currentUser || {}).uid || 'guest');
            window.spideliOrderAttachment = SpideliAttachment.picker(box, { uid: uid, mode: m });
            return window.spideliOrderAttachment;
        } catch (e) {
            return null;   // the section could not be read: checkout works as before
        }
    })();
</script>
