# Catalogue and term setup API — current contract

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

This guide supersedes earlier examples that combine programme/level/group creation or course/offering/staff creation. Read `catalogue-term-postman.http` for copyable Postman requests and `frontend-catalogue-handoff.md` for screen changes.

## Migration and configuration

Run only the pending JK migrations, in order; implementation does not migrate the application database:

```powershell
php artisan migrate --path=database/migrations/2026_12_09_000001_allow_unassigned_class_tutors.php
php artisan migrate --path=database/migrations/2026_12_09_000002_add_course_default_hours.php
```

The first permits null tutor IDs while retaining their FK. Its rollback requires all tutors assigned. The second adds nullable `lecture_hours`, `tutorial_hours`, `practical_hours` defaults to courses and initializes existing defaults from each type's earliest class. Missing types become zero when other classes exist. Courses with no classes retain unknown/null defaults until edited. Existing offerings, classes, assignments, sessions and curriculum records are not rewritten or deleted. Migration rollback removes the default columns without editing classes.

`ACADEMIC_CURRENT_TERM=202701` configures the selector default (`config/academic.php`). Writes always require the selected term explicitly; there is no implicit term on a catalogue request. Clear cached config/routes after deployment if used. Generation's separate 6/minute limiter and the JK write 30/minute limiter no longer share the unnamed global 60/minute counter.

All management operations require an active admin token. Reads inherited from the catalogue (e.g. GET programme/course/tutor) retain their existing authenticated access. New curriculum and term-setup endpoints are admin-only. Use Accept: application/json, Content-Type: application/json for bodies, and Bearer authorization.

## Contracts and response paths

| Method/path | Body/query | Response inside data |
|---|---|---|
| POST /api/programme | code, name, faculty_code, optional years=2, semesters_per_year=3 | programme {code,name,faculty,academic_levels:[{academic_level,year,semester}]} |
| GET /api/programme?faculty=FOCS | optional faculty | programmes; each has academic_levels and their courses; existing cohort/group/offering metadata is retained |
| GET /api/academic-level/{level}/courses | display code in path | academic_level, courses [{code,name,requirement_type}] |
| PUT /api/academic-level/{level}/courses | course_codes: full string array | academic_level, course_codes |
| POST /api/course | code,name,faculty_code,lecture_hours,tutorial_hours,practical_hours | course (including defaults and faculty) |
| PUT /api/course/{code} | name,faculty_code,all three hours; no code in body | course |
| GET /api/course?faculty=FOCS | optional faculty; omit term for catalogue | courses with default hours; legacy lecturer/total_students fields are null without term |
| POST /api/tutor | staff_number,faculty_code, user_id OR name | tutor with id,user_id,staff_number,faculty_id,name and timestamps |
| GET /api/tutor/{faculty_code?} | optional faculty path | tutors with names and faculty |
| GET /api/course/eligibility?course=CODE | optional course | courses [{code,name,eligible_tutors:[{tutor_number,name}]}] |
| PUT /api/course/{code}/eligibility | tutor_numbers: full string array | course_code, eligible_tutors |
| POST /api/course/eligibility | course_code,tutor_numbers | append only; same response as course PUT |
| GET /api/tutor/eligibility?tutor=8787 | optional staff number | tutors [{tutor_number,name,eligible_courses:[{code,name}]}] |
| PUT /api/tutor/eligibility | tutor_number,eligible_courses: full string array | tutor {tutor_number,name,eligible_courses} |
| POST /api/tutor/eligibility | tutor_number,eligible_courses: nonempty array | append only; existing data.status success field retained |
| GET /api/term-setup/current | none | current_term |
| POST /api/term-setup/groups | academic_level,term,intake_code,group_count | academic_level,term,cohort {id,intake_code},academic_groups [{id,academic_group}] |
| POST /api/academic-groups/students | academic_group_id,student_numbers | academic_group,term,student_numbers,added_count,total_students |
| POST /api/course/offering | code,term,academic_level: string array,optional offering_code | course {code,name},offering {offering_code,term,academic_level,staff_assigned,classes} |
| GET /api/term-setup?term=202701&programme=RSD | term required, programme optional | term,academic_groups [{id,academic_group,academic_level,intake_code,total_students}],offerings |
| POST /api/course/assign | offering_code,lecturer: staff-number string or null,tutors: string array | offering_id,offering_code,assignments [{class_id,class_code,type,tutor_id,tutor_number,tutor_name,group_ids}] |
| POST /api/class/assign | class_id,tutor_number: string | class_id,tutor_number,updated_class_ids |

POST programme/course/tutor/groups/offering returns 201. Other successful writes return 200. Every response uses the existing envelope: {status:<HTTP code>,success,message,data,meta:{timestamp}}. Legacy staff-controller operations may retain data.status="success"; the authoritative status is the outer HTTP status/success flag.

## Example responses

The following are data-only examples; IDs and names are illustrative. Full serialized course/tutor responses also include timestamps.

Programme creation (201):
```json
{"programme":{"code":"RSD","name":"Degree in Software System Development","faculty":"FOCS","academic_levels":[{"academic_level":"RSD1S1","year":1,"semester":1},{"academic_level":"RSD1S2","year":1,"semester":2},{"academic_level":"RSD1S3","year":1,"semester":3},{"academic_level":"RSD2S1","year":2,"semester":1},{"academic_level":"RSD2S2","year":2,"semester":2},{"academic_level":"RSD2S3","year":2,"semester":3}]}}
```

Course creation (201):
```json
{"course":{"id":51,"code":"BMDS1003","name":"INTRODUCTION TO DATA SCIENCE","faculty_id":1,"lecture_hours":2,"tutorial_hours":1,"practical_hours":2,"faculty":{"id":1,"code":"FOCS","name":"Computing"}}}
```

Term-group creation with one group (201):
```json
{"academic_level":"RSD2S3","term":"202701","cohort":{"id":4,"intake_code":"202601"},"academic_groups":[{"id":11,"academic_group":"RSD2S3G1"}]}
```

Course-side eligibility replacement (200):
```json
{"course_code":"BMDS1003","eligible_tutors":[{"tutor_number":"8787","name":"Example Lecturer"},{"tutor_number":"9001","name":"Example Tutor"}]}
```

Offering creation with one group (201):
```json
{"course":{"code":"BMDS1003","name":"INTRODUCTION TO DATA SCIENCE"},"offering":{"offering_code":"202701-BMDS1003","term":"202701","academic_level":["RSD2S3"],"staff_assigned":false,"classes":[{"class_id":101,"class_code":"BMDS1003-O61-L","class_type":"lecture","hours":2,"sessions_per_week":1,"tutor_number":null,"tutor_name":null,"academic_group_ids":[11]},{"class_id":102,"class_code":"BMDS1003-O61-T-G11","class_type":"tutorial","hours":1,"sessions_per_week":1,"tutor_number":null,"tutor_name":null,"academic_group_ids":[11]},{"class_id":103,"class_code":"BMDS1003-O61-P-G11","class_type":"practical","hours":2,"sessions_per_week":1,"tutor_number":null,"tutor_name":null,"academic_group_ids":[11]}]}}
```

New class codes include offering IDs so separate lecture pools for the same course remain unique. Existing class codes are preserved. Treat codes as opaque display values, not strings to parse.

## Semantics and safety

- Curriculum PUT replaces the complete default list; [] clears it. It never changes existing offering-level links or class-group links. There is no historical curriculum version table; GET programme displays today's default curriculum, while existing offerings retain their prepared course selections.
- Course durations are 0–4 hours in steps of 0.5, at least one positive. New offerings copy defaults into classes, once per week. Updating defaults does not change existing class durations. No tutors, term, academic levels or offerings belong in POST course.
- Programme creation defaults to six levels and never creates cohorts or groups. Existing programmes/levels are preserved; no automatic backfill invents missing levels for older programmes. The old term-bearing POST programme/{code}/academic-level route is removed.
- A term group operation uses an existing level and intake; it creates/reuses a cohort. Duplicate level/intake/term groups return 409. Prepare all intake groups before offerings; adding new groups to a level with an offering in that term returns 409 rather than leaving them out of classes.
- Offering creation requires every selected level's curriculum to contain the course and all selected levels to have groups in that term. It does not edit curriculum. It includes all those levels' term groups across intakes. Multiple levels in one request explicitly share one lecture. Separate lecture pools use separate requests and unique offering_code values. The same course/level/term cannot be prepared twice under another code.
- Eligibility is the same term-independent pivot from both tabs. PUT replaces; POST appends. Empty PUT arrays clear selection. Removal used by any existing class assignment returns 409; reassign first. No automatic eligibility grant or teaching assignment occurs during catalogue or offering creation.
- Lecturer/tutor assignment now accepts staff numbers consistently. Lecturer must be null only when there is no lecture. Tutors: [] selects from eligible tutors automatically when sections exist; otherwise provide the intended pool explicitly. Tutorials and practicals for a group stay together. Manual class assignment affects a section pair, not a lecture, and is not a replacement for confirming the full offering.
- Enrolment is a group membership operation and can create unlinked student profiles. It does not create login credentials. Membership conflicts with another group/intake return 409. Enrol before generation; increasing group sizes after slots exist is blocked. Generation still requires a complete eligible staff assignment and suitable venues.
- Existing timetable weekly/calendar APIs, dated sessions, Zhi Yi replacement writes, venue availability and teammate-owned routes/services remain outside this contract change.

## Verification

```powershell
php vendor/phpunit/phpunit/phpunit tests/Feature/AcademicSetupApiTest.php tests/Unit/GenerateTimetablePipelineTest.php tests/Feature/VenueSwaggerTest.php
```

The isolated SQLite suite covers the new catalogue-to-term workflow, configurable automatic levels, default snapshots and migration preservation, shared lectures, both eligibility directions/removal guards, staff-number assignment, ownership, generation/lock behavior, dated calendars, replacement availability, and separate generation throttling. Obsolete tests for removed combined-creation contracts were replaced with the new contract tests. No application DB migration or seed is run.
