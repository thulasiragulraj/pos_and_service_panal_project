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
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* =========================
   INPUTS
========================= */
$brand_name = clean($data['brand_name'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($brand_name === '') {
    fail(422, "brand_name is required");
}

if (strlen($brand_name) < 2 || strlen($brand_name) > 100) {
    fail(422, "brand_name must be between 2 and 100 characters");
}

if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)]+$/', $brand_name)) {
    fail(422, "brand_name contains invalid characters");
}

/* =========================
   DUPLICATE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id, brand_name
        FROM brands
        WHERE LOWER(brand_name) = LOWER(?)
        LIMIT 1
    ");
    $stmt->execute([$brand_name]);
    $existingBrand = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existingBrand) {
        fail(409, "Brand already exists");
    }
} catch (PDOException $e) {
    fail(500, "Failed to check duplicate brand", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   INSERT BRAND
========================= */
try {
    $stmt = $pdo->prepare("
        INSERT INTO brands (
            brand_name,
            created_at
        ) VALUES (
            :brand_name,
            NOW()
        )
    ");

    $stmt->bindValue(':brand_name', $brand_name, PDO::PARAM_STR);
    $stmt->execute();

    $brandId = (int)$pdo->lastInsertId();
} catch (PDOException $e) {
    fail(500, "Failed to add brand", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH CREATED BRAND
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            id,
            brand_name,
            created_at
        FROM brands
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$brandId]);
    $brand = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$brand) {
        fail(500, "Brand created but failed to fetch brand data");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch created brand", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(201);
echo json_encode([
    "success" => true,
    "message" => "Brand added successfully",
    "created_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "data" => $brand
], JSON_UNESCAPED_UNICODE);
exit;