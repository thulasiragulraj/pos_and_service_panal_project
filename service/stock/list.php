<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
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
 $authUser = require_role(['admin','manager','technician']);

 $role = $authUser['role'];
 $my_store_id = (int)$authUser['store_id'];

/* =========================
   INPUTS
========================= */
 $page = (int)($_GET['page'] ?? 1);
 $limit = (int)($_GET['limit'] ?? 10);
 $q = clean($_GET['q'] ?? '');
 $product_id = (int)($_GET['product_id'] ?? 0);
 $stock_status = clean($_GET['stock_status'] ?? '');
 $store_id = (int)($_GET['store_id'] ?? 0);
 $sort_by = clean($_GET['sort_by'] ?? 'id');
 $sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* pagination */
if($page < 1) $page = 1;
if($limit < 1) $limit = 10;
if($limit > 100) $limit = 100;

 $offset = ($page - 1) * $limit;

/* sorting */
 $allowedSort = [
    'id' => 's.id',
    'product_id' => 's.product_id',
    'supplier_id' => 's.supplier_id',
    'store_id' => 's.store_id',
    'imei_no' => 's.imei_no',
    'serial_no' => 's.serial_no',
    'barcode' => 's.barcode',
    'quantity' => 's.quantity',
    'purchase_price' => 's.purchase_price',
    'sale_price' => 's.sale_price',
    'gst' => 's.gst',
    'stock_status' => 's.stock_status',
    'added_on' => 's.added_on',
    'created_at' => 's.created_at',
    'product_name' => 'p.product_name'
];

if(!isset($allowedSort[$sort_by])){
    $sort_by = 'id';
}

if(!in_array($sort_order,['asc','desc'])){
    $sort_order = 'desc';
}

 $orderBy = $allowedSort[$sort_by].' '.strtoupper($sort_order);

/* =========================
   WHERE CONDITIONS
========================= */
 $where = [];
 $params = [];

/* role-based */
if(in_array($role,['manager','sales'])){
    $where[] = "s.store_id = :my_store_id";
    $params[':my_store_id'] = $my_store_id;
}

/* admin filter */
if($role === 'admin' && $store_id > 0){
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}


/* ✅ MODAL STRICT FILTER: Used by AddPartsModal to force correct store */
 $strict_store = (int)($_GET['strict_store_id'] ?? 0);
if($strict_store > 0){
    $where[] = "s.store_id = :strict_store_id";
    $params[':strict_store_id'] = $strict_store;
}

/* filters */
if($product_id > 0){
    $where[] = "s.product_id = :product_id";
    $params[':product_id'] = $product_id;
}

if($stock_status !== ''){
    $where[] = "s.stock_status = :stock_status";
    $params[':stock_status'] = $stock_status;
}

/* =========================
   SEARCH (FIXED: Unique Params)
========================= */
 $search_by = strtolower(clean($_GET['search_by'] ?? 'all'));

 $allowedSearchBy = [
    'all' => "global",
    'id' => "CAST(s.id AS CHAR)",
    'purchase_price' => "s.purchase_price",
    'sale_price' => "s.sale_price",
    'product' => "p.product_name",
    'identifiers' => "identifiers"
];

if(!isset($allowedSearchBy[$search_by])){
    $search_by = 'all';
}

if ($q !== ''){
    $searchVal = "%$q%";
    
    if($search_by === 'global'){
        $where[] = "(
            s.imei_no LIKE :q1
            OR s.serial_no LIKE :q2
            OR s.barcode LIKE :q3
            OR p.product_name LIKE :q4
            OR CAST(s.id AS CHAR) LIKE :q5
            OR CAST(s.product_id AS CHAR) LIKE :q6
        )";
        $params[':q1'] = $searchVal;
        $params[':q2'] = $searchVal;
        $params[':q3'] = $searchVal;
        $params[':q4'] = $searchVal;
        $params[':q5'] = $searchVal;
        $params[':q6'] = $searchVal;
        
    } else if($search_by === 'identifiers'){
        $where[] = "(s.imei_no LIKE :q1 OR s.serial_no LIKE :q2 OR s.barcode LIKE :q3)";
        $params[':q1'] = $searchVal;
        $params[':q2'] = $searchVal;
        $params[':q3'] = $searchVal;
        
    } else {
        $where[] = $allowedSearchBy[$search_by] . " LIKE :q1";
        $params[':q1'] = $searchVal;
    }
}

/* build where */
 $whereSql = "";
if(!empty($where)){
    $whereSql = "WHERE ".implode(" AND ",$where);
}

/* =========================
   TOTAL COUNT
========================= */
try{
    $countSql = "
        SELECT COUNT(*) 
        FROM service_stock s
        LEFT JOIN service_products p ON p.id = s.product_id
        $whereSql
    ";

    $stmt = $pdo->prepare($countSql);

    foreach($params as $k=>$v){
        $stmt->bindValue($k,$v);
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

}catch(PDOException $e){
    fail(500,"Count failed",["error"=>$e->getMessage()]);
}

/* =========================
   FETCH DATA
========================= */
try{
    $sql = "
        SELECT
            s.id,
            s.product_id,
            p.product_name,
            s.supplier_id,
            s.store_id,
            s.imei_no,
            s.serial_no,
            s.barcode,
            s.quantity,
            s.purchase_price,
            s.sale_price,
            s.gst,
            s.stock_status,
            s.added_on,
            s.created_at
        FROM service_stock s
        LEFT JOIN service_products p ON p.id = s.product_id
        $whereSql
        ORDER BY $orderBy
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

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

 $totalPages = $total > 0 ? ceil($total/$limit) : 0;

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Service stock list fetched",
    "user"=>[
        "id"=>$authUser['id'],
        "role"=>$role,
        "store_id"=>$my_store_id
    ],
    "filters"=>[
        "q"=>$q ?: null,
        "product_id"=>$product_id ?: null,
        "stock_status"=>$stock_status ?: null,
        "store_id"=>$role==='admin' ? ($store_id ?: null) : null,
        "sort_by"=>$sort_by,
        "sort_order"=>$sort_order
    ],
    "pagination"=>[
        "page"=>$page,
        "limit"=>$limit,
        "total"=>$total,
        "total_pages"=>$totalPages
    ],
    "data"=>$rows
]);