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
require "../../middleware/auth.php";

/* =========================
   HELPERS
========================= */
function clean($value)
{
    return trim((string)$value);
}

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

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

$store_name  = clean($data['store_name'] ?? '');
$branch_code = strtoupper(clean($data['branch_code'] ?? ''));
$city        = clean($data['city'] ?? '');
$address     = clean($data['address'] ?? '');
$phone       = clean($data['phone'] ?? '');
$status      = isset($data['status']) ? (int)$data['status'] : 1;

/* =========================
   VALIDATIONS
========================= */
if ($store_name === '') {
    fail(422, "store_name is required");
}

if (strlen($store_name) < 2 || strlen($store_name) > 100) {
    fail(422, "store_name must be between 2 and 100 characters");
}

if ($branch_code === '') {
    fail(422, "branch_code is required");
}

if (strlen($branch_code) < 2 || strlen($branch_code) > 30) {
    fail(422, "branch_code must be between 2 and 30 characters");
}

if ($city !== '' && strlen($city) > 100) {
    fail(422, "city must not exceed 100 characters");
}

if ($phone !== '' && strlen($phone) > 20) {
    fail(422, "phone must not exceed 20 characters");
}

if (!in_array($status, [0, 1], true)) {
    fail(422, "status must be 0 or 1");
}

/* optional phone basic validation */
if ($phone !== '' && !preg_match('/^[0-9+\-\s()]+$/', $phone)) {
    fail(422, "phone format is invalid");
}

/* =========================
   DUPLICATE CHECKS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id
        FROM stores
        WHERE store_name = ?
        LIMIT 1
    ");
    $stmt->execute([$store_name]);
    if ($stmt->fetchColumn()) {
        fail(409, "store_name already exists");
    }

    $stmt = $pdo->prepare("
        SELECT id
        FROM stores
        WHERE branch_code = ?
        LIMIT 1
    ");
    $stmt->execute([$branch_code]);
    if ($stmt->fetchColumn()) {
        fail(409, "branch_code already exists");
    }

} catch (PDOException $e) {
    fail(500, "Failed to validate store", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   INSERT STORE
========================= */
try {
    $stmt = $pdo->prepare("
        INSERT INTO stores
        (
            store_name,
            branch_code,
            city,
            address,
            phone,
            status,
            created_at
        )
        VALUES
        (
            ?, ?, ?, ?, ?, ?, NOW()
        )
    ");

    $stmt->execute([
        $store_name,
        $branch_code,
        $city !== '' ? $city : null,
        $address !== '' ? $address : null,
        $phone !== '' ? $phone : null,
        $status
    ]);

    $store_id = (int)$pdo->lastInsertId();

    /* fetch inserted row */
    $stmt = $pdo->prepare("
        SELECT
            id,
            store_name,
            branch_code,
            city,
            address,
            phone,
            status,
            created_at
        FROM stores
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$store_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Store created successfully",
        "created_by" => [
            "id" => $authUser['id'] ?? null,
            "name" => $authUser['name'] ?? '',
            "role" => $authUser['role'] ?? ''
        ],
        "data" => $row
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (PDOException $e) {
    fail(500, "Failed to create store", [
        "error" => $e->getMessage()
    ]);
}