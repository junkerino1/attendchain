# Academic group student list

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

GET /api/academic-groups/{id}/students, admin bearer token required, no request body. Use Accept: application/json. The numeric ID comes from group creation, distribution or GET /api/term-setup; do not derive it from the display code.

HTTP 200, standard response envelope. Data contains academic_group_id, academic_group, term, intake_code, students [{student_number,name}], and total_students. Students are ordered by student_number. Names come from linked user accounts; unlinked students return null, not a repeated student number. Only memberships belonging to this group and its term are included. Empty groups return students:[] and total_students:0. No timestamps, login details or membership IDs are exposed.

404 for missing/non-numeric group ID; 401 invalid/missing bearer token; 403 non-admin account. The endpoint reads existing tables only, uses batched account loading and makes no schema or enrolment changes.

Postman example: GET {{base_url}}/api/academic-groups/11/students with Bearer {{admin_token}} and Accept: application/json.

The local AcademicSetupApiTest covers membership scope, linked/null names, ordering/counts, empty/missing groups and authentication/role restrictions using isolated SQLite.
