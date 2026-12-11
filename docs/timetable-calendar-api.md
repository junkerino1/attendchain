# Timetable weekly and calendar views

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

All requests use `Accept: application/json` and `Authorization: Bearer <token>`. GET requests have no body. The existing `status`, `success`, `message`, `data`, `meta` response envelope is unchanged.

| Request | Role | Result |
|---|---|---|
| `GET /api/timetables?term=202701` | admin | `data.timetables`: lightweight version summaries |
| `GET /api/timetables/5` | admin | `data.timetable`: weekly template (default) |
| `GET /api/timetables/5?view=weekly` | admin | Recurring `slots`, including lock state |
| `GET /api/timetables/5?view=calendar&week=2` | admin | Draft: read-only dated preview; active/archived: saved actual sessions |
| `GET /api/tutor/timetable?term=202701&week=2` | tutor | `data.timetables`: own active dated sessions |
| `GET /api/student/timetable?term=202701&week=2` | student | `data.timetables`: own group's active dated sessions |
| `GET /api/parent/students/5/timetable?term=202701&week=2` | linked parent | `data.timetables`: the linked student's active dated sessions |

Personal endpoints require both term and week. Their optional `view` may only be `calendar`; identity overrides are rejected. Admin detail obtains the term from its timetable ID, so a redundant term parameter is unnecessary. Existing group, tutor and state scope checks remain. A tutor filter on admin detail still requires term. Calendar requires week; supplying week with the weekly detail view returns 422. The list remains metadata-only.

Personal calendar responses also include `data.calendar.current_week`, `data.calendar.total_weeks`, and `data.academic_group`. The parent endpoint checks the active parent–student link before querying that student's group. The parent and student pages use the same calendar grid and week navigation.

## Calendar response

Each timetable retains `id`, `term`, `version`, `state`, `created_at`, and dropdown `filters`. Calendar views add:

```json
{
  "view": "calendar",
  "is_preview": true,
  "week": 2,
  "total_weeks": 14,
  "week_start": "2027-01-25",
  "week_end": "2027-01-31",
  "holidays": [
    {"id": 1, "date": "2027-01-25", "reason": "Recorded public holiday"}
  ],
  "sessions": []
}
```

The empty sessions array above is illustrative. Rows contain the existing course/class/tutor/group/venue metadata plus `session_id`, `date`, `week`, `starts_at`, `ends_at`, `status`, `cancellation_reason`, and `replacement_for_session_id`. `day_of_week`, `start_time`, `end_time` and venue fields reflect the actual session, including a replacement's venue override. ISO timestamps are UTC; date/time grid fields use application time. Filters are derived from the rows actually returned.

Draft previews return `is_preview: true` and null session IDs. They expand only the requested week from `timetable_slots`, overlay that term's holidays as cancelled occurrences, and never create `class_sessions`. Weekly template slots remain unchanged, and locking uses their slot IDs.

Active and archived calendars return `is_preview: false` and persisted `class_sessions`, including cancelled and completed lessons. Approved replacement sessions from Zhi Yi's workflow appear according to their actual `starts_at`, with the original session link. No replacement-writing workflow is duplicated or changed. Pending requests are not scheduled lessons. No synthetic fallback is used when a published timetable lacks sessions: it must be materialized through the activation flow.

Teaching week 1 starts at `academic_terms.start_date`, rather than ISO calendar week numbering. Total weeks are derived from the inclusive date range. The last week is clipped to the term end, and invalid/out-of-term weeks return 422, including when there is no matching personal timetable. For 18 January–25 April 2027, week 14 is 19–25 April. Holidays are returned independently of lessons, including holidays on empty days.

## Activation and ownership

The existing `POST /api/timetables/status` activation endpoint and `ClassSessionMaterializer` remain the writers for initial dated lessons. Existing duplicate protection and restrictions on activating a different already-materialized version remain. This change does not reconcile versions, alter Zhi Yi's replacement approval/cancellation rules, or remove old replacement routes. Holiday declaration continues through the existing holiday workflow, which updates affected sessions.

## Verification

```powershell
php vendor/phpunit/phpunit/phpunit tests/Feature/AcademicSetupApiTest.php
```

Tests use in-memory SQLite with the real session migrations. Coverage includes all 14 draft weeks, read-only previews, holiday-only days and term isolation, partial final weeks, invalid inputs, real activation/idempotence, preserved cancelled lessons, replacement dates/venue overrides, archived reads and personal access restrictions. Replacement read fixtures use the same session shape as Zhi Yi's approval code; they do not exercise his approval endpoint itself.
