@include('layouts.app')
@include('layouts.header')
<div class="siddhi-home-page">
    <div class="bg-primary px-3 d-none mobile-filter pb-3">
        <div class="row align-items-center">
            <div class="input-group rounded shadow-sm overflow-hidden col-md-9 col-sm-9">
                <div class="input-group-prepend">
                    <button class="border-0 btn btn-outline-secondary text-dark bg-white btn-block"><i
                                class="feather-search"></i></button>
                </div>
                <input type="text" class="shadow-none border-0 form-control" placeholder="Search for vendors or dishes">
            </div>
            <div class="text-white col-md-3 col-sm-3">
                <div class="title d-flex align-items-center">
                    <a class="text-white font-weight-bold ml-auto" data-toggle="modal" data-target="#exampleModal"
                       href="#">{{trans('lang.filter')}}</a>
                </div>
            </div>
        </div>
    </div>
    <div class="parcel_order mt-5 mb-5">
        <div class="container">
            <div class="row">
                <div class="col-md-12 top-nav mb-3">
                    <ul class="nav nav-tabsa custom-tabsa border-0 bg-white rounded overflow-hidden shadow-sm p-2 c-t-order"
                        id="myTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <a class="nav-link border-0 text-dark py-3 active" id="completed-tab" data-toggle="tab"
                               href="#completed" role="tab" aria-controls="completed" aria-selected="true">
                                <i class="feather-check mr-2 text-success mb-0"></i> {{trans('lang.completed')}}</a>
                        </li>
                        <li class="nav-item border-top" role="presentation">
                            <a class="nav-link border-0 text-dark py-3" id="progress-tab" data-toggle="tab"
                               href="#progress" role="tab" aria-controls="progress" aria-selected="false">
                                <i class="feather-clock mr-2 text-warning mb-0"></i> {{trans('lang.on_progress')}}</a>
                        </li>
                        <li class="nav-item border-top" role="presentation">
                            <a class="nav-link border-0 text-dark py-3" id="canceled-tab" data-toggle="tab"
                               href="#canceled" role="tab" aria-controls="canceled" aria-selected="false">
                                <i class="feather-x-circle mr-2 text-danger mb-0"></i> {{trans('lang.canceled')}}</a>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="tab-content col-md-12" id="myTabContent">
                <div class="tab-pane fade show active" id="completed" role="tabpanel" aria-labelledby="completed-tab">
                    <div class="order-body">
                        <div id="completed_orders"></div>
                    </div>
                </div>
                <div class="tab-pane fade" id="progress" role="tabpanel" aria-labelledby="progress-tab">
                    <div class="order-body">
                        <div id="pending_orders"></div>
                    </div>
                </div>
                <div class="tab-pane fade" id="canceled" role="tabpanel" aria-labelledby="canceled-tab">
                    <div class="order-body">
                        <div id="rejected_orders"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
</div>
</div>
</div>
</div>
<!-- Add Review -->
<span style="display: none;">
<button type="button" class="btn btn-primary" id="" data-toggle="modal"
        data-target="#">{{trans('lang.large_modal')}}</button>
</span>
<div class="modal fade" id="review-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered notification-main" role="document">
        <div class="modal-content">
            <div class="modal-header" style="display:block">
                <h5 class="modal-title text-center" id="exampleModalLongTitle">{{trans('lang.review_order')}}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <div class="modal-body-inner">
                    <div class="review-box">
                        <div class="form-group row" id="default_review">
                            <div class="col-sm-12">
                                <div class="rating-wrap d-flex align-items-center mt-4 mb-3" id="#">
                                    <label><h4>Rate</h4></label>
                                    <fieldset class="rating rate_this">
                                        <input type="radio" name="rating" id="star5" value="5"/><label for="star5"
                                                                                                       class="full"></label>
                                        <input type="radio" name="rating" id="star4.5" value="4.5"/><label
                                                for="star4.5" class="half"></label>
                                        <input type="radio" name="rating" id="star4" value="4"/><label for="star4"
                                                                                                       class="full"></label>
                                        <input type="radio" name="rating" id="star3.5" value="3.5"/><label
                                                for="star3.5" class="half"></label>
                                        <input type="radio" name="rating" id="star3" value="3"/><label for="star3"
                                                                                                       class="full"></label>
                                        <input type="radio" name="rating" id="star2.5" value="2.5"/><label
                                                for="star2.5" class="half"></label>
                                        <input type="radio" name="rating" id="star2" value="2"/><label for="star2"
                                                                                                       class="full"></label>
                                        <input type="radio" name="rating" id="star1.5" value="1.5"/><label
                                                for="star1.5" class="half"></label>
                                        <input type="radio" name="rating" id="star1" value="1"/><label for="star1"
                                                                                                       class="full"></label>
                                        <input type="radio" name="rating" id="star0.5" value="0.5"/><label
                                                for="star0.5" class="half"></label>
                                        <input type="hidden" value="0" id="rating-value"/>
                                    </fieldset>
                                </div>
                            </div>
                        </div>
                        <div class="form-group row text-center">
                            <div class="col-sm-12">
                                <textarea class="form-control review_comment" id="review_comment" name="review_comment"
                                          placeholder="{{trans('lang.type_comment')}}" value=""></textarea>
                            </div>
                        </div>
                        <div class="review-sub-btn">
                            <button type="button" class="btn btn-primary add_review_btn text-center"
                                    data-parent="modal-body">{{trans('lang.add_review')}}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- End Add review -->
@include('layouts.footer')
@include('partials.order_receipt')
@include('layouts.nav')

<style>
    .parcel-img {
        border-radius: 10px;
        object-fit: cover;
    }
    .parcel-image-wrapper img {
        margin-right: 10px;
        margin-bottom: 10px;
    }
</style>

<script type="text/javascript">
    var append_categories = '';
    /* Every parcel order on this screen, by id, so the download button can
     * name the one it belongs to.
     *
     * Document 1 asks for a QR code for tracking and a barcode that IS the
     * order number, both on the receipt. The QR carries the order's own
     * page, so scanning it reaches the tracking rather than a bare number.
     */
    var parcelReceipts = {};

    /* ---- Point 41 ---------------------------------------------------------
     * The charges an order carries OUTSIDE subTotal: the door / pickup-point
     * charges (options) and the inter-city / international fixed charge -
     * written by the app and now by this site in priceBreakdown. Orders from
     * before either existed have none, so their totals do not change.
     *
     * Without this, an inter-city order showed the customer 5,000 less than
     * they paid, here and on the receipt. */
    function p41OrderExtras(val) {
        var b = (val && val.priceBreakdown) || {};
        var n = function (v) { var x = parseFloat(v); return isNaN(x) ? 0 : x; };
        var options = n(b.options), fixedTax = n(b.fixedTax), extraKg = n(b.extraKgCharge), commission = n(b.commission);
        return {
            options: options,
            fixedTax: fixedTax,
            commission: commission,
            extraKgCharge: extraKg,
            scope: (val && val.scope) || '',
            total: options + fixedTax + extraKg + commission
        };
    }

    function p41FixedLabel(extras) {
        return (extras.scope === 'intercountry' || extras.scope === 'international')
            ? "{{ trans('lang.parcel_fixed_intercountry') }}"
            : "{{ trans('lang.parcel_fixed_intercity') }}";
    }

    function p41OrderExtrasHtml(extras) {
        var row = function (label, amount) {
            return "<div class='payment-total d-flex'><label>" + label + "</label>" +
                "<span class='price ml-auto'>+" + formatCurrency(amount, currencyData) + "</span></div>";
        };
        var html = '';
        if (extras.options > 0) { html += row("{{ trans('lang.parcel_options_charge') }}", extras.options); }
        if (extras.fixedTax > 0) { html += row(p41FixedLabel(extras), extras.fixedTax); }
        if (extras.extraKgCharge > 0) { html += row("{{ trans('lang.parcel_extra_kg_charge') }}", extras.extraKgCharge); }
        if (extras.commission > 0) { html += row("{{ trans('lang.parcel_commission_line') }}", extras.commission); }
        return html;
    }

    function recordParcelReceipt(val, figures) {
        var lines = [];
        var add = function (label, amount) {
            if (amount) {
                lines.push({ label: label, value: formatCurrency(amount, currencyData) });
            }
        };

        add("{{ trans('lang.order_subtotal') }}", figures.subtotal);
        add("{{ trans('lang.discount') }}", figures.discount);
        add("{{ trans('lang.weight_charge') }}", figures.weightCharge);
        add("{{ trans('lang.platform_charge') }}", figures.platformFee);
        if (figures.smsCharge) {
            add("{{ trans('lang.receiver_sms_notification') }}", figures.smsCharge);
        }
        if (figures.p41) {
            add("{{ trans('lang.parcel_options_charge') }}", figures.p41.options);
            add(p41FixedLabel(figures.p41), figures.p41.fixedTax);
            add("{{ trans('lang.parcel_commission_line') }}", figures.p41.commission);
            add("{{ trans('lang.parcel_extra_kg_charge') }}", figures.p41.extraKgCharge);
        }
        add("{{ trans('lang.tax') }}", figures.tax);

        parcelReceipts[val.id] = {
            title: "{{ trans('lang.receipt_title') }}",
            orderNumber: val.id,
            date: val.createdAt ? val.createdAt.toDate().toDateString() : '',
            status: val.status || '',
            storeName: (val.sender && val.sender.name) ? val.sender.name : '',
            storeAddress: (val.sender && val.sender.address) ? val.sender.address : '',
            billingName: (val.receiver && val.receiver.name) ? val.receiver.name : '',
            billingAddress: (val.receiver && val.receiver.address) ? val.receiver.address : '',
            items: [],
            lines: lines,
            total: formatCurrency(figures.total, currencyData),
            paymentMethod: val.payment_method || '',
            /* The barcode IS the order number, per Document 1. */
            barcodeValue: val.id,
            /* The QR points at the PUBLIC tracking page, not at this one.
             * The person scanning is the receiver: no account, no address,
             * and no way into a page that demands either. */
            qrValue: "{{ route('parcel_tracking', ':id') }}".replace(':id', val.id)
        };
    }

    /* ---- The parcel's tracking QR, on screen -------------------------------
     * Until 12 Oct the QR existed only inside the downloaded PDF receipt. Now
     * each parcel also has a "Track / QR" button: the same QR, the link it
     * carries, and a way to open or copy it - to show the receiver, print, or
     * send. The QR is the SAME value as the receipt's (qrValue), so a code
     * scanned from either opens the same public tracking page. */
    /* The receiver code (PARCEL-MANAGEMENT-FLOW.md 4.3): the receiver gives it
     * to the driver, who must type it to deliver. The sender passes it on. */
    function parcelReceiverCodeHtml(val) {
        if (!val || !val.pickupCode) {
            return '';
        }
        return '<div class="col-md-12 mt-2 small"><span class="font-weight-bold">{{ trans('lang.parcel_receiver_code') }}:</span> ' +
            '<span class="badge badge-light border px-2" style="font-size:1rem;letter-spacing:2px;">' + $('<span>').text(val.pickupCode).html() + '</span>' +
            '<div class="text-muted">{{ trans('lang.parcel_receiver_code_help') }}</div></div>';
    }

    /* ---- The customer cancels a parcel (PARCEL-MANAGEMENT-FLOW 2.3, 6.2) ---
     * Allowed until a driver accepts. Writes what the app writes on a customer
     * cancel; a paid parcel is refunded to the wallet IN THE SAME transaction
     * (the app refunds after it - a crash between the two loses the refund). */
    var PARCEL_CUSTOMER_CANCELLABLE = ['Quote Requested', 'Order Placed', 'Driver Pending', 'Driver Rejected'];
    var parcelOrdersById = {};
    var parcelCancelId = '';

    function parcelCancelButton(val) {
        if (!val || PARCEL_CUSTOMER_CANCELLABLE.indexOf(val.status) === -1) {
            return '';
        }
        parcelOrdersById[val.id] = val;
        return '<button type="button" class="btn btn-outline-danger btn-sm ml-2 parcel-cancel-btn" data-cancel-id="' + val.id + '">' +
            '<i class="fa fa-ban mr-1"></i>{{ trans('lang.parcel_customer_cancel') }}</button>';
    }

    function parcelPaidUpFront(o) {
        return o.status !== 'Quote Requested' && o.payment_method !== 'cod' && o.paymentCollectByReceiver !== true;
    }

    $(document).on('click', '.parcel-cancel-btn', function () {
        parcelCancelId = $(this).data('cancel-id');
        if (!$('#parcelCancelModal').length) {
            var reasons = [
                "{{ trans('lang.parcel_cancel_reason_plans') }}",
                "{{ trans('lang.parcel_cancel_reason_slow') }}",
                "{{ trans('lang.parcel_cancel_reason_details') }}",
                "{{ trans('lang.parcel_cancel_reason_mistake') }}"
            ];
            var options = reasons.map(function (r) { return '<option>' + r + '</option>'; }).join('') +
                '<option value="other">{{ trans('lang.parcel_cancel_reason_other') }}</option>';
            $('body').append(
                '<div class="modal fade" id="parcelCancelModal" tabindex="-1" role="dialog" aria-hidden="true">' +
                '<div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">' +
                '<div class="modal-header"><h5 class="modal-title">{{ trans('lang.parcel_customer_cancel_title') }}</h5>' +
                '<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>' +
                '<div class="modal-body">' +
                '<div class="alert alert-danger py-2 small" id="parcelCancelError" style="display:none;"></div>' +
                '<label class="font-weight-bold small" for="parcelCancelReason">{{ trans('lang.parcel_cancel_reason_label') }}</label>' +
                '<select class="form-control mb-2" id="parcelCancelReason">' + options + '</select>' +
                '<input type="text" class="form-control mb-2" id="parcelCancelOther" maxlength="200" style="display:none;">' +
                '<p class="small text-muted mb-0" id="parcelCancelRefundNote"></p>' +
                '</div><div class="modal-footer">' +
                '<button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('lang.parcel_cancel_keep') }}</button>' +
                '<button type="button" class="btn btn-danger" id="parcelCancelConfirm">{{ trans('lang.parcel_customer_cancel') }}</button>' +
                '</div></div></div></div>');
        }
        var o = parcelOrdersById[parcelCancelId] || {};
        $('#parcelCancelError').hide();
        $('#parcelCancelReason').val($('#parcelCancelReason option:first').val());
        $('#parcelCancelOther').hide().val('');
        $('#parcelCancelRefundNote').text(parcelPaidUpFront(o) ? "{{ trans('lang.parcel_cancel_refund_note') }}" : '');
        $('#parcelCancelConfirm').prop('disabled', false);
        $('#parcelCancelModal').modal('show');
    });

    $(document).on('change', '#parcelCancelReason', function () {
        $('#parcelCancelOther').toggle($(this).val() === 'other');
    });

    /* What to refund: this order's wallet debits, else the total charged
       online. Nothing when a refund row already exists. */
    async function parcelRefundFor(o) {
        if (!parcelPaidUpFront(o)) {
            return 0;
        }
        var debited = 0, refunded = 0;
        try {
            var rows = await database.collection('wallet').where('order_id', '==', o.id).where('user_id', '==', user_uuid).get();
            rows.docs.forEach(function (d) {
                var w = d.data(), amt = parseFloat(w.amount) || 0;
                if (w.isTopUp === true) { refunded += amt; } else { debited += amt; }
            });
        } catch (err) {
            console.error('wallet rows could not be read', err);
        }
        if (refunded > 0) {
            return 0;
        }
        if (debited > 0) {
            return debited;
        }
        var total = o.priceBreakdown && parseFloat(o.priceBreakdown.total);
        return total > 0 ? total : 0;
    }

    $(document).on('click', '#parcelCancelConfirm', async function () {
        var reason = $('#parcelCancelReason').val() === 'other' ? $.trim($('#parcelCancelOther').val()) : $('#parcelCancelReason').val();
        if (!reason) {
            $('#parcelCancelError').text("{{ trans('lang.parcel_cancel_reason_required') }}").show();
            return;
        }
        var $b = $(this).prop('disabled', true);
        var docRef = database.collection('parcel_orders').doc(parcelCancelId);
        try {
            var before = await docRef.get();
            var refund = before.exists ? await parcelRefundFor(Object.assign({ id: parcelCancelId }, before.data())) : 0;
            await database.runTransaction(async function (tx) {
                var snap = await tx.get(docRef);
                var o = snap.exists ? snap.data() : null;
                if (!o || o.authorID !== user_uuid || PARCEL_CUSTOMER_CANCELLABLE.indexOf(o.status) === -1) {
                    throw new Error("{{ trans('lang.parcel_cancel_too_late') }}");
                }
                var name = (o.author && ((o.author.firstName || '') + ' ' + (o.author.lastName || '')).trim()) || '';
                var update = {
                    status: 'Order Cancelled', parcelStatus: 'Cancelled',
                    cancelReason: reason, cancelReasonCode: reason, cancelledBy: 'customer', cancelledByName: name,
                    cancelledAt: firebase.firestore.FieldValue.serverTimestamp(), cancelAction: 'cancelled',
                    driverId: null, driverID: null,
                    trackingEvents: firebase.firestore.FieldValue.arrayUnion({
                        status: 'Cancelled', at: firebase.firestore.Timestamp.now(), by: user_uuid, role: 'customer', note: reason
                    })
                };
                if (refund > 0 && parcelPaidUpFront(o)) {
                    var walletId = database.collection('wallet').doc().id;
                    tx.set(database.collection('wallet').doc(walletId), {
                        id: walletId, user_id: user_uuid, order_id: parcelCancelId, amount: refund, isTopUp: true,
                        payment_method: 'wallet', payment_status: 'success', transactionUser: 'customer',
                        note: 'Refund for cancelled parcel order', date: firebase.firestore.FieldValue.serverTimestamp()
                    });
                    tx.update(database.collection('users').doc(user_uuid), {
                        wallet_amount: firebase.firestore.FieldValue.increment(refund)
                    });
                }
                tx.update(docRef, update);
            });
            $('#parcelCancelModal').modal('hide');
            window.location.reload();
        } catch (err) {
            $('#parcelCancelError').text(err && err.message ? err.message : String(err)).show();
            $b.prop('disabled', false);
        }
    });

    function parcelTrackUrl(id) {
        return "{{ route('parcel_tracking', ':id') }}".replace(':id', id);
    }

    function parcelTrackButton(id) {
        return '<button type="button" class="btn btn-outline-secondary btn-sm ml-2 parcel-track-btn" data-track-id="' + id + '">' +
            '<i class="fa fa-qrcode mr-1"></i>{{ trans('lang.parcel_track_button') }}</button>';
    }

    $(document).on('click', '.parcel-track-btn', function () {
        var id = $(this).data('track-id');
        var url = parcelTrackUrl(id);
        if (!$('#parcelTrackModal').length) {
            $('body').append(
                '<div class="modal fade" id="parcelTrackModal" tabindex="-1" role="dialog" aria-hidden="true">' +
                '<div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">' +
                '<div class="modal-header"><h5 class="modal-title">{{ trans('lang.parcel_track_modal_title') }}</h5>' +
                '<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>' +
                '<div class="modal-body text-center">' +
                '<div id="parcelTrackQr" class="d-inline-block p-2 bg-white"></div>' +
                '<div class="small text-muted mt-2" id="parcelTrackOrder"></div>' +
                '<p class="small text-muted mt-3 mb-2">{{ trans('lang.parcel_track_modal_help') }}</p>' +
                '<input type="text" class="form-control form-control-sm text-center" id="parcelTrackLink" readonly>' +
                '</div>' +
                '<div class="modal-footer justify-content-center">' +
                '<button type="button" class="btn btn-outline-secondary btn-sm" id="parcelTrackCopy"><i class="fa fa-copy mr-1"></i>{{ trans('lang.parcel_track_copy') }}</button>' +
                '<a class="btn btn-primary btn-sm" id="parcelTrackOpen" target="_blank" rel="noopener"><i class="fa fa-external-link mr-1"></i>{{ trans('lang.parcel_track_open') }}</a>' +
                '</div></div></div></div>');
        }
        var qr = (typeof receiptQrDataUrl === 'function') ? receiptQrDataUrl(url) : null;
        $('#parcelTrackQr').html(qr ? '<img src="' + qr + '" width="180" height="180" alt="QR">' : '');
        $('#parcelTrackOrder').text('#' + id);
        $('#parcelTrackLink').val(url);
        $('#parcelTrackOpen').attr('href', url);
        $('#parcelTrackCopy').html('<i class="fa fa-copy mr-1"></i>{{ trans('lang.parcel_track_copy') }}');
        $('#parcelTrackModal').modal('show');
    });

    $(document).on('click', '#parcelTrackCopy', function () {
        var input = document.getElementById('parcelTrackLink');
        var done = function () {
            $('#parcelTrackCopy').html('<i class="fa fa-check mr-1"></i>{{ trans('lang.parcel_track_copied') }}');
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(input.value).then(done);
        } else {
            input.select();
            try { document.execCommand('copy'); done(); } catch (e) { }
        }
    });

    /* Handed to the receipt partial when its button names an order. */
    window.resolveOrderReceipt = function (id) {
        return parcelReceipts[id] || null;
    };
    var parcel_orders = database.collection('parcel_orders');
    var completedorsersref = database.collection('parcel_orders').where("authorID", "==", user_uuid).orderBy('createdAt', 'desc');
    var parcelcatref = database.collection('parcel_categories');
    var deliveryCharge = 0;
    
    var currencyData = '';
    var currentCurrency = '';
    var currencyAtRight = false;
    var decimal_degits = 0;
    var refCurrency = regionCurrencyRef();
    refCurrency.get().then(async function (snapshots) {
        currencyData = snapshots.docs[0].data();
        currentCurrency = currencyData.symbol;
        currencyAtRight = currencyData.symbolAtRight;
        if (currencyData.decimal_degits) {
            decimal_degits = currencyData.decimal_degits;
        }
    });
    
    var place_holder_image = '';
    var ref_placeholder_image = database.collection('settings').doc("placeHolderImage");
    ref_placeholder_image.get().then(async function (snapshots) {
        var placeHolderImage = snapshots.data();
        place_holder_image = placeHolderImage.image;
    });
    
    $(document).ready(function () {
        getOrders();
        getActiveTab();
    });
    
    async function getOrders() {
        completedorsersref.get().then(async function (completedorderSnapshots) {
            completed_orders = document.getElementById('completed_orders');
            pending_orders = document.getElementById('pending_orders');
            rejected_orders = document.getElementById('rejected_orders');
            completed_orders.innerHTML = '';
            pending_orders.innerHTML = '';
            rejected_orders.innerHTML = '';
            completedOrderHtml = buildHTMLCompletedOrders(completedorderSnapshots);
            pendingOrderHtml = buildHTMLPendingOrders(completedorderSnapshots);
            rejectedOrdersHtml = buildHTMLRejectedOrders(completedorderSnapshots);
            completed_orders.innerHTML = completedOrderHtml ? completedOrderHtml : '<p class="text-center font-weight-bold h5 mt-5">{{trans('lang.no_results')}}';
            pending_orders.innerHTML = pendingOrderHtml ? pendingOrderHtml : '<p class="text-center font-weight-bold h5 mt-5">{{trans('lang.no_results')}}';
            rejected_orders.innerHTML = rejectedOrdersHtml ? rejectedOrdersHtml : '<p class="text-center font-weight-bold h5 mt-5">{{trans('lang.no_results')}}';
            jQuery("#overlay").hide();
        })
    }
     function getActiveTab() {
        const urlParams = new URLSearchParams(window.location.search);
        const activeTab = urlParams.get('activeTab');
        const newUrl = window.location.href.replace(/[?&]activeTab=[^&]+/, '').replace(/&$/, '').replace(/\?$/, '');
        history.replaceState(null, null, newUrl);
        if (activeTab) {
            const defaultActiveTab = document.querySelector('.tab-pane.fade.show.active');
            const defaultActiveTabClass = document.querySelector('.nav-link.border-0.text-dark.py-3.active');
            if (defaultActiveTab) {
                defaultActiveTab.classList.remove('show', 'active');
                defaultActiveTabClass.classList.remove('show', 'active');
            }
            const tabElement = document.querySelector(`#${activeTab}-tab`);
            if (tabElement) {
                tabElement.classList.add('active');
                const tabContentElement = document.querySelector(`#${activeTab}`);
                if (tabContentElement) {
                    tabContentElement.classList.add('show', 'active');
                }
            }
        }
    }
    function buildHTMLCompletedOrders(completedorderSnapshots) {
        var html = '';
        var alldata = [];
        var number = [];
        completedorderSnapshots.docs.forEach((listval) => {
            var datas = listval.data();
            datas.id = listval.id;
            alldata.push(datas);
        });
        alldata.forEach((listval) => {
            var val = listval;
            if (val.status == "Order Completed") {
                var order_id = val.id;
                var view_details = "{{ route('completed_order',':id')}}";
                view_details = view_details.replace(':id', 'id=' + order_id);
                var orderDetails = "{{ route('orderDetails',':id')}}";
                orderDetails = orderDetails.replace(':id', 'id=' + order_id);
                var view_contact = "{{ route('contact_us')}}";
                var view_checkout = "{{ route('checkout')}}";
                var view_vendor_details = "{{ route('vendor',':id')}}";
                view_vendor_details = view_vendor_details.replace(':id', val.vendorID);
                var orderRestaurantImage = '';

                html = html + '<div class="parcel_order-listing-row mb-4"><div class="parcel_order-listing"><div class="parcel_payment_left"><div class="card"><div class="row mb-0">';
                html = html + '<div class="col-md-7 order-top-left"><div class="parcel_payment-detail" style><div class="sender-det"><h3><strong>' + val.sender.name + '</strong></h3> <p>' + val.sender.phone + '</p><p>' + val.sender.address + '</p></div>';
                html = html + '<div class="receiver-det"><h3><strong>' + val.receiver.name + '</strong> </h3><p>' + val.receiver.phone + '</p><p>' + val.receiver.address + '</p></div></div></div>';
                html = html + '<div class="col-md-5 order-top-right"><div class="order-summery">';
                html = html + '<div class="payment-total d-flex"><label>{{ trans("lang.order_order_status_id") }}</label><span class="price ml-auto"><span class="badge badge-success p-2">'+val.status+'</span></span></div>';
                html = html + '<div class="payment-total d-flex"><label>{{ trans("lang.order_id") }}</label><span class="price ml-auto">'+order_id+'</span></div>';
                
                let order_subtotal = parseFloat(val.subTotal || 0);
                let total_discount = parseFloat(val.discount || 0);
                let platformFee = parseFloat(val.platformFee || 0);
                let parcelWeightCharge = parseFloat(val.parcelWeightCharge || 0);

                let total_tax_amount = 0;
                // Order-level taxes (if order-level)

                let orderTaxable = Math.max(0, order_subtotal - total_discount);
                let orderCombinedTax = 0;
                (val.taxSetting || []).forEach(tax => {
                    if (tax.enable) {
                        let taxAmount = 0;
                        if (tax.type === "percentage") {
                            taxAmount = (tax.tax / 100) * orderTaxable;
                        } else {
                            taxAmount = tax.tax;
                        }
                        total_tax_amount += parseFloat(taxAmount);
                        orderCombinedTax += parseFloat(taxAmount);
                    }
                });
                taxBreakdownGrouped.order[''] = orderCombinedTax;

                // Platform taxes
                let extraCharges = [
                    {key: 'platform', amount: platformFee, taxes: val.platformTax || []},
                ];

                extraCharges.forEach(scope => {
                    scope.taxes?.forEach(tax => {
                        if (tax.enable) {
                            let taxAmount = 0;
                            if (tax.type === "percentage") {
                                taxAmount = (tax.tax / 100) * scope.amount;
                            } else {
                                taxAmount = tax.tax;
                            }
                            total_tax_amount += parseFloat(taxAmount);
                            taxBreakdownGrouped[scope.key][tax.title] = (taxBreakdownGrouped[scope.key][tax.title] || 0) + parseFloat(taxAmount);
                        }
                    });
                });

                // SMS notification charge
                let smsCharge = 0;
                if (val.sendReceiverSms) {
                    smsCharge = parseFloat(val.smsCharge !== undefined ? val.smsCharge : 50);
                    if (isNaN(smsCharge)) smsCharge = 50;
                }

                // Final total
                let p41x = p41OrderExtras(val);
                let order_total = (order_subtotal - total_discount) + platformFee + total_tax_amount + smsCharge + p41x.total;

                /* The figures this card just worked out, kept for the
                 * receipt. Recorded per order because this screen lists
                 * many; the order screens have one and fill it directly. */
                recordParcelReceipt(val, {
                    subtotal: order_subtotal,
                    discount: total_discount,
                    platformFee: platformFee,
                    weightCharge: parcelWeightCharge,
                    smsCharge: smsCharge,
                    p41: p41x,
                    tax: total_tax_amount,
                    total: order_total
                });

                var taxHtml = '';
                if(total_tax_amount > 0){
                    taxHtml += renderTaxSection('order', 'Tax on Order Total');
                    taxHtml += renderTaxSection('platform', 'Tax on Platform Fee');
                }

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.order_subtotal')}}</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(order_subtotal, currencyData) + "</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.discount')}}</label>" +
                    "<span class='price ml-auto text-danger'>(-" + formatCurrency(total_discount, currencyData) + ")</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.platform_charge')}}</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(platformFee, currencyData) + "</span>" +
                "</div>";

                if (val.sendReceiverSms && smsCharge > 0) {
                    html += "<div class='payment-total d-flex'>" +
                        "<label>{{trans('lang.receiver_sms_notification')}}</label>" +
                        "<span class='price ml-auto'>+" + formatCurrency(smsCharge, currencyData) + "</span>" +
                    "</div>";
                }
                
                html += p41OrderExtrasHtml(p41x);
                html = html + taxHtml;

                html += "<div class='payment-total d-flex'>" +
                    "<label><strong>{{trans('lang.total_tax_amount')}}</strong></label>" +
                    "<span class='price ml-auto'>" + formatCurrency(total_tax_amount, currencyData) + "</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label><strong>{{trans('lang.order_total')}}</strong></label>" +
                    "<span class='price ml-auto'>" + formatCurrency(order_total, currencyData) + "</span>" +
                "</div>";

                html += "</div></div></div>";
                
                var driverProfile = place_holder_image;
                var driverName = '';
                var driverRating = 0;
                var driverId = '';
                if (val.hasOwnProperty('driver')) {
                    driverProfile = val.driver.profilePictureURL;
                    driverName = val.driver.firstName + ' ' + val.driver.lastName;
                    driverRating = getDriverRating(val.driver.id);
                    driverId = val.driver.id;
                    html = html + '<div class="parcel_payment_total-row d-flex"><div class="parcel_payment_total col-md-9" style="padding-bottom:15px"><div class="row col-md-6">';
                    html = html + '<div class="media">';
                    html = html + '<img alt="#" src="' + driverProfile + '" onerror="this.onerror=null;this.src=\'' + place_holder_image + '\'" class=" img-circle img-size-32 mr-2" style="width:60px;height:60px">';
                    html = html + '<div class="media-body d-flex"><div class="reviews-members-header">';
                    html = html + '<h6 class="mb-0"><span data-spideli-account="users/' + driverId + '">' + driverName + '</span></h6>';
                    html = html + '<div class="star-rating"><div class="d-inline-block" style="font-size: 14px;">';
                    html = html + ' <ul class="rating driverRating_' + driverId + '" data-rating="0" >';
                    html = html + '<li class="rating__item"></li>';
                    html = html + '<li class="rating__item"></li>';
                    html = html + '<li class="rating__item"></li>';
                    html = html + '<li class="rating__item"></li>';
                    html = html + '<li class="rating__item"></li>';
                    html = html + '</ul>';
                    html = html + '</div></div>';
                    html = html + '<div>{{trans("lang.your_shipper")}}</div>';
                    html = html + '</div></div></div>';
                    html = html + '</div></div><div class="parcel_payment_total col-md-4 d-flex"><div class="col-md-6 "><a href="javascript:0" style="float:right" class="btn btn-primary add-review mr-3" data-uname="' + val.author.firstName + '" data-rid="' + val.id + '" data-cid="' + val.authorID + '" data-did="' + val.driverId + '" data-img="' + val.author.profilePictureURL + '">Add Review</a></div></div></div>';
                }

                html = html + '<div class="parcel_payment_total-row"><div class="parcel_payment_total col-md-12" style="padding-bottom:15px"><div class="row">';
                html = html + '<div class="col-md-3 parcel_payment-box"><span class="label" style="line-height:15px">Pickup Date</span><span class="total" style="line-height:15px">' + val.senderPickupDateTime.toDate().toDateString() + '  </span></div><div class="col-md-3 parcel_payment-box"><span class="label" style="line-height:15px">Drop Date</span><span class="total" style="line-height:15px">' + val.receiverPickupDateTime.toDate().toDateString() + '  </span></div>';
                var parcelType = '';
                if (val.hasOwnProperty('parcelType')) {
                    parcelType = val.parcelType;
                }
                html = html + '<div class="col-md-3 parcel_payment-box"><span class="label" style="line-height:15px">{{trans('lang.parcel_category')}}</span><span class="total" style="line-height:15px">' + parcelType + '</span></div>';
                html = html + '</div></div></div>';
                html = html + '<div class="parcel_payment_total-row"><div class="parcel_payment_total col-md-12" style="padding-bottom:15px"><div class="row"><div class="col-md-2 parcel_payment-box"><span class="label" style="line-height:15px">Distance</span><span class="total" style="line-height:15px">' + val.distance + ' KM </span></div>';
                if (val.hasOwnProperty('parcelWeight')) {
                    parcelweight = val.parcelWeight;
                } else {
                    parcelweight = '';
                }
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label" style="line-height:15px">{{trans("lang.weight")}}</span><span class="total" style="line-height:15px">' + parcelweight + '</span></div>';
                html = html + '<div class="col-md-4 parcel_payment-box date"><span class="label" style="line-height:15px">{{trans("lang.date")}}</span><span class="total" style="line-height:15px">' + val.createdAt.toDate().toDateString() + '</span></div>';
                if (val.paymentCollectByReceiver == true) {
                    payment = 'Pending';
                } else {
                    payment = 'Done';
                }
                html = html + '<div class="col-md-2 parcel_payment-box pay-status"><span class="label" style="line-height:15px">{{trans("lang.payment")}}</span><span class="total">' + payment + '</span></div><div class="col-md-2 parcel_payment-box"><span class="label" style="line-height:15px">{{trans("lang.weight_charge")}}</span><span class="total price" style="line-height:15px"><span class="currency-symbol-left"></span>' + formatCurrency(parcelWeightCharge, currencyData) + '<span class="currency-symbol-right"></span></span></div>';
                html = html + '</div>';
                let parcelImage = '';
                if(val.parcelImages.length > 0){
                     parcelImage += '<div class="parcel-image-wrapper d-flex flex-wrap gap-2 mt-2">';
                    val.parcelImages.forEach((img) => {
                        parcelImage += '<img src="'+img+'" width="100" height="100" class="parcel-img">';
                    });
                    parcelImage += '</div>';
                }
                html = html + '<div class="row mt-3">';
                    html = html + '<div class="col-md-12 parcel_payment-box"><span class="label">Parcel Images</span>'+parcelImage+'</div>'; 
                    html = html + parcelReceiverCodeHtml(val);
                    html = html + '<div class="col-md-12 mt-2"><button type="button" class="btn btn-outline-primary btn-sm download-receipt-btn" data-receipt-id="' + order_id + '">' +
                        '<i class="fa fa-download mr-1"></i>{{ trans('lang.receipt_download') }}</button>' + parcelTrackButton(order_id) + parcelCancelButton(val) + '</div>';
                html = html + '</div>';
                if(val.driverId && val.driver){
                    let driverDetail = '';
                    driverDetail += '<div class="name">Name: <span data-spideli-account="users/'+val.driver.id+'">'+val.driver.firstName+' '+val.driver.lastName+'</span></div>';
                    driverDetail += '<div class="email">Email: '+val.driver.email+'</div>';
                    html = html + '<div class="row mt-3">';
                        html = html + '<div class="col-md-12 parcel_payment-box"><span class="label">Driver Details</span>'+driverDetail+'</div>'; 
                    html = html + '</div>';
                }
                html = html + '</div></div></div></div></div></div>';
            }
        });
        return html;
    }
    async function getDriverRating(driverId) {
        database.collection('users').where('id', '==', driverId).get().then(async function (driversnapshots) {
            var rating = 0;
            if (driversnapshots.docs.length > 0) {
                var driverData = driversnapshots.docs[0].data();
                if (driverData.hasOwnProperty('reviewsCount') && driverData.reviewsCount && driverData.reviewsCount != "0.0" && driverData.reviewsCount != null && driverData.hasOwnProperty('reviewsSum') && driverData.reviewsSum && driverData.reviewsSum != "0.0" && driverData.reviewsSum != null) {
                    rating = (parseFloat(driverData.reviewsSum) / parseFloat(driverData.reviewsCount));
                    rating = (rating * 10) / 10;
                }
            }
            rating = Math.round(rating * 2) / 2;
            $('.driverRating_' + driverId).attr('data-rating', rating);
        })
    }
    function buildHTMLPendingOrders(completedorderSnapshots) {
        var html = '';
        var alldata = [];
        var number = [];
        completedorderSnapshots.docs.forEach((listval) => {
            var datas = listval.data();
            datas.id = listval.id;
            alldata.push(datas);
        });
        alldata.forEach((listval) => {
            var val = listval;
            /* "Driver Rejected" means the parcel is being offered to the next
               driver, and "Quote Requested" waits for its price - both are in
               progress, not over (PARCEL-MANAGEMENT-FLOW 2.3). */
            if (val.status == "Quote Requested" || val.status == "Order Placed" || val.status == "Order Accepted" || val.status == "Driver Pending" || val.status == "Driver Rejected" || val.status == "Order Shipped" || val.status == "In Transit" || val.status == "Driver Accepted") {
                var order_id = val.id;
                
                html = html + '<div class="parcel_order-listing-row mb-4"><div class="parcel_order-listing"><div class="parcel_payment_left"><div class="card"><div class="row mb-4">';
                html = html + '<div class="col-md-7 order-top-left"><div class="parcel_payment-detail"><div class="sender-det"><h3><strong>' + val.sender.name + '</strong></h3> <p>' + val.sender.phone + '</p><p>' + val.sender.address + '</p></div>';
                html = html + '<div class="receiver-det"><h3><strong>' + val.receiver.name + '</strong> </h3><p>' + val.receiver.phone + '</p><p>' + val.receiver.address + '</p></div></div></div>';
                html = html + '<div class="col-md-5 order-top-right"><div class="order-summery">';
                html = html + '<div class="payment-total d-flex"><label>{{ trans("lang.order_order_status_id") }}</label><span class="price ml-auto"><span class="badge badge-success p-2">'+val.status+'</span></span></div>';
                html = html + '<div class="payment-total d-flex"><label>{{ trans("lang.order_id") }}</label><span class="price ml-auto">'+order_id+'</span></div>';
                
                let order_subtotal = parseFloat(val.subTotal || 0);
                let total_discount = parseFloat(val.discount || 0);
                let platformFee = parseFloat(val.platformFee || 0);
                let parcelWeightCharge = parseFloat(val.parcelWeightCharge || 0);

                let total_tax_amount = 0;
                // Order-level taxes (if order-level)
                let orderTaxable = Math.max(0, order_subtotal - total_discount);
                let orderCombinedTax = 0;
                (val.taxSetting || []).forEach(tax => {
                    if (tax.enable) {
                        let taxAmount = 0;
                        if (tax.type === "percentage") {
                            taxAmount = (tax.tax / 100) * orderTaxable;
                        } else {
                            taxAmount = tax.tax;
                        }
                        total_tax_amount += parseFloat(taxAmount);
                        orderCombinedTax += parseFloat(taxAmount);
                    }
                });
                taxBreakdownGrouped.order[''] = orderCombinedTax;

                // Platform taxes
                let extraCharges = [
                    {key: 'platform', amount: platformFee, taxes: val.platformTax || []},
                ];

                extraCharges.forEach(scope => {
                    scope.taxes?.forEach(tax => {
                        if (tax.enable) {
                            let taxAmount = 0;
                            if (tax.type === "percentage") {
                                taxAmount = (tax.tax / 100) * scope.amount;
                            } else {
                                taxAmount = tax.tax;
                            }
                            total_tax_amount += parseFloat(taxAmount);
                            taxBreakdownGrouped[scope.key][tax.title] = (taxBreakdownGrouped[scope.key][tax.title] || 0) + parseFloat(taxAmount);
                        }
                    });
                });

                // SMS notification charge
                let smsCharge = 0;
                if (val.sendReceiverSms) {
                    smsCharge = parseFloat(val.smsCharge !== undefined ? val.smsCharge : 50);
                    if (isNaN(smsCharge)) smsCharge = 50;
                }

                // Final total
                let p41x = p41OrderExtras(val);
                let order_total = (order_subtotal - total_discount) + platformFee + total_tax_amount + smsCharge + p41x.total;

                /* The figures this card just worked out, kept for the
                 * receipt. Recorded per order because this screen lists
                 * many; the order screens have one and fill it directly. */
                recordParcelReceipt(val, {
                    subtotal: order_subtotal,
                    discount: total_discount,
                    platformFee: platformFee,
                    weightCharge: parcelWeightCharge,
                    smsCharge: smsCharge,
                    p41: p41x,
                    tax: total_tax_amount,
                    total: order_total
                });

                var taxHtml = '';
                if(total_tax_amount > 0){
                    taxHtml += renderTaxSection('order', 'Tax on Order Total');
                    taxHtml += renderTaxSection('platform', 'Tax on Platform Fee');
                }

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.order_subtotal')}}</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(order_subtotal, currencyData) + "</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.discount')}}</label>" +
                    "<span class='price ml-auto text-danger'>(-" + formatCurrency(total_discount, currencyData) + ")</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.platform_charge')}}</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(platformFee, currencyData) + "</span>" +
                "</div>";

                if (val.sendReceiverSms && smsCharge > 0) {
                    html += "<div class='payment-total d-flex'>" +
                        "<label>{{trans('lang.receiver_sms_notification')}}</label>" +
                        "<span class='price ml-auto'>+" + formatCurrency(smsCharge, currencyData) + "</span>" +
                    "</div>";
                }
                
                html += p41OrderExtrasHtml(p41x);
                html = html + taxHtml;

                html += "<div class='payment-total d-flex'>" +
                    "<label><strong>{{trans('lang.total_tax_amount')}}</strong></label>" +
                    "<span class='price ml-auto'>" + formatCurrency(total_tax_amount, currencyData) + "</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label><strong>{{trans('lang.order_total')}}</strong></label>" +
                    "<span class='price ml-auto'>" + formatCurrency(order_total, currencyData) + "</span>" +
                "</div>";

                html += "</div></div></div>";
                
                html = html + '<div class="parcel_payment_total-row"><div class="parcel_payment_total col-md-12"><div class="row">';
                var parcelType = '';
                if (val.hasOwnProperty('parcelType')) {
                    parcelType = val.parcelType;
                }
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label">{{trans('lang.parcel_category')}}</span><span class="total">' + parcelType + '</span></div>';
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label">Distance</span><span class="total">' + val.distance + ' KM </span></div>';
                if (val.hasOwnProperty('parcelWeight')) {
                    parcelweight = val.parcelWeight;
                } else {
                    parcelweight = '';
                }
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label">Weight</span><span class="total">' + parcelweight + '</span></div>';
                html = html + '<div class="col-md-2 parcel_payment-box date"><span class="label">Order Date</span><span class="total">' + val.createdAt.toDate().toDateString() + '</span></div>';
                if (val.paymentCollectByReceiver == true) {
                    payment = 'Pending';
                } else {
                    payment = 'Done';
                }
                html = html + '<div class="col-md-2 parcel_payment-box pay-status"><span class="label">Payment</span><span class="total">' + payment + '</span></div><div class="col-md-2 parcel_payment-box"><span class="label">Weight Charge</span><span class="total price"><span class="currency-symbol-left"></span>' + formatCurrency(parcelWeightCharge, currencyData) + '<span class="currency-symbol-right"></span></span></div>';
                html = html + '</div>';
                let parcelImage = '';
                if(val.parcelImages.length > 0){
                     parcelImage += '<div class="parcel-image-wrapper d-flex flex-wrap gap-2 mt-2">';
                    val.parcelImages.forEach((img) => {
                        parcelImage += '<img src="'+img+'" width="100" height="100" class="parcel-img">';
                    });
                    parcelImage += '</div>';
                }
                html = html + '<div class="row mt-3">';
                    html = html + '<div class="col-md-12 parcel_payment-box"><span class="label">Parcel Images</span>'+parcelImage+'</div>'; 
                    html = html + parcelReceiverCodeHtml(val);
                    html = html + '<div class="col-md-12 mt-2"><button type="button" class="btn btn-outline-primary btn-sm download-receipt-btn" data-receipt-id="' + order_id + '">' +
                        '<i class="fa fa-download mr-1"></i>{{ trans('lang.receipt_download') }}</button>' + parcelTrackButton(order_id) + parcelCancelButton(val) + '</div>';
                html = html + '</div>';
                if(val.driverId && val.driver){
                    let driverDetail = '';
                    driverDetail += '<div class="name">Name: <span data-spideli-account="users/'+val.driver.id+'">'+val.driver.firstName+' '+val.driver.lastName+'</span></div>';
                    driverDetail += '<div class="email">Email: '+val.driver.email+'</div>';
                    html = html + '<div class="row mt-3">';
                        html = html + '<div class="col-md-12 parcel_payment-box"><span class="label">Driver Details</span>'+driverDetail+'</div>'; 
                    html = html + '</div>';
                }
                html = html + '</div></div></div></div></div></div>';
            }
        });
        return html;
    }
    function buildHTMLRejectedOrders(completedorderSnapshots) {
        var html = '';
        var alldata = [];
        var number = [];
        completedorderSnapshots.docs.forEach((listval) => {
            var datas = listval.data();
            datas.id = listval.id;
            alldata.push(datas);
        });
        alldata.forEach((listval) => {
            var val = listval;
            var order_id = val.id;
            if (val.status == "Order Cancelled" || val.status == "Order Rejected") {
                var order_id = val.id;
                html = html + '<div class="parcel_order-listing-row mb-4"><div class="parcel_order-listing"><div class="parcel_payment_left"><div class="card"><div class="row mb-4">';
                html = html + '<div class="col-md-7 order-top-left"><div class="parcel_payment-detail"><div class="sender-det"><h3><strong>' + val.sender.name + '</strong></h3> <p>' + val.sender.phone + '</p><p>' + val.sender.address + '</p></div>';
                html = html + '<div class="receiver-det"><h3><strong>' + val.receiver.name + '</strong> </h3><p>' + val.receiver.phone + '</p><p>' + val.receiver.address + '</p></div></div></div>';
                html = html + '<div class="col-md-5 order-top-right"><div class="order-summery">';
                html = html + '<div class="payment-total d-flex"><label>{{ trans("lang.order_order_status_id") }}</label><span class="price ml-auto"><span class="badge badge-success p-2">'+val.status+'</span></span></div>';
                html = html + '<div class="payment-total d-flex"><label>{{ trans("lang.order_id") }}</label><span class="price ml-auto">'+order_id+'</span></div>';
                
                let order_subtotal = parseFloat(val.subTotal || 0);
                let total_discount = parseFloat(val.discount || 0);
                let platformFee = parseFloat(val.platformFee || 0);
                let parcelWeightCharge = parseFloat(val.parcelWeightCharge || 0);

                let total_tax_amount = 0;
                // Order-level taxes (if order-level)
                let orderTaxable = Math.max(0, order_subtotal - total_discount);
                let orderCombinedTax = 0;
                (val.taxSetting || []).forEach(tax => {
                    if (tax.enable) {
                        let taxAmount = 0;
                        if (tax.type === "percentage") {
                            taxAmount = (tax.tax / 100) * orderTaxable;
                        } else {
                            taxAmount = tax.tax;
                        }
                        total_tax_amount += parseFloat(taxAmount);
                        orderCombinedTax += parseFloat(taxAmount);
                    }
                });
                taxBreakdownGrouped.order[''] = orderCombinedTax;
                
                // Platform taxes
                let extraCharges = [
                    {key: 'platform', amount: platformFee, taxes: val.platformTax || []},
                ];

                extraCharges.forEach(scope => {
                    scope.taxes?.forEach(tax => {
                        if (tax.enable) {
                            let taxAmount = 0;
                            if (tax.type === "percentage") {
                                taxAmount = (tax.tax / 100) * scope.amount;
                            } else {
                                taxAmount = tax.tax;
                            }
                            total_tax_amount += parseFloat(taxAmount);
                            taxBreakdownGrouped[scope.key][tax.title] = (taxBreakdownGrouped[scope.key][tax.title] || 0) + parseFloat(taxAmount);
                        }
                    });
                });

                // SMS notification charge
                let smsCharge = 0;
                if (val.sendReceiverSms) {
                    smsCharge = parseFloat(val.smsCharge !== undefined ? val.smsCharge : 50);
                    if (isNaN(smsCharge)) smsCharge = 50;
                }

                // Final total
                let p41x = p41OrderExtras(val);
                let order_total = (order_subtotal - total_discount) + platformFee + total_tax_amount + smsCharge + p41x.total;

                /* The figures this card just worked out, kept for the
                 * receipt. Recorded per order because this screen lists
                 * many; the order screens have one and fill it directly. */
                recordParcelReceipt(val, {
                    subtotal: order_subtotal,
                    discount: total_discount,
                    platformFee: platformFee,
                    weightCharge: parcelWeightCharge,
                    smsCharge: smsCharge,
                    p41: p41x,
                    tax: total_tax_amount,
                    total: order_total
                });

                var taxHtml = '';
                if(total_tax_amount > 0){
                    taxHtml += renderTaxSection('order', 'Tax on Order Total');
                    taxHtml += renderTaxSection('platform', 'Tax on Platform Fee');
                }

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.order_subtotal')}}</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(order_subtotal, currencyData) + "</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.discount')}}</label>" +
                    "<span class='price ml-auto text-danger'>(-" + formatCurrency(total_discount, currencyData) + ")</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label>{{trans('lang.platform_charge')}}</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(platformFee, currencyData) + "</span>" +
                "</div>";

                if (val.sendReceiverSms && smsCharge > 0) {
                    html += "<div class='payment-total d-flex'>" +
                        "<label>{{trans('lang.receiver_sms_notification')}}</label>" +
                        "<span class='price ml-auto'>+" + formatCurrency(smsCharge, currencyData) + "</span>" +
                    "</div>";
                }
                
                html += p41OrderExtrasHtml(p41x);
                html = html + taxHtml;

                html += "<div class='payment-total d-flex'>" +
                    "<label><strong>{{trans('lang.total_tax_amount')}}</strong></label>" +
                    "<span class='price ml-auto'>" + formatCurrency(total_tax_amount, currencyData) + "</span>" +
                "</div>";

                html += "<div class='payment-total d-flex'>" +
                    "<label><strong>{{trans('lang.order_total')}}</strong></label>" +
                    "<span class='price ml-auto'>" + formatCurrency(order_total, currencyData) + "</span>" +
                "</div>";

                html += "</div></div></div>";
                
                html = html + '<div class="parcel_payment_total-row"><div class="parcel_payment_total col-md-12"><div class="row">';
                var parcelType = '';
                if (val.hasOwnProperty('parcelType')) {
                    parcelType = val.parcelType;
                }
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label">{{trans('lang.parcel_category')}}</span><span class="total">' + parcelType + '</span></div>';
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label">Distance</span><span class="total">' + val.distance + ' KM </span></div>';
                if (val.hasOwnProperty('parcelWeight')) {
                    parcelweight = val.parcelWeight;
                } else {
                    parcelweight = '';
                }
                html = html + '<div class="col-md-2 parcel_payment-box"><span class="label">Weight</span><span class="total">' + parcelweight + '</span></div>';
                html = html + '<div class="col-md-2 parcel_payment-box date"><span class="label">Date</span><span class="total">' + val.createdAt.toDate().toDateString() + '</span></div>';
                if (val.paymentCollectByReceiver == true) {
                    payment = 'Pending';
                } else {
                    payment = 'Done';
                }
                html = html + '<div class="col-md-2 parcel_payment-box pay-status"><span class="label">Payment</span><span class="total">' + payment + '</span></div><div class="col-md-2 parcel_payment-box"><span class="label">Weight Charge</span><span class="total price"><span class="currency-symbol-left"></span>' + formatCurrency(parcelWeightCharge, currencyData) + '<span class="currency-symbol-right"></span></span></div>';
                html = html + '</div>';
                let parcelImage = '';
                if(val.parcelImages.length > 0){
                     parcelImage += '<div class="parcel-image-wrapper d-flex flex-wrap gap-2 mt-2">';
                    val.parcelImages.forEach((img) => {
                        parcelImage += '<img src="'+img+'" width="100" height="100" class="parcel-img">';
                    });
                    parcelImage += '</div>';
                }
                html = html + '<div class="row mt-3">';
                    html = html + '<div class="col-md-12 parcel_payment-box"><span class="label">Parcel Images</span>'+parcelImage+'</div>'; 
                    html = html + parcelReceiverCodeHtml(val);
                    html = html + '<div class="col-md-12 mt-2"><button type="button" class="btn btn-outline-primary btn-sm download-receipt-btn" data-receipt-id="' + order_id + '">' +
                        '<i class="fa fa-download mr-1"></i>{{ trans('lang.receipt_download') }}</button>' + parcelTrackButton(order_id) + parcelCancelButton(val) + '</div>';
                html = html + '</div>';
                if(val.driverId && val.driver){
                    let driverDetail = '';
                    driverDetail += '<div class="name">Name: <span data-spideli-account="users/'+val.driver.id+'">'+val.driver.firstName+' '+val.driver.lastName+'</span></div>';
                    driverDetail += '<div class="email">Email: '+val.driver.email+'</div>';
                    html = html + '<div class="row mt-3">';
                        html = html + '<div class="col-md-12 parcel_payment-box"><span class="label">Driver Details</span>'+driverDetail+'</div>'; 
                    html = html + '</div>';
                }
                html = html + '</div></div></div></div></div></div>';
            }
        });
        return html;
    }
    //Add Review & Rating Code start
    $(document).on('click', '.add-review', function () {
        $("#review-modal").attr('data-rid', $(this).data('rid')).attr('data-cid', $(this).data('cid')).attr('data-did', $(this).data('did')).attr('data-img', $(this).data('img')).attr('data-uname', $(this).data('uname')).modal("show");
        $('.add_review_btn').attr('data-rid', $(this).data('rid')).attr('data-cid', $(this).data('cid')).attr('data-did', $(this).data('did')).attr('data-img', $(this).data('img')).attr('data-uname', $(this).data('uname'));
    });
    $(document).on('shown.bs.modal', '#review-modal', function () {
        var rid = $(this).attr('data-rid');
        var cid = $(this).attr('data-cid');
        var did = $(this).attr('data-did');
        var image = $(this).data('data-img');
        var uname = $(this).data('data-uname');
        if (rid && did) {
            database.collection('items_review').where('orderid', '==', rid).where('driverId', '==', did).get().then((docSnapshot) => {
                var itemReviewDoc = '';
                if (docSnapshot.size) {
                    $("#review-modal").find('.add_review_btn').text('Update Review');
                    itemReviewDoc = docSnapshot.docs[0].data();
                    $("#default_review").find('.rating').attr('data-rating', itemReviewDoc.rating);
                    $("#review-modal").find('#review_comment').val(itemReviewDoc.comment);
                } else {
                    $("#review-modal").find('.add_review_btn').text('Add Review');
                }
            });
        }
    });
    $(document).on('hide.bs.modal', '#review-modal', function () {
        $(this).removeAttr('data-rid').removeAttr('data-did').removeAttr('data-did');
        $(this).find("#attribute_review").empty();
        $(this).find('.rating').attr('data-rating', '');
        $(this).find('#review_comment').val('');
    });
    var star = document.querySelectorAll('input');
    for (var i = 0; i < star.length; i++) {
        star[i].addEventListener('click', function () {
            var rating = this.value;
            $('#rating-value').val(rating);
            $("#default_review").find('.rating').attr('data-rating', rating);
        })
    }
    $(".add_review_btn").click(function () {
        pageloadded = 0;
        addParcelReviewBtnClicked = true;
        var pclass = $(this).data('parent');
        var default_review = $('.' + pclass).find('#default_review');
        var attribute_review = $('.' + pclass).find('#attribute_review');
        var rating = $('#rating-value').val();
        var rating = parseFloat(rating);
        if(rating == 0){
             alert('{{trans("lang.select_your_rating")}}');
             return false;
        }
        var reviewAttributes = {};
        var reviewAttributes2 = {};
        var userProfile = '';
        var rid = $(this).attr('data-rid');
        var cid = $(this).attr('data-cid');
        var did = $(this).attr('data-did');
        var image = $(this).attr('data-image');
        var uname = $(this).attr('data-uname');
        var comment = $(".review_comment").val();
        var CustomerId = user_uuid;
        var reviewId = database.collection("tmp").doc().id;
        if (typeof image !== 'undefined' && image !== false) {
            userProfile = image;
        }
        database.collection('items_review').where('orderid', '==', rid).where('driverId', '==', did).get().then((docSnapshot) => {
            if (docSnapshot.size) {
                //update existing review
                var itemReviewDoc = docSnapshot.docs[0].data();
                var timeStamp = firebase.firestore.FieldValue.serverTimestamp();
                database.collection('items_review').doc(itemReviewDoc.Id).update({
                    'comment': comment,
                    'rating': rating,
                    'reviewAttributes': reviewAttributes,
                    'uname': uname,
                    'createdAt': timeStamp
                });
                vendor_data = parcel_orders.where('id', "==", rid);
                vendor_data.get().then(async function (snapshots) {
                    if (snapshots.docs[0]) {
                        vendor = snapshots.docs[0].data();
                        var reviewsCount = 0;
                        var reviewsSum = 0;
                        reviewsCount = vendor.reviewsCount || 0;
                        reviewsSum = vendor.reviewsSum || 0;
                        // Adjust only the sum
                        reviewsSum = reviewsSum - (itemReviewDoc.rating || 0) + rating;
                        database.collection('parcel_orders').doc(rid).update({
                            'reviewsCount': reviewsCount,
                            'reviewsSum': reviewsSum
                        });
                    }
                });
                database.collection('users').where('id', '==', did).get().then(async function (usersnapshots) {
                    if (usersnapshots.docs.length > 0) {
                        userreviewsSum = 0;
                        userreviewCount = 0;
                        var val = usersnapshots.docs[0].data();
                        userreviewCount = val.reviewsCount || 0;
                        userreviewsSum = val.reviewsSum || 0;
                        userreviewsSum = userreviewsSum - (itemReviewDoc.rating || 0) + rating;
                        database.collection('users').doc(did).update({
                            'reviewsCount': userreviewCount,
                            'reviewsSum': userreviewsSum
                        });
                        jQuery("#overlay").hide();
                        getOrders(); // Refresh orders to show updated rating
                        alert('{{trans("lang.review_updated_successfully")}}');
                        window.location.reload();
                    }
                });
            } else {
                //create new review
                var timeStamp = firebase.firestore.FieldValue.serverTimestamp();
                database.collection('items_review').doc(reviewId).set({
                    'CustomerId': CustomerId,
                    'driverId': did,
                    'Id': reviewId,
                    'comment': comment,
                    'orderid': rid,
                    'rating': rating,
                    'profile': userProfile,
                    'reviewAttributes': reviewAttributes,
                    'uname': uname,
                    'createdAt': timeStamp
                }).then(function (result) {
                    vendor_data = parcel_orders.where('id', "==", rid);
                    vendor_data.get().then(async function (snapshots) {
                        if (snapshots.docs[0]) {
                            vendor = snapshots.docs[0].data();
                            var reviewsCount = 0;
                            var reviewsSum = 0;
                            if (vendor.reviewsSum != undefined && vendor.reviewsSum != '') {
                                reviewsSum = vendor.reviewsSum;
                            }
                            if (vendor.reviewsCount != undefined && vendor.reviewsCount != '') {
                                reviewsCount = vendor.reviewsCount;
                            }
                            reviewsCount = reviewsCount + 1;
                            reviewsSum = reviewsSum + rating;
                            database.collection('parcel_orders').doc(rid).update({
                                'reviewsCount': reviewsCount,
                                'reviewsSum': reviewsSum
                            });
                        }
                    });
                    database.collection('users').where('id', '==', did).get().then(async function (usersnapshots) {
                        if (usersnapshots.docs.length > 0) {
                            userreviewsSum = 0;
                            userreviewCount = 0;
                            var val = usersnapshots.docs[0].data();
                            if (val.reviewsSum != undefined && val.reviewsSum != '') {
                                userreviewsSum = val.reviewsSum;
                            }
                            if (val.reviewsCount != undefined && val.reviewsCount != '') {
                                userreviewCount = val.reviewsCount;
                            }
                            userreviewCount = userreviewCount + 1;
                            userreviewsSum = userreviewsSum + rating;
                            database.collection('users').doc(did).update({
                                'reviewsCount': userreviewCount,
                                'reviewsSum': userreviewsSum
                            });
                            jQuery("#overlay").hide();
                            getOrders(); // Refresh orders to show new rating
                            alert('{{trans("lang.review_added_successfully")}}');
                        }
                    });
                });
            }
            $('#review-modal').modal('hide');
        });
    })

    function renderTaxSection(section, labelSuffix) {
        if (!taxBreakdownGrouped[section]) return;
        var html = '';
        for (let title in taxBreakdownGrouped[section]) {
            let taxlabel = title;
            let taxAmount = parseFloat(taxBreakdownGrouped[section][title]);
            html += "<div class='payment-total d-flex'>" +
                    "<label>" + taxlabel + " " + labelSuffix + "</label>" +
                    "<span class='price ml-auto'>" + formatCurrency(taxAmount, currencyData) + "</span>" +
                "</div>";
        }
        return html;
    }
    
</script>