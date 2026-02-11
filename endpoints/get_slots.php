<?php
// api/endpoints/get_slots.php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';

cors();
$auth = require_auth(); // puedes permitir público si quieres; aquí va protegido

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') json_fail('Method not allowed', 405);

$techId = (int)($_GET['tech_id'] ?? 0);
$date   = trim((string)($_GET['date'] ?? ''));

if ($techId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    json_fail('tech_id and date(YYYY-MM-DD) required', 422);
}

$dt = new DateTime($date);
$dayOfWeek = (int)$dt->format('N'); // 1..7

// 1) Obtener disponibilidad del técnico para ese día
$av = $pdo->prepare("
  SELECT start_time, end_time, slot_minutes
  FROM tech_availability
  WHERE tech_id = :tid AND day_of_week = :dow AND is_active = 1
  ORDER BY start_time ASC
");
$av->execute([':tid' => $techId, ':dow' => $dayOfWeek]);
$rows = $av->fetchAll();

if (!$rows) json_ok(['slots' => []]);

// 2) Citas ya ocupadas ese día
$bookedStmt = $pdo->prepare("
  SELECT TIME_FORMAT(appt_time, '%H:%i') AS t
  FROM appointments
  WHERE tech_id = :tid AND appt_date = :d
    AND status IN ('pendiente','en_proceso')
");
$bookedStmt->execute([':tid' => $techId, ':d' => $date]);
$booked = [];
foreach ($bookedStmt->fetchAll() as $r) $booked[$r['t']] = true;

$slots = [];

foreach ($rows as $r) {
    $start = new DateTime("$date " . $r['start_time']);
    $end   = new DateTime("$date " . $r['end_time']);
    $step  = max(15, (int)$r['slot_minutes']);

    while ($start < $end) {
        $t = $start->format('H:i');
        if (!isset($booked[$t])) $slots[] = $t;
        $start->modify("+$step minutes");
    }
}

$slots = array_values(array_unique($slots));
sort($slots);

json_ok(['slots' => $slots]);
