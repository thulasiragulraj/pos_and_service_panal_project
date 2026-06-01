<?php
/* ================= HEADERS ================= */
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
    echo json_encode(["success"=>false,"message"=>"GET only"]);
    exit;
}

/* ================= REQUIRE ================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* ================= AUTH ================= */
 $user = require_role(['admin','manager','sales']);
 $user_id = $user['id'];
 $user_role = $user['role'];
 $user_store_id = $user['store_id'];

/* ================= INPUT ================= */
 $page  = max(1, (int)($_GET['page'] ?? 1));
 $limit = min(100, max(1, (int)($_GET['limit'] ?? 10)));
 $offset = ($page-1)*$limit;

 $q = trim($_GET['q'] ?? '');
 $status = strtolower(trim($_GET['status'] ?? ''));
 $payment_mode = strtolower(trim($_GET['payment_mode'] ?? ''));
 $customer_id = (int)($_GET['customer_id'] ?? 0);
 $store_id = (int)($_GET['store_id'] ?? 0);

 $date_from = $_GET['sale_date_from'] ?? '';
 $date_to   = $_GET['sale_date_to'] ?? '';

/* ================= WHERE ================= */
 $where = [];
 $params = [];

/* role restriction */
if ($user_role === 'sales') {
    $where[] = "s.sold_by = :uid";
    $params[':uid'] = $user_id;
}
if ($user_role === 'manager') {
    $where[] = "s.store_id = :sid";
    $params[':sid'] = $user_store_id;
}

/* admin filter */
if ($user_role === 'admin' && $store_id > 0) {
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

/* filters */
if ($customer_id > 0) {
    $where[] = "s.customer_id = :customer_id";
    $params[':customer_id'] = $customer_id;
}

if ($payment_mode) {
    $where[] = "s.payment_mode = :pm";
    $params[':pm'] = $payment_mode;
}

if ($status) {
    $where[] = "s.status = :st";
    $params[':st'] = $status;
}

if ($date_from) {
    $where[] = "s.sale_date >= :df";
    $params[':df'] = $date_from;
}

if ($date_to) {
    $where[] = "s.sale_date <= :dt";
    $params[':dt'] = $date_to;
}

/* ✅ FIXED: search with unique parameter names */
if ($q) {
    $where[] = "(
        s.sale_no LIKE :q1 OR
        s.invoice_no LIKE :q2 OR
        c.customer_name LIKE :q3 OR
        st.store_name LIKE :q4 OR
        u.name LIKE :q5
    )";
    $searchTerm = "%$q%";
    $params[':q1'] = $searchTerm;
    $params[':q2'] = $searchTerm;
    $params[':q3'] = $searchTerm;
    $params[':q4'] = $searchTerm;
    $params[':q5'] = $searchTerm;
}

 $whereSql = $where ? "WHERE ".implode(" AND ",$where) : "";

/* ================= TOTAL ================= */
 $stmt = $pdo->prepare("
    SELECT COUNT(*) FROM sales s
    LEFT JOIN customers c ON c.id=s.customer_id
    LEFT JOIN stores st ON st.id=s.store_id
    LEFT JOIN users u ON u.id=s.sold_by
    $whereSql
");
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
 $stmt->execute();
 $total = $stmt->fetchColumn();

/* ================= SALES ================= */
 $stmt = $pdo->prepare("
    SELECT
        s.id,
        s.sale_no,
        s.invoice_no,
        s.customer_id,
        c.customer_name,
        s.store_id,
        st.store_name,
        s.sold_by,
        u.name as sold_by_name,
        s.sale_date,
        s.payment_mode,
        s.subtotal,
        s.discount,
        s.discount_type,
        s.tax_amount,
        s.total_amount,
        s.paid_amount,
        s.balance_amount,
        s.status,
        s.created_at
    FROM sales s
    LEFT JOIN customers c ON c.id=s.customer_id
    LEFT JOIN stores st ON st.id=s.store_id
    LEFT JOIN users u ON u.id=s.sold_by
    $whereSql
    ORDER BY s.id DESC
    LIMIT $limit OFFSET $offset
");

foreach ($params as $k=>$v) {
    $stmt->bindValue($k,$v);
}
 $stmt->execute();
 $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ================= ITEMS ================= */
 $ids = array_column($sales,'id');

 $itemsMap = [];
if ($ids) {
    $safeIds = implode(',', array_map('intval', $ids));

    $stmt = $pdo->prepare("
        SELECT si.*, pm.model_name
        FROM sale_items si
        LEFT JOIN product_models pm ON pm.id=si.product_model_id
        WHERE si.sale_id IN ($safeIds)
    ");
    $stmt->execute();

    while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
        $itemsMap[$row['sale_id']][] = $row;
    }
}

/* ================= MERGE ================= */
foreach ($sales as &$s){
    $sid = $s['id'];

    if ($s['discount_type'] === 'percentage') {
        $s['discount_display'] = $s['discount']."%";
    } else {
        $s['discount_display'] = "₹".$s['discount'];
    }

    $s['items'] = $itemsMap[$sid] ?? [];
    $s['items_count'] = count($s['items']);
}
unset($s);

/* ================= RESPONSE ================= */
echo json_encode([
    "success"=>true,
    "pagination"=>[
        "page"=>$page,
        "limit"=>$limit,
        "total"=>$total,
        "total_pages"=>ceil($total/$limit)
    ],
    "data"=>$sales
]);