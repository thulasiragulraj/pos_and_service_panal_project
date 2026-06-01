<?php
/* =========================
   DYNAMIC CORS HEADERS
========================= */
 $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';

header("Access-Control-Allow-Origin: " . $origin);
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["success" => false, "message" => "POST only"]);
    exit;
}

/* =========================
   INCLUDES & SETUP
========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";
require "../../vendor/autoload.php";

use Dompdf\Dompdf;

/* =========================
   HELPER FUNCTIONS
========================= */
function fail($c, $m, $e = []) {
    http_response_code($c);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(array_merge(["success" => false, "message" => $m], $e));
    exit;
}

function e($v) {
    return htmlspecialchars((string)$v);
}

/* =========================
   AUTHENTICATION
========================= */
 $authUser = require_role(['admin', 'manager', 'technician', 'sales']);

 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
 $data = json_decode(file_get_contents("php://input"), true);
 $job_id = (int)($data['job_id'] ?? 0);

if ($job_id <= 0) fail(422, "job_id required");

/* =========================
   MAIN LOGIC
========================= */
try {

    $stmt = $pdo->prepare("
        SELECT j.*, s.store_name, s.phone, s.address, s.gstin
        FROM service_jobs j
        LEFT JOIN stores s ON s.id = j.store_id
        WHERE j.id = ?
    ");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$job) fail(404, "Job not found");

    if ($user_role !== 'admin' && $job['store_id'] != $user_store_id) {
        fail(403, "Access denied");
    }

    $stmt = $pdo->prepare("SELECT * FROM service_invoices WHERE service_job_id = ?");
    $stmt->execute([$job_id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) fail(404, "Invoice not found");

    $stmt = $pdo->prepare("SELECT * FROM service_diagnosis WHERE service_job_id = ? LIMIT 1");
    $stmt->execute([$job_id]);
    $diagnosis = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT spu.*, p.product_name
        FROM service_parts_used spu
        LEFT JOIN service_products p ON p.id = spu.product_id
        WHERE spu.service_job_id = ?
    ");
    $stmt->execute([$job_id]);
    $parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT * FROM service_payments WHERE invoice_id = ?");
    $stmt->execute([$invoice['id']]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       CALCULATIONS
    ========================= */
    $diagnosis_amount = (float)($diagnosis['final_cost'] ?? 0);

    $parts_total = 0;
    $gst_total = 0;

    foreach ($parts as $p) {
        $parts_total += (float)$p['total_with_gst'];
        $gst_total += (float)$p['gst_amount'];
    }

    $total = $diagnosis_amount + $parts_total;

    $paid = 0;
    foreach ($payments as $p) {
        $paid += (float)$p['amount'];
    }

    $balance = $total - $paid;

    /* =========================
       LOAD IMAGES
    ========================= */
    $logoBase64 = "";
    if (file_exists("../../assets/logo.png")) {
        $logoBase64 = "data:image/png;base64," . base64_encode(file_get_contents("../../assets/logo.png"));
    }

    $qrBase64 = "";
    if (file_exists("../../uploads/qr/qr.png")) {
        $qrBase64 = "data:image/png;base64," . base64_encode(file_get_contents("../../uploads/qr/qr.png"));
    }

    /* =========================
       HTML TEMPLATE
    ========================= */
    $html = "
    <style>
        body { font-family: DejaVu Sans; font-size: 12px; margin: 30px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 6px; }
        .no-border td { border: none; }
        .right { text-align: right; }
        .center { text-align: center; }
        .footer-payment {
            position: fixed;
            bottom: 60px;
            left: 30px;
            right: 30px;
        }
        .footer-payment table,
        .footer-payment td { border: none !important; }
        .footer-bottom {
            position: fixed;
            bottom: 10px;
            left: 30px;
            right: 30px;
            text-align: center;
            border-top: 1px solid #000;
            padding-top: 5px;
        }
    </style>

    <table class='no-border'>
        <tr>
            <td width='50%'>
                " . ($logoBase64 ? "<img src='$logoBase64' width='120'>" : "<b>{$job['store_name']}</b>") . "
            </td>
            <td class='right'>
                <b>TAX INVOICE</b><br>
                Invoice No: {$invoice['invoice_no']}<br>
                Date: " . date('d/m/Y') . "<br>
                Status: " . e($job['status']) . "
            </td>
        </tr>
    </table>
    <br>
    <table class='no-border'>
        <tr>
            <td>
                <b>Billed By</b><br>
                " . e($job['store_name']) . "<br>
                GST: " . e($job['gstin']) . "<br>
                " . e($job['address']) . "<br>
                Mob: " . e($job['phone']) . "
            </td>
            <td>
                <b>Billed To</b><br>
                " . e($job['customer_name']) . "<br>
                Mob: " . e($job['phone']) . "
            </td>
        </tr>
    </table>
    <br>
    <table>
        <tr>
            <th>SL</th>
            <th>Item</th>
            <th>Qty</th>
            <th>Rate</th>
            <th>GST</th>
            <th>Total</th>
        </tr>";

    $i = 1;
    foreach ($parts as $p) {
        $html .= "
        <tr>
            <td>$i</td>
            <td>" . e($p['product_name']) . "</td>
            <td>1</td>
            <td>" . number_format((float)$p['price'], 2) . "</td>
            <td>{$p['gst_percent']}%</td>
            <td>" . number_format((float)$p['total_with_gst'], 2) . "</td>
        </tr>";
        $i++;
    }

    $html .= "
    </table>
    <br>
    <table width='40%' align='right'>
        <tr><td>Parts Total</td><td class='right'>₹ " . number_format($parts_total, 2) . "</td></tr>
        <tr><td>Diagnosis</td><td class='right'>₹ " . number_format($diagnosis_amount, 2) . "</td></tr>
        <tr><td>GST</td><td class='right'>₹ " . number_format($gst_total, 2) . "</td></tr>
        <tr><td>Paid</td><td class='right'>₹ " . number_format($paid, 2) . "</td></tr>
        <tr><td>Balance</td><td class='right'>₹ " . number_format($balance, 2) . "</td></tr>
        <tr><td><b>Grand Total</b></td><td class='right'><b>₹ " . number_format($total, 2) . "</b></td></tr>
    </table>

    <div class='footer-payment'>
        <table>
            <tr>
                <td width='30%'>
                    " . ($qrBase64 ? "<img src='$qrBase64' width='90'>" : "") . "
                </td>
                <td>
                    <b>Bank Details</b><br>
                    Account Name: Lena Mobiles<br>
                    Bank: Indian Bank<br>
                    IFSC: XXXX0001<br>
                    UPI: example@upi
                </td>
            </tr>
        </table>
    </div>
    <div class='footer-bottom'>
        For enquiries contact " . e($job['store_name']) . "
    </div>";

    /* =========================
       GENERATE PDF
    ========================= */
    $pdf = new Dompdf();
    $pdf->loadHtml($html);
    $pdf->setPaper('A4');
    $pdf->render();
    $output = $pdf->output();

    /* =========================
       SAVE TO SERVER
    ========================= */
    $dir = "../../uploads/service_invoices/";
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $file = "service_invoice_" . $invoice['invoice_no'] . ".pdf";
    file_put_contents($dir . $file, $output);

    /* =========================
       OUTPUT PDF
    ========================= */
    header_remove("Content-Type");
    header_remove("Access-Control-Allow-Origin");
    header_remove("Access-Control-Allow-Credentials");
    header_remove("Access-Control-Allow-Methods");
    header_remove("Access-Control-Allow-Headers");

    header("Access-Control-Allow-Origin: " . $origin);
    header("Access-Control-Allow-Credentials: true");
    header("Content-Type: application/pdf");
    header("Content-Disposition: attachment; filename=\"$file\"");
    header("Content-Length: " . strlen($output));
    header("Cache-Control: no-cache, must-revalidate");

    echo $output;
    exit;

} catch (Exception $e) {
    fail(500, "Generate failed", ["error" => $e->getMessage()]);
}