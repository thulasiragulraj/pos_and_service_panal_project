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

function parseQ(string $q): array
{
    $result = [
        'free_text' => '',
        'filters' => []
    ];

    if ($q === '') {
        return $result;
    }

    preg_match_all('/([a-zA-Z_]+)\s*:\s*("[^"]+"|\'[^\']+\'|[^ ]+)/', $q, $matches, PREG_SET_ORDER);

    $usedParts = [];

    foreach ($matches as $match) {
        $full = $match[0];
        $key  = strtolower(trim($match[1]));
        $val  = trim($match[2]);

        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        $result['filters'][$key] = trim($val);
        $usedParts[] = $full;
    }

    $freeText = $q;
    foreach ($usedParts as $part) {
        $freeText = str_replace($part, ' ', $freeText);
    }

    $freeText = preg_replace('/\s+/', ' ', $freeText);
    $result['free_text'] = trim($freeText);

    return $result;
}

/* =========================
   AUTH CHECK
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

$userId      = (int)($authUser['id'] ?? 0);
$userRole    = clean($authUser['role'] ?? '');
$userStoreId = (int)($authUser['store_id'] ?? 0);

if (!in_array($userRole, ['admin', 'manager', 'sales'], true)) {
    fail(403, "Access denied");
}

/* =========================
   INPUTS
========================= */
$q        = clean($_GET['q'] ?? '');
$page     = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit    = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$sort_by  = clean($_GET['sort_by'] ?? 'id');
$sort_dir = strtoupper(clean($_GET['sort_dir'] ?? 'DESC'));

if ($page <= 0) $page = 1;
if ($limit <= 0) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* =========================
   SORT VALIDATION
========================= */
$allowedSort = [
    'id'               => 'cr.id',
    'request_no'       => 'cr.request_no',
    'customer_name'    => 'cr.customer_name',
    'phone'            => 'cr.phone',
    'requested_product'=> 'cr.requested_product',
    'product_model_id' => 'cr.product_model_id',
    'quantity'         => 'cr.quantity',
    'total_amount'     => 'cr.total_amount',
    'request_date'     => 'cr.request_date',
    'store_id'         => 'cr.store_id',
    'status'           => 'cr.status',
    'created_by'       => 'cr.created_by',
    'created_at'       => 'cr.created_at'
];

$sortColumn = $allowedSort[$sort_by] ?? 'cr.id';
if (!in_array($sort_dir, ['ASC', 'DESC'], true)) {
    $sort_dir = 'DESC';
}

/* =========================
   PARSE Q
========================= */
$parsed   = parseQ($q);
$freeText = $parsed['free_text'];
$filters  = $parsed['filters'];

/* =========================
   BASE WHERE
========================= */
$where  = [];
$params = [];

/* =========================
   ROLE ACCESS
========================= */
if ($userRole === 'manager') {
    if ($userStoreId <= 0) {
        fail(403, "Manager store is not mapped");
    }

    $where[] = "cr.store_id = :manager_store_id";
    $params[':manager_store_id'] = $userStoreId;
}

if ($userRole === 'sales') {
    $where[] = "cr.created_by = :sales_user_id";
    $params[':sales_user_id'] = $userId;
}

/* =========================
   FREE TEXT SEARCH
========================= */
if ($freeText !== '') {
    $like = '%' . $freeText . '%';

    $where[] = "(
        cr.request_no LIKE :free_text1
        OR cr.customer_name LIKE :free_text2
        OR cr.phone LIKE :free_text3
        OR cr.address LIKE :free_text4
        OR cr.requested_product LIKE :free_text5
        OR cr.status LIKE :free_text6
        OR cr.notes LIKE :free_text7
        OR cr.barcode LIKE :free_text8
        OR cr.serial_no LIKE :free_text9
        OR cr.imei_no LIKE :free_text10
        OR s.store_name LIKE :free_text11
        OR u.name LIKE :free_text12
    )";

    $params[':free_text1']  = $like;
    $params[':free_text2']  = $like;
    $params[':free_text3']  = $like;
    $params[':free_text4']  = $like;
    $params[':free_text5']  = $like;
    $params[':free_text6']  = $like;
    $params[':free_text7']  = $like;
    $params[':free_text8']  = $like;
    $params[':free_text9']  = $like;
    $params[':free_text10'] = $like;
    $params[':free_text11'] = $like;
    $params[':free_text12'] = $like;
}

/* =========================
   FILTERS FROM q
========================= */
if (isset($filters['id']) && ctype_digit($filters['id'])) {
    $where[] = "cr.id = :filter_id";
    $params[':filter_id'] = (int)$filters['id'];
}

if (isset($filters['request_no']) && $filters['request_no'] !== '') {
    $where[] = "cr.request_no LIKE :filter_request_no";
    $params[':filter_request_no'] = '%' . $filters['request_no'] . '%';
}

if (isset($filters['customer_id']) && ctype_digit($filters['customer_id'])) {
    $where[] = "cr.customer_id = :filter_customer_id";
    $params[':filter_customer_id'] = (int)$filters['customer_id'];
}

if (isset($filters['customer_name']) && $filters['customer_name'] !== '') {
    $where[] = "cr.customer_name LIKE :filter_customer_name";
    $params[':filter_customer_name'] = '%' . $filters['customer_name'] . '%';
}

if (isset($filters['phone']) && $filters['phone'] !== '') {
    $where[] = "cr.phone LIKE :filter_phone";
    $params[':filter_phone'] = '%' . $filters['phone'] . '%';
}

if (isset($filters['address']) && $filters['address'] !== '') {
    $where[] = "cr.address LIKE :filter_address";
    $params[':filter_address'] = '%' . $filters['address'] . '%';
}

if (isset($filters['product_model_id']) && ctype_digit($filters['product_model_id'])) {
    $where[] = "cr.product_model_id = :filter_product_model_id";
    $params[':filter_product_model_id'] = (int)$filters['product_model_id'];
}

if (isset($filters['requested_product']) && $filters['requested_product'] !== '') {
    $where[] = "cr.requested_product LIKE :filter_requested_product";
    $params[':filter_requested_product'] = '%' . $filters['requested_product'] . '%';
}

if (isset($filters['quantity']) && ctype_digit($filters['quantity'])) {
    $where[] = "cr.quantity = :filter_quantity";
    $params[':filter_quantity'] = (int)$filters['quantity'];
}

if (isset($filters['total_amount']) && is_numeric($filters['total_amount'])) {
    $where[] = "cr.total_amount = :filter_total_amount";
    $params[':filter_total_amount'] = $filters['total_amount'];
}

if (isset($filters['store_id']) && ctype_digit($filters['store_id'])) {
    $where[] = "cr.store_id = :filter_store_id";
    $params[':filter_store_id'] = (int)$filters['store_id'];
}

if (isset($filters['status']) && $filters['status'] !== '') {
    $allowedStatus = ['pending', 'ordered', 'completed', 'cancelled'];
    $status = strtolower($filters['status']);
    if (in_array($status, $allowedStatus, true)) {
        $where[] = "cr.status = :filter_status";
        $params[':filter_status'] = $status;
    }
}

if (isset($filters['barcode']) && $filters['barcode'] !== '') {
    $where[] = "cr.barcode LIKE :filter_barcode";
    $params[':filter_barcode'] = '%' . $filters['barcode'] . '%';
}

if (isset($filters['serial_no']) && $filters['serial_no'] !== '') {
    $where[] = "cr.serial_no LIKE :filter_serial_no";
    $params[':filter_serial_no'] = '%' . $filters['serial_no'] . '%';
}

if (isset($filters['imei_no']) && $filters['imei_no'] !== '') {
    $where[] = "cr.imei_no LIKE :filter_imei_no";
    $params[':filter_imei_no'] = '%' . $filters['imei_no'] . '%';
}

if (isset($filters['created_by']) && ctype_digit($filters['created_by'])) {
    $where[] = "cr.created_by = :filter_created_by";
    $params[':filter_created_by'] = (int)$filters['created_by'];
}

if (isset($filters['date']) && $filters['date'] !== '') {
    $date = $filters['date'];
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if ($dateObj && $dateObj->format('Y-m-d') === $date) {
        $where[] = "cr.request_date = :filter_date";
        $params[':filter_date'] = $date;
    }
}

if (isset($filters['date_from']) && $filters['date_from'] !== '') {
    $dateFrom = $filters['date_from'];
    $dateObj = DateTime::createFromFormat('Y-m-d', $dateFrom);
    if ($dateObj && $dateObj->format('Y-m-d') === $dateFrom) {
        $where[] = "cr.request_date >= :filter_date_from";
        $params[':filter_date_from'] = $dateFrom;
    }
}

if (isset($filters['date_to']) && $filters['date_to'] !== '') {
    $dateTo = $filters['date_to'];
    $dateObj = DateTime::createFromFormat('Y-m-d', $dateTo);
    if ($dateObj && $dateObj->format('Y-m-d') === $dateTo) {
        $where[] = "cr.request_date <= :filter_date_to";
        $params[':filter_date_to'] = $dateTo;
    }
}

$whereSql = '';
if (!empty($where)) {
    $whereSql = 'WHERE ' . implode(' AND ', $where);
}

/* =========================
   COUNT QUERY
========================= */
try {
    $countSql = "
        SELECT COUNT(*)
        FROM customer_requests cr
        LEFT JOIN stores s ON s.id = cr.store_id
        LEFT JOIN users u ON u.id = cr.created_by
        $whereSql
    ";

    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, (string)$value, PDO::PARAM_STR);
        }
    }

    $stmt->execute();
    $totalRecords = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Failed to count customer requests", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DATA QUERY
========================= */
try {
    $sql = "
        SELECT
            cr.id,
            cr.request_no,
            cr.customer_id,
            cr.customer_name,
            cr.phone,
            cr.address,
            cr.requested_product,
            cr.product_model_id,
            cr.quantity,
            cr.total_amount,
            cr.barcode,
            cr.serial_no,
            cr.imei_no,
            cr.request_date,
            cr.store_id,
            s.store_name,
            cr.status,
            cr.notes,
            cr.created_by,
            u.name AS created_by_name,
            cr.created_at
        FROM customer_requests cr
        LEFT JOIN stores s ON s.id = cr.store_id
        LEFT JOIN users u ON u.id = cr.created_by
        $whereSql
        ORDER BY $sortColumn $sort_dir
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, (string)$value, PDO::PARAM_STR);
        }
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Failed to fetch customer requests", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUMMARY QUERY
========================= */
try {
    $summarySql = "
        SELECT
            COUNT(*) AS total_requests,
            SUM(CASE WHEN cr.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN cr.status = 'ordered' THEN 1 ELSE 0 END) AS ordered_count,
            SUM(CASE WHEN cr.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN cr.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
            COALESCE(SUM(cr.total_amount), 0) AS total_amount_sum
        FROM customer_requests cr
        LEFT JOIN stores s ON s.id = cr.store_id
        LEFT JOIN users u ON u.id = cr.created_by
        $whereSql
    ";

    $stmt = $pdo->prepare($summarySql);

    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, (string)$value, PDO::PARAM_STR);
        }
    }

    $stmt->execute();
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Failed to fetch customer request summary", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   RESPONSE
========================= */
$totalPages = $limit > 0 ? (int)ceil($totalRecords / $limit) : 1;

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Customer request list fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? '',
        "store_id" => $authUser['store_id'] ?? null
    ],
    "filters" => [
        "q" => $q,
        "parsed_free_text" => $freeText,
        "parsed_filters" => $filters,
        "page" => $page,
        "limit" => $limit,
        "sort_by" => $sort_by,
        "sort_dir" => $sort_dir
    ],
    "summary" => [
        "total_requests" => (int)($summary['total_requests'] ?? 0),
        "pending_count" => (int)($summary['pending_count'] ?? 0),
        "ordered_count" => (int)($summary['ordered_count'] ?? 0),
        "completed_count" => (int)($summary['completed_count'] ?? 0),
        "cancelled_count" => (int)($summary['cancelled_count'] ?? 0),
        "total_amount_sum" => number_format((float)($summary['total_amount_sum'] ?? 0), 2, '.', '')
    ],
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => $totalRecords,
        "total_pages" => $totalPages,
        "has_prev" => $page > 1,
        "has_next" => $page < $totalPages
    ],
    "data" => $rows
], JSON_UNESCAPED_UNICODE);
exit;