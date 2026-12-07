# Design System — "The Register"

Grounded in [`apple-design`](../.agents/skills/apple-design/SKILL.md) (`dickwu/apple-design-skill`, 123 Apple Human Interface Guidelines pages).

## 1. Thesis & Signature Element

- **Subject**: University attendance and academic standing register for TAR UMT Faculty of Computing & Information Technology (`BMIT3173 Integrative Programming`).
- **Single job per screen & full-width alignment**: Each route answers one question or performs one task, aligned flush-left across the full available page width on desktop without centered narrow column squeezing.
- **Adaptive desktop & mobile navigation (`sidebars.md`, `tab-bars.md`, `sheets.md`)**: Desktop uses a persistent left sidebar with inline page sub-navigation; compact mobile viewports use a thumb-reachable bottom tab bar with a **More** bottom sheet, 44px+ touch controls, `16px` mobile inputs to avoid iOS zoom, bottom-sheet pickers/modals, day-filtered timetable agendas, and stacked mobile cards in place of wide tables.
- **Signature element (`<RegisterStrip />`)**: A 14-cell horizontal attendance register strip (one cell per teaching week, read left-to-right like a paper attendance register). Shape carries meaning alongside colour (`accessibility.md`):
  - **Present**: solid ink cell
  - **Late**: half-filled amber cell
  - **Absent**: hollow crimson outline
  - **Upcoming**: dashed outline

## 2. Typography (`typography.md`)

- **Body & Display**: `IBM Plex Sans Variable` — technical, institutional, unambiguous character shapes (`I`, `l`, `1`), no Ultralight/Thin/Light weights (`typography.md`: *"prefer Regular, Medium, Semibold, or Bold font weights"*).
- **Codes, IDs, Timestamps, Hashes**: `IBM Plex Mono` (`400`, `500`) with `tabular-nums`.
- **Floor**: Minimum text size is `12px` (`0.75rem`); all 118 previous instances of `text-[10px]` and `text-[11px]` were removed.

## 3. Semantic Colour Tokens & Contrast (`color.md`, `dark-mode.md`)

One colour means one thing: TAR UMT Crimson (`--attention`) is reserved strictly for absences, <80% debarment risk, and urgent actions — never for neutral tab highlights or decorative pills. Primary actions use `--ink`.

| Token | Light | Contrast on `#FFFFFF` / `#F4F5F7` | Dark | Contrast on `#18191C` / `#0F1012` |
| --- | --- | --- | --- | --- |
| `--ink` | `#17181C` | **17.74:1** / **16.26:1** | `#F2F2F3` | **15.71:1** / **17.02:1** |
| `--ink-2` | `#555862` | **7.10:1** / **6.51:1** | `#A7A9B1` | **7.49:1** / **8.12:1** |
| `--ink-3` | `#6B6E78` | **5.09:1** / **4.66:1** | `#8C8F98` | **5.44:1** / **5.89:1** |
| `--attention` | `#C41230` | **6.04:1** / **5.54:1** | `#FF6B7E` | **6.41:1** / **6.94:1** |
| `--present` | `#1A7A39` | **5.40:1** / **4.95:1** | `#5ACB86` | **8.64:1** / **9.36:1** |
| `--late` | `#8F5600` | **6.00:1** / **5.50:1** | `#EDB04A` | **9.13:1** / **9.89:1** |

## 4. Google OAuth Integration (`managing-accounts.md`)

- Route: `/login` ([`LoginPage.tsx`](../src/pages/auth/LoginPage.tsx))
- Environment variables (`.env`):
  - `VITE_GOOGLE_CLIENT_ID`: Google Cloud OAuth 2.0 Web Client ID
  - `VITE_API_BASE_URL`: Backend API base URL
- Both sign-in methods read the Laravel response envelope. The portal stores the returned bearer token and expiry and derives an avatar from the account name.
- The Vite development server offers local account sign-in alongside Google. Production builds use Google sign-in.
