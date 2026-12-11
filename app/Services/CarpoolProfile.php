<?php

namespace App\Services;

/**
 * Carpool profile on the WEBSITE (user, 11 Dec: "as the Poolmate web", only the fields Spideli needs, shown only in the Carpool
 * section). Poolmate's profile tabs, Spideli's part of them:
 *   - Verification: the carpool documents the admin defined (Document Management, type "carpool", enabled), uploaded front /
 *     back to Firebase Storage and recorded in documents_verify/{uid}.documents [{documentId, frontImage, backImage, status
 *     "uploaded"}], exactly as the app and the driver / provider documents do; users/{uid}.carpoolDocumentVerify becomes false
 *     (pending). The admin approves each document (Customers > the customer > Carpool card > Documents), which sets true once
 *     every enabled document is approved;
 *   - Vehicles: the customer's cars (carpool_vehicles): add, edit, delete (CarpoolPublish::addVehicle);
 *   - Preferences: carpoolBio, gender (used for "women only"), carpoolPreferences.
 * Spideli's own account page keeps the name, e-mail, phone and password; payouts are Spideli's wallet (no Poolmate payment tab).
 */
class CarpoolProfile extends CarpoolPublish
{
    const GENDERS = ['Female', 'Male'];

    /** The carpool documents the admin asks for (enabled, type "carpool"), by title. [id => {title, frontSide, backSide}] */
    public static function documentTypes()
    {
        $out = [];
        foreach (EventShop::query('documents', ['type' => 'carpool'], 100) as $id => $d) {
            if (($d['enable'] ?? false) === true) {
                $out[$id] = ['title' => trim((string)($d['title'] ?? '')) ?: $id, 'frontSide' => ($d['frontSide'] ?? true) !== false, 'backSide' => ($d['backSide'] ?? false) === true];
            }
        }
        uasort($out, function ($a, $b) { return strcasecmp($a['title'], $b['title']); });
        return $out;
    }

    /** What the customer sent: [documentId => {frontImage, backImage, status}] from documents_verify/{uid}. */
    public static function myDocuments($uid)
    {
        $v = preg_match(self::DOC, (string)$uid) ? (self::get('documents_verify/' . $uid) ?: []) : [];
        $out = [];
        foreach ((array)($v['documents'] ?? []) as $d) {
            if (is_array($d) && is_string($d['documentId'] ?? null)) {
                $out[$d['documentId']] = ['frontImage' => (string)($d['frontImage'] ?? ''), 'backImage' => (string)($d['backImage'] ?? ''),
                    'status' => in_array($d['status'] ?? '', ['uploaded', 'approved', 'rejected'], true) ? $d['status'] : 'uploaded'];
            }
        }
        return $out;
    }

    /** approved | pending | none (Poolmate's verified / waiting / never sent). */
    public static function state(array $user = null)
    {
        $v = $user['carpoolDocumentVerify'] ?? null;
        return $v === true ? 'approved' : ($v === false ? 'pending' : 'none');
    }

    /** A file the customer uploaded to their own carpool documents folder in Storage. */
    public static function ownFile($url, $uid)
    {
        return is_string($url) && preg_match('#^https://firebasestorage\.googleapis\.com/v0/b/[^/?\#]+/o/carpool_documents%2F' . preg_quote(rawurlencode((string)$uid), '#') . '%2F[^\s"<>]+$#', $url);
    }

    /**
     * "Submit for verification": $in = front[docId], back[docId] (new uploads; empty = keep what was sent). Every document the
     * admin asks for must have its sides; an approved one is kept as it is. Returns the number of documents sent, or [errors].
     */
    public static function submitDocuments($uid, array $in)
    {
        $types = self::documentTypes();
        if (!$types) {
            return [trans('lang.cp_docs_none_defined')];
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
                if ($url === '' || !self::ownFile($url, $uid)) {
                    $e[] = trans('lang.cp_docs_err_side', ['doc' => $t['title'], 'side' => trans('lang.cp_docs_' . $side)]);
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
            return [trans('lang.cp_docs_nothing_new')];
        }
        $http = self::http();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $tx = $http->post(self::base() . ':beginTransaction', ['options' => ['readWrite' => new \stdClass()]])->json('transaction');
            if (!$tx) {
                break;
            }
            $cur = null;
            foreach ((array)$http->post(self::base() . ':batchGet', ['transaction' => $tx, 'documents' => [self::name('documents_verify/' . $uid)]])->json() as $row) {
                if (isset($row['found'])) {
                    $cur = self::fields($row['found']);
                }
            }
            $docs = [];
            foreach ((array)($cur['documents'] ?? []) as $d) {   // the other documents of this holder stay as they are
                if (is_array($d) && !isset($send[(string)($d['documentId'] ?? '')])) {
                    $docs[] = $d;
                }
            }
            foreach ($send as $entry) {
                $docs[] = $entry;
            }
            $fields = ['documents' => self::encode($docs), 'id' => self::encode((string)$uid), 'type' => self::encode((string)($cur['type'] ?? 'carpool'))];
            $r = $http->post(self::base() . ':commit', ['transaction' => $tx, 'writes' => [
                ['update' => ['name' => self::name('documents_verify/' . $uid), 'fields' => $fields]],
                // pending until the admin approves every document (Poolmate's "waiting" user)
                ['update' => ['name' => self::name('users/' . $uid), 'fields' => ['carpoolDocumentVerify' => self::encode(false)]], 'updateMask' => ['fieldPaths' => ['carpoolDocumentVerify']],
                    'currentDocument' => ['exists' => true]],
            ]]);
            if ($r->successful()) {
                return count($send);
            }
            if (!in_array($r->status(), [400, 409], true)) {
                break;
            }
        }
        throw new \RuntimeException(trans('lang.cp_pub_failed'));
    }

    /** Preferences tab: bio, gender, travel preferences (users/{uid}). Returns true or [errors]. */
    public static function saveProfile($uid, array $in)
    {
        $bio = mb_substr(trim((string)($in['bio'] ?? '')), 0, 500);
        $gender = (string)($in['gender'] ?? '');
        if ($gender !== '' && !in_array($gender, self::GENDERS, true)) {
            return [trans('lang.cp_prof_err_gender')];
        }
        $prefs = [];
        foreach (self::PREFERENCES as $topic => $codes) {
            if (in_array($in['preferences'][$topic] ?? null, $codes, true)) {
                $prefs[$topic] = $in['preferences'][$topic];
            }
        }
        $fields = ['carpoolBio' => $bio, 'carpoolPreferences' => $prefs];
        if ($gender !== '') {
            $fields['gender'] = $gender;
        }
        $r = self::http()->post(self::base() . ':commit', ['writes' => [['update' => ['name' => self::name('users/' . $uid), 'fields' => array_map([self::class, 'encode'], $fields)],
            'updateMask' => ['fieldPaths' => array_keys($fields)], 'currentDocument' => ['exists' => true]]]]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_pub_failed'));
        }
        return true;
    }

    /** Delete one of the customer's cars, unless a ride to come or under way uses it. Returns true or [errors]. */
    public static function deleteVehicle($uid, $id)
    {
        $car = preg_match(self::DOC, (string)$id) ? self::get('carpool_vehicles/' . $id) : null;
        if (!$car || (string)($car['userId'] ?? '') !== (string)$uid) {
            return [trans('lang.cp_pub_err_vehicle')];
        }
        foreach (EventShop::query('carpool_rides', ['driverId' => (string)$uid], 500) as $r) {
            if ((string)($r['vehicleId'] ?? '') === (string)$id && in_array($r['status'] ?? '', ['published', 'ongoing'], true)) {
                return [trans('lang.cp_veh_err_in_use')];
            }
        }
        $r = self::http()->post(self::base() . ':commit', ['writes' => [['delete' => self::name('carpool_vehicles/' . $id)]]]);
        if (!$r->successful()) {
            throw new \RuntimeException(trans('lang.cp_pub_failed'));
        }
        return true;
    }
}
