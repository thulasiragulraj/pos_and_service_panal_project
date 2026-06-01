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
$authUser = require_role(['admin', 'manager', 'sales']);

$role = $authUser['role'] ?? '';
$my_store_id = (int)($authUser['store_id'] ?? 0);

/* =========================
   INPUTS
========================= */
$page            = (int)($_GET['page'] ?? 1);
$limit           = (int)($_GET['limit'] ?? 10);
$q               = clean($_GET['q'] ?? '');
$product_model_id= (int)($_GET['product_model_id'] ?? 0);
$model_name      = clean($_GET['model_name'] ?? '');
$stock_status    = clean($_GET['stock_status'] ?? '');
$store_id        = (int)($_GET['store_id'] ?? 0);   // admin-only filter
$sort_by         = clean($_GET['sort_by'] ?? 'id');
$sort_order      = strtolower(clean($_GET['sort_order'] ?? 'desc'));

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
$allowedSortByDetailed = [
    'id'               => 's.id',
    'product_model_id' => 's.product_model_id',
    'supplier_id'      => 's.supplier_id',
    'store_id'         => 's.store_id',
    'imei_no'          => 's.imei_no',
    'serial_no'        => 's.serial_no',
    'barcode'          => 's.barcode',
    'quantity'         => 's.quantity',
    'purchase_price'   => 's.purchase_price',
    'sale_price'       => 's.sale_price',
    'gst'              => 's.gst',
    'stock_status'     => 's.stock_status',
    'added_on'         => 's.added_on',
    'created_at'       => 's.created_at',
    'model_name'       => 'pm.model_name',
    'supplier_name'    => 'sup.supplier_name',
    'store_name'       => 'st.store_name'
];

$allowedSortBySummary = [
    'product_model_id'  => 's.product_model_id',
    'model_name'        => 'pm.model_name',
    'supplier_name'     => 'sup.supplier_name',
    'store_name'        => 'st.store_name',
    'in_stock_quantity' => 'in_stock_quantity'
];

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

/* =========================
   q-BASED SUMMARY CHECK
   q contains product_model_id or model_name => summary mode
========================= */
$qMatchesProductModel = false;

if ($q !== '') {
    try {
        $checkSql = "
            SELECT 1
            FROM stock s
            LEFT JOIN product_models pm ON pm.id = s.product_model_id
            WHERE (
                CAST(s.product_model_id AS CHAR) = :exact_q
                OR pm.model_name LIKE :model_q
            )
        ";

        if (in_array($role, ['manager', 'sales'], true)) {
            $checkSql .= " AND s.store_id = :check_my_store_id";
        } elseif ($role === 'admin' && $store_id > 0) {
            $checkSql .= " AND s.store_id = :check_store_id";
        }

        $checkSql .= " LIMIT 1";

        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->bindValue(':exact_q', $q, PDO::PARAM_STR);
        $checkStmt->bindValue(':model_q', '%' . $q . '%', PDO::PARAM_STR);

        if (in_array($role, ['manager', 'sales'], true)) {
            $checkStmt->bindValue(':check_my_store_id', $my_store_id, PDO::PARAM_INT);
        } elseif ($role === 'admin' && $store_id > 0) {
            $checkStmt->bindValue(':check_store_id', $store_id, PDO::PARAM_INT);
        }

        $checkStmt->execute();
        $qMatchesProductModel = (bool)$checkStmt->fetchColumn();
    } catch (PDOException $e) {
        fail(500, "Failed to check q summary mode", [
            "error" => $e->getMessage()
        ]);
    }
}

/* =========================
   MODE DECISION
========================= */
$isSummaryMode = false;
if ($product_model_id > 0 || $model_name !== '' || $qMatchesProductModel) {
    $isSummaryMode = true;
}

/* =========================
   COMMON WHERE
========================= */
$where = [];
$params = [];

/* role based store filter */
if (in_array($role, ['manager', 'sales'], true)) {
    $where[] = "s.store_id = :my_store_id";
    $params[':my_store_id'] = $my_store_id;
}

/* admin store filter only */
if ($role === 'admin' && $store_id > 0) {
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

/* specific filters */
if ($product_model_id > 0) {
    $where[] = "s.product_model_id = :product_model_id";
    $params[':product_model_id'] = $product_model_id;
}

if ($model_name !== '') {
    $where[] = "pm.model_name LIKE :model_name";
    $params[':model_name'] = "%" . $model_name . "%";
}

if ($stock_status !== '') {
    $where[] = "s.stock_status = :stock_status";
    $params[':stock_status'] = $stock_status;
}

/* q search */
if ($q !== '') {
    if ($isSummaryMode) {
        $where[] = "(
            CAST(s.product_model_id AS CHAR) LIKE :q_product_model_id
            OR pm.model_name LIKE :q_model_name
            OR CAST(s.id AS CHAR) LIKE :q_id
            OR CAST(s.supplier_id AS CHAR) LIKE :q_supplier_id
            OR CAST(s.store_id AS CHAR) LIKE :q_store_id
            OR s.imei_no LIKE :q_imei
            OR s.serial_no LIKE :q_serial
            OR s.barcode LIKE :q_barcode
            OR CAST(s.quantity AS CHAR) LIKE :q_quantity
            OR CAST(s.purchase_price AS CHAR) LIKE :q_purchase_price
            OR CAST(s.sale_price AS CHAR) LIKE :q_sale_price
            OR CAST(s.gst AS CHAR) LIKE :q_gst
            OR s.stock_status LIKE :q_stock_status
            OR CAST(s.added_on AS CHAR) LIKE :q_added_on
            OR CAST(s.created_at AS CHAR) LIKE :q_created_at
            OR sup.supplier_name LIKE :q_supplier_name
            OR st.store_name LIKE :q_store_name
        )";
    } else {
        $where[] = "(
            CAST(s.id AS CHAR) LIKE :q_id
            OR CAST(s.product_model_id AS CHAR) LIKE :q_product_model_id
            OR CAST(s.supplier_id AS CHAR) LIKE :q_supplier_id
            OR CAST(s.store_id AS CHAR) LIKE :q_store_id
            OR s.imei_no LIKE :q_imei
            OR s.serial_no LIKE :q_serial
            OR s.barcode LIKE :q_barcode
            OR CAST(s.quantity AS CHAR) LIKE :q_quantity
            OR CAST(s.purchase_price AS CHAR) LIKE :q_purchase_price
            OR CAST(s.sale_price AS CHAR) LIKE :q_sale_price
            OR CAST(s.gst AS CHAR) LIKE :q_gst
            OR s.stock_status LIKE :q_stock_status
            OR CAST(s.added_on AS CHAR) LIKE :q_added_on
            OR CAST(s.created_at AS CHAR) LIKE :q_created_at
            OR pm.model_name LIKE :q_model_name
            OR sup.supplier_name LIKE :q_supplier_name
            OR st.store_name LIKE :q_store_name
        )";
    }

    $qValue = "%" . $q . "%";
    $params[':q_id'] = $qValue;
    $params[':q_product_model_id'] = $qValue;
    $params[':q_supplier_id'] = $qValue;
    $params[':q_store_id'] = $qValue;
    $params[':q_imei'] = $qValue;
    $params[':q_serial'] = $qValue;
    $params[':q_barcode'] = $qValue;
    $params[':q_quantity'] = $qValue;
    $params[':q_purchase_price'] = $qValue;
    $params[':q_sale_price'] = $qValue;
    $params[':q_gst'] = $qValue;
    $params[':q_stock_status'] = $qValue;
    $params[':q_added_on'] = $qValue;
    $params[':q_created_at'] = $qValue;
    $params[':q_model_name'] = $qValue;
    $params[':q_supplier_name'] = $qValue;
    $params[':q_store_name'] = $qValue;
}

$whereSql = "";
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================================================
   SUMMARY MODE
========================================================= */
if ($isSummaryMode) {

    if (!array_key_exists($sort_by, $allowedSortBySummary)) {
        $sort_by = 'product_model_id';
    }

    $orderBySql = $allowedSortBySummary[$sort_by] . ' ' . strtoupper($sort_order);

    try {
        $countSql = "
            SELECT COUNT(*) AS total
            FROM (
                SELECT 
                    s.product_model_id
                FROM stock s
                LEFT JOIN product_models pm ON pm.id = s.product_model_id
                LEFT JOIN suppliers sup ON sup.id = s.supplier_id
                LEFT JOIN stores st ON st.id = s.store_id
                $whereSql
                GROUP BY s.product_model_id, pm.model_name, sup.supplier_name, st.store_name
            ) x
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
        fail(500, "Failed to fetch summary total", [
            "error" => $e->getMessage()
        ]);
    }

    try {
        $sql = "
            SELECT
                s.product_model_id,
                pm.model_name AS product_model_name,
                sup.supplier_name,
                st.store_name,
                SUM(CASE WHEN s.stock_status = 'in_stock' THEN s.quantity ELSE 0 END) AS in_stock_quantity
            FROM stock s
            LEFT JOIN product_models pm ON pm.id = s.product_model_id
            LEFT JOIN suppliers sup ON sup.id = s.supplier_id
            LEFT JOIN stores st ON st.id = s.store_id
            $whereSql
            GROUP BY s.product_model_id, pm.model_name, sup.supplier_name, st.store_name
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

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        fail(500, "Failed to fetch stock summary", [
            "error" => $e->getMessage()
        ]);
    }

    $totalPages = $total > 0 ? (int)ceil($total / $limit) : 0;

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Stock summary fetched successfully",
        "mode" => "summary",
        "user" => [
            "id" => $authUser['id'] ?? null,
            "name" => $authUser['name'] ?? '',
            "role" => $authUser['role'] ?? '',
            "store_id" => $authUser['store_id'] ?? null
        ],
        "filters" => [
            "q" => $q,
            "product_model_id" => $product_model_id > 0 ? $product_model_id : null,
            "model_name" => $model_name !== '' ? $model_name : null,
            "stock_status" => $stock_status !== '' ? $stock_status : null,
            "store_id" => $role === 'admin' && $store_id > 0 ? $store_id : null,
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
}

/* =========================================================
   DETAILED MODE
========================================================= */
if (!array_key_exists($sort_by, $allowedSortByDetailed)) {
    $sort_by = 'id';
}

$orderBySql = $allowedSortByDetailed[$sort_by] . ' ' . strtoupper($sort_order);

try {
    $countSql = "
        SELECT COUNT(*) AS total
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        LEFT JOIN stores st ON st.id = s.store_id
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
    fail(500, "Failed to fetch total count", [
        "error" => $e->getMessage()
    ]);
}

try {
    $sql = "
        SELECT
            s.id,
            s.product_model_id,
            pm.model_name AS product_model_name,
            s.supplier_id,
            sup.supplier_name,
            s.store_id,
            st.store_name,
            s.imei_no,
            s.serial_no,
            s.barcode,
            s.quantity,
            s.purchase_price,
            s.sale_price,
            s.gst,
            s.stock_status,
            s.added_on,
            s.created_at
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        LEFT JOIN stores st ON st.id = s.store_id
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

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    fail(500, "Failed to fetch stock list", [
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
    "message" => "Stock list fetched successfully",
    "mode" => "detailed",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? '',
        "store_id" => $authUser['store_id'] ?? null
    ],
    "filters" => [
        "q" => $q,
        "product_model_id" => $product_model_id > 0 ? $product_model_id : null,
        "model_name" => $model_name !== '' ? $model_name : null,
        "stock_status" => $stock_status !== '' ? $stock_status : null,
        "store_id" => $role === 'admin' && $store_id > 0 ? $store_id : null,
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