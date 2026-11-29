<?php
// Run: C:/xampp/php/php.exe tests/dashboard_projects_regression.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../include/dashboard_projects.php';
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_name TEXT, abbreviation TEXT)');
$db->exec('CREATE TABLE customer_details (customer_id INTEGER PRIMARY KEY, company_name TEXT, is_delete TEXT)');
$db->exec('CREATE TABLE services (service_id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, add_service_to TEXT, handel_by TEXT, auditor TEXT, consultant TEXT, is_delete TEXT)');
$db->exec('CREATE TABLE customer_service_flow (service_id INTEGER, customer_id INTEGER, service_name TEXT)');
$db->exec("INSERT INTO user VALUES (1, 'Alice Rao', 'AR*'), (2, 'Bob Shah', 'BS'), (3, 'Carol Jain', ''), (4, '', ''), (5, 'Vijay Giri', 'VBG')");
$db->exec("INSERT INTO customer_details VALUES (1, 'Client A', 'N'), (2, 'Deleted client', 'Y'), (3, 'Client C', NULL), (4, '<script>alert(1)</script>', '')");
$insert = $db->prepare('INSERT INTO services VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$fixtures = [
    [1, 1, 'CA', 'Under Marketing', 'AR*', 'Bob Shah', 'Carol Jain', 'N'],
    [2, 1, 'SA-1', 'Under Working', 'BS', 'Alice Rao', 'Carol Jain', 'N'],
    [3, 1, 'SA-2', 'Completed', 'AR*', 'Alice Rao', 'Alice Rao', 'N'],
    [4, 1, 'RC', 'Under Working', 'AR*', 'Alice Rao', 'Alice Rao', 'N'],
    [5, 2, 'CA', 'Under Working', 'AR*', '', '', 'N'],
    [6, 1, 'CA', 'Under Marketing', 'AR*', '', '', 'Y'],
    [7, 3, 'CA', ' under working ', ' ar* ', '', ' ALICE RAO ', NULL],
    [8, 3, 'CA', 'Under Working', '', 'Alice', 'Alice Rao Junior', 'N'],
    [9, 3, 'CA', 'Under Working', '', '', '', 'N'],
    [10, 4, 'CA', 'Under Marketing', '', '', 'Alice Rao', 'N'],
    [11, 3, 'CA', 'Under Marketing-CA', 'AR*', '', '', 'N'],
    [12, 3, 'CA', 'Under Payment', 'AR*', '', '', 'N'],
    [13, 3, 'CA', 'Under Working', 'VG*', '', '', 'N']
];
foreach ($fixtures as $fixture) $insert->execute($fixture);
$db->exec("INSERT INTO customer_service_flow VALUES (1, 1, 'ISO 9001'), (2, 1, 'ISO 14001')");
function checkProject($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function projectIds($projects) { $ids = array_column($projects, 'service_id'); sort($ids); return $ids; }
$alice = dashboardProjectsForUser($db, 1);
checkProject(projectIds($alice) === [1, 2, 4, 7, 10], 'Include every eligible service, excluding completed/deleted/partial-name/status matches');
checkProject(projectIds(dashboardProjectsForUser($db, 2)) === [1, 2], 'A shared service must appear for its auditor and dealing officer');
checkProject(projectIds(dashboardProjectsForUser($db, 3)) === [1, 2], 'Lead consultant must see their services even without an abbreviation');
foreach ([0, 4, 999, 5] as $id) checkProject(dashboardProjectsForUser($db, $id) === [], 'Blank, unknown or unverified identities must not match');
$byId = array_column($alice, null, 'service_id');
checkProject(count($byId[4]['roles']) === 3, 'Multiple assignments must share one row with all roles');
checkProject($byId[1]['service_name'] === 'ISO 9001' && $byId[2]['service_name'] === 'ISO 14001', 'Service names must belong to the exact service record');
checkProject($byId[7]['add_service_to'] === 'Under Working', 'Normalize status case/outer whitespace');
$db->exec("UPDATE services SET add_service_to = 'Completed' WHERE service_id = 1");
checkProject(projectIds(dashboardProjectsForUser($db, 1)) === [2, 4, 7, 10], 'Changed status must be reflected immediately');
$db->exec("UPDATE services SET auditor = 'Bob Shah' WHERE service_id = 2");
checkProject(projectIds(dashboardProjectsForUser($db, 1)) === [4, 7, 10], 'Reassigned services must leave the previous dashboard');
$userRow = ['user_id' => 1];
$userName = 'Alice <Rao>';
ob_start();
include __DIR__ . '/../include/dashboard_projects_component.php';
$html = ob_get_clean();
checkProject(strpos($html, '<script>alert(1)</script>') === false && strpos($html, '&lt;script&gt;') !== false, 'Escape client names');
checkProject(strpos($html, 'Alice &lt;Rao&gt;') !== false, 'Escape dashboard owner name');
$userRow = ['user_id' => 4];
ob_start(); include __DIR__ . '/../include/dashboard_projects_component.php'; $html = ob_get_clean();
checkProject(strpos($html, 'No active projects assigned') !== false, 'Render an accurate empty state');
echo "PASS: project assignments, statuses, multiple services/roles, deletion, reassignment, identity isolation and escaped rendering\n";
