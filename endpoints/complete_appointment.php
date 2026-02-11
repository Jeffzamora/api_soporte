<?php
// api/endpoints/complete_appointment.php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

cors();
$auth = require_auth();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_fail('Method not allowed', 405);

$role = (string)($auth['role'] ?? '');
if ($role !== 'tech' && $role !== 'admin') json_fail('Forbidden', 403);

$appointmentId = (int)($_POST['appointment_id'] ?? 0);
$notes = trim((string)($_POST['notes'] ?? ''));

if ($appointmentId <= 0) json_fail('appointment_id required', 422);

$sigPath = null;

if (isset($_FILES['signature']) && is_uploaded_file($_FILES['signature']['tmp_name'])) {
    $f = $_FILES['signature'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_fail('Signature upload failed', 400);

    $maxBytes = 2 * 1024 * 1024;
    if ((int)$f['size'] > $maxBytes) json_fail('Signature too large (max 2MB)', 413);

    $mime = mime_content_type($f['tmp_name']) ?: '';
    $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) json_fail('Signature must be png/jpg/webp', 422);

    $dir = __DIR__ . '/../uploads/signatures';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $name = 'sig_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $name;

    if (!move_uploaded_file($f['tmp_name'], $dest)) json_fail('Could not save signature', 500);

    $sigPath = 'uploads/signatures/' . $name;
} else {
    json_fail('signature file required', 422);
}

// asegurar que ese técnico es el asignado (si no es admin)
if ($role === 'tech') {
    $q = $pdo->prepare("SELECT tech_id FROM appointments WHERE id=:id LIMIT 1");
    $q->execute([':id' => $appointmentId]);
    $row = $q->fetch();
    if (!$row) json_fail('Appointment not found', 404);
    if ((int)$row['tech_id'] !== (int)($auth['uid'] ?? 0)) json_fail('Forbidden', 403);
}

$up = $pdo->prepare("
  UPDATE appointments
  SET status='completado', client_signature=:sig, notes=:notes
  WHERE id=:id
");
$up->execute([':sig' => $sigPath, ':notes' => $notes, ':id' => $appointmentId]);

json_ok(['signature' => $sigPath]);
