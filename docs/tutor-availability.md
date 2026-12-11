# Tutor availability API

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

Both endpoints require an active tutor's bearer token. The tutor is resolved from
the token; clients cannot select another tutor. No term parameter is needed:
the existing availability table stores recurring weekly windows across terms.

## GET /api/tutor/availability

Returns the current tutor's windows ordered by weekday and start time.
Response uses the existing API envelope:

```json
{
  "status": 200,
  "success": true,
  "message": "Tutor availability retrieved successfully.",
  "data": {
    "tutor_number": "8787",
    "availability_mode": "default",
    "availability": []
  },
  "meta": {"timestamp": "2026-12-11T00:00:00Z"}
}
```

`default` means available throughout configured teaching days/hours. `custom`
means each lesson must fit completely inside one saved window. Days omitted
from a custom list are unavailable. These are hard constraints, not preferences.

## PUT /api/tutor/availability

Replaces the whole weekly list atomically. The response has the same data shape
as GET and message `Tutor availability updated successfully.`

```json
{
  "availability": [
    {"day_of_week": 1, "start_time": "09:00", "end_time": "12:00"},
    {"day_of_week": 1, "start_time": "14:00", "end_time": "17:00"},
    {"day_of_week": 3, "start_time": "09:00", "end_time": "17:00"}
  ]
}
```

Send `{"availability":[]}` to remove custom restrictions and restore default mode.
Monday=1 through Sunday=7. Times use 24-hour `HH:mm`, must end after starting,
and cannot overlap on the same day. Adjacent windows are allowed, but a lesson
must fit one complete window. Maximum 100 windows. Configured teaching days/hours
still apply even if saved windows extend beyond them. The request must contain
an availability list; omitted/null values never silently clear records.

401: missing/invalid token. 403: wrong role or missing tutor profile.
422: malformed windows, overlapping windows or supplied identity fields.
PUT also uses the existing 30/minute JK write limiter; both routes inherit the
authenticated JK API limit. Validation failures preserve all previous windows.

Changes apply to future generation and availability checks. They do not move,
cancel or rewrite lessons in an existing timetable. No schema change is required.
