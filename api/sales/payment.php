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
    echo json_encode(["status" => false, "message" => "POST method only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

/* =========================
   AUTH
========================= */
 $user = require_auth();
 $user_id = (int)($user['id'] ?? 0);
 $user_role = strtolower($user['role'] ?? '');

/* =========================
   INPUT
========================= */
 $data = json_decode(file_get_contents("php://input"), true);

if (empty($data['sale_id']) || !isset($data['paid_amount'])) {
    echo json_encode([
        "status" => false,
        "message" => "sale_id and paid_amount required"
    ]);
    exit;
}

 $sale_id = (int)$data['sale_id'];
 $new_payment = (float)$data['paid_amount'];

/* ✅ FIX: Accept both 'payment_method' and 'payment_mode' */
 $payment_method = strtolower(trim($data['payment_method'] ?? $data['payment_mode'] ?? ''));

/* =========================
   VALIDATION
========================= */
 $allowed_methods = ['cash', 'card', 'upi', 'bank'];
if ($payment_method === '' || !in_array($payment_method, $allowed_methods)) {
    echo json_encode([
        "status" => false,
        "message" => "Valid payment method required (cash, card, upi, bank)"
    ]);
    exit;
}

if (!is_numeric($new_payment) || $new_payment <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid payment amount"
    ]);
    exit;
}

try {
    /* =========================
       START TRANSACTION
    ========================= */
    $pdo->beginTransaction();

    /* =========================
       GET SALE (WITH LOCK)
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, sold_by, store_id, total_amount, paid_amount, balance_amount, status 
        FROM sales 
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$sale_id]);
    $sale = $stmt->fetch();

    if (!$sale) {
        $pdo->rollBack();
        echo json_encode(["status" => false, "message" => "Sale not found"]);
        exit;
    }

    /* =========================
       ACCESS CHECK
    ========================= */
    if ($user_role === 'sales') {
        if ((int)$sale['sold_by'] !== $user_id) {
            $pdo->rollBack();
            echo json_encode(["status" => false, "message" => "Access denied"]);
            exit;
        }
    }

    /* =========================
       BLOCK COMPLETED
    ========================= */
    if ($sale['status'] === 'completed') {
        $pdo->rollBack();
        echo json_encode(["status" => false, "message" => "Sale already completed"]);
        exit;
    }

    /* =========================
       CALCULATION
    ========================= */
    $current_paid = (float)$sale['paid_amount'];
    $total_amount = (float)$sale['total_amount'];

    if ($new_payment > ($total_amount - $current_paid)) {
        $pdo->rollBack();
        echo json_encode([
            "status" => false, 
            "message" => "Payment exceeds balance. Max: ₹" . number_format($total_amount - $current_paid, 2)
        ]);
        exit;
    }

    $updated_paid = $current_paid + $new_payment;
    $balance = $total_amount - $updated_paid;

    /* =========================
       STATUS LOGIC
    ========================= */
    if ($balance <= 0) {
        $status = 'completed';
        $balance = 0;
    } elseif ($updated_paid > 0) {
        $status = 'partial';
    } else {
        $status = 'pending';
    }

    /* =========================
       INSERT INTO sales_payments TABLE
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO sales_payments 
        (invoice_id, amount, payment_mode, paid_on) 
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([
        $sale_id,
        $new_payment,
        $payment_method
    ]);

    $payment_id = $pdo->lastInsertId();

    /* =========================
       UPDATE sales TABLE
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE sales 
        SET 
            paid_amount = ?, 
            balance_amount = ?, 
            status = ?,
            payment_mode = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $updated_paid,
        $balance,
        $status,
        $payment_method,
        $sale_id
    ]);

    /* =========================
       COMMIT
    ========================= */
    $pdo->commit();

    /* =========================
       RESPONSE
    ========================= */
    echo json_encode([
        "status" => true,
        "message" => "Payment updated successfully",
        "data" => [
            "sale_id" => $sale_id,
            "payment_id" => $payment_id,
            "total_amount" => $total_amount,
            "previous_paid" => $current_paid,
            "this_payment" => $new_payment,
            "paid_amount" => $updated_paid,
            "balance_amount" => $balance,
            "payment_method" => $payment_method,
            "status" => $status
        ]
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Payment failed: " . $e->getMessage()
    ]);
}