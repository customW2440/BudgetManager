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
$month = (string)($_POST["month"] ?? date("Y-m"));

if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date("Y-m");
}

if ($id <= 0) {
    header("Location: history.php?month=" . urlencode($month));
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

/* ---- Fetch entry before deleting ---- */
$stmt = $pdo->prepare("
    SELECT e.amount, e.entry_date, b.name, b.type
    FROM entries e
    JOIN budget_items b ON b.id = e.budget_item_id
    WHERE e.id = ? AND e.user_id = ?
    LIMIT 1
");
$stmt->execute([$id, $userId]);
$entry = $stmt->fetch();

if (!$entry) {
    header("Location: history.php?month=" . urlencode($month));
    exit;
}

/* ---- Delete ---- */
$stmt = $pdo->prepare("
    DELETE FROM entries
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$id, $userId]);

/* ---- Insert Notification ---- */
$title = "Entry Deleted";

$message = sprintf(
    "%s entry for '%s' deleted: %s %s (Date: %s)",
    ucfirst((string)$entry["type"]),
    $entry["name"],
    $currency,
    number_format((float)$entry["amount"], 2),
    $entry["entry_date"]
);

$stmt = $pdo->prepare("
    INSERT INTO notifications (user_id, title, message)
    VALUES (?, ?, ?)
");
$stmt->execute([$userId, $title, $message]);

header("Location: history.php?month=" . urlencode($month));
exit;