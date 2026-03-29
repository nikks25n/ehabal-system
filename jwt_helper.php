<?php
// --- Polyfill for getallheaders() ---
if (!function_exists('getallheaders')) {
    function getallheaders() {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) === 'HTTP_') {
                $key = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $headers[$key] = $value;
            }
        }
        return $headers;
    }
}

require __DIR__ . '/../vendor/autoload.php';
use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;

const JWT_SECRET = 'your_strong_long_random_secret_here';

function create_jwt($userId, $role = 'passenger') {
    $now = time();
    $payload = [
        "iss" => "e-habal-app",
        "sub" => $userId,
        "role" => $role,
        "iat" => $now,
        "exp" => $now + (60 * 60 * 24) // 24 hours
    ];
    return JWT::encode($payload, JWT_SECRET, 'HS256');
}

function verify_jwt($token) {
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256'));
        return (array)$decoded;
    } catch (Exception $e) {
        return null;
    }
}

function get_bearer_token() {
    $h = getallheaders();
    if (!empty($h['Authorization'])) {
        if (preg_match('/Bearer\s(\S+)/', $h['Authorization'], $matches)) {
            return $matches[1];
        }
    }
    return null;
}