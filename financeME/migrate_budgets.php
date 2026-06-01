<?php
require_once __DIR__ . '/database.php';
$db = db();

try {
    // 1. Verificar se a coluna subcategory_id já existe
    $res = $db->query("PRAGMA table_info(budgets)")->fetchAll(PDO::FETCH_ASSOC);
    $has_subcat = false;
    foreach ($res as $col) {
        if ($col['name'] === 'subcategory_id') {
            $has_subcat = true;
            break;
        }
    }

    if (!$has_subcat) {
        echo "Adicionando coluna subcategory_id à tabela budgets...\n";
        $db->exec("ALTER TABLE budgets ADD COLUMN subcategory_id INTEGER REFERENCES subcategories(id) ON DELETE CASCADE");
    } else {
        echo "Coluna subcategory_id já existe.\n";
    }

    echo "Migração concluída com sucesso.\n";
} catch (Exception $e) {
    echo "Erro na migração: " . $e->getMessage() . "\n";
}
