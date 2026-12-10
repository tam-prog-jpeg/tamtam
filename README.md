# ZPPSU Intellectual Property Office (IPO) Management Portal

Official web-based Intellectual Property (IP) filing, tracking, evaluation, and registry portal for **Zamboanga Peninsula Polytechnic State University (ZPPSU)**. Built in vanilla PHP 8, MariaDB/MySQL, native CSS/JS, Chart.js 4, and Lucide Icons with **no Composer or Node build step required**.

---

## Key Features

- **Public Institutional Website (`index.php`, `about.php`, `services.php`, `announcements.php`, `announcement.php`)**
  - Government-style header with click-to-toggle `About` and `Services` navigation dropdowns.
  - Dynamic **70/30 Editorial Hero Announcement Hub** fed directly from published database announcements (`announcements` table) with automatic wide (`16:9`) vs. square/portrait (`1:1`) framing and a synchronized **Official Notices** rail.
  - Complete Mission & Vision, institutional overview, IP services directory (Patent, Utility Model, Industrial Design, Trademark, Copyright, and Others), application workflow, and public news archive.
- **Unified Official Government Typography**
  - **`Merriweather`** (`700` / `900`) for formal institutional headings, **`Public Sans`** (`400–700`) for UI & body copy, and **`IBM Plex Mono`** for tracking codes (`YYYY-NNN`), author citations (`FAMILY NAME, FIRST NAME M.I.`), and tabular numbers across both public and authenticated views.
- **Authentication, Email OTP & Admin Approval Gate (`login.php`, `register.php`, `copy_code.html`)**
  - Side-by-side split institutional sign-in portal and centered 3-step registration wizard (`1. Verify email via 6-digit OTP` → `2. Personal info` → `3. Password & submit`), with the Step 1 `Continue` button kept hidden/disabled until OTP verification succeeds.
  - Official Philippine government-style email notices (`includes/email_templates.php`) including a GitHub-inspired Email OTP verification card with selectable 6-digit code and one-click `Copy Code` helper (`copy_code.html`, using zero-server-logging URL hash fragments).
  - Newly registered accounts require **Staff / Administrator verification** (`is_verified = 1`) before signing in and receive an approval email once verified.
- **Interactive Onboarding Quick Tour & Redesigned Dark Mode (`assets/css/dark_theme.css`, `assets/js/quick_tour.js`)**
  - GitHub Primer Dark + Larpr-inspired Dark Mode strictly scoped under `[data-theme="dark"]` (preserving Light Mode identically) with persisted user preference.
  - First-time-only conversational Quick Tour hosted by Edgar Coronel featuring a sequential pop-up intro, 4-pane blurred spotlight, smooth screen camera zoom, and a live 4-step Applicant **Applying a Request** walkthrough inside `#submitAppModal` (replayable anytime via the top-right Account Menu).
- **Progressive Web App (PWA) & Full Cross-Device Responsiveness (`manifest.webmanifest`, `sw.js`, `offline.html`, `assets/css/pwa.css`, `assets/js/pwa.js`)**
  - Installable on supported Android, Chrome, and Edge browsers with official ZPPSU-IPO `any` and `maskable` icons (`assets/images/icons/`), dynamic Light/Dark `theme-color`, safe-area inset support (`viewport-fit=cover`), landscape & mobile touch-target ergonomics, live online/offline status banner + offline form submit guard, self-contained `offline.html` fallback, and user-confirmed Service Worker updates (never caching authenticated PHP HTML, POST requests, `/includes/`, or `/uploads/`).
- **Applicant Word (`.docx`) Auto-Conversion to PDF (`includes/docx_to_pdf.php`):**
  - Applicants can upload authentic **PDF (`.pdf`)** or **Word (`.docx`)** files in the 4-step filing wizard and revision upload box.
  - Every `.docx` upload passes strict OOXML security inspection (PKZIP magic, MIME, Zip-bomb entry/size/ratio caps, path-traversal check, macro/executable rejection, and XXE DTD/ENTITY block) and is **automatically converted to a genuine PDF (`%PDF-1.4`)** before storage — raw `.docx` files are never saved to disk.
  - Works out-of-the-box on plain XAMPP via the built-in pure-PHP OOXML → PDF renderer (preserving headings, bold/italic styles, bulleted/numbered lists, bordered tables, Filipino accents, and embedded JPEG/PNG images), or automatically upgrades to headless LibreOffice if installed.
  - **Admin** (`admin/documents.php` PDF-only repository, `admin/application_view.php`) and **Technical Evaluators** (`evaluator/evaluation_view.php`, `evaluator/evaluate_application.php`) always preview inline, print, and download standard PDFs, with an on-the-fly conversion fallback in `includes/view_document.php` for any pre-existing legacy `.docx` rows.
- **Three Consolidated Role Portals (Strict RBAC)**
  1. **Staff / Administrator (`admin/`):** 9-column filterable applications directory, PDF-only Document Repository (`admin/documents.php`), two-step **Ready to Assign** evaluator workflow (`application_view.php` → `assign_evaluator.php`) with post-assignment read-only lock and dual email notifications (evaluator + applicant), final executive sign-off, **3-step guided account provisioning modal** (`admin/users.php`) with custom password setup, hairline progress tracking bar, CSPRNG password generator + copy, single-color strength bar & 4-item checklist, **reversible soft account deletion & restore** (`Deleted / Archived` tab with mid-session logout ejection), announcements manager with image uploads & categories, append-only audit logs, Chart.js analytics, CSV export, printable reports, profile picture uploads, and SMTP/email routing settings.
  2. **Technical Evaluator (`evaluator/`):** Isolated, streamlined queue of assigned applications (with live workload progress bar, status tabs, category filter, column sorting, and search), editorial examination docket with inline PDF preview modal, and two-step **Ready to Evaluate** workflow (`evaluation_view.php` → `evaluate_application.php`) offering three formal determinations (*Recommending Approval*, *Return for Revision*, *Disqualify / Reject* with mandatory RA 8293 legal reference) and post-evaluation read-only lock.
  3. **Applicant (`applicant/`):** Status-tabbed filings dashboard, dedicated filing guide + 4-step **Submit Application** modal wizard aligned with official IPOPHL physical filing forms (**Copyright `BCRR FORM 2025-1` + `2025-2`** with all 18 official Classes `A–R`, **Utility Model Request `Rev. 01, March 2015`**, and **Industrial Design `IPOPHL Form 300`** including RA 10055 Traditional Knowledge & IKSP, alongside Patent, Trademark, and Others) with progressive disclosure, auto-prefill, repeatable co-author/maker/designer cards, live sheet counters, PDF / Word (`.docx` → PDF) upload validation, inline document preview, revision editing & atomic resubmission, personal analytics tab, one-time first-login profile photo onboarding modal (`Skip for now`), and printable Certificate of Approval (`certificate.php`).
- **Optimized Submission Pipeline (`v5.3`):**
  - **Pooled SMTP & Non-Blocking Redirects:** Multi-recipient emails reuse a single authenticated TLS SMTP connection via RFC 5321 `RSET` (`Mailer::beginBatch()` / `endBatch()`) with a per-batch circuit breaker for unreachable hosts, and execute post-redirect via `redirect_and_run()` after releasing the PHP session file lock (`session_write_close()`), so form submissions return immediately instead of waiting on serial SMTP handshakes.
  - **Atomic Guards & Cleanup:** Conditional `UPDATE ... WHERE status = ?` locks across application assignment, evaluation, final sign-off, and applicant resubmission block duplicate clicks/race conditions; single-query bulk `notify_role()` (`INSERT ... SELECT`), single-query `information_schema` guards, composite DB indexes, duplicate tracking-code retry (`1062`), and orphan PDF file cleanup on transaction rollback keep data consistent.
- **Accessibility & Dark Mode**
  - Light and warm graphite dark theme toggle persisted via `localStorage`, WAI-ARIA dialogs/alertdialogs with focus trapping and keyboard navigation, skip-to-content links, and WCAG AA/AAA verified contrast tokens (documented in [`DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md)).

---

## Prerequisites

- **XAMPP** (recommended on Windows, macOS, or Linux) — or any LAMP/WAMP/MAMP/Laragon stack providing:
  - **Apache 2.4+** with `mod_rewrite`, `mod_headers`, and `mod_mime` enabled and `AllowOverride All` configured for `.htaccess` (required for security headers and PWA `application/manifest+json` / `sw.js` `no-cache` headers)
  - **PHP 8.0+** with `mysqli`, `openssl`, `mbstring`, `fileinfo`, `json`, `zip`, `xml`, `dom`, `libxml`, and `zlib` extensions enabled (all included in standard XAMPP; enable `gd` in `php.ini` as recommended for avatar/banner raster re-encoding)
  - **MariaDB 10.4+** or **MySQL 8.0+**
- **Git** (to clone the repository)
- *(Optional)* **LibreOffice** (`soffice`) if you want native desktop-fidelity `.docx` → PDF rendering for complex multi-column Word layouts (not required — the portal ships with a built-in pure-PHP `.docx` → PDF converter that runs with zero extra installs).
- *(Optional)* An SMTP account (Gmail App Password, Outlook/M365, Brevo, Mailtrap, or local [Mailpit](https://mailpit.axllent.org/)) for registration OTPs and automated email notifications.

---

## Quick Start — How to Run This Project in Your Environment

Follow steps **1–7** below to run the portal cleanly on your own machine or server.

### 1. Clone the Repository into Your Web Root (`htdocs`)

- **Windows (XAMPP):** `C:\xampp\htdocs` or `D:\xampp\htdocs`
- **macOS (XAMPP):** `/Applications/XAMPP/htdocs`
- **Linux (XAMPP / Apache):** `/opt/lampp/htdocs` or `/var/www/html`

```bash
cd /path/to/your/htdocs
git clone https://github.com/tam-prog-jpeg/tamtam.git zppsu_ipo
cd zppsu_ipo
```

> **Important:** Keeping the folder name `zppsu_ipo` matches the default `BASE_URL` (`/zppsu_ipo/`). If you clone into a different folder name or domain root (`/`), update `BASE_URL` in `database.php`, `APP_URL` in `.env`, and (if deployed at `/`) verify `manifest.webmanifest` and `sw.js` load at the site root.

---

### 2. Start Apache & MySQL and Verify `.htaccess` Support

1. Open the **XAMPP Control Panel** (or start `apache2` + `mariadb`/`mysql` services on Linux) and start both **Apache** and **MySQL**.
2. Confirm Apache allows `.htaccess` overrides (`AllowOverride All` in `httpd.conf` for your `htdocs` directory) and has `mod_headers` & `mod_mime` enabled (both are enabled by default in XAMPP).

---

### 3. Create & Import the Clean Database (Admin-Only Seed)

For a **fresh installation**, import the single all-in-one file **`database/zppsu_ipo_clean.sql`**. It includes all **17 tables**, every schema migration (including `applications.form_data`, `users.quick_tour_seen`, `users.session_version`, `users.archived_email` / `archived_username`), composite performance indexes, official reference lookups (`roles`, 15 ZPPSU `colleges`, `departments`, 6 `application_types`, default `system_settings`), and **only the primary `admin` account**.

#### Option A — phpMyAdmin (Browser)
1. Visit `http://localhost/phpmyadmin`.
2. Click **New**, create database **`zppsu_ipo`** with collation `utf8mb4_unicode_ci`.
3. Select `zppsu_ipo` → **Import** → choose **`database/zppsu_ipo_clean.sql`** → click **Import / Go**.
4. Done — no extra migration imports are needed for a fresh install.

#### Option B — Command Line (Windows PowerShell / macOS / Linux)

```powershell
# Windows XAMPP PowerShell (adjust drive letter if installed on D:\)
Get-Content "database\zppsu_ipo_clean.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root
```

```bash
# macOS / Linux Terminal
mysql -u root < database/zppsu_ipo_clean.sql
```

#### Upgrading an Existing Database (Incremental Migrations)

If you are upgrading an older live database **without** wiping existing records, apply the migrations you haven't run yet (all are idempotent on MariaDB 10.4+):

```powershell
Get-Content "database\migrations\2026_12_email_and_otp.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_security_hardening.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_avatar_onboarding.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_user_soft_delete.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_submission_indexes.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_application_form_data.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_quick_tour_seen.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_user_archive_release.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_session_version.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
```

*(If your local MySQL `root` user has a password, add `-p` to each command.)*

---

### 4. Configure Database Connection (`database.php`)

Copy `database.example.php` to `database.php` (never commit `database.php` — it is ignored by `.gitignore`):

```powershell
# Windows PowerShell
Copy-Item database.example.php database.php
```

```bash
# macOS / Linux
cp database.example.php database.php
```

Open `database.php` and set your local DB credentials and base path:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'zppsu_ipo');

// Match your folder name inside htdocs (leading & trailing slash required)
define('BASE_URL', '/zppsu_ipo/');
```

---

### 5. Configure Environment, SMTP & OTP Settings (`.env`)

Copy `.env.example` to `.env` (never commit `.env` — it is ignored by `.gitignore` and blocked from HTTP access by `.htaccess`):

```powershell
# Windows PowerShell
Copy-Item .env.example .env
```

```bash
# macOS / Linux
cp .env.example .env
```

Generate a secure random `OTP_SECRET` (64 hex chars):

```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Edit `.env` and fill in your environment values (`APP_URL` is used to build portal & OTP `Copy Code` links inside emails):

| Variable | Description | Example |
| :--- | :--- | :--- |
| `APP_URL` | Public or local base URL for links inside outbound emails (including `copy_code.html`) | `http://localhost/zppsu_ipo` |
| `MAIL_ENABLED` | Set `true` to enable SMTP, or `false` to skip outbound emails locally | `true` |
| `MAIL_HOST` | SMTP host | `smtp.gmail.com` |
| `MAIL_PORT` | SMTP port (`587` TLS, `465` SSL, `1025` Mailpit) | `587` |
| `MAIL_ENCRYPTION` | `tls`, `ssl`, or `none` | `tls` |
| `MAIL_USERNAME` | SMTP username / email address | `your-account@gmail.com` |
| `MAIL_PASSWORD` | SMTP password or **Gmail 16-character App Password** | *(keep private)* |
| `MAIL_FROM_ADDRESS` | Sender address displayed on emails | `ipo@zppsu.edu.ph` |
| `MAIL_ADMIN_ADDRESS` | Optional comma-separated inbox(es) for admin copies | `admin@zppsu.edu.ph` |
| `OTP_SECRET` | Random 32+ char secret generated above (mandatory when `APP_ENV=production`) | *(generated hex string)* |
| `APP_ENV` | `local` (XAMPP dev) or `production` (enforces strict `OTP_SECRET` ≥ 32 chars) | `local` |
| `SESSION_IDLE_MINUTES` | Auto-logout threshold for inactive sessions (default `60`) | `60` |
| `LOGIN_MAX_ATTEMPTS` | Failed logins per account before lockout (default `5`) | `5` |
| `LOGIN_IP_MAX_ATTEMPTS` | Failed logins per IP before lockout (default `20`) | `20` |
| `LOGIN_WINDOW_MINUTES` | Sliding window duration in minutes (default `15`) | `15` |
| `USERNAME_CHECK_MAX_PER_5M` | Max username checks per IP every 5 minutes (default `30`) | `30` |
| `UPLOAD_MAX_PER_10M` | Max document upload batches per user every 10 minutes (default `20`) | `20` |
| `DOC_VIEW_MAX_PER_5M` | Max inline document views per user every 5 minutes (default `120`) | `120` |
| `TRUSTED_PROXIES` | Optional comma-separated reverse-proxy IPs trusted for `X-Forwarded-*` headers | *(blank locally)* |
| `ALLOWED_HOSTS` | Optional comma-separated allowed `Host` headers (recommended in production) | *(blank locally)* |
| `LIBREOFFICE_BIN` | Optional path to LibreOffice `soffice` for `.docx` → PDF (blank = auto-detect / pure-PHP fallback) | *(blank locally)* |

> **Tip for Gmail SMTP:** Enable 2-Step Verification on your Google account, then create an **App Password** under *Google Account → Security → App Passwords*. Do not use your normal Gmail password.
>
> **Tip for Local / Offline Email Testing:** Run [Mailpit](https://mailpit.axllent.org/) or Mailtrap and set `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, `MAIL_ENCRYPTION=none` to inspect OTPs and email templates safely without sending real emails.

---

### 6. Verify Upload Directories, Permissions & PHP Limits

Ensure Apache/PHP has read/write access to:
- `uploads/documents/` (applicant `.pdf` disclosures — uploaded `.docx` files are converted to `.pdf` before saving; blocked from direct HTTP download via `.htaccess`)
- `uploads/announcements/` (public announcement banner images)
- `uploads/avatars/` (user profile pictures for Admin, Evaluator, and Applicant accounts)

*(Directories are pre-created via `.gitkeep` and protected against script execution by `uploads/.htaccess`. On Linux/macOS, ensure the web server user owns or can write to `uploads/`.)*

If applicants upload PDFs close to `10 MB`, check `php.ini` (`XAMPP → Apache → Config → PHP (php.ini)`):

```ini
upload_max_filesize = 16M
post_max_size = 20M
```

Restart **Apache** after editing `php.ini`.

---

### 7. Open & Verify the Portal (Including PWA)

Visit:
- **Public Website:** `http://localhost/zppsu_ipo/`
- **Sign-In Portal:** `http://localhost/zppsu_ipo/login.php`
- **Applicant Registration:** `http://localhost/zppsu_ipo/register.php` *(pass `?type=Student` to include/preselect Student affiliation)*

**Verifying Progressive Web App (PWA) Support:**
- Service Workers and app installation work automatically on **`http://localhost/...`** (local dev) and on any **`https://`** production domain. *(Plain `http://` on a remote IP/LAN hostname disables browser Service Workers by browser security spec.)*
- Open Chrome/Edge **DevTools → Application** to confirm **Manifest** (`manifest.webmanifest`), **Service Workers** (`sw.js` active), **Offline** fallback (`offline.html`), and the address-bar **Install App** button (or Account Menu → **Install App**).

---

## Default Administrator Account (`database/zppsu_ipo_clean.sql`)

The clean database ships with **only the primary Staff / Administrator account** (zero leftover evaluator, applicant, or test accounts):

| Role | Username | Email | Starter Password |
| :--- | :--- | :--- | :--- |
| **Staff / Administrator** | `admin` | `admin@zppsu.edu.ph` | `password` |

After signing in as **`admin`**:
- Change the starter password right away via **Profile → Security** (or SQL CLI recovery below).
- Provision **Staff / Administrator** and **Technical Evaluator** accounts (with custom password setup) under **Admin → User Management → `+ New Account`**.
- **Applicants** self-register at `register.php` via 6-digit email OTP and await admin approval.

> **Emergency CLI Password Reset (if ever locked out):** Generate a bcrypt hash via PHP CLI and update the `admin` row directly in MariaDB/MySQL (also bumping `session_version` to revoke old sessions):
> ```powershell
> php -r "echo password_hash('YourNewStrongPassword1', PASSWORD_BCRYPT) . PHP_EOL;"
> ```
> Then run in `mysql`:
> ```sql
> UPDATE users SET password_hash = '<paste-bcrypt-hash>', session_version = session_version + 1 WHERE username = 'admin';
> ```

---

## Typical End-to-End Workflow

1. **Register & Verify Email:** An applicant creates an account at `register.php` using a 6-digit email OTP. The account starts as **Pending Approval** (`is_verified = 0`) and cannot log in yet.
2. **Approve Account:** `Staff / Administrator` approves the applicant in `admin/users.php` (or `admin/applicants.php`). An automated verification email is dispatched.
3. **Submit Filing:** The applicant signs in and submits an IP disclosure + supporting `.pdf` or Word `.docx` attachment via the 4-step wizard (`applicant/submit_application.php`). Any `.docx` file is validated and automatically converted to `.pdf` upon upload.
4. **Screen & Assign (Two-Step):** Admin reads the dossier and PDFs in `admin/application_view.php`, clicks **Ready to Assign Evaluator** → designates a verified Technical Evaluator on `admin/assign_evaluator.php`. Both the evaluator and applicant are emailed, and the admin dossier locks read-only.
5. **Technical Evaluation (Two-Step):** The evaluator inspects the disclosures and PDFs in `evaluator/evaluation_view.php`, clicks **Ready to Evaluate** → submits a formal recommendation (*Recommending Approval*, *Return for Revision*, or *Disqualify / Reject*) on `evaluator/evaluate_application.php`. The evaluator docket locks read-only and status emails are sent.
6. **Final Executive Sign-Off & Certificate:** When recommended for approval (`status = 'evaluated'`), **Final Executive Sign-Off** unlocks on `admin/application_view.php`. Approved applications appear in the Approved Registry (`admin/approved_applications.php`) and unlock a printable certificate (`applicant/certificate.php`).

---

## Project Structure

```text
zppsu_ipo/
├── index.php                  # Public landing page (70/30 Editorial Hero Hub)
├── about.php                  # Institutional profile, Mission & Vision, core functions
├── services.php               # IP filing services & basic requirements
├── announcements.php          # Public announcements archive with category & pagination
├── announcement.php           # Individual announcement detail page
├── login.php                  # Split institutional sign-in portal
├── register.php               # Centered 3-step email OTP registration wizard
├── register_otp.php           # OTP dispatch, verify & live username check API
├── copy_code.html             # Zero-log one-click OTP Copy Code helper page
├── manifest.webmanifest       # PWA Web App Manifest
├── sw.js                      # Production-safe PWA Service Worker (v1.0.0)
├── offline.html               # Self-contained offline fallback page
├── database.example.php       # Template — copy to database.php (gitignored)
├── .env.example               # Template — copy to .env (gitignored)
├── .htaccess                  # Security headers, PWA MIME/no-cache & file blocks
├── DESIGN_SYSTEM.md           # Full design tokens, typography, & WCAG contrast guide
├── admin/                     # Staff / Administrator portal & assign_evaluator.php
├── evaluator/                 # Technical Evaluator portal & evaluate_application.php
├── applicant/                 # Applicant portal, 4-step wizard & certificate.php
├── includes/                  # Auth, CSRF, helpers, docx_to_pdf.php, mailer, OTP, rate limiter, email templates, layout
├── assets/
│   ├── css/                   # style.css, theme.css, auth.css, public.css, dark_theme.css, quick_tour.css, pwa.css
│   ├── js/                    # main.js, public.js, ipophl_wizard.js, quick_tour.js, pwa.js
│   ├── vendor/                # Self-hosted pinned lucide.min.js (0.469.0) & chart.umd.min.js (4.4.1)
│   └── images/                # Official seal, wordmark, campus/writeshop photos, guide portrait & PWA icons/
├── database/
│   ├── zppsu_ipo_clean.sql    # Single canonical 17-table clean schema (admin account ONLY)
│   └── migrations/            # Incremental idempotent SQL migrations (email/OTP, rate_limits, avatar, soft-delete, session_version, indexes)
└── uploads/
    ├── .htaccess              # Disables script/HTML/SVG execution inside uploads/
    ├── documents/             # Runtime applicant PDFs (gitignored, blocked via .htaccess)
    ├── announcements/         # Runtime announcement banner uploads (gitignored, GD re-encoded)
    └── avatars/               # Runtime user profile pictures (gitignored, GD re-encoded)
```

---

## Troubleshooting

- **Blank styling or broken links:** Confirm `BASE_URL` in `database.php` matches the exact folder name inside `htdocs` (including leading and trailing slashes, e.g., `'/zppsu_ipo/'`).
- **Redirect loop (`ERR_TOO_MANY_REDIRECTS`) when switching between multiple XAMPP apps on `localhost`:** ZPPSU-IPO uses its own isolated `ZPPSU_IPO_SESSID` session cookie and validates canonical roles on redirect. Simply refresh the page if you previously loaded an older build.
- **Word `.docx` conversion error:** Verify PHP's built-in `zip`, `xml`, `dom`, and `zlib` extensions are enabled in `php.ini`. Macro-enabled (`.docm` / `vbaProject.bin`), legacy binary `.doc`, and malformed archives are intentionally blocked for security.
- **Old CSS / JS / Service Worker still showing after update:** Press **`Ctrl + F5`** (hard refresh) or use DevTools → **Application → Service Workers → Unregister** if testing local changes.
- **PWA install button not appearing:** Make sure you are accessing via `http://localhost/zppsu_ipo/` (or `https://` in production) and that Apache `mod_mime` serves `manifest.webmanifest` as `application/manifest+json`.
- **Cannot log in with newly registered account:** Expected behavior — an administrator must approve the account first under **Admin → User Management**.
- **OTP or notification emails not sending:** Check `.env` (`MAIL_ENABLED=true`, valid host/port/App Password, accurate `APP_URL`) and inspect **Admin → Settings → Email Logs** for exact SMTP error details.
- **Database connection failed:** Make sure MySQL is running in XAMPP and `database.php` matches your local `DB_HOST`, `DB_USER`, `DB_PASS`, and `DB_NAME`.

---

## Security Controls & Production Checklist

Built-in backend protections include:
- **Sliding-Window Rate Limiting (`includes/rate_limiter.php`):** DB-backed rate limiting across `login_process.php`, `register_otp.php` (`send_otp`, `verify_otp`, `check_username`), `register_process.php`, profile password changes, application & PDF document uploads, profile avatar uploads, SMTP diagnostic tests, CSV exports, and `includes/view_document.php` (returns HTTP `429` + `Retry-After`).
- **Strict File Upload Validation, Auto-PDF Conversion & Isolation:** Application disclosures accept authentic `.pdf` (`is_uploaded_file`, `%PDF-` header, `%%EOF` trailer, polyglot HTML/PHP scan, strict PDF MIME allowlist) and Word `.docx` (PKZIP magic, OOXML MIME, Zip-bomb entry/size/compression-ratio caps, path-traversal check, VBA macro/executable block, XXE DTD/ENTITY scan — automatically converted to verified `%PDF-1.4` via `includes/docx_to_pdf.php` so raw `.docx` files are never saved to `uploads/`); max 10 files/batch with CSPRNG `.pdf` names. Profile avatars and announcement banners are validated (`finfo` + `getimagesize` + dimension bounds) and re-encoded through PHP GD when enabled to strip EXIF metadata and polyglot payloads; all unlinks are `realpath()`-confined inside `UPLOAD_DIR`; `uploads/.htaccess` blocks active/script extensions & disables PHP execution; `uploads/documents/.htaccess` blocks direct downloads (streamed only via RBAC-protected `includes/view_document.php` with `Content-Security-Policy` & `Cache-Control: no-store`).
- **Self-Hosted Vendor Scripts & Strict CSP:** Lucide and Chart.js are self-hosted locally in `assets/vendor/` (zero external script CDNs), paired with deduplicated `.htaccess` & PHP security headers (`Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, HSTS over HTTPS) and Host/proxy validation (`TRUSTED_PROXIES` / `ALLOWED_HOSTS`).
- **Session & Auth Hardening (`includes/auth.php`, `logout.php`):** App-isolated `ZPPSU_IPO_SESSID` cookie (`use_strict_mode`, `httponly`, `samesite=Lax`, `secure` over HTTPS), idle timeout, canonical role validation in `is_logged_in()`, CSRF-protected `POST` logout and notification actions, atomic OTP attempt reservation, centralized strong password validation + common-password blocklist, live DB role & `session_version` revocation on password change/reset/role change, append-only `admin/audit_logs.php`, and server-side admin password re-authentication on bulk purges.
- **CSV Formula Injection Defense:** Neutralizes leading `=`, `+`, `-`, `@`, `\t`, and `\r` characters across admin and evaluator CSV exports.

Before deploying publicly:
- [ ] Run on a supported PHP version (**PHP 8.3 or 8.4**), with `display_errors=Off` and `expose_php=Off`, and a dedicated least-privilege MySQL user (never `root`).
- [ ] Set `APP_ENV=production`, `APP_URL=https://your-domain/...`, and a fresh 64-char `OTP_SECRET` in `.env`.
- [ ] Replace the starter **`admin`** account password immediately after importing `database/zppsu_ipo_clean.sql`.
- [ ] Keep `MAIL_VERIFY_PEER=true` in `.env`.
- [ ] Confirm `/.env`, `/database/zppsu_ipo_clean.sql`, and `/uploads/documents/` return **403 Forbidden** (or move `.env`, `database/`, and `uploads/documents/` outside the web root).
- [ ] Serve the application over **HTTPS**.
