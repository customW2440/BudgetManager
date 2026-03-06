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

/* 🔥 CURRENT MONTH */
$month = date("Y-m");

/* ==============================
   AUTO COPY BUDGET (MONTH INIT)
============================== */

// Check if current month already has budgets
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM budget_items
    WHERE user_id = ? AND month = ?
");
$stmt->execute([$userId, $month]);
$currentCount = (int)$stmt->fetchColumn();

if ($currentCount === 0) {

    // Load user setting
    $stmt = $pdo->prepare("
        SELECT auto_copy_budget
        FROM user_settings
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $settings = $stmt->fetch() ?: [];
    $autoCopy = $settings["auto_copy_budget"] ?? "off";

    if ($autoCopy !== "off") {

        // Determine previous month
        $prevMonth = date("Y-m", strtotime($month . "-01 -1 month"));

        if ($autoCopy === "full_copy") {
            $typeFilter = "";
            $params = [$userId, $prevMonth];
        } else { // income_only
            $typeFilter = "AND type = 'income'";
            $params = [$userId, $prevMonth];
        }

        $stmt = $pdo->prepare("
            SELECT type, name, planned_amount
            FROM budget_items
            WHERE user_id = ?
            AND month = ?
            $typeFilter
        ");
        $stmt->execute($params);
        $previousItems = $stmt->fetchAll();

        foreach ($previousItems as $item) {
            $stmtInsert = $pdo->prepare("
                INSERT INTO budget_items
                (user_id, type, name, planned_amount, month)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtInsert->execute([
                $userId,
                $item["type"],
                $item["name"],
                $item["planned_amount"],
                $month
            ]);
        }
    }
}

/* ==============================
   LOAD SETTINGS
============================== */

$stmt = $pdo->prepare("
    SELECT currency
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$setRow = $stmt->fetch() ?: [];
$currency = strtoupper((string)($setRow["currency"] ?? "TZS"));

/* 🔥 LOAD BUDGET ITEMS FOR CURRENT MONTH ONLY */
$stmt = $pdo->prepare("
    SELECT id, type, name, planned_amount
    FROM budget_items
    WHERE user_id = ?
    AND month = ?
    ORDER BY type, name
");
$stmt->execute([$userId, $month]);
$items = $stmt->fetchAll();

$grouped = [
    "income" => [],
    "expense" => [],
    "saving" => []
];

foreach ($items as $i) {
    $grouped[$i["type"]][] = $i;
}

/* 🔥 Split income */
$incomePlanned = [];
$incomeUnplanned = [];

foreach ($grouped["income"] as $incomeItem) {
    if (str_ends_with($incomeItem["name"], " (Unplanned)")) {
        $incomeUnplanned[] = $incomeItem;
    } else {
        $incomePlanned[] = $incomeItem;
    }
}

$errorMessage = $_GET["err"] ?? "";
?>

<!DOCTYPE html>
<html>
<head>
    <title>Budgeting</title>
    <link rel="stylesheet" href="css/home.css">

    <style>
        .budget-section {
            max-width: 900px;
            margin: 2rem auto;
            background: #fff;
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: 0 6px 18px rgba(0,0,0,0.06);
        }

        .sub-title {
            margin-top: 18px;
            font-size: 15px;
            font-weight: 600;
        }

        .alert {
            max-width: 900px;
            margin: 1rem auto;
            padding: 12px 16px;
            border-radius: 10px;
            background: #ffe5e5;
            color: #900;
            border: 1px solid #ffb3b3;
            font-weight: 500;
        }

        table { width: 100%; border-collapse: collapse; }

        th, td {
            padding: 10px;
            border-bottom: 1px solid #eee;
        }

        td { text-align: center; }

        th { background: #f4f6f8; }

        .actions {
            display: flex;
            gap: 8px;
        }

        .update-btn {
            padding: 6px 12px;
            border-radius: 6px;
            border: 1px solid #ccc;
            background: #fff;
            cursor: pointer;
        }

        .delete-btn {
            padding: 6px 12px;
            border-radius: 6px;
            border: none;
            background: #000;
            color: #fff;
            cursor: pointer;
        }

        .add-form {
            margin-top: 12px;
            display: flex;
            gap: 8px;
        }

        .add-form input { padding: 8px; flex: 1; }

        .edit-input { width: 100%; padding: 6px; }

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

        img{ margin:auto; }
    </style>
</head>
<body>

<div class="top">
    <div class="btns">
        <div class="top_btn" id="home">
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
    <h1 style="text-align:center;">Budgeting (<?= htmlspecialchars($month) ?>)</h1>
</header>

<?php if ($errorMessage): ?>
    <div class="alert">
        <?= htmlspecialchars($errorMessage) ?>
    </div>
<?php endif; ?>

<!-- ================= INCOME SECTION ================= -->
<div class="budget-section">
<h2>Income</h2>

<div class="sub-title">Planned Income</div>
<table>
<tr>
    <th>Name</th>
    <th>Planned Amount</th>
    <th>Action</th>
</tr>

<?php foreach ($incomePlanned as $item): ?>
<tr id="row-<?= $item["id"] ?>">
<form method="post" action="update_budget_item.php">
<td>
<span class="view"><?= htmlspecialchars($item["name"]) ?></span>
<input class="edit-input edit" type="text" name="name"
value="<?= htmlspecialchars($item["name"]) ?>" style="display:none;">
</td>
<td>
<span class="view"><?= htmlspecialchars($currency) ?> <?= number_format((float)$item["planned_amount"], 2) ?></span>
<input class="edit-input edit" type="number" step="0.01" name="amount"
value="<?= (float)$item["planned_amount"] ?>" style="display:none;">
</td>
<td class="actions">
<input type="hidden" name="id" value="<?= $item["id"] ?>">
<button type="button" class="update-btn" onclick="toggleEdit(<?= $item['id'] ?>)">Update</button>
<button type="submit" class="update-btn edit" style="display:none;">Save</button>
</form>
<form method="post" action="delete_budget_item.php">
<input type="hidden" name="id" value="<?= $item["id"] ?>">
<button class="delete-btn" type="submit">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<div class="sub-title">Unplanned Income</div>
<table>
<tr>
<th>Name</th>
<th>Planned Amount</th>
<th>Action</th>
</tr>

<?php foreach ($incomeUnplanned as $item): ?>
<tr>
<td><?= htmlspecialchars($item["name"]) ?></td>
<td><?= htmlspecialchars($currency) ?> <?= number_format((float)$item["planned_amount"], 2) ?></td>
<td>Auto-generated</td>
</tr>
<?php endforeach; ?>
</table>

<form class="add-form" method="post" action="save_budget_item.php">
<input type="hidden" name="type" value="income">
<input type="text" name="name" placeholder="Name" required>
<input type="number" step="0.01" name="amount" placeholder="Amount" required>
<button type="submit">Add</button>
</form>

</div>

<!-- ================= EXPENSES & SAVINGS ================= -->
<?php foreach (["expense"=>"Expenses","saving"=>"Savings"] as $key=>$label): ?>
<div class="budget-section">
<h2><?= $label ?></h2>
<table>
<tr>
<th>Name</th>
<th>Planned Amount</th>
<th>Action</th>
</tr>

<?php foreach ($grouped[$key] as $item): ?>
<tr id="row-<?= $item["id"] ?>">
<form method="post" action="update_budget_item.php">
<td>
<span class="view"><?= htmlspecialchars($item["name"]) ?></span>
<input class="edit-input edit" type="text" name="name"
value="<?= htmlspecialchars($item["name"]) ?>" style="display:none;">
</td>
<td>
<span class="view"><?= htmlspecialchars($currency) ?> <?= number_format((float)$item["planned_amount"], 2) ?></span>
<input class="edit-input edit" type="number" step="0.01" name="amount"
value="<?= (float)$item["planned_amount"] ?>" style="display:none;">
</td>
<td class="actions">
<input type="hidden" name="id" value="<?= $item["id"] ?>">
<button type="button" class="update-btn" onclick="toggleEdit(<?= $item['id'] ?>)">Update</button>
<button type="submit" class="update-btn edit" style="display:none;">Save</button>
</form>
<form method="post" action="delete_budget_item.php">
<input type="hidden" name="id" value="<?= $item["id"] ?>">
<button class="delete-btn" type="submit">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<form class="add-form" method="post" action="save_budget_item.php">
<input type="hidden" name="type" value="<?= $key ?>">
<input type="text" name="name" placeholder="Name" required>
<input type="number" step="0.01" name="amount" placeholder="Amount" required>
<button type="submit">Add</button>
</form>

</div>
<?php endforeach; ?>

<script>
function toggleEdit(id) {
    const row = document.getElementById("row-" + id);
    row.querySelectorAll(".view").forEach(el => el.style.display = "none");
    row.querySelectorAll(".edit").forEach(el => el.style.display = "inline-block");
}
</script>

</body>
</html>