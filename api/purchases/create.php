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
        "message"=>"POST method only"
    ]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function clean($v){
    return trim((string)$v);
}

function fail($code,$msg,$extra=[]){
    http_response_code($code);
    echo json_encode(array_merge([
        "success"=>false,
        "message"=>$msg
    ],$extra));
    exit;
}

/* =========================
   PURCHASE NO GENERATE
========================= */
function generatePurchaseNo($pdo){
    $prefix = "PUR-".date("Ymd")."-";

    $stmt=$pdo->prepare("
        SELECT purchase_no
        FROM purchases
        WHERE purchase_no LIKE ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$prefix.'%']);
    $last=$stmt->fetchColumn();

    if($last){
        $num=(int)substr($last,-4);
        $num++;
    }else{
        $num=1;
    }

    return $prefix.str_pad($num,4,'0',STR_PAD_LEFT);
}

/* =========================
   AUTH
========================= */
$authUser=require_role(['admin']);
if(!$authUser){
    fail(401,"Unauthorized");
}

/* =========================
   INPUT
========================= */
$data=json_decode(file_get_contents("php://input"),true);

if(!is_array($data)){
    fail(400,"Invalid JSON");
}

$supplier_id=(int)($data['supplier_id']??0);
$store_id=(int)($data['store_id']??0);
$invoice_no=clean($data['invoice_no']??'');
$purchase_date=clean($data['purchase_date']??'');
$payment_status=strtolower(clean($data['payment_status']??'unpaid'));
$items=$data['items']??[];

if($supplier_id<=0) fail(422,"supplier_id required");
if($store_id<=0) fail(422,"store_id required");

if($purchase_date=='') fail(422,"purchase_date required");

if(!is_array($items) || count($items)==0){
    fail(422,"items required");
}

/* =========================
   START TRANSACTION
========================= */
try{

$pdo->beginTransaction();

/* =========================
   PURCHASE INSERT
========================= */

$purchase_no=generatePurchaseNo($pdo);

$total_amount=0;
$total_gst_amount=0;

/* total_amount auto calculate from quantity * purchase_price + gst */
foreach($items as $it){
    $qty = (int)($it['quantity'] ?? 0);
    $price = (float)($it['purchase_price'] ?? 0);
    $gst = (float)($it['gst'] ?? 0);

    $base_total = ($qty * $price);
    $gst_amount = ($base_total * $gst) / 100;
    $line_total = $base_total + $gst_amount;

    $total_amount += $line_total;
    $total_gst_amount += $gst_amount;
}

$stmt=$pdo->prepare("
INSERT INTO purchases
(
purchase_no,
supplier_id,
store_id,
invoice_no,
purchase_date,
total_amount,
gst,
payment_status,
created_by,
created_at
)
VALUES
(?,?,?,?,?,?,?,?,?,NOW())
");

$stmt->execute([
$purchase_no,
$supplier_id,
$store_id,
$invoice_no,
$purchase_date,
number_format($total_amount, 2, '.', ''),
number_format($total_gst_amount, 2, '.', ''),
$payment_status,
$authUser['id']
]);

$purchase_id=$pdo->lastInsertId();

/* =========================
   INSERT ITEMS
========================= */

$itemStmt=$pdo->prepare("
INSERT INTO purchase_items
(
purchase_id,
product_model_id,
quantity,
purchase_price,
sale_price,
gst,
total
)
VALUES
(?,?,?,?,?,?,?)
");

/* =========================
   STOCK INSERT
========================= */

$stockStmt=$pdo->prepare("
INSERT INTO stock
(
product_model_id,
supplier_id,
store_id,
imei_no,
serial_no,
barcode,
purchase_price,
sale_price,
gst,
quantity,
stock_status,
added_on,
created_at
)
VALUES
(?,?,?,?,?,?,?,?,?,1,'in_stock',?,NOW())
");

/* =========================
   PRODUCT PRICE UPDATE
========================= */

$updateModel=$pdo->prepare("
UPDATE product_models
SET purchase_price=?,
sale_price=?,
gst=?
WHERE id=?
");

/* =========================
   LOOP ITEMS
========================= */

foreach($items as $row){

$product_model_id=(int)($row['product_model_id'] ?? 0);
$quantity=(int)($row['quantity'] ?? 0);
$purchase_price=(float)($row['purchase_price'] ?? 0);
$sale_price=(float)($row['sale_price'] ?? 0);
$gst=(float)($row['gst'] ?? 0);

/* total auto calculate from quantity * purchase_price + gst */
$base_total = $quantity * $purchase_price;
$gst_amount = ($base_total * $gst) / 100;
$total = $base_total + $gst_amount;

$imeis=$row['imei_numbers']??[];
$serials=$row['serial_numbers']??[];
$barcodes=$row['barcodes']??[];

if(count($imeis)!=$quantity){
fail(422,"IMEI count must equal quantity");
}

if(count($serials)!=$quantity){
fail(422,"Serial count must equal quantity");
}

if(count($barcodes)!=$quantity){
fail(422,"Barcode count must equal quantity");
}

/* purchase_items insert */

$itemStmt->execute([
$purchase_id,
$product_model_id,
$quantity,
number_format($purchase_price, 2, '.', ''),
number_format($sale_price, 2, '.', ''),
number_format($gst, 2, '.', ''),
number_format($total, 2, '.', '')
]);

/* update product_models price + gst */

$updateModel->execute([
number_format($purchase_price, 2, '.', ''),
number_format($sale_price, 2, '.', ''),
number_format($gst, 2, '.', ''),
$product_model_id
]);

/* stock insert */

for($i=0;$i<$quantity;$i++){

$imei=$imeis[$i];
$serial=$serials[$i];
$barcode=$barcodes[$i];

$stockStmt->execute([
$product_model_id,
$supplier_id,
$store_id,
$imei,
$serial,
$barcode,
number_format($purchase_price, 2, '.', ''),
number_format($sale_price, 2, '.', ''),
number_format($gst, 2, '.', ''),
$purchase_date
]);

}

}

/* =========================
   COMMIT
========================= */

$pdo->commit();

/* =========================
   RESPONSE
========================= */

echo json_encode([
"success"=>true,
"message"=>"Purchase created successfully",
"purchase_no"=>$purchase_no,
"purchase_id"=>$purchase_id
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Purchase failed",[
"error"=>$e->getMessage()
]);

}