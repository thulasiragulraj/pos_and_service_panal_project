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
   AUTH CHECK - ADMIN ONLY
========================= */

$authUser = require_role(['admin', 'manager', 'sales']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
$page       = (int)($_GET['page'] ?? 1);
$limit      = (int)($_GET['limit'] ?? 10);
$q          = clean($_GET['q'] ?? '');
$sort_by    = clean($_GET['sort_by'] ?? 'id');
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
    'id'          => 'id',
    'store_name'  => 'store_name',
    'branch_code' => 'branch_code',
    'city'        => 'city',
    'phone'       => 'phone',
    'status'      => 'status',
    'created_at'  => 'created_at'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   BUILD WHERE
========================= */
$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(
        CAST(id AS CHAR) LIKE :q_id OR
        store_name LIKE :q_store_name OR
        branch_code LIKE :q_branch_code OR
        city LIKE :q_city OR
        address LIKE :q_address OR
        phone LIKE :q_phone OR
        CASE 
            WHEN status = 1 THEN 'active'
            WHEN status = 0 THEN 'inactive'
            ELSE CAST(status AS CHAR)
        END LIKE :q_status_text OR
        CAST(status AS CHAR) LIKE :q_status OR
        CAST(created_at AS CHAR) LIKE :q_created_at
    )";

    $qValue = "%" . $q . "%";
    $params[':q_id'] = $qValue;
    $params[':q_store_name'] = $qValue;
    $params[':q_branch_code'] = $qValue;
    $params[':q_city'] = $qValue;
    $params[':q_address'] = $qValue;
    $params[':q_phone'] = $qValue;
    $params[':q_status_text'] = $qValue;
    $params[':q_status'] = $qValue;
    $params[':q_created_at'] = $qValue;
}

$whereSql = '';
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "SELECT COUNT(*) AS total FROM stores $whereSql";
    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Failed to fetch stores total", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH LIST
========================= */
try {
    $sql = "
        SELECT
            id,
            store_name,
            branch_code,
            city,
            address,
            phone,
            status,
            created_at
        FROM stores
        $whereSql
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        $row['status_text'] = ((int)$row['status'] === 1) ? 'active' : 'inactive';
    }
    unset($row);

} catch (PDOException $e) {
    fail(500, "Failed to fetch stores list", [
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
    "message" => "Stores list fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "filters" => [
        "q" => $q !== '' ? $q : null,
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