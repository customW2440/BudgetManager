<?php
declare(strict_types=1);

session_start();
require __DIR__ . "/config.php";

if (empty($_SESSION["user"]["id"])) {
    header("Location: auth.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];

$id = (int)($_POST["id"] ?? 0);
$name = trim($_POST["name"] ?? "");
$amount = (float)($_POST["amount"] ?? 0);

if ($id <= 0 || $name === "" || $amount < 0) {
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
   🔎 Fetch old values INCLUDING month
===================================================== */
$stmt = $pdo->prepare("
    SELECT type, name, planned_amount, month
    FROM budget_items
    WHERE id = ? AND user_id = ?
    LIMIT 1
");
$stmt->execute([$id, $userId]);
$old = $stmt->fetch();

if (!$old) {
    header("Location: budgeting.php");
    exit;
}

$type = (string)$old["type"];
$month = (string)$old["month"];

/* =====================================================
   🔒 Enforce Income Constraint (MONTH-SPECIFIC)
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

    // Total planned expense + saving EXCLUDING this item (THIS MONTH ONLY)
    $stmtOut = $pdo->prepare("
        SELECT COALESCE(SUM(planned_amount),0)
        FROM budget_items
        WHERE user_id = ?
        AND type IN ('expense','saving')
        AND month = ?
        AND id != ?
    ");
    $stmtOut->execute([$userId, $month, $id]);
    $totalOut = (float)$stmtOut->fetchColumn();

    $remaining = $totalIncome - $totalOut;

    if ($amount > $remaining) {

        $message = sprintf(
            "Cannot update %s '%s' to %s %s. Remaining available income for %s is %s %s.",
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
   💾 Perform update (Month stays unchanged)
===================================================== */
$stmt = $pdo->prepare("
    UPDATE budget_items
    SET name = ?, planned_amount = ?
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$name, $amount, $id, $userId]);

/* ---- Only notify if something actually changed ---- */
if ($old["name"] !== $name || (float)$old["planned_amount"] !== $amount) {

    $title = "Budget Updated";

    $message = sprintf(
        "%s budget updated for '%s' (%s): %s %s",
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
}

header("Location: budgeting.php");
exit;