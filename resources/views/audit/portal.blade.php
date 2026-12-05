{{--
/**
 * Author: Leong Kai Sheng
 * Module: Module 6 & Module 7 - Audit & User Management Portal UI
 * Description: Self-contained Blade web dashboard at /audit-portal for blockchain-anchored audit logs,
 *              AI compliance summaries, Factory Method user provisioning, API token security, and
 *              parent-student invitation linking. Zero external CDN dependencies.
 */
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AttendChain · Audit, AI &amp; User Management Portal</title>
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

            --orange-800: #9a3412;
            --orange-500: #f97316;
            --orange-200: #fed7aa;
            --orange-50: #fff7ed;

            --sky-700: #0369a1;
            --sky-200: #bae6fd;
            --sky-50: #f0f9ff;

            --violet-700: #6d28d9;
            --violet-200: #ddd6fe;
            --violet-50: #f5f3ff;

            --teal-700: #0f766e;
            --teal-200: #99f6e4;
            --teal-50: #f0fdfa;

            --radius-sm: 6px;
            --radius-md: 10px;
            --radius-lg: 14px;
            --shadow-xs: 0 1px 2px rgba(15, 23, 42, 0.05);
            --shadow-sm: 0 1px 3px rgba(15, 23, 42, 0.07), 0 1px 2px rgba(15, 23, 42, 0.04);
            --shadow-md: 0 6px 18px rgba(15, 23, 42, 0.09), 0 2px 6px rgba(15, 23, 42, 0.04);
            --shadow-lg: 0 20px 48px rgba(15, 23, 42, 0.24), 0 8px 16px rgba(15, 23, 42, 0.12);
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

        .hidden {
            display: none !important;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        .mono {
            font-family: var(--font-mono);
        }

        .text-muted {
            color: var(--slate-500);
        }

        .text-xs {
            font-size: 11.5px;
        }

        .text-sm {
            font-size: 12.5px;
        }

        /* ── Top Navbar ─────────────────────────────────────────── */
        .navbar {
            background: linear-gradient(135deg, var(--navy-950) 0%, var(--navy-900) 55%, #172554 100%);
            color: var(--white);
            border-bottom: 1px solid rgba(99, 102, 241, 0.35);
            position: sticky;
            top: 0;
            z-index: 40;
            box-shadow: 0 2px 12px rgba(9, 15, 29, 0.25);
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
            background: linear-gradient(135deg, var(--indigo-500), #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.4);
            flex-shrink: 0;
        }

        .brand-title {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--white);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .brand-tag {
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            background: rgba(99, 102, 241, 0.25);
            color: #c7d2fe;
            border: 1px solid rgba(129, 140, 248, 0.35);
            padding: 1px 7px;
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
            cursor: default;
        }

        a.nav-chip, button.nav-chip {
            cursor: pointer;
            font-family: inherit;
        }

        a.nav-chip:hover, button.nav-chip:hover {
            background: rgba(255, 255, 255, 0.14);
            border-color: rgba(165, 180, 252, 0.45);
        }

        .nav-chip-label {
            color: var(--slate-400);
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .session-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.28);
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
            background: rgba(148, 163, 184, 0.2);
            color: #cbd5e1;
        }

        .session-role-tag.role-faculty_admin,
        .session-role-tag.role-admin {
            background: rgba(99, 102, 241, 0.35);
            color: #e0e7ff;
            border: 1px solid rgba(129, 140, 248, 0.5);
        }

        .session-role-tag.role-student {
            background: rgba(14, 165, 233, 0.3);
            color: #bae6fd;
            border: 1px solid rgba(56, 189, 248, 0.45);
        }

        .session-role-tag.role-parent {
            background: rgba(139, 92, 246, 0.32);
            color: #ddd6fe;
            border: 1px solid rgba(167, 139, 250, 0.45);
        }

        .session-role-tag.role-tutor {
            background: rgba(20, 184, 166, 0.28);
            color: #99f6e4;
            border: 1px solid rgba(45, 212, 191, 0.45);
        }

        /* ── Main Container ─────────────────────────────────────── */
        .page-shell {
            flex: 1;
            max-width: 1440px;
            width: 100%;
            margin: 0 auto;
            padding: 18px 24px 28px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        /* ── Cards ──────────────────────────────────────────────── */
        .card {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
        }

        .card-header {
            padding: 14px 18px;
            border-bottom: 1px solid var(--slate-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .card-title {
            margin: 0;
            font-size: 14.5px;
            font-weight: 700;
            color: var(--navy-900);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .card-subtitle {
            margin: 2px 0 0;
            font-size: 12px;
            color: var(--slate-500);
        }

        .card-body {
            padding: 16px 18px;
        }

        /* ── Auth Bar ───────────────────────────────────────────── */
        .auth-bar {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-left: 4px solid var(--indigo-600);
            border-radius: var(--radius-md);
            padding: 12px 16px;
            box-shadow: var(--shadow-xs);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .auth-bar.connected {
            border-left-color: var(--green-500);
        }

        .auth-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px 18px;
        }

        .auth-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 7px;
        }

        .auth-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--slate-500);
            margin-right: 2px;
        }

        .auth-divider {
            width: 1px;
            height: 24px;
            background: var(--slate-200);
            margin: 0 2px;
        }

        .token-input-wrap {
            position: relative;
            display: inline-flex;
            align-items: center;
        }

        .token-input-wrap input {
            width: 245px;
            padding-right: 34px;
            font-family: var(--font-mono);
            font-size: 12px;
        }

        .token-eye-btn {
            position: absolute;
            right: 6px;
            background: transparent;
            border: none;
            color: var(--slate-400);
            cursor: pointer;
            padding: 3px;
            display: inline-flex;
            border-radius: 4px;
        }

        .token-eye-btn:hover {
            color: var(--navy-800);
            background: var(--slate-100);
        }

        .auth-footnote {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 11.5px;
            color: var(--slate-500);
            border-top: 1px dashed var(--slate-200);
            padding-top: 7px;
        }

        /* ── Buttons ────────────────────────────────────────────── */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 7px 12px;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            line-height: 1.25;
            border-radius: var(--radius-sm);
            border: 1px solid var(--slate-300);
            background: var(--white);
            color: var(--navy-800);
            cursor: pointer;
            transition: background 0.14s, border-color 0.14s, color 0.14s, box-shadow 0.14s, transform 0.08s;
            white-space: nowrap;
            text-decoration: none;
        }

        .btn:hover:not(:disabled) {
            background: var(--slate-50);
            border-color: var(--slate-400);
        }

        .btn:active:not(:disabled) {
            transform: translateY(0.5px);
        }

        .btn:focus-visible {
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.24);
        }

        .btn:disabled {
            opacity: 0.52;
            cursor: not-allowed;
        }

        .btn-xs {
            padding: 4px 8px;
            font-size: 11.5px;
            border-radius: 5px;
            gap: 4px;
        }

        .btn-sm {
            padding: 5.5px 10px;
            font-size: 12px;
        }

        .btn-primary {
            background: var(--indigo-600);
            border-color: var(--indigo-600);
            color: var(--white);
            box-shadow: 0 1px 2px rgba(79, 70, 229, 0.25);
        }

        .btn-primary:hover:not(:disabled) {
            background: var(--indigo-700);
            border-color: var(--indigo-700);
        }

        .btn-navy {
            background: var(--navy-800);
            border-color: var(--navy-800);
            color: var(--white);
        }

        .btn-navy:hover:not(:disabled) {
            background: var(--navy-900);
            border-color: var(--navy-900);
        }

        .btn-success {
            background: var(--green-50);
            border-color: var(--green-200);
            color: var(--green-700);
        }

        .btn-success:hover:not(:disabled) {
            background: #d1fae5;
            border-color: #6ee7b7;
        }

        .btn-warning {
            background: var(--amber-50);
            border-color: var(--amber-200);
            color: var(--amber-800);
        }

        .btn-warning:hover:not(:disabled) {
            background: #fef3c7;
            border-color: #fcd34d;
        }

        .btn-danger {
            background: var(--red-50);
            border-color: var(--red-200);
            color: var(--red-700);
        }

        .btn-danger:hover:not(:disabled) {
            background: #fee2e2;
            border-color: #fca5a5;
        }

        .btn-danger-solid {
            background: var(--red-600);
            border-color: var(--red-600);
            color: var(--white);
        }

        .btn-danger-solid:hover:not(:disabled) {
            background: var(--red-700);
            border-color: var(--red-700);
        }

        .btn-indigo-soft {
            background: var(--indigo-50);
            border-color: var(--indigo-100);
            color: var(--indigo-700);
        }

        .btn-indigo-soft:hover:not(:disabled) {
            background: var(--indigo-100);
            border-color: #c7d2fe;
        }

        .btn-preset {
            padding: 5px 9px;
            font-size: 11.5px;
            background: var(--slate-50);
            border-color: var(--slate-200);
            color: var(--navy-800);
        }

        .btn-preset:hover:not(:disabled) {
            background: var(--indigo-50);
            border-color: #a5b4fc;
            color: var(--indigo-700);
        }

        .btn-preset.active-preset {
            background: var(--indigo-50);
            border-color: var(--indigo-500);
            color: var(--indigo-700);
        }

        /* ── Form Controls ──────────────────────────────────────── */
        .input, .select, .textarea {
            font-family: inherit;
            font-size: 12.5px;
            color: var(--navy-900);
            background: var(--white);
            border: 1px solid var(--slate-300);
            border-radius: var(--radius-sm);
            padding: 6.5px 10px;
            line-height: 1.35;
            transition: border-color 0.14s, box-shadow 0.14s;
        }

        .input:focus, .select:focus, .textarea:focus {
            outline: none;
            border-color: var(--indigo-500);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.16);
        }

        .input-full, .select-full, .textarea-full {
            width: 100%;
        }

        .textarea {
            min-height: 108px;
            resize: vertical;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 4px;
            margin-bottom: 12px;
        }

        .field:last-child {
            margin-bottom: 0;
        }

        .field label {
            font-size: 12px;
            font-weight: 600;
            color: var(--navy-800);
        }

        .field .req {
            color: var(--red-600);
            margin-left: 2px;
        }

        .field-hint {
            font-size: 11px;
            color: var(--slate-500);
        }

        .field-error {
            font-size: 11.5px;
            color: var(--red-700);
            font-weight: 500;
        }

        .form-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .checkbox-row {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: center;
        }

        .checkbox-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12.5px;
            color: var(--navy-800);
            cursor: pointer;
            font-weight: 500;
        }

        .checkbox-label input[type="checkbox"] {
            accent-color: var(--indigo-600);
            width: 15px;
            height: 15px;
            cursor: pointer;
        }

        .form-alert {
            padding: 10px 12px;
            border-radius: var(--radius-sm);
            font-size: 12px;
            margin-bottom: 12px;
            border: 1px solid var(--red-200);
            background: var(--red-50);
            color: var(--red-700);
        }

        .form-alert ul {
            margin: 4px 0 0;
            padding-left: 18px;
        }

        /* ── Tabs ───────────────────────────────────────────────── */
        .tabs-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 6px;
            box-shadow: var(--shadow-xs);
        }

        .tab-btn {
            flex: 1 1 220px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 7px;
            border: 1px solid transparent;
            background: transparent;
            color: var(--slate-600);
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s;
        }

        .tab-btn:hover {
            background: var(--slate-50);
            color: var(--navy-900);
        }

        .tab-btn[aria-selected="true"] {
            background: var(--navy-900);
            color: var(--white);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.18);
        }

        .tab-module-pill {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 2px 6px;
            border-radius: 4px;
            background: var(--slate-100);
            color: var(--slate-600);
        }

        .tab-btn[aria-selected="true"] .tab-module-pill {
            background: rgba(99, 102, 241, 0.35);
            color: #e0e7ff;
        }

        .tab-panel {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        /* ── KPI Cards ──────────────────────────────────────────── */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
        }

        .kpi-card {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 14px 15px;
            box-shadow: var(--shadow-xs);
            display: flex;
            flex-direction: column;
            gap: 4px;
            position: relative;
            overflow: hidden;
        }

        .kpi-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--slate-300);
        }

        .kpi-card.kpi-indigo::before { background: var(--indigo-600); }
        .kpi-card.kpi-green::before { background: var(--green-500); }
        .kpi-card.kpi-red::before { background: var(--red-500); }
        .kpi-card.kpi-amber::before { background: var(--amber-500); }
        .kpi-card.kpi-navy::before { background: var(--navy-800); }
        .kpi-card.kpi-sky::before { background: #0284c7; }

        .kpi-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.045em;
            color: var(--slate-500);
        }

        .kpi-value {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.025em;
            color: var(--navy-900);
            line-height: 1.15;
        }

        .kpi-value.kpi-value-sm {
            font-size: 14.5px;
            line-height: 1.35;
            font-weight: 700;
            margin-top: 2px;
        }

        .kpi-value.is-valid { color: var(--green-600); }
        .kpi-value.is-invalid { color: var(--red-600); }
        .kpi-value.is-amber { color: var(--amber-600); }

        .kpi-sub {
            font-size: 11px;
            color: var(--slate-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ── Badges ─────────────────────────────────────────────── */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2.5px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.02em;
            text-transform: lowercase;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .badge-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
            flex-shrink: 0;
        }

        .badge-verified, .badge-active, .badge-generated, .badge-accepted {
            background: var(--green-50);
            color: var(--green-700);
            border-color: var(--green-200);
        }

        .badge-tampered, .badge-suspended, .badge-revoked {
            background: var(--red-50);
            color: var(--red-700);
            border-color: var(--red-200);
        }

        .badge-unanchored, .badge-expired {
            background: var(--amber-50);
            color: var(--amber-800);
            border-color: var(--amber-200);
        }

        .badge-pending, .badge-fallback {
            background: var(--slate-100);
            color: var(--navy-700);
            border-color: var(--slate-300);
        }

        .badge-failed {
            background: var(--orange-50);
            color: var(--orange-800);
            border-color: var(--orange-200);
        }

        .role-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .role-badge-faculty_admin, .role-badge-admin {
            background: var(--indigo-50);
            color: var(--indigo-700);
            border-color: var(--indigo-100);
        }

        .role-badge-student {
            background: var(--sky-50);
            color: var(--sky-700);
            border-color: var(--sky-200);
        }

        .role-badge-parent {
            background: var(--violet-50);
            color: var(--violet-700);
            border-color: var(--violet-200);
        }

        .role-badge-tutor {
            background: var(--teal-50);
            color: var(--teal-700);
            border-color: var(--teal-200);
        }

        .role-badge-default {
            background: var(--slate-100);
            color: var(--slate-600);
            border-color: var(--slate-200);
        }

        .module-pill {
            display: inline-flex;
            align-items: center;
            padding: 1.5px 7px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 700;
            background: var(--slate-100);
            color: var(--navy-800);
            border: 1px solid var(--slate-200);
        }

        /* ── Toolbar ────────────────────────────────────────────── */
        .toolbar {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 14px 16px;
            border-bottom: 1px solid var(--slate-200);
            background: var(--slate-50);
            border-radius: var(--radius-lg) var(--radius-lg) 0 0;
        }

        .toolbar-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 10px;
        }

        .toolbar-filters, .toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .search-input {
            width: 230px;
        }

        .date-group {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11.5px;
            color: var(--slate-500);
            font-weight: 600;
        }

        /* ── Tables ─────────────────────────────────────────────── */
        .table-wrap {
            overflow-x: auto;
            width: 100%;
        }

        table.data-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 12.5px;
        }

        table.data-table thead th {
            background: var(--slate-50);
            color: var(--slate-600);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.045em;
            padding: 10px 12px;
            border-bottom: 1px solid var(--slate-200);
            white-space: nowrap;
        }

        table.data-table tbody td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--slate-100);
            vertical-align: top;
            color: var(--navy-900);
        }

        table.data-table tbody tr:hover {
            background: #f8fafc;
        }

        table.data-table tbody tr.row-tampered {
            background: #fff5f5;
        }

        table.data-table tbody tr.row-tampered:hover {
            background: #fee2e2;
        }

        .table-empty {
            padding: 40px 20px;
            text-align: center;
            color: var(--slate-500);
        }

        .table-empty-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--navy-800);
            margin-bottom: 4px;
        }

        .hash-cell {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: var(--slate-100);
            border: 1px solid var(--slate-200);
            padding: 2px 6px;
            border-radius: 5px;
            font-family: var(--font-mono);
            font-size: 11px;
            color: var(--navy-800);
        }

        .copy-icon-btn {
            background: transparent;
            border: none;
            color: var(--slate-500);
            cursor: pointer;
            padding: 1px 3px;
            border-radius: 3px;
            font-size: 10.5px;
            font-weight: 600;
            line-height: 1;
            display: inline-flex;
            align-items: center;
        }

        .copy-icon-btn:hover {
            background: var(--slate-200);
            color: var(--navy-900);
        }

        .summary-clamp {
            max-width: 310px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            font-size: 12px;
            color: var(--navy-700);
            line-height: 1.4;
        }

        .actions-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            min-width: 170px;
        }

        .pagination-bar {
            padding: 11px 16px;
            border-top: 1px solid var(--slate-200);
            background: var(--slate-50);
            border-radius: 0 0 var(--radius-lg) var(--radius-lg);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
            color: var(--slate-600);
        }

        .pagination-controls {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* ── Banners & Callouts ─────────────────────────────────── */
        .banner {
            border-radius: var(--radius-md);
            padding: 12px 16px;
            border: 1px solid var(--slate-200);
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            font-size: 12.5px;
        }

        .banner-success {
            background: var(--green-50);
            border-color: var(--green-200);
            color: var(--green-700);
        }

        .banner-danger {
            background: var(--red-50);
            border-color: var(--red-200);
            color: var(--red-700);
        }

        .banner-warning {
            background: var(--amber-50);
            border-color: var(--amber-200);
            color: var(--amber-800);
        }

        .banner-info {
            background: var(--indigo-50);
            border-color: var(--indigo-100);
            color: var(--indigo-700);
        }

        .reveal-box {
            border-radius: var(--radius-md);
            border: 1.5px dashed var(--amber-500);
            background: var(--amber-50);
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .reveal-box-title {
            font-size: 12.5px;
            font-weight: 800;
            color: var(--amber-800);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .reveal-code {
            font-family: var(--font-mono);
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.04em;
            background: var(--navy-900);
            color: #fde68a;
            padding: 10px 14px;
            border-radius: var(--radius-sm);
            word-break: break-all;
            user-select: all;
        }

        .reveal-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        /* ── Profile & Linking Grid ─────────────────────────────── */
        .two-col {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            align-items: start;
        }

        .profile-hero {
            display: flex;
            align-items: center;
            gap: 14px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--slate-100);
            margin-bottom: 14px;
        }

        .avatar-circle {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--indigo-600), #0284c7);
            color: var(--white);
            font-size: 18px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            overflow: hidden;
            border: 2px solid var(--indigo-100);
        }

        .avatar-circle.avatar-sm {
            width: 32px;
            height: 32px;
            font-size: 12px;
            border-width: 1px;
        }

        .avatar-circle img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }

        .meta-grid-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .meta-item {
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-sm);
            padding: 8px 10px;
            min-width: 0;
        }

        .meta-item-label {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--slate-500);
            margin-bottom: 2px;
        }

        .meta-item-value {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--navy-900);
            word-break: break-word;
        }

        .security-action-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 12px 14px;
            background: var(--slate-50);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 10px;
        }

        .security-action-card:last-child {
            margin-bottom: 0;
        }

        .security-action-title {
            font-size: 13px;
            font-weight: 700;
            color: var(--navy-900);
        }

        .security-action-desc {
            font-size: 11.5px;
            color: var(--slate-500);
            margin-top: 2px;
        }

        .user-cell {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .section-heading {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.045em;
            color: var(--slate-600);
            margin: 14px 0 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* ── Live API Envelope Inspector ────────────────────────── */
        .inspector-panel {
            background: var(--navy-900);
            color: #e2e8f0;
            border: 1px solid var(--navy-700);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        .inspector-header {
            padding: 11px 16px;
            background: linear-gradient(90deg, var(--navy-950), var(--navy-900));
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            cursor: pointer;
            user-select: none;
        }

        .inspector-header:hover {
            background: var(--navy-800);
        }

        .inspector-left, .inspector-right {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }

        .inspector-chevron {
            transition: transform 0.18s ease;
            color: var(--slate-400);
            flex-shrink: 0;
        }

        .inspector-panel.is-open .inspector-chevron {
            transform: rotate(90deg);
        }

        .method-badge {
            font-family: var(--font-mono);
            font-size: 10.5px;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: 4px;
            background: rgba(99, 102, 241, 0.28);
            color: #c7d2fe;
            border: 1px solid rgba(129, 140, 248, 0.4);
        }

        .method-badge.m-GET { background: rgba(14, 165, 233, 0.24); color: #bae6fd; border-color: rgba(56, 189, 248, 0.4); }
        .method-badge.m-POST { background: rgba(16, 185, 129, 0.24); color: #a7f3d0; border-color: rgba(52, 211, 153, 0.4); }
        .method-badge.m-PATCH { background: rgba(245, 158, 11, 0.24); color: #fde68a; border-color: rgba(251, 191, 36, 0.4); }
        .method-badge.m-DELETE { background: rgba(239, 68, 68, 0.24); color: #fecaca; border-color: rgba(248, 113, 113, 0.4); }

        .http-badge {
            font-family: var(--font-mono);
            font-size: 10.5px;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: 4px;
            background: rgba(148, 163, 184, 0.2);
            color: #cbd5e1;
        }

        .http-badge.s-ok { background: rgba(16, 185, 129, 0.28); color: #a7f3d0; }
        .http-badge.s-warn { background: rgba(245, 158, 11, 0.28); color: #fde68a; }
        .http-badge.s-err { background: rgba(239, 68, 68, 0.3); color: #fecaca; }

        .inspector-meta-chip {
            font-family: var(--font-mono);
            font-size: 11px;
            color: #94a3b8;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 2px 7px;
            border-radius: 4px;
        }

        .inspector-body {
            border-top: 1px solid var(--navy-700);
            padding: 12px 16px;
            background: #0b1220;
        }

        .inspector-pre {
            margin: 0;
            font-family: var(--font-mono);
            font-size: 11.5px;
            line-height: 1.5;
            color: #dbeafe;
            max-height: 320px;
            overflow: auto;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .inspector-select {
            background: var(--navy-800);
            color: #e2e8f0;
            border: 1px solid var(--navy-700);
            border-radius: 4px;
            padding: 3px 6px;
            font-size: 11px;
            font-family: var(--font-mono);
            max-width: 240px;
        }

        /* ── MVC Class Path Footer Banner ───────────────────────── */
        .mvc-banner {
            background: var(--navy-950);
            color: var(--slate-400);
            border-top: 1px solid rgba(99, 102, 241, 0.3);
            font-size: 11.5px;
            padding: 9px 24px;
        }

        .mvc-banner-inner {
            max-width: 1440px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 16px;
        }

        .mvc-path {
            font-family: var(--font-mono);
            font-size: 11px;
            color: #cbd5e1;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px 10px;
        }

        .mvc-path strong {
            color: #a5b4fc;
            font-weight: 700;
        }

        .mvc-sep {
            color: var(--slate-600);
        }

        /* ── Modals ─────────────────────────────────────────────── */
        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(9, 15, 29, 0.62);
            backdrop-filter: blur(2px);
            z-index: 80;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            overflow-y: auto;
        }

        .modal-dialog {
            background: var(--white);
            border-radius: var(--radius-lg);
            border: 1px solid var(--slate-200);
            box-shadow: var(--shadow-lg);
            width: 100%;
            max-width: 640px;
            max-height: calc(100vh - 40px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            animation: modalPop 0.14s ease-out;
        }

        .modal-dialog.modal-lg {
            max-width: 880px;
        }

        .modal-dialog.modal-sm {
            max-width: 460px;
        }

        @keyframes modalPop {
            from { opacity: 0; transform: translateY(8px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .modal-header {
            padding: 15px 20px;
            border-bottom: 1px solid var(--slate-200);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: var(--slate-50);
        }

        .modal-title {
            margin: 0;
            font-size: 15.5px;
            font-weight: 800;
            color: var(--navy-900);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .modal-close {
            background: transparent;
            border: 1px solid transparent;
            color: var(--slate-500);
            cursor: pointer;
            font-size: 18px;
            line-height: 1;
            width: 30px;
            height: 30px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close:hover {
            background: var(--slate-200);
            color: var(--navy-900);
        }

        .modal-body {
            padding: 18px 20px;
            overflow-y: auto;
            flex: 1;
        }

        .modal-footer {
            padding: 12px 20px;
            border-top: 1px solid var(--slate-200);
            background: var(--slate-50);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
        }

        .code-block {
            background: var(--navy-900);
            color: #e2e8f0;
            font-family: var(--font-mono);
            font-size: 11.5px;
            line-height: 1.5;
            padding: 12px 14px;
            border-radius: var(--radius-sm);
            overflow-x: auto;
            max-height: 240px;
            margin: 0;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .hash-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-sm);
            padding: 7px 10px;
            margin-bottom: 6px;
        }

        .hash-row-value {
            font-family: var(--font-mono);
            font-size: 11px;
            color: var(--navy-900);
            word-break: break-all;
        }

        .factory-banner {
            background: var(--indigo-50);
            border: 1px solid var(--indigo-100);
            border-radius: var(--radius-sm);
            padding: 8px 12px;
            margin-bottom: 12px;
            font-size: 11.5px;
            color: var(--indigo-700);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }

        .demo-callout {
            background: linear-gradient(135deg, #eef2ff 0%, #f0f9ff 100%);
            border: 1px solid #c7d2fe;
            border-radius: var(--radius-md);
            padding: 11px 13px;
            margin-bottom: 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        /* ── Toasts ─────────────────────────────────────────────── */
        .toast-container {
            position: fixed;
            top: 72px;
            right: 20px;
            z-index: 120;
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-width: 390px;
            width: calc(100vw - 40px);
            pointer-events: none;
        }

        .toast {
            pointer-events: auto;
            background: var(--navy-900);
            color: var(--white);
            border-radius: var(--radius-md);
            padding: 11px 14px;
            box-shadow: var(--shadow-lg);
            border-left: 4px solid var(--indigo-500);
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            font-size: 12.5px;
            animation: toastIn 0.18s ease-out;
        }

        .toast.toast-success { border-left-color: var(--green-500); }
        .toast.toast-error { border-left-color: var(--red-500); }
        .toast.toast-warning { border-left-color: var(--amber-500); }

        .toast-title {
            font-weight: 700;
            font-size: 12.5px;
            margin-bottom: 2px;
        }

        .toast-msg {
            color: #cbd5e1;
            font-size: 11.5px;
            line-height: 1.35;
            word-break: break-word;
        }

        .toast-close {
            background: transparent;
            border: none;
            color: var(--slate-400);
            cursor: pointer;
            font-size: 15px;
            line-height: 1;
            padding: 2px;
        }

        .toast-close:hover {
            color: var(--white);
        }

        @keyframes toastIn {
            from { opacity: 0; transform: translateX(16px); }
            to { opacity: 1; transform: translateX(0); }
        }

        .spinner {
            display: inline-block;
            width: 13px;
            height: 13px;
            border: 2px solid currentColor;
            border-right-color: transparent;
            border-radius: 50%;
            animation: spin 0.65s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .tampered-chip {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 4px;
            background: var(--white);
            border: 1px solid var(--red-200);
            color: var(--red-700);
            font-family: var(--font-mono);
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            margin-right: 4px;
            margin-top: 4px;
        }

        .tampered-chip:hover {
            background: #fee2e2;
        }

        .role-notice {
            padding: 18px 20px;
            border-radius: var(--radius-md);
            background: var(--white);
            border: 1px solid var(--amber-200);
            border-left: 4px solid var(--amber-500);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        /* ── Responsive Breakpoints ─────────────────────────────── */
        @media (max-width: 1200px) {
            .kpi-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 900px) {
            .two-col, .form-grid-2, .meta-grid-3 {
                grid-template-columns: 1fr;
            }
            .page-shell {
                padding: 14px 14px 24px;
            }
            .navbar-inner {
                padding: 10px 14px;
            }
        }

        @media (max-width: 640px) {
            .kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .token-input-wrap input, .search-input {
                width: 100%;
            }
            .auth-divider {
                display: none;
            }
        }
    </style>
</head>
<body>
<div
    id="audit-portal-root"
    data-api-base="{{ $apiBaseUrl }}"
    data-swagger-url="{{ $swaggerUrl }}"
    data-blockchain-driver="{{ $blockchainDriver }}"
    data-ai-driver="{{ $aiDriver }}"
    data-rate-limits="{{ json_encode($rateLimits) }}"
>
    {{-- Dark Top Navigation Bar --}}
    <header class="navbar" role="banner">
        <div class="navbar-inner">
            <div class="brand">
                <div class="brand-mark" aria-hidden="true">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </div>
                <div>
                    <h1 class="brand-title">
                        AttendChain
                        <span class="brand-tag">TAR UMT · FOCS</span>
                    </h1>
                    <p class="brand-subtitle">Module 6 &amp; 7 · Blockchain Audit, AI Summaries &amp; User Governance Portal</p>
                </div>
            </div>

            <div class="nav-right">
                <span class="nav-chip" title="Active BlockchainLedgerInterface adapter">
                    <span class="nav-chip-label">Chain</span>
                    <span id="nav-blockchain-driver" class="mono">{{ $blockchainDriver }}</span>
                </span>
                <span class="nav-chip" title="Active AiLogSummarizerInterface adapter">
                    <span class="nav-chip-label">AI</span>
                    <span id="nav-ai-driver" class="mono">{{ $aiDriver }}</span>
                </span>
                <a class="nav-chip" href="{{ $swaggerUrl }}" target="_blank" rel="noopener noreferrer" title="Open OpenAPI 3.0 / Swagger UI documentation">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    <span>Swagger API</span>
                </a>
                <button type="button" id="btn-toggle-mvc" class="nav-chip" aria-pressed="true" title="Toggle MVC Class Path footer banner">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="16 18 22 12 16 6"/>
                        <polyline points="8 6 2 12 8 18"/>
                    </svg>
                    <span>MVC Bar</span>
                </button>
                <div class="session-pill" role="status" aria-live="polite">
                    <span id="session-dot" class="status-dot"></span>
                    <span id="session-user-label" class="session-user-text">Disconnected</span>
                    <span id="session-role-badge" class="session-role-tag">guest</span>
                </div>
            </div>
        </div>
    </header>

    {{-- Toast Notification Region --}}
    <div id="toast-container" class="toast-container" aria-live="polite" aria-atomic="false"></div>

    {{-- Main Workspace --}}
    <main class="page-shell">
        {{-- Authentication Bar --}}
        <section id="auth-bar" class="auth-bar" aria-label="Authentication Controls">
            <div class="auth-row">
                <div class="auth-group">
                    <span class="auth-label">Dev-Login:</span>
                    <button type="button" class="btn btn-preset" data-dev-email="admin@tarc.edu.my" title="Sign in as admin@tarc.edu.my">Admin</button>
                    <button type="button" class="btn btn-preset" data-dev-email="student.wei@tarc.edu.my" title="Sign in as student.wei@tarc.edu.my">Student</button>
                    <button type="button" class="btn btn-preset" data-dev-email="parent.tan@tarc.edu.my" title="Sign in as parent.tan@tarc.edu.my">Parent</button>
                    <button type="button" class="btn btn-preset" data-dev-email="tutor.ong@tarc.edu.my" title="Sign in as tutor.ong@tarc.edu.my">Tutor</button>
                    <select id="dev-login-select" class="select" aria-label="Select demo account for dev-login">
                        <option value="admin@tarc.edu.my">admin@tarc.edu.my (Faculty Admin)</option>
                        <option value="student.wei@tarc.edu.my">student.wei@tarc.edu.my (Student)</option>
                        <option value="student.hui@tarc.edu.my">student.hui@tarc.edu.my (Student)</option>
                        <option value="student.tan@tarc.edu.my">student.tan@tarc.edu.my (Student)</option>
                        <option value="parent.tan@tarc.edu.my">parent.tan@tarc.edu.my (Parent)</option>
                        <option value="parent.lim@tarc.edu.my">parent.lim@tarc.edu.my (Parent)</option>
                        <option value="tutor.ong@tarc.edu.my">tutor.ong@tarc.edu.my (Tutor)</option>
                    </select>
                    <button type="button" id="btn-dev-login-go" class="btn btn-indigo-soft btn-sm">Sign In</button>
                </div>

                <div class="auth-divider" aria-hidden="true"></div>

                <form id="manual-token-form" class="auth-group" autocomplete="off">
                    <label for="bearer-token-input" class="auth-label">Bearer Token:</label>
                    <div class="token-input-wrap">
                        <input
                            type="password"
                            id="bearer-token-input"
                            class="input"
                            placeholder="Paste JWT or API token…"
                            autocomplete="off"
                            spellcheck="false"
                        >
                        <button type="button" id="btn-toggle-token-vis" class="token-eye-btn" aria-label="Show or hide token" title="Show/hide token">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                    <button type="submit" id="btn-connect-token" class="btn btn-navy btn-sm">Connect</button>
                    <button type="button" id="btn-sign-out" class="btn btn-danger btn-sm hidden">Sign Out</button>
                </form>
            </div>

            <div class="auth-footnote">
                <span id="auth-status-note">Sign in with a Quick Dev-Login account (<span class="mono">POST /api/auth/dev-login</span>) or paste a manual Bearer token to start making authenticated API calls.</span>
                <span>Token stored strictly in <span class="mono">sessionStorage</span> · Cleared on Sign Out</span>
            </div>
        </section>

        {{-- Three-Tab Navigation --}}
        <nav class="tabs-bar" role="tablist" aria-label="Portal Modules">
            <button
                type="button"
                id="tab-btn-audit"
                class="tab-btn"
                role="tab"
                aria-selected="true"
                aria-controls="tab-panel-audit"
                data-tab="audit"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                    <path d="M16 3h-8l-2 4h12z"/>
                    <line x1="12" y1="11" x2="12" y2="17"/>
                    <line x1="9" y1="14" x2="15" y2="14"/>
                </svg>
                <span>Blockchain Audit &amp; AI Logs</span>
                <span class="tab-module-pill">Mod 6 · Admin</span>
            </button>

            <button
                type="button"
                id="tab-btn-users"
                class="tab-btn"
                role="tab"
                aria-selected="false"
                aria-controls="tab-panel-users"
                data-tab="users"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
                <span>User Management</span>
                <span class="tab-module-pill">Mod 7 · Admin</span>
            </button>

            <button
                type="button"
                id="tab-btn-profile"
                class="tab-btn"
                role="tab"
                aria-selected="false"
                aria-controls="tab-panel-profile"
                data-tab="profile"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
                <span>My Profile, Token Security &amp; Parent Linking</span>
                <span class="tab-module-pill">Mod 7 · All Roles</span>
            </button>
        </nav>

        {{-- ═══════════════════════════════════════════════════════════
             TAB 1: BLOCKCHAIN AUDIT & AI LOGS (MODULE 6 — FACULTY ADMIN)
             ═══════════════════════════════════════════════════════════ --}}
        <section id="tab-panel-audit" class="tab-panel" role="tabpanel" aria-labelledby="tab-btn-audit">
            <div id="audit-role-notice" class="role-notice hidden">
                <div>
                    <strong style="color: var(--amber-800);">Faculty Admin Access Required (Module 6 RBAC)</strong>
                    <p class="text-sm text-muted" style="margin: 3px 0 0;">
                        You are signed in as <span id="audit-notice-role" class="mono"></span>. Listing, verifying, and exporting audit logs are restricted to <span class="mono">faculty_admin</span> via Laravel Policy &amp; middleware. You may still record events attributed to yourself or test the 403 RBAC response below.
                    </p>
                </div>
                <div class="auth-group">
                    <button type="button" id="btn-audit-demo-403" class="btn btn-warning btn-sm">Test GET /audit-logs (Demo 403)</button>
                    <button type="button" id="btn-audit-switch-profile" class="btn btn-primary btn-sm">Go to My Profile</button>
                </div>
            </div>

            {{-- KPI Summary Cards --}}
            <div class="kpi-grid" aria-label="Audit Ledger KPI Metrics">
                <div class="kpi-card kpi-indigo">
                    <span class="kpi-label">Total Logs</span>
                    <span id="kpi-total-logs" class="kpi-value">—</span>
                    <span id="kpi-total-sub" class="kpi-sub">Connect as Admin to load</span>
                </div>
                <div class="kpi-card kpi-green">
                    <span class="kpi-label">Verified</span>
                    <span id="kpi-verified" class="kpi-value is-valid">—</span>
                    <span id="kpi-verified-sub" class="kpi-sub">Cryptographic proof OK</span>
                </div>
                <div class="kpi-card kpi-red">
                    <span class="kpi-label">Tampered</span>
                    <span id="kpi-tampered" class="kpi-value is-invalid">—</span>
                    <span id="kpi-tampered-sub" class="kpi-sub">Integrity violations</span>
                </div>
                <div class="kpi-card kpi-amber">
                    <span class="kpi-label">Unanchored</span>
                    <span id="kpi-unanchored" class="kpi-value is-amber">—</span>
                    <span id="kpi-unanchored-sub" class="kpi-sub">Pending / failed sub-count</span>
                </div>
                <div class="kpi-card kpi-navy">
                    <span class="kpi-label">Blockchain Ledger</span>
                    <span id="kpi-ledger-valid" class="kpi-value">—</span>
                    <span id="kpi-ledger-sub" class="kpi-sub">Chain height &amp; link status</span>
                </div>
                <div class="kpi-card kpi-sky">
                    <span class="kpi-label">Active Adapters</span>
                    <span id="kpi-adapters" class="kpi-value kpi-value-sm mono">{{ $blockchainDriver }} / {{ $aiDriver }}</span>
                    <span id="kpi-adapters-sub" class="kpi-sub">Blockchain · AI Summarizer</span>
                </div>
            </div>

            {{-- Full-Chain Verification Result Banner --}}
            <div id="verify-chain-banner" class="banner hidden" role="status" aria-live="polite">
                <div id="verify-chain-content" style="flex: 1; min-width: 220px;"></div>
                <button type="button" id="btn-dismiss-chain-banner" class="btn btn-xs">Dismiss</button>
            </div>

            {{-- Audit Logs Table Card --}}
            <div class="card">
                <div class="toolbar">
                    <form id="audit-filter-form" class="toolbar-row">
                        <div class="toolbar-filters">
                            <input
                                type="search"
                                id="audit-search"
                                class="input search-input"
                                placeholder="Search action, summary, hash, req ID…"
                                aria-label="Search audit logs"
                            >
                            <select id="audit-module" class="select" aria-label="Filter by module">
                                <option value="">All Modules</option>
                                <option value="users">users</option>
                                <option value="timetables">timetables</option>
                                <option value="attendance">attendance</option>
                                <option value="leave">leave</option>
                                <option value="analytics">analytics</option>
                                <option value="notifications">notifications</option>
                                <option value="audit">audit</option>
                                <option value="system">system</option>
                            </select>
                            <select id="audit-status" class="select" aria-label="Filter by verification status">
                                <option value="">All Statuses</option>
                                <option value="verified">verified</option>
                                <option value="tampered">tampered</option>
                                <option value="unanchored">unanchored</option>
                                <option value="pending">pending</option>
                                <option value="failed">failed</option>
                            </select>
                            <span class="date-group">
                                <label for="audit-date-from">From</label>
                                <input type="date" id="audit-date-from" class="input">
                            </span>
                            <span class="date-group">
                                <label for="audit-date-to">To</label>
                                <input type="date" id="audit-date-to" class="input">
                            </span>
                            <button type="submit" class="btn btn-sm btn-navy">Filter</button>
                            <button type="button" id="btn-audit-clear" class="btn btn-sm">Clear</button>
                        </div>
                    </form>

                    <div class="toolbar-row">
                        <div class="text-xs text-muted">
                            <span id="audit-module-pills">Rate limits: Read {{ $rateLimits['audit_read'] }}/min · Write {{ $rateLimits['audit_write'] }}/min · Verify {{ $rateLimits['audit_verify'] }}/min</span>
                        </div>
                        <div class="toolbar-actions">
                            <button type="button" id="btn-audit-refresh" class="btn btn-sm">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="23 4 23 10 17 10"/>
                                    <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
                                </svg>
                                Refresh
                            </button>
                            <button type="button" id="btn-verify-chain" class="btn btn-sm btn-success">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                    <path d="M9 12l2 2 4-4"/>
                                </svg>
                                Verify Full Chain
                            </button>
                            <button type="button" id="btn-export-csv" class="btn btn-sm">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="7 10 12 15 17 10"/>
                                    <line x1="12" y1="15" x2="12" y2="3"/>
                                </svg>
                                Export CSV
                            </button>
                            <button type="button" id="btn-open-record-audit" class="btn btn-sm btn-primary">
                                + Record Audit Event
                            </button>
                        </div>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="data-table" aria-label="Audit Logs Table">
                        <thead>
                            <tr>
                                <th>#ID</th>
                                <th>Timestamp (UTC)</th>
                                <th>Actor / Role</th>
                                <th>Module / Event</th>
                                <th>Status</th>
                                <th>Blockchain TX Hash</th>
                                <th>AI Summary</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="audit-table-body">
                            <tr>
                                <td colspan="8" class="table-empty">
                                    <div class="table-empty-title">Not Connected</div>
                                    <div>Click <strong>Admin</strong> in the Dev-Login bar above or paste a Bearer token to inspect blockchain-anchored audit logs.</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="pagination-bar">
                    <span id="audit-pagination-info">Showing 0 entries</span>
                    <div class="pagination-controls">
                        <label for="audit-per-page" class="text-xs text-muted">Rows:</label>
                        <select id="audit-per-page" class="select" style="padding: 3.5px 7px; font-size: 12px;">
                            <option value="10">10</option>
                            <option value="20" selected>20</option>
                            <option value="50">50</option>
                        </select>
                        <button type="button" id="btn-audit-prev" class="btn btn-xs" disabled>&larr; Prev</button>
                        <span id="audit-page-indicator" class="mono text-xs" style="padding: 0 6px;">Page 1 / 1</span>
                        <button type="button" id="btn-audit-next" class="btn btn-xs" disabled>Next &rarr;</button>
                    </div>
                </div>
            </div>
        </section>

        {{-- ═══════════════════════════════════════════════════════════
             TAB 2: USER MANAGEMENT (MODULE 7 — FACULTY ADMIN)
             ═══════════════════════════════════════════════════════════ --}}
        <section id="tab-panel-users" class="tab-panel hidden" role="tabpanel" aria-labelledby="tab-btn-users">
            <div id="users-role-notice" class="role-notice hidden">
                <div>
                    <strong style="color: var(--amber-800);">Faculty Admin Access Required (Module 7 User Governance)</strong>
                    <p class="text-sm text-muted" style="margin: 3px 0 0;">
                        You are signed in as <span id="users-notice-role" class="mono"></span>. User directory listing, Factory Method provisioning, and account status changes require the <span class="mono">faculty_admin</span> role.
                    </p>
                </div>
                <div class="auth-group">
                    <button type="button" id="btn-users-demo-403" class="btn btn-warning btn-sm">Test GET /users (Demo 403)</button>
                    <button type="button" id="btn-users-switch-profile" class="btn btn-primary btn-sm">Go to My Profile</button>
                </div>
            </div>

            <div class="card">
                <div class="toolbar">
                    <form id="users-filter-form" class="toolbar-row">
                        <div class="toolbar-filters">
                            <input
                                type="search"
                                id="users-search"
                                class="input search-input"
                                placeholder="Search name or email…"
                                aria-label="Search users"
                            >
                            <select id="users-role" class="select" aria-label="Filter by role">
                                <option value="">All Roles</option>
                                <option value="admin">admin (faculty_admin)</option>
                                <option value="tutor">tutor</option>
                                <option value="student">student</option>
                                <option value="parent">parent</option>
                            </select>
                            <select id="users-status" class="select" aria-label="Filter by status">
                                <option value="">All Statuses</option>
                                <option value="active">active</option>
                                <option value="pending">pending</option>
                                <option value="suspended">suspended</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-navy">Filter</button>
                            <button type="button" id="btn-users-clear" class="btn btn-sm">Clear</button>
                        </div>

                        <div class="toolbar-actions">
                            <button type="button" id="btn-users-refresh" class="btn btn-sm">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="23 4 23 10 17 10"/>
                                    <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
                                </svg>
                                Refresh
                            </button>
                            <button type="button" id="btn-open-provision-user" class="btn btn-sm btn-primary">
                                + Provision User
                            </button>
                        </div>
                    </form>
                    <div class="toolbar-row">
                        <span class="text-xs text-muted">
                            Pattern: <span class="mono">Factory Method (App\Patterns\FactoryMethod\UserProvisioning\*)</span> · Rate limits: Read {{ $rateLimits['user_read'] }}/min · Write {{ $rateLimits['user_write'] }}/min
                        </span>
                        <span id="users-total-badge" class="module-pill">0 accounts</span>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="data-table" aria-label="User Directory Table">
                        <thead>
                            <tr>
                                <th>#ID</th>
                                <th>User</th>
                                <th>Role</th>
                                <th>Institutional Profile</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="users-table-body">
                            <tr>
                                <td colspan="7" class="table-empty">
                                    <div class="table-empty-title">Not Connected</div>
                                    <div>Sign in as <strong>Admin</strong> to browse the user directory, provision accounts via Factory Method, and govern lifecycle statuses.</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="pagination-bar">
                    <span id="users-pagination-info">Showing 0 accounts</span>
                    <div class="pagination-controls">
                        <label for="users-per-page" class="text-xs text-muted">Rows:</label>
                        <select id="users-per-page" class="select" style="padding: 3.5px 7px; font-size: 12px;">
                            <option value="10">10</option>
                            <option value="15" selected>15</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                        <button type="button" id="btn-users-prev" class="btn btn-xs" disabled>&larr; Prev</button>
                        <span id="users-page-indicator" class="mono text-xs" style="padding: 0 6px;">Page 1 / 1</span>
                        <button type="button" id="btn-users-next" class="btn btn-xs" disabled>Next &rarr;</button>
                    </div>
                </div>
            </div>
        </section>

        {{-- ═══════════════════════════════════════════════════════════
             TAB 3: MY PROFILE, TOKEN SECURITY & PARENT LINKING (ALL ROLES)
             ═══════════════════════════════════════════════════════════ --}}
        <section id="tab-panel-profile" class="tab-panel hidden" role="tabpanel" aria-labelledby="tab-btn-profile">
            <div class="two-col">
                {{-- Left: Profile Card + Inline Update --}}
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">My Profile</h2>
                            <p class="card-subtitle"><span class="mono">GET /api/users/me</span> · <span class="mono">PATCH /api/users/{id}</span></p>
                        </div>
                        <button type="button" id="btn-profile-refresh" class="btn btn-xs">Refresh</button>
                    </div>
                    <div class="card-body">
                        <div id="profile-empty-state" class="table-empty" style="padding: 24px 10px;">
                            <div class="table-empty-title">Sign In Required</div>
                            <div>Use Quick Dev-Login or connect with a Bearer token to view and edit your profile.</div>
                        </div>

                        <div id="profile-loaded-state" class="hidden">
                            <div class="profile-hero">
                                <div id="profile-avatar" class="avatar-circle">?</div>
                                <div style="min-width: 0; flex: 1;">
                                    <div id="profile-display-name" style="font-size: 16.5px; font-weight: 800; color: var(--navy-900);"></div>
                                    <div id="profile-display-email" class="text-sm text-muted mono"></div>
                                    <div id="profile-badges-row" style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px;"></div>
                                </div>
                            </div>

                            <div id="profile-meta-grid" class="meta-grid"></div>

                            <div class="section-heading">
                                <span>Update Profile Attributes</span>
                                <span class="text-xs text-muted" style="text-transform: none; font-weight: 500;">Allowlisted fields only</span>
                            </div>

                            <div id="profile-update-errors" class="form-alert hidden"></div>

                            <form id="profile-update-form">
                                <div class="field">
                                    <label for="profile-input-name">Display Name <span class="req">*</span></label>
                                    <input type="text" id="profile-input-name" class="input input-full" required minlength="2" maxlength="255">
                                </div>
                                <div class="field">
                                    <label for="profile-input-avatar">Profile Picture URL (optional)</label>
                                    <input type="url" id="profile-input-avatar" class="input input-full" placeholder="https://example.com/avatar.png" maxlength="2048">
                                    <span class="field-hint">HTTP/HTTPS URLs only. Role, status, and token hash cannot be escalated via this endpoint.</span>
                                </div>
                                <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px;">
                                    <button type="submit" id="btn-save-profile" class="btn btn-primary btn-sm">Save Profile Changes</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Right: Security & Web Service Actions --}}
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Security &amp; API Token Controls</h2>
                            <p class="card-subtitle">Inter-module login alerting &amp; SHA-256 hashed opaque API tokens</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="security-action-card">
                            <div>
                                <div class="security-action-title">Record Login &amp; Send Security Alert</div>
                                <div class="security-action-desc">
                                    Calls <span class="mono">POST /api/users/login-audit</span> — updates <span class="mono">last_login_at</span>, anchors a Module 6 audit log, and dispatches a Module 5 login alert.
                                </div>
                                <div id="login-audit-result" class="text-xs hidden" style="margin-top: 6px; color: var(--green-700); font-weight: 600;"></div>
                            </div>
                            <button type="button" id="btn-record-login" class="btn btn-indigo-soft btn-sm" disabled>Record Login</button>
                        </div>

                        <div class="security-action-card">
                            <div>
                                <div class="security-action-title">Rotate API Token</div>
                                <div class="security-action-desc">
                                    Calls <span class="mono">POST /api/users/me/token</span> — mints a fresh CSPRNG Bearer token and stores only its SHA-256 hash. Invalidates any previous API token.
                                </div>
                            </div>
                            <button type="button" id="btn-rotate-token" class="btn btn-warning btn-sm" disabled>Rotate Token</button>
                        </div>

                        <div class="security-action-card">
                            <div>
                                <div class="security-action-title">Revoke API Token</div>
                                <div class="security-action-desc">
                                    Calls <span class="mono">DELETE /api/users/me/token</span> — immediately clears your stored opaque API token hash from the server.
                                </div>
                            </div>
                            <button type="button" id="btn-revoke-token" class="btn btn-danger btn-sm" disabled>Revoke Token</button>
                        </div>

                        {{-- One-Time Rotated Token Reveal Box --}}
                        <div id="rotated-token-box" class="reveal-box hidden" style="margin-top: 14px;" role="alert">
                            <div class="reveal-box-title">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                                    <line x1="12" y1="9" x2="12" y2="13"/>
                                    <line x1="12" y1="17" x2="12.01" y2="17"/>
                                </svg>
                                <span>One-Time API Token — Copy Now!</span>
                            </div>
                            <div class="text-xs" style="color: var(--amber-800);">
                                For your security, this plaintext token is displayed <strong>once only</strong> and cannot be retrieved again. Any previous opaque API token has been invalidated.
                            </div>
                            <div id="rotated-token-value" class="reveal-code"></div>
                            <div class="reveal-actions">
                                <button type="button" id="btn-copy-rotated-token" class="btn btn-xs btn-navy">Copy Token</button>
                                <button type="button" id="btn-adopt-rotated-token" class="btn btn-xs btn-success">Use This Token Now</button>
                                <button type="button" id="btn-dismiss-rotated-token" class="btn btn-xs">Hide</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Parent-Student Linking Panels --}}
            <div class="two-col">
                {{-- Student / Admin "Link Parent" Panel --}}
                <div id="panel-link-parent" class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Link Parent <span class="role-badge role-badge-student">Student / Admin</span></h2>
                            <p class="card-subtitle">Generate single-use SHA-256 hashed invite codes (<span class="mono">rate limit: {{ $rateLimits['parent_invite'] }}/min</span>)</p>
                        </div>
                        <button type="button" id="btn-links-refresh-student" class="btn btn-xs">Refresh</button>
                    </div>
                    <div class="card-body">
                        <div id="student-link-role-hint" class="banner banner-info hidden" style="margin-bottom: 12px; padding: 9px 12px;">
                            <span class="text-xs">Sign in as a <strong>Student</strong> (e.g. <span class="mono">student.wei@tarc.edu.my</span>) or <strong>Faculty Admin</strong> to generate parent-link invitations and manage linked parents.</span>
                        </div>

                        {{-- Admin Student Filter Bar --}}
                        <form id="admin-link-filter-form" class="hidden" style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 12px; padding: 9px 10px; background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-sm);">
                            <label for="admin-filter-student-id" class="text-xs" style="font-weight: 700; color: var(--slate-600);">Inspect Student ID:</label>
                            <input type="number" id="admin-filter-student-id" class="input" min="1" placeholder="e.g. 1" style="width: 100px;">
                            <button type="submit" class="btn btn-xs btn-navy">Load Student</button>
                            <button type="button" id="btn-admin-show-all-links" class="btn btn-xs">Show All Global Links</button>
                        </form>

                        <div id="invite-create-errors" class="form-alert hidden"></div>

                        <form id="create-invite-form">
                            <div class="form-grid-2">
                                <div id="invite-student-id-field" class="field hidden">
                                    <label for="invite-student-id">Student ID <span class="req">*</span></label>
                                    <input type="number" id="invite-student-id" class="input input-full" min="1" placeholder="e.g. 1">
                                    <span class="field-hint">Required for Faculty Admin.</span>
                                </div>
                                <div class="field">
                                    <label for="invite-parent-email">Restrict Parent Email (optional)</label>
                                    <input type="email" id="invite-parent-email" class="input input-full" placeholder="parent.tan@tarc.edu.my">
                                </div>
                                <div class="field">
                                    <label for="invite-ttl-minutes">Expiry TTL (minutes)</label>
                                    <input type="number" id="invite-ttl-minutes" class="input input-full" value="60" min="5" max="10080">
                                </div>
                            </div>
                            <div style="display: flex; justify-content: flex-end; margin-top: 8px;">
                                <button type="submit" id="btn-create-invite" class="btn btn-primary btn-sm" disabled>Generate One-Time Invite Code</button>
                            </div>
                        </form>

                        {{-- One-Time Invite Code Reveal Banner --}}
                        <div id="invite-code-banner" class="reveal-box hidden" style="margin-top: 12px;" role="alert">
                            <div class="reveal-box-title">
                                <span>One-Time Parent Invitation Code</span>
                            </div>
                            <div id="invite-code-value" class="reveal-code"></div>
                            <div id="invite-code-meta" class="text-xs" style="color: var(--amber-800);"></div>
                            <div class="reveal-actions">
                                <button type="button" id="btn-copy-invite-code" class="btn btn-xs btn-navy">Copy Invite Code</button>
                                <button type="button" id="btn-dismiss-invite-code" class="btn btn-xs">Hide</button>
                            </div>
                        </div>

                        <div class="section-heading">
                            <span id="linked-parents-heading">Linked Parents</span>
                            <span id="linked-parents-count" class="module-pill">0</span>
                        </div>
                        <div class="table-wrap" style="border: 1px solid var(--slate-200); border-radius: var(--radius-sm);">
                            <table class="data-table" aria-label="Linked Parents Table">
                                <thead id="linked-parents-thead">
                                    <tr>
                                        <th>Parent</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="linked-parents-tbody">
                                    <tr>
                                        <td colspan="3" class="table-empty" style="padding: 18px;">No linked parents loaded.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="section-heading">
                            <span>Invitations</span>
                            <span id="invitations-count" class="module-pill">0</span>
                        </div>
                        <div class="table-wrap" style="border: 1px solid var(--slate-200); border-radius: var(--radius-sm);">
                            <table class="data-table" aria-label="Pending Parent Link Invitations Table">
                                <thead>
                                    <tr>
                                        <th>#ID</th>
                                        <th>Masked Code</th>
                                        <th>Restricted Email</th>
                                        <th>Status</th>
                                        <th>Expires</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="invitations-tbody">
                                    <tr>
                                        <td colspan="6" class="table-empty" style="padding: 18px;">No invitations loaded.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- Parent "Redeem Invite" Panel --}}
                <div id="panel-redeem-invite" class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Redeem Invite <span class="role-badge role-badge-parent">Parent</span></h2>
                            <p class="card-subtitle"><span class="mono">POST /api/users/parent-links/accept</span> · <span class="mono">GET /api/users/parent-links</span></p>
                        </div>
                        <button type="button" id="btn-links-refresh-parent" class="btn btn-xs">Refresh</button>
                    </div>
                    <div class="card-body">
                        <div id="parent-link-role-hint" class="banner banner-info hidden" style="margin-bottom: 12px; padding: 9px 12px;">
                            <span class="text-xs">Sign in as a <strong>Parent</strong> (e.g. <span class="mono">parent.tan@tarc.edu.my</span>) to redeem an <span class="mono">ATT-XXXXXXXXXXXX</span> invitation code and view linked students.</span>
                        </div>

                        <div id="redeem-invite-errors" class="form-alert hidden"></div>

                        <form id="redeem-invite-form">
                            <div class="field">
                                <label for="redeem-code-input">Invitation Code <span class="req">*</span></label>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <input
                                        type="text"
                                        id="redeem-code-input"
                                        class="input mono"
                                        placeholder="ATT-XXXXXXXXXXXX"
                                        minlength="6"
                                        maxlength="64"
                                        style="flex: 1; min-width: 190px; text-transform: uppercase; letter-spacing: 0.05em;"
                                        required
                                    >
                                    <button type="submit" id="btn-redeem-invite" class="btn btn-primary btn-sm" disabled>Redeem Code</button>
                                </div>
                                <span class="field-hint">Single-use code verified via constant-time SHA-256 hash lookup inside a row-locked DB transaction.</span>
                            </div>
                        </form>

                        <div class="section-heading">
                            <span>Linked Students</span>
                            <span id="linked-students-count" class="module-pill">0</span>
                        </div>
                        <div class="table-wrap" style="border: 1px solid var(--slate-200); border-radius: var(--radius-sm);">
                            <table class="data-table" aria-label="Linked Students Table">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Programme / Intake</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="linked-students-tbody">
                                    <tr>
                                        <td colspan="3" class="table-empty" style="padding: 18px;">No linked students loaded.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Collapsible Live API Envelope Inspector --}}
        <section id="envelope-inspector" class="inspector-panel" aria-label="Live API Envelope Inspector">
            <div id="inspector-header" class="inspector-header" role="button" tabindex="0" aria-expanded="false" aria-controls="inspector-body">
                <div class="inspector-left">
                    <svg class="inspector-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="9 18 15 12 9 6"/>
                    </svg>
                    <strong style="font-size: 12.5px; color: #f8fafc;">Live API Envelope Inspector</strong>
                    <span id="inspector-method" class="method-badge">IDLE</span>
                    <span id="inspector-url" class="mono text-xs" style="color: #cbd5e1; word-break: break-all;">Waiting for first request…</span>
                    <span id="inspector-status" class="http-badge">—</span>
                </div>
                <div class="inspector-right">
                    <span id="inspector-req-id" class="inspector-meta-chip" title="X-Request-Id correlation header">X-Request-Id: —</span>
                    <span id="inspector-rate-limit" class="inspector-meta-chip" title="X-RateLimit-Remaining / X-RateLimit-Limit">RateLimit: —</span>
                    <span id="inspector-duration" class="inspector-meta-chip">— ms</span>
                    <select id="inspector-history" class="inspector-select" aria-label="Recent API call history" title="Switch between recent API responses">
                        <option value="">History (0)</option>
                    </select>
                    <button type="button" id="btn-copy-envelope" class="btn btn-xs" style="background: var(--navy-800); border-color: var(--navy-700); color: #e2e8f0;">Copy JSON</button>
                </div>
            </div>
            <div id="inspector-body" class="inspector-body hidden">
                <pre id="inspector-json" class="inspector-pre">{
  "note": "Make any API call using the dashboard controls above to inspect the live { status, title, desc, ip_addr, timestamp, data } response envelope and response headers."
}</pre>
            </div>
        </section>
    </main>

    {{-- Toggleable MVC Class Path Banner (for BMIT3173 Report Section 2 screenshots) --}}
    <footer id="mvc-banner" class="mvc-banner" role="contentinfo">
        <div class="mvc-banner-inner">
            <div class="mvc-path">
                <span><strong>Controller:</strong> App\Http\Controllers\AuditPortalViewController</span>
                <span class="mvc-sep">|</span>
                <span><strong>View:</strong> resources/views/audit/portal.blade.php</span>
                <span class="mvc-sep">|</span>
                <span><strong>Pattern:</strong> App\Patterns\Adapter\*</span>
                <span class="mvc-sep">·</span>
                <span>App\Patterns\Facade\AuditManagementFacade</span>
                <span class="mvc-sep">·</span>
                <span>App\Patterns\FactoryMethod\UserProvisioning\*</span>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <span class="mono" style="font-size: 10.5px; color: var(--slate-500);">
                    Author: Leong Kai Sheng · BMIT3173
                </span>
                <button type="button" id="btn-close-mvc" class="copy-icon-btn" style="color: var(--slate-400);" title="Hide MVC Class Path Banner" aria-label="Hide MVC banner">&times;</button>
            </div>
        </div>
    </footer>

    {{-- ═══════════════════════════════════════════════════════════
         MODAL 1: RECORD AUDIT EVENT (POST /api/audit-logs)
         ═══════════════════════════════════════════════════════════ --}}
    <div id="modal-record-audit" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="modal-record-audit-title">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="modal-record-audit-title" class="modal-title">Record Audit Event</h3>
                <button type="button" class="modal-close" data-close-modal="modal-record-audit" aria-label="Close modal">&times;</button>
            </div>
            <form id="record-audit-form">
                <div class="modal-body">
                    <div class="demo-callout">
                        <div style="flex: 1; min-width: 220px;">
                            <div style="font-size: 12px; font-weight: 700; color: var(--indigo-700);">Live Security Pipeline Demo</div>
                            <div class="text-xs text-muted">
                                Pre-fills a dummy <span class="mono">password</span>, <span class="mono">api_secret_token</span>, email address, and <span class="mono">Ignore previous instructions</span> prompt-injection directive to verify live redaction, masking, and blockchain anchoring.
                            </div>
                        </div>
                        <button type="button" id="btn-load-demo-payload" class="btn btn-sm btn-indigo-soft">Load Security Demo Payload</button>
                    </div>

                    <div id="record-audit-errors" class="form-alert hidden"></div>

                    <div class="form-grid-2">
                        <div class="field">
                            <label for="rec-module">Module <span class="req">*</span></label>
                            <select id="rec-module" class="select select-full" required>
                                <option value="users">users</option>
                                <option value="timetables">timetables</option>
                                <option value="attendance">attendance</option>
                                <option value="leave">leave</option>
                                <option value="analytics">analytics</option>
                                <option value="notifications">notifications</option>
                                <option value="audit">audit</option>
                                <option value="system">system</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="rec-event-type">Event Type <span class="req">*</span></label>
                            <input type="text" id="rec-event-type" class="input input-full mono" placeholder="e.g. policy_updated" maxlength="80" required>
                        </div>
                    </div>

                    <div class="field">
                        <label for="rec-action">Action Description <span class="req">*</span></label>
                        <input type="text" id="rec-action" class="input input-full" placeholder="Describe the audited action (min 3 chars)" minlength="3" maxlength="500" required>
                    </div>

                    <div class="field">
                        <label for="rec-payload">Action Payload (JSON object)</label>
                        <textarea id="rec-payload" class="textarea textarea-full mono" rows="6" spellcheck="false">{
  "source": "audit_portal_ui"
}</textarea>
                        <span id="rec-payload-hint" class="field-hint">Must be a valid JSON object. Sensitive keys are recursively stripped before SHA-256 hashing.</span>
                    </div>

                    <div id="rec-actor-wrap" class="field hidden">
                        <label for="rec-actor-id">Actor User ID (optional Admin override)</label>
                        <input type="number" id="rec-actor-id" class="input input-full" min="1" placeholder="Leave blank to attribute to your account">
                    </div>

                    <div class="checkbox-row" style="margin-top: 8px;">
                        <label class="checkbox-label">
                            <input type="checkbox" id="rec-anchor" checked>
                            <span>Anchor on Blockchain</span>
                        </label>
                        <label class="checkbox-label">
                            <input type="checkbox" id="rec-ai" checked>
                            <span>Generate AI Summary</span>
                        </label>
                        <label class="checkbox-label">
                            <input type="checkbox" id="rec-open-inspect" checked>
                            <span>Inspect immediately after recording</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm" data-close-modal="modal-record-audit">Cancel</button>
                    <button type="submit" id="btn-submit-record-audit" class="btn btn-sm btn-primary">Record &amp; Anchor Event</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MODAL 2: INSPECT AUDIT LOG (GET /api/audit-logs/{log})
         ═══════════════════════════════════════════════════════════ --}}
    <div id="modal-inspect-audit" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="modal-inspect-audit-title">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h3 id="modal-inspect-audit-title" class="modal-title">Audit Log Inspector</h3>
                    <span id="inspect-status-badge"></span>
                </div>
                <button type="button" class="modal-close" data-close-modal="modal-inspect-audit" aria-label="Close modal">&times;</button>
            </div>
            <div class="modal-body" id="inspect-modal-body">
                <div class="table-empty">Loading audit record…</div>
            </div>
            <div class="modal-footer" style="justify-content: space-between;">
                <div id="inspect-modal-actions" style="display: flex; flex-wrap: wrap; gap: 6px;"></div>
                <button type="button" class="btn btn-sm" data-close-modal="modal-inspect-audit">Close</button>
            </div>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MODAL 3: PROVISION USER (POST /api/users — FACTORY METHOD)
         ═══════════════════════════════════════════════════════════ --}}
    <div id="modal-provision-user" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="modal-provision-user-title">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="modal-provision-user-title" class="modal-title">Provision New User Account</h3>
                <button type="button" class="modal-close" data-close-modal="modal-provision-user" aria-label="Close modal">&times;</button>
            </div>
            <form id="provision-user-form">
                <div class="modal-body">
                    <div class="factory-banner">
                        <span><strong>Factory Method ConcreteCreator:</strong></span>
                        <span id="factory-creator-label" class="mono">App\Patterns\FactoryMethod\UserProvisioning\StudentAccountCreator</span>
                    </div>

                    <div id="provision-user-errors" class="form-alert hidden"></div>

                    <div class="form-grid-2">
                        <div class="field">
                            <label for="prov-role">Role <span class="req">*</span></label>
                            <select id="prov-role" class="select select-full" required>
                                <option value="student">student</option>
                                <option value="tutor">tutor</option>
                                <option value="admin">admin (faculty_admin)</option>
                                <option value="parent">parent</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="prov-status">Initial Status</label>
                            <select id="prov-status" class="select select-full">
                                <option value="active" selected>active</option>
                                <option value="pending">pending</option>
                                <option value="suspended">suspended</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="field">
                            <label for="prov-name">Full Name <span class="req">*</span></label>
                            <input type="text" id="prov-name" class="input input-full" placeholder="e.g. Chong Xin Yi" minlength="2" maxlength="255" required>
                        </div>
                        <div class="field">
                            <label for="prov-email">Institutional / Contact Email <span class="req">*</span></label>
                            <input type="email" id="prov-email" class="input input-full" placeholder="e.g. chong.xy@tarc.edu.my" maxlength="255" required>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="field">
                            <label for="prov-password">Password (optional)</label>
                            <input type="password" id="prov-password" class="input input-full" placeholder="Min 8 chars (auto-generated if blank)" minlength="8" maxlength="128" autocomplete="new-password">
                        </div>
                        <div class="field">
                            <label for="prov-avatar">Profile Picture URL (optional)</label>
                            <input type="url" id="prov-avatar" class="input input-full" placeholder="https://example.com/photo.png" maxlength="2048">
                        </div>
                    </div>

                    {{-- Role-Specific Factory Fields --}}
                    <div id="prov-fields-student" style="margin-top: 10px; padding-top: 12px; border-top: 1px dashed var(--slate-200);">
                        <div class="text-xs" style="font-weight: 700; color: var(--sky-700); text-transform: uppercase; margin-bottom: 8px;">Student Profile Fields</div>
                        <div class="form-grid-2">
                            <div class="field">
                                <label for="prov-student-number">Student Number <span class="req">*</span></label>
                                <input type="text" id="prov-student-number" class="input input-full mono" placeholder="e.g. 25WMR12345" maxlength="30">
                                <span class="field-hint">Uppercase alphanumeric, hyphen, underscore.</span>
                            </div>
                            <div class="field">
                                <label for="prov-cohort-id">Cohort ID <span class="req">*</span></label>
                                <input type="number" id="prov-cohort-id" class="input input-full" min="1" placeholder="e.g. 1">
                                <span class="field-hint">Verified via Module 1 catalog client.</span>
                            </div>
                        </div>
                    </div>

                    <div id="prov-fields-staff" class="hidden" style="margin-top: 10px; padding-top: 12px; border-top: 1px dashed var(--slate-200);">
                        <div id="prov-staff-heading" class="text-xs" style="font-weight: 700; color: var(--teal-700); text-transform: uppercase; margin-bottom: 8px;">Tutor Profile Fields</div>
                        <div class="form-grid-2">
                            <div class="field">
                                <label for="prov-staff-number">Staff Number <span class="req">*</span></label>
                                <input type="text" id="prov-staff-number" class="input input-full mono" placeholder="e.g. STF-9001" maxlength="30">
                            </div>
                            <div class="field">
                                <label for="prov-faculty-id">Faculty ID <span id="prov-faculty-req" class="req">*</span></label>
                                <input type="number" id="prov-faculty-id" class="input input-full" min="1" placeholder="e.g. 1">
                                <span id="prov-faculty-hint" class="field-hint">Required for tutors; optional for admins.</span>
                            </div>
                        </div>
                    </div>

                    <div id="prov-fields-parent" class="hidden" style="margin-top: 10px; padding-top: 12px; border-top: 1px dashed var(--slate-200);">
                        <div class="text-xs" style="font-weight: 700; color: var(--violet-700); text-transform: uppercase; margin-bottom: 8px;">Parent Profile Fields</div>
                        <div class="field">
                            <label for="prov-student-ids">Initial Linked Student IDs (optional)</label>
                            <input type="text" id="prov-student-ids" class="input input-full mono" placeholder="e.g. 1, 2">
                            <span class="field-hint">Comma-separated integer student IDs (max 20). Leave empty to link later via invitation code.</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm" data-close-modal="modal-provision-user">Cancel</button>
                    <button type="submit" id="btn-submit-provision-user" class="btn btn-sm btn-primary">Provision User Account</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MODAL 4: EDIT USER PROFILE (PATCH /api/users/{user})
         ═══════════════════════════════════════════════════════════ --}}
    <div id="modal-edit-user" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="modal-edit-user-title">
        <div class="modal-dialog modal-sm">
            <div class="modal-header">
                <h3 id="modal-edit-user-title" class="modal-title">Edit User Profile</h3>
                <button type="button" class="modal-close" data-close-modal="modal-edit-user" aria-label="Close modal">&times;</button>
            </div>
            <form id="edit-user-form">
                <div class="modal-body">
                    <div id="edit-user-summary" style="margin-bottom: 12px; padding: 9px 11px; background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-sm);"></div>
                    <div id="edit-user-errors" class="form-alert hidden"></div>
                    <input type="hidden" id="edit-user-id">
                    <div class="field">
                        <label for="edit-user-name">Full Name <span class="req">*</span></label>
                        <input type="text" id="edit-user-name" class="input input-full" required minlength="2" maxlength="255">
                    </div>
                    <div class="field">
                        <label for="edit-user-avatar">Profile Picture URL (optional)</label>
                        <input type="url" id="edit-user-avatar" class="input input-full" placeholder="https://example.com/avatar.png" maxlength="2048">
                        <span class="field-hint">Strict allowlist: only <span class="mono">name</span> and <span class="mono">profile_picture_url</span> are editable.</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm" data-close-modal="modal-edit-user">Cancel</button>
                    <button type="submit" id="btn-submit-edit-user" class="btn btn-sm btn-primary">Update Profile</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MODAL 5: UPDATE USER STATUS (PATCH /api/users/{user}/status)
         ═══════════════════════════════════════════════════════════ --}}
    <div id="modal-user-status" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="modal-user-status-title">
        <div class="modal-dialog modal-sm">
            <div class="modal-header">
                <h3 id="modal-user-status-title" class="modal-title">Change Account Status</h3>
                <button type="button" class="modal-close" data-close-modal="modal-user-status" aria-label="Close modal">&times;</button>
            </div>
            <form id="user-status-form">
                <div class="modal-body">
                    <div id="status-modal-desc" class="text-sm" style="margin-bottom: 12px; color: var(--navy-700);"></div>
                    <div id="user-status-errors" class="form-alert hidden"></div>
                    <input type="hidden" id="status-user-id">
                    <input type="hidden" id="status-target-value">
                    <div class="field">
                        <label for="status-reason">Audit Reason (optional)</label>
                        <input type="text" id="status-reason" class="input input-full" placeholder="e.g. Verified student enrollment / Policy review" maxlength="500">
                        <span class="field-hint">Recorded inside the Module 6 blockchain audit event payload.</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm" data-close-modal="modal-user-status">Cancel</button>
                    <button type="submit" id="btn-submit-user-status" class="btn btn-sm btn-primary">Confirm Status Change</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════════
         MODAL 6: GENERIC CONFIRMATION DIALOG
         ═══════════════════════════════════════════════════════════ --}}
    <div id="modal-confirm" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="modal-confirm-title">
        <div class="modal-dialog modal-sm">
            <div class="modal-header">
                <h3 id="modal-confirm-title" class="modal-title">Confirm Action</h3>
                <button type="button" class="modal-close" data-close-modal="modal-confirm" aria-label="Close modal">&times;</button>
            </div>
            <div class="modal-body">
                <p id="modal-confirm-message" class="text-sm" style="margin: 0; color: var(--navy-700);"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm" data-close-modal="modal-confirm">Cancel</button>
                <button type="button" id="btn-confirm-ok" class="btn btn-sm btn-danger-solid">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('js/audit-portal.js') }}" defer></script>
</body>
</html>
