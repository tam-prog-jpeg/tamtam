-- =====================================================================
-- ZPPSU INTELLECTUAL PROPERTY OFFICE (IPO) MANAGEMENT PORTAL
-- CLEAN PRODUCTION-READY DATABASE DUMP (v6.0 — Admin-Only Seed)
-- =====================================================================
-- Includes all 17 tables & migrations up to v6.0 (no extra migration
-- imports required for fresh installations):
--   * 3 consolidated roles (Staff / Administrator, Technical Evaluator, Applicant)
--   * 15 official ZPPSU colleges & institutional offices
--   * 3 starter academic departments
--   * 6 active IP application categories (incl. Others)
--   * 11 default system settings (zero personal emails hardcoded)
--   * Soft-delete columns (users.deleted_at, users.deleted_by)
--   * First-login avatar onboarding (users.avatar_prompt_seen)
--   * First-login interactive Quick Tour state (users.quick_tour_seen)
--   * Email OTP verification & logs (email_verifications, email_logs)
--   * Sliding-window rate limiter (rate_limits)
--   * Composite submission & dashboard performance indexes
--   * Official IPOPHL structured filing JSON (applications.form_data)
--
-- CLEAN ACCOUNTS POLICY:
--   All non-admin accounts (evaluators, applicants, test users) and all
--   transactional records (applications, documents, evaluations, logs,
--   notifications, announcements) are cleared. ONLY the primary
--   Staff / Administrator account is seeded:
--     Username : admin
--     Email    : admin@zppsu.edu.ph
--     Password : password   (CHANGE IMMEDIATELY AFTER FIRST SIGN-IN)
--
-- Compatible with MariaDB 10.4+ and MySQL 8.0+ (InnoDB, utf8mb4).
-- =====================================================================

SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET time_zone = '+00:00';
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `zppsu_ipo`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `zppsu_ipo`;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. ROLES (Consolidated 3-Role Architecture)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
    `role_id`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `role_name`   VARCHAR(50)  NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`role_id`),
    UNIQUE KEY `role_name` (`role_name`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `roles` (`role_id`, `role_name`, `description`) VALUES
    (1, 'Staff / Administrator', 'Consolidated office admin, account verification, PDF inspection, evaluator assignment, announcements, reports, audit logs, and final approval'),
    (2, 'Technical Evaluator',   'Substantive technical review, examination notes, legal citations, and formal recommendations'),
    (3, 'Applicant',             'University faculty, staff, and students submitting and tracking IP applications');

-- ---------------------------------------------------------------------
-- 2. COLLEGES & INSTITUTIONAL OFFICES (15 Official ZPPSU Entities)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `colleges`;
CREATE TABLE `colleges` (
    `college_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `college_name` VARCHAR(150) NOT NULL,
    `college_code` VARCHAR(20)  NOT NULL,
    `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`college_id`),
    UNIQUE KEY `college_code` (`college_code`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `colleges` (`college_id`, `college_name`, `college_code`) VALUES
    (1,  'College of Engineering and Technology (CET)', 'CET'),
    (2,  'College of Teacher Education (CTE) / College of Technical Vocational Teacher Education', 'CTE'),
    (3,  'School of Business Administration', 'SBA'),
    (4,  'College of Arts, Humanities, and Social Sciences (CAHSS)', 'CAHSS'),
    (5,  'College of Information and Computing Sciences (CICS)', 'CICS'),
    (6,  'College of Physical Education and Sports (CPES)', 'CPES'),
    (7,  'Office of the University President', 'OP'),
    (8,  'Office of the University Registrar', 'OUR'),
    (9,  'Office of Student Affairs and Services (OSAS)', 'OSAS'),
    (10, 'Admission Office', 'ADM'),
    (11, 'Public Information Office (PIO)', 'PIO'),
    (12, 'Learning Commons Center / ZPPSU Library', 'LCC'),
    (13, 'Alumni Affairs Office', 'AAO'),
    (14, 'Professional Continuing Education (PCE)', 'PCE'),
    (15, 'Innovation Hub / Research and Extension Offices', 'IHUB');

-- ---------------------------------------------------------------------
-- 3. DEPARTMENTS
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `departments`;
CREATE TABLE `departments` (
    `department_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `college_id`      INT UNSIGNED NOT NULL,
    `department_name` VARCHAR(150) NOT NULL,
    `department_code` VARCHAR(20)  NOT NULL,
    `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`department_id`),
    KEY `fk_dept_college` (`college_id`),
    CONSTRAINT `fk_dept_college` FOREIGN KEY (`college_id`)
        REFERENCES `colleges` (`college_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `departments` (`department_id`, `college_id`, `department_name`, `department_code`) VALUES
    (1, 5, 'Bachelor of Science in Information Technology', 'BSIT'),
    (2, 1, 'Department of Civil Engineering', 'DCE'),
    (3, 2, 'Department of Technical Vocational Education', 'DTVE');

-- ---------------------------------------------------------------------
-- 4. USERS (UPPERCASE Standardized Name Indexing + Soft Delete + Avatar)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `user_id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `role_id`             INT UNSIGNED NOT NULL,
    `username`            VARCHAR(50)  NOT NULL,
    `email`               VARCHAR(150) NOT NULL,
    `recovery_email`      VARCHAR(150) DEFAULT NULL,
    `password_hash`       VARCHAR(255) NOT NULL,
    `first_name`          VARCHAR(100) NOT NULL,
    `middle_initial`      VARCHAR(10)  DEFAULT NULL,
    `last_name`           VARCHAR(100) NOT NULL,
    `contact_number`      VARCHAR(30)  DEFAULT NULL,
    `status`              ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
    `is_verified`         TINYINT(1)   NOT NULL DEFAULT 1,
    `email_verified_at`   DATETIME     DEFAULT NULL,
    `email_notifications` TINYINT(1)   NOT NULL DEFAULT 1,
    `avatar`              VARCHAR(255) DEFAULT NULL,
    `avatar_prompt_seen`  TINYINT(1)   NOT NULL DEFAULT 0,
    `quick_tour_seen`     TINYINT(1)   NOT NULL DEFAULT 0,
    `session_version`     INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at`          DATETIME     DEFAULT NULL,
    `deleted_by`          INT UNSIGNED DEFAULT NULL,
    `archived_email`      VARCHAR(150) DEFAULT NULL,
    `archived_username`   VARCHAR(50)  DEFAULT NULL,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `username` (`username`),
    UNIQUE KEY `email` (`email`),
    KEY `fk_users_role` (`role_id`),
    KEY `idx_users_deleted_at` (`deleted_at`),
    KEY `idx_users_role_status` (`role_id`, `status`, `deleted_at`),
    CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`)
        REFERENCES `roles` (`role_id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed ONLY the primary Staff / Administrator account (password: password)
-- IMPORTANT: Change this default password immediately after first login via
-- Profile -> Security (ASVS 5.0 §6.3.2).
INSERT INTO `users` (
    `user_id`, `role_id`, `username`, `email`, `recovery_email`, `password_hash`,
    `first_name`, `middle_initial`, `last_name`, `contact_number`,
    `status`, `is_verified`, `email_verified_at`, `email_notifications`,
    `avatar`, `avatar_prompt_seen`, `quick_tour_seen`, `session_version`, `deleted_at`, `deleted_by`, `archived_email`, `archived_username`
) VALUES (
    1, 1, 'admin', 'admin@zppsu.edu.ph', NULL,
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'SYSTEM', 'A.', 'ADMINISTRATOR', NULL,
    'active', 1, NOW(), 1,
    NULL, 1, 0, 1, NULL, NULL, NULL, NULL
);

-- ---------------------------------------------------------------------
-- 5. APPLICANTS (Extended Profile — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `applicants`;
CREATE TABLE `applicants` (
    `applicant_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED NOT NULL,
    `applicant_type` ENUM('Student','Faculty','Staff','External') NOT NULL DEFAULT 'Student',
    `college_id`     INT UNSIGNED DEFAULT NULL,
    `department_id`  INT UNSIGNED DEFAULT NULL,
    `address`        VARCHAR(255) DEFAULT NULL,
    `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`applicant_id`),
    UNIQUE KEY `user_id` (`user_id`),
    KEY `fk_applicants_college` (`college_id`),
    KEY `fk_applicants_department` (`department_id`),
    CONSTRAINT `fk_applicants_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_applicants_college` FOREIGN KEY (`college_id`)
        REFERENCES `colleges` (`college_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_applicants_department` FOREIGN KEY (`department_id`)
        REFERENCES `departments` (`department_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. APPLICATION TYPES (6 Active IP Classifications — RA 8293)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `application_types`;
CREATE TABLE `application_types` (
    `type_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type_name`    VARCHAR(100) NOT NULL,
    `description`  TEXT         DEFAULT NULL,
    `requirements` TEXT         DEFAULT NULL,
    `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (`type_id`),
    UNIQUE KEY `type_name` (`type_name`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `application_types` (`type_id`, `type_name`, `description`, `requirements`, `is_active`) VALUES
    (1, 'Patent',            'Protection for new inventions',                            'Technical description, claims, drawings', 1),
    (2, 'Utility Model',     'Protection for minor inventions',                          'Technical description, claims, drawings', 1),
    (3, 'Industrial Design', 'Protection for ornamental designs',                        'Drawings/photos of the design', 1),
    (4, 'Trademark',         'Protection for brand names/logos',                         'Specimen of mark, list of goods/services', 1),
    (5, 'Copyright',         'Protection for original works',                            'Copy of the work, proof of authorship', 1),
    (6, 'Others',            'Custom or emerging intellectual property category',        'General technical disclosure and supporting documentation', 1);

-- ---------------------------------------------------------------------
-- 7. APPLICATIONS (Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `applications`;
CREATE TABLE `applications` (
    `application_id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tracking_code`         VARCHAR(30)  NOT NULL,
    `applicant_id`          INT UNSIGNED NOT NULL,
    `type_id`               INT UNSIGNED NOT NULL,
    `custom_category`       VARCHAR(150) DEFAULT NULL,
    `title`                 VARCHAR(255) NOT NULL,
    `description`           TEXT         DEFAULT NULL,
    `co_authors`            TEXT         DEFAULT NULL,
    `form_data`             LONGTEXT     DEFAULT NULL,
    `college_id`            INT UNSIGNED DEFAULT NULL,
    `department_id`         INT UNSIGNED DEFAULT NULL,
    `status`                ENUM('pending','under_review','evaluated','returned','approved','rejected') NOT NULL DEFAULT 'pending',
    `assigned_staff_id`     INT UNSIGNED DEFAULT NULL,
    `assigned_evaluator_id` INT UNSIGNED DEFAULT NULL,
    `submitted_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`application_id`),
    UNIQUE KEY `tracking_code` (`tracking_code`),
    KEY `fk_app_applicant` (`applicant_id`),
    KEY `fk_app_type` (`type_id`),
    KEY `fk_app_college` (`college_id`),
    KEY `fk_app_department` (`department_id`),
    KEY `fk_app_staff` (`assigned_staff_id`),
    KEY `fk_app_evaluator` (`assigned_evaluator_id`),
    KEY `idx_app_status_submitted` (`status`, `submitted_at`),
    KEY `idx_app_eval_status` (`assigned_evaluator_id`, `status`),
    CONSTRAINT `fk_app_applicant` FOREIGN KEY (`applicant_id`)
        REFERENCES `applicants` (`applicant_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_app_type` FOREIGN KEY (`type_id`)
        REFERENCES `application_types` (`type_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_app_college` FOREIGN KEY (`college_id`)
        REFERENCES `colleges` (`college_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_app_department` FOREIGN KEY (`department_id`)
        REFERENCES `departments` (`department_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_app_staff` FOREIGN KEY (`assigned_staff_id`)
        REFERENCES `users` (`user_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_app_evaluator` FOREIGN KEY (`assigned_evaluator_id`)
        REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. DOCUMENTS (Strict PDF Attachments — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `documents`;
CREATE TABLE `documents` (
    `document_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` INT UNSIGNED NOT NULL,
    `uploaded_by`    INT UNSIGNED NOT NULL,
    `file_name`      VARCHAR(255) NOT NULL,
    `stored_name`    VARCHAR(255) NOT NULL,
    `file_path`      VARCHAR(500) NOT NULL,
    `file_type`      VARCHAR(20)  NOT NULL,
    `file_size`      INT UNSIGNED DEFAULT NULL,
    `version`        INT UNSIGNED NOT NULL DEFAULT 1,
    `uploaded_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`document_id`),
    KEY `fk_doc_application` (`application_id`),
    KEY `fk_doc_user` (`uploaded_by`),
    KEY `idx_doc_app_file` (`application_id`, `file_name`),
    CONSTRAINT `fk_doc_application` FOREIGN KEY (`application_id`)
        REFERENCES `applications` (`application_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_doc_user` FOREIGN KEY (`uploaded_by`)
        REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. EVALUATIONS (Technical Reviewer Determinations — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `evaluations`;
CREATE TABLE `evaluations` (
    `evaluation_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id`   INT UNSIGNED NOT NULL,
    `evaluator_id`     INT UNSIGNED NOT NULL,
    `decision`         ENUM('approved','rejected','returned') NOT NULL,
    `comments`         TEXT         DEFAULT NULL,
    `legal_references` TEXT         DEFAULT NULL,
    `evaluated_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`evaluation_id`),
    KEY `fk_eval_application` (`application_id`),
    KEY `fk_eval_evaluator` (`evaluator_id`),
    CONSTRAINT `fk_eval_application` FOREIGN KEY (`application_id`)
        REFERENCES `applications` (`application_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_eval_evaluator` FOREIGN KEY (`evaluator_id`)
        REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. APPLICATION STATUS HISTORY (Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `application_status_history`;
CREATE TABLE `application_status_history` (
    `history_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id`  INT UNSIGNED NOT NULL,
    `previous_status` VARCHAR(30)  DEFAULT NULL,
    `status`          VARCHAR(30)  NOT NULL,
    `remarks`         TEXT         DEFAULT NULL,
    `changed_by`      INT UNSIGNED DEFAULT NULL,
    `changed_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`history_id`),
    KEY `fk_hist_application` (`application_id`),
    KEY `fk_hist_user` (`changed_by`),
    CONSTRAINT `fk_hist_application` FOREIGN KEY (`application_id`)
        REFERENCES `applications` (`application_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_hist_user` FOREIGN KEY (`changed_by`)
        REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. NOTIFICATIONS (In-App Alerts — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `notification_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`         INT UNSIGNED NOT NULL,
    `title`           VARCHAR(150) NOT NULL,
    `message`         TEXT         NOT NULL,
    `link`            VARCHAR(255) DEFAULT NULL,
    `is_read`         TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`notification_id`),
    KEY `fk_notif_user` (`user_id`),
    KEY `idx_notif_user_read` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. ANNOUNCEMENTS (Public Institutional Notices — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `announcements`;
CREATE TABLE `announcements` (
    `announcement_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title`           VARCHAR(200) NOT NULL,
    `category`        VARCHAR(60)  NOT NULL DEFAULT 'Official Notice',
    `content`         TEXT         NOT NULL,
    `image_path`      VARCHAR(255) DEFAULT NULL,
    `posted_by`       INT UNSIGNED NOT NULL,
    `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
    `posted_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`announcement_id`),
    KEY `fk_announce_user` (`posted_by`),
    CONSTRAINT `fk_announce_user` FOREIGN KEY (`posted_by`)
        REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13. AUDIT LOGS (Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
    `log_id`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED DEFAULT NULL,
    `action`     VARCHAR(150) NOT NULL,
    `details`    TEXT         DEFAULT NULL,
    `ip_address` VARCHAR(45)  DEFAULT NULL,
    `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`log_id`),
    KEY `fk_audit_user` (`user_id`),
    CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. SYSTEM SETTINGS (Default Institutional & Email Routing Config)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `system_settings`;
CREATE TABLE `system_settings` (
    `setting_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key`   VARCHAR(100) NOT NULL,
    `setting_value` TEXT         DEFAULT NULL,
    `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_id`),
    UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `system_settings` (`setting_id`, `setting_key`, `setting_value`) VALUES
    (1,  'site_name',                 'ZPPSU Intellectual Property Office'),
    (2,  'site_email',                'ipo@zppsu.edu.ph'),
    (3,  'max_upload_mb',             '10'),
    (4,  'allowed_file_types',        'pdf'),
    (5,  'app_code_prefix',           ''),
    (6,  'maintenance_mode',          '0'),
    (7,  'admin_notification_emails', ''),
    (8,  'email_notify_admin_mode',   'designated_and_admins'),
    (9,  'email_notify_on_submit',    '1'),
    (10, 'email_notify_on_assign',    '1'),
    (11, 'email_notify_on_status',    '1');

-- ---------------------------------------------------------------------
-- 15. EMAIL VERIFICATIONS (6-Digit Registration OTPs — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `email_verifications`;
CREATE TABLE `email_verifications` (
    `verification_id`     INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `email`               VARCHAR(150)     NOT NULL,
    `purpose`             VARCHAR(40)      NOT NULL DEFAULT 'registration',
    `code_hash`           VARCHAR(255)     NOT NULL,
    `verified_token_hash` VARCHAR(64)      DEFAULT NULL,
    `attempts`            TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts`        TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `resend_count`        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `ip_address`          VARCHAR(45)      DEFAULT NULL,
    `last_sent_at`        DATETIME         NOT NULL,
    `expires_at`          DATETIME         NOT NULL,
    `verified_at`         DATETIME         DEFAULT NULL,
    `consumed_at`         DATETIME         DEFAULT NULL,
    `created_at`          TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`verification_id`),
    KEY `idx_ev_email_purpose` (`email`, `purpose`, `created_at`),
    KEY `idx_ev_ip_created` (`ip_address`, `created_at`),
    KEY `idx_ev_token` (`verified_token_hash`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 16. EMAIL LOGS (Sanitized Outbound SMTP Audit Trail — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `email_logs`;
CREATE TABLE `email_logs` (
    `email_log_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_key`         VARCHAR(120) DEFAULT NULL,
    `event_type`        VARCHAR(60)  NOT NULL,
    `application_id`    INT UNSIGNED DEFAULT NULL,
    `recipient_user_id` INT UNSIGNED DEFAULT NULL,
    `recipient_email`   VARCHAR(150) NOT NULL,
    `recipient_role`    VARCHAR(50)  DEFAULT NULL,
    `subject`           VARCHAR(255) NOT NULL,
    `status`            ENUM('sent','failed','skipped') NOT NULL DEFAULT 'sent',
    `provider`          VARCHAR(40)  NOT NULL DEFAULT 'smtp',
    `message_id`        VARCHAR(255) DEFAULT NULL,
    `error_summary`     VARCHAR(500) DEFAULT NULL,
    `triggered_by`      INT UNSIGNED DEFAULT NULL,
    `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`email_log_id`),
    UNIQUE KEY `uniq_el_sent_event` (`event_key`, `recipient_email`),
    KEY `idx_el_event_type` (`event_type`, `created_at`),
    KEY `idx_el_app` (`application_id`),
    KEY `idx_el_recipient` (`recipient_email`),
    KEY `idx_el_status` (`status`, `created_at`),
    KEY `fk_el_rec_user` (`recipient_user_id`),
    KEY `fk_el_trig_user` (`triggered_by`),
    CONSTRAINT `fk_el_app` FOREIGN KEY (`application_id`)
        REFERENCES `applications` (`application_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_el_rec_user` FOREIGN KEY (`recipient_user_id`)
        REFERENCES `users` (`user_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_el_trig_user` FOREIGN KEY (`triggered_by`)
        REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 17. RATE LIMITS (Sliding-Window Brute-Force Guard — Clean / Empty)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `rate_limits`;
CREATE TABLE `rate_limits` (
    `rate_limit_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `action`        VARCHAR(40)     NOT NULL,
    `bucket_key`    VARCHAR(120)    NOT NULL,
    `ip_address`    VARCHAR(45)     DEFAULT NULL,
    `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`rate_limit_id`),
    KEY `idx_rl_lookup` (`action`, `bucket_key`, `created_at`),
    KEY `idx_rl_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
