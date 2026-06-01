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

function fail($c, $m, $e = []) {
    http_response_code($c);
    echo json_encode(array_merge(["success" => false, "message" => $m], $e));
    exit;
}

 $authUser = require_role(['admin', 'manager', 'sales']);
 $user_id = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

 $data = json_decode(file_get_contents("php://input"), true);
 $job_id = (int)($data['job_id'] ?? 0);

if ($job_id <= 0) fail(422, "job_id required");

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id, store_id, status
        FROM service_jobs
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$job) fail(404, "Job not found");
    if ($job['status'] !== 'completed') fail(422, "Job must be completed before delivering");

    // Store check for managers/sales
    if (($user_role === 'manager' || $user_role === 'sales') && (int)$job['store_id'] !== $user_store_id) {
        fail(403, "Store mismatch");
    }

    // Update status
    $stmt = $pdo->prepare("
        UPDATE service_jobs
        SET status = 'delivered', delivered_by = ?, delivered_at = NOW()
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$user_id, $job_id]);

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Job marked as delivered successfully"
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail(500, "Failed to deliver job", ["error" => $e->getMessage()]);
}