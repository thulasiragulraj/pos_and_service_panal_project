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
   AUTH CHECK (UPDATED)
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUT
========================= */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

/* =========================
   VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "Valid customer id is required");
}

/* =========================
   FETCH CUSTOMER
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            id,
            customer_name,
            phone,
            email,
            address,
            created_at
        FROM customers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$customer) {
        fail(404, "Customer not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch customer", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Customer fetched successfully",
    "data" => $customer
], JSON_UNESCAPED_UNICODE);
exit;