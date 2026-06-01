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

require "../../config/db.php";
require "../../config/jwt.php";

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
$authUser = require_auth();

$myId      = (int)($authUser['id'] ?? 0);
$myRole    = strtolower(trim((string)($authUser['role'] ?? '')));
$myStoreId = (int)($authUser['store_id'] ?? 0);

if ($myId <= 0) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
$page       = (int)($_GET['page'] ?? 1);
$limit      = (int)($_GET['limit'] ?? 10);
$q          = clean($_GET['q'] ?? '');
$status     = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
$role_id    = (int)($_GET['role_id'] ?? 0);
$store_id   = isset($_GET['store_id']) ? (int)$_GET['store_id'] : 0;
$sort_by    = clean($_GET['sort_by'] ?? 'id');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   PAGINATION
========================= */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* =========================
   SORT
========================= */
$allowedSortBy = [
    'id' => 'u.id',
    'name' => 'u.name',
    'username' => 'u.username',
    'email' => 'u.email',
    'phone' => 'u.phone',
    'status' => 'u.status',
    'role_id' => 'u.role_id',
    'store_id' => 'u.store_id',
    'created_at' => 'u.created_at'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   BUILD WHERE (UPDATED)
========================= */
$where = [];
$params = [];

/* 🔥 ROLE BASED ACCESS */
if ($myRole === 'manager') {
    $where[] = "u.store_id = :my_store_id";
    $params[':my_store_id'] = $myStoreId;
} elseif ($myRole === 'sales') {
    $where[] = "u.id = :my_id";
    $params[':my_id'] = $myId;
}
/* admin → no restriction */

/* SEARCH */
if ($q !== '') {
    $where[] = "(
        u.name LIKE :q_name OR
        u.username LIKE :q_username OR
        u.email LIKE :q_email OR
        u.phone LIKE :q_phone OR
        CAST(u.id AS CHAR) LIKE :q_id
    )";

    $search = "%$q%";
    $params[':q_name'] = $search;
    $params[':q_username'] = $search;
    $params[':q_email'] = $search;
    $params[':q_phone'] = $search;
    $params[':q_id'] = $search;
}

/* ADMIN FILTERS ONLY */
if ($myRole === 'admin') {
    if ($role_id > 0) {
        $where[] = "u.role_id = :role_id";
        $params[':role_id'] = $role_id;
    }

    if ($store_id > 0) {
        $where[] = "u.store_id = :store_id";
        $params[':store_id'] = $store_id;
    }

    if ($status !== '') {
        if (!in_array($status, ['0', '1'], true)) {
            fail(422, "status must be 0 or 1");
        }
        $where[] = "u.status = :status";
        $params[':status'] = (int)$status;
    }
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

/* =========================
   COUNT
========================= */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users u $whereSql");

foreach ($params as $k => $v) {
    $stmt->bindValue($k, is_int($v) ? $v : $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$stmt->execute();
$total = (int)$stmt->fetchColumn();

/* =========================
   FETCH DATA
========================= */
$sql = "
    SELECT u.id, u.role_id, u.store_id, u.name, u.username, u.email, u.phone, u.status, u.created_at
    FROM users u
    $whereSql
    ORDER BY $orderBySql
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $k => $v) {
    $stmt->bindValue($k, is_int($v) ? $v : $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Users list fetched successfully",
    "access_scope" =>
        $myRole === 'admin' ? 'all_users' :
        ($myRole === 'manager' ? 'store_users' : 'own_only'),
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total" => $total
    ],
    "data" => $users
], JSON_UNESCAPED_UNICODE);
exit;