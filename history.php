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

/* ---- Load Currency ---- */
$stmt = $pdo->prepare("
    SELECT currency
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$currency = strtoupper((string)($stmt->fetch()["currency"] ?? "TZS"));

/* ---- Month Filter ---- */
$month = (string)($_GET["month"] ?? date("Y-m"));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date("Y-m");
}

$start = $month . "-01";
$end = date("Y-m-t", strtotime($start));

/* 🔥 Load Budget Items (THIS MONTH ONLY) */
$stmt = $pdo->prepare("
    SELECT id, type, name
    FROM budget_items
    WHERE user_id = ?
    AND month = ?
    ORDER BY type, name
");
$stmt->execute([$userId, $month]);
$budgetItems = $stmt->fetchAll();

$byType = ["income"=>[], "expense"=>[], "saving"=>[]];
foreach ($budgetItems as $b) {
    $byType[$b["type"]][] = $b;
}

/* 🔥 Load Entries (STRICT MONTH MATCH) */
$stmt = $pdo->prepare("
    SELECT e.id, e.entry_date, e.amount, e.note,
           b.type, b.name
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.user_id = ?
      AND b.month = ?
      AND e.entry_date BETWEEN ? AND ?
    ORDER BY e.entry_date DESC, e.id DESC
");
$stmt->execute([$userId, $month, $start, $end]);
$entries = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>History</title>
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

.alert-warning {
    background: #ffe5e5;
    border: 1px solid #ffb3b3;
    padding: 12px;
    border-radius: 10px;
    margin-bottom: 15px;
    color: #b30000;
    font-weight: 600;
}

.row {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    margin-bottom: 1rem;
}

.row input, .row select {
    padding: 8px 10px;
    border-radius: 8px;
    border: 1px solid #ddd;
    background: #fff;
}

.row button {
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid #ccc;
    background: #fff;
    cursor: pointer;
}

table { width: 100%; border-collapse: collapse; }
th, td { padding: 10px; border-bottom: 1px solid #eee; text-align: left; }
th { background: #f4f6f8; }

.pill {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 999px;
    border: 1px solid #ddd;
    font-size: 12px;
}

.delete-btn {
    padding: 6px 12px;
    border-radius: 8px;
    border: none;
    background: #000;
    color: #fff;
    cursor: pointer;
}

.hidden { display:none; }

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
        <div class="top_btn">
            <a href="home.php"><img src="heroicons/src/24/outline/home.svg" alt="Home"></a>
        </div>
        <div class="top_btn">
            <img src="heroicons/src/24/outline/user.svg" alt="Profile">
        </div>
        <div class="top_btn">
            <a href="notifications.php"><img src="heroicons/src/24/outline/bell.svg" alt="Notifications"></a>
        </div>
        <div class="top_btn">
            <a href="settings.php"><img src="heroicons/src/24/outline/cog-6-tooth.svg" alt="Settings"></a>
        </div>

        <form method="post" action="logout.php" style="margin:0;">
            <button class="top_btn" type="submit">
                <img src="heroicons/src/24/outline/arrow-uturn-right.svg" alt="Logout">
            </button>
        </form>
    </div>
</div>

<header>
<h1 style="text-align:center;">History</h1>
</header>

<div class="wrap">

<?php if (!empty($_SESSION["flash_warning"])): ?>
    <div class="alert-warning">
        ⚠ <?= h($_SESSION["flash_warning"]) ?>
    </div>
    <?php unset($_SESSION["flash_warning"]); ?>
<?php endif; ?>

<form class="row" method="get" action="history.php">
    <label for="month">Month:</label>
    <input id="month" type="month" name="month" value="<?= h($month) ?>">
    <button type="submit">Go</button>
</form>

<h3 style="margin: 10px 0;">Add Entry</h3>
<form class="row" method="post" action="add_entry.php">

<select name="budget_item_id" id="budgetSelect" required onchange="toggleNewIncome()">
    <option value="" disabled selected>Select item</option>

    <optgroup label="Income">
        <?php foreach ($byType["income"] as $bi): ?>
            <option value="<?= (int)$bi["id"] ?>">
                <?= h($bi["name"]) ?>
            </option>
        <?php endforeach; ?>
        <option value="new_income">+ New Income Category</option>
    </optgroup>

    <optgroup label="Expenses">
        <?php foreach ($byType["expense"] as $bi): ?>
            <option value="<?= (int)$bi["id"] ?>">
                <?= h($bi["name"]) ?>
            </option>
        <?php endforeach; ?>
    </optgroup>

    <optgroup label="Savings">
        <?php foreach ($byType["saving"] as $bi): ?>
            <option value="<?= (int)$bi["id"] ?>">
                <?= h($bi["name"]) ?>
            </option>
        <?php endforeach; ?>
    </optgroup>
</select>

<input type="text" name="new_income_name" id="newIncomeInput"
       class="hidden"
       placeholder="Enter new income category name">

<input type="date" name="entry_date" value="<?= h(date("Y-m-d")) ?>" required>
<input type="number" step="0.01" name="amount" placeholder="Amount" required>
<input type="text" name="note" placeholder="Note (optional)" maxlength="255">
<button type="submit">Add</button>
</form>

<h3 style="margin: 18px 0 10px;">Entries for <?= h($month) ?></h3>

<table>
<tr>
<th>Date</th>
<th>Type</th>
<th>Sub-entity</th>
<th>Amount</th>
<th>Note</th>
<th>Action</th>
</tr>

<?php if (empty($entries)): ?>
<tr>
    <td colspan="6" style="text-align:center;">No entries yet</td>
</tr>
<?php else: ?>
<?php foreach ($entries as $e): ?>
<tr>
<td><?= h($e["entry_date"]) ?></td>
<td><span class="pill"><?= h($e["type"]) ?></span></td>
<td><?= h($e["name"]) ?></td>
<td><?= h($currency) ?> <?= number_format((float)$e["amount"], 2) ?></td>
<td><?= h((string)($e["note"] ?? "")) ?></td>
<td>
<form method="post" action="delete_entry.php" style="margin:0;">
<input type="hidden" name="id" value="<?= (int)$e["id"] ?>">
<input type="hidden" name="month" value="<?= h($month) ?>">
<button class="delete-btn" type="submit">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</table>

</div>

<script>
function toggleNewIncome() {
    const select = document.getElementById("budgetSelect");
    const input = document.getElementById("newIncomeInput");

    if (select.value === "new_income") {
        input.classList.remove("hidden");
        input.required = true;
    } else {
        input.classList.add("hidden");
        input.required = false;
    }
}
</script>

</body>
</html>