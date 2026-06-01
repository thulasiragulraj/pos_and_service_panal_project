<?php
header("Content-Type: application/json");

/* ========================= */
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
   AUTH
========================= */
$authUser = require_role(['admin']);

/* =========================
   FILE CHECK
========================= */
if(!isset($_FILES['file'])){
    fail(422,"CSV file required");
}

$file = $_FILES['file']['tmp_name'];

if(($handle = fopen($file, "r")) === false){
    fail(400,"Unable to read CSV");
}

/* =========================
   HEADER FIX (IMPORTANT)
========================= */
$header = fgetcsv($handle);

if(!$header){
    fail(400,"Invalid CSV header");
}

/* REMOVE BOM + CLEAN */
$header = array_map(function($h){
    $h = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $h); // remove hidden chars
    return strtolower(trim($h));
}, $header);

/* =========================
   REQUIRED HEADERS
========================= */
$requiredHeaders = [
    'supplier_id','store_id','purchase_date','product_id','qty','price'
];

foreach($requiredHeaders as $col){
    if(!in_array($col, $header)){
        fail(422,"Missing column in CSV: $col",["header"=>$header]);
    }
}

/* =========================
   READ ROWS
========================= */
$rows = [];

while(($data = fgetcsv($handle)) !== false){

    if(count(array_filter($data)) == 0) continue; // skip empty row

    $row = [];

    foreach($header as $i => $col){
        $row[$col] = isset($data[$i]) ? trim($data[$i]) : null;
    }

    $rows[] = $row;
}

fclose($handle);

if(count($rows) == 0){
    fail(422,"CSV empty");
}

/* =========================
   PURCHASE NO
========================= */
function generatePurchaseNo($pdo){
    $prefix = "SPUR-".date("Ymd")."-";
    $stmt=$pdo->prepare("SELECT purchase_no FROM service_purchases WHERE purchase_no LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix.'%']);
    $last=$stmt->fetchColumn();
    $num = $last ? ((int)substr($last,-4)+1) : 1;
    return $prefix.str_pad($num,4,'0',STR_PAD_LEFT);
}

/* =========================
   GROUP
========================= */
$purchases = [];

foreach($rows as $index => $r){

    $rowNo = $index + 2;

    if(empty($r['supplier_id']) || empty($r['store_id']) || empty($r['purchase_date'])){
        fail(422,"Missing required fields at row $rowNo",$r);
    }

    /* DATE NORMALIZE */
    $date = date('Y-m-d', strtotime($r['purchase_date']));

    $key = $r['supplier_id'].'_'.$r['store_id'].'_'.$date;

    if(!isset($purchases[$key])){
        $purchases[$key] = [
            "supplier_id" => (int)$r['supplier_id'],
            "store_id" => (int)$r['store_id'],
            "purchase_date" => $date,
            "paid_amount" => (float)($r['paid_amount'] ?? 0),
            "items" => []
        ];
    }

    $purchases[$key]['items'][] = $r;
}

/* =========================
   START
========================= */
try{

$pdo->beginTransaction();

/* PREPARE */
$itemStmt = $pdo->prepare("INSERT INTO service_purchase_items (purchase_id,product_id,qty,price,total) VALUES (?,?,?,?,?)");

$stockStmt = $pdo->prepare("
INSERT INTO service_stock
(product_id,supplier_id,store_id,imei_no,serial_no,barcode,quantity,purchase_price,sale_price,gst,added_on,created_at,purchase_id)
VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?)
");

$productUpdateStmt = $pdo->prepare("
UPDATE service_products
SET purchase_price=?, sale_price=?, gst=?
WHERE id=?
");

$supplierCheck = $pdo->prepare("SELECT id FROM suppliers WHERE id=?");
$storeCheck = $pdo->prepare("SELECT id FROM stores WHERE id=?");
$productCheck = $pdo->prepare("SELECT id FROM service_products WHERE id=?");

$result = [];

foreach($purchases as $purchase){

    $supplier_id = $purchase['supplier_id'];
    $store_id = $purchase['store_id'];
    $purchase_date = $purchase['purchase_date'];
    $items = $purchase['items'];
    $paid_amount = $purchase['paid_amount'];

    /* FK CHECK */
    $supplierCheck->execute([$supplier_id]);
    if(!$supplierCheck->fetchColumn()){
        fail(422,"Invalid supplier_id: $supplier_id");
    }

    $storeCheck->execute([$store_id]);
    if(!$storeCheck->fetchColumn()){
        fail(422,"Invalid store_id: $store_id");
    }

    /* TOTAL */
    $total_amount = 0;

    foreach($items as $it){
        $qty = (int)$it['qty'];
        $price = (float)$it['price'];

        if($qty <= 0) fail(422,"Invalid qty");
        if($price <= 0) fail(422,"Invalid price");

        $total_amount += $qty * $price;
    }

    /* PAYMENT */
    if($paid_amount > $total_amount) $paid_amount = $total_amount;
    $balance = $total_amount - $paid_amount;

    if($paid_amount == 0) $status='unpaid';
    elseif($paid_amount < $total_amount) $status='partial';
    else $status='paid';

    /* INSERT PURCHASE */
    $purchase_no = generatePurchaseNo($pdo);

    $stmt = $pdo->prepare("
    INSERT INTO service_purchases
    (purchase_no,supplier_id,store_id,purchase_date,total_amount,paid_amount,balance_amount,payment_status,created_by,created_at)
    VALUES (?,?,?,?,?,?,?,?,?,NOW())
    ");

    $stmt->execute([
        $purchase_no,
        $supplier_id,
        $store_id,
        $purchase_date,
        $total_amount,
        $paid_amount,
        $balance,
        $status,
        $authUser['id']
    ]);

    $purchase_id = $pdo->lastInsertId();

    foreach($items as $row){

        $product_id = (int)$row['product_id'];

        $productCheck->execute([$product_id]);
        if(!$productCheck->fetchColumn()){
            fail(422,"Invalid product_id: $product_id");
        }

        $qty = (int)$row['qty'];
        $price = (float)$row['price'];
        $sale_price = (float)($row['sale_price'] ?? 0);
        $gst = (float)($row['gst'] ?? 0);

        $total = $qty * $price;

        if(empty($row['imei']) || empty($row['serial']) || empty($row['barcode'])){
            fail(422,"IMEI/Serial/Barcode missing");
        }

        $itemStmt->execute([$purchase_id,$product_id,$qty,$price,$total]);

        $productUpdateStmt->execute([$price,$sale_price,$gst,$product_id]);

        $stockStmt->execute([
            $product_id,
            $supplier_id,
            $store_id,
            $row['imei'],
            $row['serial'],
            $row['barcode'],
            1,
            $price,
            $sale_price,
            $gst,
            $purchase_date,
            $purchase_id
        ]);
    }

    $result[] = [
        "purchase_id"=>$purchase_id,
        "purchase_no"=>$purchase_no
    ];
}

$pdo->commit();

echo json_encode([
    "success"=>true,
    "message"=>"CSV imported successfully",
    "count"=>count($result),
    "data"=>$result
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Import failed",["error"=>$e->getMessage()]);
}