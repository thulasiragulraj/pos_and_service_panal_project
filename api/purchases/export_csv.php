<?php
/* =========================
   HEADERS
========================= */
header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=purchases_" . date("Y-m-d_His") . ".csv");
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
if ($_SERVER['REQUEST_METHOD'] !== 'GET') exit;

require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   AUTH (ADMIN ONLY)
========================= */
 $authUser = require_role(['admin']);
if (!$authUser) {
    http_response_code(401);
    echo "Error: Unauthorized";
    exit;
}

/* =========================
   INPUT PARAMS
========================= */
 $q = $_GET['q'] ?? '';
 $supplier_id = (int)($_GET['supplier_id'] ?? 0);
 $store_id = (int)($_GET['store_id'] ?? 0);
 $payment_status = $_GET['payment_status'] ?? '';
 $date_from = $_GET['purchase_date_from'] ?? '';
 $date_to = $_GET['purchase_date_to'] ?? '';

/* =========================
   BUILD QUERY
========================= */
 $where = ["1=1"];
 $params = [];

if ($q !== '') {
    $where[] = "(p.invoice_no LIKE ? OR s.name LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

if ($supplier_id > 0) {
    $where[] = "p.supplier_id = ?";
    $params[] = $supplier_id;
}

if ($store_id > 0) {
    $where[] = "p.store_id = ?";
    $params[] = $store_id;
}

if ($payment_status !== '' && in_array($payment_status, ['paid', 'unpaid', 'partial'])) {
    $where[] = "p.payment_status = ?";
    $params[] = $payment_status;
}

if ($date_from !== '') {
    $where[] = "p.purchase_date >= ?";
    $params[] = $date_from;
}

if ($date_to !== '') {
    $where[] = "p.purchase_date <= ?";
    $params[] = $date_to;
}

 $whereSQL = implode(" AND ", $where);

/* =========================
   FETCH DATA
========================= */
 $sql = "
    SELECT 
        p.id,
        p.invoice_no,
        s.name AS supplier_name,
        st.name AS store_name,
        p.purchase_date,
        p.total_amount,
        p.payment_status,
        COALESCE(pp.total_paid, 0) AS paid_amount,
        p.total_amount - COALESCE(pp.total_paid, 0) AS balance_amount,
        p.created_at
    FROM purchases p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    LEFT JOIN stores st ON p.store_id = st.id
    LEFT JOIN (
        SELECT purchase_id, SUM(amount) AS total_paid
        FROM purchase_payments
        GROUP BY purchase_id
    ) pp ON p.id = pp.purchase_id
    WHERE {$whereSQL}
    ORDER BY p.id DESC
    LIMIT 10000
";

 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   OUTPUT CSV
========================= */
 $output = fopen("php://output", "w");

// BOM for Excel UTF-8
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Headers
fputcsv($output, [
    "ID",
    "Invoice No",
    "Supplier",
    "Store",
    "Purchase Date",
    "Total Amount (₹)",
    "Paid Amount (₹)",
    "Balance (₹)",
    "Payment Status",
    "Created At"
]);

// Rows
foreach ($rows as $row) {
    fputcsv($output, [
        $row['id'],
        $row['invoice_no'] ?? '',
        $row['supplier_name'] ?? '',
        $row['store_name'] ?? '',
        $row['purchase_date'] ?? '',
        round((float)$row['total_amount'], 2),
        round((float)$row['paid_amount'], 2),
        round((float)$row['balance_amount'], 2),
        strtoupper($row['payment_status'] ?? 'UNPAID'),
        $row['created_at'] ?? ''
    ]);
}

fclose($output);
exit;