<?php

namespace App\Http\Controllers;

use App\Models\VendorUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Session;
use Illuminate\Support\Facades\Storage;
use Google\Client as Google_Client;

class ProductController extends Controller
{
    public function __construct()
    {
        self::requireLocation();
    }

    public function productList($type, $id)
    {
        
        return view('products.list', ['type' => $type, 'id' => $id]);
    }

    public function productListAll()
    {
        return view('products.list_arrivals');
    }

    public function productDetail($id)
    {
        // F106: a product of an inactive store is not shown
        if (\App\Services\StoreAvailability::productInactive($id)) {
            return response()->view('vendor.unavailable', [], 404);
        }
        $cart = session()->get('cart', []);
        return view('products.detail', ['id' => $id, 'cart' => $cart]);
    }

    /**
     * The cart route.
     *
     * This returned view('checkout'), which does not exist - the view lives
     * at checkout/checkout.blade.php - so the route answered every request
     * with a 500. Nothing links to it, which is why it went unnoticed.
     *
     * It is not fixed by correcting the view name: that view needs $cart,
     * $errorMessage and $id - the Firestore uid of a signed-in user - and
     * this controller has no auth middleware, so it cannot supply them.
     * There is no separate cart view either; in this panel the checkout
     * page IS the cart. So the route forwards to the controller that builds
     * that page properly and applies auth.
     */
    public function cart()
    {
        return redirect()->route('checkout');
    }

    public function addToCart(Request $request)
    {

        $req = $request->all();
        $vendor_id = $req['vendor_id'];
        $id = $req['id'];

        // F106: no product of an inactive store goes into the cart
        if (\App\Services\StoreAvailability::inactive($vendor_id)) {
            echo json_encode(['status' => false, 'message' => trans('lang.store_unavailable_cart')]);
            exit;
        }

        // a session cart left null (the checkout opened with an empty cart) is an empty cart
        $cart = Session::get('cart') ?: [];

        /* #115: a product of another store: kept beside the others when the multi-store cart is on (same service,
         * under the admin's limit); otherwise the cart starts again with this store, as before. */
        $msDecision = \App\Services\MultiStoreCart::decide($cart, $vendor_id, $_COOKIE['section_id'] ?? '');
        if ($msDecision === 'limit' || $msDecision === 'section') {
            echo json_encode([
                'status' => false,
                'message' => $msDecision === 'limit'
                    ? trans('lang.ms_cart_limit', ['count' => \App\Services\MultiStoreCart::settings()['maxStores']])
                    : trans('lang.ms_cart_other_service'),
            ]);
            exit;
        }
        if ($msDecision === 'replace' || empty(\App\Services\MultiStoreCart::storeIds($cart))) {
            $cart['item'] = array();
            unset($cart['stores'], $cart['storeDelivery'], $cart['msMath']);
            $cart['section_id'] = (string)($_COOKIE['section_id'] ?? '');
            Session::put('cart', $cart);
            Session::save();
        }

        // Add delivery charges info
        $cart['deliverychargemain'] = $req['deliveryCharge'] ?? ($cart['deliverychargemain'] ?? 0);
        $cart['vendor_latitude'] = $req['vendor_latitude'] ?? ($cart['vendor_latitude'] ?? null);
        $cart['vendor_longitude'] = $req['vendor_longitude'] ?? ($cart['vendor_longitude'] ?? null);
        $cart['distanceType'] = $req['distanceType'] ?? ($cart['distanceType'] ?? 'km');
        $cart['isSelfDelivery'] = $req['isSelfDelivery'] ?? ($cart['isSelfDelivery'] ?? false);
        $cart['is_delivery_charge_customization'] = filter_var(
            $req['is_delivery_charge_customization'] ?? (@$_COOKIE['is_delivery_charge_customization'] === 'true'),
            FILTER_VALIDATE_BOOLEAN
        );
        $cart['delivery_option'] = Session::get('takeawayOption') === "true" ? "takeaway" : ($cart['delivery_option'] ?? "delivery");
        $cart['tip_amount'] = 0;
        \App\Services\MultiStoreCart::rememberStore($cart, $vendor_id, $req, $_COOKIE);   // #115

        /* A WHOLESALE-ONLY PRODUCT IS HIDDEN from a customer without an
         * approved business account, so one arriving here is a stale page or a
         * hand-made request. Refused outright: selling it at retail in ones
         * would contradict the store, and raising it to the pack minimum would
         * hand that customer a basket of fifty. */
        if ($this->isBlockedWholesaleOnly(
            $req['sale_type'] ?? null,
            filter_var($req['wholesale_business_only'] ?? false, FILTER_VALIDATE_BOOLEAN)
        )) {
            echo json_encode([
                'status' => false,
                'message' => trans('lang.wholesale_business_only')
            ]);
            exit;
        }

        /* Point 68: each add-on at its own quantity. The page posts only
         * [{name, quantity}]; the prices come from the product itself
         * (OrderLineAddons::price), never from the browser. */
        $lineAddons = null;
        if (array_key_exists('addons', $req)) {
            $requestedAddons = is_string($req['addons']) ? json_decode($req['addons'], true) : $req['addons'];
            $requestedAddons = array_filter((array)$requestedAddons, function ($a) {
                return is_array($a) && (int)($a['quantity'] ?? 0) > 0;
            });
            $lineAddons = $requestedAddons ? \App\Support\OrderLineAddons::price($req['id'], $requestedAddons) : [];
            if ($lineAddons === null) {
                echo json_encode(['status' => false, 'message' => trans('lang.addons_unavailable')]);
                exit;
            }
        }

        // Add item
        if (isset($req['variant_info']) && !empty($req['variant_info']['variant_id'])) {
            $id = $id . 'PV' . $req['variant_info']['variant_id'];
        }

        $cart['item'][$vendor_id][$id] = [
            "name" => $req['name'],
            "quantity" => $req['quantity'],
            "stock_quantity" => $req['stock_quantity'],
            "item_price" => $req['item_price'],
            "price" => $req['price'],
            "dis_price" => $req['dis_price'],
            "extra_price" => $req['extra_price'],
            "extra" => @$req['extra'],
            "image" => @$req['image'],
            "veg" => @$req['veg'],
            "iteam_extra_price" => $req['iteam_extra_price'] ?? null,
            "variant_info" => $req['variant_info'] ?? null,
            "category_id" => $req['category_id'] ?? null,
            "taxSetting" => $req['taxSetting'] ?? [],
            /* The wholesale tier travels with the line so the cart can
             * reprice it when the quantity changes, not only when it is
             * added. retail_base_price is what the line falls back to. */
            "retail_base_price" => $req['item_price'],
            "wholesale_price" => $req['wholesale_price'] ?? '',
            "wholesale_min_qty" => $req['wholesale_min_qty'] ?? '',
            "wholesale_tiers" => $this->normaliseWholesaleTiers($req['wholesale_tiers'] ?? null),
            "sale_type" => $this->normaliseSaleType($req['sale_type'] ?? null),
            /* The product's own business-only setting, written by the store
               panel and the store app. Only ever tightens - see
               productNeedsBusinessAccount(). */
            "wholesale_business_only" => filter_var($req['wholesale_business_only'] ?? false, FILTER_VALIDATE_BOOLEAN),
            "delivery_charges" => $req['delivery_charges'] ?? [],
        ];

        /* A wholesale-only product is not sold singly. The quantity box on
         * the product page already starts at the minimum, but the request is
         * the thing that decides, so it is raised here too rather than
         * trusted. */
        $cart['item'][$vendor_id][$id]['quantity'] =
            $this->enforceSaleTypeQuantity($cart['item'][$vendor_id][$id], (int) $req['quantity']);

        $cart['item'][$vendor_id][$id] = $this->applyWholesalePrice($cart['item'][$vendor_id][$id]);

        /* One line per product (per variant): re-adding replaces its add-ons. */
        if ($lineAddons !== null) {
            $cart['item'][$vendor_id][$id]['addons'] = $lineAddons;
            $cart['item'][$vendor_id][$id] = \App\Support\OrderLineAddons::syncCompat($cart['item'][$vendor_id][$id]);
        }

        // Store info
        $cart['vendor'] = [
            'id' => $vendor_id,
            'name' => $req['vendor_name'] ?? '',
            'location' => $req['vendor_location'] ?? '',
            'image' => $req['vendor_image'] ?? ''
        ];

        // Item subtotal before discount
        $itemSubtotal = 0;
        foreach ($cart['item'][$vendor_id] as $item) {
            $itemSubtotal += \App\Support\OrderLineAddons::cartLineTotal($item);
        }
        
        // Calculate discount (coupon + special offer)
        $discount_amount = 0;
        if (!empty($cart['coupon'])) {
            if ($cart['coupon']['discountType'] === 'Fix Price') {
                $discount_amount = min($cart['coupon']['discount'], $itemSubtotal);
            } else {
                $discount_amount = min(($itemSubtotal * $cart['coupon']['discount']) / 100, $itemSubtotal);
            }
        }

        $specialOfferDiscount = 0;
        $specialOfferType = '';
        $specialOfferDiscountVal = 0;
        if (!empty($req['specialOfferForHour'])) {
            foreach ($req['specialOfferForHour'] as $offer) {
                $specialOfferType = $offer['type'];
                $specialOfferDiscountVal = $offer['discount'];
                $specialOfferDiscount = $offer['type'] === 'percentage'
                    ? ($itemSubtotal * $offer['discount']) / 100
                    : $offer['discount'];
            }
        }

        $totalDiscount = $discount_amount + $specialOfferDiscount;

        // Store discount info in cart
        $cart['specialOfferDiscount'] = $specialOfferDiscount;
        $cart['specialOfferDiscountVal'] = $specialOfferDiscountVal;
        $cart['specialOfferType'] = $specialOfferType;

        $cart['decimal_degits'] = $req['decimal_degits'] ?? 2;
        $cart['currencyData'] = $req['currencyData'] ?? [];
        $cart['taxScope'] = $req['taxScope'] ?? 'product';
        $cart['taxesByScope'] = $req['taxesByScope'] ?? [];
        $cart['taxSetting'] = $cart['taxScope'] == "order" ? ($cart['taxesByScope']['order'] ?? []) : [];
        $cart['packagingCharge'] = $req['packagingCharge'] ?? 0;
        $cart['packagingChargeEnable'] = $req['packagingChargeEnable'];
        $cart['platformCharge'] = $req['platformCharge'] ?? 0;

        $this->recalculateCartDeliveryCharge($cart);

        $cart['taxBreakdownGrouped'] = [
            'item' => [],
            'order' => [],
            'delivery' => [],
            'packaging' => [],
            'platform' => []
        ];

        $totalTax = 0;

        // Prepare admin-enabled product taxes
        $globalProductTaxes = [];
        foreach ($cart['taxesByScope']['product'] ?? [] as $tax) {
            if ($tax['enable'] ?? false) {
                $globalProductTaxes[$tax['id']] = $tax;
            }
        }

        // PRODUCT-LEVEL TAX
        if ($cart['taxScope'] === 'product') {
            foreach ($cart['item'] as $vendorItemsKey => $vendorItems) {
                foreach ($vendorItems as $itemKey => $item) {
                    $itemGross = \App\Support\OrderLineAddons::cartLineTotal($item);
                    $itemDiscount = ($itemSubtotal > 0) ? ($itemGross / $itemSubtotal) * $totalDiscount : 0;
                    $itemTaxable = max(0, $itemGross - $itemDiscount);

                    $itemTaxes = [];
                    foreach ($item['taxSetting'] ?? [] as $itemTax) {
                        if (($itemTax['scope'] ?? 'product') === 'product' && isset($globalProductTaxes[$itemTax['id']])) {
                            $adminTax = $globalProductTaxes[$itemTax['id']];
                            
                            if ($adminTax['type'] === 'percentage') {
                                $taxAmount = $this->applyTax($itemTaxable, $adminTax);
                            } else {
                                $taxAmount = $adminTax['tax'] * $item['quantity'];
                            }
                            $totalTax += $taxAmount;

                            $cart['taxBreakdownGrouped']['item'][$adminTax['title']] =
                                ($cart['taxBreakdownGrouped']['item'][$adminTax['title']] ?? 0) + $taxAmount;

                            $itemTaxes[] = ($adminTax['type'] ?? 'percentage') === 'percentage'
                                ? "{$adminTax['title']} ({$adminTax['tax']}%)"
                                : "{$adminTax['title']} (" . $this->formatCurrency($taxAmount, $cart['currencyData']) . ")";
                        }
                    }
                    
                    if (empty($itemTaxes)) {
                        $cart['taxBreakdownGrouped']['item']['none'] = ($cart['taxBreakdownGrouped']['item']['none'] ?? 0) + 0;
                    }
                    $cart['item'][$vendorItemsKey][$itemKey]['taxLabel'] = implode(', ', array_unique($itemTaxes));
                }
            }
        }

        // ORDER-LEVEL TAX
        if ($cart['taxScope'] === 'order') {
            $orderTaxable = max(0, $itemSubtotal - $totalDiscount);
            foreach ($cart['taxesByScope']['order'] ?? [] as $tax) {
                if ($tax['enable'] ?? true) {
                    $taxAmount = $this->applyTax($orderTaxable, $tax);
                    $totalTax += $taxAmount;
                    $cart['taxBreakdownGrouped']['order'][$tax['title']] =
                        ($cart['taxBreakdownGrouped']['order'][$tax['title']] ?? 0) + $taxAmount;
                }
            }
        }
        
        // DELIVERY, PACKAGING, PLATFORM TAXES
        $extraScopes = ['delivery', 'packaging', 'platform'];
        foreach ($extraScopes as $scope) {
            $charge = $scope == "delivery" ? ($cart['deliverycharge'] ?? 0) : ($cart[$scope . 'Charge'] ?? 0);
            foreach ($cart['taxesByScope'][$scope] ?? [] as $tax) {
                if (!isset($cart['taxBreakdownGrouped'][$scope][$tax['title']])) {
                    $cart['taxBreakdownGrouped'][$scope][$tax['title']] = 0;
                }
                $taxAmount = ($charge > 0) ? $this->applyTax($charge, $tax) : 0;
                $totalTax += $taxAmount;
                $cart['taxBreakdownGrouped'][$scope][$tax['title']] += $taxAmount;
            }
        }

        $cart['tax_amount'] = $totalTax;

        /* #115: several stores: the taxes on the whole cart with the discounts split by store */
        if (\App\Services\MultiStoreCart::active($cart)) {
            $cart = $this->calculateTax($cart) ?: $cart;
        }

        // Save cart to session
        Session::put('cart', $cart);
        Session::save();

        $res = [
            'status' => true,
            'html' => view('vendor.cart_item', ['cart' => $cart])->render()
        ];

        echo json_encode($res);
        exit;
    }

    /**
     * Puts a product's price tiers into one predictable shape.
     *
     * The store panel and the store app both write `wholesaleTiers` as a list
     * of `{minQty, price}`, up to five of them. This accepts that list as an
     * array or as the JSON the browser posts, drops anything unusable, and
     * sorts it so the smallest quantity comes first. A product saved before
     * tiers existed has no list at all and is handled by the caller.
     */
    private function normaliseWholesaleTiers($raw)
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        if (!is_array($raw)) {
            return [];
        }

        $tiers = [];
        foreach ($raw as $tier) {
            if (!is_array($tier)) {
                continue;
            }

            $minQty = (int) ($tier['minQty'] ?? 0);
            $price = $tier['price'] ?? '';

            if ($minQty <= 0 || $price === '' || $price === null || !is_numeric($price)) {
                continue;
            }

            $tiers[] = ['minQty' => $minQty, 'price' => (float) $price];
        }

        usort($tiers, function ($a, $b) {
            return $a['minQty'] <=> $b['minQty'];
        });

        return $tiers;
    }

    /**
     * Applies the wholesale quantity break to one cart line.
     *
     * A store sets one or more price tiers - "from 15 units, 3,500 each; from
     * 100 units, 2,500 each" - and the line is charged at the tier its
     * quantity has reached. Every unit on the line gets that price, not only
     * the units above the threshold. Below the first tier the line falls back
     * to the retail price, which is kept alongside so the fallback is exact.
     *
     * The HIGHEST tier the quantity reaches wins. The list is sorted smallest
     * first, so walking it forwards and keeping the last match gives that
     * without a second pass.
     *
     * A product saved before tiers existed carries the older
     * `wholesale_price` + `wholesale_min_qty` pair instead, which is treated
     * as a single tier. The panel still writes that pair from tier one, so
     * both are normally present and agree.
     *
     * A tier price that is not actually cheaper than the retail price the
     * line already has - a product on promotion, say - is ignored, so the
     * customer always pays the lower of the two. That test is per tier: a
     * deep tier can still apply when a shallow one has been undercut by a
     * discount.
     *
     * This is the store panel's applyWholesalePrice(), on this panel's cart
     * keys. The two must resolve a line identically or the same basket
     * prices differently over the counter and on the website.
     */
    private function applyWholesalePrice(array $item)
    {
        $retail = $item['retail_base_price'] ?? $item['item_price'];
        $item['retail_base_price'] = $retail;

        /* WHOLESALE IS FOR APPROVED BUSINESS ACCOUNTS (client, 30 Sep).
         *
         * Checked HERE rather than trusting the browser to leave the tiers
         * out, because this is where the line is priced and the tiers arrive
         * in the request. Everything below is skipped, so the line is charged
         * retail and records no applied tier. */
        if (!$this->mayBuyWholesaleOf($item)) {
            $item['wholesale_tiers'] = [];
            $item['is_wholesale'] = false;
            $item['item_price'] = $retail;
            $item['wholesale_applied_min_qty'] = '';
            $item['wholesale_applied_price'] = '';

            return $item;
        }

        $tiers = $this->normaliseWholesaleTiers($item['wholesale_tiers'] ?? []);

        /* Nothing but the older pair - treat it as the one tier it is. */
        if (empty($tiers)) {
            $legacyPrice = $item['wholesale_price'] ?? '';
            $legacyMinQty = (int) ($item['wholesale_min_qty'] ?? 0);

            if ($legacyPrice !== '' && $legacyPrice !== null && is_numeric($legacyPrice) && $legacyMinQty > 0) {
                $tiers = [['minQty' => $legacyMinQty, 'price' => (float) $legacyPrice]];
            }
        }

        $item['wholesale_tiers'] = $tiers;

        $quantity = (int) $item['quantity'];
        $applied = null;

        foreach ($tiers as $tier) {
            if ($quantity >= $tier['minQty'] && $tier['price'] < (float) $retail) {
                $applied = $tier;
            }
        }

        $item['is_wholesale'] = $applied !== null;
        $item['item_price'] = $applied !== null ? $applied['price'] : $retail;

        /* What the line is actually being charged on, as opposed to what the
         * product offers. The cart badge and the saved order read these, so
         * an order records the tier the customer really got. */
        $item['wholesale_applied_min_qty'] = $applied !== null ? $applied['minQty'] : '';
        $item['wholesale_applied_price'] = $applied !== null ? $applied['price'] : '';

        return $item;
    }

    /**
     * The store's three-way choice, as written by the item form.
     *
     * "retail"    - no wholesale price at all
     * "wholesale" - sold ONLY in wholesale quantities
     * "both"      - retail, with a wholesale price once the quantity is met
     *
     * Anything else, including a product saved before the field existed,
     * means "both" - which is exactly how this panel behaved before the field
     * arrived, so nothing changes under an older product.
     */
    private function normaliseSaleType($value)
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, ['retail', 'wholesale', 'both'], true) ? $value : 'both';
    }

    /**
     * The smallest quantity this line may be bought in.
     *
     * Only a wholesale-only line has one, and it is the ENTRY tier - the
     * cheapest quantity that unlocks a wholesale price, not the deepest. A
     * store selling in tens with a better price at fifty still sells tens.
     */
    private function saleTypeMinimum(array $item)
    {
        if (($item['sale_type'] ?? 'both') !== 'wholesale') {
            return 1;
        }

        $tiers = $this->normaliseWholesaleTiers($item['wholesale_tiers'] ?? []);

        if (empty($tiers)) {
            $legacy = (int) ($item['wholesale_min_qty'] ?? 0);

            return $legacy > 1 ? $legacy : 1;
        }

        return max(1, (int) $tiers[0]['minQty']);
    }

    private function enforceSaleTypeQuantity(array $item, $quantity)
    {
        /* A wholesale-only product has no pack minimum for someone who may not
         * buy wholesale, because they may not buy it AT ALL - it is hidden
         * from them. Forcing the pack minimum here would be the one way such a
         * customer could end up with a basket of fifty. */
        if (!$this->mayBuyWholesaleOf($item)) {
            return $quantity;
        }

        $minimum = $this->saleTypeMinimum($item);

        return $quantity < $minimum ? $minimum : $quantity;
    }

    /**
     * Whether this line is a product sold ONLY in wholesale quantities.
     *
     * Such a product is hidden from a customer without an approved business
     * account, so one arriving in an add-to-cart request is either a stale
     * page or a hand-made request. Either way it is refused rather than
     * quietly sold at retail in ones - the store said it is sold in packs, and
     * that does not stop being true because the shopper has no business
     * account.
     */
    /**
     * Whether this line's product needs an approved business account for its
     * wholesale prices.
     *
     * TWO RULES, COMBINED WITH OR so the product's own flag can only tighten:
     *
     *   the platform's    wholesale is for approved business accounts, on
     *   (client, 30 Sep)  every product
     *
     *   the product's     `wholesaleBusinessOnly`, set per product in the
     *                     store panel and the store app
     *
     * The product flag defaults to FALSE, so honouring it alone would open
     * every existing product - none has ever had it set - to ordinary
     * customers. That is the reverse of the 30 September decision, hence the
     * OR rather than a straight read.
     *
     * While WHOLESALE_IS_BUSINESS_ONLY_PLATFORM_WIDE is true this returns true
     * for everything and the flag changes nothing. It is wired up so that if
     * the client moves to per-product control, flipping that one constant is
     * the whole CODE change.
     *
     * !! IT IS NOT A SAFE FLIP ON ITS OWN. False here opens every product
     * whose flag is absent or false, and the store panel writes false by
     * default. The data has to be set deliberately first; nothing in the
     * record distinguishes "the vendor chose open" from "never set".
     *
     * Mirrors productNeedsBusinessAccount() in layouts/footer.blade.php. The
     * browser posts the flag; a posted field is whatever the poster says it
     * is, which is exactly why the OR lives here too.
     */
    /* F93 (client, 28 Dec): the platform rule is now the admin's setting (Settings > Wholesale prices), no longer a constant:
     * "business" (default, and when unreadable) = true; "everyone" = false, so only a product's own flag keeps it for business accounts. */
    private function productNeedsBusinessAccount($item)
    {
        return \App\Support\WholesaleAudience::businessOnlyPlatformWide()
            || !empty($item['wholesale_business_only']);
    }

    /**
     * May this customer have wholesale prices on this line? Approved accounts
     * always may; anyone else only where the product needs no account at all.
     */
    private function mayBuyWholesaleOf($item)
    {
        return static::isApprovedBusinessCustomer()
            || !$this->productNeedsBusinessAccount($item);
    }

    private function isBlockedWholesaleOnly($saleType, $businessOnly = false)
    {
        return $this->normaliseSaleType($saleType) === 'wholesale'
            && !$this->mayBuyWholesaleOf(['wholesale_business_only' => $businessOnly]);
    }

    public function distance($lat1, $lon1, $lat2, $lon2, $unit)
    {
        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        $dist = acos($dist);
        $dist = rad2deg($dist);
        $miles = $dist * 60 * 1.1515;
        $unit = strtoupper($unit);
        
        if ($unit == "KM") {
          
            return ($miles * 1.609344);
        }  else {
            return $miles;
        }
    }

    public function reorderaddToCart(Request $request)
    {
        $req = $request->all();
        $vendor_id = $req['vendor_id'];
        
        $cart = Session::get('cart', []);
        $cart['item'] = array();
        
        Session::put('cart', $cart);
        Session::save();

        // Add delivery charges info
        $cart['deliverychargemain'] = $req['deliveryCharge'] ?? 0;
        $cart['vendor_latitude'] = $req['vendor_latitude'] ?? ($cart['vendor_latitude'] ?? null);
        $cart['vendor_longitude'] = $req['vendor_longitude'] ?? ($cart['vendor_longitude'] ?? null);
        $cart['distanceType'] = $req['distanceType'] ?? ($cart['distanceType'] ?? 'km');
        $cart['isSelfDelivery'] = $req['isSelfDelivery'] ?? ($cart['isSelfDelivery'] ?? false);
        $cart['is_delivery_charge_customization'] = filter_var(
            $req['is_delivery_charge_customization'] ?? (@$_COOKIE['is_delivery_charge_customization'] === 'true'),
            FILTER_VALIDATE_BOOLEAN
        );
        $cart['delivery_option'] = Session::get('takeawayOption') === "true" ? "takeaway" : ($cart['delivery_option'] ?? "delivery");
        $cart['tip_amount'] = 0;
        
        foreach ($req['item'] as $key => $value) {
            $id = 0;
            $name = '';
            $quantity = 0;
            $item_price = 0;
            $price = 0;
            $extra_price = 0;
            $extra = '';
            $image = '';
            if ($value['id']) {
                $id = $value['id'];
            }
            if ($value['name']) {
                $name = $value['name'];
            }
            if ($value['quantity']) {
                $quantity = $value['quantity'];
            }
            if ($value['item_price']) {
                $item_price = $value['item_price'];
            }
            if ($value['price']) {
                $price = $value['price'];
            }
            if ($value['extra_price']) {
                $extra_price = $value['extra_price'];
            }
            if ($value['extra']) {
                $extra = explode(',', $value['extra']);
            }
            if ($value['image']) {
                $image = $value['image'];
            }
            /* Point 68: a line with `addons` keeps its quantities (priced again
             * from the product); a legacy line is converted, each add-on at the
             * order line's quantity - unless a name is no longer on the
             * product, when it stays legacy rather than guess. */
            $productId = (string)$id;
            $reorderAddons = null;
            $orderAddons = $value['addons'] ?? null;
            if (is_string($orderAddons) && $orderAddons !== '') {
                $orderAddons = json_decode(base64_decode($orderAddons), true);
            }
            if (is_array($orderAddons)) {
                $reorderAddons = \App\Support\OrderLineAddons::price($productId, $orderAddons) ?? [];
            } elseif (is_array($extra) && count(array_filter($extra, 'strlen')) > 0) {
                $names = array_values(array_filter(array_map('trim', $extra), 'strlen'));
                $titles = \App\Support\OrderLineAddons::productAddonTitles($productId);
                $known = $titles === null ? [] : array_map(function ($t) { return mb_strtolower(trim($t)); }, $titles);
                $allKnown = $titles !== null && !array_diff(array_map('mb_strtolower', $names), $known);
                if ($allKnown) {
                    $reorderAddons = \App\Support\OrderLineAddons::price($productId, array_map(function ($n) use ($quantity) {
                        return ['name' => $n, 'quantity' => (int)$quantity];
                    }, $names));
                }
            }

            /*by thm*/
            if (isset($req['variant_info']) && !empty($req['variant_info']['variant_id'])) {
                $id = $id . 'PV' . $req['variant_info']['variant_id'];
            }
            $cart['item'][$vendor_id][$id] = [
                "name" => @$name,
                "quantity" => @$quantity,
                "stock_quantity" => @$req['stock_quantity'],
                "item_price" => @$item_price,
                "price" => ($quantity * $price),
                "dis_price" => @$req['dis_price'],
                /* Per unit, as add-to-cart writes it - it was multiplied by the
                   quantity here, which the cart then multiplied again. */
                "extra_price" => $extra_price,
                "extra" => @$extra,
                "image" => @$image,
                "variant_info" => @$req['variant_info'],
                "category_id" => @$value['category_id'],
                "taxSetting" => @$value['taxSetting'] ?? [],
                "delivery_charges" => @$value['delivery_charges'] ?? []
            ];
            if ($reorderAddons !== null) {
                $cart['item'][$vendor_id][$id]['addons'] = $reorderAddons;
                $cart['item'][$vendor_id][$id] = \App\Support\OrderLineAddons::syncCompat($cart['item'][$vendor_id][$id]);
            }
        }

        $cart['vendor'] = [
            'id' => $vendor_id,
            'name' => $req['vendor_name'] ?? '',
            'location' => $req['vendor_location'] ?? '',
            'image' => $req['vendor_image'] ?? ''
        ];

        // Item subtotal before discount
        $itemSubtotal = 0;
        foreach ($cart['item'][$vendor_id] as $item) {
            $itemSubtotal += \App\Support\OrderLineAddons::cartLineTotal($item);
        }

        // Calculate discount (coupon + special offer)
        $discount_amount = 0;
       
        $specialOfferDiscount = 0;
        $specialOfferType = '';
        $specialOfferDiscountVal = 0;
        if (!empty($req['specialOfferForHour'])) {
            foreach ($req['specialOfferForHour'] as $offer) {
                $specialOfferType = $offer['type'];
                $specialOfferDiscountVal = $offer['discount'];
                $specialOfferDiscount = $offer['type'] === 'percentage'
                    ? ($itemSubtotal * $offer['discount']) / 100
                    : $offer['discount'];
            }
        }

        $totalDiscount = $discount_amount + $specialOfferDiscount;

        // Store discount info in cart
        $cart['specialOfferDiscount'] = $specialOfferDiscount;
        $cart['specialOfferDiscountVal'] = $specialOfferDiscountVal;
        $cart['specialOfferType'] = $specialOfferType;

        $cart['decimal_degits'] = $req['decimal_degits'] ?? 2;
        $cart['currencyData'] = $req['currencyData'] ?? [];
        $cart['taxScope'] = $req['taxScope'] ?? 'product';
        $cart['taxesByScope'] = $req['taxesByScope'] ?? [];
        $cart['taxSetting'] = $cart['taxScope'] == "order" ? ($cart['taxesByScope']['order'] ?? []) : [];
        $cart['packagingCharge'] = $req['packagingCharge'] ?? 0;
        $cart['packagingChargeEnable'] = $req['packagingChargeEnable'];
        $cart['platformCharge'] = $req['platformCharge'] ?? 0;

        $this->recalculateCartDeliveryCharge($cart);

        $cart['taxBreakdownGrouped'] = [
            'item' => [],
            'order' => [],
            'delivery' => [],
            'packaging' => [],
            'platform' => []
        ];

        $totalTax = 0;

        // Prepare admin-enabled product taxes
        $globalProductTaxes = [];
        foreach ($cart['taxesByScope']['product'] ?? [] as $tax) {
            if ($tax['enable'] ?? false) {
                $globalProductTaxes[$tax['id']] = $tax;
            }
        }

        // PRODUCT-LEVEL TAX
        if ($cart['taxScope'] === 'product') {
            foreach ($cart['item'] as $vendorItemsKey => $vendorItems) {
                foreach ($vendorItems as $itemKey => $item) {
                    $itemGross = \App\Support\OrderLineAddons::cartLineTotal($item);
                    $itemDiscount = ($itemSubtotal > 0) ? ($itemGross / $itemSubtotal) * $totalDiscount : 0;
                    $itemTaxable = max(0, $itemGross - $itemDiscount);

                    $itemTaxes = [];
                    foreach ($item['taxSetting'] ?? [] as $itemTax) {
                        if (($itemTax['scope'] ?? 'product') === 'product' && isset($globalProductTaxes[$itemTax['id']])) {
                            $adminTax = $globalProductTaxes[$itemTax['id']];
                            
                            if ($adminTax['type'] === 'percentage') {
                                $taxAmount = $this->applyTax($itemTaxable, $adminTax);
                            } else {
                                $taxAmount = $adminTax['tax'] * $item['quantity'];
                            }
                            $totalTax += $taxAmount;

                            $cart['taxBreakdownGrouped']['item'][$adminTax['title']] =
                                ($cart['taxBreakdownGrouped']['item'][$adminTax['title']] ?? 0) + $taxAmount;

                            $itemTaxes[] = ($adminTax['type'] ?? 'percentage') === 'percentage'
                                ? "{$adminTax['title']} ({$adminTax['tax']}%)"
                                : "{$adminTax['title']} (" . $this->formatCurrency($taxAmount, $cart['currencyData']) . ")";
                        }
                    }

                    if (empty($itemTaxes)) {
                        $cart['taxBreakdownGrouped']['item']['none'] = ($cart['taxBreakdownGrouped']['item']['none'] ?? 0) + 0;
                    }

                    $cart['item'][$vendorItemsKey][$itemKey]['taxLabel'] = implode(', ', array_unique($itemTaxes));
                }
            }
        }

        // ORDER-LEVEL TAX
        if ($cart['taxScope'] === 'order') {
            $orderTaxable = max(0, $itemSubtotal - $totalDiscount);
            foreach ($cart['taxesByScope']['order'] ?? [] as $tax) {
                if ($tax['enable'] ?? true) {
                    $taxAmount = $this->applyTax($orderTaxable, $tax);
                    $totalTax += $taxAmount;
                    $cart['taxBreakdownGrouped']['order'][$tax['title']] =
                        ($cart['taxBreakdownGrouped']['order'][$tax['title']] ?? 0) + $taxAmount;
                }
            }
        }

        // DELIVERY, PACKAGING, PLATFORM TAXES
        $extraScopes = ['delivery', 'packaging', 'platform'];
        foreach ($extraScopes as $scope) {
            $charge = $scope == "delivery" ? ($cart['deliverycharge'] ?? 0) : ($cart[$scope . 'Charge'] ?? 0);
            foreach ($cart['taxesByScope'][$scope] ?? [] as $tax) {
                if (!isset($cart['taxBreakdownGrouped'][$scope][$tax['title']])) {
                    $cart['taxBreakdownGrouped'][$scope][$tax['title']] = 0;
                }
                $taxAmount = ($charge > 0) ? $this->applyTax($charge, $tax) : 0;
                $totalTax += $taxAmount;
                $cart['taxBreakdownGrouped'][$scope][$tax['title']] += $taxAmount;
            }
        }

        $cart['tax_amount'] = $totalTax;

        // Save cart to session
        Session::put('cart', $cart);
        Session::save();
        
        $res = array('status' => true);
        echo json_encode($res);
        exit;
    }

    public function orderTipAdd(Request $request)
    {

        $req = $request->all();
        $cart = Session::get('cart', []);
        $cart['tip_amount'] = $req['tip'];
        Session::put('cart', $cart);
        Session::save();
        if (@$req['is_checkout']) {
            $email = Auth::user()->email;
            $user = VendorUsers::where('email', $email)->first();
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['is_checkout' => 1, 'id' => $user->uuid, 'cart' => $cart])->render());
        } else {
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart])->render());
        }
        echo json_encode($res);
        exit;
    }

    public function orderDeliveryOption(Request $request)
    {
        $req = $request->all();
        $cart = Session::get('cart', []);
        $cart['delivery_option'] = $req['delivery_option'];
        if ($req['delivery_option'] == "takeaway") {
            //deliveryCharge
            $cart['tip_amount'] = 0;
            $cart['deliverycharge'] = 0;
        } else {
            //delivery
            $this->recalculateCartDeliveryCharge($cart);
        }
        $cart = $this->calculateTax($cart);
        Session::put('cart', $cart);
        Session::save();
        if (@$req['is_checkout']) {
            $email = Auth::user()->email;
            $user = VendorUsers::where('email', $email)->first();
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['is_checkout' => 1, 'id' => $user->uuid, 'cart' => $cart])->render());
        } else {
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart])->render());
        }

        echo json_encode($res);
        exit;
    }

    public function changeQuantityCart(Request $request)
    {
        $req = $request->all();
        $id = $req['id'];
        $vendor_id = $req['vendor_id'];
        $quantity = $req['quantity'];
        $cart = Session::get('cart');

        if (isset($cart['item'][$vendor_id][$id])) {
            if ($quantity == 0) {
                if (isset($cart['item'][$vendor_id][$id])) {
                    unset($cart['item'][$vendor_id][$id]);
                    if (empty($cart['item'][$vendor_id])) {
                        unset($cart['item'][$vendor_id]);
                    }
                }
            } else {
                /* A wholesale-only line cannot be taken below its minimum.
                 * Zero is handled above and still removes it, so the customer
                 * is never trapped with a line they cannot shed - they just
                 * cannot buy five of something sold in tens. */
                $quantity = $this->enforceSaleTypeQuantity($cart['item'][$vendor_id][$id], (int) $quantity);
                $cart['item'][$vendor_id][$id]['quantity'] = $quantity;
                /* Crossing the minimum in either direction reprices the
                 * line. Without this a customer who adds one and then
                 * raises it to ten in the cart pays retail for all ten -
                 * the commonest path to a wholesale quantity there is. */
                $cart['item'][$vendor_id][$id] = $this->applyWholesalePrice($cart['item'][$vendor_id][$id]);
                /* Point 68: the product's quantity never changes an add-on's.
                   Only the compatibility per-unit value is re-derived. */
                $cart['item'][$vendor_id][$id] = \App\Support\OrderLineAddons::syncCompat($cart['item'][$vendor_id][$id]);
            }
        }

        $this->recalculateCartDeliveryCharge($cart);
        $cart = $this->calculateTax($cart);
        Session::put('cart', $cart);
        Session::save();
        
        $cart = Session::get('cart');
        $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart, 'is_checkout' => 1])->render());
        echo json_encode($res);
        exit;
    }

    /* Point 68: sets one add-on's quantity on one cart line. 0 removes that
     * add-on, never the line. Only lines in the new format have steppers. */
    public function changeAddonQuantityCart(Request $request)
    {
        $id = (string)$request->input('id');
        $vendor_id = (string)$request->input('vendor_id');
        $name = trim((string)$request->input('name'));
        $quantity = max(0, (int)$request->input('quantity'));
        $cart = Session::get('cart', []);

        if (isset($cart['item'][$vendor_id][$id]['addons']) && is_array($cart['item'][$vendor_id][$id]['addons'])) {
            $line = $cart['item'][$vendor_id][$id];
            $addons = [];
            $found = false;
            foreach ($line['addons'] as $a) {
                if (mb_strtolower(trim((string)($a['name'] ?? ''))) === mb_strtolower($name)) {
                    $found = true;
                    if ($quantity > 0) {
                        $a['quantity'] = $quantity;
                        $addons[] = $a;
                    }
                    continue;
                }
                $addons[] = $a;
            }
            if (!$found && $quantity > 0) {
                /* An add-on of the product not on the line yet: priced from the product. */
                $priced = \App\Support\OrderLineAddons::price(explode('PV', $id)[0], [['name' => $name, 'quantity' => $quantity]]);
                if ($priced) {
                    $addons[] = $priced[0];
                }
            }
            $line['addons'] = $addons;
            $cart['item'][$vendor_id][$id] = \App\Support\OrderLineAddons::syncCompat($line);
        }

        $this->recalculateCartDeliveryCharge($cart);
        $cart = $this->calculateTax($cart);
        Session::put('cart', $cart);
        Session::save();

        $cart = Session::get('cart');
        echo json_encode(['status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart, 'is_checkout' => 1])->render()]);
        exit;
    }

    public function update(Request $request)
    {
        if ($request->id && $request->quantity) {
            $cart = Session::get('cart');
            $cart['item'][$request->id]["quantity"] = $request->quantity;
            $this->recalculateCartDeliveryCharge($cart);
            $cart = $this->calculateTax($cart);
            Session::put('cart', $cart);
            Session::save();
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart])->render());
            echo json_encode($res);
            exit;
        }
    }

    public function applyCoupon(Request $request)
    {
        if ($request->coupon_code) {
            $cart = Session::get('cart');
            $cart['coupon']['coupon_code'] = $request->coupon_code;
            $cart['coupon']['coupon_id'] = $request->coupon_id;
            $cart['coupon']['discount'] = $request->discount;
            $cart['coupon']['discountType'] = $request->discountType;
            $cart['coupon']['vendorID'] = preg_match('/^[A-Za-z0-9_-]{1,64}$/', (string)$request->coupon_vendor_id) ? (string)$request->coupon_vendor_id : '';   // #115
            
            $cart = $this->calculateTax($cart);
            Session::put('cart', $cart);
            Session::save();

            $cart = Session::get('cart');
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart])->render());
            echo json_encode($res);
            exit;
        }
    }

    public function removeCoupon(Request $request)
    {
        $cart = Session::get('cart');
        $cart['coupon'] = [];
        
        $cart = $this->calculateTax($cart);
        Session::put('cart', $cart);
        Session::save();
        
        exit;
    }

    public function orderComplete(Request $request)
    {

        $cart = array();
        Session::put('cart', $cart);
        Session::put('payfast_payment_token', '');
        Session::put('success', 'Your order has been successful!');

        if(Storage::disk('local')->has('firebase/credentials.json')){
            
            $client= new Google_Client();
            $client->setAuthConfig(storage_path('app/firebase/credentials.json'));
            $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
            $client->refreshTokenWithAssertion();
            $client_token = $client->getAccessToken();
            $access_token = $client_token['access_token'];

            $fcm_token = $request->fcm;
            
            if(!empty($access_token) && !empty($fcm_token)){

                $projectId = env('FIREBASE_PROJECT_ID');
                $url = 'https://fcm.googleapis.com/v1/projects/'.$projectId.'/messages:send';

                $data = [
                    'message' => [
                        'notification' => [
                            'title' => $request->subject,
                            'body' => $request->message,
                        ],
                        'data' => [
                            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                            'id' => '1',
                            'status' => 'done',
                        ],
                        'token' => $fcm_token,
                    ],
                ];

                $headers = array(
                    'Content-Type: application/json',
                    'Authorization: Bearer '.$access_token
                );

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                
                $result = curl_exec($ch);
                if ($result === FALSE) {
                    die('FCM Send Error: ' . curl_error($ch));
                }
                curl_close($ch);
                $result=json_decode($result);

                $response = array();
                $response['success'] = true;
                $response['message'] = 'Notification successfully sent.';
                $response['result'] = $result;

            }else{
                $response = array();
                $response['success'] = false;
                $response['message'] = 'Missing sender id or token to send notification.';
            }

        }else{
            $response = array();
            $response['success'] = false;
            $response['message'] = 'Firebase credentials file not found.';
        }

        Session::save();

        $order_response = array('status' => true, 'order_complete' => true, 'html' => view('vendor.cart_item', ['cart' => $cart, 'order_complete' => true, 'is_checkout' => 1])->render(), 'response' => $response);
       
        return response()->json($order_response);
    }

    public function remove(Request $request)
    {
        if ($request->id && $request->vendor_id) {
            $cart = Session::get('cart');
            $msWasMulti = \App\Services\MultiStoreCart::active((array)$cart);   // #115
            if (isset($cart['item'][$request->vendor_id][$request->id])) {
                unset($cart['item'][$request->vendor_id][$request->id]);
            }
            /* #115: a store with no product left is dropped; a cart that had several stores is priced again */
            if ($msWasMulti) {
                \App\Services\MultiStoreCart::forgetEmptyStores($cart);
                \App\Services\MultiStoreCart::restoreSingle($cart);
                if (\App\Services\MultiStoreCart::storeIds($cart)) {
                    $this->recalculateCartDeliveryCharge($cart);
                    $cart = $this->calculateTax($cart) ?: $cart;
                }
            }
            Session::put('cart', $cart);
            Session::save();
        }
        $cart = Session::get('cart');
        session()->flash('success', 'Product removed successfully');
        $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart])->render());
        echo json_encode($res);
        exit;
    }
    
    public function orderScheduleTimeAdd(Request $request)
    {
        $req = $request->all();
        $cart = Session::get('cart', []);
        $cart['scheduleTime'] = $req['scheduleTime'];
        Session::put('cart', $cart);
        Session::save();
        if (@$req['is_checkout']) {
            $email = Auth::user()->email;
            $user = VendorUsers::where('email', $email)->first();
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['is_checkout' => 1, 'id' => $user->uuid, 'cart' => $cart])->render());
        } else {
            $res = array('status' => true, 'html' => view('vendor.cart_item', ['cart' => $cart])->render());
        }
        echo json_encode($res);
        exit;
    }

    public function applyTax($amount, $tax) {
        if (!$tax['enable']) return 0;
        if ($tax['type'] === 'percentage') {
            return ($amount * $tax['tax']) / 100;
        }
        if ($tax['type'] === 'fix') {
            return $tax['tax'];
        }
        return 0;
    }

    public function formatCurrency($amount, $currency = []) {
        $symbol = $currency['symbol'] ?? '';
        $decimals = $currency['decimal_degits'] ?? 2;
        $symbolAtRight = filter_var($currency['symbolAtRight'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $formatted = number_format($amount, $decimals);

        return $symbolAtRight
            ? $formatted . ' ' . $symbol
            : $symbol . $formatted;
    }

    public function calculateTax($cart){

        $cart['taxBreakdownGrouped'] = [
            'item' => [],
            'order' => [],
            'delivery' => [],
            'packaging' => [],
            'platform' => []
        ];

        if(!isset($cart['vendor'])) return;

        $vendor_id = $cart['vendor']['id'];
        
        // Item subtotal before discount
        $itemSubtotal = 0;
        foreach ($cart['item'][$vendor_id] as $item) {
            $itemSubtotal += \App\Support\OrderLineAddons::cartLineTotal($item);
        }
        /* #115: several stores: the whole cart, and the discounts split by store (MultiStoreCart::summary). */
        $multiStore = \App\Services\MultiStoreCart::active($cart) ? \App\Services\MultiStoreCart::summary($cart) : null;
        if ($multiStore) {
            $itemSubtotal = 0;
            foreach ($cart['item'] as $msItems) {
                foreach ((array)$msItems as $item) {
                    $itemSubtotal += \App\Support\OrderLineAddons::cartLineTotal($item);
                }
            }
        }
        
        // Calculate discount (coupon + special offer)
        $discount_amount = 0;
        if (!empty($cart['coupon'])) {
            if ($cart['coupon']['discountType'] === 'Fix Price') {
                $discount_amount = min($cart['coupon']['discount'], $itemSubtotal);
            } else {
                $discount_amount = min(($itemSubtotal * $cart['coupon']['discount']) / 100, $itemSubtotal);
            }
        }

        // Recalculate special offer based on current subtotal! (FIX)
        $specialOfferDiscount = 0;
        if (!empty($cart['specialOfferType'])) {
            if ($cart['specialOfferType'] === 'percentage') {
                $specialOfferDiscount = ($itemSubtotal * $cart['specialOfferDiscountVal']) / 100;
            } else {
                $specialOfferDiscount = min($cart['specialOfferDiscountVal'], $itemSubtotal);
            }
        }

        $totalDiscount = $discount_amount + $specialOfferDiscount;
        if ($multiStore) {   // #115
            $totalDiscount = $multiStore['totals']['couponDiscount'] + $multiStore['totals']['specialDiscount'];
        }

        $totalTax = 0;

        // Prepare admin-enabled product taxes
        $globalProductTaxes = [];
        foreach ($cart['taxesByScope']['product'] ?? [] as $tax) {
            if ($tax['enable'] ?? false) {
                $globalProductTaxes[$tax['id']] = $tax;
            }
        }

        // PRODUCT-LEVEL TAX
        if ($cart['taxScope'] === 'product') {
            foreach ($cart['item'] as $vendorItemsKey => $vendorItems) {
                foreach ($vendorItems as $itemKey => $item) {
                    $itemGross = \App\Support\OrderLineAddons::cartLineTotal($item);
                    $itemDiscount = ($itemSubtotal > 0) ? ($itemGross / $itemSubtotal) * $totalDiscount : 0;
                    $itemTaxable = max(0, $itemGross - $itemDiscount);
                    $itemTaxes = [];
                    foreach ($item['taxSetting'] ?? [] as $itemTax) {
                        if (($itemTax['scope'] ?? 'product') === 'product' && isset($globalProductTaxes[$itemTax['id']])) {
                            $adminTax = $globalProductTaxes[$itemTax['id']];
                            if ($adminTax['type'] === 'percentage') {
                                $taxAmount = $this->applyTax($itemTaxable, $adminTax);
                            } else {
                                $taxAmount = $adminTax['tax'] * $item['quantity'];
                            }
                            $totalTax += $taxAmount;
                            $cart['taxBreakdownGrouped']['item'][$adminTax['title']] =
                                ($cart['taxBreakdownGrouped']['item'][$adminTax['title']] ?? 0) + $taxAmount;
                            $itemTaxes[] = ($adminTax['type'] ?? 'percentage') === 'percentage'
                                ? "{$adminTax['title']} ({$adminTax['tax']}%)"
                                : "{$adminTax['title']} (" . $this->formatCurrency($taxAmount, $cart['currencyData']) . ")";
                        }
                    }
                    if (empty($itemTaxes)) {
                        $cart['taxBreakdownGrouped']['item']['none'] = ($cart['taxBreakdownGrouped']['item']['none'] ?? 0) + 0;
                    }
                    $cart['item'][$vendorItemsKey][$itemKey]['taxLabel'] = implode(', ', array_unique($itemTaxes));
                }
            }
        }

        // ORDER-LEVEL TAX
        if ($cart['taxScope'] === 'order') {
            $orderTaxable = max(0, $itemSubtotal - $totalDiscount);
            foreach ($cart['taxesByScope']['order'] ?? [] as $tax) {
                if ($tax['enable'] ?? true) {
                    $taxAmount = $this->applyTax($orderTaxable, $tax);
                    $totalTax += $taxAmount;
                    $cart['taxBreakdownGrouped']['order'][$tax['title']] =
                        ($cart['taxBreakdownGrouped']['order'][$tax['title']] ?? 0) + $taxAmount;
                }
            }
        }

        // DELIVERY, PACKAGING, PLATFORM TAXES
        $extraScopes = ['delivery', 'packaging', 'platform'];
        foreach ($extraScopes as $scope) {
            $charge = $scope == "delivery" ? ($cart['deliverycharge'] ?? 0) : ($cart[$scope . 'Charge'] ?? 0);
            foreach ($cart['taxesByScope'][$scope] ?? [] as $tax) {
                if (!isset($cart['taxBreakdownGrouped'][$scope][$tax['title']])) {
                    $cart['taxBreakdownGrouped'][$scope][$tax['title']] = 0;
                }
                $taxAmount = ($charge > 0) ? $this->applyTax($charge, $tax) : 0;
                $totalTax += $taxAmount;
                $cart['taxBreakdownGrouped'][$scope][$tax['title']] += $taxAmount;
            }
        }

        $cart['tax_amount'] = $totalTax;

        return $cart;
    }

    public function recalculateCartDeliveryCharge(&$cart)
    {
        /* #115: a cart with several stores: each store's charge with its own rules and position, then added. */
        if (\App\Services\MultiStoreCart::active($cart)) {
            \App\Services\MultiStoreCart::applyDelivery($cart, $_COOKIE,
                Session::get('takeawayOption') === "true" || ($cart['delivery_option'] ?? '') === 'takeaway');
            return;
        }
        /* Point 103: set again below only when traffic pricing applies. */
        unset($cart['deliveryTrafficPricing']);

        $address_lat = @$_COOKIE['address_lat'];
        $address_lng = @$_COOKIE['address_lng'];
        $vendor_latitude = $cart['vendor_latitude'] ?? @$_COOKIE['vendor_latitude'];
        $vendor_longitude = $cart['vendor_longitude'] ?? @$_COOKIE['vendor_longitude'];
        $distanceType = $cart['distanceType'] ?? @$_COOKIE['distanceType'] ?? 'km';
        $selfDelivery = filter_var($cart['isSelfDelivery'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $isCustomization = filter_var(
            $cart['is_delivery_charge_customization'] ?? (@$_COOKIE['is_delivery_charge_customization'] === 'true'),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($isCustomization) {
            $kmradius = 0;
            if ($address_lat && $address_lng && $vendor_latitude && $vendor_longitude) {
                $kmradius = $this->distance($address_lat, $address_lng, $vendor_latitude, $vendor_longitude, $distanceType);
            }
            $cart['deliverykm'] = $kmradius;

            // Maximum delivery charge among products in cart
            $maxDeliveryCharge = null;
            if (!empty($cart['item']) && is_array($cart['item'])) {
                foreach ($cart['item'] as $vId => $items) {
                    if (is_array($items)) {
                        foreach ($items as $pId => $itemData) {
                            $tiers = $itemData['delivery_charges'] ?? [];
                            if (!empty($tiers) && is_array($tiers)) {
                                $itemCharge = $this->calculateTierDeliveryCharge($tiers, $kmradius);
                                if ($maxDeliveryCharge === null || $itemCharge > $maxDeliveryCharge) {
                                    $maxDeliveryCharge = $itemCharge;
                                }
                            }
                        }
                    }
                }
            }

            if ($maxDeliveryCharge !== null) {
                $cart['deliverychargemain'] = round($maxDeliveryCharge, 2);
            } else {
                $cart['deliverychargemain'] = 0;
            }
        } else {
            // Global setting (Screenshot 1) / flat ecommerce delivery charge
            if (isset($_COOKIE['service_type']) && $_COOKIE['service_type'] == "Ecommerce Service" && isset($_COOKIE['ecommerce_delivery_charge'])) {
                $cart['deliverychargemain'] = @$_COOKIE['ecommerce_delivery_charge'];
                $cart['deliverykm'] = '';
            } else {
                $deliveryChargemain = @$_COOKIE['deliveryChargemain'];
                if (@$deliveryChargemain && @$address_lat && @$address_lng && @$vendor_latitude && @$vendor_longitude) {
                    $deliveryChargemain = json_decode($deliveryChargemain);
                    if (!empty($deliveryChargemain)) {
                        $delivery_charges_per_km = (float)($deliveryChargemain->delivery_charges_per_km ?? 0);
                        $minimum_delivery_charges = (float)($deliveryChargemain->minimum_delivery_charges ?? 0);
                        $minimum_delivery_charges_within_km = (float)($deliveryChargemain->minimum_delivery_charges_within_km ?? 0);
                        $kmradius = $this->distance($address_lat, $address_lng, $vendor_latitude, $vendor_longitude, $distanceType);
                        if ($minimum_delivery_charges_within_km >= $kmradius) {
                            $cart['deliverychargemain'] = $minimum_delivery_charges;
                        } else {
                            $cart['deliverychargemain'] = round(($kmradius * $delivery_charges_per_km), 2);
                        }
                        $cart['deliverykm'] = $kmradius;

                        /* Point 103: the time part and the busy multiplier, on
                           the region's charge only - a store's own charge (the
                           admin's settings carry vendor_can_modify, a store's
                           own do not) stays as it is. */
                        if (property_exists($deliveryChargemain, 'vendor_can_modify')) {
                            [$cart['deliverychargemain'], $cart['deliveryTrafficPricing']] = \App\Services\TrafficPricing::forDelivery(
                                (float) $cart['deliverychargemain'], (float) $kmradius, (string) $distanceType, $delivery_charges_per_km,
                                (string) ($cart['vendor']['id'] ?? ''), $vendor_latitude, $vendor_longitude, $address_lat, $address_lng);
                        }
                    }
                }
            }
        }

        $cart['delivery_option'] = Session::get('takeawayOption') === "true" ? "takeaway" : ($cart['delivery_option'] ?? "delivery");
        $cart['deliverycharge'] = ($cart['delivery_option'] === 'delivery' && !$selfDelivery) ? ($cart['deliverychargemain'] ?? 0) : 0;
        $cart['deliveryCharge'] = $cart['deliverycharge'];
    }

    public function calculateTierDeliveryCharge($tiers, $kmradius)
    {
        if (empty($tiers) || !is_array($tiers)) {
            return 0;
        }

        // Sort tiers by minimum_delivery_charges_within_km ascending
        usort($tiers, function ($a, $b) {
            $aWithin = (float)($a['minimum_delivery_charges_within_km'] ?? $a['minimumDeliveryChargesWithinKm'] ?? 0);
            $bWithin = (float)($b['minimum_delivery_charges_within_km'] ?? $b['minimumDeliveryChargesWithinKm'] ?? 0);
            return $aWithin <=> $bWithin;
        });

        foreach ($tiers as $tier) {
            $withinKm = (float)($tier['minimum_delivery_charges_within_km'] ?? $tier['minimumDeliveryChargesWithinKm'] ?? 0);
            $minCharge = (float)($tier['minimum_delivery_charges'] ?? $tier['minimumDeliveryCharges'] ?? 0);
            if ($kmradius <= $withinKm) {
                return $minCharge;
            }
        }

        $lastTier = end($tiers);
        $perKm = (float)($lastTier['delivery_charges_per_km'] ?? $lastTier['deliveryChargesPerKm'] ?? 0);
        return round($kmradius * $perKm, 2);
    }
}