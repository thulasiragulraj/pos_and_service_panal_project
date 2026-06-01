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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method only"
    ]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function clean($v) {
    return trim((string)$v);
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
   PURCHASE NO GENERATOR
========================= */
function generatePurchaseNo($pdo) {
    $prefix = "SPUR-" . date("Ymd") . "-";

    $stmt = $pdo->prepare("
        SELECT purchase_no
        FROM service_purchases
        WHERE purchase_no LIKE ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();

    $num = $last ? ((int)substr($last, -4) + 1) : 1;

    return $prefix . str_pad($num, 4, '0', STR_PAD_LEFT);
}

/* =========================
   AUTH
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

 $supplier_id = (int)($data['supplier_id'] ?? 0);
 $store_id = (int)($data['store_id'] ?? 0);
 $purchase_date = clean($data['purchase_date'] ?? '');
 $items = $data['items'] ?? [];
 $paid_amount = (float)($data['paid_amount'] ?? 0);

if ($supplier_id <= 0) fail(422, "supplier_id required");
if ($store_id <= 0) fail(422, "store_id required");
if ($purchase_date == '') fail(422, "purchase_date required");

if (!is_array($items) || count($items) == 0) {
    fail(422, "items required");
}

if ($paid_amount < 0) {
    fail(422, "paid_amount invalid");
}

/* =========================
   START TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    /* =========================
       TOTAL CALCULATION (WITH GST)
    ========================= */
    $total_base = 0;
    $total_gst = 0;
    $total_amount = 0;

    foreach ($items as $it) {

        $qty = (int)($it['qty'] ?? 0);
        $price = (float)($it['price'] ?? 0);
        $gst = (float)($it['gst'] ?? 0);

        if ($qty <= 0) fail(422, "Invalid qty");
        if ($price <= 0) fail(422, "Invalid price");
        if ($gst < 0) fail(422, "Invalid GST");

        $base = $qty * $price;
        $gst_amount = $base * ($gst / 100);
        $line = $base + $gst_amount;

        $total_base += $base;
        $total_gst += $gst_amount;
        $total_amount += $line;
    }

    /* =========================
       PAYMENT LOGIC
    ========================= */
    if ($paid_amount > $total_amount) {
        $paid_amount = $total_amount;
    }

    $balance_amount = $total_amount - $paid_amount;

    if ($paid_amount == 0) {
        $payment_status = 'unpaid';
    } elseif ($paid_amount < $total_amount) {
        $payment_status = 'partial';
    } else {
        $payment_status = 'paid';
    }

    /* =========================
       INSERT PURCHASE
    ========================= */
    $purchase_no = generatePurchaseNo($pdo);

    $stmt = $pdo->prepare("
        INSERT INTO service_purchases
        (purchase_no, supplier_id, store_id, purchase_date, total_amount, paid_amount, balance_amount, payment_status, created_by, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,NOW())
    ");

    $stmt->execute([
        $purchase_no,
        $supplier_id,
        $store_id,
        $purchase_date,
        number_format($total_amount, 2, '.', ''),
        number_format($paid_amount, 2, '.', ''),
        number_format($balance_amount, 2, '.', ''),
        $payment_status,
        $authUser['id']
    ]);

    $purchase_id = $pdo->lastInsertId();

    /* =========================
       PREPARE STATEMENTS
       ✅ Matches your EXACT table: (purchase_id, product_id, qty, price, total)
    ========================= */
    $itemStmt = $pdo->prepare("
        INSERT INTO service_purchase_items
        (purchase_id, product_id, qty, price, total)
        VALUES (?,?,?,?,?)
    ");

    $stockStmt = $pdo->prepare("
        INSERT INTO service_stock
        (product_id, supplier_id, store_id, imei_no, serial_no, barcode, quantity, purchase_price, sale_price, gst, added_on, created_at, purchase_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?)
    ");

    $productUpdateStmt = $pdo->prepare("
        UPDATE service_products
        SET purchase_price = ?, sale_price = ?, gst = ?
        WHERE id = ?
    ");

    /* =========================
       LOOP ITEMS
    ========================= */
    foreach ($items as $row) {

        $product_id = (int)($row['product_id'] ?? 0);
        $qty = (int)($row['qty'] ?? 0);
        $price = (float)($row['price'] ?? 0);
        $gst = (float)($row['gst'] ?? 0);
        $sale_price = isset($row['sale_price']) ? (float)$row['sale_price'] : null;

        if ($product_id <= 0) fail(422, "product_id required");
        if ($qty <= 0) fail(422, "qty invalid");
        if ($price <= 0) fail(422, "price invalid");
        if ($gst < 0) fail(422, "gst invalid");

        /* fallback sale_price */
        if ($sale_price === null || $sale_price <= 0) {
            $sp = $pdo->prepare("SELECT sale_price FROM service_products WHERE id = ?");
            $sp->execute([$product_id]);
            $fetched = $sp->fetchColumn();
            $sale_price = $fetched !== false ? (float)$fetched : 0;
        }

        /* calculate with GST */
        $base = $qty * $price;
        $gst_amount = $base * ($gst / 100);
        $total = $base + $gst_amount;

        /* validate arrays */
        $imeis = $row['imei_numbers'] ?? [];
        $serials = $row['serial_numbers'] ?? [];
        $barcodes = $row['barcodes'] ?? [];

        if (!is_array($imeis)) $imeis = [];
        if (!is_array($serials)) $serials = [];
        if (!is_array($barcodes)) $barcodes = [];

        if (count($imeis) != $qty) fail(422, "IMEI count mismatch for product ID {$product_id} (expected {$qty}, got " . count($imeis) . ")");
        if (count($serials) != $qty) fail(422, "Serial count mismatch for product ID {$product_id} (expected {$qty}, got " . count($serials) . ")");
        if (count($barcodes) != $qty) fail(422, "Barcode count mismatch for product ID {$product_id} (expected {$qty}, got " . count($barcodes) . ")");

        /* ✅ insert purchase item — ONLY existing columns */
        $itemStmt->execute([
            $purchase_id,
            $product_id,
            $qty,
            number_format($price, 2, '.', ''),
            number_format($total, 2, '.', '')
        ]);

        /* update product master price */
        $productUpdateStmt->execute([
            number_format($price, 2, '.', ''),
            number_format($sale_price, 2, '.', ''),
            number_format($gst, 2, '.', ''),
            $product_id
        ]);

        /* insert stock rows */
        for ($i = 0; $i < $qty; $i++) {
            $stockStmt->execute([
                $product_id,
                $supplier_id,
                $store_id,
                clean($imeis[$i] ?? ''),
                clean($serials[$i] ?? ''),
                clean($barcodes[$i] ?? ''),
                1,
                number_format($price, 2, '.', ''),
                number_format($sale_price, 2, '.', ''),
                number_format($gst, 2, '.', ''),
                $purchase_date,
                $purchase_id
            ]);
        }
    }

    /* =========================
       COMMIT
    ========================= */
    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Purchase created with GST",
        "purchase_id" => (int)$purchase_id,
        "purchase_no" => $purchase_no,
        "totals" => [
            "subtotal"       => number_format($total_base, 2, '.', ''),
            "gst_amount"     => number_format($total_gst, 2, '.', ''),
            "total_amount"   => number_format($total_amount, 2, '.', ''),
            "paid_amount"    => number_format($paid_amount, 2, '.', ''),
            "balance_amount" => number_format($balance_amount, 2, '.', ''),
            "payment_status" => $payment_status
        ]
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fail(500, "Purchase failed", [
        "error" => $e->getMessage()
    ]);
}