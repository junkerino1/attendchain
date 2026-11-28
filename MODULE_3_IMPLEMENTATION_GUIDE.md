# AttendChain Module 3 — Backend Implementation Guide & API Reference

**Author:** Chen Zhi Yi (Student ID: `2509817`)  
**Assigned Module:** 3. Leave Application & Quota Management  
**Course:** BMIT3173 Integrative Programming (TAR UMT)  
**Repository / Branch:** `attendchain` (branch `zhiyi`)  
**Scope:** Student leave applications, status and quota; Faculty Admin review; tutor class-replacement requests and approvals. Consume User, ClassSession and Attendance APIs; expose leave, quota, approval and replacement-status APIs/events.

---

## 1. Executive Summary

Module 3 (**Leave Application & Quota Management**) provides the complete RESTful API backend, Eloquent ORM persistence, GoF Design Patterns, Secure Coding controls, and inter-module web service integrations for:
1. **Student Leave Applications & Quota Ledgers:** Students submit leave requests (`medical`, `compassionate`, `academic_event`, `personal`, `other`) with supporting document references, track approval status (`pending`, `approved`, `rejected`, `cancelled`), and view real-time term leave quota balances (`annual_limit`, `medical_limit`, `emergency_limit`, `used_days`, `pending_days`, `remaining_days`).
2. **Faculty Admin Leave & Quota Governance:** Faculty Admins review student leave applications (`approve` / `reject`), configure term-default or student-specific leave quota policies, and review tutor class-replacement requests.
3. **Tutor Class-Replacement Requests & Conflict Detection:** Tutors submit replacement requests for assigned `ClassSession` records with proposed date, Monday–Saturday `08:00–20:00` time slots, and venue selection. Automated validation checks ownership, operating hours, venue unavailabilities, and tutor timetable clashes. Upon Faculty Admin approval, a replacement `ClassSession` is automatically provisioned and linked.
4. **Seamless Cross-Module Integration:**
   - **Consumes Module 1 (Course & Timetable):** Validates student enrollment in `CourseOffering` / `TeachingClass`, tutor assignment to `ClassSession`, and venue/slot conflicts (`Venue`, `VenueUnavailability`, `TimetableSlot`, `ClassSession`).
   - **Consumes Module 2 (Attendance Recording & Verification):** Calls `POST /api/attendance/excuse-from-leave` via `AttendChainApiProxy` when a student leave is approved to mark affected attendance sessions as `excused`.
   - **Exposes to Module 4 (Academic Analytics):** Exposes `GET /api/leaves/analytics-trends` and wires `CompositeLeaveDataGateway` to read live Eloquent `LeaveRequest`, `LeaveQuota`, and `ClassReplacementRequest` data (`source = 'eloquent_module3'`).
   - **Integrates with Module 5 (Parent Portal & Notification Management):** Exposes `GET /api/leaves/student/{student}` for the Parent Portal and dispatches `leave_decision` and `replacement_decision` events through `NotificationDispatchService` (Observer Pattern -> in-app + AWS SES email).
   - **Consumes Module 7 (User & Role Access):** Resolves roles (`faculty_admin`, `tutor`, `student`, `parent`, `internal_service`) and parent-student links via `UserAccessGatewayInterface`.

---

## 2. Part A — What Has Been Implemented

### 2.1 Database Migrations (3 New Tables Owned by Module 3)
1. **`leave_quotas`** (`database/migrations/2026_11_14_000201_create_leave_quotas_table.php`)
   - `id` (PK), `student_id` (nullable FK -> `students.id`, `cascadeOnDelete`; `NULL` represents the term-default quota policy, non-null represents a student's quota ledger for that term), `academic_term_id` (nullable FK -> `academic_terms.id`, `cascadeOnDelete`).
   - `annual_limit` (`unsignedSmallInteger`, default `10`), `medical_limit` (`unsignedSmallInteger`, default `14`), `emergency_limit` (`unsignedSmallInteger`, default `5`), `used_days` (`unsignedSmallInteger`, default `0`), `pending_days` (`unsignedSmallInteger`, default `0`), `carry_forward_days` (`unsignedSmallInteger`, default `0`), `is_active` (`boolean`, default `true`), `remarks` (`string(255)` nullable), `timestamps`.
   - Unique index `leave_quotas_student_term_unique` on `['student_id', 'academic_term_id']`.

2. **`leave_requests`** (`database/migrations/2026_11_14_000202_create_leave_requests_table.php`)
   - `id` (PK), `reference_code` (`string(40)` unique, e.g. `LV-202611-0001`), `student_id` (FK -> `students.id`, `cascadeOnDelete`), `academic_term_id` (nullable FK -> `academic_terms.id`, `nullOnDelete`), `course_offering_id` (nullable FK -> `course_offerings.id`, `nullOnDelete`), `class_session_id` (nullable FK -> `class_sessions.id`, `nullOnDelete`).
   - `leave_type` enum (`medical`, `compassionate`, `academic_event`, `personal`, `other`), `start_date` (`date`), `end_date` (`date`), `total_days` (`unsignedSmallInteger`), `reason` (`text`), `attachment_name` (`string(255)` nullable), `attachment_reference` (`string(255)` nullable).
   - `status` enum (`pending`, `approved`, `rejected`, `cancelled`, default `pending`), `reviewed_by_user_id` (nullable FK -> `users.id`, `nullOnDelete`), `review_remarks` (`text` nullable), `reviewed_at` (`timestamp` nullable), `cancelled_at` (`timestamp` nullable), `attendance_synced_at` (`timestamp` nullable), `metadata` (`json` nullable), `timestamps`.

3. **`class_replacement_requests`** (`database/migrations/2026_11_14_000203_create_class_replacement_requests_table.php`)
   - `id` (PK), `reference_code` (`string(40)` unique, e.g. `CR-202611-0001`), `class_session_id` (FK -> `class_sessions.id`, `cascadeOnDelete`), `replacement_session_id` (nullable FK -> `class_sessions.id`, `nullOnDelete`), `tutor_id` (FK -> `tutors.id`, `cascadeOnDelete`), `course_offering_id` (nullable FK -> `course_offerings.id`, `nullOnDelete`), `proposed_venue_id` (nullable FK -> `venues.id`, `nullOnDelete`).
   - `proposed_date` (`date`), `proposed_start_time` (`time`), `proposed_end_time` (`time`), `reason` (`text`), `status` enum (`pending`, `approved`, `rejected`, `cancelled`, default `pending`), `has_venue_conflict` (`boolean`, default `false`), `has_tutor_conflict` (`boolean`, default `false`), `reviewed_by_user_id` (nullable FK -> `users.id`, `nullOnDelete`), `review_remarks` (`text` nullable), `reviewed_at` (`timestamp` nullable), `cancelled_at` (`timestamp` nullable), `metadata` (`json` nullable), `timestamps`.

### 2.2 Eloquent ORM Models & Relationships
- **`App\Models\LeaveQuota`** (`app/Models/LeaveQuota.php`)
  - Relationships: `student(): BelongsTo`, `academicTerm(): BelongsTo`.
  - Scopes & Helpers: `scopeActive`, `scopePolicyDefaults`, `scopeForStudent`, `effectiveTotalLimit()`, `remainingDays()`, `resolveDefaultPolicyLimits(?int $termId)`, `resolveOrCreateForStudent(int $studentId, ?int $termId)`.
- **`App\Models\LeaveRequest`** (`app/Models/LeaveRequest.php`)
  - Relationships: `student()`, `academicTerm()`, `courseOffering()`, `classSession()`, `reviewer()`, `notifications()`.
  - Scopes & Helpers: `scopeForStudent`, `scopeWithStatus`, `scopeOfLeaveType`, `humanReadableType()`.
- **`App\Models\ClassReplacementRequest`** (`app/Models/ClassReplacementRequest.php`)
  - Relationships: `classSession()`, `replacementSession()`, `tutor()` (alias `teacher()`), `courseOffering()`, `proposedVenue()`, `reviewer()`, `notifications()`.
  - Scopes: `scopeForTutor` (alias `scopeForTeacher`), `scopeWithStatus`.

### 2.3 Design Pattern (BMIT3173 Rubric — 25% Requirement: State Pattern)

In compliance with TAR UMT BMIT3173 grading guidelines (each member implements a unique GoF Design Pattern):
- **Chen Zhi Yi (2509817, Module 3):** Exclusively implements and owns the **State Pattern** (`App\Patterns\State\*`) for request lifecycle and approval governance.
- **Teammate Ooi Jun Kang (2509855, Module 1):** Implements and owns the **Chain of Responsibility Pattern** (`App\Patterns\Chain\Pipelines\GenerateTimetablePipeline`, `ReplacementTimetablePipeline`) for timetable generation constraint chains.

#### State Pattern (`App\Patterns\State\*`) — Approval Lifecycle State Machine
Both `LeaveRequest` and `ClassReplacementRequest` operate under a strict, audited state machine governed by the Behavioral **State Pattern**:

1. **State Interface:**
   - `App\Patterns\State\Contracts\RequestLifecycleStateInterface`: Defines lifecycle operations: `status()`, `canApprove()`, `canReject()`, `canCancel()`, `approve()`, `reject()`, and `cancel()`.
2. **State Context:**
   - `App\Patterns\State\RequestStateContext`: Maintains a reference to the current concrete state and delegates all status transition attempts to that state. Instantiated via `RequestStateContext::fromStatus($model->status)`.
3. **Concrete State Classes:**
   - **`PendingRequestState` (`'pending'`):**
     - Initial state upon submission.
     - `canApprove() = true`, `canReject() = true`, `canCancel() = true`.
     - Transitions to `ApprovedRequestState`, `RejectedRequestState`, or `CancelledRequestState`.
   - **`ApprovedRequestState` (`'approved'`):**
     - Terminal approved state.
     - On entry: triggers quota usage ledger commitment (`used_days` committed, `pending_days` cleared), triggers attendance excusal sync with Module 2 (`POST /api/attendance/excuse-from-leave`), and (for replacement requests) provisions the linked replacement `ClassSession`.
     - `canApprove() = false`, `canReject() = false`, `canCancel() = false`.
     - Any transition attempt throws `DomainException` (`409 Conflict`), strictly preventing double-approval or retroactive tampering.
   - **`RejectedRequestState` (`'rejected'`):**
     - Terminal rejected state.
     - On entry: releases reserved pending days (`pending_days` cleared on `LeaveQuota`) and captures rejection reason.
     - All further transitions throw `DomainException`.
   - **`CancelledRequestState` (`'cancelled'`):**
     - Terminal cancelled state.
     - Permitted only while in `pending` status. Releases pending quota reservations.
     - All further transitions throw `DomainException`.
4. **State Transition Result DTO:**
   - `App\Patterns\State\DTO\StateTransitionResult`: Captures transition metadata (`previousStatus`, `newStatus`, `reviewedByUserId`, `remarks`, `transitionedAt`) and serializes to JSON inside `metadata['state_transition']` for auditability.

#### Domain Validation Service Methods (Clean Architecture)
To eliminate pattern collision with Module 1's Chain of Responsibility, multi-step business validations are cleanly encapsulated within domain service validation methods:
- **`LeaveManagementService::validateLeaveApplication(Student $student, array $payload)`:**
  1. *Date Window & Range:* Validates start/end date ordering, bounds (1 to 30 days inclusive), and non-cancelled session matching.
  2. *Academic Enrollment:* Verifies student assignment to teaching class groups and course offerings.
  3. *Duplicate / Overlap Defense:* Blocks duplicate pending or approved leaves for the same student on overlapping dates.
  4. *Quota Balance & Category Caps:* Evaluates medical limit (`medical_limit`), emergency limit (`emergency_limit`), and remaining general term quota (`annual_limit + carry_forward_days`).
- **`ClassReplacementManagementService::validateReplacementRequest(...)`:**
  1. *Ownership & Operating Hours:* Verifies tutor ownership of the original `ClassSession`, blocks duplicate active requests, enforces TAR UMT Monday–Saturday operating window (`08:00–20:00`), and blocks Sunday scheduling.
  2. *Venue Compatibility & Conflict Detection:* Checks venue type compatibility, student group capacity, `VenueUnavailability` windows, scheduled `ClassSession` overlaps, and competing replacement requests.
  3. *Tutor Clash Detection:* Inspects tutor's timetable slots and competing replacement sessions to prevent double-booking.

### 2.4 Secure Coding Controls (BMIT3173 Rubric — 20%)
1. **Authentication & Role-Based Access Control (RBAC):**
   - Protected by `attendchain.api` and `attendchain.role` middleware (`student`, `tutor`, `faculty_admin`, `parent`, `internal_service`).
   - Only `faculty_admin` can approve/reject leave requests, approve/reject class-replacement requests, or upsert quota policies (`403 Forbidden` for all other roles).
2. **Broken Object-Level Authorization (BOLA / IDOR) Defense:**
   - `LeaveRequestPolicy`: Students can only view/create/cancel their own `LeaveRequest` records; Parents can only view leave requests for linked students (`isParentLinkedToStudent`); Tutors can only view leave requests for courses they teach.
   - `LeaveQuotaPolicy`: Students can only view their own `LeaveQuota`; Parents can only view linked children's quotas (`403` on unlinked student IDs).
   - `ClassReplacementRequestPolicy`: Tutors can only create, view, or cancel replacement requests for `ClassSession` records belonging to their own `Tutor` profile (`403` if targeting another tutor's session).
3. **Input Validation, XSS & Path Traversal Defense:**
   - Dedicated `FormRequest` classes (`StoreLeaveRequest`, `ReviewLeaveRequest`, `LeaveIndexRequest`, `UpsertLeaveQuotaRequest`, `StoreClassReplacementRequest`, `ReviewClassReplacementRequest`, `ClassReplacementIndexRequest`).
   - `LeaveAndReplacementSanitizer`: strips `<script>` blocks, HTML tags, and control characters from `reason` and `review_remarks`; neutralizes `..`, `/`, `\`, and null bytes in `attachment_name` and `attachment_reference`, and enforces a safe extension whitelist (`.pdf`, `.jpg`, `.jpeg`, `.png`, `.doc`, `.docx`).

---

## 3. Part B — Exhaustive Reference of Module 3 API Endpoints (15 Routes)

### Leave Application Endpoints

#### 1. `GET /api/leaves`
- **Controller:** `LeaveRequestApiController@index`
- **Middleware:** `attendchain.api` (automatically scoped by caller role: `student` -> own; `parent` -> linked children; `tutor` -> courses taught; `faculty_admin` -> all).
- **Query Parameters:** `status`, `leave_type`, `student_id`, `course_offering_id`, `academic_term_id`, `date_from`, `date_to`, `per_page`.
- **Example `curl`:**
  ```bash
  curl -H "Authorization: Bearer demo-student-wei-token" -H "Accept: application/json" \
    "http://127.0.0.1:8000/api/leaves"
  ```

#### 2. `POST /api/leaves`
- **Controller:** `LeaveRequestApiController@store`
- **Middleware:** `attendchain.api`, `attendchain.role:student,faculty_admin`
- **Body Fields:** `leave_type` (`medical|compassionate|academic_event|personal|other`), `start_date`, `end_date`, `reason`, optional `course_offering_id`, `class_session_id`, `attachment_name`, `attachment_reference`, or multipart `attachment` file (`pdf,jpg,jpeg,png,doc,docx`, max 5 MB stored privately on disk `local`).
- **Example `curl`:**
  ```bash
  curl -X POST -H "Authorization: Bearer demo-student-wei-token" -H "Content-Type: application/json" -H "Accept: application/json" \
    -d '{"course_offering_id":1,"leave_type":"medical","start_date":"2026-12-08","end_date":"2026-12-09","reason":"Fever and clinic consultation","attachment_name":"mc_dec08.pdf"}' \
    "http://127.0.0.1:8000/api/leaves"
  ```

#### 3. `GET /api/leaves/options`
- **Controller:** `LeaveRequestApiController@options`
- **Middleware:** `attendchain.api` (`Gate::authorize('viewAny', LeaveRequest::class)`).
- **Purpose:** Returns `leave_types`, enrolled `course_offerings`, and `academic_terms` for the leave submission form.

#### 4. `GET /api/leaves/{leaveRequest}`
- **Controller:** `LeaveRequestApiController@show`
- **Middleware:** `attendchain.api` (`Gate::authorize('view', $leaveRequest)` BOLA check).

#### 5. `GET /api/leaves/{leaveRequest}/attachment`
- **Controller:** `LeaveRequestApiController@downloadAttachment`
- **Middleware:** `attendchain.api` (`Gate::authorize('view', $leaveRequest)` strict BOLA check).
- **Purpose:** Streams the uploaded private attachment inline (image/PDF preview or download) without exposing `storage/app/private` publicly.

#### 4. `POST /api/leaves/{leaveRequest}/approve`
- **Controller:** `LeaveRequestApiController@approve`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin`
- **Execution:** Transitions `pending -> approved` via State Pattern, moves `pending_days` to `used_days` on `LeaveQuota`, calls Module 2 `/api/attendance/excuse-from-leave`, and dispatches Module 5 `leave_decision` notifications to student and linked parents.

#### 5. `POST /api/leaves/{leaveRequest}/reject`
- **Controller:** `LeaveRequestApiController@reject`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin`
- **Body Fields:** `review_remarks` (`required|string|min:3|max:1000`).

#### 6. `POST /api/leaves/{leaveRequest}/cancel`
- **Controller:** `LeaveRequestApiController@cancel`
- **Middleware:** `attendchain.api`, `attendchain.role:student,faculty_admin` (`Gate::authorize('cancel', $leaveRequest)`).

#### 7. `GET /api/leaves/analytics-trends`
- **Controller:** `LeaveRequestApiController@analyticsTrends`
- **Middleware:** `attendchain.api:allow_internal_service`, `attendchain.role:faculty_admin,internal_service`
- **Purpose:** Consumed by Module 4 (`CompositeLeaveDataGateway::getLeaveAndReplacementTrends`).

#### 8. `GET /api/leaves/student/{student}`
- **Controller:** `LeaveRequestApiController@studentOverview`
- **Middleware:** `attendchain.api:allow_internal_service` (`Gate::authorize('viewStudentQuota', [LeaveQuota::class, $student])`).
- **Purpose:** Consumed by Module 5 Parent Portal (`CompositeLeaveDataGateway::getStudentLeaveOverview`).

---

### Leave Quota Endpoints

#### 9. `GET /api/quotas`
- **Controller:** `LeaveQuotaApiController@index`
- **Middleware:** `attendchain.api` (returns effective default policy + role-scoped `LeaveQuota` ledgers).

#### 10. `GET /api/quotas/students/{student}`
- **Controller:** `LeaveQuotaApiController@studentQuota`
- **Middleware:** `attendchain.api` (`Gate::authorize('viewStudentQuota', [LeaveQuota::class, $student])` BOLA check).

#### 11. `PUT /api/quotas/policies`
- **Controller:** `LeaveQuotaApiController@upsertPolicy`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin`
- **Body Fields:** `student_id` (nullable; `null` updates term default policy), `academic_term_id` (nullable), `annual_limit`, `medical_limit`, `emergency_limit`, `carry_forward_days`, `is_active`, `remarks`.

---

### Tutor Class-Replacement Endpoints

#### 12. `GET /api/replacements`
- **Controller:** `ClassReplacementApiController@index`
- **Middleware:** `attendchain.api` (scoped by role; supports filters `status`, `teacher_id`, `course_offering_id`, `proposed_venue_id`, `date_from`, `date_to`).

#### 13. `POST /api/replacements`
- **Controller:** `ClassReplacementApiController@store`
- **Middleware:** `attendchain.api`, `attendchain.role:tutor,faculty_admin`
- **Body Fields:** `class_session_id`, `proposed_venue_id`, `proposed_date` (Monday–Saturday), `proposed_start_time` (`08:00`–`20:00`), `proposed_end_time`, `reason`, optional `strict_conflict_check`.

#### 14. `GET /api/replacements/options`
- **Controller:** `ClassReplacementApiController@options`
- **Middleware:** `attendchain.api` (`Gate::authorize('viewAny', ClassReplacementRequest::class)`).
- **Purpose:** Returns eligible `ClassSession` records for the tutor and campus `Venue` list for the replacement request form.

#### 15. `GET /api/replacements/{replacementRequest}`
- **Controller:** `ClassReplacementApiController@show`
- **Middleware:** `attendchain.api` (`Gate::authorize('view', $replacementRequest)`).

#### 15. `POST /api/replacements/{replacementRequest}/approve`
- **Controller:** `ClassReplacementApiController@approve`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin`
- **Execution:** Transitions `pending -> approved`, provisions/links `replacement_session_id` in `class_sessions`, and dispatches `replacement_decision` notification to the requesting tutor.

#### 16. `POST /api/replacements/{replacementRequest}/reject`
- **Controller:** `ClassReplacementApiController@reject`
- **Middleware:** `attendchain.api`, `attendchain.role:faculty_admin`

#### 17. `POST /api/replacements/{replacementRequest}/cancel`
- **Controller:** `ClassReplacementApiController@cancel`
- **Middleware:** `attendchain.api`, `attendchain.role:tutor,faculty_admin`
