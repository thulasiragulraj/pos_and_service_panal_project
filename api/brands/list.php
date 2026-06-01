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
$authUser = require_role(['admin','manager','sales',]);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   QUERY PARAMS
========================= */
$q       = clean($_GET['q'] ?? '');
$page    = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit   = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$sort_by = clean($_GET['sort_by'] ?? 'id');
$order   = strtolower(clean($_GET['order'] ?? 'desc'));

/* =========================
   VALIDATION
========================= */
if ($page < 1) {
    $page = 1;
}

if ($limit < 1) {
    $limit = 10;
}

if ($limit > 100) {
    $limit = 100;
}

$allowedSortFields = ['id', 'brand_name', 'created_at'];
if (!in_array($sort_by, $allowedSortFields, true)) {
    $sort_by = 'id';
}

$order = ($order === 'asc') ? 'ASC' : 'DESC';

$offset = ($page - 1) * $limit;

/* =========================
   BUILD WHERE
========================= */
$where = " WHERE 1=1 ";
$params = [];

if ($q !== '') {
    $where .= " AND brand_name LIKE ? ";
    $params[] = "%" . $q . "%";
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "SELECT COUNT(*) FROM brands" . $where;
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $totalRecords = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
    fail(500, "Failed to count brands", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH BRANDS
========================= */
try {
    $sql = "
        SELECT 
            id,
            brand_name,
            created_at
        FROM brands
        $where
        ORDER BY $sort_by $order
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $brands = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    fail(500, "Failed to fetch brands", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PAGINATION
========================= */
$totalPages = ($totalRecords > 0) ? (int)ceil($totalRecords / $limit) : 1;

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Brands fetched successfully",
    "filters" => [
        "q" => $q,
        "page" => $page,
        "limit" => $limit,
        "sort_by" => $sort_by,
        "order" => strtolower($order)
    ],
    "pagination" => [
        "total_records" => $totalRecords,
        "total_pages" => $totalPages,
        "current_page" => $page,
        "per_page" => $limit
    ],
    "data" => $brands
], JSON_UNESCAPED_UNICODE);
exit;