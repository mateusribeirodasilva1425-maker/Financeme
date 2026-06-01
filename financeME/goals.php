<?php require __DIR__ . '/auth.php'; include __DIR__ . '/header.php'; ?>
<h1>Metas do mês</h1>
<?php
$db=db(); $uid=$_SESSION['user_id'];
$month = $_GET['month'] ?? date('Y-m');
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $st=$db->prepare("SELECT id FROM goals WHERE user_id=? AND month=?"); $st->execute([$uid,$month]);
  if ($id=$st->fetchColumn()){
    $db->prepare("UPDATE goals SET goal_income=?, goal_expense=? WHERE id=?")->execute([$_POST['goal_income'],$_POST['goal_expense'],$id]);
  } else {
    $db->prepare("INSERT INTO goals (user_id,month,goal_income,goal_expense) VALUES (?,?,?,?)")->execute([$uid,$month,$_POST['goal_income'],$_POST['goal_expense']]);
  }
}
$g=$db->prepare("SELECT * FROM goals WHERE user_id=? AND month=?"); $g->execute([$uid,$month]); $goal=$g->fetch(PDO::FETCH_ASSOC);
$rec=(float)($db->query("SELECT SUM(amount) FROM transactions WHERE user_id=$uid AND type='receita' AND strftime('%Y-%m',event_date)='$month'")->fetchColumn() ?: 0);
$des=(float)($db->query("SELECT SUM(amount) FROM transactions WHERE user_id=$uid AND type='despesa' AND strftime('%Y-%m',event_date)='$month'")->fetchColumn() ?: 0);
$gi=$goal['goal_income']??0; $ge=$goal['goal_expense']??0;
?>
<div class="card">
  <form method="get" class="no-print">
    <label>Mês <input name="month" value="<?= htmlspecialchars($month) ?>" placeholder="YYYY-MM"></label>
    <button class="btn">Carregar</button>
  </form>
</div>
<div class="grid-2">
  <div class="card">
    <h3>Definir metas (<?= htmlspecialchars($month) ?>)</h3>
    <form method="post">
      <label>Meta de Receita (R$) <input type="number" step="0.01" name="goal_income" value="<?= $gi ?>"></label>
      <label>Meta de Despesa (R$) <input type="number" step="0.01" name="goal_expense" value="<?= $ge ?>"></label>
      <button class="btn">Salvar metas</button>
    </form>
  </div>
  <div class="card">
    <h3>Acompanhamento</h3>
    <p>Receitas: R$ <?= number_format($rec,2,',','.') ?> / Meta: R$ <?= number_format($gi,2,',','.') ?></p>
    <p>Despesas: R$ <?= number_format($des,2,',','.') ?> / Meta: R$ <?= number_format($ge,2,',','.') ?></p>
    <progress value="<?= $gi?($rec/$gi*100):0 ?>" max="100" style="width:100%"></progress>
    <progress value="<?= $ge?($des/$ge*100):0 ?>" max="100" style="width:100%"></progress>
  </div>
</div>


<?php include __DIR__ . '/footer.php'; ?>