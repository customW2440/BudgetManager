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

/* ✅ Load user's currency setting (default TZS) */
$stmt = $pdo->prepare("
    SELECT currency
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$setRow = $stmt->fetch() ?: [];
$currency = strtoupper((string)($setRow["currency"] ?? "TZS"));

/**
 * STATUS = MONTHLY-ONLY (current month)
 */
$month = date("Y-m");
$start = $month . "-01";
$end = date("Y-m-t", strtotime($start));

/* 🔥 Budgets (CURRENT MONTH ONLY) */
$stmt = $pdo->prepare("
    SELECT id, type, name, planned_amount
    FROM budget_items
    WHERE user_id = ?
      AND month = ?
    ORDER BY type, name
");
$stmt->execute([$userId, $month]);
$items = $stmt->fetchAll();

/* 🔥 Entries (must match same month via JOIN) */
$stmt = $pdo->prepare("
    SELECT e.budget_item_id, COALESCE(SUM(e.amount), 0) AS entry_total
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
      AND b.month = ?
      AND e.entry_date BETWEEN ? AND ?
    GROUP BY e.budget_item_id
");
$stmt->execute([$userId, $month, $start, $end]);
$entryRows = $stmt->fetchAll();

$entryByItemId = [];
foreach ($entryRows as $r) {
    $entryByItemId[(int)$r["budget_item_id"]] = (float)$r["entry_total"];
}

/* Group by type */
$grouped = [
    "income" => [],
    "expense" => [],
    "saving" => [],
];

foreach ($items as $i) {
    $type = (string)$i["type"];
    if (!isset($grouped[$type])) continue;

    $id = (int)$i["id"];
    $budget = (float)$i["planned_amount"];
    $entry = (float)($entryByItemId[$id] ?? 0.0);

    $grouped[$type][] = [
        "id" => $id,
        "name" => (string)$i["name"],
        "budget" => $budget,
        "entry" => $entry,
        "remaining" => $budget - $entry,
    ];
}

/* JS payload */
$jsData = [];
foreach (["income","expense","saving"] as $t) {
    $labels = [];
    $budget = [];
    $entry = [];
    $remaining = [];
    $itemIds = [];

    foreach ($grouped[$t] as $row) {
        $labels[] = $row["name"];
        $budget[] = (float)$row["budget"];
        $entry[] = (float)$row["entry"];
        $remaining[] = (float)$row["remaining"];
        $itemIds[] = (int)$row["id"];
    }

    $jsData[$t] = [
        "labels" => $labels,
        "budget" => $budget,
        "entry" => $entry,
        "remaining" => $remaining,
        "itemIds" => $itemIds,
    ];
}

function totals(array $rows): array {
    $b = 0.0; $e = 0.0;
    foreach ($rows as $r) { $b += (float)$r["budget"]; $e += (float)$r["entry"]; }
    return [
        "budget" => $b,
        "entry" => $e,
        "remaining" => ($b - $e),
    ];
}

$totIncome = totals($grouped["income"]);
$totExpense = totals($grouped["expense"]);
$totSaving = totals($grouped["saving"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Status</title>
    <link rel="stylesheet" href="css/home.css">

    <style>
        .wrap{ max-width:900px; margin:2rem auto; }
        .status-section{
            background:#fff; border-radius:16px; padding:1.5rem;
            box-shadow:0 6px 18px rgba(0,0,0,0.06);
            margin-bottom:1.5rem;
        }
        .toprow{
            display:flex; gap:10px; flex-wrap:wrap; align-items:center;
            justify-content:space-between; margin-bottom:10px;
        }
        .controls{ display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
        select{
            padding:8px 10px; border-radius:10px; border:1px solid #ddd; background:#fff;
        }
        .btn{
            padding:8px 14px; border-radius:10px; border:1px solid #ccc; background:#fff; cursor:pointer;
        }
        .chart-options{
            display:none;
            margin-top:10px;
            gap:10px;
            align-items:center;
            flex-wrap:wrap;
        }
        table{ width:100%; border-collapse:collapse; margin-top:8px; }
        th, td{ padding:10px; border-bottom:1px solid #eee; text-align:left; }
        th{ background:#f4f6f8; }
        .muted{ font-size:13px; opacity:0.75; }

        /* Chart area: don't look empty */
        .chart-view{
            display:none;
            margin-top:10px;
            border: 1px solid #eee;
            border-radius: 14px;
            padding: 10px;
            background: #fff;
        }
        .chart-holder{
            position: relative;
            height: 280px;
        }
        canvas{ width:100% !important; height:280px !important; }

        .chart-empty{
            height:280px;
            display:flex;
            align-items:center;
            justify-content:center;
            border-radius: 12px;
            border: 1px dashed #ddd;
            color: #777;
            font-size: 14px;
        }

        .subbox{
            border:1px solid #eee; border-radius:14px; padding:12px; margin-top:14px;
        }
        .kpis{
            display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
            gap:10px; margin-top:10px;
        }
        .kpi{ border:1px solid #eee; border-radius:12px; padding:10px; background:#fff; }
        .kpi .label{ font-size:12px; opacity:0.75; margin-bottom:4px; }
        .kpi .value{ font-size:18px; font-weight:600; }
  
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
    <h1 style="text-align:center;">Status</h1>
</header>

<div class="wrap">

<?php foreach (["income"=>"Income","expense"=>"Expenses","saving"=>"Savings"] as $key=>$label): ?>
<?php $tot = ($key==="income") ? $totIncome : (($key==="expense") ? $totExpense : $totSaving); ?>

<div class="status-section">
    <div class="toprow">
        <div>
            <h2 style="margin:0;"><?= h($label) ?></h2>
            <div class="muted">
                Budget: <b><?= h($currency) ?> <?= number_format($tot["budget"], 2) ?></b>
                &nbsp;|&nbsp; Entry: <b><?= h($currency) ?> <?= number_format($tot["entry"], 2) ?></b>
                &nbsp;|&nbsp; Remaining: <b><?= h($currency) ?> <?= number_format($tot["remaining"], 2) ?></b>
            </div>
        </div>

        <div class="controls">
            <select onchange="setMode('<?= h($key) ?>', this.value)">
                <option value="budget">Budgets</option>
                <option value="entry">Entries</option>
                <option value="compare" selected>Entries vs Budgets</option>
            </select>

            <button class="btn" type="button" onclick="showTable('<?= h($key) ?>')">Table</button>
            <button class="btn" type="button" onclick="showChart('<?= h($key) ?>')">Chart</button>
        </div>
    </div>

    <!-- CHART OPTIONS: any chart type allowed + user chooses what data to chart -->
    <div class="chart-options" id="<?= h($key) ?>Options">
        <span class="muted">Chart type:</span>
        <select onchange="setChartType('<?= h($key) ?>', this.value)">
            <option value="bar" selected>Bar</option>
            <option value="line">Line</option>
            <option value="pie">Pie</option>
            <option value="doughnut">Doughnut</option>
        </select>

        <span class="muted">Data:</span>
        <select onchange="setSeries('<?= h($key) ?>', this.value)">
            <option value="budget">Budget</option>
            <option value="entry" selected>Entry</option>
            <option value="remaining">Remaining</option>
        </select>
    </div>

    <!-- TABLE -->
    <div id="<?= h($key) ?>Table">
        <table>
            <thead><tr id="<?= h($key) ?>TableHead"></tr></thead>
            <tbody id="<?= h($key) ?>TableBody"></tbody>
        </table>
    </div>

    <!-- CHART (shows placeholder until user chooses Chart view) -->
    <div id="<?= h($key) ?>Chart" class="chart-view">
        <div class="chart-holder">
            <div class="chart-empty" id="<?= h($key) ?>ChartEmpty">Select “Chart” to view a chart</div>
            <canvas id="<?= h($key) ?>Canvas" style="display:none;"></canvas>
        </div>
    </div>

    <!-- SUB-ENTITY -->
    <div class="subbox">
        <div class="toprow" style="margin-bottom:6px;">
            <div>
                <h3 style="margin:0;">Sub-entity status</h3>
                <div class="muted">Choose an item, then choose how to view it.</div>
            </div>
            <div class="controls">
                <select onchange="setSelectedItem('<?= h($key) ?>', this.value)">
                    <option value="" selected disabled>Select <?= h($label) ?> item</option>
                    <?php foreach ($grouped[$key] as $it): ?>
                        <option value="<?= (int)$it["id"] ?>"><?= h((string)$it["name"]) ?></option>
                    <?php endforeach; ?>
                </select>

                <select onchange="setSubChartType('<?= h($key) ?>', this.value)">
                    <option value="bar" selected>Bar</option>
                    <option value="line">Line</option>
                    <option value="pie">Pie</option>
                    <option value="doughnut">Doughnut</option>
                </select>

                <select onchange="setSubSeries('<?= h($key) ?>', this.value)">
                    <option value="compare" selected>Budget vs Entry</option>
                    <option value="budget">Budget only</option>
                    <option value="entry">Entry only</option>
                    <option value="remaining">Remaining only</option>
                </select>
            </div>
        </div>

        <div class="kpis" id="<?= h($key) ?>SubKpis">
            <div class="kpi"><div class="label">Budget</div><div class="value">—</div></div>
            <div class="kpi"><div class="label">Entry</div><div class="value">—</div></div>
            <div class="kpi"><div class="label">Remaining (Budget − Entry)</div><div class="value">—</div></div>
            <div class="kpi"><div class="label">Progress</div><div class="value">—</div></div>
        </div>

        <div class="chart-view" style="display:block; margin-top:10px;">
            <div class="chart-holder">
                <div class="chart-empty" id="<?= h($key) ?>SubEmpty">Select a sub-entity to view a chart</div>
                <canvas id="<?= h($key) ?>SubCanvas" style="display:none;"></canvas>
            </div>
        </div>
    </div>
</div>

<?php endforeach; ?>

</div>

<script src="charts/dist/chart.umd.js"></script>

<script>
const STATUS = <?= json_encode($jsData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
/* ✅ Currency from DB setting */
const CURRENCY = <?= json_encode($currency, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

const state = {
  income: { mode:"compare", view:"table", chartType:"bar", series:"entry", chart:null, selectedItemId:null, subChartType:"bar", subSeries:"compare", subChart:null },
  expense:{ mode:"compare", view:"table", chartType:"bar", series:"entry", chart:null, selectedItemId:null, subChartType:"bar", subSeries:"compare", subChart:null },
  saving: { mode:"compare", view:"table", chartType:"bar", series:"entry", chart:null, selectedItemId:null, subChartType:"bar", subSeries:"compare", subChart:null }
};

function fmt(n){
  const x = Number(n || 0);
  const num = x.toLocaleString(undefined, { minimumFractionDigits:2, maximumFractionDigits:2 });
  return `${CURRENCY} ${num}`;
}

function escapeHtml(str){
  return String(str)
    .replaceAll("&","&amp;").replaceAll("<","&lt;").replaceAll(">","&gt;")
    .replaceAll('"',"&quot;").replaceAll("'","&#039;");
}

/* ----------- main section ----------- */
function setMode(type, mode){
  state[type].mode = mode;
  renderEntityTable(type);
  if (state[type].view === "chart") renderEntityChart(type);
}

function setChartType(type, chartType){
  state[type].chartType = chartType;
  if (state[type].view === "chart") renderEntityChart(type);
}

function setSeries(type, series){
  state[type].series = series;
  if (state[type].view === "chart") renderEntityChart(type);
}

function showTable(type){
  state[type].view = "table";
  document.getElementById(type+"Table").style.display = "block";
  document.getElementById(type+"Chart").style.display = "none";
  document.getElementById(type+"Options").style.display = "none";
  renderEntityTable(type);
}

function showChart(type){
  state[type].view = "chart";
  document.getElementById(type+"Table").style.display = "none";
  document.getElementById(type+"Chart").style.display = "block";
  document.getElementById(type+"Options").style.display = "flex";
  renderEntityChart(type);
}

function renderEntityTable(type){
  const head = document.getElementById(type+"TableHead");
  const body = document.getElementById(type+"TableBody");
  const mode = state[type].mode;

  head.innerHTML = "";
  body.innerHTML = "";

  const labels = STATUS[type].labels || [];
  if (!labels.length){
    head.innerHTML = "<th>Name</th><th>Value</th>";
    body.innerHTML = `<tr><td colspan="2" style="text-align:center;">No items</td></tr>`;
    return;
  }

  const budget = STATUS[type].budget || [];
  const entry = STATUS[type].entry || [];

  if (mode === "budget"){
    head.innerHTML = "<th>Name</th><th>Budget</th>";
    labels.forEach((name, idx) => {
      body.insertAdjacentHTML("beforeend",
        `<tr><td>${escapeHtml(name)}</td><td>${fmt(budget[idx])}</td></tr>`
      );
    });
    return;
  }

  if (mode === "entry"){
    head.innerHTML = "<th>Name</th><th>Entry</th>";
    labels.forEach((name, idx) => {
      body.insertAdjacentHTML("beforeend",
        `<tr><td>${escapeHtml(name)}</td><td>${fmt(entry[idx])}</td></tr>`
      );
    });
    return;
  }

  head.innerHTML = "<th>Name</th><th>Budget</th><th>Entry</th><th>Remaining</th>";
  labels.forEach((name, idx) => {
    const b = Number(budget[idx] || 0);
    const e = Number(entry[idx] || 0);
    const rem = b - e;
    body.insertAdjacentHTML("beforeend",
      `<tr>
        <td>${escapeHtml(name)}</td>
        <td>${fmt(b)}</td>
        <td>${fmt(e)}</td>
        <td>${fmt(rem)}</td>
      </tr>`
    );
  });
}

function seriesArray(type, s){
  if (s === "budget") return STATUS[type].budget || [];
  if (s === "remaining") return STATUS[type].remaining || [];
  return STATUS[type].entry || [];
}

function renderEntityChart(type){
  const labels = STATUS[type].labels || [];
  const canvas = document.getElementById(type+"Canvas");
  const empty = document.getElementById(type+"ChartEmpty");

  if (!labels.length){
    if (state[type].chart) { state[type].chart.destroy(); state[type].chart = null; }
    empty.textContent = "No items to chart";
    empty.style.display = "flex";
    canvas.style.display = "none";
    return;
  }

  // show canvas
  empty.style.display = "none";
  canvas.style.display = "block";

  const mode = state[type].mode;
  const ct = state[type].chartType;

  if (state[type].chart) { state[type].chart.destroy(); state[type].chart = null; }

  // Pie/doughnut: single series -> use the Data selector (ANY chart shows ANY data)
  if (ct === "pie" || ct === "doughnut"){
    let s = state[type].series;
    if (mode === "budget") s = "budget";
    if (mode === "entry") s = "entry";

    const dataArr = seriesArray(type, s);

    state[type].chart = new Chart(canvas, {
      type: ct,
      data: { labels, datasets: [{ data: dataArr }] },
      options: { responsive:true, maintainAspectRatio:false, plugins:{ legend:{ position:"bottom" } } }
    });
    return;
  }

  // Bar/line: allow compare mode to show both; otherwise single dataset
  const datasets = [];
  if (mode === "compare"){
    datasets.push({ label:"Budget", data: STATUS[type].budget || [], borderWidth:2, tension:0.35 });
    datasets.push({ label:"Entry", data: STATUS[type].entry || [], borderWidth:2, tension:0.35 });
  } else {
    const label = (mode === "budget") ? "Budget" : "Entry";
    const dataArr = (mode === "budget") ? (STATUS[type].budget || []) : (STATUS[type].entry || []);
    datasets.push({ label, data: dataArr, borderWidth:2, tension:0.35 });
  }

  state[type].chart = new Chart(canvas, {
    type: ct,
    data: { labels, datasets },
    options: {
      responsive:true,
      maintainAspectRatio:false,
      scales:{ y:{ beginAtZero:true } },
      plugins:{ legend:{ position:"bottom" } }
    }
  });
}

/* ----------- sub-entity ----------- */
function setSelectedItem(type, itemId){
  state[type].selectedItemId = Number(itemId);
  renderSubEntity(type);
}

function setSubChartType(type, chartType){
  state[type].subChartType = chartType;
  renderSubEntity(type);
}

function setSubSeries(type, series){
  state[type].subSeries = series;
  renderSubEntity(type);
}

function renderSubEntity(type){
  const id = state[type].selectedItemId;
  const canvas = document.getElementById(type+"SubCanvas");
  const empty = document.getElementById(type+"SubEmpty");

  if (!id){
    if (state[type].subChart) { state[type].subChart.destroy(); state[type].subChart = null; }
    empty.style.display = "flex";
    canvas.style.display = "none";
    return;
  }

  const idx = (STATUS[type].itemIds || []).indexOf(id);
  if (idx < 0){
    if (state[type].subChart) { state[type].subChart.destroy(); state[type].subChart = null; }
    empty.style.display = "flex";
    canvas.style.display = "none";
    return;
  }

  const name = STATUS[type].labels[idx];
  const b = Number((STATUS[type].budget || [])[idx] || 0);
  const e = Number((STATUS[type].entry || [])[idx] || 0);
  const rem = b - e;
  const progress = b > 0 ? (e / b) * 100 : null;

  const kpis = document.getElementById(type+"SubKpis");
  const values = kpis.querySelectorAll(".kpi .value");
  values[0].textContent = fmt(b);
  values[1].textContent = fmt(e);
  values[2].textContent = fmt(rem);
  values[3].textContent = progress === null ? "—" : `${progress.toFixed(1)}%`;

  // show canvas
  empty.style.display = "none";
  canvas.style.display = "block";

  if (state[type].subChart) { state[type].subChart.destroy(); state[type].subChart = null; }

  const ct = state[type].subChartType;
  const s = state[type].subSeries;

  // Data + labels for sub-entity depending on selection
  let labels = [];
  let data = [];
  let label = name;

  if (s === "compare"){
    labels = ["Budget", "Entry", "Remaining"];
    data = [b, e, rem];
    label = name + " (Overview)";
  } else if (s === "budget"){
    labels = ["Budget"];
    data = [b];
    label = name + " (Budget)";
  } else if (s === "entry"){
    labels = ["Entry"];
    data = [e];
    label = name + " (Entry)";
  } else { // remaining
    labels = ["Remaining"];
    data = [rem];
    label = name + " (Remaining)";
  }

  state[type].subChart = new Chart(canvas, {
    type: ct,
    data: {
      labels,
      datasets: [{ label, data, borderWidth: 2, tension: 0.35 }]
    },
    options: {
      responsive:true,
      maintainAspectRatio:false,
      scales:(ct==="pie"||ct==="doughnut") ? {} : { y:{ beginAtZero:true } },
      plugins:{ legend:{ position:"bottom" } }
    }
  });
}

/* init */
["income","expense","saving"].forEach(t => showTable(t));
</script>

</body>
</html>