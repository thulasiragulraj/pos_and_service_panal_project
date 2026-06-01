<?php
/* ================== HEADERS ================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *"); 
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require '../../config/db.php';
require '../../config/jwt.php';

/* ================== AUTH ================== */
$user = require_auth();

$user_id = $user['id'];

/* ================== STORE FROM DB ================== */
$stmt = $pdo->prepare("SELECT store_id FROM users WHERE id = ? AND status = 1");
$stmt->execute([$user_id]);
$dbUser = $stmt->fetch();

if (!$dbUser || !$dbUser['store_id']) {
    echo json_encode([
        "status" => false,
        "message" => "User not assigned to any store"
    ]);
    exit;
}

$store_id = $dbUser['store_id'];

/* ================== INPUT ================== */
$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['items'])) {
    echo json_encode([
        "status" => false,
        "message" => "items required"
    ]);
    exit;
}

/* ================== 🔥 NEW VALIDATION ================== */
if (!empty($data['store_id']) && $data['store_id'] != $store_id) {
    echo json_encode([
        "status" => false,
        "message" => "You cannot create sale for another store"
    ]);
    exit;
}

$customer_id = $data['customer_id'] ?? null;
$sale_date   = date('Y-m-d');

/* ================== AUTO NUMBER ================== */
function generateNumber($prefix, $pdo) {
    $date = date("Ymd");
    $count = $pdo->query("SELECT COUNT(*) FROM sales")->fetchColumn() + 1;
    return $prefix . $date . str_pad($count, 3, '0', STR_PAD_LEFT);
}

$sale_no    = generateNumber("SAL", $pdo);
$invoice_no = generateNumber("INV", $pdo);

/* ================== TRANSACTION ================== */
$pdo->beginTransaction();

try {

    $subtotal = 0;
    $total_tax = 0;
    $grand_total = 0;

    $products_response = [];

    /* ================== CREATE SALE ================== */
    $stmt = $pdo->prepare("
        INSERT INTO sales (
            sale_no, invoice_no, customer_id,
            store_id, sold_by, sale_date, status
        ) VALUES (?, ?, ?, ?, ?, ?, 'pending')
    ");

    $stmt->execute([
        $sale_no,
        $invoice_no,
        $customer_id,
        $store_id,
        $user_id,
        $sale_date
    ]);

    $sale_id = $pdo->lastInsertId();

    /* ================== ITEMS LOOP ================== */
    foreach ($data['items'] as $item) {

        $value = $item['barcode'] ?? $item['imei_no'] ?? $item['serial_no'] ?? null;

        if (!$value) {
            throw new Exception("barcode or imei or serial required");
        }

        /* ===== STOCK CHECK ===== */
        $stmt = $pdo->prepare("
            SELECT s.*, pm.model_name
            FROM stock s
            LEFT JOIN product_models pm ON pm.id = s.product_model_id
            WHERE (s.barcode=? OR s.imei_no=? OR s.serial_no=?)
            AND s.stock_status='in_stock'
            AND s.store_id=?
            LIMIT 1
        ");

        $stmt->execute([$value, $value, $value, $store_id]);
        $stock = $stmt->fetch();

        if (!$stock) {
            throw new Exception("Product not available in your store: " . $value);
        }

        $price = $stock['sale_price'];
        $gst   = $stock['gst'];

        $tax   = ($price * $gst) / 100;
        $final = $price + $tax;

        $subtotal += $price;
        $total_tax += $tax;
        $grand_total += $final;

        /* ===== INSERT SALE ITEM ===== */
        $stmt = $pdo->prepare("
            INSERT INTO sale_items (
                sale_id, stock_id, product_model_id,
                imei_no, serial_no, barcode,
                qty, price, gst, tax_amount, total, final_total
            ) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $sale_id,
            $stock['id'],
            $stock['product_model_id'],
            $stock['imei_no'],
            $stock['serial_no'],
            $stock['barcode'],
            $price,
            $gst,
            $tax,
            $price,
            $final
        ]);

        /* ===== UPDATE STOCK ===== */
        $pdo->prepare("
            UPDATE stock 
            SET stock_status='sold', quantity=0 
            WHERE id=? AND store_id=?
        ")->execute([$stock['id'], $store_id]);

        /* ===== RESPONSE ===== */
        $products_response[] = [
            "product_name" => $stock['model_name'],
            "price" => $price,
            "gst" => $gst,
            "total" => $final
        ];
    }

    /* ================== UPDATE SALES ================== */
    $stmt = $pdo->prepare("
        UPDATE sales 
        SET subtotal=?, tax_amount=?, total_amount=? 
        WHERE id=?
    ");

    $stmt->execute([
        $subtotal,
        $total_tax,
        $grand_total,
        $sale_id
    ]);

    $pdo->commit();

    echo json_encode([
        "status" => true,
        "message" => "Sale created successfully",
        "data" => [
            "sale_id" => $sale_id,
            "sale_no" => $sale_no,
            "invoice_no" => $invoice_no,
            "store_id" => $store_id,
            "products" => $products_response,
            "subtotal" => $subtotal,
            "tax" => $total_tax,
            "grand_total" => $grand_total
        ]
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    echo json_encode([
        "status" => false,
        "message" => $e->getMessage()
    ]);
}