<?php
/* =========================
   HEADERS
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
    echo json_encode(["success" => false, "message" => "POST method only"]);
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
   AUTH (admin / manager only)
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

 $id       = (int)($data['id'] ?? 0);
 $name     = clean($data['name'] ?? '');
 $username = clean($data['username'] ?? '');
 $email    = clean($data['email'] ?? '');
 $phone    = clean($data['phone'] ?? '');
 $password = clean($data['password'] ?? '');

// ✅ FIX: Safely handle store_id to prevent 0 or empty string bugs
 $store_id = null;
if(isset($data['store_id']) && $data['store_id'] !== '' && $data['store_id'] !== null){
    $store_id = (int)$data['store_id'];
}

if($id <= 0) fail(422,"id required");

/* =========================
   GET TECHNICIAN ROLE
========================= */
 $stmt = $pdo->prepare("SELECT id FROM roles WHERE name='technician' LIMIT 1");
 $stmt->execute();
 $technician_role_id = $stmt->fetchColumn();

if(!$technician_role_id){
    fail(500,"Technician role not found");
}

/* =========================
   WRAP IN TRANSACTION (Prevents FOR UPDATE deadlocks)
========================= */
try {
    $pdo->beginTransaction();

    /* =========================
       FETCH USER (Lock Row)
    ========================= */
    $stmt = $pdo->prepare("
    SELECT id, role_id, store_id
    FROM users
    WHERE id = ?
    LIMIT 1
    FOR UPDATE
    ");
    $stmt->execute([$id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if(!$user){
        $pdo->rollBack();
        fail(404,"User not found");
    }

    /* only technician allowed */
    if((int)$user['role_id'] !== (int)$technician_role_id){
        $pdo->rollBack();
        fail(403,"Only technician can be updated");
    }

    /* =========================
       STORE ACCESS CHECK
    ========================= */
    if($user_role === 'manager'){
        if((int)$user['store_id'] !== $user_store_id){
            $pdo->rollBack();
            fail(403,"You can update only your store technicians");
        }
    }

    /* =========================
       VALIDATIONS
    ========================= */
    if($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)){
        $pdo->rollBack();
        fail(422,"Invalid email");
    }

    if($password !== '' && strlen($password) < 6){
        $pdo->rollBack();
        fail(422,"Password must be at least 6 characters");
    }

    /* =========================
       DUPLICATE CHECK
    ========================= */
    if($username !== ''){
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username=? AND id != ? LIMIT 1");
        $stmt->execute([$username,$id]);
        if($stmt->fetchColumn()){
            $pdo->rollBack();
            fail(409,"Username already exists");
        }
    }

    if($phone !== ''){
        $stmt = $pdo->prepare("SELECT id FROM users WHERE phone=? AND id != ? LIMIT 1");
        $stmt->execute([$phone,$id]);
        if($stmt->fetchColumn()){
            $pdo->rollBack();
            fail(409,"Phone already exists");
        }
    }

    if($email !== ''){
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email=? AND id != ? LIMIT 1");
        $stmt->execute([$email,$id]);
        if($stmt->fetchColumn()){
            $pdo->rollBack();
            fail(409,"Email already exists");
        }
    }

    /* =========================
       STORE UPDATE LOGIC
    ========================= */
    if($user_role === 'manager'){
        $store_id = $user_store_id; // force
    } else {
        // ✅ FIX: Only validate if store_id is actually greater than 0
        if($store_id !== null && $store_id > 0){
            $stmt = $pdo->prepare("SELECT id FROM stores WHERE id=? LIMIT 1");
            $stmt->execute([$store_id]);
            if(!$stmt->fetchColumn()){
                $pdo->rollBack();
                fail(404,"Store not found");
            }
        } else {
            $store_id = null; // Don't update store if 0 or invalid
        }
    }

    /* =========================
       BUILD UPDATE QUERY
    ========================= */
    $fields = [];
    $params = [];

    if($name !== ''){
        $fields[] = "name=?";
        $params[] = $name;
    }

    if($username !== ''){
        $fields[] = "username=?";
        $params[] = $username;
    }

    if($email !== ''){
        $fields[] = "email=?";
        $params[] = $email;
    }

    if($phone !== ''){
        $fields[] = "phone=?";
        $params[] = $phone;
    }

    if($password !== ''){
        $fields[] = "password=?";
        $params[] = password_hash($password, PASSWORD_BCRYPT);
    }

    if($store_id !== null){
        $fields[] = "store_id=?";
        $params[] = $store_id;
    }

    if(empty($fields)){
        $pdo->rollBack();
        fail(422,"No fields to update");
    }

    $params[] = $id;

    /* =========================
       UPDATE
    ========================= */
    $sql = "UPDATE users SET ".implode(',', $fields)." WHERE id=? LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    /* =========================
       FETCH UPDATED DATA
    ========================= */
    $stmt = $pdo->prepare("
    SELECT u.id, u.name, u.username, u.email, u.phone, u.store_id, r.name AS role_name
    FROM users u
    LEFT JOIN roles r ON r.id = u.role_id
    WHERE u.id = ? LIMIT 1
    ");
    $stmt->execute([$id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit(); // ✅ Commit transaction

    echo json_encode([
        "success"=>true,
        "message"=>"Technician updated successfully",
        "data"=>$result,
        "updated_by"=>[
            "id"=>$user_id,
            "role"=>$user_role
        ]
    ]);

} catch (PDOException $e) {
    $pdo->rollBack(); // ✅ Rollback on any error
    fail(500,"Database error occurred: " . $e->getMessage());
}