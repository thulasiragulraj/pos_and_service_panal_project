<?php
/* =========================
   HEADERS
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
        "message"=>"GET method only"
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
   AUTH (all roles)
========================= */
$authUser = require_role(['admin','manager','technician','sales',]);

$user_id = (int)$authUser['id'];
$user_role = $authUser['role'];
$user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT (QUERY PARAMS)
========================= */
$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$job_id = (int)($_GET['job_id'] ?? 0);
$technician_id = (int)($_GET['technician_id'] ?? 0);

$date_from = $_GET['date_from'] ?? '';
$date_to   = $_GET['date_to'] ?? '';

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = max(1, min(100, (int)($_GET['limit'] ?? 10)));
$offset = ($page - 1) * $limit;

/* =========================
   BASE QUERY
========================= */
$where = [];
$params = [];

/* =========================
   ROLE BASED FILTER
========================= */
if($user_role === 'manager'){
    $where[] = "j.store_id = ?";
    $params[] = $user_store_id;
}

if($user_role === 'technician'){
    $where[] = "d.diagnosed_by = ?";
    $params[] = $user_id;
}

/* =========================
   SEARCH
========================= */
if($q !== ''){
    $where[] = "(
        j.customer_name LIKE ?
        OR j.job_no LIKE ?
        OR d.notes LIKE ?
    )";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

/* =========================
   FILTERS
========================= */
if($status !== ''){
    $where[] = "d.status = ?";
    $params[] = $status;
}

if($job_id > 0){
    $where[] = "d.service_job_id = ?";
    $params[] = $job_id;
}

if($technician_id > 0){
    $where[] = "d.diagnosed_by = ?";
    $params[] = $technician_id;
}

/* date filter */
if($date_from !== '' && $date_to !== ''){
    $where[] = "DATE(d.diagnosed_at) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
}

/* =========================
   FINAL WHERE
========================= */
$whereSQL = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   TOTAL COUNT
========================= */
$countStmt = $pdo->prepare("
SELECT COUNT(*)
FROM service_diagnosis d
LEFT JOIN service_jobs j ON j.id = d.service_job_id
$whereSQL
");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();

/* =========================
   DATA QUERY
========================= */
$stmt = $pdo->prepare("
SELECT 
    d.*,
    j.job_no,
    j.customer_name,
    j.phone,
    j.status AS job_status,
    u.name AS technician_name,
    s.store_name
FROM service_diagnosis d
LEFT JOIN service_jobs j ON j.id = d.service_job_id
LEFT JOIN users u ON u.id = d.diagnosed_by
LEFT JOIN stores s ON s.id = j.store_id
$whereSQL
ORDER BY d.id DESC
LIMIT $limit OFFSET $offset
");

$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "pagination"=>[
        "total" => (int)$total,
        "page" => $page,
        "limit" => $limit,
        "total_pages" => ceil($total / $limit)
    ],
    "filters"=>[
        "q"=>$q,
        "status"=>$status,
        "job_id"=>$job_id,
        "technician_id"=>$technician_id,
        "date_from"=>$date_from,
        "date_to"=>$date_to
    ],
    "data"=>$data
]);