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

$ok  = (string)($_GET["ok"] ?? "");
$err = (string)($_GET["err"] ?? "");

/* Load current settings */
$stmt = $pdo->prepare("
    SELECT
        currency,
        expense_policy,
        auto_copy_budget,
        default_report_preset,
        default_report_main
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$row = $stmt->fetch() ?: [];

/* Defaults */
$currency = strtoupper((string)($row["currency"] ?? "TZS"));
$expensePolicy = (string)($row["expense_policy"] ?? "block");
$autoCopy = (string)($row["auto_copy_budget"] ?? "off");
$defaultPreset = (string)($row["default_report_preset"] ?? "this_month");
$defaultMain = (string)($row["default_report_main"] ?? "all");

/* Options */
$currencyOptions = ["TZS","USD","EUR","KES","UGX"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Settings</title>
<link rel="stylesheet" href="css/home.css">

<style>
.wrap{max-width:900px;margin:2rem auto;background:#fff;border-radius:16px;padding:1.5rem;box-shadow:0 6px 18px rgba(0,0,0,0.06);}
.card{border:1px solid #eee;border-radius:14px;padding:14px;margin-bottom:16px;}
.muted{font-size:13px;opacity:0.75;margin-top:6px;}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:12px;}
label{display:block;margin-bottom:6px;font-size:14px;}
select,input[type=checkbox]{margin-top:4px;}
select{width:100%;padding:10px 12px;border-radius:10px;border:1px solid #ddd;background:#fff;}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;}
.btn{padding:10px 16px;border-radius:10px;border:1px solid #ccc;background:#fff;cursor:pointer;text-decoration:none;color:#111;display:inline-block;}
.msg{margin-bottom:12px;padding:10px 12px;border-radius:10px;border:1px solid #eee;}
.msg.ok{border-color:#cfe8cf;}
.msg.err{border-color:#f2c5c5;}
.top{display:flex;flex-direction:row-reverse;}
.btns{display:flex;flex-direction:row;position:fixed;margin:1rem;z-index:10;}
img{margin:auto;}
</style>
</head>
<body>

<div class="top">
<div class="btns">
<div class="top_btn"><a href="home.php"><img src="heroicons/src/24/outline/home.svg"></a></div>
<div class="top_btn"><a href="notifications.php"><img src="heroicons/src/24/outline/bell.svg"></a></div>
<form method="post" action="logout.php" style="margin:0;">
<button class="top_btn" type="submit"><img src="heroicons/src/24/outline/arrow-uturn-right.svg"></button>
</form>
</div>
</div>

<header>
<h1 style="text-align:center;">Settings</h1>
</header>

<div class="wrap">

<?php if ($ok !== ""): ?>
<div class="msg ok"><?= h($ok) ?></div>
<?php endif; ?>
<?php if ($err !== ""): ?>
<div class="msg err"><?= h($err) ?></div>
<?php endif; ?>

<form method="post" action="process_settings.php">

<div class="card">
<h2 style="margin:0;">Core Financial</h2>
<div class="muted">These affect budgeting behavior.</div>

<div class="grid">

<div>
<label>Currency</label>
<select name="currency" required>
<?php foreach ($currencyOptions as $c): ?>
<option value="<?= h($c) ?>" <?= $currency === $c ? "selected" : "" ?>><?= h($c) ?></option>
<?php endforeach; ?>
</select>
</div>

<div>
<label>Expense Policy</label>
<select name="expense_policy">
<option value="block" <?= $expensePolicy==="block"?"selected":"" ?>>Block over budget</option>
<option value="warn" <?= $expensePolicy==="warn"?"selected":"" ?>>Warn only</option>
<option value="allow" <?= $expensePolicy==="allow"?"selected":"" ?>>Allow silently</option>
</select>
</div>

<div>
<label>Auto Copy Budget</label>
<select name="auto_copy_budget">
<option value="off" <?= $autoCopy==="off"?"selected":"" ?>>Off</option>
<option value="full_copy" <?= $autoCopy==="full_copy"?"selected":"" ?>>Full copy previous month</option>
<option value="income_only" <?= $autoCopy==="income_only"?"selected":"" ?>>Copy income only</option>
</select>
</div>

</div>
</div>

<div class="card">
<h2 style="margin:0;">Reporting Defaults</h2>

<div class="grid">

<div>
<label>Default Preset</label>
<select name="default_report_preset">
<option value="this_month" <?= $defaultPreset==="this_month"?"selected":"" ?>>This month</option>
<option value="last_month" <?= $defaultPreset==="last_month"?"selected":"" ?>>Last month</option>
<option value="last_3_months" <?= $defaultPreset==="last_3_months"?"selected":"" ?>>Last 3 months</option>
</select>
</div>

<div>
<label>Default Main Filter</label>
<select name="default_report_main">
<option value="all" <?= $defaultMain==="all"?"selected":"" ?>>All</option>
<option value="income" <?= $defaultMain==="income"?"selected":"" ?>>Income</option>
<option value="expense" <?= $defaultMain==="expense"?"selected":"" ?>>Expenses</option>
<option value="saving" <?= $defaultMain==="saving"?"selected":"" ?>>Savings</option>
</select>
</div>

</div>
</div>

<!--<div class="card">
<h2 style="margin:0;">Data</h2>
<label>
<input type="checkbox" name="allow_export" value="1" <?= $allowExport ? "checked" : "" ?>>
Allow data export
</label>
</div>
-->
<div class="actions">
<button class="btn" type="submit">Save</button>
<a class="btn" href="home.php">Back</a>
</div>

</form>
</div>
</body>
</html>