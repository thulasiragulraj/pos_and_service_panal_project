<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method only"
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
   AUTH CHECK
========================= */
$authUser = require_role(['sales', 'manager']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

$userId      = (int)($authUser['id'] ?? 0);
$userRole    = clean($authUser['role'] ?? '');
$userStoreId = (int)($authUser['store_id'] ?? 0);

/* =========================
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* =========================
   REQUIRED ID
========================= */
$id = isset($data['id']) ? (int)$data['id'] : 0;

if ($id <= 0) {
    fail(422, "id is required");
}

/* =========================
   FETCH EXISTING REQUEST
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT cr.*
        FROM customer_requests cr
        WHERE cr.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        fail(404, "Customer request not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch customer request", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   ACCESS RULE
========================= */
if ($userRole === 'sales') {
    if ((int)($existing['created_by'] ?? 0) !== $userId) {
        fail(403, "You can update only your own customer requests");
    }

    if ($userStoreId <= 0) {
        fail(403, "Sales user store is not mapped");
    }

    if ((int)($existing['store_id'] ?? 0) !== $userStoreId) {
        fail(403, "You can update only requests from your own store");
    }
}

/* =========================
   MERGE INPUTS WITH EXISTING
========================= */
$customer_id = array_key_exists('customer_id', $data)
    ? (($data['customer_id'] === '' || $data['customer_id'] === null) ? null : (int)$data['customer_id'])
    : ((isset($existing['customer_id']) && $existing['customer_id'] !== null) ? (int)$existing['customer_id'] : null);

$customer_name = array_key_exists('customer_name', $data)
    ? clean($data['customer_name'])
    : clean($existing['customer_name'] ?? '');

$phone = array_key_exists('phone', $data)
    ? clean($data['phone'])
    : clean($existing['phone'] ?? '');

$address = array_key_exists('address', $data)
    ? clean($data['address'])
    : clean($existing['address'] ?? '');

$product_model_id = array_key_exists('product_model_id', $data)
    ? (int)$data['product_model_id']
    : (int)($existing['product_model_id'] ?? 0);

$quantity = array_key_exists('quantity', $data)
    ? (int)$data['quantity']
    : (int)($existing['quantity'] ?? 0);

$request_date = array_key_exists('request_date', $data)
    ? clean($data['request_date'])
    : clean($existing['request_date'] ?? '');

$store_id = array_key_exists('store_id', $data)
    ? (int)$data['store_id']
    : (int)($existing['store_id'] ?? 0);

$status = array_key_exists('status', $data)
    ? strtolower(clean($data['status']))
    : strtolower(clean($existing['status'] ?? 'pending'));

$notes = array_key_exists('notes', $data)
    ? clean($data['notes'])
    : clean($existing['notes'] ?? '');

$barcode = array_key_exists('barcode', $data)
    ? clean($data['barcode'])
    : clean($existing['barcode'] ?? '');

$serial_no = array_key_exists('serial_no', $data)
    ? clean($data['serial_no'])
    : clean($existing['serial_no'] ?? '');

$imei_no = array_key_exists('imei_no', $data)
    ? clean($data['imei_no'])
    : clean($existing['imei_no'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($customer_name === '') {
    fail(422, "customer_name is required");
}

if (mb_strlen($customer_name) < 2 || mb_strlen($customer_name) > 100) {
    fail(422, "customer_name must be between 2 and 100 characters");
}

if ($phone === '') {
    fail(422, "phone is required");
}

if (!preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) {
    fail(422, "phone format is invalid");
}

if ($address === '') {
    fail(422, "address is required");
}

if (mb_strlen($address) > 1000) {
    fail(422, "address is too long");
}

if ($product_model_id <= 0) {
    fail(422, "product_model_id is required");
}

if ($quantity <= 0) {
    fail(422, "quantity must be greater than 0");
}

if ($request_date === '') {
    fail(422, "request_date is required");
}

$dateObj = DateTime::createFromFormat('Y-m-d', $request_date);
if (!$dateObj || $dateObj->format('Y-m-d') !== $request_date) {
    fail(422, "request_date must be in Y-m-d format");
}

if ($store_id <= 0) {
    fail(422, "Valid store_id is required");
}

$allowedStatus = ['pending', 'ordered', 'completed', 'cancelled'];
if (!in_array($status, $allowedStatus, true)) {
    fail(422, "status must be pending, ordered, completed, or cancelled");
}

if ($notes !== '' && mb_strlen($notes) > 2000) {
    fail(422, "notes is too long");
}

if ($barcode !== '' && mb_strlen($barcode) > 50) {
    fail(422, "barcode is too long");
}

if ($serial_no !== '' && mb_strlen($serial_no) > 50) {
    fail(422, "serial_no is too long");
}

if ($imei_no !== '' && mb_strlen($imei_no) > 50) {
    fail(422, "imei_no is too long");
}

/* =========================
   SALES STORE RESTRICTION
========================= */
if ($userRole === 'sales') {
    if ($store_id !== $userStoreId) {
        fail(403, "Sales can update customer request only for own store");
    }
}

/* =========================
   PREVENT COMPLETED -> OTHER STATUS
========================= */
$oldStatus = strtolower(clean($existing['status'] ?? 'pending'));
if ($oldStatus === 'completed' && $status !== 'completed') {
    fail(422, "Completed request cannot be changed to another status");
}

/* =========================
   OPTIONAL CUSTOMER VALIDATION
========================= */
if ($customer_id !== null && $customer_id > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM customers
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$customer_id]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            fail(422, "Invalid customer_id");
        }
    } catch (PDOException $e) {
        fail(500, "Failed to verify customer", [
            "error" => $e->getMessage()
        ]);
    }
} else {
    $customer_id = null;
}

/* =========================
   STORE VALIDATION
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id, store_name
        FROM stores
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$store_id]);
    $store = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$store) {
        fail(422, "Invalid store_id");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify store", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PRODUCT MODEL VALIDATION
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            pm.id,
            pm.model_name,
            pm.sale_price
        FROM product_models pm
        WHERE pm.id = ?
        LIMIT 1
    ");
    $stmt->execute([$product_model_id]);
    $productModel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$productModel) {
        fail(422, "Invalid product_model_id");
    }

    $requested_product = clean($productModel['model_name'] ?? '');
    $sale_price        = (float)($productModel['sale_price'] ?? 0);

    if ($requested_product === '') {
        fail(422, "Product model name not found");
    }

    if ($sale_price <= 0) {
        fail(422, "Sale price not found for selected product model");
    }

    $total_amount = round($sale_price * $quantity, 2);

} catch (PDOException $e) {
    fail(500, "Failed to verify product model", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   GENERAL STOCK CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(quantity), 0) AS in_stock_qty
        FROM stock
        WHERE product_model_id = ?
          AND store_id = ?
          AND stock_status = 'in_stock'
    ");
    $stmt->execute([$product_model_id, $store_id]);
    $inStockQty = (int)$stmt->fetchColumn();

    if ($status !== 'completed') {
        if ($inStockQty <= 0) {
            fail(422, "Selected product is not available in in_stock for this store");
        }

        if ($quantity > $inStockQty) {
            fail(422, "Requested quantity exceeds available in_stock quantity", [
                "available_in_stock_quantity" => $inStockQty
            ]);
        }
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify stock availability", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   COMPLETED STATUS VALIDATION
========================= */
$isCompletingNow = ($oldStatus !== 'completed' && $status === 'completed');

if ($isCompletingNow) {
    if ($barcode === '' && $serial_no === '' && $imei_no === '') {
        fail(422, "When status is completed, barcode or serial_no or imei_no is required");
    }

    if ($quantity !== 1) {
        fail(422, "For completed delivery with unique barcode/serial/imei, quantity must be 1");
    }
}

/* =========================
   TRANSACTION START
========================= */
try {
    $pdo->beginTransaction();

    $matchedStock = null;

    /* =========================
       IF COMPLETING NOW:
       FIND STOCK ITEM AND MARK SOLD
    ========================= */
    if ($isCompletingNow) {
        $conditions = [];
        $params = [
            ':product_model_id' => $product_model_id,
            ':store_id'         => $store_id
        ];

        $idParts = [];

        if ($barcode !== '') {
            $idParts[] = "barcode = :barcode";
            $params[':barcode'] = $barcode;
        }

        if ($serial_no !== '') {
            $idParts[] = "serial_no = :serial_no";
            $params[':serial_no'] = $serial_no;
        }

        if ($imei_no !== '') {
            $idParts[] = "imei_no = :imei_no";
            $params[':imei_no'] = $imei_no;
        }

        if (empty($idParts)) {
            fail(422, "barcode or serial_no or imei_no is required");
        }

        $sql = "
            SELECT *
            FROM stock
            WHERE product_model_id = :product_model_id
              AND store_id = :store_id
              AND stock_status = 'in_stock'
              AND (" . implode(" OR ", $idParts) . ")
            LIMIT 1
            FOR UPDATE
        ";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $matchedStock = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$matchedStock) {
            $pdo->rollBack();
            fail(422, "Matching in_stock product not found for given barcode/serial_no/imei_no in this store");
        }

        $stockId = (int)$matchedStock['id'];

        $stmt = $pdo->prepare("
            UPDATE stock
            SET stock_status = 'sold'
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$stockId]);

        /* Save exact stock identifiers to customer_request */
        $barcode   = clean($matchedStock['barcode'] ?? $barcode);
        $serial_no = clean($matchedStock['serial_no'] ?? $serial_no);
        $imei_no   = clean($matchedStock['imei_no'] ?? $imei_no);
    }

    /* =========================
       UPDATE CUSTOMER REQUEST
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE customer_requests
        SET
            customer_id = :customer_id,
            customer_name = :customer_name,
            phone = :phone,
            address = :address,
            requested_product = :requested_product,
            product_model_id = :product_model_id,
            quantity = :quantity,
            total_amount = :total_amount,
            barcode = :barcode,
            serial_no = :serial_no,
            imei_no = :imei_no,
            request_date = :request_date,
            store_id = :store_id,
            status = :status,
            notes = :notes
        WHERE id = :id
        LIMIT 1
    ");

    if ($customer_id === null) {
        $stmt->bindValue(':customer_id', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':customer_id', $customer_id, PDO::PARAM_INT);
    }

    $stmt->bindValue(':customer_name', $customer_name, PDO::PARAM_STR);
    $stmt->bindValue(':phone', $phone, PDO::PARAM_STR);
    $stmt->bindValue(':address', $address, PDO::PARAM_STR);
    $stmt->bindValue(':requested_product', $requested_product, PDO::PARAM_STR);
    $stmt->bindValue(':product_model_id', $product_model_id, PDO::PARAM_INT);
    $stmt->bindValue(':quantity', $quantity, PDO::PARAM_INT);
    $stmt->bindValue(':total_amount', number_format($total_amount, 2, '.', ''), PDO::PARAM_STR);

    if ($barcode === '') {
        $stmt->bindValue(':barcode', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':barcode', $barcode, PDO::PARAM_STR);
    }

    if ($serial_no === '') {
        $stmt->bindValue(':serial_no', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':serial_no', $serial_no, PDO::PARAM_STR);
    }

    if ($imei_no === '') {
        $stmt->bindValue(':imei_no', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':imei_no', $imei_no, PDO::PARAM_STR);
    }

    $stmt->bindValue(':request_date', $request_date, PDO::PARAM_STR);
    $stmt->bindValue(':store_id', $store_id, PDO::PARAM_INT);
    $stmt->bindValue(':status', $status, PDO::PARAM_STR);

    if ($notes === '') {
        $stmt->bindValue(':notes', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':notes', $notes, PDO::PARAM_STR);
    }

    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    $pdo->commit();

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail(500, "Failed to update customer request", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH UPDATED REQUEST
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            cr.id,
            cr.request_no,
            cr.customer_id,
            cr.customer_name,
            cr.phone,
            cr.address,
            cr.requested_product,
            cr.product_model_id,
            cr.quantity,
            cr.total_amount,
            cr.barcode,
            cr.serial_no,
            cr.imei_no,
            cr.request_date,
            cr.store_id,
            s.store_name,
            cr.status,
            cr.notes,
            cr.created_by,
            u.name AS created_by_name,
            cr.created_at
        FROM customer_requests cr
        LEFT JOIN stores s ON s.id = cr.store_id
        LEFT JOIN users u ON u.id = cr.created_by
        WHERE cr.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $updated = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$updated) {
        fail(500, "Customer request updated but failed to fetch updated data");
    }

    $updated['unit_price'] = number_format($sale_price, 2, '.', '');

} catch (PDOException $e) {
    fail(500, "Failed to fetch updated customer request", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Customer request updated successfully",
    "updated_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? '',
        "store_id" => $authUser['store_id'] ?? null
    ],
    "data" => $updated
], JSON_UNESCAPED_UNICODE);
exit;