<?php
/* =========================
   HEADERS + CORS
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
 $authUser = require_role(['admin','manager','sales']);

 $user_id   = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store= (int)$authUser['store_id'];

/* =========================
   INPUT
========================= */
 $data = json_decode(file_get_contents("php://input"), true);

if(!is_array($data)){
    fail(400,"Invalid JSON");
}

 $customer_name = clean($data['customer_name'] ?? '');
 $phone         = clean($data['phone'] ?? '');
 $brand_id      = (int)($data['brand_id'] ?? 0);
 $model_id      = (int)($data['model_id'] ?? 0);
 $category_id   = (int)($data['category_id'] ?? 0);
 $imei_no       = clean($data['imei_no'] ?? '');
 $problem_desc  = clean($data['problem_description'] ?? '');
 $store_id      = (int)($data['store_id'] ?? 0);
 $assigned_to   = isset($data['assigned_to']) ? (int)$data['assigned_to'] : 0;
 $initial_notes = clean($data['initial_notes'] ?? '');

/* =========================
   VALIDATION
========================= */
if($customer_name === '') fail(422,"customer_name required");
if($phone === '') fail(422,"phone required");
if(!preg_match('/^[0-9]{10}$/',$phone)){
    fail(422,"Invalid phone");
}

if($brand_id <= 0) fail(422,"brand_id required");
if($model_id <= 0) fail(422,"model_id required");
if($category_id <= 0) fail(422,"category_id required");
if($problem_desc === '') fail(422,"problem_description required");

if($imei_no !== '' && !preg_match('/^[0-9]{10,15}$/',$imei_no)){
    fail(422,"Invalid IMEI");
}

/* =========================
   STORE LOGIC
========================= */
if($user_role === 'admin'){
    if($store_id <= 0){
        fail(422,"store_id required for admin");
    }
}else{
    $store_id = $user_store;
}

/* validate store */
 $stmt = $pdo->prepare("SELECT id FROM stores WHERE id=? LIMIT 1");
 $stmt->execute([$store_id]);
if(!$stmt->fetchColumn()){
    fail(404,"store not found");
}

/* =========================
   FOREIGN VALIDATION
========================= */

/* brand */
 $stmt = $pdo->prepare("SELECT id FROM brands WHERE id=? LIMIT 1");
 $stmt->execute([$brand_id]);
if(!$stmt->fetchColumn()){
    fail(404,"brand not found");
}

/* model */
 $stmt = $pdo->prepare("SELECT id FROM service_models WHERE id=? LIMIT 1");
 $stmt->execute([$model_id]);
if(!$stmt->fetchColumn()){
    fail(404,"model not found");
}

/* category */
 $stmt = $pdo->prepare("SELECT id FROM service_categories WHERE id=? LIMIT 1");
 $stmt->execute([$category_id]);
if(!$stmt->fetchColumn()){
    fail(404,"category not found");
}

/* validate technician if provided */
if($assigned_to > 0){
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id=? LIMIT 1");
    $stmt->execute([$assigned_to]);
    if(!$stmt->fetchColumn()){
        fail(404,"Technician not found");
    }
}

/* =========================
   GENERATE JOB NO
========================= */
function generateJobNo($pdo){
    $prefix = "JOB-".date("Ymd")."-";

    $stmt = $pdo->prepare("
        SELECT job_no
        FROM service_jobs
        WHERE job_no LIKE ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$prefix.'%']);
    $last = $stmt->fetchColumn();

    $num = $last ? (int)substr($last,-4) + 1 : 1;

    return $prefix.str_pad($num,4,'0',STR_PAD_LEFT);
}

 $job_no = generateJobNo($pdo);

/* =========================
   INSERT
========================= */
 $stmt = $pdo->prepare("
    INSERT INTO service_jobs
    (job_no, customer_name, phone, brand_id, model_id, category_id, imei_no, problem_description, initial_notes, status, assigned_to, store_id, created_by, created_at)
    VALUES (?,?,?,?,?,?,?,?,?, 'received', ?, ?, ?, NOW())
");

 $stmt->execute([
    $job_no,               // 1
    $customer_name,        // 2
    $phone,                // 3
    $brand_id,             // 4
    $model_id,             // 5
    $category_id,          // 6
    $imei_no ?: null,      // 7
    $problem_desc,         // 8
    $initial_notes ?: null,// 9
    $assigned_to ?: null,  // 10
    $store_id,             // 11
    $user_id,              // 12
]);

/* =========================
   FETCH CREATED DATA
========================= */
 $job_id = $pdo->lastInsertId();

 $stmt = $pdo->prepare("
    SELECT 
        j.*,
        b.brand_name,
        m.model_name,
        c.category_name,
        u.name AS assigned_to_name,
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
 $job = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"=>true,
    "message"=>"Service job created successfully",
    "data"=>$job
]);