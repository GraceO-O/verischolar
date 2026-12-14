-- VeriScholar — Large-Scale Data Generation (1,000,000+ Records) using generate_series()
-- Run with: psql -d verischolar -f sql/seed_1m.sql

BEGIN;

-- 1. Seed 50 to 60 realistic PUP Sto. Tomas students per (program, year_section)
WITH first_names AS (
    SELECT ARRAY[
        'Juan', 'Maria', 'Jose', 'Ana', 'Mark', 'Angela', 'John Paul', 'Jasmine',
        'Carlo', 'Katrina', 'Miguel', 'Camille', 'Joshua', 'Clarisse', 'Rafael', 'Nicole',
        'Gabriel', 'Bianca', 'Christian', 'Patricia', 'Daniel', 'Andrea', 'Kevin', 'Trisha',
        'Adrian', 'Bea', 'Vincent', 'Sophia', 'Jericho', 'Mikaela', 'Kenneth', 'Hannah',
        'Angelo', 'Christine', 'Patrick', 'Alyssa', 'Francis', 'Samantha', 'Paolo', 'Denise'
    ] AS arr
),
last_names AS (
    SELECT ARRAY[
        'Dela Cruz', 'Santos', 'Reyes', 'Garcia', 'Mendoza', 'Torres', 'Flores', 'Rivera',
        'Gonzales', 'Bautista', 'Villanueva', 'Ramos', 'Castillo', 'Aquino', 'Fernandez', 'Navarro',
        'Salazar', 'Soriano', 'Mercado', 'Aguilar', 'Pascual', 'Ocampo', 'De Leon', 'Magno',
        'Cabrera', 'Miranda', 'Valdez', 'Corpuz', 'Evangelista', 'Tolentino', 'Manalo', 'Pineda',
        'Serrano', 'Padilla', 'Santiago'
    ] AS arr
),
programs AS (
    SELECT prog, pidx FROM UNNEST(ARRAY['BSIT', 'BPA', 'BSPsy', 'BSED', 'BSECE', 'BSIE', 'BSEE', 'DIT']) WITH ORDINALITY AS t(prog, pidx)
),
sections AS (
    SELECT sec, sidx FROM UNNEST(ARRAY['1-1', '1-2', '2-1', '2-2', '3-1', '3-2', '4-1', '4-2']) WITH ORDINALITY AS t(sec, sidx)
),
roster AS (
    SELECT
        p.prog,
        s.sec,
        slot,
        ROW_NUMBER() OVER (ORDER BY p.pidx, s.sidx, slot) AS gs
    FROM programs p
    CROSS JOIN sections s
    CROSS JOIN LATERAL generate_series(1, 50 + (((p.pidx * 3 + s.sidx) % 11)::INT)) AS slot
)
INSERT INTO students (
    student_no, full_name, email, birthday, address, program, year_section, password_hash, must_change_password
)
SELECT
    '2023-' || LPAD((10000 + r.gs)::TEXT, 5, '0') || '-ST-0',
    INITCAP(fn.arr[1 + ((r.gs - 1) % array_length(fn.arr, 1))]) || ' ' || ln.arr[1 + (((r.gs - 1) / 3 + r.gs) % array_length(ln.arr, 1))],
    LOWER(REPLACE(fn.arr[1 + ((r.gs - 1) % array_length(fn.arr, 1))], ' ', '')) || '.' ||
        LOWER(REPLACE(ln.arr[1 + (((r.gs - 1) / 3 + r.gs) % array_length(ln.arr, 1))], ' ', '')) || '.' || (10000 + r.gs) || '@gmail.com',
    DATE '2001-01-01' + (((r.gs * 7) % 1460)::INT),
    'Brgy. Poblacion ' || (1 + (r.gs % 4)) || ', Sto. Tomas, Batangas',
    r.prog,
    r.sec,
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    0
FROM roster r
CROSS JOIN first_names fn
CROSS JOIN last_names ln
ON CONFLICT DO NOTHING;

-- 2. Ensure at least one scholarship exists if the table is empty
INSERT INTO scholarships (title, provider, description, slots, deadline, applicant_type, status)
SELECT 'PUP Academic Excellence Grant', 'PUP', 'Merit-based scholarship for qualified PUP Sto. Tomas students.', 50, CURRENT_DATE + 60, 'Both', 'open'
WHERE NOT EXISTS (SELECT 1 FROM scholarships);

-- 3. Seed realistic applications linking students to existing scholarships
WITH stu AS (SELECT ARRAY_AGG(id ORDER BY id) AS ids FROM students),
     sch AS (SELECT ARRAY_AGG(id ORDER BY id) AS ids FROM scholarships),
     st_list AS (
         SELECT id, full_name, birthday, COALESCE(address, 'Sto. Tomas, Batangas') AS address, program, year_section,
                ROW_NUMBER() OVER (ORDER BY id) AS rn
         FROM students
     )
INSERT INTO applications (
    student_id, scholarship_id, applicant_type, full_name, birthday, address, program, year_section, status, submitted_at
)
SELECT
    s.id,
    sch.ids[1 + ((gs - 1) % array_length(sch.ids, 1))],
    CASE WHEN gs % 3 = 0 THEN 'Existing' ELSE 'New' END,
    s.full_name,
    s.birthday,
    s.address,
    s.program,
    s.year_section,
    (ARRAY['Submitted', 'Under Review', 'Requirements Verified', 'Forwarded to Providers'])[1 + (gs % 4)],
    NOW() - ((gs % 90) || ' days')::INTERVAL
FROM generate_series(1, 1200) AS gs
JOIN st_list s ON s.rn = 1 + ((gs - 1) % (SELECT COUNT(*) FROM students))
CROSS JOIN sch
ON CONFLICT (student_id, scholarship_id) DO NOTHING;

-- 3b. Seed application_documents and document_files (v1) for every seeded application
WITH inserted_docs AS (
    INSERT INTO application_documents (
        application_id, requirement_id, requirement_name, file_type, status, staff_comment, reviewed_at
    )
    SELECT
        a.id,
        sr.id,
        sr.name,
        sr.file_type,
        CASE
            WHEN a.status IN ('Requirements Verified', 'Forwarded to Providers') THEN 'Verified'
            WHEN a.status = 'Under Review' AND (sr.id % 2 = 0) THEN 'Verified'
            ELSE 'Submitted'
        END,
        CASE
            WHEN a.status IN ('Requirements Verified', 'Forwarded to Providers') THEN 'Verified by OSAS.'
            ELSE NULL
        END,
        CASE
            WHEN a.status IN ('Requirements Verified', 'Forwarded to Providers') THEN a.submitted_at + INTERVAL '1 day'
            ELSE NULL
        END
    FROM applications a
    JOIN scholarship_requirements sr ON sr.scholarship_id = a.scholarship_id AND sr.is_active = 1
    WHERE NOT EXISTS (
        SELECT 1 FROM application_documents d WHERE d.application_id = a.id
    )
    RETURNING id, application_id, requirement_name, file_type
)
INSERT INTO document_files (
    document_id, version_no, original_name, stored_name, mime_type, size_bytes, is_current, uploaded_at
)
SELECT
    d.id,
    1,
    LOWER(REGEXP_REPLACE(d.requirement_name, '[^A-Za-z0-9]+', '_', 'g')) || CASE WHEN d.file_type = 'pdf' THEN '.pdf' ELSE '.jpg' END,
    'seeded_' || md5(d.id::TEXT || '-' || d.application_id::TEXT) || CASE WHEN d.file_type = 'pdf' THEN '.pdf' ELSE '.jpg' END,
    CASE WHEN d.file_type = 'pdf' THEN 'application/pdf' ELSE 'image/jpeg' END,
    102400 + ((d.id * 4096) % 900000),
    1,
    NOW()
FROM inserted_docs d;

-- 4. Generate 1,000,000 realistic audit & activity records in activity_log using generate_series()
WITH app_pool AS (
    SELECT ARRAY_AGG(id ORDER BY id) AS ids FROM applications
),
actors AS (
    SELECT ARRAY['student', 'staff', 'system'] AS arr
),
actions AS (
    SELECT ARRAY['submitted', 'doc_reviewed', 'status_changed', 'doc_replaced', 'reminder_sent'] AS arr
),
docs AS (
    SELECT ARRAY['Certificate of Registration', 'Grade Report', 'Barangay Indigency', 'Valid School ID', 'Income Tax Return'] AS arr
)
INSERT INTO activity_log (application_id, actor_type, actor_id, action, detail, created_at)
SELECT
    ap.ids[1 + ((gs - 1) % array_length(ap.ids, 1))],
    ac.arr[1 + (gs % 3)],
    1 + (gs % 10),
    act.arr[1 + (gs % 5)],
    CASE (gs % 5)
        WHEN 0 THEN 'Application submitted with required documents (batch #' || gs || ').'
        WHEN 1 THEN docs.arr[1 + (gs % 5)] || ': Verified by OSAS reviewer.'
        WHEN 2 THEN 'Status changed from Submitted to Under Review.'
        WHEN 3 THEN docs.arr[1 + (gs % 5)] || ': new file uploaded (version ' || (2 + (gs % 3)) || ').'
        ELSE 'OSAS sent a reminder: Please complete your remaining requirements.'
    END,
    NOW() - (((gs % 180) * INTERVAL '1 day') + ((gs % 86400) * INTERVAL '1 second'))
FROM generate_series(1, 1000000) AS gs
CROSS JOIN app_pool ap
CROSS JOIN actors ac
CROSS JOIN actions act
CROSS JOIN docs;

COMMIT;

ANALYZE students;
ANALYZE applications;
ANALYZE activity_log;

SELECT
    (SELECT COUNT(*) FROM students) AS total_students,
    (SELECT COUNT(*) FROM applications) AS total_applications,
    (SELECT COUNT(*) FROM activity_log) AS total_activity_logs,
    pg_size_pretty(pg_total_relation_size('activity_log')) AS activity_log_size;
