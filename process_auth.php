<?php
declare(strict_types=1);

session_start();
require __DIR__ . "/config.php";

function redirect_auth(string $mode, string $key, string $msg): void {
    $mode = ($mode === "register") ? "register" : "login";
    header("Location: auth.php?mode=" . urlencode($mode) . "&" . urlencode($key) . "=" . urlencode($msg));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: auth.php");
    exit;
}

$action = (string)($_POST["auth_action"] ?? "");
if ($action !== "register" && $action !== "login") {
    // default to login if missing/invalid
    $action = "login";
}

$username = trim((string)($_POST["username"] ?? ""));
$password = (string)($_POST["password"] ?? "");

if ($username === "" || $password === "") {
    redirect_auth($action, "err", "Please fill in all fields.");
}

if (strlen($username) < 3 || strlen($username) > 50) {
    redirect_auth($action, "err", "Username must be 3–50 characters.");
}

if ($action === "register") {
    $confirm = (string)($_POST["confirm_password"] ?? "");

    if (strlen($password) < 6) {
        redirect_auth("register", "err", "Password must be at least 6 characters.");
    }
    if ($confirm === "" || $confirm !== $password) {
        redirect_auth("register", "err", "Passwords do not match.");
    }
}

try {
    $pdo = db();

    if ($action === "register") {
        // check if username exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            redirect_auth("register", "err", "Username already taken.");
        }

        // insert new user (is_active defaults to 1)
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?, ?)");
        $stmt->execute([$username, $hash]);

        // auto-login
        $userId = (int)$pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION["user"] = [
            "id" => $userId,
            "username" => $username,
        ];

        header("Location: home.php");
        exit;
    }

    // LOGIN
    $stmt = $pdo->prepare("SELECT id, username, password_hash, is_active FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user["password_hash"])) {
        redirect_auth("login", "err", "Invalid username or password.");
    }

    if ((int)$user["is_active"] !== 1) {
        redirect_auth("login", "err", "This account is disabled.");
    }

    session_regenerate_id(true);
    $_SESSION["user"] = [
        "id" => (int)$user["id"],
        "username" => (string)$user["username"],
    ];

    header("Location: home.php");
    exit;

} catch (Throwable $e) {
    // For debugging you can temporarily use: $e->getMessage()
    redirect_auth($action, "err", "Server error. Try again.");
}