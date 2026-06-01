<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success"=>false,
        "message"=>"GET only"
    ]);
    exit;
}

/* =========================
   REQUIRED FILES
========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* =========================
   AUTH
========================= */
$authUser = require_role(['admin','manager','technician','sales']);

$user_id   = (int)$authUser['id'];
$user_role = $authUser['role'];
$user_store_id = (int)$authUser['store_id'];

/* =========================
   FILTERS
========================= */
$q           = trim($_GET['q'] ?? '');
$job_id      = (int)($_GET['job_id'] ?? 0);
$product_id  = (int)($_GET['product_id'] ?? 0);
$from_date   = $_GET['from_date'] ?? '';
$to_date     = $_GET['to_date'] ?? '';
$page        = max(1, (int)($_GET['page'] ?? 1));
$limit       = max(1, (int)($_GET['limit'] ?? 20));
$offset      = ($page - 1) * $limit;

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

/* ROLE FILTER */
if($user_role === 'manager'){
    $where[] = "j.store_id = ?";
    $params[] = $user_store_id;
}

if($user_role === 'technician'){
    $where[] = "j.assigned_to = ?";
    $params[] = $user_id;
}

/* OTHER FILTERS */
if($job_id > 0){
    $where[] = "spu.service_job_id = ?";
    $params[] = $job_id;
}

if($product_id > 0){
    $where[] = "spu.product_id = ?";
    $params[] = $product_id;
}

if($from_date !== ''){
    $where[] = "DATE(j.created_at) >= ?";
    $params[] = $from_date;
}

if($to_date !== ''){
    $where[] = "DATE(j.created_at) <= ?";
    $params[] = $to_date;
}

/* SEARCH */
if($q !== ''){
    $where[] = "(
        j.job_no LIKE ?
        OR j.customer_name LIKE ?
        OR j.phone LIKE ?
        OR p.product_name LIKE ?
    )";

    $search = "%$q%";
    array_push($params, $search, $search, $search, $search);
}

$where_sql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

/* =========================
   MAIN DATA QUERY
========================= */
$sql = "
SELECT 
    spu.id,
    spu.service_job_id,
    spu.product_id,
    spu.qty,
    spu.price,
    spu.total,

    j.job_no,
    j.customer_name,
    j.phone,
    j.status AS job_status,

    p.product_name,
    u.name AS technician_name,
    s.store_name

FROM service_parts_used spu
LEFT JOIN service_jobs j ON j.id = spu.service_job_id
LEFT JOIN service_products p ON p.id = spu.product_id
LEFT JOIN users u ON u.id = j.assigned_to
LEFT JOIN stores s ON s.id = j.store_id

$where_sql

ORDER BY spu.id DESC
LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   COUNT
========================= */
$count_sql = "
SELECT COUNT(*) FROM (
    SELECT spu.id
    FROM service_parts_used spu
    LEFT JOIN service_jobs j ON j.id = spu.service_job_id
    LEFT JOIN service_products p ON p.id = spu.product_id
    $where_sql
) AS temp
";

$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total = $stmt->fetchColumn();

/* =========================
   🔥 TOTAL PARTS AMOUNT
========================= */
$total_sql = "
SELECT SUM(spu.total)
FROM service_parts_used spu
LEFT JOIN service_jobs j ON j.id = spu.service_job_id
LEFT JOIN service_products p ON p.id = spu.product_id
$where_sql
";

$stmt = $pdo->prepare($total_sql);
$stmt->execute($params);
$total_parts_amount = $stmt->fetchColumn() ?: 0;

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "page"=>$page,
    "limit"=>$limit,
    "total"=>$total,
    "total_parts_amount"=>$total_parts_amount, // ✅ NEW
    "data"=>$data
]);