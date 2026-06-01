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

$job_id = (int)($data['job_id'] ?? 0);
$notes = clean($data['notes'] ?? '');
$estimated_cost = (float)($data['estimated_cost'] ?? 0);

if($job_id <= 0) fail(422,"job_id required");
if($notes === '') fail(422,"notes required");

/* =========================
   START TRANSACTION
========================= */
try{

$pdo->beginTransaction();

/* =========================
   FETCH JOB
========================= */
$stmt = $pdo->prepare("
SELECT id, assigned_to, store_id, status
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
   ASSIGN CHECK
========================= */
if((int)$job['assigned_to'] !== $user_id){
    fail(403,"You are not assigned to this job");
}

/* =========================
   STORE CHECK
========================= */
if((int)$job['store_id'] !== $user_store_id){
    fail(403,"Invalid store access");
}

/* =========================
   DUPLICATE DIAGNOSIS CHECK (optional strict)
========================= */
$stmt = $pdo->prepare("
SELECT id FROM service_diagnosis 
WHERE service_job_id = ?
LIMIT 1
");
$stmt->execute([$job_id]);

if($stmt->fetchColumn()){
    fail(409,"Diagnosis already added for this job");
}

/* =========================
   INSERT DIAGNOSIS
========================= */
$stmt = $pdo->prepare("
INSERT INTO service_diagnosis
(service_job_id, diagnosed_by, notes, estimated_cost, status, diagnosed_at)
VALUES (?,?,?,?, 'pending', NOW())
");

$stmt->execute([
    $job_id,
    $user_id,
    $notes,
    $estimated_cost
]);

$diagnosis_id = $pdo->lastInsertId();

/* =========================
   UPDATE JOB STATUS → diagnosis
========================= */
if($job['status'] === 'received'){
    $stmt = $pdo->prepare("
    UPDATE service_jobs
    SET status = 'diagnosis'
    WHERE id = ?
    LIMIT 1
    ");
    $stmt->execute([$job_id]);
}

/* =========================
   FETCH FULL DATA
========================= */
$stmt = $pdo->prepare("
SELECT 
    d.*,
    j.job_no,
    j.customer_name,
    j.phone,
    j.status AS job_status,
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
    "message"=>"Diagnosis added successfully",
    "data"=>$result
]);

}catch(Exception $e){

if($pdo->inTransaction()){
    $pdo->rollBack();
}

fail(500,"Diagnosis failed",[
    "error"=>$e->getMessage()
]);

}