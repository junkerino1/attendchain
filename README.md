# AttendChain

**AttendChain** is a smart attendance tracking and academic scheduling platform developed for Tunku Abdul Rahman University of Management and Technology (TAR UMT) under **BMIT3173 Integrative Programming**. It unifies course and timetable management, proxy-resistant attendance recording, leave and class-replacement workflows, academic analytics, parent monitoring and notifications, blockchain-linked audit logging with AI summaries, and user/account management behind a Laravel 12 REST API and React portal.

**Live Portal:** [https://attendchain.samsam123.name.my](https://attendchain.samsam123.name.my)

---

## Group Members & Assigned Modules

| Module | Assigned Module | Group Member | Student ID |
| :--- | :--- | :--- | :--- |
| **Module 1** | Course & Timetable Management | Ooi Jun Kang | `2509855` |
| **Module 2** | Attendance Recording & Verification | Lim Shereen | `2509846` |
| **Module 3** | Leave Application & Quota Management | Chen Zhi Yi | `2509817` |
| **Module 4** | Academic Analytics | Chaw Chun Jia | `2509815` |
| **Module 5** | Parent Portal & Notification Management | Chaw Chun Jia | `2509815` |
| **Module 6** | Blockchain Audit, Logging & AI Management | Leong Kai Sheng | `2509840` |
| **Module 7** | User Module | Leong Kai Sheng | `2509840` |

---

## Tech Stack & Architecture

- **Backend:** PHP 8.2+, Laravel 12 (`laravel/framework ^12.0`), Firebase PHP-JWT (`firebase/php-jwt`), AWS S3 storage (`aws/aws-sdk-php`, `league/flysystem-aws-s3-v3`)
- **Database:** MySQL 8 (shared deployment) / SQLite (local development & testing)
- **Frontend:** Decoupled React + TypeScript + Vite portal communicating with Laravel via authenticated JSON REST APIs (`ApiEnvelope` response standard)
- **API Docs:** Built-in Swagger UI & OpenAPI JSON specification

---

## Module Summaries

### Module 1 — Course & Timetable Management (`Ooi Jun Kang`)
- Manages faculties, programmes, academic levels, courses, academic terms, venues (capacity, access rules, GPS geofence coordinates, and closures), tutor course eligibility, and weekly tutor availability/preferences.
- Balances students into academic groups (`StudentGroup`), assigns eligible lecturers and tutors to classes (`TeachingClass`), and runs automated backtracking timetable generation (`Monday–Saturday`, `08:00–20:00`) backed by a **Chain of Responsibility** constraint pipeline (`ClassValidation`, `TutorValidation`, `VenueValidation`, `GroupScheduleValidation`, `LectureLimitValidation`, `MandatoryBreakValidation`, `DailyHoursValidation`).
- Supports draft slot locking/unlocking, draft cleanup, timetable activation into dated `ClassSession` occurrences, role-scoped weekly/calendar views, and exposes read-only replacement venue/time availability (`GET /api/venues/available`) while consuming Module 2 attendance records.

### Module 2 — Attendance Recording & Verification (`Lim Shereen`)
- Manages attendance window lifecycles (`not_opened` → `open` → `closed` / `finalized`), `malaysia_wall_clock` time resolution, and frozen eligible rosters (`routes/attendance.php`).
- Enforces rotating 30-second HS256 JWT QR check-ins, mobile-only device checks, and silent anti-proxy telemetry flagging (`duplicate_ip`, `outside_geofence`, `location_missing`) visible only to staff.
- Supports tutor manual marking, versioned corrections, check-in cancellation (with peer `duplicate_ip` recomputation), single/bulk verification (`pending` → `verified`), automatic end-of-window absences, leave reconciliation (`excused`), official reportable summary rules, and full change history (`attendance_record_changes`).

### Module 3 — Leave Application & Quota Management (`Chen Zhi Yi`)
- Handles student leave applications, quota policy enforcement, and server-stored supporting document uploads/retrieval.
- Manages tutor class-replacement requests, faculty-admin review/approval workflows with transactional locking, replacement session provisioning, and post-commit attendance leave synchronization.

### Module 4 — Academic Analytics (`Chaw Chun Jia`)
- Delivers admin, tutor-scoped, and personal student attendance reporting across classes, students, and tutors using verified official attendance metrics (`present + late + excused` turn-up calculation and threshold-based low-attendance risk evaluation).
- Tracks leave and replacement trends and supports CSV report exports.

### Module 5 — Parent Portal & Notification Management (`Chaw Chun Jia`)
- Enables linked parents to monitor their child's attendance records, official summary, active weekly timetable, leave requests, and alerts.
- Dispatches automated notifications for low attendance (with cooldown), Google sign-in alerts, group enrolment, and leave/replacement status changes.

### Module 6 — Blockchain Audit, Logging & AI Management (`Leong Kai Sheng`)
- Records tamper-evident audit trails with event IDs, actor metadata, before/after state snapshots, hash chaining, and local ledger verification.
- Protects audit log listing, detail inspection, CSV/JSON export, and integrity verification endpoints behind faculty-admin permissions, and provides on-demand AI log summarization (Gemini with rule-based fallback).

### Module 7 — User Module (`Leong Kai Sheng`)
- Manages four-role account provisioning (`admin`, `tutor`, `student`, `parent`), account status control, profile management, Google OAuth sign-in, JWT/opaque bearer token resolution, and expiring single-use parent-link invitation codes with revocation support.

---

## Local Setup & Running

### 1. Prerequisites
- **PHP** 8.2+ and **Composer**
- **MySQL 8** (or SQLite for local testing)
- **Node.js** 22+ (for the separate React portal)

### 2. Backend Installation
```powershell
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

Generate separate signing secrets in `.env` (`API_JWT_SECRET`, `ATTENDANCE_QR_JWT_SECRET`, and `ATTENDCHAIN_INTERNAL_API_TOKEN`):
```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Set `APP_URL=http://127.0.0.1:8000` (must match across QR issuance/validation), configure your database connection (`DB_CONNECTION=mysql` or `sqlite`), then run migrations and seeders:
```powershell
php artisan migrate
php artisan db:seed --class=AttendChainModule4And5Seeder
php artisan db:seed --class=AttendChainModule3Seeder
php artisan db:seed --class=AttendChainModule6And7Seeder
php artisan db:seed --class=Session202701Seeder
php artisan serve --host=127.0.0.1 --port=8000
```

### 3. API Documentation & Tests
- **Swagger UI (local):** `http://127.0.0.1:8000/swagger`
- **OpenAPI JSON (local):** `http://127.0.0.1:8000/swagger/swagger.json`
- **Run test suite:**
  ```powershell
  php artisan test
  ```

---

## Documentation Guides

- [Portal Integration Guide](docs/portal-integration.md) — Frontend/backend wiring, seeded test accounts, CORS, and deployment notes

