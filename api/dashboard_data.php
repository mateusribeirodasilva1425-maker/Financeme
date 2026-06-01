<?php
// Configuração
header('Content-Type: application/json');
require_once __DIR__ . '/../financeME/auth.php';
require_once __DIR__ . '/../financeME/database.php';

$pdo = db();
$uid = $_SESSION['user_id'] ?? 0;
$response = [];

// Obter os meses e o ano do parâmetro GET
$months_param = $_GET['months'] ?? null;
$year = $_GET['year'] ?? date('Y');

// Sincronização Compartilhada: Removido filtro t.user_id = ?
$filter_where = " WHERE t.status = 'Concluído' AND strftime('%Y', t.event_date) = ?";
$filter_params = [$year];

if ($months_param) {
    $months = explode(',', $months_param);
    // Cria uma string de placeholders para a cláusula IN: ?, ?, ?
    $placeholders = implode(',', array_fill(0, count($months), '?'));
    
    $filter_where .= " AND strftime('%m', t.event_date) IN ($placeholders)";
    $filter_params = array_merge($filter_params, $months);
}

// Para as consultas que não usam alias 't' (como a de KPIs e percentual), ajustamos a query.
$filter_where_no_alias = str_replace('t.', '', $filter_where);
$filter_params_no_alias = $filter_params;

// --- 1. Totais de Receitas e Despesas (KPIs) ---
try {
    $stmt = $pdo->prepare("
        SELECT 
            SUM(CASE WHEN type = 'receita' THEN amount ELSE 0 END) AS total_receitas,
            SUM(CASE WHEN type = 'despesa' THEN amount ELSE 0 END) AS total_despesas
        FROM transactions
        $filter_where_no_alias
    ");
    $stmt->execute($filter_params_no_alias);
    $totals = $stmt->fetch(PDO::FETCH_ASSOC);
    $response['kpis'] = [
        'total_receitas' => round((float)$totals['total_receitas'], 2),
        'total_despesas' => round((float)$totals['total_despesas'], 2)
    ];
} catch (Exception $e) {
    $response['error_kpis'] = $e->getMessage();
}

// --- 2. Percentual por Tipo (Receita vs Despesa) ---
try {
    $stmt = $pdo->prepare("
        SELECT 
            type, 
            SUM(amount) AS total
        FROM transactions
        $filter_where_no_alias
        GROUP BY type
    ");
    $stmt->execute($filter_params_no_alias);
    $category_totals = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $total_geral = array_sum(array_column($category_totals, 'total'));
    $percentuais = [
        'receita' => ['total' => 0, 'percentual' => 0],
        'despesa' => ['total' => 0, 'percentual' => 0],
    ];

    foreach ($category_totals as $row) {
        $type = $row['type'];
        $total = (float)$row['total'];
        $percent = $total_geral > 0 ? round(($total / $total_geral) * 100, 2) : 0;
        $percentuais[$type] = [
            'total' => $total,
            'percentual' => $percent
        ];
    }

    // Adicionar os dados para o gráfico de rosca (donut chart)
    $response['percentual_por_tipo'] = [
        'receita' => $percentuais['receita'],
        'despesa' => $percentuais['despesa'],
    ];

} catch (Exception $e) {
    $response['error_percentual'] = $e->getMessage();
}

// --- 3. Receitas x Gastos Mensais (Gráfico de Linha) ---
try {
    $stmt = $pdo->prepare("
        SELECT 
            strftime('%Y-%m', event_date) AS mes_ano,
            strftime('%m', event_date) AS mes,
            SUM(CASE WHEN type = 'receita' THEN amount ELSE 0 END) AS receita_mensal,
            SUM(CASE WHEN type = 'despesa' THEN amount ELSE 0 END) AS despesa_mensal
        FROM transactions t
        $filter_where
        GROUP BY mes_ano
        ORDER BY mes_ano ASC
    ");
    $stmt->execute($filter_params);
    $monthly_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response['receitas_x_gastos'] = array_map(function($row) {
        $month_names = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $month_index = (int)$row['mes'] - 1;
        $month_abbr = $month_names[$month_index] ?? $row['mes'];

        return [
            'mes_ano' => $row['mes_ano'],
            'mes_abbr' => $month_abbr,
            'receita' => round((float)$row['receita_mensal'], 2),
            'despesa' => round((float)$row['despesa_mensal'], 2)
        ];
    }, $monthly_data);

} catch (Exception $e) {
    $response['error_monthly'] = $e->getMessage();
}

// --- 4. Gastos por Categoria (Seção DADOS) ---
try {
    $stmt = $pdo->prepare("
        SELECT 
            c.name AS categoria, 
            SUM(t.amount) AS total
        FROM transactions t
        JOIN categories c ON t.category_id = c.id
        $filter_where AND t.type = 'despesa'
        GROUP BY c.name
        ORDER BY total DESC
    ");
    $stmt->execute($filter_params);
    $response['gastos_por_categoria'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $response['error_gastos_categoria'] = $e->getMessage();
}

// --- 5. Lista de Transações (Seção TABELAS) ---
try {
    $stmt = $pdo->prepare("
        SELECT 
            t.event_date, 
            t.type, 
            t.amount, 
            c.name AS category_name, 
            t.description, 
            t.status
        FROM transactions t
        LEFT JOIN categories c ON t.category_id = c.id
        $filter_where
        ORDER BY t.event_date DESC
        LIMIT 50 
    ");
    $stmt->execute($filter_params);
    $response['transacoes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $response['filtered_months'] = $months_param; 
} catch (Exception $e) {
    $response['error_transacoes'] = $e->getMessage();
}

echo json_encode($response, JSON_PRETTY_PRINT);
?>
