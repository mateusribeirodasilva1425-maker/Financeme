<?php
session_start();
require_once __DIR__ . '/database.php';
if (!file_exists(__DIR__ . '/finance.db')) { require __DIR__ . '/init_db.php'; }
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $db=db();
  $st=$db->prepare("SELECT * FROM users WHERE username=? AND password=?");
  $st->execute([trim($_POST['username']??''), trim($_POST['password']??'')]);
  if ($u=$st->fetch(PDO::FETCH_ASSOC)){
    $_SESSION['user_id']=$u['id']; $_SESSION['username']=$u['username'];
    header('Location: home.php'); exit;
  } else { $error='Usuário ou senha inválidos.'; }
}
?>
<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login</title><link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="../assets/css/theme.vivid.css">
</head>
<body class="login-page"><header class="navbar"><strong></strong>
  <div class="login-box card">
    <img src="logo.png" alt="FinanceME Logo" class="logo-login">
    <h2>FinanceME</h2>
    <p class="muted">Entre com seu usuário</p>
    <form method="post">
      <input name="username" id="login_username" placeholder="Usuário" required autofocus>
    <script>document.addEventListener('DOMContentLoaded', () => { setTimeout(() => document.getElementById('login_username').focus(), 100); });</script>
      <input type="password" name="password" placeholder="Senha" required>
      <button type="submit">Entrar</button>
    </form>
    <?php if($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <div class="muted small">Padrão: admin / 12345</div>
    <p><a class="btn secondary" href="forgot.php">Esqueci minha senha</a></p>
  </div>

<script src="../assets/js/dashboard.enhanced.js"></script>
</body></html>