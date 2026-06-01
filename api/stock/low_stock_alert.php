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

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "GET method only"
    ], JSON_UNESCAPED_UNICODE);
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
function clean($value)
{
    return trim((string)$value);
}

function fail($code, $message, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   AUTH CHECK
========================= */
$authUser = require_role(['admin', 'manager']);

$role = $authUser['role'] ?? '';
$my_store_id = (int)($authUser['store_id'] ?? 0);

/* =========================
   INPUTS
========================= */
$page      = (int)($_GET['page'] ?? 1);
$limit     = (int)($_GET['limit'] ?? 10);
$q         = clean($_GET['q'] ?? '');
$store_id  = (int)($_GET['store_id'] ?? 0); // admin only
$threshold = (int)($_GET['threshold'] ?? 10);
$sort_by   = clean($_GET['sort_by'] ?? 'in_stock_quantity');
$sort_order= strtolower(clean($_GET['sort_order'] ?? 'asc'));

/* =========================
   VALIDATION
========================= */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;
if ($threshold < 1) $threshold = 10;

$offset = ($page - 1) * $limit;

/* =========================
   SORT VALIDATION
========================= */
$allowedSortBy = [
    'product_model_id'  => 's.product_model_id',
    'product_model_name'=> 'pm.model_name',
    'supplier_name'     => 'sup.supplier_name',
    'store_name'        => 'st.store_name',
    'gst'               => 'gst',
    'in_stock_quantity' => 'in_stock_quantity'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'in_stock_quantity';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'asc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

/* manager -> own store only */
if ($role === 'manager') {
    $where[] = "s.store_id = :my_store_id";
    $params[':my_store_id'] = $my_store_id;
}

/* admin -> optional store filter */
if ($role === 'admin' && $store_id > 0) {
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

/* q search */
if ($q !== '') {
    $where[] = "(
        CAST(s.product_model_id AS CHAR) LIKE :q_product_model_id
        OR pm.model_name LIKE :q_model_name
        OR sup.supplier_name LIKE :q_supplier_name
        OR st.store_name LIKE :q_store_name
        OR s.imei_no LIKE :q_imei
        OR s.serial_no LIKE :q_serial
        OR s.barcode LIKE :q_barcode
        OR CAST(s.gst AS CHAR) LIKE :q_gst
    )";

    $qValue = "%" . $q . "%";
    $params[':q_product_model_id'] = $qValue;
    $params[':q_model_name'] = $qValue;
    $params[':q_supplier_name'] = $qValue;
    $params[':q_store_name'] = $qValue;
    $params[':q_imei'] = $qValue;
    $params[':q_serial'] = $qValue;
    $params[':q_barcode'] = $qValue;
    $params[':q_gst'] = $qValue;
}

$whereSql = "";
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   TOTAL LOW STOCK COUNT
========================= */
try {
    $countSql = "
        SELECT COUNT(*) AS total
        FROM (
            SELECT
                s.product_model_id,
                s.store_id
            FROM stock s
            LEFT JOIN product_models pm ON pm.id = s.product_model_id
            LEFT JOIN suppliers sup ON sup.id = s.supplier_id
            LEFT JOIN stores st ON st.id = s.store_id
            $whereSql
            GROUP BY s.product_model_id, pm.model_name, sup.supplier_name, st.store_name, s.store_id
            HAVING SUM(CASE WHEN s.stock_status = 'in_stock' THEN s.quantity ELSE 0 END) < :threshold
        ) x
    ";

    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            is_int($value) ? (int)$value : $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Failed to fetch low stock count", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH LOW STOCK LIST
========================= */
try {
    $sql = "
        SELECT
            s.product_model_id,
            pm.model_name AS product_model_name,
            sup.supplier_name,
            s.store_id,
            st.store_name,
            MAX(s.gst) AS gst,
            SUM(CASE WHEN s.stock_status = 'in_stock' THEN s.quantity ELSE 0 END) AS in_stock_quantity
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        LEFT JOIN stores st ON st.id = s.store_id
        $whereSql
        GROUP BY s.product_model_id, pm.model_name, sup.supplier_name, s.store_id, st.store_name
        HAVING SUM(CASE WHEN s.stock_status = 'in_stock' THEN s.quantity ELSE 0 END) < :threshold
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            is_int($value) ? (int)$value : $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Failed to fetch low stock alerts", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PAGINATION
========================= */
$totalPages = $total > 0 ? (int)ceil($total / $limit) : 0;

/* =========================
   NOTIFICATION MESSAGE
========================= */
$hasNotification = $total > 0;

if ($hasNotification) {
    $notificationMessage = $total . " low stock alert(s) found. Some products are below threshold " . $threshold . ".";
} else {
    $notificationMessage = "No low stock alerts";
}

/* =========================
   RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Low stock alert fetched successfully",
    "has_notification" => $hasNotification,
    "notification_count" => $total,
    "notification_message" => $notificationMessage,
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? '',
        "store_id" => $authUser['store_id'] ?? null
    ],
    "filters" => [
        "q" => $q !== '' ? $q : null,
        "store_id" => ($role === 'admin' && $store_id > 0) ? $store_id : null,
        "threshold" => $threshold,
        "sort_by" => $sort_by,
        "sort_order" => $sort_order
    ],
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => $totalPages
    ],
    "data" => $rows
], JSON_UNESCAPED_UNICODE);
exit;