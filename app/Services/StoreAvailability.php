<?php

namespace App\Services;

use App\Helpers\FirestoreHelper;

/**
 * F106 (client point 106; the user's decision 31 Dec): a store can be made INACTIVE by its vendor (Store panel, store app)
 * or by the admin: vendors/{id}.isActive === false. An inactive store and its products are hidden from customers and no
 * new order can be placed with it; the vendor's other stores are not affected, and orders already placed continue.
 * true or missing = active (every store was active before F106).
 *
 * The browser lists hide it through the footer's storeMatchesRegion() (and the pages' own checks); this class is the
 * server's side: the store and product pages, the cart and the checkout. A store that cannot be read (Firestore down)
 * counts as active: a read error never blocks a customer.
 */
class StoreAvailability
{
    /** One read per store per request. */
    private static $stores = [];
    private static $products = [];

    const ID = '/^[A-Za-z0-9_-]{1,128}$/';

    /** The store document, or null (unknown id, missing, or not readable). */
    public static function store($vendorId)
    {
        $vendorId = (string)$vendorId;
        if (!preg_match(self::ID, $vendorId)) {
            return null;
        }
        if (!array_key_exists($vendorId, self::$stores)) {
            try {
                self::$stores[$vendorId] = FirestoreHelper::getDocument('vendors/' . $vendorId);
            } catch (\Throwable $e) {
                self::$stores[$vendorId] = null;
            }
        }
        return self::$stores[$vendorId];
    }

    /** Whether this store is inactive (its own switch off). */
    public static function inactive($vendorId)
    {
        $s = self::store($vendorId);
        return is_array($s) && ($s['isActive'] ?? null) === false;
    }

    /** The store id of a product, or '' (unknown product). */
    public static function productStore($productId)
    {
        $productId = (string)$productId;
        if (!preg_match(self::ID, $productId)) {
            return '';
        }
        if (!array_key_exists($productId, self::$products)) {
            try {
                $p = FirestoreHelper::getDocument('vendor_products/' . $productId);
            } catch (\Throwable $e) {
                $p = null;
            }
            self::$products[$productId] = is_array($p) ? (string)($p['vendorID'] ?? '') : '';
        }
        return self::$products[$productId];
    }

    /** Whether this product belongs to an inactive store. */
    public static function productInactive($productId)
    {
        $vid = self::productStore($productId);
        return $vid !== '' && self::inactive($vid);
    }

    /**
     * Takes the products of inactive stores out of a session cart (MultiStoreCart's clean-up after it). Returns the
     * names of the stores taken out (to tell the customer), [] when nothing changed.
     */
    public static function dropInactive(?array &$cart)
    {
        if (!is_array($cart)) {
            return [];
        }
        $gone = [];
        foreach (MultiStoreCart::storeIds($cart) as $vid) {
            if (self::inactive($vid)) {
                $s = self::store($vid);
                $gone[] = (string)($s['title'] ?? ($cart['stores'][$vid]['name'] ?? ($cart['vendor']['name'] ?? '')));
                $cart['item'][$vid] = [];
            }
        }
        if ($gone) {
            MultiStoreCart::forgetEmptyStores($cart);
            MultiStoreCart::restoreSingle($cart);
        }
        return $gone;
    }

    /** For tests. */
    public static function forget()
    {
        self::$stores = [];
        self::$products = [];
    }
}
