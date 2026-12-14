VERISCHOLAR - PRIVACY NOTICE AND PASSWORD VISIBILITY UPDATE

1. Landing page / About page
- The "What is VeriScholar?" link is directly below the Student and OSAS Staff role buttons.
- The About page introduces the system first, explains how it helps, shows five team photo slots, and ends with the Development Team / Developers recognition.
- Add photos to images/team/member-1.jpg through member-5.jpg. Replace the placeholder names in about.php.

2. Student account registration privacy consent
- The registration form contains a scrollable Data Privacy Notice and Terms of Use.
- The agreement checkbox starts unchecked and disabled. It becomes available only after the user scrolls to the bottom of the notice.
- The Create Account button remains disabled until the checkbox is checked.
- The server also rejects signup submissions without the required privacy_ack value.
- The acceptance timestamp and notice version are saved with the student record.

3. Existing PostgreSQL database
- Run migrations.sql on the existing VeriScholar database before using the updated registration flow.
- This adds privacy_accepted_at and privacy_policy_version to students.
- Fresh installations receive these columns from database.sql.

4. Password visibility
- An eye button is automatically added to every input[type=password] on pages using the shared layout footer, including student/staff login, registration, password reset, profile password changes, and staff account creation.
- Clicking the eye toggles between showing and hiding the entered password.

Note: The notice is a system-level explanation and should be reviewed/approved by the university's designated privacy officer or OSAS before production use. It does not replace the official PUP privacy policy.
