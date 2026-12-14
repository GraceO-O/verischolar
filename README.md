# VeriScholar

Scholarship Application Document Submission and Monitoring System for **PUP – Sto. Tomas Campus (OSAS)**.

VeriScholar streamlines scholarship announcements, student document submissions, versioned requirement corrections, OSAS verification workflows, and automated email notifications on top of a least-privilege PostgreSQL architecture.

---

## Key Features

### Student Portal (`student/`)
* **Browse Scholarships:** View available scholarships grouped by provider/category with slots, deadlines, and required documents.
* **OTP Account Registration & Password Reset:** Email-verified signup and password recovery (`signup_otps`) with login rate-limiting (`login_attempts`).
* **Online Application & File Upload:** Submit applications with PDF/image requirement uploads (up to `MAX_UPLOAD_BYTES`, default 5 MB) stored securely outside direct web listing (`uploads/` + `download.php`).
* **Application Tracking & Resubmission:** Track application progress (`Submitted` → `Under Review` → `Requirements Verified` → `Forwarded to Providers`) and re-upload corrected documents when marked `Needs Correction`.
* **In-App & Email Notifications:** Real-time notification bell plus queued email alerts.

### OSAS Staff & Admin Portal (`staff/`)
* **Scholarship & Category Management:** Create, edit, and close scholarships; manage provider categories and crop/upload provider cover banners.
* **Applicant & Document Review:** Search/filter applicants, preview uploaded PDFs/images inline, mark individual documents `Verified` or `Needs Correction` with remarks, and advance application statuses.
* **Provider Forwarding & CSV Export:** Record batches forwarded to external scholarship providers (`provider_submissions`) and export applicant data.
* **Monitoring & Audit (`staff/monitoring/monitor.php`):** Inspect live database statistics, activity logs, triggers, and email queue status.

### Database & Security Architecture
* **Connection-Level Least Privilege (`sql/roles.sql` + `includes/core/db.php`):** Connects directly as the lowest-privilege PostgreSQL role matching the active PHP session (`verischolar_guest`, `verischolar_student`, `verischolar_staff`, or `verischolar_admin`) — never using the `postgres` superuser for web traffic.
* **PostgreSQL Routines & Automation:** Stored functions (`sql/functions.sql`), stored procedures (`sql/procedures.sql`), triggers (`sql/triggers.sql`), and performance indexes (`sql/indexes_and_benchmarks.sql`).
* **Security Hardening:** Prepared PDO statements, CSRF tokens, strict session cookies, `httponly` + `samesite=Lax`, security headers (`X-Frame-Options`, `X-Content-Type-Options`), and Apache `uploads/.htaccess` protection.

---

## Requirements

From [composer.json](composer.json):
* **PHP `>= 8.1`** with these extensions enabled in `php.ini`:
  * `pdo_pgsql`
  * `mbstring`
  * `openssl`
  * `fileinfo`
  * `ctype`
* **PostgreSQL `14+`** (with `psql` CLI and/or **pgAdmin**)
* **Composer**
* **Web Server:** Apache (XAMPP / Laragon) or PHP built-in server for local development

---

## Setup Guide (Fresh Clone)

### 1. Clone the repository
```bash
git clone <repository-url>
cd verischolar
```

### 2. Install PHP dependencies
`vendor/` is gitignored, so install PHPMailer and generate the autoloader:
```bash
composer install
```

### 3. Create the PostgreSQL database
Using **pgAdmin** or `psql`:
```sql
CREATE DATABASE verischolar;
```

### 4. Configure application & mail settings
`config/config.php` and `config/mail_config.php` are gitignored so credentials are never committed.

1. Copy [config/config.php.example](config/config.php.example) to `config/config.php`:
   * Set `DB_HOST`, `DB_PORT`, and `DB_NAME`.
   * Keep or customize the least-privilege role credentials (`DB_GUEST_*`, `DB_STUDENT_*`, `DB_STAFF_*`, `DB_USER`/`DB_PASS`).
2. Copy [config/mail_config.php.example](config/mail_config.php.example) to `config/mail_config.php`:
   * Enter your SMTP host/port, Gmail address, Gmail App Password, and `APP_PUBLIC_URL`.

### 5. Initialize schema, routines, and roles
You have two options:

#### Option A: Fresh database from repository SQL files
1. Run the core schema and SQL modules **in order** (as a PostgreSQL superuser like `postgres` via `psql` or pgAdmin Query Tool):
   ```bash
   psql -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U postgres -d verischolar -f database.sql
   psql -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U postgres -d verischolar -f sql/roles.sql
   ```
2. Then run the one-click updater to apply migrations, functions, procedures, triggers, and indexes:
   * **Windows:** double-click [update_db.bat](update_db.bat)
   * **CLI:** `php scripts/update_db.php`

#### Option B: Restore from a team `.sql` database dump
If you received a `.sql` backup dump separately from a teammate:
1. Restore the dump into your `verischolar` database using `psql` or pgAdmin.
2. Run [sql/roles.sql](sql/roles.sql) as `postgres` so all 4 least-privilege roles exist with matching passwords:
   ```bash
   psql -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U postgres -d verischolar -f sql/roles.sql
   ```
3. Run [update_db.bat](update_db.bat) (or `php scripts/update_db.php`) to ensure all latest SQL scripts are synced.

### 6. Create an initial OSAS Admin account (fresh DB only)
If you started from Option A without a dump, create your first admin user:
```bash
php scripts/create_admin.php
```

### 7. Run the application
* **PHP built-in server:**
  ```bash
  php -S localhost:8080
  ```
  Open `http://localhost:8080`.
* **Apache (XAMPP / Laragon):**
  Place the `verischolar` folder inside `htdocs/` (or `www/`) and open `http://localhost/verischolar`.

*(On Linux/macOS, ensure `uploads/` and `images/` are writable by the web server user.)*

---

## Least-Privilege Database Roles

[sql/roles.sql](sql/roles.sql) revokes default `PUBLIC` privileges on the `public` schema and creates four non-superuser roles. [includes/core/db.php](includes/core/db.php) connects directly as the role matching the current session:

| Session State | PostgreSQL Role | Default Password | Scope |
| :--- | :--- | :--- | :--- |
| Unauthenticated / Public | `verischolar_guest` | `guestme!` | Public scholarships/providers, login, student OTP signup |
| Logged-in Student | `verischolar_student` | `studentme!` | Own applications, documents, notifications (no access to `staff`) |
| Logged-in OSAS Staff | `verischolar_staff` | `staffme!` | Review documents/applications, manage scholarships (no direct `DELETE` on students/applications) |
| Logged-in OSAS Admin / CLI | `verischolar_admin` | `adminme!` | Full application-level privileges (still non-superuser) |

> **Security note:** Change the default `<role>me!` passwords in both [sql/roles.sql](sql/roles.sql) and `config/config.php` before deploying to production.

---

## Updating Your Database After Pulling Changes

Whenever new SQL updates are pulled from Git:
* **Windows:** Double-click [update_db.bat](update_db.bat)
* **Terminal:** `php scripts/update_db.php`

This runs the migration, function, procedure, trigger, and index scripts in order against your configured database.

---

## Background Email Queue

Outgoing notifications and OTPs are stored in `email_queue`. You can process pending/retry emails on a schedule (e.g., Windows Task Scheduler or cron) with:
```bash
php scripts/process_email_queue.php
```

---

## Project Structure

```text
verischolar/
├── assets/          # Stylesheets (style.css, responsive.css, scholarship-*.css) & JS
├── config/          # config.php.example, mail_config.php.example (real configs gitignored)
├── docs/            # System design docs, draw.io diagram, and HA setup guide
├── images/          # Logos, provider banners, and scholarship cover assets
├── includes/        # Core helpers (db.php, auth.php, helpers.php), layout, services
├── scripts/         # CLI utilities: create_admin.php, update_db.php, process_email_queue.php
├── sql/             # roles.sql, functions.sql, procedures.sql, triggers.sql, indexes, updates
├── staff/           # OSAS staff & admin pages (scholarships, applicants, monitoring, account)
├── student/         # Student portal pages (auth, profile, apply, my_applications)
├── uploads/         # Uploaded requirement files (gitignored; hardened with .htaccess)
├── database.sql     # Base PostgreSQL schema
├── migrations.sql   # Incremental schema migrations
├── update_db.bat    # One-click Windows database updater
└── composer.json    # PHP version, extension requirements, and PHPMailer dependency
```

---

## Additional Documentation
* **System Design:** [docs/system_design.md](docs/system_design.md) · [docs/system_design.drawio](docs/system_design.drawio)
* **High Availability (Primary/Standby Replication):** [docs/ha_setup.md](docs/ha_setup.md)
