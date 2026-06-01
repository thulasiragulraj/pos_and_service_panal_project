<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

function fail($c, $m) {
    http_response_code($c);
    echo json_encode(["success" => false, "message" => $m]);
    exit;
}

 $authUser = require_role(['admin', 'manager', 'technician', 'sales']);
 $user_id = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

 $job_id = (int)($_GET['id'] ?? 0);
if ($job_id <= 0) fail(422, "Job ID required");

// Base query with all JOINs
 $sql = "
    SELECT 
        j.*,
        b.brand_name,
        m.model_name,
        c.category_name,
        u.name AS assigned_to_name,
        s.store_name,
        cu.name AS created_by_name
    FROM service_jobs j
    LEFT JOIN brands b ON b.id = j.brand_id
    LEFT JOIN service_models m ON m.id = j.model_id
    LEFT JOIN service_categories c ON c.id = j.category_id
    LEFT JOIN users u ON u.id = j.assigned_to
    LEFT JOIN stores s ON s.id = j.store_id
    LEFT JOIN users cu ON cu.id = j.created_by
    WHERE j.id = ?
";

// Role-based security
 $params = [$job_id];
if ($user_role === 'manager' || $user_role === 'sales') {
    $sql .= " AND j.store_id = ?";
    $params[] = $user_store_id;
}
if ($user_role === 'technician') {
    $sql .= " AND j.assigned_to = ?";
    $params[] = $user_id;
}

 $sql .= " LIMIT 1";

 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) fail(404, "Job not found");

echo json_encode([
    "success" => true,
    "data" => $job
]);