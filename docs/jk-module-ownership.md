<!-- Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable -->

# JK module ownership and refactor verification

The files listed below are the identified JK implementation files annotated with the author header. Existing migrations changed only by comments; no migrations or seeds were run against the application database.

## Changes

- DatedTimetableContext adapts actual session bookings to the shared timetable validators. Cancelled/unrelated-date sessions are excluded, replacement venue overrides are respected, and actual durations are clipped to the candidate date for daily limits.
- ReplacementTimetablePipeline adds date, holiday and venue-closure checks to the same class/tutor/venue/clash/lecture/break/hour components used by generation. Candidate, submission and approval paths retain their existing service entry point and transaction locks.
- App\Support\AcademicCode owns JK level/group display formatting, including controllers, offering setup, generation and the legacy timetable views. Output formats remain RSD2S3 and RSD2S3G5. Cohort database identities remain separate.
- JK bearer authentication reads the current active database user and canonical UserRole values. admin-only middleware checks admin. A JWT role claim does not override the database; legacy faculty_admin is not silently granted admin privileges.

## Scope boundaries

api.php was left byte-for-byte unchanged, including the teammate section above the JK marker. The JK block already has an author comment. Teammate routes, AuthenticateAttendChainApi, EnsureAttendChainRole, CompositeUserAccessGateway, teammate policies/services/seeders and shared account models/enums were not edited. Their cross-module faculty_admin convention is not globally migrated by this JK-only change.

Shared User/Admin/Log models, core framework files, shared account migrations, DatabaseSeeder and teammate module migrations/seeders were not given JK ownership headers. Ownership of a shared entity is not inferred just because JK calls it.

## Checks

- 32 focused tests, 362 assertions passed in in-memory SQLite.
- Tests include actual replacement dates, cancellations, venue overrides, real durations, cross-midnight clipping, holidays, closures, formatting and canonical admin JWT/opaque-token authorization.
- 101 PHP files passed syntax checks; both JK Blade views compiled and passed PHP syntax checks; the staffing JavaScript passed node --check.
- Hash checks verified all 155 protected files remained unchanged.

## Annotated JK files

- `app/Exceptions/TimetableGenerationException.php`
- `app/Http/Controllers/AcademicSetupController.php`
- `app/Http/Controllers/CatalogController.php`
- `app/Http/Controllers/ClassReplacementController.php`
- `app/Http/Controllers/CourseStaffController.php`
- `app/Http/Controllers/CourseStaffViewController.php`
- `app/Http/Controllers/DeleteTimetableDraftController.php`
- `app/Http/Controllers/DevLoginController.php`
- `app/Http/Controllers/GenerateTimetableController.php`
- `app/Http/Controllers/GoogleLoginController.php`
- `app/Http/Controllers/StudentGroupController.php`
- `app/Http/Controllers/TimetableApiController.php`
- `app/Http/Controllers/TimetableViewController.php`
- `app/Http/Controllers/VenueController.php`
- `app/Http/Middleware/ApiEnvelope.php`
- `app/Http/Middleware/AuthenticateApiUser.php`
- `app/Http/Middleware/RequireApiAdmin.php`
- `app/Http/Middleware/RequireApiTeachingStaff.php`
- `app/Models/AcademicGroup.php`
- `app/Models/AcademicHoliday.php`
- `app/Models/AcademicLevel.php`
- `app/Models/AcademicLevelCourse.php`
- `app/Models/AcademicTerm.php`
- `app/Models/ClassGroup.php`
- `app/Models/ClassSession.php`
- `app/Models/ClassSessionRequest.php`
- `app/Models/Cohort.php`
- `app/Models/Course.php`
- `app/Models/CourseOffering.php`
- `app/Models/CourseOfferingLevel.php`
- `app/Models/Faculty.php`
- `app/Models/Programme.php`
- `app/Models/Student.php`
- `app/Models/StudentGroup.php`
- `app/Models/TeachingClass.php`
- `app/Models/Timetable.php`
- `app/Models/TimetableSlot.php`
- `app/Models/Tutor.php`
- `app/Models/TutorAvailability.php`
- `app/Models/TutorPreference.php`
- `app/Models/Venue.php`
- `app/Models/VenueUnavailability.php`
- `app/Patterns/Chain/Pipelines/GenerateTimetablePipeline.php`
- `app/Patterns/Chain/Pipelines/ReplacementTimetablePipeline.php`
- `app/Services/ApiJwt.php`
- `app/Services/ClassReplacementService.php`
- `app/Services/ClassSessionMaterializer.php`
- `app/Services/GoogleIdentity.php`
- `app/Services/ReplacementConflictService.php`
- `app/Services/Timetable/AbstractTimetableConstraint.php`
- `app/Services/Timetable/Constraints/ClassValidation.php`
- `app/Services/Timetable/Constraints/DailyHoursValidation.php`
- `app/Services/Timetable/Constraints/GroupScheduleValidation.php`
- `app/Services/Timetable/Constraints/HolidayValidation.php`
- `app/Services/Timetable/Constraints/LectureLimitValidation.php`
- `app/Services/Timetable/Constraints/MandatoryBreakValidation.php`
- `app/Services/Timetable/Constraints/ReplacementDateValidation.php`
- `app/Services/Timetable/Constraints/TutorValidation.php`
- `app/Services/Timetable/Constraints/VenueClosureValidation.php`
- `app/Services/Timetable/Constraints/VenueValidation.php`
- `app/Services/Timetable/CourseOfferingSetup.php`
- `app/Services/Timetable/CourseStaffAssignment.php`
- `app/Services/Timetable/DatedTimetableContext.php`
- `app/Services/Timetable/TimetableContext.php`
- `app/Services/Timetable/TimetableGenerator.php`
- `app/Support/AcademicCode.php`
- `config/timetable.php`
- `database/migrations/2026_11_12_000001_create_faculties_table.php`
- `database/migrations/2026_11_12_000002_create_programmes_table.php`
- `database/migrations/2026_11_12_000003_create_cohorts_table.php`
- `database/migrations/2026_11_12_000004_create_academic_levels_table.php`
- `database/migrations/2026_11_12_000005_create_academic_terms_table.php`
- `database/migrations/2026_11_12_000006_create_academic_groups_table.php`
- `database/migrations/2026_11_12_000007_create_students_table.php`
- `database/migrations/2026_11_12_000008_create_student_group_table.php`
- `database/migrations/2026_11_12_000009_create_courses_table.php`
- `database/migrations/2026_11_12_000010_create_academic_level_courses_table.php`
- `database/migrations/2026_11_12_000011_create_course_offerings_table.php`
- `database/migrations/2026_11_12_000012_create_course_offering_levels_table.php`
- `database/migrations/2026_11_12_000013_create_teachers_table.php`
- `database/migrations/2026_11_12_000014_create_venues_table.php`
- `database/migrations/2026_11_12_000015_create_classes_table.php`
- `database/migrations/2026_11_12_000016_create_class_groups_table.php`
- `database/migrations/2026_11_12_000017_create_teacher_availabilities_table.php`
- `database/migrations/2026_11_12_000018_create_venue_unavailabilities_table.php`
- `database/migrations/2026_11_12_000019_create_timetables_table.php`
- `database/migrations/2026_11_12_000020_create_timetable_slots_table.php`
- `database/migrations/2026_11_12_000021_create_class_sessions_table.php`
- `database/migrations/2026_11_12_000022_create_teacher_preferences_table.php`
- `database/migrations/2026_11_12_000023_add_course_teacher_eligibility.php`
- `database/migrations/2026_11_13_000024_remove_faculty_id_from_venues.php`
- `database/migrations/2026_11_13_000027_rename_teacher_schema_to_tutor.php`
- `database/migrations/2026_11_14_000031_add_class_session_replacements.php`
- `database/migrations/2026_11_14_000032_add_faculty_to_courses.php`
- `database/seeders/Session202701Seeder.php`
- `database/seeders/Session202701StudentsSeeder.php`
- `database/seeders/Session202701VenuesSeeder.php`
- `database/seeders/TeacherAvailabilitySeeder.php`
- `docs/academic-setup-api.md`
- `docs/timetable-validation-chain.md`
- `public/js/course-staffing.js`
- `resources/views/timetable/index.blade.php`
- `resources/views/timetable/staffing.blade.php`
- `tests/Feature/AcademicSetupApiTest.php`
- `tests/Feature/TimetableGenerationTest.php`
- `tests/Unit/GenerateTimetablePipelineTest.php`
