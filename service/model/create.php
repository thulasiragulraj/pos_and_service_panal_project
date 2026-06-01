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
require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function clean($val) {
    return trim((string)$val);
}

function fail($code, $msg, $extra = []) {
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $msg
    ], $extra));
    exit;
}

/* =========================
   AUTH (ADMIN ONLY)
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
    fail(400, "Invalid JSON");
}

$brand_id  = (int)($data['brand_id'] ?? 0);
$model_name = clean($data['model_name'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($brand_id <= 0) {
    fail(422, "brand_id is required");
}

if ($model_name === '') {
    fail(422, "model_name is required");
}

if (strlen($model_name) < 2 || strlen($model_name) > 100) {
    fail(422, "model_name must be between 2 and 100 characters");
}

if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)\/\+]+$/', $model_name)) {
    fail(422, "model_name contains invalid characters");
}

/* =========================
   BRAND CHECK
========================= */
try {
    $stmt = $pdo->prepare("SELECT id, brand_name FROM brands WHERE id=?");
    $stmt->execute([$brand_id]);
    $brand = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$brand) {
        fail(404, "Brand not found");
    }

} catch (PDOException $e) {
    fail(500, "Brand validation failed", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DUPLICATE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id FROM service_models
        WHERE brand_id = ?
        AND LOWER(model_name) = LOWER(?)
        LIMIT 1
    ");
    $stmt->execute([$brand_id, $model_name]);

    if ($stmt->fetch()) {
        fail(409, "Model already exists for this brand");
    }

} catch (PDOException $e) {
    fail(500, "Duplicate check failed", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   INSERT
========================= */
try {
    $stmt = $pdo->prepare("
        INSERT INTO service_models
        (brand_id, model_name, created_at)
        VALUES (?, ?, NOW())
    ");

    $stmt->execute([$brand_id, $model_name]);

    $modelId = (int)$pdo->lastInsertId();

} catch (PDOException $e) {
    fail(500, "Insert failed", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH CREATED
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT 
            sm.id,
            sm.brand_id,
            b.brand_name,
            sm.model_name,
            sm.created_at
        FROM service_models sm
        JOIN brands b ON b.id = sm.brand_id
        WHERE sm.id = ?
        LIMIT 1
    ");

    $stmt->execute([$modelId]);
    $model = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Fetch failed", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   RESPONSE
========================= */
http_response_code(201);
echo json_encode([
    "success" => true,
    "message" => "Service model created successfully",
    "created_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? ''
    ],
    "data" => $model
]);
exit;