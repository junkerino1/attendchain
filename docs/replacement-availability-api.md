# Replacement venue availability

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

```http
GET /api/venues/available?class_session_id=501&date=2027-02-03
Authorization: Bearer <admin-or-own-tutor-token>
Accept: application/json
```

This read-only endpoint searches one date for all complete placements on the configured start-time grid. It does not cancel a class, submit a request, reserve a room or approve a replacement. The ID identifies one dated `class_sessions` occurrence, not a recurring slot or teaching class.

## Access and validation

The existing JK authentication, admin/tutor middleware and API rate limiter apply. Admins can search any original session; tutors can search only sessions assigned to their own profile. Student and parent accounts cannot use this endpoint. The source timetable must be active (stored status `published`), and the original session must be `scheduled` or `cancelled`. Completed and replacement sessions are rejected. An existing replacement row or Zhi Yi pending/approved replacement request returns 409.

Required query fields: `class_session_id` (positive integer) and `date` (`Y-m-d`). The selected date must be today or later, within the original term, and on or after the original lesson date. Individual options must start in the future and satisfy the existing rule that replacement starts on or after the original lesson start. The occurrence's positive whole-minute duration is preserved, even if it differs from the weekly template. Identity, groups, duration and required venue type are derived on the server.

Missing/invalid query fields or invalid date ranges return 422. Unknown session IDs return 404, invalid tokens 401, unauthorized accounts 403, invalid session/request state 409, and invalid scheduling configuration 503.

## Search rules

The search uses `ReplacementTimetablePipeline` and `DatedTimetableContext`, including class membership, venue type/capacity/access, tutor availability, operating days/hours, holidays, dated venue closures, tutor/venue/group overlap, maximum two lectures per group per day, six teaching hours per day, and the mandatory one-hour break before exceeding four teaching hours without such a break.

Actual non-cancelled sessions from published calendars across all terms reserve resources. Actual session durations and venue overrides are honored, including sessions crossing date boundaries. The selected occurrence alone is omitted from bookings to simulate its cancellation, but candidates explicitly overlapping its original time remain forbidden, even when it is already cancelled. Other occurrences of the same class continue to block resources. Archived and cancelled bookings do not reserve resources. Existing tutor-availability convention remains: no availability records means unrestricted within operating hours.

Bookings, closures, participating students and tutor availability are loaded once per search. Optional preloaded holiday/closure snapshots avoid database queries in each candidate validation; existing chain callers retain their database fallback. The occurrence duration is applied to an in-memory clone of the teaching class so all shared rules use the same duration without saving a template change.

## Response

The normal JSON envelope contains this `data` shape (example values):

```json
{
  "class_session_id": 501,
  "course_code": "BMCS2053",
  "class_type": "lecture",
  "tutor_number": "8787",
  "date": "2027-02-03",
  "duration_minutes": 120,
  "interval_minutes": 30,
  "academic_groups": ["RSD2S3G1", "RIS2S3G1"],
  "options": [
    {
      "start_time": "09:00",
      "end_time": "11:00",
      "venues": [{"id": 1, "code": "DK X", "venue_type": "hall", "capacity": 200}]
    }
  ],
  "reason": null
}
```

Dates/times use the application timezone. Options are ordered by start time and venue lists by code. Each option is an exact full-duration lesson placement, not a broad interval with every interior start assumed available. Overlapping options are kept separate. A valid search with no choices returns 200, `options: []` and a reason, including public holidays or non-teaching days.

The client sends its selected date/time/venue to Zhi Yi's replacement API. No pending request reserves resources through this endpoint; current active requests for the selected original are rejected. Pending requests for other originals are not treated as confirmed calendar bookings. Availability is a snapshot, so submission and approval must revalidate it. Zhi Yi's workflow and its approval concurrency behavior are unchanged by this feature.

## Verification

```powershell
php vendor/phpunit/phpunit/phpunit tests/Feature/AcademicSetupApiTest.php tests/Unit/GenerateTimetablePipelineTest.php
```

Tests use in-memory SQLite and the real session/request migrations. They cover read-only behavior, bounded query count, original-time exclusion, shared-group conflicts, closures with adjacent boundaries, cancelled bookings, holidays, teaching days, actual duration overrides, tutor availability, restricted/wrong-type venues, input validation, active request rejection and account ownership. These are local API and rule tests, not live third-party approval tests.
