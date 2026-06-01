<?php require __DIR__ . '/auth.php'; include __DIR__ . '/header.php'; ?>
<h1>Relatórios</h1>
<div class="card">
  </form>
  <a class="btn" href="export_print.php" target="_blank">Gerar PDF (imprimir)</a>
</div>
<div class="card">
  <h3>Fluxo de Caixa mensal</h3>
  <?php
  $db=db(); $uid=$_SESSION['user_id'];
  $rows=$db->query("SELECT strftime('%Y-%m',event_date) ym, SUM(CASE WHEN type='receita' THEN amount ELSE 0 END) r, SUM(CASE WHEN type='despesa' THEN amount ELSE 0 END) d
                    FROM transactions WHERE user_id=$uid GROUP BY ym ORDER BY ym ASC")->fetchAll(PDO::FETCH_ASSOC);
  ?>
  <table class="table">
    <thead><tr><th>Mês</th><th>Receitas</th><th>Despesas</th><th>Saldo</th></tr></thead><tbody>
    <?php foreach($rows as $r): $saldo=$r['r']-$r['d']; ?>
      <tr><td><?= $r['ym'] ?></td><td>R$ <?= number_format($r['r'],2,',','.') ?></td><td>R$ <?= number_format($r['d'],2,',','.') ?></td><td>R$ <?= number_format($saldo,2,',','.') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<script>
function updateClock() {
    const now = new Date();

    const options = {
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit"
    };

    const formattedTime = now.toLocaleTimeString("pt-BR", options);

    document.getElementById("clock").textContent = "⏰ " + formattedTime;
}

// Atualiza a cada segundo
setInterval(updateClock, 1000);
updateClock();
</script>

<?php include __DIR__ . '/footer.php'; ?>