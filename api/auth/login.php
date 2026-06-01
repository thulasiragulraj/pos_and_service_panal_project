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
   READ JSON INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON input");
}

/* =========================
   INPUTS
========================= */
$email    = strtolower(clean($data['email'] ?? ''));
$password = (string)($data['password'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($email === '') {
    fail(422, "Email is required");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail(422, "Invalid email format");
}

if (strlen($email) > 150) {
    fail(422, "Email is too long");
}

if ($password === '') {
    fail(422, "Password is required");
}

if (strlen($password) < 8) {
    fail(422, "Password is invalid");
}

/* =========================
   FETCH USER BY EMAIL
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT 
            u.id,
            u.role_id,
            u.store_id,
            u.name,
            u.username,
            u.email,
            u.phone,
            u.password,
            u.status,
            r.name AS role
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id
        WHERE u.email = :email
        LIMIT 1
    ");
    $stmt->execute([
        ':email' => $email
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        fail(401, "Invalid email or password");
    }
} catch (PDOException $e) {
    fail(500, "Failed to fetch user", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   STATUS CHECK
========================= */
if ((int)$user['status'] !== 1) {
    fail(403, "Your account is inactive. Please contact admin");
}

/* =========================
   PASSWORD VERIFY
========================= */
if (!password_verify($password, $user['password'])) {
    fail(401, "Invalid email or password");
}

/* =========================
   PREPARE TOKEN PAYLOAD
========================= */
$tokenPayload = [
    "id"       => (int)$user['id'],
    "role_id"  => (int)$user['role_id'],
    "store_id" => $user['store_id'] !== null ? (int)$user['store_id'] : null,
    "name"     => $user['name'],
    "username" => $user['username'],
    "email"    => $user['email'],
    "phone"    => $user['phone'],
    "role"     => $user['role'],
    "status"   => (int)$user['status']
];

/* =========================
   CREATE JWT TOKEN
========================= */
$token = create_jwt($tokenPayload);

/* =========================
   REMOVE PASSWORD
========================= */
unset($user['password']);

/* =========================
   SUCCESS RESPONSE
========================= */
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Login successful",
    "token"   => $token,
    "user"    => [
        "id"       => (int)$user['id'],
        "role_id"  => (int)$user['role_id'],
        "store_id" => $user['store_id'] !== null ? (int)$user['store_id'] : null,
        "name"     => $user['name'],
        "username" => $user['username'],
        "email"    => $user['email'],
        "phone"    => $user['phone'],
        "role"     => $user['role'],
        "status"   => (int)$user['status']
    ]
], JSON_UNESCAPED_UNICODE);
exit;