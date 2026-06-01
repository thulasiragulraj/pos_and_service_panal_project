<?php
/* ========================= CORS ========================= */
header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ========================= LOAD ========================= */
require "../../config/db.php";
require "../../config/jwt.php";
require "../../middleware/auth.php";

function clean($v){ return trim((string)$v); }
function fail($c,$m){
    http_response_code($c);
    echo json_encode(["success"=>false,"message"=>$m]);
    exit;
}

/* ========================= AUTH ========================= */
 $authUser = require_role(['admin','manager','technician']);

 $user_role    = $authUser['role'];
 $user_id      = (int)($authUser['id'] ?? 0);
 $user_store_id = (int)($authUser['store_id'] ?? 0);

header("Content-Type: application/json");

/* ========================= INPUT (GET) ========================= */
 $from_date = clean($_GET['from_date'] ?? '');
 $to_date   = clean($_GET['to_date'] ?? '');
 $store_id  = clean($_GET['store_id'] ?? '');

/* ==========================================================
   TECHNICIAN COLUMN NAME IN service_jobs TABLE
   Change 'technician_id' below if your column is different
   e.g. 'assigned_to', 'tech_id', 'user_id'
   ========================================================== */
  $TECH_COL = "assigned_to";

/* =========================
   BUILD WHERE — JOBS
   ========================= */
 $where = [];
 $params = [];

if ($user_role === 'admin') {
    if ($store_id !== '') {
        $where[] = "j.store_id = ?";
        $params[] = (int)$store_id;
    }
} elseif ($user_role === 'manager') {
    $where[] = "j.store_id = ?";
    $params[] = $user_store_id;
} elseif ($user_role === 'technician') {
    $where[] = "j.$TECH_COL = ?";
    $params[] = $user_id;
}

if ($from_date !== '') { $where[] = "DATE(j.created_at) >= ?"; $params[] = $from_date; }
if ($to_date !== '')   { $where[] = "DATE(j.created_at) <= ?"; $params[] = $to_date; }

 $where_sql = count($where) ? "WHERE ".implode(" AND ",$where) : "";

/* ========================= TOTAL JOBS ========================= */
 $sql = "SELECT COUNT(*) FROM service_jobs j $where_sql";
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $total_jobs = (int)$stmt->fetchColumn();

/* ========================= STATUS COUNTS ========================= */
 $sql = "SELECT status, COUNT(*) as count FROM service_jobs j $where_sql GROUP BY status";
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $statusCounts = ["received"=>0,"diagnosis"=>0,"in_progress"=>0,"completed"=>0,"delivered"=>0];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    if (isset($statusCounts[$row['status']])) {
        $statusCounts[$row['status']] = (int)$row['count'];
    }
}

/* =========================
   BUILD WHERE — INVOICES
   FIXED: changed i.created_at → j.created_at
   ========================= */
 $whereInv = [];
 $paramsInv = [];

if ($user_role === 'admin') {
    if ($store_id !== '') {
        $whereInv[] = "j.store_id = ?";
        $paramsInv[] = (int)$store_id;
    }
} elseif ($user_role === 'manager') {
    $whereInv[] = "j.store_id = ?";
    $paramsInv[] = $user_store_id;
} elseif ($user_role === 'technician') {
    $whereInv[] = "j.$TECH_COL = ?";
    $paramsInv[] = $user_id;
}

if ($from_date !== '') { $whereInv[] = "DATE(j.created_at) >= ?"; $paramsInv[] = $from_date; }
if ($to_date !== '')   { $whereInv[] = "DATE(j.created_at) <= ?"; $paramsInv[] = $to_date; }

 $whereInv_sql = count($whereInv) ? "WHERE ".implode(" AND ",$whereInv) : "";

/* ========================= REVENUE ========================= */
 $sql = "SELECT COALESCE(SUM(i.total_amount),0) as total,
    COALESCE(SUM(i.paid_amount),0) as paid,
    COALESCE(SUM(i.balance_amount),0) as pending
    FROM service_invoices i
    LEFT JOIN service_jobs j ON j.id = i.service_job_id
    $whereInv_sql";
 $stmt = $pdo->prepare($sql);
 $stmt->execute($paramsInv);
 $rev = $stmt->fetch(PDO::FETCH_ASSOC);

/* ========================= TODAY COLLECTION ========================= */
 $sql = "SELECT COALESCE(SUM(p.amount),0)
    FROM service_payments p
    LEFT JOIN service_invoices i ON i.id = p.invoice_id
    LEFT JOIN service_jobs j ON j.id = i.service_job_id
    WHERE DATE(p.paid_on) = CURDATE()";

if ($user_role === 'admin') {
    if ($store_id !== '') {
        $sql .= " AND j.store_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([(int)$store_id]);
    } else {
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    }
} elseif ($user_role === 'manager') {
    $sql .= " AND j.store_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_store_id]);
} elseif ($user_role === 'technician') {
    $sql .= " AND j.$TECH_COL = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_id]);
}

 $today_collection = (float)$stmt->fetchColumn();

/* ========================= CHART ========================= */
 $sql = "SELECT DATE(p.paid_on) as date, SUM(p.amount) as total
    FROM service_payments p
    LEFT JOIN service_invoices i ON i.id = p.invoice_id
    LEFT JOIN service_jobs j ON j.id = i.service_job_id";

 $chartWhere = [];
 $chartParams = [];

if ($user_role === 'admin') {
    if ($store_id !== '') {
        $chartWhere[] = "j.store_id = ?";
        $chartParams[] = (int)$store_id;
    }
} elseif ($user_role === 'manager') {
    $chartWhere[] = "j.store_id = ?";
    $chartParams[] = $user_store_id;
} elseif ($user_role === 'technician') {
    $chartWhere[] = "j.$TECH_COL = ?";
    $chartParams[] = $user_id;
}

if ($from_date !== '') { $chartWhere[] = "DATE(p.paid_on) >= ?"; $chartParams[] = $from_date; }
if ($to_date !== '')   { $chartWhere[] = "DATE(p.paid_on) <= ?"; $chartParams[] = $to_date; }

if (count($chartWhere)) {
    $sql .= " WHERE ".implode(" AND ",$chartWhere);
}
 $sql .= " GROUP BY DATE(p.paid_on) ORDER BY date ASC";

 $stmt = $pdo->prepare($sql);
 $stmt->execute($chartParams);
 $chart = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   STORES LIST (admin only)
   ========================= */
 $stores = [];
if ($user_role === 'admin') {
    $stmt = $pdo->prepare("SELECT id, store_name FROM stores WHERE status = 1 ORDER BY store_name ASC");
    $stmt->execute();
    $stores = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ========================= RESPONSE ========================= */
echo json_encode([
    "success" => true,
    "role"    => $user_role,
    "filters" => [
        "from_date" => $from_date,
        "to_date"   => $to_date,
        "store_id"  => $store_id,
    ],
    "stores" => $stores,
    "kpi" => [
        "total_jobs"  => $total_jobs,
        "received"    => $statusCounts['received'],
        "diagnosis"   => $statusCounts['diagnosis'],
        "in_progress" => $statusCounts['in_progress'],
        "completed"   => $statusCounts['completed'],
        "delivered"   => $statusCounts['delivered'],
    ],
    "revenue" => [
        "total"            => $rev['total'],
        "paid"             => $rev['paid'],
        "pending"          => $rev['pending'],
        "today_collection" => $today_collection,
    ],
    "chart" => $chart,
]);