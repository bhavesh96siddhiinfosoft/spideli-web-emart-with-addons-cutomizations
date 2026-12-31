@include('layouts.app')
@include('layouts.header')
<div class="rentalcar-detail-page pt-5 product-detail-page mb-4">
    <div class="container position-relative">
        <div class="car-detail-inner">
            <div class="car-del-top-section">
                <div class="row" id="product-detail">
                </div>
                <div class="hidden-inputs">
                    <input type="hidden" name="vendor_id" id="vendor_id" value="">
                    <input type="hidden" name="vendor_name" id="vendor_name" class="vendor_name" value="">
                    <input type="hidden" name="vendor_location" id="vendor_location" value="">
                    <input type="hidden" name="vendor_latitude" id="vendor_latitude" value="">
                    <input type="hidden" name="vendor_longitude" id="vendor_longitude" value="">
                    <input type="hidden" name="vendor_image" id="vendor_image" value="">
                </div>
            </div>
            <div class="py-2 mb-3 rental-detailed-ratings-and-reviews mt-5">
                <div class="row">
                    <div class="rental-review col-md-8">
                        <div class="main-specification mb-3"></div>
                        <div class="review-inner">
                            <div id="customers_ratings_and_review"></div>
                            <div class="see_all_review_div" style="display:none">
                                <button class="btn btn-primary btn-block btn-sm see_all_reviews">
                                    {{trans('lang.see_all_reviews')}}
                                </button>
                            </div>
                            <p class="no_review_fount font-weight-bold"
                               style="display:none">{{trans('lang.no_review_found')}}</p>
                        </div>
                    </div>
                    <div class="col-md-4 store-info">
                        <div class="shipping-detail card p-4 mb-4">
                            <div class="shipping-details-bottom-border pb-3">
                                <img class="mr-2" src="{{url('img/Payment.png')}}" alt="">
                                <span>{{trans('lang.safe_payment')}}</span>
                            </div>
                            <div class="shipping-details-bottom-border pb-3">
                                <img class="mr-2" src="{{url('img/money.png')}}" alt="">
                                <span>{{trans('lang.return_policy')}}</span>
                            </div>
                            <div class="shipping-details-bottom-border">
                                <img class="mr-2" src="{{url('img/Genuine.png')}}" alt="">
                                <span>{{trans('lang.authentic_products')}}</span>
                            </div>
                        </div>
                        <div class="seller-info">
                            <div class="d-flex justify-content-between card p-4 mb-4">
                                <div class="row">
                                    <div class="col-12">
                                        <div class="d-flex">
                                            <div id="seller-image"></div>
                                            <div class="ml-3">
                                                <span class="vendor_name"></span>
                                                <br>
                                                <span>{{trans('lang.seller_info')}}</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-12 mt-4">
                                        <div class="row d-flex justify-content-between">
                                            <div class="col-6 ">
                                                <div class="d-flex justify-content-center align-items-center review-box">
                                                    <div class="text-center">
                                                        <span class="vendor-total-review"></span>
                                                        <br>
                                                        <span> {{trans('lang.reviews')}}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="d-flex justify-content-center align-items-center review-box">
                                                    <div class="text-center">
                                                        <span class="vendor-total-product"></span>
                                                        <br>
                                                        <span> {{trans('lang.products')}} </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-12 mt-3">
                                        <div class="visit-store">
                                            <a class="store_url btn btn-primary" href="#">
                                                <i class="fa fa-shopping-bag" aria-hidden="true"></i>
                                                <span> {{trans('lang.visit_store')}}</span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="more-from-store">
                            <div class="card p-4 mb-4">
                                <div class="more-fromd-flex justify-content-center">
                                    <h3> {{trans('lang.more_from_store')}}</h3>
                                </div>
                                <div class="vendor-products" id="vendor-products"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="py-2 mb-3 related-products mt-4" id="related_products">
            </div>
        </div>
    </div>
</div>
<style>
    /* Point 68: add-ons and the total before adding to the cart. */
    .product-addons .addon-row { display: flex; align-items: center; gap: 12px; padding: 10px 12px; margin-bottom: 8px;
        border: 1px solid #ececec; border-radius: 8px; background: #fff; transition: border-color .15s, background .15s; }
    .product-addons .addon-row.is-selected { border-color: #ff683a; background: #fff8f5; }
    .product-addons .addon-row-text { flex: 1 1 auto; min-width: 0; }
    .product-addons .addon-row-name { font-size: 14px; font-weight: 600; color: #222; line-height: 1.3; }
    .product-addons .addon-row-price { font-size: 12px; color: #777; margin-top: 2px; }
    .product-addons .addon-row-subtotal { font-size: 14px; font-weight: 600; color: #222; white-space: nowrap; }
    .product-addons .addon-row-subtotal .addon-row-calc { font-weight: 400; color: #777; }
    .product-addons .addon-stepper { flex: 0 0 auto; }
    .addtocart-summary { border: 1px solid #ececec; border-radius: 8px; padding: 12px 14px; background: #fafafa; }
    .addtocart-summary-line { display: flex; justify-content: space-between; gap: 12px; font-size: 14px; color: #555; margin-bottom: 6px; }
    .addtocart-summary-line small { color: #888; }
    .addtocart-summary-total { display: flex; justify-content: space-between; gap: 12px; padding-top: 8px; margin-top: 4px;
        border-top: 1px dashed #ddd; font-size: 17px; font-weight: 700; color: #222; }
    @media (max-width: 575px) {
        .product-addons .addon-row { flex-wrap: wrap; }
        .product-addons .addon-row-text { flex-basis: 100%; }
        .product-addons .addon-row-subtotal { margin-right: auto; }
    }
</style>
@include('layouts.footer')

<script src="{{ asset('js/geofirestore.js') }}"></script>
<script src="https://cdn.firebase.com/libs/geofire/5.0.1/geofire.min.js"></script>

<script type="text/javascript">

    var firestore = firebase.firestore();
    var id = '<?php echo $id; ?>';
    
    var productsRef = database.collection('vendor_products').doc(id);
    var geoFirestore = new GeoFirestore(firestore);
    var review_pagesize = 5;
    var review_start = null;
    var specialOfferVendor = [];
    let specialOfferForHour = [];
    var reviewAttributes = {};
    var vendorLongitude = '';
    var vendorLatitude = '';
    var isSelfDeliveryGlobally = false;
    var isSelfDeliveryByVendor = false;
    let adminCommissionSettings = localStorage.getItem('adminCommissionSettings');

    var taxScope = '';
    var relatedRadius = 10; 
    var distanceType = 'km';
    var refGlobal = database.collection('settings').doc("globalSettings");
    refGlobal.get().then(async function(
        settingSnapshots) {
        if (settingSnapshots.data()) {
            var settingData = settingSnapshots.data();
            if (settingData.isSelfDelivery) {
                isSelfDeliveryGlobally = true;
            }
            taxScope = settingData.taxScope;
        }
    });

    var taxSetting = [];

    let userCountry = getCookie('userCountryName');
    const scopes = ['delivery', 'order', 'packaging', 'platform', 'product'];
    const taxesByScope = {};
    const taxCountryCandidates = (typeof getTaxCountryCandidates === 'function')
        ? getTaxCountryCandidates(userCountry, getCookie('userCountryCode'))
        : [userCountry].filter(Boolean);

    Promise.all(taxCountryCandidates.map(c =>
        database.collection('tax').where('country', '==', c).where('enable', '==', true).where('scope', 'in', scopes).where('sectionId', '==', section_id).get()
    )).then(snapshots => {
        const seenTaxIds = new Set();
        snapshots.forEach(snapshot => {
            snapshot.forEach(doc => {
                if (!seenTaxIds.has(doc.id)) {
                    seenTaxIds.add(doc.id);
                    const tax = doc.data();
                    (taxesByScope[tax.scope] ??= []).push(tax);
                }
            });
        });
    });
    
    var platformCharge = '0';
    let platformFeeSettings = JSON.parse(localStorage.getItem('platformFeeSettings'));
    if (platformFeeSettings && platformFeeSettings.enable) {
        platformCharge = platformFeeSettings.fee;
    }

    var packagingCharge = '0';
    let packagingChargeEnable = localStorage.getItem('packagingChargeEnable') === 'true' || false;
    
    var placeholderImageRef = database.collection('settings').doc('placeHolderImage');
    var placeholderImageSrc = '';
    placeholderImageRef.get().then(async function(placeholderImageSnapshots) {
        var placeHolderImageData = placeholderImageSnapshots.data();
        placeholderImageSrc = placeHolderImageData.image;
    });

    var specialOfferRef = database.collection('settings').doc('specialDiscountOffer');
    var enableSpecialOfferAdmin = false;
    specialOfferRef.get().then(async function (snapShots) {
        var specialOfferData = snapShots.data();
        if (specialOfferData.isEnable) {
            enableSpecialOfferAdmin = specialOfferData.isEnable;
        }
    });

    var DeliveryCharge = database.collection('settings').doc('DeliveryCharge');
    var distanceType='km';
    var radiusRef=database.collection('settings').doc('DriverNearBy');
    radiusRef.get().then(async function(snapshot) {
        var radiusData=snapshot.data();
        distanceType=radiusData.distanceType;
    });

    var currencyData = '';
    var currentCurrency = '';
    var currencyAtRight = false;
    var decimal_degits = 0;

    var refCurrency = regionCurrencyRef();
    var deliveryChargemain = [];

    var ecommerce_delivery_charge = 0;
    var decimal_degits = 0;
    refCurrency.get().then(async function (snapshots) {
        currencyData = snapshots.docs[0].data();
        currentCurrency = currencyData.symbol;
        currencyAtRight = currencyData.symbolAtRight;
        loadcurrency();
        if (currencyData.decimal_degits) {
            decimal_degits = currencyData.decimal_degits;
        }
    });

    var refReviewAttributes = database.collection('review_attributes');
    refReviewAttributes.get().then(async function (snapshots) {
        if (snapshots != undefined) {
            snapshots.forEach((doc) => {
                var data = doc.data();
                reviewAttributes[data.id] = data.title;
            });
        }
    });
    
    var isProductDetails = false;
    var sectionData = '';
    var isDeliveryChargeCustomization = false;
    database.collection("sections").doc(section_id).get().then(function (sectionSnapshot) {
        if (sectionSnapshot.exists) {
            sectionData = sectionSnapshot.data();           
            isProductDetails = sectionData.is_product_details === true;
            isDeliveryChargeCustomization = (
                sectionData.is_delivery_charge_customization === true ||
                sectionData.is_delivery_charge_customization === 'true' ||
                sectionData.deliveryChargeCustomization === true ||
                sectionData.isDeliveryChargeCustomization === true
            );
            setCookie('is_delivery_charge_customization', isDeliveryChargeCustomization ? 'true' : 'false', 356);
        }
    });

    let final_price='';

    $(document).ready(async function () {

        priceData = await fetchVendorPriceData();
        final_price=priceData[id];

        getProductDetail();

        $(document).on('swipe, afterChange', '.nav-slider', function (event, slick, direction) {
            $('.main-slider').slick('slickGoTo', slick.currentSlide);
        });
        $(document).on('click', '.nav-slider .product-image', function () {
            $('.main-slider').slick('slickGoTo', $(this).data('slick-index'));
        });
        $(document).on('click', '.attribute_list .attribute-drp .attribute-selection', function () {
            var product = $(this).parent().parent().parent().data('product');
            getVariantPrice(product);
        });
        $(document).on('click', '.vendor-products .store-product', function () {
            var pid = $(this).data('product-id');
            var view_product_details = "{{ route('productdetail',':id')}}";
            view_product_details = view_product_details.replace(':id', pid);
            window.location.href = view_product_details;
        });

        $(document).on("click", '.add-to-cart', async function (event) {

            @guest
                window.location.href = '<?php echo route('login'); ?>';
            return false;
            @endguest
            
            var $elem = $(this);
            var id = $(this).attr('data-id');
            var quantity = $('input[name="quantity_' + id + '"]').val();
            if (quantity == 0) {
                Swal.fire({text: "{{trans('lang.invalid_qty')}}", icon: "error"});
                return false;
            }
            
            var price = parseFloat($('input[name="price_' + id + '"]').val()) || 0;
            var dis_price = parseFloat($('input[name="dis_price_' + id + '"]').val()) || 0;
            var item_price = (dis_price > 0) ? dis_price : price;

            var stock_quantity = $('#quantity_' + id).val();

            var delivery_charges = [];
            var delivery_charges_val = $('#delivery_charges_' + id).val();
            if (delivery_charges_val) {
                try {
                    delivery_charges = JSON.parse(delivery_charges_val);
                } catch (e) {
                    delivery_charges = [];
                }
            }

            /* The quantity break travels with the line so the cart can
             * reprice it when the quantity changes, not only now. The
             * server decides the price from these; the browser only
             * reports what the product offers. */
            var wholesale_price = $('#wholesale_price_' + id).val() || '';
            var wholesale_min_qty = $('#wholesale_min_qty_' + id).val() || '';
            var sale_type = $('#sale_type_' + id).val() || 'both';
            var wholesale_business_only = $('#wholesale_business_only_' + id).val() === '1';
            var min_order_qty = parseInt($('#min_order_qty_' + id).val() || 1) || 1;

            /* Sold in packs. The box already starts at the minimum and the
             * stepper holds the floor, so this only catches a quantity typed
             * or scripted past both - but it is the last point before the
             * request, so it is checked here too. */
            if (parseInt(quantity) < min_order_qty) {
                Swal.fire({
                    text: "{{ trans('lang.wholesale_only_minimum') }}".replace(':count', min_order_qty),
                    icon: "error"
                });
                $('input[name="quantity_' + id + '"]').val(min_order_qty);
                updateWholesaleNote(id);
                return false;
            }
            var wholesale_tiers = readWholesaleTiers(id);

            var variant_info = {};
            if ($('#variation_info_' + id).length > 0) {
                var element = $('#variation_info_' + id).find('#variant_price');
                var variant_id = element.attr('data-vid');
                var variant_sku = element.attr('data-vsku');
                var variant_img = element.attr('data-vimg');
                if (variant_img == undefined) {
                    variant_img = placeholderImageSrc;
                }
                var variant_options = $.parseJSON(element.attr('data-vinfo'));
                var variant_price = parseFloat(element.attr('data-vprice'));
                var variant_qty = parseFloat(element.attr('data-vqty'));
                if (quantity > variant_qty && variant_qty != -1) {
                    /* Two different failures used to share one message. When
                     * the option cannot make up a pack at all, "invalid stock
                     * quantity" tells the customer nothing they can act on -
                     * the quantity they see is the minimum, and lowering it is
                     * not allowed. Name the option and the shortfall instead. */
                    if (min_order_qty > 1 && variant_qty < min_order_qty) {
                        Swal.fire({
                            text: "{{ trans('lang.wholesale_variant_stock_short') }}"
                                .replace(':stock', variant_qty)
                                .replace(':count', min_order_qty),
                            icon: "error"
                        });
                        return false;
                    }

                    Swal.fire({text: "{{trans('lang.invalid_stock_qty')}}", icon: "error"});
                    return false;
                }
                variant_info['variant_id'] = variant_id;
                variant_info['variant_sku'] = variant_sku;
                variant_info['variant_options'] = variant_options;
                variant_info['variant_price'] = variant_price;
                variant_info['variant_qty'] = variant_qty;
                variant_info['variant_image'] = variant_img;

                item_price = variant_price > 0 ? variant_price : item_price;
                price = variant_price > 0 ? variant_price : price;

                /* The chosen variant's own wholesale price wins over the
                 * product's, the same way the store panel resolves it. */
                var variant_wholesale = $('#variation_info_' + id).find('#variant_price').attr('data-vwprice');
                if (variant_wholesale !== undefined && variant_wholesale !== '') {
                    wholesale_price = variant_wholesale;

                    /* The variant's figure is its TIER-ONE price, not its only
                     * one. The product's ladder keeps its quantity breaks and
                     * its steps; this shifts it to start where the variant
                     * does. See variantWholesaleTiers() in the footer. */
                    wholesale_tiers = variantWholesaleTiers(wholesale_tiers, variant_wholesale);
                }
                
            } else {
                if (stock_quantity != undefined && stock_quantity != -1 && parseInt(quantity) > parseInt(
                        stock_quantity)) {
                    Swal.fire({
                        text: "{{ trans('lang.invalid_stock_qty') }}",
                        icon: "error"
                    });
                    return false;
                }
            }

            /* Point 68: [{name, quantity}] - the server prices each one from the
             * product. extra / extra_price still go along for older code. */
            var addons = readAddonQuantities(id);
            var extra = addons.map(function (a) { return a.name; });
            var qtyForExtras = parseInt(quantity) || 0;
            var extra_price = qtyForExtras > 0 ? addonsSubtotal(id) / qtyForExtras : 0;

            var category_id = $('input[name="category_id_' + id + '"]').val();
            var vendor_id = $('input[name="vendor_id"]').val();
            var vendor_name = $('input[name="vendor_name"]').val();
            var vendor_latitude = $('input[name="vendor_latitude"]').val();
            var vendor_longitude = $('input[name="vendor_longitude"]').val();
            setCookie('vendor_longitude', vendor_longitude, 365);
            setCookie('vendor_latitude', vendor_latitude, 365);
            if (isDeliveryChargeCustomization) {
                setCookie('is_delivery_charge_customization', 'true', 356);
                setCookie('ecommerce_delivery_charge', '', -1);
                setCookie('deliveryChargemain', '', -1);
            } else {
                setCookie('is_delivery_charge_customization', 'false', 356);
                if (getCookie('service_type') == "Ecommerce Service") {
                    await database.collection('sections').doc(section_id).get().then(async function (deliveryChargeSnapshots) {
                        var ecommerce_delivery_charge_data = deliveryChargeSnapshots.data();
                        ecommerce_delivery_charge = ecommerce_delivery_charge_data.delivery_charge;
                    });
                    setCookie('ecommerce_delivery_charge', ecommerce_delivery_charge, 356);
                }
                setCookie('deliveryChargemain', JSON.stringify(deliveryChargemain), 356);
            }
            var vendor_location = $('input[name="vendor_location"]').val();
            var vendor_image = $('input[name="vendor_image"]').val();
            var delivery_option = $('input[name="delivery_option"]').val();
            var name = $('input[name="name_' + id + '"]').val();
            var veg = $('input[name="veg_' + id + '"]').val();
            var image = $('input[name="image_' + id + '"]').val();
                image = image ? image : placeholderImageSrc;

            const payload = {
                _token: '<?php echo csrf_token(); ?>',
                vendor_id,
                extra,
                addons: JSON.stringify(addons),
                id,
                quantity,
                stock_quantity,
                name,
                price,
                dis_price,
                image,
                extra_price,
                item_price,
                vendor_location,
                vendor_name,
                vendor_image,
                veg,
                taxSetting,
                taxScope,
                taxesByScope,
                packagingCharge,
                packagingChargeEnable,
                platformCharge,
                currencyData,
                vendor_latitude,
                vendor_longitude,
                variant_info,
                category_id,
                wholesale_price,
                wholesale_min_qty,
                wholesale_tiers,
                sale_type,
                wholesale_business_only,
                specialOfferForHour,
                decimal_degits,
                distanceType,
                delivery_charges: delivery_charges,
                is_delivery_charge_customization: isDeliveryChargeCustomization,
                isSelfDelivery: (isSelfDeliveryByVendor && isSelfDeliveryGlobally) ? true : false,
            };

            $.ajax({
                type: 'POST',
                url: "<?php echo route('add-to-cart'); ?>",
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify(payload),
                success: function (data) {
                    /* The cart controller refuses a wholesale-only product for
                     * a customer with no approved business account. Without
                     * this the refusal - which carries no html - would blank
                     * the cart panel and still say "added to cart". */
                    if (data && data.status === false) {
                        Swal.fire({ text: data.message || "{{ trans('lang.wholesale_business_only') }}", icon: "error" });
                        return;
                    }

                    $('#cart_list').html(data.html);
                    loadcurrency();
                    $('#close_' + id).trigger("click");
                    if ($elem.hasClass('booknow')) {
                        window.location.href = '<?php echo route('checkout'); ?>';
                    } else {
                        Swal.fire({text: "{{trans('lang.added_tocart')}}", icon: "success"});
                    }
                }
            });
        });

        $(document).on("click", '.remove_item', function (event) {
            var id = $(this).attr('data-id');
            var vendor_id = $(this).attr('data-vendor');
            $.ajax({
                type: 'POST',
                url: "<?php echo route('remove-from-cart'); ?>",
                data: {_token: '<?php echo csrf_token() ?>', vendor_id: vendor_id, id: id},
                success: function (data) {
                    data = JSON.parse(data);
                    $('#cart_list').html(data.html);
                    loadcurrency();
                }
            });
        });
        
        $(document).on("click", '.count-number-input-cart', function (event) {
            var id = $(this).attr('data-id');
            var vendor_id = $(this).attr('data-vendor');
            var quantity = $('.count_number_' + id).val();
            $.ajax({
                type: 'POST',
                url: "<?php echo route('change-quantity-cart'); ?>",
                data: {
                    _token: '<?php echo csrf_token() ?>',
                    vendor_id: vendor_id,
                    id: id,
                    quantity: quantity,
                    specialOfferForHour: specialOfferForHour
                },
                success: function (data) {
                    data = JSON.parse(data);
                    $('#cart_list').html(data.html);
                    loadcurrency();
                }
            });
        });
        $(document).on("click", '#apply-coupon-code', function (event) {
            var coupon_code = $("#coupon_code").val();
            var vendor_id = $('input[name="vendor_id"]').val();
            var endOfToday = new Date();
            var couponCodeRef = database.collection('coupons').where('code', "==", coupon_code).where('isEnabled', "==", true).where('expiresAt', ">=", endOfToday);
            couponCodeRef.get().then(async function (couponSnapshots) {
                if (couponSnapshots.docs && couponSnapshots.docs.length) {
                    var coupondata = couponSnapshots.docs[0].data();
                    if (coupondata.vendorID != undefined && coupondata.vendorID != '') {
                        if (coupondata.vendorID == vendor_id) {
                            discount = coupondata.discount;
                            coupon_id = coupondata.id;
                            discountType = coupondata.discountType;
                            $.ajax({
                                type: 'POST',
                                url: "<?php echo route('apply-coupon'); ?>",
                                data: {
                                    _token: '<?php echo csrf_token() ?>',
                                    coupon_code: coupon_code,
                                    discount: discount,
                                    discountType: discountType,
                                    coupon_id: coupondata.id,
                                    specialOfferForHour: specialOfferForHour
                                },
                                success: function (data) {
                                    data = JSON.parse(data);
                                    $('#cart_list').html(data.html);
                                    loadcurrency();
                                }
                            });
                        } else {
                            Swal.fire({text: "{{trans('lang.coupon_not_valid')}}", icon: "error"});
                            $("#coupon_code").val('');
                        }
                    } else {
                        discount = coupondata.discount;
                        discountType = coupondata.discountType;
                        $.ajax({
                            type: 'POST',
                            url: "<?php echo route('apply-coupon'); ?>",
                            data: {
                                _token: '<?php echo csrf_token() ?>',
                                coupon_code: coupon_code,
                                discount: discount,
                                discountType: discountType,
                                coupon_id: coupondata.id,
                                specialOfferForHour: specialOfferForHour
                            },
                            success: function (data) {
                                data = JSON.parse(data);
                                $('#cart_list').html(data.html);
                                loadcurrency();
                            }
                        });
                    }
                } else {
                    Swal.fire({text: "{{trans('lang.coupon_not_valid')}}", icon: "error"});
                    $("#coupon_code").val('');
                }
            });
        });
        $(document).on("click", '#Other_tip', function (event) {
            $("#tip_amount").val('');
            $("#add_tip_box").show();
        });
        $(document).on("click", '.this_tip', function (event) {
            var this_tip = $(this).val();
            var data = $(this);
            $("#tip_amount").val(this_tip);
            $("#add_tip_box").hide();
            if ((data).is('.tip_checked')) {
                data.removeClass('tip_checked');
                $(this).prop('checked', false);
                tipAmountChange('minus');
            } else {
                $(this).addClass('tip_checked');
                tipAmountChange('plus');
            }
        });
    });

    function tipAmountChange(type = "plus") {
        var this_tip = $("#tip_amount").val();
        $.ajax({
            type: 'POST',
            url: "<?php echo route('order-tip-add'); ?>",
            data: {_token: '<?php echo csrf_token() ?>', tip: this_tip, type: type},
            success: function (data) {
                data = JSON.parse(data);
                $('#cart_list').html(data.html);
                loadcurrency();
            }
        });
    }

    /* The store writes this with an editor, so it is HTML on purpose - a
     * price table is the point of the field, and escaping it would leave the
     * customer reading tags.
     *
     * It is still content typed in another panel, so anything that could run
     * in the customer's browser is taken out first: script and frame tags, and
     * every on* handler and javascript: URL. A store account must not be able
     * to run code on a customer.
     *
     * Parsing into a detached element does not execute anything by itself,
     * which is what makes stripping before insertion safe rather than too
     * late. */
    function safeWholesaleDetails(html) {
        if (!html) {
            return '';
        }

        var holder = document.createElement('div');
        holder.innerHTML = html;

        holder.querySelectorAll('script, iframe, object, embed, link, style, form')
            .forEach(function (node) { node.remove(); });

        holder.querySelectorAll('*').forEach(function (node) {
            Array.prototype.slice.call(node.attributes).forEach(function (attr) {
                var name = attr.name.toLowerCase();
                var value = String(attr.value || '');
                if (name.indexOf('on') === 0 ||
                    ((name === 'href' || name === 'src' || name === 'xlink:href') &&
                        /^\s*javascript:/i.test(value))) {
                    node.removeAttribute(attr.name);
                }
            });
        });

        /* Only whitespace once the tags are gone is nothing worth a heading. */
        return holder.textContent.trim() === '' && holder.querySelectorAll('img, table').length === 0
            ? ''
            : holder.innerHTML;
    }

    /* The price to show for one size of a wholesale-only product: that size's
     * ENTRY tier, with a line saying what it is.
     *
     * Returns the retail price it was given for anything else, so the ordinary
     * path is untouched - a product sold at retail as well as wholesale really
     * can be bought at its retail price, and that is the honest headline. */
    function variantWholesaleHeadline(vendorProduct, variantId, retailFormatted) {
        if (!final_price
            || !final_price.wholesaleEnabled
            || final_price.saleType !== 'wholesale'
            || !final_price.wholesale_variants) {
            return retailFormatted;
        }

        var entry = parseFloat(final_price.wholesale_variants[variantId]);

        if (isNaN(entry) || entry <= 0) {
            return retailFormatted;
        }

        return getProductFormattedPrice(entry) +
            '<small class="d-block text-muted">' +
            "{{ trans('lang.wholesale_per_unit_from') }}"
                .replace(':count', minimumOrderQuantity(final_price)) +
            '</small>';
    }

    /* The stock of the variant the customer has chosen, -1 for unlimited.
     *
     * -1 is also the answer when the product has no variants, or when none has
     * been chosen yet: in both cases there is no per-variant limit to apply and
     * the existing product-level checks still run. */
    function selectedVariantStock(id) {
        var element = $('#variation_info_' + id).find('#variant_price');

        if (element.length === 0) {
            return -1;
        }

        var stock = parseFloat(element.attr('data-vqty'));

        return isNaN(stock) ? -1 : stock;
    }

    /* The tier list this page put on the hidden input, back as an array.
     * Returns an empty list rather than throwing when there is nothing there,
     * which is the normal case for a product with no wholesale pricing. */
    function readWholesaleTiers(id) {
        var raw = $('#wholesale_tiers_' + id).val() || '';

        if (raw === '') {
            return [];
        }

        try {
            var tiers = JSON.parse(decodeURIComponent(raw));
            return Array.isArray(tiers) ? tiers : [];
        } catch (e) {
            console.error('wholesale tiers could not be read', e);
            return [];
        }
    }

    /* The wholesale note under the quantity box.
     *
     * A badge that never changes announces an offer the page then appears not
     * to honour: the customer sets the quantity to the minimum and the price
     * above does not move, so the tier looks like decoration until the cart.
     * This says where the customer actually stands - which tier they are on,
     * and what the next one up would cost them.
     *
     * The price the CART will charge is still decided on the server; this only
     * reports it, and it reports it with the same rule - see
     * wholesaleTierFor() in the footer.
     *
     * The retail price is passed in so a tier that a discount has already
     * undercut is not advertised. The customer pays the lower of the two, and
     * the note must not promise otherwise. */
    function updateWholesaleNote(id) {
        var holder = $('#wholesale_note_' + id);
        if (holder.length === 0) {
            return;
        }

        var tiers = readWholesaleTiers(id);

        /* A chosen variant shifts the ladder to start at its own figure rather
         * than replacing it. Same resolution as the cart, so the note and the
         * price charged cannot disagree. */
        var variantPrice = $('#variation_info_' + id).find('#variant_price').attr('data-vwprice');
        if (variantPrice !== undefined && variantPrice !== '') {
            tiers = variantWholesaleTiers(tiers, variantPrice);
        }

        if (tiers.length === 0) {
            holder.html('');
            return;
        }

        var quantity = parseInt($('input[name="quantity_' + id + '"]').val() || 0) || 0;

        /* What the line would cost per unit without any tier - the discounted
         * price when there is one, otherwise the plain price. */
        var price = parseFloat($('input[name="price_' + id + '"]').val()) || 0;
        var disPrice = parseFloat($('input[name="dis_price_' + id + '"]').val()) || 0;
        var retail = disPrice > 0 ? disPrice : price;

        var variantRetail = parseFloat($('#variation_info_' + id).find('#variant_price').attr('data-vprice'));
        if (!isNaN(variantRetail) && variantRetail > 0) {
            retail = variantRetail;
        }

        var applied = wholesaleTierFor(tiers, quantity, retail);
        var next = nextWholesaleTier(tiers, quantity);

        var html = '';

        /* Sold in packs - said plainly, because the quantity box silently
         * starting at ten is otherwise just odd. */
        var minimum = parseInt($('#min_order_qty_' + id).val() || 1) || 1;

        /* THE OPTION THE CUSTOMER PICKED CANNOT MAKE UP A PACK.
         *
         * A wholesale-only product opens its quantity box at the entry tier.
         * If the chosen size has less than that left, every route out is a
         * dead end - the box cannot go lower and the stock cannot go higher -
         * and add-to-cart would have failed with "invalid stock quantity",
         * which says nothing about why.
         *
         * Say which option is short and by how much, and shut the buttons
         * rather than letting them press on into an error. */
        var variantStock = selectedVariantStock(id);
        var buttons = $(".add-to-cart[data-id='" + id + "']");

        if (minimum > 1 && variantStock !== -1 && variantStock < minimum) {
            holder.html('<span class="badge badge-danger p-2">' +
                "{{ trans('lang.wholesale_variant_stock_short') }}"
                    .replace(':stock', variantStock)
                    .replace(':count', minimum) +
                '</span>');
            buttons.prop('disabled', true).addClass('disabled');
            return;
        }

        buttons.prop('disabled', false).removeClass('disabled');

        if (minimum > 1) {
            html += '<span class="badge badge-dark p-2">' +
                "{{ trans('lang.wholesale_only_minimum') }}".replace(':count', minimum) +
                '</span> ';
        }

        if (applied) {
            html += '<span class="badge badge-success p-2">' +
                "{{ trans('lang.wholesale_applied_each') }}"
                    .replace(':price', getProductFormattedPrice(parseFloat(applied.price))) +
                '</span>';
        }

        /* The step up, whether or not a tier is already running - a customer on
         * the 15 tier should still be told what 100 would cost. Skipped when
         * the next tier is not actually cheaper than what they pay now. */
        /* A tier the chosen option cannot physically reach is not an offer.
         * Sixty left in this size and a tier at 150 - saying "add 90 more"
         * invites the customer into a stock error. */
        if (next && variantStock !== -1 && next.minQty > variantStock) {
            next = null;
        }

        if (next && (!applied || parseFloat(next.price) < parseFloat(applied.price))) {
            var remaining = next.minQty - quantity;
            html += (html === '' ? '' : ' ') +
                '<span class="badge badge-info p-2">' +
                "{{ trans('lang.wholesale') }}" + ' ' +
                getProductFormattedPrice(parseFloat(next.price)) + ' ' +
                "{{ trans('lang.wholesale_from_units') }}".replace(':count', next.minQty) +
                ' &middot; ' +
                "{{ trans('lang.wholesale_add_more') }}".replace(':count', remaining) +
                '</span>';
        }

        holder.html(html);
    }

    /* ---- Point 68: add-on steppers and the add-to-cart total ---------- */

    /* The quantities this product's cart line already holds, by lower-cased
     * name, so the steppers open where the customer left them. A legacy line
     * charged each add-on once per product unit: it opens at that. */
    <?php
    $pageCartAddonLines = [];
    foreach ((array)($cart['item'] ?? []) as $cartVendorLines) {
        foreach ((array)$cartVendorLines as $cartLineKey => $cartLine) {
            $pageCartAddonLines[(string)$cartLineKey] = [
                'addons' => $cartLine['addons'] ?? null,
                'extra' => $cartLine['extra'] ?? [],
                'quantity' => $cartLine['quantity'] ?? 0,
            ];
        }
    }
    ?>
    var pageCartAddonLines = <?php echo json_encode((object)$pageCartAddonLines, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function cartAddonQuantities(productId) {
        var line = pageCartAddonLines[productId];
        if (!line) {
            Object.keys(pageCartAddonLines).some(function (key) {
                if (key.indexOf(productId + 'PV') === 0) {
                    line = pageCartAddonLines[key];
                    return true;
                }
                return false;
            });
        }
        var out = {};
        if (!line) {
            return out;
        }
        lineAddonRows(Array.isArray(line.addons) ? line : { extras: line.extra, quantity: line.quantity }).forEach(function (r) {
            out[r.name.toLowerCase()] = r.quantity;
        });
        return out;
    }

    function readAddonQuantities(id) {
        var list = [];
        $('#addons_' + id + ' .addon-row').each(function () {
            var qty = parseInt($(this).find('.addon-qty').val(), 10) || 0;
            if (qty > 0) {
                list.push({ name: $(this).attr('data-name'), quantity: qty, price: parseFloat($(this).attr('data-price')) || 0 });
            }
        });
        return list;
    }

    function addonsSubtotal(id) {
        return readAddonQuantities(id).reduce(function (s, a) { return s + a.price * a.quantity; }, 0);
    }

    /* The product's unit price at the quantity in the box - the variant's when
     * one is chosen, the wholesale tier's when the quantity reaches one (the
     * same rule as the note above and the cart). */
    function productUnitPriceNow(id, quantity) {
        var price = parseFloat($('input[name="price_' + id + '"]').val()) || 0;
        var disPrice = parseFloat($('input[name="dis_price_' + id + '"]').val()) || 0;
        var retail = disPrice > 0 ? disPrice : price;
        var variantRetail = parseFloat($('#variation_info_' + id).find('#variant_price').attr('data-vprice'));
        if (!isNaN(variantRetail) && variantRetail > 0) {
            retail = variantRetail;
        }
        if (typeof readWholesaleTiers === 'function') {
            var tiers = readWholesaleTiers(id);
            var variantPrice = $('#variation_info_' + id).find('#variant_price').attr('data-vwprice');
            if (variantPrice !== undefined && variantPrice !== '' && typeof variantWholesaleTiers === 'function') {
                tiers = variantWholesaleTiers(tiers, variantPrice);
            }
            var applied = wholesaleTierFor(tiers, quantity, retail);
            if (applied) {
                return parseFloat(applied.price) || retail;
            }
        }
        return retail;
    }

    function refreshAddToCartTotal(id) {
        if (!id) {
            return;
        }
        $('#addons_' + id + ' .addon-row').each(function () {
            var qty = parseInt($(this).find('.addon-qty').val(), 10) || 0;
            var unit = parseFloat($(this).attr('data-price')) || 0;
            $(this).toggleClass('is-selected', qty > 0);
            /* "1 × ₹80.50 = ₹80.50": the working in grey, the line total in bold. */
            var $sub = $(this).find('.addon-row-subtotal').empty();
            if (qty > 0) {
                $sub.append($('<span class="addon-row-calc"></span>').text(qty + ' × ' + getProductFormattedPrice(unit) + ' = '))
                    .append($('<span></span>').text(getProductFormattedPrice(unit * qty)));
            }
        });
        var quantity = parseInt($('input[name="quantity_' + id + '"]').val() || 0) || 0;
        var unit = productUnitPriceNow(id, quantity);
        var addons = addonsSubtotal(id);
        $('#addtocart_item_qty_' + id).text(quantity + ' \u00d7 ' + getProductFormattedPrice(unit));
        $('#addtocart_item_amount_' + id).text(getProductFormattedPrice(unit * quantity));
        $('#addtocart_addons_amount_' + id).text(getProductFormattedPrice(addons));
        $('#addtocart_addons_line_' + id).toggle(addons > 0);
        $('#addtocart_total_' + id).text(getProductFormattedPrice(unit * quantity + addons));
    }

    /* Not inside .quantity: siddhi.js steps every .quantity input, and the
     * product's quantity must never move with an add-on's. */
    $(document).on('click', '.addon-stepper .addon-inc, .addon-stepper .addon-dec', function () {
        var input = $(this).closest('.addon-stepper').find('.addon-qty');
        var qty = parseInt(input.val(), 10) || 0;
        qty = $(this).hasClass('addon-inc') ? qty + 1 : Math.max(0, qty - 1);
        input.val(qty);
        refreshAddToCartTotal($('.add-to-cart').first().attr('data-id'));
    });

    $(document).on('input', '.addon-stepper .addon-qty', function () {
        var clean = String($(this).val()).replace(/[^0-9]/g, '');
        if (clean !== $(this).val()) {
            $(this).val(clean);
        }
        refreshAddToCartTotal($('.add-to-cart').first().attr('data-id'));
    });

    $(document).on('blur', '.addon-stepper .addon-qty', function () {
        $(this).val(Math.max(0, parseInt($(this).val(), 10) || 0));
        refreshAddToCartTotal($('.add-to-cart').first().attr('data-id'));
    });

    /* The product's quantity, a variant or anything else on the page that
     * moves the price: the total is redrawn after the page's own handler. */
    $(document).on('click change keyup', '#product-detail', function () {
        setTimeout(function () {
            refreshAddToCartTotal($('.add-to-cart').first().attr('data-id'));
        }, 0);
    });

    /* The stepper lives in siddhi.js and writes the new value on click, so the
     * floor is held and the note refreshed after that handler has run rather
     * than before it. */
    $(document).on('click', '.quantity .inc, .quantity .dec', function () {
        var id = $('.add-to-cart').first().attr('data-id');
        if (!id) {
            return;
        }

        setTimeout(function () {
            holdMinimumOrderQuantity(id);
            updateWholesaleNote(id);
        }, 0);
    });

    /* A wholesale-only line cannot be stepped below its minimum. The customer
     * is not stuck with it - they simply never had the option of buying five
     * of something sold in tens, which is the store's decision, not ours. */
    function holdMinimumOrderQuantity(id) {
        var input = $('input[name="quantity_' + id + '"]');
        if (input.length === 0) {
            return;
        }

        var minimum = parseInt(input.attr('data-minqty') || 1) || 1;
        if ((parseInt(input.val() || 0) || 0) < minimum) {
            input.val(minimum);
        }
    }

    $(document).on('change keyup', '.quantity input.count-number-input', function () {
        var id = $('.add-to-cart').first().attr('data-id');
        if (id) {
            updateWholesaleNote(id);
        }
    });

    /* Typed rather than stepped - corrected when the customer leaves the box,
     * not while they are still typing, or deleting a digit would fight them. */
    $(document).on('blur', '.quantity input.count-number-input', function () {
        var id = $('.add-to-cart').first().attr('data-id');
        if (id) {
            holdMinimumOrderQuantity(id);
            updateWholesaleNote(id);
        }
    });

    function getProductDetail() {
        jQuery("#overlay").show();
        productsRef.get().then(async function (snapshots) {
            if (snapshots != undefined) {
                var html = '';
                html = await buildHTML(snapshots);
                jQuery("#overlay").hide();
                if (html != '') {
                    var append_list = document.getElementById('product-detail');
                    append_list.innerHTML = html;
                    /* The note starts at the quantity the box starts at. */
                    updateWholesaleNote(snapshots.id);
                    refreshAddToCartTotal(snapshots.id);
                    jQuery("#overlay").hide();

                    const vendorProduct = snapshots.data();
                    if (vendorProduct && vendorProduct.vendorID) {
                        await getVendorDetails(vendorProduct.vendorID);   // This will now update .vendor_name correctly
                    }

                    slickCarousel();
                }
            }
        });
    }

    function loadcurrency() {
        if (currencyAtRight) {
            jQuery('.currency-symbol-left').hide();
            jQuery('.currency-symbol-right').show();
            jQuery('.currency-symbol-right').text(currentCurrency);
        } else {
            jQuery('.currency-symbol-left').show();
            jQuery('.currency-symbol-right').hide();
            jQuery('.currency-symbol-left').text(currentCurrency);
        }
    }

    async function getVendorDetails(vendorID) {
        var vendorDetailsRef = database.collection('vendors').where('id', "==", vendorID);
        DeliveryCharge.get().then(async function (deliveryChargeSnapshots) {
            deliveryChargemain = deliveryChargeSnapshots.data();
        });
        var sectionName = getCookie('service_type');
        vendorSnapshots = await vendorDetailsRef.get();/*.then(async function (vendorSnapshots) {*/
            var vendorDetails = vendorSnapshots.docs[0].data();   
             
            /* The store's own rate only while the section's commission applies
               (which the global switch decides - see sectionCommissionEffective
               in the footer). The stored setting is text: it used to be
               compared as text, so the section's rate never applied here. */
            var sectionCommissionNow = null;
            try {
                sectionCommissionNow = JSON.parse(localStorage.getItem('adminCommissionSettings') || 'null');
            } catch (e) {
                sectionCommissionNow = null;
            }
            adminCommissionSettings = (sectionCommissionNow && sectionCommissionNow.enable === true)
                ? (vendorDetails.adminCommission || sectionCommissionNow)
                : sectionCommissionNow;
         
            if(packagingChargeEnable){
                packagingCharge = vendorDetails.packagingCharge ?? '0';
            }
            if (vendorDetails.hasOwnProperty('isSelfDelivery') && vendorDetails.isSelfDelivery) {
                isSelfDeliveryByVendor = true;
            }
            var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            var currentdate = new Date();
            var currentDay = days[currentdate.getDay()];
            if (sectionName == 'Multivendor Delivery Service') {
                if (vendorDetails.hasOwnProperty('workingHours')) {
                    for (i = 0; i < vendorDetails.workingHours.length; i++) {
                        if (vendorDetails.workingHours[i]['day'] == currentDay) {
                            if (vendorDetails.workingHours[i]['timeslot'].length != 0) {
                                $('.quantity').show();
                                $('.addtocart').show();
                                $('#variant_qty').show();
                                $('.not-available').hide();
                            } else {
                                $('.quantity').hide();
                                $('.addtocart').hide();
                                $('#variant_qty').hide();
                                $('.not-available').show();
                            }
                        }
                    }
                } else {
                    $('.quantity').hide();
                    $('.addtocart').hide();
                    $('#variant_qty').hide();
                    $('.not-available').show();
                }
            }
            $("#vendor_id").val(vendorDetails.id);
            $("#vendor_name").val(vendorDetails.title);
            $("#vendor_location").val(vendorDetails.location);
            $("#vendor_latitude").val(vendorDetails.latitude);
            $("#vendor_longitude").val(vendorDetails.longitude);
            $("#vendor_image").val(vendorDetails.photo);
            var view_vendor_details = "{{ route('vendor',':id')}}";
            view_vendor_details = view_vendor_details.replace(':id', vendorID);
            if (vendorDetails.photo != null && vendorDetails.photo != "") {
                photo = vendorDetails.photo;
            } else {
                photo = placeholderImageSrc;
            }
            if (vendorDetails.hasOwnProperty('reviewsCount') && vendorDetails.reviewsCount != '') {
                reviewsCount = vendorDetails.reviewsCount;
            } else {
                reviewsCount = 0;
            }
            $("#seller-image").html('<a href="' + view_vendor_details + '"><img style="height: 65px; width: 65px; border-radius: 50%" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'"></a>');
            $(".vendor_name").html('<a href="' + view_vendor_details + '">' + vendorDetails.title + '</a>');
            $("#vendor_name").html('<a href="' + view_vendor_details + '">' + vendorDetails.title + '</a>');   // ← Add this line
            $("#vendor_name_loading").html('<a href="' + view_vendor_details + '">' + vendorDetails.title + '</a>'); // safety
            $(".store_url").attr("href", view_vendor_details);
            $(".vendor-total-review").text(reviewsCount);
            try {
                if (deliveryChargemain.vendor_can_modify) {
                    if (vendorDetails.deliveryCharge) {
                        if (vendorDetails.deliveryCharge.delivery_charges_per_km && vendorDetails.deliveryCharge.minimum_delivery_charges && vendorDetails.deliveryCharge.minimum_delivery_charges_within_km) {
                            deliveryChargemain = vendorDetails.deliveryCharge;
                        }
                    }
                }
            } catch (error) {
            }
            if (vendorDetails.hasOwnProperty('specialDiscount')) {
                specialOfferVendor = vendorDetails.specialDiscount;
            }
            var enableSpecialOfferVendor = false;
            if (vendorDetails.hasOwnProperty('specialDiscountEnable') && vendorDetails.specialDiscountEnable == true) {
                enableSpecialOfferVendor = true;
            }
            var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            var currentdate = new Date();
            var currentDay = days[currentdate.getDay()];
            var currentTime = currentdate.getHours() + ":" + currentdate.getMinutes();
            if (enableSpecialOfferAdmin && enableSpecialOfferVendor) {
                if (specialOfferVendor.length != 0) {
                    for (i = 0; i < specialOfferVendor.length; i++) {
                        if (specialOfferVendor[i]['day'] == currentDay) {
                            if (specialOfferVendor[i]['timeslot'].length > 0) {
                                for (j = 0; j < specialOfferVendor[i]['timeslot'].length; j++) {
                                    if (currentTime >= specialOfferVendor[i]['timeslot'][j]['from'] && currentTime <= specialOfferVendor[i]['timeslot'][j]['to']) {
                                        if (specialOfferVendor[i]['timeslot'][j]['discount_type'] == 'delivery') {
                                            specialOfferForHour = [];
                                            specialOfferForHour.push(specialOfferVendor[i]['timeslot'][j]);
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
            setCookie('specialOfferForHourMain', JSON.stringify(specialOfferForHour), 365);
        // })
    }

    function getVendorProducts(vendorID) {
        database.collection('vendor_products').where("vendorID", "==", vendorID).where("publish", "==", true).orderBy('createdAt','asc').get().then(async function (snapshots) {
            var total = snapshots.docs.length;
            $(".vendor-total-product").text(total);
        });
        database.collection('vendor_products').where("vendorID", "==", vendorID).where("publish", "==", true).where('id', "!=", id).orderBy("id").orderBy('createdAt','asc').limit(5).get().then(async function (snapshots) {
            var html = '';
            html = await buildVendorProductsHTML(snapshots);
            if (html != '') {
                var append_list = document.getElementById('vendor-products');
                append_list.innerHTML = html;
            }
        });
    }

    async function buildVendorProductsHTML(snapshots) {
        var html = '';
        if (snapshots.docs.length > 0) {
            var alldata = [];
          await Promise.all(snapshots.docs.map(async (listval) => {
                var datas = listval.data();
                datas.id = listval.id;
                inValidProductIds=await getUserItemLimit(datas.vendorID); 
                    if(inValidProductIds.length === 0 || !inValidProductIds.includes(datas.id)) { 
                      alldata.push(datas);                      
                    }   
              
            }));
            alldata.forEach((listval) => {
                var val = listval;
                var vendor_id_single = val.id;
                var view_vendor_details = "{{ route('productdetail',':id')}}";
                view_vendor_details = view_vendor_details.replace(':id', vendor_id_single);
                var rating = 0;
                var reviewsCount = 0;
                if (val.hasOwnProperty('reviewsSum') && val.reviewsSum != 0 && val.hasOwnProperty('reviewsCount') && val.reviewsCount != 0) {
                    rating = (val.reviewsSum / val.reviewsCount);
                    rating = Math.round(rating * 10) / 10;
                    reviewsCount = val.reviewsCount;
                }
                if (val.photo) {
                    photo = val.photo;
                } else {
                    photo = placeholderImageSrc;
                }
                var OtherProductPrice=priceData[val.id];
                if(val.hasOwnProperty('disPrice') && val.disPrice != '' && val.disPrice != '0' && val.item_attribute == null) {
                    var or_price = getProductFormattedPrice(parseFloat(OtherProductPrice.price));
                    var dis_price = getProductFormattedPrice(parseFloat(OtherProductPrice.dis_price));
                } else {
                    if (val.item_attribute != null && val.item_attribute != "" && val.item_attribute.attributes.length > 0 && val.item_attribute.variants.length > 0) {
                        var variants_prices = [];
                        var variants = val.item_attribute.variants;
                        for(variant of variants){
                            variants_prices.push(variant.variant_price);
                        }
                        var min_price = Math.min.apply(Math,variants_prices);
                        var max_price = Math.max.apply(Math,variants_prices);
                        if(min_price != max_price){
                            var or_price = getProductFormattedPrice(parseFloat(OtherProductPrice.min)) + " - "+getProductFormattedPrice(parseFloat(OtherProductPrice.max));
                        }else{
                            var or_price = getProductFormattedPrice(parseFloat(OtherProductPrice.max));    
                        }
                    }else{
                        var or_price = getProductFormattedPrice(parseFloat(OtherProductPrice.price));
                    }
                }
                html = html + '<div class="store-product" data-product-id="' + vendor_id_single + '">';
                html = html + '<div class="product-content">';
                html = html + '<div class="store-image">';
                html = html + '<img src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" >';
                html = html + '</div>';
                html = html + '<div class="product-detail">';
                html = html + '<div class="basic">';
                html = html + '<div class="product-name">';
                html = html + '<span class="flash-product-title">' + val.name + '</span>';
                html = html + '</div>';
                html = html + '<div class="product-review">';
                html = html + '<span class="badge badge-success">' + rating + ' <i class="feather-star"></i></span>';
                html = html + '<label class="badge-style2">&nbsp;(' + reviewsCount + ')</label>';
                html = html + '</div>';
                html = html + '<div class="strike-price">';
                if (dis_price && or_price) {
                    html = html + '<strike>' + or_price + '</strike>';
                    html = html + '<div class="product-price">' + dis_price + '</div>';
                } else {
                    html = html + '<div class="product-price">' + or_price + '</div>';
                }
                html = html + '</div>';
                html = html + '</div>';
                html = html + '</div>';
                html = html + '</div>';
                html = html + '</div>';
                html = html + '</div>';
            });
        } else {
            html = html + "<p class='font-weight-bold'>{{trans('lang.no_items')}}</p>";
        }
        return html;
    }

    function getUsersReviews(vendorProduct, limit) {
        var vendorRatings = database.collection('items_review').where('productId', "==", vendorProduct.id);
        if (limit && review_pagesize) {
            var reviewHTML = '';
            vendorRatings.limit(review_pagesize).get().then(async function (snapshots) {
                review_start = snapshots.docs[snapshots.docs.length - 1];
                if (snapshots.docs.length > 3) {
                    $(".see_all_review_div").show();
                }
                if (snapshots.docs.length == 0) {
                    $(".no_review_fount").show();
                }
                reviewHTML = buildRatingsAndReviewsHTML(vendorProduct, snapshots);
                if (reviewHTML != '') {
                    jQuery("#customers_ratings_and_review").append(reviewHTML);
                }
            });
        } else if (review_start) {
            vendorRatings.startAfter(review_start).limit(review_pagesize).get().then(async function (snapshots) {
                review_start = snapshots.docs[snapshots.docs.length - 1];
                reviewHTML = buildRatingsAndReviewsHTML(vendorProduct, snapshots);
                if (reviewHTML != '') {
                    jQuery("#customers_ratings_and_review").append(reviewHTML);
                }
            });
        }
        if (vendorProduct.product_specification != null && vendorProduct.product_specification != "" && !$.isEmptyObject(vendorProduct.product_specification)) {
            var html = '';
            html = html + '<div class="specification mt-3">';
            var label_specification = "{{trans('lang.specification')}}";
            html += '<h3>' + label_specification + '</h3>';
            html = html + '<div class="row">';
            $.each(vendorProduct.product_specification, function (key, value) {
                html = html + '<div class="col-md-12 prospe-info-box pb-3 border-bottom mb-3">';
                html = html + '<div class="prospe-info-box-list d-flex align-items-center">';
                html = html + '<span>' + key + '</span>';
                html = html + '<label>' + value + '</label>';
                html = html + '</div>';
                html = html + '</div>';
            });
            html = html + '</div>';
            html = html + '</div>';
            jQuery(".main-specification").append(html);
        }
    }

    function buildRatingsAndReviewsHTML(vendorProduct, reviewsSnapshots) {
        var reviewhtml = '<h3>{{trans("lang.customer_reviews")}}</h3>';
        var rating = 0;
        var reviewsCount = 0;
        if (vendorProduct.hasOwnProperty('reviewsSum') && vendorProduct.reviewsSum != 0 && vendorProduct.hasOwnProperty('reviewsCount') && vendorProduct.reviewsCount != 0) {
            rating = (vendorProduct.reviewsSum / vendorProduct.reviewsCount);
            rating = Math.round(rating * 10) / 10;
            reviewsCount = vendorProduct.reviewsCount;
            reviewhtml = reviewhtml + '<div class="overall-rating mb-4">';
            reviewhtml = reviewhtml + '<span class="badge badge-success">' + rating + ' <i class="feather-star"></i></span>';
            if (reviewsCount == 1) {
                reviewhtml = reviewhtml + '<span class="count">' + reviewsCount + ' {{trans("lang.review")}}</span>';
            } else {
                reviewhtml = reviewhtml + '<span class="count">' + reviewsCount + ' {{trans("lang.reviews")}}</span>';
            }
            reviewhtml = reviewhtml + '</div>';
        }
        if (vendorProduct.hasOwnProperty('reviewAttributes') && vendorProduct.reviewAttributes != null) {
            reviewhtml += '<div class="attribute-ratings feature-rating mb-4">';
            var label_feature = "{{trans('lang.byfeature')}}";
            reviewhtml += '<h3 class="mb-2">' + label_feature + '</h3>';
            reviewhtml += '<div class="media-body">';
            $.each(vendorProduct.reviewAttributes, function (aid, data) {
                var rating = (data.reviewsSum / data.reviewsCount);
                rating = Math.round(rating * 10) / 10;
                var reviewsCount = data.reviewsCount;
                var at_id = aid;
                var at_title = reviewAttributes[aid];
                var at_value = rating;
                reviewhtml += '<div class="feature-reviews-members-header d-flex mb-3">';
                reviewhtml += '<h6 class="mb-0">' + at_title + '</h6>';
                reviewhtml = reviewhtml + '<div class="rating-info ml-auto d-flex">';
                reviewhtml = reviewhtml + '<div class="star-rating">';
                if (rating > 1) {
                    reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
                } else {
                    reviewhtml = reviewhtml + '<i class="feather-star"></i>';
                }
                if (rating > 2 || rating > 1.5) {
                    reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
                } else {
                    reviewhtml = reviewhtml + '<i class="feather-star"></i>';
                }
                if (rating > 3 || rating > 2.5) {
                    reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
                } else {
                    reviewhtml = reviewhtml + '<i class="feather-star"></i>';
                }
                if (rating > 4 || rating > 3.5) {
                    reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
                } else {
                    reviewhtml = reviewhtml + '<i class="feather-star"></i>';
                }
                if (rating > 5 || rating > 4.5) {
                    reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
                } else {
                    reviewhtml = reviewhtml + '<i class="feather-star"></i>';
                }
                reviewhtml += '</div>';
                reviewhtml += '<div class="count-rating ml-2">';
                reviewhtml += '<span class="count">' + rating + '</span>';
                reviewhtml += '</div>';
                reviewhtml += '</div>';
                reviewhtml += '</div>';
            });
            reviewhtml += '</div>';
            reviewhtml += '</div>';
        }
        var allreviewdata = [];
        reviewsSnapshots.docs.forEach((listval) => {
            var reviewDatas = listval.data();
            reviewDatas.id = listval.id;
            allreviewdata.push(reviewDatas);
        });
        reviewhtml += '<div class="user-ratings">';
        allreviewdata.forEach((listval) => {
            var val = listval;
            var rating = val.rating;
            reviewhtml = reviewhtml + '<div class="reviews-members py-3 border mb-3"><div class="media">';
            if (val.profile == '' || val.profile.indexOf('firebasestorage.googleapis.com') == -1) {
                reviewhtml = reviewhtml + '<a href="javascript:void(0);"><img alt="#" src="' + placeholderImageSrc + '" class="mr-3 rounded-pill"></a>';
            } else {
                try {
                    reviewhtml = reviewhtml + '<a href="javascript:void(0);"><img alt="#" src="' + val.profile + '" class="mr-3 rounded-pill"></a>';
                } catch (err) {
                    reviewhtml = reviewhtml + '<a href="javascript:void(0);"><img alt="#" src="' + placeholderImageSrc + '" class="mr-3 rounded-pill"></a>';
                }
            }
            reviewhtml = reviewhtml + '<div class="media-body d-flex"><div class="reviews-members-header"><h6 class="mb-0"><a class="text-dark" href="javascript:void(0);" data-spideli-account="users/' + encodeURIComponent(val.CustomerId || '') + '">' + val.uname + '</a></h6><div class="star-rating"><div class="d-inline-block" style="font-size: 14px;">';
            if (rating > 1) {
                reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
            } else {
                reviewhtml = reviewhtml + '<i class="feather-star"></i>';
            }
            if (rating < 2 && rating >= 1.5) {
                reviewhtml = reviewhtml + '<i class="fa fa-star-half-full" style="color: #cc3838"></i>';
            } else if (rating > 2) {
                reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
            } else {
                reviewhtml = reviewhtml + '<i class="feather-star"></i>';
            }
            if (rating < 3 && rating >= 2.5) {
                reviewhtml = reviewhtml + '<i class="fa fa-star-half-full" style="color: #cc3838"></i>';
            } else if (rating > 3) {
                reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
            } else {
                reviewhtml = reviewhtml + '<i class="feather-star"></i>';
            }
            if (rating < 4 && rating >= 3.5) {
                reviewhtml = reviewhtml + '<i class="fa fa-star-half-full" style="color: #cc3838"></i>';
            } else if (rating > 4) {
                reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
            } else {
                reviewhtml = reviewhtml + '<i class="feather-star"></i>';
            }
            if (rating < 5 && rating >= 4.5) {
                reviewhtml = reviewhtml + '<i class="fa fa-star-half-full "style="color: #cc3838"></i>';
            } else if (rating > 5) {
                reviewhtml = reviewhtml + '<i class="feather-star text-warning"></i>';
            } else {
                reviewhtml = reviewhtml + '<i class="feather-star"></i>';
            }
            reviewhtml = reviewhtml + '</div></div>';
            reviewhtml = reviewhtml + '</div>';
            reviewhtml = reviewhtml + '<div class="review-date ml-auto">';
            if (val.createdAt != null && val.createdAt != "") {
                var review_date = val.createdAt.toDate().toLocaleDateString('en', {
                    year: "numeric",
                    month: "short",
                    day: "numeric"
                });
                reviewhtml = reviewhtml + '<span>' + review_date + '</span>';
            }
            reviewhtml = reviewhtml + '</div>';
            var photos = '';
            if (val.photos.length > 0) {
                photos += '<div class="photos"><ul>';
                $.each(val.photos, function (key, img) {
                    photos += '<li><img src="' + img + '" width="100"></li>';
                });
                photos += '</ul></div>';
            }
            reviewhtml = reviewhtml + '</div></div><div class="reviews-members-body w-100"><p class="mb-2">' + val.comment + '</p>' + photos + '</div></div>';
        });
        reviewhtml += '</div>';
        return reviewhtml;
    }

    /* Add to favorite code starts */
    function checkFavoriteProduct(productID) {
        if (user_uuid != undefined) {
            var user_id = user_uuid;
        } else {
            var user_id = '';
        }
        database.collection('favorite_item').where('product_id', '==', productID).where('user_id', '==', user_id).get().then(async function (favoriteItemsnapshots) {
            if (favoriteItemsnapshots.docs.length > 0) {
                $('.addToFavorite').html('<i class="font-weight-bold fa fa-heart" style="color:red"></i>');
            } else {
                $('.addToFavorite').html('<i class="font-weight-bold feather-heart" ></i>');
            }
        });
    }

    $(document).on("click", "a[name='loginAlert']", function (e) {
        Swal.fire({text: "{{trans('lang.login_to_add_favorite')}}", icon: "error"});
    });
    $(document).on("click", "a[name='addToFavorite']", function (e) {
        var section_id = "<?php echo @$_COOKIE['section_id'] ?>";
        if (section_id != undefined) {
            var section_id = section_id;
        } else {
            var section_id = '';
        }
        var user_id = user_uuid;
        var store_id = this.id;
        var product_id = '<?php echo $id; ?>';
        database.collection('favorite_item').where('product_id', '==', product_id).where('user_id', '==', user_id).get().then(async function (favoriteItemsnapshots) {
            if (favoriteItemsnapshots.docs.length > 0) {
                var id = favoriteItemsnapshots.docs[0].id;
                database.collection('favorite_item').doc(id).delete().then(function () {
                    $('.addToFavorite').html('<i class="font-weight-bold feather-heart" ></i>');
                });
            } else {
                var id = "<?php echo uniqid(); ?>";
                database.collection('favorite_item').doc(id).set({
                    'store_id': store_id,
                    'section_id': section_id,
                    'user_id': user_id,
                    'product_id': product_id,
                    'id': id
                }).then(function (result) {
                    $('.addToFavorite').html('<i class="font-weight-bold fa fa-heart" style="color:red"></i>');
                });
            }
        });
    });

    /* Add to favorite code Ends */
    async function buildHTML(snapshots) {
        var vendorProduct = snapshots.data();

        /* A WHOLESALE-ONLY PRODUCT IS NOT FOR THIS CUSTOMER. It is filtered
         * out of every listing, but a direct link, a bookmark or a shared URL
         * reaches this page anyway, so the page has to refuse on its own.
         *
         * Nothing else on the screen is drawn - no price, no quantity box, no
         * add-to-cart - because the whole of it describes a sale that cannot
         * happen. The customer is told why and pointed at the application,
         * which is the one useful thing to say to someone who wants the
         * product. */
        await businessAccountReady;

        if (hiddenWholesaleOnlyProduct(vendorProduct)) {
            /* RETURNED, not injected - the caller owns the container and runs
             * its own cleanup after this. */
            return '<div class="col-12"><div class="p-5 rounded shadow-sm bg-white text-center">' +
                '<i class="fa fa-briefcase h3 text-muted mb-3 d-block"></i>' +
                '<h5 class="font-weight-bold mb-2">' + "{{ trans('lang.wholesale_business_only_title') }}" + '</h5>' +
                '<p class="text-muted mb-4">' + "{{ trans('lang.wholesale_business_only') }}" + '</p>' +
                '<a href="{{ route('business_account') }}" class="btn btn-primary">' +
                "{{ trans('lang.business_account_title') }}" + '</a>' +
                '</div></div>';
        }

        if (vendorProduct != undefined) {
            var vendorID = vendorProduct.vendorID;
            var productID = vendorProduct.id;
            taxSetting = vendorProduct.taxSetting;
            checkFavoriteProduct(productID);
            await getVendorDetails(vendorID);
            getVendorProducts(vendorID);
            getUsersReviews(vendorProduct, true);
            getRelatedProducts(vendorProduct);
            if (vendorProduct.brandID) {
                getBrandData(vendorProduct.brandID);
            }
           
            var html = '';
            if (vendorProduct.photo != null && vendorProduct.photo != "") {
                photo = vendorProduct.photo;
            } else {
                photo = placeholderImageSrc;
            }
            
            var view_product_details = "{{ route('productdetail',':id')}}";
            view_product_details = view_product_details.replace(':id', 'id=' + vendorProduct.id);
            
            html = html + '<div class="col-md-6 rent-cardet-left">';
            if (vendorProduct.photos != null && vendorProduct.photos.length > 0) {
                html = html + '<div class="main-slider">';
                vendorProduct.photos.forEach((photo) => {
                    html = html + '<div class="product-image">';
                    html = html + '<img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="img-fluid item-img w-100">';
                    html = html + '</div>';
                });
                html = html + '</div>';
                html = html + '<div class="nav-slider">';
                vendorProduct.photos.forEach((photo) => {
                    html = html + '<div class="product-image">';
                    html = html + '<img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="img-fluid item-img w-100">';
                    html = html + '</div>';
                });
                html = html + '</div>';
            } else {
                html = html + '<div class="product-image">';
                html = html + '<img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="img-fluid item-img w-100">';
                html = html + '</div>';
            }
             
            html = html + '</div>';
            html = html + '<div class="col-md-6 rent-cardet-right">';
            html = html + '<div class="carrent-det-rg-inner">';
            html = html + '<div class="car-det-head mb-3">';
            html = html + '<div class="d-flex">';
            html = html + '<div class="car-det-title">';
            html = html + '<h2>' + vendorProduct.name + '</h2>';
            var rating = 0;
            var reviewsCount = 0;
            if (vendorProduct.hasOwnProperty('reviewsSum') && vendorProduct.reviewsSum != 0 && vendorProduct.hasOwnProperty('reviewsCount') && vendorProduct.reviewsCount != 0) {
                rating = (vendorProduct.reviewsSum / vendorProduct.reviewsCount);
                rating = Math.round(rating * 10) / 10;
                reviewsCount = vendorProduct.reviewsCount;
            }
            html = html + '<div class="rating star position-relative mt-2">';
            html = html + '<span class="badge badge-success">' + rating + ' <i class="feather-star"></i></span>';
            if (reviewsCount == 1) {
                html = html + '<span class="count">' + reviewsCount + ' {{trans("lang.review")}}</span>';
            } else {
                html = html + '<span class="count">' + reviewsCount + ' {{trans("lang.reviews")}}</span>';
            }
            <?php if (Auth::check()){ ?>
                html = html + '<a  name="addToFavorite" id="' + vendorID + '" class="count addToFavorite" href="javascript:void(0)"><i  class="font-weight-bold feather-heart"></i></a>';
            <?php }else{ ?>
                html = html + '<a  name="loginAlert" class="loginAlert count" href="javascript:void(0)"><i  class="font-weight-bold feather-heart"></i></a>';
            <?php } ?>
                html = html + '</div>';
            html = html + '</div>';
            html = html + '<div class="car-det-price ml-auto">';
            if (vendorProduct.item_attribute != null && vendorProduct.item_attribute != "" && vendorProduct.item_attribute.attributes.length > 0 && vendorProduct.item_attribute.variants.length > 0) {
                html = html + '<span class="price">';
                html = html + '<div class="variation_info" id="variation_info_' + vendorProduct.id + '">';
                html = html + '<span id="variant_price"></span>';
                html = html + '<span id="variant_qty"></span>';
                html = html + '</div>';
                html = html + '</span>';
            } else {
                /* SOLD ONLY IN WHOLESALE QUANTITIES: show what a buyer actually
                 * pays first, not a retail price nobody can reach.
                 *
                 * This product cannot be bought singly - the quantity box opens
                 * at the entry tier - so the retail figure at the top of the
                 * page was advertising a price no customer could ever pay. The
                 * kurti read Rs. 1,509 while the cheapest real purchase was ten
                 * pieces at Rs. 959 each. */
                var wholesale_headline = wholesaleHeadlinePrice(final_price);

                if (wholesale_headline !== '') {
                    html = html + '<span class="price">' + wholesale_headline +
                        '<small class="d-block text-muted">' +
                        "{{ trans('lang.wholesale_per_unit_from') }}"
                            .replace(':count', minimumOrderQuantity(final_price)) +
                        '</small></span>';
                } else if (vendorProduct.hasOwnProperty('disPrice') && vendorProduct.disPrice != '' && vendorProduct.disPrice != '0' && vendorProduct.item_attribute == null) {
                    var or_price = getProductFormattedPrice(parseFloat(final_price.price));
				    var dis_price = getProductFormattedPrice(parseFloat(final_price.dis_price));
                    html = html + '<span class="price">' + dis_price + '  <s>' + or_price + '</s></span>';
                } else {
                    if (vendorProduct.item_attribute != null && vendorProduct.item_attribute != "" && vendorProduct.item_attribute.attributes.length > 0 && vendorProduct.item_attribute.variants.length > 0) {
                        var variants_prices = [];
                        var variants = vendorProduct.item_attribute.variants;
                        for(variant of variants){
                            variants_prices.push(variant.variant_price);
                        }
                        var min_price = Math.min.apply(Math,variants_prices);
                        var max_price = Math.max.apply(Math,variants_prices);
                        if(min_price != max_price){
                            var or_price = getProductFormattedPrice(parseFloat(final_price.min)) + " - "+getProductFormattedPrice(parseFloat(final_price.max));
                        }else{
                            var or_price = getProductFormattedPrice(parseFloat(final_price.max));    
                        }
                    }else{
                        var or_price = getProductFormattedPrice(parseFloat(final_price.price));
                    }
                    html = html + '<span class="price">' + or_price + '</span>';
                }
                if (vendorProduct.hasOwnProperty('quantity')) {
                    if (vendorProduct.quantity == -1) {
                        html = html + '<span id="variant_qty">{{trans("lang.qty_left")}}: {{trans("lang.unlimited")}}</span>';
                    } else {
                        html = html + '<span id="variant_qty">{{trans("lang.qty_left")}}: ' + vendorProduct.quantity + '</span>';
                    }
                }
            }
            html = html + '</div>';
            html = html + '</div>';
            html = html + '</div>';
            if (vendorProduct.brandID) {
                html = html + '<div class="brand mt-2 mb-3">';
                html = html + '<h3>{{trans("lang.brand")}} <span class="brand_name"></span></h3>';
                html = html + '</div>';
                database.collection('brands').doc(vendorProduct.brandID).get().then((result) => {
                    var brand_name = result.exists ? result.data().title : '';
                    if (brand_name) {
                        var view_brand_products = "{{ route('productlist',[':type',':id'])}}";
                        view_brand_products = view_brand_products.replace(':type', 'brand');
                        view_brand_products = view_brand_products.replace(':id', vendorProduct.brandID);
                        $(".brand_name").html(' | <a href="' + view_brand_products + '">' + brand_name + '</a>');
                    }
                });
            }

            html = html + '<div class="store mt-2 mb-3">';
            
            html = html + '<h3>{{trans("lang.store")}} | <span class="vendor_name" id="vendor_name_loading">' + 
              (vendorProduct.vendorName || vendorProduct.vendor_title || 'Loading...') + 
              '</span></h3>';
            html = html + '</div>';
            html = html + '<div class="description mt-2 mb-3">';
            html = html + '<p>' + vendorProduct.description + '</p>';
            html = html + '</div>';

            /* Whatever the store wants a bulk buyer to know - a price table,
             * minimum order terms, packaging notes. Only written when the
             * product has a wholesale tier, and only shown when it says
             * something. */
            if (vendorProduct.wholesaleEnabled === true) {
                var wholesaleDetails = safeWholesaleDetails(vendorProduct.wholesaleDetails);
                if (wholesaleDetails !== '') {
                    html = html + '<div class="wholesale-details mt-2 mb-3">';
                    html = html + '<h3>{{ trans('lang.wholesale_details') }}</h3>';
                    html = html + '<div class="wholesale-details-body">' + wholesaleDetails + '</div>';
                    html = html + '</div>';
                }
            }

            if (isProductDetails) {
                html = html + '<div class="row quantity-row"><div class="col-6 grams mt-1 mb-1">';
                html = html + '<h3>{{ trans('lang.grams') }} : <span class="gram quantity-count">' + vendorProduct
                    .grams + '</span></h3>';
                html = html + '</div>';
                html = html + '<div class="col-6 calories mt-1 mb-1">';
                html = html + '<h3>{{ trans('lang.calories') }} : <span class="calories quantity-count">' +
                    vendorProduct.calories + '</span></h3>';
                html = html + '</div></div>';
                html = html + '<div class="row quantity-row"><div class="col-6 proteins mt-1 mb-1">';
                html = html + '<h3>{{ trans('lang.proteins') }} : <span class="proteins quantity-count">' +
                    vendorProduct.proteins + '</span></h3>';
                html = html + '</div>';
                html = html + '<div class="col-6 fats mt-1 mb-1">';
                html = html + '<h3>{{ trans('lang.fats') }} : <span class="fats quantity-count">' + vendorProduct
                    .fats + '</span></h3>';
                html = html + '</div></div>';
            }
            if (vendorProduct.item_attribute != null && vendorProduct.item_attribute != "" && vendorProduct.item_attribute.attributes.length > 0 && vendorProduct.item_attribute.variants.length > 0) {
                var attributes = vendorProduct.item_attribute.attributes;
                var variants = vendorProduct.item_attribute.variants;
                vendorProduct.product_specification = encodeURIComponent(vendorProduct.product_specification);
                html = html + '<div class="attributes mt-2 mb-0">';
                html = html + '<div class="v-boxariants">';
                html = html + '<div class="attribute_list" id="attribute-list-' + vendorProduct.id + '" data-pid="' + vendorProduct.id + '" data-product="' + btoa(JSON.stringify(vendorProduct)) + '"></div>';
                html = html + '</div>';
                html = html + '</div>';
               
                setTimeout(() => {
                    getVariantsHtml(vendorProduct, attributes, variants);
                }, 1500);
            }           
          
            if (vendorProduct.hasOwnProperty('addOnsPrice') && vendorProduct.addOnsPrice.length > 0) {

                /* Point 68: every add-on has its OWN quantity - a stepper from 0
                 * (0 = not chosen), independent of the product's quantity.
                 *
                 * Its price goes through the same commission as the product's
                 * own price (footer processVendorData): the store's own rate,
                 * else the section's, only while the section's commission is
                 * on. A free add-on stays free. The cart prices it again on the
                 * server from the product; this is what the customer sees. */
                var addonCommission = null;
                if (adminCommissionSettings && adminCommissionSettings.enable === true) {
                    addonCommission = adminCommissionSettings;
                    try {
                        var addonVendorSnap = await database.collection('vendors').doc(vendorProduct.vendorID).get();
                        if (addonVendorSnap.exists && addonVendorSnap.data().adminCommission) {
                            addonCommission = addonVendorSnap.data().adminCommission;
                        }
                    } catch (addonVendorError) {
                        console.error('store commission could not be read', addonVendorError);
                    }
                }
                var prefill = cartAddonQuantities(vendorProduct.id);

                html = html + '<div class="addons product-addons mt-2 mb-3" id="addons_' + vendorProduct.id + '">';
                html += '<h3 class="font-weight-bold">{{trans('lang.addons')}}</h3>';

                vendorProduct.addOnsPrice.forEach((product_price, index) => {
                    var title = String(vendorProduct.addOnsTitle[index] || '').trim();
                    if (title === '') {
                        return;
                    }
                    var PRICE = parseFloat(product_price) || 0;
                    var FINAL_ADDON_PRICE = 0;
                    if (PRICE > 0) {
                        FINAL_ADDON_PRICE = PRICE;
                        if (addonCommission) {
                            let commission = parseFloat(addonCommission.commission) || 0;
                            if (addonCommission.type === "fixed") {
                                FINAL_ADDON_PRICE = PRICE + commission;
                            } else if (addonCommission.type === "percentage") {
                                FINAL_ADDON_PRICE = PRICE + (PRICE * commission / 100);
                            }
                        }
                        FINAL_ADDON_PRICE = parseFloat(FINAL_ADDON_PRICE.toFixed(2));
                    }
                    var startQty = prefill[title.toLowerCase()] || 0;

                    html += '<div class="addon-row" data-name="' + lineAddonEscape(title) + '" data-price="' + FINAL_ADDON_PRICE + '">';
                    html += '<div class="addon-row-text"><div class="addon-row-name">' + lineAddonEscape(title) + '</div>';
                    html += '<div class="addon-row-price">+' + getProductFormattedPrice(FINAL_ADDON_PRICE) + ' {{ trans('lang.addon_each') }}</div></div>';
                    html += '<span class="addon-row-subtotal"></span>';
                    html += '<span class="count-number addon-stepper">';
                    html += '<button type="button" class="btn-sm btn btn-outline-secondary addon-dec"><i class="feather-minus"></i></button>';
                    html += '<input class="count-number-input addon-qty" type="text" inputmode="numeric" value="' + startQty + '">';
                    html += '<button type="button" class="btn-sm btn btn-outline-secondary addon-inc"><i class="feather-plus"></i></button>';
                    html += '</span></div>';
                });

                html = html + '</div>';
            }

            /* A wholesale-only product is not sold singly, so the box starts
             * at the minimum rather than at one and rejecting the customer
             * after they have chosen. Worked out here because the box is
             * drawn before the wholesale block below. */
            var sale_type = final_price.saleType || 'both';
            var wholesale_business_only = final_price.wholesaleBusinessOnly === true ? '1' : '0';
            var min_order_qty = minimumOrderQuantity(final_price);

            html = html + '<div class="quantity mt-2 mb-3">';
            html += '<div class="d-flex align-items-center product-item-box">';
            var label_qty = "{{trans('lang.quantity')}}";
            html += '<h3 class="m-0">' + label_qty + '</h3>';
            html += '<div class="ml-auto">';
            html += '<span class="count-number">';
            html += '<button type="button" class="btn-sm left dec btn btn-outline-secondary food_count_decrese"><i class="feather-minus"></i></button>';
            html += '<input class="count-number-input" name="quantity_' + vendorProduct.id + '" type="text" data-minqty="' + min_order_qty + '" value="' + min_order_qty + '">';
            html += '<button type="button" class="btn-sm right inc btn btn-outline-secondary"><i class="feather-plus"></i></button>';
            html += '</span>';
            html += '</div>';
            html += '</div>';
            html = html + '</div>';

            var main_price = final_price.price || 0;
            var dis_price = final_price.dis_price || 0;

            /* The wholesale tier, already carrying the admin commission -
             * see processVendorData(). A product with variants shows the
             * cheapest tier, matching how the card shows a price range; the
             * exact one is picked when a variant is chosen. */
            var wholesale_price = '';
            var wholesale_min_qty = '';
            if (final_price.wholesaleEnabled && final_price.wholesaleMinQty > 0) {
                wholesale_min_qty = final_price.wholesaleMinQty;
                if (final_price.wholesale_variants) {
                    var tiers = Object.values(final_price.wholesale_variants)
                        .filter(function (v) { return v !== null && !isNaN(v); });
                    if (tiers.length > 0) {
                        wholesale_price = Math.min.apply(null, tiers);
                    }
                } else if (final_price.wholesale_price !== null && final_price.wholesale_price !== undefined) {
                    wholesale_price = final_price.wholesale_price;
                }
                if (wholesale_price === '') {
                    wholesale_min_qty = '';
                }
            }

            /* The full tier list travels with the line so the cart can price
             * 500 units differently from 15. Encoded because it goes into an
             * attribute inside a string of HTML being concatenated here. */
            var wholesale_tiers = '';
            if (wholesale_price !== ''
                && Array.isArray(final_price.wholesale_tiers)
                && final_price.wholesale_tiers.length > 0) {
                wholesale_tiers = encodeURIComponent(JSON.stringify(final_price.wholesale_tiers));
            }
            if (
                vendorProduct.item_attribute &&
                vendorProduct.item_attribute.attributes &&
                vendorProduct.item_attribute.attributes.length > 0 &&
                vendorProduct.item_attribute.variants &&
                vendorProduct.item_attribute.variants.length > 0
            ) {
                main_price = 0;
                dis_price = 0;
            }

            /* Shown before the customer commits to a quantity. A tier the
             * customer only meets at checkout is not an offer. */
            if (wholesale_price !== '') {
                html += '<div class="product-wholesale mb-2" id="wholesale_note_' + vendorProduct.id + '"></div>';
            }

            /* Point 68: product unit x quantity + each add-on's own subtotal,
             * shown line by line above the buttons. */
            html += '<div class="addtocart-summary mt-2">';
            html += '<div class="addtocart-summary-line"><span>' + lineAddonEscape(vendorProduct.name) + ' <small id="addtocart_item_qty_' + vendorProduct.id + '"></small></span><span id="addtocart_item_amount_' + vendorProduct.id + '"></span></div>';
            html += '<div class="addtocart-summary-line" id="addtocart_addons_line_' + vendorProduct.id + '" style="display:none"><span>{{ trans('lang.addons') }}</span><span id="addtocart_addons_amount_' + vendorProduct.id + '"></span></div>';
            html += '<div class="addtocart-summary-total"><span>{{ trans('lang.addtocart_total') }}</span><span id="addtocart_total_' + vendorProduct.id + '"></span></div>';
            html += '</div>';
            html = html + '<div class="addtocart mt-2 mb-3">';
            html += "<button data-id='" + String(vendorProduct.id) + "' type='button' class='add-to-cart btn btn-primary btn-lg btn-block' >{{trans('lang.add_to_cart')}}</button>";
            html += '<input type="hidden" name="name_' + vendorProduct.id + '" id="name_' + vendorProduct.id + '" value="' + vendorProduct.name + '">';
            html += '<input type="hidden" id="price_' + vendorProduct.id + '" name="price_' + vendorProduct.id + '" value="' + main_price + '">';
            html += '<input type="hidden" id="dis_price_' + vendorProduct.id + '" name="dis_price_' + vendorProduct.id + '" value="' + dis_price + '">';
            html += '<input type="hidden" id="quantity_' + vendorProduct.id + '" name="quantity_' + vendorProduct.id + '" value="' + vendorProduct.quantity + '">';
            html += '<input type="hidden" id="image_' + vendorProduct.id + '" name="image_' + vendorProduct.id + '" value="' + vendorProduct.photo + '">';
            html += '<input type="hidden" id="veg_' + vendorProduct.id + '" name="veg_' + vendorProduct.id + '" value="' + vendorProduct.veg + '">';
            html += '<input type="hidden" id="category_id_' + vendorProduct.id + '" name="category_id_' + vendorProduct.id + '" value="' + vendorProduct.categoryID + '">';
            html += '<input type="hidden" id="wholesale_price_' + vendorProduct.id + '" value="' + wholesale_price + '">';
            html += '<input type="hidden" id="wholesale_min_qty_' + vendorProduct.id + '" value="' + wholesale_min_qty + '">';
            html += '<input type="hidden" id="wholesale_tiers_' + vendorProduct.id + '" value="' + wholesale_tiers + '">';
            html += '<input type="hidden" id="sale_type_' + vendorProduct.id + '" value="' + sale_type + '">';
            html += '<input type="hidden" id="wholesale_business_only_' + vendorProduct.id + '" value="' + wholesale_business_only + '">';
            html += '<input type="hidden" id="min_order_qty_' + vendorProduct.id + '" value="' + min_order_qty + '">';
            var product_delivery_charges = vendorProduct.delivery_charges || vendorProduct.deliveryCharges || [];
            html += '<input type="hidden" id="delivery_charges_' + vendorProduct.id + '" value=\'' + JSON.stringify(product_delivery_charges) + '\'>';
            html += "<button data-id='" + String(vendorProduct.id) + "' type='button' class='add-to-cart btn btn-primary btn-lg btn-block booknow' >{{trans('lang.book_now')}}</button>";
            html = html + '<div class="description mt-2 mb-3">';
            html = html + '</div>';
            html = html + '</div>';
            html = html + '<div class="not-available mt-5" style="display:none"><p class="text-center font-weight-bold h5">{{trans("lang.currently_not_available")}}</p></div>';
            return html;
        }
    }

    function getBrandData(brandID) {
        database.collection('brands').doc(brandID).get().then((result) => {
            return result.exists ? result.data() : null;
        });
    }
   
    async function getRelatedProducts(vendorProduct) {
        try {
            var html = '';
            
            var currentVendorLat = parseFloat($('#vendor_latitude').val());
            var currentVendorLng = parseFloat($('#vendor_longitude').val());
            var takeawayOption = '{{ Session::get('takeawayOption') }}';
            var takeawayOptionVal = takeawayOption === 'true' ? true : false ;
            
            
            if (!currentVendorLat || !currentVendorLng || isNaN(currentVendorLat) || isNaN(currentVendorLng)) {
                console.log('Vendor coordinates not available');
                $('#related_products').html('<p class="text-muted">Vendor location not available to find nearby products.</p>');
                return;
            }
            
            await getRadiusSettings();
            
            var vendorsRef = geoFirestore.collection('vendors')
                .near({
                    center: new firebase.firestore.GeoPoint(currentVendorLat, currentVendorLng),
                    radius: relatedRadius
                })
                .where('section_id', '==', section_id)
                .where('zoneId', '==', user_zone_id);
            
            const vendorsSnapshot = await vendorsRef.get();
            const vendorIds = vendorsSnapshot.docs.filter(doc => doc.data().isActive !== false).map(doc => doc.id);   // F106: not the inactive stores
            
            
            if (vendorIds.length === 0) {
                let message = 'No related products found' ;
                $('#related_products').html('<h3>{{trans("lang.related_products")}}</h3><div class="row"><p class="text-muted">' + message + '</p></div>');
                return;
            }
           
            const chunkSize = 10;
            let allProducts = [];
            
            for (let i = 0; i < vendorIds.length; i += chunkSize) {
                const chunk = vendorIds.slice(i, i + chunkSize);
                
                let productsQuery = database.collection('vendor_products')
                    .where('categoryID', "==", vendorProduct.categoryID)
                    .where("publish", "==", true)
                    .where('id', "!=", vendorProduct.id)
                    .where('vendorID', 'in', chunk);
                
                if (!takeawayOptionVal) {
                    productsQuery = productsQuery.where('takeawayOption', '==', false);
                    
                } 
                
                const productsSnapshot = await productsQuery.get();
                
                productsSnapshot.forEach(doc => {
                    const productData = doc.data();
                    productData.id = doc.id;
                    allProducts.push(productData);
                });
            }            
            allProducts.sort((a, b) => {
                const ratingA = a.reviewsSum && a.reviewsCount ? (a.reviewsSum / a.reviewsCount) : 0;
                const ratingB = b.reviewsSum && b.reviewsCount ? (b.reviewsSum / b.reviewsCount) : 0;
                return ratingB - ratingA;
            });
            
            allProducts = allProducts.slice(0, 4);
            
            if (allProducts.length > 0) {
                html = await buildRelatedProductsHTML(allProducts);
                if (html != '') {
                    $('#related_products').html(html);
                }
            } else {
                let message ='No related products found' ;
                $('#related_products').html('<h3>{{trans("lang.related_products")}}</h3><div class="row"><p class="text-muted">' + message + '</p></div>');
            }
            
        } catch (error) {
            console.error('Error in getRelatedProducts:', error);
            $('#related_products').html('<h3>{{trans("lang.related_products")}}</h3><div class="row"><p class="text-muted">Error loading related products.</p></div>');
        }
    }
   
    async function buildRelatedProductsHTML(products) {
        if (!products || products.length === 0) {
            return '';
        }
        
        var html = '';
        var alldata = [];
        
        // Filter invalid products
        await Promise.all(products.map(async (product) => {
            inValidProductIds = await getUserItemLimit(product.vendorID); 
            if(inValidProductIds.length === 0 || !inValidProductIds.includes(product.id)) { 
                alldata.push(product);                      
            }  
        }));
        
        if (alldata.length === 0) {
            return '';
        }
        
        html += '<h3>{{trans("lang.related_products")}}';        
        html += '</h3>';
        html += '<div class="row">';
        
        alldata.forEach((val) => {
            var vendor_id_single = val.id;
            var view_vendor_details = "{{ route('productdetail',':id')}}";
            view_vendor_details = view_vendor_details.replace(':id', vendor_id_single);
            
            var rating = 0;
            var reviewsCount = 0;
            if (val.hasOwnProperty('reviewsSum') && val.reviewsSum != 0 && val.hasOwnProperty('reviewsCount') && val.reviewsCount != 0) {
                rating = (val.reviewsSum / val.reviewsCount);
                rating = Math.round(rating * 10) / 10;
                reviewsCount = val.reviewsCount;
            }
            
            html += '<div class="col-md-3 product-list"><div class="list-card position-relative"><div class="list-card-image">';
            
            var photo = val.photo ? val.photo : placeholderImageSrc;
            
            html += '<a href="' + view_vendor_details + '"><img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="img-fluid item-img w-100"></a>';
            html += '</div><div class="py-2 position-relative"><div class="list-card-body position-relative">';
            html += '<h6 class="product-title mb-1"><a href="' + view_vendor_details + '" class="text-black">' + val.name + '</a></h6>';
            
            let relatedProductPrice = priceData[val.id];
            
            if (val.hasOwnProperty('disPrice') && val.disPrice != '' && val.disPrice != '0' && val.item_attribute == null) {
                var or_price = getProductFormattedPrice(parseFloat(relatedProductPrice.price));
                var dis_price = getProductFormattedPrice(parseFloat(relatedProductPrice.dis_price));
                html += '<span class="pro-price">' + dis_price + '  <s>' + or_price + '</s></span>';
            } else {
                if (val.item_attribute != null && val.item_attribute != "" && val.item_attribute.attributes.length > 0 && val.item_attribute.variants.length > 0) {
                    var variants_prices = [];
                    var variants = val.item_attribute.variants;
                    for(variant of variants){
                        variants_prices.push(variant.variant_price);
                    }
                    var min_price = Math.min.apply(Math, variants_prices);
                    var max_price = Math.max.apply(Math, variants_prices);
                    if(min_price != max_price){
                        var or_price = getProductFormattedPrice(parseFloat(relatedProductPrice.min)) + " - " + getProductFormattedPrice(parseFloat(relatedProductPrice.max));
                    } else {
                        var or_price = getProductFormattedPrice(parseFloat(relatedProductPrice.max));    
                    }
                } else {
                    var or_price = getProductFormattedPrice(parseFloat(relatedProductPrice.price));
                }
                html += '<span class="pro-price">' + or_price + '</span>';
            }
            
            html += '<div class="star position-relative mt-3"><span class="badge badge-success"><i class="feather-star"></i>' + rating + ' (' + reviewsCount + ')</span></div>';
            html += '</div>';
            html += '</div></div></div>';
        });
        
        html += '</div>';
        return html;
    }

    function slickCarousel() {
        $('.main-slider').slick({
            slidesToShow: 1,
            arrows: false,
            draggable: false
        });
        $('.nav-slider').slick({
            slidesToShow: 7,
            arrows: true
        });
    }

    async function getVariantsHtml(vendorProduct, attributes, variants) {
        var attributesHtml = '';
        for (attribute of attributes) {
            var attributeHtmlRes = getAttributeHtml(vendorProduct, attribute);
            var attributeHtml = await attributeHtmlRes.then(function (html) {
                return html;
            })
            attributesHtml += attributeHtml;
        }
        $('#attribute-list-' + vendorProduct.id).html(attributesHtml);
        var variation_info = {};
        var variation_sku = '';
        $('#attribute-list-' + vendorProduct.id + ' .attribute-drp').each(function () {
            variant_title = $(this).data('atitle') + '-';
            variation_sku += $(this).find('input[type="radio"]:checked').val() + '-';
            variation_info[$(this).data('atitle')] = $(this).find('input[type="radio"]:checked').val();
        });
        variation_sku = variation_sku.replace(/-$/, "");
        if (variation_sku) {
            var variant_info = $.map(vendorProduct.item_attribute.variants, function (v, i) {
                if (v.variant_sku == variation_sku) {
                    return v;
                }
            });
            var variant_id = variant_image = variant_price = variant_price = variant_quantity = '';
            if (variant_info.length > 0) {
                var variant_id = variant_info[0].variant_id;
                var variant_image = variant_info[0].variant_image;
                var variant_price = final_price.variants[variant_id];
                var variant_sku = variant_info[0].variant_sku;
                var variant_img = variant_info[0].variant_image;
                var variant_quantity = variant_info[0].variant_quantity;
                if (currencyAtRight) {
                    var pro_price = variant_price.toFixed(decimal_degits) + "" + currentCurrency;
                } else {
                    var pro_price = currentCurrency + "" + variant_price.toFixed(decimal_degits);
                }

                /* SOLD ONLY IN WHOLESALE QUANTITIES: show what this size
                 * actually costs, not a retail price nobody can pay.
                 *
                 * The quantity box opens at the entry tier, so a single piece
                 * is not for sale at any price. Showing the retail figure was
                 * advertising Rs. 1,509 for a kurti whose cheapest real
                 * purchase is ten pieces at Rs. 959 each. */
                pro_price = variantWholesaleHeadline(vendorProduct, variant_id, pro_price);

                $('#variation_info_' + vendorProduct.id).find('#variant_price').html(pro_price);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vid', variant_id);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vprice', variant_price);
                refreshAddToCartTotal(vendorProduct.id);   // the total follows the chosen size / type
                /* This variant's own wholesale price, so the add-to-cart
                 * handler sends the tier that actually applies to it. */
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vwprice',
                    (final_price.wholesale_variants && final_price.wholesale_variants[variant_id] != null)
                        ? final_price.wholesale_variants[variant_id] : '');

                updateWholesaleNote(vendorProduct.id);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vqty', variant_quantity);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vsku', variant_sku);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vimg', variant_img);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vinfo', JSON.stringify(variation_info));
                if (variant_quantity == '-1') {
                    $('#variation_info_' + vendorProduct.id).find('#variant_qty').html('{{trans("lang.qty_left")}}: {{trans("lang.unlimited")}}');
                } else {
                    $('#variation_info_' + vendorProduct.id).find('#variant_qty').html('{{trans("lang.qty_left")}}: ' + variant_quantity);
                }
            }
        }
    }

    function getAttributeHtml(vendorProduct, attribute) {
        var html = '';
        var vendorAttributesRef = database.collection('vendor_attributes').where('id', "==", attribute.attribute_id);
        attributeHtmlRes = vendorAttributesRef.get().then(async function (attributeRef) {
            var attributeInfo = attributeRef.docs[0].data();
            html += '<div class="attribute-drp" data-aid="' + attribute.attribute_id + '" data-atitle="' + attributeInfo.title + '">';
            html += '<h3 class="attribute-label">' + attributeInfo.title + '</h3>';
            html += '<div class="attribute-options">';
            $.each(attribute.attribute_options, function (i, option) {
                var ischecked = (i == 0) ? 'checked="checked"' : '';
                html += '<div class="custom-control custom-radio border-bottom py-2 attribute-selection">';
                html += '<input type="radio" id="attribute-' + attribute.attribute_id + '-' + option + '" name="attribute-options-' + attribute.attribute_id + '" value="' + option + '" ' + ischecked + ' class="custom-control-input">';
                html += '<label class="custom-control-label" for="attribute-' + attribute.attribute_id + '-' + option + '">' + option + '</label>';
                html += '</div>';
            });
            html += '</div>';
            html += '</div>';
            return html;
        })
        return attributeHtmlRes;
    }

    function getVariantPrice(vendorProduct) {
        var vendorProduct = $.parseJSON(atob(vendorProduct));
        var variation_info = {};
        var variation_sku = '';
        $('#attribute-list-' + vendorProduct.id + ' .attribute-drp').each(function () {
            var aid = $(this).parent().parent().data('aid');
            variation_sku += $(this).find('input[type="radio"]:checked').val() + '-';
            variation_info[$(this).data('atitle')] = $(this).find('input[type="radio"]:checked').val();
        });
        variation_sku = variation_sku.replace(/-$/, "");
        if (variation_sku) {
            var variant_info = $.map(vendorProduct.item_attribute.variants, function (v, i) {
                if (v.variant_sku == variation_sku) {
                    return v;
                }
            });
            var variant_id = variant_image = variant_price = variant_price = variant_quantity = '';
            if (variant_info.length > 0) {
                var variant_id = variant_info[0].variant_id;
                var variant_image = variant_info[0].variant_image;
                if (variant_image == undefined) {
                    variant_image = placeholderImageSrc
                }
                var variant_price = final_price.variants[variant_id];
                var variant_sku = variant_info[0].variant_sku;
                var variant_quantity = variant_info[0].variant_quantity;
                if (currencyAtRight) {
                    var pro_price = variant_price.toFixed(decimal_degits) + "" + currentCurrency;
                } else {
                    var pro_price = currentCurrency + "" + variant_price.toFixed(decimal_degits);
                }

                /* SOLD ONLY IN WHOLESALE QUANTITIES: show what this size
                 * actually costs, not a retail price nobody can pay.
                 *
                 * The quantity box opens at the entry tier, so a single piece
                 * is not for sale at any price. Showing the retail figure was
                 * advertising Rs. 1,509 for a kurti whose cheapest real
                 * purchase is ten pieces at Rs. 959 each. */
                pro_price = variantWholesaleHeadline(vendorProduct, variant_id, pro_price);

                $('#variation_info_' + vendorProduct.id).find('#variant_price').html(pro_price);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vid', variant_id);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vprice', variant_price);
                refreshAddToCartTotal(vendorProduct.id);   // the total follows the chosen size / type
                /* This variant's own wholesale price, so the add-to-cart
                 * handler sends the tier that actually applies to it. */
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vwprice',
                    (final_price.wholesale_variants && final_price.wholesale_variants[variant_id] != null)
                        ? final_price.wholesale_variants[variant_id] : '');

                updateWholesaleNote(vendorProduct.id);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vqty', variant_quantity);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vsku', variant_sku);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vimg', variant_image);
                $('#variation_info_' + vendorProduct.id).find('#variant_price').attr('data-vinfo', JSON.stringify(variation_info));
                if (variant_quantity == '-1') {
                    $('#variation_info_' + vendorProduct.id).find('#variant_qty').html('{{trans("lang.qty_left")}}: {{trans("lang.unlimited")}}');
                } else {
                    $('#variation_info_' + vendorProduct.id).find('#variant_qty').html('{{trans("lang.qty_left")}}: ' + variant_quantity);
                }
            }
        }
    }
    function calculateDistance(lat1, lon1, lat2, lon2) {
        const R = distanceType === 'km' ? 6371 : 3959; 
        const dLat = deg2rad(lat2 - lat1);
        const dLon = deg2rad(lon2 - lon1);
        const a = 
            Math.sin(dLat/2) * Math.sin(dLat/2) +
            Math.cos(deg2rad(lat1)) * Math.cos(deg2rad(lat2)) * 
            Math.sin(dLon/2) * Math.sin(dLon/2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
        const distance = R * c;
        return distance;
    }

    function deg2rad(deg) {
        return deg * (Math.PI/180);
    }

    async function getRadiusSettings() {
        try {
            var radiusRef = database.collection('settings').doc('DriverNearBy');
            var radiusSnapshot = await radiusRef.get();
            if (radiusSnapshot.exists) {
                var radiusData = radiusSnapshot.data();
                if (radiusData && radiusData.distanceType) {
                    distanceType = radiusData.distanceType;
                }
            }
            
            var vendorNearByRef = database.collection('sections').doc(section_id);
            var sectionSnapshot = await vendorNearByRef.get();
            if (sectionSnapshot.exists) {
                var vendorNearByRefData = sectionSnapshot.data();
                if (vendorNearByRefData && vendorNearByRefData.hasOwnProperty('nearByRadius') && vendorNearByRefData.nearByRadius != '') {
                    relatedRadius = parseInt(vendorNearByRefData.nearByRadius);
                    if (distanceType == 'Miles') {
                        relatedRadius = parseInt(relatedRadius * 1.60934);
                    }
                }
            }
        } catch (error) {
            console.error('Error loading radius settings:', error);
        }
    }
</script>
@include('layouts.nav')