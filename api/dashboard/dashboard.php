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
function clean($value): string
{
    return trim((string)$value);
}

function fail(int $code, string $message, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge([
        "success" => false,
        "message" => $message
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function money2($value): string
{
    return number_format((float)$value, 2, '.', '');
}

function monthLabelMap(): array
{
    return [
        1  => 'JAN',
        2  => 'FEB',
        3  => 'MAR',
        4  => 'APR',
        5  => 'MAY',
        6  => 'JUN',
        7  => 'JUL',
        8  => 'AUG',
        9  => 'SEP',
        10 => 'OCT',
        11 => 'NOV',
        12 => 'DEC'
    ];
}

function validDate(?string $date): bool
{
    if (!$date) return false;
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

/* =========================
   AUTH
========================= */
$authUser = require_role(['admin', 'manager', 'sales']);

$user_id       = (int)($authUser['id'] ?? 0);
$user_role     = clean($authUser['role'] ?? '');
$user_store_id = (int)($authUser['store_id'] ?? 0);

if ($user_id <= 0 || $user_role === '') {
    fail(401, "Unauthorized");
}

/* =========================
   INPUT FILTERS
========================= */
$store_id        = isset($_GET['store_id']) && $_GET['store_id'] !== '' ? (int)$_GET['store_id'] : 0;
$year            = isset($_GET['year']) && $_GET['year'] !== '' ? (int)$_GET['year'] : (int)date('Y');
$month           = isset($_GET['month']) && $_GET['month'] !== '' ? (int)$_GET['month'] : 0;
$from_date       = clean($_GET['from_date'] ?? '');
$to_date         = clean($_GET['to_date'] ?? '');
$low_stock_limit = isset($_GET['low_stock_limit']) && $_GET['low_stock_limit'] !== '' ? (int)$_GET['low_stock_limit'] : 0;

if ($year < 2000 || $year > 2100) {
    fail(422, "year is invalid");
}

if ($month < 0 || $month > 12) {
    fail(422, "month must be between 1 and 12");
}

if ($low_stock_limit < 0) {
    fail(422, "low_stock_limit cannot be negative");
}

if (($from_date !== '' && !validDate($from_date)) || ($to_date !== '' && !validDate($to_date))) {
    fail(422, "from_date and to_date must be in Y-m-d format");
}

if (($from_date === '' && $to_date !== '') || ($from_date !== '' && $to_date === '')) {
    fail(422, "Both from_date and to_date are required together");
}

if ($from_date !== '' && $to_date !== '' && $from_date > $to_date) {
    fail(422, "from_date cannot be greater than to_date");
}

/* =========================
   STORE ACCESS RULE
========================= */
if (in_array($user_role, ['manager', 'sales'], true)) {
    if ($user_store_id <= 0) {
        fail(403, "User store not mapped");
    }

    if ($store_id > 0 && $store_id !== $user_store_id) {
        fail(403, ucfirst($user_role) . " can access only own store dashboard");
    }

    $store_id = $user_store_id;
}

try {
    /* =========================
       STORE OPTIONS
    ========================= */
    $storeOptions = [];

    if ($user_role === 'admin') {
        $stmt = $pdo->query("
            SELECT id, store_name, branch_code, city
            FROM stores
            WHERE status = 1
            ORDER BY store_name ASC
        ");
    } else {
        $stmt = $pdo->prepare("
            SELECT id, store_name, branch_code, city
            FROM stores
            WHERE id = ?
              AND status = 1
            LIMIT 1
        ");
        $stmt->execute([$store_id]);
    }

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $storeOptions[] = [
            "store_id"    => (int)$row['id'],
            "store_name"  => clean($row['store_name'] ?? ''),
            "branch_code" => clean($row['branch_code'] ?? ''),
            "city"        => clean($row['city'] ?? '')
        ];
    }

    if ($store_id > 0) {
        $stmt = $pdo->prepare("
            SELECT id, store_name
            FROM stores
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$store_id]);
        $store = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$store) {
            fail(404, "store_id not found");
        }
    }

    /* =========================
       COMMON FILTER BUILDERS
    ========================= */
    $salesWhere = ["1 = 1"];
    $salesParams = [];

    $purchaseWhere = ["1 = 1"];
    $purchaseParams = [];

    $stockWhere = ["sk.stock_status = 'in_stock'"];
    $stockParams = [];

    if ($from_date !== '' && $to_date !== '') {
        $salesWhere[] = "s.sale_date BETWEEN ? AND ?";
        $salesParams[] = $from_date;
        $salesParams[] = $to_date;

        $purchaseWhere[] = "p.purchase_date BETWEEN ? AND ?";
        $purchaseParams[] = $from_date;
        $purchaseParams[] = $to_date;
    } else {
        $salesWhere[] = "YEAR(s.sale_date) = ?";
        $salesParams[] = $year;

        $purchaseWhere[] = "YEAR(p.purchase_date) = ?";
        $purchaseParams[] = $year;
    }

    if ($month > 0) {
        $salesWhere[] = "MONTH(s.sale_date) = ?";
        $salesParams[] = $month;

        $purchaseWhere[] = "MONTH(p.purchase_date) = ?";
        $purchaseParams[] = $month;
    }

    if ($store_id > 0) {
        $salesWhere[] = "s.store_id = ?";
        $salesParams[] = $store_id;

        $purchaseWhere[] = "p.store_id = ?";
        $purchaseParams[] = $store_id;

        $stockWhere[] = "sk.store_id = ?";
        $stockParams[] = $store_id;
    }

    /* =========================
       BUSINESS OVERVIEW - SALES
    ========================= */
    $salesChart = array_fill(1, 12, 0.00);

    $sql = "
        SELECT
            MONTH(s.sale_date) AS month_no,
            SUM(COALESCE(s.total_amount, 0)) AS total_sales
        FROM sales s
        WHERE " . implode(' AND ', $salesWhere) . "
          AND COALESCE(s.status, '') != 'cancelled'
        GROUP BY MONTH(s.sale_date)
        ORDER BY MONTH(s.sale_date) ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($salesParams);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $m = (int)$row['month_no'];
        if ($m >= 1 && $m <= 12) {
            $salesChart[$m] = (float)$row['total_sales'];
        }
    }

    /* =========================
       BUSINESS OVERVIEW - PURCHASES
    ========================= */
    $purchaseChart = array_fill(1, 12, 0.00);

    $sql = "
        SELECT
            MONTH(p.purchase_date) AS month_no,
            SUM(COALESCE(p.total_amount, 0)) AS total_purchases
        FROM purchases p
        WHERE " . implode(' AND ', $purchaseWhere) . "
        GROUP BY MONTH(p.purchase_date)
        ORDER BY MONTH(p.purchase_date) ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($purchaseParams);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $m = (int)$row['month_no'];
        if ($m >= 1 && $m <= 12) {
            $purchaseChart[$m] = (float)$row['total_purchases'];
        }
    }

    $monthNames = monthLabelMap();
    $businessOverview = [];
    $graphLabels = [];
    $graphSales = [];
    $graphPurchases = [];

    foreach ($monthNames as $monthNo => $monthLabel) {
        $businessOverview[] = [
            "month_no"        => $monthNo,
            "month"           => $monthLabel,
            "purchase_amount" => money2($purchaseChart[$monthNo]),
            "sales_amount"    => money2($salesChart[$monthNo])
        ];

        $graphLabels[] = $monthLabel;
        $graphSales[] = (float)money2($salesChart[$monthNo]);
        $graphPurchases[] = (float)money2($purchaseChart[$monthNo]);
    }

    /* =========================
       TOP SELLING PRODUCTS
    ========================= */
    $topSellingProducts = [];

    $sql = "
        SELECT
            pm.id AS product_model_id,
            b.brand_name,
            pm.model_name,
            st.id AS store_id,
            st.store_name,
            SUM(COALESCE(si.qty, 0)) AS total_qty,
            SUM(COALESCE(si.final_total, 0)) AS total_sales_amount
        FROM sale_items si
        INNER JOIN sales s ON s.id = si.sale_id
        LEFT JOIN product_models pm ON pm.id = si.product_model_id
        LEFT JOIN brands b ON b.id = pm.brand_id
        LEFT JOIN stores st ON st.id = s.store_id
        WHERE " . implode(' AND ', $salesWhere) . "
          AND COALESCE(s.status, '') != 'cancelled'
        GROUP BY pm.id, b.brand_name, pm.model_name, st.id, st.store_name
        ORDER BY total_qty DESC, total_sales_amount DESC, pm.model_name ASC
        LIMIT 5
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($salesParams);

    $sno = 1;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $topSellingProducts[] = [
            "s_no"             => $sno++,
            "product_model_id" => (int)($row['product_model_id'] ?? 0),
            "brand"            => clean($row['brand_name'] ?? ''),
            "model"            => clean($row['model_name'] ?? ''),
            "store_id"         => (int)($row['store_id'] ?? 0),
            "branch"           => clean($row['store_name'] ?? ''),
            "quantity"         => (int)($row['total_qty'] ?? 0),
            "sales_amount"     => money2($row['total_sales_amount'] ?? 0)
        ];
    }

    /* =========================
       STOCK ALERT
    ========================= */
    $stockAlert = [];

    $havingLimitSql = $low_stock_limit > 0
        ? "HAVING SUM(COALESCE(sk.quantity, 0)) <= ?"
        : "HAVING SUM(COALESCE(sk.quantity, 0)) <= COALESCE(pm.reorder_level, 0)";

    $stockExecParams = $stockParams;
    if ($low_stock_limit > 0) {
        $stockExecParams[] = $low_stock_limit;
    }

    $sql = "
        SELECT
            st.id AS store_id,
            st.store_name,
            pm.id AS product_model_id,
            b.brand_name,
            pm.model_name,
            COALESCE(pm.reorder_level, 0) AS reorder_level,
            SUM(COALESCE(sk.quantity, 0)) AS total_qty
        FROM stock sk
        LEFT JOIN stores st ON st.id = sk.store_id
        LEFT JOIN product_models pm ON pm.id = sk.product_model_id
        LEFT JOIN brands b ON b.id = pm.brand_id
        WHERE " . implode(' AND ', $stockWhere) . "
        GROUP BY st.id, st.store_name, pm.id, b.brand_name, pm.model_name, pm.reorder_level
        $havingLimitSql
        ORDER BY total_qty ASC, pm.model_name ASC
        LIMIT 5
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($stockExecParams);

    $sno = 1;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stockAlert[] = [
            "s_no"             => $sno++,
            "product_model_id" => (int)($row['product_model_id'] ?? 0),
            "brand"            => clean($row['brand_name'] ?? ''),
            "model"            => clean($row['model_name'] ?? ''),
            "store_id"         => (int)($row['store_id'] ?? 0),
            "branch"           => clean($row['store_name'] ?? ''),
            "quantity"         => (int)($row['total_qty'] ?? 0),
            "reorder_level"    => (int)($row['reorder_level'] ?? 0)
        ];
    }

    /* =========================
       BRANCH-WISE PROFIT SUMMARY
    ========================= */
    $branchProfitSummary = [];

    $salesAgg = [];
    $purchaseAgg = [];

    $sql = "
        SELECT
            s.store_id,
            SUM(COALESCE(s.total_amount, 0)) AS total_sales
        FROM sales s
        WHERE " . implode(' AND ', $salesWhere) . "
          AND COALESCE(s.status, '') != 'cancelled'
        GROUP BY s.store_id
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($salesParams);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $salesAgg[(int)$row['store_id']] = (float)$row['total_sales'];
    }

    $sql = "
        SELECT
            p.store_id,
            SUM(COALESCE(p.total_amount, 0)) AS total_purchases
        FROM purchases p
        WHERE " . implode(' AND ', $purchaseWhere) . "
        GROUP BY p.store_id
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($purchaseParams);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $purchaseAgg[(int)$row['store_id']] = (float)$row['total_purchases'];
    }

    if ($store_id > 0) {
        $stmt = $pdo->prepare("
            SELECT id, store_name
            FROM stores
            WHERE id = ?
            ORDER BY store_name ASC
        ");
        $stmt->execute([$store_id]);
    } else {
        $stmt = $pdo->query("
            SELECT id, store_name
            FROM stores
            WHERE status = 1
            ORDER BY store_name ASC
        ");
    }

    $sno = 1;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $sid = (int)$row['id'];
        $totalSales = (float)($salesAgg[$sid] ?? 0);
        $totalPurchases = (float)($purchaseAgg[$sid] ?? 0);
        $profit = $totalSales - $totalPurchases;

        $branchProfitSummary[] = [
            "s_no"            => $sno++,
            "store_id"        => $sid,
            "branch_name"     => clean($row['store_name'] ?? ''),
            "total_sales"     => money2($totalSales),
            "total_purchases" => money2($totalPurchases),
            "profit"          => money2($profit)
        ];
    }

    /* =========================
       SUMMARY CARDS
    ========================= */
    $totalSalesAmount = array_sum($salesAgg);
    $totalPurchaseAmount = array_sum($purchaseAgg);
    $totalProfitAmount = $totalSalesAmount - $totalPurchaseAmount;

    $topSellingCount = 0;
    foreach ($topSellingProducts as $p) {
        $topSellingCount += (int)($p['quantity'] ?? 0);
    }

    $stockAlertCount = count($stockAlert);

    /* =========================
       UI HELPER DATA
    ========================= */
    $selectedStoreName = 'All';
    if ($store_id > 0) {
        foreach ($storeOptions as $opt) {
            if ((int)$opt['store_id'] === $store_id) {
                $selectedStoreName = $opt['store_name'];
                break;
            }
        }
    }

    echo json_encode([
        "success" => true,
        "message" => "Dashboard data fetched successfully",
        "filters" => [
            "year"                => $year,
            "month"               => $month > 0 ? $month : null,
            "from_date"           => $from_date !== '' ? $from_date : null,
            "to_date"             => $to_date !== '' ? $to_date : null,
            "store_id"            => $store_id > 0 ? $store_id : null,
            "selected_store_name" => $selectedStoreName,
            "low_stock_limit"     => $low_stock_limit,
            "access_role"         => $user_role
        ],
        "filter_options" => [
            "stores" => $storeOptions,
            "years"  => [
                $year - 1,
                $year,
                $year + 1
            ]
        ],
        "summary_cards" => [
            "total_sales_amount"      => money2($totalSalesAmount),
            "total_purchase_amount"   => money2($totalPurchaseAmount),
            "total_profit_amount"     => money2($totalProfitAmount),
            "top_selling_total_qty"   => $topSellingCount,
            "stock_alert_total_count" => $stockAlertCount
        ],
        "business_overview" => [
            "table" => $businessOverview,
            "graph" => [
                "labels"            => $graphLabels,
                "sales_overview"    => $graphSales,
                "purchase_overview" => $graphPurchases
            ]
        ],
        "top_selling_products" => $topSellingProducts,
        "stock_alert" => $stockAlert,
        "branch_wise_profit_summary" => $branchProfitSummary,
        "ui_actions" => [
            "top_selling_button_text" => "View all",
            "stock_alert_button_text" => "Restock Now",
            "profit_button_text"      => "View Stocks Report"
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    fail(500, "Failed to fetch dashboard data", [
        "error" => $e->getMessage()
    ]);
}