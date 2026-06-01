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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method only"
    ]);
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
function clean($v){
    return trim((string)$v);
}

function fail($code,$msg,$extra=[]){
    http_response_code($code);
    echo json_encode(array_merge([
        "success"=>false,
        "message"=>$msg
    ],$extra));
    exit;
}

/* =========================
   AUTH (admin / manager)
========================= */
$authUser = require_role(['admin','manager']);

$user_id = (int)$authUser['id'];
$user_role = $authUser['role'];
$user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if(!is_array($data)){
    fail(400,"Invalid JSON");
}

$name     = clean($data['name'] ?? '');
$username = clean($data['username'] ?? '');
$email    = clean($data['email'] ?? '');
$phone    = clean($data['phone'] ?? '');
$password = clean($data['password'] ?? '');
$store_id = (int)($data['store_id'] ?? 0);

/* =========================
   VALIDATION
========================= */
if($name === '') fail(422,"name required");
if($phone === '') fail(422,"phone required");
if($email === '') fail(422,"email required");
if($password === '') fail(422,"password required");

/* email validation */
if($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)){
    fail(422,"Invalid email");
}

/* password validation */
if(strlen($password) < 6){
    fail(422,"Password must be at least 6 characters");
}

/* =========================
   STORE LOGIC
========================= */
if($user_role === 'manager'){
    $store_id = $user_store_id;
}else{
    if($store_id <= 0){
        fail(422,"store_id required for admin");
    }
}

/* check store exists */
$stmt = $pdo->prepare("SELECT id FROM stores WHERE id=? LIMIT 1");
$stmt->execute([$store_id]);
if(!$stmt->fetchColumn()){
    fail(404,"store_id not found");
}

/* =========================
   GET TECHNICIAN ROLE_ID
========================= */
$stmt = $pdo->prepare("SELECT id FROM roles WHERE name='technician' LIMIT 1");
$stmt->execute();
$technician_role_id = $stmt->fetchColumn();

if(!$technician_role_id){
    fail(500,"Technician role not found");
}

/* =========================
   DUPLICATE CHECK
========================= */

/* username (ONLY IF PROVIDED) */
if($username !== ''){
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username=? LIMIT 1");
    $stmt->execute([$username]);
    if($stmt->fetchColumn()){
        fail(409,"Username already exists");
    }
}

/* phone */
$stmt = $pdo->prepare("SELECT id FROM users WHERE phone=? LIMIT 1");
$stmt->execute([$phone]);
if($stmt->fetchColumn()){
    fail(409,"Phone already exists");
}

/* email */
if($email !== ''){
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
    $stmt->execute([$email]);
    if($stmt->fetchColumn()){
        fail(409,"Email already exists");
    }
}

/* =========================
   PASSWORD HASH
========================= */
$hashedPassword = password_hash($password, PASSWORD_BCRYPT);

/* =========================
   INSERT
========================= */
$stmt = $pdo->prepare("
INSERT INTO users
(name, username, email, phone, password, role_id, store_id, created_at)
VALUES (?,?,?,?,?,?,?,NOW())
");

$stmt->execute([
    $name,
    $username !== '' ? $username : null,
    $email !== '' ? $email : null,
    $phone,
    $hashedPassword,
    $technician_role_id,
    $store_id
]);

$new_id = $pdo->lastInsertId();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Technician created successfully",
    "data"=>[
        "id"=>$new_id,
        "name"=>$name,
        "username"=>$username !== '' ? $username : null,
        "phone"=>$phone,
        "email"=>$email !== '' ? $email : null,
        "role_id"=>$technician_role_id,
        "store_id"=>$store_id
    ],
    "created_by"=>[
        "id"=>$user_id,
        "role"=>$user_role
    ]
]);