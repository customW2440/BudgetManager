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

/* --------- Collect & Normalize --------- */
$currency = strtoupper(trim((string)($_POST["currency"] ?? "TZS")));
$expensePolicy = strtolower(trim((string)($_POST["expense_policy"] ?? "block")));
$autoCopy = strtolower(trim((string)($_POST["auto_copy_budget"] ?? "off")));
$defaultPreset = strtolower(trim((string)($_POST["default_report_preset"] ?? "this_month")));
$defaultMain = strtolower(trim((string)($_POST["default_report_main"] ?? "all")));

/* --------- Allowed Values --------- */
$allowedCurrency = ["TZS","USD","EUR","KES","UGX"];
$allowedExpensePolicy = ["block","warn","allow"];
$allowedAutoCopy = ["off","full_copy","income_only"];
$allowedPreset = ["this_month","last_month","last_3_months"];
$allowedMain = ["all","income","expense","saving"];

/* --------- Validate --------- */
if (!in_array($currency, $allowedCurrency, true)) {
    $currency = "TZS";
}

if (!in_array($expensePolicy, $allowedExpensePolicy, true)) {
    $expensePolicy = "block";
}

if (!in_array($autoCopy, $allowedAutoCopy, true)) {
    $autoCopy = "off";
}

if (!in_array($defaultPreset, $allowedPreset, true)) {
    $defaultPreset = "this_month";
}

if (!in_array($defaultMain, $allowedMain, true)) {
    $defaultMain = "all";
}

/*
Requires user_settings.user_id to be PRIMARY KEY or UNIQUE
*/
$stmt = $pdo->prepare("
    INSERT INTO user_settings
        (user_id, currency, expense_policy, auto_copy_budget, default_report_preset, default_report_main)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        currency = VALUES(currency),
        expense_policy = VALUES(expense_policy),
        auto_copy_budget = VALUES(auto_copy_budget),
        default_report_preset = VALUES(default_report_preset),
        default_report_main = VALUES(default_report_main)
");

$stmt->execute([
    $userId,
    $currency,
    $expensePolicy,
    $autoCopy,
    $defaultPreset,
    $defaultMain
]);

header("Location: settings.php?ok=" . urlencode("Settings saved."));
exit;