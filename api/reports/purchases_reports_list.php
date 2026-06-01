<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"GET method only"], JSON_UNESCAPED_UNICODE);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

function clean($value){ return trim((string)$value); }
function fail($code, $message, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge(["success"=>false,"message"=>$message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

$authUser = require_role(['admin']);
if (!$authUser) fail(401, "Unauthorized");

$page = (int)($_GET['page'] ?? 1);
$limit = (int)($_GET['limit'] ?? 10);
$q = clean($_GET['q'] ?? '');
$store_id = (int)($_GET['store_id'] ?? 0);
$supplier_id = (int)($_GET['supplier_id'] ?? 0);
$payment_status = clean($_GET['payment_status'] ?? '');
$purchase_date_from = clean($_GET['purchase_date_from'] ?? '');
$purchase_date_to = clean($_GET['purchase_date_to'] ?? '');
$sort_by = clean($_GET['sort_by'] ?? 'purchase_date');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;
$offset = ($page - 1) * $limit;

$allowedSortBy = [
    'id' => 'p.id',
    'purchase_no' => 'p.purchase_no',
    'invoice_no' => 'p.invoice_no',
    'purchase_date' => 'p.purchase_date',
    'supplier_name' => 'sup.supplier_name',
    'store_name' => 'st.store_name',
    'total_amount' => 'p.total_amount',
    'gst' => 'p.gst',
    'payment_status' => 'p.payment_status',
    'created_at' => 'p.created_at'
];
if (!array_key_exists($sort_by, $allowedSortBy)) $sort_by = 'purchase_date';
if (!in_array($sort_order, ['asc','desc'], true)) $sort_order = 'desc';
$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

$where = [];
$params = [];

if ($store_id > 0) {
    $where[] = "p.store_id = :store_id";
    $params[':store_id'] = $store_id;
}
if ($supplier_id > 0) {
    $where[] = "p.supplier_id = :supplier_id";
    $params[':supplier_id'] = $supplier_id;
}
if ($payment_status !== '') {
    $where[] = "p.payment_status = :payment_status";
    $params[':payment_status'] = $payment_status;
}
if ($purchase_date_from !== '') {
    $where[] = "p.purchase_date >= :purchase_date_from";
    $params[':purchase_date_from'] = $purchase_date_from;
}
if ($purchase_date_to !== '') {
    $where[] = "p.purchase_date <= :purchase_date_to";
    $params[':purchase_date_to'] = $purchase_date_to;
}
if ($q !== '') {
    $where[] = "(
        p.purchase_no LIKE :q_purchase_no OR
        p.invoice_no LIKE :q_invoice_no OR
        sup.supplier_name LIKE :q_supplier_name OR
        st.store_name LIKE :q_store_name OR
        CAST(p.total_amount AS CHAR) LIKE :q_total_amount OR
        CAST(p.gst AS CHAR) LIKE :q_gst
    )";
    $qValue = "%{$q}%";
    $params[':q_purchase_no'] = $qValue;
    $params[':q_invoice_no'] = $qValue;
    $params[':q_supplier_name'] = $qValue;
    $params[':q_store_name'] = $qValue;
    $params[':q_total_amount'] = $qValue;
    $params[':q_gst'] = $qValue;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

try {
    $summarySql = "
        SELECT
            COUNT(*) AS total_purchases,
            COALESCE(SUM(p.total_amount),0) AS total_purchase_amount,
            COALESCE(SUM(p.gst),0) AS total_gst_amount,
            COALESCE(SUM(CASE WHEN p.payment_status='paid' THEN 1 ELSE 0 END),0) AS paid_count,
            COALESCE(SUM(CASE WHEN p.payment_status='unpaid' THEN 1 ELSE 0 END),0) AS unpaid_count,
            COALESCE(SUM(CASE WHEN p.payment_status='partial' THEN 1 ELSE 0 END),0) AS partial_count
        FROM purchases p
        LEFT JOIN suppliers sup ON sup.id = p.supplier_id
        LEFT JOIN stores st ON st.id = p.store_id
        $whereSql
    ";
    $stmt = $pdo->prepare($summarySql);
    foreach ($params as $key => $value) $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $stmt->execute();
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);

    $countSql = "
        SELECT COUNT(*) FROM purchases p
        LEFT JOIN suppliers sup ON sup.id = p.supplier_id
        LEFT JOIN stores st ON st.id = p.store_id
        $whereSql
    ";
    $stmt = $pdo->prepare($countSql);
    foreach ($params as $key => $value) $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

    $sql = "
        SELECT
            p.id,
            p.purchase_no,
            p.supplier_id,
            sup.supplier_name,
            p.store_id,
            st.store_name,
            p.invoice_no,
            p.purchase_date,
            p.total_amount,
            p.gst,
            p.payment_status,
            p.created_by,
            p.created_at
        FROM purchases p
        LEFT JOIN suppliers sup ON sup.id = p.supplier_id
        LEFT JOIN stores st ON st.id = p.store_id
        $whereSql
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Purchase report fetched successfully",
        "summary" => $summary,
        "filters" => [
            "q" => $q !== '' ? $q : null,
            "store_id" => $store_id > 0 ? $store_id : null,
            "supplier_id" => $supplier_id > 0 ? $supplier_id : null,
            "payment_status" => $payment_status !== '' ? $payment_status : null,
            "purchase_date_from" => $purchase_date_from !== '' ? $purchase_date_from : null,
            "purchase_date_to" => $purchase_date_to !== '' ? $purchase_date_to : null,
            "sort_by" => $sort_by,
            "sort_order" => $sort_order
        ],
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total" => $total,
            "total_pages" => $total > 0 ? (int)ceil($total / $limit) : 0
        ],
        "data" => $rows
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    fail(500, "Failed to fetch purchase report", ["error" => $e->getMessage()]);
}