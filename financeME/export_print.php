<?php
require __DIR__ . '/auth.php'; include __DIR__ . '/header.php';
$db=db(); $uid=$_SESSION['user_id'];
$rows=$db->query("SELECT t.event_date as date, t.type, t.amount, IFNULL(c.name,'') cat, IFNULL(i.name,'') inst, IFNULL(ca.name,'') card, IFNULL(t.description,'') descr
 FROM transactions t LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN institutions i ON i.id=t.institution_id LEFT JOIN cards ca ON ca.id=t.card_id
 WHERE t.user_id=$uid ORDER BY t.event_date DESC, t.id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="card">
  <h1 class="print-only">Relatório de Transações</h1>
  <p class="no-print">Dica: no navegador, use <b>Imprimir</b> ➜ <b>Salvar como PDF</b>.</p>
  <table class="table">
    <thead><tr><th>Data</th><th>Tipo</th><th>Valor</th><th>Categoria</th><th>Instituição</th><th>Cartão</th><th>Descrição</th></tr></thead>
    <tbody>
      <?php foreach($rows as $r): ?><tr>
        <td><?= htmlspecialchars($r['date']) ?></td><td><?= htmlspecialchars($r['type']) ?></td><td>R$ <?= number_format($r['amount'],2,',','.') ?></td>
        <td><?= htmlspecialchars($r['cat']) ?></td><td><?= htmlspecialchars($r['inst']) ?></td><td><?= htmlspecialchars($r['card']) ?></td><td><?= htmlspecialchars($r['descr']) ?></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table>
</div>
<script>window.print();</script>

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