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
   AUTH CHECK
========================= */
$authUser = require_role(['admin', 'manager']);

$user_id   = (int)($authUser['id'] ?? 0);
$user_role = clean($authUser['role'] ?? '');
$user_store_id = (int)($authUser['store_id'] ?? 0);

/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

$id              = (int)($data['id'] ?? 0);
$product_model_id= isset($data['product_model_id']) ? (int)$data['product_model_id'] : null;
$supplier_id     = isset($data['supplier_id']) ? (int)$data['supplier_id'] : null;
$store_id        = isset($data['store_id']) ? (int)$data['store_id'] : null;
$imei_no         = array_key_exists('imei_no', $data) ? clean($data['imei_no']) : null;
$serial_no       = array_key_exists('serial_no', $data) ? clean($data['serial_no']) : null;
$barcode         = array_key_exists('barcode', $data) ? clean($data['barcode']) : null;
$quantity        = isset($data['quantity']) ? (int)$data['quantity'] : null;
$purchase_price  = isset($data['purchase_price']) ? (float)$data['purchase_price'] : null;
$sale_price      = isset($data['sale_price']) ? (float)$data['sale_price'] : null;
$gst             = isset($data['gst']) ? (float)$data['gst'] : null;
$stock_status    = array_key_exists('stock_status', $data) ? strtolower(clean($data['stock_status'])) : null;
$added_on        = array_key_exists('added_on', $data) ? clean($data['added_on']) : null;

/* =========================
   BASIC VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "id is required");
}

/* =========================
   START
========================= */
try {
    $pdo->beginTransaction();

    /* =========================
       FETCH EXISTING STOCK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM stock
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        fail(404, "Stock not found");
    }

    /* =========================
       ACCESS CHECK
    ========================= */
    $existing_store_id = (int)($existing['store_id'] ?? 0);

    if ($user_role === 'manager' && $existing_store_id !== $user_store_id) {
        fail(403, "Manager can update only own store stock");
    }

    /* =========================
       FINAL VALUES
    ========================= */
    $final_product_model_id = $product_model_id !== null ? $product_model_id : (int)$existing['product_model_id'];
    $final_supplier_id      = $supplier_id !== null ? $supplier_id : (int)$existing['supplier_id'];
    $final_store_id         = $store_id !== null ? $store_id : (int)$existing['store_id'];
    $final_imei_no          = $imei_no !== null ? $imei_no : (string)$existing['imei_no'];
    $final_serial_no        = $serial_no !== null ? $serial_no : (string)$existing['serial_no'];
    $final_barcode          = $barcode !== null ? $barcode : (string)$existing['barcode'];
    $final_quantity         = $quantity !== null ? $quantity : (int)$existing['quantity'];
    $final_purchase_price   = $purchase_price !== null ? $purchase_price : (float)$existing['purchase_price'];
    $final_sale_price       = $sale_price !== null ? $sale_price : (float)$existing['sale_price'];
    $final_gst              = $gst !== null ? $gst : (float)$existing['gst'];
    $final_stock_status     = $stock_status !== null ? $stock_status : (string)$existing['stock_status'];
    $final_added_on         = $added_on !== null ? $added_on : (string)$existing['added_on'];

    /* =========================
       MANAGER STORE CHANGE BLOCK
    ========================= */
    if ($user_role === 'manager' && $final_store_id !== $user_store_id) {
        fail(403, "Manager cannot move stock to another store");
    }

    /* =========================
       REFERENCE CHECKS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM product_models
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$final_product_model_id]);
    if (!$stmt->fetchColumn()) {
        fail(404, "product_model_id not found");
    }

    if ($final_supplier_id > 0) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM suppliers
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$final_supplier_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "supplier_id not found");
        }
    }

    $stmt = $pdo->prepare("
        SELECT id
        FROM stores
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$final_store_id]);
    if (!$stmt->fetchColumn()) {
        fail(404, "store_id not found");
    }

    /* =========================
       FIELD VALIDATIONS
    ========================= */
    if ($final_quantity <= 0) {
        fail(422, "quantity must be greater than 0");
    }

    if ($final_purchase_price < 0) {
        fail(422, "purchase_price must be 0 or greater");
    }

    if ($final_sale_price < 0) {
        fail(422, "sale_price must be 0 or greater");
    }

    if ($final_gst < 0) {
        fail(422, "gst must be 0 or greater");
    }

    $allowedStatuses = ['in_stock', 'sold', 'transferred', 'damaged'];
    if (!in_array($final_stock_status, $allowedStatuses, true)) {
        fail(422, "stock_status must be in_stock, sold, transferred, or damaged");
    }

    $dateObj = DateTime::createFromFormat('Y-m-d', $final_added_on);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $final_added_on) {
        fail(422, "added_on must be in Y-m-d format");
    }

    /* =========================
       OPTIONAL FORMAT CHECKS
    ========================= */
    if ($final_imei_no !== '' && strlen($final_imei_no) > 50) {
        fail(422, "imei_no must not exceed 50 characters");
    }

    if ($final_serial_no !== '' && strlen($final_serial_no) > 50) {
        fail(422, "serial_no must not exceed 50 characters");
    }

    if ($final_barcode !== '' && strlen($final_barcode) > 50) {
        fail(422, "barcode must not exceed 50 characters");
    }

    /* =========================
       DUPLICATE CHECK - IMEI
    ========================= */
    if ($final_imei_no !== '') {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stock
            WHERE imei_no = ?
              AND id <> ?
            LIMIT 1
        ");
        $stmt->execute([$final_imei_no, $id]);
        if ($stmt->fetchColumn()) {
            fail(409, "Duplicate imei_no already exists");
        }
    }

    /* =========================
       DUPLICATE CHECK - SERIAL
    ========================= */
    if ($final_serial_no !== '') {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stock
            WHERE serial_no = ?
              AND id <> ?
            LIMIT 1
        ");
        $stmt->execute([$final_serial_no, $id]);
        if ($stmt->fetchColumn()) {
            fail(409, "Duplicate serial_no already exists");
        }
    }

    /* =========================
       DUPLICATE CHECK - BARCODE
    ========================= */
    if ($final_barcode !== '') {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stock
            WHERE barcode = ?
              AND id <> ?
            LIMIT 1
        ");
        $stmt->execute([$final_barcode, $id]);
        if ($stmt->fetchColumn()) {
            fail(409, "Duplicate barcode already exists");
        }
    }

    /* =========================
       UPDATE
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE stock
        SET
            product_model_id = ?,
            supplier_id = ?,
            store_id = ?,
            imei_no = ?,
            serial_no = ?,
            barcode = ?,
            quantity = ?,
            purchase_price = ?,
            sale_price = ?,
            gst = ?,
            stock_status = ?,
            added_on = ?
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $final_product_model_id,
        $final_supplier_id > 0 ? $final_supplier_id : null,
        $final_store_id,
        $final_imei_no !== '' ? $final_imei_no : null,
        $final_serial_no !== '' ? $final_serial_no : null,
        $final_barcode !== '' ? $final_barcode : null,
        $final_quantity,
        $final_purchase_price,
        $final_sale_price,
        $final_gst,
        $final_stock_status,
        $final_added_on,
        $id
    ]);

    /* =========================
       FETCH UPDATED ROW
    ========================= */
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
    $updatedRow = $stmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Stock updated successfully",
        "updated_by" => [
            "id" => $user_id,
            "role" => $user_role
        ],
        "data" => $updatedRow
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fail(500, "Stock update failed", [
        "error" => $e->getMessage()
    ]);
}