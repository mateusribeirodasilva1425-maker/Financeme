<?php
/**
 * EXPORTAÇÃO EXCEL - FINANCE ME
 * Réplica fiel da tela de Planejamento e Controle
 * Correção: Planejamento, Porcentagem com vírgula e Totais.
 */

if (!isset($db)) {
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/utils.php';
    $db = db();
    $uid = $_SESSION['user_id'] ?? null;
}

if (!$uid) {
    die("Acesso negado.");
}

// 1. FILTROS DE DATA (Mesmo padrão do planning.php)
$start_month = (int)($_REQUEST['start_month'] ?? 1);
$start_year  = (int)($_REQUEST['start_year']  ?? 2026);
$end_month   = (int)($_REQUEST['end_month']   ?? 4);
$end_year    = (int)($_REQUEST['end_year']    ?? 2026);
$period_months = (int)($_REQUEST['period'] ?? 4);

// O mês "alvo" para a coluna Planejamento é o mês inicial da seleção
$target_month = $start_month;
$target_year = $start_year;

// 2. CALCULAR MESES A EXIBIR
$display_months = [];
$current_m = $start_month;
$current_y = $start_year;
$months_to_display = 0;
while (true) {
    $months_to_display++;
    if ($current_m == $end_month && $current_y == $end_year) break;
    if ($months_to_display > 120) break;
    $current_m++;
    if ($current_m > 12) { $current_m = 1; $current_y++; }
}

$current_m = $start_month;
$current_y = $start_year;
for ($i = 0; $i < $months_to_display; $i++) {
    $display_months[] = [
        'm' => $current_m, 
        'y' => $current_y, 
        'label' => getMonthName($current_m, true) . ' ' . $current_y
    ];
    $current_m++;
    if ($current_m > 12) { $current_m = 1; $current_y++; }
}

// 3. BUSCAR DADOS
$categories = $db->query("SELECT * FROM categories WHERE name NOT LIKE 'Transf. entre Contas%' ORDER BY type DESC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
$sub_res = $db->query("SELECT * FROM subcategories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$subcategories = [];
foreach ($sub_res as $s) { $subcategories[$s['category_id']][] = $s; }

// Orçamentos do mês alvo
$stmt = $db->prepare("SELECT * FROM budgets WHERE user_id = ? AND month = ? AND year = ?");
$stmt->execute([$uid, $target_month, $target_year]);
$planned_data = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
    $planned_data[$key] = $row['limit_amount'];
}

// Realizado por mês e Saldos
$actual_data = [];
$top_stats = [];
foreach ($display_months as $dm) {
    $stmt = $db->prepare("
        SELECT category_id, subcategory_id, SUM(amount) as total 
        FROM transactions 
        WHERE user_id = ? 
        AND CAST(strftime('%m', effective_date) AS INTEGER) = ? 
        AND CAST(strftime('%Y', effective_date) AS INTEGER) = ? 
        GROUP BY category_id, subcategory_id
    ");
    $stmt->execute([$uid, $dm['m'], $dm['y']]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
        $actual_data[$dm['label']][$key] = $row['total'];
    }

    $stmt = $db->prepare("SELECT type, SUM(amount) as total FROM transactions WHERE user_id = ? AND CAST(strftime('%m', effective_date) AS INTEGER) = ? AND CAST(strftime('%Y', effective_date) AS INTEGER) = ? GROUP BY type");
    $stmt->execute([$uid, $dm['m'], $dm['y']]);
    $m_res = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $monthly_balance = ($m_res['receita'] ?? 0) - ($m_res['despesa'] ?? 0);
    
    $last_day = date('Y-m-t', strtotime($dm['y'] . '-' . $dm['m'] . '-01'));
    $stmt = $db->prepare("SELECT type, SUM(amount) as total FROM transactions WHERE user_id = ? AND effective_date <= ? GROUP BY type");
    $stmt->execute([$uid, $last_day]);
    $a_res = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $acc_balance = ($a_res['receita'] ?? 0) - ($a_res['despesa'] ?? 0);
    
    $top_stats[$dm['label']] = ['monthly' => $monthly_balance, 'acc' => $acc_balance];
}

// Estatísticas
$stmt = $db->prepare("
    SELECT category_id, subcategory_id, amount, strftime('%m-%Y', effective_date) as month_year
    FROM transactions 
    WHERE user_id = ? AND effective_date >= date('now', '-' || ? || ' months')
");
$stmt->execute([$uid, $period_months]);
$history_by_month = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
    $history_by_month[$key][$row['month_year']] = ($history_by_month[$key][$row['month_year']] ?? 0) + $row['amount'];
}

$stats = [];
foreach ($history_by_month as $key => $months_hist) {
    $values = array_values($months_hist);
    // CORREÇÃO 1.3: Filtrar apenas valores positivos/não-zero para MIN/MÉD/MAX
    $positive_values = array_filter($values, function($v) { return $v > 0; });
    
    if (count($positive_values) > 0) {
        $stats[$key] = [
            'min' => min($positive_values),
            'max' => max($positive_values),
            'med' => array_sum($positive_values) / count($positive_values)
        ];
    } else {
        $stats[$key] = [
            'min' => 0,
            'max' => 0,
            'med' => 0
        ];
    }
}

// 4. CONFIGURAR CABEÇALHOS EXCEL
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment;filename="financeME_Planejamento_Controle_' . date('Ymd_His') . '.xls"');
header('Cache-Control: max-age=0');

// 5. ESTILOS CSS
echo "<html><head><meta charset='UTF-8'><style>
    body { font-family: Arial, sans-serif; }
    .title { font-size: 16pt; font-weight: bold; color: #1e293b; text-align: left; }
    .table-main { border-collapse: collapse; width: 100%; }
    .table-main th { background-color: #f1f1f1; color: #444; font-weight: bold; border: 1px solid #ddd; padding: 8px; text-align: center; }
    .table-main td { border: 1px solid #eee; padding: 6px 10px; font-size: 9pt; }
    .balance-label { background-color: #c8e6c9; color: #2e7d32; font-weight: bold; text-align: right; }
    .balance-val { font-weight: 800; text-align: right; }
    .val-pos { color: #2e7d32; }
    .val-neg { color: #d32f2f; }
    .row-receitas-header { background-color: #2e7d32; color: #ffffff; font-weight: 800; }
    .row-despesas-header { background-color: #e67e22; color: #ffffff; font-weight: 800; }
    .cat-row { background-color: #fafafa; font-weight: bold; }
    .sub-row { color: #666; }
    .col-stat { background-color: #f9f9f9; color: #777; text-align: right; }
    .col-month { font-weight: bold; color: #1e7e34; text-align: right; }
    .currency { mso-number-format:\"\#\,\#\#0\.00\"; text-align: right; }
    .percent { mso-number-format:\"0\.00%\"; text-align: center; }
</style></head><body>";

echo "<div class='title'>Planejamento e Controle</div>";
echo "<div style='color: #666; margin-bottom: 10px;'>Período: " . getMonthName($start_month) . "/$start_year a " . getMonthName($end_month) . "/$end_year</div>";

echo "<table class='table-main' border='1'>";

// 6. LINHAS DE SALDO (TOPO)
$fixed_cols_count = 6;
echo "<tr><td colspan='$fixed_cols_count' class='balance-label'>Saldo Acumulado</td>";
foreach ($display_months as $dm) {
    $val = $top_stats[$dm['label']]['acc'];
    $class = $val >= 0 ? 'val-pos' : 'val-neg';
    echo "<td class='balance-val $class currency'>" . number_format($val, 2, ',', '.') . "</td>";
}
echo "</tr>";

echo "<tr><td colspan='$fixed_cols_count' class='balance-label'>Saldo Mensal</td>";
foreach ($display_months as $dm) {
    $val = $top_stats[$dm['label']]['monthly'];
    $class = $val >= 0 ? 'val-pos' : 'val-neg';
    echo "<td class='balance-val $class currency'>" . number_format($val, 2, ',', '.') . "</td>";
}
echo "</tr>";

// 7. CABEÇALHO DA TABELA
echo "<thead><tr>
    <th style='text-align: left; width: 250px;'>Categorias e Subcategorias</th>
    <th style='width: 100px;'>Planejamento</th>
    <th style='width: 60px;'>%</th>
    <th style='width: 80px; color: #999;'>Min</th>
    <th style='width: 80px; color: #999;'>Méd ($period_months m)</th>
    <th style='width: 80px; color: #999;'>Máx</th>";
foreach ($display_months as $dm) {
    echo "<th style='width: 110px;'>" . $dm['label'] . "</th>";
}
echo "</tr></thead><tbody>";

// 8. CORPO DA TABELA
$types = ['receita' => 'Receitas', 'despesa' => 'Despesas'];
foreach ($types as $type_key => $type_label) {
    // Calcular Total Planejado do Tipo
    $type_total_planned = 0;
    foreach ($categories as $cat) {
        if ($cat['type'] !== $type_key) continue;
        $cid = $cat['id'];
        $subs = $subcategories[$cid] ?? [];
        if (count($subs) > 0) {
            foreach ($subs as $s) { $type_total_planned += ($planned_data[$cid . '_' . $s['id']] ?? 0); }
        } else {
            $type_total_planned += ($planned_data[$cid . '_0'] ?? 0);
        }
    }

    $type_class = ($type_key == 'receita') ? 'row-receitas-header' : 'row-despesas-header';
    echo "<tr class='$type_class'>
        <td colspan='3'>TOTAL " . strtoupper($type_label) . "</td>
        <td colspan='3' style='text-align: right;'>TOTAL REALIZADO</td>";
    foreach ($display_months as $dm) {
        $m_type_total = 0;
        foreach ($categories as $cat) {
            if ($cat['type'] !== $type_key) continue;
            $cid = $cat['id'];
            $m_type_total += ($actual_data[$dm['label']][$cid . '_0'] ?? 0);
            foreach (($subcategories[$cid] ?? []) as $sub) {
                $m_type_total += ($actual_data[$dm['label']][$cid . '_' . $sub['id']] ?? 0);
            }
        }
        echo "<td class='currency'>" . number_format($m_type_total, 2, ',', '.') . "</td>";
    }
    echo "</tr>";

    foreach ($categories as $cat) {
        if ($cat['type'] !== $type_key) continue;
        $cid = $cat['id'];
        $ckey = $cid . '_0';
        $subs = $subcategories[$cid] ?? [];
        
        $c_planned = 0;
        if (count($subs) > 0) {
            foreach ($subs as $s) { $c_planned += ($planned_data[$cid . '_' . $s['id']] ?? 0); }
        } else {
            $c_planned = $planned_data[$ckey] ?? 0;
        }
        
        $perc_val = ($type_total_planned > 0) ? ($c_planned / $type_total_planned) : 0;
        $perc_str = number_format($perc_val * 100, 2, ',', '.') . '%';
        $s = $stats[$ckey] ?? ['min' => 0, 'med' => 0, 'max' => 0];

        echo "<tr class='cat-row'>
            <td>" . $cat['name'] . "</td>
            <td class='currency'>" . number_format($c_planned, 2, ',', '.') . "</td>
            <td style='text-align: center;'>$perc_str</td>
            <td class='col-stat currency'>" . number_format($s['min'], 2, ',', '.') . "</td>
            <td class='col-stat currency'>" . number_format($s['med'], 2, ',', '.') . "</td>
            <td class='col-stat currency'>" . number_format($s['max'], 2, ',', '.') . "</td>";
        foreach ($display_months as $dm) {
            $val = $actual_data[$dm['label']][$ckey] ?? 0;
            echo "<td class='col-month currency'>" . number_format($val, 2, ',', '.') . "</td>";
        }
        echo "</tr>";

        foreach ($subs as $sub) {
            $skey = $cid . '_' . $sub['id'];
            $s_planned = $planned_data[$skey] ?? 0;
            $s_perc_val = ($type_total_planned > 0) ? ($s_planned / $type_total_planned) : 0;
            $s_perc_str = number_format($s_perc_val * 100, 2, ',', '.') . '%';
            $ss = $stats[$skey] ?? ['min' => 0, 'med' => 0, 'max' => 0];

            echo "<tr class='sub-row'>
                <td style='padding-left: 25px;'> • " . $sub['name'] . "</td>
                <td class='currency'>" . number_format($s_planned, 2, ',', '.') . "</td>
                <td style='text-align: center;'>$s_perc_str</td>
                <td class='col-stat currency'>" . number_format($ss['min'], 2, ',', '.') . "</td>
                <td class='col-stat currency'>" . number_format($ss['med'], 2, ',', '.') . "</td>
                <td class='col-stat currency'>" . number_format($ss['max'], 2, ',', '.') . "</td>";
            foreach ($display_months as $dm) {
                $val = $actual_data[$dm['label']][$skey] ?? 0;
                echo "<td class='currency'>" . number_format($val, 2, ',', '.') . "</td>";
            }
            echo "</tr>";
        }
    }
}

echo "</tbody></table></body></html>";
?>
