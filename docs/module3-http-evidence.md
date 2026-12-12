# Module 3 to Module 2 HTTP evidence

This note records the local integration demonstration on 12 December 2026. It describes Module 3's consumption of Module 2's existing attendance service. Module 3's assessed design pattern remains **State**.

| Item | Value |
| --- | --- |
| Protocol | HTTP with JSON |
| Purpose | Reconcile a committed approved leave with a finalised attendance record |
| Source | Module 3 leave approval service, `127.0.0.1:8013` |
| Target | Module 2 attendance service, `127.0.0.1:8014` |
| Method and URL | `POST http://127.0.0.1:8014/api/attendance/excuse-from-leave` |
| Authentication | Internal bearer token; redact it from screenshots and reports |
| Correlation headers | `X-Request-Id` (generated request ID) and `X-Timestamp` (UTC ISO 8601) |

The JSON request carries `leave_request_id` (required integer), `reference_code` (string), `student_id` (integer), nullable `course_offering_id` and `class_session_id` (integers), `start_date` and `end_date` (ISO dates), and `outcome` (`excused`). Module 2 validates `leave_request_id` and rereads the committed leave, rather than trusting a client-supplied approval status. A non-approved or unavailable leave returns HTTP 202 with `result: deferred` and `synced: false`.

## Observed local result

Faculty Admin approved leave `LV-202612-0006` for student `25WMR09802` (Lim Jia Hui), BMCS2013, 10 December 2026. The Module 3 approval result stored the Module 2 reply:

```json
{
  "result": "reconciled",
  "synced": true,
  "changed_records": 1
}
```

The leave status became `approved`, `attendance_synced_at` was set, and Module 2 attendance record 2 for class session 18 changed from `absent` to `excused` with `leave_request_id: 6`. Its separate tutor verification status remained `pending` until the tutor verifies the record. The local demonstration used an isolated SQLite database; it does not establish production MySQL or deployed-service behavior.

For the report, the existing `GET /api/leaves` response contains leave 6 and its stored peer reply; pair it with the student's Attendance History row showing `Excused`. For a future approval, capture the `POST /api/leaves/{id}/approve` response directly. After unwrapping the normal response envelope, the peer reply is at `data.metadata.attendance_sync.response`. Keep the internal bearer token and private leave evidence out of screenshots.
