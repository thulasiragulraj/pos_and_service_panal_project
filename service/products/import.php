<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST only"]);
    exit;
}

/* =========================
   REQUIRED FILES
========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../vendor/autoload.php";

use PhpOffice\PhpSpreadsheet\IOFactory;

/* =========================
   AUTH (ADMIN ONLY)
========================= */
$authUser = require_role(['admin']);
if (!$authUser) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Unauthorized"]);
    exit;
}

/* =========================
   FILE VALIDATION
========================= */
if (!isset($_FILES['file'])) {
    echo json_encode(["success" => false, "message" => "File required"]);
    exit;
}

$file = $_FILES['file'];

if ($file['size'] > 5 * 1024 * 1024) {
    echo json_encode(["success" => false, "message" => "Max 5MB"]);
    exit;
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($ext, ['csv', 'xlsx'])) {
    echo json_encode(["success" => false, "message" => "Only CSV/XLSX"]);
    exit;
}

/* =========================
   READ FILE
========================= */
$rows = [];

if ($ext === 'csv') {
    $handle = fopen($file['tmp_name'], "r");
    while (($data = fgetcsv($handle)) !== false) {
        $rows[] = $data;
    }
    fclose($handle);
} else {
    $spreadsheet = IOFactory::load($file['tmp_name']);
    $rows = $spreadsheet->getActiveSheet()->toArray();
}

if (empty($rows)) {
    echo json_encode(["success" => false, "message" => "Empty file"]);
    exit;
}

/* =========================
   HEADER VALIDATION
========================= */
$expected = [
    'product_name','brand_id','model_id','category_id',
    'purchase_price','sale_price','gst'
];

$header = array_map(function ($h) {
    $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);
    return strtolower(trim($h));
}, $rows[0]);

if ($header !== $expected) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid header",
        "expected" => $expected,
        "received" => $header
    ]);
    exit;
}
/* =========================
   PROCESS DATA
========================= */
 $dataRows = array_slice($rows, 1);

 $validRows = [];
 $errors = [];
 $rowNum = 0; // ✅ CHANGED FROM 1 to 0 (so first data row is Row 1, not Row 2)

foreach ($dataRows as $row) {
    $rowNum++;

    if (count($row) < 7) {
        $errors[] = "Row $rowNum: Column mismatch";
        continue;
    }

    $product_name = trim($row[0]);
    $brand_id     = (int)$row[1];
    $model_id     = (int)$row[2];
    $category_id  = (int)$row[3];
    $purchase_price = $row[4];
    $sale_price     = $row[5];
    $gst            = $row[6];

    /* ===== BASIC VALIDATION ===== */
    if ($brand_id <= 0 || $model_id <= 0 || $category_id <= 0) {
        $errors[] = "Row $rowNum: invalid IDs";
        continue;
    }

    if (!is_numeric($purchase_price) || $purchase_price < 0) {
        $errors[] = "Row $rowNum: invalid purchase_price";
        continue;
    }

    if (!is_numeric($sale_price) || $sale_price < 0) {
        $errors[] = "Row $rowNum: invalid sale_price";
        continue;
    }

    if (!is_numeric($gst) || $gst < 0) {
        $errors[] = "Row $rowNum: invalid gst";
        continue;
    }

    /* ===== FK CHECK ===== */
    $stmt = $pdo->prepare("SELECT id FROM brands WHERE id=?");
    $stmt->execute([$brand_id]);
    if (!$stmt->fetch()) {
        $errors[] = "Row $rowNum: brand_id not found";
        continue;
    }

    $stmt = $pdo->prepare("SELECT model_name FROM service_models WHERE id=?");
    $stmt->execute([$model_id]);
    $model = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$model) {
        $errors[] = "Row $rowNum: model_id not found";
        continue;
    }

    $stmt = $pdo->prepare("SELECT category_name FROM service_categories WHERE id=?");
    $stmt->execute([$category_id]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$category) {
        $errors[] = "Row $rowNum: category_id not found";
        continue;
    }

    /* ===== AUTO PRODUCT NAME ===== */
    if ($product_name === '' || $product_name === null) {
        $product_name = $model['model_name'] . ' ' . $category['category_name'];
    }

    /* ===== DUPLICATE CHECK ===== */
    $stmt = $pdo->prepare("
        SELECT id FROM service_products
        WHERE LOWER(product_name)=LOWER(?)
        AND brand_id=? AND model_id=? AND category_id=?
        LIMIT 1
    ");

    $stmt->execute([
        $product_name,
        $brand_id,
        $model_id,
        $category_id
    ]);

    if ($stmt->fetch()) {
        $errors[] = "Row $rowNum: duplicate product";
        continue;
    }

    $validRows[] = [
        $product_name,
        $brand_id,
        $model_id,
        $category_id,
        number_format($purchase_price,2,'.',''),
        number_format($sale_price,2,'.',''),
        number_format($gst,2,'.','')
    ];
}

/* =========================
   INSERT
========================= */
$inserted = 0;

if (!empty($validRows)) {

    $pdo->beginTransaction();

    try {

        $stmt = $pdo->prepare("
            INSERT INTO service_products
            (product_name, brand_id, model_id, category_id,
             purchase_price, sale_price, gst, created_at)
            VALUES (?,?,?,?,?,?,?,NOW())
        ");

        foreach ($validRows as $row) {
            $stmt->execute($row);
            $inserted++;
        }

        $pdo->commit();

    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode([
            "success" => false,
            "message" => "Insert failed",
            "error" => $e->getMessage()
        ]);
        exit;
    }
}

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "inserted" => $inserted,
    "failed" => count($errors),
    "errors" => $errors
]);
exit;