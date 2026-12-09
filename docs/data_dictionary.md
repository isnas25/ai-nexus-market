# Data Dictionary — AI Projects and Services Freelancing Platform

Database: `ai_freelance_platform` (MySQL 8.0.16+, InnoDB, `utf8mb4_unicode_ci`)  
Documented Currency: `LKR` stored as `DECIMAL(10,2)` or `DECIMAL(12,2)`.

| # | Table | Purpose | Primary / Unique Keys | Foreign Keys & Referential Actions | Key Constraints & Notes |
|---|-------|---------|-----------------------|------------------------------------|-------------------------|
| 1 | `users` | Core user authentication, role, and active/suspended state. | PK: `id`; UNIQUE: `email` | None | `role` ENUM(`client`,`freelancer`,`admin`,`manager`); `account_status` ENUM(`Active`,`Suspended`). |
| 2 | `client_profiles` | Individual or organization profile details (1:1 with `users`). | PK: `user_id` | `user_id -> users.id` (`ON DELETE CASCADE`) | `client_type` ENUM(`Individual`,`Organization`). |
| 3 | `freelancer_profiles` | Freelancer bio, experience, portfolio URL, rate, and availability (1:1 with `users`). | PK: `user_id` | `user_id -> users.id` (`ON DELETE CASCADE`) | `CHECK (hourly_rate IS NULL OR hourly_rate > 0)`. |
| 4 | `service_categories` | Top-level AI domain taxonomy (ML, DL, NLP, CV, GenAI, Data Analytics). | PK: `id`; UNIQUE: `name` | None | `is_active` TINYINT(1) supports soft deactivation. |
| 5 | `ai_skills` | Reusable catalog of AI technical skills. | PK: `id`; UNIQUE: `name` | None | `is_active` preserves historical references when deactivated. |
| 6 | `ai_services` | Specific AI services offered under a category. | PK: `id`; UNIQUE: `name` | `category_id -> service_categories.id` (`ON DELETE RESTRICT`) | `CHECK (base_price IS NULL OR base_price > 0)`. |
| 7 | `freelancer_skills` | M:N junction mapping freelancers to skills and proficiency. | PK: `(freelancer_id, skill_id)` | `freelancer_id -> freelancer_profiles.user_id` (`CASCADE`); `skill_id -> ai_skills.id` (`RESTRICT`) | Composite PK prevents duplicate skill rows per freelancer. |
| 8 | `freelancer_services` | M:N junction mapping freelancers to services they offer. | PK: `(freelancer_id, service_id)` | `freelancer_id -> freelancer_profiles.user_id` (`CASCADE`); `service_id -> ai_services.id` (`RESTRICT`) | `CHECK (custom_rate IS NULL OR custom_rate > 0)`. |
| 9 | `projects` | Client-posted AI projects and service requests. | PK: `id` | `client_id -> client_profiles.user_id` (`RESTRICT`); `service_id -> ai_services.id` (`RESTRICT`) | `listing_type` ENUM(`AI Project`,`Service Request`); `status` ENUM(`Draft`,`Open`,`In Progress`,`Completed`,`Cancelled`); `CHECK (budget > 0)`. |
| 10 | `project_requirements` | Ordered written requirements for each project (1:N). | PK: `id` | `project_id -> projects.id` (`CASCADE`) | `priority` ENUM(`Must Have`,`Should Have`,`Nice to Have`). |
| 11 | `project_skills` | M:N junction mapping projects to required AI skills. | PK: `(project_id, skill_id)` | `project_id -> projects.id` (`CASCADE`); `skill_id -> ai_skills.id` (`RESTRICT`) | Composite PK enforces distinct skills per project. |
| 12 | `proposals` | Freelancer bids on open projects. | PK: `id`; UNIQUE: `(project_id, freelancer_id)` | `project_id -> projects.id` (`RESTRICT`); `freelancer_id -> freelancer_profiles.user_id` (`RESTRICT`) | Enforces max 1 proposal per freelancer per project; `CHECK (quoted_amount > 0)`, `CHECK (delivery_days >= 1)`. |
| 13 | `assignments` | Single accepted proposal / freelancer contract per project. | PK: `id`; UNIQUE: `project_id`, `proposal_id` | `project_id -> projects.id`, `proposal_id -> proposals.id`, `client_id -> client_profiles.user_id`, `freelancer_id -> freelancer_profiles.user_id` (`RESTRICT`) | `UNIQUE (project_id)` enforces max 1 assigned freelancer per project; `CHECK (agreed_amount > 0)`. |
| 14 | `project_progress_updates` | Milestone progress logs posted by assigned freelancer. | PK: `id` | `assignment_id -> assignments.id` (`CASCADE`); `freelancer_id -> freelancer_profiles.user_id` (`RESTRICT`) | `CHECK (completion_percent BETWEEN 0 AND 100)`. |
| 15 | `payments` | Manual/simulated coursework payment instalments with historical commission snapshot. | PK: `id`; UNIQUE: `reference_number` | `assignment_id -> assignments.id`, `client_id -> client_profiles.user_id`, `freelancer_id -> freelancer_profiles.user_id` (`RESTRICT`) | `status` ENUM(`Pending`,`Paid`,`Failed`); `CHECK (amount > 0)`, `CHECK (commission_rate BETWEEN 0 AND 100)`. |
| 16 | `reviews` | Mutual participant ratings after project completion. | PK: `id`; UNIQUE: `(assignment_id, reviewer_id)` | `assignment_id -> assignments.id`, `reviewer_id -> users.id`, `reviewee_id -> users.id` (`RESTRICT`) | `CHECK (rating BETWEEN 1 AND 5)`, `CHECK (reviewer_id <> reviewee_id)`. |
| 17 | `disputes` | Complaints/disputes submitted by project participants and resolved by Admin. | PK: `id` | `project_id -> projects.id`, `assignment_id -> assignments.id`, `raised_by_user_id -> users.id` (`RESTRICT`); `resolved_by_admin_id -> users.id` (`SET NULL`) | `status` ENUM(`Open`,`Under Review`,`Resolved`,`Dismissed`). |
| 18 | `project_status_history` | Trigger-maintained audit log of project status changes. | PK: `id` | `project_id -> projects.id` (`CASCADE`) | Populated by `trg_projects_status_insert` and `trg_projects_status_update`. |
| 19 | `platform_settings` | Admin-managed key-value configuration (`platform_name`, `currency_code`, `commission_rate_percent`). | PK: `setting_key` | `updated_by_admin_id -> users.id` (`SET NULL`) | Changing `commission_rate_percent` affects future payments only. |

## Required MySQL Objects

1. **Constraints (`sql/01_schema.sql`)**: Positive monetary `CHECK` constraints, `rating BETWEEN 1 AND 5`, `UNIQUE (project_id, freelancer_id)` on `proposals`, `UNIQUE (project_id)` on `assignments`, `UNIQUE (assignment_id, reviewer_id)` on `reviews`, and `ON DELETE RESTRICT` foreign keys on transactional tables.
2. **Triggers (`sql/02_routines_views.sql`)**: `trg_projects_status_insert` and `trg_projects_status_update` record status changes into `project_status_history`. Displayed on `public/project_detail.php`.
3. **User-Defined Function (`sql/02_routines_views.sql`)**: `fn_project_paid_total(p_project_id)` returns the sum of `Paid` payments for a project (defaulting to `0.00`). Used on `public/client/payments.php`, `public/client/assignments.php`, and `public/project_detail.php`.
4. **Stored Procedure (`sql/02_routines_views.sql`)**: `sp_accept_proposal(p_client_id, p_proposal_id)` validates ownership, active status, and `Open`/`Pending` state under `FOR UPDATE` row locks, creates the assignment, accepts the chosen proposal, rejects competing pending proposals, and updates project status to `In Progress` atomically. Called from `public/client/proposals.php`.
5. **Views (`sql/02_routines_views.sql`)**:
   - `vw_project_assignment_summary`: Pre-aggregates proposals, requirements, skills, progress updates, and payments per project before joining to avoid Cartesian row inflation.
   - `vw_payment_report`: 1:1 grain per payment row joining assignment, project, service, category, client, and freelancer.
   - `vw_freelancer_rating_summary`: Pre-aggregates reviews, assignments, and paid volume in independent derived tables per freelancer.
   - `vw_service_demand_summary`: Summarizes request counts and agreed contract value per AI service.
