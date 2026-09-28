<?php

require_once __DIR__ . '/../config/database.php';

class Reservation
{
    private PDO $db;
    private const HOLD_MINUTES = 10;
    private const PAYMENT_MINUTES = 10;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function getDatabase(): PDO
    {
        return $this->db;
    }

    /**
     * Find an available physical room of the requested room type
     * for the selected dates.
     */
    public function findAvailableRoom(
        string $roomType,
        string $checkIn,
        string $checkOut,
        int $guests = 1
    ): ?array {

        $this->expireStaleReservations();

        $stmt = $this->db->prepare("
            SELECT
                rm.id,
                rm.room_number,
                rm.room_type,
                rm.price,
                rm.capacity,
                rm.floor,
                rm.status
            FROM rooms rm
            WHERE rm.room_type = ?
              AND rm.status = 'available'
              AND rm.capacity >= ?
              AND NOT EXISTS (
                  SELECT 1
                  FROM reservations r
                  WHERE r.room_id = rm.id
                    AND r.status IN ('pending', 'confirmed', 'approved', 'cancel_requested')
                    AND (
                        (
                            r.status = 'pending'
                            AND r.hold_expires_at IS NOT NULL
                            AND r.hold_expires_at > NOW()
                        )
                        OR
                        (
                            r.status IN ('confirmed', 'approved', 'cancel_requested')
                            AND EXISTS (
                                SELECT 1
                                FROM payments p
                                WHERE p.reservation_id = r.id
                                  AND LOWER(TRIM(p.status)) = 'paid'
                            )
                        )
                        OR
                        (
                            r.status IN ('confirmed', 'approved', 'cancel_requested')
                            AND NOT EXISTS (
                                SELECT 1
                                FROM payments p
                                WHERE p.reservation_id = r.id
                                  AND LOWER(TRIM(p.status)) IN ('paid', 'refunded')
                            )
                            AND r.payment_deadline_at IS NOT NULL
                            AND r.payment_deadline_at > NOW()
                        )
                    )
                    AND r.check_in < ?
                    AND r.check_out > ?
              )
            ORDER BY rm.room_number ASC
            LIMIT 1
        ");

        $stmt->execute([
            $roomType,
            $guests,
            $checkOut,
            $checkIn
        ]);

        $room = $stmt->fetch(PDO::FETCH_ASSOC);

        return $room ?: null;
    }


    /**
     * Check whether a specific physical room is available.
     */
    public function isAvailable(
        int $roomId,
        string $checkIn,
        string $checkOut
    ): bool {

        $this->expireStaleReservations();

        $stmt = $this->db->prepare("
            SELECT COUNT(*)
            FROM reservations r
            WHERE r.room_id = ?
              AND r.status IN ('pending', 'confirmed', 'approved', 'cancel_requested')
              AND (
                  (
                      r.status = 'pending'
                      AND r.hold_expires_at IS NOT NULL
                      AND r.hold_expires_at > NOW()
                  )
                  OR
                  (
                      r.status IN ('confirmed', 'approved', 'cancel_requested')
                      AND EXISTS (
                          SELECT 1
                          FROM payments p
                          WHERE p.reservation_id = r.id
                            AND LOWER(TRIM(p.status)) = 'paid'
                      )
                  )
                  OR
                  (
                      r.status IN ('confirmed', 'approved', 'cancel_requested')
                      AND NOT EXISTS (
                          SELECT 1
                          FROM payments p
                          WHERE p.reservation_id = r.id
                            AND LOWER(TRIM(p.status)) IN ('paid', 'refunded')
                      )
                      AND r.payment_deadline_at IS NOT NULL
                      AND r.payment_deadline_at > NOW()
                  )
              )
              AND r.check_in < ?
              AND r.check_out > ?
        ");

        $stmt->execute([
            $roomId,
            $checkOut,
            $checkIn
        ]);

        return (int)$stmt->fetchColumn() === 0;
    }


    /**
     * Get a room by its ID.
     */
    public function getRoomById(int $roomId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                id,
                room_number,
                room_type,
                price,
                capacity,
                floor,
                status
            FROM rooms
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$roomId]);

        $room = $stmt->fetch(PDO::FETCH_ASSOC);

        return $room ?: null;
    }


    /**
     * Create a reservation.
     */
    public function create(
        int $userId,
        int $roomId,
        string $checkIn,
        string $checkOut,
        int $guests,
        string $specialRequests = ''
    ): int {

        $stmt = $this->db->prepare("
            INSERT INTO reservations
            (
                user_id,
                room_id,
                check_in,
                check_out,
                guests,
                special_requests,
                status,
                created_at,
                hold_expires_at,
                payment_deadline_at
            )
            VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW(), DATE_ADD(NOW(), INTERVAL 10 MINUTE), DATE_ADD(NOW(), INTERVAL 10 MINUTE))
        ");

        $stmt->execute([
            $userId,
            $roomId,
            $checkIn,
            $checkOut,
            $guests,
            $specialRequests
        ]);

        return (int)$this->db->lastInsertId();
    }


    /**
     * Get reservations belonging to one customer.
     */
    public function getUserReservations(int $userId): array
    {
        $this->expireStaleReservations();
        $stmt = $this->db->prepare("
            SELECT
                r.*,
                rm.room_type AS room_name,
                rm.room_number,
                rm.price
            FROM reservations r
            INNER JOIN rooms rm
                ON r.room_id = rm.id
            WHERE r.user_id = ?
            ORDER BY r.created_at DESC
        ");

        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Request cancellation for a customer's pending or confirmed reservation.
     */
    public function requestCancellation(
        int $reservationId,
        int $userId,
        string $reason = '',
        string $remark = ''
    ): bool {

        $stmt = $this->db->prepare("
            UPDATE reservations
            SET status = 'cancel_requested',
                cancellation_reason = ?,
                cancellation_remark = ?,
                cancellation_requested_at = NOW()
            WHERE id = ?
              AND user_id = ?
              AND status IN ('pending', 'confirmed', 'approved')
              AND check_in > CURDATE()
        ");

        $stmt->execute([
            $reason,
            $remark,
            $reservationId,
            $userId
        ]);

        return $stmt->rowCount() > 0;
    }

    public function getById(int $reservationId): ?array
    {
        $this->expireStaleReservations();
        $stmt = $this->db->prepare("
            SELECT
                r.*,
                u.name AS customer_name,
                u.email AS customer_email,
                u.phone AS customer_phone,
                rm.room_number,
                rm.room_type AS room_name,
                rm.price AS room_price,
                rm.price AS price
            FROM reservations r
            INNER JOIN users u ON u.id = r.user_id
            INNER JOIN rooms rm ON rm.id = r.room_id
            WHERE r.id = ?
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

        return $reservation ?: null;
    }


    /**
     * Get all reservations for admin.
     */
    public function getAllReservations(): array
    {
        $this->expireStaleReservations();
        $stmt = $this->db->query("
            SELECT
                r.id,
                r.user_id,
                r.room_id,

                u.name AS customer_name,
                u.email AS customer_email,

                rm.room_number,
                rm.room_type AS room_name,
                rm.price AS room_price,

                r.check_in,
                r.check_out,
                r.guests,
                r.special_requests,
                r.status,
                r.created_at,
                r.hold_expires_at,
                r.payment_deadline_at,
                r.cancellation_reason,
                r.cancellation_remark,
                r.cancellation_requested_at,
                r.cancellation_approved_at

            FROM reservations r

            INNER JOIN users u
                ON r.user_id = u.id

            INNER JOIN rooms rm
                ON r.room_id = rm.id

            ORDER BY
                r.check_in ASC,
                rm.room_number ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Get all reservations for one physical room.
     */
    public function getRoomReservations(int $roomId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                r.id,
                r.user_id,
                r.room_id,

                u.name AS customer_name,
                u.email AS customer_email,

                rm.room_number,
                rm.room_type,

                r.check_in,
                r.check_out,
                r.guests,
                r.status,
                r.created_at,
                r.hold_expires_at,
                r.payment_deadline_at,
                r.cancellation_reason,
                r.cancellation_remark,
                r.cancellation_requested_at,
                r.cancellation_approved_at

            FROM reservations r

            INNER JOIN users u
                ON r.user_id = u.id

            INNER JOIN rooms rm
                ON r.room_id = rm.id

            WHERE r.room_id = ?

            ORDER BY r.check_in ASC
        ");

        $stmt->execute([$roomId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Update reservation status.
     */
    public function updateStatus(
        int $reservationId,
        string $status
    ): bool {

        $allowedStatuses = [
            'pending',
            'confirmed',
            'cancel_requested',
            'cancelled',
            'expired'
        ];

        if (!in_array($status, $allowedStatuses, true)) {
            return false;
        }

        $stmt = $this->db->prepare("
            UPDATE reservations
            SET status = ?,
                confirmed_at = CASE
                    WHEN ? = 'confirmed' THEN NOW()
                    ELSE confirmed_at
                END,
                payment_deadline_at = CASE
                    WHEN ? = 'confirmed' THEN DATE_ADD(NOW(), INTERVAL 10 MINUTE)
                    WHEN ? IN ('cancelled', 'expired') THEN NULL
                    ELSE payment_deadline_at
                END,
                cancellation_approved_at = CASE
                    WHEN ? IN ('cancelled', 'expired') THEN NOW()
                    ELSE cancellation_approved_at
                END
            WHERE id = ?
        ");

        $stmt->execute([
            $status,
            $status,
            $status,
            $status,
            $status,
            $reservationId
        ]);

        return $stmt->rowCount() > 0;
    }

    public function expireStaleReservations(): int
    {
        $selectStmt = $this->db->query("
            SELECT id, user_id
            FROM reservations
            WHERE (
                status = 'pending'
                AND hold_expires_at IS NOT NULL
                AND hold_expires_at <= NOW()
            )
            OR (
                status = 'confirmed'
                AND payment_deadline_at IS NOT NULL
                AND payment_deadline_at <= NOW()
                AND NOT EXISTS (
                    SELECT 1
                    FROM payments p
                    WHERE p.reservation_id = reservations.id
                      AND LOWER(TRIM(p.status)) IN ('paid', 'refunded')
                )
            )
        ");
        $expiring = $selectStmt ? $selectStmt->fetchAll(PDO::FETCH_ASSOC) : [];

        if (empty($expiring)) {
            return 0;
        }

        $ids = array_map(static fn(array $r): int => (int) $r['id'], $expiring);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            UPDATE reservations
            SET status = 'expired'
            WHERE id IN ($placeholders)
        ");
        $stmt->execute($ids);

        try {
            require_once __DIR__ . '/Notification.php';
            $notificationModel = new Notification();
            foreach ($expiring as $row) {
                $notificationModel->create(
                    (int) $row['user_id'],
                    'Reservation Expired',
                    'Your reservation #' . (int) $row['id'] . ' has expired because payment was not completed within the 10-minute deadline. The room hold has been released.'
                );
            }
        } catch (Exception $e) {
            // Non-blocking notification failure
        }

        return count($ids);
    }

    /**
     * Check whether all rooms of a type are held temporarily awaiting payment
     * vs genuinely unavailable/fully booked.
     */
    public function checkRoomTypeHoldStatus(
        string $roomType,
        string $checkIn,
        string $checkOut,
        int $guests = 1
    ): string {
        $this->expireStaleReservations();

        $roomsStmt = $this->db->prepare("
            SELECT id
            FROM rooms
            WHERE room_type = ?
              AND status = 'available'
              AND capacity >= ?
        ");
        $roomsStmt->execute([$roomType, $guests]);
        $matchingRoomIds = $roomsStmt->fetchAll(PDO::FETCH_COLUMN);

        if (empty($matchingRoomIds)) {
            return 'no_rooms';
        }

        $totalMatching = count($matchingRoomIds);
        $inClause = implode(',', array_fill(0, $totalMatching, '?'));

        // Paid/confirmed completed reservations
        $paidParams = array_merge($matchingRoomIds, [$checkOut, $checkIn]);
        $paidStmt = $this->db->prepare("
            SELECT COUNT(DISTINCT r.room_id)
            FROM reservations r
            WHERE r.room_id IN ($inClause)
              AND r.status IN ('pending', 'confirmed', 'approved', 'cancel_requested')
              AND EXISTS (
                  SELECT 1 FROM payments p
                  WHERE p.reservation_id = r.id
                    AND LOWER(TRIM(p.status)) = 'paid'
              )
              AND r.check_in < ?
              AND r.check_out > ?
        ");
        $paidStmt->execute($paidParams);
        $paidCount = (int) $paidStmt->fetchColumn();

        // Active temporary holds awaiting payment
        $holdParams = array_merge($matchingRoomIds, [$checkOut, $checkIn]);
        $holdStmt = $this->db->prepare("
            SELECT COUNT(DISTINCT r.room_id)
            FROM reservations r
            WHERE r.room_id IN ($inClause)
              AND r.status IN ('pending', 'confirmed', 'approved', 'cancel_requested')
              AND NOT EXISTS (
                  SELECT 1 FROM payments p
                  WHERE p.reservation_id = r.id
                    AND LOWER(TRIM(p.status)) = 'paid'
              )
              AND (
                  (
                      r.status = 'pending'
                      AND r.hold_expires_at IS NOT NULL
                      AND r.hold_expires_at > NOW()
                  )
                  OR
                  (
                      r.status IN ('confirmed', 'approved', 'cancel_requested')
                      AND r.payment_deadline_at IS NOT NULL
                      AND r.payment_deadline_at > NOW()
                  )
              )
              AND r.check_in < ?
              AND r.check_out > ?
        ");
        $holdStmt->execute($holdParams);
        $holdCount = (int) $holdStmt->fetchColumn();

        if (($paidCount + $holdCount) >= $totalMatching && $holdCount > 0) {
            return 'temporarily_held';
        }

        if ($paidCount >= $totalMatching) {
            return 'fully_booked';
        }

        return 'available';
    }
}
?>