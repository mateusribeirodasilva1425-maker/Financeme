<?php
session_start();
require_once __DIR__ . '/database.php';
$msg='';
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $db=db();
  $st=$db->prepare("SELECT rc.*, u.username FROM reset_codes rc JOIN users u ON u.id=rc.user_id WHERE rc.code=? AND rc.used=0 ORDER BY rc.id DESC LIMIT 1");
  $st->execute([trim($_POST['code'])]);
  if ($rc=$st->fetch(PDO::FETCH_ASSOC)){
    if (new DateTime() <= new DateTime($rc['expires_at'])){
      $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([trim($_POST['newpass']), $rc['user_id']]);
      $db->prepare("UPDATE reset_codes SET used=1 WHERE id=?")->execute([$rc['id']]);
      $msg="Senha alterada para o usuário {$rc['username']}. <a href='index.php'>Entrar</a>";
    } else { $msg='Código expirado.'; }
  } else { $msg='Código inválido.'; }
}
?>
<?php include __DIR__ . '/header.php'; ?>
<div class="card">
  <h1>Redefinir senha</h1>
  <form method="post">
    <label>Código <input name="code" required></label>
    <label>Nova senha <input type="password" name="newpass" required></label>
    <button class="btn" type="submit">Salvar</button>
  </form>
  <?php if($msg): ?><p><?= $msg ?></p><?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>