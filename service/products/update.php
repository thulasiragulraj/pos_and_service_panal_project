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
function clean($v){ return trim((string)$v); }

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
$authUser = require_role(['admin','manager']);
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

$id             = (int)($data['id'] ?? 0);
$product_name   = isset($data['product_name']) ? clean($data['product_name']) : null;
$brand_id       = isset($data['brand_id']) ? (int)$data['brand_id'] : null;
$model_id       = isset($data['model_id']) ? (int)$data['model_id'] : null;
$category_id    = isset($data['category_id']) ? (int)$data['category_id'] : null;

$purchase_price = $data['purchase_price'] ?? null;
$sale_price     = $data['sale_price'] ?? null;
$gst            = $data['gst'] ?? null;

/* =========================
   VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "id is required");
}

if ($purchase_price !== null) {
    if (!is_numeric($purchase_price) || $purchase_price < 0) {
        fail(422, "Invalid purchase_price");
    }
    $purchase_price = (float)$purchase_price;
}

if ($sale_price !== null) {
    if (!is_numeric($sale_price) || $sale_price < 0) {
        fail(422, "Invalid sale_price");
    }
    $sale_price = (float)$sale_price;
}

if ($gst !== null) {
    if (!is_numeric($gst) || $gst < 0) {
        fail(422, "Invalid gst");
    }
    $gst = (float)$gst;
}

/* =========================
   FETCH EXISTING
========================= */
try {
    $stmt = $pdo->prepare("SELECT * FROM service_products WHERE id=? LIMIT 1");
    $stmt->execute([$id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        fail(404, "Product not found");
    }
} catch (PDOException $e) {
    fail(500, "Fetch failed", ["error"=>$e->getMessage()]);
}

/* =========================
   MERGE VALUES (PARTIAL UPDATE)
========================= */
$brand_id    = $brand_id    ?? (int)$existing['brand_id'];
$model_id    = $model_id    ?? (int)$existing['model_id'];
$category_id = $category_id ?? (int)$existing['category_id'];

$purchase_price = $purchase_price ?? (float)$existing['purchase_price'];
$sale_price     = $sale_price     ?? (float)$existing['sale_price'];
$gst            = $gst            ?? (float)$existing['gst'];

/* =========================
   FK CHECKS
========================= */
try {
    // brand
    $stmt = $pdo->prepare("SELECT id, brand_name FROM brands WHERE id=?");
    $stmt->execute([$brand_id]);
    $brand = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$brand) fail(404, "Brand not found");

    // model + brand relation
    $stmt = $pdo->prepare("
        SELECT id, model_name 
        FROM service_models 
        WHERE id=? AND brand_id=?
    ");
    $stmt->execute([$model_id, $brand_id]);
    $model = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$model) fail(422, "Model does not belong to brand");

    // category
    $stmt = $pdo->prepare("SELECT id, category_name FROM service_categories WHERE id=?");
    $stmt->execute([$category_id]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$category) fail(404, "Category not found");

} catch (PDOException $e) {
    fail(500, "FK validation failed", ["error"=>$e->getMessage()]);
}

/* =========================
   AUTO PRODUCT NAME
========================= */
if ($product_name === null || $product_name === '') {
    $product_name = $model['model_name'] . ' ' . $category['category_name'];
}

/* =========================
   DUPLICATE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id FROM service_products
        WHERE LOWER(product_name)=LOWER(?)
          AND brand_id=?
          AND model_id=?
          AND category_id=?
          AND id != ?
        LIMIT 1
    ");
    $stmt->execute([
        $product_name,
        $brand_id,
        $model_id,
        $category_id,
        $id
    ]);

    if ($stmt->fetch()) {
        fail(409, "Duplicate product exists");
    }
} catch (PDOException $e) {
    fail(500, "Duplicate check failed", ["error"=>$e->getMessage()]);
}

/* =========================
   UPDATE
========================= */
try {
    $stmt = $pdo->prepare("
        UPDATE service_products SET
            product_name   = :product_name,
            brand_id       = :brand_id,
            model_id       = :model_id,
            category_id    = :category_id,
            purchase_price = :purchase_price,
            sale_price     = :sale_price,
            gst            = :gst
        WHERE id = :id
        LIMIT 1
    ");

    $stmt->bindValue(':product_name', $product_name, PDO::PARAM_STR);
    $stmt->bindValue(':brand_id', $brand_id, PDO::PARAM_INT);
    $stmt->bindValue(':model_id', $model_id, PDO::PARAM_INT);
    $stmt->bindValue(':category_id', $category_id, PDO::PARAM_INT);
    $stmt->bindValue(':purchase_price', number_format($purchase_price,2,'.',''), PDO::PARAM_STR);
    $stmt->bindValue(':sale_price', number_format($sale_price,2,'.',''), PDO::PARAM_STR);
    $stmt->bindValue(':gst', number_format($gst,2,'.',''), PDO::PARAM_STR);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);

    $stmt->execute();

} catch (PDOException $e) {
    fail(500, "Update failed", ["error"=>$e->getMessage()]);
}

/* =========================
   FETCH UPDATED
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT 
            sp.*,
            b.brand_name,
            m.model_name,
            c.category_name
        FROM service_products sp
        JOIN brands b ON b.id = sp.brand_id
        JOIN service_models m ON m.id = sp.model_id
        JOIN service_categories c ON c.id = sp.category_id
        WHERE sp.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $updated = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Fetch updated failed", ["error"=>$e->getMessage()]);
}

/* =========================
   RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Service product updated successfully",
    "updated_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? ''
    ],
    "data" => $updated
]);
exit;