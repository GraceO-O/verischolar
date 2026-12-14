-- VeriScholar — Idempotent Migration Script for Existing PostgreSQL Databases
-- Run with: psql -d verischolar -f migrations.sql

BEGIN;

-- 1. Students: must_change_password + case-insensitive uniqueness
ALTER TABLE students
    ADD COLUMN IF NOT EXISTS must_change_password SMALLINT NOT NULL DEFAULT 0;

-- Record the student's explicit acceptance of the VeriScholar privacy notice.
ALTER TABLE students
    ADD COLUMN IF NOT EXISTS privacy_accepted_at TIMESTAMP,
    ADD COLUMN IF NOT EXISTS privacy_policy_version VARCHAR(20);

-- Resubmission workflow and student notification links.
ALTER TABLE applications
    ADD COLUMN IF NOT EXISTS resubmission_requested_at TIMESTAMP,
    ADD COLUMN IF NOT EXISTS resubmission_completed_at TIMESTAMP;
ALTER TABLE notifications
    ADD COLUMN IF NOT EXISTS link_url VARCHAR(500);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'students_must_change_password_check'
    ) THEN
        ALTER TABLE students
            ADD CONSTRAINT students_must_change_password_check CHECK (must_change_password IN (0, 1));
    END IF;
END $$;

CREATE UNIQUE INDEX IF NOT EXISTS idx_students_email_lower ON students (LOWER(email));
CREATE UNIQUE INDEX IF NOT EXISTS idx_students_no_lower    ON students (LOWER(student_no));

-- 2. Staff: role column (promote earliest existing staff member to admin if none exists)
ALTER TABLE staff
    ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'staff';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'staff_role_check'
    ) THEN
        ALTER TABLE staff
            ADD CONSTRAINT staff_role_check CHECK (role IN ('admin', 'staff'));
    END IF;
END $$;

UPDATE staff
SET role = 'admin'
WHERE id = (SELECT MIN(id) FROM staff)
  AND NOT EXISTS (SELECT 1 FROM staff WHERE role = 'admin');

-- 3. Document files: enforce single current version per document
CREATE UNIQUE INDEX IF NOT EXISTS idx_doc_files_one_current
    ON document_files (document_id) WHERE is_current = 1;

-- 4. Signup OTPs: per-email rate limit lookup
CREATE INDEX IF NOT EXISTS idx_signup_otps_email_sent
    ON signup_otps (LOWER(email), last_sent_at DESC);

-- 5. Email queue for non-blocking notifications & bulk reminders
CREATE TABLE IF NOT EXISTS email_queue (
    id         SERIAL PRIMARY KEY,
    to_email   VARCHAR(190) NOT NULL,
    to_name    VARCHAR(150) NOT NULL,
    subject    VARCHAR(255) NOT NULL,
    body_html  TEXT         NOT NULL,
    body_text  TEXT         NOT NULL,
    attempts   INT          NOT NULL DEFAULT 0,
    last_error TEXT,
    sent_at    TIMESTAMP,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_email_queue_pending
    ON email_queue (attempts, created_at) WHERE sent_at IS NULL;

COMMIT;

-- 6. Round 2: Providers table, TEXT columns, and program/section index
CREATE INDEX IF NOT EXISTS idx_students_program_section ON students (program, year_section);

CREATE TABLE IF NOT EXISTS providers (
    id           SERIAL PRIMARY KEY,
    name         VARCHAR(150) NOT NULL UNIQUE,
    cover_image  VARCHAR(255),
    banner_image VARCHAR(255),
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE scholarships
    ADD COLUMN IF NOT EXISTS provider_id INT REFERENCES providers(id) ON DELETE SET NULL;

INSERT INTO providers (name)
SELECT DISTINCT TRIM(provider)
FROM scholarships
WHERE provider IS NOT NULL AND TRIM(provider) <> ''
ON CONFLICT (name) DO NOTHING;

UPDATE scholarships s
SET provider_id = p.id
FROM providers p
WHERE s.provider_id IS NULL
  AND s.provider IS NOT NULL
  AND TRIM(s.provider) = p.name;

ALTER TABLE activity_log ALTER COLUMN detail TYPE TEXT;
ALTER TABLE notifications ALTER COLUMN message TYPE TEXT;

-- 7. Rename the last application status "Forwarded to PUP Main Campus" -> "Forwarded to Providers"
--    Run this once on an existing database (a fresh install from database.sql already has the new name).
DO $$
DECLARE c TEXT;
BEGIN
    FOR c IN
        SELECT conname FROM pg_constraint
        WHERE conrelid = 'applications'::regclass AND contype = 'c'
          AND pg_get_constraintdef(oid) LIKE '%Forwarded to%'
    LOOP
        EXECUTE format('ALTER TABLE applications DROP CONSTRAINT %I', c);
    END LOOP;
END $$;

UPDATE applications SET status = 'Forwarded to Providers' WHERE status = 'Forwarded to PUP Main Campus';

ALTER TABLE applications
    ADD CONSTRAINT applications_status_check CHECK (status IN (
        'Submitted', 'Under Review', 'Action Required', 'Requirements Complete', 'Requirements Verified', 'Forwarded to Providers'
    ));

-- 8. Students log in with their email: student number is no longer collected
ALTER TABLE students ALTER COLUMN student_no DROP NOT NULL;

-- applicant search now matches the student's name or email (same return columns as before)
CREATE OR REPLACE FUNCTION fn_search_applicants(
    p_scholarship_id INT,
    p_query          TEXT DEFAULT '',
    p_status         TEXT DEFAULT '',
    p_limit          INT  DEFAULT 25,
    p_offset         INT  DEFAULT 0
)
RETURNS TABLE (
    id             INT,
    student_id     INT,
    scholarship_id INT,
    applicant_type VARCHAR,
    full_name      VARCHAR,
    birthday       DATE,
    address        VARCHAR,
    program        VARCHAR,
    year_section   VARCHAR,
    status         VARCHAR,
    staff_message  VARCHAR,
    submitted_at   TIMESTAMP,
    updated_at     TIMESTAMP,
    student_no     VARCHAR,
    doc_total      BIGINT,
    doc_ok         BIGINT,
    total_count    BIGINT
)
LANGUAGE sql
STABLE
SECURITY DEFINER
AS $$
    SELECT
        a.id, a.student_id, a.scholarship_id, a.applicant_type,
        a.full_name, a.birthday, a.address, a.program, a.year_section,
        a.status, a.staff_message, a.submitted_at, a.updated_at,
        st.student_no,
        (SELECT COUNT(*) FROM application_documents d JOIN scholarship_requirements sr ON sr.id=d.requirement_id AND sr.is_active=1 WHERE d.application_id = a.id) AS doc_total,
        (SELECT COUNT(*) FROM application_documents d JOIN scholarship_requirements sr ON sr.id=d.requirement_id AND sr.is_active=1 WHERE d.application_id = a.id AND d.status = 'Verified') AS doc_ok,
        COUNT(*) OVER() AS total_count
    FROM applications a
    JOIN students st ON st.id = a.student_id
    WHERE a.scholarship_id = p_scholarship_id
      AND (COALESCE(p_status, '') = '' OR a.status = p_status)
      AND (
            COALESCE(TRIM(p_query), '') = ''
            OR a.full_name ILIKE '%' || TRIM(p_query) || '%'
            OR st.email ILIKE '%' || TRIM(p_query) || '%'
      )
    ORDER BY a.submitted_at DESC
    LIMIT GREATEST(p_limit, 1)
    OFFSET GREATEST(p_offset, 0);
$$;
