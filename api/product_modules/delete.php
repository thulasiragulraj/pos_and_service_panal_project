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
   CHECK PRODUCT MODEL EXISTS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            pm.id,
            pm.model_name,
            b.brand_name
        FROM product_models pm
        INNER JOIN brands b ON b.id = pm.brand_id
        WHERE pm.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        fail(404, "Product model not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   OPTIONAL: CHECK STOCK
   (if stock table exists)
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM stock 
        WHERE product_model_id = ?
    ");
    $stmt->execute([$id]);
    $stockExists = $stmt->fetchColumn();

    if ($stockExists > 0) {
        fail(409, "Cannot delete product model. Stock exists for this product.");
    }
} catch (PDOException $e) {
    // if table not exists ignore
}

/* =========================
   DELETE PRODUCT MODEL
========================= */
try {
    $stmt = $pdo->prepare("
        DELETE FROM product_models
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
} catch (PDOException $e) {
    fail(500, "Failed to delete product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Product model deleted successfully",
    "deleted_product" => $product,
    "deleted_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ]
], JSON_UNESCAPED_UNICODE);
exit;