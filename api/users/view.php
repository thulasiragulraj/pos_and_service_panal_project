<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "GET method only"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   REQUIRED FILES
========================= */
require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function fail($code, $message, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   AUTH CHECK
   logged-in user can view only own profile
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

$myId = (int)($authUser['id'] ?? 0);
if ($myId <= 0) {
    fail(401, "Unauthorized");
}

/* =========================
   FETCH OWN PROFILE
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            id,
            role_id,
            store_id,
            name,
            username,
            email,
            phone,
            status,
            created_at
        FROM users
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$myId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        fail(404, "User not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch profile", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Profile fetched successfully",
    "data" => $user
], JSON_UNESCAPED_UNICODE);
exit;