<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','POST'])) {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"PUT/POST only"]);
    exit;
}

/* ========================= */
require "../../config/db.php";
require "../../config/jwt.php";

/* ========================= */
function clean($v){ return trim((string)$v); }
function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge(["success"=>false,"message"=>$m],$e));
    exit;
}

/* =========================
   AUTH (ADMIN)
========================= */
$authUser = require_role(['admin']);
if (!$authUser) fail(401,"Unauthorized");

/* =========================
   INPUT
========================= */
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) fail(400,"Invalid JSON");

$id         = (int)($data['id'] ?? 0);
$brand_id   = (int)($data['brand_id'] ?? 0);
$model_name = clean($data['model_name'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($id <= 0) fail(422,"id is required");
if ($brand_id <= 0) fail(422,"brand_id is required");

if ($model_name === '') fail(422,"model_name is required");

if (strlen($model_name) < 2 || strlen($model_name) > 100) {
    fail(422,"model_name must be 2-100 chars");
}

if (!preg_match('/^[a-zA-Z0-9\s\-\&\.\(\)\/\+]+$/', $model_name)) {
    fail(422,"Invalid characters in model_name");
}

/* =========================
   MODEL EXISTS
========================= */
$stmt = $pdo->prepare("SELECT id FROM service_models WHERE id=?");
$stmt->execute([$id]);
if (!$stmt->fetch()) fail(404,"Model not found");

/* =========================
   BRAND EXISTS
========================= */
$stmt = $pdo->prepare("SELECT id FROM brands WHERE id=?");
$stmt->execute([$brand_id]);
if (!$stmt->fetch()) fail(404,"Brand not found");

/* =========================
   DUPLICATE CHECK
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM service_models
    WHERE brand_id=? AND LOWER(model_name)=LOWER(?)
    AND id != ?
    LIMIT 1
");
$stmt->execute([$brand_id,$model_name,$id]);

if ($stmt->fetch()) {
    fail(409,"Duplicate model for this brand");
}

/* =========================
   UPDATE
========================= */
try {
    $stmt = $pdo->prepare("
        UPDATE service_models
        SET brand_id=?, model_name=?
        WHERE id=?
    ");
    $stmt->execute([$brand_id,$model_name,$id]);

} catch (PDOException $e) {
    fail(500,"Update failed",["error"=>$e->getMessage()]);
}

/* =========================
   FETCH UPDATED
========================= */
$stmt = $pdo->prepare("
    SELECT sm.id, sm.brand_id, b.brand_name, sm.model_name, sm.created_at
    FROM service_models sm
    JOIN brands b ON b.id=sm.brand_id
    WHERE sm.id=?
");
$stmt->execute([$id]);
$model = $stmt->fetch(PDO::FETCH_ASSOC);

/* ========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Model updated successfully",
    "data"=>$model
]);
exit;