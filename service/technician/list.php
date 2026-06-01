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
require "../../middleware/auth.php";

/* =========================
   HELPERS
========================= */
function fail($code, $msg, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $msg
    ], $extra));
    exit;
}

/* =========================
   AUTH
========================= */
 $authUser = require_role(['admin', 'manager', 'technician', 'sales']);

 $user_id       = (int)$authUser['id'];
 $user_role     = $authUser['role'];
 $user_store_id = (int)$authUser['store_id'];

/* =========================
   INPUT (QUERY)
========================= */
 $q         = trim($_GET['q'] ?? '');
 $search_by = strtolower(trim($_GET['search_by'] ?? 'all'));
 $page      = max(1, (int)($_GET['page'] ?? 1));
 $limit     = max(1, min(100, (int)($_GET['limit'] ?? 20)));
 $offset    = ($page - 1) * $limit;

/* =========================
   GET TECHNICIAN ROLE ID
========================= */
 $stmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'technician' LIMIT 1");
 $stmt->execute();
 $technician_role_id = $stmt->fetchColumn();

if (!$technician_role_id) {
    fail(500, "Technician role not found");
}

/* =========================
   WHERE BUILD
========================= */
 $where  = ["u.role_id = :role_id"];
 $params = [':role_id' => $technician_role_id];

/* =========================
   ROLE BASED FILTER
   All roles → own store only
========================= */
if ($user_role === 'technician') {
    /* Technician sees only themselves */
    $where[] = "u.id = :my_user_id";
    $params[':my_user_id'] = $user_id;
} else {
    /* Admin, Manager, Sales → their own store technicians only */
    $where[] = "u.store_id = :my_store_id";
    $params[':my_store_id'] = $user_store_id;
}

/* =========================
   SEARCH
========================= */
if ($q !== '') {
    $searchVal = "%$q%";

    $allowedSearchBy = [
        'all'      => "global",
        'id'       => "cast(u.id as char)",
        'name'     => "u.name",
        'username' => "u.username",
        'phone'    => "u.phone",
        'email'    => "u.email"
    ];

    if (!isset($allowedSearchBy[$search_by])) {
        $search_by = 'all';
    }

    if ($search_by === 'all') {
        $where[] = "(
            u.name LIKE :q1
            OR u.username LIKE :q2
            OR u.phone LIKE :q3
            OR u.email LIKE :q4
            OR CAST(u.id AS CHAR) LIKE :q5
        )";
        $params[':q1'] = $searchVal;
        $params[':q2'] = $searchVal;
        $params[':q3'] = $searchVal;
        $params[':q4'] = $searchVal;
        $params[':q5'] = $searchVal;
    } else {
        $where[] = $allowedSearchBy[$search_by] . " LIKE :q1";
        $params[':q1'] = $searchVal;
    }
}

/* =========================
   FINAL WHERE
========================= */
 $whereSQL = "WHERE " . implode(" AND ", $where);

/* =========================
   TOTAL COUNT
========================= */
 $stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users u
    $whereSQL
");
 $stmt->execute($params);
 $total = (int)$stmt->fetchColumn();

/* =========================
   FETCH DATA
========================= */
 $stmt = $pdo->prepare("
    SELECT
        u.id,
        u.name,
        u.username,
        u.email,
        u.phone,
        u.store_id,
        s.store_name,
        u.created_at
    FROM users u
    LEFT JOIN stores s ON s.id = u.store_id
    $whereSQL
    ORDER BY u.id DESC
    LIMIT $limit OFFSET $offset
");

 $stmt->execute($params);
 $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success"    => true,
    "message"    => "Technicians fetched successfully",
    "pagination" => [
        "total"       => $total,
        "page"        => $page,
        "limit"       => $limit,
        "total_pages" => ceil($total / $limit)
    ],
    "filters" => [
        "q"         => $q,
        "search_by" => $search_by
    ],
    "data" => $data
]);