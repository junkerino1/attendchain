# AttendChain Modules 4 & 5 — Backend Implementation Guide & API Reference

## Current status — 20 November 2026

**Module 4 and 5: the requested independent fixes are implemented and tested with controlled data.** The sections below are historical implementation notes and contain outdated statements about the schema, demo tokens, integration behavior, and previous test runs.

- The analytics, parent portal, notification, and strategy/sanitizer tests use the current API envelope and database-backed test credentials. Coverage includes access boundaries, policy validation, demo/unavailable/empty states, CSV export, tutor scoping, alert cooldown, and fake-mail failure and retry.
- Late-only warnings now describe late arrivals without claiming that attendance is below the threshold. Failed parent-only deliveries do not start a cooldown.
- The frontend recognizes both current and legacy attendance notification types. A backend notification error shows an unavailable state rather than local sample notifications. Direct parent messaging is explicitly unavailable until a real messaging service exists.
- The selected Module 4/5 tests passed (18 tests, 169 assertions) with SQLite, a test-only JWT secret, fake HTTP attendance responses and fake mail. The frontend production build passed. No real email was sent. Browser testing and live end-to-end service integration were not performed.
- The full group integration, live SES delivery, MySQL verification and group SQL export remain separate and have not been verified. Live SES testing was not requested.


---

**Author:** Chaw Chun Jia (Student ID: `2509815`)  
**Course:** BMIT3173 Integrative Programming (TAR UMT)  
**Repository / Branch:** `attendchain-v1` (branch `cj`)  
**Frontend Separation:** The standalone React + TypeScript + Vite SPA frontend lives in `IP-frontend` (port `3000`). In accordance with project separation, no frontend portal views were added to `attendchain-v1`; only the RESTful API backend, design patterns, database migrations/models, AWS SES email Mailable template, integration gateways, CORS configuration, and automated test suite live in `attendchain-v1`.

---

## 1. Executive Summary

Because teammate modules (**Module 1 APIs**, **Module 2 Attendance**, **Module 3 Leave & Class Replacement**, **Module 6 Blockchain Audit**, and **Module 7 User/Auth/Parent Linking**) are not yet implemented in `attendchain-v1`, Modules 4 and 5 were engineered behind **interface-driven Composite Gateways** (`App\Contracts\Integration\*` + `App\Services\Integration\*`) and **clean database boundaries**:

- **Live today via Eloquent ORM:** Module 1's 21 academic structure tables (`faculties`, `programmes`, `cohorts`, `academic_terms`, `academic_groups`, `students`, `student_group`, `courses`, `course_offerings`, `teachers`, `venues`, `classes`, `class_groups`, `timetables`, `timetable_slots`, `class_sessions`) are queried directly via Eloquent ORM, alongside Modules 4 & 5's three owned tables (`analytics_alert_policies`, `notifications`, `low_attendance_alert_logs`).
- **Decoupled from missing teammate tables/modules:** Teammate tables (`attendance_records`, `leave_requests`, `class_replacement_requests`, `parent_student_links`, `users.role`) were **not** modified or fabricated so branch `cj` merges cleanly without schema conflicts. Every external dependency reads through gateway contracts that support **live HTTP API consumption (`AttendChainApiProxy`)** when teammate services are enabled, falling back cleanly to deterministic demo metrics/mappings when offline.
- **No frontend bloat:** Unneeded Blade UI files are absent; `config/cors.php` is configured for cross-origin requests from `http://localhost:3000`, `http://127.0.0.1:3000`, `http://localhost:5173`, and `http://127.0.0.1:5173`.

---

## 2. Part A — What Has Been Implemented

### 2.1 Environment & Packages Installed
- Composer dependencies installed (`composer install` -> `vendor/autoload.php`).
- AWS SDK installed (`aws/aws-sdk-php` `^3.403`, resolved `3.403.5` in `composer.json` / `composer.lock`) for Laravel's AWS SES mail transport.
- Application bootstrap (`bootstrap/app.php`) updated to load `routes/api.php` and register middleware aliases `attendchain.api` (`AuthenticateAttendChainApi`) and `attendchain.role` (`EnsureAttendChainRole`).
- Container bindings and policies registered in `app/Providers/AppServiceProvider.php`:
  - `AcademicStructureGatewayInterface` -> `EloquentAcademicStructureGateway`
  - `AttendanceDataGatewayInterface` -> `CompositeAttendanceDataGateway`
  - `LeaveDataGatewayInterface` -> `CompositeLeaveDataGateway`
  - `UserAccessGatewayInterface` -> `CompositeUserAccessGateway`
  - `AnalyticsContext` -> registered with all 3 concrete strategies (`TurnUpRateStrategy`, `LowAttendanceRiskStrategy`, `LeaveReplacementTrendStrategy`)
  - `Gate::policy(...)` mappings for `Student` -> `ParentStudentPolicy`, `NotificationRecord` -> `NotificationPolicy`, `AnalyticsAlertPolicy` -> `AnalyticsPolicy`
- Configuration files:
  - `config/attendchain.php`: default analytics policy values (`80.00%`, late threshold `3`, cooldown `7` days), mail configuration (`ATTENDCHAIN_MAIL_MAILER`, from address/name), integration HTTP proxy settings (`mode`, `internal_api_token`, timeouts, retries, module URLs/endpoints), and temporary `demo_auth` mappings (roles, parent-student links, static bearer tokens).
  - `config/cors.php`: CORS rules on `api/*` and `sanctum/csrf-cookie` exposing `Content-Disposition` for CSV downloads from `IP-frontend`.
  - `phpunit.xml`: uncommented in-memory SQLite (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) with `MAIL_MAILER=array`.

### 2.2 Database Migrations (3 New Tables Owned by Modules 4 & 5)
All 27 migrations (24 base/Module 1 + 3 Module 4/5) ran cleanly via `php artisan migrate:fresh`:

1. **`analytics_alert_policies`** (`database/migrations/2026_11_13_000101_create_analytics_alert_policies_table.php`)
   - `id` (PK), `academic_term_id` (nullable FK -> `academic_terms.id`, `nullOnDelete`), `min_attendance_percentage` (`decimal(5,2)`, default `80.00`), `late_warning_threshold` (`unsignedSmallInteger`, default `3`), `alert_cooldown_days` (`unsignedSmallInteger`, default `7`), `is_active` (`boolean`, default `true`), `timestamps`.
   - Indexes: unique `analytics_alert_policies_term_unique` on `academic_term_id`; index `analytics_alert_policies_active_term_idx` on `['is_active', 'academic_term_id']`.

2. **`notifications`** (`database/migrations/2026_11_13_000102_create_notifications_table.php`)
   - `id` (PK), `recipient_user_id` (FK -> `users.id`, `cascadeOnDelete`), `student_id` (nullable FK -> `students.id`, `nullOnDelete`), `course_offering_id` (nullable FK -> `course_offerings.id`, `nullOnDelete`).
   - Deferred teammate columns (unsigned bigints without FK constraints until Module 3 merges): `leave_request_id`, `class_replacement_request_id` (both indexed).
   - `event_type` enum (`enrollment`, `low_attendance`, `leave_decision`, `replacement_decision`, `login_alert`), `channel` enum (`email_ses`, `in_app`, `both`, default `both`), `recipient_email` (`string(255)`), `subject` (`string(255)`), `message` (`text`), `metadata` (`json` nullable), `status` enum (`pending`, `sent`, `failed`, default `pending`), `ses_message_id` (`string(255)` nullable), `error_message` (`text` nullable), `sent_at` (`timestamp` nullable), `read_at` (`timestamp` nullable), `timestamps`.
   - Indexes: `notifications_recipient_read_idx`, `notifications_event_status_idx`, `notifications_student_created_idx`.

3. **`low_attendance_alert_logs`** (`database/migrations/2026_11_13_000103_create_low_attendance_alert_logs_table.php`)
   - `id` (PK), `student_id` (FK -> `students.id`, `cascadeOnDelete`), `course_offering_id` (FK -> `course_offerings.id`, `cascadeOnDelete`), `academic_term_id` (FK -> `academic_terms.id`, `cascadeOnDelete`), `notification_id` (nullable FK -> `notifications.id`, `nullOnDelete`), `attendance_percentage` (`decimal(5,2)`), `late_count` (`unsignedSmallInteger`, default `0`), `absent_count` (`unsignedSmallInteger`, default `0`), `triggered_at` (`timestamp`), `timestamps`.
   - Deduplication index `low_att_dedup_idx` on `['student_id', 'course_offering_id', 'academic_term_id', 'triggered_at']`.

### 2.3 Eloquent ORM Models & Scopes
- **`App\Models\AnalyticsAlertPolicy`** (`app/Models/AnalyticsAlertPolicy.php`)
  - Relationships: `academicTerm(): BelongsTo`.
  - Scopes: `scopeActive`, `scopeForTerm`.
  - Helper: `resolveEffectivePolicy(?int $academicTermId = null)` — resolves term-specific active policy first, then global (`academic_term_id IS NULL`) active policy, then `config/attendchain.php` fallback (`80.00%`, `3` late warnings, `7` cooldown days).
- **`App\Models\NotificationRecord`** (`app/Models/NotificationRecord.php`, `$table = 'notifications'`)
  - Constants: `EVENT_ENROLLMENT`, `EVENT_LOW_ATTENDANCE`, `EVENT_LEAVE_DECISION`, `EVENT_REPLACEMENT_DECISION`, `EVENT_LOGIN_ALERT`, `CHANNEL_EMAIL_SES`, `CHANNEL_IN_APP`, `CHANNEL_BOTH`, `STATUS_PENDING`, `STATUS_SENT`, `STATUS_FAILED`.
  - Relationships: `recipient(): BelongsTo`, `student(): BelongsTo`, `courseOffering(): BelongsTo`, `lowAttendanceAlertLogs(): HasMany`.
  - Scopes & helpers: `scopeForRecipient`, `scopeUnread`, `scopeOfEventType`, `scopeWithStatus`, `isRead()`.
- **`App\Models\LowAttendanceAlertLog`** (`app/Models/LowAttendanceAlertLog.php`)
  - Relationships: `student()`, `courseOffering()`, `academicTerm()`, `notification()`.
  - Scope: `scopeWithinCooldown($studentId, $courseOfferingId, $academicTermId, $cooldownDays)` filtering `triggered_at >= now()->subDays($cooldownDays)`.

### 2.4 Design Patterns (BMIT3173 Rubric — 25%)
1. **Strategy Pattern (Module 4 — Analytics Engine)**
   - **Contract:** `App\Contracts\Analytics\AnalyticsReportStrategy` (`identifier()`, `title()`, `calculate(AnalyticsFilter $filter): AnalyticsReportResult`).
   - **DTOs:** `App\DTOs\AnalyticsFilter` (`fromArray`, `toArray`, clamped `limit` 1..500) and `App\DTOs\AnalyticsReportResult` (`strategy`, `title`, `summary`, `rows`, `chart_data`, `data_sources`, `generated_at`).
   - **Context:** `App\Services\Analytics\AnalyticsContext` (`app/Services/Analytics/Strategies/*` for concrete strategies) — stores keyed strategies, supports runtime switching via `useStrategy(string $identifier)` / `setStrategy(...)`, single execution (`execute`), batch execution (`executeAll`), and throws `InvalidArgumentException` for unknown strategy keys.
   - **Concrete Strategies:**
     - `TurnUpRateStrategy` (`identifier: 'turn_up'`): groups enrollment + attendance summaries by `class_id`, computes `turn_up_rate = ((present + late + excused) / total) * 100` and `punctuality_rate = (present / total) * 100`, sorts ascending by turn-up rate, builds summary totals & Chart.js-ready dataset.
     - `LowAttendanceRiskStrategy` (`identifier: 'low_attendance'`): resolves effective policy (or `$filter->thresholdOverride`), groups by `student_id:course_offering_id`, classifies risk levels (`critical` `< 70%`, `at_risk` `< threshold`, `late_warning` `late >= lateThreshold`, else `compliant`), attaches active cooldown state from `LowAttendanceAlertLog`, returns only at-risk rows sorted lowest attendance first + 4-bucket distribution chart data.
     - `LeaveReplacementTrendStrategy` (`identifier: 'leave_trends'`): consumes `LeaveDataGatewayInterface::getLeaveAndReplacementTrends($filter)` returning overall leave/replacement summaries, monthly series (`labels`, `leave_requests`, `replacements`), and per-course breakdown rows.

2. **Observer Pattern (Module 5 — Event-Driven Notification Pipeline)**
   - **Contracts, Event & Subject:** `App\Contracts\Notifications\AcademicEventSubjectInterface`, `AcademicEventObserverInterface`, `App\Events\AcademicEvent` (carries `eventType`, `recipientUserId`, `recipientEmail`, `recipientName`, `subject`, `message`, `channel`, optional foreign IDs + `metadata`, mutable `$notificationRecord` reference), and `App\Observers\AcademicEventSubject` (`attach`, `detach`, `notify`).
   - **Attached Observers (executed sequentially in `NotificationDispatchService::dispatchToUser`):**
     1. `NotificationPersistenceObserver`: sanitizes email/subject/body/metadata via `NotificationSanitizer`, inserts `NotificationRecord` (`status = 'sent'` immediately if `channel === 'in_app'`, else `'pending'`), and attaches `$event->notificationRecord`.
     2. `AwsSesEmailObserver`: skips when `channel === 'in_app'`; sends `AttendChainAlertMail` via `Mail::mailer(config('attendchain.mail.mailer'))`; records `status = 'sent'`, `ses_message_id`, and `sent_at` on success, or catches `Throwable`, logs error, and persists `status = 'failed'` + truncated `error_message` on failure.
     3. `LowAttendanceCooldownObserver`: when `eventType === 'low_attendance'`, all three IDs (`student_id`, `course_offering_id`, `academic_term_id`) are present, and notification did not fail, persists a `LowAttendanceAlertLog` timestamp entry via Eloquent ORM.

### 2.5 Secure Coding Controls (BMIT3173 Rubric — 20%)
1. **Authentication & Role-Based Access Control (RBAC):**
   - `AuthenticateAttendChainApi` (`app/Http/Middleware/AuthenticateAttendChainApi.php`): inspects `Authorization: Bearer <token>` first on every request (preventing stale user leakage across requests), validates internal service tokens in `hash_equals(...)` constant time when route uses `allow_internal_service` mode, resolves user tokens via `UserAccessGatewayInterface::resolveUserByBearerToken`, and falls back to `Auth::check()` if no bearer token is passed; returns `401` otherwise.
   - `EnsureAttendChainRole` (`app/Http/Middleware/EnsureAttendChainRole.php`): checks resolved role (via `UserAccessGatewayInterface::resolveRole`) against route-allowed roles (`faculty_admin`, `tutor`, `parent`, `internal_service`); returns `403` on privilege mismatch.
   - `AnalyticsPolicy` (`app/Policies/AnalyticsPolicy.php`): `viewOverview` allows `faculty_admin` and `tutor`; `managePolicies` and `triggerAlerts` strictly allow `faculty_admin` only.
2. **Broken Object-Level Authorization (BOLA / IDOR) Defense:**
   - `ParentStudentPolicy` (`app/Policies/ParentStudentPolicy.php`): `viewPortal` checks `role === 'parent'`; `viewChild` verifies both `role === 'parent'` AND `isParentLinkedToStudent($user, $student->id)` before returning any student attendance/schedule/alert data (`403` otherwise).
   - `NotificationPolicy` (`app/Policies/NotificationPolicy.php`): `markRead` allows ONLY `(int) $notification->recipient_user_id === (int) $user->id` (`403` otherwise); `retry` allows ONLY `faculty_admin`.
3. **Input Validation, XSS, SMTP/SES Header Injection & CSV Formula Injection Defense:**
   - Dedicated `FormRequest` validators: `AnalyticsFilterRequest`, `UpdateAlertPolicyRequest`, `TriggerLowAttendanceAlertRequest`, `DispatchNotificationRequest`, `NotificationIndexRequest` (strict `in:`, `exists:`, numeric ranges, `date`, `after_or_equal`).
   - `NotificationSanitizer` (`app/Services/Notifications/NotificationSanitizer.php`): strips `\r`, `\n`, control chars `\x00-\x1F\x7F` in headers (`sanitizeHeader`), strips HTML tags + control chars in body (`sanitizeBody`), and sanitizes metadata keys (`[^a-zA-Z0-9_.-]`) dropping nested non-scalar structures (`sanitizeMetadata`).
   - `AttendChainAlertMail` (`app/Mail/AttendChainAlertMail.php`) + Blade template (`resources/views/emails/attendchain_alert.blade.php`): re-sanitizes subject in `envelope()` and renders variables using Blade escaped `{{ ... }}` output.
   - `AnalyticsApiController@exportCsv`: prefixes cells starting with `=`, `+`, `-`, `@`, `\t`, `\r` with `'` to prevent Excel formula injection.

### 2.6 Bidirectional Web Services & Gateways (BMIT3173 Rubric — 20%)
- **Web Service Consumption (`AttendChainApiProxy` + Composite Gateways):**
  - `app/Services/Integration/AttendChainApiProxy.php`: centralized HTTP client using `Illuminate\Support\Facades\Http`, sending `Authorization: Bearer <ATTENDCHAIN_INTERNAL_API_TOKEN>`, JSON headers, configurable timeout (`5s`) and retry (`2` attempts, `100ms` delay).
  - Controlled via `ATTENDCHAIN_INTEGRATION_MODE` (`auto` | `http` | `stub`) and per-module `ATTENDCHAIN_MODULE{1,2,3,7}_HTTP_ENABLED` toggles.
  - Gateways: `EloquentAcademicStructureGateway`, `CompositeAttendanceDataGateway`, `CompositeLeaveDataGateway`, `CompositeUserAccessGateway`.
- **Web Service Exposure:** 16 REST endpoints exposed under `/api/*` with standardized JSON responses via `AlertPolicyResource`, `NotificationResource`, and JSON envelopes (`status: 'ok'`).

### 2.7 Seeder & Verified Automated Test Coverage
- **Idempotent Seeder (`database/seeders/AttendChainModule4And5Seeder.php`):** verified by running twice consecutively after `migrate:fresh`. Seeds:
  - Demo Users (password `'password'`): `admin@tarc.edu.my`, `parent.lim@tarc.edu.my`, `parent.tan@tarc.edu.my`, `tutor.ong@tarc.edu.my`, `student.wei@tarc.edu.my`, `student.hui@tarc.edu.my`, `student.tan@tarc.edu.my`.
  - Academic Structure: Faculty `FOCS`, Programme `RSD`, Cohort `202506`, Level Y2S1, Term `2026-10`, Academic Group `202506-G1`, Students `25WMR09801` (Lim Jia Wei), `25WMR09802` (Lim Jia Hui), `25WMR09803` (Tan Zhi Hao), `25WMR09804` (Wong Kar Yan), Courses `BMIT3173` & `BMCS2013`, Teacher `Mr. Ong Wei Ming`, Venues `CYBERLAB-1` & `DK1`, Classes `P1` & `L1`, Timetable v1, 20 `ClassSession` records (8 completed + 2 scheduled per slot).
  - Default Policy (`2026-10`: `80.00%`, late `3`, cooldown `7` days) + 3 initial `NotificationRecord` rows.
  - Static demo bearer tokens in `config/attendchain.php`: `demo-admin-token`, `demo-tutor-ong-token`, `demo-parent-lim-token`, `demo-parent-tan-token`, `demo-student-wei-token`.
- **Test Results (`php artisan test`):** **15 passed (140 assertions)** in `1.67s`, `0` failed, `0` skipped:
  - `Tests\Unit\AnalyticsStrategyAndSanitizerTest` (3 tests)
  - `Tests\Feature\Module4AnalyticsApiTest` (5 tests)
  - `Tests\Feature\Module5ParentPortalAndNotificationsApiTest` (5 tests — includes Parent BOLA/IDOR, Notification BOLA + `read-all`, internal webhook sanitization + SES retry, `Http::fake()` external module API consumption, and CORS preflight `http://localhost:3000`)
  - Existing `Tests\Unit\ExampleTest` (1 test) & `Tests\Feature\ExampleTest` (1 test)

---

## 3. Part B — Exhaustive Reference of Every API Endpoint (16 Routes)

> **Authentication Header for User Endpoints:** `Authorization: Bearer <token>` (or active Laravel session)  
> **Common Error Responses Across All Protected Endpoints:**
> - `401 Unauthorized` (`AuthenticateAttendChainApi`): missing Bearer token and no active session (`{"message": "Unauthenticated. Provide an active session or Bearer token."}`) OR unrecognized token (`{"message": "Invalid or expired API token."}`).
> - `403 Forbidden` (`EnsureAttendChainRole` / `Gate::authorize`): wrong role (`{"message": "Forbidden. Insufficient role privileges."}`) or failed Policy / BOLA check (`{"message": "This action is unauthorized."}`).
> - `422 Unprocessable Content` (`FormRequest`): Laravel validation failure (`{"message": "...", "errors": {...}}`).

---

### Module 4 — Academic Analytics & Policy Endpoints

#### 1. `GET /api/analytics/overview`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@overview`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)` (allows `faculty_admin`, `tutor`).
- **Query Validation (`AnalyticsFilterRequest`):**
  - `strategy`: `nullable|string|in:turn_up,low_attendance,leave_trends,all` (default `'all'`)
  - `academic_term_id`: `nullable|integer|exists:academic_terms,id`
  - `faculty_id`: `nullable|integer|exists:faculties,id`
  - `course_offering_id`: `nullable|integer|exists:course_offerings,id`
  - `date_from`: `nullable|date`
  - `date_to`: `nullable|date|after_or_equal:date_from`
  - `threshold`: `nullable|numeric|min:0|max:100`
  - `limit`: `nullable|integer|min:1|max:500` (default `100`)
- **Detailed Execution Logic:**
  1. Converts validated query params into immutable `AnalyticsFilter` DTO (`AnalyticsFilter::fromArray`).
  2. Calls `AnalyticsReportService::buildOverview($filter, $strategy)`:
     - Resolves active threshold policy via `AnalyticsAlertPolicy::resolveEffectivePolicy($filter->academicTermId)`.
     - If `strategy === 'all'`, runs `AnalyticsContext::executeAll($filter)` executing all 3 strategies (`turn_up`, `low_attendance`, `leave_trends`); otherwise runs only `useStrategy($strategy)->execute($filter)`.
     - Aggregates notification delivery KPIs directly from Eloquent (`NotificationRecord::count()`, `withStatus('sent')->count()`, `withStatus('failed')->count()`, `ofEventType('low_attendance')->withStatus('sent')->count()`).
  3. Returns `{ status: 'ok', data: { filter, active_policy, reports, notification_stats } }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-admin-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/analytics/overview?strategy=all"
  ```

---

#### 2. `GET /api/analytics/filters`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@filters`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)`
- **Validation:** None (no query parameters required).
- **Detailed Execution Logic:**
  1. Calls `AnalyticsReportService::getFilterOptions()` -> delegates to `EloquentAcademicStructureGateway::getFilterOptions()`.
  2. Queries Eloquent models:
     - `AcademicTerm` ordered descending by `start_date` (`id, code, start_date, end_date`)
     - `Faculty` ordered by `code` (`id, code, name`)
     - `CourseOffering` eager-loading `course:id,code,name` & `academicTerm:id,code`, ordered by `offering_code`.
  3. Returns `{ status: 'ok', data: { terms, faculties, course_offerings } }` to populate frontend filter dropdowns.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-tutor-ong-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/analytics/filters"
  ```

---

#### 3. `GET /api/analytics/turn-up-rates`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@turnUpRates`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)`
- **Query Validation:** `AnalyticsFilterRequest` rules (same filter fields as `/overview`).
- **Detailed Execution Logic:**
  1. Switches Strategy Pattern context to `'turn_up'` (`TurnUpRateStrategy`).
  2. Fetches student-class enrollments via `EloquentAcademicStructureGateway::getEnrollmentRows($filter)` (traverses `TeachingClass` -> `CourseOffering` / `AcademicTerm` / `Teacher` / `AcademicGroup` -> `Student` + `TimetableSlot` + `ClassSession` excluding `archived` timetables and `cancelled` sessions, filtered by term, course offering, faculty, and `session_date` window).
  3. Passes enrollment rows into `CompositeAttendanceDataGateway::getAttendanceSummaries($filter, $enrollmentRows)` (consumes Module 2 HTTP API `/api/attendance/analytics-summary` when enabled, otherwise maps deterministic attendance counts onto real Module 1 sessions).
  4. Groups records by `class_id`, sums `total_sessions`, `present`, `late`, `absent`, `excused`, calculates `turn_up_rate` and `punctuality_rate`, sorts ascending by turn-up rate, slices to `$filter->limit`, and builds `summary`, `rows`, `chart_data`, `data_sources`.
  5. Returns `200 OK` `{ status: 'ok', data: <AnalyticsReportResult> }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-admin-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/analytics/turn-up-rates?limit=50"
  ```

---

#### 4. `GET /api/analytics/low-attendance`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@lowAttendance`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)`
- **Query Validation:** `AnalyticsFilterRequest` (`threshold` overrides saved policy percentage for "what-if" simulation).
- **Detailed Execution Logic:**
  1. Switches Strategy Pattern context to `'low_attendance'` (`LowAttendanceRiskStrategy`).
  2. Resolves policy via `AnalyticsAlertPolicy::resolveEffectivePolicy($filter->academicTermId)` and sets effective threshold (`$filter->thresholdOverride ?? $policy['min_attendance_percentage']`), late threshold, and cooldown days.
  3. Pulls enrollments + attendance summaries and groups by `student_id:course_offering_id`.
  4. Flags `is_low_attendance = percentage < minAttendancePct`, `is_late_concern = late >= lateThreshold`, `is_at_risk = is_low_attendance || is_late_concern`. Assigns `risk_level` (`critical` `< 70%`, `at_risk`, `late_warning`, `compliant`).
  5. For each student/course/term tuple, queries `LowAttendanceAlertLog::withinCooldown(...)` to include `cooldown_active` boolean and `last_alerted_at`.
  6. Filters strictly to `is_at_risk === true` sorted lowest attendance first, calculates summary counts (`compliance_rate`, `below_threshold_count`, `late_warning_count`) and 4-tier `buckets` chart series (`critical_under_70`, `at_risk_70_to_threshold`, `watchlist_threshold_to_90`, `healthy_90_plus`).
  7. Returns `200 OK` `{ status: 'ok', data: <AnalyticsReportResult> }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-admin-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/analytics/low-attendance?threshold=80"
  ```

---

#### 5. `GET /api/analytics/leave-replacement-trends`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@leaveReplacementTrends`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)`
- **Query Validation:** `AnalyticsFilterRequest` rules.
- **Detailed Execution Logic:**
  1. Switches Strategy Pattern context to `'leave_trends'` (`LeaveReplacementTrendStrategy`).
  2. Calls `CompositeLeaveDataGateway::getLeaveAndReplacementTrends($filter)`:
     - When Module 3 HTTP integration is enabled, calls `GET /api/leaves/analytics-trends` via `AttendChainApiProxy` and tags `source = 'module3_api'`.
     - Otherwise queries active `CourseOffering` Eloquent records filtered by `academicTermId`/`courseOfferingId` and synthesizes deterministic per-course leave (`total`, `approved`, `rejected`, `pending`) and class-replacement counts (`source = 'stub_fixture'`).
  3. Formats `summary` (`leave`, `replacement`), `rows` (limited to `$filter->limit`), and `chart_data` (`labels`, `leave_requests`, `replacements`).
  4. Returns `200 OK` `{ status: 'ok', data: <AnalyticsReportResult> }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-tutor-ong-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/analytics/leave-replacement-trends"
  ```

---

#### 6. `GET /api/analytics/export`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@exportCsv`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)`
- **Query Validation:** `AnalyticsFilterRequest` (`strategy` defaults to `'low_attendance'`; `'all'` coerces to `'low_attendance'` inside `prepareCsvExport`).
- **Detailed Execution Logic:**
  1. Runs the selected strategy via `AnalyticsReportService::prepareCsvExport($filter, $strategy)` to flatten row keys as CSV headers and scalar/JSON-encoded values as rows.
  2. Streams `text/csv; charset=UTF-8` with filename `attendchain_{strategy}_{Ymd_His}.csv` (`Content-Disposition` exposed in CORS).
  3. **Security mitigation:** Every string cell starting with `=`, `+`, `-`, `@`, `\t`, or `\r` is prefixed with `'` prior to `fputcsv()` to prevent spreadsheet formula injection.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-admin-token" \
    "http://127.0.0.1:8000/api/analytics/export?strategy=low_attendance" -o report.csv
  ```

---

#### 7. `GET /api/analytics/policies`
- **Controller:** `App\Http\Controllers\Api\AlertPolicyApiController@index`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin,tutor`
- **Authorization:** `Gate::authorize('viewOverview', AnalyticsAlertPolicy::class)`
- **Validation:** None.
- **Detailed Execution Logic:**
  1. Queries all `AnalyticsAlertPolicy` rows eager-loading `academicTerm:id,code`, ordered by `academic_term_id`.
  2. Resolves global active defaults via `AnalyticsAlertPolicy::resolveEffectivePolicy(null)`.
  3. Transforms rows through `AlertPolicyResource::collection($policies)`.
  4. Returns `{ status: 'ok', effective_global_policy, data: [...] }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-tutor-ong-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/analytics/policies"
  ```

---

#### 8. `PUT /api/analytics/policies`
- **Controller:** `App\Http\Controllers\Api\AlertPolicyApiController@upsert`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin` (Tutors/Students/Parents blocked with `403`).
- **Authorization:** `Gate::authorize('managePolicies', AnalyticsAlertPolicy::class)`
- **Body Validation (`UpdateAlertPolicyRequest`):**
  - `academic_term_id`: `nullable|integer|exists:academic_terms,id` (`null` updates global default policy)
  - `min_attendance_percentage`: `required|numeric|min:1|max:100`
  - `late_warning_threshold`: `required|integer|min:1|max:50`
  - `alert_cooldown_days`: `required|integer|min:0|max:90`
  - `is_active`: `sometimes|boolean` (defaults to `true`)
- **Detailed Execution Logic:**
  1. Calls `AnalyticsAlertPolicy::query()->updateOrCreate(['academic_term_id' => $termId], [...])`.
  2. Eager-loads `academicTerm:id,code`.
  3. Returns `200 OK` `{ status: 'ok', data: <AlertPolicyResource> }`.
- **Example `curl`:**
  ```bash
  curl -X PUT -H "Authorization: Bearer demo-admin-token" -H "Content-Type: application/json" -H "Accept: application/json" \
    -d '{"academic_term_id":1,"min_attendance_percentage":80,"late_warning_threshold":3,"alert_cooldown_days":7,"is_active":true}' \
    "http://127.0.0.1:8000/api/analytics/policies"
  ```

---

#### 9. `POST /api/analytics/low-attendance/notify`
- **Controller:** `App\Http\Controllers\Api\AnalyticsApiController@notifyLowAttendance`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin` (Faculty Admin only).
- **Authorization:** `Gate::authorize('triggerAlerts', AnalyticsAlertPolicy::class)`
- **Body Validation (`TriggerLowAttendanceAlertRequest`):**
  - `student_id`: `nullable|integer|exists:students,id`
  - `course_offering_id`: `nullable|integer|exists:course_offerings,id`
  - `academic_term_id`: `nullable|integer|exists:academic_terms,id`
  - `force`: `sometimes|boolean` (default `false`; when `true`, bypasses cooldown throttle)
- **Detailed Execution Logic:**
  1. Executes `LowAttendanceRiskStrategy` with `limit = 500`, optionally narrowing to `student_id` / `course_offering_id`.
  2. For each at-risk `Student` + `CourseOffering`, invokes `NotificationDispatchService::dispatchLowAttendanceAlert(...)`:
     - Resolves active `alert_cooldown_days` for that term.
     - Unless `$force === true`, checks `LowAttendanceAlertLog::withinCooldown(...)`; if found, skips dispatching and increments `skipped_cooldown`.
     - If eligible: formats warning subject/message/metadata and triggers the Observer chain (`NotificationPersistenceObserver` -> `AwsSesEmailObserver` -> `LowAttendanceCooldownObserver`) for BOTH the student (if `student.user !== null`) AND every linked parent from `UserAccessGatewayInterface::getLinkedParentsForStudent($student)`. (If student has no linked `user_id`, explicitly records `LowAttendanceAlertLog` once at least one parent notification is created.)
  3. Returns **`201 Created`** if `notifications_created > 0`, otherwise **`200 OK`**, with `{ status: 'ok', data: { evaluated_at_risk, notifications_created, skipped_cooldown, details } }`.
- **Example `curl`:**
  ```bash
  curl -X POST -H "Authorization: Bearer demo-admin-token" -H "Content-Type: application/json" -H "Accept: application/json" \
    -d '{"academic_term_id":1,"force":false}' \
    "http://127.0.0.1:8000/api/analytics/low-attendance/notify"
  ```

---

### Module 5 — Parent Portal Endpoints

#### 10. `GET /api/parent/students`
- **Controller:** `App\Http\Controllers\Api\ParentPortalApiController@students`
- **Middleware:** `attendchain.api`, `attendchain.role:parent` (Admins, Tutors, Students get `403`).
- **Authorization:** `Gate::authorize('viewPortal', Student::class)` (`ParentStudentPolicy@viewPortal`).
- **Validation:** None.
- **Detailed Execution Logic:**
  1. Resolves ONLY the student IDs explicitly linked to `$request->user()` via `UserAccessGatewayInterface::getLinkedStudentIds()` (calls Module 7 `/api/users/parent-links` when enabled, or reads `config('attendchain.demo_auth.parent_links')` mapped to `students.student_number`).
  2. Queries Eloquent `Student` with `cohort.programme.faculty` and `user:id,name,email` strictly filtered via `whereIn('id', $studentIds)` ordered by `student_number`.
  3. Returns `200 OK` `{ status: 'ok', data: [ { id, student_number, name, email, programme_code, faculty_code, intake_code } ] }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-parent-lim-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/parent/students"
  ```

---

#### 11. `GET /api/parent/students/{student}/overview`
- **Controller:** `App\Http\Controllers\Api\ParentPortalApiController@studentOverview`
- **Middleware:** `attendchain.api`, `attendchain.role:parent`
- **Authorization (Strict BOLA/IDOR Boundary):** `Gate::authorize('viewChild', $student)` (`ParentStudentPolicy@viewChild` verifies both `role === 'parent'` AND `isParentLinkedToStudent($user, $student->id)` -> returns `403` for any unlinked child ID!).
- **Path / Query Parameters:**
  - `{student}`: Eloquent route model binding to `students.id` (`404` if missing).
  - `academic_term_id` (optional query param integer).
- **Detailed Execution Logic:**
  1. `EloquentAcademicStructureGateway::getStudentScheduleOverview($student->id, $termId)` fetches profile, weekly timetable slots (excluding archived timetables), and scheduled/completed sessions.
  2. `CompositeAttendanceDataGateway::getStudentAttendanceDetail($student->id, $termId)` computes per-course present/late/absent/excused/percentage plus status on up to 10 recent sessions.
  3. `CompositeLeaveDataGateway::getStudentLeaveOverview($student->id, $termId)` pulls student leave quota & requests (Module 3 API or fixture).
  4. `AnalyticsAlertPolicy::resolveEffectivePolicy($termId)` resolves current threshold and computes `overall_attendance_percentage` + `is_below_threshold`.
  5. Queries `NotificationRecord` Eloquent rows scoped strictly to `forRecipient($parentUser->id)->where('student_id', $student->id)->latest()->limit(15)` and formats via `NotificationResource`.
  6. Returns `200 OK` `{ status: 'ok', data: { student, policy, overall_attendance_percentage, is_below_threshold, course_attendance, recent_sessions, weekly_timetable, leave_overview, recent_alerts, data_sources } }`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-parent-lim-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/parent/students/1/overview"
  ```

---

### Module 5 — Notification Management & Inter-Module Webhook Endpoints

#### 12. `GET /api/notifications`
- **Controller:** `App\Http\Controllers\Api\NotificationApiController@index`
- **Middleware:** `attendchain.api` (any authenticated role: `faculty_admin`, `tutor`, `parent`, `student`).
- **Query Validation (`NotificationIndexRequest`):**
  - `event_type`: `nullable|string|in:enrollment,low_attendance,leave_decision,replacement_decision,login_alert`
  - `status`: `nullable|string|in:pending,sent,failed`
  - `unread_only`: `nullable|boolean`
  - `per_page`: `nullable|integer|min:1|max:100` (default `20`)
  - `scope`: `nullable|string|in:mine,all` (default `'mine'`)
- **Detailed Execution Logic:**
  1. Eager-loads `student:id,student_number,name` & `courseOffering.course:id,code,name`, applies `ofEventType`, `withStatus`, and `latest()`.
  2. **Recipient isolation:** Unless BOTH `$scope === 'all'` AND `resolveRole($user) === 'faculty_admin'`, forces `->forRecipient($user->id)` so non-admins can never read another user's inbox even if passing `scope=all`.
  3. Applies `->unread()` when `unread_only` is truthy and paginates (`$perPage`).
  4. Returns paginated `NotificationResource::collection(...)` with `status: 'ok'`, `data`, `links`, and `meta`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-parent-lim-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/notifications?unread_only=1"
  ```

---

#### 13. `PATCH /api/notifications/{notification}/read`
- **Controller:** `App\Http\Controllers\Api\NotificationApiController@markRead`
- **Middleware:** `attendchain.api`
- **Authorization (Strict BOLA/IDOR):** `Gate::authorize('markRead', $notification)` (`NotificationPolicy@markRead` strictly requires `(int) $notification->recipient_user_id === (int) $user->id`, returning `403` otherwise).
- **Detailed Execution Logic:**
  1. If `$notification->read_at === null`, updates `read_at = now()` idempotently.
  2. Returns `200 OK` `{ status: 'ok', data: <NotificationResource> }` with updated `is_read: true` and ISO-8601 `read_at`.
- **Example `curl`:**
  ```bash
  curl -X PATCH -H "Authorization: Bearer demo-parent-lim-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/notifications/1/read"
  ```

---

#### 14. `POST /api/notifications/read-all`
- **Controller:** `App\Http\Controllers\Api\NotificationApiController@markAllRead`
- **Middleware:** `attendchain.api`
- **Validation:** None.
- **Detailed Execution Logic:**
  1. Executes scoped bulk update `NotificationRecord::query()->forRecipient($request->user()->id)->unread()->update(['read_at' => now()])` — affects strictly the caller's own unread notifications.
  2. Returns `200 OK` `{ status: 'ok', data: { updated_count } }`.
- **Example `curl`:**
  ```bash
  curl -X POST -H "Authorization: Bearer demo-parent-lim-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/notifications/read-all"
  ```

---

#### 15. `POST /api/notifications/dispatch`
- **Controller:** `App\Http\Controllers\Api\NotificationApiController@dispatch`
- **Middleware:** `attendchain.api:allow_internal_service`, `attendchain.role:faculty_admin,internal_service` (Intended as the central webhook for Modules 1, 2, 3, and 7 + Faculty Admin alerts; blocks parents/students/tutors with `403`).
- **Body Validation (`DispatchNotificationRequest`):**
  - `recipient_user_id`: `required|integer|exists:users,id`
  - `event_type`: `required|string|in:enrollment,low_attendance,leave_decision,replacement_decision,login_alert`
  - `channel`: `nullable|string|in:email_ses,in_app,both` (default `'both'`)
  - `subject`: `required|string|max:255`
  - `message`: `required|string|max:5000`
  - `student_id`: `nullable|integer|exists:students,id`
  - `course_offering_id`: `nullable|integer|exists:course_offerings,id`
  - `academic_term_id`: `nullable|integer|exists:academic_terms,id`
  - `leave_request_id`: `nullable|integer|min:1`
  - `class_replacement_request_id`: `nullable|integer|min:1`
  - `metadata`: `nullable|array`
- **Detailed Execution Logic:**
  1. Resolves recipient `User::findOrFail($validated['recipient_user_id'])`.
  2. Executes `NotificationDispatchService::dispatchToUser(...)`, running all 3 Observers:
     - `NotificationPersistenceObserver` sanitizes headers/XSS/metadata and inserts DB record.
     - `AwsSesEmailObserver` sends `AttendChainAlertMail` via AWS SES / configured mailer and saves `sent` / `ses_message_id` or `failed` / `error_message`.
     - `LowAttendanceCooldownObserver` logs cooldown if `event_type === 'low_attendance'` and IDs are supplied.
  3. Returns **`201 Created`** `{ status: 'ok', data: <NotificationResource> }`.
- **Example `curl` (Teammate Module Service-to-Service Call):**
  ```bash
  curl -X POST -H "Authorization: Bearer attendchain-internal-dev-token" -H "Content-Type: application/json" -H "Accept: application/json" \
    -d '{"recipient_user_id":3,"student_id":3,"leave_request_id":42,"event_type":"leave_decision","channel":"both","subject":"Leave Approved","message":"Your child medical leave has been approved."}' \
    "http://127.0.0.1:8000/api/notifications/dispatch"
  ```

---

#### 16. `POST /api/notifications/{notification}/retry`
- **Controller:** `App\Http\Controllers\Api\NotificationApiController@retry`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin`
- **Authorization:** `Gate::authorize('retry', $notification)` (`NotificationPolicy@retry`, Faculty Admin only).
- **Detailed Execution Logic:**
  1. Calls `NotificationDispatchService::retryNotification($notification)`:
     - Immediately returns record unchanged if `channel === 'in_app'`.
     - Otherwise re-sends `AttendChainAlertMail` to `recipient_email` with stored sanitized `subject`, `message`, and `metadata` using `attendchain.mail.mailer`.
     - Updates record to `status = 'sent'`, new `ses_message_id`, `error_message = null`, `sent_at = now()` (or logs & sets `status = 'failed'` + `error_message` on exception).
  2. Returns `200 OK` `{ status: 'ok', data: <NotificationResource> }`.
- **Example `curl`:**
  ```bash
  curl -X POST -H "Authorization: Bearer demo-admin-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/notifications/4/retry"
  ```

---

## 4. Part C — What Has NOT Been Done Yet & Why

### 4.1 Unimplemented Teammate Modules & Cross-Module Wiring
Because teammate modules are not built yet on `attendchain-v1`, the following remain pending team integration:

1. **Module 1 (Course & Timetable) REST API Endpoint:**
   - Currently `EloquentAcademicStructureGateway` queries Module 1's live MySQL/SQLite tables directly (`TeachingClass`, `CourseOffering`, `TimetableSlot`, `ClassSession`, `Student`), which is fully functional.
   - If the Module 1 teammate later exposes `GET /api/academic/overview`, set `ATTENDCHAIN_MODULE1_HTTP_ENABLED=true` and `ATTENDCHAIN_MODULE1_URL` in `.env` so `AttendChainApiProxy` consumes it.
2. **Module 2 (Attendance Tracking & Blockchain Verification):**
   - Teammate's `attendance_records` table and `GET /api/attendance/analytics-summary` API do not exist yet; `CompositeAttendanceDataGateway` currently supplies deterministic sample attendance figures (`source: 'stub_fixture'`) mapped onto real Module 1 enrollments/sessions.
   - Once Module 2 is ready: set `ATTENDCHAIN_MODULE2_HTTP_ENABLED=true` and have Module 2 call `POST /api/notifications/dispatch` (or trigger `analytics:check-low-attendance`) after session submission.
3. **Module 3 (Leave & Class Replacement Management):**
   - Teammate's `leave_requests` and `class_replacement_requests` tables and APIs (`GET /api/leaves/analytics-trends`, `GET /api/leaves/student/{student}`) do not exist yet (`CompositeLeaveDataGateway` returns `stub_fixture`).
   - Once merged: add optional FK migration linking `notifications.leave_request_id` and `notifications.class_replacement_request_id`, set `ATTENDCHAIN_MODULE3_HTTP_ENABLED=true`, and hook Module 3 approve/reject controllers to call `POST /api/notifications/dispatch` (`leave_decision` / `replacement_decision`).
4. **Module 7 (Auth, Roles, Google OAuth & Parent Linking):**
   - `users.role`, Laravel Sanctum tokens, Google ID-token verification (`POST /api/auth/google`), and a normalized `parent_student_links` table (plus parent invite/pairing token verification) do not exist yet in `attendchain-v1`.
   - `CompositeUserAccessGateway` already auto-detects `Schema::hasColumn('users', 'role')` and supports Module 7 HTTP endpoints (`/api/users/role`, `/api/users/parent-links`, `/api/users/parent-links/verify`).
   - Once Module 7 lands: fire `NotificationDispatchService::dispatchLoginAlert($user, $ip, $ua)` on authenticated login events, remove static `demo_auth` token fallbacks in production, and verify Sanctum/Google bearer tokens inside `AuthenticateAttendChainApi` (or `auth:sanctum`).

### 4.2 Integration Status Between `IP-frontend` (React SPA) and `attendchain-v1`
`IP-frontend` has now been linked to all completed Module 4 & Module 5 backend endpoints in `attendchain-v1` (`IP-frontend/.env` sets `VITE_API_BASE_URL=http://localhost:8000/api`):
1. **Completed & Wired in `IP-frontend` (`src/services/api.ts`, `src/context/AuthContext.tsx`, `src/types/index.ts`):**
   - Demo role login (`admin`, `tutor`, `student`, `parent`) maps to the seeded backend accounts and stores the corresponding static bearer token in `localStorage` (`tarumt_token`), attached automatically via `Authorization: Bearer <token>` on all `/api/*` calls.
   - **Analytics & Policy Control:** `getAnalytics()` calls `GET /api/analytics/overview` (guarded to `admin` and `tutor` roles to prevent 403s on student/parent sidebar mount); `AdminRiskPage.tsx` connects global threshold policy settings (`GET`/`PUT /api/analytics/policies`), per-student alert dispatch (`POST /api/analytics/low-attendance/notify` with cooldown awareness + `force` override), and batch trigger (`Notify all at-risk`); `AnalyticsPage.tsx` connects `"Export report"` to `GET /api/analytics/export?strategy=low_attendance`.
   - **Parent Monitoring Portal:** `ParentDashboard.tsx`, `ParentAttendancePage.tsx`, and `ParentAlertsPage.tsx` consume `GET /api/parent/students` and `GET /api/parent/students/{student}/overview` (`Lim Jia Wei` & `Lim Jia Hui`), displaying live course attendance breakdowns, recent dated class sessions, remaining leave quota, and parent threshold alerts.
   - **Notifications Inbox & Retry:** `NotificationsPage.tsx` and `NotificationDrawer.tsx` consume `GET /api/notifications`, `PATCH /api/notifications/{id}/read`, `POST /api/notifications/read-all`, and (`admin` scope `'all'`) `POST /api/notifications/{id}/retry` for failed deliveries.
2. **Remaining Unlinked Items (Waiting on Teammate Modules):**
   - **Google OAuth Token Exchange (`Module 7`):** `POST /api/auth/google` is not yet implemented; demo bearer tokens in `config/attendchain.php` power local role switching.
   - **Teammate Read/Workflow Endpoints (`Modules 1, 2, 3, 6`):** Teammate GET/action routes (`/api/courses`, `/api/timetable`, `/api/students`, `/api/tutors`, `/api/venues`, `/api/attendance/*`, `/api/leaves`, `/api/replacements`, `/api/audit`) do not exist yet (Module 1 currently provides timetable generation/staffing/venue write APIs), so those `api.ts` methods intentionally stay on local `StorageStore` mock data without throwing 404/JSON parse errors.
   - **Parent Invite Pairing Backend (`Module 7`):** `StudentParentInvitePage.tsx` uses static UI invite code `TARUMT-8F9B2C44`.

### 4.3 Infrastructure, Live Mail & Submission Deliverables Pending
1. **MySQL Server Import & `.sql` Database Export (Assignment Requirement):**
   - Local Windows environment in this session has PHP `8.3.36` with `pdo_mysql` and `pdo_sqlite` enabled, **without `mysql` / `mysqldump` CLI installed locally**, so migrations/seeding/tests were verified on SQLite.
   - Before final assignment submission: create a MySQL 8 database, configure `.env` (`DB_CONNECTION=mysql`, host/port/db/user/pass), run `php artisan migrate --seed --seeder=AttendChainModule4And5Seeder`, and export the required `.sql` dump via `mysqldump`.
2. **Live AWS SES Credentials & Sandbox Verification:**
   - AWS PHP SDK (`aws/aws-sdk-php` `3.403.5`) is installed and `AwsSesEmailObserver` + `AttendChainAlertMail` are implemented and verified with `Mail::fake()` / `array` mailer.
   - Live SES transmission requires setting `MAIL_MAILER=ses`, `ATTENDCHAIN_MAIL_MAILER=ses`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, and verified sender/recipient email addresses in `.env`.
3. **Optional Scheduled Automation & Queues:**
   - Automated daily/hourly console command (`artisan attendchain:check-low-attendance`) wired to Laravel Scheduler (`routes/console.php`) or `ShouldQueue` async email dispatch can be added if background cron alerts are desired beyond the `POST /api/analytics/low-attendance/notify` API trigger.
4. **Final Written Deliverables:**
   - BMIT3173 Project Report sections (Module 4 & 5 architecture diagrams, Strategy + Observer sequence/class diagrams, Threat/Mitigation evaluation, REST API specs) and signed Yellow AI Disclosure Form.


---

## Swagger / OpenAPI Interactive Documentation

- **Swagger UI:** `GET /swagger` (alias redirect `GET /api/documentation` -> `/swagger`)
- **OpenAPI 3.0.3 JSON:** `GET /swagger/swagger.json`
- **Implementation files:**
  - `config/swagger.php` — title, route prefix (`swagger`), `doc_expansion: 'none'`, `tags_sorter: 'alpha'`, `display_request_duration: true`, numbered module tags (`01.`–`06.`).
  - `app/Services/Documentation/AttendChainOpenApiBuilder.php` — dynamically constructs the OpenAPI `3.0.3` specification covering all 25 `/api/*` and `/api/*` routes and `BearerAuth` security scheme.
  - `app/Http/Controllers/Web/SwaggerController.php` & `resources/views/swagger/index.blade.php` — renders Swagger UI using local static assets under `public/vendor/swagger-ui/` with one-click demo Bearer token copy buttons.
