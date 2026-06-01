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

$user_id   = (int)$authUser['id'];
$user_role = $authUser['role'];
$user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if(!is_array($data)){
    fail(400,"Invalid JSON");
}

$job_id = (int)($data['job_id'] ?? 0);
$technician_id = (int)($data['technician_id'] ?? 0);

if($job_id <= 0) fail(422,"job_id required");
if($technician_id <= 0) fail(422,"technician_id required");

/* =========================
   START
========================= */
try{

$pdo->beginTransaction();

/* =========================
   FETCH JOB
========================= */
$stmt = $pdo->prepare("
SELECT id, store_id, status
FROM service_jobs
WHERE id = ?
LIMIT 1
FOR UPDATE
");
$stmt->execute([$job_id]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$job){
    fail(404,"Job not found");
}

/* =========================
   STORE ACCESS CHECK
========================= */
if($user_role === 'manager' && $job['store_id'] != $user_store_id){
    fail(403,"You can assign only your store jobs");
}

/* =========================
   FETCH TECHNICIAN
========================= */
$stmt = $pdo->prepare("
SELECT id, role_id, store_id
FROM users
WHERE id = ?
LIMIT 1
");
$stmt->execute([$technician_id]);
$tech = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$tech){
    fail(404,"Technician not found");
}

/* =========================
   CHECK ROLE = technician
========================= */
$stmt = $pdo->prepare("
SELECT name FROM roles WHERE id = ?
");
$stmt->execute([$tech['role_id']]);
$roleName = $stmt->fetchColumn();

if($roleName !== 'technician'){
    fail(422,"User is not a technician");
}

/* =========================
   STORE MATCH CHECK
========================= */
if($tech['store_id'] != $job['store_id']){
    fail(422,"Technician must belong to same store");
}

/* =========================
   STATUS LOGIC
========================= */
$new_status = $job['status'];

/* if first time assign → move to in_progress */
// keep same

/* =========================
   UPDATE JOB
========================= */
$stmt = $pdo->prepare("
UPDATE service_jobs
SET 
    assigned_to = ?,
    status = ?
WHERE id = ?
LIMIT 1
");

$stmt->execute([
    $technician_id,
    $new_status,
    $job_id
]);

/* =========================
   FETCH UPDATED DATA
========================= */
$stmt = $pdo->prepare("
SELECT 
    j.*,
    b.brand_name,
    m.model_name,
    c.category_name,
    u.name AS technician_name,
    s.store_name
FROM service_jobs j
LEFT JOIN brands b ON b.id = j.brand_id
LEFT JOIN service_models m ON m.id = j.model_id
LEFT JOIN service_categories c ON c.id = j.category_id
LEFT JOIN users u ON u.id = j.assigned_to
LEFT JOIN stores s ON s.id = j.store_id
WHERE j.id = ?
LIMIT 1
");
$stmt->execute([$job_id]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

$pdo->commit();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Technician assigned successfully",
    "data"=>$result,
    "assigned_by"=>[
        "id"=>$user_id,
        "role"=>$user_role
    ]
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Assign failed",[
    "error"=>$e->getMessage()
]);

}