{{--
/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management) — Web Portal UI
 * Description: Self-contained Blade web dashboard at /analytics-portal and /parent-portal for
 *              Strategy-based academic analytics, alert policy management, parent monitoring with
 *              Module 7 link governance & BOLA/IDOR verification, and Observer-based AWS SES notifications.
 *              Zero external CDN dependencies. Strict DOM-safe rendering (zero innerHTML).
 */
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AttendChain · Academic Analytics, Parent Portal &amp; Notifications (Modules 4 &amp; 5)</title>
    <style>
        :root {
            --navy-950: #090f1d;
            --navy-900: #0f172a;
            --navy-800: #1e293b;
            --navy-700: #334155;
            --slate-600: #475569;
            --slate-500: #64748b;
            --slate-400: #94a3b8;
            --slate-300: #cbd5e1;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --slate-50: #f8fafc;
            --white: #ffffff;

            --indigo-700: #3730a3;
            --indigo-600: #4f46e5;
            --indigo-500: #6366f1;
            --indigo-100: #e0e7ff;
            --indigo-50: #eef2ff;

            --teal-700: #0f766e;
            --teal-600: #0d9488;
            --teal-500: #14b8a6;
            --teal-200: #99f6e4;
            --teal-50: #f0fdfa;

            --green-700: #065f46;
            --green-600: #059669;
            --green-500: #10b981;
            --green-200: #a7f3d0;
            --green-50: #ecfdf5;

            --red-700: #991b1b;
            --red-600: #dc2626;
            --red-500: #ef4444;
            --red-200: #fecaca;
            --red-50: #fef2f2;

            --amber-800: #92400e;
            --amber-600: #d97706;
            --amber-500: #f59e0b;
            --amber-200: #fde68a;
            --amber-50: #fffbeb;

            --sky-700: #0369a1;
            --sky-500: #0ea5e9;
            --sky-200: #bae6fd;
            --sky-50: #f0f9ff;

            --violet-700: #6d28d9;
            --violet-200: #ddd6fe;
            --violet-50: #f5f3ff;

            --radius-sm: 6px;
            --radius-md: 10px;
            --radius-lg: 14px;
            --shadow-xs: 0 1px 2px rgba(15, 23, 42, 0.05);
            --shadow-sm: 0 1px 3px rgba(15, 23, 42, 0.07), 0 1px 2px rgba(15, 23, 42, 0.04);
            --shadow-md: 0 6px 18px rgba(15, 23, 42, 0.09), 0 2px 6px rgba(15, 23, 42, 0.04);
            --font-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif;
            --font-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: var(--slate-100);
            color: var(--navy-900);
            font-family: var(--font-sans);
            font-size: 14px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .hidden { display: none !important; }
        .mono { font-family: var(--font-mono); }
        .text-muted { color: var(--slate-500); }
        .text-xs { font-size: 11.5px; }
        .text-sm { font-size: 12.5px; }

        /* ── Top Navbar ─────────────────────────────────────────── */
        .navbar {
            background: linear-gradient(135deg, var(--navy-950) 0%, var(--navy-900) 55%, #113447 100%);
            color: var(--white);
            border-bottom: 1px solid rgba(20, 184, 166, 0.38);
            position: sticky;
            top: 0;
            z-index: 40;
            box-shadow: 0 2px 12px rgba(9, 15, 29, 0.28);
        }

        .navbar-inner {
            max-width: 1440px;
            margin: 0 auto;
            padding: 12px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px 20px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .brand-mark {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--teal-500), var(--indigo-500));
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(20, 184, 166, 0.38);
            flex-shrink: 0;
        }

        .brand-title {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--white);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .brand-tag {
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            background: rgba(20, 184, 166, 0.22);
            color: #99f6e4;
            border: 1px solid rgba(45, 212, 191, 0.42);
            padding: 1px 8px;
            border-radius: 999px;
        }

        .brand-subtitle {
            margin: 1px 0 0;
            font-size: 11.5px;
            color: var(--slate-400);
        }

        .nav-right {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .nav-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 500;
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #e2e8f0;
            text-decoration: none;
            transition: background 0.15s, border-color 0.15s;
        }

        a.nav-chip, button.nav-chip {
            cursor: pointer;
            font-family: inherit;
        }

        a.nav-chip:hover, button.nav-chip:hover {
            background: rgba(255, 255, 255, 0.15);
            border-color: rgba(94, 234, 212, 0.5);
        }

        .nav-chip-label {
            color: var(--slate-400);
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .session-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.78);
            border: 1px solid rgba(148, 163, 184, 0.3);
            font-size: 12px;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--slate-400);
            flex-shrink: 0;
        }

        .status-dot.online {
            background: var(--green-500);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.25);
        }

        .status-dot.connecting {
            background: var(--amber-500);
            box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.25);
        }

        .session-user-text {
            color: #f8fafc;
            font-weight: 600;
            max-width: 190px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .session-role-tag {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 2px 7px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.22);
            color: #cbd5e1;
        }

        .session-role-tag.role-faculty_admin,
        .session-role-tag.role-admin {
            background: rgba(99, 102, 241, 0.35);
            color: #e0e7ff;
            border: 1px solid rgba(129, 140, 248, 0.5);
        }

        .session-role-tag.role-tutor {
            background: rgba(14, 165, 233, 0.28);
            color: #bae6fd;
            border: 1px solid rgba(56, 189, 248, 0.45);
        }

        .session-role-tag.role-parent {
            background: rgba(20, 184, 166, 0.28);
            color: #99f6e4;
            border: 1px solid rgba(45, 212, 191, 0.45);
        }

        .session-role-tag.role-student {
            background: rgba(245, 158, 11, 0.28);
            color: #fde68a;
            border: 1px solid rgba(251, 191, 36, 0.45);
        }

        /* ── Main Container ─────────────────────────────────────── */
        .page-main {
            flex: 1;
            width: 100%;
            max-width: 1440px;
            margin: 0 auto;
            padding: 18px 24px 32px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        /* ── Auth Bar ───────────────────────────────────────────── */
        .auth-bar {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
            padding: 14px 18px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .auth-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px 14px;
        }

        .auth-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .auth-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--slate-500);
            margin-right: 4px;
        }

        .token-input-wrap {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            flex: 1;
            min-width: 260px;
        }

        .user-identity-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 9px 12px;
            border-radius: var(--radius-md);
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            font-size: 12.5px;
        }

        .user-identity-left {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        /* ── Tabs ───────────────────────────────────────────────── */
        .tabs-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            border-bottom: 2px solid var(--slate-200);
            padding-bottom: 10px;
        }

        .tab-btn {
            appearance: none;
            border: 1px solid var(--slate-200);
            background: var(--white);
            color: var(--slate-600);
            border-radius: var(--radius-md);
            padding: 10px 16px;
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.15s ease;
            box-shadow: var(--shadow-xs);
        }

        .tab-btn:hover {
            border-color: var(--teal-500);
            color: var(--navy-900);
            background: var(--teal-50);
        }

        .tab-btn.active {
            background: linear-gradient(135deg, var(--navy-900), #17344b);
            color: var(--white);
            border-color: var(--navy-900);
            box-shadow: var(--shadow-sm);
        }

        .tab-role-hint {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 2px 7px;
            border-radius: 999px;
            background: var(--slate-100);
            color: var(--slate-600);
        }

        .tab-btn.active .tab-role-hint {
            background: rgba(20, 184, 166, 0.25);
            color: #99f6e4;
        }

        .tab-panel {
            display: none;
            flex-direction: column;
            gap: 16px;
        }

        .tab-panel.active {
            display: flex;
        }

        /* ── Cards, Grids & Form Elements ───────────────────────── */
        .card {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .card-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            border-bottom: 1px solid var(--slate-100);
            padding-bottom: 10px;
        }

        .card-title {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: var(--navy-900);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .card-subtitle {
            margin: 2px 0 0;
            font-size: 12px;
            color: var(--slate-500);
        }

        .grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(195px, 1fr));
            gap: 12px;
        }

        .kpi-card {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 14px 16px;
            box-shadow: var(--shadow-xs);
            display: flex;
            flex-direction: column;
            gap: 4px;
            border-top: 3px solid var(--indigo-500);
        }

        .kpi-card.kpi-teal { border-top-color: var(--teal-500); }
        .kpi-card.kpi-green { border-top-color: var(--green-500); }
        .kpi-card.kpi-amber { border-top-color: var(--amber-500); }
        .kpi-card.kpi-red { border-top-color: var(--red-500); }
        .kpi-card.kpi-sky { border-top-color: var(--sky-500); }

        .kpi-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--slate-500);
        }

        .kpi-value {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--navy-900);
            line-height: 1.2;
        }

        .kpi-meta {
            font-size: 11.5px;
            color: var(--slate-500);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(155px, 1fr));
            gap: 10px;
            align-items: end;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .field label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--slate-600);
        }

        .input, .select, .textarea {
            width: 100%;
            padding: 7px 10px;
            border: 1px solid var(--slate-300);
            border-radius: var(--radius-sm);
            background: var(--white);
            color: var(--navy-900);
            font-family: inherit;
            font-size: 13px;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .input:focus, .select:focus, .textarea:focus {
            outline: none;
            border-color: var(--teal-600);
            box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.16);
        }

        .textarea {
            min-height: 76px;
            resize: vertical;
        }

        .checkbox-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--navy-800);
            cursor: pointer;
            user-select: none;
        }

        /* ── Buttons ────────────────────────────────────────────── */
        .btn {
            appearance: none;
            border: 1px solid var(--slate-300);
            background: var(--white);
            color: var(--navy-900);
            border-radius: var(--radius-sm);
            padding: 7px 12px;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .btn:hover:not(:disabled) {
            background: var(--slate-50);
            border-color: var(--slate-400);
        }

        .btn:disabled {
            opacity: 0.52;
            cursor: not-allowed;
        }

        .btn-primary {
            background: var(--indigo-600);
            border-color: var(--indigo-600);
            color: var(--white);
        }

        .btn-primary:hover:not(:disabled) {
            background: var(--indigo-700);
            border-color: var(--indigo-700);
        }

        .btn-teal {
            background: var(--teal-600);
            border-color: var(--teal-600);
            color: var(--white);
        }

        .btn-teal:hover:not(:disabled) {
            background: var(--teal-700);
            border-color: var(--teal-700);
        }

        .btn-amber {
            background: var(--amber-600);
            border-color: var(--amber-600);
            color: var(--white);
        }

        .btn-amber:hover:not(:disabled) {
            background: var(--amber-800);
            border-color: var(--amber-800);
        }

        .btn-danger {
            background: var(--red-600);
            border-color: var(--red-600);
            color: var(--white);
        }

        .btn-danger:hover:not(:disabled) {
            background: var(--red-700);
            border-color: var(--red-700);
        }

        .btn-outline-danger {
            background: var(--red-50);
            border-color: var(--red-200);
            color: var(--red-700);
        }

        .btn-outline-danger:hover:not(:disabled) {
            background: #fee2e2;
            border-color: var(--red-500);
        }

        .btn-sm {
            padding: 4px 9px;
            font-size: 11.5px;
        }

        .btn-dev {
            padding: 5px 10px;
            font-size: 12px;
            border-radius: 999px;
            background: var(--slate-50);
            border: 1px solid var(--slate-300);
        }

        .btn-dev:hover:not(:disabled) {
            background: var(--indigo-50);
            border-color: var(--indigo-500);
            color: var(--indigo-700);
        }

        .btn-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        /* ── Banners & Badges ───────────────────────────────────── */
        .banner {
            border-radius: var(--radius-md);
            padding: 11px 14px;
            border: 1px solid var(--slate-200);
            background: var(--slate-50);
            font-size: 12.5px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 14px;
        }

        .banner-available {
            background: var(--green-50);
            border-color: var(--green-200);
            color: var(--green-700);
        }

        .banner-demo {
            background: var(--amber-50);
            border-color: var(--amber-200);
            color: var(--amber-800);
        }

        .banner-empty {
            background: var(--sky-50);
            border-color: var(--sky-200);
            color: var(--sky-700);
        }

        .banner-unavailable {
            background: var(--red-50);
            border-color: var(--red-200);
            color: var(--red-700);
        }

        .banner-info {
            background: var(--indigo-50);
            border-color: var(--indigo-100);
            color: var(--indigo-700);
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            background: var(--slate-100);
            color: var(--slate-600);
            border: 1px solid var(--slate-200);
        }

        .badge-green, .badge-sent, .badge-approved, .badge-active, .badge-available, .badge-compliant, .badge-accepted {
            background: var(--green-50);
            color: var(--green-700);
            border-color: var(--green-200);
        }

        .badge-amber, .badge-pending, .badge-late_warning, .badge-demo, .badge-at_risk {
            background: var(--amber-50);
            color: var(--amber-800);
            border-color: var(--amber-200);
        }

        .badge-red, .badge-failed, .badge-rejected, .badge-critical, .badge-unavailable, .badge-revoked, .badge-expired {
            background: var(--red-50);
            color: var(--red-700);
            border-color: var(--red-200);
        }

        .badge-indigo, .badge-info, .badge-empty {
            background: var(--indigo-50);
            color: var(--indigo-700);
            border-color: var(--indigo-100);
        }

        .badge-teal {
            background: var(--teal-50);
            color: var(--teal-700);
            border-color: var(--teal-200);
        }

        /* ── Tables ─────────────────────────────────────────────── */
        .table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }

        thead th {
            background: var(--slate-50);
            color: var(--slate-600);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            text-align: left;
            padding: 9px 11px;
            border-bottom: 1px solid var(--slate-200);
            white-space: nowrap;
        }

        tbody td {
            padding: 9px 11px;
            border-bottom: 1px solid var(--slate-100);
            vertical-align: top;
            color: var(--navy-900);
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        /* ── Charts (Self-Contained CSS & SVG) ──────────────────── */
        .chart-box {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .bar-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .bar-item {
            display: grid;
            grid-template-columns: minmax(120px, 210px) 1fr 64px;
            align-items: center;
            gap: 10px;
            font-size: 12px;
        }

        .bar-label {
            font-weight: 600;
            color: var(--navy-800);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .bar-track {
            height: 12px;
            border-radius: 999px;
            background: var(--slate-200);
            overflow: hidden;
            position: relative;
        }

        .bar-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, var(--teal-500), var(--indigo-500));
            transition: width 0.25s ease;
        }

        .bar-fill.fill-green { background: var(--green-500); }
        .bar-fill.fill-amber { background: var(--amber-500); }
        .bar-fill.fill-red { background: var(--red-500); }
        .bar-fill.fill-sky { background: var(--sky-500); }
        .bar-fill.fill-indigo { background: var(--indigo-500); }

        .bar-value {
            text-align: right;
            font-weight: 700;
            font-family: var(--font-mono);
            color: var(--navy-900);
        }

        .stacked-bar {
            height: 16px;
            border-radius: 999px;
            overflow: hidden;
            display: flex;
            background: var(--slate-200);
        }

        .stacked-seg { height: 100%; }
        .seg-present { background: var(--green-500); }
        .seg-late { background: var(--amber-500); }
        .seg-absent { background: var(--red-500); }
        .seg-excused { background: var(--sky-500); }

        .legend-row {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 11.5px;
            color: var(--slate-600);
        }

        .legend-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .legend-swatch {
            width: 10px;
            height: 10px;
            border-radius: 3px;
            display: inline-block;
        }

        .svg-chart-wrap {
            width: 100%;
            overflow-x: auto;
        }

        /* ── Parent Child Selector Cards ────────────────────────── */
        .child-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 12px;
        }

        .child-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 13px;
            background: var(--slate-50);
            cursor: pointer;
            transition: all 0.15s ease;
            display: flex;
            flex-direction: column;
            gap: 6px;
            text-align: left;
            font-family: inherit;
        }

        .child-card:hover {
            border-color: var(--teal-500);
            background: var(--teal-50);
        }

        .child-card.selected {
            border-color: var(--teal-600);
            background: var(--teal-50);
            box-shadow: 0 0 0 2px rgba(13, 148, 136, 0.2);
        }

        /* ── Leave Quota Pool Cards ─────────────────────────────── */
        .quota-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }

        .quota-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 12px;
            background: var(--slate-50);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        /* ── Code / One-Time Invite Display ─────────────────────── */
        .code-callout {
            background: var(--navy-900);
            color: #99f6e4;
            border-radius: var(--radius-md);
            padding: 12px 14px;
            font-family: var(--font-mono);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        /* ── BOLA Security Test Card ────────────────────────────── */
        .security-card {
            border: 1px solid var(--red-200);
            background: linear-gradient(180deg, #fffafa 0%, var(--white) 100%);
        }

        .security-result {
            border-radius: var(--radius-md);
            padding: 12px 14px;
            font-size: 12.5px;
            border: 1px solid var(--slate-200);
            background: var(--slate-50);
        }

        /* ── Collapsible Live API Envelope Inspector ────────────── */
        .inspector {
            background: var(--navy-950);
            color: #e2e8f0;
            border-top: 2px solid var(--teal-600);
            margin-top: auto;
        }

        .inspector-bar {
            max-width: 1440px;
            margin: 0 auto;
            padding: 10px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            cursor: pointer;
            user-select: none;
        }

        .inspector-body {
            max-width: 1440px;
            margin: 0 auto;
            padding: 0 24px 16px;
            display: grid;
            grid-template-columns: minmax(260px, 380px) 1fr;
            gap: 14px;
        }

        .inspector-list {
            max-height: 260px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .inspector-item {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(148, 163, 184, 0.2);
            border-radius: var(--radius-sm);
            padding: 7px 10px;
            color: #e2e8f0;
            text-align: left;
            cursor: pointer;
            font-family: var(--font-mono);
            font-size: 11.5px;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .inspector-item.active {
            border-color: var(--teal-500);
            background: rgba(20, 184, 166, 0.16);
        }

        .inspector-pre {
            margin: 0;
            background: #020617;
            border: 1px solid rgba(148, 163, 184, 0.25);
            border-radius: var(--radius-sm);
            padding: 12px;
            max-height: 260px;
            overflow: auto;
            font-family: var(--font-mono);
            font-size: 11.5px;
            color: #cbd5e1;
            white-space: pre-wrap;
            word-break: break-word;
        }

        /* ── MVC & GoF Class Path Footer Banner ─────────────────── */
        .mvc-footer {
            background: var(--navy-900);
            color: #cbd5e1;
            border-top: 1px solid rgba(148, 163, 184, 0.2);
            font-size: 12px;
        }

        .mvc-footer-inner {
            max-width: 1440px;
            margin: 0 auto;
            padding: 12px 24px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .mvc-footer-top {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .mvc-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
            gap: 10px;
        }

        .mvc-box {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(148, 163, 184, 0.2);
            border-radius: var(--radius-sm);
            padding: 9px 11px;
        }

        .mvc-box-title {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #99f6e4;
            margin-bottom: 4px;
        }

        .mvc-box-text {
            font-family: var(--font-mono);
            font-size: 11px;
            color: #e2e8f0;
            word-break: break-word;
        }

        /* ── Toast Stack ────────────────────────────────────────── */
        .toast-stack {
            position: fixed;
            right: 20px;
            bottom: 20px;
            z-index: 90;
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-width: 380px;
        }

        .toast {
            background: var(--navy-900);
            color: var(--white);
            border-left: 4px solid var(--teal-500);
            border-radius: var(--radius-md);
            padding: 10px 14px;
            box-shadow: var(--shadow-md);
            font-size: 12.5px;
        }

        .toast.toast-error { border-left-color: var(--red-500); }
        .toast.toast-warn { border-left-color: var(--amber-500); }
        .toast.toast-success { border-left-color: var(--green-500); }

        @media (max-width: 960px) {
            .grid-2, .grid-3, .inspector-body {
                grid-template-columns: 1fr;
            }
            .bar-item {
                grid-template-columns: 1fr;
                gap: 4px;
            }
            .bar-value { text-align: left; }
        }
    </style>
</head>
<body>
<div
    id="analytics-portal-root"
    data-initial-tab="{{ $initialTab }}"
    data-api-base="{{ $apiBaseUrl }}"
    data-swagger-url="{{ $swaggerUrl }}"
    data-audit-portal-url="{{ $auditPortalUrl }}"
    data-integration-mode="{{ $integrationMode }}"
    data-demo-fixtures="{{ $demoFixturesEnabled ? 'true' : 'false' }}"
    data-module2-http-enabled="{{ $module2HttpEnabled ? 'true' : 'false' }}"
    data-module2-mode="{{ $module2Mode }}"
    data-mail-driver="{{ $mailDriver }}"
    data-rate-limits='@json($rateLimits)'
>
    {{-- ── Top Navigation Bar ── --}}
    <header class="navbar">
        <div class="navbar-inner">
            <div class="brand">
                <div class="brand-mark" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 3v18h18"></path>
                        <path d="M7 15l4-4 3 3 5-6"></path>
                    </svg>
                </div>
                <div>
                    <h1 class="brand-title">
                        AttendChain Analytics &amp; Parent Portal
                        <span class="brand-tag">Modules 4 &amp; 5 · Chaw Chun Jia (2509815)</span>
                    </h1>
                    <p class="brand-subtitle">
                        Strategy-Based Academic Analytics, Parent Monitoring, Module 7 Link Governance &amp; Observer AWS SES Notifications
                    </p>
                </div>
            </div>

            <div class="nav-right">
                <span class="nav-chip" title="ATTENDCHAIN_INTEGRATION_MODE">
                    <span class="nav-chip-label">Mode</span>
                    <span class="mono">{{ $integrationMode }}</span>
                </span>
                <span class="nav-chip" title="Module 2 verified attendance mode (shared backend / HTTP / demo)">
                    <span class="nav-chip-label">M2 Attendance</span>
                    <span class="mono">{{ $module2Mode }}</span>
                </span>
                <span class="nav-chip" title="ATTENDCHAIN_MAIL_MAILER">
                    <span class="nav-chip-label">Mailer</span>
                    <span class="mono">{{ $mailDriver }}</span>
                </span>
                <a class="nav-chip" href="{{ $auditPortalUrl }}">Audit Portal (M6/7)</a>
                <a class="nav-chip" href="{{ $swaggerUrl }}" target="_blank" rel="noopener noreferrer">Swagger API</a>
                <div class="session-pill" id="nav-session-pill">
                    <span class="status-dot" id="nav-status-dot"></span>
                    <span class="session-user-text" id="nav-user-label">Not signed in</span>
                    <span class="session-role-tag" id="nav-role-tag">guest</span>
                </div>
            </div>
        </div>
    </header>

    {{-- ── Main Content ── --}}
    <main class="page-main">
        {{-- ── Top Authentication Bar ── --}}
        <section class="auth-bar" aria-label="Authentication Bar">
            <div class="auth-row">
                <div class="auth-group">
                    <span class="auth-label">One-Click Dev Sign-In</span>
                    <button type="button" class="btn btn-dev" data-dev-email="admin@tarc.edu.my">Faculty Admin</button>
                    <button type="button" class="btn btn-dev" data-dev-email="tutor.ong@tarc.edu.my">Tutor Ong</button>
                    <button type="button" class="btn btn-dev" data-dev-email="parent.lim@tarc.edu.my">Parent Lim</button>
                    <button type="button" class="btn btn-dev" data-dev-email="parent.tan@tarc.edu.my">Parent Tan</button>
                    <button type="button" class="btn btn-dev" data-dev-email="student.wei@tarc.edu.my">Student Wei</button>
                </div>

                <div class="token-input-wrap">
                    <input
                        id="input-bearer-token"
                        type="password"
                        class="input mono"
                        placeholder="Paste custom Bearer JWT / personal API token (stored in sessionStorage only)"
                        autocomplete="off"
                    >
                    <button type="button" class="btn btn-teal" id="btn-connect-token">Connect Token</button>
                    <button type="button" class="btn btn-outline-danger" id="btn-sign-out">Sign Out</button>
                </div>
            </div>

            <div class="user-identity-strip" id="user-identity-strip">
                <div class="user-identity-left">
                    <strong id="identity-name">No active session</strong>
                    <span class="text-muted mono" id="identity-email">Sign in via a Dev button or paste a Bearer token to query live APIs.</span>
                    <span class="badge" id="identity-role-badge">unauthenticated</span>
                    <span class="text-xs text-muted" id="identity-extra"></span>
                </div>
                <div class="text-xs text-muted mono">
                    Rate Limits (req/min): M4 Read {{ $rateLimits['analytics_read'] }} · M4 Write {{ $rateLimits['analytics_write'] }} · M5 Read {{ $rateLimits['portal_read'] }} · M5 Write {{ $rateLimits['notification_write'] }}
                </div>
            </div>
        </section>

        {{-- ── Role-Aware Tabs ── --}}
        <nav class="tabs-nav" role="tablist" aria-label="Portal Modules">
            <button type="button" class="tab-btn" role="tab" data-tab="analytics" id="tab-btn-analytics" aria-controls="tab-panel-analytics">
                <span>1. Academic Analytics &amp; Alert Policies</span>
                <span class="tab-role-hint">Admin / Tutor</span>
            </button>
            <button type="button" class="tab-btn" role="tab" data-tab="parent" id="tab-btn-parent" aria-controls="tab-panel-parent">
                <span>2. Parent Monitoring &amp; Link Governance</span>
                <span class="tab-role-hint">Parent / Student / Admin</span>
            </button>
            <button type="button" class="tab-btn" role="tab" data-tab="notifications" id="tab-btn-notifications" aria-controls="tab-panel-notifications">
                <span>3. Notification Center &amp; AWS SES</span>
                <span class="tab-role-hint">All Roles / Admin</span>
            </button>
        </nav>

        {{-- ══════════════════════════════════════════════════════════════════
             TAB 1 — ACADEMIC ANALYTICS & ALERT POLICIES (MODULE 4)
             ══════════════════════════════════════════════════════════════════ --}}
        <section id="tab-panel-analytics" class="tab-panel" role="tabpanel" aria-labelledby="tab-btn-analytics">
            <div id="analytics-data-status-banner" class="banner banner-info">
                <div>
                    <strong id="analytics-status-title">Sign in as Faculty Admin or Tutor to load Module 4 Analytics</strong>
                    <div id="analytics-status-desc" class="text-xs">
                        Distinguishes live Module 2/3 data (available), demo fixtures (stub_fixture), empty datasets, and unavailable attendance feeds.
                    </div>
                </div>
                <div id="analytics-source-badges" class="btn-row"></div>
            </div>

            {{-- Filter & Strategy Execution Card --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Analytics Query Filters &amp; Strategy Selector</h2>
                        <p class="card-subtitle">
                            Loads dynamic academic options from <span class="mono">GET /api/analytics/filters</span> and executes Strategy Pattern reports via <span class="mono">AnalyticsContext</span>.
                        </p>
                    </div>
                    <div class="btn-row">
                        <button type="button" class="btn btn-sm" id="btn-load-filters">Reload Filters</button>
                        <button type="button" class="btn btn-primary" id="btn-run-overview">Run Overview</button>
                        <button type="button" class="btn btn-teal" id="btn-run-single-strategy">Run Selected Strategy</button>
                        <button type="button" class="btn" id="btn-export-analytics-csv">Export CSV</button>
                    </div>
                </div>

                <div class="filter-grid">
                    <div class="field">
                        <label for="filter-term">Academic Term</label>
                        <select id="filter-term" class="select">
                            <option value="">All Terms</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="filter-faculty">Faculty</label>
                        <select id="filter-faculty" class="select">
                            <option value="">All Faculties</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="filter-offering">Course Offering</label>
                        <select id="filter-offering" class="select">
                            <option value="">All Offerings</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="filter-date-from">Date From</label>
                        <input id="filter-date-from" type="date" class="input">
                    </div>
                    <div class="field">
                        <label for="filter-date-to">Date To</label>
                        <input id="filter-date-to" type="date" class="input">
                    </div>
                    <div class="field">
                        <label for="filter-threshold">Threshold Override (%)</label>
                        <input id="filter-threshold" type="number" min="0" max="100" step="0.5" class="input" placeholder="e.g. 80">
                    </div>
                    <div class="field">
                        <label for="filter-strategy">Strategy</label>
                        <select id="filter-strategy" class="select">
                            <option value="all">All Strategies (Overview)</option>
                            <option value="turn_up">TurnUpRateStrategy (turn_up)</option>
                            <option value="low_attendance">LowAttendanceRiskStrategy (low_attendance)</option>
                            <option value="leave_trends">LeaveReplacementTrendStrategy (leave_trends)</option>
                        </select>
                    </div>
                </div>
            </div>

            {{-- KPI Cards Row --}}
            <div class="kpi-grid" id="analytics-kpi-grid">
                <div class="kpi-card kpi-teal">
                    <span class="kpi-label">Overall Turn-Up Rate</span>
                    <span class="kpi-value" id="kpi-turnup-rate">--</span>
                    <span class="kpi-meta" id="kpi-turnup-meta">Punctuality: -- · Classes: --</span>
                </div>
                <div class="kpi-card kpi-red">
                    <span class="kpi-label">At-Risk Students</span>
                    <span class="kpi-value" id="kpi-atrisk-count">--</span>
                    <span class="kpi-meta" id="kpi-atrisk-meta">Below threshold: -- · Late warning: --</span>
                </div>
                <div class="kpi-card kpi-green">
                    <span class="kpi-label">Attendance Compliance</span>
                    <span class="kpi-value" id="kpi-compliance-rate">--</span>
                    <span class="kpi-meta" id="kpi-compliance-meta">Active Policy Threshold: --</span>
                </div>
                <div class="kpi-card kpi-amber">
                    <span class="kpi-label">Leave &amp; Replacements</span>
                    <span class="kpi-value" id="kpi-leave-total">--</span>
                    <span class="kpi-meta" id="kpi-leave-meta">Approval rate: -- · Quota util: --</span>
                </div>
                <div class="kpi-card kpi-sky">
                    <span class="kpi-label">Notification Delivery</span>
                    <span class="kpi-value" id="kpi-notif-stats">--</span>
                    <span class="kpi-meta" id="kpi-notif-meta">Sent: -- · Failed: -- (Admin only)</span>
                </div>
            </div>

            {{-- Strategy 1: Turn-Up Rate Analysis --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">
                            TurnUpRateStrategy
                            <span class="badge badge-teal" id="badge-turnup-status">idle</span>
                        </h3>
                        <p class="card-subtitle">Endpoint: <span class="mono">GET /api/analytics/turn-up-rates</span> — Class &amp; course attendance turn-up and punctuality breakdown.</p>
                    </div>
                </div>
                <div class="chart-box" id="turnup-chart-container">
                    <div class="text-xs text-muted">Run Overview or TurnUpRateStrategy to render turn-up charts.</div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Class</th>
                                <th>Term</th>
                                <th>Tutor</th>
                                <th>Enrolled</th>
                                <th>Present / Late / Absent / Excused</th>
                                <th>Turn-Up %</th>
                                <th>Punctuality %</th>
                            </tr>
                        </thead>
                        <tbody id="turnup-table-body">
                            <tr><td colspan="8" class="text-muted">No turn-up data loaded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Strategy 2: Low-Attendance Risk Analysis --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">
                            LowAttendanceRiskStrategy
                            <span class="badge badge-amber" id="badge-risk-status">idle</span>
                        </h3>
                        <p class="card-subtitle">Endpoint: <span class="mono">GET /api/analytics/low-attendance</span> — Risk bands and early-intervention watchlist with cooldown status.</p>
                    </div>
                </div>
                <div class="chart-box" id="risk-chart-container">
                    <div class="text-xs text-muted">Run Overview or LowAttendanceRiskStrategy to view risk bucket distribution.</div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Programme / Group</th>
                                <th>Course</th>
                                <th>Sessions (P/L/A/E)</th>
                                <th>Attendance %</th>
                                <th>Risk Level</th>
                                <th>Cooldown</th>
                            </tr>
                        </thead>
                        <tbody id="risk-table-body">
                            <tr><td colspan="7" class="text-muted">No low-attendance records loaded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Strategy 3: Leave & Class-Replacement Trend Analysis --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">
                            LeaveReplacementTrendStrategy
                            <span class="badge badge-indigo" id="badge-leave-status">idle</span>
                        </h3>
                        <p class="card-subtitle">Endpoint: <span class="mono">GET /api/analytics/leave-replacement-trends</span> — Monthly leave/replacement volumes and per-course breakdown (Admin &amp; scoped Tutor).</p>
                    </div>
                </div>
                <div class="chart-box" id="leave-chart-container">
                    <div class="text-xs text-muted">Run Overview or LeaveReplacementTrendStrategy to render monthly trend bars.</div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Course Offering</th>
                                <th>Term</th>
                                <th>Leave Total</th>
                                <th>Approved / Pending / Rejected</th>
                                <th>Replacement Total</th>
                                <th>Rep. Approved / Pending</th>
                            </tr>
                        </thead>
                        <tbody id="leave-table-body">
                            <tr><td colspan="6" class="text-muted">No leave trend records loaded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Admin Alert Policies + Manual Trigger --}}
            <div class="grid-2">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Alert Threshold Policies</h3>
                            <p class="card-subtitle">
                                <span class="mono">GET /api/analytics/policies</span> (Admin/Tutor) · <span class="mono">PUT /api/analytics/policies</span> (Faculty Admin + Module 6 <span class="mono">audit.auto</span>).
                            </p>
                        </div>
                        <button type="button" class="btn btn-sm" id="btn-load-policies">Refresh Policies</button>
                    </div>

                    <div id="effective-policy-banner" class="banner banner-info text-xs">
                        Effective global policy will appear here once loaded.
                    </div>

                    <form id="form-upsert-policy" class="filter-grid">
                        <div class="field">
                            <label for="policy-term-id">Term Scope (blank = Global)</label>
                            <select id="policy-term-id" class="select">
                                <option value="">Global Default Policy</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="policy-min-pct">Min Attendance (%)</label>
                            <input id="policy-min-pct" type="number" min="1" max="100" step="0.5" value="80" required class="input">
                        </div>
                        <div class="field">
                            <label for="policy-late-threshold">Late Warning Count</label>
                            <input id="policy-late-threshold" type="number" min="1" max="50" value="3" required class="input">
                        </div>
                        <div class="field">
                            <label for="policy-cooldown-days">Cooldown Days</label>
                            <input id="policy-cooldown-days" type="number" min="0" max="90" value="7" required class="input">
                        </div>
                        <div class="field">
                            <label class="checkbox-label">
                                <input id="policy-is-active" type="checkbox" checked>
                                Active Policy
                            </label>
                        </div>
                        <div class="field">
                            <button type="submit" class="btn btn-primary" id="btn-save-policy">Save Alert Policy</button>
                        </div>
                    </form>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Term</th>
                                    <th>Min %</th>
                                    <th>Late Limit</th>
                                    <th>Cooldown</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="policies-table-body">
                                <tr><td colspan="6" class="text-muted">No policies loaded yet.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Manual Low-Attendance Alert Trigger</h3>
                            <p class="card-subtitle">
                                <span class="mono">POST /api/analytics/low-attendance/notify</span> (Faculty Admin only · <span class="mono">audit.auto</span>). Requires verified official Module 2 attendance (shared backend or HTTP <span class="mono">module2_api</span>); demo fixtures and stub mode safely reject with <span class="mono">409 Conflict</span>.
                            </p>
                        </div>
                    </div>

                    <form id="form-trigger-alerts" class="filter-grid">
                        <div class="field">
                            <label for="trigger-student-id">Student ID (optional)</label>
                            <input id="trigger-student-id" type="number" min="1" class="input" placeholder="All at-risk students">
                        </div>
                        <div class="field">
                            <label for="trigger-offering-id">Course Offering ID (optional)</label>
                            <input id="trigger-offering-id" type="number" min="1" class="input" placeholder="All offerings">
                        </div>
                        <div class="field">
                            <label for="trigger-term-id">Academic Term ID (optional)</label>
                            <input id="trigger-term-id" type="number" min="1" class="input" placeholder="Active term">
                        </div>
                        <div class="field">
                            <label class="checkbox-label">
                                <input id="trigger-force" type="checkbox">
                                Force bypass cooldown window
                            </label>
                        </div>
                        <div class="field">
                            <button type="submit" class="btn btn-amber" id="btn-trigger-alerts">Trigger Low-Attendance Alerts</button>
                        </div>
                    </form>

                    <div id="trigger-alert-result" class="security-result text-xs text-muted">
                        No manual alert trigger executed in this session.
                    </div>
                </div>
            </div>
        </section>

        {{-- ══════════════════════════════════════════════════════════════════
             TAB 2 — PARENT MONITORING PORTAL & LINK GOVERNANCE (MODULE 5 + M7)
             ══════════════════════════════════════════════════════════════════ --}}
        <section id="tab-panel-parent" class="tab-panel" role="tabpanel" aria-labelledby="tab-btn-parent">
            {{-- Linked Children Selector --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Linked Children Monitoring</h2>
                        <p class="card-subtitle">
                            Consumes <span class="mono">GET /api/parent/students</span> &amp; <span class="mono">GET /api/parent/students/{student}/overview</span> (strictly scoped to authorized linked parents).
                        </p>
                    </div>
                    <div class="btn-row">
                        <input id="parent-term-id" type="number" min="1" class="input" style="width: 145px;" placeholder="Term ID (opt)">
                        <button type="button" class="btn btn-teal" id="btn-load-children">Load Linked Children</button>
                    </div>
                </div>

                <div id="parent-children-container" class="child-cards">
                    <div class="text-sm text-muted">Sign in as a Parent (e.g., Parent Lim or Parent Tan) to inspect linked children.</div>
                </div>
            </div>

            {{-- Selected Child Overview --}}
            <div id="parent-overview-section" class="card hidden">
                <div class="card-header">
                    <div>
                        <h3 class="card-title" id="child-overview-title">Child Overview</h3>
                        <p class="card-subtitle" id="child-overview-subtitle"></p>
                    </div>
                    <div id="child-source-badges" class="btn-row"></div>
                </div>

                <div id="child-attendance-banner" class="banner banner-info"></div>

                <div class="kpi-grid">
                    <div class="kpi-card kpi-teal">
                        <span class="kpi-label">Overall Attendance</span>
                        <span class="kpi-value" id="child-kpi-pct">--</span>
                        <span class="kpi-meta" id="child-kpi-threshold">Policy threshold: --</span>
                    </div>
                    <div class="kpi-card kpi-indigo">
                        <span class="kpi-label">Threshold Status</span>
                        <span class="kpi-value" id="child-kpi-status">--</span>
                        <span class="kpi-meta" id="child-kpi-courses">Courses tracked: --</span>
                    </div>
                    <div class="kpi-card kpi-green">
                        <span class="kpi-label">Link Governance</span>
                        <span class="kpi-value" id="child-kpi-link-source">--</span>
                        <span class="kpi-meta" id="child-kpi-invite-meta">Invitation trace: --</span>
                    </div>
                </div>

                {{-- Course Attendance Breakdown --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13.5px;">Course Attendance Breakdown</h4>
                    <div id="child-course-bars" class="chart-box" style="margin-bottom: 10px;"></div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>Total</th>
                                    <th>Present</th>
                                    <th>Late</th>
                                    <th>Absent</th>
                                    <th>Excused</th>
                                    <th>Attendance %</th>
                                </tr>
                            </thead>
                            <tbody id="child-courses-tbody"></tbody>
                        </table>
                    </div>
                </div>

                {{-- Recent Verified Attendance Sessions (Module 2) --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13.5px;">Recent Verified Attendance Sessions (Module 2)</h4>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Course / Class</th>
                                    <th>Venue</th>
                                    <th>Outcome</th>
                                    <th>Verification</th>
                                    <th>Checked In</th>
                                </tr>
                            </thead>
                            <tbody id="child-recent-sessions-tbody"></tbody>
                        </table>
                    </div>
                </div>

                {{-- Weekly Timetable --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13.5px;">Weekly Timetable Slots (Module 1)</h4>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Day</th>
                                    <th>Time</th>
                                    <th>Course</th>
                                    <th>Class</th>
                                    <th>Venue</th>
                                    <th>Tutor</th>
                                </tr>
                            </thead>
                            <tbody id="child-timetable-tbody"></tbody>
                        </table>
                    </div>
                </div>

                {{-- Module 3 Leave Quota Pools & Request History --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13.5px;">Leave Quota Pools &amp; Request History (Module 3)</h4>
                    <div id="child-leave-quotas" class="quota-grid" style="margin-bottom: 10px;"></div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Ref / Type</th>
                                    <th>Course</th>
                                    <th>Dates</th>
                                    <th>Days</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="child-leaves-tbody"></tbody>
                        </table>
                    </div>
                </div>

                {{-- Recent Child Alerts --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13.5px;">Recent Child Alerts (Module 5)</h4>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Event</th>
                                    <th>Subject</th>
                                    <th>Channel</th>
                                    <th>Status</th>
                                    <th>Sent / Created</th>
                                </tr>
                            </thead>
                            <tbody id="child-alerts-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Live Module 7 Parent-Student Link Governance Panel --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Live Module 7 Parent-Student Link Governance</h3>
                        <p class="card-subtitle">
                            Consumes Module 7 <span class="mono">StandardApiResponse</span> endpoints: <span class="mono">GET /api/users/parent-links</span>, <span class="mono">POST /api/users/parent-links/invitations</span>, <span class="mono">POST /api/users/parent-links/accept</span>, <span class="mono">DELETE /api/users/parent-links/invitations/{id}</span>, <span class="mono">DELETE /api/users/parent-links/{student}</span>.
                        </p>
                    </div>
                    <div class="btn-row">
                        <input id="m7-filter-student-id" type="number" min="1" class="input" style="width: 140px;" placeholder="Student ID (Admin)">
                        <button type="button" class="btn btn-primary" id="btn-load-m7-links">Refresh Module 7 Links</button>
                    </div>
                </div>

                <div class="grid-2">
                    {{-- Parent Redeem Code --}}
                    <div class="chart-box">
                        <strong style="font-size: 13px;">Parent: Redeem Single-Use Invite Code</strong>
                        <p class="text-xs text-muted" style="margin: 0;">Calls <span class="mono">POST /api/users/parent-links/accept</span> (Parent role only). Seeded test code: <span class="mono">ATT-DEMO20269804</span> (email-restricted to <span class="mono">parent.tan@tarc.edu.my</span>).</p>
                        <form id="form-accept-invite" class="btn-row">
                            <input id="input-invite-code" type="text" class="input mono" style="flex: 1; min-width: 170px;" placeholder="ATT-XXXXXXXXXXXX" required>
                            <button type="submit" class="btn btn-teal">Redeem Code</button>
                        </form>
                        <div id="accept-invite-result" class="text-xs text-muted"></div>
                    </div>

                    {{-- Student/Admin Generate Invite Code --}}
                    <div class="chart-box">
                        <strong style="font-size: 13px;">Student / Admin: Generate Single-Use Invite Code</strong>
                        <p class="text-xs text-muted" style="margin: 0;">Calls <span class="mono">POST /api/users/parent-links/invitations</span>. Plaintext code is displayed once; only SHA-256 hash is stored.</p>
                        <form id="form-create-invite" class="filter-grid">
                            <div class="field">
                                <label for="invite-student-id">Student ID (Admin req / Student opt)</label>
                                <input id="invite-student-id" type="number" min="1" class="input" placeholder="Auto for Student">
                            </div>
                            <div class="field">
                                <label for="invite-parent-email">Restrict Parent Email (opt)</label>
                                <input id="invite-parent-email" type="email" class="input" placeholder="parent@tarc.edu.my">
                            </div>
                            <div class="field">
                                <label for="invite-ttl-minutes">TTL Minutes</label>
                                <input id="invite-ttl-minutes" type="number" min="5" max="10080" value="60" class="input">
                            </div>
                            <div class="field">
                                <button type="submit" class="btn btn-primary">Generate Invite</button>
                            </div>
                        </form>
                        <div id="generated-invite-box" class="code-callout hidden"></div>
                    </div>
                </div>

                {{-- Active Links Table --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13px;">Active Parent-Student Links</h4>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Scope / Role</th>
                                    <th>Parent</th>
                                    <th>Student</th>
                                    <th>Programme / Faculty</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="m7-links-tbody">
                                <tr><td colspan="5" class="text-muted">Click "Refresh Module 7 Links" after signing in.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Invitations Table --}}
                <div>
                    <h4 style="margin: 0 0 8px; font-size: 13px;">Parent Link Invitations</h4>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Code Prefix</th>
                                    <th>Student</th>
                                    <th>Restricted Email</th>
                                    <th>Status</th>
                                    <th>Expires At</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="m7-invitations-tbody">
                                <tr><td colspan="7" class="text-muted">Invitations appear for Student and Faculty Admin (when filtered by Student ID).</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- BOLA / IDOR Security Verification Card --}}
            <div class="card security-card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">BOLA / IDOR Security Verification Card</h3>
                        <p class="card-subtitle">
                            Sign in as <span class="mono">parent.lim@tarc.edu.my</span> (linked to students 1 &amp; 2) and query unlinked student ID <span class="mono">3</span> against <span class="mono">GET /api/parent/students/{id}/overview</span> to prove live <span class="mono">403 Forbidden</span> enforcement via <span class="mono">ParentStudentPolicy::viewChild</span>.
                        </p>
                    </div>
                </div>
                <form id="form-bola-test" class="btn-row">
                    <label for="input-bola-student-id" class="text-sm" style="font-weight: 600;">Target Student ID:</label>
                    <input id="input-bola-student-id" type="number" min="1" value="3" class="input mono" style="width: 110px;" required>
                    <button type="submit" class="btn btn-danger">Test BOLA / IDOR Access</button>
                </form>
                <div id="bola-test-result" class="security-result text-xs text-muted">
                    Run the test to inspect HTTP status code, X-Request-Id, and policy denial payload.
                </div>
            </div>
        </section>

        {{-- ══════════════════════════════════════════════════════════════════
             TAB 3 — NOTIFICATION CENTER & AWS SES DISPATCH (MODULE 5)
             ══════════════════════════════════════════════════════════════════ --}}
        <section id="tab-panel-notifications" class="tab-panel" role="tabpanel" aria-labelledby="tab-btn-notifications">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Notification Inbox &amp; Delivery History</h2>
                        <p class="card-subtitle">
                            Consumes <span class="mono">GET /api/notifications</span>, <span class="mono">PATCH /api/notifications/{id}/read</span>, <span class="mono">POST /api/notifications/read-all</span>, and <span class="mono">POST /api/notifications/{id}/retry</span>.
                        </p>
                    </div>
                    <div class="btn-row">
                        <button type="button" class="btn btn-primary" id="btn-load-notifications">Refresh Inbox</button>
                        <button type="button" class="btn btn-teal" id="btn-mark-all-read">Mark All Read</button>
                    </div>
                </div>

                <div class="filter-grid">
                    <div class="field">
                        <label for="notif-filter-event">Event Type</label>
                        <select id="notif-filter-event" class="select">
                            <option value="">All Event Types</option>
                            <option value="low_attendance">low_attendance</option>
                            <option value="enrollment">enrollment</option>
                            <option value="leave_decision">leave_decision</option>
                            <option value="replacement_decision">replacement_decision</option>
                            <option value="login_alert">login_alert</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="notif-filter-status">Delivery Status</label>
                        <select id="notif-filter-status" class="select">
                            <option value="">All Statuses</option>
                            <option value="sent">sent</option>
                            <option value="pending">pending</option>
                            <option value="failed">failed</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="checkbox-label">
                            <input id="notif-filter-unread" type="checkbox">
                            Unread only
                        </label>
                    </div>
                    <div class="field" id="notif-scope-wrap">
                        <label class="checkbox-label">
                            <input id="notif-filter-scope-all" type="checkbox">
                            Admin scope=all (system-wide)
                        </label>
                    </div>
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Event &amp; Channel</th>
                                <th>Recipient</th>
                                <th>Subject &amp; Message</th>
                                <th>Delivery Status</th>
                                <th>Read State</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="notifications-tbody">
                            <tr><td colspan="7" class="text-muted">Sign in and click "Refresh Inbox" to load notifications.</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="auth-row">
                    <span class="text-xs text-muted" id="notif-pagination-info">Page 1</span>
                    <div class="btn-row">
                        <button type="button" class="btn btn-sm" id="btn-notif-prev" disabled>Previous</button>
                        <button type="button" class="btn btn-sm" id="btn-notif-next" disabled>Next</button>
                    </div>
                </div>
            </div>

            {{-- Admin Dispatch Notification Form --}}
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Admin Notification Dispatch (Observer Pattern + AWS SES)</h3>
                        <p class="card-subtitle">
                            Calls <span class="mono">POST /api/notifications/dispatch</span> (Faculty Admin · <span class="mono">audit.auto</span>). Passes through <span class="mono">NotificationSanitizer</span> + <span class="mono">AcademicEventSubject</span>. Direct <span class="mono">low_attendance</span> dispatch returns <span class="mono">409 Conflict</span> (verified-attendance safeguard).
                        </p>
                    </div>
                </div>

                <form id="form-dispatch-notification" style="display: flex; flex-direction: column; gap: 12px;">
                    <div class="filter-grid">
                        <div class="field">
                            <label for="dispatch-recipient-id">Recipient User ID</label>
                            <input id="dispatch-recipient-id" type="number" min="1" value="6" required class="input">
                        </div>
                        <div class="field">
                            <label for="dispatch-event-type">Event Type</label>
                            <select id="dispatch-event-type" class="select">
                                <option value="enrollment">enrollment</option>
                                <option value="leave_decision">leave_decision</option>
                                <option value="replacement_decision">replacement_decision</option>
                                <option value="login_alert">login_alert</option>
                                <option value="low_attendance">low_attendance (test 409 safeguard)</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="dispatch-channel">Channel</label>
                            <select id="dispatch-channel" class="select">
                                <option value="both">both (In-App + AWS SES)</option>
                                <option value="in_app">in_app</option>
                                <option value="email_ses">email_ses</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="dispatch-student-id">Student ID (optional)</label>
                            <input id="dispatch-student-id" type="number" min="1" class="input" placeholder="e.g. 1">
                        </div>
                        <div class="field">
                            <label for="dispatch-offering-id">Course Offering ID (optional)</label>
                            <input id="dispatch-offering-id" type="number" min="1" class="input" placeholder="e.g. 1">
                        </div>
                    </div>

                    <div class="field">
                        <label for="dispatch-subject">Subject (sanitized against SMTP/SES CRLF injection)</label>
                        <input id="dispatch-subject" type="text" maxlength="255" required class="input" placeholder="e.g. Enrolment Confirmed for BMIT3173">
                    </div>

                    <div class="field">
                        <label for="dispatch-message">Message Body (HTML tags stripped by NotificationSanitizer)</label>
                        <textarea id="dispatch-message" maxlength="5000" required class="textarea" placeholder="Enter alert notification body..."></textarea>
                    </div>

                    <div class="btn-row">
                        <button type="submit" class="btn btn-primary" id="btn-dispatch-notification">Dispatch Notification</button>
                        <span id="dispatch-result-note" class="text-xs text-muted"></span>
                    </div>
                </form>
            </div>
        </section>
    </main>

    {{-- ── Collapsible Live API Envelope Inspector ── --}}
    <section id="envelope-inspector" class="inspector" aria-label="Live API Envelope Inspector">
        <div class="inspector-bar" id="inspector-toggle-bar" role="button" tabindex="0" aria-expanded="false">
            <div class="btn-row">
                <strong style="font-size: 12.5px;">Live API Envelope Inspector</strong>
                <span class="badge badge-teal" id="inspector-count-badge">0 calls</span>
                <span class="text-xs" style="color: #94a3b8;">Tracks last 12 API calls · X-Request-Id · HTTP status · latency ms · raw response JSON</span>
            </div>
            <div class="btn-row">
                <button type="button" class="btn btn-sm" id="btn-clear-inspector">Clear</button>
                <span class="text-xs mono" id="inspector-chevron">EXPAND ▲</span>
            </div>
        </div>
        <div id="inspector-body" class="inspector-body hidden">
            <div id="inspector-list" class="inspector-list">
                <div class="text-xs" style="color: #94a3b8;">No API calls recorded yet.</div>
            </div>
            <pre id="inspector-json" class="inspector-pre">Select an API call to inspect its response envelope and X-Request-Id correlation.</pre>
        </div>
    </section>

    {{-- ── Toggleable MVC & GoF Design Pattern Class Path Footer Banner ── --}}
    <footer class="mvc-footer">
        <div class="mvc-footer-inner">
            <div class="mvc-footer-top">
                <div>
                    <strong>AttendChain Modules 4 &amp; 5</strong> · Author: <strong>Chaw Chun Jia (2509815)</strong> · BMIT3173 Integrative Programming (TAR UMT)
                </div>
                <button type="button" class="nav-chip" id="btn-toggle-mvc">Toggle MVC &amp; GoF Banner</button>
            </div>
            <div id="mvc-banner" class="mvc-grid">
                <div class="mvc-box">
                    <div class="mvc-box-title">MVC Controllers &amp; Blade View</div>
                    <div class="mvc-box-text">
                        App\Http\Controllers\Api\AnalyticsApiController · AlertPolicyApiController · ParentPortalApiController · NotificationApiController · AnalyticsAndParentPortalViewController → resources/views/analytics/portal.blade.php + public/js/analytics-portal.js
                    </div>
                </div>
                <div class="mvc-box">
                    <div class="mvc-box-title">Module 4 — GoF Strategy Pattern</div>
                    <div class="mvc-box-text">
                        App\Services\Analytics\AnalyticsContext (App\Contracts\Analytics\AnalyticsReportStrategy) → TurnUpRateStrategy · LowAttendanceRiskStrategy · LeaveReplacementTrendStrategy
                    </div>
                </div>
                <div class="mvc-box">
                    <div class="mvc-box-title">Module 5 — GoF Observer Pattern</div>
                    <div class="mvc-box-text">
                        App\Observers\AcademicEventSubject (AcademicEventSubjectInterface / AcademicEventObserverInterface) → NotificationPersistenceObserver · AwsSesEmailObserver · LowAttendanceCooldownObserver
                    </div>
                </div>
            </div>
        </div>
    </footer>
</div>

<div id="toast-stack" class="toast-stack" aria-live="polite"></div>

<script src="{{ asset('js/analytics-portal.js') }}" defer></script>
</body>
</html>
