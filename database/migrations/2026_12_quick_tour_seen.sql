-- =====================================================================
-- ZPPSU-IPO v7.0 / v7.1 Migration: First-Time Account Quick Tour
-- Additive, idempotent migration (safe to run repeatedly).
-- Auto-marks veteran accounts that already logged in prior to v7.1 so
-- the Quick Tour auto-triggers strictly for first-time accounts only.
-- =====================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS quick_tour_seen TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar_prompt_seen;

UPDATE users u
SET u.quick_tour_seen = 1
WHERE u.quick_tour_seen = 0
  AND EXISTS (
      SELECT 1 FROM audit_logs al
      WHERE al.user_id = u.user_id AND al.action = 'login'
  );
