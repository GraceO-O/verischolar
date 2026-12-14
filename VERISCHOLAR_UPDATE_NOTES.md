# VeriScholar requested updates

This build applies the requested UI and workflow changes to the latest uploaded VeriScholar project.

## Main changes
- Requirement change notifications identify the scholarship and list added, removed, renamed, and accepted-format changes in both in-app notifications and email.
- Existing application document rows are synchronized with edited requirement names and formats. Format changes trigger a resubmission request.
- Inactive/removed requirements are hidden from the student's existing application details.
- Staff cannot change a document's review status when there is no current uploaded file; bulk verification is disabled when any current file is missing.
- Qualified Send Update requires a Messenger group link.
- Student account table header shows the registered total, e.g. `Registered (16)`.
- Applicant status filters distinguish `Waiting for Resubmission` from `Needs Resubmission`.
- Scholarship category delete controls were removed; category editing is available below the category list.
- XLSX export and provider submission include only applicants whose active requirements are all verified and have current files. Export columns include active requirements only.
- Clear All Notifications deletes all notifications for the logged-in student and returns to My Applications. The unread badge displays `99+` above 99.
- Added a What is VeriScholar page with five team photo slots. Place team photos at `images/team/member-1.jpg` through `images/team/member-5.jpg`, and replace the placeholder names in `about.php`.
- Successful provider forwarding automatically closes the scholarship category.

## Validation
- PHP syntax check passed for all 122 PHP files.
- Live database, actual email delivery, and browser workflow tests were not run in this environment.
- No database migration is included for these changes; the existing schema columns/tables are used.
