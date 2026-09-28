<?php

require_once __DIR__ . '/../config/database.php';

class Feedback
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function getEligibleReservations(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT r.id, r.room_id, r.check_in, r.check_out,
                   rm.room_type, rm.room_number, rm.image, rm.price
            FROM reservations r
            INNER JOIN rooms rm ON rm.id = r.room_id
            INNER JOIN payments p ON p.reservation_id = r.id
            WHERE r.user_id = ?
              AND LOWER(TRIM(p.status)) = 'paid'
              AND NOT EXISTS (
                  SELECT 1
                  FROM payments refunded_payment
                  WHERE refunded_payment.reservation_id = r.id
                    AND LOWER(TRIM(refunded_payment.status)) = 'refunded'
              )
              AND r.status = 'confirmed'
              AND r.check_out <= CURDATE()
              AND NOT EXISTS (
                  SELECT 1 FROM feedback f WHERE f.reservation_id = r.id
              )
            ORDER BY r.check_out DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(
        int $userId,
        int $reservationId,
        int $rating,
        string $title,
        string $comment
    ): bool {
        $stmt = $this->db->prepare("
            INSERT INTO feedback (user_id, reservation_id, room_id, rating, title, comment)
            SELECT r.user_id, r.id, r.room_id, ?, ?, ?
            FROM reservations r
            INNER JOIN payments p ON p.reservation_id = r.id
            WHERE r.id = ? AND r.user_id = ?
              AND LOWER(TRIM(p.status)) = 'paid'
              AND NOT EXISTS (
                  SELECT 1
                  FROM payments refunded_payment
                  WHERE refunded_payment.reservation_id = r.id
                    AND LOWER(TRIM(refunded_payment.status)) = 'refunded'
              )
              AND r.status = 'confirmed'
              AND r.check_out <= CURDATE()
              AND NOT EXISTS (
                  SELECT 1 FROM feedback f WHERE f.reservation_id = r.id
              )
            LIMIT 1
        ");
        try {
            $stmt->execute([$rating, $title, $comment, $reservationId, $userId]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('Feedback insertion failed: ' . $e->getMessage());
            return false;
        }
    }

    public function getApproved(?int $roomId = null): array
    {
        $sql = "
            SELECT f.*, u.name, rm.room_type, rm.room_number
            FROM feedback f
            INNER JOIN users u ON u.id = f.user_id
            INNER JOIN rooms rm ON rm.id = f.room_id
            WHERE f.status = 'approved'
        ";
        $params = [];
        if ($roomId !== null) {
            $sql .= ' AND f.room_id = ?';
            $params[] = $roomId;
        }
        $sql .= ' ORDER BY f.created_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserReviews(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT f.*, r.check_in, r.check_out, rm.room_type, rm.room_number
            FROM feedback f
            INNER JOIN reservations r ON r.id = f.reservation_id
            INNER JOIN rooms rm ON rm.id = f.room_id
            WHERE f.user_id = ?
            ORDER BY f.created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAll(?string $status = null, string $search = ''): array
    {
        $sql = "
            SELECT f.id, f.user_id, f.reservation_id, f.room_id, f.rating,
                   f.title, f.comment, f.status, f.created_at, f.updated_at,
                   u.name, u.email,
                   rm.room_type, rm.room_number,
                   r.check_in, r.check_out
            FROM feedback f
            LEFT JOIN users u ON u.id = f.user_id
            LEFT JOIN rooms rm ON rm.id = f.room_id
            LEFT JOIN reservations r ON r.id = f.reservation_id
        ";
        $params = [];
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $sql .= ' WHERE f.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $sql .= $params ? ' AND' : ' WHERE';
            $sql .= ' (u.name LIKE ? OR u.email LIKE ? OR rm.room_number LIKE ? OR rm.room_type LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY f.created_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSummary(): array
    {
        $stmt = $this->db->query("
            SELECT
                COUNT(*) AS total_reviews,
                COALESCE(SUM(status = 'pending'), 0) AS pending_reviews,
                COALESCE(SUM(status = 'approved'), 0) AS approved_reviews,
                COALESCE(SUM(status = 'rejected'), 0) AS rejected_reviews,
                COALESCE(AVG(rating), 0) AS average_rating
            FROM feedback
        ");
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return false;
        }
        return $this->db->prepare('UPDATE feedback SET status = ? WHERE id = ?')
            ->execute([$status, $id]);
    }
}
