-- ============================================================================
-- Author: Chaw Chun Jia (2509815)
-- Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notifications)
-- Course: BMIT3173 Integrative Programming (TAR UMT)
-- Description: MySQL 8 DDL schema and idempotent reference seed script for
--              Module 4 & Module 5 owned tables (requires core Module 1 tables:
--              users, students, academic_terms, course_offerings).
-- ============================================================================

-- 1. Parent-Student authorization link table (BOLA/IDOR boundary)
CREATE TABLE IF NOT EXISTS `parent_student` (
  `parent_user_id` bigint unsigned NOT NULL,
  `student_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`parent_user_id`, `student_id`),
  KEY `parent_student_student_id_foreign` (`student_id`),
  CONSTRAINT `parent_student_parent_user_id_foreign` FOREIGN KEY (`parent_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `parent_student_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Configurable global & term-specific alert threshold policies (Module 4)
CREATE TABLE IF NOT EXISTS `analytics_alert_policies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `academic_term_id` bigint unsigned DEFAULT NULL,
  `min_attendance_percentage` decimal(5,2) NOT NULL DEFAULT '80.00',
  `late_warning_threshold` smallint unsigned NOT NULL DEFAULT '3',
  `alert_cooldown_days` smallint unsigned NOT NULL DEFAULT '7',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `analytics_alert_policies_term_unique` (`academic_term_id`),
  KEY `analytics_alert_policies_active_term_idx` (`is_active`, `academic_term_id`),
  CONSTRAINT `analytics_alert_policies_academic_term_id_foreign` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. In-app and AWS SES email notification history (Module 5)
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `recipient_user_id` bigint unsigned NOT NULL,
  `student_id` bigint unsigned DEFAULT NULL,
  `course_offering_id` bigint unsigned DEFAULT NULL,
  `leave_request_id` bigint unsigned DEFAULT NULL,
  `class_replacement_request_id` bigint unsigned DEFAULT NULL,
  `event_type` enum('enrollment','low_attendance','leave_decision','replacement_decision','login_alert') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` enum('email_ses','in_app','both') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'both',
  `recipient_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `metadata` json DEFAULT NULL,
  `status` enum('pending','sent','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `ses_message_id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `sent_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_course_offering_id_foreign` (`course_offering_id`),
  KEY `notifications_recipient_read_idx` (`recipient_user_id`, `read_at`),
  KEY `notifications_event_status_idx` (`event_type`, `status`),
  KEY `notifications_student_created_idx` (`student_id`, `created_at`),
  KEY `notifications_leave_request_id_index` (`leave_request_id`),
  KEY `notifications_class_replacement_request_id_index` (`class_replacement_request_id`),
  CONSTRAINT `notifications_course_offering_id_foreign` FOREIGN KEY (`course_offering_id`) REFERENCES `course_offerings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notifications_recipient_user_id_foreign` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Low-attendance cooldown deduplication ledger (Module 4 & Module 5)
CREATE TABLE IF NOT EXISTS `low_attendance_alert_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `course_offering_id` bigint unsigned NOT NULL,
  `academic_term_id` bigint unsigned NOT NULL,
  `notification_id` bigint unsigned DEFAULT NULL,
  `attendance_percentage` decimal(5,2) NOT NULL,
  `late_count` smallint unsigned NOT NULL DEFAULT '0',
  `absent_count` smallint unsigned NOT NULL DEFAULT '0',
  `triggered_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `low_attendance_alert_logs_course_offering_id_foreign` (`course_offering_id`),
  KEY `low_attendance_alert_logs_academic_term_id_foreign` (`academic_term_id`),
  KEY `low_attendance_alert_logs_notification_id_foreign` (`notification_id`),
  KEY `low_att_dedup_idx` (`student_id`, `course_offering_id`, `academic_term_id`, `triggered_at`),
  CONSTRAINT `low_attendance_alert_logs_academic_term_id_foreign` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE CASCADE,
  CONSTRAINT `low_attendance_alert_logs_course_offering_id_foreign` FOREIGN KEY (`course_offering_id`) REFERENCES `course_offerings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `low_attendance_alert_logs_notification_id_foreign` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `low_attendance_alert_logs_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Reference Data (matching AttendChainModule4And5Seeder)
-- Prerequisite: Run `php artisan db:seed --class=AttendChainModule4And5Seeder`
-- ============================================================================

INSERT INTO `analytics_alert_policies` (
  `academic_term_id`,
  `min_attendance_percentage`,
  `late_warning_threshold`,
  `alert_cooldown_days`,
  `is_active`,
  `created_at`,
  `updated_at`
)
SELECT
  t.id,
  80.00,
  3,
  7,
  1,
  NOW(),
  NOW()
FROM `academic_terms` t
WHERE t.code = '2026-10'
  AND NOT EXISTS (
    SELECT 1 FROM `analytics_alert_policies` p WHERE p.academic_term_id = t.id
  );

INSERT IGNORE INTO `parent_student` (`parent_user_id`, `student_id`, `created_at`, `updated_at`)
SELECT u.id, s.id, NOW(), NOW()
FROM `users` u
JOIN `students` s ON s.student_number IN ('25WMR09801', '25WMR09802')
WHERE u.email = 'parent.lim@tarc.edu.my';

INSERT IGNORE INTO `parent_student` (`parent_user_id`, `student_id`, `created_at`, `updated_at`)
SELECT u.id, s.id, NOW(), NOW()
FROM `users` u
JOIN `students` s ON s.student_number = '25WMR09803'
WHERE u.email = 'parent.tan@tarc.edu.my';
