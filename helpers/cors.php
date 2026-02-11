<?php

declare(strict_types=1);

function cors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    // Soporte opcional por .env:
    // CORS_ALLOWED_ORIGINS=https://devzamora.com,https://app.devzamora.com,http://localhost:5173
    $envAllowed = trim((string) (function_exists('env') ? env('CORS_ALLOWED_ORIGINS', '') : ''));
    $allowed = [];
    if ($envAllowed !== '') {
        $allowed = array_values(array_filter(array_map('trim', explode(',', $envAllowed))));
    }

    // Default seguro si no se define en .env
    if (empty($allowed)) {
        $allowed = [
            'https://devzamora.com',
        ];
    }

    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header("Access-Control-Allow-Origin: $origin");
        header("Vary: Origin");
    } else {
        // Si no hay Origin (por ejemplo Postman/Server-to-server), puedes permitirlo:
        header("Access-Control-Allow-Origin: https://devzamora.com");
    }

    header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Access-Control-Allow-Credentials: true");

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
