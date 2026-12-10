# AI Projects and Services Freelancing Platform (PUSL2019 Assessment 1 — C1)

A complete, server-rendered PHP 8+ (PDO) and MySQL 8.0.16+ (InnoDB, `utf8mb4`) coursework web application connecting Clients / Organizations with AI Freelancers across Machine Learning, Deep Learning, Natural Language Processing, Computer Vision, Generative AI, and Data Analytics.

---

## 1. Technology Stack & Prerequisites

- **Frontend:** HTML5 & responsive CSS3 ([`public/assets/css/style.css`](public/assets/css/style.css)), zero external frameworks or JavaScript dependencies required.
- **Backend:** PHP 8.0+ with `pdo_mysql` extension enabled, prepared statements, `password_hash`/`password_verify`, session ID regeneration, and CSRF token protection.
- **Database:** **MySQL 8.0.16 or later** using `InnoDB` and `utf8mb4_unicode_ci` (required for native `CHECK` constraint enforcement, triggers, UDFs, stored procedures, and views).
- **Documented Currency:** `LKR` (`Rs.`) stored in `DECIMAL(10,2)` / `DECIMAL(12,2)` columns throughout the database and UI.

### Verify Your Database Engine & Version (Important for XAMPP Users)

Many default XAMPP bundles ship with **MariaDB** rather than **MySQL 8.0.16+**. Before importing the SQL files, run:

```sql
SELECT VERSION() AS version, @@version_comment AS distribution;
SHOW ENGINES;
```

- Confirm the distribution is **MySQL Community Server** `8.0.16` or higher (not MariaDB) and that `InnoDB` is `DEFAULT` / `YES`.
- The built-in `scripts/setup_demo.php` script and the Admin Dashboard (`public/admin/dashboard.php`) also perform this check automatically.

---

## 2. Installation & Configuration

### Option A: Standalone PHP 8+ and MySQL 8+ (Recommended)

1. Ensure `php` (8.0+) with `pdo_mysql` enabled and `mysql` (8.0.16+) are installed.
2. Clone or copy this directory (`ai-freelance-platform`) to your machine.
3. Configure database credentials by either:
   - Editing [`config/config.php`](config/config.php) (copied from [`config/config.example.php`](config/config.example.php)), **or**
   - Setting environment variables: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.

### Option B: XAMPP Configured with MySQL 8

1. Place `ai-freelance-platform` inside `C:\xampp\htdocs\ai-freelance-platform` (or your XAMPP `htdocs` folder).
2. Ensure XAMPP's MySQL service is pointing to your **MySQL 8.0.16+** instance (not MariaDB), and verify `extension=pdo_mysql` is enabled in `php.ini`.
3. Update [`config/config.php`](config/config.php) with your MySQL 8 host/port/user/password.
4. Access via `http://localhost/ai-freelance-platform/public/` (URLs auto-detect `/public/` base path, or you can set `APP_BASE_URL` in `config/config.php`).

---

## 3. SQL Import Order

Import the three SQL scripts **in exact order**:

```powershell
# 1. Schema, tables, constraints, and indexes
mysql -u root -p < sql/01_schema.sql

# 2. Triggers, UDF (fn_project_paid_total), Stored Procedure (sp_accept_proposal), and Views
mysql -u root -p < sql/02_routines_views.sql

# 3. Coursework seed data (6 AI domains, users, profiles, projects, proposals, payments, reviews, disputes)
mysql -u root -p < sql/03_seed_data.sql
```

> **Tip (MySQL Workbench / phpMyAdmin):** Import `sql/01_schema.sql` first, then `sql/02_routines_views.sql`, then `sql/03_seed_data.sql`.

---

## 4. Demo Setup & Launching the Application

1. Run the safe local CLI setup script to verify the MySQL 8 environment, validate all tables/routines, and initialize bcrypt password hashes via `password_hash()`:

   ```powershell
   php scripts/setup_demo.php
   ```

   *(Optional custom password: `php scripts/setup_demo.php --password=MyCustomPass123!`)*

2. Start PHP's built-in development server from the project root:

   ```powershell
   php -S localhost:8000 -t public
   ```

3. Open `http://localhost:8000` in your browser.

### Demo Accounts (Default Password: `DemoPass123!`)

| Role | Email | Name / Context | Provisioning |
|------|-------|----------------|--------------|
| **Admin** | `admin@ainexus.local` | Claire Vance | Demo setup only |
| **Manager** | `manager@ainexus.local` | Marcus Sterling | Demo setup only |
| **Client** | `client1@ainexus.local` | Elena Rostova (FinSight Analytics Ltd) | Seeded / Public Reg |
| **Client** | `client2@ainexus.local` | David Chen (VeloMed Diagnostics) | Seeded / Public Reg |
| **Client** | `client3@ainexus.local` | Nadia Patel (Individual) | Seeded / Public Reg |
| **Freelancer** | `freelancer1@ainexus.local` | Aiden Brooks (ML & GenAI) | Seeded / Public Reg |
| **Freelancer** | `freelancer2@ainexus.local` | Priya Nair (Deep Learning & CV) | Seeded / Public Reg |
| **Freelancer** | `freelancer3@ainexus.local` | Lucas Meyer (NLP) | Seeded / Public Reg |
| **Freelancer** | `freelancer4@ainexus.local` | Sofia Alvarez (Data Analytics) | Seeded / Public Reg |

---

## 5. Business Rules & Assumptions

1. **Multiplicity & Ownership:** A client owns many projects; a freelancer submits proposals to many projects, constrained to **one proposal per freelancer per project** (`UNIQUE (project_id, freelancer_id)`).
2. **Skills & Services:** Freelancers can hold many skills and offer many services; projects can require many skills via composite-key junction tables (`freelancer_skills`, `freelancer_services`, `project_skills`).
3. **Single Assignment per Project:** Each project may have at most one assigned freelancer (`UNIQUE (project_id)` on `assignments`). Only a `Pending` proposal on an `Open` project can be accepted, and only by the owning client.
4. **Atomic Selection:** Selecting a proposal executes `sp_accept_proposal(client_id, proposal_id)`, which acquires `FOR UPDATE` locks, creates the assignment, sets the chosen proposal to `Accepted`, rejects competing `Pending` proposals, and transitions the project to `In Progress` in one transaction.
5. **Explicit Status Workflows:**
   - Projects: `Draft`, `Open`, `In Progress`, `Completed`, `Cancelled`.
   - Proposals: `Pending`, `Accepted`, `Rejected`, `Withdrawn`.
   - Payments: `Pending`, `Paid`, `Failed` (records `paid_at` timestamp when marked `Paid`).
6. **Instalment Payments & Commission Snapshot:** Multiple payments per assignment are permitted up to `assignments.agreed_amount`. Concurrent submissions are serialized with `SELECT ... FOR UPDATE` on `assignments` and `payments` so active (`Pending` + `Paid`) records never exceed `agreed_amount`. Payments use manual coursework reference numbers (no card data collected). Each payment snapshots `commission_rate` and `commission_amount` at creation time so subsequent changes to `platform_settings` never alter historical revenue.
7. **Platform Revenue vs Payment Volume:** Funds paid to freelancers are labeled **Payment Volume**. **Reported Platform Revenue** sums `commission_amount` on `Paid` payments only.
8. **Mutual Reviews:** Only the owning client and assigned freelancer may review each other on a `Completed` project, once per participant per assignment, using an integer rating from `1` to `5`.
9. **Account Suspension & Provisioning:** Suspended accounts are blocked immediately on login and on every authenticated request (even existing sessions) because `current_user()` queries `users.account_status` on every request. `admin` and `manager` accounts cannot be created via `register.php`.
10. **Soft Deactivation:** Admins deactivate skills, services, and categories (`is_active = 0`) instead of deleting them, preserving historical project and freelancer references.

---

## 6. Database Documentation & Required MySQL Objects

- **Mermaid ER Diagram & 3NF Explanation:** [`docs/er_diagram.md`](docs/er_diagram.md)
- **Data Dictionary (all 19 tables):** [`docs/data_dictionary.md`](docs/data_dictionary.md)

| Required Object | Defined In | Used In PHP UI | Quick SQL Verification |
|-----------------|-----------|----------------|------------------------|
| **Constraints** (`CHECK`, `UNIQUE`, `FK`) | [`sql/01_schema.sql`](sql/01_schema.sql) | Enforced across all forms & PDO inserts | `SELECT CONSTRAINT_NAME, CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='ai_freelance_platform';` |
| **Triggers** (`trg_projects_status_insert`, `trg_projects_status_update`) | [`sql/02_routines_views.sql`](sql/02_routines_views.sql) | Displayed on [`public/project_detail.php`](public/project_detail.php) | `SELECT * FROM project_status_history WHERE project_id = 1;` |
| **UDF** (`fn_project_paid_total(project_id)`) | [`sql/02_routines_views.sql`](sql/02_routines_views.sql) | [`public/client/payments.php`](public/client/payments.php), [`public/client/assignments.php`](public/client/assignments.php), [`public/project_detail.php`](public/project_detail.php) | `SELECT fn_project_paid_total(3) AS paid_total;` |
| **Stored Procedure** (`sp_accept_proposal(client_id, proposal_id)`) | [`sql/02_routines_views.sql`](sql/02_routines_views.sql) | [`public/client/proposals.php`](public/client/proposals.php) | `CALL sp_accept_proposal(3, 6);` (on an Open project) |
| **Reporting Views** (`vw_project_assignment_summary`, `vw_payment_report`, `vw_freelancer_rating_summary`, `vw_service_demand_summary`) | [`sql/02_routines_views.sql`](sql/02_routines_views.sql) | [`public/manager/dashboard.php`](public/manager/dashboard.php), [`public/admin/monitor.php`](public/admin/monitor.php), [`public/services.php`](public/services.php), dashboards | `SELECT * FROM vw_freelancer_rating_summary;` |

---

## 7. Demonstration Checklist (End-to-End Verification)

1. **Client creates project with requirements & skills:** Sign in as `client1@ainexus.local` -> **Post Project** -> choose `AI Project` or `Service Request`, select multiple skills, add 2+ written requirements, submit -> verify skills, requirements, and initial status history appear on `project_detail.php`.
2. **Two freelancers submit proposals; duplicate rejected:** Sign in as `freelancer1@ainexus.local` and `freelancer2@ainexus.local` -> submit proposals on the new project -> attempt to submit a second proposal as `freelancer1` (form is replaced by existing proposal view, and direct POST is rejected by `uq_proposals_project_freelancer`).
3. **Owning client accepts one proposal:** Sign in as `client1@ainexus.local` -> **Proposals** -> click **Accept Proposal & Assign Freelancer** -> verify `sp_accept_proposal` creates 1 row in `assignments`, rejects the other pending proposal, sets project to `In Progress`, and `trg_projects_status_update` logs `Open -> In Progress` on `project_detail.php`.
4. **Progress update & completion:** Sign in as the assigned freelancer -> **Assignments** -> post a progress update -> sign back in as `client1` -> **Assignments** -> click **Mark Completed** (`In Progress -> Completed` logged in history).
5. **Payment Pending -> Paid, UDF & Manager revenue:** As `client1` -> **Payments** -> record an instalment as `Pending`, then click **Mark Paid** -> verify `fn_project_paid_total(project_id)` updates Paid Total -> sign in as `manager@ainexus.local` -> verify **Payment Volume** and **Platform Commission Revenue** (and confirm changing commission rate in `admin/dashboard.php` preserves historical payment commissions).
6. **Mutual reviews & rejection rules:** Client and assigned freelancer visit **Reviews** (`reviews.php`) and rate each other (1–5). Direct/tampered requests with rating `6`, duplicate reviews, or unrelated user IDs are rejected by server validation and DB `CHECK`/`UNIQUE` constraints.
7. **Admin dispute update & account suspension:** Sign in as `admin@ainexus.local` -> **Disputes** -> update a dispute to `Resolved` with notes -> **Users** -> suspend a test client/freelancer account -> verify an existing session or new login for that user is immediately blocked.
8. **Manager reports & empty states:** Sign in as `manager@ainexus.local` -> test date filters (e.g., `2026-09-01` to `2026-12-31`) and an empty future range (e.g., `2030-01-01` to `2030-12-31`) to confirm useful empty states.

---

## 8. Requirement-to-Feature Mapping

| Requirement | PHP Page / Handler | Database Objects |
|-------------|-------------------|------------------|
| Public landing, login, registration, logout, account settings | [`public/index.php`](public/index.php), [`public/login.php`](public/login.php), [`public/register.php`](public/register.php), [`public/logout.php`](public/logout.php), [`public/account_settings.php`](public/account_settings.php) | `users`, `client_profiles`, `freelancer_profiles` |
| Freelancer profile, multiple skills & AI services | [`public/freelancer/profile.php`](public/freelancer/profile.php), [`public/freelancer_profile.php`](public/freelancer_profile.php) | `freelancer_profiles`, `freelancer_skills`, `freelancer_services`, `ai_skills`, `ai_services` |
| Browse/filter open projects & AI service catalogue | [`public/projects.php`](public/projects.php), [`public/services.php`](public/services.php), [`public/project_detail.php`](public/project_detail.php) | `projects`, `project_skills`, `ai_services`, `service_categories`, `vw_freelancer_rating_summary` |
| Freelancer proposal submit, status tracking, withdrawal | [`public/project_detail.php`](public/project_detail.php), [`public/freelancer/proposals.php`](public/freelancer/proposals.php) | `proposals` (`uq_proposals_project_freelancer`) |
| Client project / service request posting with skills & requirements | [`public/client/project_form.php`](public/client/project_form.php), [`public/client/dashboard.php`](public/client/dashboard.php) | `projects`, `project_requirements`, `project_skills`, `trg_projects_status_*`, `project_status_history` |
| Client proposal review & atomic selection | [`public/client/proposals.php`](public/client/proposals.php) | `sp_accept_proposal(client_id, proposal_id)`, `assignments`, `proposals`, `projects` |
| Progress updates & project completion | [`public/freelancer/assignments.php`](public/freelancer/assignments.php), [`public/client/assignments.php`](public/client/assignments.php) | `assignments`, `project_progress_updates`, `projects`, `trg_projects_status_update` |
| Instalment payments, concurrency lock, UDF, commission snapshot | [`public/client/payments.php`](public/client/payments.php), [`public/freelancer/payments.php`](public/freelancer/payments.php) | `payments`, `platform_settings`, `fn_project_paid_total(project_id)`, `vw_payment_report` |
| Mutual ratings & reviews (1–5) | [`public/reviews.php`](public/reviews.php) | `reviews` (`chk_reviews_rating`, `uq_reviews_assignment_reviewer`) |
| Admin user suspension, catalog management, monitor, disputes, settings | [`public/admin/dashboard.php`](public/admin/dashboard.php), [`public/admin/users.php`](public/admin/users.php), [`public/admin/catalog.php`](public/admin/catalog.php), [`public/admin/monitor.php`](public/admin/monitor.php), [`public/admin/disputes.php`](public/admin/disputes.php), [`public/disputes.php`](public/disputes.php) | `users`, `service_categories`, `ai_services`, `ai_skills`, `payments`, `disputes`, `platform_settings` |
| Manager read-only reporting, monthly trends, revenue & empty states | [`public/manager/dashboard.php`](public/manager/dashboard.php) | `vw_project_assignment_summary`, `vw_payment_report`, `vw_freelancer_rating_summary` |

- Manager analytics dashboard and reporting views verified by Ahamed Nilas.
- Database endpoints, API integration, and SQL routines verified by R.M. Mohamed Rizni.
- 
