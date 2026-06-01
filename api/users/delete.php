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
   AUTH CHECK - ADMIN ONLY
========================= */
$authUser = require_role(['admin']);

$adminId = (int)($authUser['id'] ?? 0);
if ($adminId <= 0) {
    fail(401, "Unauthorized");
}

/* =========================
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* =========================
   INPUT
========================= */
$id = (int)($data['id'] ?? 0);

if ($id <= 0) {
    fail(422, "id is required and must be a valid integer");
}

/* =========================
   CHECK USER EXISTS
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
    $stmt->execute([$id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        fail(404, "User not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify user", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PREVENT SELF DELETE
========================= */
if ($id === $adminId) {
    fail(403, "Admin cannot delete own account");
}

/* =========================
   PREVENT LAST ADMIN DELETE
   (assuming role_id = 1 means admin)
========================= */
try {
    if ((int)$user['role_id'] === 1) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM users
            WHERE role_id = 1
        ");
        $stmt->execute();
        $adminCount = (int)$stmt->fetchColumn();

        if ($adminCount <= 1) {
            fail(409, "Cannot delete the last admin account");
        }
    }
} catch (PDOException $e) {
    fail(500, "Failed to validate admin delete rule", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DELETE USER
========================= */
try {
    $stmt = $pdo->prepare("
        DELETE FROM users
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);

    if ($stmt->rowCount() <= 0) {
        fail(500, "Failed to delete user");
    }
} catch (PDOException $e) {
    fail(500, "Failed to delete user", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "User deleted successfully",
    "deleted_user" => [
        "id" => $user['id'],
        "role_id" => $user['role_id'],
        "store_id" => $user['store_id'],
        "name" => $user['name'],
        "username" => $user['username'],
        "email" => $user['email'],
        "phone" => $user['phone'],
        "status" => $user['status'],
        "created_at" => $user['created_at']
    ],
    "deleted_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ]
], JSON_UNESCAPED_UNICODE);
exit;