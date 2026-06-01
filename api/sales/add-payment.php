<?php
/* =========================
   CORS HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* ========================= */
function clean($v){ return trim((string)$v); }
function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge([
        "success"=>false,
        "message"=>$m
    ],$e));
    exit;
}

/* =========================
   AUTH (admin / manager / sales)
========================= */
 $authUser = require_role(['admin','manager','sales']);

 $user_id = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

/* ========================= */
 $data = json_decode(file_get_contents("php://input"), true);

 $invoice_id   = (int)($data['invoice_id'] ?? 0);
 $amount       = (float)($data['amount'] ?? 0);
 $payment_mode = clean($data['payment_mode'] ?? '');

if($invoice_id <= 0) fail(422,"invoice_id required");
if($amount <= 0) fail(422,"amount must be > 0");

 $validModes = ['cash','card','upi','bank'];
if(!in_array($payment_mode,$validModes)){
    fail(422,"Invalid payment mode");
}

try{

 $pdo->beginTransaction();

/* =========================
   FETCH SALES INVOICE
========================= */
 $stmt = $pdo->prepare("
SELECT i.*, s.store_id
FROM sales_invoices i
LEFT JOIN sales s ON s.id = i.sale_id
WHERE i.id = ?
FOR UPDATE
");
 $stmt->execute([$invoice_id]);
 $inv = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$inv){
    fail(404,"Sales invoice not found");
}

/* =========================
   STORE CHECK
========================= */
if($user_role !== 'admin'){
    if($inv['store_id'] != $user_store_id){
        fail(403,"Invalid store access");
    }
}

/* =========================
   ALREADY PAID CHECK
========================= */
if($inv['payment_status'] === 'paid'){
    fail(422,"Invoice already fully paid");
}

/* =========================
   OVERPAYMENT CHECK
========================= */
 $remaining = (float)$inv['balance_amount'];

if($amount > $remaining){
    fail(422,"Amount exceeds balance",[
        "balance"=>$remaining
    ]);
}

/* =========================
   INSERT INTO sales_payments
========================= */
 $stmt = $pdo->prepare("
INSERT INTO sales_payments
(invoice_id, amount, payment_mode, paid_on)
VALUES (?,?,?,NOW())
");

 $stmt->execute([
    $invoice_id,
    $amount,
    $payment_mode
]);

 $payment_id = $pdo->lastInsertId();

/* =========================
   UPDATE SALES INVOICE
========================= */
 $new_paid = $inv['paid_amount'] + $amount;
 $new_balance = $inv['total_amount'] - $new_paid;

/* payment status */
if($new_balance <= 0){
    $status = 'paid';
    $new_balance = 0;
}elseif($new_paid > 0){
    $status = 'partial';
}else{
    $status = 'pending';
}

 $stmt = $pdo->prepare("
UPDATE sales_invoices
SET 
    paid_amount = ?,
    balance_amount = ?,
    payment_status = ?
WHERE id = ?
");

 $stmt->execute([
    $new_paid,
    $new_balance,
    $status,
    $invoice_id
]);

 $pdo->commit();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Sales payment added successfully",
    "data"=>[
        "payment_id" => $payment_id,
        "invoice_id"=>$invoice_id,
        "paid_now"=>$amount,
        "total_paid"=>$new_paid,
        "balance"=>$new_balance,
        "status"=>$status
    ]
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Payment failed",[
    "error"=>$e->getMessage()
]);

}