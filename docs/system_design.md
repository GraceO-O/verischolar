# IV. Proposed System Design — VeriScholar

**System:** VeriScholar — Scholarship Application Document Submission and Monitoring System  
**Institution:** Polytechnic University of the Philippines – Sto. Tomas Campus (Office of Student Affairs and Services)

---

## A. System & Frontend Design

### System Flowchart

The flowchart below illustrates the complete end-to-end user flow across the **Student Portal** and **OSAS Staff Portal**, starting from `index.php`.

```mermaid
flowchart TD
    Start(["Start: index.php"]) --> Role{"Select Role"}

    Role -->|Student| SHome["student/home.php (Browse Scholarships)"]
    SHome --> SDetail["Open Scholarship Detail Modal"]
    SDetail --> SAuthCheck{"Logged In?"}
    SAuthCheck -->|No| SAuth["student/auth.php (Login or Signup + OTP)"]
    SAuth --> SApply
    SAuthCheck -->|Yes| SApply["student/apply.php (Fill Info & Upload Docs)"]
    SApply --> SSubmit["CALL sp_create_application() + Queue Email"]
    SSubmit --> SMyApps["student/my_applications.php (Track Status)"]
    SMyApps --> SAppView["student/application.php (Details & History)"]
    SAppView --> SFix{"Any Doc Needs Correction?"}
    SFix -->|Yes| SReupload["Upload New File Version (v2+)"]
    SReupload --> SAppView
    SFix -->|No| SEnd(["Wait for OSAS Review"])

    Role -->|OSAS Staff| StLogin["staff/login.php"]
    StLogin --> StPwdCheck{"Must Change Password?"}
    StPwdCheck -->|Yes| StAccount["staff/account.php (Update Password)"]
    StAccount --> StHome
    StPwdCheck -->|No| StHome["staff/home.php (Stats & Scholarship Grid)"]
    StHome --> StAction{"Staff Action"}
    StAction -->|Add / Edit Scholarship| StForm["staff/scholarship_form.php (Cropper & Reqs)"]
    StAction -->|Monitor Applicants| StMonitor["staff/monitor.php (Paginated Overview)"]
    StMonitor --> StList["staff/applicants.php (Filter, Export CSV, Remind)"]
    StList --> StView["staff/application_view.php (Preview & Review Docs)"]
    StView --> StReview["CALL sp_review_document() & sp_update_application_status()"]
    StReview --> StEnd(["Application Updated & Student Notified"])
    StAction -->|DB & Trigger Monitor| StDBMon["staff/db_monitor.php (Triggers, Logs, Node Status)"]
```

---

## B. Backend Design

### Entity Relationship Diagram (ERD)

The ERD below models the relational PostgreSQL database structure, primary/foreign keys, and cardinalities.

```mermaid
erDiagram
    STUDENTS {
        int id PK
        varchar student_no UK
        varchar full_name
        varchar email UK
        date birthday
        varchar address
        varchar program
        varchar year_section
        varchar password_hash
        smallint must_change_password
        timestamp created_at
    }

    STAFF {
        int id PK
        varchar username UK
        varchar full_name
        varchar role
        varchar password_hash
        smallint is_active
        smallint must_change_password
        timestamp created_at
    }

    PROVIDERS {
        int id PK
        varchar name UK
        varchar cover_image
        varchar banner_image
        timestamp created_at
    }

    SCHOLARSHIPS {
        int id PK
        int provider_id FK
        varchar title
        varchar provider
        text description
        int slots
        date deadline
        varchar applicant_type
        text notes
        varchar cover_image
        varchar cover_pos
        varchar status
        smallint reopened
        timestamp created_at
    }

    SCHOLARSHIP_REQUIREMENTS {
        int id PK
        int scholarship_id FK
        varchar name
        varchar file_type
        int sort_order
        smallint is_active
    }

    APPLICATIONS {
        int id PK
        int student_id FK
        int scholarship_id FK
        varchar applicant_type
        varchar full_name
        date birthday
        varchar address
        varchar program
        varchar year_section
        varchar status
        varchar staff_message
        timestamp submitted_at
        timestamp updated_at
    }

    APPLICATION_DOCUMENTS {
        int id PK
        int application_id FK
        int requirement_id FK
        varchar requirement_name
        varchar file_type
        varchar status
        varchar staff_comment
        int reviewed_by FK
        timestamp reviewed_at
    }

    DOCUMENT_FILES {
        int id PK
        int document_id FK
        int version_no
        varchar original_name
        varchar stored_name
        varchar mime_type
        bigint size_bytes
        smallint is_current
        timestamp uploaded_at
    }

    ACTIVITY_LOG {
        int id PK
        int application_id FK
        varchar actor_type
        int actor_id
        varchar action
        text detail
        timestamp created_at
    }

    NOTIFICATIONS {
        int id PK
        int student_id FK
        int application_id FK
        varchar type
        text message
        smallint is_read
        timestamp created_at
    }

    EMAIL_QUEUE {
        int id PK
        varchar to_email
        varchar to_name
        varchar subject
        text body_html
        text body_text
        int attempts
        text last_error
        timestamp sent_at
        timestamp created_at
    }

    PROVIDERS ||--o{ SCHOLARSHIPS : "has"
    SCHOLARSHIPS ||--o{ SCHOLARSHIP_REQUIREMENTS : "requires"
    STUDENTS ||--o{ APPLICATIONS : "submits"
    SCHOLARSHIPS ||--o{ APPLICATIONS : "receives"
    APPLICATIONS ||--o{ APPLICATION_DOCUMENTS : "includes"
    SCHOLARSHIP_REQUIREMENTS ||--o{ APPLICATION_DOCUMENTS : "templates"
    APPLICATION_DOCUMENTS ||--o{ DOCUMENT_FILES : "versions"
    STAFF ||--o{ APPLICATION_DOCUMENTS : "reviews"
    APPLICATIONS ||--o{ ACTIVITY_LOG : "logs"
    STUDENTS ||--o{ NOTIFICATIONS : "receives"
    APPLICATIONS ||--o{ NOTIFICATIONS : "triggers"
```

---

### Database Schema (PostgreSQL 14+)

| Table | Purpose | Key Columns & Constraints |
| :--- | :--- | :--- |
| `students` | Registered student accounts | `id` (PK), `student_no` (UNIQUE, `LOWER()` index), `full_name`, `email` (UNIQUE, `LOWER()` index), `birthday`, `address`, `program`, `year_section`, `password_hash`, `must_change_password` (`0\|1`), `created_at` |
| `staff` | OSAS staff & admin accounts | `id` (PK), `username` (UNIQUE), `full_name`, `role` (`'admin'\|'staff'`), `password_hash`, `is_active` (`0\|1`), `must_change_password` (`0\|1`), `created_at` |
| `providers` | Scholarship provider categories | `id` (PK), `name` (UNIQUE), `cover_image`, `banner_image`, `created_at` |
| `scholarships` | Scholarship listings | `id` (PK), `provider_id` (FK → `providers`), `title`, `provider`, `description`, `slots` (`>= 1`), `deadline`, `applicant_type` (`'New'\|'Existing'\|'Both'`), `notes`, `cover_image`, `cover_pos`, `status` (`'open'\|'closed'`), `reopened` (`0\|1`) |
| `scholarship_requirements` | Required documents per scholarship | `id` (PK), `scholarship_id` (FK → `scholarships`), `name`, `file_type` (`'pdf'\|'image'`), `sort_order`, `is_active` (`0\|1`) |
| `applications` | Student scholarship applications | `id` (PK), `student_id` (FK → `students`), `scholarship_id` (FK → `scholarships`), `UNIQUE (student_id, scholarship_id)`, `applicant_type`, snapshot fields (`full_name`, `birthday`, `address`, `program`, `year_section`), `status`, `staff_message`, `submitted_at`, `updated_at` |
| `application_documents` | Submitted requirements per application | `id` (PK), `application_id` (FK → `applications`), `requirement_id` (FK), `requirement_name`, `file_type`, `status` (`'Submitted'\|'Verified'\|'Needs Correction'`), `staff_comment`, `reviewed_by` (FK → `staff`), `reviewed_at` |
| `document_files` | Versioned uploaded files | `id` (PK), `document_id` (FK → `application_documents`), `version_no`, `original_name`, `stored_name`, `mime_type`, `size_bytes`, `is_current` (partial unique index `WHERE is_current = 1`), `uploaded_at` |
| `activity_log` | Audit & correction history | `id` (PK), `application_id` (FK → `applications`), `actor_type` (`'student'\|'staff'\|'system'`), `actor_id`, `action`, `detail` (`TEXT`), `created_at` |
| `notifications` | In-app student notifications | `id` (PK), `student_id` (FK → `students`), `application_id` (FK → `applications`), `type`, `message` (`TEXT`), `is_read` (`0\|1`), `created_at` |
| `email_queue` | Async outbound email queue | `id` (PK), `to_email`, `to_name`, `subject`, `body_html`, `body_text`, `attempts`, `last_error`, `sent_at`, `created_at` |
| `signup_otps` | Pending email OTP verifications | `id` (PK), `email`, `otp_hash`, `payload` (JSON), `attempts`, `expires_at`, `last_sent_at` |
| `login_attempts` | Login rate-limiting log | `id` (PK), `kind`, `identifier`, `ip`, `attempted_at` |
