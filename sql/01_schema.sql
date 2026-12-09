-- ============================================================================
-- PUSL2019 Assessment 1 (C1) - AI Projects and Services Freelancing Platform
-- File: sql/01_schema.sql
-- Target RDBMS: MySQL 8.0.16+ (InnoDB, utf8mb4_unicode_ci)
-- Currency: Single documented currency (LKR) stored in DECIMAL(12,2) / DECIMAL(10,2)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS ai_freelance_platform
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ai_freelance_platform;

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. users: Core authentication, role, and account status
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    role ENUM('client', 'freelancer', 'admin', 'manager') NOT NULL,
    account_status ENUM('Active', 'Suspended') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email UNIQUE (email),
    INDEX idx_users_role_status (role, account_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. client_profiles: Extended profile for Client / Organization users (1:1)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS client_profiles (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    client_type ENUM('Individual', 'Organization') NOT NULL DEFAULT 'Individual',
    organization_name VARCHAR(150) NULL,
    industry VARCHAR(100) NULL,
    website_url VARCHAR(255) NULL,
    bio TEXT NULL,
    location VARCHAR(120) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_client_profiles_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. freelancer_profiles: Extended profile for Freelancer users (1:1)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS freelancer_profiles (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    headline VARCHAR(160) NULL,
    bio TEXT NULL,
    years_experience TINYINT UNSIGNED NOT NULL DEFAULT 0,
    portfolio_url VARCHAR(255) NULL,
    hourly_rate DECIMAL(10,2) NULL,
    availability_status ENUM('Available', 'Busy', 'Unavailable') NOT NULL DEFAULT 'Available',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_freelancer_profiles_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_freelancer_hourly_rate
        CHECK (hourly_rate IS NULL OR hourly_rate > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. service_categories: High-level AI domain categories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS service_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_service_categories_name UNIQUE (name),
    CONSTRAINT chk_service_categories_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. ai_skills: Reusable AI technical skill catalog
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_skills (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_ai_skills_name UNIQUE (name),
    CONSTRAINT chk_ai_skills_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. ai_services: Specific AI services grouped under service_categories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    base_price DECIMAL(10,2) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_ai_services_name UNIQUE (name),
    CONSTRAINT fk_ai_services_category
        FOREIGN KEY (category_id) REFERENCES service_categories(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_ai_services_base_price
        CHECK (base_price IS NULL OR base_price > 0),
    CONSTRAINT chk_ai_services_active CHECK (is_active IN (0, 1)),
    INDEX idx_ai_services_category_active (category_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. freelancer_skills: M:N junction between freelancer_profiles and ai_skills
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS freelancer_skills (
    freelancer_id BIGINT UNSIGNED NOT NULL,
    skill_id INT UNSIGNED NOT NULL,
    proficiency_level ENUM('Beginner', 'Intermediate', 'Advanced', 'Expert') NOT NULL DEFAULT 'Intermediate',
    PRIMARY KEY (freelancer_id, skill_id),
    CONSTRAINT fk_freelancer_skills_freelancer
        FOREIGN KEY (freelancer_id) REFERENCES freelancer_profiles(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_freelancer_skills_skill
        FOREIGN KEY (skill_id) REFERENCES ai_skills(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_freelancer_skills_skill (skill_id, freelancer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. freelancer_services: M:N junction between freelancer_profiles and ai_services
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS freelancer_services (
    freelancer_id BIGINT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    custom_rate DECIMAL(10,2) NULL,
    notes VARCHAR(255) NULL,
    PRIMARY KEY (freelancer_id, service_id),
    CONSTRAINT fk_freelancer_services_freelancer
        FOREIGN KEY (freelancer_id) REFERENCES freelancer_profiles(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_freelancer_services_service
        FOREIGN KEY (service_id) REFERENCES ai_services(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_freelancer_services_rate
        CHECK (custom_rate IS NULL OR custom_rate > 0),
    INDEX idx_freelancer_services_service (service_id, freelancer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. projects: Client AI projects and service requests
--    Note (3NF): category is derived via service_id -> ai_services.category_id
--    to prevent transitive dependency on projects.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projects (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    listing_type ENUM('AI Project', 'Service Request') NOT NULL DEFAULT 'AI Project',
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    budget DECIMAL(12,2) NOT NULL,
    deadline DATE NOT NULL,
    status ENUM('Draft', 'Open', 'In Progress', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_projects_client
        FOREIGN KEY (client_id) REFERENCES client_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_projects_service
        FOREIGN KEY (service_id) REFERENCES ai_services(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_projects_budget CHECK (budget > 0),
    INDEX idx_projects_browse (status, service_id, created_at),
    INDEX idx_projects_client_status (client_id, status),
    INDEX idx_projects_type_status (listing_type, status),
    INDEX idx_projects_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. project_requirements: Multi-valued written requirements per project (1:N)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS project_requirements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    requirement_order INT UNSIGNED NOT NULL DEFAULT 1,
    requirement_text TEXT NOT NULL,
    priority ENUM('Must Have', 'Should Have', 'Nice to Have') NOT NULL DEFAULT 'Must Have',
    CONSTRAINT fk_project_requirements_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX idx_project_requirements_order (project_id, requirement_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. project_skills: M:N junction between projects and required ai_skills
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS project_skills (
    project_id BIGINT UNSIGNED NOT NULL,
    skill_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (project_id, skill_id),
    CONSTRAINT fk_project_skills_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_project_skills_skill
        FOREIGN KEY (skill_id) REFERENCES ai_skills(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_project_skills_skill (skill_id, project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. proposals: Freelancer bids on open projects (unique per freelancer/project)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proposals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    freelancer_id BIGINT UNSIGNED NOT NULL,
    cover_letter TEXT NOT NULL,
    quoted_amount DECIMAL(12,2) NOT NULL,
    delivery_days INT UNSIGNED NOT NULL,
    status ENUM('Pending', 'Accepted', 'Rejected', 'Withdrawn') NOT NULL DEFAULT 'Pending',
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_proposals_project_freelancer UNIQUE (project_id, freelancer_id),
    CONSTRAINT fk_proposals_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_proposals_freelancer
        FOREIGN KEY (freelancer_id) REFERENCES freelancer_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_proposals_quoted_amount CHECK (quoted_amount > 0),
    CONSTRAINT chk_proposals_delivery_days CHECK (delivery_days >= 1),
    INDEX idx_proposals_project_status (project_id, status),
    INDEX idx_proposals_freelancer_status (freelancer_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. assignments: Single accepted freelancer assignment per project
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    proposal_id BIGINT UNSIGNED NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    freelancer_id BIGINT UNSIGNED NOT NULL,
    agreed_amount DECIMAL(12,2) NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    CONSTRAINT uq_assignments_project UNIQUE (project_id),
    CONSTRAINT uq_assignments_proposal UNIQUE (proposal_id),
    CONSTRAINT fk_assignments_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_proposal
        FOREIGN KEY (proposal_id) REFERENCES proposals(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_client
        FOREIGN KEY (client_id) REFERENCES client_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_assignments_freelancer
        FOREIGN KEY (freelancer_id) REFERENCES freelancer_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_assignments_agreed_amount CHECK (agreed_amount > 0),
    INDEX idx_assignments_client (client_id, assigned_at),
    INDEX idx_assignments_freelancer (freelancer_id, assigned_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. project_progress_updates: Milestone updates posted by assigned freelancer
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS project_progress_updates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    freelancer_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    update_text TEXT NOT NULL,
    completion_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_progress_assignment
        FOREIGN KEY (assignment_id) REFERENCES assignments(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_progress_freelancer
        FOREIGN KEY (freelancer_id) REFERENCES freelancer_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_progress_completion_percent CHECK (completion_percent BETWEEN 0 AND 100),
    INDEX idx_progress_assignment_created (assignment_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. payments: Assignment instalments with immutable historical commission snapshot
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    freelancer_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    commission_rate DECIMAL(5,2) NOT NULL,
    commission_amount DECIMAL(12,2) NOT NULL,
    reference_number VARCHAR(64) NOT NULL,
    payment_note VARCHAR(255) NULL,
    status ENUM('Pending', 'Paid', 'Failed') NOT NULL DEFAULT 'Pending',
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_payments_reference UNIQUE (reference_number),
    CONSTRAINT fk_payments_assignment
        FOREIGN KEY (assignment_id) REFERENCES assignments(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_payments_client
        FOREIGN KEY (client_id) REFERENCES client_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_payments_freelancer
        FOREIGN KEY (freelancer_id) REFERENCES freelancer_profiles(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_payments_amount CHECK (amount > 0),
    CONSTRAINT chk_payments_commission_rate CHECK (commission_rate >= 0 AND commission_rate <= 100),
    CONSTRAINT chk_payments_commission_amount CHECK (commission_amount >= 0),
    INDEX idx_payments_assignment_status (assignment_id, status),
    INDEX idx_payments_status_paid_at (status, paid_at),
    INDEX idx_payments_freelancer_status (freelancer_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. reviews: Mutual ratings (1..5) on completed assignments
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    reviewee_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_reviews_assignment_reviewer UNIQUE (assignment_id, reviewer_id),
    CONSTRAINT fk_reviews_assignment
        FOREIGN KEY (assignment_id) REFERENCES assignments(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reviews_reviewer
        FOREIGN KEY (reviewer_id) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_reviews_reviewee
        FOREIGN KEY (reviewee_id) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT chk_reviews_not_self CHECK (reviewer_id <> reviewee_id),
    INDEX idx_reviews_reviewee_rating (reviewee_id, rating)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. disputes: Complaints or disputes raised by project participants
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS disputes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    assignment_id BIGINT UNSIGNED NULL,
    raised_by_user_id BIGINT UNSIGNED NOT NULL,
    subject VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    status ENUM('Open', 'Under Review', 'Resolved', 'Dismissed') NOT NULL DEFAULT 'Open',
    resolution_notes TEXT NULL,
    resolved_by_admin_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    CONSTRAINT fk_disputes_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_disputes_assignment
        FOREIGN KEY (assignment_id) REFERENCES assignments(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_disputes_raised_by
        FOREIGN KEY (raised_by_user_id) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_disputes_resolved_by
        FOREIGN KEY (resolved_by_admin_id) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_disputes_status_created (status, created_at),
    INDEX idx_disputes_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. project_status_history: Audit trail written by database triggers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS project_status_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    old_status ENUM('Draft', 'Open', 'In Progress', 'Completed', 'Cancelled') NULL,
    new_status ENUM('Draft', 'Open', 'In Progress', 'Completed', 'Cancelled') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_status_history_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX idx_status_history_project_time (project_id, changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. platform_settings: Key-value configuration managed by Admin
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS platform_settings (
    setting_key VARCHAR(64) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    description VARCHAR(255) NULL,
    updated_by_admin_id BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_platform_settings_admin
        FOREIGN KEY (updated_by_admin_id) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
