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

$id          = (int)($data['id'] ?? 0);
$store_name  = array_key_exists('store_name', $data) ? clean($data['store_name']) : null;
$branch_code = array_key_exists('branch_code', $data) ? strtoupper(clean($data['branch_code'])) : null;
$city        = array_key_exists('city', $data) ? clean($data['city']) : null;
$address     = array_key_exists('address', $data) ? clean($data['address']) : null;
$phone       = array_key_exists('phone', $data) ? clean($data['phone']) : null;
$status      = array_key_exists('status', $data) ? (int)$data['status'] : null;

/* =========================
   BASIC VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "id is required");
}

/* =========================
   FETCH EXISTING STORE
========================= */
try {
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
    $stmt->execute([$id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        fail(404, "Store not found");
    }

} catch (PDOException $e) {
    fail(500, "Failed to fetch store", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FINAL VALUES
========================= */
$final_store_name  = $store_name  !== null ? $store_name : (string)$existing['store_name'];
$final_branch_code = $branch_code !== null ? $branch_code : (string)$existing['branch_code'];
$final_city        = $city        !== null ? $city : (string)($existing['city'] ?? '');
$final_address     = $address     !== null ? $address : (string)($existing['address'] ?? '');
$final_phone       = $phone       !== null ? $phone : (string)($existing['phone'] ?? '');
$final_status      = $status      !== null ? $status : (int)$existing['status'];

/* =========================
   VALIDATIONS
========================= */
if ($final_store_name === '') {
    fail(422, "store_name is required");
}

if (strlen($final_store_name) < 2 || strlen($final_store_name) > 100) {
    fail(422, "store_name must be between 2 and 100 characters");
}

if ($final_branch_code === '') {
    fail(422, "branch_code is required");
}

if (strlen($final_branch_code) < 2 || strlen($final_branch_code) > 30) {
    fail(422, "branch_code must be between 2 and 30 characters");
}

if ($final_city !== '' && strlen($final_city) > 100) {
    fail(422, "city must not exceed 100 characters");
}

if ($final_phone !== '' && strlen($final_phone) > 20) {
    fail(422, "phone must not exceed 20 characters");
}

if (!in_array($final_status, [0, 1], true)) {
    fail(422, "status must be 0 or 1");
}

if ($final_phone !== '' && !preg_match('/^[0-9+\-\s()]+$/', $final_phone)) {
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
          AND id <> ?
        LIMIT 1
    ");
    $stmt->execute([$final_store_name, $id]);
    if ($stmt->fetchColumn()) {
        fail(409, "store_name already exists");
    }

    $stmt = $pdo->prepare("
        SELECT id
        FROM stores
        WHERE branch_code = ?
          AND id <> ?
        LIMIT 1
    ");
    $stmt->execute([$final_branch_code, $id]);
    if ($stmt->fetchColumn()) {
        fail(409, "branch_code already exists");
    }

} catch (PDOException $e) {
    fail(500, "Failed to validate store update", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   UPDATE STORE
========================= */
try {
    $stmt = $pdo->prepare("
        UPDATE stores
        SET
            store_name = ?,
            branch_code = ?,
            city = ?,
            address = ?,
            phone = ?,
            status = ?
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $final_store_name,
        $final_branch_code,
        $final_city !== '' ? $final_city : null,
        $final_address !== '' ? $final_address : null,
        $final_phone !== '' ? $final_phone : null,
        $final_status,
        $id
    ]);

    /* fetch updated row */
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
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Store updated successfully",
        "updated_by" => [
            "id" => $authUser['id'] ?? null,
            "name" => $authUser['name'] ?? '',
            "role" => $authUser['role'] ?? ''
        ],
        "data" => $row
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (PDOException $e) {
    fail(500, "Failed to update store", [
        "error" => $e->getMessage()
    ]);
}