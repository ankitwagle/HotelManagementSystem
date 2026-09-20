-- LuxeStay missing-schema migration for hotel_management_new.
-- MySQL 9.1-compatible and safe to run once.
-- This script does not drop, rename, delete, or change table engines.
-- Review and back up the database before execution.

USE `hotel_management_new`;

-- Refuse to change users.role if unexpected values already exist.
SET @invalid_roles = (
    SELECT COUNT(*)
    FROM `users`
    WHERE `role` IS NULL
       OR `role` NOT IN ('ceo', 'admin', 'guest')
);

SELECT @invalid_roles AS invalid_role_count;

SET @role_guard_sql = 'SELECT 1';
PREPARE role_guard_stmt FROM @role_guard_sql;
EXECUTE role_guard_stmt;
DEALLOCATE PREPARE role_guard_stmt;

-- Add users.gender only when it is missing.
SET @gender_sql = IF(
    EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'gender'
    ),
    'SELECT 1',
    'ALTER TABLE `users` ADD COLUMN `gender` ENUM(''Male'', ''Female'', ''Other'', ''Prefer not to say'') NULL AFTER `address`'
);
PREPARE gender_stmt FROM @gender_sql;
EXECUTE gender_stmt;
DEALLOCATE PREPARE gender_stmt;

-- Expand users.role only when CEO support is not already present.
SET @role_sql = IF(
    @invalid_roles > 0
    OR EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'role'
          AND COLUMN_TYPE = 'enum(''ceo'',''admin'',''guest'')'
    ),
    'SELECT 1',
    'ALTER TABLE `users` MODIFY COLUMN `role` ENUM(''ceo'', ''admin'', ''guest'') NOT NULL'
);
PREPARE role_stmt FROM @role_sql;
EXECUTE role_stmt;
DEALLOCATE PREPARE role_stmt;

-- Add reservation lifecycle columns only when each is missing.
SET @reservation_columns = 'ALTER TABLE `reservations` ';

SELECT GROUP_CONCAT(column_definition ORDER BY ordinal_position SEPARATOR ', ')
INTO @missing_reservation_columns
FROM (
    SELECT
        1 AS ordinal_position,
        'ADD COLUMN `hold_expires_at` DATETIME NULL AFTER `created_at`' AS column_definition
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'hold_expires_at'
    )
    UNION ALL
    SELECT
        2,
        'ADD COLUMN `payment_deadline_at` DATETIME NULL AFTER `hold_expires_at`'
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'payment_deadline_at'
    )
    UNION ALL
    SELECT
        3,
        'ADD COLUMN `confirmed_at` DATETIME NULL AFTER `payment_deadline_at`'
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'confirmed_at'
    )
    UNION ALL
    SELECT
        4,
        'ADD COLUMN `cancellation_reason` VARCHAR(150) NULL AFTER `confirmed_at`'
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'cancellation_reason'
    )
    UNION ALL
    SELECT
        5,
        'ADD COLUMN `cancellation_remark` TEXT NULL AFTER `cancellation_reason`'
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'cancellation_remark'
    )
    UNION ALL
    SELECT
        6,
        'ADD COLUMN `cancellation_requested_at` DATETIME NULL AFTER `cancellation_remark`'
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'cancellation_requested_at'
    )
    UNION ALL
    SELECT
        7,
        'ADD COLUMN `cancellation_approved_at` DATETIME NULL AFTER `cancellation_requested_at`'
    WHERE NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'reservations'
          AND COLUMN_NAME = 'cancellation_approved_at'
    )
) AS missing_columns;

SET @reservation_sql = IF(
    @missing_reservation_columns IS NULL,
    'SELECT 1',
    CONCAT(@reservation_columns, @missing_reservation_columns)
);
PREPARE reservation_stmt FROM @reservation_sql;
EXECUTE reservation_stmt;
DEALLOCATE PREPARE reservation_stmt;

-- Create the review table only when it is missing.
CREATE TABLE IF NOT EXISTS `feedback` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `reservation_id` INT NOT NULL,
    `room_id` INT NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `title` VARCHAR(150) NULL,
    `comment` TEXT NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `one_review_per_reservation` (`reservation_id`),
    KEY `feedback_user_id` (`user_id`),
    KEY `feedback_room_id` (`room_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add rooms(room_type, status) only when that exact index is missing.
SET @room_index_sql = IF(
    EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'rooms'
          AND INDEX_NAME = 'room_type_status'
    ),
    'SELECT 1',
    'ALTER TABLE `rooms` ADD INDEX `room_type_status` (`room_type`, `status`)'
);
PREPARE room_index_stmt FROM @room_index_sql;
EXECUTE room_index_stmt;
DEALLOCATE PREPARE room_index_stmt;
