<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

function clean($v) { return trim((string)$v); }
function fail($c, $m, $e = []) {
    http_response_code($c);
    echo json_encode(array_merge(["success" => false, "message" => $m], $e));
    exit;
}

 $authUser = require_role(['admin', 'manager', 'technician']);
 $user_id = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

 $data = json_decode(file_get_contents("php://input"), true);
 $job_id = (int)($data['job_id'] ?? 0);
 $status = clean($data['status'] ?? '');

if ($job_id <= 0) fail(422, "job_id required");

 $allowed = ['received', 'diagnosis', 'in_progress', 'completed', 'delivered'];
if (!in_array($status, $allowed)) fail(422, "Invalid status");

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT id, assigned_to, store_id, status FROM service_jobs WHERE id = ? LIMIT 1 FOR UPDATE");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$job) fail(404, "Job not found");

    if ($user_role === 'technician' && (int)$job['assigned_to'] !== $user_id) fail(403, "Not your job");
    if ($user_role === 'manager' && (int)$job['store_id'] !== $user_store_id) fail(403, "Store mismatch");

    // ✅ COMPLETING JOB
    if ($status === 'completed') {
        $final_cost = isset($data['final_cost']) ? (float)$data['final_cost'] : null;
        $notes = clean($data['notes'] ?? '');

        $stmt = $pdo->prepare("
            UPDATE service_jobs 
            SET status = ?, final_cost = ?, completion_notes = ? 
            WHERE id = ? LIMIT 1
        ");
        $stmt->execute([$status, $final_cost, $notes ?: null, $job_id]);
    } 
    
    // ✅ DELIVERING JOB
    else if ($status === 'delivered') {
        $stmt = $pdo->prepare("
            UPDATE service_jobs 
            SET status = ?, delivered_by = ?, delivered_at = NOW() 
            WHERE id = ? LIMIT 1
        ");
        $stmt->execute([$status, $user_id, $job_id]);
    } 
    
    // ✅ NORMAL STATUS UPDATE
    else {
        $stmt = $pdo->prepare("UPDATE service_jobs SET status = ? WHERE id = ? LIMIT 1");
        $stmt->execute([$status, $job_id]);
    }

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Status updated to " . $status
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail(500, "Failed", ["error" => $e->getMessage()]);
}