<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method only"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";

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

function validatePassword($password)
{
    if (strlen($password) < 8) return "Password must be at least 8 characters";
    if (strlen($password) > 64) return "Password must not exceed 64 characters";
    if (preg_match('/\s/', $password)) return "Password must not contain spaces";
    if (!preg_match('/[A-Z]/', $password)) return "Password must contain uppercase";
    if (!preg_match('/[a-z]/', $password)) return "Password must contain lowercase";
    if (!preg_match('/[0-9]/', $password)) return "Password must contain number";
    if (!preg_match('/[\W_]/', $password)) return "Password must contain special character";

    return true;
}

/* AUTH */
$authUser = require_role(['admin', 'manager', 'sales']);

$myId = (int)($authUser['id'] ?? 0);
if ($myId <= 0) {
    fail(401, "Unauthorized");
}

$isAdmin =
    ((int)($authUser['role_id'] ?? 0) === 1) ||
    (strtolower($authUser['role'] ?? '') === 'admin');

/* INPUT */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* REQUIRED ID */
if (!isset($data['id'])) {
    fail(422, "id is required");
}

$targetId = (int)$data['id'];

if ($targetId <= 0) {
    fail(422, "Valid id is required");
}

if (!$isAdmin && $targetId !== $myId) {
    fail(403, "You can update only your own account");
}

/* ADMIN SELF PROTECTION */
if ($isAdmin && $targetId === $myId) {
    if (isset($data['role_id']) && (int)$data['role_id'] !== 1) {
        fail(403, "You cannot demote your own admin role");
    }

    if (isset($data['status']) && (int)$data['status'] !== 1) {
        fail(403, "You cannot deactivate your own account");
    }
}

/* INPUTS */
$name     = clean($data['name'] ?? '');
$email    = clean($data['email'] ?? '');
$phone    = clean($data['phone'] ?? '');
$password = trim((string)($data['password'] ?? ''));

$roleId   = isset($data['role_id']) ? (int)$data['role_id'] : null;
$storeId  = isset($data['store_id']) ? (int)$data['store_id'] : null;
$status   = isset($data['status']) ? (int)$data['status'] : null;

/* SANITIZE */
$phone = preg_replace('/\D/', '', $phone);

/* BLOCK RESTRICTED FIELDS FOR NON-ADMINS */
if (!$isAdmin) {
    foreach (['role_id', 'store_id', 'status', 'created_at', 'username'] as $field) {
        if (array_key_exists($field, $data)) {
            fail(403, "$field cannot be updated");
        }
    }
}

/* ADMIN FIELD VALIDATIONS */
if ($isAdmin) {
    if (isset($data['role_id']) && !in_array($roleId, [1,2,3,4], true)) {
        fail(422, "Invalid role_id");
    }

    if (isset($data['store_id']) && $storeId <= 0) {
        fail(422, "Invalid store_id");
    }

    if (isset($data['status']) && !in_array($status, [0,1], true)) {
        fail(422, "Invalid status");
    }
}

/* NAME VALIDATION */
if (strlen($name) < 3 || strlen($name) > 100) {
    fail(422, "Name must be between 3 and 100 characters");
}

if (!preg_match('/^[A-Za-z ]+$/', $name)) {
    fail(422, "Name must contain only letters and spaces");
}

if (preg_match('/\s{2,}/', $name)) {
    fail(422, "Name cannot contain multiple consecutive spaces");
}

/* EMAIL VALIDATION */
$email = ($email === '') ? null : $email;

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
}

/* PHONE VALIDATION */
$phone = ($phone === '') ? null : $phone;

if ($phone !== null) {
    if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
        fail(422, "Phone must be valid 10 digit Indian mobile number");
    }

    if (preg_match('/^(\d)\1{9}$/', $phone)) {
        fail(422, "Phone cannot contain repeated digits");
    }
}

/* PASSWORD VALIDATION */
if ($password !== '') {
    $passwordCheck = validatePassword($password);
    if ($passwordCheck !== true) {
        fail(422, $passwordCheck);
    }
}

/* FETCH USER */
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$targetId]);
$existingUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$existingUser) {
    fail(404, "User not found");
}

/* DUPLICATE CHECK */
$stmt = $pdo->prepare("
    SELECT id
    FROM users
    WHERE id != :id
      AND (
            (:email_check IS NOT NULL AND LOWER(email) = LOWER(:email_value))
         OR (:phone_check IS NOT NULL AND phone = :phone_value)
      )
    LIMIT 1
");

$stmt->bindValue(':id', $targetId, PDO::PARAM_INT);

$stmt->bindValue(
    ':email_check',
    $email,
    $email === null ? PDO::PARAM_NULL : PDO::PARAM_STR
);

$stmt->bindValue(
    ':email_value',
    $email,
    $email === null ? PDO::PARAM_NULL : PDO::PARAM_STR
);

$stmt->bindValue(
    ':phone_check',
    $phone,
    $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR
);

$stmt->bindValue(
    ':phone_value',
    $phone,
    $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR
);

$stmt->execute();

if ($stmt->fetch()) {
    fail(409, "Another user already exists with same email/phone");
}

/* PASSWORD HASH */
$hashedPassword = $existingUser['password'];

if ($password !== '') {
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
}

/* UPDATE */
if ($isAdmin) {
    $stmt = $pdo->prepare("
        UPDATE users SET
            name=:name,
            email=:email,
            phone=:phone,
            password=:password,
            role_id=:role_id,
            store_id=:store_id,
            status=:status
        WHERE id=:id
        LIMIT 1
    ");

    $stmt->bindValue(':role_id', $roleId ?? $existingUser['role_id'], PDO::PARAM_INT);
    $stmt->bindValue(':store_id', $storeId ?? $existingUser['store_id'], PDO::PARAM_INT);
    $stmt->bindValue(':status', $status ?? $existingUser['status'], PDO::PARAM_INT);

} else {
    $stmt = $pdo->prepare("
        UPDATE users SET
            name=:name,
            email=:email,
            phone=:phone,
            password=:password
        WHERE id=:id
        LIMIT 1
    ");
}

$stmt->bindValue(':name', $name);
$stmt->bindValue(':email', $email, $email === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(':phone', $phone, $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmt->bindValue(':password', $hashedPassword);
$stmt->bindValue(':id', $targetId, PDO::PARAM_INT);

$stmt->execute();

/* FETCH UPDATED USER */
$stmt = $pdo->prepare("
    SELECT id, role_id, store_id, name, username, email, phone, status, created_at
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$targetId]);

$updatedUser = $stmt->fetch(PDO::FETCH_ASSOC);

/* SUCCESS */
http_response_code(200);

echo json_encode([
    "success" => true,
    "message" => "User updated successfully",
    "updated_user" => $updatedUser
], JSON_UNESCAPED_UNICODE);
exit;