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

function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge(["success"=>false,"message"=>$m],$e));
    exit;
}

$authUser = require_role(['admin']);
if(!$authUser){ fail(401,"Unauthorized"); }

$data=json_decode(file_get_contents("php://input"),true);
if(!is_array($data)){ fail(400,"Invalid JSON"); }

/* REQUIRED */
$purchase_id = (int)($data['purchase_id'] ?? 0);
if($purchase_id<=0){ fail(422,"purchase_id required"); }

/* OPTIONAL */
$new_paid = isset($data['paid_amount']) ? (float)$data['paid_amount'] : 0;
$items = $data['items'] ?? null;

try{

$pdo->beginTransaction();

/* FETCH PURCHASE */
$p=$pdo->prepare("SELECT * FROM service_purchases WHERE id=?");
$p->execute([$purchase_id]);
$purchase=$p->fetch(PDO::FETCH_ASSOC);
if(!$purchase){ fail(404,"Purchase not found"); }

$old_paid = (float)$purchase['paid_amount'];
$total_amount = (float)$purchase['total_amount'];

/* =========================
   ITEM UPDATE (UNCHANGED)
========================= */
if(is_array($items)){

    $itemStmt=$pdo->prepare("
        INSERT INTO service_purchase_items
        (purchase_id,product_id,qty,price,total)
        VALUES (?,?,?,?,?)
    ");

    $productUpdateStmt=$pdo->prepare("
        UPDATE service_products
        SET purchase_price=?, sale_price=?, gst=?
        WHERE id=?
    ");

    foreach($items as $row){

        $product_id=(int)$row['product_id'];
        $qty=(int)$row['qty'];
        $price=(float)$row['price'];
        $gst=(float)$row['gst'];
        $sale_price = $row['sale_price'] ?? 0;

        if($product_id<=0 || $qty<=0 || $price<=0){
            fail(422,"Invalid item");
        }

        $total = $qty * $price;

        $itemStmt->execute([
            $purchase_id,
            $product_id,
            $qty,
            $price,
            $total
        ]);

        $productUpdateStmt->execute([
            $price,
            $sale_price,
            $gst,
            $product_id
        ]);

        $imeis=$row['imei_numbers'] ?? [];
        $serials=$row['serial_numbers'] ?? [];
        $barcodes=$row['barcodes'] ?? [];

        if(count($imeis)!=$qty) fail(422,"IMEI mismatch");

        for($i=0;$i<$qty;$i++){

            $imei = $imeis[$i] ?? null;
            $serial = $serials[$i] ?? null;
            $barcode = $barcodes[$i] ?? null;

            $find=$pdo->prepare("
                SELECT id FROM service_stock
                WHERE 
                    (imei_no = ? AND ? IS NOT NULL)
                 OR (serial_no = ? AND ? IS NOT NULL)
                 OR (barcode = ? AND ? IS NOT NULL)
                LIMIT 1
            ");
            $find->execute([
                $imei,$imei,
                $serial,$serial,
                $barcode,$barcode
            ]);

            $stock_id = $find->fetchColumn();

            if($stock_id){

                $upd=$pdo->prepare("
                    UPDATE service_stock SET
                        product_id=?,
                        supplier_id=?,
                        store_id=?,
                        purchase_price=?,
                        sale_price=?,
                        gst=?,
                        purchase_id=?
                    WHERE id=?
                ");

                $upd->execute([
                    $product_id,
                    $purchase['supplier_id'],
                    $purchase['store_id'],
                    $price,
                    $sale_price,
                    $gst,
                    $purchase_id,
                    $stock_id
                ]);

            }else{

                $ins=$pdo->prepare("
                    INSERT INTO service_stock
                    (product_id,supplier_id,store_id,imei_no,serial_no,barcode,quantity,purchase_price,sale_price,gst,added_on,created_at,purchase_id)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?)
                ");

                $ins->execute([
                    $product_id,
                    $purchase['supplier_id'],
                    $purchase['store_id'],
                    $imei,
                    $serial,
                    $barcode,
                    1,
                    $price,
                    $sale_price,
                    $gst,
                    $purchase['purchase_date'],
                    $purchase_id
                ]);
            }
        }
    }
}

/* =========================
   🔥 FIXED PAYMENT LOGIC
========================= */

/* =========================
   🔥 FINAL PAYMENT LOGIC (CUMULATIVE)
========================= */

/* if paid_amount sent → ADD to existing */
if(isset($data['paid_amount'])){
    $final_paid = $old_paid + $new_paid;
}else{
    $final_paid = $old_paid;
}

/* prevent overpayment */
if($final_paid > $total_amount){
    $final_paid = $total_amount;
}

/* balance */
$balance = $total_amount - $final_paid;

/* status */
if($final_paid == 0){
    $status = 'unpaid';
}elseif($final_paid < $total_amount){
    $status = 'partial';
}else{
    $status = 'paid';
}

/* UPDATE PURCHASE */
$pdo->prepare("
    UPDATE service_purchases
    SET paid_amount=?, balance_amount=?, payment_status=?
    WHERE id=?
")->execute([
    $final_paid,
    $balance,
    $status,
    $purchase_id
]);

$pdo->commit();

/* RESPONSE */
echo json_encode([
    "success"=>true,
    "message"=>"Purchase updated successfully",
    "payment_status"=>$status,
    "paid_amount"=>$final_paid,
    "balance_amount"=>$balance
]);

}catch(Exception $e){

if($pdo->inTransaction()){ $pdo->rollBack(); }

fail(500,"Update failed",[
    "error"=>$e->getMessage()
]);

}