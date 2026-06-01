<?php
/* ================== HEADERS ================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *"); 
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require '../../config/db.php';
require '../../config/jwt.php';

/* ================== AUTH ================== */
$user = require_auth();
$user_id = $user['id'];

/* ================== INPUT ================== */
$data = json_decode(file_get_contents("php://input"), true);

if (
    empty($data['sale_id']) || 
    empty($data['discount_type']) || 
    !isset($data['discount_value'])
) {
    echo json_encode([
        "status" => false,
        "message" => "sale_id, discount_type, discount_value required"
    ]);
    exit;
}

$sale_id = $data['sale_id'];
$type    = strtolower($data['discount_type']);
$value   = $data['discount_value'];

/* ================== GET SALE ================== */
$stmt = $pdo->prepare("
    SELECT id, sold_by, subtotal, tax_amount 
    FROM sales 
    WHERE id = ?
");
$stmt->execute([$sale_id]);
$sale = $stmt->fetch();

if (!$sale) {
    echo json_encode([
        "status" => false,
        "message" => "Sale not found"
    ]);
    exit;
}

/* ================== OWNERSHIP ================== */
if ($sale['sold_by'] != $user_id) {
    echo json_encode([
        "status" => false,
        "message" => "Access denied"
    ]);
    exit;
}

/* ================== VALIDATION ================== */
if ($value < 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid discount value"
    ]);
    exit;
}

$subtotal = $sale['subtotal'];
$tax      = $sale['tax_amount'];
$gross_total = $subtotal + $tax;

/* ================== CALCULATION ================== */
if ($type === "amount") {

    // Apply on subtotal only
    if ($value > $subtotal) {
        echo json_encode([
            "status" => false,
            "message" => "Discount cannot exceed subtotal"
        ]);
        exit;
    }

    $discount = $value;
    $new_total = ($subtotal - $discount) + $tax;

} elseif ($type === "percentage") {

    // Apply on total (subtotal + tax)
    if ($value > 100) {
        echo json_encode([
            "status" => false,
            "message" => "Percentage cannot exceed 100"
        ]);
        exit;
    }

    $discount = ($gross_total * $value) / 100;
    $new_total = $gross_total - $discount;

} else {
    echo json_encode([
        "status" => false,
        "message" => "Invalid discount type"
    ]);
    exit;
}

/* ================== UPDATE ================== */
$stmt = $pdo->prepare("
    UPDATE sales 
    SET 
        discount = ?, 
        discount_type = ?, 
        total_amount = ?
    WHERE id = ?
");

$stmt->execute([
    round($discount,2),
    $type,
    round($new_total,2),
    $sale_id
]);

/* ================== RESPONSE ================== */
echo json_encode([
    "status" => true,
    "message" => "Discount applied successfully",
    "data" => [
        "sale_id" => $sale_id,
        "subtotal" => $subtotal,
        "tax" => $tax,
        "gross_total" => $gross_total,
        "discount_type" => $type,
        "discount_value" => $value,
        "discount_amount" => round($discount,2),
        "total_amount" => round($new_total,2)
    ]
]);