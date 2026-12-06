-- Author: LIM SHEREEN (2509846)
-- Module: M2 - Attendance Recording & Verification (Phase 1)
-- MySQL DDL compiled from 2026_12_06_000401_create_m2_attendance_tables.php.
-- Prerequisites: users, tutors, faculties, students, student_group, academic_groups,
-- class_sessions and leave_requests already exist. Run against an approved database only.
-- Creation order: windows -> records -> changes. No seed data or destructive DROP statements.
-- Alternative to the Laravel migration, not a script to run after the migration.
-- Compilation is not proof of execution on a MySQL/MariaDB server.

create table `attendance_windows` (`id` bigint unsigned not null auto_increment primary key,
  `class_session_id` bigint unsigned not null,
  `state` enum('not_opened', 'open', 'closed') not null default 'not_opened',
  `assigned_tutor_id` bigint unsigned not null,
  `assigned_tutor_user_id` bigint unsigned null,
  `scheduled_starts_at` datetime not null,
  `scheduled_ends_at` datetime not null,
  `schedule_timezone` varchar(40) not null,
  `schedule_semantics` varchar(30) not null,
  `correction_deadline_at` datetime not null,
  `first_opened_at` datetime null,
  `opened_by_user_id` bigint unsigned null,
  `late_deadline_at` datetime null,
  `closed_at` datetime null,
  `closed_by_user_id` bigint unsigned null,
  `close_reason` varchar(1000) null,
  `roster_frozen_at` datetime null,
  `finalized_at` datetime null,
  `pin_hash` varchar(255) null,
  `pin_ciphertext` text null,
  `pin_version` int unsigned not null default '0',
  `credential_version` int unsigned not null default '0',
  `suspended_at` datetime null,
  `suspension_reason` varchar(1000) null,
  `created_at` timestamp null,
  `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `attendance_windows` add constraint `attendance_windows_class_session_id_foreign` foreign key (`class_session_id`) references `class_sessions` (`id`) on delete restrict;

alter table `attendance_windows` add constraint `attendance_windows_assigned_tutor_id_foreign` foreign key (`assigned_tutor_id`) references `tutors` (`id`) on delete restrict;

alter table `attendance_windows` add constraint `attendance_windows_assigned_tutor_user_id_foreign` foreign key (`assigned_tutor_user_id`) references `users` (`id`) on delete restrict;

alter table `attendance_windows` add constraint `attendance_windows_opened_by_user_id_foreign` foreign key (`opened_by_user_id`) references `users` (`id`) on delete restrict;

alter table `attendance_windows` add constraint `attendance_windows_closed_by_user_id_foreign` foreign key (`closed_by_user_id`) references `users` (`id`) on delete restrict;

alter table `attendance_windows` add unique `m2_windows_id_session_unique`(`id`,
  `class_session_id`);

alter table `attendance_windows` add index `m2_windows_expiry_index`(`state`,
  `scheduled_ends_at`);

alter table `attendance_windows` add unique `attendance_windows_class_session_id_unique`(`class_session_id`);

create table `attendance_records` (`id` bigint unsigned not null auto_increment primary key,
  `attendance_window_id` bigint unsigned not null,
  `class_session_id` bigint unsigned not null,
  `student_id` bigint unsigned not null,
  `student_group_id` bigint unsigned not null,
  `academic_group_id` bigint unsigned not null,
  `faculty_id` bigint unsigned not null,
  `academic_snapshot` json not null,
  `outcome` enum('present', 'late', 'absent', 'excused') null,
  `verification_status` enum('pending', 'verified') not null default 'pending',
  `recording_method` enum('qr', 'pin', 'manual', 'automatic', 'leave') null,
  `checked_in_at` datetime null,
  `recorded_by_user_id` bigint unsigned null,
  `recorded_at` datetime null,
  `verified_by_user_id` bigint unsigned null,
  `verified_at` datetime null,
  `leave_request_id` bigint unsigned null,
  `version` int unsigned not null default '1',
  `created_at` timestamp null,
  `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `attendance_records` add constraint `attendance_records_class_session_id_foreign` foreign key (`class_session_id`) references `class_sessions` (`id`) on delete restrict;

alter table `attendance_records` add constraint `m2_records_window_session_fk` foreign key (`attendance_window_id`,
  `class_session_id`) references `attendance_windows` (`id`,
  `class_session_id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_student_id_foreign` foreign key (`student_id`) references `students` (`id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_student_group_id_foreign` foreign key (`student_group_id`) references `student_group` (`id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_academic_group_id_foreign` foreign key (`academic_group_id`) references `academic_groups` (`id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_faculty_id_foreign` foreign key (`faculty_id`) references `faculties` (`id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_recorded_by_user_id_foreign` foreign key (`recorded_by_user_id`) references `users` (`id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_verified_by_user_id_foreign` foreign key (`verified_by_user_id`) references `users` (`id`) on delete restrict;

alter table `attendance_records` add constraint `attendance_records_leave_request_id_foreign` foreign key (`leave_request_id`) references `leave_requests` (`id`) on delete restrict;

alter table `attendance_records` add unique `m2_student_session_unique`(`student_id`,
  `class_session_id`);

alter table `attendance_records` add unique `m2_records_id_window_unique`(`id`,
  `attendance_window_id`);

alter table `attendance_records` add index `m2_records_roster_index`(`attendance_window_id`,
  `outcome`,
  `verification_status`);

alter table `attendance_records` add index `m2_records_history_index`(`student_id`,
  `created_at`);

create table `attendance_record_changes` (`id` bigint unsigned not null auto_increment primary key,
  `event_id` char(36) not null,
  `attendance_window_id` bigint unsigned not null,
  `attendance_record_id` bigint unsigned null,
  `operation_id` char(36) not null,
  `event_type` varchar(80) not null,
  `actor_user_id` bigint unsigned null,
  `actor_type` enum('human', 'system') not null,
  `before_values` json null,
  `after_values` json not null,
  `reason` text null,
  `leave_request_id` bigint unsigned null,
  `occurred_at` datetime not null,
  `audit_delivery_status` enum('pending', 'delivered', 'failed') not null default 'pending',
  `audit_log_id` bigint unsigned null,
  `attempts` int unsigned not null default '0',
  `next_attempt_at` datetime null,
  `delivery_error` varchar(500) null,
  `created_at` timestamp null,
  `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `attendance_record_changes` add constraint `attendance_record_changes_attendance_window_id_foreign` foreign key (`attendance_window_id`) references `attendance_windows` (`id`) on delete restrict;

alter table `attendance_record_changes` add constraint `m2_changes_record_window_fk` foreign key (`attendance_record_id`,
  `attendance_window_id`) references `attendance_records` (`id`,
  `attendance_window_id`) on delete restrict;

alter table `attendance_record_changes` add constraint `attendance_record_changes_actor_user_id_foreign` foreign key (`actor_user_id`) references `users` (`id`) on delete restrict;

alter table `attendance_record_changes` add constraint `attendance_record_changes_leave_request_id_foreign` foreign key (`leave_request_id`) references `leave_requests` (`id`) on delete restrict;

alter table `attendance_record_changes` add index `m2_changes_delivery_index`(`audit_delivery_status`,
  `next_attempt_at`);

alter table `attendance_record_changes` add unique `attendance_record_changes_event_id_unique`(`event_id`);

alter table `attendance_record_changes` add index `attendance_record_changes_operation_id_index`(`operation_id`);

alter table `attendance_record_changes` add index `attendance_record_changes_audit_log_id_index`(`audit_log_id`);
