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
        "success"=>false,
        "message"=>"POST only"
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
function clean($v){ return trim((string)$v); }
function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge([
        "success"=>false,
        "message"=>$m
    ],$e));
    exit;
}

/* =========================
   AUTH (TECHNICIAN ONLY)
========================= */
$authUser = require_role(['technician']);

$user_id = (int)$authUser['id'];
$user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);

if(!is_array($data)){
    fail(400,"Invalid JSON");
}

$diagnosis_id   = (int)($data['diagnosis_id'] ?? 0);
$notes          = clean($data['notes'] ?? '');
$estimated_cost = isset($data['estimated_cost']) ? (float)$data['estimated_cost'] : null;

if($diagnosis_id <= 0) fail(422,"diagnosis_id required");

/* =========================
   START
========================= */
try{

$pdo->beginTransaction();

/* =========================
   FETCH DIAGNOSIS + JOB
========================= */
$stmt = $pdo->prepare("
SELECT 
    d.*,
    j.store_id
FROM service_diagnosis d
JOIN service_jobs j ON j.id = d.service_job_id
WHERE d.id = ?
LIMIT 1
FOR UPDATE
");
$stmt->execute([$diagnosis_id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$row){
    fail(404,"Diagnosis not found");
}

/* =========================
   OWNER CHECK
========================= */
if((int)$row['diagnosed_by'] !== $user_id){
    fail(403,"You can edit only your diagnosis");
}

/* =========================
   STORE CHECK
========================= */
if((int)$row['store_id'] !== $user_store_id){
    fail(403,"Store access denied");
}

/* =========================
   STATUS CHECK
========================= */
if($row['status'] !== 'pending'){
    fail(422,"Cannot edit after approval/rejection");
}

/* =========================
   BUILD UPDATE
========================= */
$fields = [];
$params = [];

/* notes */
if($notes !== ''){
    $fields[] = "notes = ?";
    $params[] = $notes;
}

/* estimated cost */
if($estimated_cost !== null){
    if($estimated_cost <= 0){
        fail(422,"estimated_cost must be greater than 0");
    }
    $fields[] = "estimated_cost = ?";
    $params[] = $estimated_cost;
}

/* nothing */
if(empty($fields)){
    fail(422,"No fields to update");
}

$params[] = $diagnosis_id;

/* =========================
   UPDATE
========================= */
$sql = "UPDATE service_diagnosis SET ".implode(',', $fields)." WHERE id=? LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

/* =========================
   FETCH UPDATED
========================= */
$stmt = $pdo->prepare("
SELECT 
    d.*,
    j.job_no,
    j.customer_name,
    u.name AS technician_name
FROM service_diagnosis d
LEFT JOIN service_jobs j ON j.id = d.service_job_id
LEFT JOIN users u ON u.id = d.diagnosed_by
WHERE d.id = ?
LIMIT 1
");

$stmt->execute([$diagnosis_id]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

$pdo->commit();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Diagnosis updated successfully",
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