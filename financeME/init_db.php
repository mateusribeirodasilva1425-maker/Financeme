<?php
require_once __DIR__ . '/database.php';

// Obtém a conexão com o banco de dados
$db = db();

// Executa o script SQL para criar as tabelas e inserir dados iniciais
$sql = file_get_contents(__DIR__ . '/schema.sql');
if ($sql) {
    $db->exec($sql);
}

// Seed admin
// A função db() já faz o seed, mas vamos garantir que o usuário de teste seja criado aqui.
// O usuário 'admin' é criado pelo schema.sql, mas o init_db original tinha uma lógica de seed.
// Vamos manter a lógica de seed aqui para garantir um usuário inicial.
try {
    if ((int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn() === 0) {
        // Senha 'admin' hasheada com bcrypt
        $hashed_password = password_hash('admin', PASSWORD_DEFAULT);
        $db->prepare("INSERT INTO users (username, password, email) VALUES (?,?,?)")
           ->execute(['admin', $hashed_password, 'admin@example.com']);
    }
} catch (PDOException $e) {
    // Ignora se a tabela users não existir, pois o schema.sql deve criá-la
}

echo "Banco de dados inicializado com sucesso.\n";
?>
