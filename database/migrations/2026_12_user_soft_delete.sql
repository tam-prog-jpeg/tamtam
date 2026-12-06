-- =========================================================================
-- Migration: 2026_12_user_soft_delete.sql
-- Adds soft-deletion columns (`deleted_at`, `deleted_by`) and index to
-- `users` so accounts can be archived and restored without losing RA 8293
-- intellectual property disclosures, evaluations, or audit logs.
-- =========================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME DEFAULT NULL AFTER updated_at,
    ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED DEFAULT NULL AFTER deleted_at,
    ADD INDEX IF NOT EXISTS idx_users_deleted_at (deleted_at);
