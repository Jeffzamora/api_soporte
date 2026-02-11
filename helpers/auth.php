<?php
// api/helpers/auth.php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/jwt.php';

function require_auth(): array
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
        json_fail('Missing Bearer token', 401);
    }
    $token = trim($m[1]);
    $secret = env('JWT_SECRET', '');
    if (strlen($secret) < 32) {
        json_fail('Server misconfigured: JWT_SECRET too short', 500);
    }

    $payload = jwt_verify($token, $secret);
    if (!$payload) json_fail('Invalid/expired token', 401);
    return $payload;
}
