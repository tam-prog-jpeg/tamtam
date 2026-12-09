-- =====================================================================
-- ZPPSU-IPO v7.2 Migration: Release Email & Username on Soft-Delete
-- Additive, idempotent migration (safe to run repeatedly).
-- Stores original email & username in archived_email / archived_username
-- when an account is soft-deleted, freeing the UNIQUE constraints so
-- deleted emails and usernames can be registered again immediately
-- while preserving all historical IP applications, evaluations & audits.
-- =====================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS archived_email VARCHAR(150) DEFAULT NULL AFTER deleted_by,
    ADD COLUMN IF NOT EXISTS archived_username VARCHAR(50) DEFAULT NULL AFTER archived_email;

UPDATE users
SET archived_email    = COALESCE(NULLIF(archived_email, ''), email),
    archived_username = COALESCE(NULLIF(archived_username, ''), username),
    email             = CONCAT('archived_', user_id, '_', UNIX_TIMESTAMP(COALESCE(deleted_at, NOW())), '@deleted.local'),
    username          = CONCAT('del_', user_id, '_', UNIX_TIMESTAMP(COALESCE(deleted_at, NOW())))
WHERE deleted_at IS NOT NULL
  AND email NOT LIKE '%@deleted.local';
