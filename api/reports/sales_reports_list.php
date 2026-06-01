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
$payment_mode = clean($_GET['payment_mode'] ?? '');
$status = clean($_GET['status'] ?? '');
$sale_date_from = clean($_GET['sale_date_from'] ?? '');
$sale_date_to = clean($_GET['sale_date_to'] ?? '');
$sort_by = clean($_GET['sort_by'] ?? 'sale_date');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;
$offset = ($page - 1) * $limit;

$allowedSortBy = [
    'id' => 's.id',
    'sale_no' => 's.sale_no',
    'invoice_no' => 's.invoice_no',
    'sale_date' => 's.sale_date',
    'store_name' => 'st.store_name',
    'customer_name' => 'c.customer_name',
    'total_amount' => 's.total_amount',
    'paid_amount' => 's.paid_amount',
    'balance_amount' => 's.balance_amount',
    'status' => 's.status',
    'payment_mode' => 's.payment_mode',
    'created_at' => 's.created_at'
];
if (!array_key_exists($sort_by, $allowedSortBy)) $sort_by = 'sale_date';
if (!in_array($sort_order, ['asc','desc'], true)) $sort_order = 'desc';
$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

$where = [];
$params = [];

if ($store_id > 0) {
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}
if ($payment_mode !== '') {
    $where[] = "s.payment_mode = :payment_mode";
    $params[':payment_mode'] = $payment_mode;
}
if ($status !== '') {
    $where[] = "s.status = :status";
    $params[':status'] = $status;
}
if ($sale_date_from !== '') {
    $where[] = "s.sale_date >= :sale_date_from";
    $params[':sale_date_from'] = $sale_date_from;
}
if ($sale_date_to !== '') {
    $where[] = "s.sale_date <= :sale_date_to";
    $params[':sale_date_to'] = $sale_date_to;
}
if ($q !== '') {
    $where[] = "(
        s.sale_no LIKE :q_sale_no OR
        s.invoice_no LIKE :q_invoice_no OR
        c.customer_name LIKE :q_customer_name OR
        st.store_name LIKE :q_store_name OR
        u.name LIKE :q_user_name OR
        CAST(s.total_amount AS CHAR) LIKE :q_total_amount OR
        EXISTS (
            SELECT 1
            FROM sale_items si
            LEFT JOIN product_models pm ON pm.id = si.product_model_id
            WHERE si.sale_id = s.id
              AND (
                    pm.model_name LIKE :q_model_name OR
                    si.barcode LIKE :q_barcode OR
                    si.imei_no LIKE :q_imei_no OR
                    si.serial_no LIKE :q_serial_no
              )
        )
    )";
    $qValue = "%{$q}%";
    $params[':q_sale_no'] = $qValue;
    $params[':q_invoice_no'] = $qValue;
    $params[':q_customer_name'] = $qValue;
    $params[':q_store_name'] = $qValue;
    $params[':q_user_name'] = $qValue;
    $params[':q_total_amount'] = $qValue;
    $params[':q_model_name'] = $qValue;
    $params[':q_barcode'] = $qValue;
    $params[':q_imei_no'] = $qValue;
    $params[':q_serial_no'] = $qValue;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

try {
    $summarySql = "
        SELECT
            COUNT(*) AS total_sales,
            COALESCE(SUM(s.total_amount),0) AS total_sales_amount,
            COALESCE(SUM(s.paid_amount),0) AS total_paid_amount,
            COALESCE(SUM(s.balance_amount),0) AS total_balance_amount,
            COALESCE(SUM(CASE WHEN s.status='completed' THEN 1 ELSE 0 END),0) AS completed_sales,
            COALESCE(SUM(CASE WHEN s.status='pending' THEN 1 ELSE 0 END),0) AS pending_sales,
            COALESCE(SUM(CASE WHEN s.status='cancelled' THEN 1 ELSE 0 END),0) AS cancelled_sales
        FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        LEFT JOIN stores st ON st.id = s.store_id
        LEFT JOIN users u ON u.id = s.sold_by
        $whereSql
    ";
    $stmt = $pdo->prepare($summarySql);
    foreach ($params as $key => $value) $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $stmt->execute();
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);

    $countSql = "
        SELECT COUNT(*) FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        LEFT JOIN stores st ON st.id = s.store_id
        LEFT JOIN users u ON u.id = s.sold_by
        $whereSql
    ";
    $stmt = $pdo->prepare($countSql);
    foreach ($params as $key => $value) $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

    $sql = "
        SELECT
            s.id,
            s.sale_no,
            s.invoice_no,
            s.customer_id,
            c.customer_name,
            s.store_id,
            st.store_name,
            s.sold_by,
            u.name AS sold_by_name,
            s.sale_date,
            s.payment_mode,
            s.subtotal,
            s.discount,
            s.tax_amount,
            s.total_amount,
            s.paid_amount,
            s.balance_amount,
            s.status,
            s.created_at
        FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        LEFT JOIN stores st ON st.id = s.store_id
        LEFT JOIN users u ON u.id = s.sold_by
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
        "message" => "Sales report fetched successfully",
        "summary" => $summary,
        "filters" => [
            "q" => $q !== '' ? $q : null,
            "store_id" => $store_id > 0 ? $store_id : null,
            "payment_mode" => $payment_mode !== '' ? $payment_mode : null,
            "status" => $status !== '' ? $status : null,
            "sale_date_from" => $sale_date_from !== '' ? $sale_date_from : null,
            "sale_date_to" => $sale_date_to !== '' ? $sale_date_to : null,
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
    fail(500, "Failed to fetch sales report", ["error" => $e->getMessage()]);
}