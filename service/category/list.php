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
        "success" => false,
        "message" => "GET method only"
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
   HELPERS
========================= */
function clean($v){
    return trim((string)$v);
}

function fail($code,$msg,$extra=[]){
    http_response_code($code);
    echo json_encode(array_merge([
        "success"=>false,
        "message"=>$msg
    ],$extra));
    exit;
}

/* =========================
   AUTH
========================= */
$authUser = require_role(['admin','manager','sales',]);

/* =========================
   INPUTS
========================= */
$page = (int)($_GET['page'] ?? 1);
$limit = (int)($_GET['limit'] ?? 10);
$q = clean($_GET['q'] ?? '');
$status = isset($_GET['status']) ? (int)$_GET['status'] : null;
$created_by = isset($_GET['created_by']) ? (int)$_GET['created_by'] : null;
$date_from = clean($_GET['date_from'] ?? '');
$date_to = clean($_GET['date_to'] ?? '');
$sort_by = clean($_GET['sort_by'] ?? 'id');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   PAGINATION
========================= */
if($page < 1) $page = 1;
if($limit < 1) $limit = 10;
if($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* =========================
   SORT
========================= */
$allowedSort = [
    'id' => 'c.id',
    'category_name' => 'c.category_name',
    'status' => 'c.status',
    'created_at' => 'c.created_at',
    'updated_at' => 'c.updated_at'
];

if(!isset($allowedSort[$sort_by])){
    $sort_by = 'id';
}

if(!in_array($sort_order,['asc','desc'])){
    $sort_order = 'desc';
}

$orderBy = $allowedSort[$sort_by].' '.strtoupper($sort_order);

/* =========================
   WHERE
========================= */
$where = [];
$params = [];

/* status filter */
if($status !== null){
    $where[] = "c.status = :status";
    $params[':status'] = $status;
}

/* created_by */
if($created_by !== null){
    $where[] = "c.created_by = :created_by";
    $params[':created_by'] = $created_by;
}

/* date range */
if($date_from !== ''){
    $where[] = "DATE(c.created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}

if($date_to !== ''){
    $where[] = "DATE(c.created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}

/* search */
if($q !== ''){
    $where[] = "(
        c.category_name LIKE :q1
        OR c.description LIKE :q2
        OR CAST(c.id AS CHAR) LIKE :q3
    )";
    $params[':q1'] = "%$q%";
    $params[':q2'] = "%$q%";
    $params[':q3'] = "%$q%";
}

$whereSql = !empty($where) ? "WHERE ".implode(" AND ",$where) : "";

/* =========================
   COUNT
========================= */
try{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM service_categories c
        $whereSql
    ");

    foreach($params as $k=>$v){
        $stmt->bindValue($k,$v);
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

}catch(PDOException $e){
    fail(500,"Count failed",["error"=>$e->getMessage()]);
}

/* =========================
   FETCH
========================= */
try{
    $stmt = $pdo->prepare("
        SELECT
            c.id,
            c.category_name,
            c.description,
            c.status,
            c.created_by,
            c.created_at,
            c.updated_at
        FROM service_categories c
        $whereSql
        ORDER BY $orderBy
        LIMIT :limit OFFSET :offset
    ");

    foreach($params as $k=>$v){
        $stmt->bindValue($k,$v);
    }

    $stmt->bindValue(':limit',$limit,PDO::PARAM_INT);
    $stmt->bindValue(':offset',$offset,PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

}catch(PDOException $e){
    fail(500,"Fetch failed",["error"=>$e->getMessage()]);
}

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Service categories fetched successfully",
    "user"=>[
        "id"=>$authUser['id'],
        "role"=>$authUser['role']
    ],
    "filters"=>[
        "q"=>$q ?: null,
        "status"=>$status,
        "created_by"=>$created_by,
        "date_from"=>$date_from ?: null,
        "date_to"=>$date_to ?: null,
        "sort_by"=>$sort_by,
        "sort_order"=>$sort_order
    ],
    "pagination"=>[
        "page"=>$page,
        "limit"=>$limit,
        "total"=>$total,
        "total_pages"=>$total > 0 ? ceil($total/$limit) : 0
    ],
    "data"=>$rows
]);