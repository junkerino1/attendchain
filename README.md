# TAR UMT — Smart Attendance & Academic Analytics Portal

[![React 19](https://img.shields.io/badge/React-19.1.0-61DAFB?style=flat-square&logo=react&logoColor=black)](https://react.dev/)
[![Ant Design](https://img.shields.io/badge/Ant_Design-6-1677FF?style=flat-square&logo=antdesign&logoColor=white)](https://ant.design/)
[![TypeScript](https://img.shields.io/badge/TypeScript-5.9.3-3178C6?style=flat-square&logo=typescript&logoColor=white)](https://www.typescriptlang.org/)
[![Vite](https://img.shields.io/badge/Vite-6.4.5-646CFF?style=flat-square&logo=vite&logoColor=white)](https://vitejs.dev/)
[![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4.1.18-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![License](https://img.shields.io/badge/License-Academic%20Use-grey?style=flat-square)](#license)

> **Course**: BMIT3173 Integrative Programming  
> **Institution**: Tunku Abdul Rahman University of Management and Technology (TAR UMT)  
> **Faculty**: Faculty of Computing and Information Technology (FOCS)

---

## Connect to AttendChain

Set `VITE_API_BASE_URL` to your Laravel API and run `npm run dev`. Sign in and open **Actions** for the operational tasks available to that account (API endpoints, system metadata, and Swagger UI are kept out of the user interface for system privacy). For developers, the integration guide and Swagger UI cover both projects. [Integration guide](../attendchain-v1/docs/portal-integration.md) · [Swagger UI](http://127.0.0.1:8000/swagger)

The feature overview below also describes legacy demo screens. Live Module 2 attendance uses phone-only camera scanning of rolling JWT QR codes, optional browser location, staff flag inspection, and tutor corrections and cancellations. See the [Module 2 integration guide](docs/MODULE2_INTEGRATION_GUIDE.md) for the exact Laravel contract and rollout checklist.

For physical-phone testing, serve both frontend and API over HTTPS and allow the exact frontend origin in Laravel's `ATTENDCHAIN_CORS_ALLOWED_ORIGINS`. Configure the QR signing secret and run the additive migration in the backend; signing secrets must never be exposed through Vite variables. Run `npm run test:m2` for the local attendance regression suite and `npm run build` for type checking and the production bundle. Physical camera/GPS behavior, server-side flags, and peer flag recomputation require the live backend checks in the guide.

## 🏛️ Executive Summary

The **TAR UMT Smart Attendance & Academic Analytics Portal** is a production-grade, client-side Single Page Application (SPA) designed to modernize student attendance tracking, academic compliance verification, and institutional reporting across university faculties.

Grounded in **TAR UMT Senate Rule 4.2** (enforcing a mandatory 80% attendance floor for final examination eligibility), the platform provides role-tailored workspaces for **Students**, **Lecturers & Tutors**, **Faculty Administrators**, and **Parents & Guardians**, backed by verifiable audit trails, dynamic time-token QR check-ins, and cryptographic ledger verification.

---

## 🌐 Static Web Deployment

The frontend builds into a standalone static SPA bundle (`dist/`) ready for deployment on any static web server (Nginx, Apache/cPanel, IIS, Caddy, Cloudflare Pages, etc.) with SPA fallback routing to `/index.html`.

---

## 🎨 UI/UX Philosophy: "The Register" (Apple HIG Grounded)

The interface follows a bespoke design language titled **"The Register"**, rooted in Apple's Human Interface Guidelines (`.agents/skills/apple-design/`) and tailored for an academic institutional environment:

* **Typography-First Clarity**: Set in `IBM Plex Sans` for clear editorial legibility, paired with `IBM Plex Mono` (with tabular numbers `tabular-nums`) for academic course codes, attendance percentages, timestamps, and cryptographic hashes.
* **Semantic Colour System**: One colour, one clear meaning:
  * `--attention` (TAR UMT Crimson `#c8102e`): Reserved exclusively for absences, debarment warnings (<80%), and critical destructive alerts.
  * `--present` (Forest Green `#1e7e34`): Confirmed attendance and approved leaves.
  * `--late` (Amber `#d97706`): Late check-in records.
  * `--ink`: Primary actions, headings, and neutral structural controls.
* **Hand-Drawn Architectural Canvas**: Authentic hand-drawn fountain pen architectural line art (`threerocks/hand-drawn-styles`) blended seamlessly with `--canvas` via multiply / inverted screen blend modes for an elegant, non-generic university presence.
* **Anti-AI-Slop Standard**: No generic purple/indigo marketing gradients, no cartoonish illustrations, no unstyled native dropdowns that break in Windows dark mode, and no multi-tab mega-dashboards crammed into single pages.

---

## 📦 Key Portal Capabilities by Role

### 1. 🎓 Student Portal (`/student`)
* **14-Week Attendance Register Strip**: Visual week-by-week session blocks (Present, Late, Absent, Upcoming) with immediate percentage calculation.
* **Senate Rule 4.2 Compliance Guard**: Live warning thresholds calculating exactly how many classes a student can still afford to miss before facing debarment.
* **Dynamic QR Check-In (`/student/attendance`)**: Token-based classroom attendance scanner with simulated Setapak campus geo-fencing radius verification.
* **Academic Leave Quota Management (`/student/leave`)**: Digital submission workflow for Medical Certificates (MC), Compassionate Leave, and Varsity Sports Representation with evidence upload.
* **Student Timetable Matrix (`/student/timetable`)**: Weekly course schedule organized by lecture halls, tutorial rooms, and computer laboratories.
* **Parent Link Pairing (`/student/parent-link`)**: Secure 6-character pairing code generator allowing parents to link their portal view to their child's academic record.
* **Attendance Analytics (`/student/analytics`)**: Historical trends and breakdown by lecture vs. practical hours.

### 2. 👨‍🏫 Lecturer / Tutor Station (`/tutor`)
* **Live Attendance Session Launcher (`/tutor/attendance`)**: One-click session initiation with real-time turn-up counter and student roster.
* **30-Second Rolling Dynamic QR Code**: Projected full-screen in lecture theaters to eliminate proxy attendance and credential sharing.
* **Manual Attendance Override**: Ability to mark students present/late/excused with mandatory audit justification notes.
* **Class Replacement Application (`/tutor/replacement`)**: Formal replacement slot scheduling submitted directly to Faculty Admin for room conflict validation.
* **Teaching Timetable (`/tutor/timetable`)**: Complete weekly instructional schedule across assigned cohorts.
* **Course Cohort Trends (`/tutor/analytics`)**: 10-week turn-up trajectory graphs identifying low-engagement weeks.

### 3. 🏢 Faculty Admin Command Center (`/admin`)
* **Institutional Overview KPI Dashboard**: Aggregated turn-up rate, monitored cohort count, active debarment risks, and open approval requests.
* **Course & Venue Directory (`/admin/courses`)**: Curriculum registry mapping courses to lead lecturers, lab rooms, and credit hours.
* **Timetable Generator & Inspector (`/admin/timetable`)**: Monday–Saturday master scheduling grid with room allocation filters.
* **Multi-Dimensional Attendance Audits (`/admin/attendance/report`)**: Cohort-wide and subject-wide attendance matrices exportable for Senate examination meetings.
* **Approval Queue (`/admin/leaves`)**: Centralized processing queue for student medical leaves and lecturer replacement schedules.
* **Polygon PoS Cryptographic Ledger (`/admin/audit`)**: Blockchain-anchored verifiable audit trail inspecting hash receipts, block numbers, gas fees, and immutable attendance records.

### 4. 👨‍👩‍👧 Parent & Guardian Portal (`/parent`)
* **Child Academic Attendance Monitor**: Real-time attendance gauge linked via verified student pairing token.
* **Urgent Debarment Warning Banner**: Automatic high-priority crimson alert triggered whenever cumulative attendance falls below 80%.
* **Direct Lecturer Communication**: Instant inquiry dispatch simulating automated institutional email notifications to course tutors.

### 5. 🛠️ Global Cross-Cutting Features
* **Role Persona Switcher**: Instant switching between Admin, Tutor, Student, and Parent accounts without re-login during presentations and testing.
* **Raycast-Style Command Palette (`⌘K` / `Ctrl+K`)**: Keyboard-driven spotlight launcher for instant jump-navigation to any page or tool.
* **Theme Engine**: System-aware light and dark modes with persisted preference.
* **Notifications Center (`/notifications`)**: Real-time alerts filtered by Category (Academic, Attendance, Security, System).

---

## 🛠️ Technology Stack

| Layer | Technologies |
| :--- | :--- |
| **Framework** | [React 19.1.0](https://react.dev/) + [TypeScript 5.9.3](https://www.typescriptlang.org/) |
| **Bundler & Tooling** | [Vite 6.4.5](https://vitejs.dev/) with Fast Refresh (`@vitejs/plugin-react`) |
| **Styling & Design** | [Tailwind CSS v4.1.18](https://tailwindcss.com/) + CSS Custom Variables Design Tokens |
| **Data Visualization** | [Chart.js 4.5.1](https://www.chartjs.org/) + `react-chartjs-2 5.3.1` |
| **Iconography** | [Lucide React](https://lucide.dev/) (Apple SF Symbols style rendering) |
| **Typography** | `@fontsource/ibm-plex-sans`, `@fontsource/ibm-plex-mono` |
| **Routing** | [React Router v7.13.0](https://reactrouter.com/) |
| **UI Library** | [Ant Design](https://ant.design/) (Light White Admin Panel) + [Tailwind CSS v4](https://tailwindcss.com/) |
| **Hosting** | Any static web server (Nginx, Apache, IIS, Caddy) with SPA `/index.html` fallback |
| **Authentication** | Google Identity Services (OAuth 2.0 staged) + Demo Persona Workspace Engine |

---

## 📂 Repository Directory Structure

```text
IP-frontend/
├── .agents/                    # AI Design & Hand-Drawn style guidelines
│   └── skills/
│       ├── apple-design/       # Apple Human Interface Guidelines reviewer
│       └── hand-drawn-styles/  # Hand-drawn line art recipe engine
├── docs/                       # Architecture and UI design system documentation
│   └── DESIGN.md               # "The Register" formal design specification
├── public/                     # Static production assets
│   ├── favicon.svg             # Institutional TAR UMT compass mark
│   └── university-sketch.jpg   # Hand-drawn campus architectural line art
├── src/
│   ├── components/             # Reusable component library
│   │   ├── common/             # Button, Badge, Card, StatCard, PopUpSelect, Field, Modal
│   │   └── layout/             # AppLayout, Page, Sidebar, Header, Breadcrumbs, RoleSwitcher
│   ├── config/                 # Navigation definitions, route mappings, role constants
│   ├── context/                # React Contexts (AuthContext, RoleContext, ThemeContext)
│   ├── data/                   # Comprehensive institutional mock data engine
│   ├── pages/                  # Page routes grouped by functional domain
│   │   ├── admin/              # Admin dashboard, courses, timetable, leaves, audit
│   │   ├── analytics/          # Cross-faculty analytics dashboard
│   │   ├── auth/               # Welcome & Sign-In page with Google OAuth
│   │   ├── notifications/      # Filterable notification inbox
│   │   ├── parent/             # Guardian child monitoring dashboard
│   │   ├── student/            # Student dashboard, QR check-in, leaves, timetable, parent link
│   │   └── tutor/              # Tutor dashboard, attendance projector, replacements, timetable
│   ├── services/               # Clean API service layer (dual mock / REST backend support)
│   ├── types/                  # Strict TypeScript definitions & interfaces
│   ├── App.tsx                 # Root application routing configuration
│   ├── index.css               # Design system tokens, light/dark themes, typography rules
│   └── main.tsx                # Application bootstrap entry point
├── .env.example                # Template for environment configuration
├── package.json                # NPM dependencies and script definitions
├── tsconfig.json               # Strict TypeScript compiler options
└── vite.config.ts              # Vite production bundler configuration
```

---

## 🚀 Getting Started

### Prerequisites
* **Node.js**: `v20.0.0` or higher (Recommended: `v22 LTS`)
* **Package Manager**: `npm` (`v10+`)

### 1. Clone the Repository
```bash
git clone https://github.com/ChunJIA614/IP-frontend.git
cd IP-frontend
```

### 2. Install Dependencies
```bash
npm install
```

### 3. Configure Environment Variables
Create a `.env` file in the project root (or copy from `.env.example`):
```bash
cp .env.example .env
```

| Variable | Description | Default / Example |
| :--- | :--- | :--- |
| `VITE_API_BASE_URL` | Base URL for the external REST API backend. Leave empty to use the built-in mock engine. | `http://localhost:8000/api` |
| `VITE_GOOGLE_CLIENT_ID` | Google OAuth 2.0 Web Client ID for Google Workspace sign-in. | `YOUR_CLIENT_ID.apps.googleusercontent.com` |

> 💡 **Dual-Mode Operation**: When `VITE_API_BASE_URL` is empty, the application runs entirely in client-side interactive mock mode with automatic `localStorage` persistence, making it ideal for offline testing, code reviews, and live demos.

### 4. Start Development Server
```bash
npm run dev
```
Open [http://localhost:3000](http://localhost:3000) in your browser.

---

## 🏗️ Production Build & Verification

To verify TypeScript types and generate the optimized production bundle:

```bash
npm run build
```

This executes:
1. `tsc -b`: Strict multi-project TypeScript typechecking across all components and pages.
2. `vite build`: Asset optimization, tree-shaking, CSS minification, and bundling into `dist/`.

To preview the built production bundle locally:
```bash
npm run preview
```

---

## 🚀 Static Web Server Deployment

Build the production static assets and upload the **contents of `dist/`** to your web server root (`public_html/`, `/var/www/html/`, etc.):

```bash
# 1. Install dependencies
npm install

# 2. Build the static bundle into dist/
npm run build
```

Configure your web server to rewrite non-file requests to `/index.html` so React Router client-side routes work on page refresh (e.g., `try_files $uri $uri/ /index.html;` in Nginx, or `.htaccess` rewrite rules in Apache).

---

## ⚖️ Academic Regulations Enforced

### TAR UMT Senate Rule 4.2
> *"A student shall be required to attend not less than 80% of the scheduled classes (lectures, tutorials, and practicals) of each course. A student whose attendance is less than 80% without acceptable reasons shall be barred from the semester examination in the course concerned."*

This portal directly codifies this rule:
1. Calculates exact thresholds per subject dynamically.
2. Triggers amber and crimson visual indicators as attendance approaches or breaches the 80% floor.
3. Automatically generates barred lists for Faculty Administration inspection prior to final examination hall entry ticket generation.

---

## 👥 Contributors

* **Faculty of Computing and Information Technology (FOCS)**
* **Tunku Abdul Rahman University of Management and Technology (TAR UMT)**
* Integrative Programming (BMIT3173) Project Team
