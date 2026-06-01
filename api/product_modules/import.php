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
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "File required"]);
    exit;
}

$file = $_FILES['file'];

$maxSize = 5 * 1024 * 1024; // 5MB
if ($file['size'] > $maxSize) {
    http_response_code(422);
    echo json_encode(["success" => false, "message" => "Max file size 5MB"]);
    exit;
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($ext, ['csv', 'xlsx'])) {
    http_response_code(422);
    echo json_encode(["success" => false, "message" => "Only CSV/XLSX allowed"]);
    exit;
}

/* =========================
   READ FILE
========================= */
$rows = [];

if ($ext === 'csv') {
    if (($handle = fopen($file['tmp_name'], "r")) === false) {
        echo json_encode(["success" => false, "message" => "Unable to read CSV"]);
        exit;
    }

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
   HEADER VALIDATION (BOM FIXED)
========================= */
$expected = [
    'brand_id','model_name','color','ram','storage',
    'purchase_price','sale_price','gst','reorder_level'
];

$header = array_map(function ($h) {
    // Remove BOM
    $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);

    // Remove invisible characters
    $h = preg_replace('/[^\PC\s]/u', '', $h);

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
$rowNum = 1;

foreach ($dataRows as $row) {
    $rowNum++;

    if (count($row) < 9) {
        $errors[] = "Row $rowNum: Invalid column count";
        continue;
    }

    $brand_id       = (int)$row[0];
    $model_name     = trim($row[1]);
    $color          = trim($row[2]) ?: null;
    $ram            = trim($row[3]) ?: null;
    $storage        = trim($row[4]) ?: null;
    $purchase_price = $row[5];
    $sale_price     = $row[6];
    $gst            = $row[7];
    $reorder_level  = $row[8];

    /* ===== VALIDATION ===== */
    if ($brand_id <= 0) {
        $errors[] = "Row $rowNum: Invalid brand_id";
        continue;
    }

    if ($model_name === '') {
        $errors[] = "Row $rowNum: model_name required";
        continue;
    }

    if (!is_numeric($purchase_price) || $purchase_price < 0) {
        $errors[] = "Row $rowNum: Invalid purchase_price";
        continue;
    }

    if (!is_numeric($sale_price) || $sale_price < 0) {
        $errors[] = "Row $rowNum: Invalid sale_price";
        continue;
    }

    if (!is_numeric($gst) || $gst < 0) {
        $errors[] = "Row $rowNum: Invalid gst";
        continue;
    }

    if (!is_numeric($reorder_level) || $reorder_level < 0) {
        $errors[] = "Row $rowNum: Invalid reorder_level";
        continue;
    }

    /* ===== BRAND CHECK ===== */
    $stmt = $pdo->prepare("SELECT id FROM brands WHERE id=?");
    $stmt->execute([$brand_id]);

    if (!$stmt->fetch()) {
        $errors[] = "Row $rowNum: Brand not found";
        continue;
    }

    /* ===== DUPLICATE CHECK ===== */
    $stmt = $pdo->prepare("
        SELECT id FROM product_models
        WHERE brand_id=? AND LOWER(model_name)=LOWER(?)
        AND (color=? OR (color IS NULL AND ? IS NULL))
        AND (ram=? OR (ram IS NULL AND ? IS NULL))
        AND (storage=? OR (storage IS NULL AND ? IS NULL))
        LIMIT 1
    ");

    $stmt->execute([
        $brand_id,
        $model_name,
        $color, $color,
        $ram, $ram,
        $storage, $storage
    ]);

    if ($stmt->fetch()) {
        $errors[] = "Row $rowNum: Duplicate product";
        continue;
    }

    $validRows[] = [
        $brand_id,
        $model_name,
        $color,
        $ram,
        $storage,
        number_format($purchase_price, 2, '.', ''),
        number_format($sale_price, 2, '.', ''),
        number_format($gst, 2, '.', ''),
        (int)$reorder_level
    ];
}

/* =========================
   INSERT DATA
========================= */
$inserted = 0;

if (!empty($validRows)) {

    $pdo->beginTransaction();

    try {

        foreach ($validRows as $row) {
            $stmt = $pdo->prepare("
                INSERT INTO product_models
                (brand_id,model_name,color,ram,storage,
                purchase_price,sale_price,gst,reorder_level,created_at)
                VALUES (?,?,?,?,?,?,?,?,?,NOW())
            ");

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