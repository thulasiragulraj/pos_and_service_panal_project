<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method only"
    ]);
    exit;
}

/* =========================
   REQUIRED FILES
========================= */
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function fail($code, $message)
{
    http_response_code($code);
    echo json_encode([
        "success" => false,
        "message" => $message
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   GET AUTH USER
========================= */
$user = get_auth_user();

if (!$user) {
    fail(401, "Unauthorized");
}

/* =========================
   LOGOUT SUCCESS
========================= */

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Logout successful",
    "user" => [
        "id" => $user['id'] ?? null,
        "email" => $user['email'] ?? '',
        "role" => $user['role'] ?? ''
    ]
], JSON_UNESCAPED_UNICODE);
exit;