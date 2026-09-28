<?php

require_once __DIR__ . '/../config/database.php';
class User
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * Find a user by email.
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("
            SELECT *
            FROM users
            WHERE email = ?
            AND deleted_at IS NULL
            LIMIT 1
        ");

        $stmt->execute([
            $email
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    /**
     * Find a user by ID.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT *
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $id
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }


    public function createWithPasswordHash(
        string $name,
        string $email,
        string $phone,
        string $address,
        string $passwordHash,
        ?string $gender = null
    ): int {
        $stmt = $this->db->prepare("
            INSERT INTO users
            (
                name,
                email,
                phone,
                address,
                gender,
                password,
                role
            )
            VALUES (?, ?, ?, ?, ?, ?, 'guest')
        ");

        $stmt->execute([
            $name,
            $email,
            $phone,
            $address,
            $gender,
            $passwordHash
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updatePassword(
        int $userId,
        string $hashedPassword
    ): bool {
        $stmt = $this->db->prepare("
            UPDATE users
            SET password = ?
            WHERE id = ?
        ");

        return $stmt->execute([
            $hashedPassword,
            $userId
        ]);
    }

    /**
     * Get all administrators.
     *
     * Used by the notification system to notify
     * every administrator when a guest makes
     * a new reservation.
     */
    public function getAdmins(): array
    {
        $stmt = $this->db->query("
            SELECT
                id,
                name,
                email,
                role
            FROM users
            WHERE role IN ('admin', 'ceo')
            ORDER BY id ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAdministrators(): array
    {
        $stmt = $this->db->query("
            SELECT id, name, email, phone, gender, role, deleted_at, created_at
            FROM users
            WHERE role IN ('admin', 'ceo')
            ORDER BY role ASC, name ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createAdministrator(
        string $name,
        string $email,
        string $phone,
        ?string $gender,
        string $password,
        string $role = 'admin'
    ): int {
        // This method only permits the two privileged account roles.
        // The calling management page must enforce CEO-only access.
        if (!in_array($role, ['admin', 'ceo'], true)) {
            throw new InvalidArgumentException('Invalid administrator role.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO users
                (name, email, phone, gender, password, role)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $name,
            $email,
            $phone,
            $gender,
            password_hash($password, PASSWORD_DEFAULT),
            $role
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updateAdministrator(
        int $userId,
        string $name,
        string $email,
        string $phone,
        ?string $gender,
        ?string $password = null
    ): bool {
        $sql = "
            UPDATE users
            SET name = ?, email = ?, phone = ?, gender = ?
        ";
        $params = [$name, $email, $phone, $gender];

        if ($password !== null && $password !== '') {
            $sql .= ", password = ?";
            $params[] = password_hash($password, PASSWORD_DEFAULT);
        }

        $sql .= " WHERE id = ? AND role = 'admin'";
        $params[] = $userId;

        return $this->db->prepare($sql)->execute($params);
    }

    public function setAdministratorActive(int $userId, bool $active): bool
    {
        $stmt = $this->db->prepare("
            UPDATE users
            SET deleted_at = ?
            WHERE id = ? AND role = 'admin'
        ");
        return $stmt->execute([
            $active ? null : date('Y-m-d H:i:s'),
            $userId
        ]);
    }

    /**
     * Create a new guest account.
     */
    public function create(
        string $name,
        string $email,
        string $phone,
        string $address,
        string $password,
        ?string $gender = null
    ): int {

        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmt = $this->db->prepare("
            INSERT INTO users
            (
                name,
                email,
                phone,
                address,
                gender,
                password,
                role
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                'guest'
            )
        ");

        $stmt->execute([
            $name,
            $email,
            $phone,
            $address,
            $gender,
            $hashedPassword
        ]);

        return (int) $this->db->lastInsertId();
    }
}
?>