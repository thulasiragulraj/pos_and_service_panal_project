<?php
ob_start();

/* =========================
   HEADERS + CORS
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
        "success" => false,
        "message" => "POST method only"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   REQUIRED FILES
========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";
require "../../vendor/autoload.php";

use Dompdf\Dompdf;

/* =========================
   HELPERS
========================= */
function clean($value)
{
    return trim((string)$value);
}

function fail($code, $message, $extra = [])
{
    if (ob_get_length()) {
        ob_clean();
    }

    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function getValue(array $row, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $row) && $row[$key] !== null && trim((string)$row[$key]) !== '') {
            return $row[$key];
        }
    }
    return $default;
}

function showDash($value)
{
    $value = clean($value);
    return $value === '' ? '-' : $value;
}

function generateInvoiceNo(PDO $pdo): string
{
    $prefix = "INV-" . date("Ymd") . "-";

    $stmt = $pdo->prepare("
        SELECT invoice_no
        FROM sales
        WHERE invoice_no LIKE ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();

    if ($last) {
        $num = (int)substr($last, -4);
        $num++;
    } else {
        $num = 1;
    }

    return $prefix . str_pad($num, 4, '0', STR_PAD_LEFT);
}

function salesTableHasPdfPath(PDO $pdo): bool
{
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM sales LIKE 'pdf_path'");
        return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return false;
    }
}

/* =========================
   AUTH CHECK
========================= */
$authUser = require_role(['sales','admin','manager']);

$user_id = (int)($authUser['id'] ?? 0);
$user_role = clean($authUser['role'] ?? '');
$user_store_id = (int)($authUser['store_id'] ?? 0);



/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

$sale_id = (int)($data['sale_id'] ?? 0);

if ($sale_id <= 0) {
    fail(422, "sale_id is required");
}

/* =========================
   FETCH SALE
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM sales
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$sale_id]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sale) {
        fail(404, "Sale not found");
    }

    $saleSoldBy = (int)($sale['sold_by'] ?? 0);
    $saleStoreId = (int)($sale['store_id'] ?? 0);


    /*
    if ($saleSoldBy !== $user_id) {
        fail(403, "Sales user can generate invoice only for own sales");
    }

    if ($user_store_id > 0 && $saleStoreId > 0 && $saleStoreId !== $user_store_id) {
        fail(403, "Sales user can generate invoice only for own store sales");
    }*/

    $store = [];
    if ($saleStoreId > 0) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM stores
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$saleStoreId]);
        $store = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $customer = [];
    $customer_id = (int)($sale['customer_id'] ?? 0);

    if ($customer_id > 0) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM customers
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$customer_id]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $soldByUser = [];
    if ($saleSoldBy > 0) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$saleSoldBy]);
        $soldByUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $stmt = $pdo->prepare("
        SELECT
            si.*,
            pm.model_name
        FROM sale_items si
        LEFT JOIN product_models pm ON pm.id = si.product_model_id
        WHERE si.sale_id = ?
        ORDER BY si.id ASC
    ");
    $stmt->execute([$sale_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$items) {
        fail(404, "No items found for this sale");
    }

    $invoice_no = clean($sale['invoice_no'] ?? '');

    if ($invoice_no === '') {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, invoice_no
                FROM sales
                WHERE id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->execute([$sale_id]);
            $lockedSale = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedSale) {
                throw new Exception("Sale not found while locking");
            }

            $invoice_no = clean($lockedSale['invoice_no'] ?? '');

            if ($invoice_no === '') {
                $invoice_no = generateInvoiceNo($pdo);

                $stmt = $pdo->prepare("
                    UPDATE sales
                    SET invoice_no = ?
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmt->execute([$invoice_no, $sale_id]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            fail(500, "Invoice number generate failed", [
                "error" => $e->getMessage()
            ]);
        }
    }

    $subtotal = 0.00;
    $tax_amount = 0.00;
    $grand_total = 0.00;
    $sl = 1;

    foreach ($items as $k => $item) {
        $qty = (float)($item['qty'] ?? 0);
        $rate = (float)($item['price'] ?? 0);
        $gstPercent = (float)($item['gst'] ?? 0);

        $lineTaxable = isset($item['total']) ? (float)$item['total'] : ($qty * $rate);
        $lineTax = isset($item['tax_amount']) ? (float)$item['tax_amount'] : (($lineTaxable * $gstPercent) / 100);
        $lineFinal = isset($item['final_total']) ? (float)$item['final_total'] : ($lineTaxable + $lineTax);

        $items[$k]['sl'] = $sl++;
        $items[$k]['line_taxable'] = $lineTaxable;
        $items[$k]['line_tax'] = $lineTax;
        $items[$k]['line_final'] = $lineFinal;

        $subtotal += $lineTaxable;
        $tax_amount += $lineTax;
        $grand_total += $lineFinal;
    }

    if (isset($sale['subtotal']) && (float)$sale['subtotal'] >= 0) {
        $subtotal = (float)$sale['subtotal'];
    }

    if (isset($sale['tax_amount']) && (float)$sale['tax_amount'] >= 0) {
        $tax_amount = (float)$sale['tax_amount'];
    }

    if (isset($sale['total_amount']) && (float)$sale['total_amount'] >= 0) {
        $grand_total = (float)$sale['total_amount'];
    }

    $discount = (float)($sale['discount'] ?? 0);
    $paid_amount = (float)($sale['paid_amount'] ?? 0);
    $balance_amount = (float)($sale['balance_amount'] ?? 0);
    $sale_status = clean($sale['status'] ?? '');
    $payment_mode = strtoupper(clean($sale['payment_mode'] ?? ''));

    $saleDateRaw = $sale['sale_date'] ?? ($sale['created_at'] ?? date('Y-m-d'));
    $invoiceDate = date("d/m/Y", strtotime($saleDateRaw));

    $store_name = showDash(getValue($store, ['store_name', 'name'], 'Store'));
    $store_phone = showDash(getValue($store, ['phone', 'mobile', 'contact_no'], '-'));
    $store_email = showDash(getValue($store, ['email'], '-'));
    $store_address = showDash(getValue($store, ['address', 'store_address', 'location'], '-'));
    $store_gstin = showDash(getValue($store, ['gstin', 'gst_no'], '-'));

    $customer_name = showDash(getValue($customer, ['name', 'customer_name'], 'Walk-in Customer'));
    $customer_phone = showDash(getValue($customer, ['phone', 'mobile'], '-'));
    $customer_email = showDash(getValue($customer, ['email'], '-'));
    $customer_address = showDash(getValue($customer, ['address'], '-'));
    $customer_gstin = showDash(getValue($customer, ['gstin', 'gst_no'], '-'));

    $sales_person_name = showDash(getValue($soldByUser, ['name', 'username'], 'Sales'));

    $logoBase64 = '';
    $possibleLogos = [
        __DIR__ . '/../../assets/logo.png',
        __DIR__ . '/../../assets/logo.jpg',
        __DIR__ . '/../../assets/logo.jpeg',
        __DIR__ . '/../../assets/lena_pos_logo.png',
        __DIR__ . '/../../assets/lena_pos_logo.jpg'
    ];

    foreach ($possibleLogos as $logoPath) {
        if (file_exists($logoPath)) {
            $type = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
            $data = @file_get_contents($logoPath);
            if ($data !== false) {
                $logoBase64 = 'data:image/' . $type . ';base64,' . base64_encode($data);
                break;
            }
        }
    }

    $qrBase64 = '';
    $qrDir = __DIR__ . '/../../uploads/qr/';

    if (is_dir($qrDir)) {
        $qrFiles = glob($qrDir . '*.{png,jpg,jpeg,JPG,JPEG,PNG}', GLOB_BRACE);
        if (!empty($qrFiles) && file_exists($qrFiles[0])) {
            $qrPath = $qrFiles[0];
            $qrType = strtolower(pathinfo($qrPath, PATHINFO_EXTENSION));
            $qrData = @file_get_contents($qrPath);
            if ($qrData !== false) {
                $qrBase64 = 'data:image/' . $qrType . ';base64,' . base64_encode($qrData);
            }
        }
    }

    $upiConfig = [];
    $upiConfigPath = "../../config/upi.php";
    if (file_exists($upiConfigPath)) {
        $upiConfig = require $upiConfigPath;
    }

    $accountHolder = showDash(clean($upiConfig['merchant_name'] ?? $store_name));
    $accountNumber = showDash(clean($upiConfig['account_number'] ?? '-'));
    $bankName      = showDash(clean($upiConfig['bank_name'] ?? '-'));
    $ifscCode      = showDash(clean($upiConfig['ifsc_code'] ?? '-'));
    $gpayNumber    = showDash(clean($upiConfig['gpay_number'] ?? ($upiConfig['phone'] ?? '-')));
    $upiId         = showDash(clean($upiConfig['upi_id'] ?? '-'));

    $html = "
    <html>
    <head>
    <style>
    @page { margin: 28px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; margin: 0; padding-bottom: 150px; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #000; padding: 5px; }
    th { background: #efefef; font-weight: bold; }
    .no-border td { border: none; padding: 2px 0; }
    .header td { border: none; vertical-align: top; }
    .right { text-align: right; }
    .center { text-align: center; }
    .logo { width: 110px; max-height: 80px; object-fit: contain; }
    .section { margin-top: 12px; }
    .meta-table td { border: 1px solid #000; padding: 5px; }
    .items-table { margin-top: 14px; }
    .items-table tr { page-break-inside: avoid; }
    .totals-wrap { width: 100%; margin-top: 12px; page-break-inside: avoid; }
    .totals-wrap td { border: none; padding: 0; }
    .totals-table { width: 44%; margin-left: auto; border-collapse: collapse; }
    .totals-table td { border: 1px solid #000; padding: 6px; }
    .totals-head { background: #f3f3f3; }
    .total-final { font-weight: bold; font-size: 13px; }
    .sign-block { margin-top: 18px; text-align: right; }
    .payment-footer { position: fixed; left: 28px; right: 28px; bottom: 58px; }
    .payment-table td { border: none; vertical-align: top; padding: 0; }
    .payment-left { width: 65%; }
    .payment-right { width: 35%; }
    .qr-wrap td { border: none; padding: 0; vertical-align: top; }
    .qr-cell { width: 85px; }
    .qr-img { width: 72px; height: 72px; object-fit: contain; }
    .bank-cell { padding-left: 8px; }
    .bank-title { font-weight: bold; margin-bottom: 4px; font-size: 11px; }
    .bank-line { margin-bottom: 2px; line-height: 1.3; font-size: 10px; }
    .footer-fixed { position: fixed; bottom: 0; left: 28px; right: 28px; height: 38px; border-top: 1px solid #000; padding-top: 6px; text-align: center; font-size: 10px; }
    </style>
    </head>
    <body>

    <table class='header'>
        <tr>
            <td width='50%'>
                " . ($logoBase64 !== '' ? "<img src='{$logoBase64}' class='logo'>" : "<h2 style='margin:0'>" . e($store_name) . "</h2>") . "
            </td>
            <td width='50%' class='right'>
                <h2 style='margin:0'>TAX INVOICE</h2>
                <b>Invoice No :</b> " . e($invoice_no) . "<br>
                <b>Sale No :</b> " . e($sale['sale_no'] ?? '-') . "<br>
                <b>Date :</b> " . e($invoiceDate) . "<br>
                <b>Payment Mode :</b> " . e($payment_mode !== '' ? $payment_mode : '-') . "<br>
                <b>Status :</b> " . e($sale_status !== '' ? ucfirst($sale_status) : '-') . "
            </td>
        </tr>
    </table>

    <table class='no-border section'>
        <tr>
            <td width='50%'>
                <b>Billed By</b><br>
                " . e($store_name) . "<br>
                GSTIN: " . e($store_gstin) . "<br>
                " . nl2br(e($store_address)) . "<br>
                Mob: " . e($store_phone) . "<br>
                Email: " . e($store_email) . "
            </td>
            <td width='50%'>
                <b>Billed To</b><br>
                " . e($customer_name) . "<br>
                GSTIN: " . e($customer_gstin) . "<br>
                " . nl2br(e($customer_address)) . "<br>
                Mob: " . e($customer_phone) . "<br>
                Email: " . e($customer_email) . "
            </td>
        </tr>
    </table>

    <table class='meta-table section'>
        <tr>
            <td width='25%'><b>Sales Person</b></td>
            <td width='25%'>" . e($sales_person_name) . "</td>
            <td width='25%'><b>Store</b></td>
            <td width='25%'>" . e($store_name) . "</td>
        </tr>
    </table>

    <table class='items-table'>
        <tr>
            <th width='5%'>SL</th>
            <th>Item</th>
            <th width='10%'>Barcode</th>
            <th width='8%'>Qty</th>
            <th width='12%'>Rate</th>
            <th width='12%'>Taxable</th>
            <th width='8%'>CGST</th>
            <th width='8%'>SGST</th>
            <th width='12%'>Total</th>
        </tr>
    ";

    foreach ($items as $item) {
        $gstRate = (float)($item['gst'] ?? 0);
        $cgstP = $gstRate / 2;
        $sgstP = $gstRate / 2;

        $itemName = clean($item['model_name'] ?? '');
        if ($itemName === '') {
            $itemName = 'Product #' . (int)($item['product_model_id'] ?? 0);
        }

        $barcode = showDash($item['barcode'] ?? '-');

        $html .= "
        <tr>
            <td class='center'>" . (int)$item['sl'] . "</td>
            <td>" . e($itemName) . "</td>
            <td class='center'>" . e($barcode) . "</td>
            <td class='center'>" . e((string)(float)($item['qty'] ?? 0)) . "</td>
            <td class='right'>₹ " . number_format((float)($item['price'] ?? 0), 2) . "</td>
            <td class='right'>₹ " . number_format((float)($item['line_taxable'] ?? 0), 2) . "</td>
            <td class='center'>" . number_format($cgstP, 2) . "%</td>
            <td class='center'>" . number_format($sgstP, 2) . "%</td>
            <td class='right'>₹ " . number_format((float)($item['line_final'] ?? 0), 2) . "</td>
        </tr>
        ";
    }

    $html .= "
    </table>

    <table class='totals-wrap'>
        <tr>
            <td>
                <table class='totals-table'>
                    <tr class='totals-head'><td>Sub Total</td><td class='right'>₹ " . number_format($subtotal, 2) . "</td></tr>
                    <tr class='totals-head'><td>Discount</td><td class='right'>₹ " . number_format($discount, 2) . "</td></tr>
                    <tr class='totals-head'><td>GST</td><td class='right'>₹ " . number_format($tax_amount, 2) . "</td></tr>
                    <tr class='totals-head'><td>Paid Amount</td><td class='right'>₹ " . number_format($paid_amount, 2) . "</td></tr>
                    <tr class='totals-head'><td>Balance Amount</td><td class='right'>₹ " . number_format($balance_amount, 2) . "</td></tr>
                    <tr><td class='total-final'>Grand Total</td><td class='right total-final'>₹ " . number_format($grand_total, 2) . "</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class='sign-block'>
        <b>For " . e($store_name) . "</b>
    </div>

    <div class='payment-footer'>
        <table class='payment-table'>
            <tr>
                <td class='payment-left'>
                    <table class='qr-wrap'>
                        <tr>
                            <td class='qr-cell'>" . ($qrBase64 !== '' ? "<img src='{$qrBase64}' class='qr-img'>" : "") . "</td>
                            <td class='bank-cell'>
                                <div class='bank-title'>Payment Details</div>
                                <div class='bank-line'><b>Account Holder Name:</b> " . e($accountHolder) . "</div>
                                <div class='bank-line'><b>Account Number:</b> " . e($accountNumber) . "</div>
                                <div class='bank-line'><b>Bank Name:</b> " . e($bankName) . "</div>
                                <div class='bank-line'><b>IFSC Code:</b> " . e($ifscCode) . "</div>
                                <div class='bank-line'><b>GPay Number:</b> " . e($gpayNumber) . "</div>
                                <div class='bank-line'><b>UPI ID:</b> " . e($upiId) . "</div>
                            </td>
                        </tr>
                    </table>
                </td>
                <td class='payment-right'></td>
            </tr>
        </table>
    </div>

    <div class='footer-fixed'>
        For any enquiries, contact " . e($store_name) . " | Phone: " . e($store_phone) . " | Email: " . e($store_email) . "
    </div>

    </body>
    </html>
    ";

    $pdf = new Dompdf();
    $pdf->setPaper('A4', 'portrait');
    $pdf->loadHtml($html);
    $pdf->render();
    $output = $pdf->output();

    $uploadDir = __DIR__ . '/../../uploads/invoices/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $safeInvoiceNo = preg_replace('/[^A-Za-z0-9\-_]/', '_', $invoice_no);
    $fileName = 'invoice_' . $safeInvoiceNo . '.pdf';
    file_put_contents($uploadDir . $fileName, $output);

    $relativePath = 'uploads/invoices/' . $fileName;

    if (salesTableHasPdfPath($pdo)) {
        $stmt = $pdo->prepare("
            UPDATE sales
            SET pdf_path = ?
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$relativePath, $sale_id]);
    }

    ob_end_clean();
    header("Content-Type: application/pdf");
    header("Content-Disposition: attachment; filename=\"" . $fileName . "\"");
    echo $output;
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fail(500, "Invoice generate failed", [
        "error" => $e->getMessage()
    ]);
}