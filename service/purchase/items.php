<?php
/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method only"]);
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
    echo json_encode([
        "success" => false,
        "message" => $msg
    ]);
    exit;
}

/* =========================
   AUTH
========================= */
 $authUser = require_role(['admin', 'manager']);
if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUT
========================= */
 $purchase_id = (int)($_GET['purchase_id'] ?? 0);

if ($purchase_id <= 0) {
    fail(422, "purchase_id is required");
}

/* =========================
   VERIFY PURCHASE EXISTS
========================= */
try {
    $chk = $pdo->prepare("SELECT id, purchase_no FROM service_purchases WHERE id = ?");
    $chk->execute([$purchase_id]);
    $purchase = $chk->fetch(PDO::FETCH_ASSOC);

    if (!$purchase) {
        fail(404, "Purchase not found");
    }

    /* =========================
       FETCH ITEMS
    ========================= */
    $sql = "
        SELECT 
            spi.id,
            spi.purchase_id,
            spi.product_id,
            spi.qty,
            spi.price,
            spi.total,
            sp.product_name
        FROM service_purchase_items spi
        LEFT JOIN service_products sp ON sp.id = spi.product_id
        WHERE spi.purchase_id = ?
        ORDER BY spi.id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$purchase_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       CALCULATE SUMMARY
    ========================= */
    $totalQty = 0;
    $totalBase = 0;
    $totalGst = 0;
    $totalFinal = 0;

    foreach ($items as $item) {
        $qty   = (int)$item['qty'];
        $price = (float)$item['price'];
        $line  = (float)$item['total'];

        $totalQty   += $qty;
        $totalBase  += $qty * $price;
        $totalFinal += $line;
    }

    $totalGst = $totalFinal - $totalBase;
    if ($totalGst < 0) $totalGst = 0;

    /* =========================
       RESPONSE
    ========================= */
    echo json_encode([
        "success" => true,
        "message" => "Purchase items fetched",
        "purchase" => [
            "id"          => (int)$purchase['id'],
            "purchase_no" => $purchase['purchase_no']
        ],
        "summary" => [
            "total_items"  => count($items),
            "total_qty"    => $totalQty,
            "subtotal"     => number_format($totalBase, 2, '.', ''),
            "gst_amount"   => number_format($totalGst, 2, '.', ''),
            "total_amount" => number_format($totalFinal, 2, '.', '')
        ],
        "data" => $items
    ]);

} catch (PDOException $e) {
    fail(500, "Query failed: " . $e->getMessage());
}