-- =========================================================================
-- Migration: 2026_12_application_form_data.sql
-- Adds nullable `form_data` (LONGTEXT UTF-8 JSON) column to `applications`
-- for structured official IPOPHL filing records (BCRR FORM 2025-1/2025-2,
-- Utility Model Request Rev. 01, IPOPHL Form 300). Legacy rows remain NULL
-- and seamlessly render from `applications.description`.
-- Idempotent for MariaDB 10.4+.
-- =========================================================================

ALTER TABLE applications
    ADD COLUMN IF NOT EXISTS form_data LONGTEXT DEFAULT NULL AFTER co_authors;

