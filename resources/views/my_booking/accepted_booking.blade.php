@include('layouts.app')
@include('layouts.header')
<div class="d-none">
    <div class="bg-primary p-3 d-flex align-items-center">
        <a class="toggle togglew toggle-2" href="#"><span></span></a>
        <h4 class="font-weight-bold m-0 text-white">{{ trans('lang.my_booking') }}</h4>
    </div>
</div>
<section class="py-4 siddhi-main-body">
    <div id="data-table_processing" class="dataTables_processing panel panel-default" style="display: none;">{{ trans('lang.processing') }}...
    </div>
    <div class="container">
        <div class="row">
            <div class="col-md-12 top-nav mb-3">
                <ul class="nav nav-tabsa custom-tabsa border-0 bg-white rounded overflow-hidden shadow-sm p-2 c-t-order" id="myTab" role="tablist">
                    <li class="nav-item border-top" role="presentation">
                        <a class="nav-link border-0 text-dark py-3" id="pending-tab" href="{{ route('my-bookings') }}?activeTab=pending">
                            <i class="feather-clock mr-2 text-warning mb-0"></i> {{ trans('lang.pending') }}</a>
                    </li>
                    <li class="nav-item border-top" role="presentation">
                        <a class="nav-link border-0 text-dark py-3 active" id="accepted-tab" href="{{ route('my-bookings') }}?activeTab=accepted">
                            <i class="feather-corner-left-down mr-2 text-warning mb-0"></i> {{ trans('lang.accepted') }}
                        </a>
                    </li>
                    <li class="nav-item border-top" role="presentation">
                        <a class="nav-link border-0 text-dark py-3 " id="ongoing-tab" href="{{ route('my-bookings') }}?activeTab=ongoing">
                            <i class="feather-arrow-right-circle mr-2 text-info mb-0"></i> {{ trans('lang.ongoing') }}</a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link border-0 text-dark py-3 " id="completed-tab" href="{{ route('my-bookings') }}?activeTab=completed">
                            <i class="feather-check mr-2 text-success mb-0"></i> {{ trans('lang.completed') }}</a>
                    </li>
                    <li class="nav-item border-top" role="presentation">
                        <a class="nav-link border-0 text-dark py-3" id="canceled-tab" href="{{ route('my-bookings') }}?activeTab=canceled">
                            <i class="feather-x-circle mr-2 text-danger mb-0"></i> {{ trans('lang.canceled') }}</a>
                    </li>
                </ul>
            </div>
            <div class="col-md-12">
                <section class="bg-white siddhi-main-body rounded shadow-sm overflow-hidden">
                    <div class="container p-0">
                        <div class="p-3 border-bottom gendetail-row">
                            <div class="row">
                                <div class="col-lg-6">
                                    <div class="card p-3">
                                        <h3>{{ trans('lang.general_details') }}</h3>
                                        <div class="form-group widt-100 gendetail-col">
                                            <label class="control-label"><strong>{{ trans('lang.booking_id') }}
                                                    : </strong><span id="booking-id"></span></label>
                                        </div>
                                        <div class="form-group widt-100 gendetail-col">
                                            <label class="control-label"><strong>{{ trans('lang.service_name') }}
                                                    : </strong><span id="service-name"></span></label>
                                        </div>
                                        <div class="form-group widt-100 gendetail-col">
                                            <label class="control-label"><strong>{{ trans('lang.booking_date') }}
                                                    : </strong><span id="booking-date"></span></label>
                                        </div>
                                        <div class="form-group widt-100 gendetail-col">
                                            <label class="control-label"><strong>{{ trans('lang.status') }}
                                                    : </strong><span id="booking-status"></span></label>
                                        </div>
                                        {{-- F66: the booking's receipt (PDF) with its tasks --}}
                                        <div class="form-group widt-100 gendetail-col">
                                            <button type="button" class="btn btn-outline-primary btn-sm download-receipt-btn" data-receipt-id="booking" style="display:none;">
                                                <i class="fa fa-download mr-1"></i>{{ trans('lang.receipt_download') }}
                                            </button>
                                        </div>
                                        <div class="booking-otp-div" style="display:none">
                                            <div class="form-group widt-100 gendetail-col  d-flex">
                                                <label class="control-label " style="width:35%;"><strong>{{ trans('lang.otp') }}
                                                        : </strong></label>
                                                <span class="badge badge-success py-2 px-3 text-left" id="booking-otp"></span>
                                            </div>
                                        </div>
                                        <div class="form-group widt-100 gendetail-col new_schedule_date" style="display: none;">
                                            <label class="control-label"><strong>{{ trans('lang.new_schedule_date') }}
                                                    : </strong><span id="new-schedule-date"></span></label>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card p-3">
                                        <h3>{{ trans('lang.billing_details') }}</h3>
                                        <div class="form-group widt-100 gendetail-col">
                                            <div class="bill-address">
                                                <p><strong>{{ trans('lang.name') }} : </strong><span id="billing_name"></span></p>
                                                <p id="billing_adrs"><strong>{{ trans('lang.address') }} : </strong><span id="billing_line1"></span><br>
                                                    <span id="billing_line2"></span><br>
                                                    <span id="billing_country"></span>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="p-3 border-bottom order-secdetail">
                            <div class="row">
                                <div class="col-6">
                                    <div class=" order-deta-btm-right">
                                        <div class="resturant-detail">
                                            <div class="card">
                                                <div class="card-header">
                                                    <h4 class="card-header-title">{{ trans('lang.provider') }}</h4>
                                                </div>
                                                <div class="card-body">
                                                    <a href="#" class="row redirecttopage" id="resturant-view">
                                                        <div class="col-4">
                                                            <img src="" class="provider-img rounded-circle" alt="vendor" width="70px" height="70px">
                                                        </div>
                                                        <div class="col-8">
                                                            <h4 class="provider-title"></h4>
                                                            <div class="provider-rating"></div>
                                                        </div>
                                                    </a>
                                                    <h5 class="contact-info">{{ trans('lang.contact_info') }}:</h5>
                                                    <p><strong>{{ trans('lang.email') }}:</strong>
                                                        <span id="provider_email"></span>
                                                    </p>
                                                    <p><strong>{{ trans('lang.phone') }}:</strong>
                                                        <span id="provider_phone"></span>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class=" order-deta-btm-right" id="worker_div" style="display:none">
                                        <div class="resturant-detail">
                                            <div class="card">
                                                <div class="card-header">
                                                    <h4 class="card-header-title">{{ trans('lang.worker') }}</h4>
                                                </div>
                                                <div class="card-body">
                                                    <a href="#" class="row redirecttopage" id="resturant-view">
                                                        <div class="col-4">
                                                            <img src="" class="worker-img rounded-circle" alt="vendor" width="70px" height="70px">
                                                        </div>
                                                        <div class="col-8">
                                                            <h4 class="worker-name"></h4>
                                                        </div>
                                                    </a>
                                                    <h5 class="contact-info">{{ trans('lang.contact_info') }}:</h5>
                                                    <p><strong>{{ trans('lang.email') }}:</strong>
                                                        <span id="worker_email"></span>
                                                    </p>
                                                    <p><strong>{{ trans('lang.phone') }}:</strong>
                                                        <span id="worker_phone"></span>
                                                    </p>
                                                    <p><strong>{{ trans('lang.address') }}:</strong>
                                                        <span id="worker_address"></span>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row" id="order-note-box" style="display: none;">
                            <div class="col-lg-12">
                                <div class="p-3 border-bottom">
                                    <h6 class="font-weight-bold">{{ trans('lang.order_notes') }}</h6>
                                    <div id="order-note" class="order-note"></div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-lg-12">
                                <div class="p-3 border-bottom">
                                    <h6 class="font-weight-bold">{{ trans('lang.booked_service') }}</h6>
                                    <div id="order-items"></div>
                                </div>
                                <div class="order-details-div">
                                    <div class="p-3 border-bottom">
                                        <div class="d-flex align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-1">{{ trans('lang.booking_subtotal') }}</h6>
                                            <h6 class="font-weight-bold ml-auto mb-1" id="order-subtotal"></h6>
                                        </div>
                                    </div>
                                    <div class="p-3 border-bottom">
                                        <div class="d-flex align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-1">{{ trans('lang.order_discount') }}</h6>
                                            <h6 class="font-weight-bold ml-auto mb-1 text-danger" id="order-discount"></h6>
                                        </div>
                                    </div>

                                    <div class="p-3 border-bottom">
                                        <div class="d-flex align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-1">{{ trans('lang.platform_charge') }}</h6>
                                            <h6 class="font-weight-bold ml-auto mb-1" id="platform-fee"></h6>
                                        </div>
                                    </div>
                                    
                                    <div class="p-3 border-bottom order_tax_div" style="display:none;">
                                        <div id="order-tax">
                                        </div>
                                        <hr>
                                        <div class="d-flex align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-1">{{ trans('lang.order_total_tax') }}</h6>
                                            <h6 class="font-weight-bold mb-1 ml-auto" id="total_tax_amount"></h6>
                                        </div>
                                    </div>
                                    <div class="p-3 border-bottom used_coupon_code_div" style="display:none">
                                        <div class="d-flex align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-1">{{ trans('lang.used_coupon') }}</h6>
                                            <h6 class="font-weight-bold ml-auto mb-1" id="used_coupon_code"></h6>
                                        </div>
                                    </div>
                                    <div class="p-3 bg-white">
                                        <div class="d-flex align-items-center mb-2">
                                            <h6 class="font-weight-bold mb-1">{{ trans('lang.order_total') }}</h6>
                                            <h6 class="font-weight-bold ml-auto mb-1" id="order-total"></h6>
                                        </div>
                                        <p class="m-0 small text-muted">
                                            <br>
                                            {{ trans('lang.thank_you_for_order') }}.
                                        </p>
                                    </div>
                                </div>
                            </div>
                            @include('my_booking.partials.tasks')
                            <div class="col-md-12  mb-2 mt-2 text-center">
                                <button type="button" class=" align-items-center btn btn-danger" data-toggle="modal" data-target="#cancelBookingModal" id="cancel_btn">{{ trans('lang.cancel_booking') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</div>
</section>
<div class="modal fade" id="cancelBookingModal" tabindex="-1" role="dialog" aria-labelledby="reviewModelLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="review_modal_title">{{ trans('lang.reason') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group row">
                    <label class="col-sm-2 col-form-label">{{ trans('lang.reason') }}</label>
                    <div class="col-sm-10">
                        <input type="text" class="form-control reason" id="reason" name="reason" placeholder="{{ trans('lang.cancellation_reason') }}">
                        <div class="reason-error"></div>
                    </div>
                </div>
            </div>
            <button type="button" class="btn btn-primary add_reason_btn" data-parent="modal-body">{{ trans('lang.submit') }}</button>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')

<script type="text/javascript">
    var orderId = "<?php echo $_GET['id']; ?>";
    var providerFcmToken = '';
    var append_categories = '';
    var bookingRef = database.collection('provider_orders').where('id', "==", orderId);
    var order_total = 0;
    var adminCommision = 0;
    var providerId = '';
    var servicePriceUnit = '';
    var payment_method = '';

    $(document).ready(async function() {
        $(".dataTables_processing").show();
        inValidProviders = await getInvaidUserIds();
        getOrderDetails();
    });

    var place_image = '';
    var ref_place = database.collection('settings').doc("placeHolderImage");
    ref_place.get().then(async function(snapshots) {
        var placeHolderImage = snapshots.data();
        place_image = placeHolderImage.image;
    });

    var currentCurrency = '';
    var currencyAtRight = false;
    var decimal_degits = 0;
    var currencyData = '';
    var refCurrency = regionCurrencyRef();
    refCurrency.get().then(async function(snapshots) {
        currencyData = snapshots.docs[0].data();
        currentCurrency = currencyData.symbol;
        currencyAtRight = currencyData.symbolAtRight;
        if (currencyData.decimal_degits) {
            decimal_degits = currencyData.decimal_degits;
        }
    });
    
    var subscriptionModel = false;
    var businessModel = database.collection('settings').doc("vendor");
    businessModel.get().then(async function(snapshots) {
        var businessModelSettings = snapshots.data();
        if (businessModelSettings.hasOwnProperty('subscription_model') && businessModelSettings.subscription_model == true) {
            subscriptionModel = true;
        }
    });

    var bookingCancelledSubject = '';
    var bookingCancelleddMsg = '';
    database.collection('dynamic_notification').get().then(async function(snapshot) {
        if (snapshot.docs.length > 0) {
            snapshot.docs.map(async (listval) => {
                val = listval.data();
                if (val.type == "service_cancelled") {
                    bookingCancelledSubject = val.subject;
                    bookingCancelleddMsg = val.message;
                }
            })
        }
    });

    async function getOrderDetails() {
        bookingRef.get().then(async function(bookingSnapshots) {
            var orderDetails = bookingSnapshots.docs[0].data();
            initCustomerTasks(orderDetails);   // point 88
            await checkCommissionModel(orderDetails.sectionId);
            if (orderDetails.authorID != user_uuid) {
                window.location.href = '{{ route('login') }}';
            } else {
                var orderDate = orderDetails.scheduleDateTime.toDate().toDateString();
                var time = orderDetails.scheduleDateTime.toDate().toLocaleTimeString('en-US');
                $("#booking-date").html(orderDate + ' ' + time);
                var scheduleDate = '';
                var scheduleTime = '';
                if (orderDetails.hasOwnProperty('newScheduleDateTime') && orderDetails.newScheduleDateTime != '' && orderDetails.newScheduleDateTime != null) {
                    scheduleDate = orderDetails.newScheduleDateTime.toDate().toDateString();
                    scheduleTime = orderDetails.newScheduleDateTime.toDate().toLocaleTimeString('en-US');
                    $('#new-schedule-date').html(scheduleDate + ' ' + scheduleTime);
                    $('.new_schedule_date').show();
                }
                if (orderDetails.hasOwnProperty('otp')) {
                    $('#booking-otp').html(orderDetails.otp);
                }
                var billingName = '';
                if (orderDetails.author.hasOwnProperty('firstName')) {
                    billingName = orderDetails.author.firstName;
                }
                if (orderDetails.author.hasOwnProperty('lastName')) {
                    billingName += " " + orderDetails.author.lastName;
                }
                $("#billing_name").text(billingName);
                var billingAddressstring = '';
                /* 02#18 - see layouts/footer.blade.php for the rule. */
                $("#billing_line1").text(spideliCleanAddressPart(orderDetails.address && orderDetails.address.address));
                billingAddressstring = spideliFormatAddress(orderDetails.address, ['locality', 'landmark']);
                $("#billing_line2").text(billingAddressstring);
                payment_method = orderDetails.payment_method;
                var order_items = order_status = '';
                var order_number = orderDetails.id;
                var order_status = orderDetails.status;
                
                var booking_subtotal = booking_total = 0;
                var price = orderDetails.provider.price;
                if (orderDetails.provider.hasOwnProperty('disPrice') && orderDetails.provider.disPrice != '0') {
                    price = orderDetails.provider.disPrice;
                }
                
                order_items += '<tr>';
                order_items += '<th></th>';
                order_items += '<th class="prod-name">{{ trans('lang.service') }}</th>';
                order_items += '<th class="qunt">{{ trans('lang.quantity') }}</th>';
                order_items += '<th class="price">{{ trans('lang.price') }}</th>';
                order_items += '<th class="price text-right">{{ trans('lang.total') }}</th>';
                order_items += '</tr>';
                booking_subtotal = booking_subtotal + parseFloat(price) * parseFloat(orderDetails.quantity);
                if (currencyAtRight) {
                    servicePrice = parseFloat(price).toFixed(decimal_degits) + "" + currentCurrency;
                    products_price = booking_subtotal.toFixed(decimal_degits) + "" + currentCurrency;
                } else {
                    servicePrice = currentCurrency + "" + parseFloat(price).toFixed(decimal_degits);
                    products_price = currentCurrency + "" + booking_subtotal.toFixed(decimal_degits);
                }
                order_items += '<tr>';
                if (orderDetails.provider.photos != '' && orderDetails.provider.photos.length > 0) {
                    order_items += '<td class="ord-photo"><img alt="#" src="' + orderDetails.provider.photos[0] + '" class="img-fluid order_img rounded"></td>';
                } else {
                    order_items += '<td class="ord-photo"><img alt="#" src="' + place_image + '" class="img-fluid order_img rounded"></td>';
                }
                order_items += '<td class="prod-name">' + orderDetails.provider.title + '</td>';
                order_items += '<td class="qunt">x ' + orderDetails.quantity + '</td>';
                servicePriceUnit = orderDetails.provider.priceUnit; // do not remove it is used in update provider wallet balance
                var priceUnit = '';
                if (orderDetails.provider.priceUnit == 'Hourly') {
                    priceUnit = ' / {{ trans('lang.hour') }}';
                }
                order_items += '<td class="product_price">' + servicePrice + priceUnit + '</td>';
                order_items += '<td class="total_product_price text-right">' + products_price + '</td>';
                order_items += '</tr>';
                if (orderDetails.hasOwnProperty('discount') && orderDetails.discount != '' && orderDetails.discount != null) {
                    order_discount = orderDetails.discount;
                } else {
                    order_discount = 0;
                }
                
                booking_subtotal = parseFloat(booking_subtotal) - parseFloat(order_discount);
                
                if (orderDetails.hasOwnProperty('adminCommission') && orderDetails.adminCommission != '' && orderDetails.adminCommission != null) {
                    if (orderDetails.hasOwnProperty('adminCommissionType') && orderDetails.adminCommissionType != '' && orderDetails.adminCommissionType != null) {
                        if (orderDetails.adminCommissionType == "percentage") {
                            adminCommision = parseFloat(parseFloat(booking_subtotal) * parseFloat(orderDetails.adminCommission) / 100);
                        } else {
                            adminCommision = parseFloat(orderDetails.adminCommission);
                        }
                    }
                }

                let platformFee = parseFloat(orderDetails.platformFee || 0);
                let total_tax_amount = 0;
                let orderCombinedTax = 0;
                (orderDetails.taxSetting || []).forEach(tax => {
                    if (tax.enable) {
                        let taxAmount = 0;
                        if (tax.type === "percentage") {
                            taxAmount = (tax.tax / 100) * booking_subtotal;
                        } else {
                            taxAmount = tax.tax;
                        }
                        total_tax_amount += parseFloat(taxAmount);
                        orderCombinedTax += parseFloat(taxAmount);
                    }
                });
                if(orderCombinedTax > 0){
                    taxBreakdownGrouped.order[''] = orderCombinedTax;
                }
                
                // Platform taxes
                let extraCharges = [
                    {key: 'platform', amount: platformFee, taxes: orderDetails.platformTax || []},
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
                
                order_total = parseFloat(booking_subtotal) + platformFee + parseFloat(total_tax_amount);
                order_total_val = "";
                booking_subtotal_val = products_price;
                order_discount_val = "";
                if (currencyAtRight) {
                    order_total_val = order_total.toFixed(decimal_degits) + "" + currentCurrency;
                    order_discount_val = parseFloat(order_discount).toFixed(decimal_degits) + "" + currentCurrency;
                } else {
                    order_total_val = currentCurrency + "" + order_total.toFixed(decimal_degits);
                    order_discount_val = currentCurrency + "" + parseFloat(order_discount).toFixed(decimal_degits);
                }
                $("#booking-id").html(order_number);
                $("#booking-status").html('<span class="py-2 px-3 order_accepted">' + order_status + '<span>');
                if (order_status == 'Order Assigned') {
                    $('#cancel_btn').addClass('d-none');
                }
                $('#service-name').html(orderDetails.provider.title);
                $("#order-items").html('<table class="order-list">' + order_items + '</table>');
                $("#order-subtotal").html(booking_subtotal_val);
                $("#order-discount").html("-" + order_discount_val);
                $("#platform-fee").html(formatCurrency(platformFee,currencyData));
                if (orderDetails.hasOwnProperty('couponCode') && orderDetails.couponCode != '') {
                    $('.used_coupon_code_div').show();
                    $("#used_coupon_code").html(orderDetails.couponCode);
                }
                $("#order-total").append(order_total_val);

                var taxHtml = '';
                if(total_tax_amount > 0){
                    taxHtml += renderTaxSection('order', 'Tax on Order Total');
                    taxHtml += renderTaxSection('platform', 'Tax on Platform Fee');
                    $(".order_tax_div").show();
                    $("#total_tax_amount").html(formatCurrency(total_tax_amount,currencyData));
                    $("#order-tax").html(taxHtml);
                }

                var order_vendor = '<tr>';
                providerId = orderDetails.provider.author; // do not remove this use in update provider wallet
                var providerData = await getProviderDetails(orderDetails.provider.author);
                if (providerData != '') {
                    var proivderImage = providerData.profilePictureURL;
                    if (inValidProviders.length == 0 || !inValidProviders.includes(providerData.id)) {
                        var view_provider_detail = "{{ route('ondemand-providerdetail', ':id') }}";
                        view_provider_detail = view_provider_detail.replace(':id', providerData.id);
                    } else {
                        view_provider_detail = "javascript:void(0)";
                    }
                    if (proivderImage == '') {
                        proivderImage = place_image;
                    }
                    $('.provider-img').attr('src', proivderImage);
                    if (providerData.phoneNumber) {
                        $('#provider_phone').text(providerData.phoneNumber);
                    }
                    if (providerData.email) {
                        $('#provider_email').text(providerData.email);
                    }
                    if (orderDetails.provider.authorName) {
                        $('.provider-title').html('<a href="' + view_provider_detail + '" class="row redirecttopage" id="resturant-view">' + orderDetails.provider.authorName + '</a>');
                        spideliMarkAccount('.provider-title > a', orderDetails.provider.author, 'users', true);   // F33
                    }
                } else {
                    $('.provider-img').attr('src', place_image);
                    if (orderDetails.provider.authorName) {
                        $('.provider-title').html(orderDetails.provider.authorName);
                        spideliMarkAccount('.provider-title', orderDetails.provider.author, 'users', true);   // F33
                    }
                }
                var avgRating = 0;
                if (orderDetails.provider.author) {
                    avgRating = await getProviderAvgRating(orderDetails.provider.author);
                }
                $('.provider-rating').html('<span class="badge badge-success" style="font-weight: bold; font-size: 105%;">' + avgRating + ' <i class="feather-star"></i></span>');
                if (orderDetails.workerId != '' && orderDetails.workerId != null) {
                    $("#worker_div").show();
                    var workerData = await getWorkerDetails(orderDetails.workerId);
                    if (workerData != '') {
                        var WorkerImg = workerData.profilePictureURL;
                        if (WorkerImg == '') {
                            WorkerImg = place_image;
                        }
                        $('.worker-img').attr('src', WorkerImg);
                        $('.worker-name').html(workerData.firstName + " " + workerData.lastName);
                        if (workerData.phoneNumber) {
                            $('#worker_phone').text(workerData.phoneNumber);
                        }
                        if (workerData.email) {
                            $('#worker_email').text(workerData.email);
                        }
                        if (workerData.address) {
                            $('#worker_address').text(workerData.address);
                        }
                    } else {
                        $('.worker-img').attr('src', place_image);
                        $('.worker-name').html("{{ trans('lang.deleted_account') }}");
                        spideliMarkAccount('.worker-name', orderDetails.workerId, 'providers_workers', true);   // F33
                    }
                }
            }
            if (orderDetails.notes) {
                $("#order-note-box").show();
                $("#order-note").html(orderDetails.notes);
            }
            jQuery("#data-table_processing").hide();
        })
    }
    async function getProviderDetails(providerId) {
        var provider = '';
        await database.collection('users').where('id', "==", providerId).get().then(async function(Snapshots) {
            if (Snapshots.docs.length > 0) {
                provider = Snapshots.docs[0].data();
                providerFcmToken = provider.fcmToken;
            }
        })
        return provider;
    }
    async function getWorkerDetails(workerId) {
        var worker = '';
        await database.collection('providers_workers').where('id', "==", workerId).get().then(async function(Snapshots) {
            if (Snapshots.docs.length > 0) {
                worker = Snapshots.docs[0].data();
            }
        })
        return worker;
    }
    async function getProviderAvgRating(Id) {
        var avgRating = 0;
        await database.collection('users').where('id', "==", Id).get().then(async function(Snapshots) {
            if (Snapshots.docs.length > 0) {
                data = Snapshots.docs[0].data();
                if (data.hasOwnProperty('reviewsSum') && data.hasOwnProperty('reviewsCount') && data.reviewsCount != 0) {
                    avgRating = (data.reviewsSum / data.reviewsCount).toFixed(1);
                }
            }
        })
        return avgRating;
    }
    $('.add_reason_btn').on('click', function() {
        var reason = $('#reason').val();
        if (reason == '') {
            $('.reason-error').html('{{ trans('lang.please_enter_reason') }}');
            return false;
        }
        database.collection('provider_orders').doc(orderId).update({
            'reason': reason,
            'status': 'Order Cancelled'
        }).then(function(result) {
            $.ajax({
                type: 'POST',
                url: "{{ route('sendnotification') }}",
                data: {
                    _token: '{{ csrf_token() }}',
                    'fcm': providerFcmToken,
                    'authorName': '',
                    'subject': bookingCancelledSubject,
                    'message': bookingCancelleddMsg
                },
                success: async function(data) {
                    $('#data-table_processing').show();
                    if (servicePriceUnit != 'Hourly') {
                        if (payment_method != 'cod') {
                            await updateUserWallet(orderId);
                        }
                        await updateSubscriptionTotalOrders();
                        await updateProviderWallet(orderId);
                    } else {
                        await updateSubscriptionTotalOrders();
                        window.location.href = '{{ route('my-bookings') }}';
                    }
                }
            })
        })
    })
    async function updateSubscriptionTotalOrders() {
        var userId = providerId;
        await database.collection('users').where('id', '==', userId).get().then(async function(snapshot) {
            var userDetails = snapshot.docs[0].data();
            var subscriptionTotalOrders = userDetails.subscriptionTotalOrders;
            if (subscriptionModel || commissionModel) {
                if (parseInt(subscriptionTotalOrders) != '-1') {
                    subscriptionTotalOrders = parseInt(userDetails.subscriptionTotalOrders) + 1;
                }
                await database.collection('users').doc(userId).update({
                    'subscriptionTotalOrders': subscriptionTotalOrders
                });
            }
        });
    }
    async function updateUserWallet(orderId) {
        var userId = user_uuid;
        await database.collection('users').where('id', '==', userId).get().then(async function(snapshot) {
            var userDetails = snapshot.docs[0].data();
            var walletBalance = 0;
            if (userDetails.wallet_amount != undefined && userDetails.wallet_amount != '' && !isNaN(userDetails.wallet_amount)) {
                wallet_amount = userDetails.wallet_amount;
            }
            var newWalletAmount = wallet_amount + order_total;
            database.collection('users').doc(userId).update({
                'wallet_amount': parseFloat(newWalletAmount)
            }).then(async function(result) {
                var walletId = database.collection("tmp").doc().id;
                database.collection('wallet').doc(walletId).set({
                    'amount': parseFloat(order_total),
                    'date': firebase.firestore.FieldValue.serverTimestamp(),
                    'id': walletId,
                    'isTopUp': true,
                    'order_id': orderId,
                    'payment_method': "Wallet",
                    'payment_status': 'success',
                    'serviceType': 'ondemand-service',
                    'transactionUser': 'customer',
                    'user_id': userId,
                    'note': 'Booking Amount Refund'
                });
            });
        })
    }
    async function updateProviderWallet(orderId) {
        var userId = providerId;
        await database.collection('users').where('id', '==', userId).get().then(async function(snapshot) {
            var userDetails = snapshot.docs[0].data();
            var walletBalance = 0;
            if (userDetails.wallet_amount != undefined && userDetails.wallet_amount != '' && !isNaN(userDetails.wallet_amount)) {
                wallet_amount = userDetails.wallet_amount;
            }
            var providerAmount = parseFloat(order_total) - parseFloat(adminCommision);
            if (payment_method != 'cod') {
                var newWalletAmount = wallet_amount - providerAmount;
            } else {
                var newWalletAmount = wallet_amount - adminCommision;
            }
            database.collection('users').doc(userId).update({
                'wallet_amount': parseFloat(newWalletAmount),
            }).then(async function(result) {
                if (payment_method != 'cod') {
                    var walletId = database.collection("tmp").doc().id;
                    await database.collection('wallet').doc(walletId).set({
                        'amount': parseFloat(order_total),
                        'date': firebase.firestore.FieldValue.serverTimestamp(),
                        'id': walletId,
                        'isTopUp': false,
                        'order_id': orderId,
                        'payment_method': "Wallet",
                        'payment_status': 'success',
                        'serviceType': 'ondemand-service',
                        'transactionUser': 'provider',
                        'user_id': providerId,
                        'note': 'Order Amount debited'
                    }).then(async function(result) {
                        var walletId = database.collection("tmp").doc().id;
                        await database.collection('wallet').doc(walletId).set({
                            'amount': parseFloat(adminCommision),
                            'date': firebase.firestore.FieldValue.serverTimestamp(),
                            'id': walletId,
                            'isTopUp': true,
                            'order_id': orderId,
                            'payment_method': "Wallet",
                            'payment_status': 'success',
                            'serviceType': 'ondemand-service',
                            'transactionUser': 'provider',
                            'user_id': providerId,
                            'note': 'Admin commission refund'
                        }).then(async function(result) {
                            window.location.href = '{{ route('my-bookings') }}';
                        })
                    })
                } else {
                    var walletId = database.collection("tmp").doc().id;
                    await database.collection('wallet').doc(walletId).set({
                        'amount': parseFloat(adminCommision),
                        'date': firebase.firestore.FieldValue.serverTimestamp(),
                        'id': walletId,
                        'isTopUp': true,
                        'order_id': orderId,
                        'payment_method': "Wallet",
                        'payment_status': 'success',
                        'serviceType': 'ondemand-service',
                        'transactionUser': 'provider',
                        'user_id': providerId,
                        'note': 'Admin commission refund'
                    }).then(async function(result) {
                        window.location.href = '{{ route('my-bookings') }}';
                    })
                }
            })
        })
    }
    async function checkCommissionModel(sectionId) {
        await database.collection('sections').doc(sectionId).get().then(
            async function(snapshot) {
                if (snapshot.data().adminCommision != null && snapshot.data()
                    .adminCommision != '') {
                    if (snapshot.data().adminCommision.enable) {
                        commissionModel = true;
                    }
                }
            });
    }

    function renderTaxSection(section, labelSuffix) {
        if (!taxBreakdownGrouped[section]) return;
        var html = '';
        for (let title in taxBreakdownGrouped[section]) {
            let taxlabel = title;
            let taxAmount = parseFloat(taxBreakdownGrouped[section][title]);
            html += "<div class='d-flex align-items-center mb-2'>" +
                    "<h6 class='font-weight-bold  mb-1'>" + taxlabel + " " + labelSuffix + "</h6>" +
                    "<h6 class='font-weight-bold mb-1 ml-auto'>" + formatCurrency(taxAmount, currencyData) + "</h6>" +
                "</div>";
        }
        return html;
    }
</script>
@include('my_booking.partials.tasks_script')
@include('my_booking.partials.booking_receipt')   {{-- F66 --}}
