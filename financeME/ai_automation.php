<?php
require_once __DIR__ . '/database.php';

/**
 * Classe para automações inteligentes do FinanceME
 */
class FinanceAIAutomation {
    private $db;
    private $apiKey;

    public function __construct() {
        $this->db = db();
        $this->apiKey = getenv('OPENAI_API_KEY');
    }

    /**
     * Categoriza transações sem categoria usando IA
     */
    public function autoCategorizeTransactions($userId) {
        $st = $this->db->prepare("SELECT id, description FROM transactions WHERE user_id = ? AND category_id IS NULL");
        $st->execute([$userId]);
        $transactions = $st->fetchAll(PDO::FETCH_ASSOC);

        if (empty($transactions)) return 0;

        $categories = $this->db->query("SELECT id, name, type FROM categories")->fetchAll(PDO::FETCH_ASSOC);
        $catContext = "";
        foreach ($categories as $c) {
            $catContext .= "ID: {$c['id']}, Nome: {$c['name']}, Tipo: {$c['type']}\n";
        }

        $count = 0;
        foreach ($transactions as $t) {
            $prompt = "Dada a descrição de uma transação financeira: '{$t['description']}', e as seguintes categorias disponíveis:\n{$catContext}\nQual o ID da categoria mais adequada? Responda APENAS o número do ID.";
            
            $result = $this->callAI($prompt);
            $catId = (int)trim($result);

            if ($catId > 0) {
                $up = $this->db->prepare("UPDATE transactions SET category_id = ? WHERE id = ?");
                $up->execute([$catId, $t['id']]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Gera insights proativos baseados nos gastos recentes
     */
    public function getProactiveInsights($userId) {
        $st = $this->db->prepare("SELECT t.*, c.name as cat_name FROM transactions t LEFT JOIN categories c ON c.id = t.category_id WHERE t.user_id = ? ORDER BY event_date DESC LIMIT 20");
        $st->execute([$userId]);
        $data = $st->fetchAll(PDO::FETCH_ASSOC);

        $context = json_encode($data);
        $prompt = "Analise estes últimos lançamentos financeiros e me dê 2 insights curtos e práticos para economizar ou gerir melhor o dinheiro. Seja direto e use emojis. Dados: " . $context;
        
        return $this->callAI($prompt);
    }

    private function callAI($prompt) {
        if (!$this->apiKey) return "API Key não configurada.";

        $data = [
            'model' => 'gpt-4.1-mini',
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'temperature' => 0.3
        ];

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $this->apiKey]);
        $response = curl_exec($ch);
        $result = json_decode($response, true);
        
        return $result['choices'][0]['message']['content'] ?? "";
    }
}

// Se chamado via AJAX
if (isset($_GET['action']) && $_GET['action'] === 'get_insights') {
    session_start();
    $userId = $_SESSION['user_id'] ?? 0;
    if ($userId) {
        $automation = new FinanceAIAutomation();
        echo json_encode(['ok' => true, 'insight' => $automation->getProactiveInsights($userId)]);
    }
    exit;
}
?>
