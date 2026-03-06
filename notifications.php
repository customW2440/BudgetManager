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

/* ---- Load Currency ---- */
$stmt = $pdo->prepare("
    SELECT currency
    FROM user_settings
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$setRow = $stmt->fetch() ?: [];
$currency = strtoupper((string)($setRow["currency"] ?? "TZS"));

/* ---- Filter ---- */
$filter = (string)($_GET["filter"] ?? "all");
$allowed = ["all","unread","read"];
if (!in_array($filter, $allowed, true)) {
    $filter = "all";
}

/* ---- Mark as Read ---- */
if (isset($_GET["read"])) {
    $nid = (int)$_GET["read"];
    $stmt = $pdo->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([$nid, $userId]);
    header("Location: notifications.php?filter=".$filter);
    exit;
}

/* ---- Build Query ---- */
$where = "WHERE user_id = ?";
$params = [$userId];

if ($filter === "unread") {
    $where .= " AND is_read = 0";
}
if ($filter === "read") {
    $where .= " AND is_read = 1";
}

$stmt = $pdo->prepare("
    SELECT id, title, message, is_read, created_at
    FROM notifications
    $where
    ORDER BY created_at DESC
    LIMIT 200
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

/* ---- Unread Count ---- */
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM notifications
    WHERE user_id = ? AND is_read = 0
");
$stmt->execute([$userId]);
$unreadCount = (int)$stmt->fetchColumn();
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Notifications</title>
<link rel="stylesheet" href="css/home.css">
<style>
.wrap { max-width:900px;margin:2rem auto;background:#fff;padding:1.5rem;border-radius:16px;box-shadow:0 6px 18px rgba(0,0,0,.06);}
.header-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:10px;}
.badge{background:#111;color:#fff;padding:4px 10px;border-radius:999px;font-size:12px;}
button{padding:6px 12px;border-radius:10px;border:1px solid #ccc;background:#fff;cursor:pointer;}
button.active{background:#111;color:#fff;}
.notification{border:1px solid #eee;border-radius:14px;padding:12px;margin-bottom:10px;background:#fff;box-shadow:0 4px 12px rgba(0,0,0,.04);}
.notification.unread{border-left:4px solid #111;background:#f9fafb;}
.meta{font-size:12px;opacity:.6;margin-top:6px;}

.top{
    display: flex;
    flex-direction: row-reverse;
}

.btns{
    display: flex;
    flex-direction: row;
    position: fixed;
    margin:1rem;
    z-index: 10;
}

img{
    margin:auto;
}

</style>
</head>
<body>

<div class="top">
            <div class="btns">
                <div class="top_btn" id="home" title="home">
                    <a href="home.php"><img src="heroicons/src/24/outline/home.svg" alt="Settings"></a>
                </div>
                <div class="top_btn" id="profile" title="Profile">
                    <img src="heroicons/src/24/outline/user.svg" alt="Profile">
                </div>
                <div class="top_btn" id="notificationss" title="notifications">
                    <a href="notifications.php"><img src="heroicons/src/24/outline/bell.svg" alt="notifications"></a>
                </div>
                <div class="top_btn" id="settings" title="Settings">
                    <a href="settings.php"><img src="heroicons/src/24/outline/cog-6-tooth.svg" alt="Settings"></a>
                </div>

                <!-- Logout should be POST -->
                <form method="post" action="logout.php" style="margin:0;">
                    <button class="top_btn" id="logout" type="submit" title="Logout">
                        <img src="heroicons/src/24/outline/arrow-uturn-right.svg" alt="Logout">
                    </button>
                </form>
            </div>
</div>
<header>
<h1 style="text-align:center;">Notifications</h1>
</header>

<div class="wrap">

<div class="header-row">
<div>Unread: <span class="badge"><?= $unreadCount ?></span></div>
<div>
<a href="?filter=all"><button class="<?= $filter==="all"?"active":"" ?>">All</button></a>
<a href="?filter=unread"><button class="<?= $filter==="unread"?"active":"" ?>">Unread</button></a>
<a href="?filter=read"><button class="<?= $filter==="read"?"active":"" ?>">Read</button></a>
</div>
</div>

<?php if (empty($rows)): ?>
<div style="text-align:center;padding:20px;opacity:.6;">No notifications found.</div>
<?php else: ?>
<?php foreach ($rows as $n): ?>
<div class="notification <?= $n["is_read"] ? "" : "unread" ?>">
<h4><?= h($n["title"]) ?></h4>
<div><?= h($n["message"]) ?></div>
<div class="meta"><?= h($n["created_at"]) ?></div>
<?php if (!$n["is_read"]): ?>
<div style="margin-top:8px;">
<a href="?read=<?= (int)$n["id"] ?>&filter=<?= h($filter) ?>">
<button>Mark as Read</button>
</a>
</div>
<?php endif; ?>
</div>
<?php endforeach; ?>
<?php endif; ?>

</div>
</body>
</html>