<?php

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

cors();
$auth = require_auth();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') json_fail('Method not allowed', 405);

$uid  = (int)($auth['uid'] ?? 0);
$role = (string)($auth['role'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));
$per  = (int)($_GET['per_page'] ?? 10);
if ($per < 1) $per = 10;
if ($per > 50) $per = 50;
$offset = ($page - 1) * $per;

$status = trim((string)($_GET['status'] ?? ''));
$date   = trim((string)($_GET['date'] ?? ''));
$from   = trim((string)($_GET['from'] ?? ''));
$to     = trim((string)($_GET['to'] ?? ''));
$q      = trim((string)($_GET['q'] ?? ''));

$filterTechId   = (int)($_GET['tech_id'] ?? 0);
$filterClientId = (int)($_GET['client_id'] ?? 0);

$w = [];
$params = [];

function is_date(string $s): bool
{
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $s);
}

// RBAC base filter
if ($role === 'admin') {
    // admin: opcionalmente filtra por tech/client
    if ($filterTechId > 0) {
        $w[] = "a.tech_id = :ftech";
        $params[':ftech'] = $filterTechId;
    }
    if ($filterClientId > 0) {
        $w[] = "a.client_id = :fclient";
        $params[':fclient'] = $filterClientId;
    }
} elseif ($role === 'tech') {
    $w[] = "a.tech_id = :uid";
    $params[':uid'] = $uid;
} else { // client (default)
    $w[] = "a.client_id = :uid";
    $params[':uid'] = $uid;
}

// status filter
if ($status !== '') {
    $allowedStatus = ['pendiente', 'en_proceso', 'completado'];
    if (!in_array($status, $allowedStatus, true)) json_fail('Invalid status', 422);
    $w[] = "a.status = :status";
    $params[':status'] = $status;
}

// date filters
if ($date !== '') {
    if (!is_date($date)) json_fail('Invalid date', 422);
    $w[] = "a.appt_date = :date";
    $params[':date'] = $date;
} else {
    if ($from !== '') {
        if (!is_date($from)) json_fail('Invalid from', 422);
        $w[] = "a.appt_date >= :from";
        $params[':from'] = $from;
    }
    if ($to !== '') {
        if (!is_date($to)) json_fail('Invalid to', 422);
        $w[] = "a.appt_date <= :to";
        $params[':to'] = $to;
    }
}

// search q
if ($q !== '') {
    $needle = '%' . $q . '%';
    $w[] = "(
    a.problem_desc LIKE :q
    OR c.name LIKE :q OR c.email LIKE :q
    OR t.name LIKE :q OR t.email LIKE :q
  )";
    $params[':q'] = $needle;
}

$whereSql = $w ? ('WHERE ' . implode(' AND ', $w)) : '';

$baseUrl = rtrim(env('BASE_URL', 'https://devzamora.com/soporte/api'), '/');

$sql = "
  SELECT
    a.id,
    a.appt_date,
    TIME_FORMAT(a.appt_time, '%H:%i') AS appt_time,
    a.status,
    a.problem_desc,
    a.evidence_image,
    a.client_signature,
    a.notes,
    a.created_at,
    a.updated_at,

    a.client_id,
    c.name  AS client_name,
    c.email AS client_email,
    c.phone AS client_phone,

    a.tech_id,
    t.name  AS tech_name,
    t.email AS tech_email,
    t.phone AS tech_phone,

    a.service_id,
    s.name AS service_name,
    s.duration_min,
    s.base_price
  FROM appointments a
  INNER JOIN users c ON c.id = a.client_id
  INNER JOIN users t ON t.id = a.tech_id
  INNER JOIN services s ON s.id = a.service_id
  $whereSql
  ORDER BY a.appt_date DESC, a.appt_time DESC
  LIMIT :limit OFFSET :offset
";

$countSql = "
  SELECT COUNT(*) AS total
  FROM appointments a
  INNER JOIN users c ON c.id = a.client_id
  INNER JOIN users t ON t.id = a.tech_id
  INNER JOIN services s ON s.id = a.service_id
  $whereSql
";

$countStmt = $pdo->prepare($countSql);
foreach ($params as $k => $v) $countStmt->bindValue($k, $v);
$countStmt->execute();
$total = (int)($countStmt->fetch()['total'] ?? 0);

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $per, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$items = $stmt->fetchAll();

// Agregar URLs públicas
foreach ($items as &$it) {
    $it['evidence_url'] = $it['evidence_image'] ? ($baseUrl . '/' . ltrim($it['evidence_image'], '/')) : null;
    $it['signature_url'] = $it['client_signature'] ? ($baseUrl . '/' . ltrim($it['client_signature'], '/')) : null;
}
unset($it);

json_ok([
    'page' => $page,
    'per_page' => $per,
    'total' => $total,
    'items' => $items
]);
