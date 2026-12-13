# Run AttendChain with the React portal

AttendChain owns both the Laravel backend and the existing React portal on its `Frontend` branch/worktree. Use that existing frontend checkout. Each action uses the current user's bearer token, and Laravel applies role and record-level authorization on every request.

## Start the backend

Use PHP 8.2 or later, Composer and the PDO driver for your database. The commands below use PowerShell from the backend project. For an existing installation, keep its environment file, application key and JWT secret.

```powershell
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

On a fresh installation, run `php artisan key:generate`. Set `APP_URL=http://127.0.0.1:8000` and `APP_ENV=local`. Generate a signing secret with the following command and store its output as `API_JWT_SECRET` in the backend environment file.

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

For a fresh local SQLite installation, set `DB_CONNECTION=sqlite`, remove an existing `DB_DATABASE` override, and create the default database file if needed. Then migrate it.

```powershell
if (!(Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }
php artisan migrate
```

On an existing database, use `php artisan migrate:status` to check for pending migrations before starting the portal. Audit and parent invitations require migrations ending in `000301`, `000302` and `000303`.

For a new development database, run the following seeders in order. They create role accounts, parent relationships, example requests and audit records. The final seeder adds the academic catalogue for term 202701. Leave seeded schedules in draft until an administrator has reviewed staffing and activated a timetable.

```powershell
php artisan db:seed --class=AttendChainModule4And5Seeder
php artisan db:seed --class=AttendChainModule3Seeder
php artisan db:seed --class=AttendChainModule6And7Seeder
php artisan db:seed --class=Session202701Seeder
php artisan attendance:serve --host=127.0.0.1 --port=8000
```

For subsequent starts on this existing installation, run only `php artisan attendance:serve` from the backend checkout. This starts the application and its configured local Module 3/4 provider listeners together. Normal attendance closure checks approved leave through Module 3; starting only `php artisan serve` leaves those providers unstarted. Keep the existing database and secrets; migrations and seeders are installation steps, not startup commands.

## Start the portal

Use Node 22 or later. From the existing AttendChain `Frontend` branch/worktree containing `package.json`, in another terminal:

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
npm ci
npm run dev
```

Open [the portal](http://localhost:3000). Set `VITE_API_BASE_URL=http://127.0.0.1:8000/api` to use the local backend. Vite reads this setting at startup and build time. The backend allows localhost and 127.0.0.1 on ports 3000 and 5173 by default. For another frontend origin, add the exact scheme, host and port to `ATTENDCHAIN_CORS_ALLOWED_ORIGINS` in Laravel.

**Local email sign-in** is available behind the collapsible **Sign in with email** disclosure on `/login` when running the Vite development server against Laravel's local or testing environment. Enter an active local account email or choose one of the seeded quick accounts.

| Role | Seed account |
| --- | --- |
| Faculty admin | `admin@tarc.edu.my` |
| Tutor | `tutor.ong@tarc.edu.my` |
| Student | `student.wei@tarc.edu.my` |
| Parent | `parent.lim@tarc.edu.my` |

For Google sign-in, configure the same OAuth web client ID in Laravel's `GOOGLE_CLIENT_ID` and Vite's `VITE_GOOGLE_CLIENT_ID`, register the frontend origin with Google, and provision an active account that meets the backend's identity and hosted-domain rules. Set `current_term` in the frontend environment to the teaching term used by the course directory.

## Portal workflows

| Work | Where to open it |
| --- | --- |
| Programmes, academic levels, courses and tutor eligibility | Admin → Programme, Courses or Tutor |
| Timetables, drafts, venues, closures and staffing | Admin → Timetable or Venues. Additional actions appear under Actions → Timetable & Scheduling and Courses, Staffing & Venues |
| Leave applications, supporting files, quota policies and reviews | Student → Leave, Admin → Approvals (open **Quota policy** to adjust defaults), or Actions → Leave Quotas |
| Tutor replacement requests and faculty decisions | Tutor → Replacements or Admin → Approvals → Replacement classes |
| Analytics, risk policies, alerts and CSV export | Admin → Analytics (open **Filters** as needed) or At risk (open **Threshold policy** to adjust thresholds). Tutors have scoped analytics |
| Parent linking | Student → Parent access → Invite. The parent opens Link student and redeems the single-use code. The student can revoke invitations or access from Parent access |
| Child monitoring and notifications | Parent → Overview, Attendance, Timetable or Alerts. Timetable shows published weekly classes for the selected linked student. The notifications inbox supports read actions |
| Student–tutor conversations | Student → Contact tutor selects an assigned class. Tutor → Student messages opens the conversation and sends a reply |
| Activity inspection, integrity verification, summary and export | Admin → Activity log. Run **Verify integrity**, toggle **View summary**, or open a record to inspect and verify it |
| User administration and remaining operational tasks | Actions → Accounts & Parent Access, or search Actions by task name or category |

The backend has separate APIs for dated timetable session changes (`/class/replacement/*`) and the leave-management replacement workflow (`/replacements/*`). Use IDs returned by the same workflow.

Student QR check-in, personal attendance, tutor session opening, manual marking, corrections, and closure use the backend's `/api/attendance/*` routes. Parent record reads are restricted to linked children; faculty administrators have faculty-scoped read access. A closure that cannot retrieve approved leave returns `503` with `APPROVED_LEAVE_UNAVAILABLE` and preserves unresolved records for retry.

## Swagger and response handling

Open [Swagger UI](http://127.0.0.1:8000/swagger) or [the OpenAPI JSON](http://127.0.0.1:8000/swagger/swagger.json). In a local environment, execute **Development sign-in** using a seeded email. Copy `data.access_token` to **Authorize** and select **Try it out** on a protected operation. Developers can also issue a personal token using `php artisan api:issue-token {user_id}`.

- Auth and academic responses contain `success`, `message`, `data` and `meta`. Leave, analytics and notification endpoints may include their original payload or pagination inside `data`.
- Audit and user operations return `status`, `title`, `desc`, `timestamp`, `ip_addr` and `data`. A failed verification can carry a discrepancy report.
- CSV and attachment operations stream files. Leave submissions support multipart uploads. API configuration and bearer tokens stay separate from form values.
- `401` requires a new session. `403` indicates a role or record policy. `422` carries field validation errors. Retry rate-limited operations after the interval indicated by Laravel.
- Protected operations include `x-portal-roles` for discovery. The portal reads the spec from the configured backend and sends requests only through its authenticated API transport. Auth operations have dedicated sign-in controls.

## Verify a change

In the frontend run `npm run build`. In the backend run `php artisan test --filter SwaggerDocumentationTest` to compare the registered HTTP methods and paths against the specification and resolve schema references. Laravel's optional tutor faculty segment appears as two concrete OpenAPI paths.

For a browser check, sign in as a student, create an invitation, and redeem it in a separate parent session. Open the parent's overview, then revoke the relationship as the student. As an administrator, open **Activity log**, run **Verify integrity**, and inspect an individual record. Use a disposable database for write tests.

## Deployment

Build the frontend with its deployed API address and Google client ID. For same-origin hosting, route `/api/*`, `/swagger*` and `/vendor/swagger-ui/*` to Laravel before the SPA fallback. For separate origins, serve both over HTTPS and allow the frontend origin in Laravel CORS. Keep database credentials, signing secrets and internal-service tokens on the backend.

The portal uses the repository's Apple HIG-based design system, including labelled controls, visible keyboard focus, light and dark appearances, full-width left-aligned desktop layouts, and a thumb-reachable bottom tab bar with bottom sheets and stacked card lists on mobile. [Apple Design](https://developer.apple.com/design/)
