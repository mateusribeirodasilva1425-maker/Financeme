<?php
session_start();
require __DIR__ . '/auth.php';
require __DIR__ . '/database.php';
require __DIR__ . '/utils.php';

$db = db();
$uid = $_SESSION['user_id'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'create' || $action === 'update') {
        $name = $_POST['name'];
        $limit = (float)str_replace(['.', ','], ['', '.'], $_POST['limit_value']);
        $closing = $_POST['closing_day'] !== '' ? (int)$_POST['closing_day'] : null;
        $due = $_POST['due_day'] !== '' ? (int)$_POST['due_day'] : null;
        $inst = $_POST['institution_id'] ?: null;

        if ($action === 'create') {
            $st = $db->prepare("INSERT INTO cards (name, limit_value, closing_day, due_day, institution_id) VALUES (?,?,?,?,?)");
            $ok = $st->execute([$name, $limit, $closing, $due, $inst]);
        } else {
            $st = $db->prepare("UPDATE cards SET name=?, limit_value=?, closing_day=?, due_day=?, institution_id=? WHERE id=?");
            $ok = $st->execute([$name, $limit, $closing, $due, $inst, $id]);
        }
        echo json_encode(['ok' => $ok]);
        exit;
    }

    if ($action === 'delete') {
        $st = $db->prepare("DELETE FROM cards WHERE id=?");
        $ok = $st->execute([$id]);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // CORREÇÃO: get_invoice agora aceita filtros de data (date_from e date_to)
    // para exibir apenas os lançamentos do período filtrado em Lançamentos.
    // Se não forem informados, exibe todos os pendentes (comportamento padrão).
    if ($action === 'get_invoice') {
        $date_from = trim($_POST['date_from'] ?? '');
        $date_to   = trim($_POST['date_to']   ?? '');

        $sql = "SELECT t.*, c.name as cat_name 
                FROM transactions t 
                LEFT JOIN categories c ON c.id = t.category_id 
                WHERE t.card_id = ? AND t.status = 'Pendente'";
        $params = [$id];

        if ($date_from !== '') {
            $sql .= " AND t.event_date >= ?";
            $params[] = $date_from;
        }
        if ($date_to !== '') {
            $sql .= " AND t.event_date <= ?";
            $params[] = $date_to;
        }

        $sql .= " ORDER BY t.event_date ASC";

        $st = $db->prepare($sql);
        $st->execute($params);
        $items = $st->fetchAll(PDO::FETCH_ASSOC);

        // Calcular total do período filtrado
        $total_filtered = array_sum(array_column($items, 'amount'));

        echo json_encode([
            'ok'             => true,
            'items'          => $items,
            'total_filtered' => $total_filtered,
            'date_from'      => $date_from,
            'date_to'        => $date_to,
        ]);
        exit;
    }

    // CORREÇÃO: pay_invoice agora aceita filtros de data para pagar apenas
    // os lançamentos do período filtrado.
    if ($action === 'pay_invoice') {
        $date_from = trim($_POST['date_from'] ?? '');
        $date_to   = trim($_POST['date_to']   ?? '');

        $sql = "UPDATE transactions SET status = 'Concluído', effective_date = ? 
                WHERE card_id = ? AND status = 'Pendente'";
        $params = [date('Y-m-d'), $id];

        if ($date_from !== '') {
            $sql .= " AND event_date >= ?";
            $params[] = $date_from;
        }
        if ($date_to !== '') {
            $sql .= " AND event_date <= ?";
            $params[] = $date_to;
        }

        $st = $db->prepare($sql);
        $ok = $st->execute($params);
        echo json_encode(['ok' => $ok]);
        exit;
    }
}

$cards = $db->query("SELECT c.*, i.name as inst_name FROM cards c LEFT JOIN institutions i ON i.id = c.institution_id ORDER BY c.name ASC")->fetchAll(PDO::FETCH_ASSOC);
$institutions = $db->query("SELECT * FROM institutions ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/header.php';
?>


<div class="p-6 max-w-7xl mx-auto">
    <div class="flex justify-between items-center mb-8">
    <h2 style="font-size: 9em; position: relative; left: -29px; top: -25px;">
  Cartões
</h2>
<button onclick="openCardModal()" class="bg-primary text-white px-6 py-2.5 rounded-xl font-bold shadow-lg hover:bg-opacity-90 transition-all flex items-center gap-2">
            <i class="fa-solid fa-plus"></i>
        </button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach($cards as $card): 
            $st = $db->prepare("SELECT SUM(amount) FROM transactions WHERE card_id = ? AND status = 'Pendente'");
            $st->execute([$card['id']]);
            $spent = $st->fetchColumn() ?: 0;
            $available = $card['limit_value'] - $spent;
            $perc = $card['limit_value'] > 0 ? ($spent / $card['limit_value']) * 100 : 0;
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden hover:shadow-md transition-shadow">
            <div class="p-6">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <h3 class="text-xl font-bold text-gray-800"><?= htmlspecialchars($card['name']) ?></h3>
                        <p class="text-sm text-gray-500"><?= htmlspecialchars($card['inst_name'] ?: 'Sem Instituição') ?></p>
                    </div>
                    <div class="flex gap-2">
                        <button onclick='editCard(<?= json_encode($card) ?>)' class="text-blue-500 hover:bg-blue-50 p-2 rounded-lg transition-colors">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </button>
                        <button onclick="deleteCard(<?= $card['id'] ?>)" class="text-red-500 hover:bg-red-50 p-2 rounded-lg transition-colors">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                </div>

                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between text-sm mb-1">
                            <span class="text-gray-500">Limite Utilizado</span>
                            <span class="font-semibold text-gray-700">R$ <?= number_format($spent, 2, ',', '.') ?></span>
                        </div>
                        <div class="w-full bg-gray-100 rounded-full h-2">
                            <div class="<?= $perc > 90 ? 'bg-red-500' : 'bg-vivid' ?> h-2 rounded-full" style="width: <?= min(100, $perc) ?>%"></div>
                        </div>
                        <div class="flex justify-between text-xs mt-1 text-gray-400">
                            <span>Disponível: R$ <?= number_format($available, 2, ',', '.') ?></span>
                            <span>Total: R$ <?= number_format($card['limit_value'], 2, ',', '.') ?></span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4 pt-4 border-t border-gray-50">
                        <div>
                            <p class="text-xs text-gray-400 uppercase font-bold">Fechamento</p>
                            <p class="text-sm font-semibold text-gray-700">Dia <?= $card['closing_day'] ?></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 uppercase font-bold">Vencimento</p>
                            <p class="text-sm font-semibold text-gray-700">Dia <?= $card['due_day'] ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="bg-gray-50 px-6 py-4 flex justify-between items-center border-t border-gray-100">
                <button onclick="viewInvoice(<?= $card['id'] ?>, '<?= htmlspecialchars($card['name']) ?>')" class="text-sm font-bold text-primary hover:underline flex items-center gap-1">
                    <i class="fa-solid fa-file-invoice"></i> Ver Fatura
                </button>
                <span class="text-lg font-bold text-vivid">R$ <?= number_format($spent, 2, ',', '.') ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Modal Fatura Detalhada -->
<div id="invoiceModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-2xl transform transition-all">
        <div class="flex items-center justify-between p-6 border-b border-gray-100">
            <div>
                <h3 id="invoiceTitle" class="text-xl font-bold text-gray-800">Fatura do Cartão</h3>
                <p id="invoiceSubtitle" class="text-sm text-gray-500">Lançamentos pendentes</p>
            </div>
            <button onclick="closeInvoiceModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>

        <div class="p-6 max-h-[60vh] overflow-y-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="text-xs font-bold text-gray-400 uppercase border-b border-gray-100">
                        <th class="pb-3">Data</th>
                        <th class="pb-3">Descrição</th>
                        <th class="pb-3">Categoria</th>
                        <th class="pb-3 text-right">Valor</th>
                    </tr>
                </thead>
                <tbody id="invoiceItems" class="text-sm text-gray-700">
                    <!-- Itens via JS -->
                </tbody>
            </table>
        </div>

        <div class="p-6 bg-gray-50 rounded-b-xl flex justify-between items-center">
            <div>
                <p class="text-xs text-gray-400 uppercase font-bold">Total da Fatura</p>
                <p id="invoiceTotal" class="text-2xl font-bold text-vivid">R$ 0,00</p>
            </div>
            <div class="flex gap-3">
                <button onclick="closeInvoiceModal()" class="px-6 py-2.5 text-gray-600 font-semibold hover:bg-gray-200 rounded-lg transition-all">Fechar</button>
                <button id="btnPayInvoice" class="px-8 py-2.5 bg-primary text-white rounded-lg font-bold shadow-lg hover:bg-opacity-90 transition-all">Pagar Fatura</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Cartão (Existente) -->
<div id="cardModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-md transform transition-all">
        <div class="flex items-center justify-between p-6 border-b border-gray-100">
            <h3 id="modalTitle" class="text-xl font-bold text-gray-800">Novo Cartão</h3>
            <button onclick="closeCardModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>

        <form id="cardForm" class="p-6 space-y-4">
            <input type="hidden" name="id" id="card_id">
            <input type="hidden" name="action" id="card_action" value="create">

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nome do Cartão</label>
                <input type="text" name="name" id="card_name" required class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Instituição</label>
                <select name="institution_id" id="card_inst" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">Selecione</option>
                    <?php foreach($institutions as $inst): ?>
                        <option value="<?= $inst['id'] ?>"><?= htmlspecialchars($inst['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Limite Total</label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">R$</span>
                    <input type="text" name="limit_value" id="card_limit" placeholder="0,00" class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Dia Fechamento</label>
                    <input type="number" name="closing_day" id="card_closing" min="1" max="31" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Dia Vencimento</label>
                    <input type="number" name="due_day" id="card_due" min="1" max="31" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>

            <div class="flex justify-end gap-3 pt-4">
                <button type="button" onclick="closeCardModal()" class="px-4 py-2 text-gray-600 hover:bg-gray-100 rounded-lg font-semibold">Cancelar</button>
                <button type="submit" class="px-6 py-2 bg-primary text-white rounded-lg font-bold shadow-md hover:bg-opacity-90 transition-all">Salvar</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentCardId = null;
// Filtros de data passados via URL (vindos de Lançamentos)
let invoiceDateFrom = '';
let invoiceDateTo   = '';

// CORREÇÃO: viewInvoice agora aceita e passa filtros de data
function viewInvoice(id, name, dateFrom, dateTo) {
    currentCardId = id;
    invoiceDateFrom = dateFrom || '';
    invoiceDateTo   = dateTo   || '';

    document.getElementById('invoiceTitle').textContent = `Fatura: ${name}`;

    // Exibir período filtrado no subtítulo
    const subtitle = document.getElementById('invoiceSubtitle');
    if (invoiceDateFrom && invoiceDateTo) {
        const df = new Date(invoiceDateFrom + 'T00:00:00').toLocaleDateString('pt-BR');
        const dt = new Date(invoiceDateTo   + 'T00:00:00').toLocaleDateString('pt-BR');
        subtitle.textContent = `Lançamentos pendentes de ${df} a ${dt}`;
    } else if (invoiceDateFrom) {
        const df = new Date(invoiceDateFrom + 'T00:00:00').toLocaleDateString('pt-BR');
        subtitle.textContent = `Lançamentos pendentes a partir de ${df}`;
    } else {
        subtitle.textContent = 'Todos os lançamentos pendentes';
    }

    document.getElementById('invoiceModal').classList.remove('hidden');
    document.getElementById('invoiceModal').classList.add('flex');
    
    const fd = new FormData();
    fd.append('action', 'get_invoice');
    fd.append('id', id);
    if (invoiceDateFrom) fd.append('date_from', invoiceDateFrom);
    if (invoiceDateTo)   fd.append('date_to',   invoiceDateTo);
    
    fetch('cards.php', { method: 'POST', body: fd })
    .then(res => res.json())
    .then(data => {
        const tbody = document.getElementById('invoiceItems');
        tbody.innerHTML = '';
        let total = 0;
        
        if (!data.items || data.items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; padding: 20px; color: #999;">Nenhum lançamento pendente encontrado para o período selecionado.</td></tr>';
            document.getElementById('invoiceTotal').textContent = 'R$ 0,00';
            document.getElementById('btnPayInvoice').onclick = null;
            return;
        }

        data.items.forEach(item => {
            total += parseFloat(item.amount);
            const dateStr = item.event_date
                ? new Date(item.event_date + 'T00:00:00').toLocaleDateString('pt-BR')
                : '-';
            const row = `
                <tr class="border-b border-gray-50">
                    <td class="py-3">${dateStr}</td>
                    <td class="py-3 font-medium">${item.description || 'Sem descrição'}</td>
                    <td class="py-3"><span class="px-2 py-1 bg-gray-100 rounded text-xs">${item.cat_name || 'Geral'}</span></td>
                    <td class="py-3 text-right font-bold">R$ ${parseFloat(item.amount).toLocaleString('pt-BR', {minimumFractionDigits: 2})}</td>
                </tr>
            `;
            tbody.innerHTML += row;
        });
        
        document.getElementById('invoiceTotal').textContent = `R$ ${total.toLocaleString('pt-BR', {minimumFractionDigits: 2})}`;
        document.getElementById('btnPayInvoice').onclick = () => payInvoice(id);
    });
}

function payInvoice(id) {
    if (!confirm('Deseja marcar os lançamentos desta fatura como pagos?')) return;
    const fd = new FormData();
    fd.append('action', 'pay_invoice');
    fd.append('id', id);
    if (invoiceDateFrom) fd.append('date_from', invoiceDateFrom);
    if (invoiceDateTo)   fd.append('date_to',   invoiceDateTo);
    
    fetch('cards.php', { method: 'POST', body: fd })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            alert('Fatura paga com sucesso!');
            window.location.href = 'transactions.php';
        }
    });
}

function closeInvoiceModal() {
    document.getElementById('invoiceModal').classList.add('hidden');
    document.getElementById('invoiceModal').classList.remove('flex');
}

function openCardModal() {
    document.getElementById('cardModal').classList.remove('hidden');
    document.getElementById('cardModal').classList.add('flex');
    setTimeout(() => { document.getElementById('card_name').focus(); }, 100);
    document.getElementById('cardForm').reset();
    document.getElementById('card_id').value = '';
    document.getElementById('card_action').value = 'create';
    document.getElementById('modalTitle').textContent = 'Novo Cartão';
}

function closeCardModal() {
    document.getElementById('cardModal').classList.add('hidden');
    document.getElementById('cardModal').classList.remove('flex');
}

function editCard(card) {
    openCardModal();
    document.getElementById('modalTitle').textContent = 'Editar Cartão';
    document.getElementById('card_id').value = card.id;
    document.getElementById('card_action').value = 'update';
    document.getElementById('card_name').value = card.name;
    document.getElementById('card_inst').value = card.institution_id;
    document.getElementById('card_limit').value = parseFloat(card.limit_value).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
    document.getElementById('card_closing').value = card.closing_day;
    document.getElementById('card_due').value = card.due_day;
}

function deleteCard(id) {
    if (!confirm('Deseja realmente excluir este cartão?')) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fetch('cards.php', { method: 'POST', body: fd })
    .then(res => res.json())
    .then(data => { if(data.ok) location.reload(); });
}

document.getElementById('card_limit').addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value) {
        value = (parseInt(value) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    e.target.value = value;
});

document.getElementById('cardForm').addEventListener('submit', function(e) {
    e.preventDefault();
    fetch('cards.php', { method: 'POST', body: new FormData(this) })
    .then(res => res.json())
    .then(data => { if(data.ok) location.reload(); else alert('Erro ao salvar'); });
});

// CORREÇÃO: Lógica para filtro automático dinâmico com suporte a date_from e date_to
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const filterDesc  = urlParams.get('filter');
    const cardId      = urlParams.get('card_id');
    const institution = urlParams.get('institution');
    const dateFrom    = urlParams.get('date_from') || '';
    const dateTo      = urlParams.get('date_to')   || '';
    
    const cards = document.querySelectorAll('.bg-white.rounded-2xl.shadow-sm');
    let found = false;
    
    cards.forEach(card => {
        const name = card.querySelector('h3').textContent.toLowerCase();
        const inst = card.querySelector('p.text-sm.text-gray-500').textContent.toLowerCase();
        
        let shouldOpen = false;
        let matchedCardId = null;
        let matchedCardName = '';
        
        // Se tem card_id, procura pelo ID específico
        if (cardId) {
            const btnInvoice = card.querySelector('button[onclick^="viewInvoice"]');
            if (btnInvoice) {
                const onclickAttr = btnInvoice.getAttribute('onclick');
                if (onclickAttr.includes('viewInvoice(' + cardId + ',') || onclickAttr.includes('viewInvoice(' + cardId + ')')) {
                    shouldOpen = true;
                    matchedCardId = parseInt(cardId);
                    matchedCardName = card.querySelector('h3').textContent.trim();
                }
            }
        }
        // Se tem filtro de descrição, procura por correspondência no nome ou instituição
        else if (filterDesc) {
            const filterLower = filterDesc.toLowerCase();
            if (name.includes(filterLower) || inst.includes(filterLower)) {
                shouldOpen = true;
                const btnInvoice = card.querySelector('button[onclick^="viewInvoice"]');
                if (btnInvoice) {
                    const match = btnInvoice.getAttribute('onclick').match(/viewInvoice\((\d+)/);
                    if (match) matchedCardId = parseInt(match[1]);
                }
                matchedCardName = card.querySelector('h3').textContent.trim();
            }
        }
        // Se tem filtro de instituição, procura por correspondência
        else if (institution) {
            const instLower = institution.toLowerCase();
            if (inst.includes(instLower)) {
                shouldOpen = true;
                const btnInvoice = card.querySelector('button[onclick^="viewInvoice"]');
                if (btnInvoice) {
                    const match = btnInvoice.getAttribute('onclick').match(/viewInvoice\((\d+)/);
                    if (match) matchedCardId = parseInt(match[1]);
                }
                matchedCardName = card.querySelector('h3').textContent.trim();
            }
        }
        
        if (shouldOpen && matchedCardId !== null) {
            // Destaca o cartão
            card.style.border = '2px solid #f44336';
            card.style.backgroundColor = '#fff5f5';
            
            // Rola até o cartão
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
            
            // CORREÇÃO: Abre a fatura passando os filtros de data
            setTimeout(() => {
                viewInvoice(matchedCardId, matchedCardName, dateFrom, dateTo);
            }, 800);

            found = true;
        }
    });
    
    if (!found && (filterDesc || cardId || institution)) {
        console.log('Cartão não encontrado para o filtro: ' + (filterDesc || cardId || institution));
    }
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
