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
   INPUTS
========================= */
$id             = (int)($data['id'] ?? 0);
$supplier_name  = clean($data['supplier_name'] ?? '');
$contact_person = clean($data['contact_person'] ?? '');
$phone          = clean($data['phone'] ?? '');
$email          = strtolower(clean($data['email'] ?? ''));
$address        = clean($data['address'] ?? '');

/* =========================
   REQUIRED VALIDATION
========================= */
if ($id <= 0) {
    fail(422, "id is required and must be a valid integer");
}

if ($supplier_name === '') {
    fail(422, "supplier_name is required");
}

if ($phone === '') {
    fail(422, "phone is required");
}

/* =========================
   NORMALIZE OPTIONAL VALUES
========================= */
$contact_person = ($contact_person === '') ? null : $contact_person;
$email          = ($email === '') ? null : $email;
$address        = ($address === '') ? null : $address;

/* =========================
   FIELD VALIDATIONS
========================= */
if (strlen($supplier_name) < 2 || strlen($supplier_name) > 100) {
    fail(422, "supplier_name must be between 2 and 100 characters");
}

if (!preg_match('/^[A-Za-z0-9\s\-\&\.\(\),\/]+$/', $supplier_name)) {
    fail(422, "supplier_name contains invalid characters");
}

if (preg_match('/\s{2,}/', $supplier_name)) {
    fail(422, "supplier_name cannot contain multiple consecutive spaces");
}

if ($contact_person !== null) {

    if (strlen($contact_person) < 2 || strlen($contact_person) > 100) {
        fail(422, "contact_person must be between 2 and 100 characters");
    }

    if (!preg_match('/^[A-Za-z ]+$/', $contact_person)) {
        fail(422, "contact_person must contain only letters and spaces");
    }

    if (preg_match('/\s{2,}/', $contact_person)) {
        fail(422, "contact_person cannot contain multiple spaces");
    }
}

if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
    fail(422, "Phone must be valid 10 digit Indian mobile number");
}

if (preg_match('/^(\d)\1{9}$/', $phone)) {
    fail(422, "Phone number cannot contain all repeated digits");
}


if ($email !== null) {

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

if ($address !== null) {
    if (strlen($address) < 3 || strlen($address) > 1000) {
        fail(422, "address must be between 3 and 1000 characters");
    }
}

/* =========================
   CHECK SUPPLIER EXISTS
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT id
        FROM suppliers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $existingSupplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existingSupplier) {
        fail(404, "Supplier not found");
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify supplier", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   DUPLICATE CHECK
========================= */
try {
    $where = [];
    $params = [];

    $where[] = "LOWER(supplier_name) = LOWER(:supplier_name)";
    $params[':supplier_name'] = $supplier_name;

    $where[] = "phone = :phone";
    $params[':phone'] = $phone;

    if ($email !== null) {
        $where[] = "LOWER(email) = LOWER(:email)";
        $params[':email'] = $email;
    }

    $sql = "
        SELECT id
        FROM suppliers
        WHERE (" . implode(" OR ", $where) . ")
          AND id != :id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);

    $stmt->execute();
    $duplicate = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($duplicate) {
        fail(409, "Another supplier already exists with same name, phone, or email");
    }
} catch (PDOException $e) {
    fail(500, "Failed to check duplicate supplier", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   UPDATE SUPPLIER
========================= */
try {
    $stmt = $pdo->prepare("
        UPDATE suppliers
        SET
            supplier_name = :supplier_name,
            contact_person = :contact_person,
            phone = :phone,
            email = :email,
            address = :address
        WHERE id = :id
        LIMIT 1
    ");

    $stmt->bindValue(':supplier_name', $supplier_name, PDO::PARAM_STR);
    $stmt->bindValue(':contact_person', $contact_person, $contact_person === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':phone', $phone, PDO::PARAM_STR);
    $stmt->bindValue(':email', $email, $email === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':address', $address, $address === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
} catch (PDOException $e) {
    fail(500, "Failed to update supplier", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   FETCH UPDATED SUPPLIER
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT
            id,
            supplier_name,
            contact_person,
            phone,
            email,
            address,
            created_at
        FROM suppliers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$supplier) {
        fail(500, "Supplier updated but failed to fetch supplier data");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch updated supplier", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Supplier updated successfully",
    "updated_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "data" => $supplier
], JSON_UNESCAPED_UNICODE);
exit;