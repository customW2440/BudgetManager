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

$action = $_POST["action"] ?? "";
$currentPassword = (string)($_POST["current_password"] ?? "");

/* Load current user */
$stmt = $pdo->prepare("
    SELECT username, password
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header("Location: auth.php");
    exit;
}

$hashedPassword = $user["password"];

/* Verify current password */
if (!password_verify($currentPassword, $hashedPassword)) {
    header("Location: profile.php?err=" . urlencode("Incorrect current password."));
    exit;
}

/* ===============================
   CHANGE USERNAME
================================ */
if ($action === "username") {

    $newUsername = trim((string)($_POST["new_username"] ?? ""));

    if ($newUsername === "") {
        header("Location: profile.php?err=" . urlencode("Username cannot be empty."));
        exit;
    }

    // Check if username already exists
    $stmt = $pdo->prepare("
        SELECT id FROM users WHERE username = ? LIMIT 1
    ");
    $stmt->execute([$newUsername]);
    $exists = $stmt->fetch();

    if ($exists && (int)$exists["id"] !== $userId) {
        header("Location: profile.php?err=" . urlencode("Username already taken."));
        exit;
    }

    $stmt = $pdo->prepare("
        UPDATE users SET username = ? WHERE id = ?
    ");
    $stmt->execute([$newUsername, $userId]);

    // Update session username
    $_SESSION["user"]["username"] = $newUsername;

    header("Location: profile.php?ok=" . urlencode("Username updated."));
    exit;
}

/* ===============================
   CHANGE PASSWORD
================================ */
if ($action === "password") {

    $newPassword = (string)($_POST["new_password"] ?? "");
    $confirmPassword = (string)($_POST["confirm_password"] ?? "");

    if ($newPassword === "" || strlen($newPassword) < 6) {
        header("Location: profile.php?err=" . urlencode("Password must be at least 6 characters."));
        exit;
    }

    if ($newPassword !== $confirmPassword) {
        header("Location: profile.php?err=" . urlencode("Passwords do not match."));
        exit;
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        UPDATE users SET password = ? WHERE id = ?
    ");
    $stmt->execute([$newHash, $userId]);

    header("Location: profile.php?ok=" . urlencode("Password updated successfully."));
    exit;
}

/* Invalid action */
header("Location: profile.php");
exit;