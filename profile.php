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

/* Load user info */
$stmt = $pdo->prepare("
    SELECT username, created_at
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

$username = (string)$user["username"];
$createdAt = (string)($user["created_at"] ?? "N/A");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile</title>
<link rel="stylesheet" href="css/home.css">

<style>
.wrap{max-width:900px;margin:2rem auto;background:#fff;border-radius:16px;padding:1.5rem;box-shadow:0 6px 18px rgba(0,0,0,0.06);}
.card{border:1px solid #eee;border-radius:14px;padding:14px;margin-bottom:18px;}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;}
label{display:block;margin-bottom:6px;font-size:14px;}
input{width:100%;padding:10px;border-radius:8px;border:1px solid #ddd;}
.actions{margin-top:12px;}
.btn{padding:10px 16px;border-radius:10px;border:1px solid #ccc;background:#fff;cursor:pointer;}
.msg{margin-bottom:12px;padding:10px;border-radius:10px;border:1px solid #eee;}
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
<div class="top_btn"><a href="settings.php"><img src="heroicons/src/24/outline/cog-6-tooth.svg"></a></div>
<form method="post" action="logout.php" style="margin:0;">
<button class="top_btn" type="submit"><img src="heroicons/src/24/outline/arrow-uturn-right.svg"></button>
</form>
</div>
</div>

<header>
<h1 style="text-align:center;">Profile</h1>
</header>

<div class="wrap">

<?php if ($ok): ?>
<div class="msg ok"><?= h($ok) ?></div>
<?php endif; ?>

<?php if ($err): ?>
<div class="msg err"><?= h($err) ?></div>
<?php endif; ?>

<!-- PERSONAL INFO -->
<div class="card">
<h2>Personal Information</h2>
<p><strong>Username:</strong> <?= h($username) ?></p>
<p><strong>User Since:</strong> <?= h($createdAt) ?></p>
</div>

<!-- CHANGE USERNAME -->
<div class="card">
<h2>Change Username</h2>
<form method="post" action="process_profile.php">
<div class="grid">
<div>
<label>New Username</label>
<input type="text" name="new_username" required>
</div>
<div>
<label>Current Password</label>
<input type="password" name="current_password" required>
</div>
</div>
<div class="actions">
<button class="btn" type="submit" name="action" value="username">Update Username</button>
</div>
</form>
</div>

<!-- CHANGE PASSWORD -->
<div class="card">
<h2>Change Password</h2>
<form method="post" action="process_profile.php">
<div class="grid">
<div>
<label>Current Password</label>
<input type="password" name="current_password" required>
</div>
<div>
<label>New Password</label>
<input type="password" name="new_password" required>
</div>
<div>
<label>Confirm New Password</label>
<input type="password" name="confirm_password" required>
</div>
</div>
<div class="actions">
<button class="btn" type="submit" name="action" value="password">Update Password</button>
</div>
</form>
</div>

</div>
</body>
</html>