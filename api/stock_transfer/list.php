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

$user_role = clean($authUser['role'] ?? '');
$user_store_id = (int)($authUser['store_id'] ?? 0);

/* =========================
   INPUTS
========================= */
$page          = (int)($_GET['page'] ?? 1);
$limit         = (int)($_GET['limit'] ?? 10);
$q             = clean($_GET['q'] ?? '');
$status        = strtolower(clean($_GET['status'] ?? ''));
$stock_id      = (int)($_GET['stock_id'] ?? 0);
$from_store_id = (int)($_GET['from_store_id'] ?? 0);
$to_store_id   = (int)($_GET['to_store_id'] ?? 0);
$transfer_date = clean($_GET['transfer_date'] ?? '');
$sort_by       = clean($_GET['sort_by'] ?? 'id');
$sort_order    = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   PAGINATION VALIDATION
========================= */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* =========================
   FILTER VALIDATION
========================= */
if ($status !== '' && !in_array($status, ['pending', 'completed'], true)) {
    fail(422, "status must be pending or completed");
}

if ($transfer_date !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $transfer_date);
    if (!$dt || $dt->format('Y-m-d') !== $transfer_date) {
        fail(422, "transfer_date must be in Y-m-d format");
    }
}

/* =========================
   SORT VALIDATION
========================= */
$allowedSortBy = [
    'id'                 => 'stf.id',
    'transfer_no'        => 'stf.transfer_no',
    'stock_id'           => 'stf.stock_id',
    'product_model_name' => 'pm.model_name',
    'from_store_id'      => 'stf.from_store_id',
    'from_store_name'    => 'fs.store_name',
    'to_store_id'        => 'stf.to_store_id',
    'to_store_name'      => 'ts.store_name',
    'transfer_date'      => 'stf.transfer_date',
    'status'             => 'stf.status',
    'created_by'         => 'stf.created_by',
    'created_at'         => 'stf.created_at'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   OPTIONAL REFERENCE CHECKS
========================= */
try {
    if ($stock_id > 0) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stock
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$stock_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "stock_id not found");
        }
    }

    if ($from_store_id > 0) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stores
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$from_store_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "from_store_id not found");
        }
    }

    if ($to_store_id > 0) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM stores
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$to_store_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "to_store_id not found");
        }
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify filters", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   BUILD WHERE
========================= */
$where = [];
$params = [];

/* role-based access */
if ($user_role === 'manager') {
    $where[] = "(stf.from_store_id = :my_store_id OR stf.to_store_id = :my_store_id)";
    $params[':my_store_id'] = $user_store_id;
}

/* admin filters */
if ($user_role === 'admin' && $from_store_id > 0) {
    $where[] = "stf.from_store_id = :from_store_id";
    $params[':from_store_id'] = $from_store_id;
}

if ($user_role === 'admin' && $to_store_id > 0) {
    $where[] = "stf.to_store_id = :to_store_id";
    $params[':to_store_id'] = $to_store_id;
}

/* common filters */
if ($stock_id > 0) {
    $where[] = "stf.stock_id = :stock_id";
    $params[':stock_id'] = $stock_id;
}

if ($status !== '') {
    $where[] = "stf.status = :status";
    $params[':status'] = $status;
}

if ($transfer_date !== '') {
    $where[] = "stf.transfer_date = :transfer_date";
    $params[':transfer_date'] = $transfer_date;
}

/* q search */
if ($q !== '') {
    $where[] = "(
        CAST(stf.id AS CHAR) LIKE :q_id OR
        stf.transfer_no LIKE :q_transfer_no OR
        CAST(stf.stock_id AS CHAR) LIKE :q_stock_id OR
        CAST(stf.from_store_id AS CHAR) LIKE :q_from_store_id OR
        fs.store_name LIKE :q_from_store_name OR
        CAST(stf.to_store_id AS CHAR) LIKE :q_to_store_id OR
        ts.store_name LIKE :q_to_store_name OR
        CAST(stf.transfer_date AS CHAR) LIKE :q_transfer_date OR
        stf.status LIKE :q_status OR
        CAST(stf.created_by AS CHAR) LIKE :q_created_by OR
        u.name LIKE :q_created_by_name OR
        pm.model_name LIKE :q_model_name OR
        s.imei_no LIKE :q_imei_no OR
        s.serial_no LIKE :q_serial_no OR
        s.barcode LIKE :q_barcode
    )";

    $qValue = "%" . $q . "%";
    $params[':q_id'] = $qValue;
    $params[':q_transfer_no'] = $qValue;
    $params[':q_stock_id'] = $qValue;
    $params[':q_from_store_id'] = $qValue;
    $params[':q_from_store_name'] = $qValue;
    $params[':q_to_store_id'] = $qValue;
    $params[':q_to_store_name'] = $qValue;
    $params[':q_transfer_date'] = $qValue;
    $params[':q_status'] = $qValue;
    $params[':q_created_by'] = $qValue;
    $params[':q_created_by_name'] = $qValue;
    $params[':q_model_name'] = $qValue;
    $params[':q_imei_no'] = $qValue;
    $params[':q_serial_no'] = $qValue;
    $params[':q_barcode'] = $qValue;
}

$whereSql = "";
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "
        SELECT COUNT(*) AS total
        FROM stock_transfers stf
        LEFT JOIN stock s ON s.id = stf.stock_id
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN stores fs ON fs.id = stf.from_store_id
        LEFT JOIN stores ts ON ts.id = stf.to_store_id
        LEFT JOIN users u ON u.id = stf.created_by
        $whereSql
    ";

    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            is_int($value) ? (int)$value : $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Failed to fetch stock transfers total", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH LIST
========================= */
try {
    $sql = "
        SELECT
            stf.id,
            stf.transfer_no,
            stf.stock_id,
            s.product_model_id,
            pm.model_name AS product_model_name,
            s.imei_no,
            s.serial_no,
            s.barcode,
            stf.from_store_id,
            fs.store_name AS from_store_name,
            stf.to_store_id,
            ts.store_name AS to_store_name,
            stf.transfer_date,
            stf.status,
            stf.created_by,
            u.name AS created_by_name,
            stf.created_at,
            CASE
                WHEN stf.from_store_id = :direction_store_id_1 AND stf.to_store_id = :direction_store_id_2 THEN 'same_store'
                WHEN stf.from_store_id = :direction_store_id_3 THEN 'sent'
                WHEN stf.to_store_id = :direction_store_id_4 THEN 'received'
                ELSE 'admin_view'
            END AS transfer_type
        FROM stock_transfers stf
        LEFT JOIN stock s ON s.id = stf.stock_id
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN stores fs ON fs.id = stf.from_store_id
        LEFT JOIN stores ts ON ts.id = stf.to_store_id
        LEFT JOIN users u ON u.id = stf.created_by
        $whereSql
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

    $directionStoreId = $user_role === 'manager' ? $user_store_id : 0;

    $stmt->bindValue(':direction_store_id_1', $directionStoreId, PDO::PARAM_INT);
    $stmt->bindValue(':direction_store_id_2', $directionStoreId, PDO::PARAM_INT);
    $stmt->bindValue(':direction_store_id_3', $directionStoreId, PDO::PARAM_INT);
    $stmt->bindValue(':direction_store_id_4', $directionStoreId, PDO::PARAM_INT);

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Failed to fetch stock transfers list", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PAGINATION
========================= */
$totalPages = $total > 0 ? (int)ceil($total / $limit) : 0;

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Stock transfers list fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? '',
        "store_id" => $authUser['store_id'] ?? null
    ],
    "filters" => [
        "q" => $q !== '' ? $q : null,
        "stock_id" => $stock_id > 0 ? $stock_id : null,
        "from_store_id" => ($user_role === 'admin' && $from_store_id > 0) ? $from_store_id : null,
        "to_store_id" => ($user_role === 'admin' && $to_store_id > 0) ? $to_store_id : null,
        "status" => $status !== '' ? $status : null,
        "transfer_date" => $transfer_date !== '' ? $transfer_date : null,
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