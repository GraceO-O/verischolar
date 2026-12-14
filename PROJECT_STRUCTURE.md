# VeriScholar Project Structure

- `staff/` – OSAS staff entry points; implementation files are grouped into `account/`, `scholarships/`, `applicants/`, `monitoring/`, `exports/`, and `auth/`.
- `student/` – student entry points; implementation files are grouped into `account/`, `applications/`, and `notifications/`.
- `includes/` – shared PHP functions, layouts, authentication helpers, notifications, uploads, and export utilities.
- `config/` – database and application configuration.
- `assets/css/`, `assets/js/` – stylesheets and JavaScript.
- `images/` – logos, covers, banners, and other image assets.
- `uploads/` – uploaded applicant documents.
- `sql/` – database functions, triggers, indexes, procedures, and updates.
- `scripts/` – maintenance and setup scripts.
- `docs/` – project documentation.
- `vendor/` – Composer dependencies.

The PHP files left directly inside `staff/` and `student/` are compatibility entry points. They preserve existing URLs and form actions while loading the implementation from its categorized subfolder. Keep them in place unless all links and deployment routes are updated together.

## Compatibility entry points
All feature pages are stored directly in their respective feature folders. Internal links, form actions, and redirects point to those organized paths; duplicate compatibility entry points have been removed.

## Composer dependencies
The single canonical Composer dependency folder is `/vendor`. The redundant `assets/vendor` copy has been removed.


## Includes organization

Shared PHP modules are grouped by responsibility:

- `includes/core/` – database connection, helpers, authentication, uploads, and notifications.
- `includes/layout/` – shared page header/footer and notification bell.
- `includes/applicants/` – applicant matching and XLSX applicant record generation.
- `includes/scholarships/` – reusable scholarship grid.
- `includes/services/` – mailer, email queue, and XLSX writer.
- `includes/functions.php` – intentionally retained bootstrap facade loaded by `config/config.php`; it is not a duplicate implementation.

The CSS files are split under `assets/css/`; `style.css` remains the entry point and imports them in cascade order.
