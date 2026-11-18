<!-- Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable -->

# Programme and course setup API

All writes require an admin bearer token and JSON request body. Responses retain the existing `status`, `success`, `message`, `data`, `meta.timestamp` envelope. No new migration is required.

## 1. Create the programme only

`POST /api/programme`

```json
{
  "code": "RSD",
  "name": "Degree in Software System Development",
  "faculty_code": "FOCS"
}
```

Returns 201, `Programme created successfully.` Example `data`:

```json
{
  "programme": {"code": "RSD", "name": "Degree in Software System Development", "faculty": "FOCS"}
}
```

No cohort, academic level, groups or curriculum are created. Programme code must be unique and faculty must exist.

## 2. Add an academic level, intake and term groups

`POST /api/programme/RSD/academic-level`

```json
{
  "year": 2,
  "semester": 2,
  "term": "202701",
  "intake_code": "202601",
  "group_count": 5,
  "course_codes": ["BMCS2063", "BMSE2163"]
}
```

Returns 201, `Academic level and groups created successfully.` `data` includes programme, cohort ID/intake_code, academic_level (`RSD2S2`), year, semester, term, academic_groups (IDs and display codes), and compulsory_courses.

- Programme and term must exist. Existing intake cohorts are reused within this programme. Cohort intake is separate from teaching term.
- Year/semester: 1–10; group_count: 1–100. Course codes must exist and must not repeat.
- `course_codes` is optional. Omit it or use `[]` to create a new level before creating its new courses. Course creation then adds curriculum links automatically.
- When reusing a level for another term/intake, omitting course_codes retains its curriculum. Explicitly supplying a different compulsory curriculum returns 409.
- Existing groups for the same level/intake/term return 409. Other levels, classes and student memberships remain unchanged.

## 3. Create a course with its required staffed offering

`POST /api/course`

```json
{
  "code": "BMDS1003",
  "name": "INTRODUCTION TO DATA SCIENCE",
  "faculty_code": "FOCS",
  "offering": {
    "term": "202701",
    "academic_level": ["RSD2S3", "RIS2S3"],
    "lecture_hours": 2,
    "tutorial_hours": 1,
    "practical_hours": 2,
    "lecturer": "8787",
    "tutors": ["8787", "9001", "9002"]
  }
}
```

The offering is required; catalogue-only creation is no longer supported. `academic_level` is a list of complete, quoted codes, replacing academic_group_ids in creation requests.

Creation resolves **all groups across all intakes** at the selected levels in the **selected term only**. Each level must exist and have groups in that term; otherwise the entire request returns 422.

In one transaction, it creates the course, staff eligibility, offering and compulsory level links, then creates one shared lecture and separate tutorial/practical classes per group. It automatically runs `CourseStaffAssignment::assign`, the same service behind `POST /api/course/assign`, before returning. No second HTTP request is needed.

With five groups per level, this example creates 21 classes: one shared lecture, ten tutorials and ten practicals. Tutorial/practical group pairs are distributed 4/3/3 across the tutors. A lecturer can also appear in the tutor pool.

Returns 201, `Course created successfully.` `data.course` retains its existing model fields. Example `data.offering` (class array abbreviated):

```json
{
  "offering_code": "202701-BMDS1003",
  "term": "202701",
  "academic_level": ["RIS2S3", "RSD2S3"],
  "staff_assigned": true,
  "classes": [
    {
      "class_id": 501,
      "class_code": "BMDS1003-L01",
      "class_type": "lecture",
      "hours": 2,
      "sessions_per_week": 1,
      "tutor_number": "8787",
      "tutor_name": "Jane Lecturer",
      "academic_group_ids": [101, 102, 103, 104, 105, 106, 107, 108, 109, 110]
    }
  ]
}
```

The real response includes every class. Group IDs remain in class responses for subsequent operations.

- Lecturer/tutors are existing **staff-number strings**, not database IDs. Explicitly selected staff receive eligibility for the new course.
- Hours mean one meeting per week, from 0 to 4 in 0.5-hour increments. Zero disables a component; at least one component must be enabled.
- Enabled lectures require a lecturer; otherwise send `lecturer: null`.
- Enabled tutorials/practicals require tutors, up to the resolved group count. If both are disabled, send `tutors: []`.
- Each group's tutorial/practical stays with the same tutor. Shared lectures can span levels/programmes; tutorial/practical classes each have exactly one group.
- Invalid setup rolls back course, offering, eligibility, curriculum links and classes together.
- Timetable generation and activation still create slots and dated sessions respectively.

## 4. Another offering for an existing course

`POST /api/course/offering` uses the same academic-level selection:

```json
{
  "code": "BMCS2003",
  "term": "202701",
  "offering_code": "202701-BMCS2003-RSD-RIS",
  "academic_level": ["RSD2S3", "RIS2S3"],
  "lecture_hours": 2,
  "tutorial_hours": 1,
  "practical_hours": 2,
  "lecturer": "8787",
  "tutors": ["8787", "9001", "9002"]
}
```

Returns 201 with course and offering data using the same offering structure above. Existing courses require staff to be eligible already. Offering code defaults to term-courseCode; duplicate codes return 409. A different code creates a separate offering, not an extension of an existing shared lecture.

## 5. Student group assignment

`POST /api/programme/students`

```json
{
  "academic_group_id": 101,
  "student_numbers": ["2700001", "2700002"]
}
```

Returns 200 with academic_group, term, student_numbers, added_count and total_students. New numbers create unlinked student profiles, not login accounts. Existing students must belong to the same cohort. A student can have only one group per term; repeated identical assignments are safe.

Students take the group's compulsory classes. Individual elective/repeat enrolment remains future work. Adding students or new course offerings to already scheduled groups returns 409 to protect venue capacity and timetable completeness.

## Supporting endpoints

| Endpoint | Purpose |
|---|---|
| `GET /api/faculty` | Faculty dropdown |
| `GET /api/programme?faculty=FOCS` | Programme hierarchy; faculty filter optional |
| `GET /api/academic-groups?term=202701&faculty=FOCS` | Group choices |
| `GET /api/course?term=202701&faculty=FOCS` | Courses, selected-term lecturer/student totals |
| `GET /api/tutor` or `/api/tutor/FOCS` | Tutors with database IDs and staff numbers |
| `GET /api/tutor/eligibility?tutor=8787` | Eligible courses; tutor filter optional |
| `GET /api/course/eligibility?course=BMDS1003` | Eligible tutors; course filter optional |
| `POST /api/tutor/eligibility` | Append using tutor_number and eligible_courses |
| `GET /api/course/tutor?code=BMDS1003&term=202701` | Current class staff assignments |
| `POST /api/course/assign` | Redistribute an existing offering |
| `POST /api/class/assign` | Manually assign a group's tutorial/practical bundle |

The existing course reassignment endpoint still accepts **database tutor IDs**:

```json
{
  "offering_code": "202701-BMDS1003",
  "lecturer": 7,
  "tutors": [7, 8, 9]
}
```

Manual class assignment uses class_id and tutor_id. Staffing changes affecting existing timetable slots remain blocked. Catalogue reads require authentication; group, eligibility and staffing management require admin access.

## Verification

```powershell
php vendor/phpunit/phpunit/phpunit tests/Feature/AcademicSetupApiTest.php
```

The focused suite uses core migrations in in-memory SQLite, covering separate programme/level creation, required offerings, level validation/resolution, term isolation, shared lectures, balanced staffing, matched tutorial/practical tutors, rollback, student counts, schedule protection and authorization. The full repository suite still references a missing Tests\TestCase; run this file directly to avoid that unrelated discovery failure.
