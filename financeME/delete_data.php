<?php
session_start();
require __DIR__ . '/auth.php';
require_once __DIR__ . '/database.php';
header('Content-Type: application/json; charset=utf-8');
$uid = $_SESSION['user_id'] ?? 0;
if (!$uid) {
    echo json_encode(['ok' => false, 'error' => 'Acesso não autorizado.']);
    exit;
}
$target = $_POST['target'] ?? '';
$pdo = db();
try {
    $pdo->beginTransaction();
    $message = '';
    
    // Verificar se o usuário é admin (ID = 1) para permitir exclusão global
    $is_admin = ($uid === 1);
    
    switch ($target) {
        case 'transactions':
            if ($is_admin) {
                // Admin: Exclui lançamentos de TODAS as contas
                $stmt = $pdo->prepare("DELETE FROM transactions");
                $stmt->execute();
                $message = 'Todos os lançamentos de todas as contas foram excluídos.';
            } else {
                // Usuário comum: Exclui apenas seus lançamentos
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE user_id = ?");
                $stmt->execute([$uid]);
                $message = 'Todos os seus lançamentos foram excluídos.';
            }
            break;
            
        case 'categories':
            if ($is_admin) {
                // Admin: Exclui tudo relacionado a categorias de TODAS as contas
                $pdo->exec("DELETE FROM transactions");
                $pdo->exec("DELETE FROM budgets");
                $pdo->exec("DELETE FROM subcategories");
                $pdo->exec("DELETE FROM categories");
                $message = 'Todas as categorias, subcategorias e dados relacionados de todas as contas foram excluídos.';
            } else {
                // Usuário comum: Exclui apenas seus dados
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE user_id = ?");
                $stmt->execute([$uid]);
                $stmt = $pdo->prepare("DELETE FROM budgets WHERE user_id = ?");
                $stmt->execute([$uid]);
                $pdo->exec("DELETE FROM subcategories");
                $pdo->exec("DELETE FROM categories");
                $message = 'Todas as categorias e subcategorias foram excluídas.';
            }
            break;
            
        case 'institutions':
            // Instituições são globais para todas as contas
            $pdo->exec("DELETE FROM institutions");
            $message = 'Todas as instituições financeiras foram excluídas.';
            break;
            
        case 'cards':
            // Cartões são globais para todas as contas
            $pdo->exec("DELETE FROM cards");
            $message = 'Todos os cartões de crédito foram excluídos.';
            break;
            
        case 'all':
            if ($is_admin) {
                // Admin: Exclui ABSOLUTAMENTE TUDO de TODAS as contas
                $pdo->exec("DELETE FROM transactions");
                $pdo->exec("DELETE FROM budgets");
                $pdo->exec("DELETE FROM goals");
                $pdo->exec("DELETE FROM reset_codes");
                $pdo->exec("DELETE FROM subcategories");
                $pdo->exec("DELETE FROM categories");
                $pdo->exec("DELETE FROM cards");
                $pdo->exec("DELETE FROM institutions");
                
                // Resetar os auto-increments
                $pdo->exec("DELETE FROM sqlite_sequence");
                
                $message = 'Todos os dados de todas as contas (Lançamentos, Categorias, Subcategorias, Instituições, Cartões, Planejamentos, Metas e códigos de acesso) foram excluídos permanentemente.';
            } else {
                // Usuário comum: Exclui apenas seus dados pessoais
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE user_id = ?");
                $stmt->execute([$uid]);
                
                $stmt = $pdo->prepare("DELETE FROM budgets WHERE user_id = ?");
                $stmt->execute([$uid]);
                
                $stmt = $pdo->prepare("DELETE FROM goals WHERE user_id = ?");
                $stmt->execute([$uid]);
                
                $stmt = $pdo->prepare("DELETE FROM reset_codes WHERE user_id = ?");
                $stmt->execute([$uid]);
                
                // Limpa tabelas globais/suporte (afeta todos)
                $pdo->exec("DELETE FROM subcategories");
                $pdo->exec("DELETE FROM categories");
                $pdo->exec("DELETE FROM cards");
                $pdo->exec("DELETE FROM institutions");
                
                $message = 'Todos os seus dados pessoais foram excluídos.';
            }
            break;
            
        default:
            throw new Exception('Alvo de exclusão inválido.');
    }
    $pdo->commit();
    echo json_encode(['ok' => true, 'message' => $message]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
?>
