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
require "../../middleware/auth.php";

/* =========================
   HELPERS
========================= */
function fail($code, $message, $extra = [])
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra));
    exit;
}

/* =========================
   AUTH CHECK
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

if (!$authUser) {
    fail(401, "Unauthorized");
}

/* =========================
   INPUT
========================= */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    fail(422, "Valid store id is required");
}

/* =========================
   ROLE BASED CONDITION
========================= */
$where = "id = :id";
$params = [
    ':id' => $id
];

/*
   முக்கிய logic:
   admin -> no restriction
   manager / sales -> own store மட்டும்
*/
if ($authUser['role'] !== 'admin') {

    // முக்கிய assumption:
    // user table la store_id இருக்கணும்
    if (empty($authUser['store_id'])) {
        fail(403, "No store assigned to this user");
    }

    $where .= " AND id = :user_store_id";
    $params[':user_store_id'] = $authUser['store_id'];
}

/* =========================
   FETCH STORE
========================= */
try {

    $sql = "
        SELECT
            id,
            store_name,
            branch_code,
            city,
            address,
            phone,
            status,
            created_at
        FROM stores
        WHERE $where
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    }

    $stmt->execute();
    $store = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$store) {
        fail(404, "Store not found or access denied");
    }

    $store['status_text'] = ((int)$store['status'] === 1) ? 'active' : 'inactive';

} catch (PDOException $e) {
    fail(500, "Failed to fetch store", [
        "error" => $e->getMessage()
    ]);
}

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "message" => "Store fetched successfully",
    "user" => [
        "id" => $authUser['id'] ?? null,
        "name" => $authUser['name'] ?? '',
        "role" => $authUser['role'] ?? ''
    ],
    "data" => $store
]);

exit;