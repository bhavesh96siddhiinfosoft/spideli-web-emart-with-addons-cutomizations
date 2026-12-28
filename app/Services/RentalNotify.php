<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Car Rental (point 79, R8): the vehicle's owner (the driver, or the rental company's login) is told of each new paid booking at
 * once, since it must answer within the region's time: an in-app notice (users/{uid}/notifications), a push (its fcmToken) and an
 * e-mail, through the Travel helpers. Each channel is tried on its own and never stops the booking.
 */
class RentalNotify extends FinanceTopup
{
    public static function newBooking($code, $ownerUid)
    {
        $out = [];
        try {
            $b = self::get('rental_bookings/' . $code);
            $u = preg_match('/^[A-Za-z0-9_-]{1,128}$/', (string)$ownerUid) ? (self::get('users/' . $ownerUid) ?: null) : null;
            if (!$b || !$u) {
                return $out;
            }
            $zone = RentalShop::zone((string)($b['regionId'] ?? ''));
            $instant = ($b['status'] ?? '') === 'accepted';
            $title = $instant ? 'New car rental booking' : 'New car rental request';
            $text = 'Spideli ' . $code . ': ' . (string)($b['vehicleName'] ?? '') . ', ' . RentalShop::when($b['startAt'] ?? null, $zone) . ' - '
                . RentalShop::when($b['endAt'] ?? null, $zone) . '. ' . ($instant ? 'Instant booking: it is accepted.'
                : 'Please accept or refuse it before ' . RentalShop::when($b['acceptBy'] ?? null, $zone) . '.');
            $data = ['type' => $instant ? 'rm_booking_new' : 'rm_booking_request', 'bookingId' => (string)$code];
            try {
                self::http()->post(self::base() . '/users/' . $ownerUid . '/notifications?documentId=' . self::random(20), ['fields' => array_map([self::class, 'encode'], [
                    'type' => $data['type'], 'title' => $title, 'body' => $text, 'category' => 'account', 'source' => 'rental', 'read' => false,
                    'createdAt' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')), 'data' => $data,
                ])]);
                $out['inapp'] = 'sent';
            } catch (\Throwable $e) {
                $out['inapp'] = 'failed';
            }
            $out['push'] = TravelNotify::push((string)($u['fcmToken'] ?? ''), $title, $text, $data);
            $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
            $out['email'] = TravelNotify::email((string)($u['email'] ?? ''), $title . ' ' . $code, '<p>' . $e($text) . '</p>');
        } catch (\Throwable $e) {
            Log::warning('Car rental owner not told: ' . $e->getMessage());
        }
        return $out;
    }
}
