<?php
ob_start();

/* ================= HEADERS ================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";
require "../../vendor/autoload.php";

use Dompdf\Dompdf;

/* ================= AUTH ================= */
$user = require_role(['sales']);

/* ================= INPUT ================= */
$data = json_decode(file_get_contents("php://input"), true);
if (empty($data['sale_id'])) {
    die(json_encode(["status"=>false,"message"=>"sale_id required"]));
}
$sale_id = $data['sale_id'];

/* ================= SALE ================= */
$stmt = $pdo->prepare("SELECT * FROM sales WHERE id=?");
$stmt->execute([$sale_id]);
$sale = $stmt->fetch();

if (!$sale) die(json_encode(["status"=>false,"message"=>"Sale not found"]));

/* ================= STORE ================= */
$stmt = $pdo->prepare("SELECT * FROM stores WHERE id=?");
$stmt->execute([$sale['store_id']]);
$store = $stmt->fetch();

/* ================= CUSTOMER ================= */
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id=?");
$stmt->execute([$sale['customer_id']]);
$customer = $stmt->fetch();

/* ================= ITEMS ================= */
$stmt = $pdo->prepare("
SELECT si.*, pm.model_name 
FROM sale_items si 
LEFT JOIN product_models pm ON pm.id=si.product_model_id
WHERE si.sale_id=?
");
$stmt->execute([$sale_id]);
$items = $stmt->fetchAll();

/* ================= INVOICE ================= */
$invoice_no = $sale['invoice_no'] ?: "INV-".date('Ymd')."-".$sale_id;

/* ================= LOGO ================= */
$logo = "";
$logoPath = __DIR__."/../../assets/logo.png";
if(file_exists($logoPath)){
    $logo = 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath));
}

/* ================= QR ================= */
$qr = "";
$qrPath = __DIR__."/../../uploads/qr/qr.png";
if(file_exists($qrPath)){
    $qr = 'data:image/png;base64,'.base64_encode(file_get_contents($qrPath));
}

/* ================= DISCOUNT FORMAT ================= */
if ($sale['discount_type'] == 'percentage') {
    $discount_display = $sale['discount'] ;
} else {
    $discount_display = "₹ " . $sale['discount'];
}

/* ================= HTML ================= */
$html = "
<html>
<head>
<style>
body{font-family: DejaVu Sans; font-size:11px;}
table{width:100%; border-collapse:collapse;}
th,td{border:1px solid #000; padding:5px;}
.no-border td{border:none;}
.header td{border:none;}
.right{text-align:right;}
.center{text-align:center;}
.logo{width:120px;}
.totals{width:40%; float:right;}
.footer{position:fixed; bottom:40px; width:100%;}
</style>
</head>
<body>

<table class='header'>
<tr>
<td width='50%'>
".($logo ? "<img src='$logo' class='logo'>" : "")."
</td>
<td width='50%' class='right'>
<h3>TAX INVOICE</h3>
Invoice No : {$invoice_no}<br>
Sale No : {$sale['sale_no']}<br>
Date : ".date('d/m/Y',strtotime($sale['sale_date']))."<br>
Payment Mode : ".strtoupper($sale['payment_mode'])."<br>
Status : ".strtoupper($sale['status'])."
</td>
</tr>
</table>

<table class='no-border'>
<tr>
<td width='50%'>
<b>Billed By</b><br>
{$store['store_name']}<br>
GSTIN: ".($store['gstin'] ?? '-')."<br>
{$store['address']}<br>
Mob: {$store['phone']}
</td>
<td width='50%'>
<b>Billed To</b><br>
{$customer['customer_name']}<br>
{$customer['address']}<br>
Mob: {$customer['phone']}
</td>
</tr>
</table>

<table>
<tr>
<td><b>Sales Person</b></td>
<td>{$user['name']}</td>
<td><b>Store</b></td>
<td>{$store['store_name']}</td>
</tr>
</table>

<br>

<table>
<tr>
<th>SL</th>
<th>Item</th>
<th>Barcode</th>
<th>Qty</th>
<th>Rate</th>
<th>Taxable</th>
<th>Discount</th>
<th>CGST</th>
<th>SGST</th>
<th>Total</th>
</tr>";

$i=1;
foreach($items as $it){

$gst = $it['gst'] ?? 0;
$cgst = $gst/2;
$sgst = $gst/2;

$html.="
<tr>
<td>{$i}</td>
<td>{$it['model_name']}</td>
<td>{$it['barcode']}</td>
<td class='center'>{$it['qty']}</td>
<td class='right'>₹ {$it['price']}</td>
<td class='right'>₹ {$it['total']}</td>
<td class='center'>{$discount_display}</td>
<td class='center'>".number_format($cgst,2)." %</td>
<td class='center'>".number_format($sgst,2)." %</td>
<td class='right'>₹ {$it['final_total']}</td>
</tr>";
$i++;
}

$html.="</table>

<table class='totals'>
<tr><td>Sub Total</td><td class='right'>₹ {$sale['subtotal']}</td></tr>
<tr><td>Discount</td><td class='right'>{$discount_display}</td></tr>
<tr><td>GST</td><td class='right'>₹ {$sale['tax_amount']}</td></tr>
<tr><td>Paid Amount</td><td class='right'>₹ {$sale['paid_amount']}</td></tr>
<tr><td>Balance</td><td class='right'>₹ {$sale['balance_amount']}</td></tr>
<tr><td><b>Grand Total</b></td><td class='right'><b>₹ {$sale['total_amount']}</b></td></tr>
</table>

<br><br><br>

<div class='footer'>
<table class='no-border'>
<tr>

<td width='30%' class='center'>
".($qr ? "<img src='$qr' width='90'>" : "")."
</td>

<td width='70%'>
<b>Bank Details</b><br>
Account Holder Name: Q ADS<br>
Account Number: 22950200011500<br>
Bank Name: Federal Bank<br>
IFSC Code: FDRL0002295<br>
GPay Number: 9944441205
</td>

</tr>
</table>

<hr>
<center>
For any enquiries, contact {$store['store_name']} | {$store['phone']}
</center>
</div>

</body>
</html>
";

/* ================= PDF ================= */
$pdf = new Dompdf();
$pdf->loadHtml($html);
$pdf->setPaper('A4','portrait');
$pdf->render();

$output = $pdf->output();

/* ================= SAVE ================= */
$dir="../../uploads/invoices/";
if(!is_dir($dir)) mkdir($dir,0777,true);

$file="invoice_{$invoice_no}.pdf";
file_put_contents($dir.$file,$output);

/* ================= OUTPUT ================= */
ob_end_clean();
header("Content-Type: application/pdf");
header("Content-Disposition: attachment; filename=$file");
echo $output;
exit;