<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/config.php";

if (empty($_SESSION["user"]["id"])) {
    header("Location: auth.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];
$pdo = db();

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, "UTF-8");
}

/* Load currency */
$stmt = $pdo->prepare("
    SELECT currency
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$setRow = $stmt->fetch() ?: [];
$currency = strtoupper((string)($setRow["currency"] ?? "TZS"));

/* Controls */
$preset = (string)($_GET["preset"] ?? "this_month");
$groupBy = (string)($_GET["group"] ?? "month");
$main = (string)($_GET["main"] ?? "all");

$allowedGroup = ["day", "month"];
if (!in_array($groupBy, $allowedGroup, true)) $groupBy = "month";

$allowedMain = ["all", "income", "expense", "saving"];
if (!in_array($main, $allowedMain, true)) $main = "all";

/* Date range */
$today = new DateTimeImmutable("today");
$startDate = $today->modify("first day of this month");
$endDate = $today->modify("last day of this month");

if ($preset === "last_month") {
    $startDate = $today->modify("first day of last month");
    $endDate = $today->modify("last day of last month");
} elseif ($preset === "last_3_months") {
    $startDate = $today->modify("first day of -2 months");
    $endDate = $today->modify("last day of this month");
} elseif ($preset === "custom") {
    $from = (string)($_GET["from"] ?? "");
    $to = (string)($_GET["to"] ?? "");

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $startDate = new DateTimeImmutable($from);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $endDate = new DateTimeImmutable($to);
}

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$start = $startDate->format("Y-m-d");
$end = $endDate->format("Y-m-d");

$startMonth = $startDate->format("Y-m");
$endMonth = $endDate->format("Y-m");

/* KPI totals (FILTERED BY MONTH) */
$stmt = $pdo->prepare("
    SELECT
      COALESCE(SUM(CASE WHEN b.type='income'  THEN e.amount ELSE 0 END), 0) AS income_total,
      COALESCE(SUM(CASE WHEN b.type='expense' THEN e.amount ELSE 0 END), 0) AS expense_total,
      COALESCE(SUM(CASE WHEN b.type='saving'  THEN e.amount ELSE 0 END), 0) AS saving_total
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
      AND b.month BETWEEN ? AND ?
      AND e.entry_date BETWEEN ? AND ?
");
$stmt->execute([$userId, $startMonth, $endMonth, $start, $end]);
$kpi = $stmt->fetch() ?: ["income_total"=>0,"expense_total"=>0,"saving_total"=>0];

$incomeTotal = (float)$kpi["income_total"];
$expenseTotal = (float)$kpi["expense_total"];
$savingTotal = (float)$kpi["saving_total"];
$netTotal = $incomeTotal - $expenseTotal - $savingTotal;

/* Trend */
$periodExpr = ($groupBy === "day")
    ? "DATE_FORMAT(e.entry_date, '%Y-%m-%d')"
    : "DATE_FORMAT(e.entry_date, '%Y-%m')";

$mainFilterSql = "";
$params = [$userId, $startMonth, $endMonth, $start, $end];

if ($main !== "all") {
    $mainFilterSql = " AND b.type = ? ";
    $params[] = $main;
}

$stmt = $pdo->prepare("
    SELECT
      {$periodExpr} AS period,
      COALESCE(SUM(CASE WHEN b.type='income'  THEN e.amount ELSE 0 END), 0) AS income_total,
      COALESCE(SUM(CASE WHEN b.type='expense' THEN e.amount ELSE 0 END), 0) AS expense_total,
      COALESCE(SUM(CASE WHEN b.type='saving'  THEN e.amount ELSE 0 END), 0) AS saving_total
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
      AND b.month BETWEEN ? AND ?
      AND e.entry_date BETWEEN ? AND ?
      {$mainFilterSql}
    GROUP BY period
    ORDER BY period
");
$stmt->execute($params);
$trendRows = $stmt->fetchAll();

$labels = [];
$trendIncome = [];
$trendExpense = [];
$trendSaving = [];

foreach ($trendRows as $r) {
    $labels[] = (string)$r["period"];
    $trendIncome[] = (float)$r["income_total"];
    $trendExpense[] = (float)$r["expense_total"];
    $trendSaving[] = (float)$r["saving_total"];
}

/* Breakdown */
$breakMain = ($main === "all") ? "expense" : $main;

$stmt = $pdo->prepare("
    SELECT
      b.name AS sub_entity,
      COALESCE(SUM(e.amount), 0) AS total
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
      AND b.month BETWEEN ? AND ?
      AND e.entry_date BETWEEN ? AND ?
      AND b.type = ?
    GROUP BY b.name
    ORDER BY total DESC
    LIMIT 8
");
$stmt->execute([$userId, $startMonth, $endMonth, $start, $end, $breakMain]);
$breakRows = $stmt->fetchAll();

$breakLabels = [];
$breakTotals = [];

foreach ($breakRows as $r) {
    $breakLabels[] = (string)$r["sub_entity"];
    $breakTotals[] = (float)$r["total"];
}

/* Transactions */
$stmt = $pdo->prepare("
    SELECT
      e.id,
      e.entry_date,
      e.amount,
      e.note,
      b.type,
      b.name AS sub_entity
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
      AND b.month BETWEEN ? AND ?
      AND e.entry_date BETWEEN ? AND ?
      {$mainFilterSql}
    ORDER BY e.entry_date DESC, e.id DESC
    LIMIT 200
");
$stmt->execute($params);
$txRows = $stmt->fetchAll();

/* Helper functions */
function money(float $n, string $currency): string {
    return $currency . " " . number_format($n, 2);
}

function prettyMain(string $m): string {
    return match($m) {
        "income" => "Income",
        "expense" => "Expenses",
        "saving" => "Savings",
        default => "All",
    };
}

function prettyGroup(string $g): string {
    return $g === "day" ? "Day" : "Month";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Reports</title>
    <link rel="stylesheet" href="css/home.css">

    <style>
        .wrap {
            max-width: 900px;
            margin: 2rem auto;
            background: #fff;
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: 0 6px 18px rgba(0,0,0,0.06);
        }

        .controls {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
            margin-bottom: 1rem;
        }

        .controls select, .controls input {
            padding: 8px 10px;
            border-radius: 10px;
            border: 1px solid #ddd;
            background: #fff;
        }

        .controls button {
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid #ccc;
            background: #fff;
            cursor: pointer;
        }

        .kpis {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin: 12px 0 18px 0;
        }

        .kpi {
            border: 1px solid #eee;
            border-radius: 14px;
            padding: 12px;
            background: #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.04);
        }

        .kpi .label { font-size: 13px; opacity: 0.75; margin-bottom: 6px; }
        .kpi .value { font-size: 20px; font-weight: 600; }

        .panel {
            margin-top: 16px;
            border: 1px solid #eee;
            border-radius: 14px;
            padding: 12px;
        }

        .panel h3 { margin: 0 0 10px 0; }

        .chartBox {
            height: 320px;
        }

        table { width:100%; border-collapse: collapse; }
        th, td { padding: 10px; border-bottom: 1px solid #eee; text-align: left; }
        th { background: #f4f6f8; }

        .pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            border: 1px solid #ddd;
            font-size: 12px;
        }

        .subtle { font-size: 13px; opacity: 0.75; margin-top: 6px; }

.top{
    display: flex;
    flex-direction: row-reverse;
}

.btns{
    display: flex;
    flex-direction: row;
    position: fixed;
    margin:1rem;
    z-index: 10;
}

img{
    margin:auto;
}

</style>
</head>
<body>

<div class="top">
            <div class="btns">
                <div class="top_btn" id="home" title="home">
                    <a href="home.php"><img src="heroicons/src/24/outline/home.svg" alt="Settings"></a>
                </div>
                <div class="top_btn" id="profile" title="Profile">
                    <img src="heroicons/src/24/outline/user.svg" alt="Profile">
                </div>
                <div class="top_btn" id="notificationss" title="notifications">
                    <a href="notifications.php"><img src="heroicons/src/24/outline/bell.svg" alt="notifications"></a>
                </div>
                <div class="top_btn" id="settings" title="Settings">
                    <a href="settings.php"><img src="heroicons/src/24/outline/cog-6-tooth.svg" alt="Settings"></a>
                </div>

                <!-- Logout should be POST -->
                <form method="post" action="logout.php" style="margin:0;">
                    <button class="top_btn" id="logout" type="submit" title="Logout">
                        <img src="heroicons/src/24/outline/arrow-uturn-right.svg" alt="Logout">
                    </button>
                </form>
            </div>
</div>
<header>
    <h1 style="text-align:center;">Reports</h1>
</header>

<div class="wrap">

    <form class="controls" method="get" action="reports.php">
        <select name="preset" onchange="toggleCustom(this.value)">
            <option value="this_month" <?= $preset==="this_month"?"selected":"" ?>>This month</option>
            <option value="last_month" <?= $preset==="last_month"?"selected":"" ?>>Last month</option>
            <option value="last_3_months" <?= $preset==="last_3_months"?"selected":"" ?>>Last 3 months</option>
            <option value="custom" <?= $preset==="custom"?"selected":"" ?>>Custom</option>
        </select>

        <input id="from" type="date" name="from" value="<?= h($start) ?>" <?= $preset==="custom" ? "" : "disabled" ?>>
        <input id="to" type="date" name="to" value="<?= h($end) ?>" <?= $preset==="custom" ? "" : "disabled" ?>>

        <select name="group">
            <option value="month" <?= $groupBy==="month"?"selected":"" ?>>Group: Month</option>
            <option value="day" <?= $groupBy==="day"?"selected":"" ?>>Group: Day</option>
        </select>

        <select name="main">
            <option value="all" <?= $main==="all"?"selected":"" ?>>All</option>
            <option value="income" <?= $main==="income"?"selected":"" ?>>Income</option>
            <option value="expense" <?= $main==="expense"?"selected":"" ?>>Expenses</option>
            <option value="saving" <?= $main==="saving"?"selected":"" ?>>Savings</option>
        </select>

        <button type="submit">Apply</button>
    </form>

    <div class="subtle">
        Range: <b><?= h($start) ?></b> → <b><?= h($end) ?></b> |
        Grouped by: <b><?= h(prettyGroup($groupBy)) ?></b> |
        Filter: <b><?= h(prettyMain($main)) ?></b>
    </div>

    <!-- KPI cards -->
    <div class="kpis">
        <div class="kpi">
            <div class="label">Income</div>
            <div class="value"><?= h(money($incomeTotal, $currency)) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Expenses</div>
            <div class="value"><?= h(money($expenseTotal, $currency)) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Savings</div>
            <div class="value"><?= h(money($savingTotal, $currency)) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Net (Income − Expenses − Savings)</div>
            <div class="value"><?= h(money($netTotal, $currency)) ?></div>
        </div>
    </div>

    <!-- Trend chart -->
    <div class="panel">
        <h3>Trend</h3>
        <div class="chartBox">
            <canvas id="trendChart"></canvas>
        </div>
    </div>

    <!-- Breakdown -->
    <div class="panel">
        <h3>Breakdown (Top sub-entities) — <?= h(prettyMain($breakMain)) ?></h3>
        <div class="chartBox" style="height:280px;">
            <canvas id="breakChart"></canvas>
        </div>

        <table style="margin-top:10px;">
            <tr>
                <th>Sub-entity</th>
                <th>Total</th>
            </tr>
            <?php if (empty($breakRows)): ?>
                <tr><td colspan="2" style="text-align:center;">No data</td></tr>
            <?php else: ?>
                <?php foreach ($breakRows as $r): ?>
                    <tr>
                        <td><?= h((string)$r["sub_entity"]) ?></td>
                        <td><?= h(money((float)$r["total"], $currency)) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>
    </div>

    <!-- Transactions (specific entries) -->
    <div class="panel">
        <h3>Transactions (Specific entries)</h3>

        <table>
            <tr>
                <th>Date</th>
                <th>Main</th>
                <th>Sub-entity</th>
                <th>Amount</th>
                <th>Note</th>
            </tr>

            <?php if (empty($txRows)): ?>
                <tr><td colspan="5" style="text-align:center;">No entries in this range</td></tr>
            <?php else: ?>
                <?php foreach ($txRows as $t): ?>
                    <tr>
                        <td><?= h((string)$t["entry_date"]) ?></td>
                        <td><span class="pill"><?= h((string)$t["type"]) ?></span></td>
                        <td><?= h((string)$t["sub_entity"]) ?></td>
                        <td><?= h(money((float)$t["amount"], $currency)) ?></td>
                        <td><?= h((string)($t["note"] ?? "")) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>

        <div class="subtle">Showing up to 200 entries.</div>
    </div>

</div>

<script src="charts/dist/chart.umd.js"></script>

<script>
function toggleCustom(preset) {
    const from = document.getElementById("from");
    const to = document.getElementById("to");
    const isCustom = preset === "custom";
    from.disabled = !isCustom;
    to.disabled = !isCustom;
}

const CURRENCY = <?= json_encode($currency, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

const trendLabels = <?= json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const trendIncome = <?= json_encode($trendIncome) ?>;
const trendExpense = <?= json_encode($trendExpense) ?>;
const trendSaving = <?= json_encode($trendSaving) ?>;

new Chart(document.getElementById("trendChart"), {
    type: "line",
    data: {
        labels: trendLabels,
        datasets: [
            { label: "Income", data: trendIncome, tension: 0.35, borderWidth: 2, pointRadius: 3 },
            { label: "Expenses", data: trendExpense, tension: 0.35, borderWidth: 2, pointRadius: 3 },
            { label: "Savings", data: trendSaving, tension: 0.35, borderWidth: 2, pointRadius: 3 }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: { y: { beginAtZero: true } },
        plugins: { legend: { position: "bottom" } }
    }
});

const breakLabels = <?= json_encode($breakLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const breakTotals = <?= json_encode($breakTotals) ?>;

new Chart(document.getElementById("breakChart"), {
    type: "doughnut",
    data: {
        labels: breakLabels,
        datasets: [{ data: breakTotals }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: "bottom" } }
    }
});
</script>

</body>
</html>