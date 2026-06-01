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
if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
 $page             = (int)($_GET['page'] ?? 1);
 $limit            = (int)($_GET['limit'] ?? 10);
 $q                = clean($_GET['q'] ?? '');
 $store_id         = (int)($_GET['store_id'] ?? 0);
 $product_model_id = (int)($_GET['product_model_id'] ?? 0);
 $stock_status     = clean($_GET['stock_status'] ?? '');
 $sort_by          = clean($_GET['sort_by'] ?? 'product_model_id');
 $sort_order       = strtolower(clean($_GET['sort_order'] ?? 'asc'));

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
    'product_model_id'     => 's.product_model_id',
    'model_name'           => 'pm.model_name',
    'store_name'           => 'st.store_name',
    'supplier_name'        => 'supplier_name',
    'current_total_qty'    => 'current_total_qty',
    'current_in_stock_qty' => 'current_in_stock_qty',
    'current_sold_qty'     => 'current_sold_qty',
    'current_damaged_qty'  => 'current_damaged_qty',
    'transferred_out_qty'  => 'transferred_out_qty',
    'transferred_in_qty'   => 'transferred_in_qty'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'product_model_id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'asc';
}

 $orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   OPTIONAL REFERENCE CHECKS
========================= */
try {
    if ($store_id > 0) {
        $stmt = $pdo->prepare("SELECT id FROM stores WHERE id = ? LIMIT 1");
        $stmt->execute([$store_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "store_id not found");
        }
    }

    if ($product_model_id > 0) {
        $stmt = $pdo->prepare("SELECT id FROM product_models WHERE id = ? LIMIT 1");
        $stmt->execute([$product_model_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "product_model_id not found");
        }
    }
} catch (Throwable $e) {
    fail(500, "Failed to verify filters", ["error" => $e->getMessage()]);
}

/* =========================
   BUILD WHERE
========================= */
 $where = [];
 $params = [];

if ($store_id > 0) {
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

if ($product_model_id > 0) {
    $where[] = "s.product_model_id = :product_model_id";
    $params[':product_model_id'] = $product_model_id;
}

if ($stock_status !== '') {
    $where[] = "s.stock_status = :stock_status";
    $params[':stock_status'] = $stock_status;
}

if ($q !== '') {
    $qValue = '%' . $q . '%';
    $where[] = "(
        CAST(s.product_model_id AS CHAR) LIKE :q_product_model_id OR
        pm.model_name LIKE :q_model_name OR
        st.store_name LIKE :q_store_name OR
        sup.supplier_name LIKE :q_supplier_name OR
        s.barcode LIKE :q_barcode OR
        s.imei_no LIKE :q_imei_no OR
        s.serial_no LIKE :q_serial_no
    )";
    $params[':q_product_model_id'] = $qValue;
    $params[':q_model_name'] = $qValue;
    $params[':q_store_name'] = $qValue;
    $params[':q_supplier_name'] = $qValue;
    $params[':q_barcode'] = $qValue;
    $params[':q_imei_no'] = $qValue;
    $params[':q_serial_no'] = $qValue;
}

 $whereSql = '';
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   TRANSFER FILTER SQL PARTS
========================= */
 $transferWhere = [];
 $transferParams = [];

if ($store_id > 0) {
    // ✅ TWEAK: Split into two unique parameter names to be absolutely bulletproof on all PDO drivers
    $transferWhere[] = "(t.from_store_id = :t_from_store_id OR t.to_store_id = :t_to_store_id)";
    $transferParams[':t_from_store_id'] = $store_id;
    $transferParams[':t_to_store_id'] = $store_id;
}

if ($product_model_id > 0) {
    $transferWhere[] = "s2.product_model_id = :t_product_model_id";
    $transferParams[':t_product_model_id'] = $product_model_id;
}

if ($q !== '') {
    $qValue = '%' . $q . '%';
    $transferWhere[] = "(
        CAST(s2.product_model_id AS CHAR) LIKE :t_q_product_model_id OR
        pm2.model_name LIKE :t_q_model_name OR
        fs.store_name LIKE :t_q_from_store_name OR
        ts.store_name LIKE :t_q_to_store_name OR
        s2.barcode LIKE :t_q_barcode OR
        s2.imei_no LIKE :t_q_imei_no OR
        s2.serial_no LIKE :t_q_serial_no
    )";
    $transferParams[':t_q_product_model_id'] = $qValue;
    $transferParams[':t_q_model_name'] = $qValue;
    $transferParams[':t_q_from_store_name'] = $qValue;
    $transferParams[':t_q_to_store_name'] = $qValue;
    $transferParams[':t_q_barcode'] = $qValue;
    $transferParams[':t_q_imei_no'] = $qValue;
    $transferParams[':t_q_serial_no'] = $qValue;
}

 $transferWhereSql = '';
if (!empty($transferWhere)) {
    $transferWhereSql = "WHERE " . implode(" AND ", $transferWhere);
}

/* =========================
   SUMMARY
========================= */
try {
    $summarySql = "
        SELECT
            COUNT(*) AS total_rows,
            COALESCE(SUM(s.quantity), 0) AS total_stock_qty,
            COALESCE(SUM(CASE WHEN s.stock_status = 'in_stock' THEN s.quantity ELSE 0 END), 0) AS total_in_stock_qty,
            COALESCE(SUM(CASE WHEN s.stock_status = 'sold' THEN 1 ELSE 0 END), 0) AS total_sold_qty,
            COALESCE(SUM(CASE WHEN s.stock_status = 'damaged' THEN 1 ELSE 0 END), 0) AS total_damaged_qty
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN stores st ON st.id = s.store_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        $whereSql
    ";

    // 👇 TEMPORARY DEBUG: Check your PHP error.log after reloading!
    error_log("=== SUMMARY SQL ===\n" . $summarySql . "\n=== PARAMS ===\n" . print_r($params, true));

    $stmt = $pdo->prepare($summarySql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);

    $transferSummarySql = "
        SELECT
            COUNT(*) AS total_transferred_qty
        FROM stock_transfers t
        INNER JOIN stock s2 ON s2.id = t.stock_id
        LEFT JOIN product_models pm2 ON pm2.id = s2.product_model_id
        LEFT JOIN stores fs ON fs.id = t.from_store_id
        LEFT JOIN stores ts ON ts.id = t.to_store_id
        $transferWhereSql
        " . ($transferWhereSql === '' ? 'WHERE' : 'AND') . " t.status = 'completed'
    ";

    error_log("=== TRANSFER SQL ===\n" . $transferSummarySql . "\n=== TRANSFER PARAMS ===\n" . print_r($transferParams, true));

    $stmt = $pdo->prepare($transferSummarySql);
    foreach ($transferParams as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $totalTransferredQty = (int)$stmt->fetchColumn();

    $summary['total_transferred_qty'] = (string)$totalTransferredQty;

} catch (Throwable $e) {
    fail(500, "Failed to fetch stock summary", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   TOTAL GROUP COUNT
========================= */
try {
    $countSql = "
        SELECT COUNT(*) AS total
        FROM (
            SELECT
                s.product_model_id,
                s.store_id
            FROM stock s
            LEFT JOIN product_models pm ON pm.id = s.product_model_id
            LEFT JOIN stores st ON st.id = s.store_id
            LEFT JOIN suppliers sup ON sup.id = s.supplier_id
            $whereSql
            GROUP BY s.product_model_id, s.store_id
        ) x
    ";

    $stmt = $pdo->prepare($countSql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (Throwable $e) {
    fail(500, "Failed to fetch stock report total", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH LIST
========================= */
try {
    $sql = "
        SELECT
            s.product_model_id,
            pm.model_name,
            s.store_id,
            st.store_name,
            MAX(s.supplier_id) AS supplier_id,
            MAX(sup.supplier_name) AS supplier_name,

            COALESCE(SUM(s.quantity), 0) AS current_total_qty,
            COALESCE(SUM(CASE WHEN s.stock_status = 'in_stock' THEN s.quantity ELSE 0 END), 0) AS current_in_stock_qty,
            COALESCE(SUM(CASE WHEN s.stock_status = 'sold' THEN 1 ELSE 0 END), 0) AS current_sold_qty,
            COALESCE(SUM(CASE WHEN s.stock_status = 'damaged' THEN 1 ELSE 0 END), 0) AS current_damaged_qty,

            (
                SELECT COUNT(*)
                FROM stock_transfers t_out
                INNER JOIN stock s_out ON s_out.id = t_out.stock_id
                WHERE t_out.status = 'completed'
                  AND s_out.product_model_id = s.product_model_id
                  AND t_out.from_store_id = s.store_id
            ) AS transferred_out_qty,

            (
                SELECT COUNT(*)
                FROM stock_transfers t_in
                INNER JOIN stock s_in ON s_in.id = t_in.stock_id
                WHERE t_in.status = 'completed'
                  AND s_in.product_model_id = s.product_model_id
                  AND t_in.to_store_id = s.store_id
            ) AS transferred_in_qty

        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN stores st ON st.id = s.store_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        $whereSql
        GROUP BY s.product_model_id, s.store_id, pm.model_name, st.store_name
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Stocks report fetched successfully",
        "summary" => [
            "total_rows"            => (int)($summary['total_rows'] ?? 0),
            "total_stock_qty"       => (string)($summary['total_stock_qty'] ?? '0'),
            "total_in_stock_qty"    => (string)($summary['total_in_stock_qty'] ?? '0'),
            "total_sold_qty"        => (string)($summary['total_sold_qty'] ?? '0'),
            "total_damaged_qty"     => (string)($summary['total_damaged_qty'] ?? '0'),
            "total_transferred_qty" => (string)($summary['total_transferred_qty'] ?? '0')
        ],
        "filters" => [
            "q"                => $q !== '' ? $q : null,
            "store_id"         => $store_id > 0 ? $store_id : null,
            "product_model_id" => $product_model_id > 0 ? $product_model_id : null,
            "stock_status"     => $stock_status !== '' ? $stock_status : null,
            "sort_by"          => $sort_by,
            "sort_order"       => $sort_order
        ],
        "pagination" => [
            "page"        => $page,
            "limit"       => $limit,
            "total"       => $total,
            "total_pages" => $total > 0 ? (int)ceil($total / $limit) : 0
        ],
        "data" => $rows
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    fail(500, "Failed to fetch stocks report", [
        "error" => $e->getMessage()
    ]);
}