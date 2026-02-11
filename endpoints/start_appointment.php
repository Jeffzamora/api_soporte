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
$uid  = (int)($auth['uid'] ?? 0);

if ($role !== 'tech' && $role !== 'admin') json_fail('Forbidden', 403);

$body = json_decode(file_get_contents('php://input'), true);
$appointmentId = (int)($body['appointment_id'] ?? 0);
if ($appointmentId <= 0) json_fail('appointment_id required', 422);

$q = $pdo->prepare("SELECT id, tech_id, status FROM appointments WHERE id=:id LIMIT 1");
$q->execute([':id' => $appointmentId]);
$row = $q->fetch();
if (!$row) json_fail('Appointment not found', 404);

if ($role === 'tech' && (int)$row['tech_id'] !== $uid) json_fail('Forbidden', 403);
if ((string)$row['status'] === 'completado') json_fail('Appointment already completed', 409);

$u = $pdo->prepare("UPDATE appointments SET status='en_proceso' WHERE id=:id");
$u->execute([':id' => $appointmentId]);

json_ok(['appointment_id' => $appointmentId, 'status' => 'en_proceso']);
