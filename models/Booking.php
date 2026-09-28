<?php

require_once __DIR__ . '/../config/database.php';

class Booking
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function findByReservationId(int $reservationId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT *
            FROM bookings
            WHERE reservation_id = ?
            LIMIT 1
        ");

        $stmt->execute([$reservationId]);

        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        return $booking ?: null;
    }

    public function createFromReservation(
        array $reservation,
        int $paymentId
    ): int {

        /*
         * Do not create a second booking
         * for the same reservation.
         */
        $existing = $this->findByReservationId(
            (int)$reservation['id']
        );

        if ($existing) {
            return (int)$existing['id'];
        }

        $bookingReference =
            'BK-' .
            date('Ymd') .
            '-' .
            strtoupper(
                bin2hex(random_bytes(3))
            );

        $checkIn = new DateTime(
            $reservation['check_in']
        );

        $checkOut = new DateTime(
            $reservation['check_out']
        );

        $nights = max(
            1,
            $checkIn->diff($checkOut)->days
        );

        $roomPrice = (float) ($reservation['price'] ?? $reservation['room_price'] ?? 0);

        if ($roomPrice <= 0) {
            throw new RuntimeException('Booking could not be created because the room price is invalid.');
        }

        $totalAmount = $nights * $roomPrice;

        $stmt = $this->db->prepare("
            INSERT INTO bookings
            (
                reservation_id,
                booking_reference,
                user_id,
                room_id,
                check_in,
                check_out,
                guests,
                special_requests,
                total_amount,
                status,
                created_at
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                'confirmed',
                NOW()
            )
        ");

        $stmt->execute([
            (int)$reservation['id'],
            $bookingReference,
            (int)$reservation['user_id'],
            (int)$reservation['room_id'],
            $reservation['check_in'],
            $reservation['check_out'],
            (int)$reservation['guests'],
            $reservation['special_requests'] ?? '',
            $totalAmount
        ]);

        return (int)$this->db->lastInsertId();
    }
}