<?php
/* =========================
   CORS HEADERS (REQUIRED FOR POST)
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* ========================= */
function clean($v){ return trim((string)$v); }

/* ========================= */
 $authUser = require_role(['admin','manager','sales','technician']);

 $user_id = $authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = $authUser['store_id'];

 $data = json_decode(file_get_contents("php://input"), true);
if(!is_array($data)) $data = [];

 $q = clean($data['q'] ?? '');
 $invoice_id = (int)($data['invoice_id'] ?? 0);
 $from_date = clean($data['from_date'] ?? '');
 $to_date = clean($data['to_date'] ?? '');

 $page = max(1,(int)($data['page'] ?? 1));
 $limit = max(1,(int)($data['limit'] ?? 10));
 $offset = ($page-1)*$limit;

/* ========================= */
 $where = [];
 $params = [];

/* ROLE */
if($user_role !== 'admin'){
    $where[] = "j.store_id = ?";
    $params[] = $user_store_id;
}

if($user_role === 'technician'){
    $where[] = "j.assigned_to = ?";
    $params[] = $user_id;
}

/* FILTERS */
if($invoice_id > 0){
    $where[] = "p.invoice_id = ?";
    $params[] = $invoice_id;
}

if($from_date !== ''){
    $where[] = "DATE(p.paid_on) >= ?";
    $params[] = $from_date;
}

if($to_date !== ''){
    $where[] = "DATE(p.paid_on) <= ?";
    $params[] = $to_date;
}
 $search_by = clean($data['search_by'] ?? 'all');

if($q !== ''){
    if($search_by === 'all'){
        // ✅ Changed p.payment_mode to p.amount
        $where[] = "(CAST(p.amount AS CHAR) LIKE ? OR i.invoice_no LIKE ? OR j.customer_name LIKE ?)";
        $params[] = "%$q%";
        $params[] = "%$q%";
        $params[] = "%$q%";
    } elseif($search_by === 'invoice_no'){
        $where[] = "(i.invoice_no LIKE ?)";
        $params[] = "%$q%";
    } elseif($search_by === 'customer_name'){
        $where[] = "(j.customer_name LIKE ?)";
        $params[] = "%$q%";
    } elseif($search_by === 'amount'){
        // ✅ Added amount search (CAST as CHAR allows LIKE to work on numbers)
        $where[] = "(CAST(p.amount AS CHAR) LIKE ?)";
        $params[] = "%$q%";
    }
}

/* ADD FILTER FOR PAYMENT MODE DROPDOWN */
 $payment_mode = clean($data['payment_mode'] ?? '');
if($payment_mode !== ''){
    $where[] = "p.payment_mode = ?";
    $params[] = $payment_mode;
}
 $where_sql = count($where) ? "WHERE ".implode(" AND ",$where) : "";

/* ========================= */
 $sql = "
SELECT 
    p.*,
    i.invoice_no,
    j.customer_name
FROM service_payments p
LEFT JOIN service_invoices i ON i.id = p.invoice_id
LEFT JOIN service_jobs j ON j.id = i.service_job_id
 $where_sql
ORDER BY p.id DESC
LIMIT $limit OFFSET $offset
";

 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* COUNT */
 $count_sql = "
SELECT COUNT(*)
FROM service_payments p
LEFT JOIN service_invoices i ON i.id = p.invoice_id
LEFT JOIN service_jobs j ON j.id = i.service_job_id
 $where_sql
";

 $stmt = $pdo->prepare($count_sql);
 $stmt->execute($params);
 $total = $stmt->fetchColumn();

/* ========================= */
echo json_encode([
    "success"=>true,
    "page"=>$page,
    "limit"=>$limit,
    "total"=>$total,
    "data"=>$result
]);