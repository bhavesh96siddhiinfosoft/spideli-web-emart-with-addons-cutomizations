{{-- #115: a paid cart with several stores becomes one order per store (vendor_orders), linked as one purchase.
     Used by checkout (wallet / cash on delivery) and success (after a gateway). The split itself (each store's
     subtotal, delivery, coupon share, offer, tip share, packaging; the platform fee on the first store) is worked out
     on the server by App\Services\MultiStoreCart::summary() and handed over as JSON: #ms_split on the cart, or
     spideliMsSplitData on the success page. With one store, spideliWriteOrder() writes the order exactly as before. --}}
<script type="text/javascript">
    window.spideliMsOrders = [];

    /* F52: the attached document posted with the order before a gateway (jQuery sends it as text): rebuilt, or null. */
    function spideliAttachmentFromPost(a) {
        if (!a || typeof a !== 'object' || typeof a.url !== 'string' || !/^https:\/\//i.test(a.url)) { return null; }
        return { url: a.url, name: String(a.name || ''), type: String(a.type || ''), size: parseInt(a.size, 10) || 0, uploadedAt: String(a.uploadedAt || '') };
    }

    /* The split of the cart, or null for a one-store cart. */
    function spideliMsSplit() {
        var d = null;
        if (typeof spideliMsSplitData !== 'undefined' && spideliMsSplitData) {
            d = spideliMsSplitData;
        } else {
            var el = document.getElementById('ms_split');
            if (el && el.value) {
                try { d = JSON.parse(el.value); } catch (e) { d = null; }
            }
        }
        return (d && d.count > 1 && Array.isArray(d.order) && d.stores) ? d : null;
    }

    /* One id shared by the orders of the purchase: msg_{ms}_{10 hex}. */
    function spideliMsGroupId() {
        var hex = '';
        var a = new Uint8Array(5);
        (window.crypto || window.msCrypto).getRandomValues(a);
        a.forEach(function (b) { hex += ('0' + b.toString(16)).slice(-2); });
        return 'msg_' + Date.now() + '_' + hex;
    }

    /* The admin commission of a store, as getAdminCommission() works it out for the cart's first store. */
    async function spideliMsCommissionFor(vendor, sectionId) {
        try {
            var snap = await firebase.firestore().collection('sections').doc(String(sectionId || '')).get();
            if (!snap.exists) {
                return {commission: 0, type: 'fixed'};
            }
            var res = await sectionCommissionEffective((await spideliSectionForCustomer(snap.data())).adminCommision);   // F113
            if (!res.enable) {
                return {commission: 0, type: 'fixed'};
            }
            if (vendor && vendor.adminCommission && vendor.adminCommission !== '') {
                return {commission: vendor.adminCommission.commission, type: vendor.adminCommission.type};
            }
            return {commission: res.commission, type: res.type};
        } catch (e) {
            console.error('[multi-store] commission', e);
            return null;
        }
    }

    /* Writes the order: one document for a one-store cart (as before), or one per store in ONE batch (all or none).
     * If the store orders cannot be written, the customer is told and the page stops there (nothing was written). */
    async function spideliWriteOrder(orderId, order) {
        var split = spideliMsSplit();
        window.spideliMsOrders = [];
        if (!split) {
            return firebase.firestore().collection('vendor_orders').doc(orderId).set(order);
        }
        try {
            return await spideliWriteStoreOrders(orderId, order, split);
        } catch (e) {
            console.error(e);
            if (window.jQuery) {
                jQuery('#overlay').hide();
            }
            if (window.Swal) {
                Swal.fire({text: @json(trans('lang.ms_order_failed')), icon: 'error'});
            }
            return new Promise(function () {});   // the page's next steps (mails, redirect) do not run
        }
    }

    async function spideliWriteStoreOrders(orderId, order, split) {
        var db = firebase.firestore();
        var groupId = spideliMsGroupId();
        var size = split.order.length;
        var batch = db.batch();
        var written = [];
        var lines = 0;
        for (var i = 0; i < size; i++) {
            var vid = String(split.order[i]);
            var row = split.stores[vid];
            var vs = await db.collection('vendors').doc(vid).get();
            if (!row || !vs.exists) {
                throw new Error('[multi-store] store not found: ' + vid);
            }
            var vendor = vs.data();
            var o = Object.assign({}, order);
            o.id = i === 0 ? orderId : db.collection('vendor_orders').doc().id;
            o.vendor = vendor;
            o.vendorID = vendor.id || vid;
            o.products = (order.products || []).filter(function (p) { return String(p.vendorID) === vid; });
            lines += o.products.length;
            o.deliveryCharge = String(row.deliveryCharge);
            o.discount = parseFloat(row.couponDiscount) || 0;
            if (!(o.discount > 0)) {
                o.couponCode = '';
                o.couponId = '';
            }
            o.specialDiscount = {special_discount: parseFloat(row.specialDiscount) || 0, specialType: row.specialType || '', special_discount_label: parseFloat(row.specialValue) || 0};
            o.tip_amount = String(row.tip);
            o.platformFee = i === 0 ? order.platformFee : 0;   // charged once for the purchase
            o.packagingChargeEnable = !!row.packagingChargeEnable;
            delete o.trafficPricing;
            if (row.trafficPricing && parseFloat(row.deliveryCharge) > 0) {
                o.trafficPricing = row.trafficPricing;
            }
            var c = await spideliMsCommissionFor(vendor, order.section_id);
            if (c) {
                o.adminCommission = c.commission;
                o.adminCommissionType = c.type;
            }
            if (typeof productServiceCommissionRule === 'function') {   // point 87, per store
                var psc = await productServiceCommissionRule(vendor, order.section_id);
                o.productServiceCommissionType = psc.productServiceCommissionType;
                o.productServiceCommissionValue = psc.productServiceCommissionValue;
            }
            o.multiStoreGroupId = groupId;
            o.multiStoreGroupSize = size;
            batch.set(db.collection('vendor_orders').doc(o.id), o);
            written.push(o);
        }
        if (lines !== (order.products || []).length) {   // every line belongs to one of the stores, or nothing is written
            throw new Error('[multi-store] a product does not belong to any store of the cart');
        }
        await batch.commit();
        window.spideliMsOrders = written;
    }

    /* After the purchase: the mails and the store notification of every store order but the first (the page already
     * does those for the first). */
    async function spideliMsAfterOrders(customerId, scheduleTime, authorName, subject, message) {
        var orders = window.spideliMsOrders || [];
        for (var i = 1; i < orders.length; i++) {
            var o = orders[i];
            try {
                if (customerId) {
                    await sendMailData(o.id, customerId);
                }
                if (o.vendor && o.vendor.author) {
                    await sendMailData(o.id, o.vendor.author);
                    var owner = await firebase.firestore().collection('users').doc(String(o.vendor.author)).get();
                    var token = owner.exists ? (owner.data().fcmToken || '') : '';
                    var fcm = typeof spideliVendorPushToken === 'function' ? spideliVendorPushToken(token, scheduleTime) : token;
                    if (fcm) {
                        await $.ajax({type: 'POST', url: @json(route('order-complete')),
                            data: {_token: @json(csrf_token()), fcm: fcm, authorName: authorName || '', subject: subject || '', message: message || ''}});
                    }
                }
            } catch (e) {
                console.error('[multi-store] after order ' + o.id, e);
            }
        }
    }

    /* Opening hours of every store of the cart but the first (finalCheckout checks that one): the names of the closed ones. */
    async function spideliMsClosedStores() {
        var split = spideliMsSplit();
        if (!split) {
            return [];
        }
        var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        var now = new Date();
        var day = days[now.getDay()];
        var hm = ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2);
        var closed = [];
        for (var i = 1; i < split.order.length; i++) {
            var vid = String(split.order[i]);
            var vs = await firebase.firestore().collection('vendors').doc(vid).get();
            var v = vs.exists ? vs.data() : {};
            var open = false;
            (v.workingHours || []).forEach(function (wh) {
                if (wh.day === day) {
                    (wh.timeslot || []).forEach(function (slot) {
                        if (hm >= slot.from && hm <= slot.to) {
                            open = true;
                        }
                    });
                }
            });
            if (!open) {
                closed.push((split.stores[vid] && split.stores[vid].name) || v.title || vid);
            }
        }
        return closed;
    }
</script>
