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

function generateTransferNo($pdo)
{
    $prefix = "TRF-" . date("Ymd") . "-";

    $stmt = $pdo->prepare("
        SELECT transfer_no
        FROM stock_transfers
        WHERE transfer_no LIKE ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();

    if ($last) {
        $num = (int)substr($last, -4);
        $num++;
    } else {
        $num = 1;
    }

    return $prefix . str_pad($num, 4, '0', STR_PAD_LEFT);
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
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

$stock_id      = (int)($data['stock_id'] ?? 0);
$from_store_id = (int)($data['from_store_id'] ?? 0);
$to_store_id   = (int)($data['to_store_id'] ?? 0);
$transfer_date = clean($data['transfer_date'] ?? '');
$status        = strtolower(clean($data['status'] ?? 'completed'));

/* =========================
   VALIDATIONS
========================= */
if ($stock_id <= 0) {
    fail(422, "stock_id is required");
}

if ($from_store_id <= 0) {
    fail(422, "from_store_id is required");
}

if ($to_store_id <= 0) {
    fail(422, "to_store_id is required");
}

if ($from_store_id === $to_store_id) {
    fail(422, "from_store_id and to_store_id cannot be same");
}

if ($transfer_date === '') {
    fail(422, "transfer_date is required");
}

$dateObj = DateTime::createFromFormat('Y-m-d', $transfer_date);
if (!$dateObj || $dateObj->format('Y-m-d') !== $transfer_date) {
    fail(422, "transfer_date must be in Y-m-d format");
}

if (!in_array($status, ['pending', 'completed'], true)) {
    fail(422, "status must be pending or completed");
}

/* manager restriction */
if ($user_role === 'manager' && $from_store_id !== $user_store_id) {
    fail(403, "Manager can transfer stock only from own store");
}

/* =========================
   START TRANSACTION
========================= */
try {
    $pdo->beginTransaction();

    /* =========================
       CHECK FROM STORE EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, store_name
        FROM stores
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$from_store_id]);
    $fromStore = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$fromStore) {
        fail(404, "From store not found");
    }

    /* =========================
       CHECK TO STORE EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, store_name
        FROM stores
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$to_store_id]);
    $toStore = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$toStore) {
        fail(404, "To store not found");
    }

    /* =========================
       CHECK STOCK EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT 
            s.id,
            s.product_model_id,
            s.supplier_id,
            s.store_id,
            s.imei_no,
            s.serial_no,
            s.barcode,
            s.quantity,
            s.purchase_price,
            s.sale_price,
            s.gst,
            s.stock_status,
            s.added_on,
            s.created_at,
            pm.model_name AS product_model_name
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        WHERE s.id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$stock_id]);
    $stock = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$stock) {
        fail(404, "Stock not found");
    }

    /* =========================
       CHECK STOCK BELONGS TO FROM STORE
    ========================= */
    if ((int)$stock['store_id'] !== $from_store_id) {
        fail(422, "Selected stock does not belong to from_store_id");
    }

    /* =========================
       CHECK TRANSFERABLE STATUS
    ========================= */
    if ($stock['stock_status'] !== 'in_stock') {
        fail(422, "Only in_stock items can be transferred");
    }

    /* =========================
       GENERATE TRANSFER NO
    ========================= */
    $transfer_no = generateTransferNo($pdo);

    /* =========================
       INSERT INTO STOCK_TRANSFERS
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO stock_transfers
        (
            transfer_no,
            stock_id,
            from_store_id,
            to_store_id,
            transfer_date,
            status,
            created_by,
            created_at
        )
        VALUES
        (
            ?, ?, ?, ?, ?, ?, ?, NOW()
        )
    ");

    $stmt->execute([
        $transfer_no,
        $stock_id,
        $from_store_id,
        $to_store_id,
        $transfer_date,
        $status,
        $user_id
    ]);

    $transfer_id = (int)$pdo->lastInsertId();

    /* =========================
       UPDATE STOCK TABLE
       completed -> move stock to new store + keep as in_stock
       pending   -> only log transfer, stock remains unchanged
    ========================= */
    if ($status === 'completed') {
        $stmt = $pdo->prepare("
            UPDATE stock
            SET
                store_id = ?,
                stock_status = 'in_stock'
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([
            $to_store_id,
            $stock_id
        ]);
    }

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Stock transferred successfully",
        "data" => [
            "transfer_id" => $transfer_id,
            "transfer_no" => $transfer_no,
            "stock_id" => $stock_id,
            "product_model_id" => (int)$stock['product_model_id'],
            "product_model_name" => $stock['product_model_name'] ?? '',
            "gst" => isset($stock['gst']) ? (float)$stock['gst'] : 0,
            "from_store_id" => $from_store_id,
            "from_store_name" => $fromStore['store_name'] ?? '',
            "to_store_id" => $to_store_id,
            "to_store_name" => $toStore['store_name'] ?? '',
            "transfer_date" => $transfer_date,
            "status" => $status,
            "stock_updated_to_store_id" => $status === 'completed' ? $to_store_id : $from_store_id,
            "stock_current_status" => $status === 'completed' ? 'in_stock' : $stock['stock_status'],
            "created_by" => $user_id
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fail(500, "Stock transfer failed", [
        "error" => $e->getMessage()
    ]);
}