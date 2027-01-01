<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Spideli Commodities, WEBSITE step (client's answers 16 Dec, decisions C1-C13 in the admin's docs/COMMODITIES-PLAN.md; the
 * operator's side is the admin's App\Helpers\Commodities). What a customer does on spideli.com in a Commodities section:
 *
 *  - browse(): the published posts (com_items, status "open", not past their date) of the section, Available / Needs, product
 *    or service; never the poster's name or contact (C7), only the number of people interested (C6);
 *  - documents (C1): the Commodities documents the admin asks for (Document Management, type "commodities"), uploaded to
 *    Storage commodities_documents/{uid}/ and recorded in documents_verify/{uid} as the other documents;
 *    users.commoditiesDocumentVerify becomes false (pending) until the admin approves them all (true);
 *  - post(): once approved, an offer ("available") or a need ("needs"), a product (admin list, its units) or a service; the
 *    code CMD-000123 from counters/com_items (one transaction); status "waiting" until the operator checks it (C8);
 *  - interest(): "I'm interested" on a published post with a proposed price, a quantity, a message; one per customer and post
 *    (com_interests/{cmn_hash}); the post's interestCount + 1 and a notice to its owner, in one transaction;
 *  - My Commodities: my posts (withdraw while waiting / open; extend an open or expired one by the region's days), my
 *    interests, my deals (made by the operator, C10);
 *  - payDeal: a deal "through Spideli" waiting for the buyer's payment is paid by Spideli wallet or the region's #92
 *    gateways (flow "commodities_deal", checkout com_checkouts/{cmk_...}); the deal becomes "paid": Spideli HOLDS the money
 *    until the operator settles it (the seller's wallet gets the amount minus the fee) or cancels it (refund to the buyer's
 *    wallet), both in the admin. By wallet: the buyer's wallet line wallet/com_{dealId}_b (never twice).
 */
class CommoditiesShop extends RealEstateRentShop
{
    const FLAG = 'commodities-service';
    const SERVICE = 'Commodities Service';
    const FLOW = 'commodities_deal';
    const DOC = '/^[A-Za-z0-9_-]{1,128}$/';
    const CHECKOUT_ID = '/^cmk_[0-9]+_[a-z0-9]{10}$/';
    const SECTIONS = ['available', 'needs'];
    const KINDS = ['product', 'service'];
    const STATUSES = ['waiting', 'open', 'in_progress', 'settled', 'cancelled', 'expired', 'refused'];
    const DEAL_STATUSES = ['awaiting_payment', 'agreed', 'paid', 'settled', 'cancelled'];
    const PHOTOS = 5;
    const DOC_TYPE = 'commodities';
    const DOC_FOLDER = 'commodities_documents';
    const PHOTO_FOLDER = 'commodities_items';
    const VERIFY = 'commoditiesDocumentVerify';
    const PAID_NOTE = 'Commodities payment';

    /* ------------------------------------------------------------ the section, regions, products */

    /** The Commodities section (switched on), or null. */
    public static function section($sectionId)
    {
        $s = preg_match(self::DOC, (string)$sectionId) ? self::get('sections/' . $sectionId) : null;
        return $s && ($s['serviceTypeFlag'] ?? '') === self::FLAG && ($s['isActive'] ?? true) !== false ? $s + ['id' => (string)$sectionId] : null;
    }

    /** The section's regions that have a currency: [regionId => name]. */
    public static function regions(array $section)
    {
        $out = [];
        foreach (array_filter((array)($section['regionIds'] ?? []), function ($x) { return is_string($x) && preg_match(self::DOC, $x); }) as $rid) {
            [$code, , $name] = self::regionCurrency($rid);
            if ($code !== '') {
                $out[$rid] = $name ?: $rid;
            }
        }
        return $out;
    }

    /**
     * The customer's region in this section (user, 16 Dec: taken from the account, not chosen): the Carpool rule
     * (CarpoolShop::userRegion: the account's regions, the header's region, the account's country, the section's only
     * region). ['id', 'name', 'currency', ...] or null when the customer is in none of the section's regions.
     */
    public static function userRegion(array $user = null, array $section = null, $visitorRegion = '')
    {
        return CarpoolShop::userRegion($user, $section, (string)$visitorRegion);
    }

    /** [code, currencies document] of a region (public, for the views). */
    public static function currencyOf($regionId)
    {
        [$code, $cur] = self::regionCurrency($regionId);
        return [$code, $cur];
    }

    /** The active categories and products: [[catId => name], [productId => {name, categoryId, units}]], sorted. */
    public static function products()
    {
        $cats = [];
        foreach (EventShop::query('com_categories', [], 500) as $id => $c) {
            if (($c['active'] ?? true) !== false && trim((string)($c['name'] ?? '')) !== '') {
                $cats[$id] = ['name' => trim((string)$c['name']), 'order' => (int)($c['order'] ?? 0)];
            }
        }
        uasort($cats, function ($a, $b) { return [$a['order'], mb_strtolower($a['name'])] <=> [$b['order'], mb_strtolower($b['name'])]; });
        $prods = [];
        foreach (EventShop::query('com_products', [], 2000) as $id => $p) {
            $units = array_values(array_filter((array)($p['units'] ?? []), function ($u) { return is_string($u) && trim($u) !== ''; }));
            if (($p['active'] ?? true) !== false && isset($cats[$p['categoryId'] ?? '']) && trim((string)($p['name'] ?? '')) !== '' && $units) {
                $prods[$id] = ['name' => trim((string)$p['name']), 'categoryId' => (string)$p['categoryId'], 'units' => $units];
            }
        }
        uasort($prods, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        return [array_map(function ($c) { return $c['name']; }, $cats), $prods];
    }

    /** The region's validity days for a new / extended post (admin com_settings/{regionId}; 30 by default). */
    public static function validityDays($regionId)
    {
        $s = preg_match(self::DOC, (string)$regionId) ? (self::get('com_settings/' . $regionId) ?: []) : [];
        return is_numeric($s['validityDays'] ?? null) && $s['validityDays'] >= 1 ? min(365, (int)$s['validityDays']) : 30;
    }

    /* ------------------------------------------------------------ reading posts */

    public static function state(array $item)
    {
        return in_array($item['status'] ?? '', self::STATUSES, true) ? $item['status'] : 'waiting';
    }

    public static function dealState(array $deal)
    {
        return in_array($deal['status'] ?? '', self::DEAL_STATUSES, true) ? $deal['status'] : 'agreed';
    }

    /** Published = open and not past its date. */
    public static function published(array $item, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $until = $item['validUntil'] ?? null;
        return self::state($item) === 'open' && (!$until instanceof \DateTimeInterface || $until > $now);
    }

    /** The section's published posts, newest first (no owner details leave this class for the views: see card()). */
    public static function browse($sectionId, \DateTimeInterface $now = null)
    {
        $out = [];
        foreach (EventShop::query('com_items', ['sectionId' => (string)$sectionId, 'status' => 'open'], 1000) as $id => $d) {
            if (self::published($d, $now)) {
                $out[$id] = self::card($d) + ['id' => $id];
            }
        }
        uasort($out, function ($a, $b) { return self::ts($b['publishedAt'] ?? $b['createdAt'] ?? null) <=> self::ts($a['publishedAt'] ?? $a['createdAt'] ?? null); });
        return $out;
    }

    /** What anyone may see of a post (C6, C7): no owner, no proposed prices. */
    public static function card(array $d)
    {
        $keep = ['code', 'title', 'section', 'kind', 'productId', 'productName', 'quantity', 'unit', 'quality', 'price', 'priceOnRequest', 'lookingFor', 'photos',
            'regionId', 'city', 'currency', 'validUntil', 'description', 'interestCount', 'status', 'sectionId', 'createdAt', 'publishedAt', 'id'];
        $c = array_intersect_key($d, array_flip($keep));
        $c['photos'] = array_values(array_filter((array)($c['photos'] ?? []), function ($u) { return is_string($u) && preg_match('#^https://#', $u); }));
        $c['interestCount'] = max(0, (int)($c['interestCount'] ?? 0));
        return $c;
    }

    /** Filters of the home page. */
    public static function matches(array $c, array $f)
    {
        if ($f['side'] !== '' && ($c['section'] ?? '') !== $f['side']) {
            return false;
        }
        if ($f['kind'] !== '' && ($c['kind'] ?? '') !== $f['kind']) {
            return false;
        }
        if ($f['product'] !== '' && ($c['productId'] ?? '') !== $f['product']) {
            return false;
        }
        if ($f['q'] !== '') {
            $hay = \App\Support\SearchText::norm(implode(' ', [(string)($c['code'] ?? ''), (string)($c['title'] ?? ''), (string)($c['productName'] ?? ''), (string)($c['city'] ?? ''),
                (string)($c['lookingFor'] ?? ''), (string)($c['description'] ?? '')]));
            if (mb_strpos($hay, \App\Support\SearchText::norm($f['q'])) === false) {   // F87: no accents, no case
                return false;
            }
        }
        return true;
    }

    /**
     * A post for its page: a published one for anyone, any of the customer's own. ['item' => card, 'mine' => bool,
     * 'myInterest' => their interest or null, 'status' => state], or a RuntimeException.
     */
    public static function item($id, $uid = null)
    {
        $d = preg_match(self::DOC, (string)$id) ? self::get('com_items/' . $id) : null;
        $mine = $d && $uid !== null && (string)($d['ownerId'] ?? '') === (string)$uid;
        if (!$d || (!$mine && !self::published($d))) {
            throw new \RuntimeException(trans('lang.cm_unknown'));
        }
        $myInterest = $uid !== null && !$mine ? self::get('com_interests/' . self::interestId($id, $uid)) : null;
        return ['item' => self::card($d) + ['id' => (string)$id], 'mine' => $mine, 'myInterest' => $myInterest, 'status' => self::state($d), 'refusedReason' => $mine ? (string)($d['refusedReason'] ?? '') : ''];
    }

    /* ------------------------------------------------------------ documents (C1) */

    /** The Commodities documents the admin asks for (enabled, type "commodities"): [id => {title, frontSide, backSide}]. */
    public static function documentTypes()
    {
        $out = [];
        foreach (EventShop::query('documents', ['type' => self::DOC_TYPE], 100) as $id => $d) {
            if (($d['enable'] ?? false) === true) {
                $out[$id] = ['title' => trim((string)($d['title'] ?? '')) ?: $id, 'frontSide' => ($d['frontSide'] ?? true) !== false, 'backSide' => ($d['backSide'] ?? false) === true];
            }
        }
        uasort($out, function ($a, $b) { return strcasecmp($a['title'], $b['title']); });
        return $out;
    }

    /** What the customer sent (all their documents_verify entries): [documentId => {frontImage, backImage, status}]. */
    public static function myDocuments($uid)
    {
        return CarpoolProfile::myDocuments($uid);
    }

    /** approved | pending | none */
    public static function docState(array $user = null)
    {
        $v = $user[self::VERIFY] ?? null;
        return $v === true ? 'approved' : ($v === false ? 'pending' : 'none');
    }

    /** A file the customer uploaded to one of their own Commodities folders in Storage. */
    public static function ownFile($url, $uid, $folder = self::DOC_FOLDER)
    {
        return is_string($url) && preg_match('#^https://firebasestorage\.googleapis\.com/v0/b/[^/?\#]+/o/' . preg_quote($folder, '#') . '%2F' . preg_quote(rawurlencode((string)$uid), '#') . '%2F[^\s"<>]+$#', $url) === 1;
    }

    /**
     * "Send for checking": $in = front[docId], back[docId] (new uploads; empty = keep what was sent). Every document asked for
     * must have its sides; an approved one is kept. Returns the number sent, or [errors]. The customer becomes pending.
     */
    public static function submitDocuments($uid, array $in)
    {
        $types = self::documentTypes();
        if (!$types) {
            return [trans('lang.cm_docs_none_defined')];
        }
        $mine = self::myDocuments($uid);
        $e = [];
        $send = [];
        foreach ($types as $id => $t) {
            if (($mine[$id]['status'] ?? '') === 'approved') {
                continue;
            }
            $entry = ['documentId' => $id, 'frontImage' => '', 'backImage' => '', 'status' => 'uploaded'];
            foreach (['front' => 'frontImage', 'back' => 'backImage'] as $side => $field) {
                if (!$t[$side . 'Side']) {
                    continue;
                }
                $new = trim((string)($in[$side][$id] ?? ''));
                $old = ($mine[$id]['status'] ?? '') === 'rejected' ? '' : (string)($mine[$id][$field] ?? '');
                $url = $new !== '' ? $new : $old;
                if ($url === '' || !(self::ownFile($url, $uid) || ($new === '' && $url === $old))) {
                    $e[] = trans('lang.cm_docs_err_side', ['doc' => $t['title'], 'side' => trans('lang.cm_docs_' . $side)]);
                    continue;
                }
                $entry[$field] = $url;
            }
            $changed = !isset($mine[$id]) || $mine[$id]['status'] === 'rejected' || $entry['frontImage'] !== $mine[$id]['frontImage'] || $entry['backImage'] !== $mine[$id]['backImage'];
            if ($changed) {
                $send[$id] = $entry;
            }
        }
        if ($e) {
            return array_values(array_unique($e));
        }
        if (!$send) {
            return [trans('lang.cm_docs_nothing_new')];
        }
        return self::transact(function ($read) use ($uid, $send) {
            $docs = $read(['documents_verify/' . $uid, 'users/' . $uid]);
            if (!$docs['users/' . $uid]) {
                throw new \RuntimeException(trans('lang.cm_failed'));
            }
            $cur = $docs['documents_verify/' . $uid] ?: [];
            $list = [];
            foreach ((array)($cur['documents'] ?? []) as $d) {   // the holder's other documents (carpool, driver...) stay as they are
                if (is_array($d) && !isset($send[(string)($d['documentId'] ?? '')])) {
                    $list[] = $d;
                }
            }
            foreach ($send as $entry) {
                $list[] = $entry;
            }
            $writes = [
                ['update' => ['name' => self::name('documents_verify/' . $uid), 'fields' => ['documents' => self::encode($list), 'id' => self::encode((string)$uid),
                    'type' => self::encode((string)($cur['type'] ?? self::DOC_TYPE))]]],
                self::setField('users/' . $uid, self::VERIFY, false),   // pending until the admin approves every document
            ];
            return ['writes' => $writes, 'result' => count($send)];
        });
    }

    /* ------------------------------------------------------------ posting (C2-C5, C8) */

    /**
     * The post form: [fields, errors]. $regions = the allowed [id => name]; $products = products()[1]; $keepPhotos = the post's
     * photos when editing it.
     */
    public static function postForm(array $in, array $regions, array $products, $uid, \DateTimeInterface $now = null, array $keepPhotos = [])
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $e = [];
        $side = (string)($in['section'] ?? '');
        $kind = (string)($in['kind'] ?? '');
        if (!in_array($side, self::SECTIONS, true)) {
            $e[] = trans('lang.cm_err_section');
        }
        if (!in_array($kind, self::KINDS, true)) {
            $e[] = trans('lang.cm_err_kind');
        }
        $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 120);
        if ($title === '') {
            $e[] = trans('lang.cm_err_title');
        }
        $description = mb_substr(trim((string)($in['description'] ?? '')), 0, 2000);
        $regionId = (string)($in['regionId'] ?? '');
        if (!isset($regions[$regionId])) {
            $e[] = trans('lang.cm_err_region');
        }
        $city = mb_substr(trim((string)($in['city'] ?? '')), 0, 60);
        if ($city === '') {
            $e[] = trans('lang.cm_err_city');
        }
        $f = ['section' => $side, 'kind' => $kind, 'title' => $title, 'description' => $description, 'regionId' => $regionId, 'city' => $city];
        if ($kind === 'service') {
            $looking = mb_substr(trim((string)($in['lookingFor'] ?? '')), 0, 1000);
            if ($looking === '') {
                $e[] = trans('lang.cm_err_looking_for');
            }
            if ($description === '') {
                $e[] = trans('lang.cm_err_description');
            }
            $f += ['lookingFor' => $looking, 'photos' => []];
        } elseif ($kind === 'product') {
            $pid = (string)($in['productId'] ?? '');
            $p = $products[$pid] ?? null;
            if (!$p) {
                $e[] = trans('lang.cm_err_product');
            }
            $qty = $in['quantity'] ?? null;
            if (!is_numeric($qty) || $qty <= 0 || $qty > 1e9) {
                $e[] = trans('lang.cm_err_quantity');
            }
            $unit = (string)($in['unit'] ?? '');
            if ($p && !in_array($unit, $p['units'], true)) {
                $e[] = trans('lang.cm_err_unit');
            }
            $onRequest = $side === 'available' && !empty($in['priceOnRequest']);
            $price = trim((string)($in['price'] ?? ''));
            if ($side === 'available' && !$onRequest && (!is_numeric($price) || $price <= 0 || $price > 1e12)) {
                $e[] = trans('lang.cm_err_price');
            }
            if ($side === 'needs' && $price !== '' && (!is_numeric($price) || $price < 0 || $price > 1e12)) {
                $e[] = trans('lang.cm_err_price');
            }
            $photos = array_values(array_unique(array_filter(array_map('trim', (array)($in['photos'] ?? [])), 'strlen')));
            if (count($photos) > self::PHOTOS) {
                $e[] = trans('lang.cm_err_photos', ['n' => self::PHOTOS]);
            }
            foreach ($photos as $u) {
                if (!self::ownFile($u, $uid, self::PHOTO_FOLDER) && !in_array($u, $keepPhotos, true)) {   // editing: its own photos stay
                    $e[] = trans('lang.cm_err_photo_file');
                    break;
                }
            }
            $f += ['productId' => $pid, 'productName' => (string)($p['name'] ?? ''), 'quantity' => is_numeric($qty) ? $qty + 0 : null, 'unit' => $unit,
                'quality' => mb_substr(trim((string)($in['quality'] ?? '')), 0, 120), 'priceOnRequest' => $onRequest,
                'price' => ($onRequest || $price === '' || !is_numeric($price)) ? null : $price + 0, 'photos' => array_slice($photos, 0, self::PHOTOS)];
        }
        $until = trim((string)($in['validUntil'] ?? ''));
        $f['validUntil'] = null;
        if ($until !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $until, new \DateTimeZone('UTC'));
            if (!$d || $d->format('Y-m-d') !== $until || $d->setTime(23, 59, 59) <= $now || $d > $now->modify('+365 days')) {
                $e[] = trans('lang.cm_err_until');
            } else {
                $f['validUntil'] = $d->setTime(23, 59, 59);
            }
        }
        return [$f, array_values(array_unique($e))];
    }

    /** Creates the post (status "waiting") with its code, in one transaction. Returns [id, code]. */
    public static function post($sectionId, $uid, array $f)
    {
        [$code] = self::regionCurrency($f['regionId']);
        if ($code === '') {
            throw new \RuntimeException(trans('lang.cm_err_region'));
        }
        $id = 'cmi_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        return self::transact(function ($read) use ($sectionId, $uid, $f, $code, $id) {
            $docs = $read(['users/' . $uid, 'counters/com_items']);
            $user = $docs['users/' . $uid];
            if (!$user) {
                throw new \RuntimeException(trans('lang.cm_failed'));
            }
            if (self::docState($user) !== 'approved') {
                throw new \RuntimeException(trans('lang.cm_need_documents'));
            }
            $n = (int)self::number($docs['counters/com_items']['last'] ?? 0) + 1;
            $number = sprintf('CMD-%06d', $n);
            $item = array_filter($f, function ($v) { return $v !== null; }) + ['id' => $id, 'code' => $number, 'currency' => $code, 'ownerId' => (string)$uid,
                'sectionId' => (string)$sectionId, 'status' => 'waiting', 'interestCount' => 0, 'source' => 'website'];
            if ($f['validUntil'] === null) {
                unset($item['validUntil']);   // the operator's approval sets it from the region's days
            }
            return ['writes' => [
                ['update' => ['name' => self::name('counters/com_items'), 'fields' => ['last' => self::encode($n)]], 'updateMask' => ['fieldPaths' => ['last']]],
                self::create('com_items/' . $id, $item, ['createdAt', 'updatedAt']),
            ], 'result' => [$id, $number]];
        });
    }

    /* ------------------------------------------------------------ interests (C4-C6) */

    /** One interest per customer and post. */
    public static function interestId($itemId, $uid)
    {
        return 'cmn_' . substr(sha1((string)$itemId . '|' . (string)$uid), 0, 24);
    }

    /** The interest form for a post: [fields, errors]. A product offer asks a price; a product need asks a quantity. */
    public static function interestForm(array $item, array $in)
    {
        $e = [];
        $price = trim((string)($in['price'] ?? ''));
        $qty = trim((string)($in['quantity'] ?? ''));
        $msg = mb_substr(trim((string)($in['message'] ?? '')), 0, 500);
        $product = ($item['kind'] ?? '') === 'product';
        $offer = ($item['section'] ?? '') === 'available';
        if ($price !== '' && (!is_numeric($price) || $price < 0 || $price > 1e12)) {
            $e[] = trans('lang.cm_err_price');
        } elseif ($product && $offer && ($price === '' || $price <= 0)) {
            $e[] = trans('lang.cm_err_proposed_price');
        }
        if ($qty !== '' && (!is_numeric($qty) || $qty <= 0 || $qty > 1e9)) {
            $e[] = trans('lang.cm_err_quantity');
        } elseif ($product && !$offer && $qty === '') {
            $e[] = trans('lang.cm_err_quantity');
        }
        if (!$product && $msg === '') {
            $e[] = trans('lang.cm_err_message');
        }
        // a value that is not a number is an error above, never a number (PHP 8 throws on 'abc' + 0: F103)
        return [['price' => is_numeric($price) ? $price + 0 : null, 'quantity' => is_numeric($qty) ? $qty + 0 : null, 'message' => $msg], array_values(array_unique($e))];
    }

    /**
     * Records the interest, adds one to the post's count and tells its owner (an in-app notice), in one transaction.
     * Returns the interest id, or a RuntimeException.
     */
    public static function interest($itemId, $uid, array $f, $source = 'website')
    {
        if (!preg_match(self::DOC, (string)$itemId)) {
            throw new \RuntimeException(trans('lang.cm_unknown'));
        }
        $iid = self::interestId($itemId, $uid);
        $source = $source === 'app' ? 'app' : 'website';   // F103: the app's API (AppPayments::commodityInterest)
        return self::transact(function ($read) use ($itemId, $uid, $f, $iid, $source) {
            $docs = $read(['com_items/' . $itemId, 'users/' . $uid, 'com_interests/' . $iid]);
            $item = $docs['com_items/' . $itemId];
            $user = $docs['users/' . $uid];
            if (!$item || !$user || !self::published($item)) {
                throw new \RuntimeException(trans('lang.cm_not_open'));
            }
            if ((string)($item['ownerId'] ?? '') === (string)$uid) {
                throw new \RuntimeException(trans('lang.cm_own_post'));
            }
            if (self::docState($user) !== 'approved') {
                throw new \RuntimeException(trans('lang.cm_need_documents'));
            }
            if ($docs['com_interests/' . $iid]) {
                throw new \RuntimeException(trans('lang.cm_already_interested'));
            }
            $owner = (string)($item['ownerId'] ?? '');
            $writes = [
                self::create('com_interests/' . $iid, ['id' => $iid, 'itemId' => (string)$itemId, 'itemCode' => (string)($item['code'] ?? ''), 'userId' => (string)$uid,
                    'price' => $f['price'], 'quantity' => $f['quantity'], 'message' => $f['message'], 'status' => 'new', 'sectionId' => (string)($item['sectionId'] ?? ''),
                    'regionId' => (string)($item['regionId'] ?? ''), 'source' => $source], ['createdAt']),
                self::update('com_items/' . $itemId, ['interestCount' => max(0, (int)($item['interestCount'] ?? 0)) + 1], ['updatedAt']),
            ];
            if (preg_match(self::DOC, $owner)) {   // C11: the poster is told (never who it is: C7)
                $nid = 'cmnt_' . (int)floor(microtime(true) * 1000) . '_' . self::random(8);
                $writes[] = self::create('users/' . $owner . '/notifications/' . $nid, ['type' => 'com_new_interest', 'title' => trans('lang.cm_notice_title'),
                    'body' => trans('lang.cm_notice_body', ['code' => (string)($item['code'] ?? ''), 'title' => (string)($item['title'] ?? '')]), 'category' => 'account',
                    'source' => 'commodities', 'read' => false, 'data' => ['type' => 'com_new_interest', 'itemId' => (string)$itemId]], ['createdAt']);
            }
            return ['writes' => $writes, 'result' => $iid];
        });
    }

    /* ------------------------------------------------------------ My Commodities */

    public static function myItems($uid)
    {
        $out = [];
        foreach (EventShop::query('com_items', ['ownerId' => (string)$uid], 500) as $id => $d) {
            $out[$id] = self::card($d) + ['id' => $id, 'refusedReason' => (string)($d['refusedReason'] ?? '')];
        }
        uasort($out, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $out;
    }

    /** My interests with their post (as anyone sees it). */
    public static function myInterests($uid)
    {
        $out = [];
        $items = [];
        foreach (EventShop::query('com_interests', ['userId' => (string)$uid], 500) as $id => $d) {
            $itemId = (string)($d['itemId'] ?? '');
            if (!array_key_exists($itemId, $items)) {
                $items[$itemId] = preg_match(self::DOC, $itemId) ? self::get('com_items/' . $itemId) : null;
            }
            $out[$id] = $d + ['id' => $id, 'item' => $items[$itemId] ? self::card($items[$itemId]) + ['id' => $itemId] : null];
        }
        uasort($out, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $out;
    }

    /** My deals as buyer or seller: [id => deal + role]. The other side is never named (C7). */
    public static function myDeals($uid)
    {
        $out = [];
        foreach (['buyerId' => 'buyer', 'sellerId' => 'seller'] as $field => $role) {
            foreach (EventShop::query('com_deals', [$field => (string)$uid], 500) as $id => $d) {
                $out[$id] = $d + ['id' => $id, 'role' => $role];
            }
        }
        uasort($out, function ($a, $b) { return self::ts($b['createdAt'] ?? null) <=> self::ts($a['createdAt'] ?? null); });
        return $out;
    }

    /* ------------------------------------------------------------ editing (user, 16 Dec) */

    const EDITABLE = ['waiting', 'open', 'expired', 'refused'];
    const CONTENT = ['title', 'description', 'city', 'lookingFor', 'productId', 'productName', 'quantity', 'unit', 'quality', 'priceOnRequest', 'price', 'photos'];

    /** The customer's own post they may edit now (waiting, published, expired or refused), or a RuntimeException. */
    public static function editable($itemId, $uid)
    {
        $d = preg_match(self::DOC, (string)$itemId) ? self::get('com_items/' . $itemId) : null;
        if (!$d || (string)($d['ownerId'] ?? '') !== (string)$uid) {
            throw new \RuntimeException(trans('lang.cm_unknown'));
        }
        if (!in_array(self::state($d), self::EDITABLE, true)) {
            throw new \RuntimeException(trans('lang.cm_err_state'));
        }
        return $d + ['id' => (string)$itemId];
    }

    /**
     * Saves the poster's changes ($f from postForm(), with the post's own section, kind and region). A refused post goes back to
     * Spideli's check; a published or expired one too when its content changes; changing only the "Valid until" date keeps it
     * published (an expired one is published again: the Extend button). An empty date keeps a future one, else (published) the
     * region's days from today. Returns the new status.
     */
    public static function saveEdit($itemId, $uid, array $f, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return self::transact(function ($read) use ($itemId, $uid, $f, $now) {
            $item = $read(['com_items/' . $itemId])['com_items/' . $itemId];
            if (!$item || (string)($item['ownerId'] ?? '') !== (string)$uid) {
                throw new \RuntimeException(trans('lang.cm_unknown'));
            }
            $st = self::state($item);
            if (!in_array($st, self::EDITABLE, true)) {
                throw new \RuntimeException(trans('lang.cm_err_state'));
            }
            $fields = [];
            $changed = false;
            foreach (self::CONTENT as $k) {
                if (!array_key_exists($k, $f)) {
                    continue;
                }
                $new = $f[$k];
                $old = $item[$k] ?? null;
                $empty = function ($v) { return $v === null || $v === '' || $v === false || $v === []; };   // unset = empty
                $same = is_numeric($new) && is_numeric($old) ? (float)$new == (float)$old : ($new === $old || ($empty($new) && $empty($old)));
                if (!$same) {
                    $changed = true;
                }
                $fields[$k] = $new;
            }
            $status = $st === 'refused' || $st === 'waiting' || $changed ? 'waiting' : 'open';
            $until = $f['validUntil'] ?? null;
            if (!$until instanceof \DateTimeInterface) {
                $cur = $item['validUntil'] ?? null;
                $until = $cur instanceof \DateTimeInterface && $cur > $now ? $cur
                    : ($status === 'open' ? \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'))->modify('+' . self::validityDays((string)($item['regionId'] ?? '')) . ' days')->setTime(23, 59, 59) : null);
            }
            $fields += ['validUntil' => $until, 'status' => $status];
            if ($status === 'waiting') {
                $fields['refusedReason'] = '';
            }
            return ['writes' => [self::update('com_items/' . $itemId, $fields, ['updatedAt'])], 'result' => $status];
        });
    }

    /** The poster withdraws their post while waiting or open (C8). */
    public static function withdraw($itemId, $uid)
    {
        return self::ownChange($itemId, $uid, function (array $item) {
            if (!in_array(self::state($item), ['waiting', 'open'], true)) {
                throw new \RuntimeException(trans('lang.cm_err_state'));
            }
            return ['status' => 'cancelled', 'cancelledBy' => 'owner'];
        }, ['cancelledAt']);
    }

    /** The poster extends an open or expired post by the region's days (C8); it is published again until then. */
    public static function extend($itemId, $uid, \DateTimeInterface $now = null)
    {
        $now = $now ?: new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return self::ownChange($itemId, $uid, function (array $item) use ($now) {
            if (!in_array(self::state($item), ['open', 'expired'], true)) {
                throw new \RuntimeException(trans('lang.cm_err_state'));
            }
            $days = self::validityDays((string)($item['regionId'] ?? ''));
            return ['status' => 'open', 'validUntil' => \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'))->modify('+' . $days . ' days')->setTime(23, 59, 59)];
        });
    }

    private static function ownChange($itemId, $uid, callable $change, array $stamps = [])
    {
        if (!preg_match(self::DOC, (string)$itemId)) {
            throw new \RuntimeException(trans('lang.cm_unknown'));
        }
        return self::transact(function ($read) use ($itemId, $uid, $change, $stamps) {
            $item = $read(['com_items/' . $itemId])['com_items/' . $itemId];
            if (!$item || (string)($item['ownerId'] ?? '') !== (string)$uid) {
                throw new \RuntimeException(trans('lang.cm_unknown'));
            }
            $fields = $change($item);
            return ['writes' => [self::update('com_items/' . $itemId, $fields, array_merge($stamps, ['updatedAt']))], 'result' => $fields['status']];
        });
    }

    /* ------------------------------------------------------------ paying a deal (C10) */

    /** A deal the customer must pay now: [deal, item, amount, currency, currencyData, regionId], or a RuntimeException. */
    public static function payable($dealId, $uid)
    {
        $d = preg_match(self::DOC, (string)$dealId) ? self::get('com_deals/' . $dealId) : null;
        if (!$d || (string)($d['buyerId'] ?? '') !== (string)$uid) {
            throw new \RuntimeException(trans('lang.cm_deal_unknown'));
        }
        if (self::dealState($d) !== 'awaiting_payment' || ($d['payment'] ?? '') !== 'spideli') {
            throw new \RuntimeException(trans('lang.cm_deal_not_payable'));
        }
        $item = preg_match(self::DOC, (string)($d['itemId'] ?? '')) ? (self::get('com_items/' . $d['itemId']) ?: []) : [];
        $regionId = (string)($d['regionId'] ?? $item['regionId'] ?? '');
        [$code, $cur] = self::regionCurrency($regionId);
        if ($code === '' || $code !== strtoupper((string)($d['currency'] ?? '')) || !is_numeric($d['amount'] ?? null) || (float)$d['amount'] <= 0) {
            throw new \RuntimeException(trans('lang.cm_deal_not_payable'));
        }
        return ['deal' => $d + ['id' => (string)$dealId], 'item' => self::card($item), 'amount' => round((float)$d['amount'], self::decimals($code)),
            'currency' => $code, 'currencyData' => $cur, 'regionId' => $regionId];
    }

    /**
     * Opens a checkout. ['checkoutId', 'redirect' => url|null]; by wallet the caller completes it at once. $extra from the app
     * API (F103: source "app", requestId, appPayKeyHash): an app checkout never starts the gateway here (/app-pay/{id} does).
     */
    public static function dealCheckout($dealId, $uid, $method, array $extra = [])
    {
        $offer = self::payable($dealId, $uid);
        $methods = self::methods($offer);
        if (!isset($methods[$method])) {
            throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        $customer = self::get('users/' . $uid);
        if (!$customer) {
            throw new \RuntimeException(trans('lang.cm_deal_unknown'));
        }
        $id = 'cmk_' . (int)floor(microtime(true) * 1000) . '_' . self::random(10);
        $doc = $extra + ['id' => $id, 'dealId' => (string)$dealId, 'itemId' => (string)($offer['deal']['itemId'] ?? ''), 'itemCode' => (string)($offer['deal']['itemCode'] ?? ''),
            'customerId' => (string)$uid, 'method' => $method, 'amount' => self::money($offer['amount'], self::decimals($offer['currency'])), 'currency' => $offer['currency'],
            'regionId' => $offer['regionId'], 'status' => $method === 'wallet' ? 'created' : 'paying', 'source' => 'website'];
        $r = self::http()->post(self::base() . '/com_checkouts?documentId=' . $id, [
            'fields' => array_map([self::class, 'encode'], $doc + ['createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]),
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cm_failed'));
        }
        if ($method === 'wallet' || ($doc['source'] ?? '') === 'app') {
            return ['checkoutId' => $id, 'redirect' => null];
        }
        $who = ['name' => trim(($customer['firstName'] ?? '') . ' ' . ($customer['lastName'] ?? '')), 'email' => (string)($customer['email'] ?? ''), 'phone' => (string)($customer['phoneNumber'] ?? '')];
        $ok = route('com.deal.done', $id);
        $ko = route('com.deal.failed', $id);
        $reason = 'Spideli Commodities ' . (string)($offer['deal']['itemCode'] ?? '');
        $amount = $offer['amount'];
        $cur = $offer['currency'];
        switch ($method) {
            case 'mycoolpay': $url = MyCoolPay::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'mypvit': $url = MyPVit::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'sebpay_cm': $url = Sebpay::start('cm', self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'sebpay_gn': $url = Sebpay::start('gn', self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'wave': $url = Wave::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'kratos': $url = KratosPay::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            case 'pispi': $url = PiSpi::start(self::FLOW, $amount, $cur, $reason, $who, $ok, $ko); break;
            default: throw new \RuntimeException(trans('lang.provider_sub_method_unavailable'));
        }
        return ['checkoutId' => $id, 'redirect' => $url];
    }

    /** The checkout, for its own customer only, or a RuntimeException. */
    public static function loadDeal($id, $uid)
    {
        $c = preg_match(self::CHECKOUT_ID, (string)$id) ? self::get('com_checkouts/' . $id) : null;
        if (!$c || (string)($c['customerId'] ?? '') !== (string)$uid) {
            throw new \RuntimeException(trans('lang.cm_deal_unknown'));
        }
        return $c;
    }

    /** The gateway's proof for this checkout (its success-page token), or false. */
    public static function dealProof($gateway, array $query)
    {
        switch ($gateway) {
            case 'mycoolpay': $p = MyCoolPay::confirmed($query['mycoolpay_token'] ?? null, self::FLOW); break;
            case 'mypvit': $p = MyPVit::confirmed($query['mypvit_token'] ?? null, self::FLOW); break;
            case 'sebpay_cm': case 'sebpay_gn': $p = Sebpay::confirmed($query['sebpay_token'] ?? null, self::FLOW); break;
            case 'wave': $p = Wave::confirmed($query['wave_token'] ?? null, self::FLOW); break;
            case 'kratos': $p = KratosPay::confirmed($query['kratos_token'] ?? null, self::FLOW); break;
            case 'pispi': $p = PiSpi::confirmed($query['pispi_token'] ?? null, self::FLOW); break;
            default: $p = false;
        }
        if (!is_array($p)) {
            return false;
        }
        $p['reference'] = (string)($p['reference'] ?? $p['transactionRef'] ?? '');
        return $p;
    }

    /**
     * Completes a checkout once, in one transaction: by wallet the buyer's wallet is debited (wallet/com_{dealId}_b); the deal
     * becomes "paid" (Spideli holds the money until the operator settles or cancels it in the admin); the checkout "completed".
     */
    public static function dealComplete($id, $uid, array $paid = null)
    {
        $c = self::loadDeal($id, $uid);
        if (($c['status'] ?? '') === 'completed') {
            return $c;
        }
        $cur = (string)$c['currency'];
        $d = self::decimals($cur);
        $amount = round((float)$c['amount'], $d);
        $byWallet = ($c['method'] ?? '') === 'wallet';
        if (!$byWallet) {
            if (!$paid || strtoupper((string)($paid['currency'] ?? '')) !== $cur || abs((float)($paid['amount'] ?? -1) - $amount) > 0.001) {
                Log::warning('Commodities: the payment does not match the checkout', ['checkout' => $id]);
                throw new \RuntimeException(trans('lang.mycoolpay_mismatch'));
            }
        } elseif (time() - (($c['createdAt'] ?? null) instanceof \DateTimeInterface ? $c['createdAt']->getTimestamp() : 0) > self::CHECKOUT_MAX_AGE) {
            throw new \RuntimeException(trans('lang.cm_checkout_expired'));
        }
        $dealId = (string)$c['dealId'];
        $reference = (string)($paid['reference'] ?? '');
        return self::transact(function ($read) use ($id, $c, $uid, $dealId, $cur, $d, $amount, $byWallet, $reference) {
            $docs = $read(['com_checkouts/' . $id, 'com_deals/' . $dealId, 'users/' . $uid]);
            $now = $docs['com_checkouts/' . $id];
            if (!$now) {
                throw new \RuntimeException(trans('lang.cm_deal_unknown'));
            }
            if (($now['status'] ?? '') === 'completed') {
                return ['writes' => [], 'result' => $now];   // a second return: already done
            }
            $deal = $docs['com_deals/' . $dealId];
            $buyer = $docs['users/' . $uid];
            if (!$deal || !$buyer || (string)($deal['buyerId'] ?? '') !== (string)$uid || self::dealState($deal) !== 'awaiting_payment'
                || abs((float)($deal['amount'] ?? -1) - $amount) > 0.001 || strtoupper((string)($deal['currency'] ?? '')) !== $cur) {
                throw new \RuntimeException(trans('lang.cm_deal_not_payable'));   // paid, cancelled or changed meanwhile
            }
            $writes = [];
            if ($byWallet) {
                $balance = self::number($buyer['wallet_amount'] ?? 0);
                if ($balance + 0.0001 < $amount) {
                    throw new \RuntimeException(trans('lang.cm_insufficient'));
                }
                $writes[] = self::setField('users/' . $uid, 'wallet_amount', self::money($balance - $amount, $d));
                $writes[] = self::create('wallet/com_' . $dealId . '_b', ['id' => 'com_' . $dealId . '_b', 'user_id' => (string)$uid, 'amount' => self::money($amount, $d),
                    'isTopUp' => false, 'note' => self::PAID_NOTE . ' ' . (string)($deal['itemCode'] ?? ''), 'payment_method' => 'Wallet', 'payment_status' => 'success',
                    'transactionUser' => 'user', 'serviceType' => self::FLAG, 'order_id' => $dealId], ['date']);
            }
            $writes[] = self::update('com_deals/' . $dealId, ['status' => 'paid', 'paymentMethod' => (string)$c['method'], 'paymentReference' => $reference, 'checkoutId' => $id],
                ['paidAt', 'updatedAt']);
            $writes[] = self::update('com_checkouts/' . $id, ['status' => 'completed', 'paymentReference' => $reference], ['completedAt']);
            return ['writes' => $writes, 'result' => array_merge($now, ['status' => 'completed'])];
        });
    }

    /** Marks an unfinished checkout failed (or paid_not_credited: paid at the gateway, not recorded here). */
    public static function failDeal($id, $uid, $why, $status = 'failed', $paymentReference = '')
    {
        try {
            $c = self::loadDeal($id, $uid);
            if (!in_array($c['status'] ?? '', ['completed', 'paid_not_credited'], true)) {
                $fields = ['status' => $status, 'failureReason' => mb_substr((string)$why, 0, 200)];
                if ((string)$paymentReference !== '') {
                    $fields['paymentReference'] = mb_substr((string)$paymentReference, 0, 100);
                }
                self::patch('com_checkouts/' . $id, $fields);
            }
        } catch (\Throwable $e) {
            Log::warning('Commodities checkout not marked failed: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------ display */

    public static function amount($v, $code, array $currencyData = [])
    {
        return RealEstateShop::price($v, $currencyData, $code);
    }

    public static function qty($v)
    {
        return is_numeric($v) ? rtrim(rtrim(number_format((float)$v, 2, '.', ','), '0'), '.') : '';
    }

    public static function display($at, $format = 'd M Y')
    {
        return $at instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone(config('app.timezone')))->format($format) : '';
    }
}
