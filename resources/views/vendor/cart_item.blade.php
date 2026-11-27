
<?php if(@$order_complete){ ?>
    <div class="d-flex siddhi-cart-item-profile bg-white p-3">
        <p>{{ trans('lang.your_order_placed_successfully') }}</p>
    </div>
<?php } ?>

<div class="sidebar-header p-3">
    <h3 class="font-weight-bold h6 w-100">{{ trans('lang.cart') }}</h3>
</div>

<?php 

if(@$cart['item']){  ?>
    <?php
    /* #115: a cart with several stores (MultiStoreCart): each store's delivery, coupon share, offer and tip share */
    $ms = \App\Services\MultiStoreCart::active($cart) ? \App\Services\MultiStoreCart::summary($cart) : null;
    $msMulti = $ms && $ms['count'] > 1;
    if ($ms) {
        if (!empty($cart['coupon']['discountType'])) {
            $cart['coupon']['discountType'] = 'Fix Price';
            $cart['coupon']['discount'] = $ms['totals']['couponDiscount'];
        }
        $cart['specialOfferDiscount'] = $ms['totals']['specialDiscount'];
        $cart['specialOfferType'] = 'amount';
        $cart['specialOfferDiscountVal'] = $ms['totals']['specialDiscount'];
    }
    ?>
    <?php if($msMulti){ ?>
    <div class="alert alert-info mx-3 mt-2 mb-0 small ms-cart-notice">
        <i class="feather-shopping-bag"></i> {{ trans('lang.ms_cart_notice', ['count' => $ms['count'] ?? 0]) }}
    </div>
    <?php } ?>

    <?php
    $item_count = 0;
    $total_price = 0;
    $total_item_price = 0;
    if (@$cart['tip_amount']) {
        $tip_amount = $cart['tip_amount'];
    } else {
        $tip_amount = '';
    }
    if (@$cart['coupon_code']) {
        $coupon_code = $cart['coupon_code'];
    } else {
        $coupon_code = '';
    }
    ?>

<?php 

foreach ($cart['item'] as $key => $value_vendor) {  

        if(isset($key) && !empty($key) && count($value_vendor) > 0){
            $item_count++;  
        }
        ?>

<div class="bg-white p-3 sidebar-item-list ms-store-block" data-store-id="<?php echo e($key); ?>">

    <?php if(count($value_vendor) > 0){ ?>

    <?php if($msMulti){ ?>
    <h6 class="pb-2 ms-store-title"><i class="feather-shopping-bag"></i> <?php echo e($ms['stores'][$key]['name'] ?? ''); ?></h6>
    <?php } else { ?>
    <h6 class="pb-3">{{ trans('lang.item') }}</h6>
    <?php } ?>

    <?php if($item_count === 1){ ?>
    <input type="hidden" name="main_vendor_id" value="<?php echo @$key; ?>" id="main_vendor_id">
    <?php } ?>

    <?php foreach ($value_vendor as $key1 => $value_item) { ?>

    <div class="product-item gold-members row align-items-center py-2 border mb-2 rounded-lg m-0" id="item_<?php echo @$key1; ?>" data-id="<?php echo @$key1; ?>">

        <input type="hidden" id="price_<?php echo @$key1; ?>" value="<?php echo floatval($value_item['price']); ?>">
        <input type="hidden" id="dis_price_<?php echo @$key1; ?>" value="<?php echo floatval($value_item['dis_price']); ?>">
        <input type="hidden" id="item_price_<?php echo @$key1; ?>" value="<?php echo floatval($value_item['item_price']); ?>">
        <input type="hidden" id="photo_<?php echo @$key1; ?>" value="<?php echo $value_item['image']; ?>">
        <input type="hidden" id="name_<?php echo @$key1; ?>" value="<?php echo @$value_item['name']; ?>">
        <input type="hidden" id="quantity_<?php echo @$key1; ?>" value="<?php echo $value_item['quantity']; ?>">
        <input type="hidden" id="variant_info_<?php echo @$key1; ?>" value="<?php echo @$value_item['variant_info'] ? base64_encode(json_encode($value_item['variant_info'])) : ''; ?>">
        <input type="hidden" id="category_id_<?php echo @$key1; ?>" value="<?php echo $value_item['category_id']; ?>">
        <input type="hidden" id="is_wholesale_<?php echo @$key1; ?>" value="<?php echo !empty($value_item['is_wholesale']) ? '1' : '0'; ?>">
        <?php
        /* The tier the line is actually being charged on, not the first one the
           product offers - a line of 500 records the 500 tier. Falls back to the
           older single-tier field for a cart built before tiers existed. */
        $appliedMinQty = $value_item['wholesale_applied_min_qty'] ?? '';
        if ($appliedMinQty === '' || $appliedMinQty === null) {
            $appliedMinQty = $value_item['wholesale_min_qty'] ?? '';
        }
        ?>
        <input type="hidden" id="wholesale_min_qty_<?php echo @$key1; ?>" value="<?php echo $appliedMinQty; ?>">
        
        <div class="media align-items-center col-md-6">
            
            <div class="media-body">
                <div class="m-0 product-name d-flex align-items-center">
                    <?php
                    if (isset($value_item['variant_info']) && !empty($value_item['variant_info'])) {
                        if (!empty($value_item['variant_info']['variant_image'])) {
                            echo '<img src="' . $value_item['variant_info']['variant_image'] . '" class="img-responsive img-rounded" style="max-height: 40px; max-width: 25px;">';
                        }
                    } else {
                        echo '<img src="' . $value_item['image'] . '" class="img-responsive img-rounded" style="max-height: 40px; max-width: 25px;">';
                    }
                    ?>
                    <div class="item-details">
                        <p style="margin: 0; font-size: 12px; color: #555;">
                            <?php echo $value_item['name']; ?>
                        </p>
                    </div>
                </div>
                <?php
                if (isset($value_item['variant_info']) && !empty($value_item['variant_info'])) {
                    echo '<div class="variant-info">';
                    echo '<ul>';
                    foreach ($value_item['variant_info']['variant_options'] as $label => $value) {
                        echo '<li class="variant"><span class="label">' . $label . '</span>&nbsp;<span class="value">' . $value . '</span></li>';
                    }
                    echo '</ul>';
                    echo '</div>';
                }
                ?>
                <?php
                /* Point 68: each add-on at its own quantity, with its own
                 * stepper (0 removes that add-on, never the line). A legacy
                 * line - added before this - shows its add-ons at the product's
                 * quantity, which is what it is charged, with no steppers. */
                $cartLineAddons = (isset($value_item['addons']) && is_array($value_item['addons']))
                    ? \App\Support\OrderLineAddons::clean($value_item['addons']) : null;
                $cartLegacyNames = [];
                if ($cartLineAddons === null && @is_array($value_item['extra'])) {
                    foreach ($value_item['extra'] as $legacyName) {
                        $legacyName = trim(str_replace('"', '', (string)$legacyName));
                        if ($legacyName !== '') {
                            $cartLegacyNames[] = $legacyName;
                        }
                    }
                }
                $cartAddonDigits = (int)(@$cart['decimal_degits'] ?: 0);
                $cartMoney = function ($amount) use ($cartAddonDigits) {
                    return '<span class="currency-symbol-left"></span>' . number_format((float)$amount, $cartAddonDigits) . '<span class="currency-symbol-right"></span>';
                };
                if (@is_array($value_item['extra'])) {
                    foreach ($value_item['extra'] as $extra) { ?>
                    <input type="hidden" class="extras_<?php echo @$key1; ?>" value="<?php echo htmlspecialchars((string)$extra, ENT_QUOTES); ?>">
                <?php }
                }
                if ($cartLineAddons !== null) { ?>
                    <input type="hidden" id="addons_json_<?php echo @$key1; ?>" value="<?php echo htmlspecialchars(json_encode($cartLineAddons), ENT_QUOTES); ?>">
                <?php }
                /* The add-ons are shown full width under the product row (see
                 * the end of this item), not squeezed into this half column. */
                ob_start();
                if ($cartLineAddons || $cartLegacyNames) { ?>
                <div class="line-addons cart-line-addons">
                    <div class="cart-addons-head"><span>{{ trans('lang.cart_addons') }}</span><span><?php echo $cartMoney(\App\Support\OrderLineAddons::total($value_item)); ?></span></div>
                    <?php if ($cartLineAddons) { foreach ($cartLineAddons as $cartAddon) { ?>
                    <div class="cart-addon">
                        <div class="cart-addon-text">
                            <div class="cart-addon-name"><?php echo htmlspecialchars($cartAddon['name'], ENT_QUOTES); ?></div>
                            <div class="cart-addon-calc"><?php echo (int)$cartAddon['quantity']; ?> &times; <?php echo $cartMoney($cartAddon['price']); ?> = <strong><?php echo $cartMoney($cartAddon['price'] * $cartAddon['quantity']); ?></strong></div>
                        </div>
                        <span class="cart-addon-stepper">
                            <button type="button" class="cart-addon-step" data-step="-1" data-id="<?php echo $key1; ?>" data-vendor="<?php echo $key; ?>" data-name="<?php echo htmlspecialchars($cartAddon['name'], ENT_QUOTES); ?>" data-qty="<?php echo (int)$cartAddon['quantity']; ?>"><i class="feather-minus"></i></button>
                            <span class="cart-addon-count"><?php echo (int)$cartAddon['quantity']; ?></span>
                            <button type="button" class="cart-addon-step" data-step="1" data-id="<?php echo $key1; ?>" data-vendor="<?php echo $key; ?>" data-name="<?php echo htmlspecialchars($cartAddon['name'], ENT_QUOTES); ?>" data-qty="<?php echo (int)$cartAddon['quantity']; ?>"><i class="feather-plus"></i></button>
                        </span>
                    </div>
                    <?php } } else { foreach ($cartLegacyNames as $legacyName) { ?>
                    <div class="cart-addon">
                        <div class="cart-addon-text">
                            <div class="cart-addon-name"><?php echo htmlspecialchars($legacyName, ENT_QUOTES); ?></div>
                        </div>
                        <span class="cart-addon-stepper"><span class="cart-addon-count">&times;<?php echo (int)$value_item['quantity']; ?></span></span>
                    </div>
                    <?php } } ?>
                </div>
                <?php }
                $cartAddonsBlock = ob_get_clean(); ?>
                <input type="hidden" id="extras_price_<?php echo @$key1; ?>" value="<?php echo @$value_item['extra_price']; ?>">
                <input type="hidden" id="vegs_<?php echo @$key1; ?>" value="<?php echo @$value_item['veg']; ?>">
                <?php
                /* Sold in packs. Said here as well as on the product page,
                 * because the minus button appearing to do nothing at the
                 * floor is otherwise indistinguishable from a broken cart. */
                $saleMinimum = 0;
                if (($value_item['sale_type'] ?? 'both') === 'wholesale') {
                    $saleTiers = $value_item['wholesale_tiers'] ?? [];
                    $saleMinimum = !empty($saleTiers)
                        ? (int) $saleTiers[0]['minQty']
                        : (int) ($value_item['wholesale_min_qty'] ?? 0);
                }
                ?>
                <?php if ($saleMinimum > 1) { ?>
                    <div class="item-wholesale-minimum">
                        <span class="badge badge-dark"><?php echo str_replace(':count', $saleMinimum, trans('lang.wholesale_only_minimum')); ?></span>
                    </div>
                <?php } ?>
                <?php if(@$value_item['is_wholesale']){ ?>
                    <div class="item-wholesale">
                        <span class="badge badge-info">{{ trans('lang.wholesale_applied') }}</span>
                        <?php if (!empty($appliedMinQty)) { ?>
                            <span class="badge badge-light"><?php echo str_replace(':count', $appliedMinQty, trans('lang.wholesale_from_units')); ?></span>
                        <?php } ?>
                    </div>
                <?php } ?>
                <?php if(@$value_item['taxLabel']){ ?>
                    <div class="item-tax">
                        <span class="label">{{ trans('lang.tax') }}:</span>&nbsp;
                        <span class="text-dark">
                            {{ $value_item['taxLabel'] }}
                        </span>
                    </div>
                <?php } ?>
            </div>
        </div>
        <div class="d-flex align-items-center count-number-box col-md-5">
            <span class="count-number float-right">
                <button type="button" data-vendor="<?php echo $key; ?>" data-id="<?php echo $key1; ?>"
                    data-vendor-id="<?php echo @$key; ?>" <?php if (isset($value_item['variant_info']) && !empty($value_item['variant_info'])) {
                                $varient_qty = $value_item['variant_info']['variant_qty'];
                                ?> data-vqty="<?php echo $varient_qty; ?>"
                    data-vqtymsg="{{ trans('lang.invalid_stock_qty') }}" <?php }else{ ?>
                    data-vqty="<?php echo $value_item['stock_quantity']; ?>" data-vqtymsg="{{ trans('lang.invalid_stock_qty') }}"
                    <?php } ?> class="count-number-input-cart btn-sm left dec btn btn-outline-secondary">
                    <i class="feather-minus"></i>
                </button>
                <input class="count-number-input count_number_<?php echo $key1; ?>" type="text" readonly
                    value="<?php echo $value_item['quantity']; ?>">
                <button type="button" data-vendor="<?php echo $key; ?>" data-id="<?php echo $key1; ?>"
                    <?php if (isset($value_item['variant_info']) && !empty($value_item['variant_info'])) {
                                $varient_qty = $value_item['variant_info']['variant_qty'];
                                ?> data-vqty="<?php echo $varient_qty; ?>"
                    data-vqtymsg="{{ trans('lang.invalid_stock_qty') }}" <?php }else{ ?>
                    data-vqty="<?php echo $value_item['stock_quantity']; ?>" data-vqtymsg="{{ trans('lang.invalid_stock_qty') }}"
                    <?php } ?>
                    class="count-number-input-cart btn-sm right inc btn btn-outline-secondary count_number_right"
                    data-vendor-id="<?php echo @$key; ?>">
                    <i class="feather-plus"></i>
                </button></span>
            <p class="text-gray mb-0 float-right ml-3 text-muted small">
                <span class="currency-symbol-left"></span>
                <span class="cart_iteam_total_<?php echo $key1; ?>">
                    <?php
                    $totalItemPrice = \App\Support\OrderLineAddons::cartLineTotal($value_item);   // point 68: own add-on quantities
                    $digit_decimal = 0;
                    if (@$cart['decimal_degits']) {
                        $digit_decimal = $cart['decimal_degits'];
                    }
                    echo number_format($totalItemPrice, $digit_decimal);
                    ?>
                </span>
                <span class="currency-symbol-right"></span>
            </p>
        </div>

        <div class="close remove_item col-md-1" data-vendor="<?php echo $key; ?>" data-vendor-id="<?php echo @$key; ?>" data-id="<?php echo $key1; ?>"><i class="fa fa-times"></i></div>

        <?php if ($cartAddonsBlock !== '') { ?>
        <div class="col-12 cart-addons-col"><?php echo $cartAddonsBlock; ?></div>
        <?php } ?>

    </div>

    <?php $total_price = $total_price + $totalItemPrice; ?>

    <?php } ?>

    <?php } ?>

</div>

    <?php } ?>

    <?php $total_item_price = $total_price; ?>

<style>
    /* Point 68: the cart's add-ons, as cards like the product page. */
    .cart-addons-col { padding: 6px 12px 4px; }
    .cart-line-addons { margin: 0; font-size: 13px; }
    .cart-line-addons .cart-addons-head { display: flex; justify-content: space-between; align-items: center;
        font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #777;
        border-top: 1px dashed #e2e2e2; padding-top: 8px; margin-bottom: 6px; }
    .cart-line-addons .cart-addons-head span:last-child { color: #222; font-size: 13px; letter-spacing: 0; }
    .cart-line-addons .cart-addon { display: flex; align-items: center; gap: 10px; padding: 7px 10px; margin-bottom: 6px;
        border: 1px solid #ececec; border-radius: 8px; background: #fafafa; }
    .cart-line-addons .cart-addon-text { flex: 1 1 auto; min-width: 0; }
    .cart-line-addons .cart-addon-name { font-weight: 600; color: #222; line-height: 1.3; }
    .cart-line-addons .cart-addon-calc { font-size: 12px; color: #777; margin-top: 1px; }
    .cart-line-addons .cart-addon-calc strong { color: #222; font-weight: 600; }
    .cart-line-addons .cart-addon-stepper { display: inline-flex; align-items: center; flex: 0 0 auto;
        border: 1px solid #dcdcdc; border-radius: 6px; background: #fff; overflow: hidden; }
    .cart-line-addons .cart-addon-step { width: 28px; height: 28px; border: 0; background: transparent; color: #555;
        display: inline-flex; align-items: center; justify-content: center; padding: 0; cursor: pointer; }
    .cart-line-addons .cart-addon-step:hover { background: #f3f3f3; }
    .cart-line-addons .cart-addon-step:disabled { opacity: .5; cursor: default; }
    .cart-line-addons .cart-addon-count { min-width: 24px; text-align: center; font-weight: 600; color: #ff683a; padding: 0 2px; }
</style>

<?php if($item_count > 0){ ?>

    <div class="bg-white px-3 clearfix">
        <div class="border-bottom pb-3">
            <div class="input-group-sm mb-2 input-group">
                <input placeholder="{{ trans('lang.promo_help') }}" data-vendor="<?php echo @$key1; ?>"
                    data-vendor-id="<?php echo @$cart['vendor']['id']; ?>" value="<?php echo @$cart['coupon']['coupon_code']; ?>" id="coupon_code" type="text"
                    class="form-control">
                <div class="input-group-append">
                    <button type="button" class="btn btn-primary" id="apply-coupon-code"
                        data-vendor-id="<?php echo @$cart['vendor']['id']; ?>">
                        <i class="feather-percent"></i> {{ trans('lang.apply') }}
                    </button>
                </div>
            </div>
            @if(isset($cart['coupon']) && !empty($cart['coupon']['coupon_code']))
            <div class="remove-coupon text-right">
                <a href="javascript:void(0)" class="text-primary">{{ trans('lang.remove_discount') }}</a>
            </div>
            @endif
        </div>
    </div>

    <?php if (@$_COOKIE['service_type'] == "Multivendor Delivery Service"){ ?>
    <div class="bg-white px-3 clearfix schedule-order pt-3">
        <div class="border-bottom pb-3">
            <h3>{{ trans('lang.schedule_order') }}</h3>
            <span class="text-dark">
                <input type="datetime-local" id="scheduleTime" class="scheduleTime" name="scheduleTime"
                    value="<?php if (@$cart['scheduleTime']) {
                        echo $cart['scheduleTime'];
                    } ?>">
            </span>
        </div>
    </div>
    <?php } ?>

    <div class="bg-white p-3 clearfix delivery-box" style="<?php if(!@$cart['item']){ ?> display:none; <?php } ?>">
        <h3>{{ trans('lang.delivery_option') }}</h3>
        <div class="delevery-option">
            <?php $delivery_option = '';
            if (@$cart['delivery_option']) {
                $delivery_option = $cart['delivery_option'];
            } else {
                $delivery_option = @$cart['delivery_option'];
                Session::get('takeawayOption');
                if (Session::get('takeawayOption') == 'true') {
                    $delivery_option = 'takeaway';
                } else {
                    $delivery_option = 'delivery';
                }
            }
            ?>
            <input type="hidden" name="delivery_option" value="<?php echo $delivery_option; ?>">
            <?php if($delivery_option == "takeaway"){ ?>
            <label class="custom-control-labels"
                for="takeaway">{{ trans('lang.take_away') }}({{ trans('lang.free') }})</label>
            <?php }else{ ?>
            <label class="custom-control-labels" for="takeaway">{{ trans('lang.delivery') }}
                <?php if(@$cart['deliverychargemain'] && (@$cart['isSelfDelivery']===false || @$cart['isSelfDelivery']==="false") ){ ?> (<span class="currency-symbol-left"></span>
                <?php
                $digit_decimal = 0;
                if (@$cart['decimal_degits']) {
                    $digit_decimal = $cart['decimal_degits'];
                }
                echo number_format(@$cart['deliverychargemain'], $digit_decimal);
                ?>
                <span class="currency-symbol-right"></span> )
                <?php } ?>
            </label>
            <?php } ?>
        </div>
    </div>

    <div class="bg-white px-3 clearfix delevery-partner" style="<?php if(@$cart['delivery_option'] == "takeaway" ||(@$cart['isSelfDelivery']===true || @$cart['isSelfDelivery']==="true")){ ?> display:none; <?php } ?>">
        <div class="border-bottom py-3">
            <h3>{{ trans('lang.tip_your_delivery_partner') }}</h3>
            <span class="float-center">100% of the {{ trans('lang.tip_go_to_your_delivery_partner') }}</span>
            <div class="tip-box">
                <div class="custom-control custom-radio border-bottom py-2">
                    <input type="radio" name="tip" id="10" value="10"
                        class="this_tip custom-control-input
            <?php $digit_decimal = 0;
            if (@$cart['decimal_degits']) {
                $digit_decimal = $cart['decimal_degits'];
            }
            if (@$tip_amount == 10) {
                echo 'tip_checked';
            } ?>" <?php if(@$tip_amount == 10){ ?> checked
                        <?php } ?>>
                    <label class="custom-control-label" for="10"><span class="currency-symbol-left"></span>
                        <?php echo number_format(10, $digit_decimal); ?><span class="currency-symbol-right"></span></label>
                </div>
                <div class="custom-control custom-radio border-bottom py-2">
                    <input type="radio" name="tip" id="20" value="20"
                        class="this_tip custom-control-input
                    <?php if (@$tip_amount == 20) {
                        echo 'tip_checked';
                    } ?>" <?php if(@$tip_amount == 20){ ?>
                        checked <?php } ?>>
                    <label class="custom-control-label" for="20"><span
                            class="currency-symbol-left"></span><?php echo number_format(20, $digit_decimal); ?><span
                            class="currency-symbol-right"></span></label>
                </div>
                <div class="custom-control custom-radio border-bottom py-2">
                    <input type="radio" name="tip" id="30" value="30"
                        class="this_tip custom-control-input
                    <?php if (@$tip_amount == 30) {
                        echo 'tip_checked';
                    } ?>" <?php if(@$tip_amount == 30){ ?>
                        checked <?php } ?>>
                    <label class="custom-control-label" for="30"><span
                            class="currency-symbol-left"></span><?php echo number_format(30, $digit_decimal); ?><span
                            class="currency-symbol-right"></span></label>
                </div>
                <div class="custom-control custom-radio border-bottom py-2">
                    <input type="radio" name="tip" id="Other_tip" value="Other" class="custom-control-input"
                        <?php if($tip_amount && (@$tip_amount != 10 && @$tip_amount != 20 && @$tip_amount != 30)){ ?> checked <?php } ?>>
                    <label class="custom-control-label" for="Other_tip">{{ trans('lang.other') }}</label>
                </div>
                <div class="custom-control custom-radio border-bottom py-2" style="display: none;" id="add_tip_box">
                    <input type="number" onchange="tipAmountChange()" name="tip_amount" id="tip_amount"
                        value="<?php echo @$cart['tip_amount']; ?>" min="0" onkeydown="return noNegative(event)">
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white p-3 clearfix btm-total">
        
        <p class="mb-2">
            {{ trans('lang.sub_total') }}
            <span class="float-right text-dark">
                <span class="currency-symbol-left"></span>
                <?php
                $digit_decimal = 0;
                if (@$cart['decimal_degits']) {
                    $digit_decimal = $cart['decimal_degits'];
                }
                echo number_format($total_price, $digit_decimal);
                $subTotal = $total_price;
                ?>
                <span class="currency-symbol-right"></span>
            </span>
        </p>

        <?php  
            
            $discount_amount = 0; $coupon_id = ''; $coupon_code = ''; $discount = ''; $discountType = '';

            if(@$cart['coupon'] && $cart['coupon']['discountType']){ ?>

                <hr>
                <p class="mb-1 text-success">
                    <?php $discountType = $cart['coupon']['discountType'];
                    $coupon_code = $cart['coupon']['coupon_code'];
                    $coupon_id = @$cart['coupon']['coupon_id'];
                    $discount = $cart['coupon']['discount'];
                    if ($discountType == 'Fix Price') {
                        $discount_amount = $cart['coupon']['discount'];
                        $total = $total_price - $discount_amount;
                        if ($total < 0) {
                            $total = 0;
                        }
                        if ($discount_amount > $total) {
                            $discount_amount = $total;
                        }
                    } else {
                        $discount_amount = $cart['coupon']['discount'];
                        $discount_amount = ($total_item_price * $discount_amount) / 100;
                        $total = $total_price - $discount_amount;
                        if ($total < 0) {
                            $total = 0;
                        }
                        if ($discount_amount > $total) {
                            $discount_amount = $total;
                        }
                    }
                    ?>
                    {{ trans('lang.total') }} {{ trans('lang.discount') }} <span class="float-right text-success"><span
                            class="currency-symbol-left"></span>
                        <?php
                        $digit_decimal = 0;
                        if (@$cart['decimal_degits']) {
                            $digit_decimal = $cart['decimal_degits'];
                        }
                        echo number_format($discount_amount, $digit_decimal);
                        ?><span class="currency-symbol-right"></span></span>
                </p>

        <?php }else { ?>

            <?php $total = $total_price; ?>

        <?php } ?>

        <input type="hidden" id="subTotal" value="<?php echo $subTotal; ?>">
        <input type="hidden" id="discount_amount" value="<?php echo $discount_amount; ?>">
        <input type="hidden" id="coupon_id" value="<?php echo $coupon_id; ?>">
        <input type="hidden" id="coupon_code_main" value="<?php echo $coupon_code; ?>">
        <input type="hidden" id="discount" value="<?php echo $discount; ?>">
        <input type="hidden" id="discountType" value="<?php echo $discountType; ?>">

        <?php  
        
        $specialOfferDiscount = 0; $specialOfferType = ''; $specialOfferDiscountVal = 0;

        if(@$cart['specialOfferDiscount'] && $total_item_price > 0){
        ?>
            <p class="mb-1 text-success">
                <?php
                $specialOfferDiscount = $cart['specialOfferDiscount'];
                $specialOfferType = $cart['specialOfferType'];
                $specialOfferDiscountVal = $cart['specialOfferDiscountVal'];
                if ($specialOfferType == 'amount') {
                    $specialOfferDiscount = $specialOfferDiscountVal;
                } else {
                    $specialOfferDiscount = ($total_item_price * $specialOfferDiscountVal) / 100;
                }
                $specialOfferDiscount = round($specialOfferDiscount, 2);
                $total = $total - $specialOfferDiscount;
                if ($specialOfferDiscount > $total) {
                    $specialOfferDiscount = $total;
                }
                if ($total < 0) {
                    $total = 0;
                }
                $special_html = '';
                if ($specialOfferType == 'percentage') {
                    $special_html = '(' . $specialOfferDiscountVal . '%)';
                }
                ?>
                {{ trans('lang.special') }} {{ trans('lang.offer') }} {{ trans('lang.discount') }} <?php echo $special_html; ?><span
                    class="float-right text-success"><span class="currency-symbol-left"></span><?php
                    $digit_decimal = 0;
                    if (@$cart['decimal_degits']) {
                        $digit_decimal = $cart['decimal_degits'];
                    }
                    echo number_format($specialOfferDiscount, $digit_decimal);
                    ?><span
                        class="currency-symbol-right"></span></span>
            </p>
        
        <?php } ?>

        <input type="hidden" id="specialOfferDiscountAmount" value="<?php echo $specialOfferDiscount; ?>">
        <input type="hidden" id="specialOfferType" value="<?php echo $specialOfferType; ?>">
        <input type="hidden" id="specialOfferDiscountVal" value="<?php echo $specialOfferDiscountVal; ?>">

        <?php $total_item_price = $total_item_price - $discount_amount - $specialOfferDiscount; ?>
        
        <hr>
        
        <?php if($msMulti){ ?>
        {{-- #115: each store's delivery (its own distance and rules), then the total --}}
        <p class="mb-1">
            {{ trans('lang.deliveryCharge') }}
            <span class="float-right text-dark">{{ formatCurrency($cart['deliverycharge'] ?? 0, $cart['currencyData'] ?? []) }}</span>
        </p>
        <?php foreach($ms['stores'] as $msRow){ ?>
        <p class="mb-1 small text-muted pl-2 ms-store-delivery" data-store-id="<?php echo e($msRow['vendorId']); ?>">
            <?php echo e($msRow['name']); ?>
            <?php if(!$msRow['isSelfDelivery'] && $msRow['km'] > 0){ ?>(<?php echo number_format($msRow['km'], 2) . ' ' . e($msRow['distanceType']); ?>)<?php } ?>
            <span class="float-right">
                <?php if($msRow['isSelfDelivery']){ ?><span class="text-success">{{ trans('lang.free_delivery') }}</span><?php } else { ?>{{ formatCurrency($msRow['deliveryCharge'], $cart['currencyData'] ?? []) }}<?php } ?>
            </span>
        </p>
        @include('partials.traffic_pricing_note', ['trafficPricing' => $msRow['trafficPricing'] ?? null])
        <?php } ?>
        <?php $total = $total + (float)($cart['deliverycharge'] ?? 0); ?>
        <?php } else { ?>
        <p class="mb-2">
            {{ trans('lang.deliveryCharge') }} <span class="float-right text-dark"><?php if (@$cart['isSelfDelivery'] === false || @$cart['isSelfDelivery'] === 'false'){ ?><span
                    class="currency-symbol-left"></span><?php }?>
                <?php
                $digit_decimal = 0;
                if (@$cart['decimal_degits']) {
                    $digit_decimal = $cart['decimal_degits'];
                }
                if ($item_count && $total_price && @$cart['deliverycharge']) {
                    $total = $total + $cart['deliverycharge'];
                    echo number_format(@$cart['deliverycharge'], $digit_decimal);
                    
                } else {
                    if (@$cart['isSelfDelivery'] === true || @$cart['isSelfDelivery'] === 'true') { ?>
                        <span class="text-success">{{ trans('lang.free_delivery') }}</span>
                    <?php }else{ 
                        echo number_format(0, $digit_decimal);
                    } 
                }
                ?>
                <?php  if($item_count && $total_price && @$cart['deliverycharge']){ ?>
                <?php if (@$cart['isSelfDelivery'] === false || @$cart['isSelfDelivery'] === 'false'){ ?><span class="currency-symbol-right"></span><?php } ?><?php if(@$cart['deliverykm']){ ?>
                (<?php echo number_format($cart['deliverykm'], 2);
                echo $cart['distanceType']; ?>) <?php } ?> </span>
            <?php }?>
        </p>
        @if($item_count && $total_price && @$cart['deliverycharge'])
            @include('partials.traffic_pricing_note', ['trafficPricing' => $cart['deliveryTrafficPricing'] ?? null])
        @endif
        <?php } ?>

        
        @if(!empty($tip_amount))
        <hr>
        <p class="mb-2">
            {{ trans('lang.tip_amount') }} 
            <span class="float-right text-dark">
                {{ formatCurrency($tip_amount, $cart['currencyData']) }}
                <?php $total += $tip_amount; ?>
            </span>
        </p>
        @endif

        <hr>
        <p class="mb-2">
            {{ trans('lang.packaging_charge') }} 
            <span class="float-right text-dark">
                {{ formatCurrency($cart['packagingCharge'], $cart['currencyData']) }}
                <?php $total += $cart['packagingCharge']; ?>
            </span>
        </p>
        
        <hr>
        <p class="mb-2">
            {{ trans('lang.platform_charge') }} 
            <span class="float-right text-dark">
                {{ formatCurrency($cart['platformCharge'], $cart['currencyData']) }}
                <?php $total += $cart['platformCharge']; ?>
            </span>
        </p>
        
        @if(!empty($cart['taxBreakdownGrouped']))
            <hr>
            <h6>{{ trans('lang.tax_details') }}</h6>
            {{-- Item-level --}}
            @if($cart['taxScope'] === 'product')
                <p class="mb-1 text-muted">
                    {{ trans('lang.tax_on_item_total') }}:
                    <span class="float-right">
                        <span class="currency-symbol-left"></span>
                        {{ number_format(array_sum($cart['taxBreakdownGrouped']['item']), $cart['decimal_degits'] ?? 2) }}
                        <span class="currency-symbol-right"></span>
                    </span>
                </p>
                <hr class="my-1">
            @endif

            {{-- Order-level --}}
            @if($cart['taxScope'] === 'order')
                <p class="mb-1 text-muted">
                    {{ trans('lang.tax_on_order_total') }}:
                    <span class="float-right">
                        <span class="currency-symbol-left"></span>
                        {{ number_format(array_sum($cart['taxBreakdownGrouped']['order']), $cart['decimal_degits'] ?? 2) }}
                        <span class="currency-symbol-right"></span>
                    </span>
                </p>
                <hr class="my-1">
            @endif

            {{-- Delivery-level --}}
            @foreach($cart['taxBreakdownGrouped']['delivery'] ?? [] as $title => $amount)
                <p class="mb-1 text-muted">
                    {{ $title }} {{ trans('lang.tax_on_delivery_fee') }}:
                    <span class="float-right">
                        <span class="currency-symbol-left"></span>
                        {{ number_format($amount, $cart['decimal_degits'] ?? 2) }}
                        <span class="currency-symbol-right"></span>
                    </span>
                </p>
            @endforeach
            @if(!empty($cart['taxBreakdownGrouped']['delivery'])) <hr class="my-1"> @endif

            {{-- Packaging-level --}}
            @foreach($cart['taxBreakdownGrouped']['packaging'] ?? [] as $title => $amount)
                <p class="mb-1 text-muted">
                    {{ $title }} {{ trans('lang.tax_on_packaging_fee') }}:
                    <span class="float-right">
                        <span class="currency-symbol-left"></span>
                        {{ number_format($amount, $cart['decimal_degits'] ?? 2) }}
                        <span class="currency-symbol-right"></span>
                    </span>
                </p>
            @endforeach
            @if(!empty($cart['taxBreakdownGrouped']['packaging'])) <hr class="my-1"> @endif

            {{-- Platform-level --}}
            @foreach($cart['taxBreakdownGrouped']['platform'] ?? [] as $title => $amount)
                <p class="mb-1 text-muted">
                    {{ $title }} {{ trans('lang.tax_on_platform_fee') }}:
                    <span class="float-right">
                        <span class="currency-symbol-left"></span>
                        {{ number_format($amount, $cart['decimal_degits'] ?? 2) }}
                        <span class="currency-symbol-right"></span>
                    </span>
                </p>
            @endforeach
            @if(!empty($cart['taxBreakdownGrouped']['platform'])) <hr class="my-1"> @endif

            {{-- Total --}}
            <p class="mb-1 font-weight-bold">
                {{ trans('lang.total_tax_amount') }}:
                <span class="float-right text-dark">
                    <span class="currency-symbol-left"></span>
                    {{ number_format($cart['tax_amount'], $cart['decimal_degits'] ?? 2) }}
                    <span class="currency-symbol-right"></span>
                </span>
            </p>

            <?php $total += $cart['tax_amount']; ?>
            
        @endif

        <?php if($msMulti){ ?>
        <input type="hidden" id="ms_split" value="<?php echo e(json_encode($ms)); ?>">
        <?php } ?>
        <input type="hidden" id="ms_store_ids" value="<?php echo e(json_encode(\App\Services\MultiStoreCart::storeIds($cart))); ?>">
        <input type="hidden" value="<?php echo @$cart['deliverycharge']; ?>" id="deliveryCharge">
        <input type="hidden" value="" id="deliveryChargeMain">
        <input type="hidden" value="<?php echo @$cart['distanceType']; ?>" id="distanceType">
        <input type="hidden" id="adminCommission" value="0">
        <input type="hidden" id="adminCommissionType" value="Fix Price">
        <input type="hidden" id="total_pay" value="<?php echo round($total, 2); ?>">

        <hr>
        
        <h6 class="font-weight-bold mb-0">{{ trans('lang.total') }}
            <p class="float-right">
                <span class="currency-symbol-left"></span>
                <span>
                    <?php
                    $digit_decimal = 0;
                    if (@$cart['decimal_degits']) {
                        $digit_decimal = $cart['decimal_degits'];
                    }
                    echo number_format($total, $digit_decimal);
                    ?>
                </span>
                <span class="currency-symbol-right"></span>
            </p>
        </h6>

    </div>

    <div class="p-3">
        <a class="btn btn-primary btn-block btn-lg" href="javascript:void(0)"
            onclick="finalCheckout()">{{ trans('lang.pay') }}
            <span class="currency-symbol-left"></span>
            <?php echo number_format($total, @$cart['decimal_degits']); ?>
            <span class="currency-symbol-right"></span>
            <i class="feather-arrow-right"></i>
        </a>
    </div>

    <?php }else{ ?>
    <div class="bg-white border-bottom py-2">
        <div class="gold-members d-flex align-items-center justify-content-between px-3 py-2">
            <span>{{ trans('lang.your_cart_is_empty') }}</span>
        </div>
    </div>
    <?php } ?>

<?php }else{ ?>

    <div class="bg-white border-bottom py-2">
        <div class="gold-members d-flex align-items-center justify-content-between px-3 py-2">
            <span>{{ trans('lang.your_cart_is_empty') }}</span>
        </div>
    </div>

<?php } ?>
