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
   AUTH CHECK - ADMIN, MANAGER, SALES
========================= */
 $authUser = require_role(['admin', 'manager', 'sales']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   QUERY PARAMS
========================= */
 $q            = clean($_GET['q'] ?? '');
 $search_field = clean($_GET['search_field'] ?? '');
 $from_date    = clean($_GET['from_date'] ?? '');
 $to_date      = clean($_GET['to_date'] ?? '');
 $page         = isset($_GET['page']) ? (int)$_GET['page'] : 1;
 $limit        = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
 $sort_by      = clean($_GET['sort_by'] ?? 'id');
 $order        = strtolower(clean($_GET['order'] ?? 'desc'));

/* =========================
   VALIDATION
========================= */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

 $allowedSortFields = ['id', 'customer_name', 'phone', 'email', 'created_at'];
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

// 1. Search Logic (Specific field vs All fields)
if ($q !== '') {
    $allowedSearchFields = ['id', 'customer_name', 'phone', 'email', 'address'];
    
    // Validate search_field to prevent SQL injection
    if ($search_field !== '' && in_array($search_field, $allowedSearchFields, true)) {
        $where .= " AND `$search_field` LIKE ? ";
        $params[] = "%" . $q . "%";
    } else {
        // Fallback to searching all fields if no specific field is chosen
        $where .= " AND (
            customer_name LIKE ?
            OR phone LIKE ?
            OR email LIKE ?
            OR address LIKE ?
        ) ";
        $search = "%" . $q . "%";
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }
}

// 2. Date Filtering Logic
if ($from_date !== '') {
    $where .= " AND DATE(created_at) >= ? ";
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where .= " AND DATE(created_at) <= ? ";
    $params[] = $to_date;
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "SELECT COUNT(*) FROM customers" . $where;
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $totalRecords = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
    fail(500, "Failed to count customers", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH CUSTOMERS
========================= */
try {
    $sql = "
        SELECT
            id,
            customer_name,
            phone,
            email,
            address,
            created_at
        FROM customers
        $where
        ORDER BY $sort_by $order
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    fail(500, "Failed to fetch customers", [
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
    "message" => "Customers fetched successfully",
    "filters" => [
        "q" => $q,
        "search_field" => $search_field,
        "from_date" => $from_date,
        "to_date" => $to_date,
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
    "data" => $customers
], JSON_UNESCAPED_UNICODE);
exit;