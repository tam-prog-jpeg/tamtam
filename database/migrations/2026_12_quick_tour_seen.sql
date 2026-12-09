-- =====================================================================
-- ZPPSU-IPO v7.0 Migration: Interactive Quick Tour Persistence
-- Additive, idempotent migration (safe to run repeatedly).
-- Tracks whether each authenticated user has completed or skipped
-- the first-login Larpr-style interactive Quick Tour.
-- =====================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS quick_tour_seen TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar_prompt_seen;
