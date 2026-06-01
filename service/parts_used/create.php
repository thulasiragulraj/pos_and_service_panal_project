<?php
/* =========================
   HEADERS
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
        "success"=>false,
        "message"=>"POST only"
    ]);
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
   AUTH (TECHNICIAN ONLY)
========================= */
 $authUser = require_role(['technician']);

 $user_id = (int)$authUser['id'];
 $user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
 $data = json_decode(file_get_contents("php://input"), true);

if(!is_array($data)){
    fail(400,"Invalid JSON");
}

 $job_id    = (int)($data['job_id'] ?? 0);
 $product_id= (int)($data['product_id'] ?? 0);
 $qty       = (int)($data['qty'] ?? 1);

if($job_id <= 0) fail(422,"job_id required");
if($product_id <= 0) fail(422,"product_id required");
if($qty <= 0) fail(422,"qty must be > 0");

try{

 $pdo->beginTransaction();

/* =========================
   CHECK JOB + ASSIGNMENT
========================= */
 $stmt = $pdo->prepare("
SELECT id, assigned_to, store_id, status
FROM service_jobs
WHERE id = ?
LIMIT 1
FOR UPDATE
");
 $stmt->execute([$job_id]);
 $job = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$job) fail(404,"Job not found");

if($job['assigned_to'] != $user_id){
    fail(403,"Not your job");
}

if($job['store_id'] != $user_store_id){
    fail(403,"Store mismatch");
}

// ✅ ADDED: Ensure job is actually in progress before adding parts
if($job['status'] !== 'in_progress'){
    fail(422,"Job must be in progress to add parts");
}

/* =========================
   GET STOCK (FIXED PDO LIMIT BUG)
========================= */
// ❌ OLD BUGGY WAY: LIMIT ? causes fatal errors on some servers
// ✅ NEW SAFE WAY: Fetch all and limit in PHP
 $stmt = $pdo->prepare("
SELECT id, sale_price, gst
FROM service_stock
WHERE product_id = ?
AND store_id = ?
AND stock_status = 'in_stock'
ORDER BY id ASC
FOR UPDATE
");

 $stmt->execute([$product_id, $user_store_id]);
 $all_stocks = $stmt->fetchAll(PDO::FETCH_ASSOC);

if(count($all_stocks) < $qty){
    fail(422,"Not enough stock available",[
        "available"=>count($all_stocks),
        "required"=>$qty
    ]);
}

// Safely take only the quantity we need
 $stocks = array_slice($all_stocks, 0, $qty);

/* =========================
   INSERT + GST CALCULATION
========================= */
 $total_without_gst = 0;
 $total_gst = 0;
 $total_with_gst_all = 0;

foreach($stocks as $stock){

    $price = (float)$stock['sale_price'];
    $gst_percent = (float)$stock['gst'];

    $gst_amount = ($price * $gst_percent) / 100;
    $total_with_gst = $price + $gst_amount;

    $total_without_gst += $price;
    $total_gst += $gst_amount;
    $total_with_gst_all += $total_with_gst;

    /* insert */
    $stmt = $pdo->prepare("
    INSERT INTO service_parts_used
    (service_job_id, stock_id, product_id, qty, price, gst_percent, gst_amount, total, total_with_gst)
    VALUES (?,?,?,?,?,?,?,?,?)
    ");

    $stmt->execute([
        $job_id,
        $stock['id'],
        $product_id,
        1,
        $price,
        $gst_percent,
        $gst_amount,
        $price,            // total without GST
        $total_with_gst    // final amount
    ]);

    /* update stock */
    $stmt = $pdo->prepare("
    UPDATE service_stock
    SET stock_status = 'used'
    WHERE id = ?
    LIMIT 1
    ");

    $stmt->execute([$stock['id']]);
}

/* =========================
   FETCH RESULT
========================= */
 $stmt = $pdo->prepare("
SELECT 
    spu.*,
    j.job_no,
    p.product_name
FROM service_parts_used spu
LEFT JOIN service_jobs j ON j.id = spu.service_job_id
LEFT JOIN service_products p ON p.id = spu.product_id
WHERE spu.service_job_id = ?
");
 $stmt->execute([$job_id]);
 $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

 $pdo->commit();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Parts used added successfully",
    "summary"=>[
        "items"=>$qty,
        "total_without_gst"=>$total_without_gst,
        "total_gst"=>$total_gst,
        "grand_total"=>$total_with_gst_all
    ],
    "data"=>$result
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Failed to add parts",[
    "error"=>$e->getMessage()
]);

}