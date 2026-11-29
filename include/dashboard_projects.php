<?php
// Service assignments are stored as names/codes, not user IDs. Match complete
// saved identities only: never infer initials or use partial-name matching.
function dashboardProjectIdentity($value) {
    return strtolower(trim((string)$value));
}

function dashboardProjectsForUser(PDO $db, $userId) {
    if ((int)$userId <= 0) return [];
    $userQuery = $db->prepare('SELECT user_name, abbreviation FROM user WHERE user_id = ?');
    $userQuery->execute([(int)$userId]);
    $user = $userQuery->fetch(PDO::FETCH_ASSOC);
    if (!$user) return [];

    $identities = array_values(array_unique(array_filter([
        dashboardProjectIdentity($user['user_name']),
        dashboardProjectIdentity($user['abbreviation'])
    ], 'strlen')));
    if (!$identities) return [];

    $roles = ['handel_by' => 'Dealing Officer', 'auditor' => 'Lead Auditor', 'consultant' => 'Lead Consultant'];
    $conditions = [];
    $params = [];
    foreach ($roles as $column => $label) {
        $conditions[] = 'LOWER(TRIM(s.' . $column . ')) IN (' . implode(',', array_fill(0, count($identities), '?')) . ')';
        $params = array_merge($params, $identities);
    }
    $query = $db->prepare("SELECT s.service_id, s.customer_id, c.company_name,
        s.service_type, s.add_service_to, s.handel_by, s.auditor, s.consultant,
        (SELECT f.service_name FROM customer_service_flow f
         WHERE f.service_id = s.service_id AND f.customer_id = s.customer_id LIMIT 1) AS service_name
        FROM services s INNER JOIN customer_details c ON c.customer_id = s.customer_id
        WHERE LOWER(TRIM(s.add_service_to)) IN ('under marketing', 'under working')
          AND LOWER(TRIM(COALESCE(s.is_delete, ''))) NOT IN ('y', 'yes', '1')
          AND LOWER(TRIM(COALESCE(c.is_delete, ''))) NOT IN ('y', 'yes', '1')
          AND (" . implode(' OR ', $conditions) . ")
        ORDER BY c.company_name, s.customer_id, s.service_id DESC");
    $query->execute($params);
    $projects = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $project) {
        $project['roles'] = [];
        foreach ($roles as $column => $label) {
            if (in_array(dashboardProjectIdentity($project[$column]), $identities, true)) {
                $project['roles'][] = $label;
            }
        }
        // Keep PHP's exact identity comparison authoritative even on databases
        // whose collation equates otherwise different names.
        if (!$project['roles']) continue;
        $project['add_service_to'] = dashboardProjectIdentity($project['add_service_to']) === 'under marketing'
            ? 'Under Marketing' : 'Under Working';
        $projects[] = $project;
    }
    return $projects;
}
