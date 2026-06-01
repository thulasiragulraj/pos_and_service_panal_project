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
    echo json_encode(["success" => false, "message" => "GET method only"]);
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
 $authUser = require_role(['admin','manager','sales','technician']);

 $user_id = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT (QUERY PARAMS)
========================= */
 $q            = trim($_GET['q'] ?? '');
 $search_by    = strtolower(trim($_GET['search_by'] ?? 'all'));
 $status       = $_GET['status'] ?? '';
 $brand_id     = (int)($_GET['brand_id'] ?? 0);
 $model_id     = (int)($_GET['model_id'] ?? 0);
 $category_id  = (int)($_GET['category_id'] ?? 0);
 $store_id     = (int)($_GET['store_id'] ?? 0);
 $assigned_to  = (int)($_GET['assigned_to'] ?? 0);
 $from_date    = $_GET['from_date'] ?? '';
 $to_date      = $_GET['to_date'] ?? '';

// ✅ ADDED: job_id filter (Used by JobDetail.jsx to get 1 job)
 $job_id       = (int)($_GET['job_id'] ?? 0);

// ✅ FIXED LIMIT LOGIC: 
// Defaults to 20 for reports. Accepts any number for dropdowns (e.g., 200, 500).
 $page   = max(1, (int)($_GET['page'] ?? 1));
 $limit  = (int)($_GET['limit'] ?? 20); 
 $offset = ($page - 1) * $limit;

/* =========================
   BASE QUERY
========================= */
 $where  = [];
 $params = [];

/* =========================
   ROLE BASED FILTER
========================= */
if($user_role === 'manager' || $user_role === 'sales'){
    $where[] = "j.store_id = :my_store";
    $params[':my_store'] = $user_store_id;
}

if($user_role === 'technician'){
    $where[] = "j.assigned_to = :my_id";
    $params[':my_id'] = $user_id;
}

/* =========================
   FILTERS
========================= */
if($status !== ''){
    $where[] = "j.status = :status";
    $params[':status'] = $status;
}

// ✅ ADDED: Single Job ID filter
if($job_id > 0){
    $where[] = "j.id = :job_id";
    $params[':job_id'] = $job_id;
}

if($brand_id > 0){
    $where[] = "j.brand_id = :brand_id";
    $params[':brand_id'] = $brand_id;
}

if($model_id > 0){
    $where[] = "j.model_id = :model_id";
    $params[':model_id'] = $model_id;
}

if($category_id > 0){
    $where[] = "j.category_id = :category_id";
    $params[':category_id'] = $category_id;
}

if($store_id > 0 && $user_role === 'admin'){
    $where[] = "j.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

if($assigned_to > 0){
    $where[] = "j.assigned_to = :assigned_to";
    $params[':assigned_to'] = $assigned_to;
}

if($from_date !== ''){
    $where[] = "DATE(j.created_at) >= :from_date";
    $params[':from_date'] = $from_date;
}

if($to_date !== ''){
    $where[] = "DATE(j.created_at) <= :to_date";
    $params[':to_date'] = $to_date;
}

/* =========================
   SEARCH (WITH SEARCH_BY)
========================= */
if($q !== ''){
    $searchVal = "%$q%";
    
    $allowedSearchBy = [
        'all' => "global",
        'job_no' => "j.job_no",
        'customer_name' => "j.customer_name",
        'phone' => "j.phone",
        'imei_no' => "j.imei_no",
        'problem_description' => "j.problem_description"
    ];

    if(isset($allowedSearchBy[$search_by])){
        if($search_by === 'all'){
            $where[] = "(
                j.job_no LIKE :q1
                OR j.customer_name LIKE :q2
                OR j.phone LIKE :q3
                OR j.imei_no LIKE :q4
                OR j.problem_description LIKE :q5
            )";
            $params[':q1'] = $searchVal;
            $params[':q2'] = $searchVal;
            $params[':q3'] = $searchVal;
            $params[':q4'] = $searchVal;
            $params[':q5'] = $searchVal;
        } else {
            $where[] = $allowedSearchBy[$search_by] . " LIKE :q1";
            $params[':q1'] = $searchVal;
        }
    }
}

/* =========================
   FINAL WHERE
========================= */
 $whereSQL = count($where) ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   TOTAL COUNT
========================= */
 $stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM service_jobs j
    $whereSQL
");
 $stmt->execute($params);
 $total = (int)$stmt->fetchColumn();

/* =========================
   FETCH DATA
========================= */
 $stmt = $pdo->prepare("
    SELECT 
        j.*,
        b.brand_name,
        m.model_name,
        c.category_name,
        u.name AS technician_name,
        s.store_name
    FROM service_jobs j
    LEFT JOIN brands b ON b.id = j.brand_id
    LEFT JOIN service_models m ON m.id = j.model_id
    LEFT JOIN service_categories c ON c.id = j.category_id
    LEFT JOIN users u ON u.id = j.assigned_to
    LEFT JOIN stores s ON s.id = j.store_id
    $whereSQL
    ORDER BY j.id DESC
    LIMIT $limit OFFSET $offset
");

 $stmt->execute($params);
 $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Service jobs fetched successfully",
    "pagination" => [
        "total" => $total,
        "page" => $page,
        "limit" => $limit,
        "total_pages" => $limit > 0 ? ceil($total / $limit) : 1
    ],
    "filters" => [
        "q" => $q,
        "search_by" => $search_by,
        "status" => $status,
        "brand_id" => $brand_id,
        "model_id" => $model_id,
        "category_id" => $category_id,
        "store_id" => $store_id,
        "assigned_to" => $assigned_to,
        "job_id" => $job_id
    ],
    "data" => $data
]);