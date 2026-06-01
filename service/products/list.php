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

/* =========================
   HELPERS
========================= */
function fail($code, $msg, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $msg
    ], $extra));
    exit;
}

function clean($val)
{
    return trim((string)$val);
}

/* =========================
   AUTH
========================= */
$authUser = require_role(['admin','manager','technician']);
if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
$q              = clean($_GET['q'] ?? '');
$brand_name     = clean($_GET['brand_name'] ?? '');
$model_name     = clean($_GET['model_name'] ?? '');
$category_name  = clean($_GET['category_name'] ?? '');

$page  = $_GET['page'] ?? 1;
$limit = $_GET['limit'] ?? 10;

/* =========================
   VALIDATION
========================= */
if (!is_numeric($page) || $page <= 0) {
    fail(422, "Invalid page");
}

if (!is_numeric($limit) || $limit <= 0 || $limit > 100) {
    fail(422, "Invalid limit (1-100)");
}

$page  = (int)$page;
$limit = (int)$limit;
$offset = ($page - 1) * $limit;

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

/* 🔍 GLOBAL SEARCH (FIXED) */
if ($q !== '') {
    if (strlen($q) < 2) {
        fail(422, "Search must be at least 2 characters");
    }

    $where[] = "(
        sp.product_name LIKE :q1
        OR b.brand_name LIKE :q2
        OR m.model_name LIKE :q3
        OR c.category_name LIKE :q4
        OR CAST(sp.sale_price AS CHAR) LIKE :q5
        OR CAST(sp.purchase_price AS CHAR) LIKE :q6
        OR CAST(sp.gst AS CHAR) LIKE :q7
    )";

    $searchVal = "%" . $q . "%";

    $params[':q1'] = $searchVal;
    $params[':q2'] = $searchVal;
    $params[':q3'] = $searchVal;
    $params[':q4'] = $searchVal;
    $params[':q5'] = $searchVal;
    $params[':q6'] = $searchVal;
    $params[':q7'] = $searchVal;
}

/* 🔹 BRAND FILTER */
if ($brand_name !== '') {
    $where[] = "b.brand_name LIKE :brand_name";
    $params[':brand_name'] = "%" . $brand_name . "%";
}

/* 🔹 MODEL FILTER */
if ($model_name !== '') {
    $where[] = "m.model_name LIKE :model_name";
    $params[':model_name'] = "%" . $model_name . "%";
}

/* 🔹 CATEGORY FILTER */
if ($category_name !== '') {
    $where[] = "c.category_name LIKE :category_name";
    $params[':category_name'] = "%" . $category_name . "%";
}

/* =========================
   FINAL WHERE
========================= */
$whereSQL = "";
if (!empty($where)) {
    $whereSQL = "WHERE " . implode(" AND ", $where);
}

/* =========================
   QUERY
========================= */
try {

    /* COUNT */
    $countSql = "
        SELECT COUNT(*) as total
        FROM service_products sp
        JOIN brands b ON b.id = sp.brand_id
        JOIN service_models m ON m.id = sp.model_id
        JOIN service_categories c ON c.id = sp.category_id
        $whereSQL
    ";

    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];

    /* DATA */
    $sql = "
        SELECT 
            sp.id,
            sp.product_name,
            sp.purchase_price,
            sp.sale_price,
            sp.gst,
            sp.created_at,

            b.brand_name,
            m.model_name,
            c.category_name

        FROM service_products sp
        JOIN brands b ON b.id = sp.brand_id
        JOIN service_models m ON m.id = sp.model_id
        JOIN service_categories c ON c.id = sp.category_id

        $whereSQL

        ORDER BY sp.id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    // bind dynamic params
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }

    // bind pagination
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Query failed", ["error" => $e->getMessage()]);
}

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Product list fetched",

    "filters" => [
        "q" => $q,
        "brand_name" => $brand_name,
        "model_name" => $model_name,
        "category_name" => $category_name
    ],

    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => ceil($total / $limit)
    ],

    "data" => $data
]);
exit;