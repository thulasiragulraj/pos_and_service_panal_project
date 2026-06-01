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
   AUTH CHECK - ALL ROLES
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

/* =========================
   INPUTS
========================= */
$id = (int)($_GET['id'] ?? 0);

/* =========================
   VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "id is required and must be a valid integer");
}

/* =========================
   FETCH PRODUCT MODEL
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
        fail(404, "Product model not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Product model fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "data" => $productModel
], JSON_UNESCAPED_UNICODE);
exit;