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
    if (!is_string($password) || $password === '') {
        return "Password is required";
    }

    if (strlen($password) < 8) return "Password must be at least 8 characters";
    if (strlen($password) > 64) return "Password must not exceed 64 characters";
    if (preg_match('/\s/', $password)) return "Password must not contain spaces";
    if (!preg_match('/[A-Z]/', $password)) return "Password must contain uppercase";
    if (!preg_match('/[a-z]/', $password)) return "Password must contain lowercase";
    if (!preg_match('/[0-9]/', $password)) return "Password must contain number";
    if (!preg_match('/[\W_]/', $password)) return "Password must contain special character";

    return true;
}

/* =========================
   ADMIN TOKEN ACCESS ONLY
========================= */
$authUser = require_role(['admin']);

/* =========================
   READ INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

$name     = clean($data['name'] ?? '');
$username = clean($data['username'] ?? '');
$email    = strtolower(clean($data['email'] ?? ''));
$phone    = clean($data['phone'] ?? '');
$password = $data['password'] ?? '';
$role_id  = isset($data['role_id']) ? (int)$data['role_id'] : 0;
$store_id = isset($data['store_id']) && $data['store_id'] !== '' ? (int)$data['store_id'] : null;



/* ✅ USERNAME FIX */
if ($username === '') {
    $username = null;
}

/* =========================
   VALIDATION
========================= */
if ($name === '') {
    fail(422, "Name is required");
}

if (strlen($name) < 3 || strlen($name) > 100) {
    fail(422, "Name must be between 3 and 100 characters");
}

if (!preg_match('/^[A-Za-z ]+$/', $name)) {
    fail(422, "Name must contain only letters and spaces");
}

if (preg_match('/\s{2,}/', $name)) {
    fail(422, "Name cannot contain multiple consecutive spaces");
}

if ($email === '') {
    fail(422, "Email is required");
}

if (strlen($email) > 150) {
    fail(422, "Email must not exceed 150 characters");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail(422, "Invalid email format");
}

/* Optional strict regex layer */
if (!preg_match('/^[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}$/i', $email)) {
    fail(422, "Invalid email structure");
}

if ($phone === '') {
    fail(422, "Phone is required");
}

if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
    fail(422, "Phone must be valid 10 digit Indian mobile number");
}

/* Reject all same digits like 6666666666 */
if (preg_match('/^(\d)\1{9}$/', $phone)) {
    fail(422, "Phone number cannot contain all repeated digits");
}

$passwordCheck = validatePassword($password);
if ($passwordCheck !== true) {
    fail(422, $passwordCheck);
}

if ($role_id <= 0) {
    fail(422, "Valid role_id is required");
}

/* =========================
   VERIFY ROLE
========================= */
$stmt = $pdo->prepare("SELECT id, name FROM roles WHERE id = ? LIMIT 1");
$stmt->execute([$role_id]);
$role = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$role) {
    fail(422, "Role not found");
}

if (!in_array($role['name'], ['admin', 'manager', 'sales'], true)) {
    fail(422, "Only admin, manager, sales roles allowed");
}

if (in_array($role['name'], ['manager', 'sales'], true) && $store_id === null) {
    fail(422, "store_id is required for manager and sales");
}

/* =========================
   VERIFY STORE
========================= */
if ($store_id !== null) {
    $stmt = $pdo->prepare("SELECT id FROM stores WHERE id = ? LIMIT 1");
    $stmt->execute([$store_id]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        fail(422, "Invalid store_id");
    }
}

/* =========================
   DUPLICATE CHECK (FIXED)
========================= */
$stmt = $pdo->prepare("
    SELECT id, username, email, phone
    FROM users
    WHERE email = ? OR phone = ? OR (username = ? AND ? IS NOT NULL)
    LIMIT 1
");
$stmt->execute([$email, $phone, $username, $username]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existing) {
    if ($username !== null && ($existing['username'] ?? null) === $username) {
        fail(409, "Username already exists");
    }
    if (($existing['email'] ?? '') === $email) {
        fail(409, "Email already exists");
    }
    if (($existing['phone'] ?? '') === $phone) {
        fail(409, "Phone already exists");
    }
    fail(409, "User already exists");
}

/* =========================
   HASH PASSWORD
========================= */
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

/* =========================
   INSERT USER (FIXED)
========================= */
$stmt = $pdo->prepare("
    INSERT INTO users (
        role_id, store_id, name, username, email, phone, password, status, created_at
    ) VALUES (
        :role_id, :store_id, :name, :username, :email, :phone, :password, 1, NOW()
    )
");

$stmt->bindValue(':role_id', $role_id, PDO::PARAM_INT);

if ($store_id === null) {
    $stmt->bindValue(':store_id', null, PDO::PARAM_NULL);
} else {
    $stmt->bindValue(':store_id', $store_id, PDO::PARAM_INT);
}

/* ✅ USERNAME FIX */
if ($username === null) {
    $stmt->bindValue(':username', null, PDO::PARAM_NULL);
} else {
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
}

$stmt->bindValue(':name', $name);
$stmt->bindValue(':email', $email);
$stmt->bindValue(':phone', $phone);
$stmt->bindValue(':password', $passwordHash);

$stmt->execute();

$newUserId = (int)$pdo->lastInsertId();

/* =========================
   FETCH USER
========================= */
$stmt = $pdo->prepare("
    SELECT u.id, u.name, u.username, u.email, u.phone, u.store_id, u.status,
           r.id AS role_id, r.name AS role
    FROM users u
    JOIN roles r ON r.id = u.role_id
    WHERE u.id = ?
    LIMIT 1
");
$stmt->execute([$newUserId]);
$newUser = $stmt->fetch(PDO::FETCH_ASSOC);

http_response_code(201);
echo json_encode([
    "success" => true,
    "message" => "User added successfully",
    "created_by" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "user" => $newUser
], JSON_UNESCAPED_UNICODE);
exit;