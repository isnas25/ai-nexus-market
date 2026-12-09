-- ============================================================================
-- PUSL2019 Assessment 1 (C1) - AI Projects and Services Freelancing Platform
-- File: sql/02_routines_views.sql
-- Purpose: Triggers, User-Defined Function, Stored Procedure, and Views
-- ============================================================================

USE ai_freelance_platform;

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. TRIGGERS: Project status change audit trail
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_projects_status_insert;
DROP TRIGGER IF EXISTS trg_projects_status_update;

DELIMITER $$

CREATE TRIGGER trg_projects_status_insert
AFTER INSERT ON projects
FOR EACH ROW
BEGIN
    INSERT INTO project_status_history (project_id, old_status, new_status, changed_at)
    VALUES (NEW.id, NULL, NEW.status, NEW.created_at);
END$$

CREATE TRIGGER trg_projects_status_update
AFTER UPDATE ON projects
FOR EACH ROW
BEGIN
    IF NOT (OLD.status <=> NEW.status) THEN
        INSERT INTO project_status_history (project_id, old_status, new_status, changed_at)
        VALUES (NEW.id, OLD.status, NEW.status, CURRENT_TIMESTAMP);
    END IF;
END$$

-- ----------------------------------------------------------------------------
-- 2. USER-DEFINED FUNCTION: fn_project_paid_total(project_id)
--    Returns total of Paid payments for a project, defaulting to 0.00.
--    Declared DETERMINISTIC READS SQL DATA for compatibility with default
--    MySQL 8 binary logging settings (log_bin_trust_function_creators = 0).
-- ----------------------------------------------------------------------------
DROP FUNCTION IF EXISTS fn_project_paid_total$$

CREATE FUNCTION fn_project_paid_total(p_project_id BIGINT UNSIGNED)
RETURNS DECIMAL(12,2)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_paid_total DECIMAL(12,2) DEFAULT 0.00;

    SELECT COALESCE(SUM(pay.amount), 0.00)
    INTO v_paid_total
    FROM payments pay
    INNER JOIN assignments a ON a.id = pay.assignment_id
    WHERE a.project_id = p_project_id
      AND pay.status = 'Paid';

    RETURN COALESCE(v_paid_total, 0.00);
END$$

-- ----------------------------------------------------------------------------
-- 3. STORED PROCEDURE: sp_accept_proposal(client_id, proposal_id)
--    Enforces ownership, active account status, Open project status, and
--    Pending proposal status; locks rows to serialize competing selections;
--    creates assignment, accepts selected proposal, rejects other pending
--    proposals, and moves project to In Progress atomically.
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_accept_proposal$$

CREATE PROCEDURE sp_accept_proposal(
    IN p_client_id BIGINT UNSIGNED,
    IN p_proposal_id BIGINT UNSIGNED
)
BEGIN
    DECLARE v_project_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_owner_client_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_project_status VARCHAR(30) DEFAULT NULL;
    DECLARE v_freelancer_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_quoted_amount DECIMAL(12,2) DEFAULT NULL;
    DECLARE v_proposal_status VARCHAR(30) DEFAULT NULL;
    DECLARE v_client_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_freelancer_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_existing_assignments INT UNSIGNED DEFAULT 0;
    DECLARE v_assignment_id BIGINT UNSIGNED DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    -- Locate target project first so all competing selections acquire locks
    -- in a consistent order (projects -> proposals -> assignments) to avoid deadlocks.
    SELECT project_id
    INTO v_project_id
    FROM proposals
    WHERE id = p_proposal_id;

    IF v_project_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Proposal not found.';
    END IF;

    START TRANSACTION;

    -- Lock the project row to serialize concurrent proposal acceptances.
    SELECT client_id, status
    INTO v_owner_client_id, v_project_status
    FROM projects
    WHERE id = v_project_id
    FOR UPDATE;

    IF v_owner_client_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Associated project not found.';
    END IF;

    IF v_owner_client_id <> p_client_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Access denied: only the owning client can accept a proposal.';
    END IF;

    IF v_project_status <> 'Open' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Only an Open project can accept a proposal.';
    END IF;

    -- Verify client account is Active.
    SELECT account_status
    INTO v_client_status
    FROM users
    WHERE id = p_client_id
    FOR SHARE;

    IF v_client_status <> 'Active' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Suspended client accounts cannot accept proposals.';
    END IF;

    -- Lock the chosen proposal row.
    SELECT freelancer_id, quoted_amount, status
    INTO v_freelancer_id, v_quoted_amount, v_proposal_status
    FROM proposals
    WHERE id = p_proposal_id
      AND project_id = v_project_id
    FOR UPDATE;

    IF v_proposal_status <> 'Pending' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Only a Pending proposal can be accepted.';
    END IF;

    -- Verify freelancer account is Active.
    SELECT account_status
    INTO v_freelancer_status
    FROM users
    WHERE id = v_freelancer_id
    FOR SHARE;

    IF v_freelancer_status <> 'Active' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cannot assign a suspended freelancer account.';
    END IF;

    -- Guard against duplicate assignment on the same project.
    SELECT COUNT(*)
    INTO v_existing_assignments
    FROM assignments
    WHERE project_id = v_project_id
    FOR UPDATE;

    IF v_existing_assignments > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'This project already has an active assignment.';
    END IF;

    -- Create the single assignment record.
    INSERT INTO assignments (
        project_id,
        proposal_id,
        client_id,
        freelancer_id,
        agreed_amount
    ) VALUES (
        v_project_id,
        p_proposal_id,
        p_client_id,
        v_freelancer_id,
        v_quoted_amount
    );

    SET v_assignment_id = LAST_INSERT_ID();

    -- Accept the chosen proposal and reject all other pending proposals.
    UPDATE proposals
    SET status = 'Accepted'
    WHERE id = p_proposal_id;

    UPDATE proposals
    SET status = 'Rejected'
    WHERE project_id = v_project_id
      AND id <> p_proposal_id
      AND status = 'Pending';

    -- Transition project status (fires trg_projects_status_update).
    UPDATE projects
    SET status = 'In Progress'
    WHERE id = v_project_id;

    COMMIT;

    SELECT v_assignment_id AS assignment_id, v_project_id AS project_id;
END$$

DELIMITER ;

-- ----------------------------------------------------------------------------
-- 4. VIEWS: Reporting and summary views (pre-aggregated to prevent fan-out)
-- ----------------------------------------------------------------------------

-- 4a. Project and Assignment Summary View
CREATE OR REPLACE VIEW vw_project_assignment_summary AS
SELECT
    p.id AS project_id,
    p.listing_type,
    p.title AS project_title,
    p.status AS project_status,
    p.budget,
    p.deadline,
    p.created_at AS project_created_at,
    p.client_id,
    cu.full_name AS client_name,
    cp.client_type,
    cp.organization_name,
    p.service_id,
    s.name AS service_name,
    sc.id AS category_id,
    sc.name AS category_name,
    COALESCE(prop_agg.total_proposals, 0) AS total_proposals,
    COALESCE(prop_agg.pending_proposals, 0) AS pending_proposals,
    COALESCE(req_agg.requirement_count, 0) AS requirement_count,
    COALESCE(skill_agg.skill_count, 0) AS required_skill_count,
    a.id AS assignment_id,
    a.freelancer_id,
    fu.full_name AS freelancer_name,
    a.agreed_amount,
    a.assigned_at,
    a.completed_at,
    COALESCE(upd_agg.update_count, 0) AS progress_update_count,
    COALESCE(pay_agg.paid_total, 0.00) AS paid_total,
    COALESCE(pay_agg.pending_total, 0.00) AS pending_total
FROM projects p
INNER JOIN users cu ON cu.id = p.client_id
INNER JOIN client_profiles cp ON cp.user_id = p.client_id
INNER JOIN ai_services s ON s.id = p.service_id
INNER JOIN service_categories sc ON sc.id = s.category_id
LEFT JOIN (
    SELECT
        project_id,
        COUNT(*) AS total_proposals,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_proposals
    FROM proposals
    GROUP BY project_id
) prop_agg ON prop_agg.project_id = p.id
LEFT JOIN (
    SELECT project_id, COUNT(*) AS requirement_count
    FROM project_requirements
    GROUP BY project_id
) req_agg ON req_agg.project_id = p.id
LEFT JOIN (
    SELECT project_id, COUNT(*) AS skill_count
    FROM project_skills
    GROUP BY project_id
) skill_agg ON skill_agg.project_id = p.id
LEFT JOIN assignments a ON a.project_id = p.id
LEFT JOIN users fu ON fu.id = a.freelancer_id
LEFT JOIN (
    SELECT assignment_id, COUNT(*) AS update_count
    FROM project_progress_updates
    GROUP BY assignment_id
) upd_agg ON upd_agg.assignment_id = a.id
LEFT JOIN (
    SELECT
        assignment_id,
        SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END) AS paid_total,
        SUM(CASE WHEN status = 'Pending' THEN amount ELSE 0 END) AS pending_total
    FROM payments
    GROUP BY assignment_id
) pay_agg ON pay_agg.assignment_id = a.id;

-- 4b. Payment Report View (1:1 grain per payment row)
CREATE OR REPLACE VIEW vw_payment_report AS
SELECT
    pay.id AS payment_id,
    pay.reference_number,
    pay.assignment_id,
    a.project_id,
    p.title AS project_title,
    p.listing_type,
    p.status AS project_status,
    s.id AS service_id,
    s.name AS service_name,
    sc.id AS category_id,
    sc.name AS category_name,
    pay.client_id,
    cu.full_name AS client_name,
    pay.freelancer_id,
    fu.full_name AS freelancer_name,
    a.agreed_amount,
    pay.amount,
    pay.commission_rate,
    pay.commission_amount,
    (pay.amount - pay.commission_amount) AS net_freelancer_amount,
    pay.payment_note,
    pay.status AS payment_status,
    pay.paid_at,
    pay.created_at AS payment_created_at
FROM payments pay
INNER JOIN assignments a ON a.id = pay.assignment_id
INNER JOIN projects p ON p.id = a.project_id
INNER JOIN ai_services s ON s.id = p.service_id
INNER JOIN service_categories sc ON sc.id = s.category_id
INNER JOIN users cu ON cu.id = pay.client_id
INNER JOIN users fu ON fu.id = pay.freelancer_id;

-- 4c. Freelancer Rating Summary View (derived tables prevent cross-join inflation)
CREATE OR REPLACE VIEW vw_freelancer_rating_summary AS
SELECT
    u.id AS freelancer_id,
    u.full_name,
    u.account_status,
    fp.headline,
    fp.years_experience,
    fp.hourly_rate,
    fp.availability_status,
    COALESCE(rev_agg.review_count, 0) AS review_count,
    ROUND(rev_agg.avg_rating, 2) AS average_rating,
    COALESCE(asg_agg.total_assignments, 0) AS total_assignments,
    COALESCE(asg_agg.completed_assignments, 0) AS completed_assignments,
    COALESCE(pay_agg.total_paid_volume, 0.00) AS total_paid_volume
FROM users u
INNER JOIN freelancer_profiles fp ON fp.user_id = u.id
LEFT JOIN (
    SELECT
        reviewee_id,
        COUNT(*) AS review_count,
        AVG(rating) AS avg_rating
    FROM reviews
    GROUP BY reviewee_id
) rev_agg ON rev_agg.reviewee_id = u.id
LEFT JOIN (
    SELECT
        a.freelancer_id,
        COUNT(*) AS total_assignments,
        SUM(CASE WHEN p.status = 'Completed' THEN 1 ELSE 0 END) AS completed_assignments
    FROM assignments a
    INNER JOIN projects p ON p.id = a.project_id
    GROUP BY a.freelancer_id
) asg_agg ON asg_agg.freelancer_id = u.id
LEFT JOIN (
    SELECT
        freelancer_id,
        SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END) AS total_paid_volume
    FROM payments
    GROUP BY freelancer_id
) pay_agg ON pay_agg.freelancer_id = u.id
WHERE u.role = 'freelancer';

-- 4d. Service Demand Summary View
CREATE OR REPLACE VIEW vw_service_demand_summary AS
SELECT
    s.id AS service_id,
    s.name AS service_name,
    s.is_active AS service_is_active,
    sc.id AS category_id,
    sc.name AS category_name,
    COUNT(p.id) AS total_requests,
    SUM(CASE WHEN p.status = 'Open' THEN 1 ELSE 0 END) AS open_requests,
    SUM(CASE WHEN p.status = 'Completed' THEN 1 ELSE 0 END) AS completed_requests,
    COALESCE(SUM(a.agreed_amount), 0.00) AS total_agreed_value
FROM ai_services s
INNER JOIN service_categories sc ON sc.id = s.category_id
LEFT JOIN projects p ON p.service_id = s.id
LEFT JOIN assignments a ON a.project_id = p.id
GROUP BY s.id, s.name, s.is_active, sc.id, sc.name;

DROP FUNCTION IF EXISTS fn_freelancer_average_rating;
DROP PROCEDURE IF EXISTS sp_list_freelancers_by_skill;

DELIMITER $$

CREATE FUNCTION fn_freelancer_average_rating(p_freelancer_id BIGINT UNSIGNED)
RETURNS DECIMAL(3,2)
NOT DETERMINISTIC
READS SQL DATA
BEGIN
    RETURN (
        SELECT AVG(r.rating)
        FROM reviews r
        JOIN freelancer_profiles f ON f.user_id = r.reviewee_id
        WHERE f.user_id = p_freelancer_id
    );
END$$

CREATE PROCEDURE sp_list_freelancers_by_skill(IN p_skill_id INT UNSIGNED)
READS SQL DATA
BEGIN
    SELECT u.id, u.full_name, f.headline, f.hourly_rate,
           fs.proficiency_level, fn_freelancer_average_rating(u.id) AS average_rating
    FROM freelancer_skills fs
    JOIN ai_skills s ON s.id = fs.skill_id AND s.is_active = 1
    JOIN freelancer_profiles f ON f.user_id = fs.freelancer_id
    JOIN users u ON u.id = f.user_id AND u.account_status = 'Active'
    WHERE fs.skill_id = p_skill_id
    ORDER BY average_rating DESC, u.id;
END$$

DELIMITER ;
