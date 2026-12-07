# AttendChain M2 — Implementation and Learning Guide

Author: LIM SHEREEN (2509846)  
Module: M2 — Attendance Recording & Verification  
Current status: Shared PIN guard deployment remains complete in batch 12. M2 check-in now returns contextual business error codes and safe messages; the operational localhost API returned 422 / NO_ACTIVE_SESSION for the named student. The segmented PIN UI retains its design. Genuinely uncertain submissions alone show the uncertain-outcome warning and history action. See the contextual classification section for the latest evidence.

This is the single master learning, technical-reference and viva document for M2. Keep this file updated in later phases instead of adding separate personal guides or phase reports. Examples are illustrative unless explicitly described as test fixtures.

## Table of Contents

- [Phase 7 — Current centralised check-in and My Attendance](#phase-7--current-centralised-check-in-and-my-attendance)

1. [Module Overview and Objectives](#1-module-overview-and-objectives)
2. [My Individual Contribution](#2-my-individual-contribution)
3. [Technology Stack and Development Environment](#3-technology-stack-and-development-environment)
4. [Implementation Progress](#4-implementation-progress)
5. [Complete M2 Folder and File Structure](#5-complete-m2-folder-and-file-structure)
6. [Detailed Explanation of Every M2 File](#6-detailed-explanation-of-every-m2-file)
7. [Important Classes, Functions and Methods](#7-important-classes-functions-and-methods)
8. [Database Design and Column Explanations](#8-database-design-and-column-explanations)
9. [Database Relationships and ER Diagram](#9-database-relationships-and-er-diagram)
10. [System Architecture](#10-system-architecture)
11. [Business Rules and Practical Examples](#11-business-rules-and-practical-examples)
12. [Step-by-Step System Execution Flows](#12-step-by-step-system-execution-flows)
13. [Sequence Diagrams](#13-sequence-diagrams)
14. [API Endpoints and Request/Response Examples](#14-api-endpoints-and-requestresponse-examples)
15. [Design Patterns and Actual Code Examples](#15-design-patterns-and-actual-code-examples)
16. [Security Measures and Implementation](#16-security-measures-and-implementation)
17. [Integration with Other Modules](#17-integration-with-other-modules)
18. [Database Configuration and Test Database Isolation](#18-database-configuration-and-test-database-isolation)
19. [Automated Testing and Actual Test Results](#19-automated-testing-and-actual-test-results)
20. [Installation and Execution Commands](#20-installation-and-execution-commands)
21. [Troubleshooting Guide](#21-troubleshooting-guide)
22. [Technical Decisions and Justifications](#22-technical-decisions-and-justifications)
23. [Assignment Requirement Mapping](#23-assignment-requirement-mapping)
24. [Tutor Viva Questions and Answers](#24-tutor-viva-questions-and-answers)
25. [Source Code Walkthrough](#25-source-code-walkthrough)
26. [System Demonstration Guide](#26-system-demonstration-guide)
27. [Known Limitations and Pending Issues](#27-known-limitations-and-pending-issues)
28. [Development History and Changes by Phase](#28-development-history-and-changes-by-phase)

[Historical Phase 5 backend evidence](#phase-5--final-m2-backend-and-real-academic-progress)

[Current Phase 6 implementation and verification](#phase-6--final-m2-frontend-and-functional-integration)

Earlier phase sections preserve historical evidence. The Phase 6 section governs current frontend operation, commands and completion claims.

## 1. Module Overview and Objectives

M2 connects an actual dated M1 ClassSession to a frozen eligible roster, student check-in evidence, tutor verification, corrections and official reporting. Outcomes and verification are separate: Present/Late/Absent/Excused describe attendance; Pending/Verified describe review.

Phase 2 implements the backend lifecycle and local integration contracts. M2 React/TSX wiring is now implemented in Phase 6. M2 now uses evidence-established malaysia_wall_clock semantics; timing still fails closed if the setting is absent or invalid. The four M2 tables are now deployed on shared MySQL (batch 11). The approved Phase 4 switch now selects shared MySQL. Protected shared reads and explicitly labelled sample imports passed. Live current-session and browser demonstrations are separate from backend completion.

M1 owns academic data; M3 owns leave/replacements; M4 owns analytics thresholds; M5 owns parents/notifications; M6 owns hashing/blockchain/AI; M7 owns OAuth/JWT/users. M2 consumes their existing interfaces without changing their implementations.

## 2. My Individual Contribution

LIM SHEREEN (2509846) owns the attendance tables, models/enums, policies, timing/eligibility/lifecycle/reporting/history services, QR/PIN Strategy implementations, M2 API controllers/requests/resources/routes, commands, SQL and focused tests documented here.

Phase 2 adds one M2 table for PIN failures to the three Phase 1 tables. It reuses all Phase 1 models and shared authentication. Existing Phase 1 tests remain; their fixture setup is extracted to AttendanceTestCase instead of duplicated.

Phase 1 already registered routes/attendance.php in routes/api.php and AttendanceServiceProvider in bootstrap/providers.php. Phase 2 changes neither shared file. Scheduler registration lives inside the existing M2-owned provider. No new shared-file changes, frontend changes, teammate business-logic changes, commit or push were made.

## 3. Technology Stack and Development Environment

Actual repository: C:\xampp\htdocs\attendchain  
Current branch: shereen (Phase 4 HEAD 55c51d0379860592a6d559409c48d0f8c1401695)  
Historical relocation baseline: 988522e1ccae7ad54b24bc3a063097ef923e70bc; Phase 4 observed existing merged HEAD: 55c51d0379860592a6d559409c48d0f8c1401695  
Remote: https://github.com/junkerino1/attendchain.git

The user relocated the repository and committed the earlier M2 foundation. The relocation inspection found a clean working tree; this task did not perform that commit, clone, branch switch, reset or push.

PHP: C:\xampp\php\php.exe, version 8.2.12. Laravel is locked at 12.72.0. PHPUnit is 11.5.57. Composer is available as C:\Users\shirl\AppData\Roaming\Composer\latest.phar. The authorised local connection and tests verified a running MariaDB 10.4.32 server on port 3306.

The installed PHP supports PDO SQLite/MySQL, mbstring and OpenSSL. Composer install uses the existing lockfile, not composer update. A pre-existing composer.json/lock content-hash mismatch warning remains; do not update all packages merely to hide it.

The frontend uses React 19 and strict TypeScript. Phase 6 authorises M2 pages/components, API registration, QR dependencies and focused tests. Shared authentication/layouts and non-M2 implementations are preserved.

## 4. Implementation Progress

| Capability | Current implementation | Evidence / operational status |
|---|---|---|
| Frozen roster, snapshots, nullable outcomes | Implemented | Preserved Phase 1 tests on both databases |
| Opening and live timing | Implemented | Malaysia wall-clock semantics verified; isolated timed lifecycle and shared historical reads tested |
| Dynamic QR / six-digit PIN | Implemented | HMAC, 30-second rotation, expiry, regeneration and secret-hiding tests |
| Authenticated check-in | Implemented | Server identity, Present/Late boundary, duplicate and concurrent tests |
| Closure and scheduled expiry | Implemented | Idempotent finalisation; no unopened automatic absences |
| Manual recording/finalisation | Implemented | Reasons; no fabricated opening/check-in timestamp |
| Individual/bulk verification | Implemented | Ended/finalised/resolved roster; transactional bulk |
| Corrections and history | Implemented | Inclusive persisted ten-day limit, version conflict, verification reset |
| Suspension/review | Implemented | Cancellation/assignment/schedule/academic changes; original snapshot must be restored |
| Approved leave | Implemented locally | Committed approved scopes, provenance, idempotent reconciliation |
| M4/M5 summary and recent sessions | Implemented and locally tested | Shared schema deployed; application/proxy activation and consumer issues remain in Section 17 |
| Local immutable history/outbox | Implemented | Atomic events; failure metadata tests |
| M6 external delivery | Adapter prepared, disabled | No anchoring/AI; unresolved actor/privacy/idempotency |
| Shared deployment | Both M2 migrations applied in batch 11 | Four InnoDB tables/20 FKs verified; zero attendance rows; existing data unchanged |
| M2 React frontend | Implemented and tested in Phase 6 | Nine routes, real requests, QR/PIN, verification, correction, evidence and scoped reports; physical camera verification is separate |

## 5. Complete M2 Folder and File Structure

All paths are relative to C:\xampp\htdocs\attendchain. This is the actual M2 file inventory. Shared team dependencies are not claimed as individual M2 work.

~~~text
app/Console/Commands/CheckAttendanceSharedSchema.php
app/Console/Commands/FinalizeAttendance.php
app/Console/Commands/ReconcileAttendanceLeave.php
app/Contracts/Attendance/AttendanceCheckInStrategy.php
app/Enums/AttendanceOutcome.php
app/Enums/AttendanceVerificationStatus.php
app/Enums/AttendanceWindowState.php
app/Http/Controllers/Api/AttendanceIntegrationApiController.php
app/Http/Controllers/Api/AttendanceRecordApiController.php
app/Http/Controllers/Api/AttendanceSessionApiController.php
app/Http/Requests/Attendance/AttendanceActionRequest.php
app/Http/Requests/Attendance/AttendanceIndexRequest.php
app/Http/Requests/Attendance/AttendanceReportRequest.php
app/Http/Requests/Attendance/OpenAttendanceRequest.php
app/Http/Resources/AttendanceRecordResource.php
app/Http/Resources/AttendanceWindowResource.php
app/Models/AttendanceRecord.php
app/Models/AttendanceRecordChange.php
app/Models/AttendanceWindow.php
app/Policies/AttendanceRecordPolicy.php
app/Policies/AttendanceWindowPolicy.php
app/Providers/AttendanceServiceProvider.php
app/Services/Attendance/AcademicSessionTimeResolver.php
app/Services/Attendance/AttendanceAuditDeliveryService.php
app/Services/Attendance/AttendanceEligibilityService.php
app/Services/Attendance/AttendanceHistory.php
app/Services/Attendance/AttendanceLeaveService.php
app/Services/Attendance/AttendanceLifecycleService.php
app/Services/Attendance/AttendanceReportingService.php
app/Services/Attendance/AttendanceService.php
app/Services/Attendance/ClassSessionLock.php
app/Services/Attendance/Strategies/PinCheckInStrategy.php
app/Services/Attendance/Strategies/QrCheckInStrategy.php
config/attendance.php
database/migrations/2026_12_06_000401_create_m2_attendance_tables.php
database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php
database/sql/module2_schema.sql
MODULE_2_IMPLEMENTATION_GUIDE.md
routes/attendance.php
tests/Feature/Attendance/AttendanceFoundationTest.php
tests/Feature/Attendance/AttendanceLifecycleTest.php
tests/Feature/Attendance/AttendanceMySqlFoundationTest.php
tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php
tests/Feature/Attendance/AttendanceTestCase.php
tests/Support/AttendanceConcurrentWorker.php
tests/Support/AttendanceMySqlTestGuard.php
tests/Unit/Attendance/AcademicSessionTimeResolverTest.php
tests/Unit/Attendance/AttendanceMySqlTestGuardTest.php
~~~

## 6. Detailed Explanation of Every M2 File

For each file, the last column explains why it is necessary and what would be affected if removed. Explain it to a tutor using its responsibility, caller and observable behavior; do not present framework code as an individual M2 contribution.

| Relative file path | Category and purpose | Important methods/members | Callers, dependencies and tables | Contribution / removal impact |
|---|---|---|---|---|
| routes/attendance.php | Routes: Full M2 lifecycle and explicit integration operations | attendance.sessions.* | Included by routes/api.php; uses controller and unchanged auth/throttle middleware | Removing it affects: API discovery and routing. |
| app/Http/Controllers/Api/AttendanceSessionApiController.php | Controller: Scoped JSON orchestration | index, show, roster, open, sessionData | Routes → requests/policies/service/resources; academic and M2 tables | Removing it affects: Scoped session/list/roster/open HTTP operations. |
| app/Http/Requests/Attendance/AttendanceIndexRequest.php | Form Request: Bounded filters and identity-spoof rejection | authorize, rules | Index/roster controller; no database writes | Removing it affects: Pagination/filter validation. |
| app/Http/Requests/Attendance/OpenAttendanceRequest.php | Form Request: Assigned-tutor policy and prohibited client fields | authorize, rules | Open controller; Gate/AttendanceWindowPolicy | Removing it affects: Opening request validation. |
| app/Http/Resources/AttendanceWindowResource.php | Resource: Allowlisted window JSON without secrets | toArray | Controller; AttendanceWindow | Removing it affects: Safe window serialization. |
| app/Http/Resources/AttendanceRecordResource.php | Resource: Minimal record JSON | toArray | Controller; AttendanceRecord | Removing it affects: Safe own-record/roster serialization. |
| app/Models/AttendanceWindow.php | Model: Window, immutable snapshots and encrypted PIN | casts, booted, classSession, assignedTutor, assignedTutorUser, openedBy, closedBy, records, changes | AttendanceService/policies/resources; attendance_windows and academic/user tables | Removing it affects: Lifecycle persistence and secret hiding. |
| app/Models/AttendanceRecord.php | Model: Frozen member, nullable outcome, verification evidence | casts, booted, window, classSession, student, studentGroup, academicGroup, faculty, recordedBy, verifiedBy, leaveRequest, changes, scopeForStudent | Service/controller/policies; attendance_records | Removing it affects: Student/session evidence. |
| app/Models/AttendanceRecordChange.php | Model: Immutable event content and mutable delivery metadata | casts, booted, window, record, actor, leaveRequest, scopePendingDelivery | AttendanceService; attendance_record_changes | Removing it affects: History and durable outbox. |
| app/Enums/AttendanceOutcome.php | Enum: Four non-pending outcomes | Present, Late, Absent, Excused | AttendanceRecord cast | Removing it affects: Typed outcomes. |
| app/Enums/AttendanceVerificationStatus.php | Enum: Verification separate from outcome | Pending, Verified | AttendanceRecord cast | Removing it affects: Typed verification. |
| app/Enums/AttendanceWindowState.php | Enum: Separate attendance lifecycle | NotOpened, Open, Closed | Window cast and service | Removing it affects: Typed lifecycle. |
| app/Policies/AttendanceWindowPolicy.php | Policy: Current/historical/own-record object boundaries | viewSession, viewRoster, open, manage | Requests/controller/Gate; eligibility and M2 window | Removing it affects: Object authorization. |
| app/Policies/AttendanceRecordPolicy.php | Policy: Own-record visibility; authorised tutor management | view, update, verify | Provider/Gate/tests; window policy | Removing it affects: Record authorization foundation. |
| app/Services/Attendance/AcademicSessionTimeResolver.php | Service: Explicit academic clock interpretation | resolve, assertOpeningAllowed, lateDeadline, malaysiaDisplay | AttendanceService; ClassSession/config; no writes | Removing it affects: Timing and timezone safety. |
| app/Services/Attendance/AttendanceEligibilityService.php | Service: Published status, consistent terms, tutor and roster resolution | assertAcademicSession, assignedTutor, roster, studentEligible, adminCanView | Service/policy; M1 relationships | Removing it affects: Existing academic authority reuse. |
| app/Services/Attendance/AttendanceService.php | Service: Scoped reads and transactional self-service/manual snapshots | publishedSessions, sessions, window, open, availability | Controller; resolver/eligibility/policy; three M2 tables | Removing it affects: Attendance business logic. |
| app/Providers/AttendanceServiceProvider.php | Provider: Register M2 policies and two scheduled commands | boot | bootstrap/providers.php; Gate/Schedule | Removing it affects: M2 policy discovery and automatic expiry/leave reconciliation. |
| config/attendance.php | Configuration: Fail-closed time semantics, complete opening and disabled external audit | academic_time_semantics, opening_enabled | Resolver/service; explicit semantics and isolated MySQL test settings | Removing it affects: M2-local settings. |
| database/migrations/2026_12_06_000401_create_m2_attendance_tables.php | Migration: Create three M2 tables and integrity constraints | up, down | Laravel migrator; existing core schema | Removing it affects: Database foundation. |
| database/sql/module2_schema.sql | SQL: Matching migration-derived MySQL DDL | CREATE TABLE / ALTER TABLE | Alternative to migration; no seeds/drop statements | Removing it affects: SQL assignment submission. |
| tests/Feature/Attendance/AttendanceFoundationTest.php | Feature tests: Real schema, authenticated APIs and transaction tests | Inherited isolated setup; 30 feature methods | Dedicated m2_test in-memory SQLite; actual migrations and services | Removing it affects: Behavior/security regression evidence. |
| tests/Unit/Attendance/AcademicSessionTimeResolverTest.php | Unit tests: Boundary examples and timezone conversion | openingExamples, test_confirmed_opening_boundaries, test_explicit_instant_conversion_and_ten_calendar_days | Resolver; explicit semantics; no application records | Removing it affects: Timing regression evidence. |
| MODULE_2_IMPLEMENTATION_GUIDE.md | Documentation: Implementation, learning and maintenance guide | Sections 1–28; original viva questions preserved, expanded to 70 | All actual M2 files | Removing it affects: Technical explanation and future maintenance. |
| bootstrap/providers.php | Shared registration: Add M2 policy provider | One provider entry with author comment | Existing AppServiceProvider retained | Removing it affects: M2 Gate registration. |
| routes/api.php | Shared registration: Include isolated M2 route file | One require plus author comment | Existing routes retained unchanged | Removing it affects: M2 route registration. |
| tests/Feature/Attendance/AttendanceMySqlFoundationTest.php | MySQL tests: Opt-in repeat of foundation suite against an approved dedicated MySQL schema | configureDatabase; inherited 30 tests | AttendanceFoundationTest; M2_MYSQL_TEST_* only; test-specific m2_test connection | Removing it affects: Verified local MariaDB behavior; remote hosts blocked. |
| tests/Support/AttendanceMySqlTestGuard.php | Test support: local-only settings/server/empty-schema validation | connection, assertLocalServer, assertEmptyDatabase | MySQL foundation suite and guard tests; explicit test DB metadata only | Removing it affects: protection against remote or populated-schema migration. |
| tests/Unit/Attendance/AttendanceMySqlTestGuardTest.php | Unit tests: isolation boundaries before migration | Unsafe-setting data provider and disposable-schema tests | Safety helper; no real credentials or remote connection | Removing it affects: regression coverage for local-only database safety. |
### File-specific security responsibilities

Routes reuse authentication, role checks and existing throttles. Requests validate bounded filters and reject supplied actor identities. Policies enforce student ownership, class tutor ownership and faculty boundaries. Resources allowlist safe output. Models guard mass assignment, hide credentials and protect immutable evidence through normal Eloquent saves/deletes. Services supply trusted attributes, parameterized queries, row locks and transactional event persistence. Tests verify misuse instead of relying on frontend controls.

All M2 PHP/SQL source files identify LIM SHEREEN. The two shared registrations preserve prior authorship. Ignored local .env, vendor and SQLite files are development configuration/dependencies, not committed M2 source. Phase 2 commands and Strategy files are implemented below; no new Observer/event bus is claimed.

### Phase 2 file inventory

| Relative file path | Category and purpose | Important methods / input → return | Callers, dependencies and tables | Security / contribution / removal impact / tutor explanation |
|---|---|---|---|---|
| app/Services/Attendance/AttendanceLifecycleService.php | Attendance lifecycle service | checkIn/credentials/close/manual/verify/correct/review/finalizeExpired | Record controller, expiry command; M2 tables and read-only academic/leave data | Owns shared rules, lock order, deadlines, versions and history. Removing it disables recording and review; explain as the single attendance workflow. |
| app/Services/Attendance/AttendanceHistory.php | Atomic history writer | snapshot(record) → array; record(operation data) → change | Opening/lifecycle/leave services; attendance_record_changes | Allowlisted before/after and genuine actor identity; caller transaction required. Removing it loses auditable operation intent; explain why history commits with evidence. |
| app/Services/Attendance/AttendanceLeaveService.php | Existing M3 approved-leave reader/reconciler | applicable → ?LeaveRequest; reconcileRecord → bool; reconcile → count | Lifecycle, integration endpoint and command; leave_requests read; M2 evidence write | No trusting precommit flags, no Present/Late overwrite. Removing it breaks automatic Excused reconciliation; explain committed data and provenance. |
| app/Services/Attendance/AttendanceReportingService.php | M4/M5 and own-history queries | records → Builder; reportable → bool; summary/sessionDetail → arrays | Record/integration controllers; M2/academic/profile relations | Scopes actor before filters and gates whole-roster Verified counts. Removing it breaks official analytics; explain null no-data and pending diagnostics. |
| app/Services/Attendance/ClassSessionLock.php | Consistent academic parent lock | acquire(int sessionId) → ClassSession | Lifecycle/leave inside DB transaction; class_sessions lock only | Serialises M2 writes before a window/record lock. Removing it requires equivalent locking everywhere; explain parent-first order. |
| app/Services/Attendance/AttendanceAuditDeliveryService.php | Prepared disabled M6 adapter | deliver(committed event) → status string | Manual future integration; AttendanceRecordChange and existing M6 facade | Refuses outer transaction and fake actor; no blockchain/AI; sanitised retry metadata. Removing it leaves local history intact but removes prepared delivery; explain disabled external contract. |
| app/Contracts/Attendance/AttendanceCheckInStrategy.php | Strategy contract | valid(window, credential, now) → bool | QR/PIN strategies and lifecycle | Defines only credential-specific validation. Removing it removes the shared type contract; explain extension without workflow duplication. |
| app/Services/Attendance/Strategies/QrCheckInStrategy.php | QR Strategy | issue → token/expiry array; valid → bool | Lifecycle credentials/checkIn; window snapshots/encryption key | Domain-separated HMAC, 30-second bucket, constant-time signature comparison. Removing it disables QR; explain signed temporary window credential, not authentication. |
| app/Services/Attendance/Strategies/PinCheckInStrategy.php | PIN Strategy | valid(window, credential, now) → bool | Lifecycle checkIn; hashed PIN | Six-character digit constraint plus Hash::check; shared lifecycle handles counters/timing. Removing it disables PIN; explain hashing versus authorised encrypted redisplay. |
| app/Http/Controllers/Api/AttendanceRecordApiController.php | M2 action/history HTTP controller | credentials/regenerate/checkIn/close/finalize/review/manual/correct/verify/verifySession/changes/mine → JsonResponse | M2 routes → validated requests/policies/lifecycle/reporting/resources | No client actor trust or duplicate business rules. Removing it removes these HTTP operations; explain controller delegation and no-store headers. |
| app/Http/Controllers/Api/AttendanceIntegrationApiController.php | Explicit integration controller | summary(request, reports) / excuse(request, leaves) → JsonResponse | Two service-aware routes; existing internal marker, committed leave | Explicit per-operation access, truthful deferred 202. Removing it breaks M3/M4/M5 API consumption; explain trusted identity versus submitted scope. |
| app/Http/Requests/Attendance/AttendanceActionRequest.php | Action-specific Form Request | prepareForValidation / rules → trimmed validated input | Record controller; no writes | Reason, credential, method, outcome/version validation; prohibit actor/time spoof. Removing it loses input boundary; explain validation is distinct from object permission. |
| app/Http/Requests/Attendance/AttendanceReportRequest.php | Report/history Form Request | rules → validated filters | Record/integration controllers; no writes | Bounded positive IDs/page/limits/status/date filters. Removing it loses query validation; explain filters only narrow authorised data. |
| app/Console/Commands/FinalizeAttendance.php | Expiry command | handle(lifecycle) → exit code | M2 scheduler; existing opened windows | Idempotent persisted-end closure; never creates absent unopened lessons. Removing it removes automatic catch-up, while per-check-in expiry still rejects; explain scheduler delay safety. |
| app/Console/Commands/ReconcileAttendanceLeave.php | Committed leave command | handle(leaves) → exit code | M2 five-minute schedule; finalised attendance only | Independent recovery from M3 precommit dispatch. Removing it leaves only on-demand integration; explain eventual committed reconciliation. |
| app/Console/Commands/CheckAttendanceSharedSchema.php | Read-only deployment preflight command | handle() → exit code | Developer/operator; separate PDO information_schema/SELECT | Checks FK parent IDs/InnoDB/indexes, table absence, default DB and secret-presence flag. Removing it removes repeatable safe preflight; explain no migration/data writes. |
| database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php | Additive M2 migration | up → create table; down → drop only its own table | Approved migration process; attendance_windows/users dependencies | Unique per-window/user/minute and window/minute index, InnoDB. Removing it breaks DB-backed attempt limits; never run down remotely without separate approval. |
| tests/Feature/Attendance/AttendanceTestCase.php | Shared isolated M2 test fixture | setUp/configureDatabase/tearDown; fixture helpers | Foundation/lifecycle suites; in-memory or guarded m2_test | Same existing academic graph, test-only keys, fixture rollback. Removing it breaks test setup; explain fixture data is not production seeding. |
| tests/Feature/Attendance/AttendanceLifecycleTest.php | Phase 2 feature suite | API/service cases and data providers | PHPUnit; shared isolated fixture | Covers credential/timing/lifecycle/permissions/integrations/audit failure. Removing it loses Phase 2 regression evidence; explain adversarial and boundary tests. |
| tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php | Real MariaDB Phase 2 suite | configureDatabase and concurrent-worker test | PHPUnit; guard plus inherited lifecycle cases | Verifies server/schema before migrations, actual locking contention, cleans committed isolated fixtures. Removing it loses real engine evidence; explain why SQLite is insufficient. |
| tests/Support/AttendanceConcurrentWorker.php | Test-only concurrent process worker | CLI bootstrap from environment → READY + safe status JSON | MariaDB concurrency case; guarded local fixtures only | No HTTP route/secret output, verified local identity and M2 fixture actor. Removing it loses simultaneous worker tests; explain process-based contention. |

## 7. Important Classes, Functions and Methods

| Actual class / method | Inputs → output | Important logic and callers |
|---|---|---|
| AttendanceService::publishedSessions() | none → Eloquent Builder | Shared published, term-consistent academic query used by scoped session listing/report diagnostics |
| AttendanceService::sessions(User, array) | actor + filters → Builder | Role/student/tutor/history/faculty scope; controller and reporting use it |
| AttendanceService::window(ClassSession) | academic session → ?AttendanceWindow | Unique window lookup |
| AttendanceService::open(User, ClassSession, bool $selfService=true) | tutor/session/mode → AttendanceWindow | Locks academic parent; freezes eligible members; real opening vs manual shell; one transaction with history |
| AttendanceService::availability(ClassSession, ?AttendanceWindow) | current source + snapshot → string | not_recorded/manual_recording/open/closed/expired/cancelled/suspended/timezone_unconfigured/schedule_changed/assignment_changed/academic_changed |
| AttendanceEligibilityService::assertAcademicSession(ClassSession) | session → void or HTTP/validation exception | Published, noncancelled, matching offering/group/timetable terms |
| AttendanceEligibilityService::roster(ClassSession) | session → unique membership Collection | Existing student_group, term/cohort checks; opening freezes it |
| AttendanceEligibilityService::assignedTutor / studentEligible / adminCanView | user + session → bool | Existing profile/assignment/roster/faculty checks, no invented ownership |
| AcademicSessionTimeResolver::resolve(ClassSession) | raw clocks → schedule array | Explicit utc_instant or malaysia_wall_clock; UTC starts/ends/earliest/correction snapshot |
| AcademicSessionTimeResolver::assertOpeningAllowed(array, CarbonImmutable) | schedule + now → void | Earliest inclusive, end exclusive |
| AcademicSessionTimeResolver::lateDeadline(array, CarbonImmutable) | schedule + first opening → CarbonImmutable | MAX(start, first open)+15 minutes |
| AcademicSessionTimeResolver::malaysiaDisplay(CarbonImmutable) | UTC instant → ISO string | Explicit Malaysia display; no global timezone change |
| AttendanceLifecycleService::credentials(User, ClassSession, bool=false) | authorised tutor/session/regenerate → safe credential array | Locks, guards active state, optional secure regeneration; controller adds no-store |
| AttendanceLifecycleService::checkIn(User, ClassSession, string, string) | authenticated actor/session/method/credential → AttendanceRecord | Frozen identity, Strategy, DB attempt counts, timing, duplicate prevention, atomic Pending evidence |
| AttendanceLifecycleService::close(?User, ClassSession, string, bool=false) | tutor or genuine system / session / reason / manual flag → AttendanceWindow | Resolve unresolved roster, finalise/invalidate, immutable history; null actor allowed only ended opened expiry |
| AttendanceLifecycleService::manual(User, ClassSession, int, string, string) | tutor/session/student/outcome/reason → AttendanceRecord | Create manual shell if needed, validate frozen member and deadline; never fabricate check-in |
| AttendanceLifecycleService::verify(User, ClassSession, ?int) | tutor/session/optional record → array of records | Ended/finalised/unsuspended, reconcile leave, idempotent individual or atomic bulk |
| AttendanceLifecycleService::correct(User, AttendanceRecord, string, string, int) | tutor/record/outcome/reason/version → AttendanceRecord | Persisted deadline, optimistic version, historical evidence, reset Pending |
| AttendanceLifecycleService::review(User, ClassSession, string) | tutor/session/reason → AttendanceWindow | Original M1 schedule/assignment must be restored before suspension clears |
| AttendanceLifecycleService::finalizeExpired() | none → {finalized,blocked} array | Chunk existing opened expired windows only; command calls it |
| ClassSessionLock::acquire(int) | existing session ID → locked ClassSession | Consistent first lock; caller must own a DB transaction |
| AttendanceHistory::snapshot(AttendanceRecord) | record → allowlisted array | Outcome/method/times/actors/leave/version, never credentials |
| AttendanceHistory::record(AttendanceWindow, ?AttendanceRecord, ?User, string, ?array, array, ?string, ?string) | operation data → AttendanceRecordChange | UUID event/op, real/null actor, immutable content; transaction owned by caller |
| AttendanceLeaveService::applicable(AttendanceRecord) | frozen record → ?LeaveRequest | Approved student/date/term/offering/session scope; no submitted approval flags |
| AttendanceLeaveService::reconcileRecord(AttendanceWindow, AttendanceRecord) | locked evidence → bool | Absent→Excused, provenance, Pending/version/history; ignores Present/Late |
| AttendanceLeaveService::reconcile(?int $leaveId=null) | optional committed leave → changed count | Chunk finalised windows; same lock order; scheduler/service endpoint |
| AttendanceReportingService::records(?User, bool, array) | actor/internal marker/filters → scoped Builder | Parent links, student identity, tutor assignment/history, frozen admin faculty |
| AttendanceReportingService::reportable(AttendanceRecord) | eager-loaded record/whole roster → bool | Ended, published, finalised, noncancelled/unsuspended, all resolved Verified |
| AttendanceReportingService::sessionDetail(AttendanceRecord) | record → recent-session array | Always student_id; source course/class, snapshot UTC times, evidence and reportability |
| AttendanceReportingService::summary(?User, bool, array) | verified identity or trusted service marker + filters → data array | M4 field contract, full aggregation before limit, null zero rate, diagnostics |
| AttendanceCheckInStrategy::valid(AttendanceWindow, string, CarbonImmutable) | window/submitted credential/server now → bool | Shared interface; PinCheckInStrategy Hash::check; QrCheckInStrategy signature/version/bucket/expiry |
| QrCheckInStrategy::issue(AttendanceWindow, CarbonImmutable) | active window/server now → credential/expires_at/rotation_seconds array | 30-second signed token; only authorised credential response |
| AttendanceAuditDeliveryService::deliver(AttendanceRecordChange) | committed event → disabled/deferred/delivered/failed | Gate off by default, real actor, lease, outside transaction, minimal M6 facade call, sanitised error |
| FinalizeAttendance::handle / ReconcileAttendanceLeave::handle | injected lifecycle/leave service → command exit code | Counts truthful work, uses selected DB; scheduled only after deployment |
| CheckAttendanceSharedSchema::handle | existing shared env values → exit code | Read-only PDO metadata checks and safe configured-secret flag |
| AttendanceWindowPolicy::viewSession/viewRoster/open/manage | actor + session (+window) → bool | Current/historical/own/frozen faculty scope; admin read does not grant write |
| AttendanceRecordPolicy::view/update/verify | actor + record → bool | Student own view or scoped staff; management only existing tutor authority |
| AttendanceActionRequest::prepareForValidation/rules | HTTP body/action → validated input | Trim meaningful reasons, allowlisted outcome/method, no forged actor/time |
| AttendanceReportRequest / AttendanceIndexRequest::rules | query → validated filters | Bounded pagination, safe IDs/dates/statuses |
| Attendance*ApiController public actions | existing Request/bound models → JsonResponse | HTTP orchestration; Resources and existing envelope; policies/services retain business authority |
| AttendanceWindowResource / AttendanceRecordResource::toArray | authorised model + Request → safe array | UTC snapshot/evidence fields, optional eager roster names, no secret serialization |
| AttendanceServiceProvider::boot | Laravel application → void | Register M2 policies and two scheduled commands, no shared module edits |

Source model relationship/cast/hook details remain in Sections 6, 8 and 9. Admin session lists, object views and report records all retain frozen course-faculty ownership after roster creation. Mutating services return Eloquent objects only after the transaction succeeds. HTTP errors are deliberately raised for invalid state; failed PIN/suspension state is committed first rather than lost in a rollback.

## 8. Database Design and Column Explanations

An academic class session is the existing dated lesson. An attendance window is M2's lifecycle for that lesson. An attendance record is one frozen eligible student's evidence. A change event records the operation and provides a durable audit handoff.

The three evidence tables and operational PIN-attempt table use unsigned BIGINT IDs and existing FK types. Evidence FKs restrict deletion instead of cascading it. created_at/updated_at follow team timestamp conventions. Operational datetime values are persisted as UTC. The original evidence-table definitions were compiled from the actual Laravel migration; the additive PIN-attempt definition follows migration 000402. Local MariaDB migrations/tests ran successfully; shared MySQL now has the four deployed M2 tables, verified by metadata reads after the authorised migrations.

### attendance_windows

| Column | MySQL definition | Explanation |
|---|---|---|
| id | bigint unsigned not null auto_increment primary key | Unsigned auto-increment primary key. |
| class_session_id | bigint unsigned not null | Existing academic lesson identity; never a duplicate timetable session. |
| state | enum('not_opened', 'open', 'closed') not null default 'not_opened' | Attendance lifecycle, independent of M1 status. |
| assigned_tutor_id | bigint unsigned not null | Original assigned tutor profile; deletion restricted. |
| assigned_tutor_user_id | bigint unsigned null | Original tutor account, nullable for an unlinked profile. |
| scheduled_starts_at | datetime not null | Original academic start converted to a UTC snapshot. |
| scheduled_ends_at | datetime not null | Original academic end converted to UTC; maximum attendance lifetime. |
| schedule_timezone | varchar(40) not null | Explicit source timezone used for interpretation. |
| schedule_semantics | varchar(30) not null | utc_instant or malaysia_wall_clock; preserves how clocks were interpreted. |
| correction_deadline_at | datetime not null | Original end plus ten Malaysia calendar days, stored as UTC. |
| first_opened_at | datetime null | Original server opening instant; null for unopened/admin shell. |
| opened_by_user_id | bigint unsigned null | Human opener account; null before opening. |
| late_deadline_at | datetime null | Later of scheduled start and first opening, plus fifteen minutes. |
| closed_at | datetime null | Closure evidence; reserved for Phase 2. |
| closed_by_user_id | bigint unsigned null | Human closer when applicable; nullable for automatic closure. |
| close_reason | varchar(1000) null | Closure reason; nullable until closure. |
| roster_frozen_at | datetime null | Instant eligible membership became a snapshot. |
| finalized_at | datetime null | Explicit outcome finalisation; lifecycle close/finalize sets it, never opening alone. |
| pin_hash | varchar(255) null | Password hash for later PIN validation, hidden from serialization. |
| pin_ciphertext | text null | Laravel-encrypted redisplay material, hidden; raw DB value is not the six-digit PIN. |
| pin_version | int unsigned not null default '0' | Initial PIN generation version; later regeneration must not reset deadlines. |
| credential_version | int unsigned not null default '0' | Credential invalidation generation; included in signed QR validation. |
| suspended_at | datetime null | Reserved suspension evidence, distinct from ordinary closure. |
| suspension_reason | varchar(1000) null | Reserved cancellation/schedule-review reason. |
| created_at | timestamp null | Laravel creation timestamp; nullable as in team conventions. |
| updated_at | timestamp null | Laravel update timestamp; nullable as in team conventions. |

### attendance_records

| Column | MySQL definition | Explanation |
|---|---|---|
| id | bigint unsigned not null auto_increment primary key | Unsigned auto-increment primary key. |
| attendance_window_id | bigint unsigned not null | M2 window reference; composite FK validates the paired session/record. |
| class_session_id | bigint unsigned not null | Existing academic lesson identity; never a duplicate timetable session. |
| student_id | bigint unsigned not null | Existing student profile; not a caller-supplied login identity. |
| student_group_id | bigint unsigned not null | Original group-membership row, retained with restricted deletion. |
| academic_group_id | bigint unsigned not null | Original group reference, preserved even when live membership changes. |
| faculty_id | bigint unsigned not null | Student programme faculty snapshot reference; admin management uses course-owning faculty. |
| academic_snapshot | json not null | Immutable IDs/group number for term, group, programme, student faculty, course faculty, offering and class; no email/name copied. |
| outcome | enum('present', 'late', 'absent', 'excused') null | Null means unsubmitted; otherwise present/late/absent/excused. |
| verification_status | enum('pending', 'verified') not null default 'pending' | pending/verified, separate from outcome. |
| recording_method | enum('qr', 'pin', 'manual', 'automatic', 'leave') null | Null until recorded; qr/pin/manual/automatic/leave are schema-supported Phase 2 methods. |
| checked_in_at | datetime null | Actual valid student submission instant, nullable; never fabricated by manual recording. |
| recorded_by_user_id | bigint unsigned null | Nullable operation actor for recording; not roster-creation actor. |
| recorded_at | datetime null | Nullable actual recording time, not a fabricated check-in time. |
| verified_by_user_id | bigint unsigned null | Current verifier, nullable until verified. |
| verified_at | datetime null | Current verification instant; older evidence will remain in changes. |
| leave_request_id | bigint unsigned null | Committed M3 approval provenance when relevant; nullable. |
| version | int unsigned not null default '1' | Optimistic version foundation; Phase 2 must implement version checks. |
| created_at | timestamp null | Laravel creation timestamp; nullable as in team conventions. |
| updated_at | timestamp null | Laravel update timestamp; nullable as in team conventions. |

### attendance_record_changes

| Column | MySQL definition | Explanation |
|---|---|---|
| id | bigint unsigned not null auto_increment primary key | Unsigned auto-increment primary key. |
| event_id | char(36) not null | Unique UUID for a domain event, not a claim of M6 exactly-once delivery. |
| attendance_window_id | bigint unsigned not null | M2 window reference; composite FK validates the paired session/record. |
| attendance_record_id | bigint unsigned null | Optional specific record; null for window-level events. |
| operation_id | char(36) not null | UUID correlation for one operation or later bulk operation. |
| event_type | varchar(80) not null | Domain action name: opened, checked_in, manually_recorded, closed, verified/bulk_verified, corrected, leave_reconciled and suspension events. |
| actor_user_id | bigint unsigned null | Real human account, nullable for system events; no fabricated system user. |
| actor_type | enum('human', 'system') not null | human/system attribution distinction. |
| before_values | json null | Nullable allowlisted previous state. |
| after_values | json not null | Required allowlisted resulting state; credentials excluded. |
| reason | text null | Nullable for opening; validated mandatory reason for manual/correction/explicit closure/finalisation/review. |
| leave_request_id | bigint unsigned null | Committed M3 approval provenance when relevant; nullable. |
| occurred_at | datetime not null | Original UTC operation instant, separate from later delivery time. |
| audit_delivery_status | enum('pending', 'delivered', 'failed') not null default 'pending' | pending/delivered/failed; default external flag remains false, so operational events stay pending. |
| audit_log_id | bigint unsigned null | Optional indexed external M6 ID, intentionally without an M6 migration dependency. |
| attempts | int unsigned not null default '0' | Delivery-attempt counter, initially zero. |
| next_attempt_at | datetime null | Delivery lease/backoff instant; no automatic external delivery/retry worker enabled. |
| delivery_error | varchar(500) null | Sanitized bounded delivery diagnostic; no raw exception/credential storage. |
| created_at | timestamp null | Laravel creation timestamp; nullable as in team conventions. |
| updated_at | timestamp null | Laravel update timestamp; nullable as in team conventions. |



### Keys, indexes and justified schema choices

- attendance_windows.class_session_id is unique: one lifecycle per academic lesson.
- attendance_windows has a unique (id,class_session_id) composite target.
- attendance_records has unique (student_id,class_session_id): the same student cannot have duplicate attendance.
- Its composite FK (attendance_window_id,class_session_id) references the exact window/session pair. Separate unrelated FKs would not prevent mismatched pairs.
- attendance_records also has unique (id,attendance_window_id).
- Changes use a composite record/window FK when attendance_record_id is non-null. Null permits window-wide events.
- event_id is unique; operation_id correlates later bulk operations.
- Window expiry index: state,scheduled_ends_at.
- Roster/reporting index: attendance_window_id,outcome,verification_status.
- Student history index: student_id,created_at.
- Outbox due-work index: audit_delivery_status,next_attempt_at.
- audit_log_id is indexed without requiring M6 schema ownership.
- Additional M2 schedule_semantics records exactly how the source clock was interpreted.
- student_group_id, academic_group_id, faculty_id and academic_snapshot preserve roster origin and faculty/group identifiers; no duplicate enrolment authority exists.

Null outcome is an unsubmitted roster member, not an absence or an additional outcome enum value. recorded_at remains null until a real recording operation. Closure resolves only a recorded roster; an unopened/unrecorded lesson never becomes class-wide Absent automatically.

Database constraints enforce references even if application code is bypassed. Model instance hooks additionally protect snapshots/events. Direct query-builder updates, raw SQL or privileged database users can bypass Eloquent hooks; this is not database-level append-only security.


### attendance_pin_attempts (Phase 2)

| Column | Type / null/default | Meaning |
|---|---|---|
| id | unsigned BIGINT PK auto increment | Counter row identity |
| attendance_window_id | unsigned BIGINT, required, FK windows.id RESTRICT | Session/window limit |
| user_id | unsigned BIGINT, required, FK users.id RESTRICT | Authenticated actor |
| minute_bucket | unsigned BIGINT, required | floor(server UTC Unix timestamp / 60) |
| failures | unsigned INT, required, default 0 | Failed count, never attempted credential |

Unique m2_pin_attempt_scope_unique(window,user,minute); index m2_pin_window_minute_index(window,minute); InnoDB. No Eloquent model is needed: the service uses bound DB query builder operations under the window lock. No retention cleanup is currently scheduled.

Only this additive table is new in Phase 2; applied attendance tables are not recreated. The SQL submission matches this fourth table without production sample inserts or destructive deployment statements.
## 9. Database Relationships and ER Diagram

~~~mermaid
erDiagram
    class_sessions ||--o| attendance_windows : has
    tutors ||--o{ attendance_windows : assigned_snapshot
    users ||--o{ attendance_windows : opener
    attendance_windows ||--o{ attendance_records : freezes
    students ||--o{ attendance_records : attends
    student_group ||--o{ attendance_records : membership_origin
    academic_groups ||--o{ attendance_records : group_snapshot
    faculties ||--o{ attendance_records : student_faculty
    attendance_windows ||--o{ attendance_record_changes : produces
    attendance_records o|--o{ attendance_record_changes : optional_record
    users o|--o{ attendance_record_changes : optional_actor
    leave_requests o|--o{ attendance_records : future_excusal
    attendance_windows {
        bigint id PK
        bigint class_session_id FK
        string state
        datetime first_opened_at
    }
    attendance_records {
        bigint id PK
        bigint attendance_window_id FK
        bigint class_session_id FK
        bigint student_id FK
        string outcome
        string verification_status
    }
    attendance_record_changes {
        bigint id PK
        string event_id UK
        bigint attendance_window_id FK
        bigint attendance_record_id FK
        string audit_delivery_status
    }
~~~

belongsTo means the FK is on this M2 row: record belongsTo student/window/session; window belongsTo session/tutor/users; change belongsTo optional record/actor and window. hasMany means reverse lookup by the other row's FK: window hasMany records/changes; record hasMany changes. Eloquent relationships provide convenient queries; database FKs enforce persistence integrity. No teammate model needed a new inverse relationship.

Example eligibility trace: Student S has a student_group row in term T and group G. class_groups links G to class C. C belongs to an offering in T. A published timetable in T has a slot for C and a dated class_session. S is eligible for that lesson. When opened, M2 snapshots S/G/T/C. Later membership edits do not silently change that roster or grant a newly added student a frozen-roster place.


~~~mermaid
erDiagram
    attendance_windows ||--o{ attendance_pin_attempts : limits
    users ||--o{ attendance_pin_attempts : attempts
~~~

The frozen student_group ID records membership provenance; unique student_id/class_session_id identifies attendance. No duplicate enrolment table is introduced.
## 10. System Architecture

~~~mermaid
flowchart TD
    Client[Postman / future M2 React client] --> Auth[Existing M7 OAuth / JWT middleware]
    Auth --> Routes[M2 routes and Form Requests]
    Routes --> Policy[M2 object policies]
    Policy --> Controller[M2 API controllers]
    Controller --> Life[AttendanceService / AttendanceLifecycleService]
    Life --> QR[QrCheckInStrategy]
    Life --> PIN[PinCheckInStrategy]
    Life --> Leave[AttendanceLeaveService]
    Life --> History[AttendanceHistory]
    Life --> ORM[Eloquent and DB transactions]
    History --> ORM
    ORM --> Tables[M2 tables referencing existing academic/user/leave tables]
    Tables --> Reports[AttendanceReportingService]
    Reports --> Consumers[Existing M4 / M5 consumers]
    Tables --> Outbox[Pending audit events]
    Outbox -. disabled pending M6 agreement .-> M6[Existing AuditManagementFacade]
~~~

The selected application connection belongs to Laravel, not M2. Local test classes explicitly substitute m2_test; normal M2 models have no hardcoded SQLite or test connection. Their final production destination is the same shared MySQL database as the team.

## 11. Business Rules and Practical Examples

- Eligibility follows published timetable → slot → teaching class → offering/term → linked academic groups → student_group membership. Terms and cohorts must agree. No separate enrolment system is introduced.
- First opening/manual record freezes the roster, academic IDs, original tutor/user and schedule. Later group movement does not rewrite evidence.
- Earliest opening is start −15 minutes; opening at class end is rejected. End is exclusive for check-in.
- Persisted late deadline = MAX(scheduled start, first opening) +15 minutes. Equality is Present; later submissions before end are Late.
- For 10:00–12:00: 09:44 rejects; 09:45 opens with 10:15 deadline; opening 10:20 gives 10:35; opening 11:50 gives 12:05 but check-in still ends 12:00.
- Tutor may close early. Unsubmitted rows remain null while open and become Pending Absent/Excused only on closure or explicit manual finalisation.
- Manual recording never fabricates self-service opening or check-in times. Recording one student leaves other outcomes unresolved. Manual finalisation is explicit and requires an ended class.
- Individual/bulk verification requires an ended, finalised, non-cancelled, unsuspended roster. Unresolved outcomes cannot be verified; unchanged Verified records create no duplicate verification history.
- Corrections require a meaningful reason and matching version. Tutor authority expires after scheduled end +10 Malaysia calendar days; equality is allowed. Correction resets verification, preserving the earlier evidence in before_values.
- Existing QR/PIN check-in time and recording method survive corrections. A manual Present record without check-in evidence stays method=manual and checked_in_at=null.
- Admin write permission is unconfirmed and denied. A staff email suffix never grants authority.
- Cancellation excludes reporting and invalidates self-service without deleting evidence. Unexpected schedule, assignment, publication or term changes suspend the window.
- Review resumes only after M1 restores the original schedule/assignment and an authorised tutor records a reason. Review neither reopens a closed window nor extends any deadline.
- Applicable committed approved leave converts Absent to Excused, preserving Present/Late. Historical verification becomes Pending, with previous verification retained in history.
- Official percentage = (Present + Late + Excused) / reportable total ×100. The complete roster must currently be resolved and Verified. A zero denominator returns null.
- No delete API, GPS, biometric, device tracking, late penalty or duplicate notification logic is implemented.

## 12. Step-by-Step System Execution Flows

### Opening and student check-in

1. Existing M7 middleware resolves an active database user and normalised role.
2. OpenAttendanceRequest and AttendanceWindowPolicy check the assigned tutor.
3. AttendanceService::open locks ClassSession, validates academic eligibility and explicit time semantics, rejects an existing window, and freezes one roster.
4. The same transaction stores immutable schedule/deadline snapshots, hashed/encrypted PIN and an attendance.opened event.
5. Authorised tutor GET credentials issues a signed current 30-second QR plus the encrypted PIN redisplay. Headers prohibit caching.
6. Student submits method and credential in the body. AttendanceLifecycleService::checkIn resolves the student's profile, locks session → window → record and requires frozen membership.
7. The QR/PIN Strategy validates only its credential. Shared logic checks lifecycle/end, duplicates, computes Present/Late from the persisted deadline, and saves Pending evidence plus history atomically.
8. Invalid PIN attempts commit their counter before the controller raises 422/429; valid attendance and secrets are never overwritten by an invalid retry.

### Closure, verification and correction

1. Tutor close or attendance:finalize-expired locks the same parent/window.
2. Resolve only unresolved rows as Absent or applicable approved-leave Excused; preserve submitted outcomes.
3. Close/finalise, invalidate credentials and store history together.
4. After scheduled end, tutor verifies an individual record or the whole resolved roster. Bulk operations share an operation_id and roll back together on failure.
5. Correction checks object authority, persisted deadline, version and reason. Store before/after values, reset current verification and increment version.
6. Reporting excludes the entire session until the corrected row is verified again.

### Leave and audit

A service POST can return deferred 202 before M3 commits approval. The periodic leave command later reads committed approved records and reconciles existing finalised absences only. No future/unopened roster is created.

Local change history commits with attendance. AttendanceAuditDeliveryService can deliver only outside an attendance transaction, with a real existing actor and an explicit disabled-by-default flag. No automatic external delivery or successful blockchain anchoring is claimed.

## 13. Sequence Diagrams

~~~mermaid
sequenceDiagram
    actor T as Tutor
    actor S as Student
    participant API as M2 API
    participant DB as Selected DB
    participant Strategy as QR/PIN Strategy
    T->>API: POST session/open (existing JWT)
    API->>DB: BEGIN; lock ClassSession; freeze window/roster/history
    DB-->>API: COMMIT
    T->>API: GET credentials (no-store)
    API-->>T: Expiring signed QR + authorised PIN
    S->>API: POST check-ins {method, credential}
    API->>DB: BEGIN; lock session/window/record
    API->>Strategy: valid(window, credential, serverNow)
    Strategy-->>API: true/false
    API->>DB: Save outcome/evidence/history or failed PIN count
    DB-->>API: COMMIT
    API-->>S: Pending Present/Late or 4xx
    T->>API: Close, then verify after class end
    API->>DB: Finalise and later verify atomically
    Note over API,DB: M6 external calls never run inside attendance transaction
~~~

~~~mermaid
sequenceDiagram
    participant M3 as M3 approval transaction
    participant M2 as M2 excuse endpoint
    participant Job as M2 leave command
    participant DB as Shared application DB after approved deployment
    M2->>DB: Read committed approval
    DB-->>M2: Still pending/not visible
    M2-->>M3: 202 deferred, synced=false
    M3->>DB: COMMIT approved leave
    Job->>DB: Read approved scopes and lock existing attendance
    Job->>DB: Absent→Excused, verification Pending, immutable change
~~~


## 14. API Endpoints and Request/Response Examples

### Existing M7 authentication

M2 reuses GoogleIdentity/GoogleLoginController, existing POST /api/auth/google, DevLoginController POST /api/auth/dev-login, ApiJwt and AuthenticateAttendChainApi. Hosted domains are tarc.edu.my for staff and student.tarc.edu.my for students. The database role/status and actual academic/faculty relationship control permissions. Existing middleware maps admin to faculty_admin; M2 introduces no alternative mapping.

API_JWT_SECRET is configured, verified without its value. Tests use random in-memory signing secrets. Missing/invalid/expired tokens and suspended users are covered. Parent access is read-only through existing M5 linkage. Internal service credentials are accepted only for the two integration operations.

All paths below start with /api/attendance and use the existing JSON envelope:

~~~json
{"status":200,"success":true,"message":"Request completed successfully.","data":{},"meta":{"timestamp":"2026-12-06T02:00:00Z"}}
~~~

Operational instants are ISO-8601 UTC. Raw academic clocks are explicitly named academic_starts_at_raw/academic_ends_at_raw and must not be treated as UTC before M1 confirms their interpretation. Resource outcome can be null; verification is pending/verified. IDs/version/counts are numeric. Credential fields appear only in authorised no-store credential responses.

| Method / path | Route name after attendance. | Actor and response |
|---|---|---|
| GET /sessions | sessions.index | Student own eligible/frozen sessions; tutor current/historical; scoped admin; paginated sessions |
| GET /sessions/{session} | sessions.show | Object-authorised detail; student own_record only |
| GET /sessions/{session}/roster | sessions.roster | Authorised tutor/scoped admin; paginated safe records, student names/numbers |
| POST /sessions/{session}/open | sessions.open | Assigned tutor; 201 window; duplicate 409 |
| POST /sessions/{session}/close | sessions.close | Authorised current/historical tutor within deadline; reason; closes opened window |
| GET /sessions/{session}/credentials | sessions.credentials | Authorised tutor; active window; no-store PIN + QR |
| POST /sessions/{session}/pin/regenerate | sessions.pin.regenerate | Authorised tutor; active window; new PIN and QR version, unchanged deadlines |
| POST /sessions/{session}/check-ins | sessions.check-ins | Authenticated frozen-roster student; 201 Pending Present/Late |
| POST /sessions/{session}/manual-records | sessions.manual-records | Authorised tutor within deadline; reason; no fabricated check-in |
| POST /sessions/{session}/finalize | sessions.finalize | Authorised tutor; manual-only roster, ended class, reason; explicit completion |
| POST /sessions/{session}/review | sessions.review | Authorised tutor within deadline; reason; restore only after M1 restores frozen schedule/assignment |
| POST /records/{record}/verify | records.verify | Authorised tutor; individual ended/finalised resolved outcome |
| POST /sessions/{session}/verify | sessions.verify | Authorised tutor; transactional all-or-nothing bulk |
| PATCH /records/{record} | records.update | Authorised tutor; reason/outcome/version; version conflict 409 |
| GET /records/{record}/changes | records.changes | Own student or authorised tutor/scoped admin; paginated immutable change history |
| GET /my-records | my-records | Student only; own rows plus official_summary and pagination |
| GET /analytics-summary | analytics-summary | Scoped student/tutor/admin/linked parent or explicit internal service; records/recent_sessions/diagnostics |
| POST /excuse-from-leave | excuse-from-leave | Internal service only; committed approval reconciliation or deferred 202 |

Session list/roster support page/per_page (1–100), academic_term_id, course_offering_id and inclusive original-session date_from/date_to where applicable. Session list is ordered by starts_at then ID. my-records supports academic_term_id, course_offering_id, course_id, date range, outcome (including unresolved), verification_status and pagination; ordering is descending session ID/record ID. GET /sessions also distinguishes not_recorded academic sessions that have no attendance row yet.

Summary supports existing M4 academic_term_id, faculty_id, course_offering_id, date_from/date_to, threshold and limit (1–500), plus course_id/student_id. threshold is accepted for compatibility but warning decisions remain M4-owned. All actor scopes apply before filters. Service access never enables management routes. Summary response limit is applied after aggregation; pagination reports total_groups/truncated.

### Request/response bodies

~~~json
{"method":"pin","credential":"<six-character-PIN>"}
~~~

~~~json
{"method":"qr","credential":"<current-signed-QR-token>"}
~~~

Do not submit student_id, role, actor_user_id, outcome or checked_in_at on check-in. The server resolves identity/time/outcome. Successful data contains id, student_id, class_session_id, outcome, verification_status, recording_method, checked_in_at, recorded_at, verified_at and version. A duplicate resolved attendance returns 409.

Authorised credentials data shape (illustrative placeholders, no active credentials):

~~~json
{"window_id":123,"pin":"<six-character-PIN>","qr":{"credential":"<signed-token>","expires_at":"2026-12-06T02:00:30Z","rotation_seconds":30}}
~~~

Manual recording:

~~~json
{"student_id":123,"outcome":"present","reason":"Student experienced a technical check-in issue."}
~~~

Close/finalize/review require a reason; verification bodies are empty. Correction:

~~~json
{"outcome":"late","reason":"Tutor reviewed the student's arrival evidence.","version":3}
~~~

History returns UUID event_id/operation_id, event_type, actor_type/user ID, before_values, after_values, reason, occurred_at and local audit_delivery_status. It never returns PIN/QR values. Parent users do not have direct history/management routes.

M3 service request may include its existing scope fields, but only leave_request_id selects the committed database approval. The service ignores the caller's submitted outcome/status. Before approval is visible:

~~~json
{"status":202,"success":true,"message":"Approval is not visible as committed approved leave; the reconciliation command will recheck.","data":{"result":"deferred","synced":false,"changed_records":0},"meta":{"timestamp":"<server-UTC>"}}
~~~

An approved visible request returns result=reconciled, synced=true, changed_records=N. N may be zero when nothing eligible exists; this does not create future/unopened attendance.

Summary rows contain student_id/student_user_id/student_number/student_name/student_email; academic_term_id/code; faculty_id/code; programme_code; academic_group_id/label; course_offering_id/offering_code; course_id/code/name; class_id/code/type; teacher_name; total_scheduled_sessions/completed_sessions; total_sessions; present_count/late_count/absent_count/excused_count; attendance_percentage; pending_verification_sessions/reportable_sessions/unrecorded_sessions.

Recent rows always include student_id, session_id, course code/name, class code/type, session_date, venue_code, academic status, starts_at, ends_at, attendance_status, verification_status, checked_in_at and official_reportable. Pending evidence is visible without being counted in official totals.

### HTTP status conventions

401 missing/invalid authentication; 403 actor/object scope denied; 404 unknown bound model; 409 lifecycle/version/duplicate conflict; 422 input/timing/credential validation; 429 failed PIN or route throttle; 503 explicit time configuration unavailable. Existing middleware strips internal exception/debug details.

Historical Phase 3 lacked a visible dev-login environment gate. The incoming 55c51d0 teammate commit now guards it to local/testing; M2 did not edit M7. The default is now shared MySQL and existing local dev-login/JWT reads passed for real accounts. Google browser sign-in remains unverified; labelled shared sample imports are verified separately.

## 15. Design Patterns and Actual Code Examples

### Strategy — implemented

app/Contracts/Attendance/AttendanceCheckInStrategy.php defines:

~~~php
public function valid(AttendanceWindow $window, string $credential, CarbonImmutable $now): bool;
~~~

QrCheckInStrategy validates window/version/bucket/signature/expiry; PinCheckInStrategy validates six digits and Hash::check. AttendanceLifecycleService::checkIn selects the Strategy and retains shared identity, timing, locks, duplicate prevention, outcome and persistence. Adding a method requires a Strategy and allowed selection/validation, without copying the workflow.

### Service Layer and dependency injection — implemented

Controllers orchestrate HTTP and Resources; constructor-injected services own business rules. AttendanceEligibilityService reads M1, AcademicSessionTimeResolver interprets clocks, AttendanceLifecycleService coordinates mutations, AttendanceReportingService produces official summaries.

### Transactional outbox/history — implemented

AttendanceHistory::record writes UUID event_id/operation_id and before/after values within the same attendance transaction. Delivery status initially remains pending. A committed attendance operation therefore retains durable delivery intent if an external provider fails. This is not a separate blockchain ledger or exactly-once external delivery.

### MVC / existing model hooks

Models encapsulate relationships/casts and immutable evidence hooks; controllers route HTTP to services; Resources present JSON consumed by the Phase 6 M2 frontend. The existing Eloquent updating/deleting hooks protect frozen values and local history. No new Laravel Observer class or domain event bus is claimed. Explicit history calls make the transaction boundary clear and avoid duplicating M6 observers.

## 16. Security Measures and Implementation

M2 reuses existing JWT Bearer middleware and admin→faculty_admin role normalisation. OAuth hosted domains identify institutional sign-in; database role/status, linked profile, class assignment/history and faculty scope grant authority. Students cannot supply actor IDs or outcomes during check-in. Parents can read only children linked through User::children; they cannot use management routes.

M2 policies enforce object ownership. Controller/service checks re-evaluate tutor authority inside locks. Form Requests validate method/credential, positive IDs, bounded pagination and meaningful reasons (trimmed, 10–1000 characters, containing a letter). Manual selection of student_id is tutor-only and must match the frozen roster. Corrections require a matching version.

QR uses HMAC-SHA256 with the existing Laravel encryption key and a domain-separated M2-QR-v1 prefix. Payload contains only window ID, credential version, 30-second bucket and expiry. It contains no student identity or JWT secret. Signature comparison uses hash_equals; tokens are valid only in their current bucket and before the persisted class end. Raw QR tokens are never stored in history.

PIN is cryptographically generated as a six-character numeric string, including leading zeroes. Hash::make validates; the encrypted cast supports authorised tutor redisplay. Normal model JSON hides PIN/hash/ciphertext/versions. Credential endpoints use Cache-Control: no-store, private and Pragma: no-cache. Send credentials only in request bodies/authorised responses, over HTTPS in deployment.

PIN attempt limits are database-backed, independent of an array/file cache: maximum five failed attempts per authenticated student/window per fixed UTC minute and 100 failed attempts across a window per fixed UTC minute. All counters share the window lock, so increments cannot race. The sixth attempt returns 429; incorrect attempts return 422. The next fixed minute resets eligibility; this is a fixed-minute limiter, not a rolling-window claim. Counter rows contain actor/window/bucket/count, never the attempted PIN.

Lock order is ClassSession → AttendanceWindow → AttendanceRecord. Unique window/session/student constraints back up checks. Automatic and manual closure, check-in, regeneration, correction and reconciliation use the same locking order. MariaDB workers test real simultaneous contention; SQLite does not prove InnoDB race handling.

Eloquent queries use bindings and allowlisted fields; normal attendance APIs expose no raw exception details. External audit failure messages are sanitised. Local history may contain attendance details/reasons for authorised review; the prepared M6 payload contains event/operation IDs only, with anchoring and AI off. System events have a null actor, never a fabricated user.

Tests reject remote hosts, application schema names, unknown server identity and non-empty fixture schemas before migrations. The concurrency worker additionally requires test-fixture identities. Its secrets travel only through inherited process environment and never appear in command-line output. It is a test helper, not an HTTP endpoint.

Operational limitations: fixed QR/PIN can be shared; neither proves physical presence. Eloquent history immutability does not stop a privileged direct SQL writer. M1 does not necessarily acquire M2 locks, so unexpected source changes are rechecked/suspended when observed rather than claiming a cross-module distributed lock.

## 17. Integration with Other Modules

M2 consumes existing academic sessions, tutor assignments, published timetables, academic-group membership, term/course relationships and venue overrides. It does not create academic records. AcademicSessionTimeResolver interprets raw M1 DATETIME clocks as Malaysia wall-clock values and persists M2 UTC snapshots; global UTC configuration remains unchanged.

The existing M7 JWT middleware supplies the authenticated user. M2 policies enforce assigned/historical tutor authority, own-student access, linked-parent summary filtering and faculty-scoped administrative reads. Administrative writes remain denied unless explicitly confirmed. Identity and authority never come from a request body or an email suffix.

M3 integration is POST /api/attendance/excuse-from-leave with existing server-to-server authentication. M2 accepts a referenced committed approved leave, matches student/date and optional term/course/session scope, preserves genuine Present/Late, reconciles finalised Absent to Excused, retains provenance and resets verification. An unavailable approval returns 202 deferred/synced=false. Periodic committed-leave reconciliation is idempotent. Revoking previously accepted leave is not silently inferred.

M4/M5 consume GET /api/attendance/analytics-summary. Existing identity, term, faculty, programme, course/offering, class, counts and rate fields are preserved. Every record/recent-session row identifies its student; linked parents cannot expand beyond their children. No reportable data yields percentage=null. Official totals require ended, published, non-cancelled, finalised, unsuspended sessions with a fully verified frozen roster. Late and Excused count as attended. Additional punctuality, low_attendance and demonstration fields are additive. Consumer activation is separate from M2's supported contract.

M6 integration is a disabled delivery adapter behind durable local AttendanceHistory events. Event UUID, operation UUID, before/after state, reason, actor and timestamps are committed atomically with attendance. The prepared external payload contains event/operation IDs only; anchoring/AI are not enabled. Actorless events are deferred and ambiguous retries require a confirmed idempotency contract. Synthetic provenance permanently excludes sample-window events, including later operations on those windows. No blockchain anchoring is claimed.

Phase 6 M2 pages consume the same supported contract through the existing authenticated transport. Shared historical browser reads and isolated state-changing browser workflows are verified separately. External consumer/delivery activation remain separate integration boundaries.

## 18. Database Configuration and Test Database Isolation

### Database contexts — current default and historical development file

| Context | Verified configuration | Permitted work |
|---|---|---|
| Historical pre-switch default | SQLite at its existing local file | Kept as development/recovery context; observed fingerprint caveat recorded in Phase 4 |
| Current application default | mysql, reusing existing secure shared connection values | Phase 4 approved switch; shared verification read-only, no attendance writes |
| Isolated local tests | 127.0.0.1:3306, attendchain_m2_test, MariaDB 10.4.32 | Authorised dependency/M2 migrations and transactional fixtures |
| Shared team database | 202.186.66.2:14875, attendchain, MySQL 8.4.13 | Read-only connectivity, schema and specified-account verification |

Local MariaDB success does not prove M2 execution compatibility on remote MySQL 8.4.13. The two approved M2 migrations have now run against shared MySQL; no write-based automated test or sample attendance request ran there.

### Existing environment preserved

The actual file is C:\xampp\htdocs\attendchain\.env. There is no sibling C:\xampp\htdocs\attendchain.env. The existing ignored file is reused; it was not replaced.

DB_CONNECTION, DB_DATABASE, APP_KEY, OAuth and M4/M5/M6/M7 configuration were preserved. The user configured private local/shared credentials and the team JWT secret directly. No credentials were guessed and no database account was created or changed.

Approved missing non-secret values were added. Four identical shared M2 definitions later appeared twice during manual configuration; only the duplicate copies were removed after proving the complete parsed environment configuration was unchanged. Current M2 names are unique:

~~~dotenv
M2_SHARED_MYSQL_HOST=202.186.66.2
M2_SHARED_MYSQL_PORT=14875
M2_SHARED_MYSQL_DATABASE=attendchain
M2_SHARED_MYSQL_USERNAME=attendchain
M2_MYSQL_TEST_HOST=127.0.0.1
M2_MYSQL_TEST_PORT=3306
M2_MYSQL_TEST_DATABASE=attendchain_m2_test
M2_MYSQL_TEST_ENABLED=true
~~~

Private names: M2_SHARED_MYSQL_PASSWORD, M2_MYSQL_TEST_USERNAME, M2_MYSQL_TEST_PASSWORD. No values are documented. The enable flag was set only after local connection/server/empty-schema checks passed. An explicitly configured empty local password differs from inferring a missing password is empty.

### SQLite tests

AttendanceTestCase selects an in-process m2_test SQLite :memory: connection. It does not read/write the application's SQLite file. Disposable migrations prepare dependencies/M2; fixtures run in a rollback transaction. Application/test signing keys are generated in memory for isolated authentication tests.

### Local MySQL/MariaDB tests

AttendanceMySqlFoundationTest inherits 30 feature cases: original 26 plus four authentication cases. It reads only M2_MYSQL_TEST_* and never inherits DB_URL or shared credentials.

Tests\Support\AttendanceMySqlTestGuard checks:

1. Explicit enablement in the opt-in suite.
2. Loopback host only: 127.0.0.1, ::1, or localhost normalized to 127.0.0.1.
3. Valid port and dedicated attendchain_m2_test or approved underscore-suffixed name.
4. No match to configured application/shared database names.
5. Explicit username and password string; absence never becomes an inferred empty password.
6. Server @@hostname matches the local machine; preflight verified port 3306.
7. Table inspection explicitly targets this schema; Laravel's default cross-schema metadata listing is not used.
8. An unrecognised nonempty schema is rejected.
9. A migrated test schema must contain no application/fixture rows. Only the migration ledger and M1's single infrastructure lock row are allowed.

The dedicated local name was unused and was created under user authorisation. Existing dependency migrations and M2 ran only there. All four M2 tables are InnoDB. Users, students, tutors, windows, records and events had zero fixture rows after tests; migration/lock infrastructure persists.

The helper's regression test attaches another disposable SQLite schema containing data and verifies it is not inspected or modified. This is helper evidence; the separate MariaDB suite provides actual engine evidence.

The guard deliberately supports local XAMPP, not a remote/container server. It is not cryptographic server attestation. Sequential tests alone do not prove races; Phase 2 adds actual MariaDB worker contention scenarios. No application/default or shared-server database reset, wipe, truncation, seeder or destructive test was performed.

### Shared read-only verification

A separate PDO connection used M2_SHARED_MYSQL_* while Laravel's default remained SQLite. It started an explicit READ ONLY transaction, inspected required schema/account relationships and rolled back.

- Shared version: MySQL 8.4.13.
- No missing required existing M1/M3/M7 fields in the checked integration contracts.
- At the initial read-only investigation, M2 tables/history were absent. The later authorised deployment is recorded in Section 20.
- That read-only investigation changed nothing. Later deployment created only four M2 tables and two migration entries; no remote database was created.

| Authorised account | Actual role/status | Actual relationship evidence |
|---|---|---|
| focs@tarc.edu.my | admin / active | Admin profile and faculty scope; 1,111 scoped published non-cancelled sessions |
| ooijk-wm23@student.tarc.edu.my | student / active | Linked student/group eligibility; 166 published non-cancelled sessions |
| awks@tarc.edu.my | tutor / active | Linked tutor/assignment; 155 published non-cancelled sessions |

Counts are a snapshot of published non-cancelled lessons, not proof of current/future timing or attendance. The student/tutor are not assumed eligible for every class. Full shared M2 HTTP integration remains undeployed: the local app stays SQLite, and shared M2 migrations require separate approval.


### Phase 2 configuration verification

No .env value was changed in Phase 2. DB_CONNECTION=sqlite and DB_DATABASE=C:/xampp/htdocs/attendchain/database/database.sqlite, APP_KEY, API_JWT_SECRET, OAuth and teammate settings are preserved. The existing .env remains Git-ignored.

attendance:check-shared-schema uses separate PDO M2_SHARED_MYSQL_* credentials and START TRANSACTION READ ONLY. Shared MySQL 8.4.13 has compatible indexed unsigned BIGINT/InnoDB parent keys for all eight referenced tables. The command reports existing/absent M2 table names and only whether API_JWT_SECRET is configured, then rolls back. Initial tables were absent; all four are present after the deployment below. Additional read-only verification confirmed shared default InnoDB and zero missing required integration columns across M1/M3/M7/link tables. It never switches Laravel's default or runs migrations/data writes.

The new MariaDB suite uses the same local guard. Its concurrency case commits isolated fixtures so separate workers can see them, validates the dedicated server/schema again before fixture-only cleanup, and retains migrations plus the M1 infrastructure lock. Ordinary cases roll back.

The final production destination is the same team shared MySQL database; local schemas are testing only. Deployment and default-switch approvals remain separate.

### Historical default-switch proposal — approved and executed in Phase 4

Successful schema deployment alone does not switch the application or prove live API integration. After deployment and a separate explicit approval, the existing ignored .env would need only these application connection names reviewed:

| Variable | Approved future source / intent |
|---|---|
| DB_CONNECTION | sqlite → mysql |
| DB_HOST | Existing M2_SHARED_MYSQL_HOST |
| DB_PORT | Existing M2_SHARED_MYSQL_PORT |
| DB_DATABASE | Existing M2_SHARED_MYSQL_DATABASE |
| DB_USERNAME | Existing M2_SHARED_MYSQL_USERNAME |
| DB_PASSWORD | Existing secure M2_SHARED_MYSQL_PASSWORD; never print/copy into a tracked file |

Review an existing DB_URL/config cache before a switch because it can override individual connection fields; no such value is printed or changed here. Preserve APP_KEY, API_JWT_SECRET, OAuth, teammate settings and all M2_MYSQL_TEST_* variables. Keep the existing SQLite file at C:/xampp/htdocs/attendchain/database/database.sqlite untouched for development; retain that reference even though an approved future DB_DATABASE would select MySQL. Handle configuration-cache changes only in the approved switch step.

M2 models continue using Laravel's selected application connection. Tests explicitly substitute their own connection before migration/fixtures, and the local MariaDB guard enforces loopback/dedicated schema/local hostname/empty data; the shared server cannot satisfy these checks. Do not run automated tests, seeders or resets against production after a switch.

At the end of Phase 3 no default-switch had occurred. Phase 4 later approved and changed only six default DB values; all unrelated settings/keys remain preserved. Current results and drift caveats are in Section 17.

## 19. Automated Testing and Actual Test Results

### Latest Phase 4 verification (6 December 2026)

| Selection | Tests | Assertions | Outcome |
|---|---:|---:|---|
| SQLite foundation, lifecycle, time resolver, isolation and compatibility | 113 | 592 | Pass; no skips |
| Guarded local MariaDB foundation/lifecycle/compatibility and concurrent workers | 89 | 583 | Pass; no skips |
| Combined latest totals from separate database-specific runs | 202 | 1,175 | All pass |
| Preserved Phase 3 baseline, rerun after default switch | 200 | 1,163 | Passed before final venue case |
| Preserved completed Phase 2 baseline | 194 | 1,067 | Passed before compatibility additions |
| Preserved Phase 1 baseline before Phase 2 tests | 85 | 476 | Pass |

The final runs preserve all 200 existing executions and add one venue override regression per database (two executions /12 assertions). Process-level SQLite memory bootstrap keeps tests isolated after the default switch; actual MariaDB concurrency and unchanged M5 gateway compatibility cases remain included. All 46 M2 PHP files passed php -l; Pint --test and git diff --check passed. No M2 test was skipped.

AttendanceFoundationTest and AttendanceMySqlFoundationTest preserve the original 30 feature cases per engine. AttendanceTestCase now owns their same graph/setup/rollback. AttendanceLifecycleTest adds QR, PIN, timing, closure, manual finalisation, verification, correction/versioning, leave scopes, analytics, parent scope, audit failure and review tests. AttendanceMySqlLifecycleTest runs those cases against actual MariaDB plus a real concurrent-worker test. Unit tests cover explicit UTC/Malaysia interpretation and the database guard.

The MariaDB concurrency case commits isolated fixtures only after server/name/empty-data safeguards. Separate PHP workers connect to the same guarded local schema, announce READY, and wait behind the parent session row lock. Tests cover duplicate check-in (one success/one 409), check-in versus close, and check-in versus PIN regeneration. Test-only cleanup removes only fixtures in the verified dedicated schema, retaining migrations and the M1 infrastructure lock. This is engine-level concurrency evidence, not a claim that all cross-module races are solved.

M2 verification remains isolated from unrelated module test suites. Current complete M2 results are recorded in Phase 6.

## 20. Installation and Execution Commands

### Local execution and tests

Use the new repository exclusively. XAMPP MySQL must run for MariaDB tests. Existing vendor dependencies are already installed; do not update packages or run npm.

~~~powershell
Set-Location C:\xampp\htdocs\attendchain
$php = 'C:\xampp\php\php.exe'
$env:APP_BASE_PATH = 'C:\xampp\htdocs\attendchain'
& $php artisan --version
& $php artisan route:list --path=attendance
& $php artisan serve --host=127.0.0.1 --port=8000
~~~

Run serve in its own terminal. In a second terminal, use the same php and APP_BASE_PATH setup.

~~~powershell
& $php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --no-progress --do-not-cache-result tests/Unit/Attendance tests/Feature/Attendance/AttendanceFoundationTest.php tests/Feature/Attendance/AttendanceLifecycleTest.php
& $php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceMySqlFoundationTest.php tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php
& $php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --no-progress --do-not-cache-result --filter test_real_mariadb_concurrent tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php
& $php artisan attendance:check-shared-schema
~~~

Commands attendance:finalize-expired and attendance:reconcile-leave operate on the selected application's database. They modify M2 rows, so do not run them against shared production until deployment/write approval. Tests invoke them only on isolated fixtures. AttendanceServiceProvider schedules them every minute/every five minutes using withoutOverlapping; production needs a persistent scheduler cache and a running Laravel schedule worker/task. The ordinary application currently uses the database cache store; isolated probes/tests use process-only array cache. Cache overlap locks are separate from database transaction locks; database row locks/idempotency remain the correctness safeguards.

~~~powershell
# Run only in an approved selected development/deployed application environment:
& $php artisan attendance:finalize-expired
& $php artisan attendance:reconcile-leave
& $php artisan schedule:work
~~~

There is no scheduled M6 audit delivery while its contract is unresolved.

### Obtain an existing local development token without printing it

~~~powershell
$accountEmail = '<authorised-existing-account-in-selected-database>'
$login = Invoke-RestMethod 'http://localhost:8000/api/auth/dev-login' -Method Post -ContentType 'application/json' -Body (@{ email = $accountEmail } | ConvertTo-Json)
$headers = @{ Authorization = 'Bearer ' + $login.data.access_token; Accept = 'application/json' }
Invoke-RestMethod 'http://localhost:8000/api/attendance/sessions' -Headers $headers | Select-Object status, success, message
~~~

In Postman, use a local unsaved/private Bearer token variable. Do not export token-bearing environments. Select an actually assigned session returned by the API. Fetch tutor credentials only into memory; do not paste them into this guide/screenshots/logs. Example check-in after independently authenticating the student:

~~~powershell
$credentialReply = Invoke-RestMethod ("http://localhost:8000/api/attendance/sessions/{0}/credentials" -f $sessionId) -Headers $tutorHeaders
$body = @{ method = 'qr'; credential = $credentialReply.data.qr.credential } | ConvertTo-Json
$result = Invoke-RestMethod ("http://localhost:8000/api/attendance/sessions/{0}/check-ins" -f $sessionId) -Method Post -Headers $studentHeaders -ContentType 'application/json' -Body $body
$result | Select-Object status, success, message
Remove-Variable credentialReply, body, login, headers, tutorHeaders, studentHeaders -ErrorAction SilentlyContinue
~~~

tutorHeaders/studentHeaders must come from separate existing M7 logins, never a supplied role/student ID. Real timed operations remain disabled until the M1 time interpretation is confirmed.

### Controlled shared MySQL deployment — reviewed procedure and actual completed execution below

The final application uses the team's same MySQL database, not the isolated local test schema. Required migration order is:

1. database/migrations/2026_12_06_000401_create_m2_attendance_tables.php
2. database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php

Migration 000401 depends on existing users, tutors, faculties, students, student_group, academic_groups, class_sessions and leave_requests, each with compatible indexed unsigned BIGINT IDs and InnoDB. Migration 000402 references attendance_windows/users. The read-only preflight verified these parent keys against shared MySQL 8.4.13; the initial absence of all four M2 tables was verified; the completed deployment result below supersedes that initial state. Shared default_storage_engine=InnoDB was verified read-only. Recheck it before migration 000401 and review charset/SQL mode privileges with the authorised operator. MySQL DDL is not transactionally rolled back like attendance DML: an interrupted deployment needs inspection, not an automatic rerun/reset.

Before any remote DDL:
- Obtain explicit user approval for the exact two migration paths and team coordination/maintenance window.
- Authorised operator takes and verifies a recoverable backup; review pending migrations and concurrent schema activity.
- Run read-only preflight again. Inspect existing migration ledger/table absence and approve schema CREATE/ALTER/FK privileges.
- Review the SQL with --pretend first. Apply only the two whitelisted M2 paths, never all pending migrations.
- Keep the application .env DB_CONNECTION=sqlite and its DB_DATABASE unchanged during schema deployment.

Exact PowerShell/PHP bootstrap template below uses a transient named connection from existing M2_SHARED_MYSQL_* values. It does not persist credentials/default changes. Keep $apply=false for review; changing it to true and executing is allowed only after explicit approval.

~~~powershell
$apply = $false
$env:M2_APPROVED_SCHEMA_APPLY = if ($apply) { '1' } else { '0' }
@'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\Artisan::call('attendance:check-shared-schema') !== 0) {
    echo Illuminate\Support\Facades\Artisan::output();
    exit(1);
}
$connection = config('database.connections.mysql');
$connection['url'] = null;
foreach (['host','port','database','username','password'] as $name) {
    $value = env('M2_SHARED_MYSQL_'.strtoupper($name));
    if ($value === null || $value === '') { exit(2); }
    $connection[$name] = $value;
}
config(['database.connections.m2_shared_deployment' => $connection]);
$apply = getenv('M2_APPROVED_SCHEMA_APPLY') === '1';
foreach ([
    'database/migrations/2026_12_06_000401_create_m2_attendance_tables.php',
    'database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php',
] as $path) {
    $options = ['--database' => 'm2_shared_deployment', '--path' => $path, '--force' => true];
    if (!$apply) { $options['--pretend'] = true; }
    $exit = Illuminate\Support\Facades\Artisan::call('migrate', $options);
    echo Illuminate\Support\Facades\Artisan::output();
    if ($exit !== 0) { exit($exit); }
}
'@ | & $php
Remove-Item Env:M2_APPROVED_SCHEMA_APPLY -ErrorAction SilentlyContinue
~~~

This earlier template was review-only in Phase 2. The later explicitly authorised scoped invocation and actual results are recorded below; do not rerun DDL blindly. The SQL file is an alternative schema submission, not a script to run after Laravel migrations. No sample insert script is needed because it would invent academic/user relationships; automated fixtures demonstrate data safely.

After authorised deployment, verify four M2 tables, foreign keys/indexes/InnoDB, only two M2 migration ledger additions and unchanged existing application row counts. Do not seed, reset, truncate, delete or run tests remotely. Read-only verification does not authorise write-based API demonstrations.

Only after successful deployment and a separate user approval may the existing application's default be switched to the shared MySQL values. Reuse its existing ignored .env, preserve all other team settings and M2_MYSQL_TEST_* isolation variables, and handle configuration-cache changes in that approved step. Do not copy shared credentials into source/terminal history. Live timing still needs M1 confirmation and M6 delivery remains disabled.


### Initial shared deployment hold and preflight — historical, superseded by the explicit risk acceptance below

The user conditionally approved only these exact files, then explicitly confirmed that team coordination and backup verification remain pending and instructed that deployment must not occur yet:

- database/migrations/2026_12_06_000401_create_m2_attendance_tables.php
- database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php

At that initial hold: ZERO shared migrations had executed and ZERO M2 tables were deployed. No shared schema/records changed, no sample attendance inserted, no migration repository created/updated, and no backup/restoration command executed.

| Pre-deployment condition | Actual result |
|---|---|
| Complete migration source review | Both up/down definitions read completely; up affects only M2-owned structures. Down is not authorised/executed |
| Exact target | Explicit transient connection to 202.186.66.2:14875 / attendchain; MySQL 8.4.13 |
| Existing parent dependencies | Eight referenced IDs verified unsigned BIGINT primary keys, indexed and InnoDB |
| Storage engine | Shared default InnoDB verified; additive PIN table explicitly selects InnoDB |
| Existing migration history | migrations queried read-only; zero 2026_12_06_000401/000402 entries. Latest observed existing entry is 2026_11_14_000203_create_class_replacement_requests_table, batch 10 |
| Conflicting/partial M2 tables | Zero: attendance_windows, attendance_records, attendance_record_changes, attendance_pin_attempts all absent |
| Exact SQL | Compiled each migration's up under DB::pretend, without migrator execution: 32 +5 statements. Every CREATE/ALTER target checked against four M2 table names |
| Parent schema/records | No ALTER target belongs to another module; FKs reference existing parents without changing their columns/indexes/records |
| Tests isolated | SQLite :memory: or guarded loopback attendchain_m2_test only; no shared automated tests |
| Team coordination | Pending; user explicitly says do not deploy yet |
| Recoverable backup / rehearsed recovery | Pending; no availability or successful restore assumed |
| Default application connection | Still SQLite and original DB_DATABASE path; deployment approval never included switching it |

The SQL review does not prove deployment. It calls migration up methods inside connection pretend mode, not an unrestricted Artisan migrate or a remote --pretend migration that might initialise a missing migration ledger. No CREATE/ALTER SQL was sent for execution.


### Proposed operator-reviewed backup and recovery procedure — NOT EXECUTED


For InnoDB logical backups, MySQL documents --single-transaction with --quick, explicit --routines/--events, and --result-file on Windows. Concurrent DDL can invalidate a consistent dump. Use a unique protected output file, because --result-file overwrites an existing destination even on error. [MySQL 8.4 mysqldump reference](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html).

Suggested review steps specific to this deployment:
1. Agree a team maintenance window and pause application writes/jobs and all schema changes through verification. Inventory all shared table engines, views, triggers, routines, events, dependencies and the migration ledger. The eight FK parents being InnoDB does not prove every shared table is transactional.
2. The authorised operator configures a protected backup-only login path/account and verified TLS transport. Do not put a password in the command, repository, environment examples, screenshots or conversation. Existing application credentials are not proof of backup privilege.

~~~powershell
# DATABASE OWNER REVIEW ONLY. Not executed or authorised to execute yet.
# Use a validated MySQL 8.4 executable and a protected preconfigured login path.
$dumpExe = '<approved-MySQL-8.4-mysqldump.exe>'
$backupFile = '<new-protected-backup-folder>/attendchain-before-m2-<unique-timestamp>.sql'
# Owner verifies directory, free space, restrictive ACL/encryption and unused filename first.
& $dumpExe --login-path=attendchain-backup --single-transaction --quick --routines --events --triggers --hex-blob --no-tablespaces --set-gtid-purged=OFF "--result-file=$backupFile" attendchain
# Owner checks LASTEXITCODE, safe warning/error output, file completeness and checksum.
~~~


4. Store the backup encrypted outside both Git repositories and OneDrive, with access limited to authorised database custodians. Preserve encryption/configuration keys separately through the team's secure process; future encrypted attendance PIN material requires the original APP_KEY. Never attach backup contents to this guide.
5. Restore the backup to a genuinely separate isolated MySQL server, never the shared host/schema or the local automated test schema. Verify server identity before connecting. An isolated server may use the same attendchain schema name to retain schema-qualified object references safely. MySQL client SOURCE can reload an SQL-format backup; avoid PowerShell input-redirection/encoding surprises. [MySQL SQL-format restoration](https://dev.mysql.com/doc/refman/8.4/en/reloading-sql-format-dumps.html).
6. Compare restored schema definitions, engines, FK/index inventory, views/routines/triggers/events, migration ledger and approved row-count/integrity checks against the backup point. Record checksum, timestamp/timezone, tool/server version, restore duration, verifier and secure backup reference. File existence alone is not a recoverability test.
7. Agree recovery responsibility and decision threshold before M2 DDL. If deployment fails, stop writes and capture state; the authorised operator chooses repair from the reviewed partial state or restoration to an isolated recovery server followed by an explicitly approved cutover. Do not overwrite production from this template. Preserve newer team changes through an agreed recovery/PITR plan rather than blindly replacing the shared database.
8. Supply confirmation to the user/team: approved window/contact, recoverable backup reference/date, successful restore verification and authorised recovery procedure. Only then can deployment resume.

At proposal time no backup availability was verified and none of this template was executed. The actual later backup used the installed native MySQL 8.0.46 client, is recorded below and passed artifact checks; a successful restore rehearsal or production restore/cutover is still not claimed.


### Current shared deployment result — COMPLETED under superseding user authorisation

The user expressly authorised proceeding without waiting for team coordination or prior backup confirmation, accepted the associated risk, and requested a backup if available permissions allowed. This supersedes the earlier hold recorded above. Team coordination was NOT confirmed and a full restore rehearsal was NOT performed; neither is claimed.

Actual authorised execution on 6 December 2026:
- Target: 202.186.66.2:14875 / attendchain, MySQL 8.4.13.
- Application default: SQLite throughout; original .env byte hash unchanged before/after deployment.
- Existing native client found: C:\Program Files\MySQL\MySQL Workbench 8.0 CE\mysqldump.exe, MySQL 8.0.46. No tool/dependency installed and no frontend command executed.
- A logical backup completed successfully over REQUIRED TLS (tool exit 0) before DDL. All 44 pre-existing database objects were inventoried; all base tables were InnoDB.
- Backup: C:\Users\shirl\.codex\backups\attendchain\20261206T125207Z-16bb4446\attendchain-before-m2.sql
- Backup size: 337,154 bytes. SHA-256: 2a67a0fd9f2a533a37b8347612c83dd714f8a577cfeadfca3fe104d829926791.
- The directory is outside both Git repositories and OneDrive. Inherited ACLs are disabled; only the current Windows user and SYSTEM have explicit FullControl with child inheritance. No encryption-at-rest claim is made.
- Private connection.cnf supplied credentials to the client without a command-line password; it was removed immediately after the backup check. No credentials or dump contents were printed.
- Checks passed: dump completion marker, every base-table CREATE definition, INSERT sections for every nonempty baseline table, byte count and checksum. This validates the artifact's completeness/integrity but is not a successful restore rehearsal.
- Private JSON manifests record original schema/counts, immediate pre-DDL row-content digests, reviewed migration SQL/source hashes, migration outcome and post-deployment checks. These are operational backup artifacts outside Git, not additional learning guides.

Actual backup command shape (protected paths set in the deployment shell; values of credentials never included):

~~~powershell
$backupDir = 'C:\Users\shirl\.codex\backups\attendchain\20261206T125207Z-16bb4446'
$optionFile = Join-Path $backupDir 'connection.cnf'  # Temporary protected file; already removed.
$dumpFile = Join-Path $backupDir 'attendchain-before-m2.sql'
& 'C:\Program Files\MySQL\MySQL Workbench 8.0 CE\mysqldump.exe' "--defaults-extra-file=$optionFile" --ssl-mode=REQUIRED --single-transaction --quick --routines --events --triggers --hex-blob --no-tablespaces --set-gtid-purged=OFF --column-statistics=0 "--result-file=$dumpFile" attendchain
~~~

Do not rerun that backup command with this filename: it would overwrite the verified backup. The credential file no longer exists. Use a newly approved timestamped destination for any later backup.

Before execution, target identity, eight FK parents, InnoDB, migration history and absence of conflicting M2 tables were rechecked. Both migration up methods were compiled under connection pretend mode; all 37 SQL statements targeted only attendance_windows, attendance_records, attendance_record_changes or attendance_pin_attempts. Those reviewed statements and source hashes are archived privately.

The deployment shell bootstrapped the existing Laravel application, registered a transient m2_shared_deployment connection using the existing M2_SHARED_MYSQL_* values (url=null), and invoked exactly:

~~~php
$exit = Illuminate\Support\Facades\Artisan::call('migrate', [
    '--database' => 'm2_shared_deployment',
    '--path' => [
        'database/migrations/2026_12_06_000401_create_m2_attendance_tables.php',
        'database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php',
    ],
    '--force' => true,
]);
~~~

This is one explicitly scoped invocation, not unrestricted migrate. Both approved paths ran in batch 11:
- 2026_12_06_000401_create_m2_attendance_tables — DONE (about 2 seconds).
- 2026_12_06_000402_create_m2_pin_attempts_table — DONE (about 390 milliseconds).
- Exit code 0. No unrelated pending migration executed; the existing migration repository was not recreated.
- No seed, sample insert, test, destructive reset, drop or rollback ran on shared MySQL.

### Actual post-deployment schema/data verification

Verification used SELECT-only reads in a READ ONLY transaction, not shared automated tests.

| Deployed M2 table | Columns | Indexes including MySQL FK-support indexes | Foreign keys | Engine | Rows |
|---|---:|---:|---:|---|---:|
| attendance_windows | 26 | 8 | 5 | InnoDB | 0 |
| attendance_records | 20 | 13 | 9 | InnoDB | 0 |
| attendance_record_changes | 20 | 9 | 4 | InnoDB | 0 |
| attendance_pin_attempts | 5 | 4 | 2 | InnoDB | 0 |

Every reviewed column name/type/nullability/default, declared primary/unique/secondary index and all 20 FK definitions/column pairs/RESTRICT deletion rules matched. The original migration ledger rows were preserved; only the two approved entries were appended in batch 11.

Before DDL, complete per-row hashes were sorted and combined into a private digest for each existing base table. After DDL, all 43 non-ledger pre-existing objects matched both their original SHOW CREATE definition hashes and their complete row-content digests/counts. Unexpected differences: ZERO. The only expected existing-table change was the migration ledger addition; no teammate academic, account, leave, notification or audit record was changed.

No migration failed and no migration source fix, targeted rollback, full restore or recovery was necessary. The read-only verification helper initially needed its regex to accept digits in m2_* identifiers and to normalise enum comma spacing; its first long piped form also needed compaction to avoid input truncation. These were checker issues, not database migration errors. Only SELECT verification was retried; no DDL was repeated.

Recovery remains scoped by the user's latest instruction: if a later M2-only failure requires repair, inspect actual state and external references first; recover only safely identified M2 structures created by the authorised deployment, preserving evidence. Stop for approval if another module or existing data would be affected. Do not run a full shared restore, broad migration rollback or reset from this guide. The logical backup and private verification manifests support operator-reviewed recovery; a restore rehearsal is still not claimed.

### Historical end-of-Phase-3 integration state after schema deployment

Schema deployment succeeded. Application integration is NOT complete:
- At that Phase 3 checkpoint Laravel still selected SQLite. Phase 4 separately approved and executed the default switch; current shared-read evidence follows in Section 17.
- Existing shared accounts and academic relationships remain preserved; no duplicate accounts or demonstration attendance were inserted.
- Frontend repository is unchanged. Final source/environment inventory matches its initial 266-file SHA-256 fingerprint, and Git status/diff remain clean.
- M2 local tests remain 200 executions /1,163 assertions passing. No automated tests ran against shared MySQL.
- No commit, push, frontend build/install/generation, other-module implementation edit or automatic Phase 4 work occurred.

The Phase 3 default-switch proposal (later approved and executed in Phase 4) was limited to DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD using the existing secure M2_SHARED_MYSQL_* values. Preserve APP_KEY, API_JWT_SECRET, all teammate/OAuth settings, the SQLite file and all M2_MYSQL_TEST_* values. At that Phase 3 checkpoint no default switch had been made; the approved Phase 4 switch is documented in Section 17.


### Phase 4 startup, isolated tests, demonstration and Git handover

These are commands for the authorised operator to review/run. No frontend startup/build/install, scheduler or Git staging/commit was executed during this work.

Backend terminal:

~~~powershell
Set-Location C:\xampp\htdocs\attendchain
$php = 'C:\xampp\php\php.exe'
$env:APP_BASE_PATH = 'C:\xampp\htdocs\attendchain'
& $php artisan --version
& $php artisan route:list --path=attendance
& $php artisan serve --host=127.0.0.1 --port=8000
~~~

Port 8000 already had a listener during verification. Do not start a duplicate or stop an unrelated process blindly; reuse/restart the owner's existing backend as appropriate after the approved environment switch. Fresh application boot and protected HTTP-kernel probes already verified the shared target. A listener's existence alone is not proof of an endpoint, database or browser integration.

Frontend terminal (separate Git repository, owner-run only while the agent keeps it read-only):

~~~powershell
Set-Location C:\xampp\htdocs\IP-frontend
npm run dev -- --host=127.0.0.1 --port=3000
~~~

package.json actually defines dev=vite; vite.config.ts sets port 3000. No npm install/update/build command is needed for this handover, and none ran. A Vite runtime may write ignored caches, so the agent did not start it under the read-only restriction. Source defaults to API http://localhost:8000/api in development and /api in production, overridable by VITE_API_BASE_URL. Runtime frontend environment/browser state remains unverified. Current backend CORS permits localhost:3000; review exact 127.0.0.1 origins for the chosen owner startup. Existing Google origins/client settings remain teammate configuration, not M2 edits.

The current shared default means normal Artisan M2 commands and scheduler tasks would use shared MySQL. Do not run finalize/reconcile/schedule:work as a “read-only check.” After timing and production-write approval, Laravel needs one running scheduler (for example & $php artisan schedule:work under an owner-managed local setup, or an approved scheduled schedule:run job). M2 registers minute expiry and five-minute leave reconciliation with withoutOverlapping; the existing daily M4 job remains unchanged. Persistent cache/locks and multiple HTTP workers are deployment requirements to consider. No scheduler was started here.

#### Complete test commands that remain safe after the default switch

Use a separate test terminal so process-only overrides never affect the owner’s application server or persisted .env:

~~~powershell
Set-Location C:\xampp\htdocs\attendchain
$php = 'C:\xampp\php\php.exe'
$env:APP_BASE_PATH = 'C:\xampp\htdocs\attendchain'
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:CACHE_STORE = 'array'
& $php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --no-progress --do-not-cache-result tests/Unit/Attendance tests/Feature/Attendance/AttendanceFoundationTest.php tests/Feature/Attendance/AttendanceLifecycleTest.php
& $php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceMySqlFoundationTest.php tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php
# Close this test terminal afterward; do not launch the production/default server from it.
~~~

SQLite is forced to :memory: before Laravel bootstrap; AttendanceTestCase then explicitly selects m2_test. The MariaDB subclasses validate only M2_MYSQL_TEST_* loopback/name/hostname/empty-data settings before migration/fixture work and select local m2_test. Concurrent workers inherit safe bootstrap settings and repeat local safeguards. A malformed/remote connection fails before test migrations. No test command uses the shared connection even though the application default now does.


#### Safe API/backend demonstration without fake shared attendance

1. Show existing real shared dev-login only in an authorised local environment; keep returned JWT in memory. The incoming M7 code rejects dev login outside local/testing.
2. Show protected GET sessions/detail/summary/own history and the real roles/profiles. Explain zero M2 rows and no official attendance percentage instead of inventing records.
3. Do NOT open, close, check in, correct, verify or run leave reconciliation against real shared lessons under the current read-only demonstration permission. Do not invoke a write just to obtain an expected error.
4. Demonstrate write flows through the isolated feature tests: test_qr_allows_multiple_authenticated_roster_students_and_no_duplicate; test_pin_leading_zeroes_stability_and_regeneration; test_check_in_uses_persisted_late_and_end_boundaries; test_manual_unopened_record_preserves_missing_open_and_check_in_times; verification/correction/leave/reporting/venue cases.
5. Run MariaDB test_real_mariadb_concurrent_check_in_closure_and_regeneration for actual separate-process locking evidence.
6. Explain that fixture writes roll back/are cleaned only in the dedicated local test schema. No fixture account or attendance record appears in shared MySQL.
7. Show the owner handover table and distinguish real existing M5 transport from unavailable M2 student/tutor screens. No actual browser QR scan, frontend submit or Google browser login was certified.

The current actual auth/API request examples in Section 14 still apply, but their real shared read results are now in the Phase 4 status section. Do not print login responses, PIN/QR, private environment copies or operational backup contents in a viva/demo.

#### Recommended M2-only staging/commit commands — NOT EXECUTED

The backend working tree contains preserved uncommitted Phase 1/2/3 M2 files. These are explicit M2-only paths; do not use git add . or git add -A and accidentally stage the external package-lock.json, environment or teammate files. Inspect current diff before proceeding; never discard pre-staged teammate work.

~~~powershell
Set-Location C:\xampp\htdocs\attendchain
git status --short
git check-ignore .env
$m2Paths = @(
  'MODULE_2_IMPLEMENTATION_GUIDE.md',
  'app/Contracts/Attendance',
  'app/Enums/AttendanceOutcome.php',
  'app/Enums/AttendanceVerificationStatus.php',
  'app/Enums/AttendanceWindowState.php',
  'app/Models/AttendanceWindow.php',
  'app/Models/AttendanceRecord.php',
  'app/Models/AttendanceRecordChange.php',
  'app/Services/Attendance',
  'app/Policies/AttendanceWindowPolicy.php',
  'app/Policies/AttendanceRecordPolicy.php',
  'app/Providers/AttendanceServiceProvider.php',
  'app/Http/Controllers/Api/AttendanceSessionApiController.php',
  'app/Http/Controllers/Api/AttendanceRecordApiController.php',
  'app/Http/Controllers/Api/AttendanceIntegrationApiController.php',
  'app/Http/Requests/Attendance',
  'app/Http/Resources/AttendanceWindowResource.php',
  'app/Http/Resources/AttendanceRecordResource.php',
  'app/Console/Commands/CheckAttendanceSharedSchema.php',
  'app/Console/Commands/FinalizeAttendance.php',
  'app/Console/Commands/ReconcileAttendanceLeave.php',
  'config/attendance.php',
  'routes/attendance.php',
  'database/migrations/2026_12_06_000401_create_m2_attendance_tables.php',
  'database/migrations/2026_12_06_000402_create_m2_pin_attempts_table.php',
  'database/sql/module2_schema.sql',
  'tests/Feature/Attendance',
  'tests/Unit/Attendance',
  'tests/Support/AttendanceMySqlTestGuard.php',
  'tests/Support/AttendanceConcurrentWorker.php'
)
git add -- $m2Paths
# Prior authorised consolidation deleted this tracked M2-only API guide:
git add -u -- docs/module2/M2_API.md
git diff --cached --name-only
git diff --cached --check
git diff --cached
# Only after personally reviewing every staged path/content:
git commit -m "Complete M2 attendance backend and shared integration verification"
~~~

The old development guide was untracked before its requested move, so there is no tracked rename/deletion for that path to stage; only the new root master is added. Do not stage .env, backup/recovery artifacts, package-lock.json, frontend files, M3 guide or other-module implementation. No shared registration changed in Phase 4; prior M2 registration in routes/api.php/bootstrap/providers.php was already present. Commit/push commands were not executed by the agent, and no push is recommended here.


## 21. Troubleshooting Guide

| Symptom | Meaning / safe action |
|---|---|
| 401 | Missing, invalid or expired existing M7 token; obtain a fresh authorised local token |
| 403 | Wrong role, ownership, tutor assignment or faculty; never change roles to bypass |
| Real shared account fails local dev-login | Selected SQLite has no such account; shared deployment/default switch are separate approvals |
| 503 opening/manual | Academic time interpretation is unconfigured (or explicit opening flag disabled) |
| 409 check-in | Closed/expired/suspended/already recorded; inspect session and history |
| 422 credential | Invalid/expired QR or incorrect PIN; never print it into logs |
| 429 PIN | Five failed attempts per student/window or 100 across window in current UTC minute |
| 409 correction | Version stale; reload record/history before proposing a new reasoned change |
| Manual record leaves null roster rows | Expected; complete explicitly and POST finalize after class end |
| No official percentage | Whole roster is not yet ended/finalised/verified, is excluded, or no reportable data |
| M3 deferred 202 | Approval is not committed/visible; periodic reconciliation will recheck existing finalised rows |
| Schedule/assignment changed | Window suspends. M1 owner restores original snapshot; tutor POST review with reason. No snapshot rewrite |
| MariaDB guard refuses schema | Stop; inspect local identity and fixture data. Do not wipe an unknown DB |
| Audit pending/disabled | Intentional M6 contract gate; no anchoring claimed |
| Composer lock hash warning | Existing mismatch; no package upgrades to hide it |
| Test worker fails | Review local PHP/MariaDB and guarded schema only; worker suppresses private exception bodies |

Never run migrate:fresh, refresh, db:wipe, seeders or automated tests against shared MySQL. Never echo .env, tokens, PIN or QR.

## 22. Technical Decisions and Justifications

| Decision | Reason and limitation |
|---|---|
| Extend Phase 1, no parallel M2 system | Preserves snapshots, existing endpoints, authorship and tests |
| Three evidence tables plus one attempt table | Separate lesson lifecycle, student outcome, immutable history and rate-limit state |
| Explicit time semantics, global timezone untouched | Avoids an eight-hour interpretation error; real timing remains gated |
| Fixed frozen roster and authority | Later M1 membership/assignment changes cannot rewrite history |
| Strategy only for credential validation | QR/PIN differ; the shared workflow remains one transactional service |
| Null outcome while unresolved | An unsubmitted open roster row is not automatically Absent |
| Explicit manual finalisation | One exceptional manual record must not mark the rest absent |
| Verify only after ended/finalised roster | Stable official denominator; whole-session reporting gate |
| Reset verification on correction/reconciliation | Previous approval cannot certify a changed outcome; history retains it |
| Inclusive ten-day tutor limit | Confirmed business rule; no invented admin bypass |
| DB-backed fixed-minute limiter | Works independently of array cache across PHP workers; boundary semantics documented |
| Local durable outbox, external flag off | Attendance survives provider outages while M6 contracts remain unresolved |
| Guarded project sample inserts | Explicitly labelled, idempotent M2 samples reference real academic relationships; official university attendance is outside this demonstration context |
| Separate read-only shared preflight | Verifies FK compatibility without default DB switch or remote writes |
| No M3/M4/M5 patches | Strict module ownership; owner changes are reported explicitly |

## 23. Assignment Requirement Mapping

| Assignment requirement | Actual M2 evidence |
|---|---|
| PHP / MySQL | PHP 8.2 services/controllers; MySQL-compatible migrations/SQL; real local MariaDB tests |
| MVC | Attendance*ApiController → attendance services → Eloquent models → API Resources |
| ORM | AttendanceWindow/Record/RecordChange relations, scopes, casts and bound queries |
| Design Patterns | AttendanceCheckInStrategy + QR/PIN strategies; Service Layer; existing dependency injection; transactional outbox |
| Secure coding | Existing JWT, policies/role scope, server identity/time, HMAC/expiry, PIN hashing/encryption, limits, validation, locking, unique constraints, versioning and safe errors |
| Web services | REST JSON endpoints using existing status/success/message/data/meta envelope and integration contracts |
| Testing | SQLite/unit/guard suites, actual MariaDB suites, API auth misuse and real concurrent workers |

M6's blockchain, AI and hashing are teammate work, not claimed as LIM SHEREEN's implementation. M2 React frontend integration is completed in Phase 6.


### Phase 4 assignment evidence and remaining submission requirements

| Requirement | Actual individual M2 evidence to show | Practical explanation / limit |
|---|---|---|
| PHP/Laravel/MySQL | app/Services/Attendance/*; four tables deployed by the two named migrations; runtime default now MySQL | I wrote M2 business logic in PHP and reused the shared academic/auth schema; deployment is not a claim of live check-in writes |
| MVC / ORM | AttendanceSessionApiController and AttendanceRecordApiController delegate to services; AttendanceWindow/Record/RecordChange model relationships/casts; Resources present JSON | Controller handles HTTP; service enforces rules; ORM queries persistent relationships; M2 frontend integration is documented in Phase 6 |
| Strategy Pattern | AttendanceCheckInStrategy::valid; QrCheckInStrategy and PinCheckInStrategy | Different credential validation, same lifecycle/identity/timing/persistence; no invented Observer class |
| Service Layer / outbox | AttendanceLifecycleService, AttendanceLeaveService, AttendanceHistory::record, AttendanceAuditDeliveryService | Atomic evidence plus durable pending delivery, not a replacement blockchain |
| Secure coding | Form Requests, policies, existing JWT middleware, HMAC/expiry, PIN hash/encryption/limits, server identity/time, versioning and unique/FK constraints | Show wrong actor/time/token tests, not only successful UI controls |
| Transactions / concurrency | ClassSessionLock::acquire; lifecycle transaction and row-lock order; actual concurrent MariaDB workers | The same window cannot accept duplicate writes while closure/regeneration races; SQLite alone is insufficient proof |
| Web services / errors | routes/attendance.php, 18 operations, existing response envelope; M3 internal endpoint and M4/M5 summary | HTTP statuses explain auth/scope/state/validation; reason/version fields preserve integrity |
| Data relationships / SQL | database/sql/module2_schema.sql and migrations 000401/000402; ER diagrams above | Three evidence entities plus attempt counters, referencing existing M1/M3/M7 IDs rather than duplicate tables |
| Sample data / demonstrations | AttendanceTestCase fixture graph and actual feature requests run on disposable SQLite or guarded local MariaDB | No fake shared records. database/sql/module2_sample_data.sql supplies the labelled demonstration export; dependency/identity checks and generator usage are documented in Phase 5 |
| Validation / audit | AttendanceActionRequest, OpenAttendanceRequest, AttendanceReportRequest, immutable model hooks/history | Genuine check-in and manual decisions differ; corrections keep prior verification in history; external anchoring remains disabled |

The teammate OAuth/JWT implementation, M1 generation, M3 approval rules, M4 analytics thresholds, M5 portal/notifications and M6 blockchain/AI are reused dependencies, not claimed as LIM SHEREEN's individual source contribution. The original design and non-M2 frontend are reused; M2 pages and wiring are completed in Phase 6.

Final demonstration readiness: isolated full backend workflow and concurrency can be shown now; real shared identity/scoped reads are verified. Shared live attendance writes require controlled-demo permission and a legitimate current session; browser M2 workflows are now wired and tested as detailed in Phase 6. The full system is therefore not certified as fully integrated.

## 24. Tutor Viva Questions and Answers

The short answer is suitable to speak. The technical explanation connects it to the actual Phase 1/2 source and clearly identifies pending external work.



### 1. What is the purpose of M2?

**Short answer:** It connects real academic sessions to student attendance evidence.

**Technical explanation:** M1 schedules lessons; M2 owns attendance windows, student outcomes and verification evidence. Phase 1 supplied the foundation; Phase 2 implements the recording, review and reporting backend.

**Source:** AttendanceService; three M2 models.

### 2. What is your individual contribution?

**Short answer:** I added the M2 database, services, authorization, APIs, tests and this guide.

**Technical explanation:** Existing authentication, academic relationships, analytics and blockchain belong to teammates. Only M2 route/provider registrations were added to shared files.

**Source:** Section 6 inventory.

### 3. Why Laravel?

**Short answer:** It matches the team's backend and provides reusable ORM, validation and transactions.

**Technical explanation:** M2 uses the existing Laravel 12 application rather than introducing another backend.

**Source:** routes/attendance.php; AttendanceService.

### 4. How does M2 follow MVC?

**Short answer:** The controller handles HTTP, models persist data and resources present JSON.

**Technical explanation:** Business rules are in services; the M2 React frontend consumes authenticated API Resources. API Resources present the backend JSON representation.

**Source:** AttendanceSessionApiController; AttendanceWindowResource.

### 5. What is Eloquent ORM?

**Short answer:** It lets my PHP models query related database rows.

**Technical explanation:** Record::window() and window::records() use belongsTo/hasMany. Values are bound by the query builder rather than SQL string concatenation.

**Source:** AttendanceRecord; AttendanceWindow.

### 6. How do you use MySQL?

**Short answer:** My migrations and SQL target the team's MySQL schema.

**Technical explanation:** The opt-in suite runs the same feature tests on an explicitly isolated MySQL connection. The local MariaDB suite now passes; shared MySQL was checked read-only and still lacks M2 tables. Passing MariaDB does not prove a shared MySQL deployment.

**Source:** Migration; module2_schema.sql; AttendanceMySqlFoundationTest.

### 7. Why three tables?

**Short answer:** The three evidence tables separate lifecycle, student outcome and history; Phase 2 adds a fourth operational PIN-attempt table.

**Technical explanation:** One window can have many roster entries and events. Combining them would duplicate session data or lose history/delivery status.

**Source:** Section 8.

### 8. Why not create an enrolment table?

**Short answer:** The project already uses group-based enrolment.

**Technical explanation:** M2 follows student_group→academic_groups→class_groups→classes→timetable_slots→class_sessions and snapshots the result.

**Source:** AttendanceEligibilityService::roster.

### 9. How is a student eligible?

**Short answer:** Their valid term group must be linked to the session's class.

**Technical explanation:** Publication, cancellation, term and cohort consistency are checked. After freezing, the stored roster controls historical access.

**Source:** roster; AttendanceWindowPolicy::viewSession.

### 10. Why freeze the roster?

**Short answer:** Later group changes must not rewrite earlier attendance eligibility.

**Technical explanation:** The original membership/group/faculty IDs and academic snapshot remain even when live membership changes. New members do not gain old frozen attendance access.

**Source:** AttendanceRecord; frozen-roster tests.

### 11. How do you prevent duplicates?

**Short answer:** Unique database constraints back up service checks.

**Technical explanation:** The window is unique by session and the record by student/session. Locking the academic parent serializes competing first-open attempts on a locking database.

**Source:** Migration; AttendanceService::open.

### 12. What is a composite foreign key?

**Short answer:** It validates two related identifiers together.

**Technical explanation:** A valid window ID and valid session ID might still belong to different lessons. The paired FK forces them to match.

**Source:** m2_records_window_session_fk.

### 13. Why use a transaction?

**Short answer:** Opening must succeed completely or leave no partial attendance operation.

**Technical explanation:** Window, all roster entries and the outbox event share DB::transaction. Simulated second-member/event failures roll them all back.

**Source:** AttendanceService::open; rollback tests.

### 14. What is row locking?

**Short answer:** It prevents another locking transaction from changing the same parent row at the same time.

**Technical explanation:** lockForUpdate is used on the existing session even before its window exists. SQLite sequential tests do not prove InnoDB request concurrency.

**Source:** AttendanceService::open.

### 15. What if roster creation fails halfway?

**Short answer:** The transaction rolls back the window and every new roster row.

**Technical explanation:** The partial-roster failure test throws on member two and asserts zero operation windows, records and events.

**Source:** test_partial_roster_failure_rolls_back_every_created_entry.

### 16. Authentication versus authorization?

**Short answer:** Authentication identifies the user; authorization decides what that user may do.

**Technical explanation:** Existing JWT middleware authenticates. M2 policies check class/student/faculty ownership.

**Source:** AttendanceWindowPolicy; existing attendchain.api.

### 17. Why middleware?

**Short answer:** It applies common authentication, role and rate rules before the controller.

**Technical explanation:** M2 reuses team aliases, so it does not create a second login or role system.

**Source:** routes/attendance.php.

### 18. Why policies if roles already exist?

**Short answer:** A tutor role does not authorize every class.

**Technical explanation:** The policy checks the route's actual session and the actor's assigned/historical tutor identity. Students may read only their record.

**Source:** AttendanceWindowPolicy; AttendanceRecordPolicy.

### 19. What are Form Requests?

**Short answer:** They validate a request and can authorize it before the controller method runs.

**Technical explanation:** IndexRequest bounds page size and rejects supplied scope IDs. OpenRequest checks policy and rejects client timestamps.

**Source:** AttendanceIndexRequest; OpenAttendanceRequest.

### 20. What are API Resources?

**Short answer:** They define exactly which model fields go into JSON.

**Technical explanation:** Hidden model fields are a second safety layer. Resources omit PIN hashes/ciphertext and unnecessary student personal data.

**Source:** AttendanceWindowResource; AttendanceRecordResource.

### 21. How does this demonstrate web services?

**Short answer:** An authenticated client calls HTTP endpoints and receives structured JSON.

**Technical explanation:** The same endpoints can be consumed by Postman, PowerShell or the M2 TSX frontend, independently of server-rendered pages.

**Source:** Section 14.

### 22. Why REST APIs?

**Short answer:** They provide a clear contract between the existing backend and frontend.

**Technical explanation:** GET reads data; POST represents opening; standard statuses report validation/auth/conflict/unavailability.

**Source:** routes/attendance.php.

### 23. 401 versus 403?

**Short answer:** 401 means authentication is missing/invalid; 403 means the identified user lacks permission.

**Technical explanation:** An unrelated tutor with a valid token gets 403, not access based only on the tutor role.

**Source:** Authentication and ownership tests.

### 24. How is the late deadline calculated?

**Short answer:** It is fifteen minutes after the later of scheduled start and first opening.

**Technical explanation:** Opening early preserves the normal grace period; opening late does not unfairly penalize students. The persisted deadline never resets on credential regeneration.

**Source:** AcademicSessionTimeResolver::lateDeadline.

### 25. Why allow opening fifteen minutes early?

**Short answer:** It permits preparation and check-in without shortening the grace period.

**Technical explanation:** For a 10:00 lesson, 09:45 is the earliest opening and the late deadline remains 10:15.

**Source:** Opening data-provider tests.

### 26. Why ten days for tutor corrections?

**Short answer:** It is the confirmed business rule, not a Laravel default.

**Technical explanation:** The end plus ten Malaysia calendar days is stored at first snapshot. AttendanceLifecycleService::correct enforces the persisted deadline, version and reason.

**Source:** AcademicSessionTimeResolver::resolve.

### 27. Outcome versus verification?

**Short answer:** Outcome describes attendance; verification describes staff approval.

**Technical explanation:** present/late/absent/excused are outcomes. pending/verified are separate. Null outcome is an unsubmitted roster entry.

**Source:** AttendanceOutcome; AttendanceVerificationStatus.

### 28. Why not mark unopened lessons absent?

**Short answer:** There is no attendance collection evidence to justify a class-wide absence.

**Technical explanation:** GET sessions exposes not_recorded; the expiry command never creates unopened rosters. Manual recording is now implemented and leaves remaining members unresolved until explicit finalisation.

**Source:** AttendanceService::availability.

### 29. How is the PIN protected?

**Short answer:** Its validation hash and encrypted redisplay material are stored, never plaintext.

**Technical explanation:** The encrypted cast uses the existing APP_KEY. Normal JSON hides all credential fields. Tutor display and student check-in are implemented; credential responses are authorised and no-store.

**Source:** AttendanceWindow::casts; AttendanceService::open.

### 30. Does a QR or PIN prove physical presence?

**Short answer:** No. It proves an authenticated credential submission, so tutor verification is still needed.

**Technical explanation:** No GPS or facial recognition claim is made. Dynamic QR and complete submission are not yet implemented.

**Source:** Confirmed rules; Phase 2 progress.

### 31. How does blockchain integration work now?

**Short answer:** M2 stores a durable pending event, but does not deliver it yet.

**Technical explanation:** M6 will own hashing, blockchain and AI. No raw personal attendance payload or credential is submitted by M2.

**Source:** AttendanceRecordChange; M6 status.

### 32. Why maintain history if M6 exists?

**Short answer:** M2 needs atomic attendance history and durable delivery intent.

**Technical explanation:** An external M6 failure must not erase valid attendance. The pending row is not a competing ledger or hash chain.

**Source:** Transactional outbox section.

### 33. What if blockchain is unavailable?

**Short answer:** Pending attendance events remain in the local database.

**Technical explanation:** There is no active delivery worker yet; later retries must use an agreed idempotency/system-actor contract.

**Source:** audit_delivery_status; known limitations.

### 34. Which design patterns are actually implemented?

**Short answer:** Strategy, Service Layer, dependency injection and transactional outbox support the MVC application.

**Technical explanation:** AttendanceCheckInStrategy and its QR/PIN implementations implement Strategy. Explicit atomic history calls are not mislabelled as a new Observer; external delivery remains disabled.

**Source:** Section 15.

### 35. How do you prevent SQL injection?

**Short answer:** I use Eloquent bindings and fixed query structure.

**Technical explanation:** Validated values are bound to queries; untrusted users do not select SQL identifiers or operators. Policies are still needed to prevent unauthorized legitimate queries.

**Source:** AttendanceService::sessions.

### 36. How do you prevent student impersonation?

**Short answer:** Student scope comes from the authenticated user, not a supplied student_id.

**Technical explanation:** Even if someone edits the browser request, prohibited scope fields get validation errors and object policy checks remain server-side.

**Source:** IndexRequest; RecordPolicy.

### 37. What is fail closed?

**Short answer:** When a safety requirement is unknown, the operation is denied.

**Technical explanation:** M2 does not guess academic timezone, unsupported substitute rights, null-faculty central rights or admin write entitlements.

**Source:** Resolver; policies.

### 38. Why is timezone handling important?

**Short answer:** The same clock string could otherwise be interpreted eight hours apart.

**Technical explanation:** M2 reads raw academic values under an explicitly configured source interpretation, stores UTC instants and offers explicit Malaysia display.

**Source:** AcademicSessionTimeResolver.

### 39. What happens if a session is cancelled?

**Short answer:** It cannot open and read availability says cancelled without deleting evidence.

**Technical explanation:** Phase 2 rejects cancelled submissions, suspends when observed and excludes cancelled sessions from official totals; M1 remains unchanged.

**Source:** Eligibility and availability.

### 40. How did you test?

**Short answer:** I used real migrations, isolated fixtures, API misuse tests and transaction failure tests.

**Technical explanation:** The opt-in MySQL subclass repeats feature tests on an approved dedicated schema. Actual passes/skips and baseline regression failures are recorded, not invented.

**Source:** Section 19.

### 41. Why is public opening disabled?

**Short answer:** That was the Phase 1 guard. The lifecycle is implemented and the current evidence-based M2 setting is malaysia_wall_clock; invalid or absent semantics still fail closed.

**Technical explanation:** QR/check-in/closure are now implemented and tested. Unconfigured academic timestamp semantics still return 503 without creating attendance; tests set the interpretation explicitly.

**Source:** config/attendance.php; disabled-opening test.

### 42. What remains to implement?

**Short answer:** M2 frontend/backend are implemented and tested within confirmed permissions. Physical camera verification and external activation remain distinct boundaries.

**Technical explanation:** Official summary endpoints and scoped shared reads are operational. The shared default is active; HTTP consumption and presentation are separate systems. External delivery remains disabled; M2 frontend wiring is implemented and tested in Phase 6.

**Source:** Sections 4 and 27.

### 43. What did relocation change?

**Short answer:** Only local dependency, database and runtime paths were repaired.

**Technical explanation:** The existing SQLite file was preserved by a verified copy. DB_CONNECTION, application key and JWT configuration were preserved. Git history/source functionality was not reset.

**Source:** Sections 3 and 18.

### 44. How is the MySQL test database isolated?

**Short answer:** It uses explicit M2-only credentials and a guarded test database name in PHPUnit.

**Technical explanation:** It never switches the application's .env default, never guesses credentials and never creates/drops/resets the application database.

**Source:** AttendanceMySqlFoundationTest::configureDatabase.




### 45. Does a tarc.edu.my email grant admin rights?

**Short answer:** No. Database role/status and faculty/class scope control authority.

**Technical explanation:** Hosted domains constrain Google identity. A staff email or admin JWT display claim cannot elevate a database student.

**Source:** AttendanceWindowPolicy and the role-claim/domain feature test.

### 46. How does M2 receive the authenticated user?

**Short answer:** Existing bearer middleware supplies request->user().

**Technical explanation:** ApiJwt resolves the current database account. M2 derives profiles from that user and reuses the existing admin→faculty_admin alias, never a submitted actor ID.

**Source:** AuthenticateAttendChainApi; ApiJwt; M2 policies.

### 47. Why do valid shared accounts get 403 on local dev-login?

**Short answer:** Before the switch it selected SQLite; Phase 4 now reads the existing shared accounts successfully.

**Technical explanation:** The real accounts exist on shared MySQL but not local SQLite. No database switch or duplicate-account creation was authorised. Shared M2 tables are also undeployed.

**Source:** Sections 14 and 18.

### 48. How are tests kept away from the shared database?

**Short answer:** Loopback, dedicated name, matching local server and empty-schema checks.

**Technical explanation:** The helper never inherits DB_URL, scopes metadata explicitly and rejects populated application data before migration.

**Source:** AttendanceMySqlTestGuard and its tests.

### 49. Does MariaDB success prove shared MySQL deployment?

**Short answer:** No. They are separate engines and deployment contexts.

**Technical explanation:** Local MariaDB 10.4.32 passed the feature suite. Shared MySQL 8.4.13 was checked read-only; no shared M2 migration or write test was approved.

**Source:** Section 19.

### 50. How are development tokens protected?

**Short answer:** Obtain fresh tokens through the existing local endpoint and keep them in memory.

**Technical explanation:** Use data.access_token in a bearer header without printing the entire response or committing exported token environments. Automated tests dynamically sign with isolated random keys.

**Source:** Section 14 and authentication tests.


### 51. How does the QR Strategy work?

**Short answer:** It validates a temporary signed credential for one attendance window.

**Technical explanation:** QrCheckInStrategy::issue signs window/version/30-second bucket/expiry using domain-separated HMAC-SHA256 and the existing Laravel encryption key. valid checks signature, current bucket, expiry and version; lifecycle separately validates student, roster and active/end state. It is not a JWT or proof of physical presence.

**Source:** app/Services/Attendance/Strategies/QrCheckInStrategy.php; AttendanceLifecycleService::checkIn.

### 52. Why two Strategy classes?

**Short answer:** QR signatures and PIN hashes differ, but attendance rules should be shared.

**Technical explanation:** Both implement AttendanceCheckInStrategy::valid(window, credential, now): bool. Lifecycle owns transactions, timing, identity, duplicate prevention, outcome and history. A new credential method need not duplicate that workflow.

**Source:** app/Contracts/Attendance/AttendanceCheckInStrategy.php; app/Services/Attendance/Strategies.

### 53. How do you rate-limit PIN attempts across PHP workers?

**Short answer:** Database failure counters share the same window lock.

**Technical explanation:** attendance_pin_attempts uses a unique window/user/UTC-minute key. Incorrect attempts commit before returning 422; five failures block further attempts in that minute with 429. One hundred window-wide failures add protection. This is explicitly a fixed-minute limit.

**Source:** AttendanceLifecycleService::checkIn; migration 000402.

### 54. How did you test concurrent requests?

**Short answer:** Separate PHP workers contend on actual MariaDB row locks.

**Technical explanation:** Workers announce READY then wait behind the parent ClassSession lock. The test verifies one duplicate succeeds/one conflicts, and that check-in versus close/regeneration serialises safely. SQLite alone does not prove InnoDB concurrency or all cross-module races.

**Source:** AttendanceMySqlLifecycleTest::test_real_mariadb_concurrent_check_in_closure_and_regeneration; tests/Support/AttendanceConcurrentWorker.php.

### 55. What happens after correcting Verified attendance?

**Short answer:** The current record becomes Pending; previous approval remains in history.

**Technical explanation:** correct checks version and persisted deadline, stores old outcome/verification/actors/times, preserves real check-in evidence and increments version. The whole roster leaves official totals until all members are Verified again.

**Source:** AttendanceLifecycleService::correct/writeOutcome; AttendanceHistory::snapshot; AttendanceReportingService::reportable.

### 56. How is manual attendance different from a QR scan?

**Short answer:** It records a reasoned staff decision without fabricating check-in time.

**Technical explanation:** AttendanceService::open(..., false) freezes a manual roster shell with no first opening or active credentials. manual resolves only one eligible student with method=manual. The tutor explicitly finalises the ended class before remaining unresolved students become Absent/Excused.

**Source:** AttendanceLifecycleService::manual/close; POST sessions/{session}/finalize.

### 57. Why return 202 to M3?

**Short answer:** Its approval may still be uncommitted.

**Technical explanation:** The endpoint trusts committed approved LeaveRequest data, not submitted outcome or sync flags. It returns synced=false/deferred and attendance:reconcile-leave later reconciles existing finalised absences. M3 must separately stop treating every array as synced=true.

**Source:** AttendanceIntegrationApiController::excuse; AttendanceLeaveService.

### 58. Why can official attendance percentage be null?

**Short answer:** There is no reportable denominator yet.

**Technical explanation:** Only ended, published, noncancelled, finalised, unsuspended sessions with an entirely resolved and Verified roster count. Then (Present+Late+Excused)/total×100 applies. Zero total returns null, preserving the distinction between no reportable attendance and a real 100% rate.

**Source:** AttendanceReportingService::reportable/summary; CompositeAttendanceDataGateway::getStudentAttendanceDetail.

### 59. Is audit delivery the same as blockchain anchoring?

**Short answer:** Local history, M6 log delivery and anchoring are separate stages.

**Technical explanation:** History commits with attendance. The prepared adapter is disabled; if later approved it uses a real actor, minimal event IDs, no outer transaction, anchoring=false and AI=false. Failed/pending metadata survives; unknown idempotency means no exactly-once promise.

**Source:** AttendanceHistory; AttendanceAuditDeliveryService; existing AuditManagementFacade.

### 60. Can M2 use a separate production database?

**Short answer:** No. Production must use the same shared MySQL as the team.

**Technical explanation:** Models use Laravel's selected connection. SQLite and attendchain_m2_test are development/test contexts. The two M2 migrations were deployed in batch 11 and the approved operational default is shared MySQL. No teammate tables or records are reset.

**Source:** Section 20; CheckAttendanceSharedSchema.

### 61. How does suspension review preserve history?

**Short answer:** It cannot rewrite the frozen schedule or extend a deadline.

**Technical explanation:** Unexpected academic changes suspend self-service. review requires tutor authority, a reason and M1 restoration of the original schedule/assignment. It clears suspension with history and a new QR version, without reopening a closed window. Real replacements remain M1/M3 work.

**Source:** AttendanceLifecycleService::review/selfServiceState.



### 62. Why does the existing frontend still show attendance as unavailable?

**Short answer:** That was the historical Phase 3 state. Phase 6 replaces M2 placeholders with functional attendance pages.

**Technical explanation:** Nine existing M2 routes now use typed API calls. Real QR/PIN, roster management, verification, corrections, student history/summary/evidence and read-only faculty reports are implemented. The M2 local-storage attendance helper is removed.

**Source:** C:\xampp\htdocs\IP-frontend\src\App.tsx; src/services/attendance.ts; Phase 6 inventory.

### 63. Why did you initially hold deployment, and what changed?

**Short answer:** Initial approval was conditional; the user later explicitly accepted the risk and authorised proceeding without waiting.

**Technical explanation:** The initial missing coordination/backup confirmation was not invented. After superseding approval, a protected logical backup was created and completeness/checksum-checked. The exact two M2 paths then succeeded in batch 11, and metadata/full existing-row digests were verified. Team coordination and a successful restore rehearsal are still not claimed. SQLite remains default until separate approval.

**Source:** Section 20 historical hold and current shared deployment result.

### 64. Why add status, session_date and venue_code?

**Short answer:** The existing parent page reads those exact fields.

**Technical explanation:** AttendanceReportingService::sessionDetail adds original M1 occurrence date, current slot venue code and current academic session status. records eager-loads venue. Existing attendance_status, verification_status, student IDs, UTC snapshot times and official_reportable are preserved. Academic status is not attendance outcome, and venue metadata is not falsely claimed as a frozen historical venue.

**Source:** AttendanceReportingService::records/sessionDetail; existing frontend ParentAttendancePage.tsx and ParentStudentOverview.

### 65. What does the frontend compatibility test actually prove?

**Short answer:** M2's response works with the inspected unchanged M5 gateway, not that a browser has completed live attendance.

**Technical explanation:** A real isolated M2 response is supplied to the existing gateway/proxy using fake HTTP; dates, venue, status, student filtering and envelope parsing are verified. The same tests run on SQLite and local MariaDB. No frontend build/browser, live Google login, shared attendance write, real provider delivery or end-to-end deployment is claimed. The M2-owned OpenAPI contract documents the supported operations without modifying shared authentication or exposing service tokens.

**Source:** AttendanceLifecycleTest new compatibility cases; Section 19.


### 66. Why can tests stay safe when the application default is shared MySQL?

**Short answer:** Test processes select SQLite memory before bootstrap, then explicit guarded test connections.

**Technical explanation:** The documented test terminal sets DB_CONNECTION=sqlite and DB_DATABASE=:memory:. AttendanceTestCase selects m2_test before migrate/fixtures; MariaDB subclasses reject remote hosts, application schemas, wrong server identity and populated data. Concurrent workers repeat local guards. These process overrides never edit .env and tests do not target shared MySQL.

**Source:** AttendanceTestCase::setUp/configureDatabase; AttendanceMySqlTestGuard; Phase 4 test commands.

### 67. How did you verify real authentication without modifying M7?

**Short answer:** Existing local dev login issued real JWTs for existing shared accounts; protected GET routes checked their scopes.

**Technical explanation:** HTTP-kernel requests ran with READ ONLY database sessions and process-only array cache. Real admin/student/tutor reads succeeded, missing/invalid tokens got 401, student roster/admin credential reads got 403, and an unlinked parent-child request got 403. Tokens were held only in memory. Google browser login remains untested, and the incoming M7 environment guard was not M2 work.

**Source:** DevLoginController::devLogin; AuthenticateAttendChainApi; Phase 4 evidence.

### 68. Why did you change the attendance venue lookup?

**Short answer:** M1 permits a dated session to have a different venue from its weekly slot.

**Technical explanation:** ClassSession::venue already belongs to M1. M2 records now eager-loads it; sessionDetail chooses the session venue then the slot fallback. An inherited isolated test proves both metadata correctness and unchanged Pending/reporting semantics. No M1 code/schema was modified; current shared replacements did not exhibit a differing venue.

**Source:** AttendanceReportingService::records/sessionDetail; AttendanceLifecycleTest::test_recent_session_prefers_its_m1_venue_override_over_the_weekly_slot.

### 69. Does a GET request guarantee a physically read-only database?

**Short answer:** No; authentication, rate limits or caches can write operational data.

**Technical explanation:** The application retains its database cache. Verification probes therefore selected array cache only for their process and enforced a READ ONLY session. A shared cache-table digest still changed during the observation window, with later timer activity; it was not silently restored or attributed without evidence. SQLite also showed pre-switch fingerprint drift and passed read-only integrity inspection. A precise preservation claim is better than inventing an unchanged whole database.

**Source:** Phase 4 preservation evidence; config/cache.php (unchanged).

### 70. What is your final module completion claim?

**Short answer:** M2 frontend and backend are implemented and tested within confirmed permissions; complete external application integration is not claimed.

**Technical explanation:** 273 backend tests/1,466 assertions and 33 frontend tests pass. Shared browser reads and isolated browser PIN/lifecycle/QR display/rotation pass. Physical camera capture and successful live browser QR check-in remain unverified; external consumer/blockchain activation remain separate. Shared data remains twelve windows, forty-eight records and 116 changes.

**Source:** Phase 6 evidence and source inventory below.

## 25. Source Code Walkthrough

1. Open config/attendance.php: explain the explicit time gate, timing constants, local test connection and disabled audit delivery.
2. Show both M2 migrations/SQL: existing academic/user FK dependencies, immutable evidence and duplicate constraints; no teammate schema changes.
3. Show models/enums/resources: outcome vs verification; encrypted/hidden PIN; frozen metadata and safe response fields.
4. Trace AttendanceEligibilityService from session through group enrolment, then AcademicSessionTimeResolver through raw clocks to persisted UTC.
5. Show AttendanceService::open and publishedSessions: one window/roster snapshot and local opening history.
6. Show AttendanceCheckInStrategy and its two implementations; trace common checks in AttendanceLifecycleService::checkIn.
7. Show the lock order and failed-PIN counter commit; explain why throwing inside the transaction would lose attempts.
8. Show close/manual/verify/correct/review; compare null first_opened_at/checked_in_at for a manually recorded lesson.
9. Show AttendanceHistory before/after values and AttendanceLeaveService::reconcileRecord.
10. Show AttendanceReportingService::reportable: one Pending member excludes the whole session from official totals.
11. Show integration routes and disabled AttendanceAuditDeliveryService; distinguish local history, M6 log delivery and blockchain anchoring.
12. Run database-specific test selections and the MariaDB concurrency case; explain M2 integration boundaries accurately.

## 26. System Demonstration Guide

Phase 2 is demonstrated through APIs and tests; no frontend is required or authorised.

1. Run the SQLite and MariaDB commands in Section 20. Show actual pass counts, never token/credential values.
2. Run PHPUnit --filter test_qr_allows_multiple_authenticated_roster_students_and_no_duplicate: one QR supports several eligible authenticated students and duplicate submission cannot overwrite.
3. Run --filter test_pin_leading_zeroes_stability_and_regeneration: PIN preserves zeroes, stays fixed, changes only on regeneration and keeps late deadline.
4. Run --filter test_check_in_uses_persisted_late_and_end_boundaries: equality at late deadline is Present; equality at end rejects.
5. Run --filter test_manual_unopened_record_preserves_missing_open_and_check_in_times: one manual record does not imply the roster is absent.
6. Run --filter test_correction_preserves_check_in_evidence_resets_verification_and_rejects_stale_version.
7. Run --filter test_analytics_requires_whole_roster_verified_and_excludes_cancelled.
8. Run --filter test_parent_summaries_are_read_only_and_linked_student_scoped.
9. Run MariaDB --filter test_real_mariadb_concurrent_check_in_closure_and_regeneration.
10. Run attendance:check-shared-schema to demonstrate read-only FK preflight and undeployed status.
11. Explain that fixture rows roll back/are cleaned from the dedicated test DB. They do not appear in the selected app SQLite or shared application data.

Manual Postman demonstration requires authorised accounts, assigned sessions and confirmed time semantics in the selected application database. Do not duplicate real accounts or switch to shared MySQL merely to obtain demo data. Shared writes require the separate deployment and integration approval sequence.


## 27. Known Limitations and Pending Issues

- Administrative attendance writes remain securely restricted pending a confirmed permission decision.
- External audit delivery remains disabled; local durable history is operational. Synthetic events are permanently excluded from external delivery.
- QR/PIN possession does not prove physical presence. Credential sharing remains a limitation; no proximity or biometric claim is made.
- Live check-in requires a real eligible current session. Isolated controlled fixtures demonstrate timing-dependent operations when shared schedules have no current session.
- Academic week numbering uses consecutive seven-day blocks anchored to term start. No verified holiday-based week renumbering rule is available.
- Historical sample generation conservatively excludes sessions where unchanged membership/class evidence does not predate the lesson. Existing valid sample records are preserved, not rewritten.
- Withdrawal excludes labelled sample windows from official totals while retaining immutable evidence and unique session reservations. Physical deletion/reseeding is unsupported.
- Revocation of already-applied approved leave requires an explicit business rule.
- Summary aggregation is eager-loaded in memory and bounded at response level. Very large authorised datasets may require a separately designed streaming/pagination contract.
- Runtime installation of a background scheduler is distinct from command implementation/testing. The M2-only maintenance command avoids executing unrelated schedules.
- Browser integration has separate Phase 6 evidence. Physical camera capture, real Google OAuth and external notification/blockchain/AI delivery are not certified by backend tests.
- The original assignment rubric/formal report template is unavailable; this guide documents actual technical evidence without certifying unseen requirements.

## 28. Development History and Changes by Phase

| Stage | Actual outcome |
|---|---|
| Investigation | Existing M1/M3/M4/M5/M6/M7 contracts identified without implementation |
| Phase 1 | Three tables, immutable snapshots, eligibility/time/auth/read APIs, secure initial PIN and pending history |
| User commit / relocation | Existing work retained at 988522e on shereen in C:\xampp\htdocs\attendchain; no agent commit/reset/clone |
| Dependency/environment recovery | Existing locked vendor versions repaired in prior work; .env, app/JWT keys and default SQLite preserved |
| Phase 1 verification | 85 tests / 476 assertions; local MariaDB and read-only shared checks passed; six stale M1 issues documented |
| Documentation consolidation | Useful API/learning material and original 50 viva questions retained in this one master file |
| Phase 2 | QR/PIN Strategy, transactional check-in/close/manual/verify/correct/review, approved leave, scoped reports, commands and disabled M6 adapter added |
| Phase 2 data verification | Initial read-only shared preflight passed; later authorised deployment creates/verifies all four M2 tables |
| Phase 2 tests | Separate SQLite and MariaDB results in Section 19; real concurrent MariaDB workers exercised |
| Shared deployment | Applied under explicit superseding user authorisation; actual results and exact scoped command in Section 20 |
| Phase 3 compatibility | Read-only investigation completed; three additive recent-session metadata fields and compatibility tests added only to M2 backend |
| Superseding deployment approval | User accepted risk and waived waiting for team/prior backup confirmation; a protected logical backup was created and checked before deployment |
| Shared deployment execution | Exact migrations 000401 and 000402 succeeded, batch 11; four InnoDB tables/20 FKs verified, existing 43 objects/data unchanged, two expected ledger rows only |
| Phase 4 | Approved six-variable default switch, protected shared auth/read checks, 202 local tests, M2 venue override fix, root guide relocation; no shared attendance writes |
| Phase 4 preservation caveats | Shared cache data and pre-switch SQLite fingerprint drift observed; schemas/business tables unchanged in shared comparison, no cache/SQLite restoration performed |

Git review classifies all new business logic as M2-owned. No new shared-file edits were necessary in Phase 2 or this Phase 3 compatibility work. Pre-existing Phase 1 test/helper/documentation changes and the external package-lock.json remain. No automatic commit/push, unrelated schema/data changes or frontend implementation occurred. Remote writes were limited to the authorised M2 DDL and two migration ledger inserts.

Update this file after each subsequent authorised M2 change. Do not create another learning guide, API guide, viva guide or phase report.


Historical local cleanup check: all four M2 tables had zero remaining fixture rows. Shared required integration columns: zero missing; shared default engine: InnoDB. That pre-switch checkpoint retained SQLite; the Phase 4 default is now MySQL, with SQLite file drift documented separately. Route inspection confirms 18 M2 operations and schedule inspection confirms the two additive M2 commands alongside the unchanged M4 task.

Final deployment checks: 48 shared database objects (44 original + four M2), all four new id columns confirmed AUTO_INCREMENT PRIMARY KEY, zero existing-object schema/data differences, two batch-11 migration entries only. Frontend SHA-256 remains 943D4A5AE50B3CB66D2B04C7AD99D525BCEE724BF5DF4DDD7B7664DEB830071A across 266 captured source/environment files; frontend Git status/diff are clean. That was before the approved Phase 4 six-variable default-connection change.

### Final Phase 4 record

Default shared MySQL selection and existing shared schema/auth/read verification are complete within the permitted backend-only scope. No Phase 4 migration or shared attendance write occurred. The earlier batch-11 deployment remains unchanged. Final M2 tests: 113 SQLite /592 assertions and 89 local MariaDB /583 assertions =202 /1,175, no failures/skips. Six known M1 regression problems remain. PHP syntax (46 files), Pint and Git whitespace checks pass.

The single master guide was moved to the backend root as MODULE_2_IMPLEMENTATION_GUIDE.md, beside the untouched M3 guide. Original source explanations/API material/viva were preserved. Frontend remains read-only; M2 API contracts, safe startup/demo commands and explicit M2-only staging/commit recommendations are included in this file.

Do not overstate preservation: all shared schemas and all non-cache table data matched; shared operational cache changed during observation. Original SQLite file remained in place and passed read-only integrity inspection, but its hash changed before the switch/tests. Neither cache nor SQLite was restored. All non-DB environment values were preserved. Backend source fingerprints identify only the authorised M2 reporting/test changes and master-guide move; no teammate implementation/documentation was edited by this task.
Final source/ownership verification: the captured 406-file backend inventory has exactly four path differences: the two M2 reporting/test modifications, removal of the old untracked development-guide path, and addition of this relocated root guide. No unexpected source change was found. The M3 guide and external package-lock.json hashes match their initial values. The frontend's 266-file digest remains 943D4A5AE50B3CB66D2B04C7AD99D525BCEE724BF5DF4DDD7B7664DEB830071A, with clean Git status at 673e016. Backend remains shereen at the pre-existing 55c51d0; Git index remains unstaged by the agent. No commit/push/merge/reset/stash, new migration, frontend command or additional learning-guide file was executed/created.

## Phase 5 — Final M2 backend and real academic progress

This is the historical Phase 5 record, superseded by Phase 6 below. It replaces the former Week-4 operational assumption; earlier phase test counts and deployment records above are historical evidence. The operational connection remains shared MySQL, database attendchain, on branch shereen at the existing 55c51d0 commit. No environment variable was changed in Phase 5. M2_ACADEMIC_TIME_SEMANTICS remains malaysia_wall_clock, display/academic timezone is Asia/Kuala_Lumpur, and the global Laravel timezone remains UTC.

### Real academic progress and incremental samples

Normal attendance:sample-data now defaults to the actual current server instant and the single current published academic term. --term remains available for explicit selection; --from-week defaults to 1; --to-week defaults to current academic progress; --reference is optional for historical controlled generation. No Week 4 or Week 9 constant controls normal operation.

For MySQL, UTC_TIMESTAMP() supplies the real server instant. The service converts it once to Asia/Kuala_Lumpur for the academic date and computes floor(days since term start / 7)+1. Before term start the progress is zero; after term end it is capped at the term's last week. The historical reference cutoff is capped by real time, so selecting a future reference cannot manufacture future attendance. Dates outside the term, unended lessons, cancellations, invalid academic authority/rosters, invalid schedules and existing attendance are excluded with specific session IDs/reasons. Every published session in the selected term is reviewed; no fixed student/class/session list limits generation. Explicit term selection is required if automatic current-term selection is ambiguous.

Actual verification date: 6 December 2026 Malaysia time. Current term ID 2, code 2026-10, runs from 5 October 2026 through 24 January 2027. Current academic week is 9, 30 November-6 December. Term 202701 starts 18 January 2027 and remains future. Both published timetables were inspected: timetable 7 has 20 dated sessions; timetable 5 has 1,108 future sessions. No current ongoing shared session was found. No academic term, class, membership, tutor, student, timetable or date was changed.

Conservative historical evidence: student_group membership and teaching-class creation/update values must predate the lesson. A missing/changed/later membership or class row does not establish reliable historical eligibility and is excluded. Current term rows were created on 21 November. Therefore missing Week 5-7 lessons (session IDs 1113,1123,1114,1124,1115,1125) were not fabricated. Pre-term sessions 1108 and 1118 are outside the term. Existing valid Week 1-4 samples were preserved byte-for-byte, not reclassified or reverified. This is a deliberate data-quality limitation, not a fixed week limit. No effective-dated membership ledger is available to reconstruct the omitted roster more reliably.

The new committed run is ce6529e9-f3c9-42a9-b72d-c79aa1bf5405. It inserted four ended Week 8-9 windows, sixteen attendance records and thirty-eight system-labelled change events. Original run 92c3b9f9-fd28-48b8-bb03-8adca0e2502c remains intact. Both runs use the existing immutable demo provenance, generation timestamps, synthetic authority notice and manual/leave methods. Neither asserts real student scans, actual tutor actions or blockchain transactions. No QR/PIN credentials were created for imports.

| Shared M2 table | Before Phase 5 sync | After committed sync |
|---|---:|---:|
| attendance_windows | 8 | 12 |
| attendance_records | 32 | 48 |
| attendance_record_changes | 78 | 116 |
| attendance_pin_attempts | 0 | 0 |

| Week | Academic dates | Records | Present | Late | Absent | Excused | Verified | Pending |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| 1 | 5-11 October | 8 | 8 | 0 | 0 | 0 | 8 | 0 |
| 2 | 12-18 October | 8 | 4 | 2 | 2 | 0 | 8 | 0 |
| 3 | 19-25 October | 8 | 6 | 2 | 0 | 0 | 8 | 0 |
| 4 | 26 October-1 November | 8 | 6 | 0 | 2 | 0 | 6 | 2 |
| 5-7 | 2-22 November | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| 8 | 23-29 November | 8 | 6 | 0 | 2 | 0 | 8 | 0 |
| 9 | 30 November-6 December | 8 | 8 | 0 | 0 | 0 | 6 | 2 |
| Total | Through actual progress | 48 | 38 | 4 | 6 | 0 | 44 | 4 |

Coverage is four actual eligible students, two teaching classes and twelve sessions. Those are all currently safely eligible historical classes in the inspected published data, not a hardcoded coverage restriction. The 1,108 future sessions contribute no completed attendance. Flexible outcome targets support variation rather than exact quotas for the small roster. No applicable approved leave exists for this sample scope, so Excused is zero. A repeat preview proposes zero inserts; no genuine attendance was overwritten. The two partially verified windows remain excluded from official totals until their complete rosters are verified.

### Final M2 architecture and supported functions

HTTP request -> existing JWT/role middleware -> M2 Form Request -> M2 policy -> attendance/lifecycle/reporting service -> Eloquent/transaction/row locks -> immutable history -> safe API Resource/envelope. The M2 provider binds policies, registers its existing scheduled commands and scopes persistence-error rendering/reporting to attendance.* routes only. Shared authentication/exception behaviour for other routes is unchanged.

AcademicSessionTimeResolver always reads raw M1 clocks, applies the configured storage interpretation once and freezes UTC M2 start/end/late/correction snapshots. The opening boundary is start minus 15 minutes; late deadline is max(start, first opening)+15 minutes; class end invalidates check-in even without scheduler execution. Tutor corrections use end plus ten Malaysia calendar days. Missing/malformed raw clocks fail validation instead of Carbon silently using now. Out-of-term or broken academic relationships fail safely. Replacement sessions retain their own IDs and venue overrides; cancellation preserves evidence and excludes official totals.

QR credentials are HMAC signed, session/version specific, rotated every 30 seconds and expired at the lesser of bucket end/class end. Multiple eligible students may use a current class QR; a student cannot replay it to overwrite their own record. PINs remain random six-character digit strings, preserve leading zeros, are hashed/encrypted for controlled tutor retrieval, and rotate only on regeneration/closure. Regeneration invalidates the previous PIN/version. Check-in uses authenticated identity and frozen roster membership; row locking/unique keys prevent duplicates and concurrent overwrite. Rate limits and expiry are server-side. Neither credential proves physical presence.

Recording, finalisation and verification remain distinct. Unopened/unrecorded lessons are not automatically classified Absent. Closure finalises unresolved roster entries as applicable Excused or Absent. Manual recording uses a meaningful reason and does not invent student scans. Corrections preserve before/after evidence, require a current version/reason/authorised tutor/deadline and reset verification to Pending. Administrative writes remain restricted. Official summary requires the whole resolved roster to be verified; zero official total yields null, not 100%.

### Phase 5 source changes and file walkthrough

All paths are relative to C:\xampp\htdocs\attendchain. New files carry LIM SHEREEN (2509846) author headers. Existing M2 source authorship is retained.

| File | Functions, inputs/returns, dependencies and security | Contribution / explanation / removal impact |
|---|---|---|
| app/Services/Attendance/AttendanceSampleDataService.php | plan(term,from=1,to=null,reference=null) returns reviewed summary/internal rows. week(start,date) computes term-relative blocks. generate accepts optional dynamic range/reference plus run/target/hash/demo confirmation and inserts atomically. Historical row evidence and per-session skip reasons are checked; MySQL TIMESTAMP evidence uses UNIX_TIMESTAMP epochs rather than an incorrect raw-clock UTC interpretation. Existing records always skipped. | Incrementally synchronises real academic progress without clock overrides. Removing it removes CLI sample planning/import/withdrawal, not ordinary check-in. |
| app/Console/Commands/GenerateAttendanceSamples.php | handle resolves an explicit connection and optional unique current published term, supports dynamic/reference preview/apply and targeted withdrawal, returns exit status/JSON. Default preview is read-only. | Existing controlled operational entry point; no unrestricted seeder or public import API. |
| app/Services/Attendance/AttendanceReportingService.php | records scopes actual frozen evidence; orderedRecords safely allowlists date/student/outcome/verification sorting and direction. Class/search filters are additive. summary adds punctuality_percentage and low_attendance without changing attendance formula or existing fields. | Actual persisted history and reporting for students/tutors/admins/linked parents; removing additions loses enhanced history/filter/metric functionality. |
| app/Http/Requests/Attendance/AttendanceReportRequest.php | Validates class_id, literal search<=100 chars, sort/direction allowlists, existing scope/date/outcome/verification/page/limit/threshold fields. | Prevents untrusted SQL identifiers/unbounded page sizes; no supplied actor identity is trusted. |
| app/Http/Controllers/Api/AttendanceRecordApiController.php | index returns scoped paginated historical records. sessionChanges returns authorised tutor/admin window-level history, including opening/closure. mine uses scheduled-time ordering rather than assuming IDs imply chronology. Existing change/correction/verification methods remain. | Completes tutor/faculty history and session audit views without exposing another student's roster. |
| app/Http/Controllers/Api/AttendanceSessionApiController.php | roster uses AttendanceReportRequest and orderedRecords, constrained again to its already authorised window; supports Pending/Verified/outcome/search filtering. | Makes live/history roster review filterable without creating a parallel eligibility authority. |
| routes/attendance.php | Adds GET /records and GET /sessions/{session}/changes to existing JWT/role-protected M2 routes. | Twenty actual M2 HTTP operations; other route files/auth aliases unchanged. |
| app/Services/Attendance/AttendanceEligibilityService.php | assertAcademicSession now checks term dates; roster validates missing student/group/cohort/programme relationships before dereferencing. Uses existing M1 relationships only. | Rejects malformed/out-of-term academic data safely; no M1 records or models changed. |
| app/Services/Attendance/AcademicSessionTimeResolver.php | resolve validates original stored clock strings before timezone conversion. | Prevents null/malformed clocks becoming an accidental now() schedule; all existing timing rules retained. |
| app/Services/Attendance/AttendanceLifecycleService.php | finalizeExpired additionally counts validation-invalid schedules as blocked, allowing other expired windows to recover after delayed execution. | Invalid academic input does not abort the entire M2 expiry batch or weaken evidence validation. |
| app/Services/Attendance/AttendanceAuditDeliveryService.php | deliver excludes attendance.demo.* and all events whose window has immutable demo snapshot provenance, including later actions. | Prevents synthetic information leaving M2 even if real delivery is enabled in a later authorised integration. User-editable reason strings are not the delivery trust boundary. |
| app/Http/Resources/AttendanceWindowResource.php | is_demonstration uses immutable record snapshot provenance, not a tutor-supplied close reason. | Prevents an ordinary reason from falsely labelling a real attendance window synthetic. |
| app/Providers/AttendanceServiceProvider.php | boot registers attendance-route-only renderable/reportable hooks for QueryException/DecryptException; safe 503 response uses existing envelope and logs only exception type. Existing policy/schedule bindings remain. | SQL bindings, driver diagnostics and encrypted credential contents are not leaked by M2 persistence failures. Other modules' routes/error handling are unaffected. |
| app/Console/Commands/RunAttendanceMaintenance.php (new) | attendance:maintain requires explicit connection/target; uses a file-backed mutex and existing expiry/leave services; returns results. | Executes only M2 maintenance without starting unrelated Laravel schedules or external notifications/delivery. Removing it leaves individual existing commands but loses the guarded single entry point. |
| app/Services/Attendance/AttendanceSampleSqlExporter.php (new) | sql reads generated windows/records/demo history only, validates provenance/no active credentials, encodes values as SQL hex strings, restores MySQL session timezone after UTC export. Returns SQL text. | Produces credential-free submission materials without dumping users/academic data. Export never mutates database records. |
| app/Console/Commands/ExportAttendanceSamples.php (new) | Explicit connection/target/new .sql output path; read-only transaction; fopen xb prevents overwriting. handle returns exit result/checksum; private errors suppressed. | Safe operational export entry point, separate from runtime synchronisation. |
| tests/Feature/Attendance/AttendanceCompletionTest.php (new) | Sixteen cases cover dynamic progress/reference, historical authority, term boundary, record/history/roster scope, metrics, demo delivery, SQL restore, maintenance and safe error response. | Independent isolated evidence for Phase 5; no hardcoded operational identities or shared reset. |
| tests/Feature/Attendance/AttendanceMySqlCompletionTest.php (new) | Same sixteen cases plus a MySQL TIMESTAMP epoch-boundary regression, under the existing local host/schema/server/empty-data guards. | Confirms MySQL-family implementation and SQL INSERT round-trip with synthetic fixtures, never shared tests. |
| tests/Feature/Attendance/AttendanceSampleDataTest.php | Preserved fifteen scenarios, adjusted historic fixture evidence and future-term exclusion expectation for real-progress default. | Existing coverage retained under the new dynamic generator semantics. |
| database/sql/module2_schema.sql | Exact four deployed SHOW CREATE TABLE definitions, retaining engines/FKs/indexes/unique keys; transient AUTO_INCREMENT counters omitted. | Fresh approved-schema creation only, not a migration to rerun on deployed shared tables. |
| database/sql/module2_sample_data.sql (new) | Actual synthetic-only shared export: twelve windows, forty-eight records and 116 history INSERTs, with original FK IDs. | Assignment data artifact; no names/emails/secrets/active QR/PIN values. Requires corresponding academic dependencies and empty M2 tables. |
| docs/module2/openapi.json (new) | Standalone functional OpenAPI 3.0.3 specification for twenty registered operations, roles, parameters, bodies, examples, envelopes and errors. | M2-owned machine-readable API contract; does not alter shared Swagger or create another learning guide. |
| MODULE_2_IMPLEMENTATION_GUIDE.md | This single master guide; current Phase 5 evidence supersedes historical checkpoints. | Preserves original technical explanations/diagrams and all seventy viva questions while focusing on M2-supported contracts, not other-module issue assignments. |

### Reporting formulas and no-data behaviour

Official attendance percentage = (Present+Late+Excused)/official total * 100. Punctuality percentage = Present/(Present+Late)*100, or null when there is no checked-in attendance. low_attendance is true only when there is an official denominator and the calculated attendance rate is strictly below threshold (default 80). Pending/unrecorded/unverified-only data cannot falsely mark a student low attendance. Percentages are calculated after authorisation from persisted outcomes, never hardcoded.

Records/history expose actual scheduled UTC timestamps, course/class/session identity, nullable outcome, separate verification status, recording method, record version and synthetic provenance. Search applies only within authorised results; sort columns/direction are server allowlists. Session window history is tutor/admin only; a student can read only their own record history and cannot obtain a class-wide audit roster. Parents use linked-child summaries, not a separate M2 parent portal.
### Complete M2 HTTP API contract

The standalone machine-readable contract is docs/module2/openapi.json (OpenAPI 3.0.3). This is a functional API specification, not another learning guide. It includes all twenty registered operations, role metadata, query/path schemas, illustrative request/response examples and error codes. Shared Swagger is unchanged. All paths below start with /api/attendance. Existing JWT Bearer authentication and the existing status/success/message/data/meta envelope apply; the two integration operations additionally admit the existing server-to-server token, which must never be embedded in browser code.

| Method/path | Permitted actor and validation | Request example / returned data |
|---|---|---|
| GET /sessions | Student own eligible/frozen sessions; tutor assigned/historical; faculty-scoped admin. Optional academic_term_id/course_offering_id/date_from/date_to/page/per_page<=100 | No body; data.sessions plus pagination and raw-labelled academic clocks/window status |
| GET /sessions/{session} | Authorised student/tutor/admin object scope | No body; session details/window, own record where applicable; no credentials |
| GET /sessions/{session}/roster | Assigned/historical tutor or faculty-scoped admin; report filters and bounded pagination | No body; records and pagination. verification_status=pending or verified selects review state |
| POST /sessions/{session}/open | Assigned tutor; published valid session, valid timing and no existing window | Empty JSON object; 201 window, frozen roster and UTC deadlines. Earliest start-15 minutes |
| GET /my-records | Student only; identity from JWT; report filters | No body; own records, official_summary and pagination |
| GET /records | Student own records, tutor assigned/historical or faculty-scoped admin; report filters | No body; paginated historical records with actual scheduled-time ordering/provenance |
| GET /records/{record}/changes | Own student or authorised tutor/admin | No body; immutable before/after/reason/event/actor/delivery history and pagination |
| GET /sessions/{session}/changes | Authorised tutor/admin only; bounded page/per_page | No body; record and window-level events, including opening/closure/review |
| POST /sessions/{session}/check-ins | Student frozen-roster membership, active window, valid credential, no duplicate | {"method":"pin","credential":"<entered credential>"}; alternatively method=qr. 201 record with Pending verification and server time |
| POST /sessions/{session}/review | Authorised tutor within correction period; suspended window and restored frozen academic state | {"reason":"Reviewed attendance schedule evidence."}; restored window state; no history deletion |
| POST /sessions/{session}/close | Authorised tutor within deadline; opened valid window | {"reason":"Scheduled class attendance completed."}; finalised closed window, unresolved roster becomes Absent/applicable Excused |
| POST /sessions/{session}/finalize | Authorised tutor; ended manual/unopened roster, within deadline | {"reason":"Manual attendance evidence completed."}; explicitly finalised manual roster |
| GET /sessions/{session}/credentials | Authorised managing tutor; active unsuspended window only | No body; window_id, six-character PIN string, qr.credential/expires_at/rotation_seconds=30. Cache-Control no-store/private |
| POST /sessions/{session}/pin/regenerate | Authorised managing tutor; active window; request throttling | Empty JSON object; new PIN/QR credential version, previous PIN invalidated. Never document actual returned values |
| POST /sessions/{session}/manual-records | Authorised tutor, frozen eligible student and unresolved record, valid deadline | {"student_id":52,"outcome":"present","reason":"Reviewed manual attendance evidence."}; 201 manual Pending record |
| POST /sessions/{session}/verify | Authorised tutor; ended/finalised unsuspended resolved roster | Empty JSON object; atomic records collection, verifier/time/history. Unresolved/invalid state aborts transaction |
| POST /records/{record}/verify | Authorised tutor; same ended/finalised constraints | Empty JSON object; verified record and audit evidence |
| PATCH /records/{record} | Authorised current/historical tutor, mandatory reason, current version, ten-day deadline | {"outcome":"absent","reason":"Reviewed correction against evidence.","version":1}; updated version, Pending verification, old verification preserved in history |
| GET /analytics-summary | Own student, assigned/historical tutor, faculty admin, linked parent or authorised internal service | Scope/date/class/course/student filters plus limit<=500/threshold. data.records/recent_sessions/diagnostics/pagination; full-roster official calculation |
| POST /excuse-from-leave | Existing internal service only; actual committed approved leave required | {"leave_request_id":3}; 200 reconciled/synced/changed_records, or 202 deferred/synced=false |

Report queries support academic_term_id, course_offering_id, class_id, course_id, faculty_id, student_id and ISO date bounds where applicable; none can expand the authenticated scope. Record lists add outcome=present/late/absent/excused/unresolved, verification_status=pending/verified, literal search (student number/class code/course code), sort=date/student/outcome/verification_status, direction=asc/desc, page and per_page. Summary deliberately calculates official totals without narrowing the frozen verification roster by outcome/status filters. It retains the established post-aggregation limit/truncated contract.

Examples are illustrative contracts, not permission to write the old shared samples: their correction deadlines have expired. Existing authenticated identity/role fields, recording/verification timestamps and outcomes on student check-in cannot be supplied by a client. Reasons are trimmed, contain a letter and are 10-1000 characters. Excused requires real applicable approved leave.

Status conventions: 200 read/update, 201 opening/manual/check-in creation, 202 deferred committed-leave visibility, 401 absent/invalid/expired authentication, 403 ownership/role/faculty/deadline denial, 404 missing resource, 409 duplicate/stale/suspended/cancelled/finalisation conflict, 422 validation/timing/academic errors, 429 throttling/PIN failures, 503 unavailable timestamp semantics or safe persistence failure. M2 storage errors use the existing generic error envelope; SQL/driver/bindings are not returned or logged. Example summary evidence from the shared database:

```json
{"student_id":52,"class_id":80,"attendance_percentage":50,"punctuality_percentage":100,"low_attendance":true,"demonstration_records":6}
```

### M2-only maintenance and recovery after missed execution

AttendanceLifecycleService::finalizeExpired processes only previously opened, unfinalised windows whose persisted end has passed. It never creates windows for untouched academic sessions. Under the existing lock order, it finalises unresolved entries once and records immutable history. Subsequent executions do not duplicate records/events. Expired credentials are rejected by live guards even before the scheduler runs. Invalid academic schedules/changed authority remain blocked rather than silently altering snapshots. AttendanceLeaveService::reconcile rechecks committed approved leave for existing finalised Absent rows only and does not rewrite genuine Present/Late evidence.

Existing M2 scheduled registrations remain every minute for expiry and every five minutes for reconciliation, with withoutOverlapping. The new attendance:maintain command uses an explicit connection/target and a file-backed mutex, then invokes only those M2 services. Database row locks/constraints retain transaction-level concurrency protection across attendance operations; the file mutex coordinates local command processes, not an invented distributed lock across machines. A delayed command catches up all eligible expired windows instead of assuming it ran on time. No M6 delivery, AI, notification or unrelated module job is invoked. No continuous process was started.

The user separately approved one guarded shared maintenance execution after its read-only preview. The preview found zero expired opened windows, twelve already closed windows and six Absent rows with no matching approved leave. The two approved leaves have different academic scope. The one actual execution returned finalized=0, blocked=0, leave_changes=0. Automatically closed windows=0; newly finalised records=0; generated Absent=0; reconciled Excused=0; errors=0. All 48 database table row fingerprints matched before/after, including every non-M2 table. Counts stayed windows=12, records=48, changes=116, PIN attempts=0. The local tests demonstrate nonzero expiry/reconciliation behaviour with controlled eligible data; this shared no-op run is not proof of a live timed check-in.

```powershell
Set-Location 'C:\xampp\htdocs\attendchain'
$php = 'C:\xampp\php\php.exe'
# Read-only dynamic preview, automatic unique current published term selection:
$preview = & $php artisan attendance:sample-data --connection=mysql | ConvertFrom-Json
$preview
# Explicit term is also supported; normal use no longer specifies a fixed week/reference:
& $php artisan attendance:sample-data --connection=mysql --term=2
# Controlled historical preview; real time is still an upper bound:
& $php artisan attendance:sample-data --connection=mysql --term=2 --reference=2026-11-01
# After review of a future legitimate increment, use a new run UUID and the exact fresh preview:
$run = [guid]::NewGuid().ToString()
& $php artisan attendance:sample-data --connection=mysql --term=2 --run=$run --target=$($preview.target) --plan-hash=$($preview.plan_hash) --demo-database --apply
# One-shot M2-only maintenance, only when authorised; do not start schedule:work against unrelated jobs:
& $php artisan attendance:maintain --connection=mysql --target=$($preview.target)
```

Actual Phase 5 insertion used run ce6529e9-f3c9-42a9-b72d-c79aa1bf5405 and reviewed plan hash a5e91a5dcdcd75f339ddf61b2f63ccdfd50f82bb38ff0ac3096697406e8f59d6. Never reuse an old hash when the preview changes. The operational target fingerprint is 3bbfcce2828e498191c33d36d7687d85a00a2edf6c00382e7ced50233b646f4f. It contains no credentials.

Targeted withdrawal uses the existing --withdraw --run=<UUID> --target=<fingerprint> preview and adds --demo-database --apply only when withdrawal is intended. It suspends that pristine generated run, retains history and excludes it from official totals. It refuses later non-demo operational history and never deletes genuine evidence. No shared withdrawal was executed.

### SQL submission materials and execution order

1. Supply the existing academic/user dependencies first in a fresh approved isolated database. M2 scripts do not create or seed those other modules.
2. Apply database/sql/module2_schema.sql only when the four M2 tables do not exist. It contains the actual four deployed table definitions, InnoDB engines, twenty foreign keys, unique student/session and window/session constraints and actual indexes. No CREATE DATABASE credential/host selection, DROP/TRUNCATE or other-module DDL is included. The existing shared tables must not be recreated.
3. For a submission/demo restore with the same dependency IDs and empty M2 tables, import database/sql/module2_sample_data.sql. It has 176 INSERT statements: 12 windows, 48 records and 116 synthetic history events. It sets/restores session timezone for TIMESTAMP integrity and uses transaction/normal FK enforcement. Duplicate IDs fail; no IGNORE, REPLACE, UPDATE, DELETE or FK disabling is used. On any import error, stop and ROLLBACK the data transaction rather than continuing/committing a partial import; MySQL clients must use stop-on-error, never --force. DDL itself can implicitly commit, so schema creation is a separate step.
4. Normal runtime synchronisation uses attendance:sample-data, not SQL replay. Do not import the sample SQL into the populated shared database.

The export excludes users, names, emails, secrets, active PIN/QR material and unrelated academic rows. Numeric foreign keys are necessary dependencies, not new identity records. Exported JSON includes the immutable synthetic notice and run IDs. Later real-action history is excluded from export. Read-only export restores the connection session timezone even on failure and refuses an existing output filename.

```powershell
# Read-only export to a NEW chosen output filename; existing files are never overwritten:
& $php artisan attendance:export-samples --connection=mysql --target=$($preview.target) --output='C:\path\to\new-m2-submission.sql'
```

The actual committed export in database/sql/module2_sample_data.sql has SHA-256 c3d0ca5a4f55ae974b3b30aa0a9520bdc22d2853231e2e2dea23ea2bdc96e3fc. The creation SQL was read from SHOW CREATE TABLE; no shared DDL was executed. Synthetic fixture INSERTs were round-trip restored under local MariaDB FK constraints inside a rolled-back test transaction, and duplicate SQL replay was rejected rather than overwriting. The shared dataset was not copied wholesale into a local user database for Phase 5 validation.

### Final testing, shared verification and demonstration

Final full suites: isolated SQLite 144 tests / 703 assertions; isolated local MariaDB 121 tests / 699 assertions; combined 265 tests / 1,402 assertions, no failures or skips. All original 232 tests remain, with 33 new Phase 5 executions across both drivers. The security test intentionally raises synthetic SQL/driver markers and verifies a safe response; only a sanitised exception-type warning is logged. No automated test targets shared MySQL.

```powershell
# Use a separate test shell; these process variables do not edit .env:
$env:APP_BASE_PATH = 'C:\xampp\htdocs\attendchain'
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:CACHE_STORE = 'array'
& $php vendor/phpunit/phpunit/phpunit --no-progress --do-not-cache-result tests/Unit/Attendance tests/Feature/Attendance/AttendanceFoundationTest.php tests/Feature/Attendance/AttendanceLifecycleTest.php tests/Feature/Attendance/AttendanceSampleDataTest.php tests/Feature/Attendance/AttendanceCompletionTest.php
& $php vendor/phpunit/phpunit/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceMySqlFoundationTest.php tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php tests/Feature/Attendance/AttendanceMySqlSampleDataTest.php tests/Feature/Attendance/AttendanceMySqlCompletionTest.php
# Close the test shell before using ordinary shared-database commands.
```

Actual shared HTTP-kernel/JWT verification (not browser E2E): student 52 history returns 200 with twelve own records, summary returns 200 with 50% for both classes; tutor history returns 200 with four Pending records, session 1127 roster returns two Pending and its history returns 200; faculty-scoped admin records returns 200 with total 48, while admin verification is 403; linked-parent summary for student 52 returns 200 and student_id=52 only. A dynamically selected genuinely unlinked student is rejected 403; an unrelated tutor's window history is rejected 403; missing/invalid Bearer tokens are 401; cross-student record filtering is 403. An earlier probe used a student that was actually also linked, so it was correctly allowed and was not counted as an unlinked rejection. Fresh JWTs stayed in memory and were not printed or written to documentation.

The actual post-hardening shared record API still returns 200/48, default=mysql/database=attendchain, external audit delivery=false. All four engines are InnoDB and twenty foreign keys remain. Original run row hashes match exactly and all forty-four non-M2 row fingerprints matched the sync interval; the later maintenance comparison matched all forty-eight tables. No migration, other-module data write, external notification/blockchain event, environment switch or continuous scheduler occurred.

Historical API demonstration: obtain a fresh existing development JWT in a normal local app shell, select term 2, show own records/summary, tutor filtered Pending roster and session changes, and the low-attendance/late histories. Student IDs 51-54 and classes 80-81 are actual scoped sample relationships. Student 52 has 50% in both classes; student 53 has multiple Late outcomes with Late counted as attended. Present the immutable demonstration notice. Do not try correcting October records outside their ten-day period. For live QR/PIN/open/close/correction timing, use the isolated controlled test fixtures because no shared current session exists; never change clocks or academic dates. Frontend files remain read-only and no browser E2E is claimed.

Backend startup remains: Set-Location C:\xampp\htdocs\attendchain; set APP_BASE_PATH for this relocated repository; run C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000 in a normal shell without testing DB overrides. Existing frontend startup is documented historically but not executed by this backend task. Existing OAuth/JWT issuance is reused, not replaced.

### Phase 5 completion and presentation answers

Independently implementable M2 backend contracts are complete within the confirmed permissions: session lifecycle, QR/PIN validation, manual/finalisation/verification/correction, scoped histories/metrics, safe M2 maintenance, committed-leave reconciliation, durable history, synthetic provenance, guarded incremental import and SQL/API artifacts. External delivery, administrative writes beyond confirmed entitlements, browser presentation and consumer activation remain deliberately bounded. No arbitrary completion percentage or full-application integration claim is made.

Presentation answer: My module consumes real academic relationships, freezes eligible attendance evidence and enforces timed authenticated check-in and separate tutor verification. Transactions, locks and unique constraints prevent duplicates. Corrections preserve history. Reports use only fully verified finalised rosters. My sample command follows actual academic progress and never overwrites existing evidence or fabricates unsupported history. The same code is tested on isolated SQLite and MariaDB while the operational application uses shared MySQL.

All seventy original viva questions remain. Current clarifications: question 42's backend remainder is now implemented within scope; question 60's shared schema/default switch is completed; question 70's precise claim is backend completion plus actual shared sample/read verification, not frontend/browser or external anchoring completion. The original rubric/report template remains unavailable; SQL creation/sample files, API specification, tests and this guide now provide the stated technical materials, while unseen formal submission requirements cannot be certified.
Final timezone evidence refinement: MySQL membership/class created_at and updated_at are TIMESTAMP values rendered in the database connection's session timezone. Sample historical eligibility now compares UNIX_TIMESTAMP epochs, preventing an eight-hour false exclusion near a lesson boundary. SQLite fixture timestamps are interpreted as UTC in their controlled test context. This does not alter M1 academic DATETIME handling, existing attendance rows or global timezone. A dedicated local MariaDB +08:00 regression verifies a membership at 09:00 Malaysia precedes a 10:00 Malaysia lesson.

Final quality/ownership record: 55 M2-owned PHP files pass syntax and Pint checks; Git whitespace passes. The shared API remains mysql/attendchain and .env stays ignored. Phase 5 adds seven M2 functional/source artifacts and modifies sixteen existing M2/guide paths, with no removed source file. All 266 frontend source fingerprints match their baseline; its Git status is clean. Teammate files/documentation and the pre-existing backend package-lock.json remain unchanged. No commit, push, merge, reset, branch switch, new migration or continuous scheduler was executed. The only committed shared writes were the approved sixteen-record M2 sample increment; the separately approved one-shot maintenance run was a verified no-op. All seventy viva questions retain their short answers and technical explanations; code fences remain balanced.
## Phase 6 — Final M2 frontend and functional integration

### Current completion and ownership

This section supersedes historical statements about frozen frontend files, M2 placeholders and future frontend implementation. All seventy original viva questions remain. LIM SHEREEN (2509846) implemented the M2 frontend integration using the existing design system, layout, navigation, controls, authentication and transport. This does not claim authorship of the original portals or login. Physical camera verification and external integration boundaries are distinguished from implementation.

Actual starting repositories: backend `C:\xampp\htdocs\attendchain`, branch `shereen`, existing commit `ecb5b80`; frontend `C:\xampp\htdocs\IP-frontend`, branch `shereen`, existing commit `673e016`. Both initial working trees were clean. The newer backend commit already contained earlier M2 work and was preserved. No stage, commit, push, merge, reset, branch switch or stash was performed.

Operational default remains `mysql`, database `attendchain`. The ignored existing .env, team keys, SQLite file, local test configuration, global timezone and existing shared records are preserved. No migration or shared attendance write was executed in Phase 6. M2 continues using `malaysia_wall_clock` semantics and Asia/Kuala_Lumpur display. UTC instants are converted exactly once for presentation.

### Actual architecture and request execution

```mermaid
sequenceDiagram
    actor U as Signed-in user
    participant P as M2 TSX page
    participant C as Typed attendance client
    participant A as Existing authenticated transport
    participant B as Laravel M2 policy/controller/service
    participant D as MySQL
    U->>P: Choose session or confirm action
    P->>C: Filters / reason / version / credential
    C->>A: REST request, no-store, optional AbortSignal
    A->>B: Existing M7 JWT Bearer token
    B->>B: Scope, timing, eligibility and lifecycle checks
    B->>D: Bound query or atomic attendance/history transaction
    D-->>P: Persisted result through standard envelope
    P-->>U: Actual outcome and targeted refresh
```

The browser is not an attendance database. The old M2 StorageStore session property and three mock attendance functions were removed. Unrelated stores and shared mock fixtures remain outside M2 ownership. No normal M2 page imports mockData, selects a hardcoded student or assumes an academic week. Existing authentication storage remains unchanged; QR/PIN values exist only in component memory.

### Complete M2 frontend source inventory and explanation

Paths below are relative to `C:\xampp\htdocs\IP-frontend`. New M2 source headers identify LIM SHEREEN. Shared-file authorship is preserved.

| File | Inputs, functions and returned behaviour | Purpose, callers, security and removal impact |
|---|---|---|
| src/services/attendance.ts | `createAttendanceApi(transport)` provides nineteen user-facing methods; Session/Record/Credentials/Summary/Change types; `query`, `encodeAttendanceQr`, `decodeAttendanceQr`, `serverNow` | Single typed REST contract. Validates response collections/expiry, preserves six-digit strings, rejects foreign/oversized QR envelopes and estimates server time offset. All M2 pages depend on it. Removing it breaks actual API integration. |
| src/services/api.ts (M2 sections only) | Registers `attendance: createAttendanceApi(apiRequest)`; M2 errors retain HTTP status | Reuses existing API base URL, Bearer token and error handling. Removes M2 mock operations/local storage only. No replacement authentication or other-module behaviour. |
| src/hooks/useAttendanceQuery.ts | key, loader(signal), pollMs → data/error/loading/reload | Abortable, debounced M2 reads. Cancels stale/unmounted requests, polls only after completion, skips hidden-document polls and retains data on refresh. Removing it loses request lifecycle protection. |
| src/components/attendance/AttendanceCommon.tsx | `label`, `time`, `rate`, `Status`, `Notice`, `Pager`, `RecordFilters`, `HistoryDialog` | Existing Badge/Modal/Field/Button composition. History fetches authorised record or session events. Null percentage never becomes 100. No fabricated hashes or injected HTML. |
| src/components/attendance/SessionBrowser.tsx | selected ID and onSelect; term/week/date/course/class/window/verification/status/search/order/page | Actual scoped lessons and filter metadata; options remain stable during reload. Used by tutor/student/faculty pages. Removing it removes real session discovery. |
| src/components/attendance/TutorCredentials.tsx | session/onChanged; refresh and regenerate | Genuine QRCodeSVG, six-digit PIN, server-expiry countdown, non-overlapping expiry-based refresh, abort/timer cleanup and confirmed regeneration. Expired values hidden; no storage. Removing it removes tutor credentials. |
| src/components/attendance/AttendanceCamera.tsx | onDecoded/disabled; start/stop/image decoder | Lazy ZXing rear-camera preference, user-initiated permission, secure-context checks, duplicate-decode/generation guards, track/control cleanup and 15-second startup timeout. Image decoding is local. Removing it removes QR capture, not server checks. |
| src/components/attendance/AttendanceActionDialog.tsx | action/session/record/eligible students/callbacks; submit | Manual/correct/close/finalize/review/individual/bulk confirmation. Mandatory reasons, current correction version, duplicate-submit guard; errors keep the form open. Recording never auto-verifies. |
| src/components/attendance/AttendanceRecords.tsx | student/evidence flags; filters/history/export | Own or faculty-scoped persisted records; actual schedule/check-in/method/status/version/provenance and paginated history. CSV covers loaded page only with quoting/formula protection. |
| src/components/attendance/AttendanceSummary.tsx | student flag; term/search; server summary | Actual counts, attendance/punctuality, low-attendance, pending/unrecorded/provenance. Honest null/no-data and truncated-result notice. Not a replacement M4 analytics implementation. |
| src/components/attendance/FacultySessions.tsx | scoped selection/details/roster/history | Read-only faculty inspector. No administrative write controls. Used by class/tutor attendance wrappers. |
| src/pages/tutor/TutorAttendancePage.tsx | ?session=id; select/open/refresh; action/history state | Actual lessons, deadlines/server-time remaining, policy capabilities, QR/PIN and close/review/history. Ten-second detail refresh, no full reload. |
| src/pages/tutor/TutorRosterPage.tsx | ?session=id, filters, selected action/record | Actual roster/counts/manual/finalise/close/verify/correct/history. Polls roster only while open; preserves filters and dialogs. Uses actual unopened eligible students or frozen unresolved records. |
| src/pages/tutor/TutorDashboard.tsx (attendance only) | Actual latest scoped session card | Removes old M2 mock helper dependency; unrelated timetable/dashboard content and current portal overview are preserved. This file is not registered as a new global dashboard. |
| src/pages/student/StudentCheckInPage.tsx | selected session, six-character PIN, decoded QR; submit/receipt | Requires an explicitly selected session and rejects a QR for another session before actual check-in; shows real outcome/Pending/time/method/reference. QR/PIN tabs share the selection. No student identity body field or fake blockchain receipt. |
| src/pages/student/StudentAttendancePage.tsx | Own AttendanceRecords wrapper | Personal persisted history and check-in link. Required by existing registered route. |
| src/pages/student/StudentDashboard.tsx (M2 portions only) | Actual AttendanceSummary and attendance/evidence links | Removes fake attendance rates/register strips and blockchain claims from the legacy fallback overview. Existing unrelated student/course/leave/parent sections remain preserved; normal live PortalOverview is unchanged. |
| src/pages/student/StudentAnalyticsPage.tsx | Own AttendanceSummary wrapper | M2 personal attendance summary, separate from global M4 analytics. |
| src/pages/student/StudentReceiptsPage.tsx | Evidence AttendanceRecords wrapper | Actual references and history; clearly distinguishes recording from blockchain anchoring. |
| src/pages/admin/AttendanceReportPage.tsx | Scoped records plus summary | Existing faculty entry: actual filters/CSV/history/metrics, no new write rights or M4 changes. |
| src/pages/admin/AdminClassAttendancePage.tsx | FacultySessions wrapper | Actual scoped class attendance. |
| src/pages/admin/AdminTutorAttendancePage.tsx | FacultySessions wrapper | Academic tutor-supervised sessions; no invented employment attendance. |
| src/App.tsx (nine route expressions) | Existing guards now render completed M2 pages | Existing sidebar/role/auth/non-M2 routes stay intact. No duplicate login or navigation. |
| package.json / package-lock.json | Runtime QR and focused test dependencies/script | qrcode.react ^4.2.0 renders genuine QR; @zxing/browser ^0.2.1 decodes camera/images. Vitest/jsdom/Testing Library provide isolated tests. Existing dependency declarations preserved. |
| vitest.attendance.config.ts | Scoped jsdom tests and reset settings | Adds M2 testing without changing teammate tests. |
| tests/attendance/fixtures.ts | Typed isolated Session/Record/Credentials | Test-only, never operational imports. Removing it breaks tests only. |
| tests/attendance/client.test.ts | Endpoint/query/body/parsing/error/QR checks | Mock transport verifies client contract; not a shared-database test. |
| tests/attendance/workflows.test.tsx | Tutor/student/scanner/summary components | Reasons/version/separate verification, leading-zero PIN, errors, QR submission, foreign QR, camera denial/timeout. Scanner controls are mocked; no physical camera claim. |
| tests/attendance/lifecycle-controls.test.tsx | Cancellation/non-overlap/expiry/timer/action checks | Protects asynchronous lifecycle and exact close/finalize/review/verification calls. |
| tests/attendance/qr-codec.test.ts | Real QR bit matrix → ZXing → strict envelope | Genuine software round trip, distinct from mocked UI scanner and hardware verification. |

How to explain this to the tutor: pages collect intent; the typed client builds requests; existing transport supplies JWT; Laravel independently checks every operation before MySQL changes. A disabled button improves usability and never replaces policy enforcement. Each component exists to present or submit one part of that same backend lifecycle, not a parallel attendance implementation.
### Activated routes and all twenty operation contracts

| Existing route | Page and actual functionality |
|---|---|
| /tutor/session | TutorAttendancePage: real session listing/details/open/QR/PIN/close/review/history |
| /tutor/session/roster | TutorRosterPage: real roster/manual/finalise/verify/correct/history |
| /student/check-in | StudentCheckInPage: camera/image QR decoder and PIN submission |
| /student/attendance | StudentAttendancePage: own records |
| /student/attendance/trends | StudentAnalyticsPage: own M2 summary |
| /student/attendance/receipts | StudentReceiptsPage: actual evidence |
| /admin/attendance | AttendanceReportPage: faculty records/summary |
| /admin/attendance/classes | AdminClassAttendancePage: faculty class attendance |
| /admin/attendance/tutors | AdminTutorAttendancePage: faculty tutor-supervised attendance |

Existing aliases continue redirecting. Existing sidebar and section tabs are reused. Direct URLs/refresh retain selected session through ?session=. M5 parent presentation and M4 global analytics remain separate contracts.

All twenty backend operations were reviewed. Nineteen user-facing operations are connected: GET sessions, session detail, roster, records, my-records, record changes, session changes, credentials and analytics-summary; POST open, check-ins, review, close, finalize, PIN regenerate, manual records, session verify and individual verify; PATCH record correction. The twentieth, POST excuse-from-leave, remains internal service-only and is intentionally absent from the browser client.

Illustrative bodies: manual `{student_id:<eligible>,outcome:"present",reason:<reviewed reason>}`; correction `{outcome:"late",reason:<reviewed reason>,version:<current>}`; check-in `{method:"pin",credential:<six-character entered string>}` or method qr with the server credential. No real credential is published here. QR content is `{type:"attendchain.attendance.v1",session_id:<selected>,credential:<server value>}`. Backend alone generates/validates secrets. Client uses qr.expires_at, pin_expires_at and server_time; deadlines display in Malaysia time. Regeneration invalidates the previous credential version.

Existing Bearer transport and status/success/message/data/meta envelope remain. 401 is missing/expired authentication; 403 wrong role/scope; 404 unavailable resource; 409 duplicate/stale state; 422 invalid input/credential; 429 request/PIN limit; 503 unavailable academic/storage state. Safe existing error messages are shown, failed forms remain open and stale corrections require reload. Success is displayed only after the real response.

### M2 backend additions and their exact responsibilities

| Backend path | Actual methods/change and why necessary |
|---|---|
| app/Http/Controllers/Api/AttendanceSessionApiController.php | index adds scoped terms/classes, server_time and dynamic current_week; sessionData supplies actual course/group/tutor/venue, UTC schedule/deadlines, verification/count metadata and policy capabilities. show returns eligible students only to authorised tutor/admin before freeze, without creating a roster. Student privacy and timing fail-closed remain. |
| app/Http/Requests/Attendance/AttendanceIndexRequest.php | Validates academic_week with required term, course_id/class_id/search/academic_status/window_state/verification_status/direction; actor-supplied identity remains prohibited. |
| app/Services/Attendance/AttendanceService.php::sessions | Applies those filters inside existing authorised published scope; term-anchored seven-day week boundaries, bound search and allowlisted sorting. Stored open can include expired awaiting closure; UI explains this filter. |
| app/Services/Attendance/AttendanceLifecycleService.php::credentials | Adds session_id/server_time/pin_expires_at to existing tutor-only response. Existing HMAC/PIN hashing/expiry/limits are unchanged. |
| app/Http/Controllers/Api/AttendanceRecordApiController.php::mine | Uses existing orderedRecords pipeline for scheduled-time sorting and filters, retaining own-student scope. |
| tests/Feature/Attendance/AttendanceFrontendContractTest.php | Four new SQLite cases: metadata/eligible-roster read-only behaviour, student privacy/capabilities, filters/current week, protected credentials/expiry. |
| tests/Feature/Attendance/AttendanceMySqlFrontendContractTest.php | Executes the same four cases with existing loopback/schema/hostname/fixture guards. |
| tests/Feature/Attendance/AttendanceCompletionTest.php | Replaces stale hardcoded expected week with actual MySQL server date; controlled SQLite date remains isolated. |
| tests/Support/AttendanceBrowserFixture.php | CLI-only fixture builder: testing + SQLite + exclusive new named file inside system TEMP required. Reuses M2 fixture graph and existing M7 dev-login. Creates relative-current sessions only in disposable data; no operational route, bypass or clock override. |
| docs/module2/openapi.json | Version 1.1.0 adds real filters, metadata, capabilities, eligible roster and credential expiry. Still twenty operations; shared Swagger unchanged. |

These changes supply frontend presentation and filters while preserving the same lifecycle, official formulas, deadlines, database structure and external contracts. Existing M2 service/model/policy/SQL inventories above remain applicable. The original two migrations remain deployed; no Phase 6 migration is needed.

### Actual user flows, security and design

Tutor: select scoped lesson → inspect schedule/deadlines → open only when server permits → show genuine QR/PIN → monitor persisted roster → close with reason → classify unresolved Absent/applicable Excused → review/verify → correct within ten days using reason/current version → inspect immutable before/after evidence. Manual recording of an unopened ended lesson freezes the actual roster, records only the selected student and requires explicit finalisation for remaining rows. Recording is separate from verification.

Student: existing login → select eligible class session → choose QR or PIN tab → strict QR decode with selected-session match, or six-digit PIN → authorised selected-session fetch → actual credential submission → actual outcome/Pending reference → own history/summary/evidence. Server checks identity, frozen eligibility, signature/expiry, late deadline, duplicates and attempt limits. Foreign QR is rejected before submission. No another-student ID is accepted as identity.

Faculty Admin: existing role/profile establishes faculty → actual scoped sessions/records → read roster/history/summary → filters/order/page/export loaded records. No open/verify/correct entitlement is granted. Server restrictions remain independent of UI visibility.

Existing AppLayout/Page/Card/Button/Badge/Field/SelectField/Modal components, typography and semantic colour tokens are reused. Responsive cards avoid forced wide tables. Desktop 1280px and mobile 390px checks had no horizontal page overflow; existing sidebar/mobile More navigation and confirmation controls work. No unrelated layout, auth, navigation or other-module design was rewritten.

Security: credentials stay in memory, response cache is no-store, expiry hides QR/PIN, timers/requests/scanner tracks clean up, stale generation guards prevent obsolete async updates, mutations have duplicate guards and mandatory confirmation/reasons, correction sends current version and failed forms retain evidence. Camera start requires user action, secure context and permission; 15-second startup timeout prevents an indefinite spinner. No credential is logged or persisted and no blockchain transaction is fabricated.

### Actual verification results and limitations

| Layer | Actual evidence |
|---|---|
| Complete SQLite/unit M2 | 148 tests / 735 assertions, zero failures/skips |
| Complete guarded local MariaDB | 125 tests / 731 assertions, zero failures/skips; actual separate-process concurrency retained |
| Combined backend | 273 tests / 1,466 assertions; prior 265 preserved plus eight new frontend-contract executions |
| Frontend | 33 tests across four test files pass; typed client, user actions, leading zeros, QR envelope/software decoding, errors, denial/timeout, cancellation, non-overlap and expiry |
| TypeScript/build | npm run build passes: tsc -b then vite build. Large-bundle warning is informational. Existing package has no lint script/config; no lint pass is claimed. |
| PHP quality | Changed M2 PHP files pass syntax and Pint. Final whitespace/ownership review follows. |
| Isolated real browser | Existing tutor/student/admin login, session listing/details/open, genuine rendered QR, automatic QR-pattern rotation with fixed PIN, regeneration, successful Present/Pending PIN check-in, close/Excused, bulk verification, correction Verified→Pending/history, individual re-verification, manual recording/finalise/Absent, own calculated summary and read-only faculty reports. Writes remained in guarded TEMP SQLite fixtures. |
| Actual shared browser | Temporary loopback frontend 3002/API 8004 with MySQL session READ ONLY and non-read method blocking except existing dev-login. Student sees twelve real persisted records and 50% for each course; tutor sees session 1127 four records/two Pending and eight synthetic history events; faculty report shows persisted records and no write actions. No fake operational data. |
| Shared HTTP-kernel/JWT | Existing student/tutor/admin/linked-parent logins 200; scoped sessions/history/summary 200; cross-student 403; admin tutor-credential request 403; missing/invalid Bearer 401. Tokens stayed in memory. |
| Camera/QR live limits | In-app browser supplied no working camera stream. Start/stop and new 15-second timeout/PIN fallback were verified. PNG image decoding reached the real backend, which rejected the expired transferred credential; a later SVG file was unreadable. No successful physical-camera scan or successful live browser QR check-in is claimed. Software decoding and submission wiring pass independently. Physical mobile testing remains necessary. |

An initial server-enforced read-only kernel probe returned safe 503 because Laravel constructed its database rate limiter before the runtime cache override; no table changed. Process-only CACHE_STORE=array selected before bootstrap resolved the verification harness issue. Subsequent shared reads passed. Temporary read-only browser server similarly used array cache/session before bootstrap, without changing source, .env or authentication. Isolated signing secrets were random/process-only and never printed.

### Actual shared academic progress and persistent data

Database-derived reference date is 2026-12-07 Asia/Kuala_Lumpur. Term 2 (`2026-10`) starts 2026-10-05 and ends 2027-01-24. Dynamic current week is 10, 2026-12-07 through 2026-12-13. No runtime week is hardcoded. The separate future term correctly reports current_week=0.

Read-only sample preview proposes zero new windows/records. Existing twelve windows are preserved. The source timetable supplies no additional eligible completed Week-10 lesson; six historical sessions lack reliable unchanged eligibility and two source sessions fall outside the term. No new sample write or maintenance run is necessary.

| Shared persisted data | Before | After |
|---|---:|---:|
| attendance_windows | 12 | 12 |
| attendance_records | 48 | 48 |
| attendance_record_changes | 116 | 116 |
| attendance_pin_attempts | 0 | 0 |
| Present / Late / Absent / Excused | 38 / 4 / 6 / 0 | 38 / 4 / 6 / 0 |
| Verified / Pending | 44 / 4 | 44 / 4 |

Weeks 1, 2, 3, 4, 8 and 9 each have eight persisted records; Weeks 5–7 and 10 have zero. Four students, two classes and twelve sessions are covered. Explicit provenance identifies assignment demonstration data rather than genuine student/tutor activity. Synthetic notifications/external blockchain delivery remain disabled. No legitimate current shared lesson exists for the demonstration accounts; timed writes used isolated current fixtures rather than modifying M1 dates or the computer clock.
### Exact PowerShell startup, tests and safe demonstration

Use separate fresh terminals for normal operation and tests. Never start normal operation from a test shell retaining DB overrides. Existing .env selects shared MySQL and contains team secrets; do not print it.

```powershell
# Terminal 1: normal backend using existing shared .env
Set-Location C:\xampp\htdocs\attendchain
$env:APP_BASE_PATH = (Get-Location).Path
& C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000

# Terminal 2: normal frontend; open http://localhost:3000
Set-Location C:\xampp\htdocs\IP-frontend
$env:VITE_API_BASE_URL = 'http://localhost:8000/api'
npm run dev -- --port=3000 --strictPort
# If occupied, reuse the existing authorised process rather than starting another.

# Fresh backend test terminal: bootstrap and fixtures explicitly isolated
Set-Location C:\xampp\htdocs\attendchain
$env:APP_BASE_PATH = (Get-Location).Path
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:CACHE_STORE = 'array'
$php = 'C:\xampp\php\php.exe'
& $php vendor/bin/phpunit --no-progress --do-not-cache-result tests/Unit/Attendance tests/Feature/Attendance/AttendanceFoundationTest.php tests/Feature/Attendance/AttendanceLifecycleTest.php tests/Feature/Attendance/AttendanceSampleDataTest.php tests/Feature/Attendance/AttendanceCompletionTest.php tests/Feature/Attendance/AttendanceFrontendContractTest.php
& $php vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceMySqlFoundationTest.php tests/Feature/Attendance/AttendanceMySqlLifecycleTest.php tests/Feature/Attendance/AttendanceMySqlSampleDataTest.php tests/Feature/Attendance/AttendanceMySqlCompletionTest.php tests/Feature/Attendance/AttendanceMySqlFrontendContractTest.php
# MariaDB subclasses use only existing M2_MYSQL_TEST_* settings and guard checks.
# Close the test terminal after completion.

# Frontend tests, strict TypeScript and production build
Set-Location C:\xampp\htdocs\IP-frontend
npm run test:m2
npm run build

# Normal backend terminal: read-only actual academic-progress preview
Set-Location C:\xampp\htdocs\attendchain
& C:\xampp\php\php.exe artisan attendance:sample-data --connection=mysql --term=2
```

Do not start an unrestricted scheduler or continuous shared maintenance for the demonstration. The existing attendance:maintain command is M2-only, but additional shared maintenance remains a separately authorised operation. Maintenance/finalisation/reconciliation are tested in isolated suites. External audit remains disabled.

Reproduce safe write demonstrations with a fresh guarded browser fixture:

```powershell
# Dedicated disposable backend terminal ONLY
Set-Location C:\xampp\htdocs\attendchain
$env:APP_BASE_PATH = (Get-Location).Path
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $env:TEMP ('attendchain_m2_browser_' + [guid]::NewGuid().ToString('N') + '.sqlite')
$env:API_JWT_SECRET = [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:ATTENDCHAIN_INTEGRATION_MODE = 'stub'
$env:ATTENDCHAIN_DEMO_FIXTURES = 'false'
$env:ATTENDCHAIN_CORS_ALLOWED_ORIGINS = 'http://localhost:3001,http://127.0.0.1:3001'
& C:\xampp\php\php.exe tests/Support/AttendanceBrowserFixture.php
if ($LASTEXITCODE -ne 0) { throw 'Fixture creation refused; stop.' }
& C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8002

# Separate disposable frontend terminal
Set-Location C:\xampp\htdocs\IP-frontend
$env:VITE_API_BASE_URL = 'http://127.0.0.1:8002/api'
npm run dev -- --host=127.0.0.1 --port=3001 --strictPort
```

Isolated accounts are m2.tutor@example.test, m2.student@example.test, m2.student2@example.test and m2.admin@example.test, created only in the guarded TEMP database. Use existing local email development login, not another API. Helper prints actual session IDs: open QR scenario, observe rotation/PIN, check in as first student, close after class end, review second student's approved leave, verify/correct/history. The ended manual scenario supports recording/finalisation immediately. Helper refuses to overwrite an existing fixture. Never point it at an application database. Close disposable servers afterward; they do not change the normal shared default.

Normal shared demonstration: sign in with an existing authorised account; show own records and course summary, tutor Pending roster/history and faculty scoped records. Labels identify synthetic evidence. Avoid writes without current authorisation. For physical QR capture, display tutor QR on one device and scan on a student phone using authorised HTTPS hosting. A phone's localhost is not the desktop, and LAN HTTP generally does not satisfy camera secure-context requirements. Do not bypass browser security or lengthen QR validity. PIN remains available if permission/hardware is unavailable.

### Final completion checklist and presentation answers

| Area | Actual classification |
|---|---|
| M2 backend lifecycle, scope, history, reporting and maintenance | IMPLEMENTED AND TESTED |
| Nine frontend routes and nineteen user-facing API methods | IMPLEMENTED AND TESTED |
| QR rendering/rotation, PIN/regeneration and successful browser PIN submission | IMPLEMENTED AND TESTED in isolated browser; shared historical reads verified separately |
| Physical mobile camera capture / successful live browser QR check-in | IMPLEMENTED BUT NOT LIVE-VERIFIED; software decoder/submission pass; hardware/transfer limits above |
| Shared schema/default and persisted historical frontend reads | IMPLEMENTED AND TESTED; no Phase 6 shared attendance writes |
| Faculty reads and denied writes | IMPLEMENTED AND TESTED within confirmed entitlements |
| Broader admin write entitlement | APPROVAL REQUIRED; remains denied |
| Linked-parent summary and committed-leave endpoint | IMPLEMENTED AND TESTED M2 contracts; not a duplicate parent portal |
| External consumers/notifications/blockchain/AI activation | EXTERNAL DEPENDENCY; not enabled by M2 |
| Real Google OAuth browser round trip | IMPLEMENTED BUT NOT LIVE-VERIFIED by this task; existing M7 reused |
| Additional migrations/schema recreation | NOT APPLICABLE; existing deployment preserved |
| Original formal assignment rubric/report template | Unavailable; unseen submission criteria cannot be certified |

Updated answer to viva question 70: I completed M2 frontend and backend within confirmed permissions, verified shared persisted reads, and tested timed writes in isolated real-browser fixtures. I do not claim physical-camera capture or external blockchain anchoring. This is evidence-based completion rather than treating test counts as proof of every external system.

Frontend presentation answer: qrcode.react renders the server credential; ZXing decodes camera/image input; decodeAttendanceQr checks its public structure; the backend alone checks identity/roster/signature/expiry/timing/duplicates. The browser cannot grant attendance or verification.

Polling answer: reads are abortable and scheduled after completion; hidden documents do not trigger periodic reads, and credential refresh follows server expiry. Mutations preserve failure state and prevent duplicate submits. Credentials disappear on expiry/unmount and are never stored.

Assignment evidence includes real React/TSX, authenticated REST, MVC/Service Layer/Eloquent, QR/PIN Strategy implementations, locks/transactions/unique constraints/version protection, MySQL persistence, immutable local history, existing SQL creation/sample export, OpenAPI, focused tests and this guide. Original design/auth/academic dependencies are reused rather than claimed as individual work. SQL files remain functional submission artifacts and are not run against already-deployed shared tables.

Phase 6 final source review: eleven backend paths and thirty-one frontend paths differ from the clean starting inventories, all within M2 or documented minimal shared registrations. Existing frontend package versions are unchanged; sixty lockfile entries were added for approved QR/test dependencies. Parent presentation, authentication, shared layout/navigation, backend teammate files and the pre-existing backend package-lock.json retain original fingerprints. Generated dist/node_modules and TEMP databases/router/QR files are excluded from Git. No changes were staged and no additional learning guide was created. All 59 authored/registered M2 PHP files pass syntax checks.

Final preservation verification: all forty-eight shared base tables were compared using sorted row-content digests. Forty-seven match exactly, including all four M2 tables and every academic/user/leave/notification/history table. Only the framework cache digest changed during the observation interval; no restoration or unsupported attribution was made. M2 verification used read-only transactions/sessions and process-only array cache. All 58 M2-owned PHP files pass Pint; 59 authored/registered PHP files pass syntax. The unchanged mixed-module routes/api.php was excluded from the M2 formatting scope. No credentials matched the changed-file secret-value scan, and .env remains ignored.


### Final continuation verification — 7 December 2026

Verification resumed after the earlier tool approval-service usage limit without restarting implementation. Existing user-side commits were found: backend shereen `661109eadfd6dbdd757fa98e3b86e558e31d88f8` (wiring with frontend), frontend shereen `9994f1c6e8f52d37fecb94569bc1d256c6024fe9` (wiring frontend with module 2 - attendance). These commits were not created by the agent. Both working trees were clean before this guide update. All eleven backend and thirty-one frontend Phase 6 paths are included in those commits; preserve them.

Complete suites rerun against these revisions: SQLite/unit 148 tests/735 assertions; guarded local MariaDB 125 tests/731 assertions; combined 273 tests/1,466 assertions, no failures/skips. Frontend 33 tests pass; strict TypeScript and production build pass. No existing lint command is present. Build reports a non-failing bundle-size warning. Configured-secret scanning across both repositories' Phase 6 paths found zero matches; .env remains ignored and JWT is configured without exposing its value.

Read-only shared verification reconfirmed mysql/attendchain, MySQL 8.4.13, four InnoDB tables, twenty foreign keys, original migrations in batch 11 and unchanged M2 counts: 12 windows, 48 records, 116 changes, zero PIN attempts. Present 38, Late 4, Absent 6, Excused 0; Verified 44, Pending 4. No migration, sample insertion, maintenance run, environment/global-timezone change, teammate implementation change or external delivery occurred in continuation. Physical-camera and successful live QR check-in verification remain unclaimed; prior isolated PIN/lifecycle and protected shared-browser evidence remains applicable.

### Current Git review and optional guide-only staging — NOT EXECUTED

Source is already committed in the existing revisions. Do not duplicate or rewrite those commits. The only new continuation change is this final guide update. Review the prior source changes through the existing revisions:

```powershell
Set-Location C:\xampp\htdocs\attendchain
git status --short
git diff ecb5b80 661109e --stat
git diff ecb5b80 661109e --name-only
git diff -- MODULE_2_IMPLEMENTATION_GUIDE.md
git diff --check
# Optional, after your review; staging/commit commands were NOT executed:
git add -- MODULE_2_IMPLEMENTATION_GUIDE.md
git diff --cached --check
git diff --cached
# git commit -m "Document final M2 frontend and shared verification"

Set-Location C:\xampp\htdocs\IP-frontend
git status --short
git diff 673e016 9994f1c --stat
git diff 673e016 9994f1c --name-only
# Clean working tree: nothing new to stage or commit.
```

For equivalent reviewed source commits in another checkout, suitable separate messages are "Complete M2 frontend API contracts and verification" and "Integrate M2 attendance workflows with authenticated APIs". Never stage .env, backups, local databases, TEMP QR/router artifacts, vendor, node_modules or generated dist. No automatic commit or push was performed.


## Phase 6 final refinement — first, session-based attendance approach

This section supersedes earlier descriptions that permit QR decoding to choose a session. The first approach requires the student to select an eligible class session before either check-in method. The QR session identifier is used only to validate that selection; it never automatically changes it. No centralised/session-independent check-in, new endpoint or login system has been implemented. All nine M2 routes and twenty backend operations are preserved.

### Final check-in interface and request handling

`C:\xampp\htdocs\IP-frontend\src\pages\student\StudentCheckInPage.tsx` now places the existing SessionBrowser above two segmented tabs: QR Check-In (default) and PIN Check-In. Only the selected panel is mounted. Existing segmented-bar/segmented-item styling, Card, Button and TextField components maintain the existing design and mobile sizing. Tab/tabpanel relationships, selected states, roving focus and arrow/Home/End keyboard selection are explicit.

QR shows existing camera controls, local QR-image decoding and concise instructions. PIN shows the six-character numeric field and Check In button. Selected session is retained when switching methods; PIN remains a string so leading zeros survive. Inputs remain unavailable without an eligible selected open session, while a request is pending, or when attendance is already recorded.

`changeMethod` clears obsolete submission errors and invalidates the prior request generation; conditionally unmounting AttendanceCamera invokes its existing scanner/timer/media-track cleanup. Session changes remount the scanner with a new key. `submit` retains the shared pending ref, fetches the selected session and invokes the existing session-specific check-in endpoint. It does not start a write if the preflight context has changed; results/errors from an already-sent write cannot overwrite another method/session view. A successful persisted write refreshes session data even when its old receipt is suppressed. Unmount guards prevent state updates after leaving the page. Existing polling remains abortable; no full-page refresh, scroll reset or backend rewrite is introduced.

`scan` uses the existing strict QR decoder and requires its session_id to equal the explicitly selected ID. A different-session QR produces a clear error without a check-in request or automatic selection. Invalid and expired credentials still undergo the existing backend validation. No PIN/QR secret is generated in the browser or stored persistently.

Focused source review confirmed the tutor's existing manual/finalise/close/verify/correct/history actions and faculty read-only scope remain wired to actual M2 APIs. No additional backend changes were necessary; administrative write restrictions are unchanged. Existing QR/PIN handlers and camera component are reused rather than rebuilt.

### Modified files and targeted verification

| File | Actual refinement |
|---|---|
| C:\xampp\htdocs\IP-frontend\src\pages\student\StudentCheckInPage.tsx | Session-first selection, accessible single-method tabs, selected-session QR validation, camera unmount, cleared errors and stale-request guards |
| C:\xampp\htdocs\IP-frontend\tests\attendance\check-in-tabs.test.tsx | Ten focused regressions for default/exclusive panels, ordering/mobile classes, selected session, leading-zero PIN, cleanup, wrong-session rejection, QR wiring/duplicates, stale success/error, error clearing, image decoding and keyboard selection |
| C:\xampp\htdocs\IP-frontend\tests\attendance\workflows.test.tsx | Existing affected student scenarios now select the PIN tab or explicit QR session; other test cases unchanged |
| C:\xampp\htdocs\attendchain\MODULE_2_IMPLEMENTATION_GUIDE.md | This relevant refinement and manual demonstration procedure; prior uncommitted guide content preserved |

Targeted results: ten new tab regressions pass. Four directly affected existing student workflow tests pass. Nine unrelated cases in the selected existing file were excluded by the test-name filter, not failed or claimed as rerun. The prior complete suites (273 backend tests / 1,466 assertions and 33 frontend tests) are accepted as their historical baseline; the full suites and backend tests were intentionally not rerun for this frontend-only refinement. This is fourteen targeted passing executions, not a new full-suite total.

Commands executed:

```powershell
Set-Location C:\xampp\htdocs\IP-frontend
npm run test:m2 -- tests/attendance/check-in-tabs.test.tsx
npm run test:m2 -- tests/attendance/workflows.test.tsx -t 'Student check-in|routes a decoded QR|rejects a foreign QR'
npm run build
```

Camera startup is now manually confirmed by the user. Actual physical scanning of a genuine attendance QR remains pending the user's test. No further camera-startup troubleshooting or complete E2E replay was performed. Responsive tab layout is covered by existing mobile sizing/design classes and focused rendering checks; no additional physical-device layout claim is made.

### Obtain and scan a genuine currently valid QR

Read-only shared availability check at 2026-12-07 01:20 Asia/Kuala_Lumpur found no current opening/check-in session for existing tutor `tutor.ong@tarc.edu.my` and eligible student `student.hui@tarc.edu.my`. Do not change shared academic dates, clocks or attendance records to manufacture one. Therefore use the existing isolated demonstration procedure below when ready to test. These commands are instructions only: no fixtures/accounts/attendance were created during this refinement.

1. In a dedicated test terminal, use the already implemented guarded fixture helper and start the isolated backend. Keep normal shared .env unchanged:

```powershell
Set-Location C:\xampp\htdocs\attendchain
$env:APP_BASE_PATH = (Get-Location).Path
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $env:TEMP ('attendchain_m2_browser_' + [guid]::NewGuid().ToString('N') + '.sqlite')
$env:API_JWT_SECRET = [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:ATTENDCHAIN_INTEGRATION_MODE = 'stub'
$env:ATTENDCHAIN_DEMO_FIXTURES = 'false'
$env:ATTENDCHAIN_CORS_ALLOWED_ORIGINS = 'http://localhost:3001,http://127.0.0.1:3001'
& C:\xampp\php\php.exe tests/Support/AttendanceBrowserFixture.php
if ($LASTEXITCODE -ne 0) { throw 'Fixture creation refused; stop.' }
& C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8002
```

The helper refuses to overwrite an existing TEMP fixture or use shared MySQL. It prints qr_session and qr_ends_at. The first session is normally ID 1 in this new isolated database; use the actual printed ID. It ends thirty minutes after fixture creation, so perform the manual test within that real window. This does not override time. If an older fixture has expired, do not edit its academic dates; use the existing helper procedure only when you choose to prepare a new isolated demonstration.

2. Start a separate frontend process using process-only configuration:

```powershell
Set-Location C:\xampp\htdocs\IP-frontend
$env:VITE_API_BASE_URL = 'http://127.0.0.1:8002/api'
npm run dev -- --host=127.0.0.1 --port=3001 --strictPort
```

3. Use two separate browser profiles/private contexts so student login does not replace the tutor's authentication. Tutor account: `m2.tutor@example.test`. Corresponding eligible student: `m2.student@example.test`. Use the existing development email login. These accounts belong only to that isolated fixture, not shared MySQL.
4. Tutor opens `http://127.0.0.1:3001/tutor/session?session=1` (replace ID with printed qr_session), checks the actual selected lesson and clicks Open attendance. The existing tutor interface obtains the real backend credential and displays the scannable QR. Keep this page open; it rotates automatically every thirty seconds. Do not regenerate a static token or reuse an old screenshot.
5. Student opens `http://127.0.0.1:3001/student/check-in?session=1` in the other context, explicitly selects the same lesson if needed, leaves QR Check-In selected and starts the camera. Aim it at the currently displayed tutor QR. The image option also remains available, but a transferred screenshot can expire during transfer.
6. Expected successful result: Attendance recorded with the actual selected course/session, server check-in time, method qr, record reference and Pending verification. Scanning promptly after opening should produce Present; after the server's late deadline it produces Late. Verification is a separate tutor operation. Check the tutor roster and the student's own attendance history to confirm the same persisted record. Repeating the scan must not create a duplicate.

A phone's localhost is the phone itself. For physical cross-device scanning, use the already authorised HTTPS development setup that successfully opens the camera and route both clients to this same isolated backend through that setup. Do not assume the loopback URLs above are reachable from a phone, bypass camera security, expose shared secrets or change normal shared .env. A single computer can also use separate browser profiles and a camera aimed at a second display. The exact device/HTTPS hosting arrangement remains user-controlled; no new server exposure was configured here.

Normal operation continues using shared MySQL. Close the disposable test terminals afterward; do not launch normal operation from their test environment. Database population, additional shared writes, sample generation changes, migrations and maintenance remain outside this refinement. No second attendance approach is implemented.

Final refinement verification: TypeScript and the production build passed after the fourteen targeted checks; only the existing non-failing bundle-size warning remains. Git whitespace checks pass. No backend implementation/configuration, routes, dependencies, sample generator, SQL export, migrations or other-module code changed. Only the M2 check-in page, its existing affected tests, one new targeted test file and this previously modified master guide are changed. No accounts/fixtures/attendance were created, no shared maintenance ran and no staging/commit/push occurred. Camera startup is user-confirmed; actual physical attendance QR scanning remains pending.


## Phase 7 — Current centralised check-in and My Attendance

This section supersedes earlier descriptions of the normal student session-selection interface. Earlier phases remain as development history and retain their testing evidence. Approach 1 is the previous interface and compatible session-specific API foundation. Approach 2 is now the normal student interface: the student scans a tutor QR or enters a PIN without choosing a session. Tutors still select the class session they manage. Existing authentication, tutor/admin permissions, official reporting rules and historical evidence remain unchanged.

### Centralised request and secure resolution

`POST /api/attendance/check-ins` uses existing JWT/student middleware and accepts only the method and credential. For example, `{"method":"pin","credential":"<six-digit-string>"}` illustrates the shape without publishing a live PIN. Client-supplied student, session, window, outcome and actor identities are prohibited. A public QR envelope may contain a session hint for compatibility; it is never trusted as authority. The backend validates the existing signed QR credential, version, rotation/expiry and the authenticated student's frozen roster before using the existing lifecycle transaction. No new authentication or decorative QR implementation exists.

PIN resolution first applies an authenticated-student five-failed-attempts-per-minute guard, including when no session matches. It searches at most 32 eligible open frozen-roster windows and uses the existing PIN hash checks. Zero matches return a generic 422. Multiple eligible matches return 409 and instruct the student to use QR; the backend never chooses an arbitrary session. Identical PINs on unrelated rosters do not create an ambiguity for the authenticated student. Candidate overflow also fails safely with a QR alternative. Leading zeros are retained as strings. Existing per-window attempt limits remain effective; mixing central and session-specific submissions cannot reset the global counter. Central failures count once, not once per candidate. The route's broader request throttle also remains active.

A database mutex serialises credential opening/regeneration and central PIN resolution through recording. Locks are acquired in credential-guard then attendance-window order. This prevents a concurrent regeneration or newly opened colliding PIN from changing the candidate set between resolution and recording. Allocation makes bounded best-effort collision avoidance checks against active windows; it does not promise globally unique PINs. Ambiguity checks are always required. Existing unique attendance constraints and row locks still prevent duplicate recording. Failed-attempt counters commit even when the request returns a controlled error. No QR/PIN credentials are stored in the new guard table or logs.

Successful central submission returns 201 using the existing response envelope, with `data.record` and `data.session`. The record is initially Pending verification and identifies the actual backend-resolved course/session, check-in time, method and outcome. Duplicate attendance returns 409; expired/invalid credentials return the existing validation error; throttling returns 429. Suspended, cancelled, expired, ineligible and closed windows cannot be bypassed through central resolution. Corrections, approved leave and Present/Late deadlines retain their previous business rules.

### Additive storage and deployment boundary

Prepared migration: `database/migrations/2026_12_07_000403_create_m2_check_in_guards_table.php`. It creates only `attendance_check_in_guards` with InnoDB: primary `guard_key` varchar(120), unsigned `failures` integer default 0, nullable indexed unsigned-bigint `minute_bucket`. The `credentials` row is the mutex; student/minute keys hold failed attempts. Rows are created lazily. Existing four M2 tables and all other modules' structures are unchanged. The old per-window attempt table cannot safely express failures before a window has been resolved, so this small M2-owned table is necessary.

The migration was exercised only in explicitly isolated SQLite/MariaDB tests. **It has not been deployed to shared MySQL.** Shared read-only inspection found 12 windows, 48 attendance records, 116 change records and zero per-window PIN-attempt rows; the guard table was absent. Existing deployed M2 migration history remains batch 11. No shared attendance was inserted or altered during Phase 7. Central PIN therefore deliberately returns 503 with a QR alternative on the current shared deployment. Central QR and existing session-specific operations retain their existing-schema paths. Once the guard table is approved and deployed, both central and legacy PIN submissions share the new global limiter.

Only after separate shared migration approval, database identity/backup checks and conflict inspection, the targeted deployment would be:

```powershell
Set-Location C:\xampp\htdocs\attendchain
& C:\xampp\php\php.exe artisan migrate --database=mysql --path=database/migrations/2026_12_07_000403_create_m2_check_in_guards_table.php --force
```

This is an unexecuted deployment instruction, not permission or evidence of deployment. Never run unrestricted migrations or automated tests on shared MySQL. Verify the table, index and single migration-history entry afterwards. Do not roll back existing M2 tables or restore unrelated team data. Any recovery must be limited to this new structure and separately reviewed if runtime counters have already been used. Normal `.env`, shared default connection and existing credentials were not changed.

### My Attendance: one page and two tabs

`/student/attendance` now contains Overview and History only. The academic-term selector is shared above the panel; the check-in link opens `/student/check-in`. Duplicated sidebar sub-tabs are removed only from the M2 student attendance entry. Overview shows a compact overall percentage circle, actual outcome counts, smaller subject circles and one integrated weekly chart. Green/red indicators follow the effective existing attendance threshold; no-data is neutral and never fabricated as 100%. Subject percentages aggregate the same course across teaching classes. Overall percentage is calculated from full persisted eligible counts, not averaged from subject percentages or limited to a paginated history page.

The existing official formula is preserved: `(Present + Late + Excused) / eligible official records × 100`; punctuality remains `Present / (Present + Late) × 100`. Official records still require completed, finalised, verified, published and non-cancelled/non-suspended sessions. Pending evidence is visible separately. Existing effective analytics policy supplies the threshold through a read-only lookup. Dynamic academic weeks are anchored to real term start dates; missing/future weeks have null attendance rather than invented values. The overview read is transactional so its totals and subject/week breakdown come from one consistent operation.

History supports newest-first pagination, course/outcome/verification and date filters. Separate badges distinguish outcome from verification. Subject View Details switches to History with a course filter. Record details and own change evidence are integrated into this page; internal actor IDs, delivery metadata and staff-only audit fields are not rendered. No-data and request failures have explicit states. CSV export remains scoped to the currently retrieved page. Legacy trends routes redirect to the integrated weekly chart, and receipts routes redirect to History while preserving query/deep-link context. Existing route registrations are retained.

### Source inventory and responsibilities

All paths below are relative to their stated repository; these are M2 contributions by LIM SHEREEN (2509846).

| Backend path | Purpose, important methods and dependencies |
|---|---|
| `app/Services/Attendance/AttendanceCheckInGuard.php` | `available`, `credentials`, `pin`, `newPin`: database mutex, global counters and bounded allocation; accepts actor/callback and returns callback result or controlled HTTP error. Used by resolver and existing lifecycle/opening services. Removing it removes central PIN race/limiter guarantees. |
| `app/Services/Attendance/AttendanceCheckInResolver.php` | `submit` selects QR/PIN resolution, validates eligible signed credentials and delegates recording to the existing lifecycle. It never accepts client identity/session authority. Removing it removes automatic resolution. |
| `app/Http/Requests/Attendance/CentralAttendanceCheckInRequest.php` | Validates method/credential and prohibits spoofed identities/session/outcome fields. PIN syntax is checked inside the failure guard so malformed guesses count. |
| `app/Http/Controllers/Api/AttendanceCentralApiController.php` | `checkIn` returns existing-envelope record/session; `overview` returns authenticated student's complete scoped report. Responses use private no-store handling for check-in evidence. |
| `app/Services/Attendance/AttendanceReportingService.php` | `studentOverview` and its transactional implementation compute overall/course/week metrics from actual scoped records and existing policy. Existing analytics summary contract is preserved. |
| `app/Http/Controllers/Api/AttendanceRecordApiController.php` | `show` uses existing record policy and reporting scope before returning record/session details. Another student's record is rejected. |
| `app/Services/Attendance/AttendanceService.php` | Existing `open` delegates through guard before its unchanged protected opening logic; freezes roster and uses guarded PIN allocation. Public method contract is preserved. |
| `app/Services/Attendance/AttendanceLifecycleService.php` | Existing credential regeneration, PIN check-in and manual entry acquire the shared guard in consistent order; original recording/verification services remain the business-logic authority. |
| `app/Services/Attendance/Strategies/QrCheckInStrategy.php` | `windowHint` parses only a bounded untrusted hint; existing cryptographic validation remains mandatory. |
| `app/Providers/AttendanceServiceProvider.php` | Registers the M2 guard singleton; nested central-to-existing lifecycle calls avoid double counting. No shared authentication replacement. |
| `routes/attendance.php` | Adds three M2 operations under existing auth/role middleware. |
| `database/migrations/2026_12_07_000403_create_m2_check_in_guards_table.php` | New M2 guard schema only; no changes to existing tables. |
| `tests/Feature/Attendance/AttendanceCentralCheckInTest.php` | Central credential, spoofing, limits, collisions, roster, official reporting and deployment-gate regression coverage. |
| `tests/Feature/Attendance/AttendanceMySqlCentralCheckInTest.php` | Same contract on guarded local MariaDB plus real concurrent workers for recording, regeneration, collisions and failed attempts. |
| `tests/Support/AttendanceConcurrentWorker.php` | Adds isolated central-PIN/collision worker operations for concurrency tests; not an operational endpoint. |
| `docs/module2/openapi.json` | M2-owned OpenAPI v2.0.0 describing 23 operations, central payloads, collision/limiter errors and new read contracts. |

| Frontend path (`C:\xampp\htdocs\IP-frontend`) | Purpose |
|---|---|
| `src/pages/student/StudentCheckInPage.tsx` | Current central QR/PIN tabs; existing camera/image handlers submit only method/credential and display backend-identified receipt. Pending/generation guards prevent duplicate or stale submissions. |
| `src/pages/student/StudentAttendancePage.tsx` | Overview/History tab state, shared term, course navigation and legacy query redirects. |
| `src/components/attendance/StudentAttendanceOverview.tsx` | Actual overall/subject metrics and single weekly chart; View Details sets scoped History filter. |
| `src/components/attendance/AttendancePercentage.tsx` | Reusable accessible SVG percentage indicator; accepts backend percentage/threshold and handles null neutrally. |
| `src/components/attendance/StudentAttendanceHistory.tsx` | Scoped filters, pagination, CSV, safe own-record modal and change evidence. |
| `src/services/attendance.ts` | Central result/report types and `centralCheckIn`, `overview`, `record` request helpers; existing session helper preserved. |
| `src/pages/student/StudentAnalyticsPage.tsx` | Existing trend URL redirects into Overview's integrated chart. |
| `src/pages/student/StudentReceiptsPage.tsx` | Existing receipts URL redirects into History with context preserved. |
| `src/pages/student/StudentDashboard.tsx` | Only M2 evidence shortcut updated to consolidated History. |
| `src/config/navigation.ts` | Only M2 attendance's duplicated nested navigation removed. |
| `tests/attendance/check-in-tabs.test.tsx` | Ten focused central QR/PIN/tab/resource-cleanup regressions. |
| `tests/attendance/student-attendance.test.tsx` | Ten focused overview/history/weighted totals/evidence/privacy/legacy/client contract regressions. |
| `tests/attendance/workflows.test.tsx` | Four directly affected student scenarios updated for central responses; unrelated tests unchanged. |

### API additions and examples

Final registered M2 API operation count is **23**. Three additions preserve all previous twenty operations:

| Method/path under `/api` | Access | Result |
|---|---|---|
| POST `/attendance/check-ins` | Existing authenticated student | 201 envelope with `data.record` and `data.session`; 409 duplicate/ambiguous, 422 invalid, 429 limit, 503 missing PIN guard deployment. |
| GET `/attendance/my-overview?academic_term_id=<allowed-term>` | Own authenticated student | 200 envelope containing `overall`, `subjects`, `weekly`, `terms`, `selected_term_id`, `pending_sessions`, `server_time`. Invalid foreign term is forbidden. |
| GET `/attendance/records/{record}` | Existing record policy and scoped query | 200 envelope with safe record/session; 403/404 for unauthorised/unavailable records. |

Use `Authorization: Bearer <fresh-existing-token>` and `Accept: application/json`. Never publish actual tokens/QR credentials/PINs. Existing `POST /attendance/sessions/{session}/check-in` remains compatible and uses the same business logic; it is no longer required by the normal central student screen. Example overview data has backend-calculated `overall.attendance_percentage`, real outcome counts and per-week `attendance_percentage: null` where no official data exists. See the updated OpenAPI schemas for all actual field names and error envelopes.

### Targeted verification and manual demonstration

Accepted historical baseline: 273 backend tests / 1,466 assertions and 33 frontend tests. Full suites were not rerun in Phase 7. New central/report regressions passed **33 tests / 191 assertions** across isolated SQLite and local MariaDB, including real multi-process race tests. Nine directly affected existing lifecycle/concurrency tests passed with 109 assertions. These are targeted executions, not a recomputed full-suite total. Twenty new frontend checks and four directly affected existing student workflow checks passed; nine unrelated workflow cases were excluded by the selection filter. TypeScript and production-build results are recorded below after final verification.

Reproduction (isolated tests only):

```powershell
Set-Location C:\xampp\htdocs\attendchain
& C:\xampp\php\php.exe vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceCentralCheckInTest.php tests/Feature/Attendance/AttendanceMySqlCentralCheckInTest.php
Set-Location C:\xampp\htdocs\IP-frontend
npm run test:m2 -- tests/attendance/check-in-tabs.test.tsx tests/attendance/student-attendance.test.tsx
npm run test:m2 -- tests/attendance/workflows.test.tsx -t 'Student check-in|routes a decoded QR|rejects a foreign QR'
npm run build
```

For physical QR testing, retain the existing isolated demonstration helper/startup procedure from Phase 6, using the existing tutor `m2.tutor@example.test` and eligible student `m2.student@example.test`. The helper uses a new guarded TEMP SQLite database, not shared MySQL, and includes the new migration when preparing that isolated fixture. No manual demonstration fixture was created in Phase 7. Tutor opens the printed QR session at `/tutor/session?session=<qr_session>` and clicks Open attendance, then keeps the genuine rotating QR visible. Student now opens `/student/check-in` with **no session selection**, stays on QR Check-In, starts the camera and scans the current tutor QR. Image decoding also remains available. The receipt must show the backend-resolved class/course, actual check-in time and Pending verification. View Attendance History opens the consolidated History tab. A repeated scan must not create another record.

For PIN testing use a fresh eligible student/window in the isolated fixture (do not attempt PIN after that student's successful QR record and expect another attendance). Tutor displays the actual current PIN; student switches to PIN Check-In and enters all six digits including any leading zero. No session is selected. Invalid PINs show validation errors; five failed attempts block further attempts for the minute. Artificial collision fixtures belong only in isolated automated tests. Do not change real timetable dates or generate shared data for a demonstration.

Camera startup remains manually confirmed by the user. Physical scanning of a genuine attendance QR is still pending the user's manual verification. Phase 7 browser access was unavailable in this chat, so component tests and responsive layout classes/build checks are not claimed as browser visual review or physical-device E2E evidence. The UI reuses existing semantic tokens, cards, buttons, fields and mobile sizing; QR and PIN remain exclusive and camera resources are released on method change/unmount.

No shared writes, sample generation, maintenance, migrations, external notifications or blockchain delivery ran in Phase 7. No dependencies, authentication settings, global timezone or academic relationships changed. Both repositories started clean at backend `1142831` and frontend `f3a5289` on `shereen`; existing work is preserved. Only M2 implementation, its tests/documentation and minimal M2 navigation/registration were changed. No staging, commit or push was performed. The shared database remains the normal operational default. Central PIN shared activation awaits the separate migration approval; this is a deployment boundary, not a claim of complete shared central PIN integration.

Final Phase 7 checks: all twenty new frontend checks passed after the final keyboard navigation refinement. TypeScript and Vite production build passed; only the existing non-failing bundle-size warning remains. All fifteen changed/new M2 PHP files passed syntax checks, Pint checks passed after formatting the two affected M2 files, and both Git whitespace checks passed. OpenAPI contains exactly 23 operations with corrected central/check-in, overview and record-detail response examples. Temporary read-only review servers were stopped; no continuous scheduler was enabled.


## Phase 8 — Shared demonstration-data quality and account coverage

### Actual academic progress and target

The operational default remained `mysql`, database `attendchain`, using the existing ignored environment configuration. Shared server reference `2026-12-06 23:38:15 UTC` equals **7 December 2026, 07:38:15 Asia/Kuala_Lumpur**. The final integrity check at 07:46:41 Malaysia still identified term `2026-10` (ID 2), Week 10, **7–13 December 2026**. Academic weeks remain seven-day blocks anchored to the existing term start, 5 October 2026. `M2_ACADEMIC_TIME_SEMANTICS=malaysia_wall_clock` remains unchanged. No system, database, global Laravel or academic dates were changed.

The current term has 20 materialised published sessions: 12 already have frozen attendance; six missing sessions (1113, 1123, 1114, 1124, 1115, 1125) lack sufficient historical eligibility evidence; two sessions (1108, 1118) precede the term start. It has no materialised current/upcoming Week 10 session. No completed attendance can safely be added to this timetable. Both read-only previews and the final repeated preview proposed zero windows, zero records and zero new generation-history events. An empty plan was not represented as a successful insertion.

The next published term `202701` (ID 1) starts **18 January 2027** and ends 25 April 2027. Its 1,108 materialised sessions are future sessions, and its academic progress is Week 0 on the reference date. They remain untouched for normal future attendance. Do not change dates or memberships to populate charts.

### Named accounts: actual coverage rather than manufactured data

All three named existing accounts are active and authenticated through the existing `/api/auth/dev-login` route with JWTs retained only in process memory. Existing roles/profile assignments were not altered.

| Account | Actual scope | Before/new/final attendance coverage |
|---|---|---|
| `ooijk-wm23@student.tarc.edu.my` | Student ID 1, number 2509855, cohort 1 / RSD programme / faculty 1; membership is academic group 1 in future term `202701`. Five subjects, 12 teaching classes, 169 accessible future sessions. | 0 / 0 / 0 own records. Overview returns five real subjects with null percentages and accurate no-data weeks. History/summary are empty. |
| `awks@tarc.edu.my` | Active tutor profile 1, staff number 8787, faculty 1. One subject BMCS2063, 11 teaching classes, 156 future sessions in `202701`. | 0 / 0 / 0 assigned attendance records. Historical records from an unrelated tutor remain forbidden. |
| `focs@tarc.edu.my` | Active `admin` role, admin profile 1, faculty 1. Database assignment spans 81 classes / 11 subjects; populated attendance concerns two classes / two subjects. | 48 / 0 / 48 faculty-authorised records over 12 attendance sessions, including 32 retained withdrawn records. No personal admin attendance exists. |

The named tutor does teach the named student in future term BMCS2063 classes, including class 11's lecture on 18 January 2027 at 10:00 Malaysia, class 2's practical on 19 January at 14:00 and class 1's tutorial on 21 January at 14:00. These dates are upcoming, not live on 7 December. Existing demonstration pair `tutor.ong@tarc.edu.my` / `student.hui@tarc.edu.my` has historical current-term relationships, but no materialised upcoming current-term session. Until a genuine eligible time window exists, use the previously documented isolated live QR/PIN demonstration procedure. No fixtures were created for a shared manual demonstration during Phase 8.

### Whole-dataset review and supported withdrawal

Reviewed all **12 attendance windows, 48 attendance records, 116 original history events and zero PIN-attempt rows**. All 48 records have positive `m2-timetable-demo-v1` synthetic provenance. No records were classified as genuine or uncertain-origin. Current academic roster, tutor, schedule, outcome/timestamp and duplicate checks passed; 22 deployed foreign keys were inspected with zero orphan references. Each window contains its complete four-student frozen roster. Student profile 54 has no linked login user, so its attendance can be viewed by authorised staff but no personal login was fabricated.

A stricter historical check found that the class-to-group links for the first eight windows were recorded on 21 November, after their October lesson dates. Thus **32 records in Weeks 1–4 lack sufficient historical class-group evidence**. They were not treated as proven genuine or silently repaired. A protected read-only preview identified precisely windows 1–8 and run `92c3b9f9-fd28-48b8-bb03-8adca0e2502c`; every row was synthetic and every event was demonstration/system history. No operational staff activity was present.

Under the user's explicit scoped demonstration-data improvement approval, the existing `AttendanceSampleDataService::withdraw` mechanism suspended those eight windows and appended one `attendance.demo.withdrawn` event per window. The transaction preserved all 32 rows and their outcomes, verification states, original timestamps and immutable history. These windows remain reserved, not eligible for replacement/backfill; official attendance metrics exclude suspended windows. Repeating withdrawal appended zero additional events. No destructive replacement or historical audit rewrite occurred.

The other **16 demonstration records** in Weeks 8–9 passed the inspected historical and lifecycle consistency checks and were retained. Existing generated timing is visibly repetitive: 38 Present check-ins occur exactly at class start, four Late check-ins at start +20 minutes, and 44 verification timestamps at end +30 seconds. These are valid synthetic timestamps, not evidence of real actions. The supported correction method changes outcomes under tutor authorisation and the 10-day limit; it does not offer a system sample-timestamp refinement operation. Withdrawal preserves and reserves windows rather than replacing them. Therefore existing timing was not directly overwritten or falsely described as naturally varied. Historical timestamp refinement/replacement remains unsupported in the current lifecycle; no extra artificial correction history was generated.

### Persisted before-and-after evidence

| M2 table | Before | Inserted rows | After |
|---|---:|---:|---:|
| attendance_windows | 12 | 0 | 12 (eight suspended) |
| attendance_records | 48 | 0 | 48 |
| attendance_record_changes | 116 | 8 withdrawal events | 124 |
| attendance_pin_attempts | 0 | 0 | 0 |

Present **38**, Late **4**, Absent **6**, Excused **0** remain unchanged. Verified **44**, Pending **4** remain unchanged. No approved leave was fabricated. The 16 non-withdrawn records comprise 14 Present and two Absent, with 14 Verified and two Pending. Four non-withdrawn windows remain; official calculations still require an entirely verified finalised window, so record-level Verified is not sufficient by itself.

| Academic week | Retained records | Non-withdrawn records |
|---|---:|---:|
| 1 | 8 | 0 |
| 2 | 8 | 0 |
| 3 | 8 | 0 |
| 4 | 8 | 0 |
| 8 | 8 | 8 |
| 9 | 8 | 8 |
| Other weeks | 0 | 0 |

BMIT3173 / class 80 and BMCS2013 / class 81 each retain 24 records; eight per subject/class remain non-withdrawn. Student IDs 51, 52, 53 and 54 each retain 12 records, including four non-withdrawn. These scopes overlap: admin/tutor/student totals must not be added together. Weeks without valid records remain no-data rather than hardcoded chart values.

### Generator improvements and actual source changes

`app/Services/Attendance/AttendanceSampleDataService.php` remains the only sample-generation service. `plan` now also requires class-group link creation/update evidence to predate each historical lesson; current membership alone is insufficient. MySQL evidence uses `UNIX_TIMESTAMP` to compare instants correctly despite connection timezone. Existing tutor/roster, term, publication, cancellation, future cutoff, leave and existing-window checks remain active.

New plans use deterministic independent hash samples for student profiles, per-student/session outcomes, window opening time, check-in time and verification delay. `variation(key, range)` is a bounded repeatable sample helper, **never an operational credential generator**. Student patterns no longer depend on fixed roster position or alternating academic weeks. Present timestamps vary within the simulated opening/late period; Late timestamps fall strictly after +15 minutes and before closure; Absent/Excused have no check-in. Simulated verification varies 1–59 seconds after closure, and the existing one-minute completed-session cutoff prevents future verification timestamps. Earlier historical sessions remain verified, while current-week plans may include mixed verification.

`plan` includes `openedAt`, `checkedIn`, `verifiedAt` per proposed row, includes those values in the exact plan hash and reports `history_records` plus `distribution_version: 2`. `generate` uses the approved proposed values and retains version metadata under immutable demo provenance. Existing records are always skipped, not recalculated. The `withdraw` implementation itself was not changed. Full frozen rosters remain mandatory. No target-selection options were added because the actual relationship inspection conclusively found no eligible missing historical sessions; adding selectors could not make future academic data historical.

`tests/Feature/Attendance/AttendanceSampleDataTest.php` adds coverage for future-term accounts, historical class-group proof, reproducible varied timestamps, plan counts, synthetic origin, timestamp validity and idempotency. Existing historical fixtures now date their class-group links consistently. `tests/Feature/Attendance/AttendanceCompletionTest.php` updates only its M2 historical fixture helper for the same evidence requirement. Other modules' tests and implementation remain unchanged. No frontend files or dependencies changed.

### Safety snapshot, recovery and shared write boundaries

An encrypted M2-only snapshot was prepared outside both repositories:

`C:\Users\shirl\AppData\Local\AttendChain\M2Backups\phase8-7c256d2e94b9443685a08d3d1e9d551c\m2-before.dpapi`

It contains the four M2 tables' rows and schema, target identity and table fingerprints; it does not copy full user/academic tables. The folder ACL is restricted to the current Windows user and SYSTEM. Windows DPAPI CurrentUser encryption was used, and decryption was checked against the in-memory original SHA-256. This verifies recoverable snapshot bytes, **not a full database restore rehearsal**. Recovery requires that Windows user profile; protect it accordingly. The same protected folder retains the previous SQL export and fingerprint metadata.

All shared write preconditions were checked against the captured baseline before the transaction. A query guard allowed only the required `attendance_windows` updates and `attendance_record_changes` inserts. No attendance outcome/verification or roster changes were permitted. Any unexpected write/state would roll back the transaction. Recovery must never restore the whole shared database over concurrent team work. For withdrawal errors, inspect the affected eight M2 windows and append-only evidence first; there is no automatic destructive restore or unsupported unsuspend/replacement operation. No recovery was needed.

All 48 base tables were fingerprinted before and after. Only attendance_windows and attendance_record_changes differed as expected. Every other table, including attendance_records and attendance_pin_attempts, had the same count and SHA-256. Existing event content remains immutable. No schema migration, seeder, shared maintenance, external notification or blockchain delivery was run. External audit delivery remains disabled and demonstration history retains its permanent synthetic-delivery exclusion. Delivery status `pending` is local durable state, not evidence of anchoring or an enabled sender.

The additional Phase 7 guard migration `2026_12_07_000403_create_m2_check_in_guards_table.php` remains absent on shared MySQL. Phase 8 population approval did not authorise it. Shared central PIN activation therefore remains gated; no schema SQL or migration was changed in Phase 8.

### Actual API verification and demonstration boundaries

Existing development authentication returned HTTP 200 for all three named accounts and existing demonstration users `student.wei`, `student.hui`, `student.tan` and `tutor.ong` at their existing `tarc.edu.my` addresses. Requests went through Laravel's HTTP kernel with existing JWT middleware and shared MySQL inside a server-enforced read-only transaction. Process-only array session/cache stores prevented shared cache/session writes. No tokens were printed or saved, and no authentication bypass was added.

Named student `/attendance/my-overview`, `/attendance/my-records`, `/attendance/records` and `/attendance/analytics-summary` returned HTTP 200 with accurate empty attendance data; its five actual subjects remain visible with null rates. Access to another student's record 1 returned 403. Named tutor listing returned 156 assigned future sessions and empty historical records; accessing unrelated historical session 1109's roster returned 403. Admin record listing returned 48 authorised records and analytics returned eight student/class groups. Missing authentication returned 401.

The existing demonstration students retain twelve own history rows each; withdrawn evidence remains accessible but excluded from official totals. Existing demonstration tutor retains access to all 48 assigned historical records. These checks verify API authentication/authorisation and persisted shared data; they do not claim browser login or visual Overview/History rendering. No physical QR scan was repeated. The frontend's actual API clients continue to consume these existing response contracts; no frontend mock values were introduced.

### Targeted tests and SQL submission export

Targeted isolated verification passed **38 sample-data tests / 300 assertions** and **12 directly affected completion/export tests / 42 assertions**: **50 executions / 342 assertions**, across SQLite and guarded local MariaDB. The export checks include replaying generated INSERT statements into the isolated local MariaDB fixture with foreign keys enforced. No full backend/frontend suites were rerun, and no automated tests targeted shared MySQL.

```powershell
Set-Location C:\xampp\htdocs\attendchain
& C:\xampp\php\php.exe vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceSampleDataTest.php tests/Feature/Attendance/AttendanceMySqlSampleDataTest.php
& C:\xampp\php\php.exe vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceCompletionTest.php tests/Feature/Attendance/AttendanceMySqlCompletionTest.php --filter 'test_dynamic_progress_advances_without_code_changes|test_unchanged_historical_membership_is_required|test_dynamic_command_resolves_single_current_published_term|test_out_of_term_session_is_never_seeded|test_sql_export_is_m2_only_without_credentials_or_user_details|test_sql_export_is_executable_and_does_not_disable_foreign_keys'
# These sample-data invocations are READ-ONLY previews (no --apply):
& C:\xampp\php\php.exe artisan attendance:sample-data --connection=mysql --term=2
& C:\xampp\php\php.exe artisan attendance:sample-data --connection=mysql --term=1
```

For a future genuinely nonempty eligible plan, follow the existing exact target/hash/run guarded generation command. Do not reuse a stale plan or insert into a future session. The Phase 8 applied operation was withdrawal only, equivalent to the existing guarded `attendance:sample-data --connection=mysql --withdraw --run=92c3b9f9-fd28-48b8-bb03-8adca0e2502c --target=<verified-target> --demo-database --apply` after its inspected preview. Repeated application preserves history and is idempotent.

The existing `AttendanceSampleSqlExporter` regenerated `database/sql/module2_sample_data.sql` read-only from shared MySQL. It contains the 12 synthetic windows, 48 synthetic records and 124 demo events, including withdrawal state/evidence; it does not pretend those withdrawn records are reportable. It exports no users, academic tables, authentication secrets or active QR/PIN credentials. The previous export is retained only in the protected recovery folder. Schema SQL is unchanged. SQL export SHA-256: `dbc0a259e10cc544e918e626b707b26cae1afbf4141e0765c3a26f35593b3188`.

The export is an assignment artifact for an empty approved M2 schema with matching academic foreign keys; it was **not replayed into shared MySQL**. For a new protected export path, use the existing command with separately quoted PowerShell arguments:

```powershell
$outputFile = Join-Path $env:LOCALAPPDATA 'AttendChain\M2Backups\<existing-protected-folder>\new-export.sql'
& C:\xampp\php\php.exe artisan attendance:export-samples --connection=mysql --target=<verified-target> "--output=$outputFile"
```

The command refuses to overwrite an output file. The export was inspected for M2-only rows and retains the original schema column order. Browser rendering and physical QR verification remain separate manual activities. No claim is made that the named future-term accounts now have historical attendance or that all desired natural variation has been applied to immutable existing samples.


Phase 8 final evidence: the exporter output was additionally compared read-only against **every actual exported column/value** for all 184 INSERT statements (12 windows + 48 records + 124 events); all matched shared MySQL. SHA-256 of the original 116 history events remains identical to the pre-operation snapshot. The short-session regression confirms Present timestamps are capped before closure even when the lesson is shorter than the late grace period. All three changed PHP files pass syntax and Pint checks; Git whitespace checks pass.

Actual existing demo API metrics after withdrawal: student.hui has three official records (one Present, two Absent), overall **33.33%**, BMIT3173 **50%**, BMCS2013 **0%**, punctuality **100%** for its real check-in denominator and a below-threshold result. Student.wei and student.tan each have three official Present records, overall and both subject rates **100%**. These values are calculated from persisted records, not set as targets. All three retain twelve own historical records. Student.hui's record 46 and its change-history endpoint returned HTTP 200; another student's record returned 403. Tutor.ong's actual historical roster endpoint for session 1116 returned all four records. No browser-rendering claim is made.

The existing overview field `pending_sessions` retains its prior non-reportable-record meaning, as described by the frontend's “not yet reportable” text; it includes retained withdrawn evidence. It must not be interpreted as the database verification-status Pending count. Actual verification distributions are reported separately above. No reporting calculation/contract was changed during Phase 8.

Final file inventory is limited to this guide, `app/Services/Attendance/AttendanceSampleDataService.php`, `tests/Feature/Attendance/AttendanceSampleDataTest.php`, `tests/Feature/Attendance/AttendanceCompletionTest.php` and `database/sql/module2_sample_data.sql`. No new project files were created. Backend began at `da03a4e`, frontend at `3c3f8a3`, both on `shereen` with clean working trees. Frontend remains clean and both HEADs remain unchanged; no stage/commit/push occurred. The existing schema SQL, environment configuration, authentication and other modules are unchanged. No unsafe insertion was forced to overcome academic-data limitations.


## Central PIN deployment fix — 7 December 2026

### Confirmed failure and cause

The failing request was `POST /api/attendance/check-ins`, with an authenticated student, method `pin` and a six-digit credential string. Before deployment, actual shared schema inspection found the existing four M2 tables but no `attendance_check_in_guards` table or migration-ledger entry for `2026_12_07_000403_create_m2_check_in_guards_table`.

`AttendanceCheckInGuard::credentials` at the original line 27 deliberately threw `Symfony\Component\HttpKernel\Exception\HttpException`, status **503**, with the safe message “Centralised PIN check-in is not yet available. Please scan your tutor's QR code instead.” The call chain was `AttendanceCheckInResolver::submit` → `AttendanceCheckInGuard::pin` → `credentials`. It failed before locking/inserting guard rows or resolving a PIN; it was not an incorrect-PIN hash exception or an SQL missing-table query exception.

The shared `ApiEnvelope::format` sanitises unwrapped 5xx responses as “Internal server error.” Consequently, the actual endpoint response was HTTP **503**, not HTTP 500, with `data: null`. That generic text concealed a known deployment precondition. The existing logging channel is `stderr`; no `storage/logs/laravel.log` file existed. Diagnosis captured the actual exception safely and reproduced the endpoint response through the existing HTTP middleware. Native browser inspection did not yield a usable retained Network request; no browser Network capture is claimed. The running HTTP endpoint was independently verified below.

### Approved targeted migration and safety evidence

The user explicitly approved only:

`database/migrations/2026_12_07_000403_create_m2_check_in_guards_table.php`

A fresh M2-only snapshot was encrypted with Windows DPAPI CurrentUser, restricted by ACL to the current Windows user and SYSTEM, and stored outside Git:

`C:\Users\shirl\AppData\Local\AttendChain\M2Backups\pin-guard-0e82e64469994c858605176f51fb0b54\m2-before.dpapi`

Decryption was compared with the original in-memory SHA-256. This verifies recoverable snapshot bytes, not a full restore rehearsal. The baseline captured row and schema fingerprints for all 48 existing base tables and a safe target fingerprint. MySQL identity was `attendchain`, server version **8.4.13**, with InnoDB supported as default. The guard table and ledger entry were absent immediately before deployment. No foreign-key dependencies are introduced by this table.

The exact migration source was reviewed and `--pretend` generated only CREATE TABLE and its minute-bucket index. Execution was restricted to the exact path and connection; a query guard permitted only this new table's DDL and its migration-ledger insert. Executed successfully:

```powershell
Set-Location C:\xampp\htdocs\attendchain
& C:\xampp\php\php.exe artisan migrate --database=mysql --path=database/migrations/2026_12_07_000403_create_m2_check_in_guards_table.php --force
```

The actual invocation used the equivalent structured Artisan call with these exact options after safety checks. The ledger now contains precisely this migration in **batch 12**. No other pending migration was executed. No failure, rollback or recovery was needed; no full-database restore was attempted.

Verified shared schema:

| Column/index | Actual definition |
|---|---|
| guard_key | varchar(120), NOT NULL, primary key |
| failures | unsigned integer, NOT NULL, default 0 |
| minute_bucket | nullable unsigned bigint |
| PRIMARY | unique index on guard_key |
| attendance_check_in_guards_minute_bucket_index | non-unique index on minute_bucket |
| Engine | InnoDB |

The original tables retain **12 windows, 48 records, 124 immutable history events and zero per-window PIN-attempt rows**. Their row/schema fingerprints remained unchanged. The expected migration-ledger insert changed its count from 43 to 44 and its auto-increment metadata. Runtime cache values also changed during operational use; that infrastructure difference is reported separately and is not attributed exclusively to this task. No other existing business-table change was observed. Shared attendance data, academic relationships and configuration were not modified. Security counter rows may now be created normally in the new guard table by actual PIN requests; they are not attendance records or sample population.

### Narrow M2 error handling

New `app/Exceptions/AttendancePinUnavailable.php` is an M2-owned typed HTTP exception for this known missing-guard deployment state. Its `render(Request)` returns a complete existing-standard envelope with status 503, success false, a safe credential-free message, data null, timestamp and `Cache-Control: no-store, private`. `AttendanceCheckInGuard::credentials` throws it only when central PIN requires the missing guard table. This retains fail-closed security and allows the existing formatter to preserve the already complete safe envelope. No shared formatter, controller, resolver, PIN strategy, authentication or frontend production file was changed.

Unexpected exceptions still follow normal sanitisation. The missing-table check is not bypassed and is not replaced with an unsafe limiter fallback. Database locks, student-level and per-window attempt counters, eligible active-window resolution, collision rejection, leading-zero handling, duplicate prevention and Present/Late/Pending recording remain the same authoritative workflow.

Modified supporting tests: `tests/Feature/Attendance/AttendanceCentralCheckInTest.php` now checks actual PIN success fields and duplicate response, expected migration-unavailable envelope, expiry without scheduler, missing/expired JWT and sanitisation of unexpected exceptions. `C:\xampp\htdocs\IP-frontend\tests\attendance\check-in-tabs.test.tsx` adds the known unavailable response to its existing server-error display cases. No production frontend change was needed: its existing request helper extracts the backend message, and `StudentCheckInPage` displays it without losing leading zeros or adding session selection.

### Running application and targeted verification

After deployment, requests went to the actual running **http://localhost:8000/api** backend, not only Laravel's in-process test kernel. Existing development login for `ooijk-wm23@student.tarc.edu.my` returned HTTP 200 and a Bearer token kept only in memory. A controlled invalid PIN submission returned:

```json
{
  "status": 422,
  "success": false,
  "message": "Invalid PIN or no matching active attendance session.",
  "data": null,
  "meta": { "timestamp": "2026-12-07T00:40:30Z" }
}
```

The response demonstrates that the running shared connection can now access the new guard table and proceed through PIN resolution. Missing authentication returned **401** with the existing unauthenticated message. Frontend **http://localhost:3000** returned HTTP 200. No environment/configuration change, configuration-cache clear or backend restart was necessary. Controlled API validation can update normal security/rate-limiter state; it created no attendance outcome or history. The message intentionally does not reveal whether an inaccessible session exists.

There were **zero active shared attendance windows**. Therefore a successful live PIN check-in was **not verified**, and no historical window was opened or fake attendance inserted to manufacture success. Valid PIN recording, including leading zeros, Present/Late classification, Pending verification and duplicate prevention, was verified only in isolated tests.

Targeted isolated SQLite results: **13 affected tests / 71 assertions**, then **one new unexpected-error sanitisation test / five assertions**: **14 tests / 76 assertions** in total. No full suite was rerun. Five frontend error-display cases passed; six unrelated cases were excluded by the name filter. This covers invalid/no-match PINs, collision, throttling, duplicate, and known-unavailable text. PHP syntax/Pint and whitespace checks passed. Local MariaDB was not started or repaired, and no additional MariaDB test run is claimed.

```powershell
& C:\xampp\php\php.exe vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceCentralCheckInTest.php --filter 'pin_selects|ambiguous_pin|no_candidates|cross_endpoint|tampered_expired|closed_cancelled|late_and_session|existing_absent|identity_injection|new_pin_endpoint|expiry_and_closure|central_pin_expiry|central_pin_missing'
& C:\xampp\php\php.exe vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceCentralCheckInTest.php --filter test_unexpected_central_pin_failures_remain_sanitised
Set-Location C:\xampp\htdocs\IP-frontend
npm run test:m2 -- tests/attendance/check-in-tabs.test.tsx -t 'shows server failure'
```

### Manual PIN confirmation

When a genuine eligible scheduled session is within its opening period, sign in to the existing tutor interface at localhost:3000 using its assigned tutor. Select that session and open attendance; display its actual current six-digit PIN. In a separate browser context, sign in as an enrolled student, open `/student/check-in`, choose PIN Check-In and enter all six digits including leading zeros. Students select neither a session nor a term. Expected success shows the backend-resolved course/session, actual server timestamp, method pin, Present or Late and Pending verification. A second submission must not create another record. A regenerated PIN invalidates its predecessor; a closed/expired window must reject submission.

If no real active session exists, retain the accurate 422 no-match response and use the already documented isolated TEMP-database demonstration procedure for successful time-dependent operations. Do not modify academic dates, clocks or shared records. Camera/physical QR testing was not repeated. The cancelled short-semester task, population and unrelated MariaDB repair were not resumed.


## M2 user messages and segmented PIN refinement

This refinement follows the completed batch-12 guard deployment. It does not rerun that migration, change backend attendance rules or populate additional data. The operational database remains shared MySQL. Existing backend diagnostics and the shared response formatter are unchanged.

### Consistent user messages across the three portals

`C:\xampp\htdocs\IP-frontend\src\services\attendanceMessages.ts` is the M2-only presentation boundary. `attendanceMessage(error, context)` selects safe language for load, save, PIN and QR operations; `attendanceError` wraps it while retaining an existing status/code, and `attendanceSuccess(action)` describes the actual successful operation. Unknown SQL/HTTP/payload/runtime diagnostics are never displayed as raw messages. Unauthenticated requests ask the user to sign in again; permission failures do not disclose other students or classes. Failed requests remain failed: no backend HTTP status is changed to 200.

Centralised PIN failures remain combined: “Invalid or expired attendance PIN, or no active attendance session is available. Please check with your tutor.” The current backend cannot safely distinguish all incorrect/expired/closed/inaccessible cases from a session-independent PIN, so the frontend does not guess. An ambiguity asks the student to use QR Check-In; rate limiting asks them to wait. No countdown is invented when an authoritative remaining time is unavailable. Confirmed tutor correction deadlines, stale-record conflicts, missing approved leave and incomplete verification receive specific safe explanations. Unrecognised conditions use a clear retry message. Known QR validity failures are described as invalid or expired, rather than falsely claiming a proven expiry.

`src/services/attendance.ts::createAttendanceApi` applies this handling only to M2 requests. Existing `/api/attendance/check-ins`, payloads, response structure, authentication, eligibility, collisions and server-side rate limiting are preserved. Invalid/incomplete response structures still reject; they now produce a safe load/save message instead of a technical payload description. Existing status-less login-expiry errors from the shared transport are also recognised. No shared API transport file was modified.

A stalled-request check during browser review exposed an indefinite loading state. M2 requests now have a **20-second AbortController timeout**, propagate caller cancellation and clear timers/listeners in `finally`. Requests are never automatically retried. For a timed-out write, the frontend does not assert that the server failed to save: check-in says “We could not confirm your attendance. Please check your attendance history before trying again.” Tutor writes similarly ask users to refresh before retrying. `ATTENDANCE_TIMEOUT` is a client error code; no HTTP status is invented when no response was received.

`src/hooks/useAttendanceQuery.ts` clears outdated errors immediately on retry/filter changes. A failed refresh clears stale result data and retains the safe error, so an empty table/no-results message does not masquerade as a failed request. Existing explicit refresh controls are preserved, with Try again added where no retry action existed. Empty record lists distinguish no records from selected filters; pending verification, unrecorded attendance and absent official percentages remain separate states. No percentage calculation or null/no-data meaning changed.

Tutor successes use the existing shared ToastContext and its existing placement/duration; failures stay inline in the relevant form. No duplicate toast/inline error, notification library or global alert style was introduced. Correction forms explain the minimum reason length, clear outdated field errors and retain prior evidence/Pending-verification rules. Camera failures explain permission/access problems and the PIN alternative; the camera/scanner lifecycle itself was not reimplemented or physically retested.

### One accessible input, six visual PIN positions

New `src/components/attendance/AttendancePinInput.tsx` accepts the current string, change callback, disabled/invalid flags and an accessible description ID. One labelled text input uses numeric inputMode, a six-digit pattern and maximum length; six aria-hidden visual cells mirror the value. There are not six separate form fields or an extra ordinary input. Leading zeros remain strings. Digit entry advances the selected position; arrows select adjacent digits; Backspace handles selected/current or previous digits; paste accepts a complete PIN; mobile input events strip unsupported characters. Pointer selection focuses without scrolling. Invalid-field state is used for PIN format/validity errors, not for an uncertain network failure.

The component uses existing `bg-surface`, `border-line-strong`, `border-focus`, focus-ring, `text-ink`, `font-mono`, `tabular-nums` and `--radius-control` tokens. No dependency, global stylesheet, palette, font, sidebar, header or shared component was changed. Existing Card, Page, Button, tabs and Notice remain the presentation system. Both QR and PIN share the same page/card alignment and container width.

`src/pages/student/StudentCheckInPage.tsx` contains a compact heading/instruction, segmented input, existing primary Check In button and adjacent reserved feedback area. The button remains disabled until six digits are entered, supports Enter/form submission and says “Checking in...” while processing. Entering the sixth digit does not auto-submit. Pending/generation guards prevent repeated submissions and stale responses after tab changes. PIN edits clear obsolete errors; they do not reset backend rate-limit counters. QR and PIN remain exclusive, with camera cleanup on method change/unmount.

The success heading is “Your attendance has been successfully recorded.” It displays only the returned subject code/name, class identifier/date, scheduled times, actual check-in time, outcome and verification status. References remain expandable, and View Attendance History retains `/student/attendance?tab=history`. No synthetic blockchain claim, premature verification or student session/term selector was added.

### Changed frontend inventory

All paths below are under `C:\xampp\htdocs\IP-frontend`:

| Path | Actual change |
|---|---|
| `src/services/attendanceMessages.ts` | New safe M2 errors, context-specific successes and filter-state helper |
| `src/services/attendance.ts` | M2 error boundary, preserved status/code, bounded requests and cancellation cleanup |
| `src/hooks/useAttendanceQuery.ts` | Safe query failures, stale-data clearing and retry error reset |
| `src/components/attendance/AttendancePinInput.tsx` | New single-input segmented PIN control |
| `src/pages/student/StudentCheckInPage.tsx` | Segmented entry, contextual feedback and actual-result confirmation |
| `src/components/attendance/AttendanceCamera.tsx` | User-friendly camera feedback/instructions only |
| `src/components/attendance/AttendanceActionDialog.tsx` | Safe action failures, reason guidance and action-specific success callback |
| `src/components/attendance/TutorCredentials.tsx` | Safe failures and understandable check-in-code wording |
| `src/pages/tutor/TutorAttendancePage.tsx` | Safe open failures, precise success toast and clearer timing guidance |
| `src/pages/tutor/TutorRosterPage.tsx` | Specific action-success toast and roster loading message |
| `src/components/attendance/AttendanceCommon.tsx` | History retry action using existing Button/Notice |
| `src/components/attendance/AttendanceRecords.tsx` | Accurate empty/filter states |
| `src/components/attendance/AttendanceSummary.tsx` | Understandable no-data/report-limit explanations |
| `src/components/attendance/FacultySessions.tsx` | Loading/no-record/unrecorded feedback |
| `src/components/attendance/SessionBrowser.tsx` | Ordinary attendance-session/filter terminology |
| `src/components/attendance/StudentAttendanceHistory.tsx` | History/detail retry and accurate empty/filter wording |
| `src/pages/student/StudentAttendancePage.tsx` | Overview retry action |
| `tests/attendance/pin-input.test.tsx` | New accessible entry, keyboard, paste, mobile attributes and state regressions |
| `tests/attendance/messages.test.tsx` | New diagnostic safety, status/code, timeout and query retry regressions |
| `tests/attendance/check-in-tabs.test.tsx` | Updated message/confirmation assertions and input/error/limit regressions |
| `tests/attendance/workflows.test.tsx` | Directly affected copy/confirmation assertions |
| `tests/attendance/student-attendance.test.tsx` | Directly affected error/no-data/invalid-response assertions |

The only backend repository update for this refinement is this same master guide; the earlier uncommitted PIN fix files remain preserved. No new guide or teammate issue tracker was created.

### Targeted evidence and actual visual review

Targeted frontend evidence covers **47 distinct passing cases**: 13 check-in/tab cases, five segmented-input cases, 17 safe-message/transport/query cases, ten selected existing tutor/student/summary/camera-feedback cases and two selected existing attendance-state/contract cases. Unrelated cases in selected files were excluded by name filters, not failed or claimed as a full-suite rerun. Copy assertions were updated to the newly required messages; keyboard, security and request assertions remain. TypeScript and production build pass, with only the existing non-failing bundle-size warning. No additional backend suite, migration or local MariaDB repair was run for this frontend refinement.

```powershell
Set-Location C:\xampp\htdocs\IP-frontend
npm run test:m2 -- tests/attendance/pin-input.test.tsx tests/attendance/messages.test.tsx tests/attendance/check-in-tabs.test.tsx
npm run test:m2 -- tests/attendance/workflows.test.tsx -t 'Tutor|Student check-in|no official data|regeneration'
npm run test:m2 -- tests/attendance/workflows.test.tsx -t 'camera security|stalled camera|camera permission denial'
npm run test:m2 -- tests/attendance/student-attendance.test.tsx -t 'loading|validates complete'
npm run build
```

The actual localhost interface was reviewed in a temporary browser tab using the existing named student development login. Dashboard, timetable, existing login form, My Attendance headings/tabs and QR panel were inspected as the visual references alongside the actual shared source/design standards. PIN and QR were compared at desktop size (1280×900), with mobile (375×812) and tablet (768×1024) layout checks. At 375px the six slots measured about **45×48px** and document scrollWidth matched clientWidth; at 768px there was also no horizontal overflow. Existing tokens, typography, borders, primary button and contextual inline alert presentation remained consistent. This is browser responsive emulation, not a claim of physical-device testing.

Leading-zero entry, button enablement, tab exclusivity and clearing an error on edit were observed in the browser. One controlled invalid PIN browser request stalled; the new 20-second safeguard was then observed displaying its safe uncertain-result message and returning the button to its normal state. No successful shared attendance was fabricated or claimed. The earlier actual HTTP 422 shared API verification remains the completed backend evidence; the later browser latency is not described as a successful live check-in. Camera startup remains user-confirmed and physical QR scanning remains pending the user's manual verification. Temporary review viewport overrides were reset and the review tab closed.

No academic relationships, existing attendance evidence, shared settings or unrelated module implementation was changed. Controlled invalid requests may affect normal security counters; no additional attendance population, historical opening, maintenance, external delivery or fake record insertion was performed. Nothing was staged, committed or pushed.

Final refinement check: a non-JSON 503 response is also mapped to the safe service-unavailable message while preserving its actual status; HTML/diagnostic content is not displayed or mistaken for an incorrect PIN. All 47 distinct targeted cases are accounted for above. The final TypeScript/production build and Git whitespace checks passed. The production build retains its existing non-failing large-bundle warning. No production changes outside M2 or shared component/styles/dependencies were made.

Three directly affected camera-feedback assertions were updated and checked with mocked camera APIs only, because their user-facing wording changed. This did not repeat physical camera startup troubleshooting or QR scanning.


## Contextual check-in error classification — current behaviour

This section supersedes the earlier broad combined PIN/no-session fallback and the previous timeout wording. Earlier test/build records remain historical evidence. The actual attendance rules, frozen eligibility, existing guard deployment, unique constraints and recording/verification workflow are unchanged.

### Why errors previously looked the same

The old resolver used the same exception for an empty eligible active-window set and an active set whose PINs did not match. Frontend regex fallback then treated unclassified check-in errors too broadly. In addition, the shared transport consumed non-success bodies and discarded M2 codes before the M2 client could read them. These prevented reliable presentation of distinct business conditions.

The quoted “We could not confirm your attendance...” message was a separate **20-second request timeout** branch. It did not prove that the PIN was incorrect or attendance was closed: the server had not supplied a usable result. Adding error codes cannot infer a business result when a response is genuinely unavailable. The current client therefore distinguishes an actual confirmed rejection from a timeout, post-dispatch network interruption or uninterpretable successful response.

### Backend classification, scope and response contract

New `app/Exceptions/AttendanceCheckInFailure.php` owns the safe M2 code/message definitions and renders the same top-level `status`, `success`, `message`, `data`, `meta` envelope. `data.code` is additive; rate-limit responses can also contain `data.retry_after_seconds` and `Retry-After`. Actual HTTP status codes remain meaningful. No raw exception, credentials, class information or schema metadata is returned. The shared formatter is unchanged; unexpected errors retain normal sanitisation/logging.

| Code | What has actually been established |
|---|---|
| NO_ACTIVE_SESSION | No usable active frozen-roster attendance window exists for this student |
| INVALID_PIN_FORMAT | Submitted PIN has an invalid format/type; six numeric digits are required |
| INVALID_OR_EXPIRED_PIN | Eligible active windows exist, but none match the current PIN |
| AMBIGUOUS_PIN | More than one eligible current PIN matches, or the bounded candidate limit prevents safe resolution; use QR |
| INVALID_QR | QR shape/signature/window binding cannot be authenticated |
| EXPIRED_CREDENTIAL | A signed QR belongs to the student's own roster but is expired or superseded |
| NOT_ELIGIBLE | A signed QR is not available to this student's frozen roster; no session-state details are disclosed |
| ATTENDANCE_NOT_OPEN | An identified, scoped session's attendance has not been opened |
| ATTENDANCE_CLOSED | An identified, scoped session is closed/ended |
| SESSION_CANCELLED | The identified authorised academic session is cancelled |
| SESSION_SUSPENDED | The identified authorised attendance session needs review/is suspended |
| ALREADY_RECORDED | The authorised record already has an outcome; no duplicate recording occurs |
| RATE_LIMIT_EXCEEDED | Existing minute-based PIN/global limits reject the attempt |
| SERVICE_UNAVAILABLE | A known M2 service/configuration precondition is unavailable |

A bare central PIN cannot identify a closed class after its credentials have been invalidated. The resolver therefore does **not** search arbitrary closed windows or guess which unopened class the student intended. Empty active scope returns NO_ACTIVE_SESSION. It cannot reliably distinguish an incorrect PIN from a regenerated old PIN because old hashes are not retained; INVALID_OR_EXPIRED_PIN intentionally says “Invalid or expired attendance PIN. Please check with your tutor.” It does not claim that another class has the supplied PIN.

`AttendanceCheckInResolver::resolvePin` keeps the original bounded query and frozen-student filter, counts eligible active windows separately from hash matches, and emits the corresponding code. Format checking remains within the student attempt guard for normal string attempts. The Form Request classifies framework-level credential type/required-field rejection as INVALID_PIN_FORMAT; prohibited identities and role checks remain in place.

`QrCheckInStrategy::condition` authenticates the existing signed payload before distinguishing valid, invalid or expired credentials. `valid` delegates to this classification, preserving acceptance requirements. Future/forged fields never become accepted credentials. QR expiry/state details are checked only after student roster scope. Inaccessible QR requests get the same eligibility denial regardless of cancellation, suspension or expiry, and tampered tokens get INVALID_QR without state details.

`AttendanceLifecycleService::checkInProtected` still makes the authoritative decision under the original session/window/record locks. Its existing state, duplicate, eligibility and strategy failures now carry typed codes. Suspension evidence remains committed before the error is raised. An already-revoked/expired signed QR remains HTTP 422 even when its scoped state can be described as closed; a lifecycle state conflict remains 409. The change does not reinterpret an expired token as permission to record attendance.

`AttendanceCheckInGuard::pin` preserves typed exceptions when it commits failed-attempt counters, rather than reconstructing an exception from message text and losing the code. Failures still count once per submission; per-window/global limits and the credential mutex remain effective. The server's actual next-minute boundary supplies the remaining retry seconds. `AttendancePinUnavailable` is now a small specialised subclass of the common typed M2 failure. No security fallback or new persistence was introduced.

An actual controlled request to **http://localhost:8000/api/attendance/check-ins**, using the existing named student's development JWT in memory, returned:

```json
{
  "status": 422,
  "success": false,
  "message": "No attendance session is currently available. Please check with your tutor.",
  "data": { "code": "NO_ACTIVE_SESSION" },
  "meta": { "timestamp": "2026-12-07T01:37:26Z" }
}
```

This is real operational API evidence, not an isolated fixture response. No successful attendance was claimed or manufactured. A controlled invalid request can update normal security counters but creates no attendance outcome/history. No shared migration, academic change or data population ran in this refinement.

### Frontend classification and genuine uncertainty

`attendanceMessages.ts` now prioritises an allowlist of stable M2 codes over message text or status alone. Legacy safe text mappings remain for older known M2 responses, including tutor correction/verification errors. Unknown backend failures are not guessed to be incorrect PINs. Unknown codes never authorise display of private server text. Existing status/code fields survive error wrapping.

A minimal M2-only branch in `src/services/api.ts::apiRequest` returns non-success `/attendance/` Responses to the existing M2 client instead of consuming their bodies. All other module paths retain their original behaviour. The existing session/JWT handling and 401 session-clearing flow are unchanged. A targeted test verifies both M2 code forwarding and unchanged non-M2 error behaviour. This small bridge is necessary because code handling inside `createAttendanceApi` alone cannot recover a body already discarded by shared transport.

`createAttendanceApi` distinguishes:

| Observation | Presentation |
|---|---|
| Browser is explicitly offline before dispatch | NETWORK_UNAVAILABLE; “Unable to connect. Please check your internet connection and try again.” No request is sent. |
| Backend supplies a business failure/code | Specific code-based message; never an uncertain-outcome warning |
| Known backend 5xx response | Safe temporary-service message; diagnostics remain private |
| Request times out before its outcome is known | ATTENDANCE_UNCERTAIN |
| Network TypeError after dispatch | ATTENDANCE_UNCERTAIN; the browser cannot prove whether the server committed |
| Successful HTTP response cannot be parsed/validated | ATTENDANCE_UNCERTAIN; a write may have succeeded |
| Failure HTTP status was received but reading its body stalls | A confirmed rejection/service error, not uncertain attendance |

The uncertain message is now exactly: **“We could not confirm whether your attendance was recorded. Please check your attendance history before trying again.”** Its adjacent **View Attendance History** button uses the existing Button style and consolidated History URL. It appears only for ATTENDANCE_UNCERTAIN, not for known PIN/session/duplicate failures. A timeout without an HTTP response does not invent a response status, and requests are not automatically retried.

StudentCheckInPage retains leading-zero entry, segmented positions, one active QR/PIN panel, current selection guards, inline Notice feedback and actual success receipt. Incorrect-PIN errors clear on edit. A known PIN retry boundary displays remaining seconds and disables only PIN submission until expiry, surviving input edits and tab switches. QR can still be selected. Without authoritative timing, no countdown is fabricated; the backend remains authoritative. Stale responses cannot replace the current tab's message. A new local malformed QR clears any old uncertain-submission action.

### Files and targeted evidence

Backend additions/changes: `app/Exceptions/AttendanceCheckInFailure.php`, `app/Exceptions/AttendancePinUnavailable.php`, `app/Http/Requests/Attendance/CentralAttendanceCheckInRequest.php`, `app/Services/Attendance/AttendanceCheckInResolver.php`, `AttendanceCheckInGuard.php`, `AttendanceLifecycleService.php`, `Strategies/QrCheckInStrategy.php` and `tests/Feature/Attendance/AttendanceCentralCheckInTest.php`.

Frontend changes: `src/services/attendanceMessages.ts`, `src/services/attendance.ts`, the narrowly scoped bridge in `src/services/api.ts`, `src/pages/student/StudentCheckInPage.tsx`, `tests/attendance/messages.test.tsx` and `tests/attendance/check-in-tabs.test.tsx`. All existing pending work from the previous UI refinement is preserved. There are no new colours, stylesheets, dependencies, authentication implementations or notification designs.

The M2-owned `docs/module2/openapi.json` is updated to v2.1.0 with error-code and retry metadata examples; there are still **23 operations**. No shared documentation builder was changed.

Targeted isolated SQLite results: **20 tests / 121 assertions**, covering new classifications plus affected expiry, tampering, collisions, duplicates, rates and backward-compatible session-specific submission. Inaccessible QR state non-disclosure and failed-counter commits are explicitly tested. Frontend: **45 targeted cases passed** across the two directly affected files, including code precedence, the actual shared transport bridge, offline/no-dispatch, interrupted requests, malformed responses, confirmed rejection versus uncertainty, retry metadata, countdown persistence and conditional history navigation. TypeScript, production build, PHP syntax, Pint and whitespace checks pass. The existing non-failing large-bundle warning remains. Full suites, local MariaDB repair and physical camera tests were not rerun.

```powershell
Set-Location C:\xampp\htdocs\attendchain
& C:\xampp\php\php.exe vendor/bin/phpunit --no-progress --do-not-cache-result tests/Feature/Attendance/AttendanceCentralCheckInTest.php --filter 'classification|pin_selects|ambiguous_pin|no_candidates|cross_endpoint|tampered_expired|closed_cancelled|late_and_session|existing_absent|identity_injection|new_pin_endpoint|expiry_and_closure|central_pin_'
Set-Location C:\xampp\htdocs\IP-frontend
npm run test:m2 -- tests/attendance/messages.test.tsx tests/attendance/check-in-tabs.test.tsx
npm run build
```

The earlier desktop/mobile visual review remains applicable: this refinement reuses the same inline Notice, Button, spacing, focus and colour tokens, adding only contextual text, retry countdown and the existing-style history action. No new browser visual-review claim is made for this classification change. No commit, push or unrelated module behaviour change was performed.
