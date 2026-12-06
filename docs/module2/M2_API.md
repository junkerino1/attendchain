# M2 Phase 1 API contract

Author: LIM SHEREEN (2509846)

## Status and authentication

Three read operations are available. The opening route is registered but deliberately returns 503 for an authorised tutor until Phase 2 is complete. It never returns placeholder success. There are no check-in, close, verification, correction, analytics-summary or leave-sync endpoints yet.

Send `Authorization: Bearer <existing-user-JWT>` and `Accept: application/json`. The unchanged `attendchain.api` middleware also supports its existing opaque tokens and test/session context. Human roles are stored as `student`, `tutor`, `admin`, `parent`; the existing role middleware maps admin to faculty_admin. M2 does not accept internal-service tokens in Phase 1. Parents use M5, not these routes.

All paths below start with `/api/attendance`. Existing ApiEnvelope supplies:

```json
{
  "status": 200,
  "success": true,
  "message": "Request completed successfully.",
  "data": {},
  "meta": {"timestamp": "2026-12-06T02:00:00Z"}
}
```

IDs, counts, pagination fields and version are JSON numbers. Flags are booleans. Actual M2 instants are ISO-8601 UTC strings with an explicit offset. Nullable times/objects/outcomes return null. Raw academic clocks have deliberately different field names and no claimed timezone. Consumers must not parse these raw fields as UTC instants before M1 confirms interpretation.

## GET /sessions

Purpose: role-scoped published academic sessions, including cancellation/recording indicators. Controller: `AttendanceSessionApiController::index`; service: `AttendanceService::sessions`. No request body.

Allowed roles: student, tutor, faculty_admin. Students see live eligible enrolment before freezing and their frozen roster afterwards. Tutors see assigned or snapshotted historical sessions. Admins require a non-null faculty matching the course-owning faculty. A null-faculty admin gets 403, not unrestricted access.

Query validation (`AttendanceIndexRequest`):

| Field | Type / rule |
|---|---|
| academic_term_id | Optional positive integer |
| course_offering_id | Optional positive integer |
| date_from | Optional YYYY-MM-DD, original academic session_date |
| date_to | Optional YYYY-MM-DD; not before date_from if both supplied |
| page | Optional integer >= 1 |
| per_page | Optional integer 1–100; default 20 |
| actor_user_id, student_id, tutor_id, faculty_id | Prohibited; scope comes from the authenticated account |

Reads: class_sessions, timetable_slots, timetables, classes, course_offerings, courses, tutor/profile and group relationships, attendance_windows; student scope additionally reads attendance_records/student_group. Uses eager relationships and one window batch query per page, not one window query per listed session.

Example `data`:

```json
{
  "sessions": [{
    "session_id": 1,
    "academic_status": "scheduled",
    "course_code": "BMIT3173",
    "class_code": "L1",
    "academic_starts_at_raw": "2026-12-06 10:00:00",
    "academic_ends_at_raw": "2026-12-06 12:00:00",
    "replacement_for_session_id": null,
    "attendance_status": "not_recorded",
    "timezone_configured": false,
    "window": null
  }],
  "pagination": {"current_page": 1, "per_page": 20, "last_page": 1, "total": 1}
}
```

The example is illustrative, not seeded data. Empty accessible collections return 200 with an empty sessions array. A positive ID filter that matches nothing returns an empty result; existence validation is not used to enumerate private objects.

## GET /sessions/{session}

Purpose: authorised session details and window lookup. Numeric route parameter is the existing class_sessions.id. Controller: `show`; policy: `AttendanceWindowPolicy::viewSession`; service: `window`, `availability`. Same human roles, with object-level authorization. No body or additional query contract.

Reads the academic relationships and matching window. Response `data` is a single session object with the same fields as the list. For students with a window, it additionally contains `own_record` (record object or null). It never returns another student's record. Assigned/historical tutors may inspect preserved history even if the session was subsequently cancelled. Opening eligibility remains stricter than historical read access.

Window fields: id, class_session_id, state, schedule_timezone, schedule_semantics, scheduled_starts_at, scheduled_ends_at, first_opened_at, late_deadline_at, correction_deadline_at, closed_at, roster_frozen_at, finalized_at, suspended_at. Optional operation timestamps are nullable. Credential hashes, ciphertext, versions and raw PINs are never returned.

Attendance status values: `not_recorded`, `open`, `closed`, `expired`, `cancelled`, `suspended`, `schedule_changed`, `timezone_unconfigured`. This is a read-derived availability indicator, not an attendance outcome or a claim that Phase 2 submission is enabled.

## GET /sessions/{session}/roster

Purpose: paginated frozen roster. Controller: `roster`; policy: `viewRoster`. Only an assigned/historical tutor or course-faculty-scoped admin may read. Students and parents get 403. Requires a frozen roster; otherwise 409. Supports page/per_page with the same validation. Reads window and attendance_records; no emails or personal profile joins are returned.

Example `data`:

```json
{
  "records": [{
    "id": 1, "student_id": 10, "class_session_id": 1,
    "outcome": null, "verification_status": "pending",
    "recording_method": null, "checked_in_at": null,
    "recorded_at": null, "verified_at": null, "version": 1
  }],
  "pagination": {"current_page": 1, "per_page": 20, "last_page": 1, "total": 1}
}
```

Outcome is null for an unsubmitted entry, otherwise present/late/absent/excused. Verification is pending/verified. Recording method is null or qr/pin/manual/automatic/leave. Phase 1 only creates null outcomes and pending verification.

## POST /sessions/{session}/open

Purpose: registered opening foundation. Controller: `open`; request: `OpenAttendanceRequest`; policy: `open`; service: `AttendanceService::open`. Only the currently assigned tutor qualifies. No substitute source was verified; unsupported substitutes and admin opens are denied. Route limit: 6 requests/minute plus the route-group limit.

Body: empty JSON object. actor_user_id, student_id, opened_at, late_deadline_at and pin are prohibited. No client actor or timestamp is trusted.

**Current authorised response: 503.** `config/attendance.php` hardcodes opening_enabled=false. It cannot be enabled accidentally by an environment variable. Phase 2 must complete credential issuance/check-in/closure before changing this flag. Do not enable it to demonstrate a live attendance workflow in Phase 1.

Test-only successful foundation response: 201 with `AttendanceWindowResource` fields. The service freezes the roster, saves immutable times, hashes/encrypts an initial PIN and records one pending outbox event atomically. It does not issue a QR token or expose the PIN. The 201 path is tested using explicit test configuration, not enabled in the local app.

Foundation errors when enabled in tests: 409 for duplicate window, draft, cancellation or empty roster; 422 for opening too early/at or after end or inconsistent terms; 503 for unconfigured academic-time semantics; 403 for wrong tutor. No partial window/roster/event survives transaction failure.

## Errors and examples

All endpoints: 401 absent/invalid existing user authentication; 403 disallowed role/object; 404 missing numeric session; 422 validated input; 429 existing Laravel throttle. Internal exceptions use the existing generic 500 envelope, not stack traces.

Example validation failure for GET /sessions?per_page=101:

```json
{
  "status": 422, "success": false, "message": "The per page field must be between 1 and 100.",
  "data": {"errors": {"per_page": ["The per page field must be between 1 and 100."]}},
  "meta": {"timestamp": "UTC timestamp"}
}
```

Laravel message wording may vary; clients should use status and data.errors. An unauthenticated request returns 401 with success=false and the existing middleware's sign-in message. An unauthorised tutor receives 403, never a successful empty detail object. These shared envelope responses apply to every operation.

PowerShell (use actual authorised IDs, never commit a token):

```powershell
$headers = @{ Authorization = 'Bearer <TOKEN>'; Accept = 'application/json' }
Invoke-RestMethod 'http://127.0.0.1:8000/api/attendance/sessions?per_page=20' -Headers $headers
Invoke-RestMethod 'http://127.0.0.1:8000/api/attendance/sessions/<SESSION_ID>' -Headers $headers
Invoke-RestMethod 'http://127.0.0.1:8000/api/attendance/sessions/<SESSION_ID>/roster' -Headers $headers
Invoke-RestMethod 'http://127.0.0.1:8000/api/attendance/sessions/<SESSION_ID>/open' -Method Post -Headers $headers -ContentType 'application/json' -Body '{}'
```

Postman: Bearer Token authentication, Accept: application/json, select the method/path above, and use raw JSON `{}` only for POST. Opening should return 503 in Phase 1. The fresh isolated development database has no seeded accounts or lessons; use the automated fixtures for a complete non-frontend demonstration rather than inventing login records.

These authenticated HTTP/JSON operations demonstrate RESTful web services independently of a frontend. The later TSX client will consume this contract using its existing API client.
