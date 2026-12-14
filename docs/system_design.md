# IV. Proposed System Design (Backend) — VeriScholar

**System:** VeriScholar — Scholarship Application Document Submission and Monitoring System  
**Institution:** Polytechnic University of the Philippines – Sto. Tomas Campus (Office of Student Affairs and Services)

---

## Backend Design

### 1. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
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
    SCHOLARSHIPS ||--o{ PROVIDER_SUBMISSIONS : "batches"
    PROVIDER_SUBMISSIONS ||--o{ PROVIDER_SUBMISSION_ITEMS : "contains"
    APPLICATIONS ||--o{ PROVIDER_SUBMISSION_ITEMS : "forwarded_in"
```

---

### 2. Dataflow Diagram (DFD)

#### Context Diagram (Level 0)
```mermaid
flowchart LR
    Student["Student"]
    Staff["OSAS Staff / Admin"]
    Mail["Gmail SMTP"]
    System(("0.0 VeriScholar System"))

    Student -->|"Registration, Privacy, OTP, Application & Docs"| System
    System -->|"Scholarships, Status Updates & Notifications"| Student
    Staff -->|"Scholarship Config, Reviews, Updates & Forwarding"| System
    System -->|"Applicant Lists, Previews, XLSX & DB Monitor"| Staff
    System -->|"OTP & Queued Notification Emails"| Mail
```

#### Level 1 Dataflow Diagram
```mermaid
flowchart TD
    Student["Student"]
    Staff["OSAS Staff"]
    SMTP["Gmail SMTP"]

    P1(("1.0 Auth, Privacy & OTP"))
    P2(("2.0 Scholarship & Provider Mgmt"))
    P3(("3.0 Application & File Upload"))
    P4(("4.0 Review, Forwarding & XLSX"))
    P5(("5.0 Notification & Email Queue"))

    D1[("D1: students / staff / auth")]
    D2[("D2: providers / scholarships")]
    D3[("D3: applications / docs / submissions / logs")]
    D4[("D4: uploads/ Storage")]
    D5[("D5: notifications / email_queue")]

    Student -->|Credentials, Privacy & OTP| P1
    Staff -->|Staff Credentials| P1
    P1 <--> D1
    Staff -->|Create/Edit Scholarship & Sync Reqs| P2
    P2 <--> D2
    P2 -->|Available Scholarships| Student
    Student -->|Form Data & Files| P3
    P3 -->|Store Binary Files| D4
    P3 -->|sp_create_application| D3
    P3 -->|Trigger Event| P5
    Staff -->|Review, Send Update & Forward| P4
    P4 <--> D3
    P4 -->|Read Preview via download.php| D4
    P4 -->|Status / Resubmission Event| P5
    P5 <--> D5
    P5 -->|In-App Bell| Student
    P5 -->|Queued SMTP| SMTP
```

---

### 3. Database Schema (PostgreSQL)

| Table | Purpose | Key Columns & Constraints |
| :--- | :--- | :--- |
| `students` | Registered student accounts | `id` (PK), `student_no` (nullable UNIQUE), `full_name`, `email` (UNIQUE, `LOWER()` index), `birthday`, `address`, `program`, `year_section`, `password_hash`, `must_change_password`, `privacy_accepted_at`, `privacy_policy_version`, `has_existing_scholarship`, `existing_provider_name`, `existing_scholarship_title`, `existing_scholarship_start_year`, `existing_scholarship_end_year` |
| `staff` | OSAS staff & admin accounts | `id` (PK), `username` (UNIQUE), `full_name`, `role` (`'admin'\|'staff'`), `password_hash`, `is_active`, `must_change_password` |
| `providers` | Scholarship provider categories | `id` (PK), `name` (UNIQUE), `cover_image`, `banner_image`, `created_at` |
| `scholarships` | Scholarship listings | `id` (PK), `provider_id` (FK → `providers`), `title`, `provider`, `description`, `slots`, `deadline`, `applicant_type`, `notes`, `cover_image`, `cover_pos`, `status` (`'open'\|'closed'`), `reopened` |
| `scholarship_requirements` | Required documents per scholarship | `id` (PK), `scholarship_id` (FK), `name`, `file_type` (`'pdf'\|'image'`), `sort_order`, `is_active` |
| `applications` | Student scholarship applications | `id` (PK), `student_id` (FK), `scholarship_id` (FK), `UNIQUE (student_id, scholarship_id)`, `applicant_type`, snapshot fields, `status` (`'Submitted'\|'Under Review'\|'Requirements Verified'\|'Forwarded to Providers'`), `staff_message`, `forwarded_at`, `forwarded_by`, `resubmission_requested_at`, `resubmission_completed_at`, `submitted_at`, `updated_at` |
| `application_documents` | Submitted requirements per application | `id` (PK), `application_id` (FK), `requirement_id` (FK), `requirement_name`, `file_type`, `status` (`'Submitted'\|'Verified'\|'Needs Correction'`), `staff_comment`, `reviewed_by` (FK → `staff`), `reviewed_at` |
| `document_files` | Versioned uploaded files | `id` (PK), `document_id` (FK), `version_no`, `original_name`, `stored_name`, `mime_type`, `size_bytes`, `is_current` (partial unique index `WHERE is_current = 1`), `uploaded_at` |
| `provider_submissions` | Provider forwarding batches | `id` (PK), `scholarship_id` (FK), `submitted_by` (FK → `staff`), `messenger_link`, `notes`, `submitted_at` |
| `provider_submission_items` | Applications included in a forwarding batch | `id` (PK), `submission_id` (FK → `provider_submissions`), `application_id` (FK → `applications`) |
| `activity_log` | Audit & correction history (1M+ rows) | `id` (PK), `application_id` (FK), `actor_type`, `actor_id`, `action`, `detail` (`TEXT`), `created_at` |
| `notifications` | In-app student notifications | `id` (PK), `student_id` (FK), `application_id` (FK), `type`, `message` (`TEXT`), `link_url`, `is_read`, `created_at` |
| `email_queue` | Async outbound email queue | `id` (PK), `to_email`, `to_name`, `subject`, `body_html`, `body_text`, `attempts`, `last_error`, `sent_at`, `created_at` |
| `signup_otps` & `login_attempts` | Auth OTPs & rate limiting | `signup_otps` (`email`, `otp_hash`, `payload`, `attempts`, `expires_at`, `last_sent_at`), `login_attempts` (`kind`, `identifier`, `ip`, `attempted_at`) |

#### Database Programmability & Security
- **Triggers (`sql/triggers.sql`):** `trg_applications_updated_at`, `trg_sync_app_on_doc_change`, `trg_validate_application_status`, `trg_audit_application_status`, `trg_audit_doc_review`, `trg_prevent_forwarded_doc_edit`, `trg_ensure_single_current_file`, `trg_normalize_student_fields`.
- **Stored Functions (`sql/functions.sql`):** `fn_get_scholarship_stats()`, `fn_search_applicants()`, `fn_get_student_applications()`, `fn_unread_notification_count()`.
- **Stored Procedures (`sql/procedures.sql`):** `sp_create_application()`, `sp_review_document()`, `sp_update_application_status()`, `sp_delete_provider()`.
- **RBAC (`sql/roles.sql`):** Non-superuser least-privilege roles `verischolar_student`, `verischolar_staff`, and `verischolar_admin`.
