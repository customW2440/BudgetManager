<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/config.php";

if (empty($_SESSION["user"]["id"])) {
    header("Location: auth.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];
$username = (string)($_SESSION["user"]["username"] ?? "User");

$pdo = db();

/* CURRENT MONTH */
$month = date("Y-m");
$monthStart = $month . "-01";
$monthEnd = date("Y-m-t", strtotime($monthStart));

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

/* PLANNED */
$stmt = $pdo->prepare("
    SELECT type, COALESCE(SUM(planned_amount), 0) AS total
    FROM budget_items
    WHERE user_id = ?
    AND month = ?
    GROUP BY type
");
$stmt->execute([$userId, $month]);
$plannedRows = $stmt->fetchAll();

$planned = ["income"=>0,"expense"=>0,"saving"=>0];
foreach ($plannedRows as $r) {
    $planned[$r["type"]] = (float)$r["total"];
}

/* ACTUAL */
$stmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN b.type='income'  THEN e.amount ELSE 0 END),0) AS income_total,
        COALESCE(SUM(CASE WHEN b.type='expense' THEN e.amount ELSE 0 END),0) AS expense_total,
        COALESCE(SUM(CASE WHEN b.type='saving'  THEN e.amount ELSE 0 END),0) AS saving_total
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
    AND e.entry_date BETWEEN ? AND ?
");
$stmt->execute([$userId, $monthStart, $monthEnd]);
$actualRow = $stmt->fetch() ?: [];

$actual = [
    "income" => (float)($actualRow["income_total"] ?? 0),
    "expense" => (float)($actualRow["expense_total"] ?? 0),
    "saving" => (float)($actualRow["saving_total"] ?? 0),
];

/* Simple financial result */
$net = $actual["income"] - $actual["expense"] - $actual["saving"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Home - Budget Manager</title>
<link rel="stylesheet" href="css/home.css">

<style>
    /* ---------------- Reset ---------------- */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

.sleep{
    height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
}

.auth{
    max-height: 450px;
    max-width: 500px;
    display: block;
    border-radius: 20px;
    background: #ffffff;
    color: #1a1a1a;
    text-align: center;
      padding: 30px;
      box-shadow: 0 20px 40px rgba(0,0,0,0.15);
    }

.auth * {
    margin: 9px;
}

.inp{
      width: 100%;
      padding: 12px;
      margin-bottom: 15px;
      border: 1px solid #ddd;
      border-radius: 6px;
      position: relative;
      left: -10px;
      font-size: 14px;
}

input:focus {
      outline: none;
      border-color: #667eea;
    }

input,button{
    width:200px;
    height: 40px;
}

.inactive{
    display: none;
}

/* ---------------- Body ---------------- */
body{
    background: #E1E1E1; /* light minimal background */
    color: #1a1a1a;
    min-height: 100vh;
}

/* ---------------- Header ---------------- */
header {
    text-align: center;
    padding: 5rem 1rem 3rem 1rem;
}

header h1 {
    font-size: 2rem;
    font-weight: 600;
    line-height: 1.4;
}

/* ---------------- Grid Container ---------------- */
.grid-links {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 1.5rem;
    padding: 2rem;
    max-width: 900px;
    margin: 0 auto;
}

/* ---------------- Grid Items ---------------- */
.grid-item {
    position: relative; /* for shine effect */
    overflow: hidden;
    background: #ffffff;
    color: #1a1a1a;
    padding: 1.8rem 1rem;
    text-align: center;
    text-decoration: none;
    border-radius: 12px;
    font-weight: 500;
    font-size: 1.1rem;
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
}

/* Lift + subtle tint on hover */
.grid-item:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.08);
    background: #f0f4f8;
}

/* ---------------- Shine Effect ---------------- */
.grid-item::before {
    content: "";
    position: absolute;
    top: 0;
    left: -75%;
    width: 50%;
    height: 100%;
    background: linear-gradient(
        120deg,
        rgba(255, 255, 255, 0) 0%,
        rgba(255, 255, 255, 0.4) 50%,
        rgba(255, 255, 255, 0) 100%
    );
    transform: skewX(-20deg);
    pointer-events: none;
    opacity: 0;
}

/* Activate shine on hover */
.grid-item:hover::before {
    opacity: 1;
    animation: shine 1.2s linear infinite;
}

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
/*
.user {
    position: relative; 
    overflow: hidden;
    background: #ffffff;
    color: #1a1a1a;
    text-align: center;
    text-decoration: none;
    transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
    width: 40px;
    height:40px;
    margin:8px;
    padding: 5px;
    margin-left:auto;
    border-radius: 20px;
    box-shadow: 0 4px 25px rgba(0,0,0,0.08);
}*/

.top_btn {
    position: relative; /* for shine effect */
    overflow: hidden;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #1a1a1a;
    text-align: center;
    text-decoration: none;
    font-weight: 500;
    font-size: 1.1rem;
    transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
    width: 40px;
    height:40px;
    margin:8px;
    padding: 5px;
    margin-left:auto;
    border-radius: 20px;
    box-shadow: 0 4px 25px rgba(0,0,0,0.08);
}
/*.user:hover{
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.08);
    background: #f0f4f8;
}*/

.top_btn:hover{
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.08);
    background: #f0f4f8;
}


/* Keyframes for shine sweep */
@keyframes shine {
    0% {
        left: -75%;
    }
    100% {
        left: 125%;
    }
}

/* ---------------- Responsive ---------------- */
@media (max-width: 500px) {
    header h1 {
        font-size: 1.5rem;
    }

    .grid-item {
        font-size: 1rem;
        padding: 1.5rem 1rem;
    }

    /*.auth{
    height: 45vh;
    width: 30vw;
    }*/
}

/* ---------------- Chart Section ---------------- */
.chart-section {
    max-width: 900px;
    margin: 3rem auto;
    padding: 1.5rem;
    /*background: #ffffff;
    border-top-left-radius: 16px;
    border-top-right-radius: 16px;
    box-shadow: 0 6px 18px rgba(0,0,0,0.06);*/
    height: 375px;
}

.overview-chart {
    max-width: 900px;
    margin: 3rem auto;
    /*padding: 1.5rem;*/
    background: #ffffff;
    padding-top: 1 rem;
    border-radius: 16px;
    /*border-top-left-radius: 16px;
    border-top-right-radius: 16px;*/
    box-shadow: 0 6px 18px rgba(0,0,0,0.06);
    height: 525px;
}

canvas {
    width: 100%;
    height: 275px;
}

h3 {
    text-align: center;
    margin-bottom: 1.5rem;
    font-weight: 600;
}

.chart-section h2 {
    text-align: center;
    margin-bottom: 1.5rem;
    font-weight: 600;
}


</style>

</head>
<body>

<div class="active">
<div class="top">
<div class="btns">
<div class="top_btn"><a href="profile.php"><img src="heroicons/src/24/outline/user.svg"></a></div>
<div class="top_btn"><a href="notifications.php"><img src="heroicons/src/24/outline/bell.svg"></a></div>
<div class="top_btn"><a href="settings.php"><img src="heroicons/src/24/outline/cog-6-tooth.svg"></a></div>
<form method="post" action="logout.php" style="margin:0;">
<button class="top_btn" type="submit">
<img src="heroicons/src/24/outline/arrow-uturn-right.svg">
</button>
</form>
</div>
</div>

<header>
<h1>Hello, <?= htmlspecialchars($username) ?></h1>
<h1>Welcome To Budget Manager</h1>

</header>

<main>
<div class="grid-links">
<a href="status.php" class="grid-item">status</a>
<a href="budgeting.php" class="grid-item">Budgeting</a>
<a href="history.php" class="grid-item">History</a>
<a href="reports.php" class="grid-item">Reports</a>
</div>
</main>
<h3>This month: <?= htmlspecialchars($month) ?></h3>
<div class="overview-chart">
<section class="chart-section">
<h2>Overview</h2>

<p style="margin-bottom:10px;">
You earned <strong><?= $currency ?> <?= number_format($actual["income"],2) ?></strong>,
spent <strong><?= $currency ?> <?= number_format($actual["expense"],2) ?></strong>,
and saved <strong><?= $currency ?> <?= number_format($actual["saving"],2) ?></strong>.
</p>

<p style="margin-bottom:15px;">
Result for this month:
<strong><?= $currency ?> <?= number_format($net,2) ?></strong>
</p>

<label>View chart as:</label>
<select id="chartType" style="margin-bottom:10px;">
<option value="bar">Bar</option>
<option value="line">Line</option>
<option value="pie">Pie</option>
<option value="doughnut">Doughnut</option>
</select>

<canvas id="moneyChart"></canvas>

</section>
</div>

</div>

<script src="charts/dist/chart.umd.js"></script>

<script>
const planned = <?= json_encode(array_values($planned)) ?>;
const actual  = <?= json_encode(array_values($actual)) ?>;
const currency = <?= json_encode($currency) ?>;

let chart;
const ctx = document.getElementById("moneyChart");

function renderChart(type) {

if (chart) chart.destroy();

if (type === "pie" || type === "doughnut") {
chart = new Chart(ctx, {
type: type,
data: {
labels: ["Income","Expenses","Savings"],
datasets: [{
label: "Actual ("+currency+")",
data: actual
}]
},
options: {
responsive:true,
maintainAspectRatio:false,
plugins:{ legend:{ position:"bottom" } }
}
});
return;
}

chart = new Chart(ctx, {
type: type,
data: {
labels: ["Income","Expenses","Savings"],
datasets: [
{
label: "Planned ("+currency+")",
data: planned,
borderWidth:2,
tension:0.3
},
{
label: "Actual ("+currency+")",
data: actual,
borderWidth:2,
tension:0.3
}
]
},
options:{
responsive:true,
maintainAspectRatio:false,
scales:{ y:{ beginAtZero:true } },
plugins:{ legend:{ position:"bottom" } }
}
});
}

document.getElementById("chartType").addEventListener("change", function(){
renderChart(this.value);
});

renderChart("bar");
</script>

</body>
</html>