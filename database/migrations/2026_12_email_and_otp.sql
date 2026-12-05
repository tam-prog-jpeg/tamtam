-- =========================================================================
-- Migration: 2026_12_email_and_otp.sql
-- Adds minimal normalized schema for:
--   1. email_verifications (hashed OTP codes, expiry, cooldowns, attempt limits)
--   2. email_logs (sanitized delivery audit trail + duplicate prevention)
--   3. application_status_history.previous_status (explicit old -> new tracking)
--   4. users.email_verified_at & users.email_notifications
--   5. system_settings email routing defaults
-- =========================================================================

CREATE TABLE IF NOT EXISTS email_verifications (
    verification_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(150) NOT NULL,
    purpose VARCHAR(40) NOT NULL DEFAULT 'registration',
    code_hash VARCHAR(255) NOT NULL,
    verified_token_hash VARCHAR(64) DEFAULT NULL,
    attempts TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
    max_attempts TINYINT(3) UNSIGNED NOT NULL DEFAULT 5,
    resend_count TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
    ip_address VARCHAR(45) DEFAULT NULL,
    last_sent_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    verified_at DATETIME DEFAULT NULL,
    consumed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (verification_id),
    KEY idx_ev_email_purpose (email, purpose, created_at),
    KEY idx_ev_ip_created (ip_address, created_at),
    KEY idx_ev_token (verified_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_logs (
    email_log_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    event_key VARCHAR(120) DEFAULT NULL,
    event_type VARCHAR(60) NOT NULL,
    application_id INT(10) UNSIGNED DEFAULT NULL,
    recipient_user_id INT(10) UNSIGNED DEFAULT NULL,
    recipient_email VARCHAR(150) NOT NULL,
    recipient_role VARCHAR(50) DEFAULT NULL,
    subject VARCHAR(255) NOT NULL,
    status ENUM('sent','failed','skipped') NOT NULL DEFAULT 'sent',
    provider VARCHAR(40) NOT NULL DEFAULT 'smtp',
    message_id VARCHAR(255) DEFAULT NULL,
    error_summary VARCHAR(500) DEFAULT NULL,
    triggered_by INT(10) UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (email_log_id),
    UNIQUE KEY uniq_el_sent_event (event_key, recipient_email),
    KEY idx_el_event_type (event_type, created_at),
    KEY idx_el_app (application_id),
    KEY idx_el_recipient (recipient_email),
    KEY idx_el_status (status, created_at),
    CONSTRAINT fk_el_app FOREIGN KEY (application_id) REFERENCES applications(application_id) ON DELETE SET NULL,
    CONSTRAINT fk_el_rec_user FOREIGN KEY (recipient_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_el_trig_user FOREIGN KEY (triggered_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Explicit previous_status column on application_status_history
ALTER TABLE application_status_history
    ADD COLUMN IF NOT EXISTS previous_status VARCHAR(30) DEFAULT NULL AFTER application_id;

-- Email ownership verification timestamp & opt-in notification preference on users
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS email_verified_at DATETIME DEFAULT NULL AFTER is_verified,
    ADD COLUMN IF NOT EXISTS email_notifications TINYINT(1) NOT NULL DEFAULT 1 AFTER email_verified_at;

-- Backfill existing verified active users gracefully
UPDATE users
SET email_verified_at = created_at
WHERE is_verified = 1 AND email_verified_at IS NULL;

-- Configurable notification routing settings (zero hardcoded personal emails)
INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
    ('admin_notification_emails', ''),
    ('email_notify_admin_mode', 'designated_and_admins'),
    ('email_notify_on_submit', '1'),
    ('email_notify_on_status', '1'),
    ('email_notify_on_assign', '1');
