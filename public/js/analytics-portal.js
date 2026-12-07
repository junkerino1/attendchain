/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management) — Web Portal UI
 * Description: Client-side controller for /analytics-portal and /parent-portal.
 *              Consumes Module 4, Module 5, and Module 7 REST APIs with Bearer token authentication
 *              stored strictly in sessionStorage and zero innerHTML interpolation (strict XSS defense).
 */

(() => {
    'use strict';

    const STORAGE_TOKEN_KEY = 'attendchain_m45_portal_token';
    const STORAGE_MVC_KEY = 'attendchain_m45_portal_mvc_visible';
    const MAX_INSPECTOR_HISTORY = 12;
    const SVG_NS = 'http://www.w3.org/2000/svg';

    const DAY_LABELS = Object.freeze({
        1: 'Mon',
        2: 'Tue',
        3: 'Wed',
        4: 'Thu',
        5: 'Fri',
        6: 'Sat',
        7: 'Sun',
    });

    const root = document.getElementById('analytics-portal-root');
    if (!root) {
        return;
    }

    const config = {
        initialTab: root.dataset.initialTab === 'parent' ? 'parent' : 'analytics',
        apiBaseUrl: (root.dataset.apiBase || '/api').replace(/\/+$/, ''),
        swaggerUrl: root.dataset.swaggerUrl || '/swagger',
        auditPortalUrl: root.dataset.auditPortalUrl || '/audit-portal',
        integrationMode: root.dataset.integrationMode || 'auto',
        demoFixtures: root.dataset.demoFixtures === 'true',
        module2HttpEnabled: root.dataset.module2HttpEnabled === 'true',
        module2Mode: root.dataset.module2Mode || 'unavailable',
        mailDriver: root.dataset.mailDriver || 'log',
        rateLimits: safeJsonParse(root.dataset.rateLimits || '{}', {}),
    };

    const state = {
        token: '',
        user: null,
        activeTab: config.initialTab,
        filtersLoaded: false,
        analytics: {
            overview: null,
            turnUp: null,
            lowAttendance: null,
            leaveTrends: null,
            policies: [],
        },
        parent: {
            children: [],
            selectedStudentId: null,
            overview: null,
            m7Links: null,
        },
        notifications: {
            page: 1,
            lastPage: 1,
            total: 0,
            unreadCount: null,
            items: [],
        },
        inspector: {
            open: false,
            history: [],
            selectedIndex: 0,
        },
    };

    // ── Safe Utilities & DOM Builders (ZERO innerHTML) ────────────────────────

    function safeJsonParse(raw, fallback) {
        try {
            const parsed = JSON.parse(raw);
            return parsed !== null && typeof parsed === 'object' ? parsed : fallback;
        } catch {
            return fallback;
        }
    }

    function generateRequestId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        const rand = () => Math.floor((1 + Math.random()) * 0x10000).toString(16).slice(1);
        return `m45-${Date.now().toString(16)}-${rand()}-${rand()}`;
    }

    function clearNode(node) {
        if (!node) {
            return;
        }
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function el(tag, options, children) {
        const node = document.createElement(tag);
        if (options && typeof options === 'object') {
            Object.entries(options).forEach(([key, value]) => {
                if (value === undefined || value === null || value === false) {
                    return;
                }
                if (key === 'className') {
                    node.className = String(value);
                } else if (key === 'text') {
                    node.textContent = String(value);
                } else if (key === 'title') {
                    node.title = String(value);
                } else if (key === 'disabled') {
                    node.disabled = Boolean(value);
                } else if (key === 'type') {
                    node.type = String(value);
                } else if (key === 'value') {
                    node.value = String(value);
                } else if (key === 'colSpan') {
                    node.colSpan = Number(value);
                } else if (key === 'style' && typeof value === 'object') {
                    Object.assign(node.style, value);
                } else if (key.startsWith('on') && typeof value === 'function') {
                    node.addEventListener(key.slice(2).toLowerCase(), value);
                } else {
                    node.setAttribute(key, value === true ? '' : String(value));
                }
            });
        }
        if (Array.isArray(children)) {
            children.forEach((child) => appendSafe(node, child));
        } else if (children !== undefined && children !== null && children !== false) {
            appendSafe(node, children);
        }
        return node;
    }

    function svgEl(tag, attrs, children) {
        const node = document.createElementNS(SVG_NS, tag);
        if (attrs && typeof attrs === 'object') {
            Object.entries(attrs).forEach(([k, v]) => {
                if (v !== undefined && v !== null) {
                    node.setAttribute(k, String(v));
                }
            });
        }
        if (Array.isArray(children)) {
            children.forEach((child) => {
                if (child instanceof Node) {
                    node.appendChild(child);
                } else if (child !== undefined && child !== null) {
                    node.appendChild(document.createTextNode(String(child)));
                }
            });
        } else if (children !== undefined && children !== null) {
            node.appendChild(document.createTextNode(String(children)));
        }
        return node;
    }

    function appendSafe(parent, child) {
        if (child === undefined || child === null || child === false) {
            return;
        }
        if (child instanceof Node) {
            parent.appendChild(child);
        } else {
            parent.appendChild(document.createTextNode(String(child)));
        }
    }

    function badge(text, variant) {
        const safeVariant = typeof variant === 'string' && variant !== '' ? `badge-${variant}` : '';
        return el('span', { className: `badge ${safeVariant}`.trim(), text: String(text || 'n/a') });
    }

    function formatPct(value) {
        if (value === null || value === undefined || Number.isNaN(Number(value))) {
            return 'N/A';
        }
        return `${Number(value).toFixed(2)}%`;
    }

    function formatDateTime(iso) {
        if (!iso || typeof iso !== 'string') {
            return '—';
        }
        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) {
            return iso;
        }
        return date.toLocaleString(undefined, {
            year: 'numeric',
            month: 'short',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
    }

    function showToast(message, variant) {
        const stack = document.getElementById('toast-stack');
        if (!stack) {
            return;
        }
        const cls = variant === 'error'
            ? 'toast toast-error'
            : variant === 'warn'
                ? 'toast toast-warn'
                : 'toast toast-success';
        const node = el('div', { className: cls, text: String(message) });
        stack.appendChild(node);
        window.setTimeout(() => {
            if (node.parentNode) {
                node.parentNode.removeChild(node);
            }
        }, 4200);
    }

    function canonicalRole() {
        const role = state.user?.role || state.user?.canonical_role || '';
        if (role === 'admin') {
            return 'faculty_admin';
        }
        return String(role || '').toLowerCase();
    }

    function isAdmin() {
        return canonicalRole() === 'faculty_admin';
    }

    function isTutor() {
        return canonicalRole() === 'tutor';
    }

    function isParent() {
        return canonicalRole() === 'parent';
    }

    function isStudent() {
        return canonicalRole() === 'student';
    }

    // ── Envelope Extraction & HTTP Client ─────────────────────────────────────

    function extractErrorMessage(json, status) {
        if (json && typeof json === 'object') {
            if (typeof json.desc === 'string' && json.desc.trim() !== '') {
                return json.desc;
            }
            if (typeof json.message === 'string' && json.message.trim() !== '') {
                return json.message;
            }
            const errors = json.data?.errors || json.errors;
            if (errors && typeof errors === 'object') {
                const firstKey = Object.keys(errors)[0];
                if (firstKey && Array.isArray(errors[firstKey]) && errors[firstKey][0]) {
                    return String(errors[firstKey][0]);
                }
            }
        }
        return `HTTP ${status} request failed.`;
    }

    /**
     * Unwraps both ApiEnvelope (Modules 4/5/1) and StandardApiResponse (Module 7).
     */
    function unwrapApiPayload(json) {
        if (!json || typeof json !== 'object') {
            return null;
        }

        // StandardApiResponse: { status, title, desc, ip_addr, timestamp, data }
        if (typeof json.title === 'string' && typeof json.desc === 'string' && 'data' in json) {
            return json.data;
        }

        // ApiEnvelope: { status, success, message, data, meta }
        if (typeof json.success === 'boolean' && 'data' in json) {
            const inner = json.data;
            if (inner && typeof inner === 'object' && !Array.isArray(inner)) {
                // Controller envelope: { status: 'ok', data: ... } (without extra top-level metadata)
                if (inner.status === 'ok' && 'data' in inner && !('effective_global_policy' in inner) && !('meta' in inner)) {
                    return inner.data;
                }
            }
            return inner;
        }

        if (json.status === 'ok' && 'data' in json && !('effective_global_policy' in json) && !('meta' in json)) {
            return json.data;
        }

        return json;
    }

    function recordInspectorEntry(entry) {
        state.inspector.history.unshift(entry);
        if (state.inspector.history.length > MAX_INSPECTOR_HISTORY) {
            state.inspector.history.length = MAX_INSPECTOR_HISTORY;
        }
        state.inspector.selectedIndex = 0;
        renderInspector();
    }

    async function apiFetch(method, path, options) {
        const opts = options || {};
        const query = opts.query || null;
        const body = opts.body !== undefined ? opts.body : null;
        const requireAuth = opts.auth !== false;
        const requestId = generateRequestId();

        let url = `${config.apiBaseUrl}${path.startsWith('/') ? path : `/${path}`}`;
        if (query && typeof query === 'object') {
            const params = new URLSearchParams();
            Object.entries(query).forEach(([k, v]) => {
                if (v !== undefined && v !== null && String(v).trim() !== '') {
                    params.append(k, String(v).trim());
                }
            });
            const qs = params.toString();
            if (qs) {
                url += `?${qs}`;
            }
        }

        const headers = {
            Accept: opts.accept || 'application/json',
            'X-Request-Id': requestId,
        };

        if (requireAuth && state.token) {
            headers.Authorization = `Bearer ${state.token}`;
        }

        let fetchBody = undefined;
        if (body !== null && method !== 'GET' && method !== 'HEAD') {
            headers['Content-Type'] = 'application/json';
            fetchBody = JSON.stringify(body);
        }

        const startedAt = performance.now();
        let response;
        try {
            response = await fetch(url, {
                method,
                headers,
                body: fetchBody,
                credentials: 'same-origin',
            });
        } catch (networkErr) {
            const latencyMs = Math.round(performance.now() - startedAt);
            recordInspectorEntry({
                method,
                path: url.replace(config.apiBaseUrl, '/api'),
                status: 0,
                requestId,
                latencyMs,
                payload: { network_error: String(networkErr?.message || networkErr) },
            });
            return {
                ok: false,
                status: 0,
                requestId,
                latencyMs,
                raw: null,
                data: null,
                error: 'Network error while contacting AttendChain API.',
            };
        }

        const latencyMs = Math.round(performance.now() - startedAt);
        const echoedRequestId = response.headers.get('X-Request-Id') || requestId;

        if (opts.expectBlob) {
            if (!response.ok) {
                let errJson = null;
                try {
                    errJson = await response.json();
                } catch {
                    errJson = { message: `CSV export failed with HTTP ${response.status}` };
                }
                recordInspectorEntry({
                    method,
                    path: url.replace(config.apiBaseUrl, '/api'),
                    status: response.status,
                    requestId: echoedRequestId,
                    latencyMs,
                    payload: errJson,
                });
                return {
                    ok: false,
                    status: response.status,
                    requestId: echoedRequestId,
                    latencyMs,
                    raw: errJson,
                    data: null,
                    error: extractErrorMessage(errJson, response.status),
                };
            }

            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const match = disposition.match(/filename="?([^";]+)"?/i);
            const filename = match ? match[1] : 'attendchain_analytics_export.csv';

            recordInspectorEntry({
                method,
                path: url.replace(config.apiBaseUrl, '/api'),
                status: response.status,
                requestId: echoedRequestId,
                latencyMs,
                payload: {
                    content_type: response.headers.get('Content-Type'),
                    filename,
                    bytes: blob.size,
                },
            });

            return {
                ok: true,
                status: response.status,
                requestId: echoedRequestId,
                latencyMs,
                blob,
                filename,
            };
        }

        let rawJson = null;
        try {
            rawJson = await response.json();
        } catch {
            rawJson = { status: response.status, message: 'Non-JSON response received.' };
        }

        recordInspectorEntry({
            method,
            path: url.replace(config.apiBaseUrl, '/api'),
            status: response.status,
            requestId: echoedRequestId,
            latencyMs,
            payload: rawJson,
        });

        const unwrapped = unwrapApiPayload(rawJson);

        return {
            ok: response.ok,
            status: response.status,
            requestId: echoedRequestId,
            latencyMs,
            raw: rawJson,
            data: unwrapped,
            error: response.ok ? null : extractErrorMessage(rawJson, response.status),
        };
    }

    // ── Session & Authentication ──────────────────────────────────────────────

    function setToken(token) {
        state.token = typeof token === 'string' ? token.trim() : '';
        try {
            if (state.token) {
                window.sessionStorage.setItem(STORAGE_TOKEN_KEY, state.token);
            } else {
                window.sessionStorage.removeItem(STORAGE_TOKEN_KEY);
            }
        } catch {
            // sessionStorage may be disabled in restricted browsing contexts.
        }
    }

    function updateSessionUi(connecting) {
        const dot = document.getElementById('nav-status-dot');
        const navUser = document.getElementById('nav-user-label');
        const navRole = document.getElementById('nav-role-tag');
        const idName = document.getElementById('identity-name');
        const idEmail = document.getElementById('identity-email');
        const idBadge = document.getElementById('identity-role-badge');
        const idExtra = document.getElementById('identity-extra');

        if (connecting) {
            if (dot) dot.className = 'status-dot connecting';
            if (navUser) navUser.textContent = 'Authenticating...';
            return;
        }

        if (!state.user) {
            if (dot) dot.className = 'status-dot';
            if (navUser) navUser.textContent = 'Not signed in';
            if (navRole) {
                navRole.className = 'session-role-tag';
                navRole.textContent = 'guest';
            }
            if (idName) idName.textContent = 'No active session';
            if (idEmail) idEmail.textContent = 'Sign in via a Dev button or paste a Bearer token to query live APIs.';
            if (idBadge) {
                idBadge.className = 'badge';
                idBadge.textContent = 'unauthenticated';
            }
            if (idExtra) idExtra.textContent = '';
            updateRoleControls();
            return;
        }

        const role = canonicalRole() || 'guest';
        if (dot) dot.className = 'status-dot online';
        if (navUser) navUser.textContent = state.user.name || state.user.email || 'Authenticated User';
        if (navRole) {
            navRole.className = `session-role-tag role-${role}`;
            navRole.textContent = role;
        }
        if (idName) idName.textContent = state.user.name || 'User';
        if (idEmail) idEmail.textContent = `${state.user.email || ''} (User #${state.user.id || '?'})`;
        if (idBadge) {
            idBadge.className = 'badge badge-teal';
            idBadge.textContent = role;
        }

        const extras = [];
        if (state.user.student_profile) {
            extras.push(`Student #${state.user.student_profile.id} (${state.user.student_profile.student_number})`);
        }
        if (state.user.tutor_profile) {
            extras.push(`Staff ${state.user.tutor_profile.staff_number} · ${state.user.tutor_profile.faculty_code || ''}`);
        }
        if (state.user.admin_profile) {
            extras.push(`Admin ${state.user.admin_profile.staff_number}`);
        }
        if (Array.isArray(state.user.linked_children)) {
            extras.push(`Linked children: ${state.user.linked_children.length}`);
        }
        if (idExtra) {
            idExtra.textContent = extras.join(' · ');
        }

        updateRoleControls();
    }

    function updateRoleControls() {
        const scopeWrap = document.getElementById('notif-scope-wrap');
        if (scopeWrap) {
            scopeWrap.classList.toggle('hidden', !isAdmin());
        }
        const savePolicyBtn = document.getElementById('btn-save-policy');
        if (savePolicyBtn) {
            savePolicyBtn.disabled = !isAdmin();
        }
        const triggerBtn = document.getElementById('btn-trigger-alerts');
        if (triggerBtn) {
            triggerBtn.disabled = !isAdmin();
        }
        const dispatchBtn = document.getElementById('btn-dispatch-notification');
        if (dispatchBtn) {
            dispatchBtn.disabled = !isAdmin();
        }
    }

    async function loadProfileAndBootstrap() {
        state.parent.selectedStudentId = null;
        state.parent.overview = null;
        state.parent.children = [];
        const overviewSec = document.getElementById('parent-overview-section');
        if (overviewSec) {
            overviewSec.classList.add('hidden');
        }

        if (!state.token) {
            state.user = null;
            updateSessionUi(false);
            return;
        }

        updateSessionUi(true);
        const res = await apiFetch('GET', '/users/me');
        if (!res.ok || !res.data) {
            state.user = null;
            setToken('');
            updateSessionUi(false);
            showToast(res.error || 'Session expired or token rejected.', 'error');
            return;
        }

        state.user = res.data;
        updateSessionUi(false);
        showToast(`Signed in as ${state.user.name} (${canonicalRole()})`, 'success');

        // Auto-load relevant data for current role and tab
        if (isAdmin() || isTutor()) {
            await loadAnalyticsFilters();
            await loadAnalyticsOverview();
            await loadAlertPolicies();
        }
        if (isParent()) {
            if (state.activeTab === 'analytics') {
                switchTab('parent');
            }
            await loadLinkedChildren();
            await loadModule7Links();
        } else if (isStudent()) {
            if (state.activeTab === 'analytics') {
                switchTab('parent');
            }
            await loadModule7Links();
        } else if (isAdmin()) {
            await loadModule7Links();
        }

        await loadNotifications(1);
    }

    async function handleDevSignIn(email) {
        updateSessionUi(true);
        const res = await apiFetch('POST', '/auth/dev-login', {
            auth: false,
            body: { email },
        });

        if (!res.ok) {
            updateSessionUi(false);
            showToast(res.error || `Dev sign-in failed for ${email}.`, 'error');
            return;
        }

        // ApiEnvelope wraps DevLoginController -> json?.data?.access_token || json?.access_token
        const token = res.raw?.data?.access_token || res.raw?.access_token || res.data?.access_token || '';
        if (!token) {
            updateSessionUi(false);
            showToast('Dev sign-in succeeded but no access_token was returned.', 'error');
            return;
        }

        setToken(token);
        const tokenInput = document.getElementById('input-bearer-token');
        if (tokenInput) {
            tokenInput.value = '';
        }
        await loadProfileAndBootstrap();
    }

    function handleSignOut() {
        setToken('');
        state.user = null;
        state.analytics.overview = null;
        state.parent.children = [];
        state.parent.selectedStudentId = null;
        state.parent.overview = null;
        state.notifications.items = [];
        const tokenInput = document.getElementById('input-bearer-token');
        if (tokenInput) {
            tokenInput.value = '';
        }
        updateSessionUi(false);
        const overviewSec = document.getElementById('parent-overview-section');
        if (overviewSec) {
            overviewSec.classList.add('hidden');
        }
        showToast('Signed out and cleared sessionStorage token.', 'warn');
    }

    // ── Tab Switching ─────────────────────────────────────────────────────────

    function switchTab(tabKey) {
        const valid = ['analytics', 'parent', 'notifications'];
        const target = valid.includes(tabKey) ? tabKey : 'analytics';
        state.activeTab = target;

        document.querySelectorAll('.tab-btn').forEach((btn) => {
            const active = btn.dataset.tab === target;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        document.querySelectorAll('.tab-panel').forEach((panel) => {
            panel.classList.toggle('active', panel.id === `tab-panel-${target}`);
        });
    }

    // ── TAB 1: Academic Analytics & Alert Policies ────────────────────────────

    function collectAnalyticsQuery(includeStrategy) {
        const query = {
            academic_term_id: document.getElementById('filter-term')?.value || '',
            faculty_id: document.getElementById('filter-faculty')?.value || '',
            course_offering_id: document.getElementById('filter-offering')?.value || '',
            date_from: document.getElementById('filter-date-from')?.value || '',
            date_to: document.getElementById('filter-date-to')?.value || '',
            threshold: document.getElementById('filter-threshold')?.value || '',
        };
        if (includeStrategy) {
            query.strategy = document.getElementById('filter-strategy')?.value || 'all';
        }
        return query;
    }

    async function loadAnalyticsFilters() {
        if (!state.token) {
            showToast('Sign in as Faculty Admin or Tutor first.', 'warn');
            return;
        }
        const res = await apiFetch('GET', '/analytics/filters');
        if (!res.ok || !res.data) {
            showToast(res.error || 'Could not load analytics filters.', 'error');
            return;
        }

        const terms = Array.isArray(res.data.terms) ? res.data.terms : [];
        const faculties = Array.isArray(res.data.faculties) ? res.data.faculties : [];
        const offerings = Array.isArray(res.data.course_offerings) ? res.data.course_offerings : [];

        populateSelect('filter-term', 'All Terms', terms, (t) => ({
            value: String(t.id),
            label: `${t.code} (${String(t.start_date || '').slice(0, 10)} → ${String(t.end_date || '').slice(0, 10)})`,
        }));
        populateSelect('policy-term-id', 'Global Default Policy', terms, (t) => ({
            value: String(t.id),
            label: `${t.code} (Term #${t.id})`,
        }));
        populateSelect('filter-faculty', 'All Faculties', faculties, (f) => ({
            value: String(f.id),
            label: `${f.code} — ${f.name}`,
        }));
        populateSelect('filter-offering', 'All Offerings', offerings, (o) => ({
            value: String(o.id),
            label: `${o.offering_code} · ${o.course?.code || ''} ${o.course?.name || ''}`.trim(),
        }));
        state.filtersLoaded = true;
    }

    function populateSelect(id, defaultLabel, items, mapper) {
        const select = document.getElementById(id);
        if (!select) {
            return;
        }
        const current = select.value;
        clearNode(select);
        select.appendChild(el('option', { value: '', text: defaultLabel }));
        items.forEach((item) => {
            const mapped = mapper(item);
            select.appendChild(el('option', { value: mapped.value, text: mapped.label }));
        });
        if (current) {
            select.value = current;
        }
    }

    function renderAnalyticsDataStatusBanner(reports) {
        const banner = document.getElementById('analytics-data-status-banner');
        const titleNode = document.getElementById('analytics-status-title');
        const descNode = document.getElementById('analytics-status-desc');
        const badgesNode = document.getElementById('analytics-source-badges');
        if (!banner || !titleNode || !descNode || !badgesNode) {
            return;
        }

        clearNode(badgesNode);
        const turnUp = reports?.turn_up;
        const lowRisk = reports?.low_attendance;
        const leave = reports?.leave_trends;

        const attStatus = turnUp?.data_status || lowRisk?.data_status || 'unavailable';
        const leaveStatus = leave?.data_status || 'unavailable';
        const attSource = turnUp?.data_sources?.attendance || lowRisk?.data_sources?.attendance || 'unavailable';
        const leaveSource = leave?.data_sources?.leave || 'unavailable';

        let overallVariant = 'banner-info';
        let heading = 'Analytics Data Status';
        let detail = '';

        if (attStatus === 'available') {
            overallVariant = 'banner-available';
            heading = 'Live Attendance & Leave Feeds Active (available)';
            detail = 'Verified official Module 2 attendance records and Module 3 leave/replacement records are active.';
        } else if (attStatus === 'demo') {
            overallVariant = 'banner-demo';
            heading = 'Demo Attendance Fixtures Active (demo / stub_fixture)';
            detail = 'Rendering deterministic Module 2 attendance fixtures for demonstration. Low-attendance email triggers remain safely blocked (409 Conflict) until verified official Module 2 attendance is active.';
        } else if (attStatus === 'empty') {
            overallVariant = 'banner-empty';
            heading = 'No Verified Attendance Records (empty)';
            detail = 'Connected Module 2 attendance source has zero verified official sessions for the selected filters (unverified and demonstration records are excluded).';
        } else {
            overallVariant = 'banner-unavailable';
            heading = 'Attendance Feed Unavailable (unavailable)';
            detail = `Attendance source is "${attSource}". Module 3 leave trends status: "${leaveStatus}" (${leaveSource}). Use ATTENDCHAIN_INTEGRATION_MODE=auto (shared backend) or ATTENDCHAIN_MODULE2_HTTP_ENABLED=true.`;
        }

        banner.className = `banner ${overallVariant}`;
        titleNode.textContent = heading;
        descNode.textContent = detail;

        badgesNode.appendChild(badge(`attendance: ${attStatus} (${attSource})`, statusToVariant(attStatus)));
        badgesNode.appendChild(badge(`leave: ${leaveStatus} (${leaveSource})`, statusToVariant(leaveStatus)));
    }

    function statusToVariant(status) {
        if (status === 'available') return 'green';
        if (status === 'demo') return 'amber';
        if (status === 'empty') return 'indigo';
        if (status === 'unavailable') return 'red';
        return '';
    }

    async function loadAnalyticsOverview() {
        if (!state.token) {
            showToast('Sign in as Faculty Admin or Tutor first.', 'warn');
            return;
        }
        const res = await apiFetch('GET', '/analytics/overview', {
            query: { ...collectAnalyticsQuery(false), strategy: 'all' },
        });
        if (!res.ok || !res.data) {
            showToast(res.error || 'Failed to load analytics overview.', 'error');
            return;
        }

        state.analytics.overview = res.data;
        const reports = res.data.reports || {};
        renderAnalyticsDataStatusBanner(reports);
        renderAnalyticsKpis(res.data);

        if (reports.turn_up) {
            renderTurnUpReport(reports.turn_up);
        }
        if (reports.low_attendance) {
            renderLowAttendanceReport(reports.low_attendance);
        }
        if (reports.leave_trends) {
            renderLeaveTrendsReport(reports.leave_trends);
        }
    }

    async function runSelectedStrategy() {
        if (!state.token) {
            showToast('Sign in as Faculty Admin or Tutor first.', 'warn');
            return;
        }
        const strategy = document.getElementById('filter-strategy')?.value || 'all';
        if (strategy === 'all') {
            await loadAnalyticsOverview();
            return;
        }

        const endpointMap = {
            turn_up: '/analytics/turn-up-rates',
            low_attendance: '/analytics/low-attendance',
            leave_trends: '/analytics/leave-replacement-trends',
        };
        const path = endpointMap[strategy];
        if (!path) {
            return;
        }

        const res = await apiFetch('GET', path, {
            query: collectAnalyticsQuery(false),
        });
        if (!res.ok || !res.data) {
            showToast(res.error || `Failed to run ${strategy} strategy.`, 'error');
            return;
        }

        if (strategy === 'turn_up') {
            renderTurnUpReport(res.data);
            renderAnalyticsDataStatusBanner({ turn_up: res.data, leave_trends: state.analytics.leaveTrends });
        } else if (strategy === 'low_attendance') {
            renderLowAttendanceReport(res.data);
            renderAnalyticsDataStatusBanner({ low_attendance: res.data, leave_trends: state.analytics.leaveTrends });
        } else if (strategy === 'leave_trends') {
            renderLeaveTrendsReport(res.data);
            renderAnalyticsDataStatusBanner({ turn_up: state.analytics.turnUp, leave_trends: res.data });
        }
        showToast(`Executed ${res.data.title || strategy}.`, 'success');
    }

    function renderAnalyticsKpis(overview) {
        const turnUp = overview?.reports?.turn_up?.summary || {};
        const risk = overview?.reports?.low_attendance?.summary || {};
        const leave = overview?.reports?.leave_trends?.summary?.leave || {};
        const rep = overview?.reports?.leave_trends?.summary?.replacement || {};
        const policy = overview?.active_policy || {};
        const notif = overview?.notification_stats;

        setText('kpi-turnup-rate', formatPct(turnUp.overall_turn_up_rate));
        setText(
            'kpi-turnup-meta',
            `Punctuality: ${formatPct(turnUp.overall_punctuality_rate)} · Classes: ${turnUp.total_classes ?? 0} · Students: ${turnUp.total_enrollments ?? 0}`
        );

        setText('kpi-atrisk-count', risk.at_risk_count !== undefined ? String(risk.at_risk_count) : '--');
        setText(
            'kpi-atrisk-meta',
            `Below threshold: ${risk.below_threshold_count ?? 0} · Late warning: ${risk.late_warning_count ?? 0}`
        );

        setText('kpi-compliance-rate', formatPct(risk.compliance_rate));
        setText(
            'kpi-compliance-meta',
            `Threshold: ${policy.min_attendance_percentage ?? 80}% · Late >= ${policy.late_warning_threshold ?? 3} · Cooldown ${policy.alert_cooldown_days ?? 7}d`
        );

        const totalLeave = leave.total !== undefined ? `${leave.total} / ${rep.total ?? 0}` : 'N/A';
        setText('kpi-leave-total', totalLeave);
        setText(
            'kpi-leave-meta',
            leave.total !== undefined
                ? `Leave approval: ${formatPct(leave.approval_rate)} · Avg quota util: ${formatPct(leave.avg_quota_utilization_pct)}`
                : 'Scoped / unavailable for current source'
        );

        if (notif && typeof notif === 'object') {
            setText('kpi-notif-stats', String(notif.total ?? 0));
            setText('kpi-notif-meta', `Sent: ${notif.sent ?? 0} · Failed: ${notif.failed ?? 0} · Low-att sent: ${notif.low_attendance_sent ?? 0}`);
        } else {
            setText('kpi-notif-stats', 'Admin Only');
            setText('kpi-notif-meta', 'Hidden for Tutor scope (least-privilege)');
        }
    }

    function setText(id, text) {
        const node = document.getElementById(id);
        if (node) {
            node.textContent = String(text);
        }
    }

    function renderTurnUpReport(report) {
        state.analytics.turnUp = report;
        const statusBadge = document.getElementById('badge-turnup-status');
        if (statusBadge) {
            statusBadge.className = `badge badge-${statusToVariant(report.data_status) || 'teal'}`;
            statusBadge.textContent = `${report.data_status || 'unknown'} · ${report.data_sources?.attendance || ''}`;
        }

        const chartBox = document.getElementById('turnup-chart-container');
        const tbody = document.getElementById('turnup-table-body');
        clearNode(chartBox);
        clearNode(tbody);

        const rows = Array.isArray(report.rows) ? report.rows : [];
        const breakdown = report.chart_data?.breakdown || {};
        const totalAll = (breakdown.present || 0) + (breakdown.late || 0) + (breakdown.absent || 0) + (breakdown.excused || 0);

        if (totalAll > 0) {
            const stacked = el('div', { className: 'stacked-bar' }, [
                el('div', { className: 'stacked-seg seg-present', style: { width: `${(breakdown.present / totalAll) * 100}%` } }),
                el('div', { className: 'stacked-seg seg-late', style: { width: `${(breakdown.late / totalAll) * 100}%` } }),
                el('div', { className: 'stacked-seg seg-excused', style: { width: `${(breakdown.excused / totalAll) * 100}%` } }),
                el('div', { className: 'stacked-seg seg-absent', style: { width: `${(breakdown.absent / totalAll) * 100}%` } }),
            ]);
            const legend = el('div', { className: 'legend-row' }, [
                legendItem('Present', breakdown.present || 0, '#10b981'),
                legendItem('Late', breakdown.late || 0, '#f59e0b'),
                legendItem('Excused', breakdown.excused || 0, '#0ea5e9'),
                legendItem('Absent', breakdown.absent || 0, '#ef4444'),
            ]);
            chartBox.appendChild(el('div', { className: 'text-xs', style: { fontWeight: '700' }, text: 'Session Status Distribution' }));
            chartBox.appendChild(stacked);
            chartBox.appendChild(legend);
        }

        if (rows.length === 0) {
            chartBox.appendChild(el('div', { className: 'text-xs text-muted', text: `No class turn-up rows (${report.data_status || 'empty'}).` }));
            tbody.appendChild(el('tr', null, el('td', { colSpan: 8, className: 'text-muted', text: 'No class turn-up records available for the current filters.' })));
            return;
        }

        const barList = el('div', { className: 'bar-list' });
        rows.slice(0, 12).forEach((row) => {
            const pct = Math.max(0, Math.min(100, Number(row.turn_up_rate || 0)));
            const fillClass = pct >= 85 ? 'fill-green' : pct >= 75 ? 'fill-amber' : 'fill-red';
            barList.appendChild(
                el('div', { className: 'bar-item' }, [
                    el('div', { className: 'bar-label', title: `${row.course_code} (${row.class_code})`, text: `${row.course_code} (${row.class_code})` }),
                    el('div', { className: 'bar-track' }, el('div', { className: `bar-fill ${fillClass}`, style: { width: `${pct}%` } })),
                    el('div', { className: 'bar-value', text: `${pct.toFixed(1)}%` }),
                ])
            );
        });
        chartBox.appendChild(barList);

        rows.forEach((row) => {
            tbody.appendChild(el('tr', null, [
                el('td', null, [
                    el('strong', { text: row.course_code || '—' }),
                    el('div', { className: 'text-xs text-muted', text: row.course_name || '' }),
                ]),
                el('td', { className: 'mono', text: `${row.class_code || ''} (${row.class_type || ''})` }),
                el('td', { text: row.academic_term_code || '—' }),
                el('td', { text: row.teacher_name || 'Unassigned' }),
                el('td', { className: 'mono', text: String(row.enrolled_students ?? 0) }),
                el('td', { className: 'mono', text: `${row.present_count}/${row.late_count}/${row.absent_count}/${row.excused_count}` }),
                el('td', null, badge(formatPct(row.turn_up_rate), Number(row.turn_up_rate) >= 80 ? 'green' : 'red')),
                el('td', { className: 'mono', text: formatPct(row.punctuality_rate) }),
            ]));
        });
    }

    function legendItem(label, value, color) {
        return el('span', { className: 'legend-item' }, [
            el('span', { className: 'legend-swatch', style: { backgroundColor: color } }),
            `${label}: ${value}`,
        ]);
    }

    function renderLowAttendanceReport(report) {
        state.analytics.lowAttendance = report;
        const statusBadge = document.getElementById('badge-risk-status');
        if (statusBadge) {
            statusBadge.className = `badge badge-${statusToVariant(report.data_status) || 'amber'}`;
            statusBadge.textContent = `${report.data_status || 'unknown'} · ${report.data_sources?.attendance || ''}`;
        }

        const chartBox = document.getElementById('risk-chart-container');
        const tbody = document.getElementById('risk-table-body');
        clearNode(chartBox);
        clearNode(tbody);

        const buckets = report.chart_data?.buckets || {};
        const bucketItems = [
            { label: 'Critical (<70%)', count: Number(buckets.critical_under_70 || 0), fill: 'fill-red' },
            { label: 'At Risk (70% - Threshold)', count: Number(buckets.at_risk_70_to_threshold || 0), fill: 'fill-amber' },
            { label: 'Watchlist (Threshold - 89%)', count: Number(buckets.watchlist_threshold_to_90 || 0), fill: 'fill-sky' },
            { label: 'Healthy (>=90%)', count: Number(buckets.healthy_90_plus || 0), fill: 'fill-green' },
        ];
        const maxBucket = Math.max(1, ...bucketItems.map((b) => b.count));
        const totalEvaluated = bucketItems.reduce((acc, b) => acc + b.count, 0);

        if (totalEvaluated > 0) {
            const barList = el('div', { className: 'bar-list' });
            bucketItems.forEach((b) => {
                barList.appendChild(el('div', { className: 'bar-item' }, [
                    el('div', { className: 'bar-label', text: b.label }),
                    el('div', { className: 'bar-track' }, el('div', { className: `bar-fill ${b.fill}`, style: { width: `${(b.count / maxBucket) * 100}%` } })),
                    el('div', { className: 'bar-value', text: String(b.count) }),
                ]));
            });
            chartBox.appendChild(barList);
        } else {
            chartBox.appendChild(el('div', { className: 'text-xs text-muted', text: `No evaluated attendance enrollments (${report.data_status || 'empty'}).` }));
        }

        const rows = Array.isArray(report.rows) ? report.rows : [];
        if (rows.length === 0) {
            tbody.appendChild(el('tr', null, el('td', { colSpan: 7, className: 'text-muted', text: 'No at-risk students flagged under current filters and thresholds.' })));
            return;
        }

        rows.forEach((row) => {
            tbody.appendChild(el('tr', null, [
                el('td', null, [
                    el('strong', { text: row.student_name || 'Student' }),
                    el('div', { className: 'text-xs text-muted mono', text: `${row.student_number || ''} · #${row.student_id}` }),
                ]),
                el('td', { text: `${row.programme_code || ''} · ${row.academic_group_label || ''}` }),
                el('td', null, [
                    el('strong', { text: row.course_code || '' }),
                    el('div', { className: 'text-xs text-muted', text: row.course_name || '' }),
                ]),
                el('td', { className: 'mono', text: `${row.total_sessions} (${row.present_count}/${row.late_count}/${row.absent_count}/${row.excused_count})` }),
                el('td', { className: 'mono', text: formatPct(row.attendance_percentage) }),
                el('td', null, badge(row.risk_level || 'at_risk', row.risk_level || 'at_risk')),
                el('td', null, row.cooldown_active
                    ? badge(`Active (${formatDateTime(row.last_alerted_at)})`, 'indigo')
                    : badge('Eligible', 'green')),
            ]));
        });
    }

    function renderLeaveTrendsReport(report) {
        state.analytics.leaveTrends = report;
        const statusBadge = document.getElementById('badge-leave-status');
        if (statusBadge) {
            statusBadge.className = `badge badge-${statusToVariant(report.data_status) || 'indigo'}`;
            statusBadge.textContent = `${report.data_status || 'unknown'} · ${report.data_sources?.leave || ''}`;
        }

        const chartBox = document.getElementById('leave-chart-container');
        const tbody = document.getElementById('leave-table-body');
        clearNode(chartBox);
        clearNode(tbody);

        const labels = Array.isArray(report.chart_data?.labels) ? report.chart_data.labels : [];
        const leaveCounts = Array.isArray(report.chart_data?.leave_requests) ? report.chart_data.leave_requests : [];
        const repCounts = Array.isArray(report.chart_data?.replacements) ? report.chart_data.replacements : [];

        if (labels.length > 0) {
            chartBox.appendChild(buildGroupedSvgBarChart(labels, leaveCounts, repCounts));
            chartBox.appendChild(el('div', { className: 'legend-row' }, [
                legendItem('Student Leave Requests', leaveCounts.reduce((a, b) => a + Number(b || 0), 0), '#4f46e5'),
                legendItem('Class Replacements', repCounts.reduce((a, b) => a + Number(b || 0), 0), '#14b8a6'),
            ]));
        } else {
            chartBox.appendChild(el('div', {
                className: 'text-xs text-muted',
                text: report.data_sources?.leave === 'unavailable_scoped'
                    ? 'Leave trends are unavailable under the current scoped mode.'
                    : 'No monthly leave or replacement trend data available.',
            }));
        }

        const rows = Array.isArray(report.rows) ? report.rows : [];
        if (rows.length === 0) {
            tbody.appendChild(el('tr', null, el('td', { colSpan: 6, className: 'text-muted', text: 'No per-course leave/replacement records for the selected filters.' })));
            return;
        }

        rows.forEach((row) => {
            tbody.appendChild(el('tr', null, [
                el('td', null, [
                    el('strong', { text: row.course_code || row.offering_code || '—' }),
                    el('div', { className: 'text-xs text-muted', text: `${row.offering_code || ''} · ${row.course_name || ''}` }),
                ]),
                el('td', { text: row.term_code || '—' }),
                el('td', { className: 'mono', text: String(row.leave_requests_total ?? 0) }),
                el('td', { className: 'mono', text: `${row.leave_approved ?? 0} / ${row.leave_pending ?? 0} / ${row.leave_rejected ?? 0}` }),
                el('td', { className: 'mono', text: String(row.replacement_requests_total ?? 0) }),
                el('td', { className: 'mono', text: `${row.replacement_approved ?? 0} / ${row.replacement_pending ?? 0}` }),
            ]));
        });
    }

    function buildGroupedSvgBarChart(labels, seriesA, seriesB) {
        const width = Math.max(440, labels.length * 96 + 60);
        const height = 165;
        const chartTop = 18;
        const chartBottom = 132;
        const chartHeight = chartBottom - chartTop;
        const maxVal = Math.max(1, ...seriesA.map(Number), ...seriesB.map(Number));

        const svg = svgEl('svg', {
            viewBox: `0 0 ${width} ${height}`,
            width: '100%',
            height: height,
            role: 'img',
            'aria-label': 'Monthly leave and class replacement trends',
        });

        // Baseline
        svg.appendChild(svgEl('line', {
            x1: 36,
            y1: chartBottom,
            x2: width - 12,
            y2: chartBottom,
            stroke: '#cbd5e1',
            'stroke-width': 1,
        }));

        const groupWidth = (width - 56) / Math.max(1, labels.length);
        labels.forEach((label, idx) => {
            const xCenter = 44 + idx * groupWidth + groupWidth / 2;
            const valA = Number(seriesA[idx] || 0);
            const valB = Number(seriesB[idx] || 0);
            const hA = Math.round((valA / maxVal) * chartHeight);
            const hB = Math.round((valB / maxVal) * chartHeight);

            svg.appendChild(svgEl('rect', {
                x: xCenter - 22,
                y: chartBottom - hA,
                width: 18,
                height: Math.max(2, hA),
                rx: 4,
                fill: '#4f46e5',
            }));
            svg.appendChild(svgEl('text', {
                x: xCenter - 13,
                y: chartBottom - hA - 4,
                'text-anchor': 'middle',
                'font-size': 10,
                fill: '#334155',
            }, String(valA)));

            svg.appendChild(svgEl('rect', {
                x: xCenter + 4,
                y: chartBottom - hB,
                width: 18,
                height: Math.max(2, hB),
                rx: 4,
                fill: '#14b8a6',
            }));
            svg.appendChild(svgEl('text', {
                x: xCenter + 13,
                y: chartBottom - hB - 4,
                'text-anchor': 'middle',
                'font-size': 10,
                fill: '#0f766e',
            }, String(valB)));

            svg.appendChild(svgEl('text', {
                x: xCenter,
                y: height - 10,
                'text-anchor': 'middle',
                'font-size': 11,
                fill: '#475569',
            }, String(label)));
        });

        return el('div', { className: 'svg-chart-wrap' }, svg);
    }

    async function handleExportAnalyticsCsv() {
        if (!state.token) {
            showToast('Sign in as Faculty Admin or Tutor first.', 'warn');
            return;
        }
        const selected = document.getElementById('filter-strategy')?.value || 'low_attendance';
        const strategy = selected === 'all' ? 'low_attendance' : selected;
        const query = collectAnalyticsQuery(false);
        query.strategy = strategy;

        const res = await apiFetch('GET', '/analytics/export', {
            query,
            accept: 'text/csv',
            expectBlob: true,
        });

        if (!res.ok || !res.blob) {
            showToast(res.error || 'CSV export failed.', 'error');
            return;
        }

        const blobUrl = URL.createObjectURL(res.blob);
        const link = el('a', { href: blobUrl, download: res.filename || 'attendchain_analytics.csv' });
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        window.setTimeout(() => URL.revokeObjectURL(blobUrl), 2000);
        showToast(`Downloaded ${res.filename} (${res.blob.size} bytes).`, 'success');
    }

    async function loadAlertPolicies() {
        if (!state.token) {
            return;
        }
        const res = await apiFetch('GET', '/analytics/policies');
        if (!res.ok || !res.data) {
            return;
        }

        const effective = res.data.effective_global_policy || null;
        const list = Array.isArray(res.data.data) ? res.data.data : (Array.isArray(res.data) ? res.data : []);
        state.analytics.policies = list;

        const banner = document.getElementById('effective-policy-banner');
        if (banner && effective) {
            banner.textContent = `Effective Global Policy — Min Attendance: ${effective.min_attendance_percentage}% · Late Warning: ${effective.late_warning_threshold} · Cooldown: ${effective.alert_cooldown_days} days`;
        }

        const tbody = document.getElementById('policies-table-body');
        clearNode(tbody);
        if (list.length === 0) {
            tbody.appendChild(el('tr', null, el('td', { colSpan: 6, className: 'text-muted', text: 'No database alert policy rows yet (using config defaults).' })));
            return;
        }

        list.forEach((p) => {
            tbody.appendChild(el('tr', null, [
                el('td', { className: 'mono', text: `#${p.id}` }),
                el('td', { text: p.academic_term_code || (p.academic_term_id ? `Term #${p.academic_term_id}` : 'Global Default') }),
                el('td', { className: 'mono', text: `${p.min_attendance_percentage}%` }),
                el('td', { className: 'mono', text: String(p.late_warning_threshold) }),
                el('td', { className: 'mono', text: `${p.alert_cooldown_days}d` }),
                el('td', null, badge(p.is_active ? 'active' : 'inactive', p.is_active ? 'green' : 'amber')),
            ]));
        });
    }

    async function handleUpsertPolicy(event) {
        event.preventDefault();
        if (!isAdmin()) {
            showToast('Only Faculty Admin may modify alert policies.', 'error');
            return;
        }

        const termVal = document.getElementById('policy-term-id')?.value || '';
        const payload = {
            academic_term_id: termVal !== '' ? Number(termVal) : null,
            min_attendance_percentage: Number(document.getElementById('policy-min-pct')?.value || 80),
            late_warning_threshold: Number(document.getElementById('policy-late-threshold')?.value || 3),
            alert_cooldown_days: Number(document.getElementById('policy-cooldown-days')?.value || 7),
            is_active: Boolean(document.getElementById('policy-is-active')?.checked),
        };

        const res = await apiFetch('PUT', '/analytics/policies', { body: payload });
        if (!res.ok) {
            showToast(res.error || 'Failed to save alert policy.', 'error');
            return;
        }
        showToast('Alert policy saved and anchored via Module 6 audit.auto.', 'success');
        await loadAlertPolicies();
    }

    async function handleTriggerAlerts(event) {
        event.preventDefault();
        if (!isAdmin()) {
            showToast('Only Faculty Admin may trigger low-attendance alerts.', 'error');
            return;
        }

        const studentVal = document.getElementById('trigger-student-id')?.value || '';
        const offeringVal = document.getElementById('trigger-offering-id')?.value || '';
        const termVal = document.getElementById('trigger-term-id')?.value || '';
        const force = Boolean(document.getElementById('trigger-force')?.checked);

        const body = { force };
        if (studentVal !== '') body.student_id = Number(studentVal);
        if (offeringVal !== '') body.course_offering_id = Number(offeringVal);
        if (termVal !== '') body.academic_term_id = Number(termVal);

        const res = await apiFetch('POST', '/analytics/low-attendance/notify', { body });
        const box = document.getElementById('trigger-alert-result');
        clearNode(box);

        if (res.status === 409) {
            box.className = 'security-result banner-unavailable';
            box.appendChild(el('strong', { text: '409 Conflict — Verified Attendance Safeguard Enforced' }));
            box.appendChild(el('div', {
                className: 'text-xs',
                text: `${res.error || 'Verified module2_api attendance is required before sending low-attendance alerts.'} (X-Request-Id: ${res.requestId})`,
            }));
            showToast('409 Conflict: Module 2 live attendance required.', 'warn');
            return;
        }

        if (!res.ok) {
            box.className = 'security-result banner-unavailable';
            box.textContent = `HTTP ${res.status}: ${res.error}`;
            showToast(res.error || 'Alert trigger failed.', 'error');
            return;
        }

        box.className = 'security-result banner-available';
        box.appendChild(el('strong', {
            text: `HTTP ${res.status} — Evaluated: ${res.data?.evaluated_at_risk ?? 0} · Created: ${res.data?.notifications_created ?? 0} · Skipped (cooldown): ${res.data?.skipped_cooldown ?? 0}`,
        }));
        box.appendChild(el('div', { className: 'text-xs mono', text: `X-Request-Id: ${res.requestId}` }));
        showToast('Low-attendance alert evaluation completed.', 'success');
    }

    // ── TAB 2: Parent Monitoring Portal & Module 7 Link Governance ────────────

    async function loadLinkedChildren() {
        const container = document.getElementById('parent-children-container');
        if (!state.token) {
            showToast('Sign in as a Parent first.', 'warn');
            return;
        }

        const res = await apiFetch('GET', '/parent/students');
        clearNode(container);

        if (!res.ok) {
            container.appendChild(el('div', {
                className: 'text-sm text-muted',
                text: `HTTP ${res.status}: ${res.error || 'Only parent accounts can list linked children.'}`,
            }));
            return;
        }

        const list = Array.isArray(res.data) ? res.data : [];
        state.parent.children = list;

        if (list.length === 0) {
            container.appendChild(el('div', {
                className: 'text-sm text-muted',
                text: 'No children are currently linked to this parent account. Redeem a Module 7 invite code below to establish a link.',
            }));
            return;
        }

        list.forEach((child) => {
            const selected = Number(state.parent.selectedStudentId) === Number(child.id);
            const card = el('button', {
                type: 'button',
                className: `child-card${selected ? ' selected' : ''}`,
                'data-student-id': String(child.id),
                onClick: () => loadChildOverview(child.id),
            }, [
                el('div', { className: 'auth-row' }, [
                    el('strong', { text: child.name || child.student_number }),
                    badge(child.link_status || 'active', 'green'),
                ]),
                el('div', { className: 'text-xs mono text-muted', text: `${child.student_number} · Student #${child.id}` }),
                el('div', { className: 'text-xs text-muted', text: `${child.programme_code || 'N/A'} (${child.faculty_code || 'N/A'}) · Intake ${child.intake_code || '—'}` }),
                child.linked_at
                    ? el('div', { className: 'text-xs text-muted', text: `Linked: ${formatDateTime(child.linked_at)}` })
                    : null,
            ]);
            container.appendChild(card);
        });

        // Auto-select first child if none selected
        if (!state.parent.selectedStudentId && list[0]) {
            await loadChildOverview(list[0].id);
        }
    }

    async function loadChildOverview(studentId) {
        state.parent.selectedStudentId = studentId;
        const termId = document.getElementById('parent-term-id')?.value || '';
        const res = await apiFetch('GET', `/parent/students/${studentId}/overview`, {
            query: termId ? { academic_term_id: termId } : null,
        });

        const sec = document.getElementById('parent-overview-section');
        if (!res.ok || !res.data) {
            showToast(res.error || `Could not load overview for student #${studentId}.`, 'error');
            return;
        }

        state.parent.overview = res.data;
        if (sec) {
            sec.classList.remove('hidden');
        }

        // Refresh active highlight on child cards
        document.querySelectorAll('.child-card').forEach((node) => {
            node.classList.toggle('selected', Number(node.dataset.studentId) === Number(studentId));
        });
        renderChildOverview(res.data);
    }

    function renderChildOverview(data) {
        const student = data.student || {};
        const policy = data.policy || {};
        const gov = data.link_governance || null;
        const sources = data.data_sources || {};

        setText('child-overview-title', `${student.name || 'Student'} (${student.student_number || ''})`);
        setText(
            'child-overview-subtitle',
            `${student.programme_code || ''} ${student.programme_name || ''} · Faculty ${student.faculty_code || ''} · Intake ${student.intake_code || ''}`
        );

        const srcNode = document.getElementById('child-source-badges');
        clearNode(srcNode);
        Object.entries(sources).forEach(([k, v]) => {
            srcNode.appendChild(badge(`${k}: ${v}`, v === 'unavailable' ? 'red' : v === 'stub_fixture' ? 'amber' : 'teal'));
        });

        const attStatus = data.attendance_status || 'unavailable';
        const banner = document.getElementById('child-attendance-banner');
        if (banner) {
            banner.className = `banner banner-${attStatus === 'available' ? 'available' : attStatus === 'demo' ? 'demo' : attStatus === 'empty' ? 'empty' : 'unavailable'}`;
            banner.textContent = `Attendance Status: ${attStatus.toUpperCase()} · Source: ${sources.attendance || 'unknown'} · Policy Min Attendance: ${policy.min_attendance_percentage ?? 80}%`;
        }

        setText('child-kpi-pct', formatPct(data.overall_attendance_percentage));
        setText('child-kpi-threshold', `Policy threshold: ${policy.min_attendance_percentage ?? 80}% (Late warn >= ${policy.late_warning_threshold ?? 3})`);

        if (data.is_below_threshold === true) {
            setText('child-kpi-status', 'BELOW THRESHOLD');
        } else if (data.is_below_threshold === false) {
            setText('child-kpi-status', 'COMPLIANT');
        } else {
            setText('child-kpi-status', 'PENDING DATA');
        }
        const courses = Array.isArray(data.course_attendance) ? data.course_attendance : [];
        setText('child-kpi-courses', `Courses tracked: ${courses.length}`);

        setText('child-kpi-link-source', gov?.link_source || sources.access || 'eloquent_orm');
        if (gov?.accepted_invitation) {
            setText(
                'child-kpi-invite-meta',
                `Invite ${gov.accepted_invitation.code_prefix}**** (${gov.accepted_invitation.status}) · ${formatDateTime(gov.accepted_invitation.accepted_at)}`
            );
        } else {
            setText('child-kpi-invite-meta', gov?.is_linked ? 'Verified active parent_student link (Module 7 governed)' : 'Link metadata active');
        }

        // Course Attendance Bars + Table
        const barsBox = document.getElementById('child-course-bars');
        const coursesTbody = document.getElementById('child-courses-tbody');
        clearNode(barsBox);
        clearNode(coursesTbody);

        if (courses.length === 0) {
            barsBox.appendChild(el('div', { className: 'text-xs text-muted', text: 'No course attendance records available yet.' }));
            coursesTbody.appendChild(el('tr', null, el('td', { colSpan: 7, className: 'text-muted', text: 'No attendance records available.' })));
        } else {
            const barList = el('div', { className: 'bar-list' });
            courses.forEach((c) => {
                const pct = Math.max(0, Math.min(100, Number(c.attendance_percentage || 0)));
                const fill = pct >= (policy.min_attendance_percentage ?? 80) ? 'fill-green' : 'fill-red';
                barList.appendChild(el('div', { className: 'bar-item' }, [
                    el('div', { className: 'bar-label', text: `${c.course_code || ''} ${c.course_name || ''}`.trim() }),
                    el('div', { className: 'bar-track' }, el('div', { className: `bar-fill ${fill}`, style: { width: `${pct}%` } })),
                    el('div', { className: 'bar-value', text: `${pct.toFixed(1)}%` }),
                ]));

                coursesTbody.appendChild(el('tr', null, [
                    el('td', null, [
                        el('strong', { text: c.course_code || '—' }),
                        el('div', { className: 'text-xs text-muted', text: c.course_name || '' }),
                    ]),
                    el('td', { className: 'mono', text: String(c.total_sessions ?? 0) }),
                    el('td', { className: 'mono', text: String(c.present_count ?? 0) }),
                    el('td', { className: 'mono', text: String(c.late_count ?? 0) }),
                    el('td', { className: 'mono', text: String(c.absent_count ?? 0) }),
                    el('td', { className: 'mono', text: String(c.excused_count ?? 0) }),
                    el('td', null, badge(formatPct(c.attendance_percentage), pct >= (policy.min_attendance_percentage ?? 80) ? 'green' : 'red')),
                ]));
            });
            barsBox.appendChild(barList);
        }

        // Recent Verified Attendance Sessions (Module 2)
        const sessionsTbody = document.getElementById('child-recent-sessions-tbody');
        if (sessionsTbody) {
            clearNode(sessionsTbody);
            const recentSessions = Array.isArray(data.recent_sessions) ? data.recent_sessions : [];
            if (recentSessions.length === 0) {
                sessionsTbody.appendChild(el('tr', null, el('td', {
                    colSpan: 6,
                    className: 'text-muted',
                    text: 'No verified session-level attendance records available yet.',
                })));
            } else {
                recentSessions.forEach((sess) => {
                    const outcome = String(sess.attendance_status || sess.outcome || 'pending');
                    const outcomeVariant = outcome === 'present'
                        ? 'green'
                        : outcome === 'late'
                            ? 'amber'
                            : outcome === 'absent'
                                ? 'red'
                                : outcome === 'excused'
                                    ? 'indigo'
                                    : 'pending';
                    const verification = String(sess.verification_status || (sess.official_reportable ? 'verified' : '—'));
                    const verificationVariant = verification === 'verified' ? 'green' : verification === 'pending' ? 'amber' : '';
                    const dateLabel = sess.session_date
                        ? String(sess.session_date).slice(0, 10)
                        : (sess.starts_at ? formatDateTime(sess.starts_at) : '—');

                    sessionsTbody.appendChild(el('tr', null, [
                        el('td', { className: 'mono', text: dateLabel }),
                        el('td', null, [
                            el('strong', { text: sess.course_code || '—' }),
                            el('div', {
                                className: 'text-xs text-muted',
                                text: [sess.class_code, sess.class_type].filter(Boolean).join(' · '),
                            }),
                        ]),
                        el('td', { className: 'mono', text: sess.venue_code || 'TBA' }),
                        el('td', null, badge(outcome, outcomeVariant)),
                        el('td', null, badge(verification, verificationVariant)),
                        el('td', { className: 'text-xs text-muted', text: sess.checked_in_at ? formatDateTime(sess.checked_in_at) : '—' }),
                    ]));
                });
            }
        }

        // Weekly Timetable
        const ttTbody = document.getElementById('child-timetable-tbody');
        clearNode(ttTbody);
        const slots = Array.isArray(data.weekly_timetable) ? data.weekly_timetable : [];
        if (slots.length === 0) {
            ttTbody.appendChild(el('tr', null, el('td', { colSpan: 6, className: 'text-muted', text: 'No weekly timetable slots found.' })));
        } else {
            slots.forEach((s) => {
                ttTbody.appendChild(el('tr', null, [
                    el('td', null, badge(DAY_LABELS[s.day_of_week] || `Day ${s.day_of_week}`, 'indigo')),
                    el('td', { className: 'mono', text: `${s.start_time || ''} – ${s.end_time || ''}` }),
                    el('td', null, [
                        el('strong', { text: s.course_code || '' }),
                        el('div', { className: 'text-xs text-muted', text: s.course_name || '' }),
                    ]),
                    el('td', { className: 'mono', text: `${s.class_code || ''} (${s.class_type || ''})` }),
                    el('td', { className: 'mono', text: s.venue_code || 'TBA' }),
                    el('td', { text: s.teacher_name || '—' }),
                ]));
            });
        }

        // Module 3 Leave Quota Pools & Request History
        const quotaBox = document.getElementById('child-leave-quotas');
        const leavesTbody = document.getElementById('child-leaves-tbody');
        clearNode(quotaBox);
        clearNode(leavesTbody);

        const leaveOverview = data.leave_overview || {};
        const quota = leaveOverview.quota || null;
        if (quota) {
            const pools = [
                {
                    name: 'Annual / General Pool',
                    used: Number(quota.used ?? 0),
                    pending: Number(quota.pending ?? 0),
                    remaining: Number(quota.remaining ?? 0),
                    limit: Number(quota.annual_limit ?? 10),
                    fill: 'fill-indigo',
                },
                {
                    name: 'Medical Leave Pool',
                    used: Number(quota.medical_used ?? 0),
                    pending: Number(quota.medical_pending ?? 0),
                    remaining: Number(quota.medical_remaining ?? quota.medical_limit ?? 0),
                    limit: Number(quota.medical_limit ?? 14),
                    fill: 'fill-sky',
                },
                {
                    name: 'Emergency Leave Pool',
                    used: Number(quota.emergency_used ?? 0),
                    pending: Number(quota.emergency_pending ?? 0),
                    remaining: Number(quota.emergency_remaining ?? quota.emergency_limit ?? 0),
                    limit: Number(quota.emergency_limit ?? 5),
                    fill: 'fill-amber',
                },
            ];

            pools.forEach((pool) => {
                const pct = pool.limit > 0 ? Math.min(100, ((pool.used + pool.pending) / pool.limit) * 100) : 0;
                quotaBox.appendChild(el('div', { className: 'quota-card' }, [
                    el('div', { className: 'auth-row' }, [
                        el('strong', { className: 'text-sm', text: pool.name }),
                        el('span', { className: 'mono text-xs', text: `${pool.remaining} / ${pool.limit} left` }),
                    ]),
                    el('div', { className: 'bar-track' }, el('div', { className: `bar-fill ${pool.fill}`, style: { width: `${pct}%` } })),
                    el('div', { className: 'text-xs text-muted', text: `Used: ${pool.used}d · Pending: ${pool.pending}d · Remaining: ${pool.remaining}d` }),
                ]));
            });
        } else {
            quotaBox.appendChild(el('div', { className: 'text-xs text-muted', text: `Leave quota unavailable (source: ${leaveOverview.source || 'unavailable'}).` }));
        }

        const leaveReqs = Array.isArray(leaveOverview.requests) ? leaveOverview.requests : [];
        if (leaveReqs.length === 0) {
            leavesTbody.appendChild(el('tr', null, el('td', { colSpan: 6, className: 'text-muted', text: 'No leave requests recorded for this student.' })));
        } else {
            leaveReqs.forEach((lr) => {
                leavesTbody.appendChild(el('tr', null, [
                    el('td', null, [
                        el('strong', { text: lr.leave_type || 'Leave' }),
                        lr.reference_code ? el('div', { className: 'text-xs mono text-muted', text: lr.reference_code }) : null,
                    ]),
                    el('td', { text: lr.course_code || 'ALL' }),
                    el('td', { className: 'mono', text: `${lr.start_date || ''} → ${lr.end_date || ''}` }),
                    el('td', { className: 'mono', text: lr.total_days !== undefined ? `${lr.total_days}d` : '—' }),
                    el('td', { text: lr.reason || '—' }),
                    el('td', null, badge(lr.status || 'pending', lr.status || 'pending')),
                ]));
            });
        }

        // Recent Child Alerts
        const alertsTbody = document.getElementById('child-alerts-tbody');
        clearNode(alertsTbody);
        const alerts = Array.isArray(data.recent_alerts) ? data.recent_alerts : [];
        if (alerts.length === 0) {
            alertsTbody.appendChild(el('tr', null, el('td', { colSpan: 5, className: 'text-muted', text: 'No recent notifications for this student.' })));
        } else {
            alerts.forEach((a) => {
                alertsTbody.appendChild(el('tr', null, [
                    el('td', null, badge(a.event_type || 'alert', 'indigo')),
                    el('td', null, [
                        el('strong', { text: a.subject || 'Notification' }),
                        el('div', { className: 'text-xs text-muted', text: a.message || '' }),
                    ]),
                    el('td', { className: 'mono', text: a.channel || '—' }),
                    el('td', null, badge(a.status || 'sent', a.status || 'sent')),
                    el('td', { className: 'text-xs text-muted', text: formatDateTime(a.sent_at || a.created_at) }),
                ]));
            });
        }
    }

    async function loadModule7Links() {
        if (!state.token) {
            showToast('Sign in first to inspect Module 7 parent-student links.', 'warn');
            return;
        }
        const adminStudentId = document.getElementById('m7-filter-student-id')?.value || '';
        const query = {};
        if (isAdmin() && adminStudentId !== '') {
            query.student_id = adminStudentId;
        }

        const res = await apiFetch('GET', '/users/parent-links', { query });
        if (!res.ok || !res.data) {
            showToast(res.error || 'Could not load Module 7 parent links.', 'error');
            return;
        }

        state.parent.m7Links = res.data;
        renderModule7Links(res.data);
    }

    function renderModule7Links(payload) {
        const linksTbody = document.getElementById('m7-links-tbody');
        const invTbody = document.getElementById('m7-invitations-tbody');
        clearNode(linksTbody);
        clearNode(invTbody);

        const scope = payload.scope || canonicalRole();
        const rows = [];

        if (Array.isArray(payload.links)) {
            payload.links.forEach((l) => {
                rows.push({
                    parentUserId: l.parent_user_id,
                    parentLabel: `${l.parent_name || ''} (${l.parent_email || ''})`,
                    studentId: l.student_id,
                    studentLabel: `${l.student_name || ''} (${l.student_number || ''})`,
                    programme: `${l.programme_code || '—'} / ${l.faculty_code || '—'}`,
                });
            });
        } else if (Array.isArray(payload.linked_students)) {
            payload.linked_students.forEach((s) => {
                rows.push({
                    parentUserId: payload.parent_user_id || state.user?.id,
                    parentLabel: payload.parent_email || state.user?.email || 'Self (Parent)',
                    studentId: s.student_id,
                    studentLabel: `${s.name || ''} (${s.student_number || ''})`,
                    programme: `${s.programme_code || '—'} / ${s.faculty_code || '—'}`,
                });
            });
        } else if (Array.isArray(payload.linked_parents)) {
            payload.linked_parents.forEach((p) => {
                rows.push({
                    parentUserId: p.parent_user_id,
                    parentLabel: `${p.name || ''} (${p.email || ''})`,
                    studentId: payload.student_id,
                    studentLabel: `${payload.student_name || ''} (${payload.student_number || ''})`,
                    programme: 'Student Profile',
                });
            });
        }

        if (rows.length === 0) {
            linksTbody.appendChild(el('tr', null, el('td', { colSpan: 5, className: 'text-muted', text: `No active links found for scope "${scope}".` })));
        } else {
            rows.forEach((row) => {
                const revokeBtn = el('button', {
                    type: 'button',
                    className: 'btn btn-sm btn-outline-danger',
                    text: 'Revoke Link',
                    onClick: () => handleRevokeLink(row.studentId, row.parentUserId),
                });
                linksTbody.appendChild(el('tr', null, [
                    el('td', null, badge(scope, 'teal')),
                    el('td', { text: row.parentLabel }),
                    el('td', { text: row.studentLabel }),
                    el('td', { text: row.programme }),
                    el('td', null, revokeBtn),
                ]));
            });
        }

        const invitations = Array.isArray(payload.invitations) ? payload.invitations : [];
        if (invitations.length === 0) {
            const msg = payload.pending_invitations_count !== undefined
                ? `System pending invitations: ${payload.pending_invitations_count}. Enter a Student ID above to inspect & revoke invitations for that student.`
                : 'No parent link invitations in this view.';
            invTbody.appendChild(el('tr', null, el('td', { colSpan: 7, className: 'text-muted', text: msg })));
        } else {
            invitations.forEach((inv) => {
                const canRevoke = inv.status === 'pending' && (isAdmin() || isStudent());
                const actionNode = canRevoke
                    ? el('button', {
                        type: 'button',
                        className: 'btn btn-sm btn-outline-danger',
                        text: 'Revoke',
                        onClick: () => handleRevokeInvitation(inv.id),
                    })
                    : el('span', { className: 'text-xs text-muted', text: '—' });

                invTbody.appendChild(el('tr', null, [
                    el('td', { className: 'mono', text: `#${inv.id}` }),
                    el('td', { className: 'mono', text: `${inv.code_prefix || 'ATT-'}****` }),
                    el('td', { text: inv.student_number || inv.student?.student_number || `Student #${inv.student_id}` }),
                    el('td', { text: inv.parent_email || 'Any verified parent' }),
                    el('td', null, badge(inv.status || 'pending', inv.status || 'pending')),
                    el('td', { className: 'text-xs text-muted', text: formatDateTime(inv.expires_at) }),
                    el('td', null, actionNode),
                ]));
            });
        }
    }

    async function handleAcceptInvite(event) {
        event.preventDefault();
        if (!isParent()) {
            showToast('Sign in as a Parent account to redeem an invite code.', 'warn');
            return;
        }
        const codeInput = document.getElementById('input-invite-code');
        const code = (codeInput?.value || '').trim();
        if (!code) {
            return;
        }

        const res = await apiFetch('POST', '/users/parent-links/accept', {
            body: { invite_code: code },
        });
        const out = document.getElementById('accept-invite-result');
        if (!res.ok) {
            if (out) out.textContent = `HTTP ${res.status}: ${res.error}`;
            showToast(res.error || 'Invite redemption failed.', 'error');
            return;
        }

        if (codeInput) codeInput.value = '';
        const studentName = res.data?.student?.name || res.data?.student?.student_number || 'student';
        if (out) out.textContent = `Linked to ${studentName} (X-Request-Id: ${res.requestId}).`;
        showToast(`Parent-student link established for ${studentName}.`, 'success');
        await loadLinkedChildren();
        await loadModule7Links();
    }

    async function handleCreateInvite(event) {
        event.preventDefault();
        if (!isStudent() && !isAdmin()) {
            showToast('Only Students and Faculty Admins may generate parent invitations.', 'warn');
            return;
        }
        const studentVal = document.getElementById('invite-student-id')?.value || '';
        const parentEmail = (document.getElementById('invite-parent-email')?.value || '').trim();
        const ttlVal = document.getElementById('invite-ttl-minutes')?.value || '60';

        const body = { ttl_minutes: Number(ttlVal) || 60 };
        if (studentVal !== '') body.student_id = Number(studentVal);
        if (parentEmail !== '') body.parent_email = parentEmail;

        const res = await apiFetch('POST', '/users/parent-links/invitations', { body });
        if (!res.ok || !res.data) {
            showToast(res.error || 'Failed to generate invitation.', 'error');
            return;
        }

        const plainCode = res.data.invite_code || '';
        const box = document.getElementById('generated-invite-box');
        if (box && plainCode) {
            clearNode(box);
            box.classList.remove('hidden');
            box.appendChild(el('span', { text: `One-Time Invite Code: ${plainCode}` }));
            box.appendChild(el('button', {
                type: 'button',
                className: 'btn btn-sm btn-teal',
                text: 'Copy Code',
                onClick: () => copyTextSafe(plainCode),
            }));
        }
        showToast('Single-use invitation generated (SHA-256 hash persisted).', 'success');
        await loadModule7Links();
    }

    async function handleRevokeInvitation(invitationId) {
        const res = await apiFetch('DELETE', `/users/parent-links/invitations/${invitationId}`);
        if (!res.ok) {
            showToast(res.error || 'Could not revoke invitation.', 'error');
            return;
        }
        showToast(`Invitation #${invitationId} revoked.`, 'success');
        await loadModule7Links();
    }

    async function handleRevokeLink(studentId, parentUserId) {
        const body = isParent() ? {} : { parent_user_id: Number(parentUserId) };
        const res = await apiFetch('DELETE', `/users/parent-links/${studentId}`, { body });
        if (!res.ok) {
            showToast(res.error || 'Could not revoke parent-student link.', 'error');
            return;
        }
        showToast(`Revoked parent link for Student #${studentId}.`, 'warn');
        if (isParent()) {
            state.parent.selectedStudentId = null;
            const sec = document.getElementById('parent-overview-section');
            if (sec) sec.classList.add('hidden');
            await loadLinkedChildren();
        }
        await loadModule7Links();
    }

    async function handleBolaTest(event) {
        event.preventDefault();
        if (!state.token) {
            showToast('Sign in as a Parent (e.g., Parent Lim) to run the BOLA/IDOR test.', 'warn');
            return;
        }
        const targetId = Number(document.getElementById('input-bola-student-id')?.value || 3);
        const res = await apiFetch('GET', `/parent/students/${targetId}/overview`);
        const box = document.getElementById('bola-test-result');
        clearNode(box);

        if (res.status === 403) {
            box.className = 'security-result banner-available';
            box.appendChild(el('strong', { text: `PASS — HTTP 403 Forbidden (BOLA / IDOR Blocked for Student #${targetId})` }));
            box.appendChild(el('div', {
                className: 'text-xs mono',
                text: `Message: "${res.error}" · X-Request-Id: ${res.requestId} · Latency: ${res.latencyMs}ms`,
            }));
            showToast('BOLA/IDOR protection verified (403 Forbidden).', 'success');
        } else if (res.ok) {
            box.className = 'security-result banner-demo';
            box.appendChild(el('strong', { text: `HTTP 200 OK — Student #${targetId} IS actively linked to the signed-in parent.` }));
            box.appendChild(el('div', {
                className: 'text-xs',
                text: 'Try an unlinked student ID (e.g., Student #3 when signed in as Parent Lim) to observe 403 Forbidden.',
            }));
        } else {
            box.className = 'security-result banner-unavailable';
            box.appendChild(el('strong', { text: `HTTP ${res.status} — ${res.error}` }));
            box.appendChild(el('div', { className: 'text-xs mono', text: `X-Request-Id: ${res.requestId}` }));
        }
    }

    function copyTextSafe(text) {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(
                () => showToast('Copied to clipboard.', 'success'),
                () => showToast('Copy blocked by browser permissions.', 'warn')
            );
        }
    }

    // ── TAB 3: Notification Center & AWS SES Dispatch ─────────────────────────

    async function loadNotifications(page) {
        if (!state.token) {
            showToast('Sign in to view notifications.', 'warn');
            return;
        }

        const targetPage = page || 1;
        const query = {
            page: targetPage,
            per_page: 15,
            event_type: document.getElementById('notif-filter-event')?.value || '',
            status: document.getElementById('notif-filter-status')?.value || '',
        };
        if (document.getElementById('notif-filter-unread')?.checked) {
            query.unread_only = 1;
        }
        if (isAdmin() && document.getElementById('notif-filter-scope-all')?.checked) {
            query.scope = 'all';
        }

        const res = await apiFetch('GET', '/notifications', { query });
        const tbody = document.getElementById('notifications-tbody');
        clearNode(tbody);

        if (!res.ok || !res.data) {
            tbody.appendChild(el('tr', null, el('td', { colSpan: 7, className: 'text-muted', text: res.error || 'Failed to load notifications.' })));
            return;
        }

        const items = Array.isArray(res.data.data) ? res.data.data : (Array.isArray(res.data) ? res.data : []);
        const meta = res.data.meta || {};
        state.notifications.items = items;
        state.notifications.page = Number(meta.current_page || targetPage);
        state.notifications.lastPage = Number(meta.last_page || 1);
        state.notifications.total = Number(meta.total ?? items.length);

        const rawUnread = res.data.unread_count ?? res.raw?.data?.unread_count;
        const unreadCount = rawUnread !== undefined && rawUnread !== null && !Number.isNaN(Number(rawUnread))
            ? Number(rawUnread)
            : null;
        state.notifications.unreadCount = unreadCount;
        const unreadSuffix = unreadCount !== null ? ` · ${unreadCount} unread` : '';

        setText(
            'notif-pagination-info',
            `Page ${state.notifications.page} of ${state.notifications.lastPage} (${state.notifications.total} total${unreadSuffix})`
        );
        const prevBtn = document.getElementById('btn-notif-prev');
        const nextBtn = document.getElementById('btn-notif-next');
        if (prevBtn) prevBtn.disabled = state.notifications.page <= 1;
        if (nextBtn) nextBtn.disabled = state.notifications.page >= state.notifications.lastPage;

        if (items.length === 0) {
            tbody.appendChild(el('tr', null, el('td', { colSpan: 7, className: 'text-muted', text: 'No notifications match the current filters.' })));
            return;
        }

        items.forEach((item) => {
            const actions = el('div', { className: 'btn-row' });
            if (!item.is_read && Number(item.recipient_user_id) === Number(state.user?.id)) {
                actions.appendChild(el('button', {
                    type: 'button',
                    className: 'btn btn-sm btn-teal',
                    text: 'Mark Read',
                    onClick: () => handleMarkRead(item.id),
                }));
            }
            if (isAdmin() && item.status === 'failed') {
                actions.appendChild(el('button', {
                    type: 'button',
                    className: 'btn btn-sm btn-amber',
                    text: 'Retry SES',
                    onClick: () => handleRetryNotification(item.id),
                }));
            }
            if (!actions.firstChild) {
                actions.appendChild(el('span', { className: 'text-xs text-muted', text: '—' }));
            }

            tbody.appendChild(el('tr', null, [
                el('td', { className: 'mono', text: `#${item.id}` }),
                el('td', null, [
                    badge(item.event_type || 'event', 'indigo'),
                    el('div', { className: 'text-xs mono text-muted', text: item.channel || '' }),
                ]),
                el('td', null, [
                    el('div', { className: 'mono text-xs', text: item.recipient_email || '' }),
                    el('div', { className: 'text-xs text-muted', text: `User #${item.recipient_user_id}` }),
                ]),
                el('td', null, [
                    el('strong', { text: item.subject || '' }),
                    el('div', { className: 'text-xs text-muted', text: item.message || '' }),
                    item.error_message ? el('div', { className: 'text-xs', style: { color: '#991b1b' }, text: `Error: ${item.error_message}` }) : null,
                ]),
                el('td', null, [
                    badge(item.status || 'pending', item.status || 'pending'),
                    item.ses_message_id ? el('div', { className: 'text-xs mono text-muted', text: item.ses_message_id }) : null,
                ]),
                el('td', null, item.is_read
                    ? badge('read', 'green')
                    : badge('unread', 'amber')),
                el('td', null, actions),
            ]));
        });
    }

    async function handleMarkRead(notificationId) {
        const res = await apiFetch('PATCH', `/notifications/${notificationId}/read`);
        if (!res.ok) {
            showToast(res.error || 'Could not mark notification as read.', 'error');
            return;
        }
        showToast(`Notification #${notificationId} marked as read.`, 'success');
        await loadNotifications(state.notifications.page);
    }

    async function handleMarkAllRead() {
        if (!state.token) {
            return;
        }
        const res = await apiFetch('POST', '/notifications/read-all');
        if (!res.ok) {
            showToast(res.error || 'Failed to mark all notifications as read.', 'error');
            return;
        }
        showToast(`Marked ${res.data?.updated_count ?? 0} notification(s) as read.`, 'success');
        await loadNotifications(state.notifications.page);
    }

    async function handleRetryNotification(notificationId) {
        const res = await apiFetch('POST', `/notifications/${notificationId}/retry`);
        if (res.status === 409) {
            showToast(`409 Conflict: ${res.error}`, 'warn');
            return;
        }
        if (!res.ok) {
            showToast(res.error || 'Retry failed.', 'error');
            return;
        }
        showToast(`Retried notification #${notificationId} (status: ${res.data?.status || 'updated'}).`, 'success');
        await loadNotifications(state.notifications.page);
    }

    async function handleDispatchNotification(event) {
        event.preventDefault();
        if (!isAdmin()) {
            showToast('Only Faculty Admin may dispatch notifications.', 'error');
            return;
        }

        const studentVal = document.getElementById('dispatch-student-id')?.value || '';
        const offeringVal = document.getElementById('dispatch-offering-id')?.value || '';
        const body = {
            recipient_user_id: Number(document.getElementById('dispatch-recipient-id')?.value || 0),
            event_type: document.getElementById('dispatch-event-type')?.value || 'enrollment',
            channel: document.getElementById('dispatch-channel')?.value || 'both',
            subject: document.getElementById('dispatch-subject')?.value || '',
            message: document.getElementById('dispatch-message')?.value || '',
        };
        if (studentVal !== '') body.student_id = Number(studentVal);
        if (offeringVal !== '') body.course_offering_id = Number(offeringVal);

        const res = await apiFetch('POST', '/notifications/dispatch', { body });
        const note = document.getElementById('dispatch-result-note');

        if (res.status === 409) {
            if (note) note.textContent = `409 Conflict: ${res.error}`;
            showToast(`409 Conflict: ${res.error}`, 'warn');
            return;
        }

        if (!res.ok) {
            if (note) note.textContent = `HTTP ${res.status}: ${res.error}`;
            showToast(res.error || 'Dispatch failed.', 'error');
            return;
        }

        if (note) {
            note.textContent = `Dispatched Notification #${res.data?.id || ''} (${res.data?.status || 'sent'}) · X-Request-Id: ${res.requestId}`;
        }
        showToast('Notification dispatched via Observer Pattern & anchored to Module 6.', 'success');
        await loadNotifications(1);
    }

    // ── Live API Envelope Inspector & MVC Footer Banner ───────────────────────

    function renderInspector() {
        const countBadge = document.getElementById('inspector-count-badge');
        const listNode = document.getElementById('inspector-list');
        const jsonNode = document.getElementById('inspector-json');
        if (!listNode || !jsonNode) {
            return;
        }

        if (countBadge) {
            countBadge.textContent = `${state.inspector.history.length} call${state.inspector.history.length === 1 ? '' : 's'}`;
        }

        clearNode(listNode);
        if (state.inspector.history.length === 0) {
            listNode.appendChild(el('div', { className: 'text-xs', style: { color: '#94a3b8' }, text: 'No API calls recorded yet.' }));
            jsonNode.textContent = 'Select an API call to inspect its response envelope and X-Request-Id correlation.';
            return;
        }

        state.inspector.history.forEach((entry, idx) => {
            const statusVariant = entry.status >= 200 && entry.status < 300
                ? 'green'
                : entry.status === 403 || entry.status === 409 || entry.status === 429
                    ? 'amber'
                    : 'red';

            const item = el('button', {
                type: 'button',
                className: `inspector-item${idx === state.inspector.selectedIndex ? ' active' : ''}`,
                onClick: () => {
                    state.inspector.selectedIndex = idx;
                    renderInspector();
                },
            }, [
                el('div', { className: 'auth-row' }, [
                    el('span', { text: `${entry.method} ${entry.path}` }),
                    badge(String(entry.status || 'ERR'), statusVariant),
                ]),
                el('div', {
                    className: 'text-xs',
                    style: { color: '#94a3b8' },
                    text: `${entry.latencyMs}ms · X-Request-Id: ${entry.requestId}`,
                }),
            ]);
            listNode.appendChild(item);
        });

        const selected = state.inspector.history[state.inspector.selectedIndex] || state.inspector.history[0];
        if (selected) {
            jsonNode.textContent = JSON.stringify({
                method: selected.method,
                path: selected.path,
                http_status: selected.status,
                x_request_id: selected.requestId,
                latency_ms: selected.latencyMs,
                response: selected.payload,
            }, null, 2);
        }
    }

    function toggleInspector() {
        state.inspector.open = !state.inspector.open;
        const body = document.getElementById('inspector-body');
        const chevron = document.getElementById('inspector-chevron');
        const bar = document.getElementById('inspector-toggle-bar');
        if (body) body.classList.toggle('hidden', !state.inspector.open);
        if (chevron) chevron.textContent = state.inspector.open ? 'COLLAPSE ▼' : 'EXPAND ▲';
        if (bar) bar.setAttribute('aria-expanded', state.inspector.open ? 'true' : 'false');
    }

    function initMvcBanner() {
        const banner = document.getElementById('mvc-banner');
        const toggleBtn = document.getElementById('btn-toggle-mvc');
        if (!banner || !toggleBtn) {
            return;
        }
        let visible = true;
        try {
            const saved = window.sessionStorage.getItem(STORAGE_MVC_KEY);
            if (saved === 'false') {
                visible = false;
            }
        } catch {
            visible = true;
        }
        banner.classList.toggle('hidden', !visible);

        toggleBtn.addEventListener('click', () => {
            visible = !visible;
            banner.classList.toggle('hidden', !visible);
            try {
                window.sessionStorage.setItem(STORAGE_MVC_KEY, visible ? 'true' : 'false');
            } catch {
                // Ignore storage errors
            }
        });
    }

    // ── Event Binding & Initialization ────────────────────────────────────────

    function bindEvents() {
        document.querySelectorAll('[data-dev-email]').forEach((btn) => {
            btn.addEventListener('click', () => handleDevSignIn(btn.dataset.devEmail));
        });

        document.getElementById('btn-connect-token')?.addEventListener('click', () => {
            const val = (document.getElementById('input-bearer-token')?.value || '').trim();
            if (!val) {
                showToast('Paste a Bearer token first.', 'warn');
                return;
            }
            setToken(val);
            loadProfileAndBootstrap();
        });

        document.getElementById('btn-sign-out')?.addEventListener('click', handleSignOut);

        document.querySelectorAll('.tab-btn').forEach((btn) => {
            btn.addEventListener('click', () => switchTab(btn.dataset.tab));
        });

        // Tab 1 events
        document.getElementById('btn-load-filters')?.addEventListener('click', loadAnalyticsFilters);
        document.getElementById('btn-run-overview')?.addEventListener('click', loadAnalyticsOverview);
        document.getElementById('btn-run-single-strategy')?.addEventListener('click', runSelectedStrategy);
        document.getElementById('btn-export-analytics-csv')?.addEventListener('click', handleExportAnalyticsCsv);
        document.getElementById('btn-load-policies')?.addEventListener('click', loadAlertPolicies);
        document.getElementById('form-upsert-policy')?.addEventListener('submit', handleUpsertPolicy);
        document.getElementById('form-trigger-alerts')?.addEventListener('submit', handleTriggerAlerts);

        // Tab 2 events
        document.getElementById('btn-load-children')?.addEventListener('click', loadLinkedChildren);
        document.getElementById('btn-load-m7-links')?.addEventListener('click', loadModule7Links);
        document.getElementById('form-accept-invite')?.addEventListener('submit', handleAcceptInvite);
        document.getElementById('form-create-invite')?.addEventListener('submit', handleCreateInvite);
        document.getElementById('form-bola-test')?.addEventListener('submit', handleBolaTest);

        // Tab 3 events
        document.getElementById('btn-load-notifications')?.addEventListener('click', () => loadNotifications(1));
        document.getElementById('btn-mark-all-read')?.addEventListener('click', handleMarkAllRead);
        document.getElementById('btn-notif-prev')?.addEventListener('click', () => loadNotifications(Math.max(1, state.notifications.page - 1)));
        document.getElementById('btn-notif-next')?.addEventListener('click', () => loadNotifications(state.notifications.page + 1));
        document.getElementById('form-dispatch-notification')?.addEventListener('submit', handleDispatchNotification);

        // Inspector events
        const toggleBar = document.getElementById('inspector-toggle-bar');
        toggleBar?.addEventListener('click', (e) => {
            if (e.target && e.target.id === 'btn-clear-inspector') {
                return;
            }
            toggleInspector();
        });
        toggleBar?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggleInspector();
            }
        });
        document.getElementById('btn-clear-inspector')?.addEventListener('click', (e) => {
            e.stopPropagation();
            state.inspector.history = [];
            state.inspector.selectedIndex = 0;
            renderInspector();
        });
    }

    function init() {
        switchTab(config.initialTab);
        initMvcBanner();
        bindEvents();
        renderInspector();

        try {
            const stored = window.sessionStorage.getItem(STORAGE_TOKEN_KEY);
            if (stored && stored.trim() !== '') {
                state.token = stored.trim();
                loadProfileAndBootstrap();
                return;
            }
        } catch {
            // sessionStorage unavailable
        }
        updateSessionUi(false);
    }

    init();
})();
