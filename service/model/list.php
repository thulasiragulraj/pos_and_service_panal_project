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
    ]);
    exit;
}

/* =========================
   REQUIRED FILES
========================= */
require "../../config/db.php";
require "../../config/jwt.php";

/* =========================
   HELPERS
========================= */
function clean($val) {
    return trim((string)$val);
}

function fail($code, $msg) {
    http_response_code($code);
    echo json_encode([
        "success" => false,
        "message" => $msg
    ]);
    exit;
}

/* =========================
   AUTH (ALL ROLES)
========================= */
 $authUser = require_role(['admin','manager','technician','sales']);
if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   QUERY PARAMS
========================= */
 $q          = clean($_GET['q'] ?? '');
 $page       = (int)($_GET['page'] ?? 1);
 $limit      = (int)($_GET['limit'] ?? 10);
 $sort       = strtolower(clean($_GET['sort'] ?? 'desc')); // asc/desc

// ✅ NEW: Search By parameter (matches React dropdown)
 $search_by = strtolower(clean($_GET['search_by'] ?? 'all'));

/* =========================
   VALIDATION
========================= */
if ($page < 1) $page = 1;

if ($limit < 1 || $limit > 100) {
    $limit = 10;
}

if (!in_array($sort, ['asc','desc'])) {
    $sort = 'desc';
}

// ✅ NEW: Validate search_by to prevent SQL injection
 $allowed_search_by = ['all', 'model_name', 'brand_name'];
if (!in_array($search_by, $allowed_search_by)) {
    $search_by = 'all';
}

 $offset = ($page - 1) * $limit;

/* =========================
   SEARCH CONDITION (UPDATED)
========================= */
 $where = "";
 $params = [];

if ($q !== '') {
    // ✅ UPDATED: Dynamic search based on React dropdown
    if ($search_by === 'model_name') {
        $where = "WHERE LOWER(sm.model_name) LIKE :q1";
        $params[':q1'] = "%" . strtolower($q) . "%";
    } elseif ($search_by === 'brand_name') {
        $where = "WHERE LOWER(b.brand_name) LIKE :q1";
        $params[':q1'] = "%" . strtolower($q) . "%";
    } else {
        // 'all' - search both fields safely using :q1 and :q2 to prevent SQLSTATE[HY093]
        $where = "WHERE LOWER(sm.model_name) LIKE :q1 OR LOWER(b.brand_name) LIKE :q2";
        $params[':q1'] = "%" . strtolower($q) . "%";
        $params[':q2'] = "%" . strtolower($q) . "%";
    }
}

/* =========================
   TOTAL COUNT
========================= */
try {
    $countSql = "
        SELECT COUNT(*) as total
        FROM service_models sm
        JOIN brands b ON b.id = sm.brand_id
        $where
    ";

    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

} catch (PDOException $e) {
    fail(500, "Count query failed");
}

/* =========================
   FETCH DATA
========================= */
try {
    $sql = "
        SELECT 
            sm.id,
            sm.brand_id,
            b.brand_name,
            sm.model_name,
            sm.created_at
        FROM service_models sm
        JOIN brands b ON b.id = sm.brand_id
        $where
        ORDER BY sm.id $sort
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    // Bind search
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_STR);
    }

    // Bind pagination
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $models = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    fail(500, "Fetch failed");
}

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Service models fetched successfully",
    "pagination" => [
        "total" => $total,
        "page" => $page,
        "limit" => $limit,
        "total_pages" => ceil($total / $limit)
    ],
    "data" => $models
]);
exit;