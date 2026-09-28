<?php

require_once __DIR__ . '/../config/database.php';

class Payment
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * Get one reservation belonging to a user.
     *
     * Only confirmed reservations are eligible for payment.
     */
    public function getReservationForPayment(
        int $reservationId,
        int $userId
    ): ?array {

        $stmt = $this->db->prepare("
            SELECT
                r.id AS reservation_id,
                r.user_id,
                r.room_id,
                r.check_in,
                r.check_out,
                r.guests,
                r.status AS reservation_status,
                r.created_at AS reservation_created_at,
                r.payment_deadline_at,

                u.name AS customer_name,
                u.email AS customer_email,

                rm.room_type AS room_name,
                rm.price

            FROM reservations r

            INNER JOIN users u
                ON r.user_id = u.id

            INNER JOIN rooms rm
                ON r.room_id = rm.id

            WHERE r.id = ?
              AND r.user_id = ?
              AND r.status = 'confirmed'
              AND r.payment_deadline_at IS NOT NULL
              AND r.payment_deadline_at > NOW()

            LIMIT 1
        ");

        $stmt->execute([
            $reservationId,
            $userId
        ]);

        $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

        return $reservation ?: null;
    }

    /**
     * Check whether a successful payment already exists
     * for a reservation.
     */
    public function getPaymentByReservation(
        int $reservationId
    ): ?array {

        $stmt = $this->db->prepare("
            SELECT
                id,
                reservation_id,
                amount,
                payment_method,
                transaction_reference,
                status,
                paid_at,
                created_at
            FROM payments
            WHERE reservation_id = ?
            ORDER BY id DESC
            LIMIT 1
        ");

        $stmt->execute([
            $reservationId
        ]);

        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $payment ?: null;
    }

    public function getWebhookReservation(int $reservationId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                r.id AS reservation_id,
                r.user_id,
                r.status,
                r.check_in,
                r.check_out,
                rm.price
            FROM reservations r
            INNER JOIN rooms rm ON rm.id = r.room_id
            WHERE r.id = ?
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reservation) {
            return null;
        }

        $checkIn = new DateTime($reservation['check_in']);
        $checkOut = new DateTime($reservation['check_out']);
        $nights = max(1, $checkIn->diff($checkOut)->days);
        $reservation['expected_amount'] = $nights * (float) $reservation['price'];

        return $reservation;
    }

    public function getSuccessfulPaidPayment(int $reservationId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                id,
                reservation_id,
                amount,
                payment_method,
                transaction_reference,
                status,
                paid_at,
                service_charge,
                refund_amount,
                refund_reference,
                refunded_at,
                created_at
            FROM payments
            WHERE reservation_id = ?
              AND LOWER(TRIM(status)) IN ('paid', 'refunded')
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $payment ?: null;
    }

    public function markRefunded(
        int $paymentId,
        float $serviceCharge,
        float $refundAmount,
        string $refundReference,
        string $refundedAt
    ): bool {
        $stmt = $this->db->prepare("
            UPDATE payments
            SET status = 'refunded',
                service_charge = ?,
                refund_amount = ?,
                refund_reference = ?,
                refunded_at = ?
            WHERE id = ?
              AND LOWER(TRIM(status)) = 'paid'
        ");

        $stmt->execute([
            $serviceCharge,
            $refundAmount,
            $refundReference,
            $refundedAt,
            $paymentId
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Create a payment record.
     */
    public function createPayment(
        int $reservationId,
        float $amount,
        string $paymentMethod,
        string $transactionReference
    ): int {

        $eligibility = $this->db->prepare("
            SELECT id
            FROM reservations
            WHERE id = ?
              AND status = 'confirmed'
              AND payment_deadline_at IS NOT NULL
              AND payment_deadline_at > NOW()
            LIMIT 1
        ");
        $eligibility->execute([$reservationId]);
        if (!$eligibility->fetchColumn()) {
            throw new RuntimeException('Reservation payment deadline has expired.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO payments
            (
                reservation_id,
                amount,
                payment_method,
                transaction_reference,
                status,
                paid_at,
                created_at
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                'paid',
                NOW(),
                NOW()
            )
        ");

        try {
            $stmt->execute([
                $reservationId,
                $amount,
                $paymentMethod,
                $transactionReference
            ]);
        } catch (PDOException $e) {
            // A unique reservation/payment constraint protects against
            // two Stripe callbacks creating two paid records.
            if ((int) $e->errorInfo[1] === 1062) {
                $existing = $this->getPaymentByReservation($reservationId);
                if ($existing) {
                    return (int) $existing['id'];
                }
            }
            throw $e;
        }

        return (int) $this->db->lastInsertId();
    }

    /**
     * Get all payments belonging to one user.
     */
    public function getUserPayments(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                p.id,
                p.reservation_id,
                p.amount,
                p.payment_method,
                p.transaction_reference,
                p.status,
                p.paid_at,
                p.created_at,

                r.check_in,
                r.check_out,

                rm.room_type AS room_name

            FROM payments p

            INNER JOIN reservations r
                ON p.reservation_id = r.id

            INNER JOIN rooms rm
                ON r.room_id = rm.id

            WHERE r.user_id = ?

            ORDER BY p.created_at DESC
        ");

        $stmt->execute([
            $userId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
