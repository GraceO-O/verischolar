# VeriScholar update notes

## Database update

On an existing PostgreSQL database, run these scripts from the project root in this order if they have not already been applied:

1. `sql/update_status_workflow.sql`
2. `sql/update_send_update.sql`
3. `sql/feature_updates_2026.sql`

The new feature migration adds existing-scholarship signup fields and resubmission tracking fields. Back up the database before applying migrations.

## Changes included

- Applicant list: A–Z name sorting, status filters including resubmission/provider states, provider-submission status labels, and export download confirmation.
- Send Update: Need Resubmission option with requirement checkboxes and a staff note; selected requirements are flagged for correction, the application returns to Under Review, and the student is notified.
- Student application: separate Requirements Need to Resubmit panel, upload/resubmit controls, updated resubmission messaging, and forwarded-step checkmark.
- Provider forwarding: resubmission tracking supports Waiting for Resubmission and Already Complied states; forwarding closes the application in the applicant-list display.
- XLSX: adds a No. column and replaces embedded document images with direct file hyperlinks.
- Student notifications: 99+ badge cap and Clear All action.
- Student signup: asks whether the student has an existing scholarship and records provider, title, start year, and end year.
- Student login: Forgot Password flow using a time-limited email code.
- Staff accounts: program, year, and existing-scholarship filters plus total student count and row numbering.
- Scholarship category management: staff can edit category name and cover image.
- Scholarship cards and modal: available slots are calculated as configured slots minus submitted applications.

## Validation

PHP syntax checks passed for the project PHP files, JavaScript syntax checks passed for the edited scripts, and the XLSX hyperlink XML was smoke-tested. The application still needs to be tested against your actual PostgreSQL database and configured SMTP account.
