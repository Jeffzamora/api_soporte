<?php
// api/endpoints/create_appointment.php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

cors();
$auth = require_auth();

$role = (string)($auth['role'] ?? '');
if ($role !== 'client' && $role !== 'admin') json_fail('Forbidden', 403);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_fail('Method not allowed', 405);

$clientId = (int)($auth['uid'] ?? 0);

$techId   = (int)($_POST['tech_id'] ?? 0);
$serviceId = (int)($_POST['service_id'] ?? 0);
$date     = trim((string)($_POST['appt_date'] ?? ''));
$time     = trim((string)($_POST['appt_time'] ?? ''));
$desc     = trim((string)($_POST['problem_desc'] ?? ''));

if ($clientId <= 0 || $techId <= 0 || $serviceId <= 0 || $desc === '') json_fail('Missing fields', 422);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) json_fail('Invalid appt_date', 422);
if (!preg_match('/^\d{2}:\d{2}$/', $time)) json_fail('Invalid appt_time (HH:MM)', 422);

$evidencePath = null;

// Validar técnico y servicio existentes/activos
$qTech = $pdo->prepare("SELECT id FROM users WHERE id=:id AND role='tech' AND is_active=1 LIMIT 1");
$qTech->execute([':id' => $techId]);
if (!$qTech->fetch()) json_fail('Invalid tech_id', 422);

$qSvc = $pdo->prepare("SELECT id FROM services WHERE id=:id AND is_active=1 LIMIT 1");
$qSvc->execute([':id' => $serviceId]);
if (!$qSvc->fetch()) json_fail('Invalid service_id', 422);

// Guardar imagen si viene
if (isset($_FILES['evidence']) && is_uploaded_file($_FILES['evidence']['tmp_name'])) {
    $f = $_FILES['evidence'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_fail('Evidence upload failed', 400);

    $maxBytes = 5 * 1024 * 1024;
    if ((int)$f['size'] > $maxBytes) json_fail('Evidence too large (max 5MB)', 413);

    $mime = mime_content_type($f['tmp_name']) ?: '';
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) json_fail('Evidence must be jpg/png/webp', 422);

    $dir = __DIR__ . '/../uploads/evidence';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $name = 'ev_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $name;

    if (!move_uploaded_file($f['tmp_name'], $dest)) json_fail('Could not save evidence', 500);

    $evidencePath = 'uploads/evidence/' . $name; // ruta relativa
}

// Evitar doble booking exacto
$chk = $pdo->prepare("SELECT id FROM appointments WHERE tech_id=:t AND appt_date=:d AND appt_time=:h AND status IN('pendiente','en_proceso') LIMIT 1");
$chk->execute([':t' => $techId, ':d' => $date, ':h' => $time . ':00']);
if ($chk->fetch()) json_fail('Slot already taken', 409);

$ins = $pdo->prepare("
  INSERT INTO appointments (client_id, tech_id, service_id, appt_date, appt_time, status, problem_desc, evidence_image)
  VALUES (:c, :t, :s, :d, :h, 'pendiente', :p, :img)
");
$ins->execute([
    ':c' => $clientId,
    ':t' => $techId,
    ':s' => $serviceId,
    ':d' => $date,
    ':h' => $time . ':00',
    ':p' => $desc,
    ':img' => $evidencePath
]);

json_ok(['appointment_id' => (int)$pdo->lastInsertId()]);
