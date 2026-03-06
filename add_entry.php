<?php
declare(strict_types=1);
session_start();
require __DIR__ . "/config.php";

if (empty($_SESSION["user"]["id"])) {
    header("Location: auth.php");
    exit;
}

$userId = (int)$_SESSION["user"]["id"];

$budgetItemIdRaw = $_POST["budget_item_id"] ?? "";
$entryDate = (string)($_POST["entry_date"] ?? "");
$amount = (float)($_POST["amount"] ?? 0);
$note = trim((string)($_POST["note"] ?? ""));
$newIncomeName = trim((string)($_POST["new_income_name"] ?? ""));

if ($amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
    header("Location: history.php");
    exit;
}

$pdo = db();

/* ===============================
   LOAD USER EXPENSE POLICY
================================ */
$stmt = $pdo->prepare("
    SELECT expense_policy
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$settings = $stmt->fetch() ?: [];
$expensePolicy = $settings["expense_policy"] ?? "block";

/* 🔥 Determine month */
$entryMonth = substr($entryDate, 0, 7);

/* =====================================================
   🆕 CREATE NEW INCOME CATEGORY FROM HISTORY
===================================================== */
if ($budgetItemIdRaw === "new_income") {

    if ($newIncomeName === "") {
        $_SESSION["flash_warning"] = "Please provide a name for the new income category.";
        header("Location: history.php?month=" . urlencode($entryMonth));
        exit;
    }

    $baseName = $newIncomeName;

} else {

    $budgetItemId = (int)$budgetItemIdRaw;

    if ($budgetItemId <= 0) {
        header("Location: history.php");
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT type, name, month
        FROM budget_items
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$budgetItemId, $userId]);
    $budgetItem = $stmt->fetch();

    if (!$budgetItem) {
        header("Location: history.php");
        exit;
    }

    if ($budgetItem["month"] !== $entryMonth) {
        $_SESSION["flash_warning"] = "Selected budget item does not belong to this month.";
        header("Location: history.php?month=" . urlencode($entryMonth));
        exit;
    }

    $baseName = $budgetItem["name"];
}

/* =====================================================
   💰 INCOME (UNCHANGED)
===================================================== */
if (($budgetItem["type"] ?? "income") === "income" || $budgetItemIdRaw === "new_income") {

    $baseName = str_replace(" (Unplanned)", "", $baseName);
    $unplannedName = $baseName . " (Unplanned)";

    $stmt = $pdo->prepare("
        SELECT id
        FROM budget_items
        WHERE user_id = ?
        AND type = 'income'
        AND name = ?
        AND month = ?
        LIMIT 1
    ");
    $stmt->execute([$userId, $unplannedName, $entryMonth]);
    $unplanned = $stmt->fetch();

    if (!$unplanned) {
        $stmt = $pdo->prepare("
            INSERT INTO budget_items (user_id, type, name, planned_amount, month)
            VALUES (?, 'income', ?, 0, ?)
        ");
        $stmt->execute([$userId, $unplannedName, $entryMonth]);
        $unplannedId = (int)$pdo->lastInsertId();
    } else {
        $unplannedId = (int)$unplanned["id"];
    }

    $stmt = $pdo->prepare("
        INSERT INTO entries (user_id, budget_item_id, entry_date, amount, note)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $unplannedId, $entryDate, $amount, $note ?: null]);

    $stmt = $pdo->prepare("
        UPDATE budget_items
        SET planned_amount = planned_amount + ?
        WHERE id = ?
    ");
    $stmt->execute([$amount, $unplannedId]);

    header("Location: history.php?month=" . urlencode($entryMonth));
    exit;
}

/* =====================================================
   EXPENSE & SAVING (WITH POLICY)
===================================================== */

$budgetItemId = (int)$budgetItemIdRaw;

$stmt = $pdo->prepare("
    SELECT type, name, planned_amount, month
    FROM budget_items
    WHERE id = ? AND user_id = ?
    LIMIT 1
");
$stmt->execute([$budgetItemId, $userId]);
$budgetItem = $stmt->fetch();

if (!$budgetItem || $budgetItem["month"] !== $entryMonth) {
    $_SESSION["flash_warning"] = "Invalid budget item for this month.";
    header("Location: history.php?month=" . urlencode($entryMonth));
    exit;
}

$planned = (float)$budgetItem["planned_amount"];

$monthStart = $entryMonth . "-01";
$monthEnd = date('Y-m-t', strtotime($monthStart));

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM entries
    WHERE user_id = ?
    AND budget_item_id = ?
    AND entry_date BETWEEN ? AND ?
");
$stmt->execute([$userId, $budgetItemId, $monthStart, $monthEnd]);
$currentTotal = (float)$stmt->fetchColumn();

$newTotal = $currentTotal + $amount;
$exceeds = $newTotal > $planned;

/* ===============================
   APPLY EXPENSE POLICY
================================ */

if ($exceeds) {

    if ($expensePolicy === "block") {
        $_SESSION["flash_warning"] = sprintf(
            "Blocked. '%s' exceeds monthly budget.",
            $budgetItem["name"]
        );
        header("Location: history.php?month=" . urlencode($entryMonth));
        exit;
    }

    if ($expensePolicy === "warn") {
        $_SESSION["flash_warning"] = sprintf(
            "Warning: '%s' exceeded monthly budget.",
            $budgetItem["name"]
        );
        // Continue and insert
    }

    // if "allow" → do nothing, continue silently
}

/* Insert entry */
$stmt = $pdo->prepare("
    INSERT INTO entries (user_id, budget_item_id, entry_date, amount, note)
    VALUES (?, ?, ?, ?, ?)
");
$stmt->execute([$userId, $budgetItemId, $entryDate, $amount, $note ?: null]);

header("Location: history.php?month=" . urlencode($entryMonth));
exit;