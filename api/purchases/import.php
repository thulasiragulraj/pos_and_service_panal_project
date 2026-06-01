<?php
/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"POST only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function clean($v){ return trim((string)$v); }

function fail($code,$msg){
    http_response_code($code);
    echo json_encode(["success"=>false,"message"=>$msg]);
    exit;
}

function generatePurchaseNo($pdo){
    $prefix = "PUR-".date("Ymd")."-";

    $stmt=$pdo->prepare("
        SELECT purchase_no FROM purchases
        WHERE purchase_no LIKE ?
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$prefix.'%']);
    $last=$stmt->fetchColumn();

    $num = $last ? ((int)substr($last,-4) + 1) : 1;
    return $prefix.str_pad($num,4,'0',STR_PAD_LEFT);
}

/* =========================
   AUTH
========================= */
$authUser=require_role(['admin']);
if(!$authUser) fail(401,"Unauthorized");

/* =========================
   FILE VALIDATION
========================= */
if(!isset($_FILES['file'])){
    fail(400,"CSV file required");
}

$file=$_FILES['file'];

if($file['size'] > 5*1024*1024){
    fail(422,"Max 5MB file");
}

$ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
if($ext !== 'csv'){
    fail(422,"Only CSV allowed");
}

/* =========================
   READ CSV
========================= */
$rows=[];
if(($handle=fopen($file['tmp_name'],"r"))===false){
    fail(500,"Unable to read file");
}

while(($data=fgetcsv($handle))!==false){
    $rows[]=$data;
}
fclose($handle);

if(empty($rows)) fail(400,"Empty file");

/* =========================
   HEADER
========================= */
$expected=[
"product_model_id","quantity","purchase_price","sale_price","gst",
"imei_numbers","serial_numbers","barcodes"
];

$header=array_map(function($h){
    $h=preg_replace('/^\xEF\xBB\xBF/','',$h);
    return strtolower(trim($h));
},$rows[0]);

if($header !== $expected){
    fail(422,"Invalid header");
}

/* =========================
   STATIC INPUT (POST)
========================= */
$supplier_id=(int)($_POST['supplier_id'] ?? 0);
$store_id=(int)($_POST['store_id'] ?? 0);
$purchase_date=clean($_POST['purchase_date'] ?? '');

if($supplier_id<=0) fail(422,"supplier_id required");
if($store_id<=0) fail(422,"store_id required");
if($purchase_date=='') fail(422,"purchase_date required");

/* =========================
   START TRANSACTION
========================= */
try{

$pdo->beginTransaction();

$purchase_no=generatePurchaseNo($pdo);

$total_amount=0;
$total_gst=0;

$dataRows=array_slice($rows,1);

$items=[];

/* =========================
   PREPARE ITEMS
========================= */
foreach($dataRows as $i=>$row){

$rowNum=$i+2;

if(count($row)<8){
    fail(422,"Row $rowNum invalid column count");
}

$product_model_id=(int)$row[0];
$qty=(int)$row[1];
$purchase_price=(float)$row[2];
$sale_price=(float)$row[3];
$gst=(float)$row[4];

$imeis=explode('|',$row[5]);
$serials=explode('|',$row[6]);
$barcodes=explode('|',$row[7]);

if($product_model_id<=0) fail(422,"Row $rowNum invalid product");
if($qty<=0) fail(422,"Row $rowNum invalid quantity");

if(count($imeis)!=$qty) fail(422,"Row $rowNum IMEI mismatch");
if(count($serials)!=$qty) fail(422,"Row $rowNum Serial mismatch");
if(count($barcodes)!=$qty) fail(422,"Row $rowNum Barcode mismatch");

/* totals */
$base=$qty*$purchase_price;
$gst_amt=($base*$gst)/100;
$total=$base+$gst_amt;

$total_amount+=$total;
$total_gst+=$gst_amt;

$items[]=[
$product_model_id,$qty,$purchase_price,$sale_price,$gst,
$total,$imeis,$serials,$barcodes
];

}

/* =========================
   INSERT PURCHASE
========================= */
$stmt=$pdo->prepare("
INSERT INTO purchases
(purchase_no,supplier_id,store_id,purchase_date,total_amount,gst,created_by,created_at)
VALUES (?,?,?,?,?,?,?,NOW())
");

$stmt->execute([
$purchase_no,
$supplier_id,
$store_id,
$purchase_date,
number_format($total_amount,2,'.',''),
number_format($total_gst,2,'.',''),
$authUser['id']
]);

$purchase_id=$pdo->lastInsertId();

/* =========================
   PREPARED STATEMENTS
========================= */
$itemStmt=$pdo->prepare("
INSERT INTO purchase_items
(purchase_id,product_model_id,quantity,purchase_price,sale_price,gst,total)
VALUES (?,?,?,?,?,?,?)
");

$stockStmt=$pdo->prepare("
INSERT INTO stock
(product_model_id,supplier_id,store_id,imei_no,serial_no,barcode,
purchase_price,sale_price,gst,quantity,stock_status,added_on,created_at)
VALUES (?,?,?,?,?,?,?,?,?,1,'in_stock',?,NOW())
");

$updateModel=$pdo->prepare("
UPDATE product_models
SET purchase_price=?,sale_price=?,gst=?
WHERE id=?
");

/* =========================
   LOOP INSERT
========================= */
foreach($items as $it){

list($pid,$qty,$p_price,$s_price,$gst,$total,$imeis,$serials,$barcodes)=$it;

$itemStmt->execute([
$purchase_id,
$pid,
$qty,
number_format($p_price,2,'.',''),
number_format($s_price,2,'.',''),
number_format($gst,2,'.',''),
number_format($total,2,'.','')
]);

$updateModel->execute([
number_format($p_price,2,'.',''),
number_format($s_price,2,'.',''),
number_format($gst,2,'.',''),
$pid
]);

for($i=0;$i<$qty;$i++){
$stockStmt->execute([
$pid,$supplier_id,$store_id,
$imeis[$i],$serials[$i],$barcodes[$i],
number_format($p_price,2,'.',''),
number_format($s_price,2,'.',''),
number_format($gst,2,'.',''),
$purchase_date
]);
}

}

/* =========================
   COMMIT
========================= */
$pdo->commit();

echo json_encode([
"success"=>true,
"message"=>"Purchase imported successfully",
"purchase_no"=>$purchase_no,
"purchase_id"=>$purchase_id
]);

}catch(Exception $e){

if($pdo->inTransaction()) $pdo->rollBack();

fail(500,"Import failed");
}