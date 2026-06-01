<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"POST only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

function clean($v){ return trim((string)$v); }
function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge(["success"=>false,"message"=>$m],$e));
    exit;
}

/* =========================
   AUTH
========================= */
$authUser = require_role(['admin','manager']);

$user_id = $authUser['id'];
$user_role = $authUser['role'];
$user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
$data=json_decode(file_get_contents("php://input"),true);
if(!is_array($data)) fail(400,"Invalid JSON");

$id = (int)($data['id'] ?? 0);
if($id<=0) fail(422,"id required");

try{

$pdo->beginTransaction();

/* =========================
   FETCH EXISTING
========================= */
$stmt=$pdo->prepare("SELECT * FROM service_stock WHERE id=? FOR UPDATE");
$stmt->execute([$id]);
$old=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$old) fail(404,"Stock not found");

/* 🚫 SOLD BLOCK */
if($old['stock_status'] === 'sold'){
    fail(403,"Cannot update sold stock");
}

/* role restriction */
if($user_role==='manager' && $old['store_id'] != $user_store_id){
    fail(403,"Not allowed");
}

/* =========================
   FINAL VALUES
========================= */
$product_id = isset($data['product_id']) ? (int)$data['product_id'] : (int)$old['product_id'];
$supplier_id = isset($data['supplier_id']) ? (int)$data['supplier_id'] : (int)$old['supplier_id'];
$store_id = isset($data['store_id']) ? (int)$data['store_id'] : (int)$old['store_id'];

$imei = array_key_exists('imei_no',$data) ? clean($data['imei_no']) : $old['imei_no'];
$serial = array_key_exists('serial_no',$data) ? clean($data['serial_no']) : $old['serial_no'];
$barcode = array_key_exists('barcode',$data) ? clean($data['barcode']) : $old['barcode'];

$qty = isset($data['quantity']) ? (int)$data['quantity'] : (int)$old['quantity'];
$purchase_price = isset($data['purchase_price']) ? (float)$data['purchase_price'] : (float)$old['purchase_price'];
$sale_price = isset($data['sale_price']) ? (float)$data['sale_price'] : (float)$old['sale_price'];
$gst = isset($data['gst']) ? (float)$data['gst'] : (float)$old['gst'];

$status = array_key_exists('stock_status',$data) ? strtolower(clean($data['stock_status'])) : $old['stock_status'];
$added_on = array_key_exists('added_on',$data) ? clean($data['added_on']) : $old['added_on'];

/* =========================
   VALIDATIONS
========================= */
if($qty<=0) fail(422,"quantity invalid");
if($purchase_price<0) fail(422,"purchase_price invalid");
if($sale_price<0) fail(422,"sale_price invalid");
if($gst<0) fail(422,"gst invalid");

/* =========================
   DUPLICATE CHECK
========================= */
if($imei!=''){
    $stmt=$pdo->prepare("SELECT id FROM service_stock WHERE imei_no=? AND id<>?");
    $stmt->execute([$imei,$id]);
    if($stmt->fetchColumn()) fail(409,"Duplicate IMEI");
}

if($serial!=''){
    $stmt=$pdo->prepare("SELECT id FROM service_stock WHERE serial_no=? AND id<>?");
    $stmt->execute([$serial,$id]);
    if($stmt->fetchColumn()) fail(409,"Duplicate Serial");
}

if($barcode!=''){
    $stmt=$pdo->prepare("SELECT id FROM service_stock WHERE barcode=? AND id<>?");
    $stmt->execute([$barcode,$id]);
    if($stmt->fetchColumn()) fail(409,"Duplicate Barcode");
}

/* =========================
   UPDATE STOCK
========================= */
$stmt=$pdo->prepare("
UPDATE service_stock SET
product_id=?, supplier_id=?, store_id=?,
imei_no=?, serial_no=?, barcode=?,
quantity=?, purchase_price=?, sale_price=?, gst=?,
stock_status=?, added_on=?
WHERE id=?
");

$stmt->execute([
$product_id,
$supplier_id ?: null,
$store_id,
$imei ?: null,
$serial ?: null,
$barcode ?: null,
$qty,
$purchase_price,
$sale_price,
$gst,
$status,
$added_on,
$id
]);

/* =========================
   🔁 UPDATE service_products
========================= */
$pdo->prepare("
UPDATE service_products
SET purchase_price=?, sale_price=?, gst=?
WHERE id=?
")->execute([
$purchase_price,$sale_price,$gst,$product_id
]);

/* =========================
   🔁 UPDATE purchase_items
========================= */
$pdo->prepare("
UPDATE service_purchase_items
SET price=?
WHERE product_id=?
")->execute([
$purchase_price,$product_id
]);

/* =========================
   📝 AUDIT LOG
========================= */
$pdo->prepare("
INSERT INTO service_stock_logs
(stock_id,action,old_data,new_data,updated_by)
VALUES (?,?,?,?,?)
")->execute([
$id,
'update',
json_encode($old),
json_encode([
    "product_id"=>$product_id,
    "price"=>$purchase_price,
    "sale_price"=>$sale_price,
    "gst"=>$gst,
    "status"=>$status
]),
$user_id
]);

/* =========================
   FETCH UPDATED
========================= */
$stmt=$pdo->prepare("
SELECT s.*, p.product_name
FROM service_stock s
LEFT JOIN service_products p ON p.id=s.product_id
WHERE s.id=?
");
$stmt->execute([$id]);
$row=$stmt->fetch(PDO::FETCH_ASSOC);

$pdo->commit();

echo json_encode([
"success"=>true,
"message"=>"Service stock updated (synced)",
"data"=>$row
]);

}catch(Throwable $e){

if($pdo->inTransaction()) $pdo->rollBack();

fail(500,"Update failed",[
"error"=>$e->getMessage()
]);

}