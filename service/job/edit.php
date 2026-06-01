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
   AUTH
========================= */
$authUser = require_role(['admin','manager','sales','technician']);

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

$job_id = (int)($data['job_id'] ?? 0);

if($job_id <= 0){
    fail(422,"job_id required");
}

/* =========================
   START
========================= */
try{

$pdo->beginTransaction();

/* =========================
   FETCH EXISTING
========================= */
$stmt = $pdo->prepare("
SELECT *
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
   ACCESS CONTROL
========================= */

/* manager / sales store restriction */
if(($user_role === 'manager' || $user_role === 'sales') && $job['store_id'] != $user_store_id){
    fail(403,"Access denied (store mismatch)");
}

/* technician restriction */
if($user_role === 'technician' && $job['assigned_to'] != $user_id){
    fail(403,"You can edit only assigned jobs");
}

/* =========================
   INPUT FIELDS (OPTIONAL)
========================= */
$customer_name = isset($data['customer_name']) ? clean($data['customer_name']) : $job['customer_name'];
$phone         = isset($data['phone']) ? clean($data['phone']) : $job['phone'];
$brand_id      = isset($data['brand_id']) ? (int)$data['brand_id'] : $job['brand_id'];
$model_id      = isset($data['model_id']) ? (int)$data['model_id'] : $job['model_id'];
$category_id   = isset($data['category_id']) ? (int)$data['category_id'] : $job['category_id'];
$imei_no       = isset($data['imei_no']) ? clean($data['imei_no']) : $job['imei_no'];
$problem       = isset($data['problem_description']) ? clean($data['problem_description']) : $job['problem_description'];

/* =========================
   VALIDATIONS
========================= */
if($customer_name === '') fail(422,"customer_name required");
if($phone === '') fail(422,"phone required");

/* phone format */
if(!preg_match('/^[0-9]{10,15}$/', $phone)){
    fail(422,"Invalid phone number");
}

/* =========================
   FK VALIDATIONS
========================= */

/* brand */
if($brand_id > 0){
    $stmt = $pdo->prepare("SELECT id FROM brands WHERE id=?");
    $stmt->execute([$brand_id]);
    if(!$stmt->fetchColumn()){
        fail(404,"brand not found");
    }
}

/* model */
if($model_id > 0){
    $stmt = $pdo->prepare("SELECT id FROM service_models WHERE id=?");
    $stmt->execute([$model_id]);
    if(!$stmt->fetchColumn()){
        fail(404,"model not found");
    }
}

/* category */
if($category_id > 0){
    $stmt = $pdo->prepare("SELECT id FROM service_categories WHERE id=?");
    $stmt->execute([$category_id]);
    if(!$stmt->fetchColumn()){
        fail(404,"category not found");
    }
}

/* =========================
   UPDATE
========================= */
$stmt = $pdo->prepare("
UPDATE service_jobs SET
    customer_name = ?,
    phone = ?,
    brand_id = ?,
    model_id = ?,
    category_id = ?,
    imei_no = ?,
    problem_description = ?
WHERE id = ?
LIMIT 1
");

$stmt->execute([
    $customer_name,
    $phone,
    $brand_id ?: null,
    $model_id ?: null,
    $category_id ?: null,
    $imei_no ?: null,
    $problem ?: null,
    $job_id
]);

/* =========================
   FETCH UPDATED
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
    "message"=>"Job updated successfully",
    "updated_by"=>[
        "id"=>$user_id,
        "role"=>$user_role
    ],
    "data"=>$result
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Update failed",[
    "error"=>$e->getMessage()
]);

}