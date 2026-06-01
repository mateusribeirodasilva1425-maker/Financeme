<?php
session_start();
require __DIR__ . '/auth.php';
require __DIR__ . '/database.php';
require __DIR__ . '/utils.php';

$db = db();
$uid = $_SESSION['user_id'] ?? 0;
if (!$uid) {
    header('Location: index.php');
    exit;
}

// --- API AJAX ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $id = (int)($_POST['id'] ?? 0);

    // Listagem — sem filtro por user_id (todos os usuários veem todos os lançamentos)
    if ($action === 'list') {
        $id_search    = trim($_POST['id_search'] ?? '');
        $desc         = $_POST['desc'] ?? '';
        $cat_type     = $_POST['category_type'] ?? '';
        $cat          = $_POST['category_id'] ?? '';
        $subcat       = $_POST['subcategory_id'] ?? '';
        $inst         = $_POST['institution_id'] ?? '';
        $card         = $_POST['card_id'] ?? '';
        $status       = $_POST['status'] ?? '';
        $date_from    = $_POST['date_from'] ?? '';
        $date_to      = $_POST['date_to'] ?? '';
        $page         = max(1, (int)($_POST['page'] ?? 1));
        $perPage      = max(1, (int)($_POST['perPage'] ?? 150));
        $offset       = ($page - 1) * $perPage;

        $where  = "WHERE 1=1";
        $params = [];

        if ($id_search !== '') {
            $where .= " AND t.id = ?";
            $params[] = $id_search;
        } else {
            if ($desc !== '')      { $where .= " AND t.description LIKE ?"; $params[] = "%$desc%"; }
            if ($cat_type !== '')  { $where .= " AND c.type = ?";           $params[] = $cat_type; }
            if ($cat !== '')       { $where .= " AND t.category_id = ?";    $params[] = $cat; }
            if ($subcat !== '')    { $where .= " AND t.subcategory_id = ?"; $params[] = $subcat; }
            if ($inst !== '')      { $where .= " AND t.institution_id = ?"; $params[] = $inst; }
            if ($card !== '')      { $where .= " AND t.card_id = ?";        $params[] = $card; }
            if ($status !== '')    { $where .= " AND t.status = ?";         $params[] = $status; }
            if ($date_from !== '') { $where .= " AND t.effective_date >= ?";    $params[] = $date_from; }
            if ($date_to !== '')   { $where .= " AND t.effective_date <= ?";    $params[] = $date_to; }
        }

        $countSt = $db->prepare("SELECT COUNT(*), SUM(CASE WHEN t.type = 'receita' THEN t.amount ELSE -t.amount END) AS total_amount
                                  FROM transactions t
                                  LEFT JOIN categories c ON c.id = t.category_id
                                  $where");
        $countSt->execute($params);
        $countResult  = $countSt->fetch(PDO::FETCH_ASSOC);
        $total        = $countResult['COUNT(*)'];
        $totalAmount  = $countResult['total_amount'] ?? 0;

        // Suporte a ordenacao personalizada
        $sort_column = $_POST['sort_column'] ?? '';
        $sort_direction = strtoupper($_POST['sort_direction'] ?? 'ASC');
        if (!in_array($sort_direction, ['ASC', 'DESC'])) $sort_direction = 'ASC';
        
        $order_by = "ORDER BY t.event_date DESC, t.id DESC";
        if ($sort_column && in_array($sort_column, ['event_date', 'effective_date', 'category_id', 'subcategory_id', 'institution_id', 'card_id', 'description', 'amount', 'status'])) {
            $order_by = "ORDER BY t.$sort_column $sort_direction, t.id DESC";
        }
        
        $sql = "SELECT t.*, c.name cat_name, sc.name subcat_name, i.name inst_name, ca.name card_name
                FROM transactions t
                LEFT JOIN categories c ON c.id = t.category_id
                LEFT JOIN institutions i ON i.id = t.institution_id
                LEFT JOIN cards ca ON ca.id = t.card_id
                LEFT JOIN subcategories sc ON sc.id = t.subcategory_id
                $where
                $order_by
                LIMIT $perPage OFFSET $offset";

        $st = $db->prepare($sql);
        $st->execute($params);
        $items = $st->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['ok' => true, 'items' => $items, 'total' => $total, 'totalAmount' => $totalAmount, 'page' => $page, 'perPage' => $perPage]);
        exit;
    }

    // Obter dados de 1 lançamento (sem filtro de user_id para permitir edição compartilhada)
    if ($action === 'get') {
        $st = $db->prepare("SELECT * FROM transactions WHERE id=?");
        $st->execute([$id]);
        $data = $st->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => (bool)$data, 'data' => $data]);
        exit;
    }

    // Excluir lançamento individual ou múltiplos
    if ($action === 'delete') {
        $ids = $_POST['ids'] ?? [$id];
        if (!is_array($ids)) $ids = [$ids];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("DELETE FROM transactions WHERE id IN ($placeholders)");
        $ok = $st->execute($ids);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // Excluir todos os lançamentos
    if ($action === 'delete_all') {
        $st = $db->prepare("DELETE FROM transactions WHERE user_id=?");
        $ok = $st->execute([$uid]);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // Criar Lançamento Complexo (Parcelado/Recorrente)
    if ($action === 'create_complex') {
        $type           = $_POST['type'];
        $mode           = $_POST['mode'];
        $amount         = (float)str_replace(['.', ','], ['', '.'], $_POST['amount']);
        $event_date     = $_POST['event_date'];
        $effective_date = $_POST['effective_date'];
        $category_id    = $_POST['category_id'] ?: null;
        $subcategory_id = $_POST['subcategory_id'] ?: null;
        $institution_id = $_POST['institution_id'] ?: null;
        $card_id        = $_POST['card_id'] ?: null;
        $description    = $_POST['description'] ?? '';
        $installments   = (int)($_POST['installments'] ?? 1);
        $frequency      = $_POST['frequency'] ?? 'mensal';

        // Verificação de Limite do Cartão
        if ($type === 'despesa' && $card_id) {
            $st_card = $db->prepare("SELECT limit_value, name FROM cards WHERE id = ?");
            $st_card->execute([$card_id]);
            $card_info = $st_card->fetch(PDO::FETCH_ASSOC);
            if ($card_info) {
                $st_spent = $db->prepare("SELECT SUM(amount) FROM transactions WHERE card_id = ? AND status = 'Pendente'");
                $st_spent->execute([$card_id]);
                $spent = $st_spent->fetchColumn() ?: 0;
                $total_new_expense = $amount * ($mode === 'parcelado' ? $installments : 1);
                if (($spent + $total_new_expense) > $card_info['limit_value']) {
                    echo json_encode(['ok' => false, 'error' => "Limite insuficiente no cartão {$card_info['name']}. Disponível: R$ " . number_format($card_info['limit_value'] - $spent, 2, ',', '.')]);
                    exit;
                }
            }
        }

        $db->beginTransaction();
        try {
            for ($i = 0; $i < ($mode === 'parcelado' ? $installments : 12); $i++) {
                $current_event     = $event_date;
                $current_effective = date('Y-m-d', strtotime("$effective_date +$i month"));
                $desc = $description . ($mode === 'parcelado' ? " (" . ($i+1) . "/$installments)" : "");
                $st = $db->prepare("INSERT INTO transactions (user_id, type, amount, event_date, effective_date, category_id, subcategory_id, institution_id, card_id, description, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                $st->execute([$uid, $type, $amount, $current_event, $current_effective, $category_id, $subcategory_id, $institution_id, $card_id, $desc, 'Pendente']);
            }
            $db->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Obter dados antigos se for update
    $oldData = null;
    if ($id && $action === 'update') {
        $st_old = $db->prepare("SELECT * FROM transactions WHERE id=?");
        $st_old->execute([$id]);
        $oldData = $st_old->fetch(PDO::FETCH_ASSOC);
        if (!$oldData) {
            echo json_encode(['ok' => false, 'error' => 'Lançamento não encontrado']);
            exit;
        }
    }

    // Atualização apenas de status
    if ($action === 'update' && isset($_POST['status']) && count(array_filter(array_keys($_POST), function($k) { return in_array($k, ['action', 'id', 'status']); })) === 3 && count($_POST) === 3) {
        $status = $_POST['status'];
        $st = $db->prepare("UPDATE transactions SET status=? WHERE id=?");
        $ok = $st->execute([$status, $id]);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // Validações para create ou update com outros campos
    $category_id    = isset($_POST['category_id'])    ? ($_POST['category_id'] ?: null)    : null;
    $subcategory_id = isset($_POST['subcategory_id']) ? ($_POST['subcategory_id'] ?: null) : null;
    $institution_id = isset($_POST['institution_id']) ? ($_POST['institution_id'] ?: null) : null;
    $card_id        = isset($_POST['card_id'])        ? ($_POST['card_id'] ?: null)        : null;
    $status         = $_POST['status'] ?? 'Pendente';
    $description    = trim($_POST['description'] ?? '');

    // Converte valor — aceita tanto "1234.56" quanto "1.234,56"
    $raw_amount = $_POST['amount'] ?? '0';
    if (strpos($raw_amount, ',') !== false) {
        $amount = (float)str_replace(['.', ','], ['', '.'], $raw_amount);
    } else {
        $amount = (float)$raw_amount;
    }

    $event_date     = $_POST['event_date'] ?? '';
    $effective_date = $_POST['effective_date'] ?: null;

    if ($amount <= 0) { echo json_encode(['ok' => false, 'error' => 'Valor deve ser maior que zero']); exit; }
    if (!$event_date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $event_date)) { echo json_encode(['ok' => false, 'error' => 'Data do Evento inválida']); exit; }

    // Determinar o tipo (receita/despesa) a partir da categoria ou manter o original
    $type = null;
    if ($category_id) {
        $catType = $db->prepare("SELECT type FROM categories WHERE id=?");
        $catType->execute([$category_id]);
        $type = $catType->fetchColumn();
    }
    if (!$type && $oldData) {
        $type = $oldData['type'];
    }
    if (!$type) { echo json_encode(['ok' => false, 'error' => 'Categoria inválida ou não encontrada']); exit; }

    // Se for update e algum campo não foi enviado, mantém o valor original
    if ($action === 'update' && $oldData) {
        if (!isset($_POST['amount']) || $_POST['amount'] === '')         $amount         = $oldData['amount'];
        if (!isset($_POST['event_date']) || $_POST['event_date'] === '') $event_date     = $oldData['event_date'];
        if (!isset($_POST['effective_date']))                            $effective_date = $oldData['effective_date'];
        if (!isset($_POST['category_id']))                               $category_id    = $oldData['category_id'];
        if (!isset($_POST['subcategory_id']))                            $subcategory_id = $oldData['subcategory_id'];
        if (!isset($_POST['institution_id']))                            $institution_id = $oldData['institution_id'];
        if (!isset($_POST['card_id']))                                   $card_id        = $oldData['card_id'];
        if (!isset($_POST['description']))                               $description    = $oldData['description'];
        if (!isset($_POST['status']))                                    $status         = $oldData['status'];
    }

    if ($action === 'create') {
        $st = $db->prepare("INSERT INTO transactions (user_id, type, amount, event_date, effective_date, category_id, subcategory_id, institution_id, card_id, description, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        $ok = $st->execute([$uid, $type, $amount, $event_date, $effective_date, $category_id, $subcategory_id, $institution_id, $card_id, $description, $status]);
        echo json_encode(['ok' => $ok, 'id' => $ok ? $db->lastInsertId() : null]);
        exit;
    }

    if ($action === 'update') {
        $st = $db->prepare("UPDATE transactions SET type=?, amount=?, event_date=?, effective_date=?, category_id=?, subcategory_id=?, institution_id=?, card_id=?, description=?, status=? WHERE id=?");
        $ok = $st->execute([$type, $amount, $event_date, $effective_date, $category_id, $subcategory_id, $institution_id, $card_id, $description, $status, $id]);
        echo json_encode(['ok' => $ok]);
        exit;
    }
}

// Selects para filtros e campos inline
$categories    = $db->query("SELECT id,name,type FROM categories ORDER BY CASE WHEN type='receita' THEN 0 ELSE 1 END, name")->fetchAll(PDO::FETCH_ASSOC);
$subcategories = $db->query("SELECT id,name,category_id FROM subcategories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$institutions  = $db->query("SELECT id,name FROM institutions ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$cards         = $db->query("SELECT id,name FROM cards ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$categories_json    = json_encode($categories);
$subcategories_json = json_encode($subcategories);
$institutions_json  = json_encode($institutions);
$cards_json         = json_encode($cards);

include __DIR__ . '/header.php';
?>

<script>
    const CATEGORIES   = <?= $categories_json ?>;
    const SUBCATEGORIES = <?= $subcategories_json ?>;
    const INSTITUTIONS = <?= $institutions_json ?>;
    const CARDS        = <?= $cards_json ?>;
</script>
<script src="../assets/js/transactions.js"></script>

<h2 style="font-size: 9em; position: relative; left: -5px; top: -2px;">
  Lançamentos
</h2>

<!-- Modal de Seleção de Período (Calendário) -->
<div id="monthPickerModal" class="fixed inset-0 z-[60] hidden overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg transform transition-all p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="text-xl font-bold text-gray-800"><i class="fa fa-calendar-alt text-primary mr-2"></i>Selecionar Período</h3>
            <button onclick="closeMonthPicker()" class="text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>

        <div class="flex bg-gray-100 p-1 rounded-lg mb-5">
            <button id="tabQuick" onclick="switchPickerTab('quick')" class="flex-1 py-2 rounded-md text-sm font-semibold transition-all bg-white text-primary shadow-sm">Período Rápido</button>
            <button id="tabCustom" onclick="switchPickerTab('custom')" class="flex-1 py-2 rounded-md text-sm font-semibold transition-all text-gray-500 hover:bg-gray-200">Personalizado</button>
        </div>

        <div id="pickerTabQuick">
            <div class="flex items-center justify-between mb-4">
                <button id="prevYear" class="p-2 hover:bg-gray-100 rounded-full transition-all"><i class="fa fa-chevron-left"></i></button>
                <span id="currentYearDisplay" class="text-lg font-bold text-primary">2026</span>
                <button id="nextYear" class="p-2 hover:bg-gray-100 rounded-full transition-all"><i class="fa fa-chevron-right"></i></button>
            </div>
            <div class="grid grid-cols-3 gap-3" id="monthsGrid"></div>
            <div class="mt-4 grid grid-cols-2 gap-3">
                <button onclick="applyQuickPeriod('this_month')" class="py-2 px-4 text-sm font-medium border border-gray-200 rounded-lg hover:bg-primary hover:text-white hover:border-primary transition-all">Este Mês</button>
                <button onclick="applyQuickPeriod('last_month')" class="py-2 px-4 text-sm font-medium border border-gray-200 rounded-lg hover:bg-primary hover:text-white hover:border-primary transition-all">Mês Passado</button>
                <button onclick="applyQuickPeriod('last_3_months')" class="py-2 px-4 text-sm font-medium border border-gray-200 rounded-lg hover:bg-primary hover:text-white hover:border-primary transition-all">Últimos 3 Meses</button>
                <button onclick="applyQuickPeriod('this_year')" class="py-2 px-4 text-sm font-medium border border-gray-200 rounded-lg hover:bg-primary hover:text-white hover:border-primary transition-all">Este Ano</button>
                <button onclick="applyQuickPeriod('next_3_months')" class="py-2 px-4 text-sm font-medium border border-gray-200 rounded-lg hover:bg-primary hover:text-white hover:border-primary transition-all">Próximos 3 Meses</button>
                <button onclick="applyQuickPeriod('last_30_days')" class="py-2 px-4 text-sm font-medium border border-gray-200 rounded-lg hover:bg-primary hover:text-white hover:border-primary transition-all">Últimos 30 Dias</button>
            </div>
        </div>

        <div id="pickerTabCustom" class="hidden">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Data de Início</label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">Mês</label>
                            <select id="customStartMonth" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none text-sm">
                                <option value="1">Janeiro</option><option value="2">Fevereiro</option><option value="3">Março</option>
                                <option value="4">Abril</option><option value="5">Maio</option><option value="6">Junho</option>
                                <option value="7">Julho</option><option value="8">Agosto</option><option value="9">Setembro</option>
                                <option value="10">Outubro</option><option value="11">Novembro</option><option value="12">Dezembro</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">Dia</label>
                            <select id="customStartDay" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none text-sm"></select>
                        </div>
                    </div>
                    <div class="mt-2">
                        <label class="block text-xs text-gray-500 mb-1">Ano</label>
                        <select id="customStartYear" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none text-sm"></select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Data de Fim</label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">Mês</label>
                            <select id="customEndMonth" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none text-sm">
                                <option value="1">Janeiro</option><option value="2">Fevereiro</option><option value="3">Março</option>
                                <option value="4">Abril</option><option value="5">Maio</option><option value="6">Junho</option>
                                <option value="7">Julho</option><option value="8">Agosto</option><option value="9">Setembro</option>
                                <option value="10">Outubro</option><option value="11">Novembro</option><option value="12">Dezembro</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">Dia</label>
                            <select id="customEndDay" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none text-sm"></select>
                        </div>
                    </div>
                    <div class="mt-2">
                        <label class="block text-xs text-gray-500 mb-1">Ano</label>
                        <select id="customEndYear" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none text-sm"></select>
                    </div>
                </div>
            </div>
            <div class="mt-5 flex justify-end gap-3">
                <button onclick="applyCustomPeriod()" class="px-6 py-2 bg-primary text-white rounded-lg font-bold shadow hover:bg-opacity-90 transition-all"><i class="fa fa-check mr-1"></i>Aplicar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Filtros — campos reordenados conforme solicitação 2.2, sem botão Cancelar (2.3), com filtro de Tipo de Categoria (2.1) -->
<div id="filterModal" class="fixed inset-0 z-50 hidden bg-black bg-opacity-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-4xl transform transition-all overflow-hidden">
        <div class="flex items-center justify-between p-4 border-b border-gray-100">
            <h3 class="text-xl font-bold text-gray-800">Filtros de Lançamentos</h3>
            <button onclick="closeFilterModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>

        <div class="p-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">

            <!-- 1. Tipo de Categoria -->
            <div>
                <label for="filterCategoryType" class="block text-sm font-medium text-gray-700 mb-1">Tipo de Categoria</label>
                <select id="filterCategoryType" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Todos --</option>
                    <option value="receita">Receita</option>
                    <option value="despesa">Despesa</option>
                </select>
            </div>

            <!-- 2. Categoria -->
            <div>
                <label for="filterCategory" class="block text-sm font-medium text-gray-700 mb-1">Categoria</label>
                <select id="filterCategory" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Todas --</option>
                    <?php foreach($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" data-type="<?= $cat['type'] ?>"><?= htmlspecialchars($cat['name']) ?> (<?= $cat['type'] === 'receita' ? 'Receita' : 'Despesa' ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 3. Subcategoria -->
            <div>
                <label for="filterSubcategory" class="block text-sm font-medium text-gray-700 mb-1">Subcategoria</label>
                <select id="filterSubcategory" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Todas --</option>
                    <?php foreach($subcategories as $subcat): ?>
                        <option value="<?= $subcat['id'] ?>" data-category="<?= $subcat['category_id'] ?>"><?= htmlspecialchars($subcat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 4. Cartões -->
            <div>
                <label for="filterCard" class="block text-sm font-medium text-gray-700 mb-1">Cartões</label>
                <select id="filterCard" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Todos --</option>
                    <?php foreach($cards as $card): ?>
                        <option value="<?= $card['id'] ?>"><?= htmlspecialchars($card['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 5. Instituição Financeira -->
            <div>
                <label for="filterInstitution" class="block text-sm font-medium text-gray-700 mb-1">Instituição Financeira</label>
                <select id="filterInstitution" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Todas --</option>
                    <?php foreach($institutions as $inst): ?>
                        <option value="<?= $inst['id'] ?>"><?= htmlspecialchars($inst['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 6. Status -->
            <div>
                <label for="filterStatus" class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select id="filterStatus" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Todos --</option>
                    <option value="Concluído">Concluído</option>
                    <option value="Pendente">Pendente</option>
                </select>
            </div>

            <!-- 7. Descrição -->
            <div class="relative">
                <div class="flex justify-between items-center mb-1">
                    <label for="filterDesc" class="block text-sm font-medium text-gray-700">Descrição</label>
                    <button onclick="document.getElementById('filterDesc').value='Nubank'; fetchTransactions(1); updateFilterButtonStyle(); closeFilterModal();" class="text-xs text-primary hover:underline font-bold">Ex: Nubank</button>
                </div>
                <div class="relative">
                    <input type="text" id="filterDesc" placeholder="Buscar descrição..." class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none pr-10">
                    <button onclick="document.getElementById('filterDesc').value=''; fetchTransactions(1);" class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"><i class="fa fa-times"></i></button>
                </div>
            </div>

            <!-- 8. Valor -->
            <div>
                <label for="filterValue" class="block text-sm font-medium text-gray-700 mb-1">Valor</label>
                <div class="relative">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #999; font-weight: 500;">R$</span>
                    <input type="text" id="filterValue" placeholder="0,00" class="w-full px-4 py-2 pl-10 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none" inputmode="decimal">
                </div>
            </div>

            <!-- 9. Período Rápido -->
            <div>
                <label for="filterPeriod" class="block text-sm font-medium text-gray-700 mb-1">Período Rápido</label>
                <select id="filterPeriod" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
                    <option value="">-- Personalizado --</option>
                    <option value="today">Hoje</option>
                    <option value="this_month">Este Mês</option>
                    <option value="last_month">Mês Passado</option>
                    <option value="this_year">Este Ano</option>
                    <option value="last_30_days">Últimos 30 dias</option>
                </select>
            </div>

            <!-- 10. Data Evento (De) -->
            <div>
                <label for="filterDateFrom" class="block text-sm font-medium text-gray-700 mb-1">Data Evento (De)</label>
                <input type="date" id="filterDateFrom" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
            </div>

            <!-- 11. Data Evento (Até) -->
            <div>
                <label for="filterDateTo" class="block text-sm font-medium text-gray-700 mb-1">Data Evento (Até)</label>
                <input type="date" id="filterDateTo" class="w-full px-4 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-primary outline-none">
            </div>

        </div>

        <!-- Rodapé do modal: sem botão Cancelar (item 2.3) -->
        <div class="p-4 bg-gray-50 rounded-b-xl flex justify-end gap-3 border-t border-gray-100">
            <button id="btnClearFilters" class="px-6 py-2 text-gray-600 font-semibold bg-gray-200 hover:bg-gray-300 rounded-lg transition-all"><i class="fa fa-times"></i> Limpar</button>
            <button id="btnFilter" class="px-8 py-2 bg-primary text-white rounded-lg font-bold shadow-lg hover:bg-opacity-90 transition-all"><i class="fa fa-filter"></i> Aplicar</button>
        </div>
    </div>
</div>

<!-- Barra de Ações Superior -->
<div class="action-bar-top no-print" style="display: flex; justify-content: space-between; align-items: center; margin: 20px 0 0 0; gap: 10px; flex-wrap: wrap;">
  <div style="display: flex; gap: 8px; align-items: center;">
    <button id="btnAddInline" class="icon-btn" title="Adicionar" style="width: 36px; height: 36px; background-color: #4CAF50; color: white; border-radius: 6px;"><i class="fa fa-plus"></i></button>
    <button id="btnDeleteSelected" class="icon-btn danger" style="display:none; width: 36px; height: 36px; background-color: #f44336; color: white; border-radius: 6px; border: none; cursor: pointer;" title="Excluir Selecionados"><i class="fa fa-trash"></i></button>
    <div style="width: 1px; height: 24px; background: #ddd; margin: 0 4px;"></div>
    <button id="btnToggleFilters" class="icon-btn" title="Filtros" style="width: 36px; height: 36px;"><i class="fa fa-filter"></i></button>
    <button onclick="openTransactionModal()" class="icon-btn" title="Parcelado/Recorrente" style="width: 36px; height: 36px;"><i class="fa-solid fa-arrows-rotate"></i></button>
    <button id="btnGoToCards" class="icon-btn" title="Ir para Cartões" style="width: 36px; height: 36px; border-radius: 6px;"><i class="fa-regular fa-credit-card"></i></button>
  </div>
  
  <div class="period-filter-box" style="display: flex; align-items: center; gap: 8px; background: white; border: 1px solid #ddd; border-radius: 6px; padding: 6px 12px; flex: 1; min-width: 300px;">
    <button id="btnPrevPeriod" class="period-nav-btn" title="Periodo Anterior"><i class="fa fa-chevron-left"></i></button>
    <button id="btnOpenMonthPicker" class="period-label-btn" style="min-width: 160px;">
      <i class="fa fa-calendar-alt"></i>
      <span id="periodLabel">Próximos 3 Meses</span>
    </button>
    <button id="btnNextPeriod" class="period-nav-btn" title="Próximo Periodo"><i class="fa fa-chevron-right"></i></button>
    <button class="icon-btn" title="Limpar Filtro de Período" style="width: 24px; height: 24px; color: #999; border:none; background:none;" onclick="clearPeriodFilter()"><i class="fa fa-times"></i></button>
  </div>
  
  <div style="display: flex; gap: 12px; align-items: center; order: -1;">
    <div class="total-summary" id="totalSummary" style="font-weight: 700; color: #2e7d32; white-space: nowrap; font-size: 1.1em; background: #e8f5e9; padding: 6px 12px; border-radius: 6px; border: 1px solid #c8e6c9;"></div>
  </div>
</div>

<div class="grid-container-modern" style="width: 100%; overflow-x: auto; background: transparent;">
<table class="table-list-modern" aria-label="Tabela de lançamentos" style="min-width: 1200px; background: transparent;">
  <thead>
    <tr>
      <th><input type="checkbox" id="selectAll"></th>
      <th>Data Evento <i class="fa fa-sort"></i></th>
      <th>Efetivação <i class="fa fa-sort"></i></th>
      <th>Categoria <i class="fa fa-sort"></i></th>
      <th>Subcategoria <i class="fa fa-sort"></i></th>
      <th>Instituição <i class="fa fa-sort"></i></th>
      <th>Cartão <i class="fa fa-sort"></i></th>
      <th>Descrição <i class="fa fa-sort"></i></th>
      <th style="text-align: right;">Valor <i class="fa fa-sort"></i></th>
      <th style="text-align: center;">Status <i class="fa fa-sort"></i></th>
    </tr>
  </thead>
  <tbody id="tableBody"><tr><td colspan="10" style="text-align:center; padding: 40px;">Carregando...</td></tr></tbody>
</table>
</div>

<!-- Rodapé da Tabela -->
<div class="table-footer" style="display: flex; justify-content: center; align-items: center; gap: 20px; margin: 20px 15px; padding: 15px 0; border-top: 1px solid #eee; flex-wrap: wrap;">
  <div style="display: flex; gap: 8px; align-items: center;">
    <span style="color: #666; font-size: 13px;">Mostrar</span>
    <select id="perPageSelect" style="width: 70px; padding: 5px 6px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; margin: 0;">
      <option value="10">10</option>
      <option value="30">30</option>
      <option value="50">50</option>
      <option value="100">100</option>
      <option value="150" selected>150</option>
    </select>
    <span style="color: #666; font-size: 13px;">lançamentos</span>
  </div>
  <div id="pagination" class="pagination-modern" role="navigation" style="display: flex; gap: 6px; align-items: center;"></div>
</div>

<div id="loadingSpinner"><i class="fa fa-spinner fa-spin"></i> Carregando...</div>

<script>
function openFilterModal() {
    document.getElementById('filterModal').classList.remove('hidden');
    document.getElementById('filterModal').classList.add('flex');
}

function closeFilterModal() {
    document.getElementById('filterModal').classList.add('hidden');
    document.getElementById('filterModal').classList.remove('flex');
}

document.getElementById('btnToggleFilters').addEventListener('click', openFilterModal);
</script>

<?php 
include __DIR__ . '/modal_transaction.php';
include __DIR__ . '/footer.php'; 
?>
