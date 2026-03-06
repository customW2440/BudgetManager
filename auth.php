<?php
declare(strict_types=1);
session_start();

if (isset($_SESSION["user"])) {
    header("Location: home.php");
    exit;
}

$mode = ($_GET["mode"] ?? "login") === "register" ? "register" : "login";
$err  = (string)($_GET["err"] ?? "");
$ok   = (string)($_GET["ok"] ?? "");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Auth - Budget Manager</title>
    <link rel="stylesheet" href="css/home.css" />
    <style>
      .hint { font-size: 14px; opacity: 0.8; }
      .msg { font-size: 14px; margin: 8px 0; }
      .msg.err { color: #c0392b; }
      .msg.ok  { color: #2e7d32; }
      a { color: #667eea; text-decoration: none; }
      a:hover { text-decoration: underline; }
      .switch-row { margin-top: 6px; }
      .auth h2 { margin-bottom: 4px; }
    </style>
</head>
<body>

<div class="sleep">
  <div class="auth">

    <h2>Budget Manager</h2>
    <p class="hint" id="subtitle"><?= $mode === "register" ? "Create an account" : "Sign in to continue" ?></p>

    <?php if ($err !== ""): ?>
      <div class="msg err"><?= htmlspecialchars($err, ENT_QUOTES, "UTF-8") ?></div>
    <?php endif; ?>

    <?php if ($ok !== ""): ?>
      <div class="msg ok"><?= htmlspecialchars($ok, ENT_QUOTES, "UTF-8") ?></div>
    <?php endif; ?>

    <!-- LOGIN -->
    <form id="loginForm" method="post" action="process_auth.php" class="<?= $mode === "login" ? "active" : "inactive" ?>">
      <input type="hidden" name="auth_action" value="login" />
      <input type="text" name="username" class="inp" placeholder="Username" required />
      <input type="password" name="password" class="inp" placeholder="Password" required />
      <input type="submit" value="Login" />
      <p class="switch-row">No account? <a href="#" id="toRegister">Create one</a></p>
    </form>

    <!-- REGISTER -->
    <form id="registerForm" method="post" action="process_auth.php" class="<?= $mode === "register" ? "active" : "inactive" ?>">
      <input type="hidden" name="auth_action" value="register" />
      <input type="text" name="username" class="inp" placeholder="Username" required />
      <input type="password" name="password" class="inp" placeholder="Password (min 6 chars)" required />
      <input type="password" name="confirm_password" class="inp" placeholder="Confirm Password" required />
      <input type="submit" value="Register" />
      <p class="switch-row">Already have an account? <a href="#" id="toLogin">Login</a></p>
    </form>

  </div>
</div>

<script>
  const loginForm = document.getElementById("loginForm");
  const registerForm = document.getElementById("registerForm");
  const subtitle = document.getElementById("subtitle");

  function showLogin() {
    loginForm.classList.remove("inactive");
    registerForm.classList.add("inactive");
    subtitle.textContent = "Sign in to continue";
    history.replaceState({}, "", "auth.php?mode=login");
  }

  function showRegister() {
    registerForm.classList.remove("inactive");
    loginForm.classList.add("inactive");
    subtitle.textContent = "Create an account";
    history.replaceState({}, "", "auth.php?mode=register");
  }

  document.getElementById("toRegister")?.addEventListener("click", (e) => { e.preventDefault(); showRegister(); });
  document.getElementById("toLogin")?.addEventListener("click", (e) => { e.preventDefault(); showLogin(); });
</script>

</body>
</html>