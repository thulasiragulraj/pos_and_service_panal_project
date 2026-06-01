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
$id             = (int)($data['id'] ?? 0);
$brand_id       = (int)($data['brand_id'] ?? 0);
$model_name     = clean($data['model_name'] ?? '');
$color          = clean($data['color'] ?? '');
$ram            = clean($data['ram'] ?? '');
$storage        = clean($data['storage'] ?? '');
$purchase_price = $data['purchase_price'] ?? null;
$sale_price     = $data['sale_price'] ?? null;
$gst            = $data['gst'] ?? null;
$reorder_level  = $data['reorder_level'] ?? null;

/* =========================
   REQUIRED VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "id is required and must be a valid integer");
}

if ($brand_id <= 0) {
    fail(422, "brand_id is required and must be a valid integer");
}

if ($model_name === '') {
    fail(422, "model_name is required");
}

/* =========================
   NORMALIZE OPTIONAL VALUES
========================= */
$color   = ($color === '') ? null : $color;
$ram     = ($ram === '') ? null : $ram;
$storage = ($storage === '') ? null : $storage;

/* =========================
   FIELD VALIDATION
========================= */
if (strlen($model_name) < 2 || strlen($model_name) > 100) {
    fail(422, "model_name must be between 2 and 100 characters");
}

if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)\/\+]+$/', $model_name)) {
    fail(422, "model_name contains invalid characters");
}

if ($color !== null) {
    if (strlen($color) > 50) {
        fail(422, "color must not exceed 50 characters");
    }

    if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)\/\+]+$/', $color)) {
        fail(422, "color contains invalid characters");
    }
}

if ($ram !== null) {
    if (strlen($ram) > 50) {
        fail(422, "ram must not exceed 50 characters");
    }

    if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)\/\+]+$/', $ram)) {
        fail(422, "ram contains invalid characters");
    }
}

if ($storage !== null) {
    if (strlen($storage) > 50) {
        fail(422, "storage must not exceed 50 characters");
    }

    if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)\/\+]+$/', $storage)) {
        fail(422, "storage contains invalid characters");
    }
}

if ($purchase_price === null || $purchase_price === '') {
    fail(422, "purchase_price is required");
}
if (!is_numeric($purchase_price)) {
    fail(422, "purchase_price must be numeric");
}
$purchase_price = (float)$purchase_price;
if ($purchase_price < 0) {
    fail(422, "purchase_price cannot be negative");
}

if ($sale_price === null || $sale_price === '') {
    fail(422, "sale_price is required");
}
if (!is_numeric($sale_price)) {
    fail(422, "sale_price must be numeric");
}
$sale_price = (float)$sale_price;
if ($sale_price < 0) {
    fail(422, "sale_price cannot be negative");
}

if ($gst === null || $gst === '') {
    fail(422, "gst is required");
}
if (!is_numeric($gst)) {
    fail(422, "gst must be numeric");
}
$gst = (float)$gst;
if ($gst < 0) {
    fail(422, "gst cannot be negative");
}

if ($reorder_level === null || $reorder_level === '') {
    fail(422, "reorder_level is required");
}
if (!is_numeric($reorder_level) || (int)$reorder_level < 0) {
    fail(422, "reorder_level must be a valid non-negative integer");
}
$reorder_level = (int)$reorder_level;

/* =========================
   CHECK PRODUCT MODEL EXISTS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM product_models
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        fail(404, "Product model not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   CHECK BRAND EXISTS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id, brand_name
        FROM brands
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$brand_id]);
    $brand = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$brand) {
        fail(404, "Selected brand not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify brand", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DUPLICATE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id
        FROM product_models
        WHERE brand_id = :brand_id
          AND LOWER(model_name) = LOWER(:model_name)
          AND (
                color = :color_value
                OR (color IS NULL AND :color_null IS NULL)
              )
          AND (
                ram = :ram_value
                OR (ram IS NULL AND :ram_null IS NULL)
              )
          AND (
                storage = :storage_value
                OR (storage IS NULL AND :storage_null IS NULL)
              )
          AND id != :id
        LIMIT 1
    ");

    $stmt->bindValue(':brand_id', $brand_id, PDO::PARAM_INT);
    $stmt->bindValue(':model_name', $model_name, PDO::PARAM_STR);

    $stmt->bindValue(':color_value', $color, $color === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':color_null', $color, $color === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

    $stmt->bindValue(':ram_value', $ram, $ram === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':ram_null', $ram, $ram === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

    $stmt->bindValue(':storage_value', $storage, $storage === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':storage_null', $storage, $storage === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

    $stmt->bindValue(':id', $id, PDO::PARAM_INT);

    $stmt->execute();
    $duplicate = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($duplicate) {
        fail(409, "Another product model already exists with same brand and variant");
    }
} catch (PDOException $e) {
    fail(500, "Failed to check duplicate product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   UPDATE PRODUCT MODEL
========================= */
try {
    $stmt = $pdo->prepare("
        UPDATE product_models
        SET
            brand_id = :brand_id,
            model_name = :model_name,
            color = :color,
            ram = :ram,
            storage = :storage,
            purchase_price = :purchase_price,
            sale_price = :sale_price,
            gst = :gst,
            reorder_level = :reorder_level
        WHERE id = :id
        LIMIT 1
    ");

    $stmt->bindValue(':brand_id', $brand_id, PDO::PARAM_INT);
    $stmt->bindValue(':model_name', $model_name, PDO::PARAM_STR);
    $stmt->bindValue(':color', $color, $color === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':ram', $ram, $ram === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':storage', $storage, $storage === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':purchase_price', number_format($purchase_price, 2, '.', ''), PDO::PARAM_STR);
    $stmt->bindValue(':sale_price', number_format($sale_price, 2, '.', ''), PDO::PARAM_STR);
    $stmt->bindValue(':gst', number_format($gst, 2, '.', ''), PDO::PARAM_STR);
    $stmt->bindValue(':reorder_level', $reorder_level, PDO::PARAM_INT);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
} catch (PDOException $e) {
    fail(500, "Failed to update product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH UPDATED PRODUCT MODEL
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            pm.id,
            pm.brand_id,
            b.brand_name,
            pm.model_name,
            pm.color,
            pm.ram,
            pm.storage,
            pm.purchase_price,
            pm.sale_price,
            pm.gst,
            pm.reorder_level,
            pm.created_at
        FROM product_models pm
        INNER JOIN brands b ON b.id = pm.brand_id
        WHERE pm.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $productModel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$productModel) {
        fail(500, "Product model updated but failed to fetch data");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch updated product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Product model updated successfully",
    "updated_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "data" => $productModel
], JSON_UNESCAPED_UNICODE);
exit;