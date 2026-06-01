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
$authUser = require_role(['admin']);
if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
$page       = (int)($_GET['page'] ?? 1);
$limit      = (int)($_GET['limit'] ?? 10);
$q          = clean($_GET['q'] ?? '');
$store_id   = (int)($_GET['store_id'] ?? 0); // only for customer_requests
$sort_by    = clean($_GET['sort_by'] ?? 'latest_request_date');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   PAGINATION VALIDATION
========================= */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* =========================
   SORT VALIDATION
========================= */
$allowedSortBy = [
    'phone'               => 'cr.phone',
    'customer_name'       => 'latest_customer_name',
    'request_count'       => 'request_count',
    'total_requested_qty' => 'total_requested_qty',
    'latest_request_date' => 'latest_request_date',
    'store_id'            => 'latest_store_id'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'latest_request_date';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   OPTIONAL STORE CHECK
   only for customer_requests
========================= */
if ($store_id > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stores
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$store_id]);

        if (!$stmt->fetchColumn()) {
            fail(404, "store_id not found");
        }
    } catch (Throwable $e) {
        fail(500, "Failed to verify store", [
            "error" => $e->getMessage()
        ]);
    }
}

/* =========================================================
   1) CUSTOMERS TABLE SUMMARY
   store_id filter apply panna koodadhu
========================================================= */
$customerWhere = [];
$customerParams = [];

if ($q !== '') {
    $customerWhere[] = "(
        c.customer_name LIKE :c_q_customer_name OR
        c.phone LIKE :c_q_phone OR
        c.email LIKE :c_q_email OR
        c.address LIKE :c_q_address
    )";

    $qValue = '%' . $q . '%';
    $customerParams[':c_q_customer_name'] = $qValue;
    $customerParams[':c_q_phone'] = $qValue;
    $customerParams[':c_q_email'] = $qValue;
    $customerParams[':c_q_address'] = $qValue;
}

$customerWhereSql = '';
if (!empty($customerWhere)) {
    $customerWhereSql = "WHERE " . implode(" AND ", $customerWhere);
}

/* =========================================================
   2) CUSTOMER_REQUEST TABLE FILTER
   store_id filter only here
========================================================= */
$requestWhere = [];
$requestParams = [];

if ($store_id > 0) {
    $requestWhere[] = "cr.store_id = :r_store_id";
    $requestParams[':r_store_id'] = $store_id;
}

if ($q !== '') {
    $requestWhere[] = "(
        cr.request_no LIKE :r_q_request_no OR
        cr.customer_name LIKE :r_q_customer_name OR
        cr.phone LIKE :r_q_phone OR
        cr.requested_product LIKE :r_q_requested_product OR
        cr.barcode LIKE :r_q_barcode OR
        cr.serial_no LIKE :r_q_serial_no OR
        cr.imei_no LIKE :r_q_imei_no OR
        CAST(cr.product_model_id AS CHAR) LIKE :r_q_product_model_id OR
        CAST(cr.quantity AS CHAR) LIKE :r_q_quantity OR
        CAST(cr.total_amount AS CHAR) LIKE :r_q_total_amount OR
        cr.status LIKE :r_q_status OR
        st.store_name LIKE :r_q_store_name
    )";

    $qValue = '%' . $q . '%';
    $requestParams[':r_q_request_no'] = $qValue;
    $requestParams[':r_q_customer_name'] = $qValue;
    $requestParams[':r_q_phone'] = $qValue;
    $requestParams[':r_q_requested_product'] = $qValue;
    $requestParams[':r_q_barcode'] = $qValue;
    $requestParams[':r_q_serial_no'] = $qValue;
    $requestParams[':r_q_imei_no'] = $qValue;
    $requestParams[':r_q_product_model_id'] = $qValue;
    $requestParams[':r_q_quantity'] = $qValue;
    $requestParams[':r_q_total_amount'] = $qValue;
    $requestParams[':r_q_status'] = $qValue;
    $requestParams[':r_q_store_name'] = $qValue;
}

$requestWhereSql = '';
if (!empty($requestWhere)) {
    $requestWhereSql = "WHERE " . implode(" AND ", $requestWhere);
}

/* =========================================================
   FETCH SUMMARIES
========================================================= */
try {
    /* -------------------------
       customers table summary
    ------------------------- */
    $customerSummarySql = "
        SELECT
            COUNT(*) AS customer_table_total_count
        FROM customers c
        $customerWhereSql
    ";

    $stmt = $pdo->prepare($customerSummarySql);
    foreach ($customerParams as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->execute();
    $customerSummary = $stmt->fetch(PDO::FETCH_ASSOC);

    /* -------------------------
       customer_requests summary
    ------------------------- */
    $requestSummarySql = "
        SELECT
            COUNT(*) AS customer_request_total_rows,
            COUNT(DISTINCT cr.phone) AS customer_request_unique_mobile_count
        FROM customer_requests cr
        LEFT JOIN stores st ON st.id = cr.store_id
        $requestWhereSql
    ";

    $stmt = $pdo->prepare($requestSummarySql);
    foreach ($requestParams as $key => $value) {
        if ($key === ':r_store_id') {
            $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    $requestSummary = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    fail(500, "Failed to fetch customer report summary", [
        "error" => $e->getMessage()
    ]);
}

/* =========================================================
   TOTAL COUNT FOR GROUPED REQUEST CUSTOMERS (PHONE BASED)
========================================================= */
try {
    $countSql = "
        SELECT COUNT(*) AS total
        FROM (
            SELECT cr.phone
            FROM customer_requests cr
            LEFT JOIN stores st ON st.id = cr.store_id
            $requestWhereSql
            GROUP BY cr.phone
        ) x
    ";

    $stmt = $pdo->prepare($countSql);
    foreach ($requestParams as $key => $value) {
        if ($key === ':r_store_id') {
            $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (Throwable $e) {
    fail(500, "Failed to fetch grouped customer_request count", [
        "error" => $e->getMessage()
    ]);
}

/* =========================================================
   FETCH REQUEST CUSTOMERS GROUPED BY PHONE
========================================================= */
try {
    $sql = "
        SELECT
            cr.phone,
            MAX(cr.customer_name) AS latest_customer_name,
            MAX(cr.customer_id) AS customer_id,
            COUNT(*) AS request_count,
            COALESCE(SUM(cr.quantity), 0) AS total_requested_qty,
            COALESCE(SUM(cr.total_amount), 0) AS total_requested_amount,
            MAX(cr.request_date) AS latest_request_date,
            MAX(cr.store_id) AS latest_store_id,
            MAX(st.store_name) AS latest_store_name,

            (
                SELECT c2.id
                FROM customers c2
                WHERE c2.phone = cr.phone
                ORDER BY c2.id ASC
                LIMIT 1
            ) AS matched_customer_table_id,

            (
                SELECT c3.customer_name
                FROM customers c3
                WHERE c3.phone = cr.phone
                ORDER BY c3.id ASC
                LIMIT 1
            ) AS matched_customer_table_name,

            (
                SELECT COUNT(*)
                FROM customers c4
                WHERE c4.phone = cr.phone
            ) AS matched_customer_table_count

        FROM customer_requests cr
        LEFT JOIN stores st ON st.id = cr.store_id
        $requestWhereSql
        GROUP BY cr.phone
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($requestParams as $key => $value) {
        if ($key === ':r_store_id') {
            $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    fail(500, "Failed to fetch customer_request grouped report", [
        "error" => $e->getMessage()
    ]);
}

/* =========================================================
   RESPONSE
========================================================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Customer report fetched successfully",
    "summary" => [
        "customer_table_total_count" => (int)($customerSummary['customer_table_total_count'] ?? 0),
        "customer_request_total_rows" => (int)($requestSummary['customer_request_total_rows'] ?? 0),
        "customer_request_unique_mobile_count" => (int)($requestSummary['customer_request_unique_mobile_count'] ?? 0)
    ],
    "filters" => [
        "q" => $q !== '' ? $q : null,
        "store_id" => $store_id > 0 ? $store_id : null,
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