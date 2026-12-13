# AttendChain

**AttendChain** is a smart attendance tracking and academic scheduling backend developed for **Tunku Abdul Rahman University of Management and Technology (TAR UMT)** under **BMIT3173 Integrative Programming**. Built on **Laravel 12**, it provides a unified JSON REST API covering course and timetable management, proxy-resistant attendance recording, leave and class-replacement workflows, academic analytics, parent monitoring and notifications, tamper-evident blockchain audit logging with AI forensics, and multi-role user management. It pairs with a decoupled React + TypeScript + Vite web portal.

- **Live Portal:** [https://attendchain.samsam123.name.my](https://attendchain.samsam123.name.my)
- **Local API Swagger UI:** `http://127.0.0.1:8000/swagger`
- **Local OpenAPI JSON:** `http://127.0.0.1:8000/swagger/swagger.json`

---

## Table of Contents

1. [Group Members & Assigned Modules](#group-members--assigned-modules)
2. [Tech Stack & Architecture](#tech-stack--architecture)
3. [What Each Module Does](#what-each-module-does)
4. [Prerequisites](#prerequisites)
5. [Quick Start — Bringing Up the Project Locally](#quick-start--bringing-up-the-project-locally)
6. [Seeded Demo Accounts & Local Login](#seeded-demo-accounts--local-login)
7. [Complete `.env.example` Guide](#complete-envexample-guide)
8. [Common Configuration Gotchas](#common-configuration-gotchas)
9. [Optional Services & Scheduled Tasks](#optional-services--scheduled-tasks)
10. [Custom Artisan Commands](#custom-artisan-commands)
11. [API Documentation & Verification](#api-documentation--verification)
12. [Further Documentation](#further-documentation)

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

- **Backend:** PHP `8.2+`, Laravel `12.x` (`laravel/framework ^12.0`), Firebase PHP-JWT (`firebase/php-jwt 7.0`), AWS SDK for PHP (`aws/aws-sdk-php ^3.403`, `league/flysystem-aws-s3-v3 ^3.35`)
- **Database:** MySQL 8 (shared/production deployment) or SQLite (fast local development & PHPUnit tests)
- **Frontend:** Separate React + TypeScript + Vite portal (maintained on the `Frontend` branch/worktree) consuming `/api/*`
- **Blockchain Sidecar (Optional):** Zero-dependency Node.js (`>= 18`) append-only SHA-256 ledger service (`services/blockchain-node/server.mjs`) — optional because Laravel ships with a built-in `embedded` JSON hash-chain driver
- **API Envelopes:**
  - Modules 1–5 use `ApiEnvelope` middleware on `/api/*`.
  - Modules 6 & 7 (`/api/audit-logs/*`, `/api/users/*`) use `StandardApiResponseMiddleware` (`{ status, title, desc, timestamp, ip_addr, data }`).
  - `ResolveCloudflareIpMiddleware` runs globally to resolve real client IPs behind trusted proxies / Cloudflare, and `AutoAuditApiMutationMiddleware` captures eligible API mutations automatically.
- **API Documentation:** Built-in OpenAPI 3.0 spec & Swagger UI (`/swagger`, `/swagger/swagger.json`).

---

## What Each Module Does

### Module 1 — Course & Timetable Management (`Ooi Jun Kang`)
- Manages faculties, programmes, academic levels, courses, offerings, terms, venues (capacity, access rules, GPS geofence coordinates, closures), tutor eligibility, and weekly tutor availability/preferences.
- Balances students into academic groups (`StudentGroup`), assigns lecturers/tutors to `TeachingClass` rows, and runs automated backtracking timetable generation (`Mon–Sat`, `08:00–20:00`) via a **Chain of Responsibility** constraint pipeline (`GenerateTimetablePipeline`, `ReplacementTimetablePipeline`).
- Supports draft slot locking/unlocking, timetable activation into dated `ClassSession` rows, holiday declarations, role-scoped calendar views, and read-only replacement venue availability (`GET /api/venues/available`).
- **Key Route Prefixes:** `/api/faculty`, `/api/programme*`, `/api/course`, `/api/term-code`, `/api/academic-level`, `/api/academic-groups*`, `/api/term-setup*`, `/api/offerings`, `/api/venue*`, `/api/timetables*`, `/api/timetable-slots/*`, `/api/holidays`, `/api/class/*`, `/api/tutor/*`, `/api/student/*`.

### Module 2 — Attendance Recording & Verification (`Lim Shereen`)
- Manages attendance window lifecycles (`not_opened` → `open` → `closed` / `finalized`), `malaysia_wall_clock` (`Asia/Kuala_Lumpur`) time semantics, and frozen eligible rosters (`routes/attendance.php`).
- Uses the **Strategy** pattern (`QrCheckInStrategy`) for 30-second rolling HS256 JWT QR check-ins (plus PIN fallback), enforces mobile-phone-only check-in, and records silent anti-proxy telemetry flags (`duplicate_ip`, `outside_geofence`, `location_missing`) visible only to staff.
- Supports tutor manual marking, versioned corrections, check-in cancellation (with peer `duplicate_ip` recomputation), single/bulk verification (`pending` → `verified`), automatic end-of-window absences, leave reconciliation (`excused`), and durable change history (`attendance_record_changes`).
- **Key Route Prefix:** `/api/attendance/*`.

### Module 3 — Leave Application & Quota Management (`Chen Zhi Yi`)
- Handles student leave applications, local or AWS S3 supporting document uploads/downloads, term-wide and per-student leave quota ledgers, and tutor class-replacement requests with conflict detection.
- Drives faculty-admin review/approval workflows using the **State** pattern with transactional locking, replacement session provisioning, and post-commit synchronization with Module 2 attendance (`POST /api/attendance/excuse-from-leave`).
- **Key Route Prefixes:** `/api/leaves*`, `/api/quotas*`, `/api/replacements*`.

### Module 4 — Academic Analytics (`Chaw Chun Jia`)
- Delivers admin, tutor-scoped, and student attendance reporting via the **Strategy** pattern (`TurnUpRateStrategy`, `LowAttendanceRiskStrategy`, `LeaveReplacementTrendStrategy` through `AnalyticsContext`).
- Uses verified official attendance metrics (`present + late + excused`), configurable low-attendance alert policies, leave/replacement trend tracking, and CSV exports.
- **Key Route Prefix:** `/api/analytics/*`.

### Module 5 — Parent Portal & Notification Management (`Chaw Chun Jia`)
- Allows linked parents to monitor their child's verified attendance, official summary, active weekly timetable, leave requests, and alerts, plus student–tutor messaging (`/api/tutor-contact/*`).
- Dispatches automated alerts via the **Observer** pattern (`AcademicEventSubject`, `NotificationPersistenceObserver`, `AwsSesEmailObserver`, `LowAttendanceCooldownObserver`) for low attendance (with cooldown), Google sign-in, group enrolment, and leave/replacement updates. Also hosts shared S3 media storage (`/api/media/*`).
- **Key Route Prefixes:** `/api/parent/*`, `/api/tutor-contact/*`, `/api/notifications/*`, `/api/media/*`.

### Module 6 — Blockchain Audit, Logging & AI Management (`Leong Kai Sheng`)
- Records tamper-evident SHA-256 hash-chained audit trails (`logs`, `audit_verifications`) with recursive sensitive-field redaction and email masking (`AuditPayloadRedactor`), canonical hashing (`AuditHashChainService`), and optional HMAC-SHA256 replay protection.
- Uses the **Facade** (`AuditManagementFacade`) + **Object Adapter** pattern to support both an `embedded` JSON hash-chain ledger and an external Node.js `local_api` ledger, as well as dual-tier Google Gemini / Gemma 4 AI audit summarization and forensics with automatic rule-based fallback.
- **Key Route Prefix:** `/api/audit-logs/*`.

### Module 7 — User Module (`Leong Kai Sheng`)
- Provisions four user roles (`admin`, `tutor`, `student`, `parent`) via the **Factory Method** pattern (`UserProvisioning`), manages account statuses and profiles, supports Google OAuth (`POST /api/auth/google`) and local dev login (`POST /api/auth/dev-login`), issues HS256 Bearer JWTs (`ApiJwt`) and rotatable personal opaque API tokens, and manages expiring single-use SHA-256 parent-link invitation codes.
- **Key Route Prefixes:** `/api/auth/*`, `/api/users/*`.

---

## Prerequisites

- **PHP** `8.2+` (with `pdo_mysql` and/or `pdo_sqlite`, `openssl`, `mbstring`, `json`, `curl` extensions)
- **Composer** `2.x`
- **Database:** **MySQL 8** (recommended for shared/full setup) **or** **SQLite** (quickest local setup)
- **Node.js** `18+` (only needed if running the optional `services/blockchain-node` sidecar or local Vite tooling; **Node.js 22+** recommended for the separate React portal)

---

## Quick Start — Bringing Up the Project Locally

### Step 1: Install Dependencies & Create `.env`

**macOS / Linux (`bash` / `zsh`):**
```bash
composer install
cp -n .env.example .env
php artisan key:generate
```

**Windows (`PowerShell`):**
```powershell
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

### Step 2: Generate Required Signing Secrets

Generate **three distinct** secrets and paste them into `.env`:

```bash
php -r "echo 'API_JWT_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL;"
php -r "echo 'ATTENDANCE_QR_JWT_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL;"
php -r "echo 'ATTENDCHAIN_INTERNAL_API_TOKEN=' . bin2hex(random_bytes(24)) . PHP_EOL;"
```

> **Important rules:**
> - `API_JWT_SECRET` **must** be an exact 64-character hex string (otherwise authentication returns `503`).
> - `ATTENDANCE_QR_JWT_SECRET` **must** be at least 32 characters (64 hex recommended) and **strictly different** from both `API_JWT_SECRET` and `APP_KEY` (otherwise QR issuance/check-in fails closed with `503`).
> - Set `APP_URL=http://127.0.0.1:8000` in `.env` so the JWT `iss` claim matches the local server URL consistently.

### Step 3: Configure the Database & Run Migrations

Choose **either** MySQL 8 or SQLite in `.env`:

- **MySQL 8** (create an empty `attendchain` database first):
  ```env
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=attendchain
  DB_USERNAME=root
  DB_PASSWORD=your_password
  ```
- **SQLite** (zero-setup local alternative):
  ```env
  DB_CONNECTION=sqlite
  DB_DATABASE=
  ```
  Then create the SQLite file:
  - macOS / Linux: `touch database/database.sqlite`
  - Windows PowerShell: `if (!(Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }`

Run all 51 database migrations:
```bash
php artisan migrate
```

### Step 4: Seed Demo Data

> Do **not** run bare `php artisan db:seed` (`DatabaseSeeder` is still the stock Laravel stub). Run the explicit idempotent module seeders in order:

**Core demo seeders (required for full portal demo):**
```bash
php artisan db:seed --class=AttendChainModule4And5Seeder
php artisan db:seed --class=AttendChainModule3Seeder
php artisan db:seed --class=AttendChainModule6And7Seeder
php artisan db:seed --class=Session202701Seeder
```

**Optional Module 1 timetable-generation seeders (run *after* `Session202701Seeder`):**
```bash
php artisan db:seed --class=Session202701VenuesSeeder      # 40 rooms + 3 lecture halls
php artisan db:seed --class=Session202701StudentsSeeder    # 50 students across 10 groups
php artisan db:seed --class=TeacherAvailabilitySeeder      # Weekly tutor availability windows
php artisan db:seed --class=UnassignedStudentsSeeder       # 10 unassigned RSD students for grouping
```

### Step 5: Start the Backend Server

Choose the mode that matches your `.env`:

#### Option A — Recommended Default Mode (`attendance:serve`)
`.env.example` enables Module 2 HTTP consumption of Module 3 approved leave and Module 4 analytics policies (`M2_LEAVE_HTTP_ENABLED=true`, `M2_POLICY_HTTP_ENABLED=true`). Use the custom launcher so Laravel automatically boots the main API on `:8000` **and** the local Module 3 (`:8003`) and Module 4 (`:8004`) provider listeners without PHP CLI loopback deadlocks:

```bash
php artisan attendance:serve --host=127.0.0.1 --port=8000
```

*(Requires `ATTENDCHAIN_INTERNAL_API_TOKEN` to be set and ports `8000`, `8003`, `8004` to be free.)*

#### Option B — Single-Process Local Mode (`php artisan serve`)
If you prefer a single PHP server process (or `composer run dev`), set both flags to `false` in `.env` so Module 2 reads Module 3 & 4 data directly from the local database:

```env
M2_LEAVE_HTTP_ENABLED=false
M2_POLICY_HTTP_ENABLED=false
```

Then start the server:
```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Verify the server is running:
- Health check: `http://127.0.0.1:8000/up`
- API root: `http://127.0.0.1:8000/`
- Swagger UI: `http://127.0.0.1:8000/swagger`

---

## Seeded Demo Accounts & Local Login

When `APP_ENV=local`, you can sign in without Google OAuth via `POST /api/auth/dev-login`:

```bash
curl -sS -X POST http://127.0.0.1:8000/api/auth/dev-login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@tarc.edu.my"}'
```

You can also mint a personal opaque Bearer token for any active user ID via CLI:
```bash
php artisan api:issue-token 1
```

### Core Seeded Users

All seeded demo users have status `active` and hashed password `password`:

| Role | Email | Name | Staff / Student ID | Relationships / Notes |
| :--- | :--- | :--- | :--- | :--- |
| `admin` (`faculty_admin`) | `admin@tarc.edu.my` | Dr. Siti Faculty Admin | `ADM-0001` | FOCS Faculty Admin |
| `tutor` | `tutor.ong@tarc.edu.my` | Mr. Ong Wei Ming (Tutor) | `STF-1042` | Teaches `BMIT3173` P1 & `BMCS2013` L1 |
| `tutor` | `tutor.lim@tarc.edu.my` | Ms. Lim Siew Mei (Tutor) | `STF-1088` | Added by `AttendChainModule3Seeder` |
| `student` | `student.wei@tarc.edu.my` | Lim Jia Wei | `25WMR09801` | Linked to `parent.lim@tarc.edu.my` |
| `student` | `student.hui@tarc.edu.my` | Lim Jia Hui | `25WMR09802` | Linked to `parent.lim@tarc.edu.my` |
| `student` | `student.tan@tarc.edu.my` | Tan Zhi Hao | `25WMR09803` | Linked to `parent.tan@tarc.edu.my` |
| `student` | `student.wong@tarc.edu.my` | Wong Kar Yan | `25WMR09804` | See note below |
| `parent` | `parent.lim@tarc.edu.my` | Mr. Lim Kok Seng (Parent) | — | Linked to `25WMR09801`, `25WMR09802` |
| `parent` | `parent.tan@tarc.edu.my` | Mdm. Tan Mei Ling (Parent) | — | Linked to `25WMR09803`; pending invite `ATT-DEMO20269804` for `25WMR09804` |

> **Seeder note:** Running `AttendChainModule6And7Seeder` after `AttendChainModule3Seeder` keeps student `25WMR09804` unlinked (`user_id = null`) so the demo parent invitation code `ATT-DEMO20269804` can be tested end-to-end.

---

## Complete `.env.example` Guide

[`.env.example`](.env.example) is organized into 12 numbered sections. Below is what each group controls and what you actually need to change.

### 1. Core Application
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `APP_NAME` | `"AttendChain"` | Application display name. |
| `APP_ENV` | `local` | Environment (`local`, `testing`, `production`). `POST /api/auth/dev-login` is **only** enabled in `local` and `testing`. |
| `APP_KEY` | *(required)* | Laravel encryption key generated by `php artisan key:generate`. Must differ from `ATTENDANCE_QR_JWT_SECRET`. |
| `APP_DEBUG` | `true` | Verbose errors in development. Set `false` in production. |
| `APP_URL` | `http://localhost:8000` | Base URL embedded as the JWT `iss` claim for **both** user session JWTs and 30s Attendance QR JWTs — must match the exact URL you run on (e.g. `http://127.0.0.1:8000`). |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `BCRYPT_ROUNDS` | `en`, `en`, `en_US`, `12` | Standard Laravel locale & password hashing cost. |

### 2. Logging
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | `stack`, `single`, `debug` | Writes logs to `storage/logs/laravel.log`. Optional `LOG_DAILY_DAYS`, Slack (`LOG_SLACK_*`), and Papertrail (`PAPERTRAIL_*`) targets. |

### 3. Database
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `DB_CONNECTION` | `mysql` | Use `mysql` (MySQL 8) or `sqlite`. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `127.0.0.1`, `3306`, `attendchain`, `root`, *(blank)* | Standard DB connection details. For SQLite, leave `DB_DATABASE` blank to use `database/database.sqlite`. |
| `DB_CHARSET`, `DB_COLLATION`, `DB_FOREIGN_KEYS` | `utf8mb4`, `utf8mb4_unicode_ci`, `true` | Character set and foreign key enforcement. Optional TLS settings: `DB_ENCRYPT`, `DB_TRUST_SERVER_CERTIFICATE`, `MYSQL_ATTR_SSL_CA`. |

### 4. Session, Cache, Queue, Auth & Broadcast
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database`, `database`, `database` | All work out of the box after `php artisan migrate` (uses `sessions`, `cache`, and `jobs` tables). |
| `BROADCAST_CONNECTION`, `AUTH_GUARD`, `AUTH_MODEL` | `log`, `web`, `App\Models\User` | Standard Laravel auth/broadcast defaults. |
| `REDIS_*`, `MEMCACHED_*`, `BEANSTALKD_*`, `SQS_*`, `DYNAMODB_*` | *(optional)* | Optional production cache/queue backends; not required locally. |

### 5. Authentication, Google OAuth, API JWT & CORS
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `API_JWT_SECRET` | *(required)* | **Exact 64-character hex string** used to sign HS256 user Bearer JWTs (`ApiJwt`). |
| `GOOGLE_CLIENT_ID` | *(optional locally)* | Google OAuth 2.0 Web Client ID (must match frontend `VITE_GOOGLE_CLIENT_ID`). Leave blank if only using `/api/auth/dev-login`. |
| `GOOGLE_STAFF_HOSTED_DOMAIN` | `tarc.edu.my` | Allowed Google Workspace domain for admin/tutor Google Sign-In. |
| `GOOGLE_STUDENT_HOSTED_DOMAIN` | `student.tarc.edu.my` | Allowed Google Workspace domain for student Google Sign-In. (Pre-provisioned or invited parents may use any Google-verified email.) |
| `ATTENDCHAIN_CORS_ALLOWED_ORIGINS` | `http://localhost:3000,http://127.0.0.1:3000,http://localhost:5173,http://127.0.0.1:5173` | Comma-separated frontend origins allowed to call `/api/*` and `/swagger/swagger.json`. Add your production HTTPS portal origin when deploying. |
| `API_DEV_LOGIN_KEY` | *(unused)* | Legacy optional placeholder; `/api/auth/dev-login` is gated by `APP_ENV=local\|testing`. |

### 6. Mail & AWS SES Notifications (Module 5)
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `MAIL_MAILER`, `ATTENDCHAIN_MAIL_MAILER` | `log`, `log` | Keep `log` locally (emails are written to `storage/logs/laravel.log`). Switch to `ses-v2`, `ses`, or `smtp` for live delivery. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `attendchain-noreply@samsam123.name.my`, `"AttendChain TAR UMT"` | Sender identity for alert emails. |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | `127.0.0.1`, `2525`, *(blank)* | SMTP credentials when using `smtp` mailer (e.g. Mailpit/Mailhog locally). |
| `AWS_SES_ACCESS_KEY_ID`, `AWS_SES_SECRET_ACCESS_KEY`, `AWS_SES_DEFAULT_REGION`, `AWS_SES_IDENTITY_ARN` | *(blank)*, `ap-southeast-1` | AWS SES credentials (falls back to `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` / `AWS_DEFAULT_REGION`). |

### 7. Filesystem & AWS S3 Media / Leave Attachments (Modules 3, 5, 7)
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `FILESYSTEM_DISK`, `ATTENDCHAIN_ATTACHMENTS_DISK`, `ATTENDCHAIN_MEDIA_DISK` | `local`, `local`, `local` | Keep `local` for development (stores files under `storage/app/private`). Set to `s3` in production for AWS S3 + pre-signed URLs. |
| `ATTENDCHAIN_MAX_UPLOAD_KB` | `10240` | Max upload size in KB (10 MB) for leave documents and media. |
| `ATTENDCHAIN_S3_SIGNED_URL_TTL_MINUTES`, `ATTENDCHAIN_PROFILE_PICTURE_SIGNED_TTL_MINUTES` | `120`, `120` | Pre-signed S3 URL expiry in minutes (profile picture TTL is hard-capped at 120 minutes). |
| `AWS_*` & `AWS_S3_*` | `ap-southeast-1`, `attendchain-static` | AWS credentials, region, bucket, custom endpoint, and `AWS_S3_USE_INSTANCE_ROLE=false` (set `true` on EC2/ECS/EKS using IAM roles without static keys). |

### 8. Module 1 — Academic Structure & Timetable Generation
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `ACADEMIC_CURRENT_TERM` | `202701` | Default active academic term code. |
| `ACADEMIC_DEFAULT_INTAKE` | `202605` | Default cohort intake code. |
| `TIMETABLE_MAX_EXECUTION_SECONDS` | `900` | Max PHP execution time for backtracking timetable generation (`0` = unlimited). |
| `TIMETABLE_API_TOKEN` | *(optional/unused)* | Reserved token variable (route protection currently uses standard authenticated role middleware). |

### 9. Module 2 — Attendance Recording, QR, Geofence & HTTP Consumption
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `M2_ACADEMIC_TIME_SEMANTICS` | `malaysia_wall_clock` | How timezone-less `class_sessions` timestamps are interpreted (`malaysia_wall_clock` for `Asia/Kuala_Lumpur` or `utc_instant`). |
| `M2_OPENING_ENABLED` | `true` | Allows tutors to open attendance sessions. |
| `ATTENDANCE_QR_JWT_SECRET` | *(required)* | Dedicated HS256 secret (`>= 32` chars / 64-hex) for 30s rolling Attendance QR JWTs. **Must differ from `API_JWT_SECRET` and `APP_KEY`.** |
| `ATTENDANCE_QR_ROTATION_SECONDS` | `30` | QR JWT validity window in seconds (clamped between `5` and `300`). |
| `ATTENDANCE_MOBILE_ONLY_CHECK_IN` | `true` | Rejects desktop/laptop/tablet/CLI student check-ins with `403`. Set `false` temporarily if testing check-in from a desktop browser. |
| `ATTENDANCE_GEOFENCE_RADIUS_METERS` | `50` | Default venue geofence radius in meters when not overridden per venue/session. |
| `ATTENDANCE_FLAG_MISSING_LOCATION` | `true` | Silently flags `location_missing` when venue coordinates exist and a student omits GPS. |
| `M2_LEAVE_HTTP_ENABLED`, `M2_POLICY_HTTP_ENABLED` | `true`, `true` | Enables M2 HTTP consumption of M3 approved leave (`:8003`) and M4 policy (`:8004`). Keep `true` with `php artisan attendance:serve`; set both `false` for plain `php artisan serve`. |
| `M2_AUDIT_DELIVERY_ENABLED`, `M2_AUDIT_API_URL` | `false`, *(blank)* | External M2→M6 outbox HTTP delivery. Keep `false` while `ATTENDCHAIN_AUTO_AUDIT_ENABLED=true` so Module 6 auto-audit handles M2 writes directly without a separate outbox worker. *(Optional `M2_AUDIT_MANAGEMENT_TOKEN` is also supported in `config/attendance.php` when enabled.)* |
| `M2_MYSQL_TEST_*` | `M2_MYSQL_TEST_ENABLED=false` | **Keep `false` in dev/production** — enables destructive isolated MySQL test runs. |
| `M2_SHARED_MYSQL_*` | *(optional)* | Read-only shared MySQL credentials used by `php artisan attendance:check-shared-schema`. |

### 10. Modules 3, 4 & 5 — Leave Quotas, Analytics Policy & Rate Limits
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `ATTENDCHAIN_LEAVE_ANNUAL_LIMIT`, `ATTENDCHAIN_LEAVE_MEDICAL_LIMIT`, `ATTENDCHAIN_LEAVE_EMERGENCY_LIMIT` | `10`, `14`, `5` | Default per-term student leave day quotas. |
| `ATTENDCHAIN_MIN_ATTENDANCE_PCT`, `ATTENDCHAIN_LATE_WARNING_THRESHOLD`, `ATTENDCHAIN_ALERT_COOLDOWN_DAYS` | `80.00`, `3`, `7` | Default Module 4/5 risk thresholds and notification cooldown window. |
| `ATTENDCHAIN_ANALYTICS_READ_LIMIT`, `ATTENDCHAIN_ANALYTICS_WRITE_LIMIT`, `ATTENDCHAIN_PORTAL_READ_LIMIT`, `ATTENDCHAIN_NOTIFICATION_WRITE_LIMIT` | `60`, `15`, `60`, `20` | Per-minute API throttle caps for Modules 4 & 5. |

### 11. Modules 6 & 7 — Blockchain Audit, AI Forensics & Security
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `ATTENDCHAIN_AUTO_AUDIT_ENABLED` | `true` | Automatically logs eligible API mutations across modules into the tamper-evident audit chain. |
| `ATTENDCHAIN_BLOCKCHAIN_DRIVER` | `embedded` | `embedded` stores the SHA-256 chain locally at `storage/app/private/blockchain_ledger.json` (no Node sidecar needed). Set `local_api` to anchor onto the Node.js sidecar. |
| `ATTENDCHAIN_BLOCKCHAIN_URL`, `ATTENDCHAIN_BLOCKCHAIN_API_KEY`, `ATTENDCHAIN_BLOCKCHAIN_ALLOWED_HOSTS`, `ATTENDCHAIN_BLOCKCHAIN_TIMEOUT`, `ATTENDCHAIN_BLOCKCHAIN_LEDGER_PATH` | `http://127.0.0.1:8545`, `attendchain-local-chain-key`, `127.0.0.1,localhost`, `5`, *(default path)* | Connection, SSRF host allowlist, and storage path settings for the blockchain adapter. |
| `BLOCKCHAIN_HOST`, `BLOCKCHAIN_PORT`, `BLOCKCHAIN_API_KEY`, `BLOCKCHAIN_LEDGER_FILE` | `127.0.0.1`, `8545`, `attendchain-local-chain-key`, *(default)* | Environment variables read by `services/blockchain-node/server.mjs` (see [Optional Services](#optional-services--scheduled-tasks)). |
| `ATTENDCHAIN_AI_DRIVER`, `GEMINI_API_KEY`, `GEMINI_BASE_URL` | `gemini`, *(blank)*, `https://generativelanguage.googleapis.com` | AI audit summarizer/forensics. Automatically falls back to the deterministic `rule_based` narrator when `GEMINI_API_KEY` is blank or unreachable. |
| `GEMINI_MODEL`, `GEMINI_FAST_MODEL`, `GEMINI_FAST_THINKING_LEVEL`, `GEMINI_DEEP_MODEL`, `GEMINI_DEEP_THINKING_LEVEL`, `GEMINI_ENABLE_GOOGLE_SEARCH`, `GEMINI_MAX_OUTPUT_TOKENS_*`, `ATTENDCHAIN_AI_*` | `gemini-3.5-flash-lite` / `gemma-4-31b-it`, timeouts `12s` / `180s` | Dual-tier fast/deep AI model configuration, thinking budgets, SSRF host allowlist, and timeouts. |
| `ATTENDCHAIN_AUDIT_HMAC_SECRET`, `ATTENDCHAIN_AUDIT_REPLAY_WINDOW` | *(blank)*, `300` | Optional HMAC-SHA256 signature (`X-Audit-Signature` + `X-Audit-Timestamp`) and replay window in seconds on `POST /api/audit-logs`. Leave secret blank to disable. |
| `ATTENDCHAIN_PARENT_INVITE_TTL_MINUTES` | `60` | Parent-student link invitation code lifetime in minutes. |
| `ATTENDCHAIN_STRICT_IFA_TRACKING` | `false` | When `true`, `POST /api/audit-logs` requires callers to supply `request_id` (`X-Request-Id`) or `timestamp`. |
| `ATTENDCHAIN_CLOUDFLARE_TRUSTED_PROXIES` *(optional, not in `.env.example`)* | *(default: loopback, RFC1918 & Cloudflare ranges)* | Extra trusted proxy IPs/CIDRs recognized by `ResolveCloudflareIpMiddleware`. |

### 12. Inter-Module Integration (Single-Server vs Multi-Service)
| Variable | Default | Purpose |
| :--- | :--- | :--- |
| `ATTENDCHAIN_INTEGRATION_MODE` | `auto` | `auto` uses in-process services when `*_HTTP_ENABLED=false` or HTTP clients when `true`. |
| `ATTENDCHAIN_DEMO_FIXTURES` | `false` | **Keep `false`** so real database records are returned (`true` swaps in demo stubs). |
| `ATTENDCHAIN_INTERNAL_API_TOKEN` | *(required when M2 HTTP is on)* | Shared Bearer token for internal inter-module `allow_internal_service` endpoints. |
| `ATTENDCHAIN_INTERNAL_ALLOWED_HOSTS`, `ATTENDCHAIN_API_TIMEOUT`, `ATTENDCHAIN_API_RETRIES` | `127.0.0.1,localhost`, `5`, `2` | SSRF allowlist and HTTP client timeouts/retries for inter-module calls. |
| `ATTENDCHAIN_MODULE{1,2,3,4,5,7}_HTTP_ENABLED` & `_URL`, `ATTENDCHAIN_MODULE1_BEARER_TOKEN` | `false`, `http://127.0.0.1:800{1..7}` | **Keep `*_HTTP_ENABLED=false`** on a single-server Laravel deployment to avoid loopback deadlocks. Note: `ATTENDCHAIN_MODULE3_URL` (`:8003`) and `ATTENDCHAIN_MODULE4_URL` (`:8004`) are still read by `php artisan attendance:serve` and Module 2 when `M2_LEAVE_HTTP_ENABLED`/`M2_POLICY_HTTP_ENABLED` are `true`. |

---

## Common Configuration Gotchas

1. **`503 APPROVED_LEAVE_UNAVAILABLE` when closing an attendance session:**
   - Happens if you ran plain `php artisan serve` while `.env` still has `M2_LEAVE_HTTP_ENABLED=true` (so nothing is listening on `:8003`, or `:8000` blocks same-port PHP CLI loopback).
   - **Fix:** Run `php artisan attendance:serve --host=127.0.0.1 --port=8000` with `ATTENDCHAIN_INTERNAL_API_TOKEN` set, **or** set `M2_LEAVE_HTTP_ENABLED=false` and `M2_POLICY_HTTP_ENABLED=false` for single-process DB-only mode.
2. **`503` on login or QR check-in:**
   - Verify `API_JWT_SECRET` is an **exact 64-character hex** string and `ATTENDANCE_QR_JWT_SECRET` is **different** from both `API_JWT_SECRET` and `APP_KEY`.
   - Ensure `APP_URL` matches the host/port used when tokens were issued (`http://127.0.0.1:8000` vs `http://localhost:8000`).
3. **`403` when testing student QR check-in from a laptop browser:**
   - `ATTENDANCE_MOBILE_ONLY_CHECK_IN=true` blocks non-mobile User-Agents by design. Test on a phone or set `ATTENDANCE_MOBILE_ONLY_CHECK_IN=false` locally.
4. **Node blockchain sidecar fails to start with `BLOCKCHAIN_API_KEY is missing`:**
   - `services/blockchain-node/server.mjs` reads `services/blockchain-node/.env` (not the root Laravel `.env`) and requires `BLOCKCHAIN_API_KEY` to be explicitly provided.

---

## Optional Services & Scheduled Tasks

### Optional Node.js Blockchain Sidecar (`local_api` Driver)
Only needed if you switch `ATTENDCHAIN_BLOCKCHAIN_DRIVER=local_api` in `.env` (default `embedded` needs no sidecar):

**macOS / Linux:**
```bash
BLOCKCHAIN_API_KEY=attendchain-local-chain-key node services/blockchain-node/server.mjs
```

**Windows PowerShell:**
```powershell
$env:BLOCKCHAIN_API_KEY="attendchain-local-chain-key"; node services/blockchain-node/server.mjs
```

*(Alternatively, put `BLOCKCHAIN_API_KEY=attendchain-local-chain-key` in `services/blockchain-node/.env`.)* Make sure `ATTENDCHAIN_BLOCKCHAIN_API_KEY` in the root `.env` matches `BLOCKCHAIN_API_KEY`.

### Scheduled Tasks
Four Artisan tasks are registered in `routes/console.php` and `app/Providers/AttendanceServiceProvider.php`:
- `attendance:finalize-expired` — every minute
- `attendance:reconcile-leave` — every 5 minutes
- `attendance:deliver-audits` — every minute (no-op when `M2_AUDIT_DELIVERY_ENABLED=false`)
- `attendchain:check-low-attendance` — daily at `08:00`

Run the scheduler locally:
```bash
php artisan schedule:work
```
In production, add a cron entry:
```cron
* * * * * cd /path/to/attendchain && php artisan schedule:run >> /dev/null 2>&1
```

> **Queue workers:** No background `php artisan queue:work` process is required right now — notifications, email dispatch, and auto-audit logging execute synchronously.

---

## Custom Artisan Commands

| Command | Purpose |
| :--- | :--- |
| `php artisan attendance:serve --host=127.0.0.1 --port=8000` | Starts the main API plus local Module 3 (`:8003`) & Module 4 (`:8004`) provider listeners. |
| `php artisan api:issue-token {user_id}` | Issues and stores a SHA-256 hashed personal opaque Bearer token for an active user. |
| `php artisan attendchain:check-low-attendance [--term=] [--force]` | Evaluates at-risk students and dispatches cooldown-protected low-attendance alerts. |
| `php artisan attendance:finalize-expired` | Finalizes opened attendance windows once their scheduled class end time passes. |
| `php artisan attendance:reconcile-leave` | Reconciles approved Module 3 leave into finalized attendance records (`excused`). |
| `php artisan attendance:deliver-audits [--limit=100]` | Delivers pending Module 2 outbox events to Module 6 (only when `M2_AUDIT_DELIVERY_ENABLED=true`). |
| `php artisan attendance:maintain --connection= --target=` | Lock-guarded isolated Module 2 expiry and leave reconciliation maintenance. |
| `php artisan attendance:check-shared-schema` | Read-only preflight check for shared MySQL InnoDB / `bigint unsigned` PK compatibility. |
| `php artisan audit:sync-attendance-changes [--limit=100] [--anchor=1] [--summarize=1] [--dry-run]` | Idempotently backfills `attendance_record_changes` rows directly into Module 6 `logs`. |

---

## API Documentation & Verification

- **Interactive Swagger UI:** `http://127.0.0.1:8000/swagger` (also aliased at `/api/swagger` and `/api/documentation`)
- **OpenAPI 3.0 Spec:** `http://127.0.0.1:8000/swagger/swagger.json`
- **Blockchain sidecar verification (runs standalone with Node.js `>= 18`):**
  ```bash
  node --check services/blockchain-node/server.mjs
  node services/blockchain-node/test-chain.mjs
  ```

---

## Further Documentation

- [Portal Integration Guide](docs/portal-integration.md) — Backend + React portal wiring, workflow directory, CORS, and deployment notes
- [Blockchain Node Sidecar README](services/blockchain-node/README.md) — Block hash format, REST endpoints, and on-disk tamper-detection walkthrough
