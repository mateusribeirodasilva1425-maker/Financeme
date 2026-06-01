<?php require __DIR__ . '/auth.php'; require __DIR__ . '/database.php'; require __DIR__ . '/utils.php'; 
$db=db(); $uid=$_SESSION['user_id'];

include __DIR__ . '/header.php'; ?>

<div class="container">
    <div class="header">
        <div class="tabs">
        </div>
    </div>

    <div class="content">
        <div class="tab-content active" id="settings">
        <h2 style="font-size: 9em; position: relative; left: 30px;">
    Configurações
</h2>
            <p>Aqui você pode gerenciar configurações avançadas do seu sistema financeiro.</p>

            <div class="card" style="margin-top: 20px; padding: 20px; border: 1px solid #ffcccc; background-color: #fff0f0;">
                <h3>Exclusão de Dados</h3>
                <p><strong>ATENÇÃO:</strong> Esta é uma área sensível. A exclusão de dados é irreversível.</p>
                <button id="btnDeleteAllData" class="btn danger" style="background-color: #dc3545; border-color: #dc3545;"><i class="fa fa-trash"></i> Excluir Dados</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnDeleteAllData = document.getElementById('btnDeleteAllData');

    if (btnDeleteAllData) {
        btnDeleteAllData.addEventListener('click', async function() {
            const options = [
                { value: 'transactions', label: 'Lançamentos' },
                { value: 'categories', label: 'Categorias e Subcategorias' },
                { value: 'institutions', label: 'Instituições Financeiras' },
                { value: 'cards', label: 'Cartões de Crédito' },
                { value: 'all', label: 'TODOS os Dados (Lançamentos, Categorias, Instituições, Cartões, Planejamentos e Metas)' }
            ];

            let message = "Selecione o tipo de dados que deseja excluir permanentemente:\n\n";
            options.forEach((opt, index) => {
                message += `${index + 1}. ${opt.label}\n`;
            });
            message += "\nDigite o número correspondente à sua escolha:";

            const choice = prompt(message);
            if (!choice) return;

            const index = parseInt(choice) - 1;
            if (isNaN(index) || index < 0 || index >= options.length) {
                alert("Opção inválida.");
                return;
            }

            const selectedOption = options[index];
            const confirmMessage = `ATENÇÃO: Você tem certeza que deseja excluir TODOS os dados de ${selectedOption.label}? Esta ação é irreversível. Digite 'CONFIRMAR' para prosseguir.`;
            const confirmation = prompt(confirmMessage);

            if (confirmation !== 'CONFIRMAR' && confirmation !== 'CONFIRMA') {
                alert("Exclusão cancelada.");
                return;
            }

            // Enviar requisição para o endpoint de exclusão
            const endpoint = 'delete_data.php';
            const data = new FormData();
            data.append('target', selectedOption.value);

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    body: data
                });
                const result = await response.json();

                if (result.ok) {
                    alert(result.message || `Dados de ${selectedOption.label} excluídos com sucesso!`);
                    window.location.reload();
                } else {
                    alert(`Erro ao excluir dados de ${selectedOption.label}: ${result.error || 'Erro desconhecido'}`);
                }
            } catch (error) {
                alert("Erro de comunicação com o servidor ao tentar excluir os dados.");
                console.error('Erro de exclusão:', error);
            }
        });
    }
});
</script>
