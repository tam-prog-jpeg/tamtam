# ZPPSU-IPO Management Portal — Design System (`v5.3`)

- **Surface Profile (Step 1):** Multi-surface institutional system:
  - **Public Website (`v4.0`–`v4.2`):** Hybrid **Public Institutional Landing (`§B1`)** + **Editorial Gazette / Docs Archive (`§B6`)** (`index.php`, `about.php`, `services.php`, `announcements.php`, `announcement.php`, styled exclusively via `assets/css/public.css` + `assets/js/public.js`).
  - **Authentication Portals (`v4.3`–`v4.4`):** Split institutional sign-in (`login.php`) & centered multi-step OTP registration (`register.php`, scoped in `assets/css/auth.css`).
  - **Authenticated Portal (`v3.2`–`v4.5`):** Hybrid **Dashboard / Admin (`§B2`)** + **Content / Editorial Dossier (`§B6`)** in plain PHP + MySQL + Chart.js 4 + CSS custom properties.
- **Design Concept (Step 2.7):** *An institutional patent file-wrapper paired with a warm frosted-terracotta navigation rail — action-first applications tables on every dashboard, dedicated executive analytics sheets, and `66ch` editorial reading dossiers with live scroll-spy orientation.*
- **References Adapted (Step 2.6):**
  - `maydin.co` reference UI — warm neutral paper canvas (`#F7F7F5`), pill breadcrumbs, recessed segmented status tabs, whisper-quiet dot status pills, and table-first workspace density.
  - **GOV.UK Design System Summary Lists & Cards** — semantic `<dl>/<dt>/<dd>` metadata lists and grouped summary sheets for caseworker scannability.
  - **IBM Carbon / Stripe / Linear Legal Dossier Patterns** — 2-column split reader (`minmax(0, 1fr) 268px`), sticky wayfinding rail with live `IntersectionObserver` scroll-spy, tabular monospace tracking IDs, and `66ch` golden prose reading measure (`15px`, `line-height: 1.72`).

---

## 1. Color Proportion Rule (90 / 7 / 3)

| Share | Role | Hex / Token | Usage |
| :--- | :--- | :--- | :--- |
| **~90%** | Warm Paper Canvas & Surfaces | `#F7F7F5` (`--color-bg`), `#FFFFFF` (`--color-surface`), `#F9F9F8` (`--color-surface-subtle`), `#EFEFED` (`--color-surface-muted`), `#E7E8E5` (`--color-border`) | Page canvas, cards, table headers, recessed segmented tracks, neutral pills |
| **~7%** | Restrained ZPPSU Green | `#105430` (`--color-primary-600`), `#0A3820` (`--color-primary-900`), `#2E6F50` (`--color-primary-500`), `#F2F6F3` (`--color-primary-50`) | Primary CTA button (max 1 focal button per view), active nav icon, active segmented count pill, active pagination square, primary chart series |
| **~3%** | Warm Terracotta Orange (Seal & Glass Rail Accent) | `#B84718` (`--color-accent-600`), `#D9622B` (`--color-accent-500`), `#FDF5F1` (`--color-accent-50`) | Transparent orange frosted glass sidebar tint, unread notification dot, active filter count badge, `Clear all` link, `Needs Revision` status dot, secondary trend line & chart hover |

### Transparent Orange Frosted Glass Sidebar (Explicit Brief Override)
- **Light Mode (Admin persistent rail):** `linear-gradient(180deg, rgba(217, 98, 43, 0.13) 0%, rgba(217, 98, 43, 0.07) 48%, rgba(255, 248, 243, 0.78) 100%)` with `backdrop-filter: blur(18px) saturate(145%)`, border `rgba(184, 71, 24, 0.18)`, specular inner highlight, frosted active pill `rgba(255, 255, 255, 0.88)`.
- **Dark Mode (Admin persistent rail):** `linear-gradient(180deg, rgba(217, 98, 43, 0.18) 0%, rgba(184, 71, 24, 0.10) 48%, rgba(22, 20, 19, 0.88) 100%)` with `backdrop-filter: blur(18px) saturate(135%)`, border `rgba(232, 131, 84, 0.22)`, smoked active pill `rgba(255, 255, 255, 0.11)`.
- **Tactile Orange Three-Bar Hamburger Menu (`v3.6`):** Unified `.sidebar-toggle.is-hamburger-trigger` in `includes/topbar.php` renders three bold, pill-rounded horizontal orange SVG bars paired with a visible `Menu` label (switches to `Close` and morphs into crossed `×` bars when open; hides text `≤ 560px` into a `44×44` icon button). Framed as an unmistakable clickable control (`border: 1.5px solid rgba(201, 88, 12, 0.44)`, `#FFFFFF` → `#FFF5EC` gradient surface, subtle bottom shadow, hover `-1px` lift, active press `scale(0.96)`). Bars `#C9580C` (`4.00:1`) / hover `#A84507` (`5.13:1`), label `#8F3B08` (`6.98:1` AA) light; dark `#F3923F` (`7.44:1`) / label `#F7B780` (`9.97:1` AAA).
- **Topbar University Wordmark & Streamlined Sidebar (`v3.6`):** Replaced the topbar global pill search bar (`#globalTopbarSearch`) with the centered institutional wordmark (`.topbar-univ-banner`: circular seal + `ZAMBOANGA PENINSULA POLYTECHNIC STATE UNIVERSITY` / `Intellectual Property Office`, `#105430` light `8.39:1` AAA / `#EFEFED` dark `16.20:1` AAA; `/` keyboard shortcut now targets the active page's table search input). Removed duplicate `Notifications` links from `includes/sidebar.php` across all roles—notifications remain accessible via the topbar bell popover (`#notifBellBtn`).
- **No Approval Rate Meter:** Removed from `includes/sidebar.php` footer across all 3 roles to keep navigation minimal and focused.

### Dark Mode (`[data-theme="dark"]`)
Cohesive warm dark graphite surfaces (no cold blue-slate or neon green tint):
- Canvas: `#111312` | Card: `#181B19` | Subtle: `#1D211F` | Muted pill: `#222724` | Border: `#262B28`
- Ink: `#EFEFED` (primary), `#989E9A` (muted), `#7B827D` (subtle)
- Brand accents: `#5BB983` (sage green text/icon), `#1D7346` (solid green button), `#E88354` (muted terracotta)

### Verified WCAG AA / AAA Contrast Matrix (Computed via sRGB Linearization)

| Foreground | Background | Ratio | Status |
| :--- | :--- | :--- | :--- |
| `#161816` | `#FFFFFF` | **17.85:1** | AAA |
| `#161816` | `#F7F7F5` | **16.64:1** | AAA |
| `#5A605C` | `#FFFFFF` | **6.44:1** | AA |
| `#FFFFFF` | `#105430` | **9.00:1** | AAA |
| `#FFFFFF` | `#B84718` | **5.31:1** | AA |
| `#161816` | Light orange glass top (`#F3E4DB`) | **14.39:1** | AAA |
| `#4A3E38` (nav ink) | Light orange glass top (`#F3E4DB`) | **8.31:1** | AAA |
| `#66544A` (nav section label) | Light orange glass top (`#F3E4DB`) | **5.77:1** | AA |
| `#105430` (active icon) | Frosted white active pill | **8.80:1** | AAA |
| `#933812` (attention pill) | Frosted white active pill | **7.29:1** | AAA |
| `#F2EFEA` | Dark orange glass top (`#352117`) | **13.26:1** | AAA |
| `#C7BCB5` (nav ink) | Dark orange glass top (`#352117`) | **8.17:1** | AAA |
| `#B5A499` (nav section label) | Dark orange glass top (`#352117`) | **6.32:1** | AA |
| `#66C48D` (active icon) | Dark orange glass top (`#352117`) | **7.13:1** | AAA |
| `#EFEFED` | `#111312` (dark canvas) | **16.20:1** | AAA |
| `#989E9A` | `#181B19` (dark card) | **6.36:1** | AA |
| `#161816` (dossier title / heading) | `#ECEEEB` (light gray highlight) | **15.30:1** | AAA |
| `#5A605C` (dossier muted label) | `#ECEEEB` (light gray highlight) | **5.52:1** | AA |
| `#161816` (dossier `thead th`) | `#E6E8E4` (light table header) | **14.47:1** | AAA |
| `#5A605C` (dossier `th` / `caption`) | `#E6E8E4` / `#E4E7E2` | **5.22:1 / 5.16:1** | AA |
| `#F2F4F2` (dark dossier title) | `#232825` (dark gray highlight) | **13.55:1** | AAA |
| `#989E9A` (dark dossier muted) | `#222724` (dark section bar) | **5.56:1** | AA |
| `#F2F4F2` (dark `thead th`) | `#252A27` (dark table header) | **13.20:1** | AAA |
| `#989E9A` (dark `th` muted) | `#252A27` (dark table header) | **5.35:1** | AA |
| `#5BB983` (dark section chip) | `#181B19` (dark card) | **7.20:1** | AAA |
| `#4A3E38` (light drawer nav ink) | Overlay glass `rgba(248,229,217,0.91)` over white / dark text | **8.60:1 / 7.06:1** | AAA |
| `#66544A` (light drawer label) | Overlay glass `rgba(248,229,217,0.91)` over white | **5.98:1** | AA |
| `#C7BCB5` (dark drawer nav ink) | Overlay glass `rgba(46,28,20,0.93)` over dark / light text | **8.84:1 / 7.26:1** | AAA |
| `#105430` (wizard step pill) | `#E6EFE9` (soft sage pill) | **7.67:1** | AAA |
| `#9E3A17` (wizard inline error) | `#FFFFFF` (modal body) | **6.84:1** | AA |
| `#6B2A0F` (dismiss guard text) | `#FDF5F1` (warm tint bar) | **9.94:1** | AAA |
| `#66C48D` (dark wizard pill) | `#1B2A22` (dark sage pill) | **7.03:1** | AAA |
| `#F09973` (dark wizard error) | `#181B19` (dark modal body) | **7.86:1** | AAA |

---

## 2. Official Brand Logo

- **Asset:** `assets/images/zppsu_ipo_logo.png` (`256×256` RGBA circular seal with anti-aliased transparent corners).
- **Placements:** Favicon on every page, sidebar (`36×36`), sticky public navbar (`38×38`), landing hero docket (`40×40`) & footer (`26×26`), `login.php` & `register.php` (`68×68`), `applicant/certificate.php` (`92×92`), `admin/report_print.php` (`50×50`), and `database/emergency_reset_admin.php` (`48×48`).

---

## 3. Information Architecture: Dashboards vs. Analytics

| Role | Main `dashboard.php` (Table-First, 0 Charts) | Dedicated Analytics & Graphs |
| :--- | :--- | :--- |
| **Staff / Administrator** | KPI status counters + Awaiting Final Sign-Off spotlight (when `> 0`) + live searchable & status-tabbed Applications table (`perPage = 10`) | `admin/reports.php` (**Analytics & Reports**): all 4 Chart.js graphs (*Filing & Approval Trend*, *By Status*, *By College / Office*, *By IP Category*) + *Top Filing Units* (`%` share) + CSV/PDF export |
| **Technical Evaluator** | KPI counters + filterable Assigned Applications docket with status tabs & live search | `evaluator/reports.php` (**Analytics & Reports**): *My Examination Outcomes* doughnut + *Assigned Applications by Category* bar + CSV export & audit trail |
| **Applicant** | KPI counters + full-width status-tabbed *My IP Applications* table above a 3-column *Latest Announcements* grid | `applicant/dashboard.php?tab=analytics`: *My Application Status Overview* doughnut + *My Portfolio by IP Category* bar |

### Standardized 9-Column Application Table Format (`v3.2`)
All primary application listing tables across Admin, Evaluator, and Applicant (`admin/dashboard.php`, `admin/applications.php`, `admin/approved_applications.php`, `admin/reports.php`, `evaluator/dashboard.php`, `evaluator/evaluations.php`, `applicant/dashboard.php`, `applicant/my_applications.php`) follow one canonical column order:

`Tracking Code` | `Last Name / First M.I.` | `Office / Department` | `Role` | `Category` | `Evaluator` | `Status` | `Filed` | `Dossier`

- **`Role`:** Displays the applicant's affiliation (`ap.applicant_type`: `Student` / `Faculty` / `Staff`) in a neutral `.badge-secondary` tag.
- **`Category`:** Displays the IP category `.badge-secondary` chip plus a compact truncated 1-line muted invention title sub-line (`max-width: 180px`, full `title` tooltip) so multiple filings by the same applicant stay distinguishable without adding extra columns.
- **`Dossier`:** Primary `View` action (with `Delete` preserved beside `View` on `admin/applications.php`).
- **Print variant (`admin/report_print.php`):** Uses the first 8 columns, omitting the interactive `Dossier` action column.

---

## 4. Typography & Responsive Scaling (Unified System-Wide in `v4.5`–`v4.8`)

Shared across the public website (`public_head.php`), authentication portals (`login.php`, `register.php`), and all authenticated Admin, Applicant, and Evaluator views (`header.php`, `style.css`, `theme.css`, print reports, Chart.js graphs, and transactional emails):

- **Formal Institutional Headings (`--font-serif`):** `Merriweather` (`700`; `900` on public hero, `letter-spacing: -0.012em`, `line-height: 1.3`) — semantic page `<h1>` titles (1 per page across Admin & Applicant), `.sub-header-bar h2`, dossier titles & numbered section headings (`.dossier-section-title`), `.card-header h3`, `.pipeline-header h3`, `.filing-cta-band h2`, `.filing-step-card h3`, modal titles (`.modal-head h3`), wizard titles (`.wiz-head h2`, `.wiz-title`), `admin/report_print.php` `<h1>`, and 403/restricted notices.
- **UI Headings & Body Prose (`--font-heading` / `--font-body`):** `Public Sans` (`400–700`, USWDS neutral government sans-serif; `.topbar-univ-name` normalized to `700` to prevent faux-bold) — navigation, buttons, badges, dense tables, KPI numerals, forms, Chart.js labels/tooltips, email templates, and `applicant/certificate.php` UI body (preserving `Cinzel` & `Playfair Display` on the formal certificate document itself). Dossier reading narratives are set at `15px` (`line-height: 1.72`, `max-width: 66ch`).
- **Monospace (`--font-mono`):** `IBM Plex Mono` (`400–700`) — tracking codes (`YYYY-NNN`), uppercase author citations (`FAMILY NAME, FIRST NAME M.I.`), uppercase table headers (`10.5px`), tabular KPI numerals (`font-variant-numeric: tabular-nums`), timestamps, and statutory references.
- **Responsive Breakpoints (`v4.8`):** `overflow-x: clip` + `min-width: 0` containment across `theme.css`, `public.css`, and `auth.css`; small-laptop rules at `≤ 1366px`, `≤ 1280px`, `≤ 1240px`, and short viewport height `max-height: 760px` (1280×720 / 1366×768 / 125%–150% DPI scaling); tablet/split-screen at `≤ 1120px` & `≤ 960px`; mobile at `≤ 680px`, `≤ 640px`, `≤ 480px`, and `≤ 420px`.

---

## 5. Editorial Application Dossier Primitives (`assets/css/theme.css`)

Used uniformly across `admin/application_view.php`, `evaluator/evaluation_view.php`, `applicant/application_view.php`, and `admin/applicant_view.php`:

- **`.dossier-header-card` + `.dossier-facts-strip`:** Highlighted `h1.dossier-title` pill-block (`#ECEEEB` light / `#232825` dark, `11px` radius, `1px solid #D8DBD6`, `padding: 11px 16px`), 1-click `.copy-code-btn` (`[data-copy-text]` in `assets/js/main.js`), quiet status dot badge, contextual primary CTA (`Final Sign-Off` / `Enter Evaluation` / `View Certificate`), Print button, and 4-column semantic `<dl>` quick facts.
- **`.dossier-layout`:** 2-column CSS Grid (`minmax(0, 1fr) 268px`, collapses cleanly to `1fr` at `≤ 1120px` with horizontal `.dossier-mobile-toc` jump pills).
- **`.dossier-sheet` & `.dossier-section-head`:** Every numbered document section title sits inside a rounded warm-gray highlighted header bar (`#ECEEEB` light / `#222724` dark, `12px` radius, `padding: 12px 16px`) with a crisp white `#FFFFFF` / green `#105430` `.dossier-section-num` chip (`01`–`07`). Interactive staff/evaluator desks carry a crisp `3px` top accent (`.is-action` green `#105430`, `.is-signoff` terracotta `#B84718`).
- **`.dossier-table-box` (`v3.2`):** Rounded gray section frame (`#F0F1EE` light / `#1D211F` dark, `border: 1px solid #D6D9D4`, `14px` radius, `6px` inset padding) wrapping dossier data tables, bibliographic matrices, documents lists, and disclosure narrative tables with `#E6E8E4` (`#252A27` dark) `thead th`.
- **`.disclosure-table` (§4.4):** Preserved high-contrast bordered bibliographic matrix for Admin & Evaluator wrapped in `.dossier-table-box` (`#ECEEEB` / `#E4E7E2` bold uppercase headers, dark `#232825` / `#252A27`, `12px` radius, clean uniform `1px` border — zero decorative top stripe).
- **`.dossier-narrative-table` (`v3.2`):** Tabular narrative display inside `.dossier-table-box` powered by upgraded `parse_disclosure_sections()`. Each parsed section renders as a highlighted gray header row (`tr.narr-head-row th`, `#E6E8E4`, bold Title Case heading + `.dossier-prose-idx` chip) paired with a crisp white reading cell (`tr.narr-body-row td`, `max-width: 66ch`, `15px`, `line-height: 1.72`).
- **`.dossier-summary-box` + `.dossier-summary-list` (`v3.2`):** Rounded gray bordered `<dl>/<dt>/<dd>` table frame (`dt` `#ECEEEB` with right divider, `dd` crisp white; stacks cleanly `< 780px`) used for Applicant Filing Summary, locked evaluator metadata, and Applicant Profile.
- **`.dossier-finding-head` / `.dossier-finding-body` (`v3.2`):** Rounded `#ECEEEB` top title bar paired with a clean body container inside Examiner Findings (`.dossier-prose-block`).
- **`.dossier-citation-box`:** Bordered inset panel for RA 8293 legal references & prior-art citations (zero side-stripe).
- **`.dossier-timeline`:** Clean `<ol>` vertical `1px` hairline timeline with status-colored circular nodes and `66ch` remarks.
- **`.dossier-rail` + `.dossier-toc` + `.dossier-rail-title`:** Sticky right wayfinding rail with highlighted gray `.dossier-rail-title` (`#ECEEEB`, `8px` radius, `padding: 6px 10px`), `IntersectionObserver` scroll-spy (`[data-dossier-toc]` in `assets/js/main.js`), and compact `<dl class="dossier-dl-compact">` File Summary.
- **`@media print`:** Hides sidebar, scrim, modal wizard overlay, topbar, sticky rail, mobile jump bar, and `.no-print` buttons so dossiers print cleanly edge-to-edge.

### Multi-Step Submit Application Modal Wizard & Landing Page (`v3.3` → `v3.5`)
Adapted from **Stripe / Linear / GOV.UK / IBM Carbon** wizard patterns; rendered once inside `includes/footer.php` for Applicant sessions and launched via `[data-open-submit-modal]`:
- **Dedicated Informational Landing Page (`v3.5` — `applicant/submit_application.php`):** Clicking **Submit Application** in the sidebar navigates directly to `applicant/submit_application.php` (`data-auto-open="0"` unless `?start=1` or server validation errors occur). Includes intro header + live personal filing stats, 5-step **How It Works**, live `application_types` requirements & reminders, prominent **Start Application** CTA opening `#submitAppModal`, and **Application Tracking** link to `applicant/my_applications.php`.
- **Stable Dimensions:** `max-width: 780px`, `height: min(88vh, 720px)` flex column — header and footer stay pinned while only `.wiz-body` scrolls, eliminating vertical button jumping.
- **Concrete Progress Tracker:** Explicit monospace `STEP X OF 4` pill, thin `3px` hairline `#105430` (`#5BB983` dark) progress track (no rainbow gradients/glow), 4-step horizontal `<ol class="wiz-stepper">` (`Completed` green checkmark & clickable backtrack, `Current` `aria-current="step"`, `Upcoming` muted/disabled), dynamic `document.title`, and `aria-live="polite"` announcements.
- **4 Logical Steps:**
  1. *Category & Title (`v3.5` dropdown)* — labeled `<select name="type_id" id="wiz_type_id">` (`Application Category *`, placeholder `"Select an application category"`) populated directly from live DB `application_types` (`1..6`, preserving exact IDs) paired with a live `#wizCatPreview` strip (`.wiz-cat-preview`, `#F2F6F3` light / `#1B2720` dark), formal title with `0 / 255` counter, optional UPPERCASE co-author repeater.
  2. *Technical Disclosure* — dynamic category questionnaire inside `.wiz-section-bar` (`#ECEEEB` / `#222724`) + optional supplemental notes.
  3. *PDF Files* — drag-and-drop strict `.pdf` dropzone (`DataTransfer` queue with per-file remove & non-destructive rejection feedback) + rounded gray dynamic category deliverable checklist (`.wiz-checklist-box`).
  4. *Review & Submit* — GOV.UK-style *Check your answers* tables (`.dossier-summary-box` / `<dl>`) with inline `Edit` step jumps, originality attestation checkbox, and 3-stage pipeline summary.
- **Inline Validation, Step 4 Submit Visibility & Draft Safety (`v3.6`):** `.btn[hidden]` (`display: none !important`) plus explicit `display` toggling in `goToStep()` guarantee **Submit Application** (`#wizSubmitBtn`) is hidden on Steps 1–3 and visible **only on Step 4** (also shown as the primary bottom CTA `#bottomSubmitAppBtn` on `applicant/submit_application.php`). Enforces client + server-side validation across **all 4 steps** (Step 1 category/custom `≥3`/title `5–255`/complete co-author rows; Step 2 required inputs, textarea `≥10` chars, conditional Patent prior-disclosure venue & Copyright 4-digit year + published venue; Step 3 at least 1 valid `.pdf` file `>0` bytes and `≤ maxMb` MB; Step 4 attestation checkbox), bulleted `#wizStepAlertList`, blur checks, and sequential intermediate-step guards on stepper jumps. Autosaves draft state to per-user `sessionStorage` with inline `.wiz-dismiss-bar` (`Keep Editing` | `Save & Close` | `Discard`).

### Standardized Enterprise Modal System (`v3.5` → `v3.7` — Carbon / Primer / Polaris / WAI-ARIA APG)
Unified across all Staff & Evaluator dialogs (`assets/css/theme.css` + `assets/js/main.js` Sections 9–10):
- **Size Tiers:** `.modal-box.modal-sm` (`456px` destructive/confirm/reset), `.modal-box.modal-md` (`540px` accounts & evaluation confirmation), `.modal-box.modal-lg` (`660px` rich broadcast forms). Below `600px`, morphs cleanly to a responsive mobile bottom-sheet with `44px` minimum touch targets.
- **Anatomy:** Flex-column layout (`role="document"` on `.modal-box`) pinning `.modal-head` (`#F7F7F5` / `#141715` w/ `.modal-icon-tile`, `.is-warning`, `.is-danger`, `.modal-eyebrow`, `<h3>`, `.modal-subtitle`, Lucide `x` `.modal-close`) and `.modal-foot` (with whisper-quiet `.modal-kbd-hint` `Esc` keycap + `.modal-foot-actions`) while only `.modal-body` scrolls (`overscroll-behavior: contain` + pure-CSS scroll-edge depth shadows in light mode). Structured `.modal-section` / `.modal-section-label`, `.modal-name-grid` (standardized `FAMILY, FIRST M.I.`), `.modal-callout` (`.is-danger`), `.modal-img-preview`, and `.modal-field-err`.
- **Roles, Attributes & Behavior (`v3.7`):**
  - Standard creation/edit modals use `role="dialog"`; all destructive purge/clear-all/confirm modals use **`role="alertdialog"`** with explicit `aria-modal="true"`, `aria-labelledby`, and **`aria-describedby`**. All `[data-modal-target]` triggers declare **`aria-haspopup="dialog"`**.
  - **Safe Destructive Initial Focus:** Non-input `alertdialog` modals (`#clearAllNotifModal`, destructive `#appGlobalConfirmModal`) automatically focus **Cancel** first—never the destructive action button.
  - **Reset-on-Close:** Typed `DELETE` confirmation gates (`data-reset-on-close`, `spellcheck="false"`, `autocapitalize="characters"`) automatically clear and re-lock their submit button whenever dismissed.
  - **Stack, Validation & Feedback:** `window.openAppModal` / `window.closeAppModal` stack, `Tab`/`Shift+Tab` focus trap, `Esc` & backdrop dismiss, opener focus restoration, inline `.modal-dirty-bar` guard on `form[data-guard-dirty]`, password-match submit block (`[data-match-target]`), live announcement image preview & format/5MB check (`[data-img-preview]`), and deferred loading states (`data-loading-text`) respecting `e.defaultPrevented`.
- **Confirmation Modals (Zero Native `confirm()`):** `evaluator/evaluation_view.php` / `evaluator/evaluate_application.php` use `#confirmEvalModal` (`textContent` summary); all `[data-confirm]` buttons **and `<form data-confirm>`** submissions route through `#appGlobalConfirmModal` (`.modal-sm`, tone-matched Lucide icon, `data-confirm-title`/`data-confirm-ok`/`data-confirm-loading`/`data-confirm-tone`).
- **Master-Detail Profile Settings & First-Login Avatar Modal (`v5.1` — Linear / GitHub / GOV.UK / uxpatterns.dev):**
  - `.pset-shell` (`max-width: 1040px`) + hairline `.pset-head` + `.pset-grid` (`256px minmax(0, 1fr)`, collapses to horizontal pill nav `≤ 820px`): sticky `.pset-rail` (`.pset-id-card` + `.pset-nav`) paired with hairline-divided `.pset-panel` / `.pset-section` rows (`205px minmax(0, 1fr)`). Interactive `84×84` drag-and-drop circular avatar uploader syncs live with `#psetRailAvatar` and pairs with non-nested WAI-ARIA `data-confirm` removal. Uploaded circular photos render uniformly across `topbar.php`, `sidebar.php`, `admin/applicants.php`, `admin/applicant_view.php`, and `admin/users.php` via `.table-avatar-circle` / `render_avatar_inner()`.
  - `.av-onboard-dialog` (`max-width: 416px`): one-time centered modal triggered exclusively on a brand-new account's first login (`users.avatar_prompt_seen = 0`, `avatar = NULL`, `0` prior `login` audit rows). Features a `112×112` clickable/drag-and-drop dashed avatar circle, progressive primary CTA (`Upload Photo` → `Save & Continue`), and WCAG AAA **`Skip for now`** button (`#4A514C` on `#FFFFFF` `8.16:1` light / `#B8C0BA` on `#181B19` `9.33:1` dark) that persists `avatar_prompt_seen = 1` via `includes/avatar_onboarding.php`.

### Admin Shell, Table & Form Accessibility Standards (`v3.7` — Vercel `web-design-guidelines` + `quality-floor.md`)
- **Landmarks & Skip Link:** Visible-on-`:focus-visible` `.skip-link` (`#FFFFFF` on `#105430`, `9.00:1` AAA) jumping to `<main class="page-body" id="main-content" tabindex="-1">`; strictly **1 `<h1>` per admin page** (14/14).
- **Accessible Topbar Menu Button:** `#userMenuToggle` uses a real `<button type="button" aria-haspopup="menu" aria-expanded aria-controls="userMenuDropdown">` with `role="menu"` / `role="menuitem"`, roving `ArrowUp`/`ArrowDown`/`Home`/`End` focus, `Esc` dismiss restoring focus, and viewport collision clamping (`clampPopoverToViewport`) for both popovers.
- **Tables & Pagination:** Sticky `thead th`, `scope="col"` on every column header and `scope="row"` on row headers, `aria-label` on all `.data-table` grids, `font-variant-numeric: tabular-nums` on numeric counters/KPIs/pagination/timestamps, and semantic `<nav class="pagination" aria-label="Pagination">` with `aria-current="page"`.
- **Form Attributes:** 100% programmatic `<label for="...">` associations, explicit `autocomplete` (`family-name`, `given-name`, `additional-name`, `email`, `tel`, `current-password`, `new-password`, `off`), `spellcheck="false"` & `autocapitalize="none"` on identifiers/emails/passwords, `inputmode="email"`/`"tel"`, `role="switch"` on maintenance toggle, `aria-describedby` linking inputs to hints/counters/errors, `aria-hidden="true"` on decorative icons/SVGs, and `@media (forced-colors: active)` Windows High Contrast support.
- **Adversarial Review Note (`ui-ux-kit` §4.5):**
  - *Verdict:* Passes institutional patent file-wrapper concept test (`90/7/3` palette, frosted terracotta rail, `YYYY-NNN` monospace tracking, warm-gray dossier tables, zero rainbow KPIs or side/top accent stripes).
  - *Known trade-offs:* Preserves existing Lucide icon family across 54 PHP files (documented single-family choice) and dense `13–14px` admin table rows (§B2 density rule). `admin/users.php` renders per-row edit/reset modals (~196 KB at 10 users/page); refactoring to 2 shared dynamic modals is the top future DOM-weight optimization if page size increases.

### Unified Staff & Evaluator Dashboards (`v3.5`)
Applied consistently to `admin/dashboard.php`, `evaluator/dashboard.php`, and `evaluator/evaluations.php` while preserving strict Evaluator RBAC isolation:
- **Components:** `.dash-hero` (`<h1>`, eyebrow, live subtitle, primary CTA), neutral clickable KPI cards with `.is-active` states, real-data segmented pipeline/workload distribution bar (`.dash-pipeline-card` / `.dash-pipeline-bar` — zero Chart.js `<canvas>` on main dashboards), `.dash-spotlight` priority callouts, `.dash-toolbar` with category filter + SQL-whitelisted sort dropdown + clickable sortable `<th>` headers (`aria-sort`), 320ms debounced live search, `.dash-table-card.is-loading` top indicator, and `.dash-empty`.
- **Sidebar Grouping:** Admin (`Overview`, `Directory & Files`, `Administration`); Evaluator (`Examination`, `Insights & Account` — zero `admin/` links); Applicant (`Applicant Portal`, `Account`), subtle active indicator dot (`.sidebar-nav a.active::after`).

### Verified `v3.5` WCAG Contrast Pairs (sRGB Linearization)

| Element / Token | Light (Ratio) | Dark (Ratio) | Threshold |
| :--- | :--- | :--- | :--- |
| Orange Hamburger Bars (rest / hover) | `#D96816` (`3.53:1`) / `#BA530E` (`4.85:1`) on `#FFFFFF` | `#F3923F` (`7.44:1`) / `#FFAD66` (`9.44:1`) on `#181B19` | `≥ 3.0:1` (1.4.11) |
| Modal Icon Tile (Primary / Warning / Danger) | `7.67:1` / `4.94:1` / `8.03:1` | `7.03:1` / `7.39:1` / `8.48:1` | `≥ 4.5:1` (AA) |
| Modal Eyebrow | `#5A605C` on `#F7F7F5` (`6.00:1`) | `#989E9A` on `#141715` (`6.61:1`) | `≥ 4.5:1` (AA) |
| Modal Dirty Guard Bar | `#6B2A0F` on `#FDF5F1` (`9.94:1`) | `#F4C4AD` on `#2A1D17` (`10.37:1`) | `≥ 4.5:1` (AA) |
| Category Preview Strip (Title / Body) | `8.25:1` / `9.43:1` on `#F2F6F3` | `7.25:1` / `10.00:1` on `#1B2720` | `≥ 4.5:1` (AA) |
| Danger Callout | `#611B14` on `#FBF2F1` (`11.39:1`) | `#F4C3BD` on `#2B1918` (`10.67:1`) | `≥ 4.5:1` (AA) |
| Skip-to-Content Link (`v3.7`) | `#FFFFFF` on `#105430` (`9.00:1`) | `#FFFFFF` on `#105430` (`9.00:1`) | `≥ 4.5:1` (AAA) |
| Modal Field Error (`v3.7`) | `#8A261D` on `#FFFFFF` (`8.84:1`) | `#F2A59D` on `#181B19` (`8.80:1`) | `≥ 4.5:1` (AAA) |
| Modal Image Preview (`v3.7`) | `#314539` on `#F4F6F4` (`9.47:1`) | `#C3D4C9` on `#1B2720` (`10.00:1`) | `≥ 4.5:1` (AAA) |
| Modal `Esc` Keycap Hint (`v3.7`) | `#5A605C` on `#F7F7F5` (`6.00:1`) | `#989E9A` on `#141715` (`6.61:1`) | `≥ 4.5:1` (AA) |

### Multi-Step Registration, Split-Screen Login & Transactional Email Templates (`v3.4` → `v4.4`)
- **Side-by-Side Split Login Portal (`v4.3` — `login.php` + scoped `.auth-split-*` in `assets/css/auth.css`):** Explicit brief layout pairing a distraction-free single-column authentication panel (**left**, `minmax(430px, 45%)`, max form measure `400px`) with the full-height authentic ZPPSU ICT Building photo (**right**, `55%`, sticky `100svh`, near-`1:1` proportion on `1280×720`–`1920×1080` viewports, quiet bottom caption scrim, zero floating widget clutter). Adapts **Login.gov / USWDS** & **GOV.UK One Login** patterns: `Merriweather` heading + `Public Sans` UI/body + `IBM Plex Mono` micro-labels, crisp `4px` `1px`-bordered inputs (`44px`), accessible `Show`/`Hide` password unmasking button (`aria-pressed`), real `<button>` trigger for WAI-ARIA `#helpModal` (`role="dialog"`, focus restore, `Esc` close), clearly separated `Create an applicant account` secondary action with verification-approval honesty note, skip link, logical DOM stacking `≤ 920px`, full light & dark mode WCAG contrast parity (`4.82:1`–`17.58:1` across 16 verified pairs, incl. `.auth-warning` `9.86:1` light / `10.35:1` dark), leaving `register.php` (`body.auth-body`) untouched.
- **3-Step Centered Institutional Registration (`v4.4` — `register.php` + scoped `body.auth-body.auth-reg-gov` in `assets/css/auth.css`):** Email-First 6-digit OTP sequence aligned with **GOV.UK One Login / USWDS / IPOPHL eCorr** inside a crisp centered single-column institutional card (`max-width: 740px`, `6px` radius, `1px solid #D8DDD6`, zero thick accent stripes). Matches the public portal & login page with `Merriweather` headings, `Public Sans` UI/body (`16px`), `IBM Plex Mono` step pill/OTP digits/indexed name preview, official circular seal + maroon wordmark (`500:140`), `stroke-width: 1.5` Lucide icons, `4px` `44px`-tall inputs, spam-folder & cross-device OTP tip, `Faculty` & `Staff` default dropdown (`Student` included via `?type=Student`), USWDS `Show`/`Hide` password unmasking (`aria-pressed`), live strength checklist (`aria-live="polite"`), `Check your details` `<dl>` summary, honest post-submit **Pending Approval** notice box (`9.86:1` light / `10.35:1` dark), skip link, and `10/10` AAA contrast pairs (`7.61:1`–`12.13:1`).
- **Branded Transactional Emails (`includes/email_templates.php`):** Table-based inline-CSS HTML + plain-text emails matching the `90/7/3` palette (`#F7F7F5` paper wrapper, `#FFFFFF` `600px` card, `5px` `#105430` green / `#B84718` terracotta / `#8A261D` rejection top rule, `#ECEEEB` dossier-style `<td class="kv-label">` summary tables, solid `#105430` CTA buttons with raw-URL fallback, `@media (max-width:620px)` responsive stacking).

---

## 6. Anti-Slop Chart.js Palette

All charts adapt dynamically via `zppsu:themechange` and refine point-style legends to `boxWidth: 6, boxHeight: 6, padding: 14`.

| Chart Type | Light Mode | Dark Mode |
| :--- | :--- | :--- |
| **Line Trend — Submitted** | `#105430` (fill `rgba(16,84,48,0.07)`) | `#5BB983` (fill `rgba(91,185,131,0.09)`) |
| **Line Trend — Approved** | `#D9622B` dashed `[5,4]` (no fill) | `#E88354` dashed `[5,4]` (no fill) |
| **Monochrome Bar (College, IP Type)** | Top bar `#105430`, others `#8FA99A`, hover `#B84718` | Top bar `#5BB983`, others `#4A6E5A`, hover `#E88354` |
| **Status Bar / Doughnut Scale** | Pending `#A3ABA6`, Under Review `#648B76`, Recommended `#2E6F50`, Revision `#D9622B`, Approved `#105430`, Rejected `#9E534B` | Pending `#6E7571`, Under Review `#7DA994`, Recommended `#4B9B6E`, Revision `#E88354`, Approved `#5BB983`, Rejected `#C97A71` |
| **Axes & Gridlines** | Ticks `#5A605C`, Grid `#F0F0EE`, Ring `#FFFFFF` | Ticks `#989E9A`, Grid `#222724`, Ring `#181B19` |

---

## 7. Shared Hard Bans & Guardrails

1. No thick decorative `border-top` (`≥ 2px`) or `border-left` (`≥ 3px`) colored stripe accents on cards, heroes, tables, toasts, or notices (use clean uniform `1px` borders).
2. No rainbow multi-color bar charts or rainbow KPI numerals.
3. No approval rate meter inside the sidebar footer.
4. No emojis in UI chrome (single Lucide outline icon family via `data-lucide`).
5. No literal `(required)` text (use `<span class="required-mark">*</span>`).
6. No fabricated telemetry — all counts, charts, and percentages come from live MySQL queries.
7. Keyboard-only `:focus-visible` outlines, `prefers-reduced-motion` support, and responsive single-column mobile grids.
8. **CWV Targets (targeted via levers, unmeasured locally):** `LCP < 2.5s`, `CLS < 0.1`, `INP < 200ms` via deferred/zero extra CSS requests, explicit logo `width`/`height`, lazy analytics data loading on Applicant tab, and zero unused trend SQL on main dashboards.

---

## 8. Public Institutional Website System (`v4.0` — `assets/css/public.css` & `assets/js/public.js`)

- **Design Concept:** *An official Philippine state-university IP registry & public gazette* — combining a slim GOVPH-style Republic utility bar, crisp white single-row institutional header with the official maroon ZPPSU wordmark and circular IPO seal, a full-bleed photographic dynamic Hero Announcement Carousel bound directly to `announcements WHERE is_active = 1`, an IPOPHL-style 4-column e-Services quick-access strip, a separate static ZPPSU ICT Building campus banner with live MySQL registry metrics, structured IP Services directory & detail pages, an editorial News & Announcements archive with pagination/filtering/detail pages, University Leadership visual quote section, numbered 5-step process & native `<details>` FAQs, and a deep forest-charcoal institutional sitemap footer.
- **References Adapted:**
  - **IPOPHL (`ipophil.gov.ph`):** GOVPH accessibility/utility strip, multi-page About section structure (`Overview`, `Mission & Vision`, `Goals`, `Core Functions`, `Leadership`, `Governance`, `Units Served`, `Policies`), e-Services quick-access strip, statutory RA 8293 services directory with individual detail pages, categorized News/Advisories archive, and comprehensive institutional sitemap footer.
  - **WIPO Universal Design System (ULF) / UP.edu.ph / USWDS (`v4.2` Editorial Hero Hub):** 70/30 container-aligned newsprint stage (`#ECEEE8` band, `minmax(0, 1fr) 330px`, zero ultra-wide dark voids) pairing a featured announcement carousel (flush `392×392` `1:1` two-pane white `Merriweather` editorial card for square/portrait photos; true full-bleed dark-scrim stage with solid `#FFFFFF` CTA button for wide `ratio ≥ 1.35` uploads; integrated `#F7F8F5` bottom control bar with Prev/Next/Pause/`01 / N`/dots) beside a fixed, height-matched (`442px`) synchronized **Official Notices** interactive bulletin board.
- **Institutional Corner Radii:** Sharp, restrained government proportions (`--pub-r-sm: 4px`, `--pub-r-md: 6px`, `--pub-r-lg: 8px`) — zero oversized startup bubbles, zero glassmorphic cards, zero gradient text, zero floating blobs, zero thick `border-top`/`border-left` (`≥ 3px`) accent stripes.
- **Typography Scale (`v4.1` Official Government Pairing — USWDS / GOVPH standard):** **`Merriweather`** (`700, 900`, Georgia fallback) for hero/subpage `<h1>`, section `<h2>`, lead announcement headline, Mission/Vision titles, and formal leadership quotes; **`Public Sans`** (`400–700`, neutral government sans-serif created by USWDS) for navbar, buttons, tables, forms, cards, and `16px` (`line-height: 1.65`) body prose; **`IBM Plex Mono`** (`500, 600`) for dates, tracking codes (`YYYY-NNN`), statutory references (`RA 8293`), and tabular registry metrics. All loaded with `display=swap`.
- **Icons & Notice Plaques (`v4.1`):** Restrained monochrome Lucide outline icons set to **`stroke-width: 1.5`** inside flat `30×30px` `1px solid var(--pub-border)` `.pub-icon-flat` markers (zero splashy colored icon tiles or playful glyphs — uses `scroll-text`, `file-cog`, `ruler`, `stamp`, `book-text`, `folder`, `file-text`, `search`, `library`, `newspaper`, `landmark`, `eye`, `list-checks`). Notices without an uploaded image use an archival paper Official Gazette plaque (`#EFEFE9`) rather than a dark-green gradient slab.
- **Section Order (`index.php` — 8 Sections):** `1.` Dynamic Hero Announcement Carousel (ratio-aware: `ratio >= 1.35` full-bleed `.is-wide-bleed`, `ratio < 1.35` or `1:1` campus fallback framed `.is-framed-slide`) → `2.` e-Services Quick-Access Bar & Live Registry Metrics → **`3.` Mission, Vision (`#mission-vision`), Institutional Overview (`1:1` ICT Building) & University Leadership (`3:2` Dr. Cabral quote)** → `4.` IP Filing Services → `5.` News & Announcements → `6.` Application Process & Eligibility → `7.` Guidelines & FAQs → `8.` Contact & Portal Access.

### Authentic Supplied Image Assets (`assets/images/`)

| File | Dimensions | Placement |
| :--- | :--- | :--- |
| `zppsu_ipo_logo.png` | `256×256` RGBA | Favicon, header seal (`44×44`), typographic official notice plaques (when an announcement has no uploaded image), footer crest (`54×54`) |
| `zppsu_wordmark.png` | `500×140` PNG | Primary sticky header (`150×42`, `aspect-ratio: 500/140`) and Section 3 campus overview masthead (`268×75`, exact ratio) |
| `zppsu_campus_ict.jpg` | `1024×1024` JPG | Uncropped `1:1` architectural frame in `index.php` Section 3 (`max-width: 420px`), `about.php#overview` 2-column grid (`1:1`), and right-side uncropped frame inside `.is-framed-slide` hero slides lacking an uploaded `image_path` |
| `zppsu_president_cabral.jpg` | `1024×682` JPG | Uncropped `3:2` University President **Dr. Nelson P. Cabral** mission quote graphic in `index.php#about` and `about.php#leadership` with full accessible transcript |
| `uploads/announcements/*` | Variable (≤5 MB) | Rendered verbatim via `announcement_image_url()` (path-traversal & `is_file()` validated) on hero carousel slides, news lead/thumbnails, archive cards, and full-frame `announcement.php` detail views |

*(Legacy `hero.jpg`, `project_sample_1.jpg`, and `project_sample_2.jpg` remain untouched on disk but are intentionally excluded from public pages because they depict generic placeholder institutions.)*

### Verified `v4.0` Public WCAG 2.1 Contrast Matrix (sRGB Linearization)

| Foreground / Background Pair | Ratio | Status |
| :--- | :--- | :--- |
| `#161A17` (body ink) on `#FFFFFF` / `#F6F6F3` | **17.58:1 / 16.24:1** | AAA |
| `#4B534D` (muted ink) on `#FFFFFF` / `#F6F6F3` | **7.94:1 / 7.34:1** | AAA |
| `#565F59` (subtle ink) on `#FFFFFF` / `#EFF1EC` | **6.61:1 / 5.81:1** | AA |
| `#FFFFFF` on `#105430` (primary button & skip link) | **9.00:1** | AAA |
| `#E7EFEA` / `#DCE9E1` on `#0A3820` (GOVPH bar & subhero) | **11.21:1 / 10.49:1** | AAA |
| `#105430` on `#EBF3EE` (green tint action chip) | **7.97:1** | AAA |
| `#FFFFFF` on `#B84718` (hero category badge) | **5.31:1** | AA |
| `#8F3510` on `#FFFFFF` / `#FDF4EF` (eyebrow & tag pill) | **7.82:1 / 7.21:1** | AAA |
| `#EDF0EC` / `#B8C4BC` on `#101A14` (footer text) | **15.49:1 / 9.88:1** | AAA |
| `#B8C4BC` on `#0B120E` (footer legal bar) | **10.53:1** | AAA |
| `#FFFFFF` on `#19211C` (wide hero dark scrim base) | **16.46:1** | AAA |
| `#0A3820` on `#FFFFFF` (wide hero primary light button) | **13.13:1** | AAA |
| `#0A3820` on `#EBF3EE` (active Official Notices bulletin row) | **11.62:1** | AAA |
| `#161A17` / `#4B534D` on `#EFEFE9` (archival notice plaque) | **15.23:1 / 6.88:1** | AAA / AA |

### Adversarial Review Verdict (`v4.0` — `ui-ux-kit` §4.5)
- **Concept & Hero Check:** Full-bleed photographic announcement carousel (`clamp(450px, calc(100svh - 106px), 600px)`) — not a templated 50/50 text/image split. Fits inside `100svh` at `700px` (`594 + 106 = 700px`) and `800px` (`600 + 106 = 706px`), strictly 1 `<h1>` even across multi-slide carousels, `3` section eyebrows (`≤ ceil(9/3)`), zero sparkle icons, zero dead `href="#"` links, ≥6 distinct layout families across `index.php`.
- **Weakness Caught & Fixed:** Wrapped the Pause/Play Lucide icons inside stable `<span data-icon-pause>` / `<span data-icon-play hidden>` containers so toggling remains immune to Lucide `<i → svg>` replacement differences across CDN versions.
- **Visual Verification Caveat:** Live headless Chrome rendering is unavailable in this environment (`DevToolsActivePort ENOENT`); responsive layout, `100svh` hero framing, and edge-clamped dropdown behavior are built to target and verified statically/via `php-cgi.exe`, not screenshot-confirmed.

---

## 9. Admin Account Provisioning & Soft-Delete Archive (`v5.2` — `.prov-*`)

- **3-Step Guided Provisioning Modal (`#addUserModal` in `admin/users.php`):**
  - Replaces legacy single-screen form + auto-generated plaintext temporary password with a restrained, Linear/GOV.UK-inspired 3-step provisioning flow (`1. Identity` → `2. Role & Email` → `3. Password`) scoped under `.prov-*` in `assets/css/theme.css`.
  - **Step Progress Tracking Bar:** Hairline `3px` `.prov-progress-track` / `#provProgressFill` (`33.3% → 66.6% → 100%`, `#105430` light / `#5BB983` dark — zero glow, zero `border-top` stripe), paired with a monospace `STEP X OF 3` pill (`#105430` on `#EFF5F1` = **8.15:1** light; `#7CD4A0` on `#1B2921` = **8.50:1** dark) and horizontal clickable `<ol class="prov-stepper">` showing checkmarks on completed steps.
  - **Step 1 (Identity):** 3-column UPPERCASE `.modal-name-grid` + live `Indexed Name` readout (`FAMILY NAME, FIRST NAME M.I.`) + `@username` validation (`[A-Za-z0-9._-]{4,50}`).
  - **Step 2 (Role & Email):** Institutional email + 2 accessible visually-hidden radio cards (`Staff / Administrator` vs `Technical Evaluator`, initially unselected for deliberate RBAC assignment; soft tinted active surface `#F2F7F4` / `#1A2820` — zero thick side stripes) + immediate-verification checkbox.
  - **Step 3 (Password Setup & Review):** Explicit `Password` + `Confirm Password` (`autocomplete="new-password"`), CSPRNG `Generate strong` (`window.crypto.getRandomValues`, 14 chars guaranteed upper/lower/digit/symbol) + `Copy` button, **single-color live horizontal strength progress bar** (`role="progressbar"`, **zero rainbow gradients**), **4-item live requirement checklist** (icon + text, never color alone), live match indicator, compact monospace review summary strip, and zero plaintext password echoing in flash toasts or `audit_logs`.
- **Reversible Soft-Delete & Archive (`users.deleted_at`, `users.deleted_by`):**
  - `Deleted / Archived` tab (`admin/users.php?archived=1`) with count badge, subtle 1px-bordered tinted info strip (`.prov-archived-strip`), read-only archived banner on `admin/applicant_view.php` (`.prov-archived-banner`: **12.53:1** light / **11.48:1** dark), non-nested WAI-ARIA `data-confirm` Delete/Restore actions, mid-session `require_login()` ejection, `login_blocked_deleted` audit logging, self-delete & last-active-admin lockout guards, and preserved `UNIQUE` username/email keys + RA 8293 IP filings.
- **Verified `v5.2` Strength Bar & Text Contrast (sRGB):**
  - Text labels (vs `#FFFFFF` light / `#181B19` dark): **Weak** `#8A261D` (**8.84:1**) / `#F2A59D` (**8.80:1**); **Fair** `#8F3510` (**7.82:1**) / `#F2AE85` (**9.23:1**); **Good** `#155736` (**8.58:1**) / `#7CD4A0` (**9.74:1**); **Strong** `#105430` (**9.00:1**) / `#66C48D` (**8.14:1**).
  - Non-text bar fills (vs `#E6E8E4` light / `#2B312D` dark, all `≥ 3.0:1`): Light **5.67:1** / **4.31:1** / **5.06:1** / **7.30:1**; Dark **4.71:1** / **5.52:1** / **5.51:1** / **4.49:1**.
- **Adversarial Review Note (`v5.2` — `ui-ux-kit` §4.5):**
  - *Caught & fixed before sign-off:* aligned Step 3 strength bar fill width with its label for 8–9 character passwords meeting all 4 character classes (`level=3` / `75%` `Good` until `≥ 10` chars triggers `level=4` / `100%` `Strong`), and cleared password values + reset visibility & step state automatically via `MutationObserver` whenever `#addUserModal` closes. Live visual rendering remains unverified via Chrome DevTools (`DevToolsActivePort ENOENT`).

---

## 10. Evaluator Dashboard Streamlining & Submission Optimizations (`v5.3`)

- **Evaluator Dashboard (`evaluator/dashboard.php`):** Removed the **Up Next in Queue** (`.dash-spotlight`) banner card and its SQL query so evaluators transition directly from the KPI strip and workload bar into the filterable/sortable applications table; consolidated 5 redundant `COUNT(*)` queries into 2 aggregate queries.
- **Submission Responsiveness (All Roles):** Added `redirect_and_run()` (releases session lock before sending `302`, flushes response headers immediately, and runs post-commit email dispatch), RFC 5321 `RSET` SMTP connection pooling (`Mailer::beginBatch()` / `endBatch()`) with a per-batch transport/auth circuit breaker, single-query bulk `notify_role()`, single-query `information_schema` schema checks, atomic conditional `UPDATE` locks on resubmission and final status changes, duplicate tracking-code `1062` retry with indexed `LIKE` prefix lookups, orphan PDF cleanup on transaction rollback, and composite B-tree indexes (`2026_12_submission_indexes.sql`).

---

## 11. Official IPOPHL Filing Forms & Structured Dossier Tables (`v6.0` — `.ipf-*` / `.ipfd-*`)

- **Progressive-Disclosure Wizard Panels (`.ipf-*` in `includes/wizard_panels/`):**
  - Expanded `.wiz-dialog` to `max-width: 820px` and structured **Copyright (`BCRR FORM 2025-1` + `2025-2`)**, **Utility Model (`Rev. 01, March 2015`)**, and **Industrial Design (`IPOPHL Form 300`)** inside hairline-bordered (`1px solid var(--color-border)`) collapsible `<details>` sections and conditional reveal blocks — zero thick `border-top` (`>= 2px solid`) or `border-left` (`>= 3px solid`) accent stripes.
  - Auto-prefills owner/applicant identity from `users LEFT JOIN applicants`, adds one-click ZPPSU institutional fill on Copyright, highlights `.is-recommended` authorship claims per selected official Class `A–R`, provides `<template>`-cloned repeatable party/maker/priority/designer cards with live renumbering, and computes live tabular sheet totals (`#umSheetTotal`, `#idSheetTotal`).
- **Print-Friendly Structured Dossier Renderer (`.ipfd-*` in `includes/render_application_form_data.php`):**
  - Shared read-only summary stack across **Admin**, **Evaluator**, and **Applicant** dossier views (`Section 02`) featuring a calm tinted form banner (`.ipfd-banner`), monospace form code badge (`.ipfd-code-tag`), `break-inside: avoid` `.ipfd-group` cards, semantic `scope="row"`/`scope="col"` `.ipfd-table` grids (with `.is-multi` keeping horizontal scrolling intact inside `.table-wrap` at `≤ 560px`), and status pills (`.ipfd-pill`, `.is-ok`, `.is-warn`). Seamlessly falls back to `parse_disclosure_sections($application['description'])` for legacy rows (`form_data IS NULL`).
- **Verified `v6.0` Contrast Pairs (sRGB, Light & Warm-Graphite Dark):**
  - Banner ink: `#1D3528` on `#EFF5F1` (**11.93:1** AAA) / `#CBE0D2` on `#18261E` (**11.34:1** AAA).
  - Form code tag: `#105430` on `#FFFFFF` (**9.00:1** AAA) / `#7CD4A0` on `#121D16` (**9.71:1** AAA).
  - Positive pill (`.is-ok`): `#105430` on `#E9F3EC` (**7.93:1** AAA) / `#7CD4A0` on `#1B2D23` (**8.15:1** AAA).
  - Notice pill (`.is-warn`, e.g., GenAI / IKSP / TK / Derivative = Yes): `#9A3810` on `#FDF1EC` (**6.44:1** AA) / `#F2A884` on `#2C1E18` (**8.20:1** AAA).
  - Table key header (`.ipfd-table th`): `#4D5550` on `#FAFBF9` (**7.41:1** AAA) / `#A0A7A3` on `#181C1A` (**7.01:1** AAA).
  - Group head bar (`.ipfd-group-head`): `#2B3B31` on `#F5F6F4` (**10.93:1** AAA) / `#B9CCC0` on `#1C201E` (**9.78:1** AAA).
- **Adversarial Review Note (`v6.0` — `ui-ux-kit` §4.5):**
  - *Caught & fixed during verification:* (1) `normalize_middle_initial()` accepts up to 2 letters for already-abbreviated initials, so full middle names from `BCRR 2025-2` & `Form 300` (`GOMEZ`, `VILLANUEVA`) produced `GO.`/`VI.` until truncated to 1 letter when `strlen > 2`; (2) added `.ipfd-table.is-multi th/td { display: table-cell; width: auto; white-space: nowrap; }` at `≤ 560px` so multi-column tables scroll horizontally rather than collapsing awkwardly into stacked cells. Live Chrome DevTools rendering remains unavailable (`DevToolsActivePort ENOENT`).

---

## 12. Flat Editorial Full-Sheet Application Form (`v6.1` — `.wiz-dialog.is-sheet`)

- **Surface Profile & Design Concept (`ui-ux-kit` §1c, §2.7):** Hybrid **App / Product UI (`§B3`) + Editorial Form (`§B6`)** redesign. *Concept:* **"An Official IPOPHL Paper Filing Sheet on a Digital Desk"** — replacing nested card-in-card modal boxes with a single-plane, full-sheet official form anchored to a centered **`720px` reading axis** (`~68–72ch`) shared across header, scrollable body, and pinned footer.
- **References Pulled (`ui-ux-kit` §2.6):**
  - **GOV.UK Design System** — Constrained `~70ch` single-column reading measure, flush-left high-contrast labels, plain-language contextual hints, and borderless "Check Your Answers" summary rows.
  - **U.S. Web Design System (USWDS)** — Vertical form momentum over cramped multi-column zigzags (`.ipf-grid-4` widened to 2×2 so no label crushes into a `150px` sliver), `≥ 44px` input touch heights.
  - **Stripe / Linear Full-Sheet Modal Architecture** — `920px` desktop sheet (`min(94dvh, 920px)`) expanding edge-to-edge (`100dvh`, `border-radius: 0`) at `≤ 980px` width or `≤ 760px` height (small laptops/tablets), flat horizontal text stepper with `2px` bottom active indicator & flush progress rule, zero nested boxes (hairline `1px` rules + surface tint only for conditional insets/repeatable rows).
  - **Editorial Minimalist Form Navigation** — Slim sticky Step 2 section outline bar (`#wizSecNav`) built dynamically for multi-section IPOPHL forms (`BCRR 2025-1`, `UM Request`, `Form 300`) with rAF-throttled scroll-spy and `prefers-reduced-motion` support.
- **Verified `v6.1` Sheet Contrast Pairs (sRGB, Light & Warm-Graphite Dark):**
  - Form labels: `#1E2420` on `#FFFFFF` (**15.81:1** AAA) / `#E8ECE9` on `#161917` (**14.85:1** AAA).
  - Helper & section subcopy: `#4E5651` on `#FFFFFF` (**7.57:1** AAA) & on `#F4F6F3` (**6.97:1** AA/AAA) / `#A8B0AB` on `#161917` (**7.98:1** AAA) & on `#1C201E` (**7.42:1** AAA).
  - Inactive stepper tab: `#505752` on `#FAFBF9` (**7.16:1** AAA) / `#9AA29D` on `#131614` (**6.97:1** AA/AAA).
  - Active section-jump pill & checked chip: `#105430` on `#EBF3EE` (**7.97:1** AAA) / `#7CD4A0` on `#1C2E24` (**8.04:1** AAA).
  - Class guidance hint: `#1A3326` / `#2E4B3B` on `#EDF4EF` (**12.16:1** / **8.60:1** AAA).
  - Inline error text: `#9A3810` on `#FFFFFF` (**7.13:1** AAA) / `#F2A884` on `#161917` (**9.03:1** AAA).
- **Adversarial Review Note (`v6.1` — `ui-ux-kit` §4.5):**
  - *Caught & fixed before sign-off:* (1) Fixed an out-of-scope `catName` reference inside `IPOPHLWizard.reset()` (`rebuildSectionNav('')`) and added `syncSectionNavVisibility()` after `restoreExtra()` so restored Institutional Copyright drafts reveal the `2C Author` jump pill; (2) separated repeatable cards inside tinted `.ipf-cond-box` blocks (`BCRR 2025-2` parties, `Form 300` priority claims) onto crisp paper fills (`#FFFFFF` / `#141715`) with subtle elevation shadow instead of matching the `#F4F6F3` parent surface; (3) added explicit `:focus-visible` outlines on `.wiz-close-btn` and `.wiz-step-btn`. Live Chrome DevTools rendering remains unavailable (`DevToolsActivePort ENOENT`).
- **Screenshot-Driven Polish & Per-Function UX (`v6.2`):**
  - **Non-Overlapping Header Progress Bar:** Moved `.wiz-progress-track` (`4px` rounded, `margin-top: 12px`) inside `.wiz-header-inner` cleanly below `.wiz-stepper`, and replaced the active tab's `inset 0 -2px 0` underline with a soft rounded pill (`#EBF3EE` light / `#1C2E24` dark) so active tab, focus ring, and `25%/50%/75%/100%` progress fill never touch or overlap.
  - **Bolder `1.5px` Section Dividers (`--wiz-rule`):** Introduced `--wiz-rule: #C5CEC7` (light) / `#3A443E` (dark) at `1.5px solid` across every horizontal section divider in the sheet (header/footer edges, author strip, Step 2 section headers & sticky nav, `.ipf-card` sections, `.ipf-subhead`, `.ipf-qa-row`, `.ipf-details`, Step 3 checklist/summary, Step 4 review headings & consents) — crisp visual hierarchy with zero `[2-9]px` accent stripes.
  - **Per-Function UX Upgrades:** Accurate blank-form dirty detection (fixes false `"Draft saved"` pill), live Title readiness counter (`Ready · N / 255`), Co-Author column headers + live `Indexed as:` uppercase preview + empty-state copy, Step 2 `Enter`-to-next-field navigation, smart auto-row creation on role switches (`Applicant only`, non-designer, priority claim, co-authors), 1-click `"Copy address from Owner"` in Copyright `2C`, live section completion dots + `"N required left"` / `"All required ready"` counter in `#wizSecNav`, instant group-error clearing, Step 3 PDF summary bar + auto-check `Copy of the Work`, and Step 4 `aria-busy` submit loading state.
- **Refined Dropdown, Calm Neutral Selection & Institutional Grid Fix (`v6.3`):**
  - Restored Step 1 `Application Category` to a clean native dropdown (`select.wiz-cat-select`) paired with a calm neutral preview card (`#F4F6F3` / `#1B1F1D`).
  - Replaced flashy green active borders on `.ipf-chip`, `.ipf-check-item`, `.wiz-step-btn`, and `.wiz-sec-pill` with the lighter **Linear / Vercel / Stripe segmented-track + elevated active pill** pattern (`#F1F2F0` soft stone track with elevated `#FFFFFF` active pill, `1px solid #363E39` charcoal edge, soft layered shadow `0 1px 3px rgba(16, 24, 19, 0.11)`, `#111312` bold text = **18.88:1** AAA light; `#111412` track + `#242A27` lifted pill + `#FFFFFF` text = **14.37:1** AAA dark; inactive `#4B524D` on `#F1F2F0` = **7.10:1** AAA light / `#A3ABA6` on `#111412` = **7.86:1** AAA dark), reserving ZPPSU forest green strictly for the progress bar and primary CTA.
  - Changed Step 2 `#wizSecNav` from `position: sticky` to `position: static` with clean `flex-wrap: wrap` so section jump pills never clip horizontally or overlap form content while scrolling, and gave Institutional Owner / Organization names full-width rows with `Use ZPPSU Official Details` inline beside the label and balanced 2-column `Business Registration` + `Institutional ISNI No.` underneath (applied across Copyright `2B`, `BCRR 2025-2` institutional parties, and Industrial Design `Form 300`).

---

## 13. Landing Page — Official IPO Objectives & Minimal 2-Second Photo Carousel (`v6.5` / `v6.6` — `.pub-obj-*`)

- **Layout & References Pulled (`ui-ux-kit` §B1, §2.6):** Asymmetric editorial split section (`#objectives` on `index.php`, `grid-template-columns: minmax(0, 1.08fr) minmax(0, 1fr)`, `gap: 48px`, collapsing cleanly to `1fr` at `≤ 960px`) pairing the official ZPPSU Intellectual Property Office seal + 7 numbered **IPO Objectives** (`01`–`07`, hairline-divided, `#105430` mono numerals on `#F6F6F3` = **8.30:1** AAA, `#161A17` body = **16.43:1** AAA, synced identically to `about.php#goals`) on the left with a **borderless 4-photo Seminar-Writeshop carousel** on the right (sticky at `top: 96px` on desktop, static on mobile).
- **Minimal Image + Progress-Bar-Only Carousel (`v6.6`, `initObjectivesCarousel()` in `assets/js/public.js`):**
  - Clean `4:3` full-bleed photographic frame (`border-radius: 14px; overflow: hidden`, `object-fit: cover; object-position: center 22%`) hosting 4 permanent campus event photos (`assets/images/ipo_writeshop_*.jpg`, exact `width`/`height` attributes for zero CLS).
  - **Zero buttons, captions, counters, or thumbnail strips** — strictly shows the full-bleed photo with a subtle bottom gradient scrim (`.pub-obj-scrim`) and bottom-left horizontal 4-segment progress bars (`.pub-obj-segments`, `44px × 4px` translucent white tracks filling pure `#FFFFFF` over `2000ms` via `@keyframes pubObjFill`).
  - Horizontal GPU-translated swipe track (`transform: translateX(-N00%)`, `280ms cubic-bezier(0.22, 1, 0.36, 1)`) auto-swiping every **`2000ms`**, with clickable progress segments, touch-swipe, ArrowLeft/ArrowRight when focused, pause on hidden tab, and `prefers-reduced-motion` compliance.
- **Adversarial Review Note (`v6.5` / `v6.6` — `ui-ux-kit` §4.5):**
  - *Caught & fixed before sign-off:* (1) Corrected print photocopy typos on Objective #6 (`"obligation"` → `"obligations"`, `"allocation od"` → `"allocation of"`, `"fair inequitable"` → `"fair and equitable"`); (2) stripped all extraneous prev/next/pause buttons, counters, caption overlays, and thumbnails in `v6.6` so the carousel strictly matches the photo + bottom-left progress-bar reference; (3) alternated `pub-bg-white` / `pub-bg-paper` across all 9 landing sections and kept `.pub-eyebrow` count at `3` (`≤ ceil(9/3)`).

---

## 14. All-Role Account Shell Responsiveness (`v6.6` — Mobile, `1252×842` Small Laptops & Large Desktops)

- **Viewport Matrix (Admin, Evaluator, Applicant):**
  - **Large Desktops (`> 1480px`):** Drawer-mode roles (`Evaluator`, `Applicant`) center `.page-body` within `max-width: 1480px` so wide monitors never over-stretch KPI cards or tables while keeping the topbar full-bleed.
  - **Medium & Small Laptops (`≤ 1380px`, `1252×842` target band `961px–1280px`, and short heights `≤ 860px`):**
    - `.filter-controls-grid` (`admin/applications.php`) drops from 12 columns to `2×2` at `≤ 1380px` so dual `<input type="date">` filing-range fields never clip.
    - `#usersFilterForm` (`admin/users.php`) shifts from 5 cramped columns to a balanced 3-column 2-row grid (`Search` spanning 2 columns) at `≤ 1280px` so status/verification dropdowns stay readable at `1252×842`.
    - `.topbar-user .who` truncates cleanly with ellipsis (`max-width: 168px` at `961–1280px`) and switches Admin's wordmark to `.topbar-univ-short` (`ZPPSU`) at `≤ 1100px` so the topbar never wraps into 3 lines.
    - `.pset-grid` (`214px minmax(0, 1fr)`) and `.pset-section` (`168px minmax(0, 1fr)`, collapsing to `1fr` at `≤ 1160px`) keep all three `profile.php` pages crisp at `1252×842` and `1024px`.
    - At `max-height: 860px`, `.wiz-dialog.is-sheet`, `.modal-box`, and `.prov-modal-box` cap to `calc(100dvh - 28px/32px)` with internal scrollable `.modal-body` so footers remain visible inside `842px` height.
  - **Compact Laptops & Split-Screen (`≤ 1160px` / `≤ 1040px`):** 4-card `.kpi-grid` drops cleanly to `2×2`, `.grid-2` & inline `1fr 1fr` settings grids stack to `1fr`, and `.dossier-layout` (including `admin/applicant_view.php`'s inline style) collapses to `1fr !important`.
  - **Unified Tablet & Mobile Slide-Over Drawer (`≤ 960px`):**
    - Eliminated the `901–960px` breakpoint dead-zone (`style.css` `900px` vs `theme.css` `960px`) by unifying Admin's slide-over drawer collapse, hamburger trigger (`≥ 44×44px`), and unconditional `#sidebarScrim` (`includes/header.php` + `assets/js/main.js`) at `≤ 960px` — complete with backdrop dim, outside-tap & `Escape` close, body scroll lock, auto-close on resize `> 960px`, and `#sidebarCollapseBtn` closing the mobile drawer instead of toggling desktop compact mode.
  - **Phones (`≤ 720px` / `≤ 640px` / `≤ 520px` / `≤ 420px`):**
    - `.topbar-user .who` hides at `≤ 640px` leaving crisp `42×42px` avatar + bell + hamburger targets; `.notif-dropdown` and `.account-menu` switch to `position: fixed; left: 10px; right: 10px; width: auto; z-index: 80` at `≤ 520px` so popovers never clip off-screen.
    - Dashboard toolbars, filter grids, `.kpi-mini-grid`, profile toggle/footer bars, date-range inputs, and `applicant/certificate.php` (`@media (max-width: 720px)`, leaving `@media print` intact) stack cleanly with horizontal-scrollable `.table-wrap` and `min-height: 42–44px` tap targets.
- **Visual Verification Caveat (`v6.6`):** Live Chrome DevTools rendering remains unavailable in this environment (`DevToolsActivePort ENOENT`); all breakpoints, markup balance, CSS brace/anti-slop rules, and `php-cgi.exe` live renders across public & authenticated pages were verified programmatically (`289/289 PASS`).

---

## 15. Dark Mode Redesign (`[data-theme="dark"]` Only) & Interactive Larpr-Style Quick Tour (`v7.0`)

- **Strict Dark-Only Isolation (`assets/css/dark_theme.css`):**
  - 100% of rules in `assets/css/dark_theme.css` are scoped under `[data-theme="dark"]` (`0` unscoped selectors, `0` edits to Light Mode stylesheets `style.css`, `theme.css`, `auth.css`, or `public.css`), preserving Light Mode identically.
  - Loaded right after `theme.css` in `includes/header.php` and after `auth.css` in `login.php` & `register.php`; Chart.js dark-only branches synced in `admin/reports.php`, `evaluator/reports.php`, and `applicant/dashboard.php`.
- **GitHub Primer Dark + Larpr Surface Hierarchy (`[data-theme="dark"]`):**
  - **4-Tier Surfaces:** Inset / Sidebar / Header / Inputs `#010409` → Canvas `#0D1117` → Primary Cards & Panels `#161B22` → Hover / Popovers `#1C2128` → Interactive Controls `#21262D`.
  - **Borders:** Default `#30363D`, Strong/Hover `#484F58`, Subtle Row Dividers `#21262D` (zero thick `border-top >= 2px` or `border-left >= 3px` accent stripes).
  - **Verified `v7.0` WCAG 2.1 sRGB Contrast Matrix:**
    - Primary ink `#E6EDF3` on `#0D1117` (**16.02:1** AAA) & `#161B22` (**14.64:1** AAA); Headings `#F0F6FC` on `#010409` (**18.87:1** AAA).
    - Muted ink `#8B949E` on `#0D1117` (**6.15:1** AA) & `#161B22` (**5.62:1** AA); Subtle `#7D8590` on `#161B22` (**4.64:1** AA).
    - Primary CTA `#FFFFFF` on GitHub emerald `#238636` (**4.63:1** AA); Emerald `#3FB950` (**6.81:1** AA), Blue link/focus `#58A6FF` (**6.85:1** AA), Attention `#FFA657` (**8.93:1** AAA), Danger `#FF7B72` (**6.86:1** AA) on `#161B22`; Tracking chip `#79C0FF` on `#010409` (**10.56:1** AAA).
- **Original ZPPSU Interactive Quick Tour (`v7.1` — `assets/css/quick_tour.css`, `assets/js/quick_tour.js`, `includes/quick_tour.php`):**
  - **First-Time Accounts Only:** Auto-triggers strictly on a brand-new account's very first login (`quick_tour_seen === 0 && $priorLogins === 0` in `login_process.php`, `login_cnt <= 1` in `should_show_quick_tour()`, with idempotent veteran-account backfill in `database/migrations/2026_12_quick_tour_seen.sql`). Removed the sidebar Quick Tour button from `includes/sidebar.php`; any user can still replay the tour on demand from **Quick Tour** in the topbar Account Menu (`includes/topbar.php`).
  - **Government-Grade Borderless Floating Aesthetic (`v7.4` — Zero Modal Card Chrome, Zero AI Slop):**
    - Pure borderless floating intro & completion stack (`.qt-chat-stage`) over a softly blurred frosted veil (`rgba(246, 247, 245, 0.84)` light / `rgba(1, 4, 9, 0.80)` dark), hosted by **Edgar Coronel** (`assets/images/guide_edgar_coronel.jpg` + civic ink `#1B2420` / muted slate `#4B5550` government typography).
    - **Sequential Pop-Up Choreography (`runSequentialChat`):** Portrait & name appear (`90ms`), Bubble 1 pops up (`240ms`, civic ink `#1B2420` + `#F8FAF9` text = AAA), brief 3-dot typing cue (`520ms`) transitions into Bubble 2 (`900ms`), followed by floating government-toned `"No thanks"` (`#4B5550` muted slate = AAA light / `#8B949E` dark) & ZPPSU forest green `"Yes, show me"` (`#105430` = **9.00:1** AAA light / `#238636` dark; zero glowing rings; instant reveal under `prefers-reduced-motion`).
    - **Pure Floating Step Speech Bubble (`.qt-guide-bubble`) + 4-Pane Blurred Spotlight & Viewport Screen Camera Zoom (`v7.5`):** Compact solid ZPPSU forest green (`#105430` light = **9.00:1** AAA / `#165B37` dark = **7.46:1** AAA) speech bubble containing **only** Edgar Coronel's circular `21px` portrait, name, and floating message text — completely stripped of modal progress dashes, uppercase neon tags, divider lines, and radar beacons — paired with quiet `Back` / `Skip` / `Next` pills floating neatly outside beneath the bubble, a clean civic outline (`.qt-spotlight`), 4-pane blurred backdrop (`.qt-blur-pane`), and a smooth **viewport screen camera zoom** (`.qt-screen-zoom-stage` on `#appShell` / `#submitAppModal .wiz-dialog`, dynamically panning and zooming `1.05x–1.28x` onto each active section while keeping the overlay & bubble crisp at `1:1` scale, resetting cleanly on exit/resize and respecting `prefers-reduced-motion`).
  - **Applicant Live "Applying a Request" Walkthrough:** Opens the real `#submitAppModal` filing sheet mid-tour and steps Applicants through the 4-step workflow (`#wizStepper`), IP Category dropdown (`#wizCategoryField`), Work/Invention Title & Co-Authors (`#wiz_title`), and Continue / PDF uploads / draft auto-save footer (`#submitAppModal .wiz-footer`), then closes the modal cleanly before finishing.
- **Adversarial Review Note (`v7.0` / `v7.1` — `ui-ux-kit` §4.5):**
  - *Caught & fixed before sign-off:* (1) Added capture-phase `scroll` listener (`{ passive: true, capture: true }`) so scrolling inside `#submitAppModal`'s `#wizBody` or `.sidebar` keeps the 4 blur panes and zoomed spotlight ring synchronized; (2) re-measured the post-zoom `getBoundingClientRect()` after `340ms` so the 4 blur panes hug the zoomed element edge-to-edge without gaps; (3) wired capture-phase `Escape` dismissal so pressing `Escape` during the Applicant modal steps closes both the tour and `#submitAppModal` cleanly in one action. Live headless Chrome rendering remains unavailable (`DevToolsActivePort ENOENT`).

---

## 16. Quick Tour Smooth Transitions, Installed Skills, Cross-Device Responsiveness & PWA (`v8.0`)

- **Installed Verified GitHub Skills (`.agents/skills/`):**
  - `vercel-labs/agent-skills` (`web-design-guidelines`) — UI accessibility, focus states, touch interaction, safe areas, animation & dark theme guidelines.
  - `addyosmani/web-quality-skills` (`accessibility`, `performance`, `best-practices`, `core-web-vitals`) — WCAG 2.1 AA/AAA, touch target floors, LCP/INP/CLS, and web security best practices.
  - `github/awesome-copilot` (`web-design-reviewer`) — Multi-viewport layout & responsive inspection workflow (`375px`, `768px`, `1280px`, `1920px`).
- **Quick Tour Synchronized Smooth Transitions (`assets/css/quick_tour.css`, `assets/js/quick_tour.js`):**
  - Unified motion timing (`--qt-dur-cam: 480ms`, `--qt-dur-bubble: 440ms`, `--qt-dur-veil: 300ms`, `cubic-bezier(0.22, 1, 0.36, 1)`) across `.qt-screen-zoom-stage`, `.qt-blur-pane`, `.qt-spotlight`, and `.qt-guide-float`.
  - Added gentle step-to-step cross-fade (`.qt-guide-float.is-switching .qt-guide-bubble`), race-safe `clearHideTimers()` deferred hiding so veil, blur panes, spotlight ring, and camera fade/zoom smoothly on entry, modal stage switches, completion, and dismissal, plus `orientationchange` reflow and landscape phone adaptation (`@media (max-height: 520px) and (orientation: landscape)`).
- **Additive Cross-Device Responsive & PWA Layer (`assets/css/pwa.css` — Zero Light/Dark Baseline Regressions):**
  - Loaded AFTER `dark_theme.css` (account & auth pages) and AFTER `public.css` (public pages) without altering `style.css`, `theme.css`, `auth.css`, `public.css`, or `dark_theme.css`.
  - Enforces `touch-action: manipulation` (removes 300ms mobile tap delay for better INP), `scroll-margin-top: 84px`, `overscroll-behavior: contain` on drawers/modals/dropdowns, `min-width: 0` & `overflow-wrap: anywhere` overflow guards, `viewport-fit=cover` + `env(safe-area-inset-*)` notch/home-indicator safe padding, `@media (display-mode: standalone)` styling, `@media (pointer: coarse)` `≥ 44px` touch targets, `16px` mobile form input floor (prevents iOS auto-zoom), tablet `641px–1024px` 2-column grids, and landscape phone (`max-height: 520px`) scrollable modals/drawers/auth views.
- **Progressive Web App Architecture (`manifest.webmanifest`, `sw.js`, `offline.html`, `assets/js/pwa.js`, `.htaccess`, `assets/images/icons/`):**
  - **Icons:** Generated from official `assets/images/zppsu_ipo_logo.png` using lossless bicubic rendering: `icon-192.png` & `icon-512.png` (`purpose: "any"`), `icon-maskable-192.png` & `icon-maskable-512.png` (`purpose: "maskable"`, `72%` safe zone over `#105430`), and `apple-touch-icon-180.png` (`180×180` on `#FFFFFF`).
  - **Manifest & Headers:** Valid W3C `manifest.webmanifest` (`display: standalone`, `theme_color: #105430`, `background_color: #F7F7F5`, 3 shortcuts); `.htaccess` configures `AddType application/manifest+json .webmanifest`, CSP `worker-src 'self'; manifest-src 'self'`, and `Cache-Control: no-cache` for `sw.js` and `manifest.webmanifest`.
  - **Production-Safe Service Worker (`sw.js` `v1.0.0`):** Precaches `offline.html`, manifest, and brand/PWA shell; applies **Stale-While-Revalidate** (`MAX_STATIC_ENTRIES = 80`) ONLY to same-origin `/assets/{css,js,images}/`; uses **Network-First** (never caching dynamic/authenticated PHP HTML) with `offline.html` fallback for `navigate` requests; strictly bypasses `POST`, cross-origin requests, `/includes/`, `/uploads/`, `login_process.php`, `logout.php`, `register_process.php`, `register_otp.php`, and mutation/download query params; evicts obsolete `zppsu-ipo-*` caches on `activate`; waits for explicit user-confirmed `{ type: 'SKIP_WAITING' }` reload.
  - **Lifecycle Manager (`assets/js/pwa.js`):** Dynamic Light/Dark `<meta name="theme-color">` sync (`#105430` / `#0D1117`), `beforeinstallprompt` + Topbar Account Menu `"Install App"` & Public Footer `"Install Portal App"` triggers + quiet 14-day-dismissible bar + iOS Safari guidance, accessible `online`/`offline` status banner + offline POST form guard, and non-disruptive `"Update ready — Reload"` bar.
  - **WCAG 2.1 sRGB Contrast Verified:** Offline banner **15.18:1** AAA, Online/CTA buttons **9.00:1** AAA, Light subcopy **7.74:1** AAA, Dark subcopy **5.62:1** AA, Inline Install button **9.54:1** AAA.
