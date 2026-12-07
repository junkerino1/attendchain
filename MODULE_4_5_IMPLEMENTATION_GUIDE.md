<!--
  Author: Chaw Chun Jia (2509815)
  Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management)
  Description: Comprehensive backend implementation guide, Eloquent ORM object model, Strategy & Observer
               GoF design patterns, software security controls, Interface Agreements (IFA), Blade Web UI
               architecture, integration readiness matrix, and live verification runbook.
-->

# AttendChain Modules 4 & 5 — Backend Implementation Guide & API Reference

**Author:** Chaw Chun Jia (`2509815`)  
**Assigned Modules:**
- **Module 4:** Academic Analytics & Alert Policies
- **Module 5:** Parent Monitoring Portal & Notification Management  

**Course:** BMIT3173 Integrative Programming (TAR UMT)  
**Repository:** `attendchain`  
**Interactive API Docs:** `/swagger` (OpenAPI 3.0.3 — **12 module tags** across all 7 AttendChain modules; Modules 4 & 5 expose Tags `03. Academic Analytics` [7 routes], `04. Alert Policies` [2 routes], `05. Parent Monitoring Portal` [2 routes], & `06. Notification Management` [5 routes] — **16 REST endpoints** total)  
**Blade Web Portal UIs:** `/analytics-portal` (`GET /analytics-portal` -> `analytics.portal`, Tab 1 active) & `/parent-portal` (`GET /parent-portal` -> `parent.portal`, Tab 2 active; zero external CDN dependencies)

---

## 1. Executive Summary

Modules 4 and 5 deliver AttendChain's academic analytics reporting engine, configurable low-attendance intervention policy subsystem, zero-trust parent monitoring portal, multi-channel AWS SES / in-app notification dispatcher, and self-contained `/analytics-portal` + `/parent-portal` Blade Web UIs built with strict PHP 8.2+ typing, Eloquent ORM object models (zero raw SQL queries), GoF Behavioral Design Patterns (**Strategy** and **Observer**), OWASP-aligned security controls, Module 6 `audit.auto` blockchain anchoring, and standardized RESTful web services.

1. **Module 4 — Academic Analytics & Alert Policies (`/api/analytics*` — 9 REST Endpoints):**
   - **Pluggable Analytics Strategy Engine (Strategy Pattern):** Dynamically selects and executes analytical algorithms at runtime via `AnalyticsContext` and `AnalyticsReportStrategy`, supporting `TurnUpRateStrategy` (class/course attendance & punctuality), `LowAttendanceRiskStrategy` (threshold & late-arrival risk banding with cooldown checks), and `LeaveReplacementTrendStrategy` (monthly and per-course leave/class-replacement analytics, including strict tutor class/student scoping).
   - **Configurable Alert Threshold Policies:** Faculty Administrators inspect (`GET /api/analytics/policies`) and upsert global or per-term policies (`PUT /api/analytics/policies`) controlling `min_attendance_percentage`, `late_warning_threshold`, and `alert_cooldown_days`, automatically anchored to Module 6's tamper-evident ledger via `audit.auto:analytics,alert_policy_updated`.
   - **Verified-Attendance Alert Triggering & Scheduled Checks:** Supports manual Faculty Admin dispatch (`POST /api/analytics/low-attendance/notify`) and scheduled daily execution (`php artisan attendchain:check-low-attendance` at `08:00` in `routes/console.php`, passing `scheduledCheck: true`). Consumes verified official Module 2 attendance (`official_only=1`, excluding unverified and demonstration rows) via shared-backend `AttendanceReportingService` or paginated HTTP `GET /api/attendance/analytics-summary`, and enforces a strict `409 Conflict` safeguard whenever verified Module 2 data (`module2_api`) is not active.
   - **Formula-Safe Streamed CSV Exports:** `GET /api/analytics/export` streams UTF-8 CSV exports with leading-space CSV formula-injection neutralization (`=`, `+`, `-`, `@`, `\t`, `\r`), `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, and `X-Request-Id` correlation.

2. **Module 5 — Parent Monitoring Portal & Notification Management (`/api/parent*` & `/api/notifications*` — 7 REST Endpoints):**
   - **Strictly Linked Parent Monitoring Portal:** Linked parents list authorized children (`GET /api/parent/students`, enriched with `link_status` & `linked_at`) and view holistic child overviews (`GET /api/parent/students/{student}/overview`) combining Module 1 timetable slots, Module 2 attendance breakdowns, Module 3 leave quota pools (`annual`, `medical`, `emergency`) & history, recent child alerts, and Module 7 `link_governance` metadata (`link_source`, `accepted_invitation` prefix/timestamp without exposing `code_hash`). Enforces strict BOLA/IDOR rejection (`403 Forbidden`) for any unlinked student ID.
   - **Multi-Channel Notification Engine (Observer Pattern + AWS SES):** Orchestrates notification delivery through `AcademicEventSubject` attached to `NotificationPersistenceObserver`, `AwsSesEmailObserver`, and `LowAttendanceCooldownObserver`. Exposes recipient-scoped inbox queries (`GET /api/notifications`), single/bulk read marking (`PATCH /api/notifications/{notification}/read`, `POST /api/notifications/read-all`), inter-module/admin dispatch (`POST /api/notifications/dispatch`), and failed AWS SES retry (`POST /api/notifications/{notification}/retry`) with `409 Conflict` guards preventing unverified `low_attendance` spoofing.
   - **Reusable Programmatic Hooks:** `NotificationDispatchService` also exposes `dispatchLowAttendanceAlert()`, `dispatchLoginAlert()`, and `dispatchEnrollmentAlert()` for direct or HTTP invocation by Modules 1, 3, 6, and 7.

3. **Inter-Module Web Services, External Email Delivery & Web UI:**
   - **Exposes 16 RESTful API endpoints** (9 in Module 4 + 7 across Module 5's `/parent` and `/notifications` prefixes) + **`/analytics-portal` and `/parent-portal` Blade Web UIs**, wrapped in `ApiEnvelope` (`{status, success, message, data, meta}`) with echoed `X-Request-Id` correlation headers and 4 dedicated per-endpoint rate limiters.
   - **Consumes 4 Internal Web Services + AWS SES v2 + Module 6 Auto-Audit:** (1) Module 1 Academic Structure API/Eloquent, (2) Module 2 Verified Attendance Reporting Service/API (`official_only=1`, multi-page pagination guard, demonstration exclusion), (3) Module 3 Leave & Quota Service/API, (4) Module 7 User Role & Parent-Link API/Eloquent, (5) AWS SES v2 HTTP API (`MAIL_MAILER=ses-v2` / `ses` in `ap-southeast-1` with `AWS_SES_IDENTITY_ARN`, or `log` offline), and (6) Module 6 `audit.auto` middleware.

---

## 2. Database Schema & Eloquent ORM Object Model

### 2.1 Object-Relational Modeling Philosophy (Eloquent ORM)

Modules 4 and 5 model all domain entities as strongly typed **Eloquent ORM classes** with explicit `BelongsTo`/`HasMany`/`BelongsToMany` relationships, `$fillable` mass-assignment allowlists, attribute casts, and reusable query scopes (`active()`, `forTerm()`, `forRecipient()`, `unread()`, `ofEventType()`, `withStatus()`, `withinCooldown()`). Zero raw SQL queries are used across controllers, gateways, policies, strategies, or observers.

### 2.2 Database Migrations & Reference SQL Owned by Modules 4 & 5

| # | Migration / Script | Table | Purpose & Key Constraints |
| --- | --- | --- | --- |
| 1 | `database/migrations/2026_11_13_000101_create_analytics_alert_policies_table.php` | `analytics_alert_policies` | Stores global (`academic_term_id = NULL`) and per-term intervention thresholds: `academic_term_id` (nullable FK -> `academic_terms.id`, `nullOnDelete`, unique `analytics_alert_policies_term_unique`), `min_attendance_percentage` (`decimal(5,2)`, default `80.00`), `late_warning_threshold` (`unsignedSmallInteger`, default `3`), `alert_cooldown_days` (`unsignedSmallInteger`, default `7`), `is_active` (`boolean`, default `true`), `timestamps`. Composite index `analytics_alert_policies_active_term_idx` on `['is_active', 'academic_term_id']`. |
| 2 | `database/migrations/2026_11_13_000102_create_notifications_table.php` | `notifications` | Records in-app and AWS SES email alerts: `recipient_user_id` (FK -> `users.id`, `cascadeOnDelete`), `student_id` (nullable FK -> `students.id`, `nullOnDelete`), `course_offering_id` (nullable FK -> `course_offerings.id`, `nullOnDelete`), `leave_request_id` (nullable indexed bigint), `class_replacement_request_id` (nullable indexed bigint), `event_type` (`enum: enrollment\|low_attendance\|leave_decision\|replacement_decision\|login_alert`), `channel` (`enum: email_ses\|in_app\|both`, default `both`), `recipient_email` (`varchar(255)`), `subject` (`varchar(255)`), `message` (`text`), `metadata` (`json` nullable), `status` (`enum: pending\|sent\|failed`, default `pending`), `ses_message_id` (`varchar(255)` nullable), `error_message` (`text` nullable), `sent_at`, `read_at`, `timestamps`. Indexes: `notifications_recipient_read_idx`, `notifications_event_status_idx`, `notifications_student_created_idx`. |
| 3 | `database/migrations/2026_11_13_000103_create_low_attendance_alert_logs_table.php` | `low_attendance_alert_logs` | Enforces cooldown deduplication per student, course offering, and term: `student_id` (FK -> `students.id`, `cascadeOnDelete`), `course_offering_id` (FK -> `course_offerings.id`, `cascadeOnDelete`), `academic_term_id` (FK -> `academic_terms.id`, `cascadeOnDelete`), `notification_id` (nullable FK -> `notifications.id`, `nullOnDelete`), `attendance_percentage` (`decimal(5,2)`), `late_count` (`unsignedSmallInteger`), `absent_count` (`unsignedSmallInteger`), `triggered_at` (`timestamp`), `timestamps`. Composite dedup index `low_att_dedup_idx` on `['student_id', 'course_offering_id', 'academic_term_id', 'triggered_at']`. |
| 4 | Shared Core Pivot *(Baseline + Module 7 governed)* | `parent_student` | Composite-PK many-to-many link table (`parent_user_id` FK -> `users.id`, `student_id` FK -> `students.id`, `created_at`, `updated_at`) governing parent access rights and enriched with Module 7 `parent_link_invitations` audit trails. |
| 5 | `database/sql/module4_5_schema_and_seed.sql` & `database/seeders/AttendChainModule4And5Seeder.php` | All M4/M5 tables | Portable MySQL 8 DDL + idempotent Eloquent seeder populating `users`, `students`, `parent_student`, `analytics_alert_policies`, and baseline sample records. |

### 2.3 Eloquent ORM Entity Classes & Object Relationships

- **`App\Models\AnalyticsAlertPolicy`** (`app/Models/AnalyticsAlertPolicy.php`)
  - **Table:** `analytics_alert_policies`
  - **Casts:** `academic_term_id => integer`, `min_attendance_percentage => float`, `late_warning_threshold => integer`, `alert_cooldown_days => integer`, `is_active => boolean`.
  - **Relationships:** `academicTerm(): BelongsTo(AcademicTerm)`.
  - **Scopes & Domain Resolvers:** `scopeActive`, `scopeForTerm(?int $academicTermId)`, `resolveEffectivePolicy(?int $academicTermId)` (term policy -> global active policy -> `config('attendchain.analytics.*')` fallback).

- **`App\Models\NotificationRecord`** (`app/Models/NotificationRecord.php`)
  - **Table:** `notifications`
  - **Constants:** `EVENT_TYPES` (`enrollment`, `low_attendance`, `leave_decision`, `replacement_decision`, `login_alert`), `CHANNELS` (`email_ses`, `in_app`, `both`), `STATUSES` (`pending`, `sent`, `failed`).
  - **Casts:** `metadata => array`, `sent_at => datetime`, `read_at => datetime`, integer FK casts.
  - **Relationships:** `recipient(): BelongsTo(User)`, `student(): BelongsTo(Student)`, `courseOffering(): BelongsTo(CourseOffering)`, `leaveRequest(): BelongsTo(LeaveRequest)`, `classReplacementRequest(): BelongsTo(ClassReplacementRequest)`, `lowAttendanceAlertLogs(): HasMany(LowAttendanceAlertLog)`.
  - **Scopes & Helpers:** `scopeForRecipient`, `scopeUnread`, `scopeOfEventType`, `scopeWithStatus`, `isRead(): bool`.

- **`App\Models\LowAttendanceAlertLog`** (`app/Models/LowAttendanceAlertLog.php`)
  - **Table:** `low_attendance_alert_logs`
  - **Casts:** `attendance_percentage => float`, `late_count => integer`, `absent_count => integer`, `triggered_at => datetime`.
  - **Relationships:** `student(): BelongsTo(Student)`, `courseOffering(): BelongsTo(CourseOffering)`, `academicTerm(): BelongsTo(AcademicTerm)`, `notification(): BelongsTo(NotificationRecord)`.
  - **Scopes:** `scopeWithinCooldown(int $studentId, int $courseOfferingId, int $academicTermId, int $cooldownDays)`.

- **Shared `User` <-> `Student` (`parent_student` Pivot):**
  - `User::children(): BelongsToMany(Student, 'parent_student', 'parent_user_id', 'student_id')`
  - `Student::parents(): BelongsToMany(User, 'parent_student', 'student_id', 'parent_user_id')`

### 2.4 Eloquent ORM Object Relationship Diagram

```mermaid
classDiagram
    class User {
        +int id
        +string name
        +string email
        +UserRole role
        +UserStatus status
        +children() BelongsToMany
        +notifications() HasMany
    }

    class Student {
        +int id
        +int user_id
        +int cohort_id
        +string student_number
        +user() BelongsTo
        +parents() BelongsToMany
        +cohort() BelongsTo
    }

    class AcademicTerm {
        +int id
        +string code
        +date start_date
        +date end_date
    }

    class CourseOffering {
        +int id
        +int course_id
        +int academic_term_id
        +string offering_code
    }

    class AnalyticsAlertPolicy {
        +int id
        +int academic_term_id
        +float min_attendance_percentage
        +int late_warning_threshold
        +int alert_cooldown_days
        +bool is_active
        +academicTerm() BelongsTo
        +resolveEffectivePolicy(termId) array
    }

    class NotificationRecord {
        +int id
        +int recipient_user_id
        +int student_id
        +int course_offering_id
        +int leave_request_id
        +int class_replacement_request_id
        +string event_type
        +string channel
        +string recipient_email
        +string subject
        +string message
        +array metadata
        +string status
        +string ses_message_id
        +datetime sent_at
        +datetime read_at
        +isRead() bool
    }

    class LowAttendanceAlertLog {
        +int id
        +int student_id
        +int course_offering_id
        +int academic_term_id
        +int notification_id
        +float attendance_percentage
        +int late_count
        +int absent_count
        +datetime triggered_at
        +scopeWithinCooldown(...) Builder
    }

    User "0..*" -- "0..*" Student : parent_student pivot
    User "1" -- "0..*" NotificationRecord : recipient
    Student "0..1" -- "0..*" NotificationRecord : subject student
    CourseOffering "0..1" -- "0..*" NotificationRecord : course context
    AcademicTerm "0..1" -- "0..1" AnalyticsAlertPolicy : term threshold
    Student "1" -- "0..*" LowAttendanceAlertLog : alert history
    CourseOffering "1" -- "0..*" LowAttendanceAlertLog : course cooldown
    AcademicTerm "1" -- "0..*" LowAttendanceAlertLog : term cooldown
    NotificationRecord "0..1" -- "0..*" LowAttendanceAlertLog : dispatched via
```

---

## 3. Architecture & GoF Design Patterns

In compliance with TAR UMT BMIT3173 guidelines (each team member owns distinct primary GoF Design Patterns without collision):
- Module 1 (Ooi Jun Kang): Chain of Responsibility
- Module 3 (Chen Zhi Yi): State Pattern
- **Module 4 (Chaw Chun Jia):** **Strategy Pattern** *(Behavioral)*
- **Module 5 (Chaw Chun Jia):** **Observer Pattern** *(Behavioral)*
- Modules 6 & 7 (Leong Kai Sheng): Object Adapter Pattern (+ Facade & Factory Method)

### 3.1 Module 4 Primary Design Pattern — Strategy Pattern (Behavioral)

Academic analytics reports (`turn_up`, `low_attendance`, `leave_trends`) share the same filter inputs (`App\DTOs\AnalyticsFilter`) and standardized report envelope (`App\DTOs\AnalyticsReportResult` with `summary`, `rows`, `chart_data`, `data_sources`, `data_status`, `chart_dimension`, `generated_at`), yet differ completely in data gateways, aggregation algorithms, and risk scoring rules.

- **Strategy Interface:** `App\Contracts\Analytics\AnalyticsReportStrategy`
  - Methods: `identifier(): string`, `title(): string`, `calculate(AnalyticsFilter $filter): AnalyticsReportResult`.
- **Context:** `App\Services\Analytics\AnalyticsContext`
  - Registers all concrete strategies via Laravel's IoC container (`AppServiceProvider`), supports runtime strategy switching (`useStrategy(string $identifier)`, `setStrategy(AnalyticsReportStrategy $strategy)`), single execution (`execute(AnalyticsFilter $filter)`), and fan-out execution (`executeAll(AnalyticsFilter $filter)`).
- **Concrete Strategies (`App\Services\Analytics\Strategies\*`):**
  1. **`TurnUpRateStrategy` (`turn_up`):** Combines `AcademicStructureGatewayInterface` enrollment rows with `AttendanceDataGatewayInterface` summaries to compute per-class turn-up rate `(present + late + excused) / total_sessions`, punctuality rate `present / total_sessions`, and session status breakdown.
  2. **`LowAttendanceRiskStrategy` (`low_attendance`):** Evaluates student-course attendance against `AnalyticsAlertPolicy::resolveEffectivePolicy()` (or optional `threshold` override), categorizes students into `critical` (`<70%`), `at_risk` (`<threshold`), `late_warning` (`>=late_warning_threshold`), and `compliant`, checks active cooldown records in `LowAttendanceAlertLog`, and produces 4-bucket risk chart distributions.
  3. **`LeaveReplacementTrendStrategy` (`leave_trends`):** Aggregates student leave approval/utilization rates and tutor class-replacement metrics through `LeaveDataGatewayInterface` (using live Module 3 Eloquent, tutor-scoped Eloquent `eloquent_module3_tutor_scoped`, or HTTP `module3_api`), generating monthly series and per-course breakdowns.

#### Strategy Pattern UML Class Diagram (Module 4)

```mermaid
classDiagram
    class AnalyticsReportService {
        -AnalyticsContext analyticsContext
        -AcademicStructureGatewayInterface structureGateway
        -NotificationDispatchService dispatchService
        +buildOverview(filter, strategyKey) array
        +runStrategy(strategyKey, filter) array
        +prepareCsvExport(filter, strategyKey) array
        +triggerLowAttendanceAlerts(...) array
    }

    class AnalyticsContext {
        -array~string, AnalyticsReportStrategy~ strategies
        -AnalyticsReportStrategy activeStrategy
        +registerStrategy(strategy) void
        +setStrategy(strategy) void
        +useStrategy(identifier) self
        +execute(filter) AnalyticsReportResult
        +executeAll(filter) array
        +availableIdentifiers() array
    }

    class AnalyticsReportStrategy {
        <<interface>>
        +identifier() string
        +title() string
        +calculate(filter) AnalyticsReportResult
    }

    class TurnUpRateStrategy {
        -AcademicStructureGatewayInterface structureGateway
        -AttendanceDataGatewayInterface attendanceGateway
        +identifier() string
        +title() string
        +calculate(filter) AnalyticsReportResult
    }

    class LowAttendanceRiskStrategy {
        -AcademicStructureGatewayInterface structureGateway
        -AttendanceDataGatewayInterface attendanceGateway
        +identifier() string
        +title() string
        +calculate(filter) AnalyticsReportResult
    }

    class LeaveReplacementTrendStrategy {
        -LeaveDataGatewayInterface leaveGateway
        +identifier() string
        +title() string
        +calculate(filter) AnalyticsReportResult
    }

    class AnalyticsFilter {
        <<DTO>>
        +int academicTermId
        +int facultyId
        +int courseOfferingId
        +string dateFrom
        +string dateTo
        +float thresholdOverride
        +int limit
    }

    class AnalyticsReportResult {
        <<DTO>>
        +string strategyKey
        +string title
        +array summary
        +array rows
        +array chartData
        +array dataSources
        +string generatedAt
        +toArray() array
    }

    AnalyticsReportService --> AnalyticsContext : delegates
    AnalyticsContext o--> AnalyticsReportStrategy : manages
    AnalyticsReportStrategy <|.. TurnUpRateStrategy
    AnalyticsReportStrategy <|.. LowAttendanceRiskStrategy
    AnalyticsReportStrategy <|.. LeaveReplacementTrendStrategy
    AnalyticsReportStrategy ..> AnalyticsFilter : reads
    AnalyticsReportStrategy ..> AnalyticsReportResult : produces
```

### 3.2 Module 5 Primary Design Pattern — Observer Pattern (Behavioral)

Dispatching an academic alert (`enrollment`, `low_attendance`, `leave_decision`, `replacement_decision`, `login_alert`) requires independent downstream reactions: sanitizing & persisting the record to MySQL, transmitting email over AWS SES (when channel is `email_ses` or `both`), and recording cooldown logs for `low_attendance` alerts. Decoupling these subscribers via the Observer Pattern allows adding future channels (e.g., SMS, push notifications) without modifying `NotificationDispatchService`.

- **Subject Interface:** `App\Contracts\Notifications\AcademicEventSubjectInterface` (`attach`, `detach`, `notify`)
- **Observer Interface:** `App\Contracts\Notifications\AcademicEventObserverInterface` (`update(AcademicEvent $event): void`)
- **Event Payload Object:** `App\Events\AcademicEvent` (carries event type, recipient details, subject, message, channel, foreign keys, metadata, and mutable reference to the persisted `$notificationRecord`)
- **Concrete Subject:** `App\Observers\AcademicEventSubject`
- **Concrete Observers (`App\Observers\*`):**
  1. **`NotificationPersistenceObserver`:** Invokes `NotificationSanitizer` (`sanitizeHeader`, `sanitizeBody`, `sanitizeMetadata`) and persists the `NotificationRecord` via Eloquent ORM, attaching `$event->notificationRecord`.
  2. **`AwsSesEmailObserver`:** Skips `in_app` events; transmits `AttendChainAlertMail` via `Mail::mailer(config('attendchain.mail.mailer'))` (AWS SES in production or `log` offline), capturing `ses_message_id` and updating `status` (`sent` or `failed` + truncated `error_message`).
  3. **`LowAttendanceCooldownObserver`:** Listens specifically for successful `low_attendance` dispatches with valid `studentId`, `courseOfferingId`, and `academicTermId`, inserting a `LowAttendanceAlertLog` entry to suppress duplicate alerts during `alert_cooldown_days`.

#### Observer Pattern UML Class Diagram (Module 5)

```mermaid
classDiagram
    class NotificationDispatchService {
        -NotificationSanitizer sanitizer
        -UserAccessGatewayInterface userAccessGateway
        +dispatchToUser(...) NotificationRecord
        +dispatchLowAttendanceAlert(...) array
        +dispatchLoginAlert(...) NotificationRecord
        +dispatchEnrollmentAlert(...) array
        +retryNotification(record) NotificationRecord
    }

    class AcademicEventSubjectInterface {
        <<interface>>
        +attach(observer) void
        +detach(observer) void
        +notify(event) void
    }

    class AcademicEventObserverInterface {
        <<interface>>
        +update(event) void
    }

    class AcademicEventSubject {
        -array~int, AcademicEventObserverInterface~ observers
        +attach(observer) void
        +detach(observer) void
        +notify(event) void
    }

    class NotificationPersistenceObserver {
        -NotificationSanitizer sanitizer
        +update(event) void
    }

    class AwsSesEmailObserver {
        +update(event) void
    }

    class LowAttendanceCooldownObserver {
        +update(event) void
    }

    class AcademicEvent {
        +string eventType
        +int recipientUserId
        +string recipientEmail
        +string subject
        +string message
        +string channel
        +NotificationRecord notificationRecord
    }

    NotificationDispatchService --> AcademicEventSubject : instantiates & notifies
    AcademicEventSubjectInterface <|.. AcademicEventSubject
    AcademicEventSubject o--> AcademicEventObserverInterface : notifies
    AcademicEventObserverInterface <|.. NotificationPersistenceObserver
    AcademicEventObserverInterface <|.. AwsSesEmailObserver
    AcademicEventObserverInterface <|.. LowAttendanceCooldownObserver
    AcademicEventSubject ..> AcademicEvent : passes
```

---

## 4. Software Security Controls

| # | Threat / OWASP Category | Control Implemented in Modules 4 & 5 | Authoritative Code Location |
| --- | --- | --- | --- |
| 1 | **Broken Access Control (RBAC)** | Every endpoint enforces `AuthenticateAttendChainApi` (`attendchain.api`), `EnsureAttendChainRole` (`attendchain.role`), and Laravel Gates/Policies (`AnalyticsPolicy`, `ParentStudentPolicy`, `NotificationPolicy`). Only `faculty_admin` may upsert alert policies, trigger low-attendance alerts, dispatch notifications, view `scope=all` notifications, or retry failed SES emails. | `routes/api.php`, `app/Policies/AnalyticsPolicy.php`, `ParentStudentPolicy.php`, `NotificationPolicy.php` |
| 2 | **Broken Object Level Authorization (BOLA / IDOR)** | `ParentStudentPolicy::viewChild()` verifies active linkage between the authenticated parent and target `Student` via `UserAccessGatewayInterface::isParentLinkedToStudent()` (local `parent_student` pivot or Module 7 `/api/users/parent-links/verify`), returning `403 Forbidden` for any unlinked student ID. `NotificationPolicy::markRead()` restricts read-toggling strictly to the notification's `recipient_user_id`. | `app/Policies/ParentStudentPolicy.php`, `app/Policies/NotificationPolicy.php`, `CompositeUserAccessGateway.php` |
| 3 | **Tutor Least-Privilege Class & Student Scoping** | Tutors accessing Module 4 analytics are strictly confined to their own assigned `TeachingClass` rows (`tutor_id`) in `EloquentAcademicStructureGateway`. In `CompositeLeaveDataGateway`, tutor leave/replacement trends (`eloquent_module3_tutor_scoped`) filter `LeaveRequest` strictly by the tutor's offerings, enrolled students, and class sessions, and `ClassReplacementRequest` strictly by `tutor_id` (falling back to `unavailable_scoped` when HTTP leave mode or no live Module 3 rows exist). Global `notification_stats` in `/analytics/overview` are nulled out for tutors. | `EloquentAcademicStructureGateway.php`, `CompositeLeaveDataGateway.php`, `AnalyticsReportService.php` |
| 4 | **Stored XSS & SMTP/SES CRLF Header Injection** | `NotificationSanitizer::sanitizeHeader()` strips `\r`, `\n`, and ASCII control characters (`\x00-\x1F\x7F`) before persisting subjects/emails or handing them to AWS SES. `sanitizeBody()` removes control chars and runs `strip_tags()`. `sanitizeMetadata()` allowlists metadata keys (`[a-zA-Z0-9_.-]`). Blade web UI (`analytics-portal.js`) uses **zero `innerHTML`** (strict `document.createElement` + `textContent`). | `app/Services/Notifications/NotificationSanitizer.php`, `public/js/analytics-portal.js` |
| 5 | **CSV Formula Injection (Excel/Sheets DDE)** | `AnalyticsApiController::exportCsv()` inspects every string cell after trimming leading spaces (`preg_match('/^[=+\-@\t\r]/', ltrim($cell, ' ')) === 1`) and prepends a single quote `'` so formulas like ` =SUM(...)` or `+cmd|...` cannot execute. Adds `Cache-Control: no-store, no-cache, must-revalidate` and `X-Content-Type-Options: nosniff`. | `app/Http/Controllers/Api/AnalyticsApiController.php` |
| 6 | **Server-Side Request Forgery (SSRF) & Credential Leakage** | `AttendChainApiProxy::assertAllowedUrl()` enforces `http`/`https` schemes only, rejects embedded URL credentials (`user:pass@`), and requires the lowercase host to match `config('attendchain.integration.allowed_hosts')` (`ATTENDCHAIN_INTERNAL_ALLOWED_HOSTS`, default `127.0.0.1,localhost`). Warning logs sanitize URLs via `redactUrlCredentials()`. `CompositeUserAccessGateway` includes a `$resolvingRemote` re-entrancy guard preventing infinite HTTP recursion. | `app/Services/Integration/AttendChainApiProxy.php`, `CompositeUserAccessGateway.php`, `config/attendchain.php` |
| 7 | **Unverified Attendance Alert Spoofing (`409 Conflict` Safeguard)** | `AnalyticsReportService::triggerLowAttendanceAlerts()` aborts with `409 Conflict` unless `dataSources['attendance'] === 'module2_api'`. `NotificationApiController::dispatch()` and `retry()` reject direct `low_attendance` payloads with `409 Conflict` so fabricated academic warnings cannot bypass verified Module 2 attendance evaluation. | `AnalyticsReportService.php`, `NotificationApiController.php` |
| 8 | **Tamper-Evident Blockchain Audit Anchoring (`audit.auto`)** | All 4 administrative mutating endpoints (`PUT /analytics/policies`, `POST /analytics/low-attendance/notify`, `POST /notifications/dispatch`, `POST /notifications/{notification}/retry`) attach Module 6's `audit.auto:<module>,<event_type>` middleware (`RecordAuditEventMiddleware`), automatically recording SHA-256 hash-chained, blockchain-anchored audit events on `2xx` responses. | `routes/api.php`, `app/Http/Middleware/RecordAuditEventMiddleware.php` |
| 9 | **Brute-Force / Abuse Rate Limiting** | Four dedicated per-endpoint rate limiters in `AppServiceProvider::registerModule4And5RateLimiters()` bucketed in order by hashed Bearer token (`tok:{sha256_16}`), authenticated user (`user:{id}`), or client IP (`ip:{addr}`), returning `429 Too Many Requests` on abuse. | `app/Providers/AppServiceProvider.php`, `config/attendchain.php` |
| 10 | **Token Storage & Zero-Secret View Rendering** | `AnalyticsAndParentPortalViewController` passes strictly non-secret metadata to Blade (never AWS keys, JWT secrets, HMAC secrets, or DB rows). Client JS stores Bearer tokens exclusively in `sessionStorage` (`attendchain_m45_portal_token`), never in `localStorage`, cookies, or URL query strings (even CSV downloads use authenticated `fetch()` -> `Blob`). | `AnalyticsAndParentPortalViewController.php`, `public/js/analytics-portal.js` |

---

## 5. API Envelope, IFA Correlation & Per-Endpoint Rate Limit Table

### 5.1 Standardized Response Envelope (`ApiEnvelope`) & IFA Headers

All **16** Module 4 & Module 5 JSON/streamed endpoints are wrapped by `App\Http\Middleware\ApiEnvelope` (except raw CSV download on `200 OK`) and echo `X-Request-Id` resolved via `App\Support\StandardApiResponse::resolveRequestId($request)`:

```json
{
  "status": 200,
  "success": true,
  "message": "Request completed successfully.",
  "data": {
    "status": "ok",
    "data": { ... }
  },
  "meta": {
    "timestamp": "2026-12-06T08:00:00Z"
  }
}
```

- **IFA Correlation Parameters:** Every FormRequest (`AnalyticsFilterRequest`, `UpdateAlertPolicyRequest`, `TriggerLowAttendanceAlertRequest`, `DispatchNotificationRequest`, `NotificationIndexRequest`) validates optional `request_id` (`string|max:64`) and `timestamp` (`date`). Callers may also pass `X-Request-Id` header; outbound inter-module requests via `AttendChainApiProxy` propagate `X-Request-Id` and UTC ISO-8601 `X-Timestamp`.
- **Streamed CSV (`GET /api/analytics/export`):** Bypasses JSON body wrapping on `200 OK` to stream `text/csv; charset=UTF-8` with `X-Request-Id`, `Cache-Control: no-store, no-cache, must-revalidate`, and `X-Content-Type-Options: nosniff`; error statuses (`401`, `403`, `422`, `429`) return JSON via `ApiEnvelope`.

### 5.2 Per-Endpoint Rate Limit Configuration (`config/attendchain.php`)

| Named Limiter | Env Variable & Default | Bucket Key | Protected Module 4 & 5 Routes |
| --- | --- | --- | --- |
| `module4-analytics-read` | `ATTENDCHAIN_ANALYTICS_READ_LIMIT` (**60 req / min**) | `m4-read:{tok\|user\|ip}` | `GET /api/analytics/overview`, `/filters`, `/turn-up-rates`, `/low-attendance`, `/leave-replacement-trends`, `/export`, `/policies` |
| `module4-analytics-write` | `ATTENDCHAIN_ANALYTICS_WRITE_LIMIT` (**15 req / min**) | `m4-write:{tok\|user\|ip}` | `PUT /api/analytics/policies`, `POST /api/analytics/low-attendance/notify` |
| `module5-portal-read` | `ATTENDCHAIN_PORTAL_READ_LIMIT` (**60 req / min**) | `m5-read:{tok\|user\|ip}` | `GET /api/parent/students`, `GET /api/parent/students/{student}/overview`, `GET /api/notifications` |
| `module5-notification-write` | `ATTENDCHAIN_NOTIFICATION_WRITE_LIMIT` (**20 req / min**) | `m5-write:{tok\|user\|ip}` | `POST /api/notifications/read-all`, `PATCH /api/notifications/{notification}/read`, `POST /api/notifications/dispatch`, `POST /api/notifications/{notification}/retry` |

---

## 6. Interface Agreements (IFA)

### 6.1 Exposed Web Services — Module 4: Academic Analytics & Alert Policies (9 Endpoints)

| # | Method & URI | Auth / Allowed Roles | Rate Limit & Auto-Audit | Request Fields (IFA + Domain) | Response (`ApiEnvelope` + `X-Request-Id`) |
| --- | --- | --- | --- | --- | --- |
| 1 | `GET /api/analytics/overview` | Bearer (`faculty_admin`, scoped `tutor`) | `module4-analytics-read` (60/min) | **IFA:** `X-Request-Id` / `request_id`, `timestamp`<br>**Query:** `academic_term_id`, `faculty_id`, `course_offering_id`, `date_from`, `date_to`, `threshold` (0..100), `limit` (1..500), `strategy` (`all\|turn_up\|low_attendance\|leave_trends`) | **200:** `data.data`: `{ filter, active_policy, reports: { turn_up, low_attendance, leave_trends }, notification_stats (null for tutor) }`. Errors: `401`, `403`, `422`, `429`. |
| 2 | `GET /api/analytics/filters` | Bearer (`faculty_admin`, scoped `tutor`) | `module4-analytics-read` (60/min) | **IFA:** `X-Request-Id` | **200:** `data.data`: `{ terms[], faculties[], course_offerings[] }` (filtered to assigned offerings/faculty for `tutor`). Errors: `401`, `403`, `429`. |
| 3 | `GET /api/analytics/turn-up-rates` | Bearer (`faculty_admin`, scoped `tutor`) | `module4-analytics-read` (60/min) | **IFA + Query:** Same filter params as `/overview` | **200:** `AnalyticsReportResult` (`strategy: "turn_up"`, `summary`, `rows[]`, `chart_data`, `data_sources`, `data_status`, `chart_dimension: "class"`). Errors: `401`, `403`, `422`, `429`. |
| 4 | `GET /api/analytics/low-attendance` | Bearer (`faculty_admin`, scoped `tutor`) | `module4-analytics-read` (60/min) | **IFA + Query:** Same filter params + `threshold` | **200:** `AnalyticsReportResult` (`strategy: "low_attendance"`, `summary`, at-risk `rows[]`, 4-bucket `chart_data`, `data_status`, `chart_dimension: "risk_band"`). Errors: `401`, `403`, `422`, `429`. |
| 5 | `GET /api/analytics/leave-replacement-trends` | Bearer (`faculty_admin`, scoped `tutor`) | `module4-analytics-read` (60/min) | **IFA + Query:** Same filter params | **200:** `AnalyticsReportResult` (`strategy: "leave_trends"`, `summary: { leave, replacement }`, `rows[]` per course, monthly `chart_data`, `data_sources: { leave: "eloquent_module3" \| "eloquent_module3_tutor_scoped" \| "module3_api" \| "unavailable_scoped" }`). Errors: `401`, `403`, `422`, `429`. |
| 6 | `GET /api/analytics/export` | Bearer (`faculty_admin`, scoped `tutor`) | `module4-analytics-read` (60/min) | **IFA + Query:** Same filter params + `strategy` (`turn_up\|low_attendance\|leave_trends`) | **200:** Streamed UTF-8 `text/csv` attachment (formula-injection sanitized incl. leading spaces, `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `X-Request-Id`). Errors: `401`, `403`, `422`, `429`. |
| 7 | `GET /api/analytics/policies` | Bearer (`faculty_admin`, `tutor`) | `module4-analytics-read` (60/min) | **IFA:** `X-Request-Id` | **200:** `data`: `{ status: "ok", effective_global_policy, data: AlertPolicyResource[] }`. Errors: `401`, `403`, `429`. |
| 8 | `PUT /api/analytics/policies` | Bearer (`faculty_admin`) | `module4-analytics-write` (15/min) + **`audit.auto:analytics,alert_policy_updated`** | **IFA:** `request_id`, `timestamp`<br>**Body:** `academic_term_id` (nullable int), `min_attendance_percentage` (req 1..100), `late_warning_threshold` (req int 1..50), `alert_cooldown_days` (req int 0..90), `is_active` (opt bool) | **200:** `data.data`: `AlertPolicyResource`. Anchored to Module 6 audit ledger. Errors: `401`, `403`, `422`, `429`. |
| 9 | `POST /api/analytics/low-attendance/notify` | Bearer (`faculty_admin`) | `module4-analytics-write` (15/min) + **`audit.auto:analytics,low_attendance_alerts_triggered`** | **IFA:** `request_id`, `timestamp`<br>**Body:** `student_id` (opt int), `course_offering_id` (opt int), `academic_term_id` (opt int), `force` (opt bool) | **201 / 200:** `data.data`: `{ evaluated_at_risk, notifications_created, skipped_cooldown, details[] }`. **409 Conflict** if verified `module2_api` attendance is not active. Errors: `401`, `403`, `409`, `422`, `429`. |

### 6.2 Exposed Web Services — Module 5: Parent Portal & Notification Management (7 Endpoints)

| # | Method & URI | Auth / Allowed Roles | Rate Limit & Auto-Audit | Request Fields (IFA + Domain) | Response (`ApiEnvelope` + `X-Request-Id`) |
| --- | --- | --- | --- | --- | --- |
| 10 | `GET /api/parent/students` | Bearer (`parent`) | `module5-portal-read` (60/min) | **IFA:** `X-Request-Id` | **200:** `data.data[]`: Linked students (`id`, `student_number`, `name`, `email`, `programme_code`, `faculty_code`, `intake_code`, `link_status: "active"`, `linked_at`). Errors: `401`, `403`, `429`. |
| 11 | `GET /api/parent/students/{student}/overview` | Bearer (`parent` linked to `{student}` — BOLA enforced) | `module5-portal-read` (60/min) | **Path:** `student` (int)<br>**Query:** `academic_term_id` (opt int)<br>**IFA:** `X-Request-Id` | **200:** `data.data`: `{ student, policy, attendance_status, overall_attendance_percentage, is_below_threshold, course_attendance[], recent_sessions[], weekly_timetable[], leave_overview, recent_alerts[], link_governance: { is_linked, link_source, accepted_invitation, endpoints }, data_sources }`. **403 Forbidden** for unlinked student. Errors: `401`, `403`, `404`, `429`. |
| 12 | `GET /api/notifications` | Bearer (any active user) | `module5-portal-read` (60/min) | **IFA:** `request_id`, `timestamp`<br>**Query:** `event_type`, `status`, `unread_only` (bool), `scope` (`mine\|all` — `all` honored for `faculty_admin` only), `per_page` (1..100), `page` | **200:** Paginated `NotificationResource[]` (`data.data[]`, `data.links`, `data.meta`, `data.unread_count`). Errors: `401`, `422`, `429`. |
| 13 | `POST /api/notifications/read-all` | Bearer (any active user) | `module5-notification-write` (20/min) | **IFA:** `X-Request-Id` | **200:** `data.data`: `{ updated_count }`. Marks only caller's own unread notifications. Errors: `401`, `429`. |
| 14 | `PATCH /api/notifications/{notification}/read` | Bearer (notification owner only) | `module5-notification-write` (20/min) | **Path:** `notification` (int)<br>**IFA:** `X-Request-Id` | **200:** `data.data`: updated `NotificationResource` (`read_at`, `is_read: true`). **403 Forbidden** for non-owner. Errors: `401`, `403`, `404`, `429`. |
| 15 | `POST /api/notifications/dispatch` | Bearer (`faculty_admin` or `internal_service`) | `module5-notification-write` (20/min) + **`audit.auto:notifications,notification_dispatched`** | **IFA:** `request_id`, `timestamp`<br>**Body:** `recipient_user_id` (req), `event_type` (req), `subject` (req <=255), `message` (req <=5000), `channel` (`both\|email_ses\|in_app`), optional `student_id`, `course_offering_id`, `academic_term_id`, `leave_request_id`, `class_replacement_request_id`, `metadata` | **201:** `data.data`: `NotificationResource`. **409 Conflict** if `event_type === "low_attendance"`. Errors: `401`, `403`, `409`, `422`, `429`. |
| 16 | `POST /api/notifications/{notification}/retry` | Bearer (`faculty_admin`) | `module5-notification-write` (20/min) + **`audit.auto:notifications,notification_retried`** | **Path:** `notification` (int)<br>**IFA:** `X-Request-Id` | **200:** `data.data`: retried `NotificationResource` (`status: "sent"\|"failed"`, `ses_message_id`, `sent_at`). **409 Conflict** for `low_attendance` records. Errors: `401`, `403`, `404`, `409`, `429`. |

*(Total distinct Module 4 & 5 routes in `routes/api.php`: 9 Analytics/Policy + 2 Parent Portal + 5 Notifications = **16 REST operations** exposed under `/api/analytics*`, `/api/parent*`, `/api/notifications*`.)*

### 6.3 Consumed Web Services & External Integrations (4 Internal + AWS SES + Module 6 Audit)

| # | Consumed Service & Owner | Gateway / Client Class | Endpoints Consumed | Security & IFA Controls | Envelope Unwrapping & Fallback Behavior |
| --- | --- | --- | --- | --- | --- |
| 1 | **Module 1 Academic Structure API** *(Ooi Jun Kang)* | `EloquentAcademicStructureGateway` -> `AttendChainApiProxy` | `GET /api/academic/overview` *(when `ATTENDCHAIN_MODULE1_HTTP_ENABLED=true`)* | SSRF host allowlist (`ATTENDCHAIN_INTERNAL_ALLOWED_HOSTS`), Bearer forwarding, `X-Request-Id` + `X-Timestamp`, retry `2x`, timeout `5s` | Unwraps `ApiEnvelope` or flat payload; seamlessly uses live Module 1 Eloquent models (`TeachingClass`, `CourseOffering`, `AcademicTerm`, `TimetableSlot`, `ClassSession`) in `auto` mode. |
| 2 | **Module 2 Attendance Recording & Verification** *(Lim Shereen)* | `CompositeAttendanceDataGateway` -> `AttendanceReportingService` / `AttendChainApiProxy` | Shared-backend `AttendanceReportingService::summary()` (`mode=auto`, `demo_fixtures=false`) or HTTP `GET /api/attendance/analytics-summary` (`ATTENDCHAIN_MODULE2_HTTP_ENABLED=true`) | `official_only=1`, rejects truncated payloads or `demonstration_records > 0`, multi-page `remoteSummary()` verification, SSRF allowlist, Bearer token, `X-Request-Id` + `X-Timestamp`, admin faculty & tutor class scoping | Consumes verified official Module 2 rosters and per-session `recent_sessions[]` (`official_reportable && !demonstration`, capped at 10 in Parent Portal). Falls back to `stub_fixture` only when `ATTENDCHAIN_DEMO_FIXTURES=true`, otherwise returns `unavailable`. |
| 3 | **Module 3 Leave & Quota API** *(Chen Zhi Yi)* | `CompositeLeaveDataGateway` -> `AttendChainApiProxy` | `GET /api/leaves/analytics-trends`<br>`GET /api/leaves/student/{student}` *(when `ATTENDCHAIN_MODULE3_HTTP_ENABLED=true`)* | SSRF allowlist, Bearer token, `X-Request-Id` + `X-Timestamp`; strict tutor scoping for `tutor` role | Uses live Module 3 Eloquent (`LeaveManagementService` for Admin, `eloquent_module3_tutor_scoped` for Tutor) when local tables exist and HTTP toggle is off; supports HTTP `module3_api` mode seamlessly. |
| 4 | **Module 7 User Role & Parent-Link API** *(Leong Kai Sheng)* | `CompositeUserAccessGateway` -> `AttendChainApiProxy` | `GET /api/users/role`<br>`GET /api/users/parent-links`<br>`GET /api/users/parent-links/verify` *(when `ATTENDCHAIN_MODULE7_HTTP_ENABLED=true`)* | SSRF allowlist, `$resolvingRemote` re-entrancy guard, Bearer token, `X-Request-Id` + `X-Timestamp` | Auto-unwraps Module 7 `StandardApiResponse` (`{status, title, desc, ip_addr, timestamp, data}`); normalizes `'admin' -> 'faculty_admin'`; falls back to local Eloquent `users` + `parent_student` pivot when HTTP toggle is off. Direct UI governance panel also consumes `POST/DELETE /api/users/parent-links/*`. |
| 5 | **Amazon Web Services SES v2 (Email Transport)** | `AwsSesEmailObserver` & `NotificationDispatchService::retryNotification()` -> `AttendChainAlertMail` | AWS SES v2 HTTP API (`MAIL_MAILER=ses-v2` / `ses`, `aws/aws-sdk-php`, `ap-southeast-1`, `AWS_SES_IDENTITY_ARN`) | `NotificationSanitizer` CRLF header & HTML body stripping before transport; error capture & retry workflow; `FromEmailAddressIdentityArn` support | Defaults to `log` mailer for safe offline/classroom testing; switches to live AWS SES v2 (`ses-v2`) purely via `.env` credentials without code changes (`AwsSesAndS3ConfigTest` verifies `SesV2Transport` resolution). |
| 6 | **Module 6 Blockchain Auto-Audit** *(Leong Kai Sheng)* | `RecordAuditEventMiddleware` (`audit.auto`) | Local Facade (`AuditManagementFacade::recordAuditEvent`) | Strips secret fields, computes SHA-256 hash chain, anchors on blockchain ledger, generates AI summary | Attached declaratively on `PUT /analytics/policies`, `POST /analytics/low-attendance/notify`, `POST /notifications/dispatch`, and `POST /notifications/{notification}/retry`. |

---

## 7. `/analytics-portal` & `/parent-portal` Blade Web UI & Report Section 2 Guide

To support end-to-end demonstrations and **Report Section 2 (UI Screenshots + MVC Architecture Class Paths)**, Modules 4 and 5 ship a self-contained, zero-CDN Blade web dashboard mounted at **`GET /analytics-portal`** (opens Tab 1) and **`GET /parent-portal`** (opens Tab 2).

### 7.1 MVC & Frontend File Map

| Layer | File Path / Class | Responsibility & Security Properties |
| --- | --- | --- |
| **Web Routes** | `routes/web.php` (`GET /analytics-portal`, `GET /parent-portal`) | Mounts both entry URLs cleanly alongside `/audit-portal` and `/swagger` without altering any `/api/*` route. |
| **Controller** | `App\Http\Controllers\AnalyticsAndParentPortalViewController` (`app/Http/Controllers/AnalyticsAndParentPortalViewController.php`) | Passes **strictly non-secret metadata** (`initialTab`, `integrationMode`, `demoFixturesEnabled`, `module2HttpEnabled`, `module2LocalAvailable`, `module2Mode`, `mailDriver`, `rateLimits`, `swaggerUrl`, `auditPortalUrl`, `apiBaseUrl`). Never exposes secrets, tokens, or unauthenticated DB rows. |
| **View (Blade)** | `resources/views/analytics/portal.blade.php` | Self-contained HTML/CSS dashboard (zero external CDN dependencies) with One-Click Dev Sign-In bar, 3 role-aware tabs, CSS/SVG analytics charts, Module 7 link governance forms, BOLA/IDOR test card, collapsible **Live API Envelope Inspector** (`#envelope-inspector`), and toggleable **MVC & GoF Footer Banner** (`#mvc-banner`, `#btn-toggle-mvc`). |
| **Client Controller (JS)** | `public/js/analytics-portal.js` | Consumes Module 4, Module 5, and Module 7 REST APIs via `fetch()`. Stores Bearer tokens strictly in `sessionStorage` (`attendchain_m45_portal_token`), enforces **zero `innerHTML`** (strict `document.createElement` / `createElementNS` / `textContent`), downloads CSVs via authenticated `Blob`, and records the last 12 API calls with `X-Request-Id`, status, and latency. |

### 7.2 Report Section 2 Screenshot & MVC Class-Path Checklist

> **Tip for Report Screenshots:** Keep `#mvc-banner` toggled **ON** in the footer and expand `#envelope-inspector` when capturing screenshots so examiners can verify the live MVC class paths, GoF Strategy/Observer classes, `ApiEnvelope` / `StandardApiResponse` payloads, and `X-Request-Id` headers directly in frame.

| Screenshot # | Route / Portal Tab | Action to Demonstrate | Backend Controller / Service / GoF Class Paths | Consumed API Endpoints |
| --- | --- | --- | --- | --- |
| **1** | `/analytics-portal` — **Tab 1: Overview & Turn-Up Strategy** (`#tab-panel-analytics`) | Sign in as Faculty Admin (`admin@tarc.edu.my`), load filters, run Overview showing data-status banner (`available`/`demo`/`unavailable`), KPI cards, and `TurnUpRateStrategy` chart + table. | `AnalyticsAndParentPortalViewController@analytics`, `AnalyticsApiController@filters`, `@overview`, `@turnUpRates`, `AnalyticsContext`, `TurnUpRateStrategy` | `POST /api/auth/dev-login`, `GET /api/users/me`, `GET /api/analytics/filters`, `GET /api/analytics/overview` |
| **2** | `/analytics-portal` — **Tab 1: Risk & Leave Trends + Tutor Scope** | Switch to `tutor.ong@tarc.edu.my` to prove scoped class/leave filtering (`eloquent_module3_tutor_scoped`), and run `LowAttendanceRiskStrategy` + `LeaveReplacementTrendStrategy` SVG grouped chart. | `AnalyticsApiController@lowAttendance`, `@leaveReplacementTrends`, `LowAttendanceRiskStrategy`, `LeaveReplacementTrendStrategy`, `CompositeLeaveDataGateway` | `GET /api/analytics/low-attendance`, `GET /api/analytics/leave-replacement-trends` |
| **3** | `/analytics-portal` — **Tab 1: Alert Policies, CSV Export & 409 Safeguard** | Sign in as Admin; export sanitized CSV (`Blob` download); save an Alert Policy (`PUT /api/analytics/policies` anchored to Module 6); click **Trigger Low-Attendance Alerts** to show the `409 Conflict` verified-attendance safeguard. | `AlertPolicyApiController@index`, `@upsert`, `AnalyticsApiController@exportCsv`, `@notifyLowAttendance`, `AnalyticsAlertPolicy`, `RecordAuditEventMiddleware` | `GET /api/analytics/export`, `GET/PUT /api/analytics/policies`, `POST /api/analytics/low-attendance/notify` |
| **4** | `/parent-portal` — **Tab 2: Parent Monitoring Overview** (`#tab-panel-parent`) | Sign in as `parent.lim@tarc.edu.my`; select linked child card (`25WMR09801`); show overall attendance vs threshold, weekly Module 1 timetable, Module 3 leave quota pools (`annual`/`medical`/`emergency`) & history, recent alerts, and `link_governance`. | `AnalyticsAndParentPortalViewController@parentPortal`, `ParentPortalApiController@students`, `@studentOverview`, `ParentPortalService`, `ParentStudentPolicy` | `GET /api/parent/students`, `GET /api/parent/students/{student}/overview` |
| **5** | `/parent-portal` — **Tab 2: Live Module 7 Link Governance** | Sign in as `student.wei@tarc.edu.my` to generate a single-use `ATT-...` invite code; switch to `parent.tan@tarc.edu.my` to redeem it (`POST /api/users/parent-links/accept`); demonstrate revocation. | `ParentLinkApiController@index`, `@createInvitation`, `@acceptInvitation`, `@revokeInvitation`, `@revoke`, `ParentLinkService` | `GET /api/users/parent-links`, `POST /api/users/parent-links/invitations`, `POST /api/users/parent-links/accept`, `DELETE /api/users/parent-links/*` |
| **6** | `/parent-portal` — **Tab 2: BOLA / IDOR Security Verification Card** | Signed in as `parent.lim@tarc.edu.my`, test Student ID `3` against `GET /api/parent/students/3/overview` to capture live **`403 Forbidden`** with `X-Request-Id` in the inspector. | `ParentPortalApiController@studentOverview`, `ParentStudentPolicy::viewChild` | `GET /api/parent/students/3/overview` |
| **7** | `/analytics-portal` — **Tab 3: Notification Center & Observer Dispatch** (`#tab-panel-notifications`) | Sign in as Admin; dispatch an `enrollment` notification (`POST /api/notifications/dispatch`); test `low_attendance` dispatch (`409 Conflict`); filter inbox (`scope=all`), mark read, and retry failed SES records. | `NotificationApiController@index`, `@dispatch`, `@markRead`, `@markAllRead`, `@retry`, `NotificationDispatchService`, `AcademicEventSubject`, `NotificationPersistenceObserver`, `AwsSesEmailObserver`, `LowAttendanceCooldownObserver`, `NotificationSanitizer` | `GET /api/notifications`, `POST /api/notifications/dispatch`, `PATCH /api/notifications/{id}/read`, `POST /api/notifications/read-all`, `POST /api/notifications/{id}/retry` |

---

## 8. Integration Readiness Matrix & Live Verification Runbook

### 8.1 Integration Readiness Matrix

#### Ready & Integrated Now (Verified in Repository)

| Component / Module | Status | Live Integration Details |
| --- | --- | --- |
| **Module 1 (Course & Timetable — Ooi Jun Kang)** | **Integrated (Eloquent + HTTP Proxy + Notification Hooks)** | `EloquentAcademicStructureGateway` reads live `AcademicTerm`, `Faculty`, `CourseOffering`, `TeachingClass`, `AcademicGroup`, `Student`, `TimetableSlot`, and `ClassSession` models; `GoogleLoginController::__invoke()` calls `NotificationDispatchService::dispatchLoginAlert()` post-commit and `AcademicSetupController::students()` calls `NotificationDispatchService::dispatchEnrollmentAlert()` post-commit (both fail-soft with `Schema::hasTable('notifications')` guard). |
| **Module 2 (Attendance Recording & Verification — Lim Shereen)** | **Integrated (Verified Shared Backend + Paginated HTTP)** | `CompositeAttendanceDataGateway` reads verified official rosters (`official_only=1`, excluding unverified and demonstration records) via `AttendanceReportingService` in shared-backend `auto` mode or paginated `GET /api/attendance/analytics-summary` in HTTP mode, driving analytics strategies, Parent Portal `recent_sessions`, and manual/scheduled low-attendance alerts (`Module45VerifiedAttendanceTest`). |
| **Module 3 (Leave & Quota — Chen Zhi Yi)** | **Integrated (Eloquent + HTTP Proxy)** | `CompositeLeaveDataGateway` consumes `LeaveManagementService` directly for Faculty Admin trends and student leave quota pools (`annual`, `medical`, `emergency`) + history in Parent Portal, plus strict `eloquent_module3_tutor_scoped` analytics for Tutors and HTTP mode (`ATTENDCHAIN_MODULE3_HTTP_ENABLED=true`). |
| **Module 4 (Academic Analytics — Chaw Chun Jia)** | **Complete & Hardened** | 9 REST endpoints, Strategy Pattern (3 concrete strategies with accurate pre-limit summaries and risk banding), CSV formula-injection defense, per-endpoint rate limiters, IFA `X-Request-Id`, Module 6 `audit.auto`, scheduled command (`attendchain:check-low-attendance` with `scheduledCheck: true`), and `/analytics-portal` Blade UI. |
| **Module 5 (Parent Portal & Notifications — Chaw Chun Jia)** | **Complete & Hardened** | 7 REST endpoints across `/parent` and `/notifications`, Observer Pattern (3 concrete observers), AWS SES v2 (`ses-v2`) mailer support, BOLA/IDOR policies, `NotificationSanitizer`, verified `recent_sessions` rendering, `link_governance` metadata, `409` verified-attendance safeguards, per-endpoint rate limiters, Module 6 `audit.auto`, and `/parent-portal` Blade UI. |
| **Module 6 (Blockchain Audit & AI — Leong Kai Sheng)** | **Integrated (`audit.auto` + Alert Consumer)** | Module 4 & 5 administrative write routes automatically anchor events via `audit.auto`; Module 6 consumes Module 5 `POST /api/notifications/dispatch` (with local fallback) for tampering alerts. |
| **Module 7 (User Management & Parent Linking — Leong Kai Sheng)** | **Integrated (Gateway + Live UI Panel)** | `CompositeUserAccessGateway` supports both local `parent_student` / `users` and HTTP Module 7 `StandardApiResponse` unwrapping with re-entrancy guard. `/parent-portal` embeds full live Module 7 invitation creation, redemption, and link revocation workflows. |

#### Remaining External / Deployment Dependencies

| Dependency | Current Safe Behavior | Activation Requirement |
| --- | --- | --- |
| **Live AWS SES v2 Production Credentials** | `ses-v2` transport (`aws/aws-sdk-php`, `ap-southeast-1`, `FromEmailAddressIdentityArn`) is configured and unit-verified (`AwsSesAndS3ConfigTest`), defaulting safely to `MAIL_MAILER=log` offline. | Set `ATTENDCHAIN_MAIL_MAILER=ses-v2`, `AWS_SES_ACCESS_KEY_ID`, `AWS_SES_SECRET_ACCESS_KEY`, `AWS_SES_DEFAULT_REGION=ap-southeast-1`, `AWS_SES_IDENTITY_ARN`, and `MAIL_FROM_ADDRESS` in `.env`. |

### 8.2 Environment Configuration (`.env`)

```dotenv
# Module 4 & Module 5 (Chaw Chun Jia) - Academic Analytics, Parent Portal & Notifications
ATTENDCHAIN_MIN_ATTENDANCE_PCT=80.00
ATTENDCHAIN_LATE_WARNING_THRESHOLD=3
ATTENDCHAIN_ALERT_COOLDOWN_DAYS=7
ATTENDCHAIN_MAIL_MAILER=log
AWS_SES_ACCESS_KEY_ID=
AWS_SES_SECRET_ACCESS_KEY=
AWS_SES_DEFAULT_REGION=ap-southeast-1
AWS_SES_IDENTITY_ARN=
ATTENDCHAIN_INTEGRATION_MODE=auto
ATTENDCHAIN_DEMO_FIXTURES=false
ATTENDCHAIN_INTERNAL_API_TOKEN=
ATTENDCHAIN_INTERNAL_ALLOWED_HOSTS=127.0.0.1,localhost
ATTENDCHAIN_MODULE1_HTTP_ENABLED=false
ATTENDCHAIN_MODULE1_URL=http://127.0.0.1:8001
ATTENDCHAIN_MODULE2_HTTP_ENABLED=false
ATTENDCHAIN_MODULE2_URL=http://127.0.0.1:8002
ATTENDCHAIN_MODULE3_HTTP_ENABLED=false
ATTENDCHAIN_MODULE3_URL=http://127.0.0.1:8003
ATTENDCHAIN_MODULE7_HTTP_ENABLED=false
ATTENDCHAIN_MODULE7_URL=http://127.0.0.1:8007
```

### 8.3 Live Verification Runbook

1. **Migrate & Seed:**
   ```bash
   php artisan migrate
   php artisan db:seed --class=AttendChainModule4And5Seeder
   php artisan db:seed --class=AttendChainModule6And7Seeder
   ```
   *(For standalone MySQL import, execute `database/sql/module4_5_schema_and_seed.sql`.)*

2. **Start Laravel Server & Open Blade Portals:**
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```
   - Module 4 Analytics Portal: `http://127.0.0.1:8000/analytics-portal`
   - Module 5 Parent Portal: `http://127.0.0.1:8000/parent-portal`
   - OpenAPI Swagger UI: `http://127.0.0.1:8000/swagger`

3. **Run Automated Test Suite & Scheduled Command:**
   ```bash
   php artisan test tests/Feature/Module4AnalyticsApiTest.php \
     tests/Feature/Module5ParentPortalAndNotificationsApiTest.php \
     tests/Feature/Module45IntegrationSafetyTest.php \
     tests/Feature/Module45CrossModuleAndPortalTest.php \
     tests/Feature/Module45VerifiedAttendanceTest.php \
     tests/Feature/AwsSesAndS3ConfigTest.php \
     tests/Feature/SwaggerDocumentationTest.php \
     tests/Unit/AnalyticsStrategyAndSanitizerTest.php

   php artisan attendchain:check-low-attendance
   ```
   *(Covers Module 4 & 5 APIs, cross-module SSRF/Module 6/Module 7/tutor-scoping/rate-limit/CSV/Blade portal checks in `Module45CrossModuleAndPortalTest.php`, OpenAPI Swagger verification, and unit tests for strategies & sanitizer.)*

4. **Live `curl` Smoke Walkthrough (JWT via Dev Login + BOLA + 409 Safeguard):**
   ```bash
   # 1. Obtain Faculty Admin JWT
   ADMIN_JWT=$(curl -s -X POST "http://127.0.0.1:8000/api/auth/dev-login" \
     -H "Content-Type: application/json" \
     -d '{"email":"admin@tarc.edu.my"}' | jq -r '.data.access_token // .access_token')

   # 2. Fetch Analytics Overview with IFA X-Request-Id
   curl -i -H "Authorization: Bearer $ADMIN_JWT" \
     -H "X-Request-Id: m4-smoke-overview-001" \
     "http://127.0.0.1:8000/api/analytics/overview"

   # 3. Verify 409 Conflict safeguard when Module 2 live attendance is inactive
   curl -i -X POST -H "Authorization: Bearer $ADMIN_JWT" \
     -H "Content-Type: application/json" \
     -d '{"force":false}' \
     "http://127.0.0.1:8000/api/analytics/low-attendance/notify"

   # 4. Obtain Parent Lim JWT & verify BOLA 403 Forbidden on unlinked student #3
   PARENT_JWT=$(curl -s -X POST "http://127.0.0.1:8000/api/auth/dev-login" \
     -H "Content-Type: application/json" \
     -d '{"email":"parent.lim@tarc.edu.my"}' | jq -r '.data.access_token // .access_token')

   curl -i -H "Authorization: Bearer $PARENT_JWT" \
     "http://127.0.0.1:8000/api/parent/students/1/overview"

   curl -i -H "Authorization: Bearer $PARENT_JWT" \
     "http://127.0.0.1:8000/api/parent/students/3/overview"
   ```
