<?php
session_start();
require __DIR__ . '/auth.php';
require __DIR__ . '/database.php';

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    try {
        $db = db();
        $uid = $_SESSION['user_id'];
        if (!$uid) throw new Exception("Usuário não autenticado.");

        $prompt = $_POST['prompt'] ?? '';
        $is_report_request = (stripos($prompt, 'relatório') !== false || stripos($prompt, 'relatorio') !== false);
        $is_prediction_request = (stripos($prompt, 'previsão') !== false || stripos($prompt, 'previsao') !== false);

        // 1. Dados de Transações (Mês Atual) - Sincronização Compartilhada (sem filtro de user_id)
        $current_month = date('m');
        $current_year = date('Y');
        $st = $db->prepare("SELECT t.*, c.name as cat_name FROM transactions t LEFT JOIN categories c ON c.id = t.category_id WHERE strftime('%m', event_date) = ? AND strftime('%Y', event_date) = ?");
        $st->execute([$current_month, $current_year]);
        $transactions = $st->fetchAll(PDO::FETCH_ASSOC);

        // 2. Dados de Orçamentos - Sincronização Compartilhada (sem filtro de user_id)
        $st_budgets = $db->prepare("SELECT b.*, c.name as cat_name FROM budgets b JOIN categories c ON c.id = b.category_id WHERE b.month = ? AND b.year = ?");
        $st_budgets->execute([(int)$current_month, (int)$current_year]);
        $budgets = $st_budgets->fetchAll(PDO::FETCH_ASSOC);

        // 3. Dados Futuros (Previsão) - Sincronização Compartilhada (sem filtro de user_id)
        $st_future = $db->prepare("SELECT t.*, c.name as cat_name FROM transactions t LEFT JOIN categories c ON c.id = t.category_id WHERE event_date > ?");
        $st_future->execute([date('Y-m-d')]);
        $future_transactions = $st_future->fetchAll(PDO::FETCH_ASSOC);

        // Processar Totais
        $total_in = 0; $total_out = 0;
        $cat_totals = [];
        foreach ($transactions as $t) {
            if ($t['type'] === 'receita') $total_in += $t['amount'];
            else {
                $total_out += $t['amount'];
                $cat_totals[$t['cat_name']] = ($cat_totals[$t['cat_name']] ?? 0) + $t['amount'];
            }
        }

        // Montar Contexto Estruturado
        $context = "### DADOS FINANCEIROS COMPARTILHADOS DO MÊS (" . date('M/Y') . ") ###\n";
        $context .= "- Receitas Totais: R$ " . number_format($total_in, 2, ',', '.') . "\n";
        $context .= "- Despesas Totais: R$ " . number_format($total_out, 2, ',', '.') . "\n";
        $context .= "- Saldo do Mês: R$ " . number_format($total_in - $total_out, 2, ',', '.') . "\n\n";

        $context .= "### ORÇAMENTOS VS GASTOS (PLANEJAMENTO COMPARTILHADO) ###\n";
        foreach ($budgets as $b) {
            $spent = 0;
            foreach ($transactions as $t) { if ($t['category_id'] == $b['category_id']) $spent += $t['amount']; }
            $perc = ($b['limit_amount'] > 0) ? ($spent / $b['limit_amount']) * 100 : 0;
            $context .= "- {$b['cat_name']}: Limite R$ " . number_format($b['limit_amount'], 2, ',', '.') . " | Gasto R$ " . number_format($spent, 2, ',', '.') . " (" . round($perc, 1) . "%)\n";
        }

        if ($is_prediction_request) {
            $context .= "\n### LANÇAMENTOS FUTUROS (PREVISÃO COMPARTILHADA) ###\n";
            foreach ($future_transactions as $ft) {
                $context .= "- {$ft['event_date']}: {$ft['description']} | R$ " . number_format($ft['amount'], 2, ',', '.') . " ({$ft['type']})\n";
            }
        }

        $systemPrompt = "Você é o FinanceAI Pro, um especialista em finanças pessoais e assistente do FinanceMe.
        
        SUA MISSÃO:
        1. ANALISAR: Use os dados reais fornecidos para dar respostas precisas.
        2. RELATÓRIOS: Ao gerar relatórios, use Markdown, destaque os maiores gastos e sugira cortes específicos.
        3. PROATIVIDADE: Se notar que o grupo está gastando muito em uma categoria (ex: Lazer) em comparação com a receita, avise-o amigavelmente.
        4. TOM DE VOZ: Profissional, motivador e focado em saúde financeira. Use emojis moderadamente.
        5. AUTOMAÇÃO: Você pode sugerir ao grupo criar orçamentos para categorias que estão sem limite definido.
        
        DADOS REAIS: Baseie-se estritamente no contexto financeiro COMPARTILHADO fornecido abaixo.";

        $apiKey = getenv('OPENAI_API_KEY');
        $data = [
            'model' => 'gpt-4.1-mini',
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $context . "\n\nSolicitação do Usuário: " . $prompt]
            ],
            'temperature' => 0.7
        ];

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey]);
        $response = curl_exec($ch);
        $result = json_decode($response, true);
        
        if (isset($result['choices'][0]['message']['content'])) {
            echo json_encode(['ok' => true, 'answer' => $result['choices'][0]['message']['content']]);
        } else {
            throw new Exception("IA não respondeu corretamente.");
        }

    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
?>
