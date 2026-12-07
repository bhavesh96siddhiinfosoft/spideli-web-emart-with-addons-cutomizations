@include('layouts.app')
@include('layouts.header')
<div class="siddhi-checkout">
    <div class="container position-relative">
        <div class="py-5 row">
            <div class="col-md-12 mb-3">
                <div>
                    <div class="siddhi-cart-item mb-3 rounded shadow-sm bg-white overflow-hidden">
                        <div class="siddhi-cart-item-profile bg-white p-3">
                            <div class="card card-default">
                                <?php $authorName = @$cart['cart_order']['authorName']; ?>
                                @if($message = Session::get('success'))
                                    <div class="py-5 linus-coming-soon d-flex justify-content-center align-items-center">
                                        <div class="col-md-6">
                                            <div class="text-center pb-3">
                                                <h1 class="font-weight-bold"><?php if (@$authorName) {
                                                        echo @strtoupper($authorName) . ",";
                                                    } ?> {{trans('lang.your_order_has_been_successful')}}</h1>
                                                <p>Check your order status in <a href="{{route('my_order')}}"
                                                                                 class="font-weight-bold text-decoration-none text-primary">{{trans('lang.my_orders')}}</a>
                                                    {{trans('lang.about_next_steps_information')}}</p>
                                            </div>
                                            <div class="bg-white rounded text-center p-4 shadow-sm">
                                                <h1 class="display-1 mb-4">{{trans('lang.emoji')}}</h1>
                                                <h6 class="font-weight-bold mb-2">
                                                    {{trans('lang.preparing_your_order')}}</h6>
                                                <p class="small text-muted">{{trans('lang.your_order_will_prepared')}}</p>
                                                <a href="{{route('my_order')}}?activeTab=progress"
                                                   class="btn rounded btn-primary btn-lg btn-block">{{trans('lang.view_order')}}</a>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div id="data-table_processing_order" class="dataTables_processing panel panel-default" style="display: none;">
    {{trans('lang.processing_success')}}
</div>
@include('layouts.footer')
@include('layouts.nav')

@if ($message = Session::get('success'))

    <script src="{{ asset('js/geofirestore.js') }}"></script>
    @include('checkout.partials.multi_store_orders')   {{-- #115 --}}
    {{-- #115: the split of the paid cart (several stores), worked out on the server from the session cart --}}
    <script type="text/javascript">
        var spideliMsSplitData = @json(is_array($cart ?? null) && \App\Services\MultiStoreCart::isMulti($cart) ? \App\Services\MultiStoreCart::summary($cart) : null);
    </script>

    <script type="text/javascript">

        var fcmToken = '';
        var id_order = database.collection('tmp').doc().id;
        var userId = "<?php echo $id; ?>";
        var userDetailsRef = database.collection('users').where('id', "==", userId);
        var vendorDetailsRef = database.collection('vendors');
        var uservendorDetailsRef = database.collection('users');
        
        var cart = @json($cart);
        var taxSetting = cart?.taxSetting ?? [];
        var taxScope = cart?.taxScope ?? 'order';
        var driverDeliveryTax = cart?.taxesByScope?.delivery ?? [];
        var packagingTax       = cart?.taxesByScope?.packaging ?? [];
        var platformTax        = cart?.taxesByScope?.platform ?? [];
        var platformCharge      = cart?.platformCharge ?? '0';
        var packagingChargeEnable = cart?.packagingChargeEnable ?? false;
        <?php if (@$cart['payment_status'] == true && !empty(@$cart['cart_order']['order_json'])){ ?>
            
            $("#overlay").show();
            
            var order_json = '<?php echo json_encode($cart['cart_order']['order_json']); ?>';
            order_json = JSON.parse(order_json);
            main_vendor_id = $("#main_vendor_id").val();
            uservendorDetailsRef.where('vendorID', "==", order_json.vendorID).get().then(async function (uservendorSnapshots) {
                var userVendorDetails = uservendorSnapshots.docs[0].data();
                if (userVendorDetails && userVendorDetails.fcmToken) {
                    fcmToken = userVendorDetails.fcmToken;
                }
            });

            finalCheckout();

            function finalCheckout() {
                userDetailsRef.get().then(async function (userSnapshots) {
                    var userDetails = userSnapshots.docs[0].data();
                    var payment_method = '<?php echo $payment_method; ?>';
                    var vendorID = order_json.vendorID;
                    vendorDetailsRef.where('id', "==", vendorID).get().then(async function (vendorSnapshots) {
                        var vendorDetails = vendorSnapshots.docs[0].data();
                        var vendorUser = await getVendorUser(vendorDetails.author);
                        var createdAt = firebase.firestore.FieldValue.serverTimestamp();
                        if (order_json.take_away == 'true') {
                            order_json.take_away = true;
                        }
                        if (order_json.take_away == 'false') {
                            order_json.take_away = false;
                        }
                        for (var n = 0; n < order_json.products.length; n++) {
                            if (order_json.products[n].photo == null) {
                                order_json.products[n].photo = "";
                            }
                            if (order_json.products[n].size == null) {
                                order_json.products[n].size = "";
                            }
                            order_json.products[n].quantity = parseInt(order_json.products[n].quantity);

                            let taxSettingConvert = order_json.products[n].taxSetting;

                            if (Array.isArray(taxSettingConvert) && taxSettingConvert.length > 0) {

                                order_json.products[n].taxSetting = taxSettingConvert.map(tax => ({
                                    ...tax,
                                    enable:
                                        tax.enable === true
                                            ? true
                                            : tax.enable === false
                                            ? false
                                            : tax.enable === 'true'
                                            ? true
                                            : tax.enable === 'false'
                                            ? false
                                            : tax.enable
                                }));
                            }
                        }
                        var discount = 0;
                        if (order_json.discount) {
                            discount = parseInt(order_json.discount);
                        }
                        order_json.specialDiscount.special_discount = parseInt(order_json.specialDiscount.special_discount);
                        order_json.specialDiscount.special_discount_label = parseInt(order_json.specialDiscount.special_discount_label);
                        var scheduleTime = null;
                        if (order_json.scheduleTime && order_json.scheduleTime != '' && order_json.scheduleTime != undefined) {
                            scheduleTime = new Date(order_json.scheduleTime);
                        }
                        var location = {
                            'latitude': parseFloat(getCookie('address_lat')),
                            'longitude': parseFloat(getCookie('address_lng'))
                        };
                        var address = {
                            'address': null,
                            'addressAs': null,
                            'id': null,
                            'isDefault': null,
                            'landmark': null,
                            'locality': getCookie('address_name'),
                            'location': location
                        };
                        if (order_json.address) {
                            var location = {
                                'latitude': parseFloat(order_json.address.location.latitude),
                                'longitude': parseFloat(order_json.address.location.longitude)
                            };
                            address = {
                                'address': order_json.address.address,
                                'addressAs': order_json.address.addressAs,
                                'id': order_json.address.id,
                                'isDefault': (order_json.address.isDefault == "true" || order_json.address.isDefault == true) ? true : false,
                                'landmark': order_json.address.landmark,
                                'locality': order_json.address.locality,
                                'location': location
                            };
                        }
                        var psc = await productServiceCommissionRule(vendorDetails, order_json.section_id);   // point 87
                        spideliWriteOrder(id_order, {   // #115: one order per store when the cart had several
                            'productServiceCommissionType': psc.productServiceCommissionType,   // point 87
                            'productServiceCommissionValue': psc.productServiceCommissionValue,
                            'address': address,
                            'author': userDetails,
                            'authorID': order_json.authorID,
                            'couponCode': (order_json.couponCode == null) ? "" : order_json.couponCode,
                            'couponId': (order_json.couponId == null) ? "" : order_json.couponId,
                            'discount': parseFloat(discount),
                            "createdAt": createdAt,
                            'id': id_order,
                            'products': order_json.products,
                            'status': order_json.status,
                            'vendor': vendorDetails,
                            'vendorID': vendorDetails.id,
                            'deliveryCharge': order_json.deliveryCharge,
                            'tip_amount': order_json.tip_amount,
                            'adminCommission': order_json.adminCommission,
                            'adminCommissionType': order_json.adminCommissionType,
                            'payment_method': payment_method,
                            'takeAway': order_json.take_away,
                            'taxSetting': taxSetting,
                            "notes": order_json.notes,
                            "attachment": spideliAttachmentFromPost(order_json.attachment),   // F52
                            'specialDiscount': order_json.specialDiscount,
                            'section_id': order_json.section_id,
                            "scheduleTime": scheduleTime,
                            'isPosOrder': false,
                            'taxScope': taxScope,
                            "driverDeliveryTax": driverDeliveryTax,
                            "packagingTax": packagingTax,
                            "platformFee": platformCharge,
                            "platformTax": platformTax,
                            "packagingChargeEnable": packagingChargeEnable,
                            /* Point 103: how the delivery charge was reached (time with traffic,
                               busy multiplier) - only when it applied and there is a delivery. */
                            ...((parseFloat(order_json.deliveryCharge) > 0 && {!! json_encode($cart['deliveryTrafficPricing'] ?? null) !!})
                                ? { 'trafficPricing': {!! json_encode($cart['deliveryTrafficPricing'] ?? null) !!} } : {}),
                        }).then(function (result) {
                            $.ajax({
                                type: 'POST',
                                url: "<?php echo route('order-complete'); ?>",
                                data: {
                                    _token: '<?php echo csrf_token() ?>',
                                    /* 02#51: empty for an order scheduled for
                                       later - the reminder job notifies the
                                       vendor nearer the slot. */
                                    'fcm': spideliVendorPushToken(fcmToken, scheduleTime),
                                    'authorName': userDetails.firstName,
                                    'subject': order_json.subject,
                                    'message': order_json.message
                                },
                                success: async function (data) {
                                    $("#overlay").hide();
                                    try {
                                        var emailUserData = await sendMailData(id_order,userDetails.id);
                                        if (vendorUser && vendorUser != undefined) {
                                            var emailVendorData = await sendMailData(id_order,vendorDetails.author);
                                        }
                                    } catch (mailErr) {
                                        console.error("Error sending order email:", mailErr);
                                    }
                                    await spideliMsAfterOrders(userDetails.id, scheduleTime, userDetails.firstName, order_json.subject, order_json.message);   // #115
                                    data = JSON.parse(data);
                                }
                            });
                        });
                    });
                });
            }

            async function getVendorUser(vendorUserId) {
                var vendorUSerData = '';
                await database.collection('users').where('id', "==", vendorUserId).get().then(async function (uservendorSnapshots) {
                    if (uservendorSnapshots.docs.length) {
                        vendorUSerData = uservendorSnapshots.docs[0].data();
                    }
                });
                return vendorUSerData;
            }

        <?php } ?>

    </script>

@endif