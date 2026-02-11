<?php
// api/endpoints/login.php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/cors.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/jwt.php';

cors();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail('Method not allowed', 405);
}

$body = json_decode(file_get_contents('php://input'), true);
$email = trim((string)($body['email'] ?? ''));
$pass  = (string)($body['password'] ?? '');

if ($email === '' || $pass === '') json_fail('Email/password required', 422);

$stmt = $pdo->prepare("SELECT id, role, name, email, password_hash, is_active FROM users WHERE email = :email LIMIT 1");
$stmt->execute([':email' => $email]);
$u = $stmt->fetch();

if (!$u || (int)$u['is_active'] !== 1) json_fail('Invalid credentials', 401);
if (!password_verify($pass, (string)$u['password_hash'])) json_fail('Invalid credentials', 401);

$secret = env('JWT_SECRET','');
if (strlen($secret) < 32) json_fail('Server misconfigured: JWT_SECRET too short', 500);

$token = jwt_sign([
    'uid'  => (int)$u['id'],
    'role' => (string)$u['role'],
    'name' => (string)$u['name'],
    'email' => (string)$u['email'],
], env('JWT_SECRET', ''), 86400);

json_ok([
    'token' => $token,
    'user' => [
        'id' => (int)$u['id'],
        'role' => (string)$u['role'],
        'name' => (string)$u['name'],
        'email' => (string)$u['email'],
    ]
]);
