<?php
/**
 * Shared Domain Helpers, Validation Rules, and Query Repositories
 */

function get_platform_settings(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT setting_key, setting_value, description FROM platform_settings');
    $settings = [];
    foreach ($stmt->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    return $settings;
}

function get_platform_name(PDO $pdo): string
{
    static $name = null;
    if ($name !== null) {
        return $name;
    }
    $settings = get_platform_settings($pdo);
    $name = $settings['platform_name'] ?? 'AI Nexus Market';
    return $name;
}

function get_current_commission_rate(PDO $pdo): float
{
    $settings = get_platform_settings($pdo);
    return isset($settings['commission_rate_percent']) ? (float) $settings['commission_rate_percent'] : 10.00;
}

function get_active_categories(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, name, description
         FROM service_categories
         WHERE is_active = 1
         ORDER BY name ASC'
    )->fetchAll();
}

function get_active_services_grouped(PDO $pdo, ?int $includeServiceId = null): array
{
    $sql = 'SELECT s.id, s.category_id, s.name, s.description, s.base_price, s.is_active, sc.name AS category_name
            FROM ai_services s
            INNER JOIN service_categories sc ON sc.id = s.category_id
            WHERE (s.is_active = 1 AND sc.is_active = 1)';
    $params = [];
    if ($includeServiceId !== null) {
        $sql .= ' OR s.id = ?';
        $params[] = $includeServiceId;
    }
    $sql .= ' ORDER BY sc.name ASC, s.name ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_active_skills(PDO $pdo, array $includeSkillIds = []): array
{
    $includeSkillIds = array_values(array_unique(array_filter(array_map('intval', $includeSkillIds))));
    if (empty($includeSkillIds)) {
        return $pdo->query(
            'SELECT id, name, description, is_active
             FROM ai_skills
             WHERE is_active = 1
             ORDER BY name ASC'
        )->fetchAll();
    }

    $placeholders = implode(',', array_fill(0, count($includeSkillIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, name, description, is_active
         FROM ai_skills
         WHERE is_active = 1 OR id IN ($placeholders)
         ORDER BY name ASC"
    );
    $stmt->execute($includeSkillIds);
    return $stmt->fetchAll();
}

/**
 * Valid manual project status transitions controlled through forms.
 * Note: Open -> In Progress is handled exclusively by sp_accept_proposal().
 */
function allowed_client_project_transitions(string $currentStatus, bool $hasAssignment): array
{
    return match ($currentStatus) {
        'Draft'       => ['Open', 'Cancelled'],
        'Open'        => ['Draft', 'Cancelled'],
        'In Progress' => $hasAssignment ? ['Completed'] : ['Cancelled'],
        'Completed'   => [],
        'Cancelled'   => [],
        default       => [],
    };
}

/**
 * Valid payment status transitions.
 */
function allowed_payment_transitions(string $currentStatus): array
{
    return match ($currentStatus) {
        'Pending' => ['Paid', 'Failed'],
        'Paid'    => [],
        'Failed'  => [],
        default   => [],
    };
}

function get_project_full_detail(PDO $pdo, int $projectId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.*,
                s.name AS service_name, s.category_id, sc.name AS category_name,
                cu.full_name AS client_name, cu.email AS client_email, cu.account_status AS client_account_status,
                cp.client_type, cp.organization_name, cp.industry, cp.location AS client_location
         FROM projects p
         INNER JOIN ai_services s ON s.id = p.service_id
         INNER JOIN service_categories sc ON sc.id = s.category_id
         INNER JOIN users cu ON cu.id = p.client_id
         INNER JOIN client_profiles cp ON cp.user_id = p.client_id
         WHERE p.id = ?
         LIMIT 1'
    );
    $stmt->execute([$projectId]);
    $project = $stmt->fetch();
    if (!$project) {
        return null;
    }

    $reqStmt = $pdo->prepare(
        'SELECT id, requirement_order, requirement_text, priority
         FROM project_requirements
         WHERE project_id = ?
         ORDER BY requirement_order ASC, id ASC'
    );
    $reqStmt->execute([$projectId]);
    $project['requirements'] = $reqStmt->fetchAll();

    $skillStmt = $pdo->prepare(
        'SELECT sk.id, sk.name, sk.is_active
         FROM project_skills ps
         INNER JOIN ai_skills sk ON sk.id = ps.skill_id
         WHERE ps.project_id = ?
         ORDER BY sk.name ASC'
    );
    $skillStmt->execute([$projectId]);
    $project['skills'] = $skillStmt->fetchAll();

    $histStmt = $pdo->prepare(
        'SELECT id, old_status, new_status, changed_at
         FROM project_status_history
         WHERE project_id = ?
         ORDER BY changed_at ASC, id ASC'
    );
    $histStmt->execute([$projectId]);
    $project['status_history'] = $histStmt->fetchAll();

    $asgStmt = $pdo->prepare(
        'SELECT a.*, fu.full_name AS freelancer_name, fu.email AS freelancer_email,
                fp.headline AS freelancer_headline
         FROM assignments a
         INNER JOIN users fu ON fu.id = a.freelancer_id
         INNER JOIN freelancer_profiles fp ON fp.user_id = a.freelancer_id
         WHERE a.project_id = ?
         LIMIT 1'
    );
    $asgStmt->execute([$projectId]);
    $project['assignment'] = $asgStmt->fetch() ?: null;

    return $project;
}
