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
- **Authentication, Email OTP & Admin Approval Gate (`login.php`, `register.php`)**
  - Side-by-side split institutional sign-in portal and centered 3-step registration wizard (`1. Verify email via 6-digit OTP` → `2. Personal info` → `3. Password & review`).
  - Newly registered accounts require **Staff / Administrator verification** (`is_verified = 1`) before signing in and receive an automated approval email once verified.
- **Three Consolidated Role Portals (Strict RBAC)**
  1. **Staff / Administrator (`admin/`):** 9-column filterable applications directory, two-step **Ready to Assign** evaluator workflow (`application_view.php` → `assign_evaluator.php`) with post-assignment read-only lock and dual email notifications (evaluator + applicant), final executive sign-off, user verification/approval management, announcements manager with image uploads & categories, audit logs, Chart.js analytics, CSV export, printable reports, and SMTP/email routing settings.
  2. **Technical Evaluator (`evaluator/`):** Isolated queue of assigned applications, editorial examination docket with inline PDF preview modal, and two-step **Ready to Evaluate** workflow (`evaluation_view.php` → `evaluate_application.php`) offering three formal determinations (*Recommending Approval*, *Return for Revision*, *Disqualify / Reject* with mandatory RA 8293 legal reference) and post-evaluation read-only lock.
  3. **Applicant (`applicant/`):** Status-tabbed filings dashboard, dedicated filing guide + 4-step **Submit Application** modal wizard with mandatory `.pdf` upload validation across all steps, inline document preview, personal analytics tab, and printable Certificate of Approval (`certificate.php`).
- **Accessibility & Dark Mode**
  - Light and warm graphite dark theme toggle persisted via `localStorage`, WAI-ARIA dialogs/alertdialogs with focus trapping and keyboard navigation, skip-to-content links, and WCAG AA/AAA verified contrast tokens (documented in [`DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md)).

---

## Prerequisites

- **XAMPP** (recommended on Windows/macOS/Linux) — or any stack providing:
  - **Apache** (`mod_rewrite` / `.htaccess` enabled)
  - **PHP 8.0+** with `mysqli`, `openssl`, `mbstring`, `fileinfo`, and `json` extensions enabled (included by default in XAMPP)
  - **MariaDB 10.4+** or **MySQL 8.0+**
- **Git** (to clone the repository)
- *(Optional)* An SMTP account (Gmail App Password, Outlook/M365, Brevo, Mailtrap, or local [Mailpit](https://mailpit.axllent.org/)) for registration OTPs and automated email notifications.

---

## Local Setup Instructions (XAMPP)

### 1. Clone the Repository into `htdocs`

Open PowerShell / Terminal and clone directly into your XAMPP web root (`d:\xampp\htdocs` or `C:\xampp\htdocs`):

```bash
cd /path/to/xampp/htdocs
git clone https://github.com/tam-prog-jpeg/tamtam.git zppsu_ipo
cd zppsu_ipo
```

> **Note:** Naming the folder `zppsu_ipo` matches the default `BASE_URL` (`/zppsu_ipo/`). If you use a different folder name, update `BASE_URL` in `database.php` and `APP_URL` in `.env` accordingly.

---

### 2. Start Apache & MySQL

Open the **XAMPP Control Panel** and start both **Apache** and **MySQL**.

---

### 3. Create & Import the Database

Create a database named `zppsu_ipo` (`utf8mb4_unicode_ci`), then import the base schema **and** the email/OTP migration:

#### Option A — phpMyAdmin (Browser)
1. Visit `http://localhost/phpmyadmin`.
2. Click **New**, create database **`zppsu_ipo`** with collation `utf8mb4_unicode_ci`.
3. Select `zppsu_ipo` → **Import** → choose **`database/full_schema.sql`** → click **Import / Go**.
4. Import **`database/migrations/2026_12_email_and_otp.sql`**.
5. Import **`database/migrations/2026_12_security_hardening.sql`** *(adds `rate_limits` table for login & API throttling; also auto-created idempotently on first use)*.
6. Import **`database/migrations/2026_12_avatar_onboarding.sql`** *(adds `users.avatar_prompt_seen` for the one-time first-login profile photo modal; also auto-created idempotently on first login)*.
7. Import **`database/migrations/2026_12_user_soft_delete.sql`** *(adds `users.deleted_at` and `users.deleted_by` for reversible soft deletion of accounts while preserving IP filings and audit trails; also auto-created idempotently on first use)*.

#### Option B — Command Line (PowerShell / Bash)

```powershell
# Windows XAMPP example (adjust drive letter if installed on C:\)
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS zppsu_ipo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content "database\full_schema.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_email_and_otp.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_security_hardening.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_avatar_onboarding.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
Get-Content "database\migrations\2026_12_user_soft_delete.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root zppsu_ipo
```

*(If your local MySQL `root` user has a password, add `-p` to each command. On fresh clones upgrading an older `zppsu_ipo.sql` dump, also verify `announcements` has a `category` column: `ALTER TABLE announcements ADD COLUMN IF NOT EXISTS category VARCHAR(60) NOT NULL DEFAULT 'Official Notice' AFTER title;`.)*

---

### 4. Configure Database Connection (`database.php`)

Copy `database.example.php` to `database.php` (never commit `database.php` — it is ignored by `.gitignore`):

```powershell
Copy-Item database.example.php database.php
```

Open `database.php` and verify your local credentials and base path:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'zppsu_ipo');

// Match your folder name inside htdocs (leading & trailing slash required)
define('BASE_URL', '/zppsu_ipo/');
```

---

### 5. Configure Environment & SMTP Email (`.env`)

Copy `.env.example` to `.env` (never commit `.env` — it is ignored by `.gitignore` and blocked from HTTP access by `.htaccess`):

```powershell
Copy-Item .env.example .env
```

Generate a secure random `OTP_SECRET` (64 hex chars):

```powershell
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Edit `.env` and fill in:

| Variable | Description | Example |
| :--- | :--- | :--- |
| `APP_URL` | Base URL for links inside outbound emails | `http://localhost/zppsu_ipo` |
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

> **Tip for Gmail SMTP:** Enable 2-Step Verification on your Google account, then create an **App Password** under *Google Account → Security → App Passwords*. Do not use your normal Gmail password.
>
> **Tip for Offline Testing:** Run [Mailpit](https://mailpit.axllent.org/) or Mailtrap and set `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, `MAIL_ENCRYPTION=none`.

---

### 6. Verify Upload Directories & PHP Limits

Ensure Apache/PHP has read/write access to:
- `uploads/documents/` (applicant `.pdf` disclosures — blocked from direct HTTP download via `.htaccess`)
- `uploads/announcements/` (public announcement banner images)
- `uploads/avatars/` (user profile pictures for Admin, Evaluator, and Applicant accounts)

*(Both directories are pre-created via `.gitkeep` and protected against script execution by `uploads/.htaccess`.)*

If applicants upload PDFs close to `10 MB`, check `php.ini` (`XAMPP → Apache → Config → PHP (php.ini)`):

```ini
upload_max_filesize = 16M
post_max_size = 20M
```

Restart **Apache** after editing `php.ini`.

---

### 7. Open the Portal

Visit:
- **Public Website:** `http://localhost/zppsu_ipo/`
- **Sign-In Portal:** `http://localhost/zppsu_ipo/login.php`
- **Applicant Registration:** `http://localhost/zppsu_ipo/register.php` *(pass `?type=Student` to include/preselect Student affiliation)*

---

## Default Starter Accounts (`full_schema.sql`)

If you imported `database/full_schema.sql`, three pre-verified starter accounts are created with the password **`password`**:

| Role | Username | Email | Password |
| :--- | :--- | :--- | :--- |
| **Staff / Administrator** | `admin` | `admin@zppsu.edu.ph` | `password` |
| **Technical Evaluator** | `evaluator` | `evaluator@zppsu.edu.ph` | `password` |
| **Applicant** | `applicant` | `applicant@zppsu.edu.ph` | `password` |

> **Important:** Change all starter passwords immediately after logging in. For emergency password recovery, `database/emergency_reset_admin.php` is locked to **CLI-only** (HTTP requests return `403 Forbidden`):
> ```powershell
> php database/emergency_reset_admin.php admin YourNewStrongPassword
> ```
> Remove or archive the file on production servers when not needed.

---

## Typical End-to-End Workflow

1. **Register & Verify Email:** An applicant creates an account at `register.php` using a 6-digit email OTP. The account starts as **Pending Approval** (`is_verified = 0`) and cannot log in yet.
2. **Approve Account:** `Staff / Administrator` approves the applicant in `admin/users.php` (or `admin/applicants.php`). An automated verification email is dispatched.
3. **Submit Filing:** The applicant signs in and submits an IP disclosure + mandatory `.pdf` attachment via the 4-step wizard (`applicant/submit_application.php`).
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
├── database.example.php       # Template — copy to database.php (gitignored)
├── .env.example               # Template — copy to .env (gitignored)
├── .htaccess                  # Blocks direct HTTP access to .env & .sql files
├── DESIGN_SYSTEM.md           # Full design tokens, typography, & WCAG contrast guide
├── admin/                     # Staff / Administrator portal & assign_evaluator.php
├── evaluator/                 # Technical Evaluator portal & evaluate_application.php
├── applicant/                 # Applicant portal, 4-step wizard & certificate.php
├── includes/                  # Auth, CSRF, helpers, mailer, OTP, email templates, layout
├── assets/
│   ├── css/                   # style.css, theme.css, auth.css, public.css
│   ├── js/                    # main.js, public.js
│   └── images/                # Official seal, wordmark, campus ICT photo, president banner
├── database/
│   ├── full_schema.sql        # Base tables, starter roles, colleges, & default accounts
│   ├── migrations/            # 2026_12_email_and_otp.sql (OTP + email audit logs)
│   └── emergency_reset_admin.php
└── uploads/
    ├── .htaccess              # Disables script execution inside uploads/
    ├── documents/             # Runtime applicant PDFs (gitignored)
    └── announcements/         # Runtime announcement banner uploads (gitignored)
```

---

## Troubleshooting

- **Blank styling or broken links:** Confirm `BASE_URL` in `database.php` matches the exact folder name inside `htdocs` (including leading and trailing slashes, e.g., `'/zppsu_ipo/'`).
- **Old CSS / fonts still showing after update:** Press **`Ctrl + F5`** (hard refresh) to clear browser cache.
- **Cannot log in with newly registered account:** Expected behavior — an administrator must approve the account first under **Admin → User Management**.
- **OTP or notification emails not sending:** Check `.env` (`MAIL_ENABLED=true`, valid host/port/App Password) and inspect **Admin → Settings → Email Logs** for exact SMTP error details.
- **Database connection failed:** Make sure MySQL is running in XAMPP and `database.php` matches your local `DB_HOST`, `DB_USER`, `DB_PASS`, and `DB_NAME`.

---

## Security Controls & Production Checklist

Built-in backend protections include:
- **Brute-Force Rate Limiting (`includes/rate_limiter.php`):** DB-backed sliding-window throttling on `login_process.php` (5 attempts / 15 min per account, 20 / 15 min per IP + constant-time bcrypt check + failed-login audit logs) and `register_otp.php` `check_username` (30 checks / 5 min per IP → HTTP `429` + `Retry-After`).
- **Confidential PDF Isolation:** `uploads/documents/.htaccess` blocks direct unauthenticated HTTP downloads; all PDFs stream strictly through RBAC-protected `includes/view_document.php` with `Cache-Control: no-store`.
- **Database Directory Lockdown:** `database/.htaccess` blocks direct HTTP access to schemas/migrations, and `database/emergency_reset_admin.php` enforces `PHP_SAPI === 'cli'`.
- **Session Hardening (`includes/auth.php`):** `use_strict_mode`, `httponly`, `samesite=Lax`, automatic `secure` flag over HTTPS, configurable idle timeout, session ID rotation on forced logout, live deleted/revoked/deactivated account checks, and `Cache-Control: no-store` on authenticated views.
- **HTTP Security Headers (`.htaccess` & PHP):** `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, and conditional `Strict-Transport-Security` over HTTPS.
- **CSV Formula Injection Defense:** Neutralizes leading `=`, `+`, `-`, `@`, `\t`, and `\r` characters across admin and evaluator CSV exports.

Before deploying publicly:
- [ ] Set `APP_ENV=production` and a fresh 64-char `OTP_SECRET` in `.env`.
- [ ] Replace all starter account passwords (`admin`, `evaluator`, `applicant`).
- [ ] Delete or move `database/emergency_reset_admin.php` outside the web root.
- [ ] Keep `MAIL_VERIFY_PEER=true` in `.env`.
- [ ] Confirm `/.env`, `/database/full_schema.sql`, `/database/emergency_reset_admin.php`, and `/uploads/documents/` return **403 Forbidden**.
- [ ] Serve the application over **HTTPS** and update `APP_URL` in `.env`.
