# TAR UMT Academic Portal — AI Design & Modification Standards

> **MANDATORY SYSTEM DIRECTIVE FOR ALL AI AGENTS & CONTRIBUTORS**  
> Every modification to this codebase by any AI assistant (Antigravity, Cursor, Claude Code, GitHub Copilot, Codex, etc.) or human developer **MUST** strictly adhere to the standards defined in this document. Do not diverge, improvise generic UI templates, or introduce unvetted styling libraries.

---

## 1. Design System Rationale: "The Register"

This portal's design system, **"The Register"**, is grounded in Apple Human Interface Guidelines ([`.agents/skills/apple-design/SKILL.md`](.agents/skills/apple-design/SKILL.md)) and institutional typography. It reflects the gravity and precision of university academic governance, attendance tracking, and examination eligibility under **TAR UMT Senate Rule 4.2**.

### 🚫 Strictly Forbidden (Anti-AI-Slop Rules)
* **NO generic SaaS gradients**: Never use purple/indigo/violet gradients, pastel bubble tags, or decorative blur blobs that look like a generic crypto or SaaS template.
* **NO unstyled native `<select>` dropdowns**: Never render `<select>` without styling. On Windows/Linux, native `<select>` produces unreadable white text on white backgrounds in dark mode. Always use `<PopUpSelect>` or `<SelectField>`.
* **NO monolithic mega-dashboards**: Never stack tabs upon tabs or cram 10 unrelated tables into one page. Each route must have a single job (`single-purpose-routes`).
* **NO text under 12px**: Minimum text size is strictly `12px` (`0.75rem`). Never introduce `text-[10px]` or unreadable micro-labels.
* **NO arbitrary colors**: Every color must map to an institutional semantic CSS token.

---

## 2. Semantic Color Tokens & Contrast Ratios

Colors have **one meaning and one meaning only**. Never use crimson for neutral pills or tabs; crimson is strictly reserved for absences, debarment warnings, and destructive actions.

All text tokens are verified to exceed **WCAG AA (≥ 4.5:1)** contrast against both surface and canvas:

| Token | Light Theme | Contrast | Dark Theme | Contrast | Strict Usage |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `--canvas` | `#F4F5F7` | — | `#0F1012` | — | Page background |
| `--surface` | `#FFFFFF` | — | `#18191C` | — | Elevated cards, dialogs, dropdowns |
| `--surface-2` | `#F7F8FA` | — | `#1F2024` | — | Secondary surfaces, inset controls |
| `--surface-3` | `#FFFFFF` | — | `#2A2C33` | — | Active segmented items in dark mode |
| `--line` | `rgba(23,24,28,0.10)` | — | `rgba(242,242,243,0.10)` | — | Hairline card & table borders |
| `--line-strong`| `rgba(23,24,28,0.18)` | — | `rgba(242,242,243,0.20)` | — | Input control borders, dividers |
| `--ink` | `#17181C` | **17.7:1** | `#F2F2F3` | **15.7:1** | Headings, primary body, primary buttons |
| `--ink-2` | `#555862` | **7.1:1** | `#A7A9B1` | **7.5:1** | Secondary body, metadata, table sub-text |
| `--ink-3` | `#6B6E78` | **5.1:1** | `#8C8F98` | **5.4:1** | Muted captions, icons, subtle labels |
| `--attention` | `#C41230` | **6.0:1** | `#FF6B7E` | **6.4:1** | **TAR UMT Crimson**: <80% debarment risk, absent, danger |
| `--present` | `#1A7A39` | **5.4:1** | `#5ACB86` | **8.6:1** | Verified present, approved leave, good standing |
| `--late` | `#8F5600` | **6.0:1** | `#EDB04A` | **9.1:1** | Late arrivals, pending approvals |
| `--focus` | `#2459D6` | **6.1:1** | `#7AA2FF` | **7.8:1** | Keyboard navigation rings |

---

## 3. Typography Standards

* **Primary Body & Display**: `IBM Plex Sans Variable` (`font-sans`).
  * Use standard scale classes: `.t-display` (28-36px), `.t-title` (20px), `.t-headline` (15px), `.t-body` (14px), `.t-callout` (13px), `.t-caption` (12px).
  * Do **not** use thin/ultralight weights. Prefer `font-normal (400)`, `font-medium (500)`, `font-semibold (600)`.
* **Technical Data**: `IBM Plex Mono` (`font-mono`).
  * Mandatory for: Course codes (`BMIT3173`), student IDs (`23WMD03918`), time slots (`14:00 - 17:00`), percentages (`94.2%`), cryptographic hashes, and QR tokens.
  * Always pair with `tabular-nums` for columns and numerical figures.

---

## 4. UI Controls & Component Conventions

When authoring or modifying UI, you **MUST** use the approved design system components:

| Component | Path | Guidelines |
| :--- | :--- | :--- |
| `<Card>` | `src/components/common/Card.tsx` | Standard container with `title`, `subtitle`, `actions`, `footer`, and optional `padding="p-0"` for tables. |
| `<Button>` | `src/components/common/Button.tsx` | Variants: `primary` (ink filled), `secondary` (subtle fill), `ghost`, `danger` (crimson), `outline`. Supports `href` prop for navigation. |
| `<Badge>` | `src/components/common/Badge.tsx` | Variants: `success`, `warning`, `danger`, `neutral`, `outline`. |
| `<StatCard>` | `src/components/common/StatCard.tsx` | Top-of-page KPI cards with `label`, `value`, `change`, `trend`, `hint`, and optional children (e.g. `<RegisterStrip>`). |
| `<RegisterStrip>` | `src/components/common/RegisterStrip.tsx` | The signature 14-cell horizontal attendance register strip. Never replace this with a generic progress bar! |
| `<PopUpSelect>` | `src/components/common/PopUpSelect.tsx` | Apple HIG pop-up button with checkmarks and keyboard navigation. **Mandatory** for dropdown menus. |
| `<Field>` | `src/components/common/Field.tsx` | Form controls (`TextField`, `SelectField`, `TextArea`, `FormActions`). |
| `<Modal>` | `src/components/common/Modal.tsx` | Dialogs with backdrop blur, keyboard `Escape` handler, and focus management. |
| `<Page>` | `src/components/layout/Page.tsx` | Root shell for all pages; handles page titles, breadcrumbs, sub-navigation tabs, and width constraints (`narrow`, `default`, `wide`). |
| `<AppLayout>` | `src/components/layout/AppLayout.tsx` | Portal shell containing `<Sidebar>` and `<Header>`. |

---

## 5. Segmented Controls & Dark Mode Rules

* **Segmented Tabs**: Always use `.segmented-bar` with `.segmented-item` and `.segmented-item-active` (defined in `src/index.css`) for inline filter bars, period selectors, and sub-navigation.
* **Chart.js Visualizations**: Any chart added must read `isDark` from `useTheme()` in `src/context/ThemeContext.tsx`. Use `#f2f2f3` for primary lines, `rgba(242, 242, 243, 0.08)` for gridlines, and `#a7a9b1` for axis labels in dark mode. Never hardcode `#17181c` lines on dark backgrounds.
* **Backgrounds & Layering**:
  * Use semantic tokens `bg-canvas`, `bg-surface`, `bg-surface-2`.
  * For layered visual depth on welcome/landing screens, use subtle SVG coordinate grids with masked edges, ambient radial illumination, and `backdrop-blur-md` surfaces.

---

## 6. Information Architecture & Single-Purpose Routes

Every feature must exist at a dedicated URL path with deep linkability. Avoid tab state buried inside component local state.

### Routing Table
* **Auth**: `/login`
* **Admin**:
  * Overview: `/admin`
  * Risk: `/admin/risk`
  * Approvals: `/admin/approvals`, `/admin/approvals/replacements`
  * Courses: `/admin/courses`, `/admin/courses/new`, `/admin/courses/venues`
  * Timetable: `/admin/timetable`, `/admin/timetable/new`
  * Attendance: `/admin/attendance`, `/admin/attendance/classes`, `/admin/attendance/tutors`
  * Records: `/admin/ledger`, `/admin/ledger/:id`
* **Tutor**:
  * Overview: `/tutor`
  * Class Session: `/tutor/session`, `/tutor/session/roster`
  * Schedule: `/tutor/timetable`
  * Replacements: `/tutor/replacements`, `/tutor/replacements/new`
  * Analytics: `/tutor/analytics`, `/tutor/analytics/at-risk`
* **Student**:
  * Overview: `/student`
  * Check-in: `/student/check-in`
  * Attendance: `/student/attendance`, `/student/attendance/trends`, `/student/attendance/receipts`
  * Timetable: `/student/timetable`
  * Leave: `/student/leave`, `/student/leave/new`
  * Parent Link: `/student/parent`, `/student/parent/invite`
* **Parent**:
  * Overview: `/parent`
  * Attendance: `/parent/attendance`
  * Alerts: `/parent/alerts`
  * Contact: `/parent/contact`
* **Shared**:
  * Analytics: `/analytics`, `/analytics/departments`, `/analytics/time-bands`, `/analytics/watchlist`
  * Notifications: `/notifications`

---

## 7. Service Layer & State Persistence (`src/services/api.ts`)

1. **Storage Keys**:
   * Auth session is saved under `localStorage.getItem('tarumt_auth_user')`.
   * **NEVER** use `'tarumt_session'` for auth user state, as it collides with `StorageStore.session` (`AttendanceSession`).
2. **Defensive Validation**:
   * Every accessor in `StorageStore` must validate array or object structures against initial seed data from `src/data/mockData.ts` to prevent runtime `undefined` mapping crashes.
3. **Backend Connection**:
   * All API requests must route through `api` in `src/services/api.ts`.
   * The app supports standalone mock simulation AND live connection when `VITE_API_BASE_URL` is configured.

---

## 8. Verification Protocol

Before completing any task or change, every AI agent **MUST** run:
```bash
npm run build
```
The command runs `tsc -b && vite build`. Zero TypeScript errors and zero bundle build failures are required before presenting changes to the user.
