<?php 
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/database.php'; 
require __DIR__ . '/utils.php'; 

$db = db(); 
$uid = $_SESSION['user_id'];

$month = $_GET['month'] ?? date('m'); 
$year  = $_GET['year'] ?? date('Y');

/* =========================
   Intervalo do mês
========================= */
$startDate = "$year-$month-01";
$endDate   = date("Y-m-t", strtotime($startDate));

/* =========================
   Totais do mês
========================= */
$st_tot = $db->prepare("
    SELECT type, SUM(amount) as total
    FROM transactions
    WHERE user_id = ?
      AND event_date BETWEEN ? AND ?
    GROUP BY type
");
$st_tot->execute([$uid, $startDate, $endDate]);

$totals = ['receita' => 0, 'despesa' => 0];
while ($row = $st_tot->fetch(PDO::FETCH_ASSOC)) {
    $totals[$row['type']] = (float)$row['total'];
}
$saldo = $totals['receita'] - $totals['despesa'];

/* =========================
   Previsão (média últimos 3 meses)
========================= */
$threeMonthsAgo = date("Y-m-01", strtotime("-3 months"));
$st_prev = $db->prepare("
    SELECT type, SUM(amount) as total
    FROM transactions
    WHERE user_id = ?
      AND event_date >= ?
    GROUP BY type
");
$st_prev->execute([$uid, $threeMonthsAgo]);

$prev_totals = ['receita' => 0, 'despesa' => 0];
while ($row = $st_prev->fetch(PDO::FETCH_ASSOC)) {
    $prev_totals[$row['type']] = (float)$row['total'] / 3;
}
$previsao = $prev_totals['receita'] - $prev_totals['despesa'];

/* =========================
   Últimos 6 meses para gráficos
========================= */
$sixMonthsAgo = date("Y-m-01", strtotime("-5 months"));
$st_chart = $db->prepare("
    SELECT strftime('%Y-%m', event_date) as ym,
           type,
           SUM(amount) as total
    FROM transactions
    WHERE user_id = ?
      AND event_date >= ?
    GROUP BY ym, type
    ORDER BY ym ASC
");
$st_chart->execute([$uid, $sixMonthsAgo]);

$chartData = [];
while ($row = $st_chart->fetch(PDO::FETCH_ASSOC)) {
    $chartData[$row['ym']][$row['type']] = (float)$row['total'];
}

$labels = array_keys($chartData);
$receitas_series = array_map(fn($m) => $chartData[$m]['receita'] ?? 0, $labels);
$despesas_series = array_map(fn($m) => $chartData[$m]['despesa'] ?? 0, $labels);

/* =========================
   Saldo acumulado e Total Acumulado
========================= */
$saldo_acumulado = [];
$acum = 0;
foreach ($labels as $i => $m) {
    $acum += $receitas_series[$i] - $despesas_series[$i];
    $saldo_acumulado[] = $acum;
}

// Cálculo do Saldo Total Acumulado (desde o início dos tempos)
$st_total_acum = $db->prepare("
    SELECT 
        SUM(CASE WHEN type = 'receita' THEN amount ELSE -amount END) as total
    FROM transactions
    WHERE user_id = ?
");
$st_total_acum->execute([$uid]);
$total_acumulado = (float)$st_total_acum->fetchColumn();

/* =========================
   Categorias por tipo
========================= */
function categoriasPorTipo($db, $uid, $type, $start, $end) {
    $st = $db->prepare("
        SELECT c.name, SUM(t.amount) as total
        FROM transactions t
        JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = ?
          AND t.type = ?
          AND t.event_date BETWEEN ? AND ?
        GROUP BY c.name
    ");
    $st->execute([$uid, $type, $start, $end]);

    $labels = [];
    $values = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $labels[] = $row['name'];
        $values[] = (float)$row['total'];
    }
    return [$labels, $values];
}

[$cat_desp_labels, $cat_desp_values] = categoriasPorTipo($db, $uid, 'despesa', $startDate, $endDate);
[$cat_rec_labels,  $cat_rec_values]  = categoriasPorTipo($db, $uid, 'receita', $startDate, $endDate);

include __DIR__ . '/header.php'; 
?>

<link rel="stylesheet" href="../assets/css/dashboard_v3.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="dashboard-v3">
    <div class="dash-header">
    <h2 style="font-size: 9em; position: relative; left: -29px; top: -20px;">
  Dashboard
</h2>
    </div>

    <form method="GET" class="dash-filters">
        <div class="filter-group">
            <label>Mês</label>
            <select name="month">
                <?php 
                $meses = ['01'=>'Janeiro','02'=>'Fevereiro','03'=>'Março','04'=>'Abril','05'=>'Maio','06'=>'Junho','07'=>'Julho','08'=>'Agosto','09'=>'Setembro','10'=>'Outubro','11'=>'Novembro','12'=>'Dezembro'];
                foreach($meses as $m => $n): ?>
                    <option value="<?= $m ?>" <?= $m == $month ? 'selected' : '' ?>><?= $n ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <label>Ano</label>
            <select name="year">
                <?php for($y = date('Y')-2; $y <= date('Y')+2; $y++): ?>
                    <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <button type="submit" class="btn-apply">Aplicar</button>
    </form>

    <div class="dash-main-content">
        <div class="dash-left-column">
            <div class="dash-kpis">
                <div class="kpi-card-v3">
                    <div class="label">Receitas</div>
                    <div class="value">R$ <?= number_format($totals['receita'], 2, ',', '.') ?></div>
                </div>
                <div class="kpi-card-v3">
                    <div class="label">Despesas</div>
                    <div class="value">R$ <?= number_format($totals['despesa'], 2, ',', '.') ?></div>
                </div>
                <div class="kpi-card-v3">
                    <div class="label">Saldo</div>
                    <div class="value <?= $saldo >= 0 ? 'positive' : 'negative' ?>">R$ <?= number_format($saldo, 2, ',', '.') ?></div>
                </div>
                <div class="kpi-card-v3">
                    <div class="label">Previsão (próx. mês)</div>
                    <div class="value">R$ <?= number_format($previsao, 2, ',', '.') ?></div>
                </div>
            </div>

            <div class="dash-charts">
        <div class="chart-card-v3">
            <h3>Receitas x Despesas (mensal)</h3>
            <canvas id="chartRecDesp"></canvas>
        </div>
        <div class="chart-card-v3">
            <h3>Saldo Acumulado</h3>
            <canvas id="chartSaldoAcum"></canvas>
        </div>
        <div class="chart-card-v3">
            <h3>Despesas por Categoria (mês atual)</h3>
            <canvas id="chartCatDesp"></canvas>
        </div>
        <div class="chart-card-v3">
            <h3>Receitas por Categoria (mês atual)</h3>
            <canvas id="chartCatRec"></canvas>
            </div>
        </div>

        <div class="dash-right-column">
            <div class="balance-card-v3">
                <div class="balance-label">SALDO MENSAL</div>
                <div class="balance-value <?= $saldo >= 0 ? 'positive' : 'negative' ?>">
                    R$ <?= number_format($saldo, 2, ',', '.') ?>
                </div>
            </div>
            <div class="balance-card-v3">
                <div class="balance-label">SALDO ACUMULATIVO</div>
                <div class="balance-value <?= $total_acumulado >= 0 ? 'positive' : 'negative' ?>">
                    R$ <?= number_format($total_acumulado, 2, ',', '.') ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const ctx1 = document.getElementById('chartRecDesp').getContext('2d');
new Chart(ctx1, {
    type: 'bar',
    data: {
        labels: <?= json_encode($labels) ?>,
        datasets: [
            { label: 'Receitas', data: <?= json_encode($receitas_series) ?>, backgroundColor: '#81c784' },
            { label: 'Despesas', data: <?= json_encode($despesas_series) ?>, backgroundColor: '#ff8a80' }
        ]
    },
    options: { responsive: true, maintainAspectRatio: false }
});

const ctx2 = document.getElementById('chartSaldoAcum').getContext('2d');
new Chart(ctx2, {
    type: 'line',
    data: {
        labels: <?= json_encode($labels) ?>,
        datasets: [{
            label: 'Saldo Acumulado',
            data: <?= json_encode($saldo_acumulado) ?>,
            borderColor: '#2e7d32',
            backgroundColor: 'rgba(46, 125, 50, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: { responsive: true, maintainAspectRatio: false }
});

const ctx3 = document.getElementById('chartCatDesp').getContext('2d');
new Chart(ctx3, {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($cat_desp_labels) ?>,
        datasets: [{
            data: <?= json_encode($cat_desp_values) ?>,
            backgroundColor: ['#ff8a80', '#ffd54f', '#4fc3f7', '#aed581', '#9575cd', '#ffb74d']
        }]
    },
    options: { responsive: true, maintainAspectRatio: false }
});

const ctx4 = document.getElementById('chartCatRec').getContext('2d');
new Chart(ctx4, {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($cat_rec_labels) ?>,
        datasets: [{
            data: <?= json_encode($cat_rec_values) ?>,
            backgroundColor: ['#81c784', '#4db6ac', '#64b5f6', '#7986cb', '#ba68c8', '#e57373']
        }]
    },
    options: { responsive: true, maintainAspectRatio: false }
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
