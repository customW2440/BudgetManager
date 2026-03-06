<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/config.php";

if (empty($_SESSION["user"]["id"])) {
    header("Location: auth.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];
$itemId = (int)($_POST["id"] ?? 0);

if ($itemId <= 0) {
    header("Location: budgeting.php");
    exit;
}

$pdo = db();

/* ---- Load currency ---- */
$stmt = $pdo->prepare("
    SELECT currency
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$setRow = $stmt->fetch() ?: [];
$currency = strtoupper((string)($setRow["currency"] ?? "TZS"));

/* =====================================================
   🔎 Fetch budget item INCLUDING month
===================================================== */
$stmt = $pdo->prepare("
    SELECT type, name, planned_amount, month
    FROM budget_items
    WHERE id = ? AND user_id = ?
    LIMIT 1
");
$stmt->execute([$itemId, $userId]);
$item = $stmt->fetch();

if (!$item) {
    header("Location: budgeting.php");
    exit;
}

$type = (string)$item["type"];
$name = (string)$item["name"];
$amount = (float)$item["planned_amount"];
$month = (string)$item["month"];

/* =====================================================
   ❌ Delete budget item (only this exact month item)
===================================================== */
$stmt = $pdo->prepare("
    DELETE FROM budget_items
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$itemId, $userId]);

/* ---- Insert notification ---- */
$title = "Budget Deleted";

$message = sprintf(
    "%s budget for '%s' (%s) deleted: %s %s",
    ucfirst($type),
    $name,
    $month,
    $currency,
    number_format($amount, 2)
);

$stmt = $pdo->prepare("
    INSERT INTO notifications (user_id, title, message)
    VALUES (?, ?, ?)
");
$stmt->execute([$userId, $title, $message]);

header("Location: budgeting.php");
exit;