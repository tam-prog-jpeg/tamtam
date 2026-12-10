-- =====================================================================
-- ZPPSU-IPO Incremental Migration (v8.5 Security Hardening)
-- Adds `users.session_version` so password changes, admin password
-- resets, and role changes immediately invalidate all active sessions.
-- Safe to run multiple times (idempotent across MariaDB & MySQL 8).
-- =====================================================================

SET @db := DATABASE();

SET @has_sv := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'session_version'
);

SET @sql_sv := IF(
    @has_sv = 0,
    'ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER quick_tour_seen',
    'SELECT 1'
);
PREPARE stmt_sv FROM @sql_sv;
EXECUTE stmt_sv;
DEALLOCATE PREPARE stmt_sv;
