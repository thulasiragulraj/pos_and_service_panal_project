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
$authUser = require_role(['admin']);

/* =========================
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* =========================
   INPUT
========================= */
$id = (int)($data['id'] ?? 0);

if ($id <= 0) {
    fail(422, "id is required and must be a valid integer");
}

/* =========================
   CHECK SUPPLIER EXISTS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            id,
            supplier_name,
            contact_person,
            phone,
            email
        FROM suppliers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$supplier) {
        fail(404, "Supplier not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify supplier", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   PURCHASE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM purchases
        WHERE supplier_id = ?
    ");
    $stmt->execute([$id]);
    $purchaseCount = (int)$stmt->fetchColumn();

    if ($purchaseCount > 0) {
        fail(409, "Cannot delete supplier. Purchases exist for this supplier.");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify supplier usage", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DELETE SUPPLIER
========================= */
try {
    $stmt = $pdo->prepare("
        DELETE FROM suppliers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
} catch (PDOException $e) {
    fail(500, "Failed to delete supplier", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Supplier deleted successfully",
    "deleted_supplier" => $supplier,
    "deleted_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ]
], JSON_UNESCAPED_UNICODE);
exit;