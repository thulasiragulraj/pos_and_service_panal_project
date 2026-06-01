<?php
/* =========================
   CORS HEADERS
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
 $authUser = require_role(['admin','manager','sales']);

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

/* ROLE BASED STORE FILTER */
if($user_role !== 'admin'){
    $where[] = "s.store_id = ?";
    $params[] = $user_store_id;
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

/* SEARCH */
 $search_by = clean($data['search_by'] ?? 'all');

if($q !== ''){
    if($search_by === 'all'){
        /* ✅ FIXED: Changed 'i.' to 's.' */
        $where[] = "(CAST(p.amount AS CHAR) LIKE ? OR s.invoice_no LIKE ? OR s.customer_name LIKE ?)";
        $params[] = "%$q%";
        $params[] = "%$q%";
        $params[] = "%$q%";
    } elseif($search_by === 'invoice_no'){
        /* ✅ FIXED: Changed 'i.' to 's.' */
        $where[] = "(s.invoice_no LIKE ?)";
        $params[] = "%$q%";
    } elseif($search_by === 'customer_name'){
        /* ✅ FIXED: Changed 'i.' to 's.' */
        $where[] = "(s.customer_name LIKE ?)";
        $params[] = "%$q%";
    } elseif($search_by === 'amount'){
        $where[] = "(CAST(p.amount AS CHAR) LIKE ?)";
        $params[] = "%$q%";
    }
}

/* PAYMENT MODE FILTER */
 $payment_mode = clean($data['payment_mode'] ?? '');
if($payment_mode !== ''){
    $where[] = "p.payment_mode = ?";
    $params[] = $payment_mode;
}

 $where_sql = count($where) ? "WHERE ".implode(" AND ",$where) : "";
/* ✅ FIX: Removed i.customer_name, using s.invoice_no */
 $sql = "
SELECT 
    p.*,
    s.invoice_no
FROM sales_payments p
LEFT JOIN sales s ON s.id = p.invoice_id
 $where_sql
ORDER BY p.id DESC
LIMIT $limit OFFSET $offset
";

 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* COUNT */
/* ✅ FIXED: Removed sales_invoices here too */
 $count_sql = "
SELECT COUNT(*)
FROM sales_payments p
LEFT JOIN sales s ON s.id = p.invoice_id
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
    "total_pages" => ceil($total / $limit),
    "data"=>$result
]);