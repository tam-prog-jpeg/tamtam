-- =========================================================================
-- Migration: 2026_12_avatar_onboarding.sql
-- Tracks whether a user has already completed or dismissed the one-time
-- first-login profile photo onboarding modal (`avatar_prompt_seen`).
-- =========================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS avatar_prompt_seen TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar;

-- Existing accounts that already uploaded a photo or previously logged in
-- should not be treated as brand-new first-login accounts.
UPDATE users u
SET u.avatar_prompt_seen = 1
WHERE u.avatar_prompt_seen = 0
  AND (
      (u.avatar IS NOT NULL AND u.avatar <> '')
      OR EXISTS (
          SELECT 1
          FROM audit_logs al
          WHERE al.user_id = u.user_id AND al.action = 'login'
      )
  );
