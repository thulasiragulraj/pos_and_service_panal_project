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
   AUTH CHECK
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

$product_name   = clean($data['product_name'] ?? '');
$brand_id       = (int)($data['brand_id'] ?? 0);
$model_id       = (int)($data['model_id'] ?? 0);
$category_id    = (int)($data['category_id'] ?? 0);

$purchase_price = $data['purchase_price'] ?? 0;
$sale_price     = $data['sale_price'] ?? 0;
$gst            = $data['gst'] ?? 0;

/* =========================
   VALIDATION
========================= */
if ($brand_id <= 0) fail(422, "brand_id required");
if ($model_id <= 0) fail(422, "model_id required");
if ($category_id <= 0) fail(422, "category_id required");

if (!is_numeric($purchase_price) || $purchase_price < 0) {
    fail(422, "Invalid purchase_price");
}
if (!is_numeric($sale_price) || $sale_price < 0) {
    fail(422, "Invalid sale_price");
}
if (!is_numeric($gst) || $gst < 0) {
    fail(422, "Invalid gst");
}

$purchase_price = (float)$purchase_price;
$sale_price     = (float)$sale_price;
$gst            = (float)$gst;

/* =========================
   FK CHECKS
========================= */
try {
    // BRAND
    $stmt = $pdo->prepare("SELECT id, brand_name FROM brands WHERE id=?");
    $stmt->execute([$brand_id]);
    $brand = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$brand) fail(404, "Brand not found");

    // MODEL + BRAND VALIDATION
    $stmt = $pdo->prepare("
        SELECT id, model_name 
        FROM service_models 
        WHERE id=? AND brand_id=?
    ");
    $stmt->execute([$model_id, $brand_id]);
    $model = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$model) {
        fail(422, "Model does not belong to selected brand");
    }

    // CATEGORY
    $stmt = $pdo->prepare("
        SELECT id, category_name 
        FROM service_categories 
        WHERE id=?
    ");
    $stmt->execute([$category_id]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$category) fail(404, "Category not found");

} catch (PDOException $e) {
    fail(500, "FK validation failed", ["error"=>$e->getMessage()]);
}

/* =========================
   AUTO PRODUCT NAME
========================= */
if ($product_name === '') {
    $product_name = $model['model_name'] . ' ' . $category['category_name'];
}

/* =========================
   DUPLICATE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id FROM service_products
        WHERE brand_id = ?
        AND model_id = ?
        AND category_id = ?
        LIMIT 1
    ");
    $stmt->execute([$brand_id, $model_id, $category_id]);

    if ($stmt->fetch()) {
        fail(409, "Product already exists for this model & category");
    }

} catch (PDOException $e) {
    fail(500, "Duplicate check failed", ["error"=>$e->getMessage()]);
}

/* =========================
   INSERT
========================= */
try {
    $stmt = $pdo->prepare("
        INSERT INTO service_products
        (product_name, brand_id, model_id, category_id, purchase_price, sale_price, gst, created_at)
        VALUES (?,?,?,?,?,?,?,NOW())
    ");

    $stmt->execute([
        $product_name,
        $brand_id,
        $model_id,
        $category_id,
        number_format($purchase_price,2,'.',''),
        number_format($sale_price,2,'.',''),
        number_format($gst,2,'.','')
    ]);

    $productId = $pdo->lastInsertId();

} catch (PDOException $e) {
    fail(500, "Insert failed", ["error"=>$e->getMessage()]);
}

/* =========================
   FETCH RESULT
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
    ");
    $stmt->execute([$productId]);

    $product = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Fetch failed", ["error"=>$e->getMessage()]);
}

/* =========================
   RESPONSE
========================= */
http_response_code(201);
echo json_encode([
    "success" => true,
    "message" => "Service product created successfully",
    "created_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? ''
    ],
    "data" => $product
]);
exit;