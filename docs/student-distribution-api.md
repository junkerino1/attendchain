# Student group distribution — existing schema only

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

No migration is required for this distribution endpoint. The pending 2026_12_09_000003 migration was removed without being applied or rolled back. No new database columns or tables are used. Earlier, separately approved catalogue migrations remain outside this correction.

## Request

POST /api/academic-groups/distribute with an admin bearer token, Accept: application/json and Content-Type: application/json.

```json
{
  "academic_level": "RSD2S3",
  "max_students_per_group": 15,
  "student_numbers": ["S001", "S002", "S003", "S004", "S005", "S006", "S007", "S008", "S009", "S010", "S011", "S012", "S013", "S014", "S015", "S016", "S017", "S018", "S019", "S020"]
}
```

student_numbers can be an array or pasted text separated by newlines, commas, semicolons or whitespace. Defaults remain term 202701 and intake 202605 in config/academic.php. Capacity defaults to 15. The frontend does not send term, intake_code or a specific group ID.

## What is written

Only cohort records when needed, missing student profiles, academic groups and student_group memberships are created/updated. Student profiles do not create login accounts. Existing membership IDs are preserved. Existing students omitted from a new paste remain in the pool. Students are naturally sorted by student number and the full pool is balanced with group sizes differing by at most one. Existing groups are reused; more are created as needed. Existing groups are not deleted if a later higher capacity would permit consolidation.

20 students with maximum 15 creates two academic groups of 10. Adding another 15 gives three groups of 12/12/11. Existing students may move; moved_students reports those changes. Duplicate pasted numbers do not create duplicate profiles or memberships.

The endpoint does not create course offerings, lecture/tutorial/practical classes, change class-group links, modify staff assignments, alter timetable slots/locks, or create/cancel class_sessions. These remain separate setup/scheduling operations. Existing offering group coverage and draft venue capacities should be reviewed separately after redistribution; allocation does not automatically reconcile or validate those schedules.

## Existing-data protection

The endpoint uses existing timetable status and dated sessions to reject allocation after publication: a published/archived timetable or any class_session in the current term returns 409. No permanent publication column is added. Changing a published version back to draft remains blocked when its dated sessions exist. No schema can reconstruct history that has been manually deleted; this endpoint does not attempt to do so.

Existing students/groups from another programme/intake, or a student already assigned to another level/group in the current term, return 409 rather than silently rewriting history. Old seeds may use a different intake and need an explicit compatibility review before using the configured default intake. All writes roll back together if validation fails.

## Response

The standard JSON envelope contains academic_level, term, intake_code, max_students_per_group, total_students, students_added, student_profiles_created, already_enrolled_skipped, duplicates_skipped, groups_created, groups_reused, groups and moved_students.

Each group contains id, academic_group, student_count and student_numbers. Each moved student contains student_number, from_group_id and to_group_id. There are no stale-slot flags, invalidated-draft IDs or auto-created-course fields.

Errors: 401 invalid token; 403 non-admin; 404 unknown level; 422 invalid input, capacity or group limit; 409 conflicting membership/cohort or existing publication/session evidence. Limits remain 5,000 submitted entries, 30-character numbers, capacity 1–500 and at most 100 groups. The existing API/write rate limits still apply.

## Frontend

Use an academic-level selector, optional capacity input and pasted-student textarea. Label the action Distribute and rebalance because existing students may move. Render returned group cards, counts and student lists. Refresh group data after success. Do not add migration/stale-draft fields or publish-lock behavior for this feature. Class preparation and timetable regeneration are separate explicit actions.

## Verification

AcademicSetupApiTest verifies 10/10 and 12/12/11 allocation, duplicate text retries, preserved membership IDs, publication/session guards, conflict rollback, authorization, and byte-for-byte unchanged class/offering/timetable rows. Tests run against the existing schema without the removed migration, using isolated SQLite.