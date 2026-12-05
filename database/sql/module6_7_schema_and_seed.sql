-- ============================================================================
-- Author: Leong Kai Sheng
-- Module: Module 6 (Blockchain Audit, Logging & AI Management) &
--         Module 7 (User Module & Parent-Student Linking)
-- Course: BMIT3173 Integrative Programming (TAR UMT)
-- Description: MySQL 8 DDL schema and idempotent reference seed script for
--              Module 6 & Module 7 owned tables and extensions (requires core
--              Module 1 tables: users, students, faculties, admins).
--              Matches migrations 2026_11_15_000301 through 2026_11_15_000303
--              and AttendChainModule6And7Seeder verbatim.
-- ============================================================================

-- 1. Core + Module 6 Blockchain-Anchored Audit Logs table
CREATE TABLE IF NOT EXISTS `logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `action` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `summarize_message` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ua` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `request_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `module` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `event_type` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `actor_role` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_payload` json DEFAULT NULL,
  `payload_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `previous_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `blockchain_tx_hash` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `blockchain_block_index` bigint unsigned DEFAULT NULL,
  `blockchain_provider` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verification_status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `verified_at` timestamp NULL DEFAULT NULL,
  `ai_provider` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ai_summary_status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `logs_request_id_unique` (`request_id`),
  KEY `logs_user_id_timestamp_index` (`user_id`, `timestamp`),
  KEY `logs_module_index` (`module`),
  KEY `logs_event_type_index` (`event_type`),
  KEY `logs_payload_hash_index` (`payload_hash`),
  KEY `logs_blockchain_tx_hash_index` (`blockchain_tx_hash`),
  KEY `logs_verification_status_index` (`verification_status`),
  CONSTRAINT `logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotent ALTER TABLE guards when upgrading an existing base `logs` table
-- created by 2026_11_13_000026_create_logs_table.php.
SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'request_id');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `request_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'module');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `module` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''system''', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'event_type');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `event_type` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''general''', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'actor_role');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `actor_role` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'action_payload');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `action_payload` json DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'payload_hash');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `payload_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'previous_hash');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `previous_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'blockchain_tx_hash');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `blockchain_tx_hash` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'blockchain_block_index');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `blockchain_block_index` bigint unsigned DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'blockchain_provider');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `blockchain_provider` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'verification_status');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `verification_status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''pending''', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'verified_at');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `verified_at` timestamp NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'ai_provider');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `ai_provider` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'ai_summary_status');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `ai_summary_status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''pending''', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'created_at');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `created_at` timestamp NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `COLUMN_NAME` = 'updated_at');
SET @ddl := IF(@col_exists = 0, 'ALTER TABLE `logs` ADD COLUMN `updated_at` timestamp NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`STATISTICS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `INDEX_NAME` = 'logs_request_id_unique');
SET @ddl := IF(@idx_exists = 0, 'ALTER TABLE `logs` ADD UNIQUE KEY `logs_request_id_unique` (`request_id`)', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`STATISTICS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `INDEX_NAME` = 'logs_module_index');
SET @ddl := IF(@idx_exists = 0, 'ALTER TABLE `logs` ADD INDEX `logs_module_index` (`module`)', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`STATISTICS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `INDEX_NAME` = 'logs_event_type_index');
SET @ddl := IF(@idx_exists = 0, 'ALTER TABLE `logs` ADD INDEX `logs_event_type_index` (`event_type`)', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`STATISTICS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `INDEX_NAME` = 'logs_payload_hash_index');
SET @ddl := IF(@idx_exists = 0, 'ALTER TABLE `logs` ADD INDEX `logs_payload_hash_index` (`payload_hash`)', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`STATISTICS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `INDEX_NAME` = 'logs_blockchain_tx_hash_index');
SET @ddl := IF(@idx_exists = 0, 'ALTER TABLE `logs` ADD INDEX `logs_blockchain_tx_hash_index` (`blockchain_tx_hash`)', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_exists := (SELECT COUNT(*) FROM `INFORMATION_SCHEMA`.`STATISTICS` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'logs' AND `INDEX_NAME` = 'logs_verification_status_index');
SET @ddl := IF(@idx_exists = 0, 'ALTER TABLE `logs` ADD INDEX `logs_verification_status_index` (`verification_status`)', 'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Cryptographic Audit Verification History table (Module 6)
CREATE TABLE IF NOT EXISTS `audit_verifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `log_id` bigint unsigned NOT NULL,
  `verified_by_user_id` bigint unsigned DEFAULT NULL,
  `request_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `computed_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `blockchain_hash` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `previous_hash_valid` tinyint(1) NOT NULL,
  `blockchain_match` tinyint(1) NOT NULL,
  `is_valid` tinyint(1) NOT NULL,
  `discrepancy_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `provider` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `verified_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_verifications_log_id_verified_at_index` (`log_id`, `verified_at`),
  KEY `audit_verifications_verified_by_user_id_foreign` (`verified_by_user_id`),
  CONSTRAINT `audit_verifications_log_id_foreign` FOREIGN KEY (`log_id`) REFERENCES `logs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `audit_verifications_verified_by_user_id_foreign` FOREIGN KEY (`verified_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Parent-Student Authorization Link table (Module 7 managed / BOLA boundary)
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

-- 4. Single-Use SHA-256 Parent Linking Invitations table (Module 7)
CREATE TABLE IF NOT EXISTS `parent_link_invitations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `created_by_user_id` bigint unsigned NOT NULL,
  `parent_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code_prefix` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `expires_at` timestamp NOT NULL,
  `accepted_by_parent_user_id` bigint unsigned DEFAULT NULL,
  `accepted_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `parent_link_invitations_code_hash_unique` (`code_hash`),
  KEY `parent_link_invitations_status_index` (`status`),
  KEY `parent_link_invitations_student_id_status_index` (`student_id`, `status`),
  KEY `parent_link_invitations_expires_at_index` (`expires_at`),
  KEY `parent_link_invitations_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `parent_link_invitations_accepted_by_parent_user_id_foreign` (`accepted_by_parent_user_id`),
  CONSTRAINT `parent_link_invitations_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `parent_link_invitations_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `parent_link_invitations_accepted_by_parent_user_id_foreign` FOREIGN KEY (`accepted_by_parent_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Idempotent Seed Reference Data (matching AttendChainModule6And7Seeder)
-- Prerequisite: Run `php artisan db:seed --class=AttendChainModule4And5Seeder`
--               or `php artisan db:seed --class=AttendChainModule6And7Seeder`
-- ============================================================================

-- Resolve seeded actor user IDs
SET @admin_user_id := (SELECT `id` FROM `users` WHERE `email` = 'admin@tarc.edu.my' LIMIT 1);
SET @tutor_ong_user_id := (SELECT `id` FROM `users` WHERE `email` = 'tutor.ong@tarc.edu.my' LIMIT 1);
SET @parent_lim_user_id := (SELECT `id` FROM `users` WHERE `email` = 'parent.lim@tarc.edu.my' LIMIT 1);
SET @parent_tan_user_id := (SELECT `id` FROM `users` WHERE `email` = 'parent.tan@tarc.edu.my' LIMIT 1);

-- Seed parent_student authorization links idempotently
INSERT IGNORE INTO `parent_student` (`parent_user_id`, `student_id`, `created_at`, `updated_at`)
SELECT u.`id`, s.`id`, NOW(), NOW()
FROM `users` u
JOIN `students` s ON s.`student_number` IN ('25WMR09801', '25WMR09802')
WHERE u.`email` = 'parent.lim@tarc.edu.my';

INSERT IGNORE INTO `parent_student` (`parent_user_id`, `student_id`, `created_at`, `updated_at`)
SELECT u.`id`, s.`id`, NOW(), NOW()
FROM `users` u
JOIN `students` s ON s.`student_number` = '25WMR09803'
WHERE u.`email` = 'parent.tan@tarc.edu.my';

-- Seed Module 7 parent_link_invitations (SHA-256 hashed demo codes; raw codes never stored)
-- Demo pending plain code: ATT-DEMO20269804 (redeemable by parent.tan@tarc.edu.my)
SET @pending_invite_hash := LOWER(SHA2('ATT-DEMO20269804', 256));
INSERT INTO `parent_link_invitations` (
  `student_id`,
  `created_by_user_id`,
  `parent_email`,
  `code_hash`,
  `code_prefix`,
  `status`,
  `expires_at`,
  `accepted_by_parent_user_id`,
  `accepted_at`,
  `revoked_at`,
  `created_at`,
  `updated_at`
)
SELECT
  s.`id`,
  @admin_user_id,
  'parent.tan@tarc.edu.my',
  @pending_invite_hash,
  'ATT-DEMO',
  'pending',
  DATE_ADD(NOW(), INTERVAL 14 DAY),
  NULL,
  NULL,
  NULL,
  NOW(),
  NOW()
FROM `students` s
WHERE s.`student_number` = '25WMR09804'
  AND @admin_user_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `parent_link_invitations` i WHERE i.`code_hash` = @pending_invite_hash
  );

-- Historical accepted invitation for student 25WMR09801
SET @accepted_invite_hash := LOWER(SHA2('ATT-LINK20269801', 256));
INSERT INTO `parent_link_invitations` (
  `student_id`,
  `created_by_user_id`,
  `parent_email`,
  `code_hash`,
  `code_prefix`,
  `status`,
  `expires_at`,
  `accepted_by_parent_user_id`,
  `accepted_at`,
  `revoked_at`,
  `created_at`,
  `updated_at`
)
SELECT
  s.`id`,
  @admin_user_id,
  'parent.lim@tarc.edu.my',
  @accepted_invite_hash,
  'ATT-LINK',
  'accepted',
  DATE_ADD(NOW(), INTERVAL 7 DAY),
  @parent_lim_user_id,
  DATE_SUB(NOW(), INTERVAL 2 DAY),
  NULL,
  DATE_SUB(NOW(), INTERVAL 3 DAY),
  DATE_SUB(NOW(), INTERVAL 2 DAY)
FROM `students` s
WHERE s.`student_number` = '25WMR09801'
  AND @admin_user_id IS NOT NULL
  AND @parent_lim_user_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `parent_link_invitations` i WHERE i.`code_hash` = @accepted_invite_hash
  );

-- ============================================================================
-- Seed Module 6 Hash-Chained, Blockchain-Anchored Audit Logs & Verifications
-- Payload hash formula matches AuditHashChainService::computePayloadHash()
-- Block hash formula matches services/blockchain-node/server.mjs verbatim
-- ============================================================================

SET @zero_hash := REPEAT('0', 64);
SET @genesis_block_hash := '0499d93a3f6e653a5eb8388d85b49fe5b6dc974d47b960ed49f4b77d727d74ac';

-- Audit Log #1: user_provisioned (m6-seed-0001)
SET @log1_payload := '{"assigned_role":"tutor","faculty_code":"FOCS","seed_ref":"M6-SEED-001","staff_number":"STF-1042","status":"active","target_email":"tutor.ong@tarc.edu.my"}';
SET @log1_hash := LOWER(SHA2(CONCAT(
  'attendchain_audit_v1|', @admin_user_id,
  '|users|user_provisioned|Provisioned active tutor account for tutor.ong@tarc.edu.my (STF-1042)|',
  @log1_payload, '|2026-11-15T08:30:00Z|', @zero_hash
), 256));
SET @block1_hash := LOWER(SHA2(CONCAT(
  '{"block_index":1,"previous_block_hash":"', @genesis_block_hash,
  '","record_digest":"', @log1_hash,
  '","prev_ref":"', @zero_hash,
  '","origin_service":"attendchain-audit-module6","record_meta":{"module":"users","event_type":"user_provisioned","actor_id":', @admin_user_id,
  ',"actor_role":"faculty_admin","request_id":"m6-seed-0001"},"mined_at":"2026-11-15T08:30:01.000Z"}'
), 256));

INSERT INTO `logs` (
  `user_id`, `request_id`, `module`, `event_type`, `actor_role`, `action`, `action_payload`,
  `summarize_message`, `ip`, `ua`, `timestamp`, `payload_hash`, `previous_hash`,
  `blockchain_tx_hash`, `blockchain_block_index`, `blockchain_provider`,
  `verification_status`, `verified_at`, `ai_provider`, `ai_summary_status`,
  `created_at`, `updated_at`
)
SELECT
  @admin_user_id, 'm6-seed-0001', 'users', 'user_provisioned', 'faculty_admin',
  'Provisioned active tutor account for tutor.ong@tarc.edu.my (STF-1042)',
  @log1_payload,
  'Faculty Admin Dr. Siti provisioned an active tutor profile for Mr. Ong Wei Ming (STF-1042) under FOCS.',
  '127.0.0.1', 'AttendChain-Seeder/1.0 (FacultyAdminPortal)', '2026-11-15 08:30:00',
  @log1_hash, @zero_hash, @block1_hash, 1, 'local_blockchain_api',
  'verified', '2026-11-15 08:30:02', 'rule_based', 'generated',
  '2026-11-15 08:30:00', '2026-11-15 08:30:02'
FROM DUAL
WHERE @admin_user_id IS NOT NULL
  AND @log1_hash IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `logs` WHERE `request_id` = 'm6-seed-0001');

INSERT INTO `audit_verifications` (
  `log_id`, `verified_by_user_id`, `request_id`, `computed_hash`, `blockchain_hash`,
  `previous_hash_valid`, `blockchain_match`, `is_valid`, `discrepancy_reason`,
  `provider`, `verified_at`, `created_at`, `updated_at`
)
SELECT
  l.`id`, @admin_user_id, 'm6-verify-0001', l.`payload_hash`, l.`blockchain_tx_hash`,
  1, 1, 1, NULL, COALESCE(l.`blockchain_provider`, 'local_blockchain_api'),
  '2026-11-15 08:30:02', '2026-11-15 08:30:02', '2026-11-15 08:30:02'
FROM `logs` l
WHERE l.`request_id` = 'm6-seed-0001'
  AND NOT EXISTS (SELECT 1 FROM `audit_verifications` v WHERE v.`log_id` = l.`id` AND v.`request_id` = 'm6-verify-0001');

-- Audit Log #2: timetable_published (m6-seed-0002)
SET @log2_payload := '{"faculty_code":"FOCS","programme_code":"RSD","seed_ref":"M6-SEED-002","status":"published","term_code":"2026-10","timetable_version":1}';
SET @log2_hash := LOWER(SHA2(CONCAT(
  'attendchain_audit_v1|', @admin_user_id,
  '|timetables|timetable_published|Published FOCS RSD Term 2026-10 timetable version 1|',
  @log2_payload, '|2026-11-15T09:00:00Z|', @log1_hash
), 256));
SET @block2_hash := LOWER(SHA2(CONCAT(
  '{"block_index":2,"previous_block_hash":"', @block1_hash,
  '","record_digest":"', @log2_hash,
  '","prev_ref":"', @log1_hash,
  '","origin_service":"attendchain-audit-module6","record_meta":{"module":"timetables","event_type":"timetable_published","actor_id":', @admin_user_id,
  ',"actor_role":"faculty_admin","request_id":"m6-seed-0002"},"mined_at":"2026-11-15T09:00:01.000Z"}'
), 256));

INSERT INTO `logs` (
  `user_id`, `request_id`, `module`, `event_type`, `actor_role`, `action`, `action_payload`,
  `summarize_message`, `ip`, `ua`, `timestamp`, `payload_hash`, `previous_hash`,
  `blockchain_tx_hash`, `blockchain_block_index`, `blockchain_provider`,
  `verification_status`, `verified_at`, `ai_provider`, `ai_summary_status`,
  `created_at`, `updated_at`
)
SELECT
  @admin_user_id, 'm6-seed-0002', 'timetables', 'timetable_published', 'faculty_admin',
  'Published FOCS RSD Term 2026-10 timetable version 1',
  @log2_payload,
  'Faculty Admin published FOCS RSD Term 2026-10 timetable v1 covering BMIT3173 and BMCS2013.',
  '127.0.0.1', 'AttendChain-Seeder/1.0 (FacultyAdminPortal)', '2026-11-15 09:00:00',
  @log2_hash, @log1_hash, @block2_hash, 2, 'local_blockchain_api',
  'verified', '2026-11-15 09:00:02', 'rule_based', 'generated',
  '2026-11-15 09:00:00', '2026-11-15 09:00:02'
FROM DUAL
WHERE @admin_user_id IS NOT NULL
  AND @log2_hash IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `logs` WHERE `request_id` = 'm6-seed-0002');

INSERT INTO `audit_verifications` (
  `log_id`, `verified_by_user_id`, `request_id`, `computed_hash`, `blockchain_hash`,
  `previous_hash_valid`, `blockchain_match`, `is_valid`, `discrepancy_reason`,
  `provider`, `verified_at`, `created_at`, `updated_at`
)
SELECT
  l.`id`, @admin_user_id, 'm6-verify-0002', l.`payload_hash`, l.`blockchain_tx_hash`,
  1, 1, 1, NULL, COALESCE(l.`blockchain_provider`, 'local_blockchain_api'),
  '2026-11-15 09:00:02', '2026-11-15 09:00:02', '2026-11-15 09:00:02'
FROM `logs` l
WHERE l.`request_id` = 'm6-seed-0002'
  AND NOT EXISTS (SELECT 1 FROM `audit_verifications` v WHERE v.`log_id` = l.`id` AND v.`request_id` = 'm6-verify-0002');

-- Audit Log #3: attendance_recorded (m6-seed-0003)
SET @log3_payload := '{"absent_count":1,"class_code":"P1","offering_code":"BMIT3173-202610","present_count":3,"seed_ref":"M6-SEED-003","venue_code":"DK-B204"}';
SET @log3_hash := LOWER(SHA2(CONCAT(
  'attendchain_audit_v1|', @tutor_ong_user_id,
  '|attendance|attendance_recorded|Finalized attendance for BMIT3173-202610 class P1 at DK-B204|',
  @log3_payload, '|2026-11-16T11:05:00Z|', @log2_hash
), 256));
SET @block3_hash := LOWER(SHA2(CONCAT(
  '{"block_index":3,"previous_block_hash":"', @block2_hash,
  '","record_digest":"', @log3_hash,
  '","prev_ref":"', @log2_hash,
  '","origin_service":"attendchain-audit-module6","record_meta":{"module":"attendance","event_type":"attendance_recorded","actor_id":', @tutor_ong_user_id,
  ',"actor_role":"tutor","request_id":"m6-seed-0003"},"mined_at":"2026-11-16T11:05:01.000Z"}'
), 256));

INSERT INTO `logs` (
  `user_id`, `request_id`, `module`, `event_type`, `actor_role`, `action`, `action_payload`,
  `summarize_message`, `ip`, `ua`, `timestamp`, `payload_hash`, `previous_hash`,
  `blockchain_tx_hash`, `blockchain_block_index`, `blockchain_provider`,
  `verification_status`, `verified_at`, `ai_provider`, `ai_summary_status`,
  `created_at`, `updated_at`
)
SELECT
  @tutor_ong_user_id, 'm6-seed-0003', 'attendance', 'attendance_recorded', 'tutor',
  'Finalized attendance for BMIT3173-202610 class P1 at DK-B204',
  @log3_payload,
  'Tutor Mr. Ong Wei Ming finalized attendance for BMIT3173-202610 practical P1 at DK-B204 (3 present, 1 absent).',
  '10.20.14.22', 'AttendChain-TutorApp/1.0 (macOS)', '2026-11-16 11:05:00',
  @log3_hash, @log2_hash, @block3_hash, 3, 'local_blockchain_api',
  'verified', '2026-11-16 11:05:02', 'rule_based', 'generated',
  '2026-11-16 11:05:00', '2026-11-16 11:05:02'
FROM DUAL
WHERE @tutor_ong_user_id IS NOT NULL
  AND @log3_hash IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `logs` WHERE `request_id` = 'm6-seed-0003');

INSERT INTO `audit_verifications` (
  `log_id`, `verified_by_user_id`, `request_id`, `computed_hash`, `blockchain_hash`,
  `previous_hash_valid`, `blockchain_match`, `is_valid`, `discrepancy_reason`,
  `provider`, `verified_at`, `created_at`, `updated_at`
)
SELECT
  l.`id`, @admin_user_id, 'm6-verify-0003', l.`payload_hash`, l.`blockchain_tx_hash`,
  1, 1, 1, NULL, COALESCE(l.`blockchain_provider`, 'local_blockchain_api'),
  '2026-11-16 11:05:02', '2026-11-16 11:05:02', '2026-11-16 11:05:02'
FROM `logs` l
WHERE l.`request_id` = 'm6-seed-0003'
  AND NOT EXISTS (SELECT 1 FROM `audit_verifications` v WHERE v.`log_id` = l.`id` AND v.`request_id` = 'm6-verify-0003');

-- Audit Log #4: leave_approved (m6-seed-0004)
SET @log4_payload := '{"days_approved":1,"decision":"approved","leave_type":"medical","seed_ref":"M6-SEED-004","student_number":"25WMR09801"}';
SET @log4_hash := LOWER(SHA2(CONCAT(
  'attendchain_audit_v1|', @admin_user_id,
  '|leave|leave_approved|Approved medical leave request for student 25WMR09801|',
  @log4_payload, '|2026-11-17T14:20:00Z|', @log3_hash
), 256));
SET @block4_hash := LOWER(SHA2(CONCAT(
  '{"block_index":4,"previous_block_hash":"', @block3_hash,
  '","record_digest":"', @log4_hash,
  '","prev_ref":"', @log3_hash,
  '","origin_service":"attendchain-audit-module6","record_meta":{"module":"leave","event_type":"leave_approved","actor_id":', @admin_user_id,
  ',"actor_role":"faculty_admin","request_id":"m6-seed-0004"},"mined_at":"2026-11-17T14:20:01.000Z"}'
), 256));

INSERT INTO `logs` (
  `user_id`, `request_id`, `module`, `event_type`, `actor_role`, `action`, `action_payload`,
  `summarize_message`, `ip`, `ua`, `timestamp`, `payload_hash`, `previous_hash`,
  `blockchain_tx_hash`, `blockchain_block_index`, `blockchain_provider`,
  `verification_status`, `verified_at`, `ai_provider`, `ai_summary_status`,
  `created_at`, `updated_at`
)
SELECT
  @admin_user_id, 'm6-seed-0004', 'leave', 'leave_approved', 'faculty_admin',
  'Approved medical leave request for student 25WMR09801',
  @log4_payload,
  'Faculty Admin approved a 1-day medical leave application for student Lim Jia Wei (25WMR09801).',
  '127.0.0.1', 'AttendChain-Seeder/1.0 (FacultyAdminPortal)', '2026-11-17 14:20:00',
  @log4_hash, @log3_hash, @block4_hash, 4, 'local_blockchain_api',
  'verified', '2026-11-17 14:20:02', 'rule_based', 'generated',
  '2026-11-17 14:20:00', '2026-11-17 14:20:02'
FROM DUAL
WHERE @admin_user_id IS NOT NULL
  AND @log4_hash IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `logs` WHERE `request_id` = 'm6-seed-0004');

INSERT INTO `audit_verifications` (
  `log_id`, `verified_by_user_id`, `request_id`, `computed_hash`, `blockchain_hash`,
  `previous_hash_valid`, `blockchain_match`, `is_valid`, `discrepancy_reason`,
  `provider`, `verified_at`, `created_at`, `updated_at`
)
SELECT
  l.`id`, @admin_user_id, 'm6-verify-0004', l.`payload_hash`, l.`blockchain_tx_hash`,
  1, 1, 1, NULL, COALESCE(l.`blockchain_provider`, 'local_blockchain_api'),
  '2026-11-17 14:20:02', '2026-11-17 14:20:02', '2026-11-17 14:20:02'
FROM `logs` l
WHERE l.`request_id` = 'm6-seed-0004'
  AND NOT EXISTS (SELECT 1 FROM `audit_verifications` v WHERE v.`log_id` = l.`id` AND v.`request_id` = 'm6-verify-0004');

-- Audit Log #5: parent_link_invitation_created (m6-seed-0005)
SET @log5_payload := '{"code_prefix":"ATT-DEMO","restricted_parent_email":"parent.tan@tarc.edu.my","seed_ref":"M6-SEED-005","student_number":"25WMR09804"}';
SET @log5_hash := LOWER(SHA2(CONCAT(
  'attendchain_audit_v1|', @admin_user_id,
  '|users|parent_link_invitation_created|Created parent link invitation (ATT-DEMO****) for student 25WMR09804|',
  @log5_payload, '|2026-11-18T10:15:00Z|', @log4_hash
), 256));
SET @block5_hash := LOWER(SHA2(CONCAT(
  '{"block_index":5,"previous_block_hash":"', @block4_hash,
  '","record_digest":"', @log5_hash,
  '","prev_ref":"', @log4_hash,
  '","origin_service":"attendchain-audit-module6","record_meta":{"module":"users","event_type":"parent_link_invitation_created","actor_id":', @admin_user_id,
  ',"actor_role":"faculty_admin","request_id":"m6-seed-0005"},"mined_at":"2026-11-18T10:15:01.000Z"}'
), 256));

INSERT INTO `logs` (
  `user_id`, `request_id`, `module`, `event_type`, `actor_role`, `action`, `action_payload`,
  `summarize_message`, `ip`, `ua`, `timestamp`, `payload_hash`, `previous_hash`,
  `blockchain_tx_hash`, `blockchain_block_index`, `blockchain_provider`,
  `verification_status`, `verified_at`, `ai_provider`, `ai_summary_status`,
  `created_at`, `updated_at`
)
SELECT
  @admin_user_id, 'm6-seed-0005', 'users', 'parent_link_invitation_created', 'faculty_admin',
  'Created parent link invitation (ATT-DEMO****) for student 25WMR09804',
  @log5_payload,
  'Faculty Admin generated a SHA-256 hashed parent link invitation (ATT-DEMO****) for student 25WMR09804 targeting parent.tan@tarc.edu.my.',
  '127.0.0.1', 'AttendChain-Seeder/1.0 (FacultyAdminPortal)', '2026-11-18 10:15:00',
  @log5_hash, @log4_hash, @block5_hash, 5, 'local_blockchain_api',
  'verified', '2026-11-18 10:15:02', 'rule_based', 'generated',
  '2026-11-18 10:15:00', '2026-11-18 10:15:02'
FROM DUAL
WHERE @admin_user_id IS NOT NULL
  AND @log5_hash IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `logs` WHERE `request_id` = 'm6-seed-0005');

INSERT INTO `audit_verifications` (
  `log_id`, `verified_by_user_id`, `request_id`, `computed_hash`, `blockchain_hash`,
  `previous_hash_valid`, `blockchain_match`, `is_valid`, `discrepancy_reason`,
  `provider`, `verified_at`, `created_at`, `updated_at`
)
SELECT
  l.`id`, @admin_user_id, 'm6-verify-0005', l.`payload_hash`, l.`blockchain_tx_hash`,
  1, 1, 1, NULL, COALESCE(l.`blockchain_provider`, 'local_blockchain_api'),
  '2026-11-18 10:15:02', '2026-11-18 10:15:02', '2026-11-18 10:15:02'
FROM `logs` l
WHERE l.`request_id` = 'm6-seed-0005'
  AND NOT EXISTS (SELECT 1 FROM `audit_verifications` v WHERE v.`log_id` = l.`id` AND v.`request_id` = 'm6-verify-0005');
