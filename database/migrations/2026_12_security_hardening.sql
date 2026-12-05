-- =========================================================================
-- Migration: 2026_12_security_hardening.sql
-- Adds DB-backed sliding-window rate limiting table (`rate_limits`)
-- for login brute-force lockout & API throttling, plus idempotent
-- `announcements.category` parity for older schema dumps.
-- =========================================================================

CREATE TABLE IF NOT EXISTS rate_limits (
    rate_limit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    action        VARCHAR(40) NOT NULL,
    bucket_key    VARCHAR(120) NOT NULL,
    ip_address    VARCHAR(45) DEFAULT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rate_limit_id),
    KEY idx_rl_lookup (action, bucket_key, created_at),
    KEY idx_rl_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE announcements
    ADD COLUMN IF NOT EXISTS category VARCHAR(60) NOT NULL DEFAULT 'Official Notice' AFTER title;
