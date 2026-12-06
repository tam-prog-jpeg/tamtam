-- =========================================================================
-- Migration: 2026_12_submission_indexes.sql
-- Adds composite B-tree indexes used by submission workflows, evaluator
-- workload counts, bulk admin notifications, and document versioning.
-- Idempotent for MariaDB 10.4+.
-- =========================================================================

ALTER TABLE applications
    ADD INDEX IF NOT EXISTS idx_app_status_submitted (status, submitted_at),
    ADD INDEX IF NOT EXISTS idx_app_eval_status (assigned_evaluator_id, status);

ALTER TABLE documents
    ADD INDEX IF NOT EXISTS idx_doc_app_file (application_id, file_name);

ALTER TABLE notifications
    ADD INDEX IF NOT EXISTS idx_notif_user_read (user_id, is_read, created_at);

ALTER TABLE users
    ADD INDEX IF NOT EXISTS idx_users_role_status (role_id, status, deleted_at);
