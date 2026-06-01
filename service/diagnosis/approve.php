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
    echo json_encode(["success"=>false,"message"=>"POST only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* =========================
   HELPERS
========================= */
function clean($v){ return trim((string)$v); }
function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge(["success"=>false,"message"=>$m],$e));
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

$diagnosis_id = (int)($data['diagnosis_id'] ?? 0);
$status = strtolower(clean($data['status'] ?? ''));
$final_cost = isset($data['final_cost']) ? (float)$data['final_cost'] : null;
$rejection_reason = clean($data['rejection_reason'] ?? '');

if($diagnosis_id <= 0) fail(422,"diagnosis_id required");
if(!in_array($status,['approved','rejected'])) fail(422,"Invalid status");

/* =========================
   START
========================= */
try{

$pdo->beginTransaction();

/* =========================
   FETCH DIAGNOSIS + JOB
========================= */
$stmt = $pdo->prepare("
SELECT d.*, j.store_id, j.status AS job_status
FROM service_diagnosis d
JOIN service_jobs j ON j.id = d.service_job_id
WHERE d.id = ?
LIMIT 1
FOR UPDATE
");
$stmt->execute([$diagnosis_id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$row) fail(404,"Diagnosis not found");

/* =========================
   STORE CHECK
========================= */
if($user_role === 'manager' && $row['store_id'] != $user_store_id){
    fail(403,"Access denied (store mismatch)");
}

/* =========================
   VALIDATION
========================= */
if($status === 'approved'){
    if($final_cost === null || $final_cost <= 0){
        fail(422,"final_cost required for approval");
    }
}

if($status === 'rejected'){
    if($rejection_reason === ''){
        fail(422,"rejection_reason required");
    }
}

/* =========================
   UPDATE DIAGNOSIS
========================= */
$stmt = $pdo->prepare("
UPDATE service_diagnosis
SET 
    status = ?,
    final_cost = ?,
    approved_by = ?,
    approved_at = NOW(),
    rejection_reason = ?
WHERE id = ?
LIMIT 1
");

$stmt->execute([
    $status,
    $status === 'approved' ? $final_cost : null,
    $user_id,
    $status === 'rejected' ? $rejection_reason : null,
    $diagnosis_id
]);

/* =========================
   UPDATE JOB STATUS
========================= */
if($status === 'approved'){
    $new_job_status = 'in_progress';
}else{
    $new_job_status = 'received'; // or custom like 'rejected'
}

$stmt = $pdo->prepare("
UPDATE service_jobs
SET status = ?
WHERE id = ?
LIMIT 1
");

$stmt->execute([
    $new_job_status,
    $row['service_job_id']
]);

/* =========================
   FETCH RESULT
========================= */
$stmt = $pdo->prepare("
SELECT d.*, j.job_no, j.customer_name
FROM service_diagnosis d
LEFT JOIN service_jobs j ON j.id = d.service_job_id
WHERE d.id = ?
");
$stmt->execute([$diagnosis_id]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

$pdo->commit();

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Diagnosis ".$status." successfully",
    "job_status"=>$new_job_status,
    "data"=>$result
]);

}catch(Exception $e){
    if($pdo->inTransaction()) $pdo->rollBack();
    fail(500,"Failed",["error"=>$e->getMessage()]);
}