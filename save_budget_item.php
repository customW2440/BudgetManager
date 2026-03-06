<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/config.php";

if (empty($_SESSION["user"]["id"])) {
    header("Location: auth.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];
$month = date("Y-m"); // 🔥 CURRENT MONTH

$type = $_POST["type"] ?? "";
$name = trim($_POST["name"] ?? "");
$amount = (float)($_POST["amount"] ?? 0);

if (!in_array($type, ["income","expense","saving"], true) || $name === "" || $amount < 0) {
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
   🔒 Enforce Income Constraint (monthly only)
===================================================== */
if ($type === "expense" || $type === "saving") {

    // Total planned income (THIS MONTH ONLY)
    $stmtIncome = $pdo->prepare("
        SELECT COALESCE(SUM(planned_amount),0)
        FROM budget_items
        WHERE user_id = ?
        AND type = 'income'
        AND month = ?
    ");
    $stmtIncome->execute([$userId, $month]);
    $totalIncome = (float)$stmtIncome->fetchColumn();

    // Total planned expense + saving (THIS MONTH ONLY)
    $stmtOut = $pdo->prepare("
        SELECT COALESCE(SUM(planned_amount),0)
        FROM budget_items
        WHERE user_id = ?
        AND type IN ('expense','saving')
        AND month = ?
    ");
    $stmtOut->execute([$userId, $month]);
    $totalOut = (float)$stmtOut->fetchColumn();

    $remaining = $totalIncome - $totalOut;

    if ($amount > $remaining) {

        $message = sprintf(
            "Cannot plan %s '%s' for %s %s. Remaining available income for %s is %s %s.",
            ucfirst($type),
            $name,
            $currency,
            number_format($amount, 2),
            $month,
            $currency,
            number_format(max($remaining, 0), 2)
        );

        header("Location: budgeting.php?err=" . urlencode($message));
        exit;
    }
}

/* =====================================================
   💾 Insert budget item (WITH MONTH)
===================================================== */
$stmt = $pdo->prepare("
    INSERT INTO budget_items (user_id, type, name, planned_amount, month)
    VALUES (?, ?, ?, ?, ?)
");
$stmt->execute([$userId, $type, $name, $amount, $month]);

/* ---- Insert notification ---- */
$title = "Budget Planned";

$message = sprintf(
    "%s budget planned for '%s' (%s): %s %s",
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