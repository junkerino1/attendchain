# Frontend agent handoff: academic catalogue and term setup

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

## Task for the frontend agent

Refactor the admin setup UI to use the implemented catalogue/term API separation below. Keep three reusable catalogue tabs: Programme | Course | Tutor. Put Term Setup in the timetable section as a separate preparation screen. Do not place a term selector in programme/course/tutor creation forms. Follow `catalogue-term-api.md` and `catalogue-term-postman.http` for the current backend contracts; older examples and shared Swagger entries may still describe the previous flow. No frontend files were edited by the backend task.

## Shared client behavior

- Attach the admin bearer token. Send Accept: application/json and Content-Type: application/json for JSON bodies. Use envelope.success/message/data; field validation is under data.errors. Never treat the legacy nested data.status as the HTTP status.
- Use staff numbers as strings (e.g. "8787") in eligibility and teaching assignment. Use returned numeric group IDs for enrolment and class IDs for manual reassignment. Treat display codes as opaque strings. Never derive group IDs or class IDs by parsing codes.
- Fetch GET /api/faculty for faculty dropdowns. Catalogue reads require authentication; new management actions require admin. On 401 trigger the existing login flow; on 403 show access denied. Display 422 field errors. Show 409 conflicts without overwriting or silently retrying. Respect Retry-After on 429 and disable double submissions while pending.
- Refresh dependent reads after a successful change. Eligibility changes from either tab must refresh/invalidate both course and tutor eligibility queries because they edit the same relationship.

## Programme tab

1. Load GET /api/programme?faculty={faculty_code} (faculty optional), read data.programmes.
2. Create modal: code, name, faculty_code, years (default 2), semesters_per_year (default 3). POST /api/programme. No term, intake, group count or courses in this request.
3. Creation response: data.programme.academic_levels. A default RSD programme has RSD1S1 through RSD2S3. Do not make six separate level-creation calls. Existing programme rows may have older/manual structures; render the levels returned by the server.
4. Programme detail lists its levels. Each level opens a course multiselect: GET /api/academic-level/{level}/courses and GET /api/course?faculty={code} for options (allow other faculties if cross-faculty courses are permitted by your UX).
5. Save the complete curriculum using PUT /api/academic-level/{level}/courses with {"course_codes":["BMDS1003"]}. [] means clear all. Read data.course_codes from the save response. This changes the reusable default curriculum only; existing term offerings are preserved.

GET programme retains existing cohorts/groups/offerings metadata for compatibility. Do not confuse that metadata with objects created by the programme form.

## Course tab

1. Load GET /api/course?faculty={code}; omit term for the catalogue screen. Read data.courses. Default lecture_hours/tutorial_hours/practical_hours are course attributes. Legacy records may have null defaults and must be edited before preparing an offering.
2. Create modal: code, name, faculty_code, lecture_hours, tutorial_hours, practical_hours. POST /api/course. Hours: numeric, min 0, max 4, step 0.5; at least one must be positive. Values mean duration once per week, not number of meetings.
3. Remove the nested offering object, term, academic levels, lecturer and tutor assignments from course creation. The response is data.course, not data.offering. Course creation produces no classes or offerings.
4. Edit defaults using PUT /api/course/{code}, with name, faculty_code and all three hour values. Do not send code in the body. Explain that saved defaults affect future offerings; prepared classes keep their existing durations.
5. Eligible tutors panel: GET /api/course/eligibility?course={code}; read data.courses[0].eligible_tutors. Options come from GET /api/tutor or /api/tutor/{faculty_code}. Checkbox values are staff_number strings.
6. Save the entire eligible tutor selection using PUT /api/course/{code}/eligibility with {"tutor_numbers":["8787","9001"]}. [] clears it if unused. Response: data.course_code and data.eligible_tutors. POST /api/course/eligibility with course_code/tutor_numbers is append-only if needed; use PUT for checkbox editing.

## Tutor tab

1. Load GET /api/tutor (optional faculty path). Render returned names, staff_number and faculty.
2. Create: POST /api/tutor with staff_number,faculty_code and either an existing tutor user_id or name. No term. Name-only provisioning makes a pending placeholder profile, not an active Google account; retain the existing separate account onboarding process.
3. Eligible courses panel: GET /api/tutor/eligibility?tutor={staff_number}; read data.tutors[0].eligible_courses. Course checkbox values are course.code strings.
4. Save the entire selection using PUT /api/tutor/eligibility with {"tutor_number":"9001","eligible_courses":["BMDS1003"]}. [] clears if unused. Response is data.tutor. Existing POST /api/tutor/eligibility remains append-only with a nonempty array.
5. If removal returns 409, show the backend message: a class still uses that eligibility and must first be reassigned. Do not present eligibility as an actual term teaching assignment.

## Term Setup screen (timetable section)

1. Fetch GET /api/term-setup/current; initialize the selector using data.current_term. Populate choices through GET /api/term-code. Never hard-code 202701 in request builders. Every term-specific write must send the selected term explicitly.
2. Select programme and a returned academic level. Select/type intake_code and group_count. POST /api/term-setup/groups with academic_level,term,intake_code,group_count. It creates/reuses a cohort and returns data.academic_groups with numeric IDs. Prepare all intake groups before creating offerings; the server refuses later group additions to already-prepared level/term offerings.
3. Enrol students: POST /api/academic-groups/students with academic_group_id and student_numbers. Use IDs from term-group creation or GET /api/term-setup?term={term}&programme={programme}. Render both intake_code and group code when multiple intakes could have the same display code. Membership is one group per student per term; it does not create login accounts.
4. Read each level's current curriculum. Let the admin prepare an offering for each course using POST /api/course/offering with code,term,academic_level:[...]. Do not send hours or staff: the server snapshots course defaults and creates unassigned classes. When offering multiple courses, send one request per course and display each result; this is not an atomic bulk endpoint.
5. Shared lectures are explicit. Selecting ["RSD2S3","RIS2S3"] in ONE offering creates one shared lecture for both levels' term groups. Separate requests create separate lecture pools and need distinct offering_code values when the default term-course code is already used. The course must belong to every selected level's curriculum. Duplicate course/level/term coverage returns 409. Tutorials/practicals remain individual-group classes.
6. Staffing: load GET /api/course/tutor?code={course}&term={term} and GET /api/course/eligibility?course={course}. Choose an eligible lecturer and tutor pool. POST /api/course/assign with {"offering_code":"202701-BMDS1003","lecturer":"8787","tutors":["9001"]}. Lecturer is a staff-number string or null if there is no lecture. Empty tutors selects an automatic eligible pool; send an explicit list when the admin chose tutors. The server distributes group pairs and sets staff_assigned.
7. Optional group override: POST /api/class/assign with class_id and tutor_number. It updates matching tutorial/practical sections together. Use the returned updated_class_ids to refresh both blocks; it cannot assign a lecture or confirm an otherwise unconfirmed offering.
8. Refresh GET /api/term-setup?term={term}&programme={programme}. It returns groups/counts and offerings with frozen class hours, staff assignments and group IDs. Disable generation until the relevant offerings are staffed, while still relying on backend validation as authoritative. Ensure venues/tutor availability are configured through existing screens. Enrol students before generating; changing group sizes after slots exist is blocked.
9. Keep existing generation, draft lock/unlock, weekly/calendar views and replacement screens. Do not recreate or cancel class_sessions while editing catalogue data.

## Breaking changes checklist

- [ ] POST programme now automatically creates levels; remove POST programme/{code}/academic-level.
- [ ] Course creation is flat and term-independent; no nested offering.
- [ ] Move course-to-level selection into curriculum PUT, not course creation or group creation.
- [ ] Offerings now use catalogue durations and are unassigned; remove hours/staff from offering requests.
- [ ] Replace POST /programme/students with POST /academic-groups/students.
- [ ] /course/assign lecturer/tutors values are staff-number strings, not tutor database IDs.
- [ ] /class/assign now uses tutor_number instead of tutor_id.
- [ ] Full eligibility selection saves use PUT; POST still appends.
- [ ] Class codes include offering IDs for newly created classes; never parse their format.
- [ ] Use data.programme.academic_levels after programme creation; data.course after course creation; data.offering only after offering preparation.
- [ ] Read the configured current term instead of binding catalogue forms to it.

## Acceptance checks for the frontend agent

Create a programme and confirm six levels appear without selecting a term. Create a course and confirm no offering/classes appear yet. Assign it to RSD2S3. Set tutor eligibility from one tab and verify it appears in the other. Prepare groups and enrol students in 202701. Prepare an unassigned offering, assign eligible staff using staff numbers, and confirm paired tutorial/practical assignments. Change course default hours and confirm the existing offering still shows its original hours. Verify unauthorized actions and conflicts produce visible errors without duplicate writes. Finally generate and review the timetable using the existing weekly/calendar flow.


## Automatic allocation update

Use POST /api/academic-groups/distribute for pasted-student allocation using the existing schema. See student-distribution-api.md. It creates/rebalances academic groups and memberships only. No schema migration, automatic course/offering creation or timetable invalidation is part of this operation. Review existing offering coverage and schedules separately after allocation.
