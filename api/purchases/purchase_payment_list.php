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
function clean($val) {
    return trim((string)$val);
}

function fail($code, $msg, $extra = []) {
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $msg
    ], $extra));
    exit;
}

/* =========================
   AUTH (ADMIN ONLY)
========================= */
$authUser = require_role(['admin']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
$page   = (int)($_GET['page'] ?? 1);
$limit  = (int)($_GET['limit'] ?? 10);
$q      = clean($_GET['q'] ?? '');

$purchase_id    = (int)($_GET['purchase_id'] ?? 0);
$payment_method = clean($_GET['payment_method'] ?? '');
$date_from      = clean($_GET['date_from'] ?? '');
$date_to        = clean($_GET['date_to'] ?? '');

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
$allowedSort = [
    'id' => 'pp.id',
    'purchase_id' => 'pp.purchase_id',
    'amount' => 'pp.amount',
    'payment_method' => 'pp.payment_method',
    'created_at' => 'pp.created_at'
];

if (!isset($allowedSort[$sort_by])) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc','desc'])) {
    $sort_order = 'desc';
}

$orderSql = $allowedSort[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(
        pp.id LIKE :q OR
        pp.purchase_id LIKE :q OR
        pp.amount LIKE :q OR
        pp.payment_method LIKE :q OR
        pp.reference_no LIKE :q OR
        pp.notes LIKE :q
    )";
    $params[':q'] = "%$q%";
}

if ($purchase_id > 0) {
    $where[] = "pp.purchase_id = :purchase_id";
    $params[':purchase_id'] = $purchase_id;
}

if ($payment_method !== '') {
    $where[] = "pp.payment_method = :payment_method";
    $params[':payment_method'] = $payment_method;
}

if ($date_from !== '') {
    $where[] = "DATE(pp.created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}

if ($date_to !== '') {
    $where[] = "DATE(pp.created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "SELECT COUNT(*) FROM purchase_payments pp $whereSql";
    $stmt = $pdo->prepare($countSql);

    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Count failed", ["error"=>$e->getMessage()]);
}

/* =========================
   FETCH DATA
========================= */
try {

    $sql = "
        SELECT
            pp.id,
            pp.purchase_id,
            pp.amount,
            pp.payment_method,
            pp.reference_no,
            pp.notes,
            pp.created_by,
            pp.created_at,
            u.name AS created_by_name
        FROM purchase_payments pp
        LEFT JOIN users u ON u.id = pp.created_by
        $whereSql
        ORDER BY $orderSql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Fetch failed", ["error"=>$e->getMessage()]);
}

/* =========================
   PAGINATION
========================= */
$totalPages = $total > 0 ? ceil($total / $limit) : 0;

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Purchase payment list fetched",
    "user" => [
        "id" => $authUser['id'],
        "name" => $authUser['name'],
        "role" => $authUser['role']
    ],
    "filters" => [
        "q" => $q ?: null,
        "purchase_id" => $purchase_id ?: null,
        "payment_method" => $payment_method ?: null,
        "date_from" => $date_from ?: null,
        "date_to" => $date_to ?: null,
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