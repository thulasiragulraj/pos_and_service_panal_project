<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

if (!defined('JWT_SECRET')) {
    define('JWT_SECRET', 'change_this_in_env_super_secret_key');
}

if (!defined('JWT_ISSUER')) {
    define('JWT_ISSUER', 'lena-pos-backend');
}

if (!defined('JWT_EXPIRE_TIME')) {
    define('JWT_EXPIRE_TIME', 86400); // 1 day
}

function create_jwt(array $user, int $expSeconds = JWT_EXPIRE_TIME): string
{
    $now = time();

    $payload = [
        'iat' => $now,
        'nbf' => $now,
        'exp' => $now + $expSeconds,
        'iss' => JWT_ISSUER,
        'data' => [
            'id'       => $user['id'] ?? null,
            'role_id'  => $user['role_id'] ?? null,
            'store_id' => $user['store_id'] ?? null,
            'name'     => $user['name'] ?? '',
            'username' => $user['username'] ?? '',
            'email'    => $user['email'] ?? '',
            'phone'    => $user['phone'] ?? '',
            'role'     => $user['role'] ?? '',
            'status'   => $user['status'] ?? 1
        ]
    ];

    return JWT::encode($payload, JWT_SECRET, 'HS256');
}

function decode_jwt(string $token): ?array
{
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256'));
        return (array)$decoded;
    } catch (Exception $e) {
        return null;
    }
}

function get_bearer_token(): ?string
{
    $authHeader = '';

    if (function_exists('getallheaders')) {
        $headers = getallheaders();

        if (isset($headers['Authorization'])) {
            $authHeader = $headers['Authorization'];
        } elseif (isset($headers['authorization'])) {
            $authHeader = $headers['authorization'];
        }
    }

    if (!$authHeader && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
    }

    if (!$authHeader && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }

    if (!$authHeader && isset($_SERVER['Authorization'])) {
        $authHeader = $_SERVER['Authorization'];
    }

    if (!$authHeader) {
        return null;
    }

    if (preg_match('/Bearer\s+(\S+)/i', $authHeader, $matches)) {
        return $matches[1];
    }

    return null;
}

function get_auth_user(): ?array
{
    $token = get_bearer_token();

    if (!$token) {
        return null;
    }

    $decoded = decode_jwt($token);

    if (!$decoded || !isset($decoded['data'])) {
        return null;
    }

    $user = (array)$decoded['data'];

    if (($user['status'] ?? 0) != 1) {
        return null;
    }

    return $user;
}

function require_auth(): array
{
    $user = get_auth_user();

    if (!$user) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "Unauthorized"
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    return $user;
}

function require_role(array $roles): array
{
    $user = require_auth();

    if (!in_array($user['role'] ?? '', $roles, true)) {
        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => "Access denied"
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    return $user;
}