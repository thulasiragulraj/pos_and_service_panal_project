<?php
/* =========================
   HEADERS + CORS
========================= */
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
    header("Content-Type: application/json; charset=utf-8");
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
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   AUTH CHECK
========================= */
$authUser = require_role(['admin', 'manager']);

$role = $authUser['role'] ?? '';
$my_store_id = (int)($authUser['store_id'] ?? 0);

/* =========================
   INPUTS
========================= */
$q          = clean($_GET['q'] ?? '');
$store_id   = (int)($_GET['store_id'] ?? 0);         // admin only
$store_name = clean($_GET['store_name'] ?? '');      // admin only
$stock_status = clean($_GET['stock_status'] ?? '');
$sort_by    = clean($_GET['sort_by'] ?? 'id');
$sort_order = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   SORT VALIDATION
========================= */
$allowedSortBy = [
    'id'               => 's.id',
    'product_model_id' => 's.product_model_id',
    'product_model_name' => 'pm.model_name',
    'supplier_id'      => 's.supplier_id',
    'supplier_name'    => 'sup.supplier_name',
    'store_id'         => 's.store_id',
    'store_name'       => 'st.store_name',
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
    'in_stock_quantity'=> 'in_stock_quantity'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   OPTIONAL STORE NAME -> STORE ID
   admin only
========================= */
if ($role === 'admin' && $store_id <= 0 && $store_name !== '') {
    try {
        $storeStmt = $pdo->prepare("
            SELECT id
            FROM stores
            WHERE store_name LIKE :store_name
            LIMIT 1
        ");
        $storeStmt->bindValue(':store_name', $store_name, PDO::PARAM_STR);
        $storeStmt->execute();
        $matchedStoreId = (int)$storeStmt->fetchColumn();

        if ($matchedStoreId <= 0) {
            fail(404, "Store not found");
        }

        $store_id = $matchedStoreId;
    } catch (PDOException $e) {
        fail(500, "Failed to verify store", [
            "error" => $e->getMessage()
        ]);
    }
}

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

/* manager -> own store only */
if ($role === 'manager') {
    $where[] = "s.store_id = :my_store_id";
    $params[':my_store_id'] = $my_store_id;
}

/* admin -> optional store filter */
if ($role === 'admin' && $store_id > 0) {
    $where[] = "s.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

/* stock_status filter */
if ($stock_status !== '') {
    $where[] = "s.stock_status = :stock_status";
    $params[':stock_status'] = $stock_status;
}

/* q search */
if ($q !== '') {
    $where[] = "(
        CAST(s.id AS CHAR) LIKE :q_id OR
        CAST(s.product_model_id AS CHAR) LIKE :q_product_model_id OR
        pm.model_name LIKE :q_model_name OR
        CAST(s.supplier_id AS CHAR) LIKE :q_supplier_id OR
        sup.supplier_name LIKE :q_supplier_name OR
        CAST(s.store_id AS CHAR) LIKE :q_store_id OR
        st.store_name LIKE :q_store_name OR
        s.imei_no LIKE :q_imei OR
        s.serial_no LIKE :q_serial OR
        s.barcode LIKE :q_barcode OR
        CAST(s.quantity AS CHAR) LIKE :q_quantity OR
        CAST(s.purchase_price AS CHAR) LIKE :q_purchase_price OR
        CAST(s.sale_price AS CHAR) LIKE :q_sale_price OR
        CAST(s.gst AS CHAR) LIKE :q_gst OR
        s.stock_status LIKE :q_stock_status OR
        CAST(s.added_on AS CHAR) LIKE :q_added_on OR
        CAST(s.created_at AS CHAR) LIKE :q_created_at
    )";

    $qValue = '%' . $q . '%';
    $params[':q_id'] = $qValue;
    $params[':q_product_model_id'] = $qValue;
    $params[':q_model_name'] = $qValue;
    $params[':q_supplier_id'] = $qValue;
    $params[':q_supplier_name'] = $qValue;
    $params[':q_store_id'] = $qValue;
    $params[':q_store_name'] = $qValue;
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
}

$whereSql = "";
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   FETCH DATA
   overall in_stock quantity per product_model_id per store
========================= */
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
            s.created_at,
            (
                SELECT COALESCE(SUM(s2.quantity), 0)
                FROM stock s2
                WHERE s2.product_model_id = s.product_model_id
                  AND s2.store_id = s.store_id
                  AND s2.stock_status = 'in_stock'
            ) AS in_stock_quantity
        FROM stock s
        LEFT JOIN product_models pm ON pm.id = s.product_model_id
        LEFT JOIN suppliers sup ON sup.id = s.supplier_id
        LEFT JOIN stores st ON st.id = s.store_id
        $whereSql
        ORDER BY $orderBySql
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            is_int($value) ? (int)$value : $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Failed to download stock data", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   CSV FILE NAME
========================= */
$fileParts = ['stock_export'];

if ($role === 'manager') {
    $fileParts[] = 'store_' . $my_store_id;
} elseif ($role === 'admin' && $store_id > 0) {
    $fileParts[] = 'store_' . $store_id;
}

$fileParts[] = date('Ymd_His');
$fileName = implode('_', $fileParts) . '.csv';

/* =========================
   CSV OUTPUT
========================= */
header("Content-Type: text/csv; charset=utf-8");
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen('php://output', 'w');

if ($output === false) {
    fail(500, "Unable to open output stream");
}

/* UTF-8 BOM for Excel */
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

/* CSV Header */
fputcsv($output, [
    'id',
    'product_model_id',
    'product_model_name',
    'supplier_id',
    'supplier_name',
    'store_id',
    'store_name',
    'imei_no',
    'serial_no',
    'barcode',
    'quantity',
    'purchase_price',
    'sale_price',
    'gst',
    'stock_status',
    'added_on',
    'created_at',
    'in_stock_quantity'
]);

/* CSV Rows */
foreach ($rows as $row) {
    fputcsv($output, [
        $row['id'] ?? '',
        $row['product_model_id'] ?? '',
        $row['product_model_name'] ?? '',
        $row['supplier_id'] ?? '',
        $row['supplier_name'] ?? '',
        $row['store_id'] ?? '',
        $row['store_name'] ?? '',
        $row['imei_no'] ?? '',
        $row['serial_no'] ?? '',
        $row['barcode'] ?? '',
        $row['quantity'] ?? '',
        $row['purchase_price'] ?? '',
        $row['sale_price'] ?? '',
        $row['gst'] ?? '',
        $row['stock_status'] ?? '',
        $row['added_on'] ?? '',
        $row['created_at'] ?? '',
        $row['in_stock_quantity'] ?? 0
    ]);
}

fclose($output);
exit;