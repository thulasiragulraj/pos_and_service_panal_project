<?php
/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST only"]);
    exit;
}

require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function fail($code, $msg)
{
    http_response_code($code);
    echo json_encode(["success" => false, "message" => $msg]);
    exit;
}

/* =========================
   AUTH (ADMIN ONLY)
========================= */
 $authUser = require_role(['admin']);
if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUT
========================= */
 $data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    fail(400, "Invalid JSON");
}

 $purchase_id = (int)($data['purchase_id'] ?? 0);
 $paid_amount = $data['paid_amount'] ?? null;
 $payment_method = $data['payment_method'] ?? 'cash';
 $reference_no = $data['reference_no'] ?? null;
 $notes = $data['notes'] ?? null;

if ($purchase_id <= 0) {
    fail(422, "purchase_id required");
}

if (!is_numeric($paid_amount) || $paid_amount <= 0) {
    fail(422, "paid_amount must be valid number > 0");
}

 $paid_amount = (float)$paid_amount;

/* =========================
   FETCH PURCHASE
========================= */
 $stmt = $pdo->prepare("
    SELECT id, total_amount, payment_status
    FROM purchases
    WHERE id = ?
    LIMIT 1
");
 $stmt->execute([$purchase_id]);
 $purchase = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$purchase) {
    fail(404, "Purchase not found");
}

 $total = (float)$purchase['total_amount'];

/* =========================
   ★ VERIFY TABLE EXISTS
========================= */
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'purchase_payments'");
    $tableExists = $stmt->fetch();
    
    if (!$tableExists) {
        // Auto-create table if missing
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `purchase_payments` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `purchase_id` INT(11) UNSIGNED NOT NULL,
                `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `payment_method` VARCHAR(50) DEFAULT NULL,
                `reference_no` VARCHAR(100) DEFAULT NULL,
                `notes` TEXT DEFAULT NULL,
                `created_by` INT(11) UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                INDEX `idx_purchase_id` (`purchase_id`),
                INDEX `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
} catch (PDOException $e) {
    fail(500, "Database setup error: " . $e->getMessage());
}

/* =========================
   ★ GET CURRENT PAID
========================= */
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0) AS total_paid
        FROM purchase_payments
        WHERE purchase_id = ?
    ");
    $stmt->execute([$purchase_id]);
    $res = $stmt->fetch(PDO::FETCH_ASSOC);
    $current_paid = (float)$res['total_paid'];
} catch (PDOException $e) {
    $current_paid = 0;
}

/* =========================
   ★ VALIDATE PAYMENT
========================= */
if ($current_paid >= $total) {
    fail(422, "This purchase is already fully paid");
}

if ($paid_amount > ($total - $current_paid)) {
    fail(422, "Payment amount exceeds remaining balance of ₹" . number_format($total - $current_paid, 2));
}

/* =========================
   ★ INSERT PAYMENT RECORD
========================= */
try {
    $stmt = $pdo->prepare("
        INSERT INTO purchase_payments (
            purchase_id, 
            amount,
            payment_method,
            reference_no,
            notes,
            created_by, 
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $stmt->execute([
        $purchase_id,
        $paid_amount,
        $payment_method,
        $reference_no,
        $notes,
        $authUser['id'] ?? null
    ]);
    
    $payment_id = $pdo->lastInsertId();

} catch (PDOException $e) {
    fail(500, "Failed to save payment record: " . $e->getMessage());
}

/* =========================
   ★ CALCULATE NEW TOTALS
========================= */
 $new_paid = $current_paid + $paid_amount;
 $new_balance = $total - $new_paid;

if ($new_balance <= 0.005) {  // Handle floating point
    $status = 'paid';
    $excess = max(0, $new_paid - $total);
    $final_balance = 0;
} elseif ($new_paid > 0) {
    $status = 'partial';
    $excess = 0;
    $final_balance = round($new_balance, 2);
} else {
    $status = 'unpaid';
    $excess = 0;
    $final_balance = round($new_balance, 2);
}

/* =========================
   ★ UPDATE PURCHASE STATUS
========================= */
 $stmt = $pdo->prepare("
    UPDATE purchases
    SET payment_status = ?
    WHERE id = ?
");

 $stmt->execute([
    $status,
    $purchase_id
]);

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Payment recorded successfully",
    "data" => [
        "payment_id" => (int)$payment_id,
        "purchase_id" => $purchase_id,
        "this_payment" => $paid_amount,
        "previous_paid" => $current_paid,
        "total_paid" => round($new_paid, 2),
        "total_amount" => $total,
        "balance_amount" => $final_balance,
        "excess_amount" => $excess,
        "payment_status" => $status
    ]
], JSON_UNESCAPED_UNICODE);

exit;