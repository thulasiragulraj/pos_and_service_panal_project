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
$authUser = require_role(['admin', 'manager']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* =========================
   INPUTS
========================= */
$id            = isset($data['id']) ? (int)$data['id'] : 0;
$customer_name = clean($data['customer_name'] ?? '');
$phone         = clean($data['phone'] ?? '');
$email         = strtolower(clean($data['email'] ?? ''));
$address       = clean($data['address'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "Valid customer id is required");
}

if ($customer_name === '') {
    fail(422, "customer_name is required");
}

if (strlen($customer_name) < 3 || strlen($customer_name) > 100) {
    fail(422, "customer_name must be between 3 and 100 characters");
}

if (!preg_match('/^[a-zA-Z\s.]+$/', $customer_name)) {
    fail(422, "customer_name only allows letters, spaces and dot");
}

if ($phone === '') {
    fail(422, "phone is required");
}

if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
    fail(422, "Phone must be valid 10 digit Indian mobile number");
}

/* Reject repeated digits */
if (preg_match('/^(\d)\1{9}$/', $phone)) {
    fail(422, "Phone number cannot contain all repeated digits");
}

if ($email !== '') {

    if (strlen($email) > 150) {
        fail(422, "email must not exceed 150 characters");
    }

    if (preg_match('/[A-Z]/', $email)) {
        fail(422, "Email must not contain uppercase letters");
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail(422, "Invalid email format");
    }

    if (!preg_match('/^[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}$/i', $email)) {
        fail(422, "Invalid email structure");
    }
}

if ($address !== '' && strlen($address) > 1000) {
    fail(422, "address is too long");
}

/* =========================
   CHECK CUSTOMER EXISTS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id, customer_name, phone, email, address, created_at
        FROM customers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $existingCustomer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existingCustomer) {
        fail(404, "Customer not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch customer", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DUPLICATE PHONE CHECK
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id
        FROM customers
        WHERE phone = ? AND id != ?
        LIMIT 1
    ");
    $stmt->execute([$phone, $id]);
    $duplicatePhone = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($duplicatePhone) {
        fail(409, "Customer phone already exists");
    }
} catch (PDOException $e) {
    fail(500, "Failed to check duplicate phone", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   OPTIONAL DUPLICATE EMAIL CHECK
========================= */
if ($email !== '') {
    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM customers
            WHERE email = ? AND id != ?
            LIMIT 1
        ");
        $stmt->execute([$email, $id]);
        $duplicateEmail = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($duplicateEmail) {
            fail(409, "Customer email already exists");
        }
    } catch (PDOException $e) {
        fail(500, "Failed to check duplicate email", [
            "error" => $e->getMessage()
        ]);
    }
}

/* =========================
   UPDATE CUSTOMER
========================= */
try {
    $stmt = $pdo->prepare("
        UPDATE customers
        SET
            customer_name = :customer_name,
            phone = :phone,
            email = :email,
            address = :address
        WHERE id = :id
    ");

    $stmt->bindValue(':customer_name', $customer_name, PDO::PARAM_STR);
    $stmt->bindValue(':phone', $phone, PDO::PARAM_STR);

    if ($email === '') {
        $stmt->bindValue(':email', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
    }

    if ($address === '') {
        $stmt->bindValue(':address', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':address', $address, PDO::PARAM_STR);
    }

    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
} catch (PDOException $e) {
    fail(500, "Failed to update customer", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH UPDATED CUSTOMER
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
    $updatedCustomer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$updatedCustomer) {
        fail(500, "Customer updated but failed to fetch updated data");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch updated customer", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Customer updated successfully",
    "updated_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "data" => $updatedCustomer
], JSON_UNESCAPED_UNICODE);
exit;