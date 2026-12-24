@include('layouts.app')
@include('layouts.header')
<div class="d-none">
    <div class="bg-primary p-3 d-flex align-items-center">
        <a class="toggle togglew toggle-2" href="#"><span></span></a>
        <h4 class="font-weight-bold m-0 text-white">{{ trans('lang.search') }}</h4>
    </div>
</div>
<div class="siddhi-popular">
    <div class="container">
        <div class="search py-5">
            <div class="input-group mb-4">
                <input type="text" class="form-control form-control-lg input_search border-right-0 food_search" id="inlineFormInputGroup" value="" placeholder="{{ trans('lang.search_product_items') }}">
                <div class="input-group-prepend">
                    <div class="btn input-group-text bg-white border_search border-left-0 text-primary search_food_btn">
                        <i class="feather-search"></i>
                    </div>
                </div>
            </div>
            <ul class="nav nav-tabs border-0" id="myTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link active border-0 bg-light text-dark rounded" id="home-tab" data-toggle="tab" href="#home" role="tab" aria-controls="home" aria-selected="true"><i class="feather-home mr-2"></i><span class="vendor_counts"></span></a>
                </li>
            </ul>
            <div class="text-center py-5 not_found_div" style="display:none">
                <p class="h4 mb-4"><i class="feather-search bg-primary rounded p-2"></i></p>
                <p class="font-weight-bold text-dark h5">{{ trans('lang.nothing_found') }} </p>
                <p>{{ trans('lang.please_try_again') }} </p>
            </div>
            <div class="tab-content" id="myTabContent">
                <div class="tab-pane fade show active" id="home" role="tabpanel" aria-labelledby="home-tab">
                    <div class="container mt-4 mb-4 p-0">
                        <div id="append_list1" class="res-search-list-1"></div>
                    </div>
                </div>
            </div>
            <ul class="nav nav-tabs border-0" id="myTab2" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link active border-0 bg-light text-dark rounded" id="home-tab" data-toggle="tab" href="#home" role="tab" aria-controls="home" aria-selected="true"><i class="feather-home mr-2"></i><span class="products_counts"></span></a>
                </li>
            </ul>
            <div class="tab-content" id="myTabContent">
                <div class="tab-pane fade show active" id="home" role="tabpanel" aria-labelledby="home-tab">
                    <div class="container mt-4 mb-4 p-0">
                        <div id="append_list2" class="res-search-list-1">
                        </div>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="profile" role="tabpanel" aria-labelledby="profile-tab">
                <div class="row d-flex align-items-center justify-content-center py-5">
                    <div class="col-md-4 py-5">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    var currentCurrency = '';
    var currencyAtRight = false;
    var placeholderImage = '';
    var placeholder = database.collection('settings').doc('placeHolderImage');
    placeholder.get().then(async function(snapshotsimage) {
        var placeholderImageData = snapshotsimage.data();
        placeholderImage = placeholderImageData.image;
    })
    var isSelfDeliveryGlobally = false;
    var refGlobal = database.collection('settings').doc("globalSettings");
    refGlobal.get().then(async function(
        settingSnapshots) {
        if (settingSnapshots.data()) {
            var settingData = settingSnapshots.data();
            if (settingData.isSelfDelivery) {
                isSelfDeliveryGlobally = true;
            }
        }
    })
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
    var productsref = database.collection('vendor_products').where('section_id', '==', section_id).where('publish', '==', true);
    var vendorsref = database.collection('vendors').where('section_id', '==', section_id);
    var append_list = document.getElementById('append_list1');
    var append_list2 = document.getElementById('append_list2');
    var productdata = [];
    var vendordata = [];
    var inValidVendors = [];
    
    async function getProductList() {
        var vendorIds = [];
        var vendorsSnapshots = await database.collection('vendors').where('zoneId', '==', user_zone_id).get();
        if (vendorsSnapshots.docs.length > 0) {
            vendorsSnapshots.docs.forEach((listval) => {
                if (!inValidVendors.includes(listval.id) && storeMatchesRegion(listval.data())) {
                    vendorIds.push(listval.id);
                }
            });
        }
        var vendorIdsChunk = [];
        // Split vendor IDs into chunks of 10
        while (vendorIds.length > 0) {
            vendorIdsChunk.push(vendorIds.splice(0, 10));
        }
        // Fetch products for each chunk
        await Promise.all(
            vendorIdsChunk.map(async (vendorIds) => {
                const productsnapshot = await productsref.where("vendorID", "in", vendorIds).get();
                productsnapshot.docs.forEach((listval) => {
                    const val = listval.data();
                    productdata.push(val);
                });
            })
        );
    }

    async function getVendorList() {
        vendorsref.where('zoneId', '==', user_zone_id).get().then(async function(vendorsnapshot) {
            vendorsnapshot.docs.forEach((listval) => {
                var val = listval.data();
                if (!inValidVendors.includes(listval.id) && storeMatchesRegion(val)) {
                    vendordata.push(val);
                }
            });
        });
    }

    $(document).ready(async function() {
        jQuery("#overlay").show();
        inValidVendors = await getInvaidUserIds();
        /* The render loops below test each store synchronously. */
        await discoveryRegionsReady;
        priceData = await fetchVendorPriceData();
        /* Whether this customer may see wholesale at all - awaited before any
         * card is drawn, because the filter below depends on the answer. */
        await businessAccountReady;
        await getProductList();
        getVendorList();
        getResults();
        $(".food_search").keypress(function(e) {
            if (e.which == 13) {
                getResults();
            }
        })
        $(".search_food_btn").click(function() {
            getResults();
        });
    });
    async function getResults() {
        var vendors = [];
        var foodsearch = $(".food_search").val();
        var filter_product = [];
        var products = [];
        var groupedData = {};
        if (foodsearch != '') {
            productdata.forEach((listval) => {
                var data = listval;
                if (!groupedData[data.vendorID]) {
                    groupedData[data.vendorID] = [];
                }
                groupedData[data.vendorID].push(data);
            });
            var alldata = [];
            await Promise.all(Object.keys(groupedData).map(async (vendorID) => {
                let groupedProducts = groupedData[vendorID];
                inValidProductIds = await getUserItemLimit(vendorID);
                groupedProducts = groupedProducts.filter(product => !inValidProductIds.includes(product.id));
                alldata = alldata.concat(groupedProducts);
            }));
            alldata.forEach((listval) => {
                var data = listval;
                var Name = spideliSearchNorm(data.name);   // F87: no accents, no case
                var Ans = Name.indexOf(spideliSearchNorm(foodsearch));
                if (Ans > -1) {
                    filter_product.push(data);
                    products.push(data.vendorID);
                }
            })
            if (products.length > 0) {
                /* F48: each store selling a matching product, once (".exist" never matched: they were never listed). */
                var productVendorIds = products.filter(function (v, k) { return v && products.indexOf(v) === k; });
                for (i = 0; i < productVendorIds.length; i++) {
                    var vendorId = productVendorIds[i];
                    await database.collection('vendors').doc(vendorId).get().then(async function(snapshotss) {
                        if (snapshotss.exists) {
                            var vendor_data = snapshotss.data();
                            if (!inValidVendors.includes(vendor_data.author) && storeMatchesRegion(vendor_data)) {
                                vendors.push(vendor_data);
                            }
                        }
                    });
                }
            }
            vendordata.forEach((listval) => {
                var data = listval;
                var Name = spideliSearchNorm(data.title);   // F87
                var Ans = Name.indexOf(spideliSearchNorm(foodsearch));
                if (Ans > -1) {
                    if (!inValidVendors.includes(data.author) && storeMatchesRegion(data)) {
                        vendors.push(data);
                    }
                }
            });
        } else {
            await vendorsref.where('zoneId', '==', user_zone_id).get().then(async function(snapshots) {
                if (snapshots != undefined) {
                    snapshots.docs.forEach((listval) => {
                        var datas = listval.data();
                        if (!inValidVendors.includes(datas.author) && storeMatchesRegion(datas)) {
                            vendors.push(datas);
                        }
                    });
                }
            });
            $('#myTab2').hide();
        }
        var html_keypress = '';
        /* F48: a store found by its name and by its products is listed once */
        vendors = vendors.filter(function (v, k) { return v && vendors.findIndex(function (w) { return w && w.id === v.id; }) === k; });
        html_keypress = buildHTML(vendors);
        product_keypress = buildProductHTML(filter_product);
        if (html_keypress == '' && product_keypress == '') {
            $(".not_found_div").show();
            append_list.innerHTML = '';
            append_list2.innerHTML = '';
            $(".vendor_counts").text('Stores (0)');
            $(".products_counts").text('Products (0)');
            jQuery("#overlay").hide();
        } else if (html_keypress != '' || product_keypress != '') {
            $(".not_found_div").hide();
            append_list.innerHTML = '';
            append_list.innerHTML = html_keypress;
            append_list2.innerHTML = '';
            append_list2.innerHTML = product_keypress;
            jQuery("#overlay").hide();
        }
    }
    function buildHTML(alldata) {
        var html = '';
        var count = 0;
        var vendorCount = 0;
        alldata.forEach((listval) => {
            count++;
            var val = listval;
            if (val != undefined) {
                if (count == 1) {
                    html = html + '<div class="row">';
                }
                productStoreImage = val.photo;
                productStoreTitle = val.title;
                var view_vendor_details = "{{ route('vendor', ':id') }}";
                view_vendor_details = view_vendor_details.replace(':id', val.id);
                checkVendorExist(val.id);
                var rating = 0;
                var reviewsCount = 0;
                var status = 'Closed';
                var statusclass = "closed";
                if (val.hasOwnProperty('reststatus') && val.reststatus) {
                    status = 'Open';
                    statusclass = "open";
                }
                if (val.hasOwnProperty('reviewsSum') && val.reviewsSum > 0 && val.hasOwnProperty('reviewsCount') && val.reviewsCount > 0) {
                    rating = (val.reviewsSum / val.reviewsCount);
                    reviewsCount = val.reviewsCount;
                    rating = Math.round(rating * 10) / 10;
                    rating = parseInt(rating);
                }
                if (productStoreImage == '' || productStoreImage == null) {
                    productStoreImage = placeholderImage
                }
                var ratinghtml = '<ul class="rating-stars list-unstyled"><li>';
                if (rating >= 1) {
                    ratinghtml = ratinghtml + '<i class="feather-star star_active"></i>';
                } else {
                    ratinghtml = ratinghtml + '<i class="feather-star"></i>';
                }
                if (rating >= 2) {
                    ratinghtml = ratinghtml + '<i class="feather-star star_active"></i>';
                } else {
                    ratinghtml = ratinghtml + '<i class="feather-star"></i>';
                }
                if (rating >= 3) {
                    ratinghtml = ratinghtml + '<i class="feather-star star_active"></i>';
                } else {
                    ratinghtml = ratinghtml + '<i class="feather-star"></i>';
                }
                if (rating >= 4) {
                    ratinghtml = ratinghtml + '<i class="feather-star star_active"></i>';
                } else {
                    ratinghtml = ratinghtml + '<i class="feather-star"></i>';
                }
                if (rating == 5) {
                    ratinghtml = ratinghtml + '<i class="feather-star star_active"></i>';
                } else {
                    ratinghtml = ratinghtml + '<i class="feather-star"></i>';
                }
                ratinghtml = ratinghtml + '</li></ul>';
                html = html + '<div class="col-md-3 pb-3"><div class="list-card bg-white h-100 rounded overflow-hidden position-relative shadow-sm"><div class="list-card-image">';
                html = html + '<div class="star position-absolute"><span class="badge badge-success"><i class="feather-star"></i>' + rating + ' (' + reviewsCount + '+)</span></div>';
                html = html + '<div class=""><div class="offer-icon position-absolute free-delivery-' + val.id + '"></div><a href="' + view_vendor_details + '" class="check_vendor_' + val.id + '"><img alt="#" src="' + productStoreImage + '" onerror="this.onerror=null;this.src=\'' + placeholderImage + '\'" class="img-fluid item-img w-100"></a></div>';
                html = html + '</div>';
                html = html + '<div class="p-3 position-relative">';
                html = html + '<div class="list-card-body" ><h6 class="mb-1"><a href="' + view_vendor_details + '" class="text-black check_vendor_' + val.id + '">' + productStoreTitle + '</a></h6><p class="text-gray mb-3"><span class="fa fa-map-marker"></span> ' + val.location + '</p>' + ratinghtml + '</div>';
                html = html + '</div></div></div>';
                if (count == 4) {
                    html = html + '</div>';
                    count = 0;
                }
                vendorCount++;
            }
            checkSelfDeliveryForVendor(val.id);
        });
        $(".vendor_counts").text('Stores (' + vendorCount + ')');
        return html;
    }
    function buildProductHTML(allProductdata) {
        allProductdata = withoutHiddenWholesale(allProductdata);

        var html = '';
        var count = 0;
        var productCount = 0;
        var alldata = [];
        if (allProductdata != undefined && allProductdata != '') {
            $('#myTab2').show();
            var groupedData = {};
            allProductdata.forEach((listval) => {
                count++;
                var val = listval;
                if (count == 1) {
                    html = html + '<div class="row">';
                }
                var product_id_single = val.id;
                var view_product_details = "{{ route('productdetail', ':id') }}";
                view_product_details = view_product_details.replace(':id', product_id_single);
                checkVendorExist(val.vendorID, val.id);
                var rating = 0;
                var reviewsCount = 0;
                if (val.hasOwnProperty('reviewsSum') && val.reviewsSum != 0 && val.hasOwnProperty('reviewsCount') && val.reviewsCount != 0) {
                    rating = (val.reviewsSum / val.reviewsCount);
                    rating = Math.round(rating * 10) / 10;
                    reviewsCount = val.reviewsCount;
                }
                html = html + '<div class="col-md-3 product-list"><div class="list-card position-relative"><div class="list-card-image">';
                if (val.photo) {
                    photo = val.photo;
                } else {
                    photo = placeholderImage;
                }
                html = html + '<a href="' + view_product_details + '" class="check_product_' + val.id + '"><img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImage + '\'" class="img-fluid item-img w-100"></a></div><div class="py-2 position-relative"><div class="list-card-body position-relative"><h6 class="mb-1"><a href="' + view_product_details + '" class="arv-title check_product_' + val.id + '">' + val.name + '</a></h6>';
                let final_price = priceData[val.id];
                if (val.item_attribute && val.item_attribute.variants?.length > 0) {
                    let variantPrices = val.item_attribute.variants.map(v => v.variant_price);
                    let minPrice = Math.min(...variantPrices);
                    let maxPrice = Math.max(...variantPrices);
                    let or_price = minPrice !== maxPrice ?
                        `${getProductFormattedPrice(final_price.min)} - ${getProductFormattedPrice(final_price.max)}` :
                        getProductFormattedPrice(final_price.max);
                    html = html + '<span class="text-gray mb-0 pro-price ">' + or_price + '</span>';
                } else if (val.hasOwnProperty('disPrice') && val.disPrice != '' && val.disPrice != '0') {
                    var or_price = getProductFormattedPrice(parseFloat(final_price.price));
                    var dis_price = getProductFormattedPrice(parseFloat(final_price.dis_price));
                    html = html + '<span class="text-gray mb-0 pro-price ">' + dis_price + '  <s>' + or_price + '</s></span>';
                } else {
                    var or_price = getProductFormattedPrice(parseFloat(final_price.price));
                    html = html + '<span class="text-gray mb-0 pro-price ">' + or_price + '</span>';
                }
                /* The wholesale tier, so a bulk price is visible while browsing
                 * rather than only on the product page. */
                html = html + wholesaleBadgeHtml(final_price);
                html = html + '<div class="star position-relative"><span class="badge badge-success "><i class="feather-star"></i>' + rating + ' (' + reviewsCount + ')</span></div>';
                html = html + '</div>';
                html = html + '</div></div></div>';
                if (count == 4) {
                    html = html + '</div>';
                    count = 0;
                }
                productCount++;
            });
            html = html + '</div>';
        }
        $(".products_counts").text('products (' + productCount + ')');
        return html;
    }
    /* F48 (client, 7 Dec 2026): a product result links to its own product page, a store result to its store. Before, every
     * result of one store shared the marker check_vendor_{store}, and this check rewrote all of them: the store's result
     * set them to the shop page and each product's result to its own product, the last one to finish winning - clicking a
     * product opened the shop, or another product. Now product links are check_product_{product}. The store is read once
     * per search; a store that no longer exists, or whose owner was deleted, still disables its links. */
    var searchVendorOk = {};
    function searchVendorExists(vendorId) {
        if (!searchVendorOk[vendorId]) {
            searchVendorOk[vendorId] = database.collection('vendors').where('id', '==', vendorId).get().then(function (resultCheckVendor) {
                if (resultCheckVendor.docs.length === 0) { return false; }
                var vendorData = resultCheckVendor.docs[0].data();
                return database.collection('users').where('id', '==', vendorData.author).get().then(function (resultCheckUser) {
                    return resultCheckUser.docs.length > 0;
                });
            }).catch(function () { return true; });   // could not read: keep the link (it was drawn right)
        }
        return searchVendorOk[vendorId];
    }
    async function checkVendorExist(vendorId, productId = '') {
        var ok = await searchVendorExists(vendorId);
        // looked up after the wait: the results are put on the page right after they are built
        var links = productId === '' ? $('.check_vendor_' + vendorId) : $('.check_product_' + productId);
        if (!ok) {
            links.attr('href', 'javascript:void(0)');
        } else if (productId === '') {
            links.attr('href', "{{ route('vendor', ':id') }}".replace(':id', vendorId));
        } else {
            links.attr('href', "{{ route('productdetail', ':id') }}".replace(':id', productId));
        }
    }
    function checkSelfDeliveryForVendor(vendorId) {
        setTimeout(function() {
            database.collection('vendors').doc(vendorId).get().then(async function(snapshots) {
                if (snapshots.exists) {
                    var data = snapshots.data();
                    if (data.hasOwnProperty('isSelfDelivery') && data.isSelfDelivery != null && data.isSelfDelivery != '') {
                        if (data.isSelfDelivery && isSelfDeliveryGlobally) {
                            $('.free-delivery-' + vendorId).html('<span><img src="{{ asset('img/free_delivery.png') }}" width="100px"> {{ trans('lang.free_delivery') }}</span>');
                        }
                    }
                }
            })
        }, 3000);
    }
</script>
