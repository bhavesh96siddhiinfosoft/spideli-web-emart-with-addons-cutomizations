@include('layouts.app')
@include('layouts.header')
<div class="vendor-page bg-white ecom-vendor-page category-listing-page">
    <div class="offer-section py-3 resturant-banner">
        <div class="container position-relative">
            <div class="resturant-banner-inner">
                <div class="row">
                    <div class="col-md-8 resturant-banner-left" id="vendor_image"></div>
                    <div class="col-md-4 resturant-banner-right" id="vendor-gallery"></div>
                </div>
            </div>
            <div id="popup-gallary" style="display:none"></div>
        </div>
    </div>
    <div class="container position-relative pb-5">
        <div class="d-flex align-items-start rest-basic-detail mt-3 mb-3">
            {{-- F46: the store's company logo --}}
            <img id="vendor_logo" alt="" class="mr-3" style="display:none;width:72px;height:72px;object-fit:contain;border-radius:8px;background:#fff;border:1px solid #eee;flex-shrink:0;">
            <div class="text-dark">
                <h2 class="font-weight-bold h6" id="vendor_title"></h2>
                <div class="d-flex">
                    <p class="text-dark m-0" id="vendor_address"><span class="fa fa-map-marker "></span></p>
                    <div class="rest-time">
                        <span class="text-dark-50 font-weight-bold m-0 pl-3 time"></span>
                        <spanclass
                        ="text-dark m-0 font-weight-bold" id="vendor_open_time1"></span>
                    </div>
                </div>
                <div class="rating-wrap d-flex align-items-center mt-2" id="vendor_ratings"></div>
            </div>
            <div class="feather_icon ml-auto">
                <div class="row fu-review">
                    <?php if (Auth::check()) : ?>
                    <a href="javascript:void(0)" class="text-decoration-none mx-1 p-2 rest-right-btn addToFavorite"><i class="font-weight-bold feather-heart"></i></a>
                    <?php else : ?>
                    <a href="javascript:void(0)" class="text-decoration-none mx-1 p-2 rest-right-btn loginAlert"><i class="font-weight-bold feather-heart"></i></a>
                    <?php endif; ?>
                    <a class="text-decoration-none mx-1 p-2 rest-right-btn vendor_location_btn" target="_blank"><i class="font-weight-bold feather-map-pin"></i></a>
                    {{-- <a href="{{ route('contact_us') }}" class="btn">{{ trans('lang.contact') }}</a> --}}
                    <a class="btn restaurant-contact">{{ trans('lang.contact') }}</a>
                </div>
                <?php if ($_COOKIE['service_type'] != 'Ecommerce Service') { ?>
                <div class="row fu-time">
                    <a class="text-decoration-none mx-1 p-2 rest-right-btn time" style="pointer-events: none">
                        <span class="text-dark-50 font-weight-bold m-0 pl-3 time ">{{ trans('lang.time') }} : </span>
                        <span class="text-dark m-0 font-weight-bold" id="vendor_open_time"></span>
                    </a>
                </div>
                <div class="row fu-status">
                    <a class="text-decoration-none mx-1 p-2 rest-right-btn">
                        <span class="text-dark m-0 font-weight-bold" style="pointer-events: none" id="vendor_shop_status"></span>
                    </a>
                </div>
                <?php } ?>
            </div>
        </div>
        <div class="foodies-detail-coupon">
            <div class="coupon_detail">
            </div>
        </div>
        @include('partials.store_subscriptions')
        <div class="ecom-vendor-product-section">
            <div class="row">
                <div class="col-md-3 vendor-detail-left">
                    <div id="category-list"></div>
                </div>
                <div class="col-md-9 vendor-detail-right">
                    <div id="product-list"></div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="vendorContactModal" tabindex="-1" role="dialog" aria-labelledby="vendorContactLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="vendorContactLabel">{{ trans('lang.contact_vendor') }}</h5>
        <button type="button" class="close button-close" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <p><strong>{{ trans('lang.name') }}:</strong> <span id="vendorName"></span></p>
        <p><strong>{{ trans('lang.email') }}:</strong> <span id="vendorEmail"></span></p>
        <p><strong>{{ trans('lang.phone') }}:</strong> <span id="vendorPhone"></span></p>
      </div>
    </div>
  </div>
</div>
<input type="hidden" name="vendor_id" id="vendor_id" value="<?php echo $id; ?>">
<input type="hidden" name="vendor_name" id="vendor_name" value="">
<input type="hidden" name="vendor_location" id="vendor_location" value="">
<input type="hidden" name="vendor_latitude" id="vendor_latitude" value="">
<input type="hidden" name="vendor_longitude" id="vendor_longitude" value="">
<input type="hidden" name="vendor_image" id="vendor_image" value="">
</div>
@include('layouts.footer')

@include('layouts.nav')
<script type="text/javascript">
    var section_id = "<?php echo @$_COOKIE['section_id']; ?>";
    var vendorID = '<?php echo $id; ?>';
    var service_type = "<?php echo @$_COOKIE['service_type']; ?>"
    var currentCurrency = '';
    var currencyAtRight = false;
    var specialOfferVendor = [];
    let specialOfferForHour = [];
    var enableSpecialOffer = false;
    var enableDinein = false;
    var isProductDetailEnable = false;
    var sectionRef = database.collection('sections').where('id', '==', section_id);
    sectionRef.get().then(async function(sectionsnapShots) {
        var sectiondata = sectionsnapShots.docs[0].data();
        if (sectiondata.dine_in_active) {
            enableDinein = sectiondata.dine_in_active;
        }
        if (sectiondata.hasOwnProperty('is_product_details') && sectiondata.is_product_details != null && sectiondata.is_product_details != '' && sectiondata.is_product_details) {
            isProductDetailEnable = true;
        }
    });
    var specialOfferRef = database.collection('settings').doc('specialDiscountOffer');
    specialOfferRef.get().then(async function(snapShots) {
        var specialOfferData = snapShots.data();
        if (specialOfferData.isEnable) {
            enableSpecialOffer = specialOfferData.isEnable;
        }
    });
    var catsRef = database.collection('vendor_categories').where('section_id', '==', section_id).where("publish", "==", true);
    var vendorDetailsRef = database.collection('vendors').where('id', "==", vendorID);
    var vendorProductsRef = database.collection('vendor_products').where('vendorID', "==", vendorID).where("publish", "==", true);
    var decimal_degits = 0;
    var refCurrency = regionCurrencyRef();
    refCurrency.get().then(async function(snapshots) {
        var currencyData = snapshots.docs[0].data();
        currentCurrency = currencyData.symbol;
        currencyAtRight = currencyData.symbolAtRight;
        if (currencyData.decimal_degits) {
            decimal_degits = currencyData.decimal_degits;
        }
    });
    var placeholderImageRef = database.collection('settings').doc('placeHolderImage');
    var placeholderImageSrc = '';
    placeholderImageRef.get().then(async function(placeholderImageSnapshots) {
        var placeHolderImageData = placeholderImageSnapshots.data();
        placeholderImageSrc = placeHolderImageData.image;
    })
    jQuery("#overlay").show();
     $(document).ready(async function() {
        inValidProductIds = await getUserItemLimit(vendorID);
        priceData = await fetchVendorPriceData(vendorID);   // this store only (point 79)
        /* Whether this customer may see wholesale at all - awaited before any
         * card is drawn, because the filter below depends on the answer. */
        await businessAccountReady;
        getVendorDetails();
        getCategories();
        $(document).on("click", ".category-item", function() {
            if (!$(this).hasClass('active')) {
                $(this).addClass('active').siblings().removeClass('active');
                getProducts($(this).data('category-id'));
            }
        });
        getCouponDetails();
    });
    async function getCategories() {
        await businessAccountReady;

        /* A CATEGORY IS ONLY WORTH LISTING IF THIS CUSTOMER CAN SEE SOMETHING
         * IN IT. Wholesale-only products are hidden from a customer without an
         * approved business account, so a category holding nothing else became
         * a heading that leads to an empty page - which is how it was reported
         * on 30 Sep: "Women's Wear" listing one Kurti that is not shown.
         *
         * Counted here in the pass that is already running, which also
         * replaces the per-category count query below: that was one extra
         * Firestore read per category, and it counted products the customer
         * cannot see. */
        var visibleByCategory = {};

        await vendorProductsRef.get().then(async function(snapshots) {
            snapshots.docs.forEach((listval) => {
                var datas = listval.data();
                datas.id = listval.id;

                if (inValidProductIds.length != 0 && inValidProductIds.includes(datas.id)) {
                    return;
                }

                if (hiddenWholesaleOnlyProduct(datas)) {
                    return;
                }

                visibleByCategory[datas.categoryID] = (visibleByCategory[datas.categoryID] || 0) + 1;
            });
        });

        var vendorCategoryIds = Object.keys(visibleByCategory);
        catsRef.get().then(async function(snapshots) {
            if (snapshots != undefined) {
                var html = '';
                var alldata = [];
                snapshots.docs.forEach((listval) => {
                    var datas = listval.data();
                    datas.id = listval.id;
                    for (var i = 0; i < vendorCategoryIds.length; i++) {
                        if (vendorCategoryIds[i] == datas.id) {
                            alldata.push(datas);
                        }
                    }
                });
                var cats = [];
                for (var i = 0; i < alldata.length; i++) {
                    if ((visibleByCategory[alldata[i].id] || 0) > 0) {
                        cats.push(alldata[i]);
                    }
                }
                html = html + '<div class="vandor-sidebar">';
                html = html + '<h3>{{ trans('lang.categories') }}</h3>';
                if (cats.length > 0) {
                    html = html + '<ul class="vandorcat-list">';
                    cats.forEach((listval) => {
                        var val = listval;
                        /* Declared locally: this was an implicit global shared
                         * with the product list, which renders at the same time. */
                        var photo = placeholderImageSrc;
                        if (val.photo) {
                            photo = val.photo;
                        }
                        html = html + '<li class="category-item" data-category-id="' + val.id + '" >';
                        html = html + '<a href="javascript:void(0)"><span><img src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'"></span>' + val.title + '</a>';
                        html = html + '</li>';
                    });
                    html = html + '</ul>';
                } else {
                    html = html + '<p class="text-center font-weight-bold mt-2">{{ trans('lang.no_results') }}</p>';
                }
                if (html != '') {
                    var append_list = document.getElementById('category-list');
                    append_list.innerHTML = html;
                    var category_id = $('#category-list .category-item').first().addClass('active').data('category-id');
                    if (category_id) {
                        getProducts(category_id);
                    }
                } else {
                    html = html + '<p>{{ trans('lang.no_results') }}</p>';
                }
            }
            jQuery("#overlay").hide();
        });
    }
    async function getCouponDetails() {
        var date = new Date();
        var couponRef = database.collection('coupons').where('isPublic', '==', true).where('vendorID', '==', vendorID).where('expiresAt', '>=', date);
        var couponHtml = '';
        let menuHtmlx = couponRef.get().then(async function(couponRefSnapshots) {
            if (couponRefSnapshots.docs.length > 0) {
                couponHtml += '<div class="coupon-code"><label>{{ trans('lang.available_coupon') }}</label><span></span></div>';
                couponHtml += '<div class="copupon-list">';
                couponHtml += '<ul>';
                couponRefSnapshots.docs.forEach((doc) => {
                    coupon = doc.data();
                    if (coupon.expiresAt) {
                        var date1 = coupon.expiresAt.toDate().toDateString();
                        var date = new Date(date1);
                        var dd = String(date.getDate()).padStart(2, '0');
                        var mm = String(date.getMonth() + 1).padStart(2, '0'); //January is 0!
                        var yyyy = date.getFullYear();
                        var expiresDate = yyyy + '-' + mm + '-' + dd;
                    }
                    if (coupon.discountType == 'Percentage') {
                        var discount = coupon.discount + '%'
                    } else {
                        coupon.discount = parseFloat(coupon.discount);
                        if (currencyAtRight) {
                            var discount = coupon.discount.toFixed(decimal_degits) + "" + currentCurrency;
                        } else {
                            var discount = currentCurrency + "" + coupon.discount.toFixed(decimal_degits);
                        }
                    }
                    if (coupon.isEnabled == true) {
                        couponHtml += '<li value="' + coupon.code + '"><span class="per-off">' + discount + ' OFF </span><span>' + coupon.code + ' | Valid till ' + expiresDate + '</span></li>';
                    }
                });
                couponHtml += '</ul></div>';
            }
            return couponHtml;
        })
        let menuHtml = await menuHtmlx.then(function(html) {
            if (html != undefined) {
                return html;
            }
        })
        $('.coupon_detail').html(menuHtml);
    }
    async function getProducts(category_id) {
        jQuery("#overlay").show();
        var product_list = document.getElementById('product-list');
        product_list.innerHTML = '';
        var html = '';
        vendorProductsRef.where('categoryID', '==', category_id).orderBy('name').get().then(async function(snapshots) {
            html = buildProductsHTML(snapshots);

            /* THE OVERLAY IS HIDDEN WHATEVER COMES BACK. buildProductsHTML
             * returns '' for a category with nothing to draw, and hiding the
             * spinner only when it returned something left it turning for
             * ever. Latent until wholesale filtering made an empty category
             * reachable - reported 30 Sep. */
            product_list.innerHTML = html !== ''
                ? html
                : '<p class="text-center font-weight-bold mt-4 w-100">{{ trans('lang.no_results') }}</p>';
            p79ShowMore();

            jQuery("#overlay").hide();
        }).catch(function (error) {
            console.error('products could not be listed', error);
            jQuery("#overlay").hide();
        });
    }
    function buildProductsHTML(snapshots) {
        var html = '';
        var alldata = [];
        var takeawayOption = "{{ Session::get('takeawayOption') }}";
        if (typeof takeawayOption === "string") {
            takeawayOption = takeawayOption.toLowerCase() === "true";
        }
        snapshots.docs.forEach((listval) => {
            var datas = listval.data();
            datas.id = listval.id;
            if (inValidProductIds.length == 0 || !inValidProductIds.includes(datas.id)) {
                if(takeawayOption == datas.takeawayOption){
                    alldata.push(datas);
                }
            }
        });

        alldata = withoutHiddenWholesale(alldata);

        /* Point 79: the cards are drawn P79_PAGE at a time - the first page
         * at once, the next when the customer scrolls near the end (or taps
         * "Load More") - so a category of 30+ products does not draw, and
         * download the images of, every card before the page shows. */
        p79Products = alldata;
        p79Shown = 0;
        if (alldata.length > 0) {
            html = '<div class="row" id="p79-product-row"></div>'
                + '<div id="p79-more-wrap" class="text-center w-100 my-3" style="display:none">'
                + '<button type="button" id="p79-more" class="btn btn-outline-secondary">{{ trans('lang.load_more') }}</button></div>';
        }
        return html;
    }

    var P79_PAGE = 12;
    var p79Products = [];
    var p79Shown = 0;

    function p79ShowMore() {
        var row = document.getElementById('p79-product-row');
        if (!row) {
            return;
        }
        var next = p79Products.slice(p79Shown, p79Shown + P79_PAGE);
        row.insertAdjacentHTML('beforeend', next.map(productCardHtml).join(''));
        p79Shown += next.length;

        var wrap = document.getElementById('p79-more-wrap');
        wrap.style.display = p79Shown < p79Products.length ? '' : 'none';
    }

    /* The next page when the customer scrolls to within 300px of the end of
     * the list. A plain scroll check rather than an IntersectionObserver: it
     * behaves the same in every browser and is easy to reason about. */
    function p79NearEnd() {
        var wrap = document.getElementById('p79-more-wrap');
        return !!wrap && wrap.style.display !== 'none'
            && wrap.getBoundingClientRect().top < window.innerHeight + 300;
    }

    var p79ScrollTimer = null;
    $(window).on('scroll resize', function () {
        if (p79ScrollTimer) {
            return;
        }
        p79ScrollTimer = setTimeout(function () {
            p79ScrollTimer = null;
            if (p79NearEnd()) {
                p79ShowMore();
            }
        }, 150);
    });

    $(document).on('click', '#p79-more', function () {
        p79ShowMore();
    });

    function productCardHtml(listval) {
                var html = '';
                var val = listval;
                var vendor_id_single = val.id;
                var view_vendor_details = "{{ route('productdetail', ':id') }}";
                view_vendor_details = view_vendor_details.replace(':id', vendor_id_single);
                var rating = 0;
                var reviewsCount = 0;
                if (val.hasOwnProperty('reviewsSum') && val.reviewsSum != 0 && val.hasOwnProperty('reviewsCount') && val.reviewsCount != 0) {
                    rating = (val.reviewsSum / val.reviewsCount);
                    rating = Math.round(rating * 10) / 10;
                    reviewsCount = val.reviewsCount;
                }
                html = html + '<div class="col-md-4 product-list"><div class="list-card position-relative"><div class="list-card-image">';
                var photo = placeholderImageSrc;
                if (val.photo) {
                    photo = val.photo;
                }
                if (isProductDetailEnable) {
                    if (val.hasOwnProperty('nonveg')) {
                        if (val.nonveg == true) {
                            html = html + '<div class="member-plan position-absolute"><span class="badge badge-danger">non veg</span></div>';
                        } else {
                            html = html + '<div class="member-plan position-absolute"><span class="badge badge-success">Pure veg</span></div>';
                        }
                    }
                }
                html = html + '<a href="' + view_vendor_details + '"><img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="img-fluid item-img w-100" loading="lazy" decoding="async"></a></div><div class="py-2 position-relative"><div class="list-card-body position-relative"><h6 class="product-title mb-1"><a href="' + view_vendor_details + '" class="text-black">' + val.name + '</a></h6>';
                html = html + '<h6 class="mb-1 popular_food_category_ pro-cat" id="popular_food_category_' + val.categoryID + '_' + val.id + '" ></h6>';
                let final_price = priceData[val.id];
                if (val.item_attribute && val.item_attribute.variants?.length > 0) {
                    let variantPrices = val.item_attribute.variants.map(v => v.variant_price);
                    let minPrice = Math.min(...variantPrices);
                    let maxPrice = Math.max(...variantPrices);
                    let or_price = minPrice !== maxPrice ?
                        `${getProductFormattedPrice(final_price.min)} - ${getProductFormattedPrice(final_price.max)}` :
                        getProductFormattedPrice(final_price.max);
                    if (val.priceUnit == "Hourly") {
                        html = html + '<span class="pro-price">' + or_price + "/hr" + '</span>'
                    } else {
                        html = html + '<span class="pro-price">' + or_price + '</span>'
                    }
                } else if (val.hasOwnProperty('disPrice') && val.disPrice != '' && val.disPrice != '0') {
                    var or_price = getProductFormattedPrice(parseFloat(final_price.price));
                    var dis_price = getProductFormattedPrice(parseFloat(final_price.dis_price));
                    if (val.priceUnit == "Hourly") {
                        html = html + '<span class="pro-price">' + dis_price + "/hr" + '  <s>' + or_price + "/hr" + '</s></span>';
                    } else {
                        html = html + '<span class="pro-price">' + dis_price + '  <s>' + or_price + '</s></span>';
                    }
                } else {
                    var or_price = getProductFormattedPrice(parseFloat(final_price.price));
                    if (val.priceUnit == "Hourly") {
                        html = html + '<span class="pro-price">' + or_price + "/hr" + '</span>'
                    } else {
                        html = html + '<span class="pro-price">' + or_price + '</span>'
                    }
                }
                /* The wholesale tier, so a bulk price is visible while browsing
                 * rather than only on the product page. */
                html = html + wholesaleBadgeHtml(final_price);
                html = html + '<div class="star position-relative mt-3"><span class="badge badge-success"><i class="feather-star"></i>' + rating + ' (' + reviewsCount + ')</span></div>';
                html = html + '</div>';
                html = html + '</div></div></div>';
                return html;
    }
    async function getVendorDetails() {
        vendorDetailsRef.get().then(async function(vendorSnapshots) {
            var vendorDetails = vendorSnapshots.docs[0].data();

            /* The store's own subscriptions, if it sells any. Fails quietly:
             * a store with no plans - which is every store today - shows
             * nothing, and an error here must not stop the page rendering. */
            try {
                await loadStoreSubscriptions(vendorDetails);
            } catch (e) {
                console.error('store subscriptions could not be loaded', e);
            }

            $("#vendor_title").text(vendorDetails.title);
            $("#vendor_title").append(spideliStoreBadge(vendorDetails));   // F33: green, grey, or black
            if (typeof vendorDetails.logo === 'string' && /^https:\/\//i.test(vendorDetails.logo)) {   // F46: the company logo
                $("#vendor_logo").attr('src', vendorDetails.logo).on('error', function () { $(this).hide(); }).show();
            }
            $("#vendor_address").append(vendorDetails.location);
            $("#vendor_shop_status").html("{{ trans('lang.closed') }}");
            $("#vendor_shop_status").addClass('close');
            var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            var currentdate = new Date();
            var currentDay = days[currentdate.getDay()];
            var hour = currentdate.getHours();
            var minute = currentdate.getMinutes();
            if (hour < 10) {
                hour = '0' + hour
            }
            if (minute < 10) {
                minute = '0' + minute
            }
            var currentHours = hour + ':' + minute;
            if (vendorDetails.hasOwnProperty('workingHours')) {
                for (var i = 0; i < vendorDetails.workingHours.length; i++) {
                    var day = vendorDetails.workingHours[i]['day'];
                    if (vendorDetails.workingHours[i]['day'] == currentDay) {
                        if (vendorDetails.workingHours[i]['timeslot'].length != 0) {
                            for (var j = 0; j < vendorDetails.workingHours[i]['timeslot'].length; j++) {
                                var timeslot = vendorDetails.workingHours[i]['timeslot'][j];
                                var TimeslotHourVar = {
                                    'from': timeslot[`from`],
                                    'to': timeslot[`to`],
                                    'closeingType': timeslot[`closeingType`]
                                };
                                var [h, m] = timeslot[`from`].split(":");
                                var from = ((h % 12 ? h % 12 : 12) + ":" + m, h >= 12 ? 'PM' : 'AM');
                                var [h2, m2] = timeslot[`to`].split(":");
                                var to = ((h2 % 12 ? h2 % 12 : 12) + ":" + m2, h2 >= 12 ? 'PM' : 'AM');
                                $('#vendor_open_time').append(timeslot[`from`] + ' ' + from + ' - ' + timeslot[`to`] + ' ' + to + '<br/><span class="margine" style="margin-right: 65px;"></span>');
                                if (currentHours >= timeslot[`from`] && currentHours <= timeslot[`to`]) {
                                    $("#vendor_shop_status").html("{{ trans('lang.open') }}");
                                    $("#vendor_shop_status").removeClass('close');
                                    $("#vendor_shop_status").addClass('open');
                                }
                            }
                        } else {
                            $('.time').html('');
                        }
                    }
                }
            }
            if (vendorDetails.hasOwnProperty('reststatus') && vendorDetails.reststatus == true) {
                vendorOpen = vendorDetails.reststatus;
            } else {}
            var newdeliveryCharge = [];
            try {
                if (deliveryChargemain.vendor_can_modify) {
                    if (vendorDetails.deliveryCharge) {
                        if (vendorDetails.deliveryCharge.delivery_charges_per_km && vendorDetails.deliveryCharge.minimum_delivery_charges && vendorDetails.deliveryCharge.minimum_delivery_charges_within_km) {
                            deliveryChargemain = vendorDetails.deliveryCharge;
                        }
                    }
                }
            } catch (error) {}
            if (vendorDetails.hasOwnProperty('specialDiscount')) {
                specialOfferVendor = vendorDetails.specialDiscount;
            }
            var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            var currentdate = new Date();
            var currentDay = days[currentdate.getDay()];
            var currentTime = currentdate.getHours() + ":" + currentdate.getMinutes();
            if (enableSpecialOffer) {
                if (specialOfferVendor.length != 0) {
                    for (var i = 0; i < specialOfferVendor.length; i++) {
                        if (specialOfferVendor[i]['day'] == currentDay) {
                            if (specialOfferVendor[i]['timeslot'].length > 0) {
                                for (var j = 0; j < specialOfferVendor[i]['timeslot'].length; j++) {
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
            $(".vendor_location_btn").attr("href", "http://maps.google.com?q=" + vendorDetails.latitude + "," + vendorDetails.longitude);
            if (vendorDetails.hasOwnProperty('photo') && vendorDetails.photo != '') {
                photoss = vendorDetails.photo;
            } else {
                photoss = placeholderImageSrc
            }
            $("#vendor_image").html('<img class="restaurant-pic" src="' + photoss + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'">');
            if (vendorDetails.photos.length > 0) {
                var gallery = '<div class="row">';
                gallery += '<div class="col-md-6">';
                gallery += '<div class="resturant-banner-right-block">';
                if (vendorDetails.photos[0]) {
                    gallery += '<img src="' + vendorDetails.photos[0] + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="banner-small-pic">';
                } else {
                    gallery += '<img src="' + placeholderImageSrc + '" class="banner-small-pic">';
                }
                gallery += '</div>';
                gallery += '<div class="resturant-banner-right-block">';
                if (vendorDetails.photos[1]) {
                    gallery += '<img src="' + vendorDetails.photos[1] + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="banner-small-pic">';
                } else {
                    gallery += '<img src="' + placeholderImageSrc + '" class="banner-small-pic">';
                }
                gallery += '</div>';
                gallery += '</div>';
                gallery += '<div class="col-md-6">';
                gallery += '<div class="resturant-banner-right-block view-all-blc">';
                gallery += '<span class="see-gallary">{{ trans('lang.see_gallary') }}</span>';
                if (vendorDetails.photos[2]) {
                    gallery += '<img src="' + vendorDetails.photos[2] + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="banner-small-pic">';
                } else {
                    gallery += '<img src="' + placeholderImageSrc + '" class="banner-small-pic">';
                }
                gallery += '</div>';
                gallery += '</div>';
                gallery += '</div>';
                $("#vendor-gallery").html(gallery);
                var popup_gallery = '';
                $.each(vendorDetails.photos, function(key, value) {
                    popup_gallery += '<a href="' + value + '"><img src="' + value + '" loading="lazy" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'"></a>';
                });
                $("#popup-gallary").html(popup_gallery);
                $('#popup-gallary').slickLightbox();
                $('.see-gallary').click(function() {
                    $('#popup-gallary a:first-child').click();
                });
            } else {
                var gallery = '<div class="row">';
                gallery += '<div class="col-md-6">';
                gallery += '<div class="resturant-banner-right-block">';
                gallery += '<img src="' + placeholderImageSrc + '" class="banner-small-pic">';
                gallery += '</div>';
                gallery += '<div class="resturant-banner-right-block">';
                gallery += '<img src="' + placeholderImageSrc + '" class="banner-small-pic">';
                gallery += '</div>';
                gallery += '</div>';
                gallery += '<div class="col-md-6">';
                gallery += '<div class="resturant-banner-right-block view-all-blc">';
                gallery += '<img src="' + placeholderImageSrc + '" class="banner-small-pic">';
                gallery += '</div>';
                gallery += '</div>';
                gallery += '</div>';
                $("#vendor-gallery").html(gallery);
            }
            if (vendorDetails.hasOwnProperty('reviewsCount') && vendorDetails.reviewsCount != '') {
                rating = vendorDetails.reviewsSum / vendorDetails.reviewsCount;
                rating = Math.round(rating * 10) / 10;
                rating = parseInt(rating);
                reviewsCount = vendorDetails.reviewsCount;
            } else {
                reviewsCount = 0;
                rating = 0;
            }
            var html_rating = '<ul class="rating" data-rating="' + rating + '">';
            html_rating = html_rating + '<li class="rating__item"></li>';
            html_rating = html_rating + '<li class="rating__item"></li>';
            html_rating = html_rating + '<li class="rating__item"></li>';
            html_rating = html_rating + '<li class="rating__item"></li>';
            html_rating = html_rating + '<li class="rating__item"></li>';
            let review_text = reviewsCount > 1 ? 'Reviews' : 'Review';
            html_rating = html_rating + '</ul><p class="label-rating ml-2 small" id="vendor_reviews">(' + reviewsCount + ' ' + review_text + ')</p>';
            $("#vendor_ratings").html(html_rating);
            if ($("#vendor_place").length) {
                $("#vendor_name_place").html(vendorDetails.title);
                if (vendorDetails.photo) {
                    $("#vendor_image_place").attr('src', vendorDetails.photo);
                    setTimeout(function() {
                        $("#vendor_image_place").show()
                    }, 1000);
                } else {
                    $("#vendor_image_place").remove();
                }
                $("#vendor_location_place").html('<i class="feather-map-pin"></i>' + vendorDetails.location);
                $("#vendor_place").show();
            }
        })
    }
    /* Add to favorite Code start*/
    $(document).ready(async function() {
        var store_id = vendorID;
        if (user_uuid != undefined) {
            var user_id = user_uuid;
        } else {
            var user_id = '';
        }
        database.collection('favorite_vendor').where('store_id', '==', store_id).where('user_id', '==', user_id).get().then(async function(favoritevendorsnapshots) {
            if (favoritevendorsnapshots.docs.length > 0) {
                $('.addToFavorite').html('<i class="font-weight-bold fa fa-heart" style="color:red"></i>');
            } else {
                $('.addToFavorite').html('<i class="font-weight-bold feather-heart" ></i>');
            }
        });
        $('.loginAlert').on('click', function() {
            Swal.fire({
                text: "{{ trans('lang.login_to_add_favorite') }}",
                icon: "error"
            });
        });
        $('.addToFavorite').on('click', async function() {
            var section_id = "<?php echo @$_COOKIE['section_id']; ?>";
            if (section_id != undefined) {
                var section_id = section_id;
            } else {
                var section_id = '';
            }
            var user_id = user_uuid;
            await database.collection('favorite_vendor').where('store_id', '==', store_id).where('user_id', '==', user_id).get().then(async function(favoritevendorsnapshots) {
                if (favoritevendorsnapshots.docs.length > 0) {
                    var id = favoritevendorsnapshots.docs[0].id;
                    await database.collection('favorite_vendor').doc(id).delete().then(function() {
                        $('.addToFavorite').html('<i class="font-weight-bold feather-heart" ></i>');
                    });
                } else {
                    var id = "<?php echo uniqid(); ?>";
                    await database.collection('favorite_vendor').doc(id).set({
                        'store_id': store_id,
                        'section_id': section_id,
                        'user_id': user_id,
                        'id': id
                    }).then(function(result) {
                        $('.addToFavorite').html('<i class="font-weight-bold fa fa-heart" style="color:red"></i>');
                    });
                }
            });
        });
        /* Add to favorite Code End*/
    });
     $('.restaurant-contact').on('click', async function() {
        if(vendorID){
            let vendorRef = await database.collection('vendors').doc(vendorID).get();
            if(vendorRef.exists){
                let vendorData = vendorRef.data();
                let vendorUserRef = await database.collection('users').where('role',"==",'vendor').where('vendorID',"==", vendorID).get();
                if(!vendorUserRef.empty){
                    let vendorUserData = vendorUserRef.docs[0].data();
                    $('#vendorPhone').text(vendorData.phonenumber || '-');
                    $('#vendorName').text(vendorUserData.firstName + ' '+ vendorUserData.lastName || '-');
                    $('#vendorEmail').text(vendorUserData.email || '-');
                    $('#vendorContactModal').modal('show');
                }
            }
        }
     });
</script>