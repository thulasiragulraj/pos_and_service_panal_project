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

/* =========================
   AUTH CHECK - ADMIN ONLY
========================= */
$authUser = require_role(['admin']);

/* =========================
   INPUTS
========================= */
$page       = (int)($_GET['page'] ?? 1);
$limit      = (int)($_GET['limit'] ?? 10);
$q          = clean($_GET['q'] ?? '');
$sort_by    = clean($_GET['sort_by'] ?? 'id');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* =========================
   SORT VALIDATION
========================= */
$allowedSortBy = [
    'id' => 'id',
    'supplier_name' => 'supplier_name',
    'contact_person' => 'contact_person',
    'phone' => 'phone',
    'email' => 'email',
    'created_at' => 'created_at'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   WHERE BUILD
========================= */
$where = "";
$params = [];

if ($q !== '') {
    $where = "WHERE (
        supplier_name LIKE :q1 OR
        contact_person LIKE :q2 OR
        phone LIKE :q3 OR
        email LIKE :q4 OR
        address LIKE :q5
    )";

    $search = "%" . $q . "%";
    $params[':q1'] = $search;
    $params[':q2'] = $search;
    $params[':q3'] = $search;
    $params[':q4'] = $search;
    $params[':q5'] = $search;
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "SELECT COUNT(*) FROM suppliers $where";
    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
    fail(500, "Failed to fetch suppliers count", [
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
            supplier_name,
            contact_person,
            phone,
            email,
            address,
            created_at
        FROM suppliers
        $where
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

    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    fail(500, "Failed to fetch suppliers list", [
        "error" => $e->getMessage()
    ]);
}

$totalPages = $total > 0 ? (int)ceil($total / $limit) : 0;

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Suppliers list fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "filters" => [
        "q" => $q,
        "sort_by" => $sort_by,
        "sort_order" => $sort_order
    ],
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => $totalPages
    ],
    "data" => $suppliers
], JSON_UNESCAPED_UNICODE);
exit;