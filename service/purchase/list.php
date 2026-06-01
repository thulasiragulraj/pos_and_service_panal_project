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

require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function clean($v){
    return trim((string)$v);
}

function fail($code,$msg){
    http_response_code($code);
    echo json_encode([
        "success"=>false,
        "message"=>$msg
    ]);
    exit;
}

/* =========================
   AUTH
========================= */
 $authUser = require_role(['admin']);
if(!$authUser){
    fail(401,"Unauthorized");
}

/* =========================
   INPUT
========================= */
 $q = clean($_GET['q'] ?? '');
 $payment_status = clean($_GET['payment_status'] ?? '');
 $from_date = clean($_GET['from_date'] ?? '');
 $to_date = clean($_GET['to_date'] ?? '');
 $page = (int)($_GET['page'] ?? 1);
 $limit = (int)($_GET['limit'] ?? 10);

if($page <= 0) $page = 1;
if($limit <= 0 || $limit > 100) $limit = 10;

 $offset = ($page - 1) * $limit;

/* =========================
   BUILD QUERY
========================= */
 $where = [];
 $params = [];

if($q !== ''){
    $where[] = "(sp.purchase_no LIKE ? OR sup.supplier_name LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

if($payment_status !== ''){
    if(!in_array($payment_status, ['paid','partial','unpaid'])){
        fail(422,"Invalid payment_status");
    }
    $where[] = "sp.payment_status = ?";
    $params[] = $payment_status;
}

if($from_date !== ''){
    $where[] = "DATE(sp.purchase_date) >= ?";
    $params[] = $from_date;
}

if($to_date !== ''){
    $where[] = "DATE(sp.purchase_date) <= ?";
    $params[] = $to_date;
}

 $whereSql = '';
if(count($where) > 0){
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   FETCH
========================= */
try {

 $countSql = "
    SELECT COUNT(*) 
    FROM service_purchases sp
    LEFT JOIN suppliers sup ON sup.id = sp.supplier_id
    $whereSql
";
 $stmt = $pdo->prepare($countSql);
 $stmt->execute($params);
 $total = $stmt->fetchColumn();

 $sql = "
    SELECT 
        sp.id,
        sp.purchase_no,
        sp.purchase_date,
        sp.supplier_id,
        sup.supplier_name,
        sp.total_amount,
        sp.paid_amount,
        sp.balance_amount,
        sp.payment_status
    FROM service_purchases sp
    LEFT JOIN suppliers sup ON sup.id = sp.supplier_id
    $whereSql
    ORDER BY sp.id DESC
    LIMIT $limit OFFSET $offset
";

 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach($data as &$row){
    if((float)$row['balance_amount'] <= 0){
        $row['balance_amount'] = 0;
        $row['payment_status'] = 'paid';
    }
}

echo json_encode([
    "success"=>true,
    "message"=>"Service purchase list fetched",
    "pagination"=>[
        "total"=>(int)$total,
        "page"=>$page,
        "limit"=>$limit,
        "total_pages"=>ceil($total / $limit)
    ],
    "data"=>$data
]);

} catch (PDOException $e) {
    fail(500, "Query failed: " . $e->getMessage());
}