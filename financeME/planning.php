<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/utils.php';

$db = db();
$uid = $_SESSION['user_id'];

// AJAX: Salvar orçamento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_budget') {
    header('Content-Type: application/json');
    $cat_id = (int)$_POST['category_id'];
    $sub_id = !empty($_POST['subcategory_id']) ? (int)$_POST['subcategory_id'] : null;
    
    $raw_amount = $_POST['amount'];
    $amount = (float)str_replace(['.', ','], ['', '.'], $raw_amount);
    
    $month = (int)$_POST['month'];
    $year = (int)$_POST['year'];

    $sql = "SELECT id FROM budgets WHERE category_id = ? AND (subcategory_id = ? OR (subcategory_id IS NULL AND ? IS NULL)) AND month = ? AND year = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$cat_id, $sub_id, $sub_id, $month, $year]);
    $existing = $stmt->fetch();

    if ($existing) {
        $stmt = $db->prepare("UPDATE budgets SET limit_amount = ? WHERE id = ?");
        $stmt->execute([$amount, $existing['id']]);
    } else {
        $stmt = $db->prepare("INSERT INTO budgets (user_id, category_id, subcategory_id, limit_amount, month, year) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$uid, $cat_id, $sub_id, $amount, $month, $year]);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// AJAX: Exportar Excel (Nativo PHP - Sem dependências)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'export_excel') {
    include __DIR__ . '/export_excel_native.php';
    exit;
}

// CÓDIGO ANTIGO (MANTIDO COMO BACKUP)
if (false && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'export_excel_old') {
    $start_month_ex = (int)($_POST['start_month'] ?? date('n'));
    $start_year_ex  = (int)($_POST['start_year']  ?? date('Y'));
    $end_month_ex   = (int)($_POST['end_month']   ?? date('n'));
    $end_year_ex    = (int)($_POST['end_year']    ?? date('Y'));

    // Calcular meses
    $disp = [];
    $cm = $start_month_ex; $cy = $start_year_ex;
    while (true) {
        $disp[] = ['m' => $cm, 'y' => $cy, 'label' => getMonthName($cm, true) . ' ' . $cy];
        if ($cm == $end_month_ex && $cy == $end_year_ex) break;
        $cm++; if ($cm > 12) { $cm = 1; $cy++; }
        if (count($disp) > 120) break;
    }

    $categories = $db->query("SELECT * FROM categories WHERE name NOT LIKE 'Transf. entre Contas%' ORDER BY type DESC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $sub_res = $db->query("SELECT * FROM subcategories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $subcategories_ex = [];
    foreach ($sub_res as $s) { $subcategories_ex[$s['category_id']][] = $s; }

    $target_m = $start_month_ex; $target_y = $start_year_ex;
    $budgets_res = $db->prepare("SELECT * FROM budgets WHERE month = ? AND year = ?");
    $budgets_res->execute([$target_m, $target_y]);
    $planned_ex = [];
    while ($row = $budgets_res->fetch(PDO::FETCH_ASSOC)) {
        $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
        $planned_ex[$key] = $row['limit_amount'];
    }

    $actual_ex = [];
    foreach ($disp as $dm) {
        $stmt = $db->prepare("SELECT category_id, subcategory_id, SUM(amount) as total FROM transactions WHERE CAST(strftime('%m', event_date) AS INTEGER) = ? AND CAST(strftime('%Y', event_date) AS INTEGER) = ? GROUP BY category_id, subcategory_id");
        $stmt->execute([$dm['m'], $dm['y']]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
            $actual_ex[$dm['label']][$key] = $row['total'];
        }
    }

    // MELHORIA: Gerar CSV com formatação profissional e bem organizado
    $filename = 'planejamento_controle_' . date('Y-m-d_H-i-s') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $output = fopen('php://output', 'w');
    
    // BOM para UTF-8 (garante compatibilidade com Excel em diferentes idiomas)
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Título do relatório
    $title = 'PLANEJAMENTO E CONTROLE - ' . getMonthName($start_month_ex) . '/' . $start_year_ex . ' a ' . getMonthName($end_month_ex) . '/' . $end_year_ex;
    fputcsv($output, [$title], ';');
    fputcsv($output, ['Data de geração: ' . date('d/m/Y H:i:s')], ';');
    fputcsv($output, [], ';'); // Linha em branco

    // Cabeçalho
    $headers = ['Categorias e Subcategorias', 'Planejamento', '%', 'Min', 'Méd', 'Máx'];
    foreach ($disp as $dm) {
        $headers[] = $dm['label'];
    }
    fputcsv($output, $headers, ';');

    // Pré-calcular estatísticas (Min, Méd, Máx) para o export
    $stats_ex = [];
    foreach ($categories as $cat) {
        $cid = $cat['id'];
        $sub_list = $subcategories_ex[$cid] ?? [];
        $keys_to_calc = [$cid . '_0'];
        foreach ($sub_list as $sub) { $keys_to_calc[] = $cid . '_' . $sub['id']; }

        foreach ($keys_to_calc as $key) {
            $vals = [];
            foreach ($disp as $dm) {
                $v = $actual_ex[$dm['label']][$key] ?? 0;
                if ($v > 0) $vals[] = $v;
            }
            if (count($vals) > 0) {
                $stats_ex[$key] = [
                    'min' => min($vals),
                    'med' => array_sum($vals) / count($vals),
                    'max' => max($vals)
                ];
            } else {
                $stats_ex[$key] = ['min' => 0, 'med' => 0, 'max' => 0];
            }
        }
    }

    // Dados
    $types = ['receita' => 'RECEITAS', 'despesa' => 'DESPESAS'];
    foreach ($types as $type_key => $type_label) {
        // Calcular total planejado do tipo para as porcentagens
        $type_total_planned = 0;
        foreach ($categories as $cat) {
            if ($cat['type'] !== $type_key) continue;
            $cid = $cat['id'];
            $sub_list = $subcategories_ex[$cid] ?? [];
            
            // Se tem subcategorias, o planejado da categoria é a soma das subs
            if (count($sub_list) > 0) {
                foreach ($sub_list as $sub) {
                    $type_total_planned += ($planned_ex[$cid . '_' . $sub['id']] ?? 0);
                }
            } else {
                $type_total_planned += ($planned_ex[$cid . '_0'] ?? 0);
            }
        }

        // Linha de tipo em MAIUSCULA com destaque
        $row_data = array_fill(0, count($headers), '');
        $row_data[0] = '=== ' . $type_label . ' ===';
        fputcsv($output, $row_data, ';');

        $type_totals_by_month = array_fill(0, count($disp), 0);

        foreach ($categories as $cat) {
            if ($cat['type'] !== $type_key) continue;
            $cid = $cat['id'];
            $ckey = $cid . '_0';
            $sub_list = $subcategories_ex[$cid] ?? [];
            
            // Calcular planejado da categoria (soma das subs se houver)
            $c_planned = 0;
            if (count($sub_list) > 0) {
                foreach ($sub_list as $sub) { $c_planned += ($planned_ex[$cid . '_' . $sub['id']] ?? 0); }
            } else {
                $c_planned = $planned_ex[$ckey] ?? 0;
            }

            $row_data = array_fill(0, count($headers), '');
            $row_data[0] = $cat['name'];
            $row_data[1] = $c_planned > 0 ? number_format($c_planned, 2, ',', '.') : '-';
            
            // Porcentagem
            $perc = $type_total_planned > 0 ? ($c_planned / $type_total_planned * 100) : 0;
            $row_data[2] = number_format($perc, 2, ',', '.') . '%';
            
            // Estatísticas
            $s = $stats_ex[$ckey];
            $row_data[3] = $s['min'] > 0 ? number_format($s['min'], 2, ',', '.') : '-';
            $row_data[4] = $s['med'] > 0 ? number_format($s['med'], 2, ',', '.') : '-';
            $row_data[5] = $s['max'] > 0 ? number_format($s['max'], 2, ',', '.') : '-';
            
            $col_idx = 6;
            foreach ($disp as $month_idx => $dm) {
                $v = $actual_ex[$dm['label']][$ckey] ?? 0;
                $type_totals_by_month[$month_idx] += $v;
                $row_data[$col_idx++] = $v > 0 ? number_format($v, 2, ',', '.') : '-';
            }
            fputcsv($output, $row_data, ';');

            // Subcategorias
            if (count($sub_list) > 0) {
                foreach ($sub_list as $sub) {
                    $skey = $cid . '_' . $sub['id'];
                    $s_planned = $planned_ex[$skey] ?? 0;
                    
                    $row_data = array_fill(0, count($headers), '');
                    $row_data[0] = '    • ' . $sub['name'];
                    $row_data[1] = $s_planned > 0 ? number_format($s_planned, 2, ',', '.') : '-';
                    
                    // Porcentagem da subcategoria em relação ao total do tipo
                    $s_perc = $type_total_planned > 0 ? ($s_planned / $type_total_planned * 100) : 0;
                    $row_data[2] = number_format($s_perc, 2, ',', '.') . '%';
                    
                    // Estatísticas da subcategoria
                    $ss = $stats_ex[$skey];
                    $row_data[3] = $ss['min'] > 0 ? number_format($ss['min'], 2, ',', '.') : '-';
                    $row_data[4] = $ss['med'] > 0 ? number_format($ss['med'], 2, ',', '.') : '-';
                    $row_data[5] = $ss['max'] > 0 ? number_format($ss['max'], 2, ',', '.') : '-';
                    
                    $col_idx = 6;
                    foreach ($disp as $month_idx => $dm) {
                        $v = $actual_ex[$dm['label']][$skey] ?? 0;
                        $type_totals_by_month[$month_idx] += $v;
                        $row_data[$col_idx++] = $v > 0 ? number_format($v, 2, ',', '.') : '-';
                    }
                    fputcsv($output, $row_data, ';');
                }
            }
        }

        // Linha de total do tipo
        $row_data = array_fill(0, count($headers), '');
        $row_data[0] = 'TOTAL ' . $type_label;
        $row_data[1] = number_format($type_total_planned, 2, ',', '.');
        $row_data[2] = '100,00%';
        $row_data[3] = '';
        $row_data[4] = '';
        $row_data[5] = '';
        for ($i = 0; $i < count($disp); $i++) {
            $row_data[6 + $i] = number_format($type_totals_by_month[$i], 2, ',', '.');
        }
        fputcsv($output, $row_data, ';');
        fputcsv($output, [], ';'); // Linha em branco para separar
    }

    fclose($output);
    exit;
}

// Filtros de data
$target_month = $_GET['month'] ?? date('n');
$target_year = $_GET['year'] ?? date('Y');

// Se não houver filtros, padrão é os 12 meses (Janeiro a Dezembro de 2026)
if (!isset($_GET['start_month'])) {
    $start_month = 1;
    $start_year = 2026;
    $end_month = 12;
    $end_year = 2026;
} else {
    $start_month = $_GET['start_month'];
    $start_year = $_GET['start_year'];
    $end_month = $_GET['end_month'];
    $end_year = $_GET['end_year'];
}

$period_months = (int)($_GET['period'] ?? 4);
if (!in_array($period_months, [3, 4, 6, 12])) {
    $period_months = 4;
}

// Calcular meses a exibir
$display_months = [];
$current_m = (int)$start_month;
$current_y = (int)$start_year;

$months_to_display = 0;
while (true) {
    $months_to_display++;
    if ($current_m == (int)$end_month && $current_y == (int)$end_year) {
        break;
    }
    if ($months_to_display > 120) break;
    
    $current_m++;
    if ($current_m > 12) {
        $current_m = 1;
        $current_y++;
    }
}

$current_m = (int)$start_month;
$current_y = (int)$start_year;
for ($i = 0; $i < $months_to_display; $i++) {
    $display_months[] = ['m' => $current_m, 'y' => $current_y, 'label' => getMonthName($current_m, true) . ' ' . $current_y];
    $current_m++;
    if ($current_m > 12) {
        $current_m = 1;
        $current_y++;
    }
}

$categories = $db->query("SELECT * FROM categories WHERE name NOT LIKE 'Transf. entre Contas%' ORDER BY type DESC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
$sub_res = $db->query("SELECT * FROM subcategories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$subcategories = [];
foreach ($sub_res as $s) {
    $subcategories[$s['category_id']][] = $s;
}

$budgets_res = $db->prepare("SELECT * FROM budgets WHERE month = ? AND year = ?");
$budgets_res->execute([$target_month, $target_year]);
$planned_data = [];
while ($row = $budgets_res->fetch(PDO::FETCH_ASSOC)) {
    $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
    $planned_data[$key] = $row['limit_amount'];
}

$actual_data = [];
$top_stats = [];
foreach ($display_months as $dm) {
    $stmt = $db->prepare("
        SELECT category_id, subcategory_id, SUM(amount) as total 
        FROM transactions 
        WHERE CAST(strftime('%m', effective_date) AS INTEGER) = ? 
        AND CAST(strftime('%Y', effective_date) AS INTEGER) = ? 
        GROUP BY category_id, subcategory_id
    ");
    $stmt->execute([$dm['m'], $dm['y']]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
        $actual_data[$dm['label']][$key] = $row['total'];
    }

    $stmt = $db->prepare("SELECT type, SUM(amount) as total FROM transactions WHERE CAST(strftime('%m', effective_date) AS INTEGER) = ? AND CAST(strftime('%Y', effective_date) AS INTEGER) = ? GROUP BY type");
    $stmt->execute([$dm['m'], $dm['y']]);
    $m_res = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $monthly_balance = ($m_res['receita'] ?? 0) - ($m_res['despesa'] ?? 0);
    
    $last_day = date('Y-m-t', strtotime($dm['y'] . '-' . $dm['m'] . '-01'));
    $stmt = $db->prepare("SELECT type, SUM(amount) as total FROM transactions WHERE effective_date <= ? GROUP BY type");
    $stmt->execute([$last_day]);
    $a_res = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $acc_balance = ($a_res['receita'] ?? 0) - ($a_res['despesa'] ?? 0);
    
    $top_stats[$dm['label']] = ['monthly' => $monthly_balance, 'acc' => $acc_balance];
}

$months_back = $period_months;
$stmt = $db->prepare("
    SELECT category_id, subcategory_id, amount, strftime('%m-%Y', effective_date) as month_year
    FROM transactions 
    WHERE effective_date >= date('now', '-' || ? || ' months')
");
$stmt->execute([$months_back]);
$history_by_month = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $key = $row['category_id'] . '_' . ($row['subcategory_id'] ?? '0');
    $history_by_month[$key][$row['month_year']] = ($history_by_month[$key][$row['month_year']] ?? 0) + $row['amount'];
}

$stats = [];
foreach ($history_by_month as $key => $months) {
    $values = array_values($months);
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

// Função para quebrar nomes longos em máximo 3 linhas
function formatNameWithLineBreaks($name, $maxCharsPerLine = 20) {
    if (strlen($name) <= $maxCharsPerLine) {
        return $name;
    }
    
    $words = explode(' ', $name);
    $lines = [];
    $currentLine = '';
    $lineCount = 0;
    
    foreach ($words as $word) {
        if ($lineCount >= 3) break; // Máximo 3 linhas
        
        if (empty($currentLine)) {
            $currentLine = $word;
        } elseif (strlen($currentLine) + strlen($word) + 1 <= $maxCharsPerLine) {
            $currentLine .= ' ' . $word;
        } else {
            $lines[] = $currentLine;
            $currentLine = $word;
            $lineCount++;
        }
    }
    
    if (!empty($currentLine)) {
        $lines[] = $currentLine;
    }
    
    return implode('<br>', $lines);
}

// Calcular largura dinâmica do saldo com base no número de meses
$num_months = count($display_months);
// first-col-width (200px) + (num_months * col-width 120px) + 3 colunas stat (120px cada)
// O saldo precisa ter: first-col-width + (num_months * col-width)
// mas o saldo começa após as colunas fixas (Categorias + Planejamento + % + Min + Med + Max)
// Colunas fixas: 200 + 120 + 120 + 120 + 120 + 120 = 800px
// Cada mês adicional: 120px
// O offset do saldo deve ser a soma das larguras das colunas fixas:
// Categorias (first-col-width) + Planejamento + % + Min + Méd + Máx (5 * col-width)
// Usamos as variáveis do :root via CSS, mas para o cálculo PHP inicial:
// O offset do saldo deve ser a soma das larguras das colunas fixas:
// Categorias (first-col-width) + Planejamento + % + Min + Méd + Máx (5 * var(--col-width))
$balance_offset = "calc(var(--first-col-width) + 5 * var(--col-width))";

include __DIR__ . '/header.php';
?>

<style>
:root {
        --col-width: 110px;
        --first-col-width: 280px; /* Reduzido para melhor responsividade */
    }

    .content-wrap {
        width: 100% !important;
        max-width: none !important;
        margin-left: 0 !important;
        padding: 0 !important;
        display: flex;
        flex-direction: column;
        height: 100vh;
        overflow: hidden !important;
    }

    .planning-page {
        padding: 20px;
        /* CORREÇÃO 2: Cor de fundo verde #e7f9e4 */
        background: #e7f9e4;
        display: flex;
        flex-direction: column;
        height: 100%;
        overflow: hidden;
        width: 100% !important;
        box-sizing: border-box;
    }

    /* CORREÇÃO 1: Título não invade o menu lateral */
    .page-title {
        font-size: 1.5em;
        font-weight: 700;
        /* margin-left ajustado para ficar após o botão toggle (≈50px) */
        margin: 0 0 10px 55px;
        color: #1e293b;
        flex-shrink: 0;
        line-height: 1.2;
    }

    .top-section {
        display: flex;
        gap: 10px;
        margin-bottom: 10px;
        flex-shrink: 0;
        align-items: center;
        flex-wrap: wrap;
    }

    .filters-row {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: nowrap;
        flex: 1;
    }

    .filters-area {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: nowrap;
    }

    /* Botões de exportação */
    .export-btns {
        display: flex;
        gap: 6px;
        align-items: center;
        flex-shrink: 0;
    }

    .btn-export {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 8px 14px;
        border: none;
        border-radius: 6px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: opacity 0.2s;
        text-decoration: none;
    }
    .btn-export i {
        font-size: 1.2rem;
    }

    .btn-export:hover { opacity: 0.85; }

    .btn-export-pdf {
        background: #d32f2f;
        color: white;
    }

    .btn-export-excel {
        background: #1e7e34;
        color: white;
    }

    .date-box {
        background: white;
        border: 1px solid #ddd;
        border-radius: 8px;
        padding: 5px 15px;
        display: flex;
        align-items: center;
        gap: 8px;
        white-space: nowrap;
    }

    .date-box select {
        border: none;
        font-weight: 600;
        background: transparent;
        outline: none;
        cursor: pointer;
    }

    .table-balance-wrapper {
        display: flex;
        flex-direction: column;
        flex: 1;
        overflow: hidden;
        gap: 0;
        position: relative;
    }

    /* CORREÇÃO 5: Cabeçalho de saldo - margem esquerda automática alinhada com colunas de meses */
    .balance-header-row {
        display: none; /* Escondido pois agora está dentro da tabela */
    }

    .row-balance {
        background: white !important;
        font-weight: 700;
        color: #2e7d32;
    }

    .row-balance th {
        border-bottom: 1px solid #eee !important;
        padding: 10px 6px !important;
        border-right: 1px solid #eee !important;
    }

    .row-balance th:first-child {
        background: #c8e6c9 !important;
        color: #2e7d32 !important;
        font-weight: 700;
        text-align: right !important;
        position: sticky;
        left: 0;
        z-index: 20;
        width: var(--first-col-width);
        min-width: var(--first-col-width);
        max-width: var(--first-col-width);
        border-right: 2px solid #a5d6a7 !important;
        padding-right: 15px !important;
    }

    .balance-val-cell {
        font-weight: 800;
        font-size: 0.85rem;
        text-align: right;
        color: #2e7d32;
    }

    .val-pos { color: #2e7d32 !important; }
    .val-neg { color: #d32f2f !important; }

    .balance-month-col:last-child {
        border-right: none;
    }

    .balance-val {
        font-weight: 800;
        font-size: 0.85rem; /* Reduzido para evitar quebra de linha */
        white-space: nowrap;
    }

    .val-pos { color: #2e7d32; }
    .val-neg { color: #d32f2f; }

    /* Tabela */
    .table-container {
        flex: 1;
        overflow-x: auto;
        overflow-y: auto;
        background: white;
        box-shadow: 0 4px 6px rgba(0,0,0,0.05);
        position: relative;
        /* O scroll vertical agora acontece apenas aqui, abaixo do cabeçalho fixo */
    }
    
    .table-container::-webkit-scrollbar {
        height: 12px;
    }
    
    .table-container::-webkit-scrollbar-track {
        background: #f1f1f1;
    }
    
    .table-container::-webkit-scrollbar-thumb {
        background: #888;
        border-radius: 6px;
    }
    
    .table-container::-webkit-scrollbar-thumb:hover {
        background: #555;
    }

    .table-header-row {
        overflow-x: hidden;
        overflow-y: hidden;
    }

    .plan-table {
        width: max-content;
        min-width: 100%;
        border-collapse: collapse;
        font-size: 0.85rem;
        white-space: nowrap;
        table-layout: fixed;
        border-spacing: 0;
    }

    .plan-table th {
        background: #f1f1f1;
        padding: 10px 6px;
        text-align: center;
        font-weight: 700;
        color: #444;
        border-bottom: 2px solid #ddd;
        width: var(--col-width);
        min-width: var(--col-width);
        max-width: var(--col-width);
        overflow: hidden;
        text-overflow: ellipsis;
        word-break: break-word;
        white-space: normal;
        line-height: 1.2;
        box-sizing: border-box;
    }

    .plan-table th:first-child,
    .plan-table td:first-child {
        text-align: left;
        width: var(--first-col-width);
        min-width: var(--first-col-width);
        max-width: var(--first-col-width);
        position: sticky;
        left: 0;
        z-index: 10;
        background: inherit;
    }

    .plan-table th:first-child {
        background: #f1f1f1;
    }

    /* Colunas fixas (Planejamento, %, Min, Méd, Máx) */
    .plan-table th:nth-child(2), .plan-table td:nth-child(2) {
        position: sticky;
        left: var(--first-col-width);
        z-index: 9;
        background: inherit;
    }
    .plan-table th:nth-child(3), .plan-table td:nth-child(3) {
        position: sticky;
        left: calc(var(--first-col-width) + var(--col-width));
        z-index: 9;
        background: inherit;
    }
    .plan-table th:nth-child(4), .plan-table td:nth-child(4) {
        position: sticky;
        left: calc(var(--first-col-width) + 2 * var(--col-width));
        z-index: 9;
        background: inherit;
    }
    .plan-table th:nth-child(5), .plan-table td:nth-child(5) {
        position: sticky;
        left: calc(var(--first-col-width) + 3 * var(--col-width));
        z-index: 9;
        background: inherit;
    }
    .plan-table th:nth-child(6), .plan-table td:nth-child(6) {
        position: sticky;
        left: calc(var(--first-col-width) + 4 * var(--col-width));
        z-index: 9;
        background: inherit;
    }

    .plan-table th:nth-child(2), .plan-table th:nth-child(3) { background: #f1f1f1; }
    .plan-table th:nth-child(4), .plan-table th:nth-child(5), .plan-table th:nth-child(6) { background: #f5f5f5; }

    .cat-row td:nth-child(n+1):nth-child(-n+6) { background: #fafafa !important; }
    .sub-row td:nth-child(n+1):nth-child(-n+6) { background: white !important; }
    .row-receitas-header td:nth-child(n+1):nth-child(-n+6) { background: #2e7d32 !important; }
    .row-despesas-header td:nth-child(n+1):nth-child(-n+6) { background: #e67e22 !important; }
    .row-balance th:nth-child(n+1):nth-child(-n+6) { background: white !important; }
    .row-balance th:first-child { background: #c8e6c9 !important; }

    /* CORREÇÃO 4: Linha única com Categorias | Planejamento | % | Min | Méd | Máx | Meses */
    .plan-table th.th-stat {
        font-size: 0.75rem;
        color: #888;
        background: #f5f5f5;
        padding: 6px 8px;
        position: sticky;
        z-index: 10;
        top: 0;
    }

    .plan-table td {
        padding: 8px 6px;
        border-bottom: 1px solid #eee;
        width: var(--col-width);
        min-width: var(--col-width);
        max-width: var(--col-width);
        text-align: right;
        overflow: hidden;
        text-overflow: ellipsis;
        vertical-align: middle;
        box-sizing: border-box;
    }

    /* CORREÇÃO 3: Linha totalizadora Receitas = fundo verde, Despesas = fundo laranja */
    .row-receitas-header {
        background: #2e7d32 !important;
        color: white !important;
        z-index: 12;
    }
    .row-receitas-header td,
    .row-receitas-header span {
        color: white !important;
    }
    .row-receitas-header td:first-child {
        background: #2e7d32 !important;
        position: sticky;
        left: 0;
        z-index: 13;
    }

    .row-despesas-header {
        background: #e67e22 !important;
        color: white !important;
        z-index: 12;
    }
    .row-despesas-header td,
    .row-despesas-header span {
        color: white !important;
    }
    .row-despesas-header td:first-child {
        background: #e67e22 !important;
        position: sticky;
        left: 0;
        z-index: 13;
    }
    
    .cat-row { 
        background: #fafafa; 
        font-weight: 700; 
        height: auto;
    }
    .cat-row td {
        background: #fafafa;
    }
    .cat-row td:first-child {
        position: sticky;
        left: 0;
        z-index: 11;
        background: #fafafa;
    }
    .sub-row { color: #666; height: auto; }

    .input-plan {
        width: 100%;
        max-width: 140px;
        border: 2px solid #2e7d32; /* Borda visível */
        padding: 6px 8px;
        border-radius: 6px;
        text-align: right;
        font-weight: 600;
        font-size: 0.75rem; /* Reduzido para evitar quebra de linha */
        background: #f9fdf8;
        box-shadow: inset 0 1px 3px rgba(0,0,0,0.05);
        box-sizing: border-box;
    }

    .col-stat { background: #f9f9f9; text-align: right; color: #777; font-size: 0.7rem; font-weight: 600; }
    .col-month { text-align: right; font-weight: 700; color: #1e7e34; font-size: 0.85rem; }

    .period-select {
        border: 1px solid #ddd;
        padding: 4px 8px;
        border-radius: 6px;
        background: white;
        font-weight: 600;
        white-space: nowrap;
        font-size: 0.8rem;
    }

    /* Responsividade */
    @media (max-width: 1400px) {
        :root { --col-width: 105px; --first-col-width: 260px; }
        .plan-table { font-size: 0.8rem; }
        .balance-val { font-size: 0.85rem; }
        .input-plan { max-width: 130px; font-size: 0.75rem; }
    }

    @media (max-width: 1200px) {
        :root { --col-width: 100px; --first-col-width: 240px; }
        .plan-table { font-size: 0.75rem; }
        .balance-val { font-size: 0.85rem; }
        .input-plan { max-width: 120px; font-size: 0.75rem; }
    }

    @media (max-width: 900px) {
        :root { --col-width: 90px; --first-col-width: 200px; }
        .page-title { margin-left: 50px; font-size: 1.3em; }
        .filters-row { flex-direction: column; align-items: flex-start; }
        .plan-table { font-size: 0.7rem; }
        .balance-val { font-size: 0.75rem; }
        .input-plan { max-width: 110px; font-size: 0.8rem; }
    }

    @media (max-width: 768px) {
        :root { --col-width: 85px; --first-col-width: 150px; }
        .planning-page { padding: 15px; }
        .page-title { margin-left: 45px; font-size: 1.2em; }
        .plan-table { font-size: 0.65rem; }
        .balance-labels-col { padding: 8px 10px; font-size: 0.75rem; }
        .balance-month-col { padding: 8px 10px; }
        .balance-val { font-size: 0.7rem; }
        .input-plan { max-width: 100px; font-size: 0.75rem; }
        .plan-table td:first-child { max-height: 100px; }
    }

    @media (max-width: 480px) {
        :root { --col-width: 75px; --first-col-width: 120px; }
        .planning-page { padding: 10px; }
        .page-title { margin-left: 40px; font-size: 1.1em; }
        .plan-table { font-size: 0.6rem; }
        .balance-labels-col { padding: 6px 8px; font-size: 0.7rem; }
        .balance-month-col { padding: 6px 8px; }
        .balance-val { font-size: 0.65rem; }
        .input-plan { max-width: 85px; font-size: 0.7rem; }
        .plan-table td:first-child { max-height: 120px; }
    }

    /* Modal de exportação PDF */
    #pdfExportModal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 9999;
        background: rgba(0,0,0,0.5);
        align-items: center;
        justify-content: center;
    }
    #pdfExportModal.show { display: flex; }
    #pdfExportModal .modal-box {
        background: white;
        border-radius: 12px;
        padding: 30px;
        max-width: 500px;
        width: 90%;
        box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    }
</style>

<div class="content-wrap">
    <div class="planning-page">
        <h2 class="page-title">Planejamento e Controle</h2>

        <div class="top-section">
            <div class="filters-row">
                <div class="filters-area">
                    <form method="GET" id="mainFilterForm" style="display:flex; gap:10px; align-items:center; flex-wrap: nowrap;">
                        <div class="date-box">
                            <select name="start_month">
                                <?php for($m=1;$m<=12;$m++): ?>
                                    <option value="<?= $m ?>" <?= $m == $start_month ? 'selected' : '' ?>><?= getMonthName($m) ?></option>
                                <?php endfor; ?>
                            </select>
                            <select name="start_year">
                                <?php for($y=date('Y')-2;$y<=date('Y')+2;$y++): ?>
                                    <option value="<?= $y ?>" <?= $y == $start_year ? 'selected' : '' ?>><?= $y ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <span>-</span>
                        <div class="date-box">
                            <select name="end_month">
                                <?php for($m=1;$m<=12;$m++): ?>
                                    <option value="<?= $m ?>" <?= $m == $end_month ? 'selected' : '' ?>><?= getMonthName($m) ?></option>
                                <?php endfor; ?>
                            </select>
                            <select name="end_year">
                                <?php for($y=date('Y')-2;$y<=date('Y')+2;$y++): ?>
                                    <option value="<?= $y ?>" <?= $y == $end_year ? 'selected' : '' ?>><?= $y ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <button type="submit" style="background:none; border:none; cursor:pointer; color:#666;" title="Atualizar"><i class="fa fa-sync-alt"></i></button>
                        <button type="button" class="btn-export btn-export-pdf" onclick="exportPDF()" title="Exportar para PDF" style="background:none; border:none; cursor:pointer; color:#666; margin-left:8px;">
                            <i class="fa fa-file-pdf"></i>
                        </button>
                        <button type="button" class="btn-export btn-export-excel" onclick="exportExcel()" title="Exportar para Excel" style="background:none; border:none; cursor:pointer; color:#666;">
                            <i class="fa-regular fa-file-excel"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="table-balance-wrapper">
            <div class="fixed-header-container" style="position: sticky; top: 0; z-index: 100; background: white; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                <div class="table-header-row" id="tableHeaderRow" style="overflow-x: hidden; overflow-y: hidden; background: white;">
                    <table class="plan-table" style="margin-bottom: 0; border-bottom: none;">
                        <thead>
                            <tr class="row-balance">
                                <th style="text-align: right; background: #c8e6c9; border-right: 2px solid #a5d6a7;">Saldo Acumulado</th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <?php foreach($display_months as $dm): ?>
                                    <th class="balance-val-cell <?= $top_stats[$dm['label']]['acc'] >= 0 ? 'val-pos' : 'val-neg' ?>" style="background: white; border-right: 1px solid #eee;">
                                        <?= number_format($top_stats[$dm['label']]['acc'], 2, ',', '.') ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                            <tr class="row-balance">
                                <th style="text-align: right; background: #c8e6c9; border-right: 2px solid #a5d6a7;">Saldo Mensal</th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <th style="background: white;"></th>
                                <?php foreach($display_months as $dm): ?>
                                    <th class="balance-val-cell <?= $top_stats[$dm['label']]['monthly'] >= 0 ? 'val-pos' : 'val-neg' ?>" style="background: white; border-right: 1px solid #eee;">
                                        <?= number_format($top_stats[$dm['label']]['monthly'], 2, ',', '.') ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                            <tr>
                                <th style="text-align: left;">Categorias e Subcategorias</th>
                                <th>Planejamento</th>
                                <th>%</th>
                                <th class="th-stat">
                                    <div style="color:#999; font-size:0.72rem; margin-top: 20px;">Min</div>
                                </th>
                                <th class="th-stat">
                                    <div style="margin-bottom:2px;">
                                        <form method="GET" id="periodForm" style="display: flex; align-items: center; justify-content: center; gap: 4px;">
                                            <input type="hidden" name="start_month" value="<?= $start_month ?>">
                                            <input type="hidden" name="start_year" value="<?= $start_year ?>">
                                            <input type="hidden" name="end_month" value="<?= $end_month ?>">
                                            <input type="hidden" name="end_year" value="<?= $end_year ?>">
                                            <select name="period" class="period-select" onchange="document.getElementById('periodForm').submit()" style="width: 100%; font-size: 0.65rem; padding: 2px;">
                                                <option value="3" <?= $period_months == 3 ? 'selected' : '' ?>>3 meses</option>
                                                <option value="6" <?= $period_months == 6 ? 'selected' : '' ?>>6 meses</option>
                                                <option value="12" <?= $period_months == 12 ? 'selected' : '' ?>>12 meses</option>
                                            </select>
                                        </form>
                                    </div>
                                    <div style="color:#999; font-size:0.72rem;">Méd</div>
                                </th>
                                <th class="th-stat">
                                    <div style="color:#999; font-size:0.72rem; margin-top: 20px;">Máx</div>
                                </th>
                                <?php foreach($display_months as $dm): ?>
                                    <th style="white-space: normal; line-height: 1.2;"><?= str_replace(' ', '<br>', $dm['label']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div class="table-container" id="tableContainer">
                <table class="plan-table" id="planTable">
                    <tbody style="border-top: none;">
                        <?php 
                        $types = ['receita' => 'Receitas', 'despesa' => 'Despesas'];
                        foreach($types as $type_key => $type_label): 
                        ?>
                            <tr class="row-<?= $type_key ?>s-header">
                                <td style="font-weight: 800;">Total <?= $type_label ?></td>
                                <td class="text-right"><span class="type-total-cell">0,00</span></td>
                                <td style="text-align: center;"><span class="type-total-perc">100,00%</span></td>
                                <td class="col-stat"></td>
                                <td class="col-stat"></td>
                                <td class="col-stat"></td>
                                <?php foreach($display_months as $dm): 
                                    $m_type_total = 0;
                                    foreach($categories as $cat) {
                                        if($cat['type'] !== $type_key) continue;
                                        $cid = $cat['id'];
                                        $m_type_total += ($actual_data[$dm['label']][$cid . '_0'] ?? 0);
                                        foreach(($subcategories[$cid] ?? []) as $sub) {
                                            $m_type_total += ($actual_data[$dm['label']][$cid . '_' . $sub['id']] ?? 0);
                                        }
                                    }
                                ?>
	                                <td class="text-right" style="font-weight: 800;"><?= number_format($m_type_total, 2, ',', '.') ?></td>
                                <?php endforeach; ?>
                            </tr>

                            <?php 
                            foreach($categories as $cat): 
                                if($cat['type'] !== $type_key) continue;
                                $cid = $cat['id'];
                                $ckey = $cid . '_0';
                                $c_planned = $planned_data[$ckey] ?? 0;
                                $has_subs = isset($subcategories[$cid]);
                                $c_stats = $stats[$ckey] ?? ['min'=>0,'med'=>0,'max'=>0];
                            ?>
                                <tr class="cat-row" data-cat-id="<?= $cid ?>" data-type="<?= $type_key ?>">
                                    <td><?= formatNameWithLineBreaks($cat['name']) ?></td>
	                                    <td class="text-right">
	                                        <input type="text" class="input-plan currency-mask" 
	                                               data-cat="<?= $cid ?>" data-sub="0"
	                                               value="<?= $c_planned > 0 ? number_format($c_planned, 2, ',', '.') : '' ?>"
	                                               placeholder="0,00" <?= $has_subs ? 'readonly style="background:transparent; border:none; box-shadow:none;"' : '' ?>>
	                                    </td>
                                    <td style="text-align: center;" class="cat-perc-cell">0%</td>
                                    <td class="col-stat"><?= $c_stats['min'] > 0 ? number_format($c_stats['min'], 2, ',', '.') : '---' ?></td>
                                    <td class="col-stat"><?= $c_stats['med'] > 0 ? number_format($c_stats['med'], 2, ',', '.') : '---' ?></td>
                                    <td class="col-stat"><?= $c_stats['max'] > 0 ? number_format($c_stats['max'], 2, ',', '.') : '---' ?></td>
                                    <?php foreach($display_months as $dm): 
                                        $v = $actual_data[$dm['label']][$ckey] ?? 0;
                                    ?>
                                        <td class="col-month"><?= $v != 0 ? number_format($v, 2, ',', '.') : '---' ?></td>
                                    <?php endforeach; ?>
                                </tr>

                                <?php if($has_subs): foreach($subcategories[$cid] as $sub): 
                                    $skey = $cid . '_' . $sub['id'];
                                    $s_planned = $planned_data[$skey] ?? 0;
                                    $s_stats = $stats[$skey] ?? ['min'=>0,'med'=>0,'max'=>0];
                                ?>
                                    <tr class="sub-row" data-parent-cat="<?= $cid ?>">
                                        <td style="padding-left: 30px;">• <?= formatNameWithLineBreaks($sub['name']) ?></td>
                                        <td class="text-right">
                                            <input type="text" class="input-plan currency-mask" 
                                                   data-cat="<?= $cid ?>" data-sub="<?= $sub['id'] ?>"
                                                   value="<?= $s_planned > 0 ? number_format($s_planned, 2, ',', '.') : '' ?>"
                                                   placeholder="0,00">
                                        </td>
                                        <td style="text-align: center;" class="sub-perc-cell">0%</td>
                                        <td class="col-stat"><?= $s_stats['min'] > 0 ? number_format($s_stats['min'], 2, ',', '.') : '---' ?></td>
                                        <td class="col-stat"><?= $s_stats['med'] > 0 ? number_format($s_stats['med'], 2, ',', '.') : '---' ?></td>
                                        <td class="col-stat"><?= $s_stats['max'] > 0 ? number_format($s_stats['max'], 2, ',', '.') : '---' ?></td>
                                        <?php foreach($display_months as $dm): 
                                            $v = $actual_data[$dm['label']][$skey] ?? 0;
                                        ?>
                                            <td class="col-month"><?= $v != 0 ? number_format($v, 2, ',', '.') : '---' ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; endif; ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// =====================================================================
// Sincronizar scroll horizontal entre cabeçalho e tabela perfeitamente
// =====================================================================
const tableContainer = document.getElementById('tableContainer');
const tableHeaderRow = document.getElementById('tableHeaderRow');

if (tableContainer && tableHeaderRow) {
    let isSyncingTop = false;
    let isSyncingBottom = false;

    tableContainer.addEventListener('scroll', function() {
        if (!isSyncingTop) {
            isSyncingBottom = true;
            tableHeaderRow.scrollLeft = this.scrollLeft;
        }
        isSyncingTop = false;
    });
    
    tableHeaderRow.addEventListener('scroll', function() {
        if (!isSyncingBottom) {
            isSyncingTop = true;
            tableContainer.scrollLeft = this.scrollLeft;
        }
        isSyncingBottom = false;
    });
}

// =====================================================================
// Funções de moeda
// =====================================================================
function formatCurrency(val) {
    if (val === 0) return '0,00';
    return val.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function parseCurrency(val) {
    if (!val) return 0;
    return parseFloat(val.replace(/\./g, '').replace(',', '.')) || 0;
}

// =====================================================================
// Atualizar percentuais
// =====================================================================
function updateAllPercentages() {
    ['receita', 'despesa'].forEach(type => {
        const headerRow = document.querySelector(`.row-${type}s-header`);
        if (!headerRow) return;
        const typeTotalCell = headerRow.querySelector('.type-total-cell');
        let typeTotal = 0;
        
        const catRows = document.querySelectorAll(`.cat-row[data-type="${type}"]`);
        
        catRows.forEach(row => {
            const catId = row.dataset.catId;
            const catInput = row.querySelector('.input-plan');
            const subRows = document.querySelectorAll(`.sub-row[data-parent-cat="${catId}"]`);
            
            if (subRows.length > 0) {
                let catSum = 0;
                subRows.forEach(subRow => {
                    catSum += parseCurrency(subRow.querySelector('.input-plan').value);
                });
                catInput.value = formatCurrency(catSum);
            }
            typeTotal += parseCurrency(catInput.value);
        });

        // CORREÇÃO: Exibir o total formatado no cabeçalho
        if (typeTotalCell) {
            typeTotalCell.textContent = formatCurrency(typeTotal);
            typeTotalCell.style.color = 'white';
            typeTotalCell.style.fontWeight = '800';
        }

        catRows.forEach(row => {
            const catId = row.dataset.catId;
            const catInput = row.querySelector('.input-plan');
            const catPercCell = row.querySelector('.cat-perc-cell');
            const catVal = parseCurrency(catInput.value);
            const catPerc = typeTotal > 0 ? (catVal / typeTotal * 100) : 0;
            catPercCell.textContent = catPerc.toFixed(2).replace('.', ',') + '%';

            const subRows = document.querySelectorAll(`.sub-row[data-parent-cat="${catId}"]`);
            subRows.forEach(subRow => {
                const subInput = subRow.querySelector('.input-plan');
                const subPercCell = subRow.querySelector('.sub-perc-cell');
                const subVal = parseCurrency(subInput.value);
                const subPerc = typeTotal > 0 ? (subVal / typeTotal * 100) : 0;
                subPercCell.textContent = subPerc.toFixed(2).replace('.', ',') + '%';
            });
        });
    });
}

document.querySelectorAll('.currency-mask').forEach(input => {
    input.addEventListener('input', function(e) {
        let value = e.target.value.replace(/\D/g, '');
        if (value === '') return;
        value = (parseInt(value) / 100).toFixed(2).replace('.', ',');
        value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
        e.target.value = value;
        updateAllPercentages();
    });
    
    input.addEventListener('change', function() {
        const cat = this.dataset.cat;
        const sub = this.dataset.sub;
        const val = this.value;
        
        const formData = new FormData();
        formData.append('action', 'save_budget');
        formData.append('category_id', cat);
        formData.append('subcategory_id', sub === '0' ? '' : sub);
        formData.append('amount', val);
        formData.append('month', '<?= $target_month ?>');
        formData.append('year', '<?= $target_year ?>');

        fetch('planning.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if(res.ok) {
                const row = this.closest('tr');
                if (row.classList.contains('sub-row')) {
                    const parentRow = document.querySelector(`.cat-row[data-cat-id="${row.dataset.parentCat}"]`);
                    const parentInput = parentRow.querySelector('.input-plan');
                    const pData = new FormData();
                    pData.append('action', 'save_budget');
                    pData.append('category_id', row.dataset.parentCat);
                    pData.append('subcategory_id', '');
                    pData.append('amount', parentInput.value);
                    pData.append('month', '<?= $target_month ?>');
                    pData.append('year', '<?= $target_year ?>');
                    fetch('planning.php', { method: 'POST', body: pData });
                }
            }
        });
    });
});

document.addEventListener('DOMContentLoaded', updateAllPercentages);

// =====================================================================
// CORREÇÃO 6: Exportação PDF (via janela de impressão) e Excel
// =====================================================================
function exportPDF() {
    // Abre janela de impressão otimizada para PDF
    const printContent = document.getElementById('planTable').outerHTML;
    const startMonth = '<?= $start_month ?>';
    const startYear = '<?= $start_year ?>';
    const endMonth = '<?= $end_month ?>';
    const endYear = '<?= $end_year ?>';
    
    const printWindow = window.open('', '_blank', 'width=1200,height=800');
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Planejamento e Controle - FinanceMe</title>
            <style>
                body { font-family: Arial, sans-serif; font-size: 11px; margin: 15px; }
                h2 { color: #2e7d32; margin-bottom: 5px; }
                p.period { color: #666; margin-bottom: 15px; font-size: 10px; }
                table { border-collapse: collapse; width: 100%; }
                th { background: #f1f1f1; padding: 7px 10px; text-align: center; font-weight: 700; color: #444; border: 1px solid #ddd; font-size: 10px; }
                th:first-child { text-align: left; }
                td { padding: 6px 10px; border: 1px solid #eee; font-size: 10px; }
                td:first-child { text-align: left; }
                .row-receitas-header td { background: #2e7d32 !important; color: white !important; font-weight: 800; }
                .row-despesas-header td { background: #e67e22 !important; color: white !important; font-weight: 800; }
                .cat-row td { background: #fafafa; font-weight: 700; }
                .sub-row td { color: #666; }
                .col-stat { background: #f9f9f9; color: #777; }
                .col-month { text-align: right; font-weight: 700; }
                .text-right { text-align: right; }
                input { border: none; background: transparent; font-weight: 700; font-size: 10px; text-align: right; }
                @media print { body { margin: 5px; } }
            </style>
        </head>
        <body>
            <h2>Planejamento e Controle</h2>
            <p class="period">Período: ${startMonth}/${startYear} a ${endMonth}/${endYear} &nbsp;|&nbsp; Gerado em: ${new Date().toLocaleDateString('pt-BR')}</p>
            ${printContent}
            <script>window.onload = function(){ window.print(); }<\/script>
        </body>
        </html>
    `);
    printWindow.document.close();
}

function exportExcel() {
    const form = document.getElementById('mainFilterForm');
    const formData = new FormData(form);
    formData.append('action', 'export_excel');
    
    // Submeter via form POST para download
    const tempForm = document.createElement('form');
    tempForm.method = 'POST';
    tempForm.action = 'planning.php';
    for (const [key, value] of formData.entries()) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = value;
        tempForm.appendChild(input);
    }
    document.body.appendChild(tempForm);
    tempForm.submit();
    document.body.removeChild(tempForm);
}
</script>

<?php include __DIR__ . '/footer.php'; ?>