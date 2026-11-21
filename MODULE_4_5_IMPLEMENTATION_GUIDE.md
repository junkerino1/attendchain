# Modules 4 and 5: current integration guide

Status: 21 November 2026. This guide replaces historical notes that described older schemas, demo tokens and integration behavior. The routes and source code remain the authoritative reference.

## What is available

- Module 4 exposes analytics reports, CSV export and alert policies. Faculty administrators can trigger low-attendance notifications manually (`POST /api/analytics/low-attendance/notify`) or run the scheduled Artisan command (`php artisan attendchain:check-low-attendance`, scheduled daily at `08:00` in `routes/console.php`). Tutor analytics is scoped to assigned classes; tutor leave aggregates are unavailable until they can be safely scoped.
- Module 5 provides a parent overview for linked students (`GET /api/parent/students`, `GET /api/parent/students/{student}/overview`) and notification inbox operations (`GET /api/notifications`, `PATCH /api/notifications/{notification}/read`, `POST /api/notifications/read-all`, `POST /api/notifications/dispatch`, `POST /api/notifications/{notification}/retry`). `NotificationDispatchService` also exposes `dispatchLoginAlert()` and `dispatchEnrollmentAlert()` alongside `dispatchLowAttendanceAlert()`. The separate frontend marks parent invitations, link status and direct parent contact as unavailable until Module 7 / messaging endpoints exist.
- Real attendance alerts depend on a configured, verified Module 2 attendance source (`ATTENDCHAIN_MODULE2_HTTP_ENABLED=true`). Demo fixtures are not live attendance data, and low-attendance alert triggering safely skips/blocks unless `module2_api` attendance is active.
- Mail delivery depends on the configured Laravel mailer and provider (`MAIL_MAILER` / `ATTENDCHAIN_MAIL_MAILER`). Fake mail tests do not establish that a real message was delivered over AWS SES.

## API overview

All paths below use the `/api` prefix. See `routes/api.php` for the full routes and middleware, controllers for validation and response shapes, and policies for authorization.

| Area | Endpoints | Access |
| --- | --- | --- |
| Analytics | `GET /analytics/overview`, `/filters`, `/turn-up-rates`, `/low-attendance`, `/leave-replacement-trends`, `/export`, `/policies` | Faculty admin or scoped tutor |
| Policies and alerts | `PUT /analytics/policies`; `POST /analytics/low-attendance/notify` | Faculty admin |
| Parent overview | `GET /parent/students`; `GET /parent/students/{student}/overview` | Parent, subject to link authorization |
| Inbox | `GET /notifications`; `POST /notifications/read-all`; `PATCH /notifications/{notification}/read` | Authenticated user, subject to ownership checks |
| Dispatch and retry | `POST /notifications/dispatch`; `POST /notifications/{notification}/retry` | See route middleware and policies for permitted roles |

## Code to inspect for assignment evidence

- Strategy: `app/Contracts/Analytics/AnalyticsReportStrategy.php`, `app/Services/Analytics/AnalyticsContext.php`, and `app/Services/Analytics/Strategies/`.
- Observer: `app/Contracts/Notifications/AcademicEventSubjectInterface.php`, `AcademicEventObserverInterface.php`, and `app/Observers/`.
- Security: `routes/api.php`, authentication (`AuthenticateAttendChainApi`) and role (`EnsureAttendChainRole`) middleware, `AnalyticsPolicy`, `ParentStudentPolicy`, `NotificationPolicy`, `NotificationSanitizer`, and request validation. Verify each claimed control with controlled data.
- SQL Script: `database/sql/module4_5_schema_and_seed.sql` (DDL + idempotent seed script for `parent_student`, `analytics_alert_policies`, `notifications`, and `low_attendance_alert_logs`).
- Tests: `tests/Feature/Module4AnalyticsApiTest.php`, `Module5ParentPortalAndNotificationsApiTest.php`, `Module45IntegrationSafetyTest.php`, `SwaggerDocumentationTest.php`, and `tests/Unit/AnalyticsStrategyAndSanitizerTest.php`.

## Verification status and limits

- On 21 November 2026, all 24 Module 4/5 & Swagger tests (341 assertions) passed under SQLite with fake HTTP and fake mail, and `php artisan attendchain:check-low-attendance` verified cleanly.
- `AttendChainModule4And5Seeder` has been seeded into the configured MySQL database (`users`, `students`, `parent_student`, `analytics_alert_policies`), while real AWS SES email delivery, live Module 2 integration, live Module 1/7 hookups for login/enrolment alerts, and full group SQL export remain pending team integration and live credentials.
