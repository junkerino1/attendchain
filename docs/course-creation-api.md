# Course creation without staff assignment

Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable

This contract replaces the earlier staff-included `POST /api/course` examples. Creating a course now creates its offering and weekly classes without assigning a lecturer, tutors or eligibility. The existing `POST /api/course/offering` workflow for existing courses is unchanged.

Apply the migration before using the new creation flow:

```powershell
php artisan migrate --path=database/migrations/2026_12_09_000001_allow_unassigned_class_tutors.php
```

The migration makes `classes.tutor_id` nullable while preserving its foreign key and existing assignments. Rollback refuses while any class is unassigned; it does not delete classes or invent assignments. No application database migration is run by the implementation task.

```http
POST /api/course
Authorization: Bearer <admin-token>
Accept: application/json
Content-Type: application/json
```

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
    "practical_hours": 2
  }
}
```

The existing 201 response envelope remains. `data.offering.staff_assigned` is false. Every class has null `tutor_number` and `tutor_name`; class IDs, codes, hours, weekly meeting counts and group IDs remain available. One lecture is shared across all selected term groups; tutorials and practicals remain group-specific. Positive hours are once weekly, 0–4 in half-hour increments, with at least one nonzero component. `offering_code` remains optional and defaults to `term-course`. Faculty, term, levels and term groups must already exist. Existing timetable/group protection and rollback validation remain.

Omit `offering.lecturer` and `offering.tutors`; nonempty values are rejected with 422. There is no implicit eligibility grant. Later, use `POST /api/tutor/eligibility` with tutor_number and eligible_courses, then `POST /api/course/assign` with offering_code and lecturer/tutors. The current assignment endpoint expects numeric tutor database IDs for lecturer/tutors, while eligibility uses staff numbers. Generation continues to reject an offering without complete, eligible teaching assignments.

Tests in AcademicSetupApiTest verify unassigned creation, FK preservation, guarded rollback, preservation of assigned tutor IDs through rollback/reapply, explicit eligibility/assignment, generation rejection before staffing and the existing fully staffed offering flow.
