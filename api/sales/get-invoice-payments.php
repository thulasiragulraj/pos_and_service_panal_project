<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    require "../../config/db.php";
} catch (Exception $e) {
    echo json_encode(["success" => false, "message" => "DB_CONFIG_ERROR: " . $e->getMessage()]);
    exit;
}

try {
    require "../../config/jwt.php";
    require "../../middleware/auth.php";
    $authUser = require_role(['admin','manager','sales','technician']);
} catch (Exception $e) {
    echo json_encode(["success" => false, "message" => "AUTH_ERROR: " . $e->getMessage()]);
    exit;
}

 $invoice_id = (int)($_GET['invoice_id'] ?? 0);

if($invoice_id <= 0){
    echo json_encode(["success"=>false,"message"=>"invoice_id required"]);
    exit;
}

try {
    /* FETCH PAYMENTS */
    $stmt = $pdo->prepare("SELECT * FROM sales_payments WHERE invoice_id = ? ORDER BY paid_on ASC");
    $stmt->execute([$invoice_id]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ✅ FIX: Removed customer_name to prevent crash. 
       Replace 'customer' below with your actual column name if it exists */
    $stmt = $pdo->prepare("SELECT id, invoice_no, total_amount, paid_amount, balance_amount FROM sales WHERE id = ?");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "payments" => $payments,
        "invoice" => $invoice
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "QUERY_ERROR: " . $e->getMessage()
    ]);
}