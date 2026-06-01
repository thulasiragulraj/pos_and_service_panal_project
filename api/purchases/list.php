<?php
/* =========================
   HEADERS + CORS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "GET method only"
    ], JSON_UNESCAPED_UNICODE);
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
function clean($value)
{
    return trim((string)$value);
}

function fail($code, $message, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

/* =========================
   AUTH CHECK - ADMIN ONLY
========================= */
 $authUser = require_role(['admin']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUTS
========================= */
 $page              = (int)($_GET['page'] ?? 1);
 $limit             = (int)($_GET['limit'] ?? 10);
 $q                 = clean($_GET['q'] ?? '');
 $supplier_id       = (int)($_GET['supplier_id'] ?? 0);
 $store_id          = (int)($_GET['store_id'] ?? 0);
 $payment_status    = strtolower(clean($_GET['payment_status'] ?? ''));
 $purchase_date_from= clean($_GET['purchase_date_from'] ?? '');
 $purchase_date_to  = clean($_GET['purchase_date_to'] ?? '');
 $sort_by           = clean($_GET['sort_by'] ?? 'id');
 $sort_order        = strtolower(clean($_GET['sort_order'] ?? 'desc'));

/* =========================
   PAGINATION VALIDATION
========================= */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

 $offset = ($page - 1) * $limit;

/* =========================
   SORT VALIDATION
========================= */
 $allowedSortBy = [
    'id'             => 'p.id',
    'purchase_no'    => 'p.purchase_no',
    'supplier_id'    => 'p.supplier_id',
    'supplier_name'  => 'sup.supplier_name',
    'store_id'       => 'p.store_id',
    'store_name'     => 'st.store_name',
    'invoice_no'     => 'p.invoice_no',
    'purchase_date'  => 'p.purchase_date',
    'total_amount'   => 'p.total_amount',
    'gst'            => 'p.gst',
    'payment_status' => 'p.payment_status',
    'created_at'     => 'p.created_at'
];

if (!array_key_exists($sort_by, $allowedSortBy)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

 $orderBySql = $allowedSortBy[$sort_by] . ' ' . strtoupper($sort_order);

/* =========================
   FILTER VALIDATION
========================= */
 $allowedPaymentStatuses = ['unpaid', 'partial', 'paid'];
if ($payment_status !== '' && !in_array($payment_status, $allowedPaymentStatuses, true)) {
    fail(422, "payment_status must be unpaid, partial, or paid");
}

if ($purchase_date_from !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $purchase_date_from);
    if (!$dt || $dt->format('Y-m-d') !== $purchase_date_from) {
        fail(422, "purchase_date_from must be in Y-m-d format");
    }
}

if ($purchase_date_to !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $purchase_date_to);
    if (!$dt || $dt->format('Y-m-d') !== $purchase_date_to) {
        fail(422, "purchase_date_to must be in Y-m-d format");
    }
}

if ($purchase_date_from !== '' && $purchase_date_to !== '' && $purchase_date_from > $purchase_date_to) {
    fail(422, "purchase_date_from cannot be greater than purchase_date_to");
}

/* =========================
   OPTIONAL REFERENCE CHECKS
========================= */
try {
    if ($supplier_id > 0) {
        $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE id = ? LIMIT 1");
        $stmt->execute([$supplier_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "supplier_id not found");
        }
    }

    if ($store_id > 0) {
        $stmt = $pdo->prepare("SELECT id FROM stores WHERE id = ? LIMIT 1");
        $stmt->execute([$store_id]);
        if (!$stmt->fetchColumn()) {
            fail(404, "store_id not found");
        }
    }
} catch (PDOException $e) {
    fail(500, "Failed to verify filters", ["error" => $e->getMessage()]);
}

/* =========================
   BUILD WHERE (NO payment_status filter here - we filter in PHP)
========================= */
 $where = [];
 $params = [];

if ($supplier_id > 0) {
    $where[] = "p.supplier_id = :supplier_id";
    $params[':supplier_id'] = $supplier_id;
}

if ($store_id > 0) {
    $where[] = "p.store_id = :store_id";
    $params[':store_id'] = $store_id;
}

// ★ DON'T filter payment_status in SQL - we'll filter in PHP after calculating

if ($purchase_date_from !== '') {
    $where[] = "p.purchase_date >= :purchase_date_from";
    $params[':purchase_date_from'] = $purchase_date_from;
}

if ($purchase_date_to !== '') {
    $where[] = "p.purchase_date <= :purchase_date_to";
    $params[':purchase_date_to'] = $purchase_date_to;
}

if ($q !== '') {
    $where[] = "(
        CAST(p.id AS CHAR) LIKE :q_purchase_id OR
        p.purchase_no LIKE :q_purchase_no OR
        sup.supplier_name LIKE :q_supplier_name OR
        st.store_name LIKE :q_store_name OR
        p.invoice_no LIKE :q_invoice_no OR
        CAST(p.purchase_date AS CHAR) LIKE :q_purchase_date OR
        CAST(p.total_amount AS CHAR) LIKE :q_total_amount OR
        p.payment_status LIKE :q_payment_status
    )";

    $qValue = "%" . $q . "%";
    $params[':q_purchase_id'] = $qValue;
    $params[':q_purchase_no'] = $qValue;
    $params[':q_supplier_name'] = $qValue;
    $params[':q_store_name'] = $qValue;
    $params[':q_invoice_no'] = $qValue;
    $params[':q_purchase_date'] = $qValue;
    $params[':q_total_amount'] = $qValue;
    $params[':q_payment_status'] = $qValue;
}

 $whereSql = '';
if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "
        SELECT COUNT(*) AS total
        FROM purchases p
        LEFT JOIN suppliers sup ON sup.id = p.supplier_id
        LEFT JOIN stores st ON st.id = p.store_id
        $whereSql
    ";

    $stmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            is_int($value) ? (int)$value : $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->execute();
    $total = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Failed to fetch purchases total", ["error" => $e->getMessage()]);
}

/* =========================
   FETCH PURCHASE HEADERS (SIMPLE - NO PAYMENT JOIN)
========================= */
try {
    $sql = "
        SELECT
            p.id,
            p.purchase_no,
            p.supplier_id,
            sup.supplier_name,
            p.store_id,
            st.store_name,
            p.invoice_no,
            p.purchase_date,
            p.total_amount,
            p.gst,
            p.payment_status,
            p.created_by,
            u.name AS created_by_name,
            p.created_at
        FROM purchases p
        LEFT JOIN suppliers sup ON sup.id = p.supplier_id
        LEFT JOIN stores st ON st.id = p.store_id
        LEFT JOIN users u ON u.id = p.created_by
        $whereSql
        ORDER BY $orderBySql
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            is_int($value) ? (int)$value : $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Failed to fetch purchases list", ["error" => $e->getMessage()]);
}

/* =========================
   ★ FETCH PAYMENTS SEPARATELY (SAFE - won't break if table missing)
========================= */
 $purchaseIds = array_column($purchases, 'id');
 $paymentsByPurchase = [];

if (!empty($purchaseIds)) {
    try {
        // Check if table exists first
        $tableCheck = $pdo->query("SHOW TABLES LIKE 'purchase_payments'");
        
        if ($tableCheck->rowCount() > 0) {
            // Table exists - fetch payments
            $placeholders = implode(',', array_fill(0, count($purchaseIds), '?'));
            
            $paySql = "
                SELECT 
                    purchase_id, 
                    SUM(amount) AS total_paid
                FROM purchase_payments 
                WHERE purchase_id IN ($placeholders)
                GROUP BY purchase_id
            ";

            $payStmt = $pdo->prepare($paySql);
            foreach ($purchaseIds as $index => $pid) {
                $payStmt->bindValue($index + 1, (int)$pid, PDO::PARAM_INT);
            }
            $payStmt->execute();
            
            $payments = $payStmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($payments as $pay) {
                $paymentsByPurchase[(int)$pay['purchase_id']] = (float)$pay['total_paid'];
            }
        }
    } catch (PDOException $e) {
        // Silently continue if payments table has issues
        // Purchases will still show with 0 paid amount
    }
}

/* =========================
   FETCH PURCHASE ITEMS
========================= */
 $itemsByPurchase = [];

if (!empty($purchaseIds)) {
    try {
        $placeholders = implode(',', array_fill(0, count($purchaseIds), '?'));

        $itemSql = "
            SELECT
                pi.id,
                pi.purchase_id,
                pi.product_model_id,
                pm.model_name AS product_model_name,
                pi.quantity,
                pi.purchase_price,
                pi.sale_price,
                pi.gst,
                pi.total
            FROM purchase_items pi
            LEFT JOIN product_models pm ON pm.id = pi.product_model_id
            WHERE pi.purchase_id IN ($placeholders)
            ORDER BY pi.id ASC
        ";

        $itemStmt = $pdo->prepare($itemSql);
        foreach ($purchaseIds as $index => $purchaseId) {
            $itemStmt->bindValue($index + 1, (int)$purchaseId, PDO::PARAM_INT);
        }

        $itemStmt->execute();
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as $item) {
            $pid = (int)$item['purchase_id'];
            if (!isset($itemsByPurchase[$pid])) {
                $itemsByPurchase[$pid] = [];
            }
            $itemsByPurchase[$pid][] = $item;
        }

    } catch (PDOException $e) {
        fail(500, "Failed to fetch purchase items", ["error" => $e->getMessage()]);
    }
}

/* =========================
   ★ MERGE EVERYTHING & CALCULATE IN PHP
========================= */
 $filteredPurchases = [];

foreach ($purchases as &$purchase) {
    $pid = (int)$purchase['id'];
    $purchase['items'] = $itemsByPurchase[$pid] ?? [];
    $purchase['items_count'] = count($purchase['items']);
    
    // ★ CALCULATE PAID & BALANCE ★
    $totalAmount = (float)$purchase['total_amount'];
    $paidAmount = $paymentsByPurchase[$pid] ?? 0;
    $balance = $totalAmount - $paidAmount;
    
    // ★ RECALCULATE STATUS ★
    if ($paidAmount <= 0) {
        $calcStatus = 'unpaid';
    } elseif ($paidAmount >= $totalAmount) {
        $calcStatus = 'paid';
    } else {
        $calcStatus = 'partial';
    }
    
    $purchase['paid_amount'] = $paidAmount;
    $purchase['balance_amount'] = $balance;
    $purchase['payment_status'] = $calcStatus;
    
    // ★ APPLY PAYMENT_STATUS FILTER HERE (in PHP) ★
    if ($payment_status !== '' && $calcStatus !== $payment_status) {
        continue; // Skip this purchase
    }
    
    $filteredPurchases[] = $purchase;
}
unset($purchase);

/* =========================
   PAGINATION (adjust for PHP-side filter)
========================= */
 $filteredTotal = count($filteredPurchases);
 $totalPages = $filteredTotal > 0 ? (int)ceil($total / $limit) : 0;

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Purchases list fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "filters" => [
        "q" => $q !== '' ? $q : null,
        "supplier_id" => $supplier_id > 0 ? $supplier_id : null,
        "store_id" => $store_id > 0 ? $store_id : null,
        "payment_status" => $payment_status !== '' ? $payment_status : null,
        "purchase_date_from" => $purchase_date_from !== '' ? $purchase_date_from : null,
        "purchase_date_to" => $purchase_date_to !== '' ? $purchase_date_to : null,
        "sort_by" => $sort_by,
        "sort_order" => $sort_order
    ],
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => $totalPages
    ],
    "data" => $filteredPurchases
], JSON_UNESCAPED_UNICODE);
exit;