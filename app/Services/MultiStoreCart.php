<?php

namespace App\Services;

use App\Helpers\FirestoreHelper;
use App\Support\OrderLineAddons;
use Illuminate\Support\Facades\Log;

/**
 * #115: a cart with products from several stores of the same service (decisions, user, 27 Nov 2026):
 *  - one order per store, linked as one purchase (vendor_orders.multiStoreGroupId / multiStoreGroupSize), one payment;
 *  - a driver per store: each store's delivery charge is worked out as for a one-store cart (its own distance to the
 *    customer, its own charge rules saved when its product was added), and the charges are added;
 *  - a store's coupon discounts only that store's products; a coupon for all stores is shared in proportion to each
 *    store's subtotal; the tip is shared the same way; the platform fee is charged once, on the first store's order;
 *  - the admin switches it on and sets the maximum number of stores (settings/multiStoreCart {enabled, maxStores}).
 *
 * A cart with ONE store is never touched by this class (isMulti() false): every one-store path stays as it was.
 * Per store, the cart keeps cart['stores'][vendorId] (what was sent with that store's products) and, after
 * applyDelivery(), cart['storeDelivery'][vendorId].
 */
class MultiStoreCart
{
    const DEFAULT_MAX = 3;

    protected static $settings;

    /** settings/multiStoreCart: ['enabled' => bool, 'maxStores' => 2..10]. Off when missing or unreadable. */
    public static function settings()
    {
        if (self::$settings === null) {
            $d = [];
            try {
                $d = FirestoreHelper::getDocument('settings/multiStoreCart') ?: [];
            } catch (\Throwable $e) {
                Log::warning('multi-store cart settings not read: ' . $e->getMessage());
            }
            $max = (int)($d['maxStores'] ?? self::DEFAULT_MAX);
            self::$settings = ['enabled' => ($d['enabled'] ?? false) === true, 'maxStores' => ($max >= 2 && $max <= 10) ? $max : self::DEFAULT_MAX];
        }
        return self::$settings;
    }

    /** For tests. */
    public static function useSettings(array $s = null)
    {
        self::$settings = $s;
    }

    /*
     * 4 Dec 2026: the session cart can be null, not only an array: opening the checkout with an empty cart saves what
     * calculateTax() returns for a cart with no store (nothing). Every method takes null as an empty cart; before,
     * that null broke "add to cart" and the checkout page for the rest of the session (TypeError).
     */

    /** The stores that have products in the cart (ids, in the order they were added). */
    public static function storeIds(?array $cart)
    {
        $ids = [];
        foreach ((array)($cart['item'] ?? []) as $vid => $items) {
            if ($vid !== '' && is_array($items) && count($items) > 0) {
                $ids[] = (string)$vid;
            }
        }
        return $ids;
    }

    public static function isMulti(?array $cart)
    {
        return count(self::storeIds($cart)) > 1;
    }

    /**
     * Worked out per store: several stores now, or a cart that had several and is down to one (its delivery then
     * keeps coming from that store's saved rules, not from the last product page the customer opened).
     */
    public static function active(?array $cart)
    {
        return self::isMulti($cart) || (!empty($cart['msMath']) && count(self::storeIds($cart)) === 1);
    }

    /** After a removal leaves one store: the cart-level store fields describe that store again. */
    public static function restoreSingle(?array &$cart)
    {
        if ($cart === null) {   // an empty session cart
            return;
        }
        $ids = self::storeIds($cart);
        if (count($ids) !== 1 || empty($cart['stores'][$ids[0]])) {
            return;
        }
        $st = $cart['stores'][$ids[0]];
        $cart['vendor'] = ['id' => $ids[0], 'name' => $st['name'] ?? '', 'location' => $cart['vendor']['location'] ?? '', 'image' => $st['image'] ?? ''];
        $cart['vendor_latitude'] = $st['lat'] ?? null;
        $cart['vendor_longitude'] = $st['lng'] ?? null;
        $cart['distanceType'] = $st['distanceType'] ?? 'km';
        $cart['isSelfDelivery'] = !empty($st['isSelfDelivery']);
        $cart['is_delivery_charge_customization'] = !empty($st['customization']);
        $cart['packagingChargeEnable'] = !empty($st['packagingChargeEnable']);
        $cart['packagingCharge'] = !empty($st['packagingChargeEnable']) ? (float)($st['packagingCharge'] ?? 0) : 0;
        $cart['specialOfferType'] = ''; $cart['specialOfferDiscountVal'] = 0; $cart['specialOfferDiscount'] = 0;
        foreach ((array)($st['specialOffers'] ?? []) as $o) {
            $cart['specialOfferType'] = $o['type'];
            $cart['specialOfferDiscountVal'] = $o['discount'];
        }
        $cart['msMath'] = true;
    }

    /**
     * May a product of $vendorId join this cart?
     *  'same'    - the cart is empty or already has this store;
     *  'add'     - another store, allowed (setting on, same service, under the limit);
     *  'replace' - another store and the setting is off: the cart starts again with this store (as before #115);
     *  'limit'   - another store but the cart already has the maximum number of stores;
     *  'section' - another store of another service (the cart keeps one service).
     */
    public static function decide(?array $cart, $vendorId, $sectionId)
    {
        $ids = self::storeIds($cart);
        if (!$ids || in_array((string)$vendorId, $ids, true)) {
            return 'same';
        }
        $s = self::settings();
        if (!$s['enabled']) {
            return 'replace';
        }
        if ((string)($cart['section_id'] ?? '') !== '' && (string)$sectionId !== '' && (string)$cart['section_id'] !== (string)$sectionId) {
            return 'section';
        }
        return count($ids) >= $s['maxStores'] ? 'limit' : 'add';
    }

    /** Keeps what the product page sent for this store, so its delivery and offers can be worked out later. */
    public static function rememberStore(?array &$cart, $vendorId, array $req, array $cookies)
    {
        $cart = $cart ?? [];
        $offers = [];
        foreach ((array)($req['specialOfferForHour'] ?? []) as $o) {
            if (is_array($o) && isset($o['type'], $o['discount'])) {
                $offers[] = ['type' => (string)$o['type'], 'discount' => (float)$o['discount']];
            }
        }
        $cart['stores'][(string)$vendorId] = [
            'id' => (string)$vendorId,
            'name' => (string)($req['vendor_name'] ?? ''),
            'image' => (string)($req['vendor_image'] ?? ''),
            'lat' => $req['vendor_latitude'] ?? null,
            'lng' => $req['vendor_longitude'] ?? null,
            'distanceType' => (string)($req['distanceType'] ?? ($cookies['distanceType'] ?? 'km')),
            'isSelfDelivery' => filter_var($req['isSelfDelivery'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'customization' => filter_var($req['is_delivery_charge_customization'] ?? (($cookies['is_delivery_charge_customization'] ?? '') === 'true'), FILTER_VALIDATE_BOOLEAN),
            'ecommerceCharge' => (($cookies['service_type'] ?? '') === 'Ecommerce Service' && isset($cookies['ecommerce_delivery_charge'])) ? (float)$cookies['ecommerce_delivery_charge'] : null,
            'deliveryRules' => isset($cookies['deliveryChargemain']) ? json_decode((string)$cookies['deliveryChargemain'], true) : null,
            'packagingCharge' => (float)($req['packagingCharge'] ?? 0),
            'packagingChargeEnable' => filter_var($req['packagingChargeEnable'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'specialOffers' => $offers,
        ];
    }

    /** Drops what is kept for stores that have no product left. */
    public static function forgetEmptyStores(?array &$cart)
    {
        if ($cart === null) {   // an empty session cart
            return;
        }
        foreach ((array)($cart['item'] ?? []) as $vid => $items) {
            if (!is_array($items) || count($items) === 0) {
                unset($cart['item'][$vid]);
            }
        }
        $ids = self::storeIds($cart);
        foreach (array_keys((array)($cart['stores'] ?? [])) as $vid) {
            if (!in_array((string)$vid, $ids, true)) {
                unset($cart['stores'][$vid]);
            }
        }
        if (!$ids) {
            unset($cart['storeDelivery']);
        }
    }

    public static function distance($lat1, $lon1, $lat2, $lon2, $unit)
    {
        if (!is_numeric($lat1) || !is_numeric($lon1) || !is_numeric($lat2) || !is_numeric($lon2)) {
            return 0.0;
        }
        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        $miles = rad2deg(acos(max(-1.0, min(1.0, $dist)))) * 60 * 1.1515;
        return strtoupper((string)$unit) === 'KM' ? $miles * 1.609344 : $miles;
    }

    /** The same tier rule as CheckoutController::calculateTierDeliveryCharge(). */
    public static function tierCharge($tiers, $km)
    {
        if (empty($tiers) || !is_array($tiers)) {
            return 0.0;
        }
        usort($tiers, function ($a, $b) {
            return (float)($a['minimum_delivery_charges_within_km'] ?? $a['minimumDeliveryChargesWithinKm'] ?? 0)
                <=> (float)($b['minimum_delivery_charges_within_km'] ?? $b['minimumDeliveryChargesWithinKm'] ?? 0);
        });
        foreach ($tiers as $t) {
            if ($km <= (float)($t['minimum_delivery_charges_within_km'] ?? $t['minimumDeliveryChargesWithinKm'] ?? 0)) {
                return (float)($t['minimum_delivery_charges'] ?? $t['minimumDeliveryCharges'] ?? 0);
            }
        }
        $last = end($tiers);
        return round($km * (float)($last['delivery_charges_per_km'] ?? $last['deliveryChargesPerKm'] ?? 0), 2);
    }

    /**
     * Each store's delivery charge, worked out with the rules of a one-store cart (customization tiers, the
     * e-commerce flat charge, or the per-km rules with the region's traffic pricing), from the store's own position
     * to the customer's address. Writes cart['storeDelivery'] and the cart's total delivery charge.
     */
    public static function applyDelivery(?array &$cart, array $cookies, $takeaway)
    {
        if ($cart === null) {   // an empty session cart
            return;
        }
        unset($cart['deliveryTrafficPricing']);   // per store now, on each store's order
        $alat = $cookies['address_lat'] ?? null;
        $alng = $cookies['address_lng'] ?? null;
        $out = [];
        $sum = 0.0;
        foreach (self::storeIds($cart) as $vid) {
            $st = $cart['stores'][$vid] ?? [];
            $unit = $st['distanceType'] ?? 'km';
            $km = ($alat && $alng && isset($st['lat'], $st['lng'])) ? self::distance($alat, $alng, $st['lat'], $st['lng'], $unit) : 0.0;
            $charge = 0.0;
            $traffic = null;
            if (!empty($st['customization'])) {
                $max = null;
                foreach ((array)$cart['item'][$vid] as $line) {
                    if (!empty($line['delivery_charges']) && is_array($line['delivery_charges'])) {
                        $c = self::tierCharge($line['delivery_charges'], $km);
                        $max = $max === null ? $c : max($max, $c);
                    }
                }
                $charge = $max === null ? 0.0 : round($max, 2);
            } elseif (isset($st['ecommerceCharge']) && $st['ecommerceCharge'] !== null) {
                $charge = (float)$st['ecommerceCharge'];
                $km = 0.0;
            } elseif (is_array($st['deliveryRules'] ?? null) && $alat && $alng && isset($st['lat'], $st['lng'])) {
                $r = $st['deliveryRules'];
                $perKm = (float)($r['delivery_charges_per_km'] ?? 0);
                $charge = ((float)($r['minimum_delivery_charges_within_km'] ?? 0) >= $km) ? (float)($r['minimum_delivery_charges'] ?? 0) : round($km * $perKm, 2);
                if (array_key_exists('vendor_can_modify', $r)) {   // the region's charge (not the store's own): point 103
                    try {
                        [$charge, $traffic] = TrafficPricing::forDelivery((float)$charge, (float)$km, (string)$unit, $perKm, (string)$vid, $st['lat'], $st['lng'], $alat, $alng);
                    } catch (\Throwable $e) {
                        Log::warning('traffic pricing skipped for a multi-store cart: ' . $e->getMessage());
                    }
                }
            }
            $self = !empty($st['isSelfDelivery']);
            $due = ($takeaway || $self) ? 0.0 : (float)$charge;
            $out[$vid] = ['charge' => round($due, 2), 'km' => round($km, 2), 'distanceType' => $unit, 'isSelfDelivery' => $self, 'trafficPricing' => $due > 0 ? $traffic : null];
            $sum += $due;
        }
        $cart['storeDelivery'] = $out;
        $cart['deliverychargemain'] = round($sum, 2);
        $cart['deliverykm'] = '';
        $cart['isSelfDelivery'] = false;   // shown per store
        $cart['delivery_option'] = $takeaway ? 'takeaway' : ($cart['delivery_option'] ?? 'delivery');
        $cart['deliverycharge'] = $cart['delivery_option'] === 'delivery' ? $cart['deliverychargemain'] : 0;
        $cart['deliveryCharge'] = $cart['deliverycharge'];
        $cart['packagingCharge'] = self::packagingTotal($cart);
    }

    public static function packagingTotal(?array $cart)
    {
        $sum = 0.0;
        foreach (self::storeIds($cart) as $vid) {
            $st = $cart['stores'][$vid] ?? [];
            if (!empty($st['packagingChargeEnable'])) {
                $sum += (float)($st['packagingCharge'] ?? 0);
            }
        }
        return round($sum, 2);
    }

    protected static function share($total, $part, $whole)
    {
        return $whole > 0 ? $total * $part / $whole : 0.0;
    }

    /**
     * The purchase split by store, in the order the stores were added (the first store's order carries the
     * platform fee). Amounts are rounded to the currency's decimals and the last store takes the rounding rest, so
     * the stores add up to the cart exactly.
     *  ['stores' => [vid => [vendorId, name, subtotal, couponDiscount, specialDiscount, specialType, specialValue,
     *    deliveryCharge, km, isSelfDelivery, trafficPricing, packagingCharge, tip, platformFee]], 'totals' => [...]]
     */
    public static function summary(array $cart)
    {
        $ids = self::storeIds($cart);
        $dec = (int)($cart['decimal_degits'] ?? 2);
        $sub = [];
        foreach ($ids as $vid) {
            $s = 0.0;
            foreach ((array)$cart['item'][$vid] as $line) {
                $s += OrderLineAddons::cartLineTotal($line);
            }
            $sub[$vid] = $s;
        }
        $all = array_sum($sub);

        // coupon: a store's coupon on that store only; a coupon for all stores shared by subtotal
        $coupon = $cart['coupon'] ?? [];
        $couponStore = (string)($coupon['vendorID'] ?? '');
        $couponDisc = array_fill_keys($ids, 0.0);
        if (!empty($coupon['discountType'])) {
            $base = ($couponStore !== '' && isset($sub[$couponStore])) ? $sub[$couponStore] : $all;
            $amount = $coupon['discountType'] === 'Fix Price' ? (float)$coupon['discount'] : $base * (float)$coupon['discount'] / 100;
            $amount = max(0.0, min($amount, $base));
            if ($couponStore !== '' && isset($sub[$couponStore])) {
                $couponDisc[$couponStore] = $amount;
            } elseif ($couponStore === '') {
                foreach ($ids as $vid) {
                    $couponDisc[$vid] = self::share($amount, $sub[$vid], $all);
                }
            }   // a coupon of a store that is not in the cart discounts nothing
        }
        $couponDisc = self::roundSplit($couponDisc, array_sum($couponDisc), $dec);

        $rows = [];
        $tip = (float)($cart['tip_amount'] ?? 0);
        $tipSplit = [];
        foreach ($ids as $vid) {
            $tipSplit[$vid] = self::share($tip, $sub[$vid], $all);
        }
        $tipSplit = self::roundSplit($tipSplit, $tip, $dec);
        $platform = (float)($cart['platformCharge'] ?? 0);
        foreach ($ids as $i => $vid) {
            $st = $cart['stores'][$vid] ?? [];
            // the store's own special offer, on its own subtotal (as for a one-store cart)
            $special = 0.0; $sType = ''; $sVal = 0.0;
            foreach ((array)($st['specialOffers'] ?? []) as $o) {
                $sType = $o['type']; $sVal = (float)$o['discount'];
                $special = $o['type'] === 'percentage' ? $sub[$vid] * $sVal / 100 : $sVal;
            }
            $special = round(max(0.0, min($special, $sub[$vid] - $couponDisc[$vid])), 2);
            $d = $cart['storeDelivery'][$vid] ?? ['charge' => 0, 'km' => 0, 'isSelfDelivery' => false, 'trafficPricing' => null];
            $rows[$vid] = [
                'vendorId' => $vid, 'name' => (string)($st['name'] ?? ''),
                'subtotal' => round($sub[$vid], $dec), 'couponDiscount' => $couponDisc[$vid],
                'specialDiscount' => $special, 'specialType' => $sType, 'specialValue' => $sVal,
                'deliveryCharge' => round((float)$d['charge'], $dec), 'km' => (float)($d['km'] ?? 0),
                'distanceType' => (string)($d['distanceType'] ?? ($st['distanceType'] ?? 'km')),
                'isSelfDelivery' => !empty($d['isSelfDelivery']), 'trafficPricing' => $d['trafficPricing'] ?? null,
                'packagingCharge' => !empty($st['packagingChargeEnable']) ? round((float)($st['packagingCharge'] ?? 0), $dec) : 0.0,
                'packagingChargeEnable' => !empty($st['packagingChargeEnable']),
                'tip' => $tipSplit[$vid], 'platformFee' => $i === 0 ? round($platform, $dec) : 0.0,
            ];
        }
        $t = ['subtotal' => 0.0, 'couponDiscount' => 0.0, 'specialDiscount' => 0.0, 'deliveryCharge' => 0.0, 'packagingCharge' => 0.0, 'tip' => 0.0, 'platformFee' => 0.0];
        foreach ($rows as $r) {
            foreach ($t as $k => $_) {
                $t[$k] += $r[$k];
            }
        }
        foreach ($t as $k => $v) {
            $t[$k] = round($v, $dec);
        }
        // 'order': the stores in cart order (a browser may re-sort an object's numeric-looking keys)
        return ['stores' => $rows, 'order' => array_keys($rows), 'totals' => $t, 'count' => count($rows)];
    }

    /** Rounds each part to $dec decimals; the last part takes the rest so they add up to round($total). */
    public static function roundSplit(array $parts, $total, $dec)
    {
        $out = [];
        $done = 0.0;
        $keys = array_keys($parts);
        foreach ($keys as $i => $k) {
            if ($i === count($keys) - 1) {
                $out[$k] = round(round($total, $dec) - $done, $dec);
            } else {
                $out[$k] = round($parts[$k], $dec);
                $done += $out[$k];
            }
        }
        return $out;
    }
}
