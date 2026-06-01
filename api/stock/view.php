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
   AUTH CHECK
========================= */
$authUser = require_role(['admin', 'manager']);

$user_id = (int)($authUser['id'] ?? 0);
$user_role = clean($authUser['role'] ?? '');
$user_store_id = (int)($authUser['store_id'] ?? 0);

/* =========================
   INPUT
========================= */
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    fail(422, "id is required");
}

/* =========================
   FETCH STOCK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.product_model_id,
            pm.model_name AS product_model_name,
            s.supplier_id,
            sup.supplier_name,
            s.store_id,
            st.store_name,
            s.imei_no,
            s.serial_no,
            s.barcode,
            s.quantity,
            s.purchase_price,
            s.sale_price,
            s.gst,
            s.stock_status,
            s.added_on,
            s.created_at
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        LEFT JOIN stores st ON st.id = s.store_id
        WHERE s.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        fail(404, "Stock not found");
    }

    /* =========================
       ACCESS CHECK
    ========================= */
    $row_store_id = (int)($row['store_id'] ?? 0);

    if ($user_role === 'manager' && $row_store_id !== $user_store_id) {
        fail(403, "Manager can view only own store stock");
    }

    echo json_encode([
        "success" => true,
        "message" => "Stock fetched successfully",
        "viewed_by" => [
            "id" => $user_id,
            "role" => $user_role
        ],
        "data" => $row
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    fail(500, "Failed to fetch stock", [
        "error" => $e->getMessage()
    ]);
}