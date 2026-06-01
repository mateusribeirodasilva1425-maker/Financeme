<?php
session_start();
require_once __DIR__ . '/database.php';
$info='';
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $db=db();
  $st=$db->prepare("SELECT * FROM users WHERE username=?");
  $st->execute([trim($_POST['username'])]);
  if ($u=$st->fetch(PDO::FETCH_ASSOC)){
    $code=strtoupper(bin2hex(random_bytes(3)));
    $exp=(new DateTime('+30 minutes'))->format('Y-m-d H:i:s');
    $db->prepare("INSERT INTO reset_codes (user_id,code,expires_at) VALUES (?,?,?)")->execute([$u['id'],$code,$exp]);
    // tentativa de envio por e-mail (requer mail() configurado no servidor)
    $to = trim($_POST['email']) ?: ($u['email'] ?? '');
    $subject = "Código de redefinição - FinanceME Pro";
    $msg = "Olá {$u['username']}, seu código é: {$code}. Válido até {$exp}.";
    $headers = "From: noreply@localhost";
    if ($to) { @mail($to,$subject,$msg,$headers); }
    $info = "Código gerado. Verifique seu e-mail (se configurado) ou use o código: <b>{$code}</b>";
  } else { $info='Usuário não encontrado.'; }
}
?>
<?php include __DIR__ . '/header.php'; ?>
<div class="card">
  <h1>Esqueci minha senha</h1>
  <form method="post">
    <label>Usuário <input name="username" required></label>
    <label>E-mail (opcional) <input type="email" name="email" placeholder="seu@email.com"></label>
    <button class="btn" type="submit">Gerar código</button>
  </form>
  <?php if(!empty($info)): ?><p><?= $info ?></p><?php endif; ?>
  <p><a class="btn secondary" href="reset.php">Já tenho o código</a></p>
</div>
<?php include __DIR__ . '/footer.php'; ?>