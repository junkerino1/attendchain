# Module 2 Frontend Integration Guide: Rolling 30s JWT QR Check-In, Phone-Only Guard, Geolocation & IP Flagging, and Attendance Cancellation

This guide describes every change required in **`IP-frontend`** (React + TypeScript + Vite) to integrate the hardened **Module 2 (Attendance Recording & Verification)** backend in `attendchain`.

All routes, headers, request fields, response keys, status codes, error codes, and environment variables below match the Laravel backend verbatim.

---

## 1. Overview & Backend Prerequisites

### What Changed in Module 2

1. **QR JWT-Only Self-Service Check-In**: Manual 6-digit PIN / attendance code entry is disabled for students. Tutors project a rolling short-lived **HS256 JWT QR code** (default **30 seconds** TTL) that wraps the session's active attendance code and version claims.
2. **Mobile Phone-Only Check-In**: Laptop, desktop, tablet, bot, and CLI requests are rejected server-side (`403 MOBILE_DEVICE_REQUIRED`) when `ATTENDANCE_MOBILE_ONLY_CHECK_IN=true`.
3. **Silent Anti-Proxy Validation (IP & Geofence)**: Student check-ins still succeed (`201`), but the backend silently flags suspicious records for **tutors and faculty admins only**:
   - `duplicate_ip` — two or more active self-service check-ins in the same attendance window share a normalized client IP.
   - `outside_geofence` — student GPS coordinates are farther than the class/venue geofence radius (default `50 m`).
   - `location_missing` — class coordinates are configured, and the student omitted GPS coordinates.
   - **Students never see flags, IP addresses, coordinates, or distances** in any endpoint or UI.
4. **Tutor Cancel Attendance**: Tutors can cancel an individual recorded attendance entry (`POST /api/attendance/records/{record}/cancel`), clearing telemetry/flags and automatically recomputing peer `duplicate_ip` flags across the window.

### Backend `.env` Variables

Add or verify the following in the Laravel backend `.env` file (`config/attendance.php`):

```dotenv
# REQUIRED: Dedicated HS256 signing secret for 30s Attendance QR JWTs.
# Must be a 64-hex string (or >= 32-char string) DISTINCT from API_JWT_SECRET and APP_KEY.
# If missing, too short, or reused, QR issuance and check-in fail closed with 503 SERVICE_UNAVAILABLE.
ATTENDANCE_QR_JWT_SECRET=

# Rolling QR JWT lifetime in seconds (clamped server-side to 5..300; default: 30)
ATTENDANCE_QR_ROTATION_SECONDS=30

# Reject laptop/desktop/tablet/CLI check-ins with 403 MOBILE_DEVICE_REQUIRED (default: true)
ATTENDANCE_MOBILE_ONLY_CHECK_IN=true

# Default geofence radius in meters when neither window nor venue sets one (min: 1; default: 50)
ATTENDANCE_GEOFENCE_RADIUS_METERS=50

# Silently flag `location_missing` when class coordinates exist and student omits GPS (default: true)
ATTENDANCE_FLAG_MISSING_LOCATION=true

# Existing M2 prerequisites (must remain configured and stable)
M2_ACADEMIC_TIME_SEMANTICS=malaysia_wall_clock
APP_URL=https://api.your-domain.example
```

Generate a fresh 64-character hex secret for `ATTENDANCE_QR_JWT_SECRET` (do **not** reuse `API_JWT_SECRET` or `APP_KEY`):

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

> **Important (`APP_URL`)**: `QrCheckInStrategy` embeds `config('app.url')` as the JWT `iss` claim and verifies exact equality on check-in. Ensure `APP_URL` is consistent across all backend instances.

### Database Migration

Run the new additive migration before starting the frontend:

```bash
php artisan migrate
```

This applies `database/migrations/2026_12_09_000501_add_geolocation_to_venues_and_attendance_security_columns.php`, adding:
- `venues`: `latitude`, `longitude`, `geofence_radius_meters`
- `attendance_windows`: `class_latitude`, `class_longitude`, `geofence_radius_meters`
- `attendance_records`: `check_in_ip`, `check_in_user_agent`, `check_in_latitude`, `check_in_longitude`, `check_in_location_accuracy_meters`, `distance_from_class_meters`, `is_flagged`, `flag_reasons`, `flag_details` (plus composite indexes on `(attendance_window_id, check_in_ip)` and `(attendance_window_id, is_flagged)`).

### Cloudflare Real-IP Middleware Compatibility

`CheckInContext::fromRequest()` strictly reads Laravel's `$request->ip()` and never manually parses `X-Forwarded-For` or `CF-Connecting-IP`. `AttendanceValidationService::normalizeIp()` also canonicalizes IPv4-mapped IPv6 addresses (`::ffff:a.b.c.d` → `a.b.c.d`). Once your Cloudflare / TrustedProxies middleware rewrites Laravel's request IP, `duplicate_ip` detection automatically evaluates the real client IP with **zero changes in Module 2**.

### HTTPS Requirement (Critical for Mobile Testing & Production)

Mobile browsers require a **Secure Context (`https://`)** for all three student check-in capabilities:
1. **`navigator.mediaDevices.getUserMedia()`** — live camera QR scanning fails on plain `http://<LAN-IP>`.
2. **`navigator.geolocation.getCurrentPosition()`** — GPS lookup is blocked on insecure origins.
3. **Client Hints (`Sec-CH-UA-Mobile`, `Sec-CH-UA-Platform`)** — browsers only honor `Accept-CH` over HTTPS (or `localhost`).

When testing on physical phones during development, serve both `IP-frontend` and Laravel over HTTPS (e.g., Cloudflare Tunnel, ngrok, Tailscale Funnel, or an HTTPS reverse proxy), set `VITE_API_BASE_URL` accordingly, and add the exact frontend origin (`scheme://host[:port]`) to `ATTENDCHAIN_CORS_ALLOWED_ORIGINS` in Laravel `.env`.

### Transport & Envelope Conventions (`IP-frontend`)

- Send `Authorization: Bearer <access_token>` and `Accept: application/json` through `IP-frontend`'s authenticated API client.
- Every `/api/attendance/*` and `/api/venue*` response is wrapped by Laravel's `ApiEnvelope` middleware:
  ```json
  {
    "status": 200,
    "success": true,
    "message": "Request completed successfully.",
    "data": { "...": "..." },
    "meta": { "timestamp": "2026-12-09T03:00:00Z" }
  }
  ```
- Structured check-in business failures (`AttendanceCheckInFailure`) return the same envelope with `success: false` and `data: { code: "<ERROR_CODE>", retry_after_seconds?: number }`.
- Note on role naming: route middleware uses `faculty_admin` (resolved via `UserAccessGatewayInterface` from DB `users.role = 'admin'`), which corresponds to the portal's **Admin** persona.
- Follow `IP-frontend`'s Apple HIG-based design system (labelled controls, visible keyboard focus, light/dark support, bottom sheets and stacked cards on mobile) and keep raw API paths, Swagger links, and internal security telemetry hidden from students.

---

## 2. Breaking & Additive API Contract Changes Summary

| Endpoint | Method | Roles | Type | Old Behavior | New Behavior |
| --- | --- | --- | --- | --- | --- |
| `/api/attendance/check-ins` | `POST` | `student` | **Breaking + Additive** | Accepted `method: "pin"` or `"qr"` from any browser. | Only `method: "qr"` with a signed 30s HS256 JWT `credential` (max 2048 chars). `method: "pin"` or 6-digit codes return `422 QR_JWT_REQUIRED`. Non-phones return `403 MOBILE_DEVICE_REQUIRED`. Accepts optional paired `latitude`, `longitude`, and `location_accuracy_meters`. Prohibits `check_in_ip`, `is_flagged`, `flag_reasons`, `flag_details`, `distance_from_class_meters`. Returns `201` with `data: { record, session }` (student record omits flags/telemetry) + header `Accept-CH: Sec-CH-UA-Mobile, Sec-CH-UA-Platform`. |
| `/api/attendance/sessions/{session}/check-ins` | `POST` | `student` | **Breaking + Additive** | Accepted `method: "pin"` or `"qr"` from any browser. | Same QR JWT-only, phone-only, and optional GPS rules as central check-in. Returns `201` with `data: AttendanceRecordStudent` directly (unwrapped record, not `{ record, session }`) + `Accept-CH` header. |
| `/api/attendance/sessions/{session}/credentials` | `GET` | `tutor` | **Breaking + Additive** | Returned static/legacy QR payload alongside 6-digit PIN. | Returns `data.self_service_mode: "qr_jwt_only"`, `data.server_time`, and `data.qr` as a short-lived HS256 JWT object (`token`, `credential`, `token_type: "JWT"`, `algorithm: "HS256"`, `issued_at`, `expires_at`, `ttl_seconds`, `rotation_seconds`). Also returns `attendance_code` / `attendance_code_expires_at` (plus legacy `pin` / `pin_expires_at` — **do not show as student check-in fallback**). Fails with `503 SERVICE_UNAVAILABLE` if `ATTENDANCE_QR_JWT_SECRET` is invalid/missing. |
| `/api/attendance/sessions/{session}/pin/regenerate` | `POST` | `tutor` | **Additive / Enhanced** | Rotated PIN & credential version (`throttle:6,1`). | Increments `pin_version` & `credential_version`, immediately invalidating all previously issued QR JWTs (old tokens fail with `422 EXPIRED_CREDENTIAL`), and returns the new credentials payload with a fresh JWT. |
| `/api/attendance/sessions/{session}/open` | `POST` | `tutor` | **Additive** | Empty body only (`throttle:6,1`). | Accepts optional paired `latitude` (`-90..90`), `longitude` (`-180..180`), and `geofence_radius_meters` (`1..5000`). Falls back to venue coords/radius, then default `50 m`. Returns `201` `AttendanceWindowStaff` including `class_latitude`, `class_longitude`, `geofence_radius_meters`. |
| `/api/attendance/sessions` & `/api/attendance/sessions/{session}` | `GET` | `student`, `tutor`, `faculty_admin` | **Additive** | No `flagged` count, no `class_location`, no `capabilities.cancel`. | Adds `capabilities.cancel` (boolean). For **staff (`tutor`/`admin`) only**: adds `attendance_counts.flagged`, `class_location`, and window geolocation fields. `GET /sessions/{session}` also sends `Accept-CH: Sec-CH-UA-Mobile, Sec-CH-UA-Platform`. |
| `/api/attendance/sessions/{session}/roster` & `/api/attendance/records` & `/api/attendance/records/{record}` | `GET` | Roster: `tutor`, `faculty_admin`; Records: all 3 | **Additive + Security** | No flag filter or telemetry fields. | Accepts `?flagged=1` / `?flagged=0` for `tutor`/`admin` (**`403` for students**). Staff responses include `is_flagged`, `flag_reasons`, `flag_details`, `check_in_ip`, `check_in_location`, `distance_from_class_meters`; student responses omit all six keys. |
| `/api/attendance/my-overview` & `/api/attendance/my-records` | `GET` | `student` | **Security** | Standard student reads. | Rejects any `?flagged` query param (even empty `?flagged=`) with `403`. Never exposes flag or telemetry fields. |
| `/api/attendance/records/{record}/changes` | `GET` | `student`, `tutor`, `faculty_admin` | **Security** | Returned raw `before_values` / `after_values`. | Strips restricted telemetry/flag keys from `before_values` and `after_values` for students; full snapshots remain for staff. |
| `/api/attendance/records/{record}/cancel` | `POST` | `tutor` | **New Endpoint** | Did not exist. | Cancels a student's recorded attendance (`reason`, `version`, optional `mark_absent`). Resets to `unresolved` on open windows (or `absent` if `mark_absent: true` or window is finalized), clears telemetry/flags, recomputes peer `duplicate_ip` flags, logs `attendance.cancelled`, and returns `200` updated `AttendanceRecordStaff`. |
| `/api/venue`, `/api/venue/{venue}`, `POST /api/venue`, `PUT /api/venue` | `GET`, `POST`, `PUT` | `admin` | **Additive** | No geolocation columns. | `POST`/`PUT` accept optional paired `latitude`, `longitude`, and `geofence_radius_meters` (`1..5000`). `GET` / `POST` / `PUT` return `latitude`, `longitude`, `geofence_radius_meters` on venue objects. |

> **Rate Limits**: All `/api/attendance/*` routes enforce `throttle:60,1` (60 req/min). `POST /sessions/{session}/open` and `POST /sessions/{session}/pin/regenerate` additionally enforce `throttle:6,1`. `POST /api/venue` and `PUT /api/venue` enforce `throttle:30,1`.

---

## 3. TypeScript Types

Copy into `IP-frontend` (for example, `src/types/attendance.ts`):

```ts
export interface ApiEnvelope<T> {
  status: number;
  success: boolean;
  message: string;
  data: T;
  meta: {
    timestamp: string; // UTC ISO-8601
  };
}

export type AttendanceOutcome = 'present' | 'late' | 'absent' | 'excused';
export type AttendanceVerificationStatus = 'pending' | 'verified';
export type AttendanceRecordingMethod = 'qr' | 'pin' | 'manual' | 'leave' | 'automatic';
export type AttendanceWindowState = 'not_opened' | 'open' | 'closed';

export type AttendanceFlagReason =
  | 'duplicate_ip'
  | 'outside_geofence'
  | 'location_missing';

export interface DuplicateIpFlagDetail {
  ip: string;
  shared_count: number;
  peer_student_ids: number[];
}

export interface OutsideGeofenceFlagDetail {
  distance_meters: number;
  allowed_radius_meters: number;
  student_latitude: number;
  student_longitude: number;
  class_latitude: number;
  class_longitude: number;
}

export interface LocationMissingFlagDetail {
  allowed_radius_meters: number;
  class_latitude: number;
  class_longitude: number;
}

export interface AttendanceFlagDetails {
  duplicate_ip?: DuplicateIpFlagDetail;
  outside_geofence?: OutsideGeofenceFlagDetail;
  location_missing?: LocationMissingFlagDetail;
}

export interface AttendanceCheckInLocation {
  latitude: number;
  longitude: number;
  accuracy_meters: number | null;
}

export interface AttendanceDemonstrationProvenance {
  generator: string;
  run_id: string;
  synthetic: boolean;
  reference_date: string;
  week: number;
  notice: string;
}

/** Returned to authenticated students (never contains flags, IP, or GPS telemetry). */
export interface AttendanceRecordStudent {
  id: number;
  student_id: number;
  student_number?: string;
  student_name?: string;
  class_session_id: number;
  outcome: AttendanceOutcome | null;
  verification_status: AttendanceVerificationStatus;
  recording_method: AttendanceRecordingMethod | null;
  checked_in_at: string | null;
  recorded_at: string | null;
  verified_at: string | null;
  version: number;
  demonstration: AttendanceDemonstrationProvenance | null;
}

/** Returned to authenticated tutors and faculty admins. */
export interface AttendanceRecordStaff extends AttendanceRecordStudent {
  is_flagged: boolean;
  flag_reasons: AttendanceFlagReason[];
  flag_details: AttendanceFlagDetails | null;
  check_in_ip: string | null;
  check_in_location: AttendanceCheckInLocation | null;
  distance_from_class_meters: number | null;
}

export interface AttendanceSessionDetail {
  student_id: number;
  session_id: number;
  course_code: string;
  course_name: string;
  class_code: string;
  class_type: string;
  session_date: string; // YYYY-MM-DD
  venue_code: string | null;
  status: string;
  starts_at: string;
  ends_at: string;
  demonstration: AttendanceDemonstrationProvenance | null;
  attendance_status: AttendanceOutcome | 'unresolved';
  verification_status: AttendanceVerificationStatus;
  checked_in_at: string | null;
  official_reportable: boolean;
}

/** `data` payload of GET /api/attendance/sessions/{session}/credentials and POST .../pin/regenerate */
export interface AttendanceCredentialsResponse {
  window_id: number;
  session_id: number;
  server_time: string; // UTC ISO-8601
  pin_expires_at: string;
  /** Legacy/reference only — NEVER expose as a manual student check-in fallback. */
  pin: string;
  /** Legacy/reference only — NEVER expose as a manual student check-in fallback. */
  attendance_code: string;
  attendance_code_expires_at: string;
  self_service_mode: 'qr_jwt_only';
  qr: {
    token: string;
    credential: string;
    token_type: 'JWT';
    algorithm: 'HS256';
    issued_at: string; // UTC ISO-8601
    expires_at: string; // UTC ISO-8601
    ttl_seconds: number;
    rotation_seconds: number;
  };
}

/** Request body for POST /api/attendance/check-ins and POST /api/attendance/sessions/{session}/check-ins */
export interface QrCheckInPayload {
  method: 'qr';
  credential: string; // Scanned HS256 JWT (max 2048 chars)
  /** Must be provided as a pair if present (-90..90). Omit both if GPS unavailable/denied. */
  latitude?: number | null;
  /** Must be provided as a pair if present (-180..180). Omit both if GPS unavailable/denied. */
  longitude?: number | null;
  /** Optional browser GeolocationCoordinates.accuracy in meters (0..100000). */
  location_accuracy_meters?: number | null;
}

/** `data` payload of POST /api/attendance/check-ins (201) */
export interface CentralCheckInResponse {
  record: AttendanceRecordStudent;
  session: AttendanceSessionDetail;
}

/** Request body for POST /api/attendance/sessions/{session}/open */
export interface OpenAttendancePayload {
  /** Optional override; must be paired with longitude (-90..90). */
  latitude?: number | null;
  /** Optional override; must be paired with latitude (-180..180). */
  longitude?: number | null;
  /** Optional override in meters (integer 1..5000). */
  geofence_radius_meters?: number | null;
}

/** Request body for POST /api/attendance/sessions/{session}/manual-records */
export interface ManualAttendancePayload {
  student_id: number;
  outcome: AttendanceOutcome;
  /** Trimmed length 10..1000, must contain at least one letter. */
  reason: string;
}

/** Request body for PATCH /api/attendance/records/{record} */
export interface CorrectAttendancePayload {
  outcome: AttendanceOutcome;
  /** Trimmed length 10..1000, must contain at least one letter. */
  reason: string;
  version: number;
}

/** Request body for POST /api/attendance/records/{record}/cancel (NEVER include `outcome`) */
export interface CancelAttendancePayload {
  /** Trimmed length 10..1000, must contain at least one letter. */
  reason: string;
  version: number;
  /**
   * Open window: false/omitted resets to unresolved (student may re-scan); true marks absent.
   * Finalized window: backend always marks absent regardless of this flag.
   */
  mark_absent?: boolean | null;
}

export interface ClassLocation {
  latitude: number | null;
  longitude: number | null;
  radius_meters: number;
  configured: boolean;
}

export interface AttendanceWindowStudent {
  id: number;
  class_session_id: number;
  is_demonstration: boolean;
  state: AttendanceWindowState;
  schedule_timezone: string;
  schedule_semantics: string;
  scheduled_starts_at: string;
  scheduled_ends_at: string;
  first_opened_at: string | null;
  late_deadline_at: string | null;
  correction_deadline_at: string;
  closed_at: string | null;
  roster_frozen_at: string | null;
  finalized_at: string | null;
  suspended_at: string | null;
}

export interface AttendanceWindowStaff extends AttendanceWindowStudent {
  class_latitude: number | null;
  class_longitude: number | null;
  geofence_radius_meters: number | null;
}

export interface AttendanceCountsStaff {
  total: number;
  present: number;
  late: number;
  absent: number;
  excused: number;
  pending: number;
  flagged: number;
}

export interface AttendanceSessionCapabilities {
  open: boolean;
  manual: boolean;
  close: boolean;
  finalize: boolean;
  verify: boolean;
  correct: boolean;
  cancel: boolean;
  credentials: boolean;
  review: boolean;
}

/** Request body for POST /api/venue and PUT /api/venue */
export interface VenuePayload {
  code: string; // max 30 chars; unique on POST, existing code identifier on PUT
  venue_type: 'hall' | 'classroom' | 'lab';
  capacity: number; // integer >= 1
  access_type: 'all';
  /** Optional; must be paired with longitude (-90..90). Pass null on PUT to clear. */
  latitude?: number | null;
  /** Optional; must be paired with latitude (-180..180). Pass null on PUT to clear. */
  longitude?: number | null;
  /** Optional integer 1..5000 (defaults to 50m at runtime if null). */
  geofence_radius_meters?: number | null;
}

export interface VenueRecord {
  id: number;
  code: string;
  venue_type: 'hall' | 'classroom' | 'lab';
  capacity: number;
  access_type: 'all';
  latitude: number | null;
  longitude: number | null;
  geofence_radius_meters: number | null;
  availability_status?: 'available' | 'unavailable';
  unavailabilities?: Array<{
    id: number;
    start_at: string;
    end_at: string;
    reason: string | null;
    status: 'expired' | 'upcoming' | 'active';
  }>;
}

export type AttendanceCheckInErrorCode =
  | 'QR_JWT_REQUIRED'
  | 'INVALID_QR'
  | 'EXPIRED_CREDENTIAL'
  | 'MOBILE_DEVICE_REQUIRED'
  | 'ALREADY_RECORDED'
  | 'NOT_ELIGIBLE'
  | 'ATTENDANCE_CLOSED'
  | 'ATTENDANCE_NOT_OPEN'
  | 'SESSION_CANCELLED'
  | 'SESSION_SUSPENDED'
  | 'RATE_LIMIT_EXCEEDED'
  | 'SERVICE_UNAVAILABLE'
  | 'NO_ACTIVE_SESSION';

export interface AttendanceCheckInErrorResponse {
  status: number;
  success: false;
  message: string;
  data: {
    code: AttendanceCheckInErrorCode;
    retry_after_seconds?: number;
  };
  meta: {
    timestamp: string;
  };
}
```

---

## 4. Screen-by-Screen Frontend Modifications

### A. Admin Venue Management (`GET /api/venue`, `GET /api/venue/{venue}`, `POST /api/venue`, `PUT /api/venue`)

**Where in `IP-frontend`**: `Admin → Venues` (create/edit venue drawer or modal).

1. **Read & Display Geolocation Columns**:
   - `GET /api/venue` returns `data.venues` (and `GET /api/venue/{venue}` returns `data.venue`), where each item now includes `latitude`, `longitude`, and `geofence_radius_meters`.
   - Display a compact badge in the venues table: e.g., `Geofence: 50 m` when both coordinates are set, or `No GPS pin` when `latitude === null || longitude === null`.
2. **Add Optional Form Inputs on Create (`POST /api/venue`) and Edit (`PUT /api/venue`)**:
   - **Latitude**: numeric input (`step="0.0000001"`, range `-90` to `90`).
   - **Longitude**: numeric input (`step="0.0000001"`, range `-180` to `180`).
   - **Geofence Radius (meters)**: integer input (`min="1"`, `max="5000"`, placeholder `"50 (default)"`).
3. **Validation & Payload Rules**:
   - **Paired coordinates**: Backend enforces `required_with:longitude` on `latitude` and `required_with:latitude` on `longitude`. Validate client-side that either **both** are provided or **both** are blank.
   - **Clearing coordinates on `PUT /api/venue`**: Remember `PUT /api/venue` still requires `code`, `venue_type`, `capacity`, and `access_type` (`"all"`), and uses `code` to look up the venue. To remove previously saved coordinates, explicitly send `latitude: null, longitude: null` (omitting keys leaves existing DB columns unchanged).
   - **422 error shape**: `VenueController` returns `{ status: 422, success: false, data: { status: "invalid_input", errors: { latitude?: string[], longitude?: string[], geofence_radius_meters?: string[] } } }`. Map field errors from `data.errors` to the corresponding inputs.
4. **UX Tip (Map Pin / Campus Presets)**:
   - Add a **"Use My Current Location"** button (`navigator.geolocation.getCurrentPosition`) and/or a **campus building preset picker** (e.g., Block A/B/C/DK coordinates) or interactive Leaflet/OpenStreetMap pin selector so admins do not have to type 7-decimal coordinates by hand.

---

### B. Tutor Open Session & Live 30s JWT QR Projector Screen

**Where in `IP-frontend`**: `Tutor → Attendance → Session Detail / Live Projector`.

#### 1. Opening a Session (`POST /api/attendance/sessions/{session}/open`)

- Inspect `session.class_location` returned by `GET /api/attendance/sessions/{session}`:
  - If `class_location.configured === true`: pre-fill the optional location accordion with `class_location.latitude`, `class_location.longitude`, and `class_location.radius_meters` (defaulting to venue settings — no need to send overrides unless the tutor changes them).
  - If `class_location.configured === false`: display a non-blocking amber warning badge:
    > **"Venue coordinates not set — geofence checks will be skipped unless you set a class location below."**
    Offer a quick **"Use Current Location"** button to populate `latitude` / `longitude` (and optional `geofence_radius_meters` `1..5000`) in the `POST /api/attendance/sessions/{session}/open` request body.
- Only show the Open button when `session.capabilities.open === true` (available from 15 minutes before `starts_at` until `ends_at`).
- Note that `POST /sessions/{session}/open` is throttled at `6/min`; disable the submit button while pending.

#### 2. Rendering & Auto-Refreshing the 30-Second Rolling JWT QR Code

- Fetch `GET /api/attendance/sessions/{session}/credentials` whenever `session.capabilities.credentials === true` (i.e., `attendance_status === "open"`).
- **Render the QR code directly from `data.qr.token`** (e.g., using `qrcode.react` `<QRCodeSVG value={creds.qr.token} size={320} level="M" includeMargin />`).
  - Use error correction level `"M"` or `"L"` (JWTs are ~330–400 chars; `"H"` makes the QR unnecessarily dense for classroom projectors).
- **CRITICAL SECURITY UI RULE**: Do **NOT** display `data.pin` or `data.attendance_code` as a student check-in fallback or manual entry option. Self-service mode is strictly `qr_jwt_only`; showing a 6-digit code confuses students and fails with `422 QR_JWT_REQUIRED`.
- **Clock-Skew-Safe Countdown & Proactive Refresh Loop**:
  - Compute server clock offset `skewMs = Date.parse(creds.server_time) - Date.now()` so drifted projector laptops never miscalculate remaining TTL.
  - Refresh proactively **4–5 seconds before `creds.qr.expires_at`** (e.g., at ~25s of a 30s cycle) so students mid-scan never hit a stale token.
  - **Stop condition**: If `Date.parse(creds.qr.expires_at) >= Date.parse(window.scheduled_ends_at)` (the final <30s slice of class), let the countdown reach zero and transition the UI to "Session Ended" instead of polling `409`.
  - Keep `credentials` calls well within `throttle:60,1` (~2–3 req/min on a 30s cycle) and pause polling when `document.hidden === true` (refresh immediately on `visibilitychange` back to visible).

```tsx
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ApiEnvelope, AttendanceCredentialsResponse } from '../types/attendance';

const REFRESH_LEAD_MS = 4500; // Refresh 4.5s before JWT expiry

export function useRollingAttendanceQr(
  sessionId: number,
  canFetch: boolean,
  scheduledEndsAtIso: string | null,
  apiFetch: <T>(path: string, init?: RequestInit) => Promise<ApiEnvelope<T>>,
) {
  const [creds, setCreds] = useState<AttendanceCredentialsResponse | null>(null);
  const [secondsLeft, setSecondsLeft] = useState<number>(0);
  const [error, setError] = useState<string | null>(null);
  const [isRefreshing, setIsRefreshing] = useState(false);
  const [isRegenerating, setIsRegenerating] = useState(false);

  const skewMsRef = useRef(0);
  const refreshTimerRef = useRef<number | null>(null);

  const scheduleNextRefresh = useCallback(
    (next: AttendanceCredentialsResponse) => {
      if (refreshTimerRef.current) window.clearTimeout(refreshTimerRef.current);

      const expiresAtMs = Date.parse(next.qr.expires_at);
      const serverNowMs = Date.parse(next.server_time);
      skewMsRef.current = serverNowMs - Date.now();

      // If this token already runs to the end of the class, do not schedule another fetch.
      const sessionEndsMs = scheduledEndsAtIso ? Date.parse(scheduledEndsAtIso) : Infinity;
      if (expiresAtMs >= sessionEndsMs) return;

      const delayMs = Math.max(2000, expiresAtMs - serverNowMs - REFRESH_LEAD_MS);
      refreshTimerRef.current = window.setTimeout(() => {
        if (!document.hidden) void loadCredentials();
      }, delayMs);
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [scheduledEndsAtIso],
  );

  const loadCredentials = useCallback(async () => {
    if (!canFetch) return;
    setIsRefreshing(true);
    try {
      const res = await apiFetch<AttendanceCredentialsResponse>(
        `/attendance/sessions/${sessionId}/credentials`,
      );
      setCreds(res.data);
      setError(null);
      scheduleNextRefresh(res.data);
    } catch (err: any) {
      setError(err?.message ?? 'Unable to load live attendance QR code.');
    } finally {
      setIsRefreshing(false);
    }
  }, [apiFetch, canFetch, scheduleNextRefresh, sessionId]);

  const regenerateQr = useCallback(async () => {
    setIsRegenerating(true);
    try {
      const res = await apiFetch<AttendanceCredentialsResponse>(
        `/attendance/sessions/${sessionId}/pin/regenerate`,
        { method: 'POST' },
      );
      setCreds(res.data);
      setError(null);
      scheduleNextRefresh(res.data);
    } catch (err: any) {
      setError(err?.message ?? 'Unable to regenerate QR code. Please wait a moment.');
    } finally {
      setIsRegenerating(false);
    }
  }, [apiFetch, scheduleNextRefresh, sessionId]);

  // Initial load + refresh on tab focus
  useEffect(() => {
    if (!canFetch) {
      setCreds(null);
      return;
    }
    void loadCredentials();

    const onVisibilityChange = () => {
      if (!document.hidden) void loadCredentials();
    };
    document.addEventListener('visibilitychange', onVisibilityChange);
    return () => {
      document.removeEventListener('visibilitychange', onVisibilityChange);
      if (refreshTimerRef.current) window.clearTimeout(refreshTimerRef.current);
    };
  }, [canFetch, loadCredentials]);

  // Smooth countdown progress ticker (uses server clock skew)
  useEffect(() => {
    if (!creds) {
      setSecondsLeft(0);
      return;
    }
    const expiresAtMs = Date.parse(creds.qr.expires_at);
    const updateTick = () => {
      const serverNow = Date.now() + skewMsRef.current;
      setSecondsLeft(Math.max(0, Math.ceil((expiresAtMs - serverNow) / 1000)));
    };
    updateTick();
    const id = window.setInterval(updateTick, 250);
    return () => window.clearInterval(id);
  }, [creds]);

  return {
    creds,
    secondsLeft,
    totalSeconds: creds?.qr.rotation_seconds ?? 30,
    isRefreshing,
    isRegenerating,
    error,
    reload: loadCredentials,
    regenerateQr,
  };
}
```

#### 3. Instant Invalidation ("Regenerate QR Now")

- Provide a **"Regenerate QR Now"** button calling `POST /api/attendance/sessions/{session}/pin/regenerate`.
- This bumps `pin_version` and `credential_version`, immediately invalidating any photo/screenshot of the previous QR even before its 30s TTL elapses.
- Respect `throttle:6,1`: show a brief 10-second button cooldown or handle `429` cleanly.

---

### C. Student Phone-Only QR Check-In Screen

**Where in `IP-frontend`**: `Student → Attendance → Check In`.

#### 1. Remove Manual PIN / Attendance Code Entry Completely

- Delete any "Enter 6-digit PIN" / "Enter Attendance Code" tab, text input, and submit handler.
- Remove any option to paste a QR string or upload a QR image from the photo gallery.

#### 2. Client-Side Phone-Only Guard (Backed by Server `403 MOBILE_DEVICE_REQUIRED`)

Before initializing the camera, check whether the student is on a mobile phone. On laptops, desktops, and tablets, render a clear Apple HIG empty-state screen (**"Open on Your Mobile Phone"** — *"Attendance check-in requires your phone camera. Open this portal on your smartphone to scan the classroom QR code."*).

```ts
export function isLikelyMobilePhone(): boolean {
  if (typeof window === 'undefined' || typeof navigator === 'undefined') return false;

  // 1. User-Agent Client Hints (Chromium on Android/Desktop)
  const uaData = (navigator as Navigator & {
    userAgentData?: { mobile?: boolean; platform?: string };
  }).userAgentData;
  if (uaData) {
    if (uaData.mobile === false) return false;
    const platform = (uaData.platform ?? '').toLowerCase();
    if (['windows', 'macos', 'linux', 'chrome os', 'chromium os'].includes(platform)) {
      return false;
    }
  }

  const ua = navigator.userAgent || '';

  // 2. Reject tablets (including iPadOS 13+ reporting Macintosh + multi-touch)
  const isIpadDesktopMode = /macintosh/i.test(ua) && navigator.maxTouchPoints > 1;
  if (
    isIpadDesktopMode ||
    /\b(ipad|tablet|playbook|kindle|silk|nexus\s*(7|9|10)|sm-t\d+|gt-p\d+|mediapad|lenovo\s*tab|pixel\s*tablet)\b/i.test(ua)
  ) {
    return false;
  }

  // 3. Reject desktop OS tokens (preserving iPhone's "like Mac OS X")
  if (/\bwindows\s+nt\b/i.test(ua) && !/\b(windows\s+phone|iemobile)\b/i.test(ua)) return false;
  if (/\b(macintosh|intel\s+mac\s+os\s+x|x11|cros|ubuntu|win64|wow64|x86_64)\b/i.test(ua)) {
    return false;
  }

  // 4. Positive phone signals + coarse pointer sanity check
  const isAndroidPhone = /\bandroid\b/i.test(ua) && /\bmobile\b/i.test(ua);
  const isIphone = /\b(iphone|ipod)\b/i.test(ua);
  const isOtherPhone = /\b(windows\s+phone|iemobile|blackberry|bb10|opera\s+mini|opera\s+mobi|fennec|mobile\s+safari)\b/i.test(ua);
  const isHarmonyPhone = /\b(harmonyos|openharmony)\b/i.test(ua) && /\b(phone|mobile)\b/i.test(ua);
  const hasCoarsePointer = window.matchMedia?.('(pointer: coarse)').matches ?? true;

  return (isIphone || isAndroidPhone || isOtherPhone || isHarmonyPhone) && hasCoarsePointer;
}
```

> **Authoritative Enforcement**: This client check is strictly for UX. The backend's `AttendanceDeviceGuard` independently verifies `Sec-CH-UA-Mobile`, `Sec-CH-UA-Platform`, and `User-Agent` and rejects non-phones with `403 MOBILE_DEVICE_REQUIRED`. Note that iOS Safari users who toggled **"Request Desktop Website"** send a macOS User-Agent and will be rejected — include a short hint to disable Request Desktop Website in the error message.

#### 3. Live Camera-Only QR Scanner + Geolocation Capture

- Open the rear camera exclusively with `{ video: { facingMode: { ideal: 'environment' } } }` (using `html5-qrcode`, `@yudiel/react-qr-scanner`, or `jsqr` on a `<video>` stream). Do **not** enable file-input scanning (`scanFile`) or manual paste fields.
- **Start GPS capture as soon as the check-in screen opens** (and optionally refresh before submitting) so the GPS fix is ready by the time the QR decodes:

```ts
export interface CapturedLocation {
  latitude: number;
  longitude: number;
  location_accuracy_meters: number | null;
}

export function captureBrowserLocation(): Promise<CapturedLocation | null> {
  if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
    return Promise.resolve(null);
  }

  return new Promise((resolve) => {
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const { latitude, longitude, accuracy } = pos.coords;
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
          resolve(null);
          return;
        }
        resolve({
          latitude,
          longitude,
          location_accuracy_meters:
            Number.isFinite(accuracy) && accuracy >= 0 && accuracy <= 100000
              ? Number(accuracy.toFixed(2))
              : null,
        });
      },
      () => {
        // Permission denied, position unavailable, or timeout -> submit check-in without coordinates.
        // NEVER warn the student that they will be flagged!
        resolve(null);
      },
      {
        enableHighAccuracy: true,
        timeout: 10000,
        maximumAge: 0,
      },
    );
  });
}
```

- **Submitting the Check-In**:
  - Prefer **Central Check-In** (`POST /api/attendance/check-ins`) when scanning from the general student Check-In screen (the backend resolves the session from the signed JWT `wid`/`sid` claims and returns `201` with `data: { record, session }`).
  - Use **Session-Scoped Check-In** (`POST /api/attendance/sessions/{session}/check-ins`) only when scanning from inside a specific session view (returns `201` with `data: AttendanceRecordStudent` directly).
  - Build the payload cleanly — **only include `latitude` and `longitude` together**, and never send prohibited keys (`student_id`, `session_id`, `outcome`, `check_in_ip`, `is_flagged`, etc.):

```ts
const payload: QrCheckInPayload = {
  method: 'qr',
  credential: scannedJwt.trim(),
  ...(location
    ? {
        latitude: location.latitude,
        longitude: location.longitude,
        ...(location.location_accuracy_meters !== null
          ? { location_accuracy_meters: location.location_accuracy_meters }
          : {}),
      }
    : {}),
};
```

- **Graceful Denied-GPS Handling (Silent Flagging Rule)**:
  - If the student denies location permission or GPS times out, **still allow the QR scan and submit without `latitude`/`longitude`/`location_accuracy_meters`**.
  - Do **NOT** block submission, do **NOT** show a red warning, and do **NOT** tell the student they will be flagged or investigated. At most, before asking for permission, use neutral system copy (e.g., *"Allow location access to help verify classroom check-in"*). Once submitted, show only the standard confirmation (`Present` / `Late` + timestamp).

#### 4. Complete Error-Code-to-UI-Message Mapping Table

Always inspect `errorResponse.data?.code` **first** (some state errors return `409` on session-scoped check-in and `422` on central expired-token fallback, while `code` is always stable).

| `data.code` | HTTP Status | User-Facing Student Message | Recommended UI Action |
| --- | --- | --- | --- |
| `QR_JWT_REQUIRED` | `422` | *"Code-only check-in is disabled. Please scan the live QR code shown by your tutor."* | Resume live camera scanner. |
| `INVALID_QR` | `422` | *"Invalid attendance QR code. Please point your camera at the official classroom QR code."* | Resume live camera scanner. |
| `EXPIRED_CREDENTIAL` | `422` | *"This QR code has expired. Wait a moment for the screen to refresh and scan the latest QR code."* | Keep camera open; allow immediate re-scan. |
| `MOBILE_DEVICE_REQUIRED` | `403` | *"Attendance check-in is only allowed on a mobile phone. Please open this page on your smartphone (and turn off 'Request Desktop Website' if enabled)."* | Stop camera; display phone-only screen. |
| `ALREADY_RECORDED` | `409` | *"Your attendance for this class has already been recorded."* | Stop camera; link to student's attendance receipt/history. |
| `NOT_ELIGIBLE` | `403` | *"You are not enrolled in the attendance roster for this class session."* | Stop camera; prompt student to confirm class/group with tutor. |
| `ATTENDANCE_CLOSED` | `409` / `422` | *"This attendance session has closed. Please speak with your tutor if you attended."* | Stop camera; show closed state. |
| `ATTENDANCE_NOT_OPEN` | `409` / `422` | *"Attendance has not been opened by your tutor yet."* | Offer **"Try Again"** button. |
| `SESSION_CANCELLED` | `409` / `422` | *"This class session has been cancelled."* | Stop camera; return to timetable. |
| `SESSION_SUSPENDED` | `409` / `422` | *"Attendance check-in for this class is temporarily unavailable. Please check with your tutor."* | Stop camera. |
| `SERVICE_UNAVAILABLE` | `503` / `422` | *"Attendance check-in is temporarily unavailable. Please try again shortly or inform your tutor."* | Show retry button; log to monitoring. |
| `RATE_LIMIT_EXCEEDED` *(or HTTP `429`)* | `429` | *"Too many check-in attempts. Please wait {retry_after_seconds}s before trying again."* | Disable scan submission using `data.retry_after_seconds` (note: cross-origin `fetch()` cannot read `Retry-After` unless added to `config/cors.php` `exposed_headers`). |
| `NO_ACTIVE_SESSION` | `422` | *"No active attendance session matched this QR code. Please check with your tutor."* | Resume camera scanner. |
| *(Laravel field validation, no `data.code`)* | `422` | *"Check-in request could not be processed. Please scan the QR code again."* | Log field errors in dev; retry without malformed optional fields. |

#### 5. Student Flag Invisibility Rule (Mandatory)

- **Never** render any flag badge, suspicious indicator, IP address, GPS coordinate, or distance metric anywhere in Student views (`Check In`, `My Attendance`, `Session Detail`, `Record Change History`).
- **Never** append `?flagged=...` (not even `?flagged=` empty or invalid) to student requests (`GET /api/attendance/my-overview`, `GET /api/attendance/my-records`, `GET /api/attendance/records`, `GET /api/attendance/records/{record}/changes`, `GET /api/attendance/analytics-summary`). `AttendanceReportRequest::authorize()` rejects any non-staff request carrying `flagged` with **`403 Forbidden`** before validation. *(For tutors/admins, both `?flagged=1`/`0` and `?flagged=true`/`false` are accepted.)*

---

### D. Tutor / Lecturer Roster, Flag Inspection, Manual Marking & Cancel Attendance UI

**Where in `IP-frontend`**: `Tutor → Attendance → Sessions` & `Session Roster` (and read-only visibility in `Admin → Attendance` for Faculty Admins).

> **Role Permission Note**: Both **Tutors** and **Faculty Admins** receive flag metadata, `attendance_counts.flagged`, `class_location`, and `?flagged=1` filtering. However, **only authorized Tutors** receive `capabilities.open / manual / correct / cancel / close / finalize / verify = true`; gate all mutating buttons strictly on `session.capabilities.*` so Faculty Admins see a clean read-only inspection view.

#### 1. Session List & Session Header

- On `GET /api/attendance/sessions` and `GET /api/attendance/sessions/{session}`:
  - When `session.attendance_counts && session.attendance_counts.flagged > 0`, show a prominent warning pill (e.g., `⚠ 3 Flagged`) that deep-links to the roster pre-filtered to `?flagged=1`.
  - Show a compact geofence indicator from `session.class_location`:
    - `configured === true`: e.g., `Geofence: ${class_location.radius_meters} m`
    - `configured === false`: subtle muted label `No venue GPS configured`

#### 2. Roster & Records Table — Flag Filtering & Expandable Detail Drawer

- **Filter Control**: Add a **"Flagged only"** toggle/chip on:
  - `GET /api/attendance/sessions/{session}/roster?flagged=1`
  - `GET /api/attendance/records?flagged=1`
  - Omit the `flagged` param when showing all records (or pass `flagged=0` if you offer an explicit "Unflagged only" filter).
- **Per-Row Warning Badges**: For any row where `record.is_flagged === true`, render one badge per entry in `record.flag_reasons`:

| `flag_reasons` value | Suggested Badge Label | Severity Tone |
| --- | --- | --- |
| `duplicate_ip` | `Shared IP` | Red / Destructive |
| `outside_geofence` | `Outside Geofence` | Orange / Warning |
| `location_missing` | `No GPS` | Amber / Caution |

- **Expandable Flag Detail Drawer / Bottom Sheet**: Clicking a flagged badge or row opens a detail panel showing:
  - **Client IP**: `record.check_in_ip ?? "Unavailable"`
  - **If `flag_details?.duplicate_ip`**:
    - `Shared by ${shared_count} students on IP ${ip}`
    - List `peer_student_ids` (resolve each ID against the loaded roster to show `student_name` and `student_number`, falling back to `Student #${id}` if paginated on another page).
  - **If `flag_details?.outside_geofence`**:
    - Distance: `${distance_meters.toFixed(1)} m` vs allowed `${allowed_radius_meters} m` (also available as top-level `record.distance_from_class_meters`).
    - Student coordinates: `record.check_in_location` (`latitude`, `longitude`, `accuracy_meters` e.g. `±12 m`).
    - Class coordinates: `class_latitude`, `class_longitude` (or `session.class_location`).
    - Optional "Open in Maps" link comparing class pin and student pin.
  - **If `flag_details?.location_missing`**:
    - *"Student checked in without sharing GPS coordinates while class geofence (`${allowed_radius_meters} m`) is active."*
  - **Unflagged check-in telemetry**: Even when `is_flagged === false`, tutors can inspect `check_in_ip`, `distance_from_class_meters`, and `check_in_location` inside the row detail drawer for full transparency.

#### 3. Manual Help to Mark or Correct Student Attendance

When a student cannot scan (e.g., dead battery, broken camera, no smartphone), tutors mark or adjust attendance from the roster row:

| Row State | Capability Guard | Endpoint | Request Body | Notes |
| --- | --- | --- | --- | --- |
| **Unresolved** (`record.outcome === null`) | `session.capabilities.manual === true` | `POST /api/attendance/sessions/{session}/manual-records` (`201`) | `{ student_id, outcome, reason }` | Works even if no window was opened yet (backend freezes a manual roster automatically). If a record already has an outcome, backend returns `409`. |
| **Already Recorded** (`record.outcome !== null`) | `session.capabilities.correct === true` | `PATCH /api/attendance/records/{record}` (`200`) | `{ outcome, reason, version: record.version }` | Preserves original `checked_in_at` / `recording_method`, sets `verification_status` to `"verified"` and records the acting tutor and verification time, increments `version`. Stale `version` returns `409`. |

- **Shared Reason Validation**: Both endpoints trim `reason` and require **10 to 1,000 characters** containing **at least one letter** (`/\p{L}/u`). Enforce this in the form UI with a live character counter before submit.
- **Outcome `'excused'`**: Only succeeds if the student has an applicable committed approved leave (`422` otherwise). Display backend validation messages inline.

#### 4. Cancel Student Attendance (`POST /api/attendance/records/{record}/cancel`)

Use this action when a tutor rejects a fraudulent/proxy check-in or needs to wipe a recorded entry and its telemetry/flags.

- **Visibility Guard**: Show **"Cancel Attendance"** on a roster row ONLY when:
  ```ts
  session.capabilities.cancel === true && record.outcome !== null
  ```
- **Modal / Bottom Sheet Fields**:
  1. **Reason** (required): textarea, trimmed length `10..1000`, must contain at least one letter (`/\p{L}/u`).
     - Helpful quick-fill chips for tutors: `"Proxy check-in suspected (duplicate IP)"`, `"Student not physically present in classroom"`, `"Checked in outside venue geofence"`.
  2. **Mark as Absent toggle** (`mark_absent: boolean`):
     - **When `session.window?.finalized_at === null` (Open / Unfinalized Window)**:
       - Default `false` (unchecked): resets `outcome` to `null` (`unresolved`), clears `recording_method`, `checked_in_at`, and all telemetry/flags — **allowing the legitimate student to scan the QR again while the session is open**.
       - When `true` (checked): immediately sets `outcome: "absent"` and `recording_method: "manual"` while clearing telemetry/flags.
     - **When `session.window?.finalized_at !== null` (Finalized / Closed Window)**:
       - Render the toggle as **checked and disabled** with helper text: *"This session is finalized — cancelling attendance will mark the student as Absent."* (Backend always sets `absent` on finalized windows.)
  3. **Payload**: Send `{ reason: reason.trim(), version: record.version, mark_absent }` — **never** include `outcome` (it is `prohibited` and returns `422`).
- **Conflict & Post-Success Refresh Handling**:
  - **On `409 Conflict`**: Show *"This attendance record was updated elsewhere. Reloading latest roster…"* and immediately re-fetch the roster so the tutor gets the current `record.version`.
  - **On `200 OK`**: Do **NOT** only patch the single row locally! Immediately **re-fetch BOTH `GET /api/attendance/sessions/{session}/roster` AND `GET /api/attendance/sessions/{session}`**.
    - **Why**: Cancelling one student's check-in triggers `recomputeDuplicateIpFlags()` on the backend, which automatically clears `duplicate_ip` flags on the remaining peer student(s) and decrements `attendance_counts.flagged`. Reloading guarantees peer rows and summary pills reflect the updated state immediately.

```ts
async function cancelAttendanceRecord(
  record: AttendanceRecordStaff,
  reason: string,
  markAbsent: boolean,
  reloadRosterAndSession: () => Promise<void>,
) {
  const payload: CancelAttendancePayload = {
    reason: reason.trim(),
    version: record.version,
    mark_absent: markAbsent,
  };

  try {
    await apiFetch<AttendanceRecordStaff>(`/attendance/records/${record.id}/cancel`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    // Reload both roster and session summary so cleared peer duplicate_ip flags & flagged counts update immediately.
    await reloadRosterAndSession();
  } catch (err: any) {
    if (err?.status === 409) {
      await reloadRosterAndSession();
      throw new Error('This record changed before cancellation. The roster has been refreshed — please review and try again.');
    }
    throw err;
  }
}
```

---

## 5. End-to-End QA Checklist

Run through these checks across `attendchain` + `IP-frontend` before sign-off:

- [ ] **Environment & Migrations**: `ATTENDANCE_QR_JWT_SECRET` (64-hex, distinct from `API_JWT_SECRET` and `APP_KEY`) is set, `php artisan migrate` applied `2026_12_09_000501`, and both frontend + backend run over HTTPS for phone tests.
- [ ] **Venue Geolocation (`Admin → Venues`)**: Create and update a venue with paired `latitude`, `longitude`, and `geofence_radius_meters`; verify unpaired lat/lon returns `422` and coordinates persist in `GET /api/venue`.
- [ ] **Open Session & Location Override (`Tutor`)**: Open a session on a venue *without* coordinates and confirm the amber "Venue coordinates not set" warning appears; test overriding coordinates on `POST /sessions/{session}/open` and verify `class_location.configured === true`.
- [ ] **30s Rolling JWT QR Projector (`Tutor`)**: Confirm QR encodes `data.qr.token`, countdown tracks server clock, QR auto-rotates ~4–5s before expiry, and no 6-digit PIN is shown as a student fallback.
- [ ] **QR Regeneration (`Tutor`)**: Screenshot a live QR, click **Regenerate QR Now** (`POST /pin/regenerate`), and confirm scanning the old screenshot returns `422 EXPIRED_CREDENTIAL` immediately.
- [ ] **Desktop & PIN Rejection (`Student`)**:
  - Open Student Check-In on a laptop/desktop → client shows phone-only screen; direct API call from desktop returns `403 MOBILE_DEVICE_REQUIRED`.
  - Submitting `method: "pin"` or a raw 6-digit code returns `422 QR_JWT_REQUIRED`.
- [ ] **Mobile Live QR Scan + GPS (`Student`)**:
  - Scan current QR on a smartphone over HTTPS with GPS allowed inside venue radius → `201`, no flags in tutor roster.
  - Scan outside geofence radius → `201` normal confirmation for student; `outside_geofence` badge + distance visible in tutor roster.
  - Scan with GPS denied → `201` normal confirmation for student (no flag warning shown); `location_missing` badge visible in tutor roster.
  - Scan with two students on the same network/IP → both succeed (`201`); both receive `duplicate_ip` with `shared_count: 2` and each other's `student_id` in tutor roster.
- [ ] **Student Flag Invisibility**: Confirm student API responses (`POST /check-ins`, `GET /sessions/{id}`, `GET /my-records`, `GET /records/{id}`, `GET /records/{id}/changes`) omit all flag/IP/GPS fields, and `?flagged=1` returns `403`.
- [ ] **Manual Marking & Correction (`Tutor`)**: Mark an unresolved student via `POST /manual-records` (`reason` ≥ 10 chars with letter); update an existing record via `PATCH /records/{id}` with `version`; confirm stale `version` returns `409`.
- [ ] **Cancel Attendance & Peer Flag Auto-Clear (`Tutor`)**:
  - On an open session with 2 `duplicate_ip` students, cancel Student B with `mark_absent: false` → Student B resets to `unresolved` with cleared telemetry, Student A's `duplicate_ip` flag clears automatically after roster reload, `attendance_counts.flagged` updates, and Student B can re-scan.
  - On a finalized session, confirm Cancel Attendance locks `mark_absent` on and transitions the cancelled record to `absent` (`recording_method: "manual"`).
- [ ] **Build & OpenAPI Verification**: Run `npm run build` in `IP-frontend` and `php artisan test --filter SwaggerDocumentationTest` in `attendchain`.
