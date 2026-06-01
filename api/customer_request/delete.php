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
$authUser = require_role(['manager']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

$userId      = (int)($authUser['id'] ?? 0);
$userRole    = clean($authUser['role'] ?? '');
$userStoreId = (int)($authUser['store_id'] ?? 0);

if ($userRole !== 'manager') {
    fail(403, "Access denied");
}

if ($userStoreId <= 0) {
    fail(403, "Manager store is not mapped");
}

/* =========================
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

$id = isset($data['id']) ? (int)$data['id'] : 0;

if ($id <= 0) {
    fail(422, "id is required");
}

/* =========================
   FETCH REQUEST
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
            cr.status,
            cr.notes,
            cr.created_by,
            cr.created_at
        FROM customer_requests cr
        WHERE cr.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request) {
        fail(404, "Customer request not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch customer request", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   STORE ACCESS CHECK
========================= */
if ((int)($request['store_id'] ?? 0) !== $userStoreId) {
    fail(403, "You can delete only your store customer requests");
}

/* =========================
   STATUS CHECK
========================= */
$status = strtolower(clean($request['status'] ?? ''));

if (in_array($status, ['ordered', 'completed'], true)) {
    fail(422, "Only pending or cancelled customer requests can be deleted");
}

/* =========================
   DELETE
========================= */
try {
    $stmt = $pdo->prepare("
        DELETE FROM customer_requests
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);

    if ($stmt->rowCount() <= 0) {
        fail(500, "Delete failed");
    }
} catch (PDOException $e) {
    fail(500, "Failed to delete customer request", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Customer request deleted successfully",
    "deleted_by" => [
        "id" => $userId,
        "name" => $authUser['name'] ?? '',
        "role" => $userRole,
        "store_id" => $userStoreId
    ],
    "data" => [
        "id" => (int)$request['id'],
        "request_no" => $request['request_no'] ?? '',
        "customer_name" => $request['customer_name'] ?? '',
        "phone" => $request['phone'] ?? '',
        "requested_product" => $request['requested_product'] ?? '',
        "product_model_id" => isset($request['product_model_id']) ? (int)$request['product_model_id'] : null,
        "quantity" => isset($request['quantity']) ? (int)$request['quantity'] : 0,
        "total_amount" => number_format((float)($request['total_amount'] ?? 0), 2, '.', ''),
        "store_id" => (int)($request['store_id'] ?? 0),
        "status" => $request['status'] ?? '',
        "created_by" => isset($request['created_by']) ? (int)$request['created_by'] : null
    ]
], JSON_UNESCAPED_UNICODE);
exit;