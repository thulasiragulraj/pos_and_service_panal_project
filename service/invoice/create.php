<?php
/* =========================
   DYNAMIC CORS HEADERS
========================= */
 $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
header("Access-Control-Allow-Origin: " . $origin);
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Max-Age: 86400");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

/* ========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* ========================= */
function fail($c,$m,$e=[]){
    http_response_code($c);
    echo json_encode(array_merge([
        "success"=>false,
        "message"=>$m
    ],$e));
    exit;
}

/* =========================
   AUTH (admin / manager / sales)
========================= */
 $authUser = require_role(['admin','manager','technician','sales']);

 $user_id = (int)$authUser['id'];
 $user_role = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

/* ========================= */
 $data = json_decode(file_get_contents("php://input"), true);

 $job_id = (int)($data['job_id'] ?? 0);

if($job_id <= 0){
    fail(422,"job_id required");
}

try {

    $pdo->beginTransaction();

    /* =========================
       FETCH JOB
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, store_id, status
        FROM service_jobs
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);

    if(!$job){
        fail(404,"Job not found");
    }

    /* =========================
       STORE CHECK
    ========================= */
    if($user_role !== 'admin'){
        if($job['store_id'] != $user_store_id){
            fail(403,"Invalid store access");
        }
    }

    /* =========================
       STATUS CHECK (Cleaned up)
    ========================= */
    $allowedStatuses = ['completed', 'ed', 'delivered'];
    if(!in_array(strtolower($job['status']), $allowedStatuses)){
        fail(422,"Job must be completed or delivered before invoice");
    }

    /* =========================
       DUPLICATE CHECK (FIXED: Returns existing instead of 409 Error)
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, invoice_no, diagnosis_amount, parts_amount, total_amount, paid_amount, balance_amount, payment_status 
        FROM service_invoices 
        WHERE service_job_id = ?
    ");
    $stmt->execute([$job_id]);
    $existingInvoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if($existingInvoice){
        // If it already exists, roll back the transaction and return the existing data successfully
        $pdo->rollBack();
        
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "message" => "Invoice already exists",
            "data" => $existingInvoice
        ]);
        exit;
    }

    /* =========================
       PARTS TOTAL (WITH GST)
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(total_with_gst),0) as total
        FROM service_parts_used
        WHERE service_job_id = ?
    ");
    $stmt->execute([$job_id]);
    $parts_total = (float)$stmt->fetchColumn();

    /* =========================
       DIAGNOSIS FINAL COST
    ========================= */
    $stmt = $pdo->prepare("
        SELECT final_cost
        FROM service_diagnosis
        WHERE service_job_id = ?
        AND status = 'approved'
        LIMIT 1
    ");
    $stmt->execute([$job_id]);
    $diagnosis_amount = (float)($stmt->fetchColumn() ?? 0);

    /* =========================
       FINAL TOTAL
    ========================= */
    $total_amount = $parts_total + $diagnosis_amount;

    /* =========================
       GENERATE INVOICE NO
    ========================= */
    $invoice_no = "INV-" . date("YmdHis");

    /* =========================
       INSERT
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO service_invoices
        (service_job_id, invoice_no, diagnosis_amount, parts_amount, total_amount, paid_amount, balance_amount, payment_status)
        VALUES (?,?,?,?,?,?,?,?)
    ");

    $stmt->execute([
        $job_id,
        $invoice_no,
        $diagnosis_amount,
        $parts_total,
        $total_amount,
        0,
        $total_amount,
        'pending'
    ]);

    $invoice_id = $pdo->lastInsertId();

    $pdo->commit();

    /* =========================
       RESPONSE
    ========================= */
    echo json_encode([
        "success"=>true,
        "message"=>"Invoice created successfully",
        "data"=>[
            "invoice_id"=>$invoice_id,
            "invoice_no"=>$invoice_no,
            "diagnosis_amount"=>$diagnosis_amount,
            "parts_amount"=>$parts_total,
            "total_amount"=>$total_amount,
            "paid_amount"=>0,
            "balance_amount"=>$total_amount,
            "payment_status"=>"pending"
        ]
    ]);

} catch(Exception $e) {

    if($pdo->inTransaction()){
        $pdo->rollBack();
    }

    fail(500,"Invoice creation failed",[
        "error"=>$e->getMessage()
    ]);

}