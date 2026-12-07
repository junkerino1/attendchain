# Frontend Guidelines & Mandatory Design Standards (React + Vite + TypeScript)

This repository contains the standalone frontend SPA for the TAR UMT Smart Attendance & Academic Analytics Portal.

## Environment & Commands
- Node: `v22+`
- Install: `npm install`
- Dev server: `npm run dev`
- Typecheck & Build: `npm run build`

## Architecture & Frameworks
- Single Page Application built on React 19, TypeScript, Vite, Tailwind CSS v4, Chart.js.
- Clean separation from backend. API service is in `src/services/api.ts` and connects to external backend via `VITE_API_BASE_URL`.

---

## ⚠️ MANDATORY AI DESIGN & MODIFICATION DIRECTIVE
**EVERY AI assistant or developer modifying this repository MUST strictly follow the design system standards defined in [`AI_DESIGN_STANDARDS.md`](./AI_DESIGN_STANDARDS.md) and [`docs/DESIGN.md`](./docs/DESIGN.md).**

### Core Rules for AI Modifications:
1. **Design System "The Register"**: Grounded in Apple HIG (`.agents/skills/apple-design/SKILL.md`). Technical, calm, typography-first academic register.
2. **Anti-AI-Slop**:
   - NO generic SaaS purple/indigo gradients or cartoon illustrations.
   - NO unstyled native `<select>` dropdowns (which render unreadable white text on white backgrounds on Windows in dark mode). Always use `<PopUpSelect>` or `<SelectField>`.
   - NO multi-tab mega-dashboards stacked into one page. Split features across single-purpose routes under `/admin`, `/tutor`, `/student`, `/parent`, `/analytics`.
   - NO text under `12px`.
3. **Semantic Colors**: One colour, one meaning. TAR UMT Crimson (`--attention`) is reserved strictly for absences, debarment (<80%), and danger. Primary actions use `--ink`.
4. **Typography**: `IBM Plex Sans Variable` for body/headings, `IBM Plex Mono` for numbers/codes/hashes with `tabular-nums`.
5. **Component Reuse**: Use `<Card>`, `<Button>`, `<Badge>`, `<StatCard>`, `<RegisterStrip>`, `<PopUpSelect>`, `<Field>`, `<Modal>`, `<Page>`, `<AppLayout>`.
6. **State & LocalStorage Safety**:
   - Auth user state is saved under `tarumt_auth_user` (NEVER use `tarumt_session` as it collides with `StorageStore.session`).
   - Validate array/object structures before rendering to prevent undefined runtime crashes.
7. **Verification**: Always run `npm run build` (`tsc -b && vite build`) and verify 0 errors before presenting changes.
