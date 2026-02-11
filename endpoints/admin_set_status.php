<?php

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

cors();
$auth = require_auth();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_fail('Method not allowed', 405);

$role = (string)($auth['role'] ?? '');
if ($role !== 'admin') json_fail('Forbidden', 403);

$body = json_decode(file_get_contents('php://input'), true);
$appointmentId = (int)($body['appointment_id'] ?? 0);
$status = trim((string)($body['status'] ?? ''));

$allowed = ['pendiente', 'en_proceso', 'completado'];
if ($appointmentId <= 0) json_fail('appointment_id required', 422);
if (!in_array($status, $allowed, true)) json_fail('Invalid status', 422);

$u = $pdo->prepare("UPDATE appointments SET status=:s WHERE id=:id");
$u->execute([':s' => $status, ':id' => $appointmentId]);

json_ok(['appointment_id' => $appointmentId, 'status' => $status]);
