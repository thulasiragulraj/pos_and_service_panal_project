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

/* ========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* ========================= */
function clean($v){ return trim((string)$v); }
function fail($c,$m){
    http_response_code($c);
    echo json_encode([
        "success"=>false,
        "message"=>$m
    ]);
    exit;
}

/* =========================
   AUTH (ALL ROLES)
========================= */
$authUser = require_role(['admin','manager','sales','technician']);

$user_id = (int)$authUser['id'];
$user_role = $authUser['role'];
$user_store_id = (int)$authUser['store_id'];

/* ========================= */
$data = json_decode(file_get_contents("php://input"), true);
if(!is_array($data)) $data = [];

/* =========================
   INPUTS
========================= */
$q              = clean($data['q'] ?? '');
$job_id         = (int)($data['job_id'] ?? 0);
$status         = clean($data['payment_status'] ?? '');
$from_date      = clean($data['from_date'] ?? '');
$to_date        = clean($data['to_date'] ?? '');
$min_amount     = (float)($data['min_amount'] ?? 0);
$max_amount     = (float)($data['max_amount'] ?? 0);

$page  = max(1, (int)($data['page'] ?? 1));
$limit = max(1, (int)($data['limit'] ?? 10));
$offset = ($page - 1) * $limit;

/* =========================
   BASE QUERY
========================= */
$where = [];
$params = [];

/* =========================
   ROLE FILTER
========================= */
if($user_role === 'manager' || $user_role === 'sales'){
    $where[] = "j.store_id = ?";
    $params[] = $user_store_id;
}

if($user_role === 'technician'){
    $where[] = "j.assigned_to = ?";
    $params[] = $user_id;
}

/* =========================
   FILTERS
========================= */
if($job_id > 0){
    $where[] = "i.service_job_id = ?";
    $params[] = $job_id;
}

if($status !== ''){
    $where[] = "i.payment_status = ?";
    $params[] = $status;
}

if($from_date !== ''){
    $where[] = "DATE(i.created_at) >= ?";
    $params[] = $from_date;
}

if($to_date !== ''){
    $where[] = "DATE(i.created_at) <= ?";
    $params[] = $to_date;
}

if($min_amount > 0){
    $where[] = "i.total_amount >= ?";
    $params[] = $min_amount;
}

if($max_amount > 0){
    $where[] = "i.total_amount <= ?";
    $params[] = $max_amount;
}

if($q !== ''){
    $where[] = "(i.invoice_no LIKE ? OR j.customer_name LIKE ? OR j.phone LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

/* ========================= */
$where_sql = count($where) ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   MAIN QUERY
========================= */
$sql = "
SELECT 
    i.*,
    j.job_no,
    j.customer_name,
    j.phone,
    u.name AS technician_name,
    s.store_name
FROM service_invoices i
LEFT JOIN service_jobs j ON j.id = i.service_job_id
LEFT JOIN users u ON u.id = j.assigned_to
LEFT JOIN stores s ON s.id = j.store_id
$where_sql
ORDER BY i.id DESC
LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data_result = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   COUNT QUERY
========================= */
$count_sql = "
SELECT COUNT(*) 
FROM service_invoices i
LEFT JOIN service_jobs j ON j.id = i.service_job_id
$where_sql
";

$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "page"=>$page,
    "limit"=>$limit,
    "total"=>$total,
    "data"=>$data_result
]);