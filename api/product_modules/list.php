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
   AUTH CHECK - ALL ROLES
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

/* =========================
   INPUTS
========================= */
$page       = (int)($_GET['page'] ?? 1);
$limit      = (int)($_GET['limit'] ?? 10);
$q          = clean($_GET['q'] ?? '');
$brand_id   = (int)($_GET['brand_id'] ?? 0);
$color      = clean($_GET['color'] ?? '');
$ram        = clean($_GET['ram'] ?? '');
$storage    = clean($_GET['storage'] ?? '');
$sort_by    = clean($_GET['sort_by'] ?? 'id');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   PAGINATION VALIDATION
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

$offset = ($page - 1) * $limit;

/* =========================
   FILTER NORMALIZATION
========================= */
$color   = ($color === '') ? null : $color;
$ram     = ($ram === '') ? null : $ram;
$storage = ($storage === '') ? null : $storage;

/* =========================
   SORT VALIDATION
========================= */
$allowedSortBy = [
    'id'             => 'pm.id',
    'brand_name'     => 'b.brand_name',
    'model_name'     => 'pm.model_name',
    'color'          => 'pm.color',
    'ram'            => 'pm.ram',
    'storage'        => 'pm.storage',
    'purchase_price' => 'pm.purchase_price',
    'sale_price'     => 'pm.sale_price',
    'gst'            => 'pm.gst',
    'reorder_level'  => 'pm.reorder_level',
    'created_at'     => 'pm.created_at'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   BRAND CHECK (OPTIONAL)
========================= */
if ($brand_id > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, brand_name
            FROM brands
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$brand_id]);
        $brand = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$brand) {
            fail(404, "Selected brand not found");
        }
    } catch (PDOException $e) {
        fail(500, "Failed to verify brand", [
            "error" => $e->getMessage()
        ]);
    }
}

/* =========================
   BUILD WHERE
========================= */
$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(
        b.brand_name LIKE :q_brand OR
        pm.model_name LIKE :q_model OR
        pm.color LIKE :q_color OR
        pm.ram LIKE :q_ram OR
        pm.storage LIKE :q_storage OR
        CAST(pm.purchase_price AS CHAR) LIKE :q_purchase_price OR
        CAST(pm.sale_price AS CHAR) LIKE :q_sale_price OR
        CAST(pm.gst AS CHAR) LIKE :q_gst OR
        CAST(pm.reorder_level AS CHAR) LIKE :q_reorder_level
    )";

    $searchValue = "%" . $q . "%";
    $params[':q_brand'] = $searchValue;
    $params[':q_model'] = $searchValue;
    $params[':q_color'] = $searchValue;
    $params[':q_ram'] = $searchValue;
    $params[':q_storage'] = $searchValue;
    $params[':q_purchase_price'] = $searchValue;
    $params[':q_sale_price'] = $searchValue;
    $params[':q_gst'] = $searchValue;
    $params[':q_reorder_level'] = $searchValue;
}

if ($brand_id > 0) {
    $where[] = "pm.brand_id = :brand_id";
    $params[':brand_id'] = $brand_id;
}

if ($color !== null) {
    $where[] = "pm.color = :color";
    $params[':color'] = $color;
}

if ($ram !== null) {
    $where[] = "pm.ram = :ram";
    $params[':ram'] = $ram;
}

if ($storage !== null) {
    $where[] = "pm.storage = :storage";
    $params[':storage'] = $storage;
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
        FROM product_models pm
        INNER JOIN brands b ON b.id = pm.brand_id
        $whereSql
    ";

    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        if ($key === ':brand_id') {
            $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
    fail(500, "Failed to fetch total count", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH LIST
========================= */
try {
    $sql = "
        SELECT
            pm.id,
            pm.brand_id,
            b.brand_name,
            pm.model_name,
            pm.color,
            pm.ram,
            pm.storage,
            pm.purchase_price,
            pm.sale_price,
            pm.gst,
            pm.reorder_level,
            pm.created_at
        FROM product_models pm
        INNER JOIN brands b ON b.id = pm.brand_id
        $whereSql
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        if ($key === ':brand_id') {
            $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    fail(500, "Failed to fetch product models list", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PAGINATION DATA
========================= */
$totalPages = $total > 0 ? (int)ceil($total / $limit) : 0;

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Product models list fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "filters" => [
        "q" => $q,
        "brand_id" => $brand_id > 0 ? $brand_id : null,
        "color" => $color,
        "ram" => $ram,
        "storage" => $storage,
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