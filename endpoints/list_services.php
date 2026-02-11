<?php

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

cors();
require_auth();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') json_fail('Method not allowed', 405);

$stmt = $pdo->query("
  SELECT id, name, description, base_price, duration_min
  FROM services
  WHERE is_active=1
  ORDER BY name ASC
");

json_ok(['items' => $stmt->fetchAll()]);
