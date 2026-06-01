<!-- Modal de Lançamento Parcelado / Recorrente -->
<div id="transactionModal" class="fixed inset-0 z-50 hidden bg-black bg-opacity-50 flex items-center justify-center p-2">
    <div class="bg-white rounded-lg shadow-2xl w-full max-w-2xl transform transition-all overflow-hidden" style="max-height: 95vh; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="flex items-center justify-between p-2 border-b border-gray-100 flex-shrink-0">
            <h3 class="text-base font-bold text-gray-800">Inserir Lançamento</h3>
            <button onclick="closeTransactionModal()" class="text-gray-400 hover:text-gray-600 transition-colors flex-shrink-0">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>

        <!-- Form -->
        <form id="transactionForm" class="p-2 space-y-2 overflow-y-auto flex-1">
            <!-- Toggles -->
            <div class="flex flex-wrap gap-2">
                <div class="flex bg-gray-100 p-0.5 rounded-lg">
                    <button type="button" id="btnDespesa" onclick="setType('despesa')" class="px-3 py-1 rounded-md text-xs font-semibold transition-all bg-red-500 text-white shadow-sm">Despesa</button>
                    <button type="button" id="btnReceita" onclick="setType('receita')" class="px-3 py-1 rounded-md text-xs font-semibold transition-all text-gray-600 hover:bg-gray-200">Receita</button>
                </div>
                <div id="modeToggleContainer" class="flex bg-gray-100 p-0.5 rounded-lg">
                    <button type="button" id="btnParcelado" onclick="setMode('parcelado')" class="px-3 py-1 rounded-md text-xs font-semibold transition-all bg-red-500 text-white shadow-sm">Parcelado</button>
                    <button type="button" id="btnRecorrente" onclick="setMode('recorrente')" class="px-3 py-1 rounded-md text-xs font-semibold transition-all text-gray-600 hover:bg-gray-200">Recorrente</button>
                </div>
            </div>

            <input type="hidden" name="type" id="trans_type" value="despesa">
            <input type="hidden" name="mode" id="trans_mode" value="parcelado">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <!-- Inst. Financeira -->
                <div class="space-y-0.5">
                    <label class="block text-xs font-medium text-gray-700">Inst. Financeira</label>
                    <select name="institution_id" id="trans_institution" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                        <option value="">Selecione</option>
                        <?php foreach($institutions as $inst): ?>
                            <option value="<?= $inst['id'] ?>"><?= htmlspecialchars($inst['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Cartão de Crédito -->
                <div class="space-y-0.5">
                    <label class="block text-xs font-medium text-gray-700">Cartão de crédito</label>
                    <select name="card_id" id="trans_card" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                        <option value="">Selecione</option>
                        <?php foreach($cards as $card): ?>
                            <option value="<?= $card['id'] ?>"><?= htmlspecialchars($card['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Parcelas / Frequência -->
                <div id="parcelas_container" class="space-y-0.5">
                    <label id="label_installments" class="block text-xs font-medium text-gray-700">Número de parcelas *</label>
                    <input type="number" name="installments" id="trans_installments" min="1" value="1" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                </div>

                <div id="recorrencia_container" class="space-y-0.5 hidden">
                    <label class="block text-xs font-medium text-gray-700">Frequência *</label>
                    <select name="frequency" id="trans_frequency" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                        <option value="mensal">Mensal</option>
                        <option value="semanal">Semanal</option>
                        <option value="anual">Anual</option>
                    </select>
                </div>

                <!-- Valor -->
                <div class="space-y-0.5">
                    <label id="label_amount" class="block text-xs font-medium text-gray-700">Valor da parcela *</label>
                    <div class="relative">
                        <span class="absolute left-2 top-1/2 -translate-y-1/2 text-gray-500 text-xs">R$</span>
                        <input type="text" name="amount" id="trans_amount" placeholder="0,00" class="w-full pl-8 pr-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                    </div>
                </div>

                <!-- Datas -->
                <div class="space-y-0.5">
                    <label id="label_event_date" class="block text-xs font-medium text-gray-700">Data da Compra *</label>
                    <input type="date" name="event_date" id="trans_event_date" autofocus max="2099-12-31" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                </div>

                <div class="space-y-0.5">
                    <label class="block text-xs font-medium text-gray-700">Primeiro Pagamento *</label>
                    <input type="date" name="effective_date" id="trans_effective_date" value="<?= date('Y-m-d') ?>" max="2099-12-31" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                </div>

                <!-- Categorias -->
                <div class="space-y-0.5">
                    <label class="block text-xs font-medium text-gray-700">Categoria *</label>
                    <select name="category_id" id="trans_category" onchange="updateSubcategories()" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                        <option value="">Selecione</option>
                        <optgroup label="Despesas" id="optgroup_despesa">
                            <?php foreach($categories as $cat): if($cat['type'] === 'despesa'): ?>
                                <option value="<?= $cat['id'] ?>" data-type="despesa"><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endif; endforeach; ?>
                        </optgroup>
                        <optgroup label="Receitas" id="optgroup_receita">
                            <?php foreach($categories as $cat): if($cat['type'] === 'receita'): ?>
                                <option value="<?= $cat['id'] ?>" data-type="receita"><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endif; endforeach; ?>
                        </optgroup>
                    </select>
                </div>

                <div class="space-y-0.5">
                    <label class="block text-xs font-medium text-gray-700">Subcategoria</label>
                    <select name="subcategory_id" id="trans_subcategory" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                        <option value="">---</option>
                    </select>
                </div>
            </div>

            <!-- Descrição -->
            <div class="space-y-0.5">
                <label class="block text-xs font-medium text-gray-700">Descrição</label>
                <textarea name="description" id="trans_description" rows="1" class="w-full px-2 py-1 text-xs bg-gray-50 border border-gray-200 rounded focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all resize-none" style="white-space: nowrap; overflow-x: auto; overflow-y: hidden;"></textarea>
            </div>
        </form>
        
        <!-- Footer -->
        <div class="flex justify-end gap-2 p-2 border-t border-gray-100 flex-shrink-0 bg-gray-50">
            <button type="button" onclick="closeTransactionModal()" class="px-4 py-1 text-xs rounded font-semibold text-gray-600 hover:bg-gray-200 transition-all">Cancelar</button>
            <button type="submit" form="transactionForm" id="btnSubmit" class="px-6 py-1 text-xs bg-red-500 text-white rounded font-bold shadow-lg hover:bg-opacity-90 transition-all">Salvar</button>
        </div>
    </div>
</div>

<script>
function setType(type) {
    document.getElementById('trans_type').value = type;
    const btnDespesa = document.getElementById('btnDespesa');
    const btnReceita = document.getElementById('btnReceita');
    const modeToggleContainer = document.getElementById('modeToggleContainer');
    const btnSubmit = document.getElementById('btnSubmit');
    
    const colorClass = type === 'despesa' ? 'bg-red-500' : 'bg-primary';
    const activeBtn = type === 'despesa' ? btnDespesa : btnReceita;
    const inactiveBtn = type === 'despesa' ? btnReceita : btnDespesa;

    activeBtn.className = `px-6 py-2 rounded-md font-semibold transition-all ${colorClass} text-white shadow-sm`;
    inactiveBtn.className = 'px-6 py-2 rounded-md font-semibold transition-all text-gray-600 hover:bg-gray-200';
    
    btnSubmit.classList.remove('bg-red-500', 'bg-primary');
    btnSubmit.classList.add(colorClass);

    if (type === 'receita') {
        modeToggleContainer.classList.add('hidden');
        setMode('parcelado'); // Reset para padrão mas oculto
    } else {
        modeToggleContainer.classList.remove('hidden');
    }
    
    // Atualizar cor dos botões de modo se visíveis
    updateModeButtonsColor(colorClass);
    filterCategoriesByType(type);
}

function updateModeButtonsColor(colorClass) {
    const mode = document.getElementById('trans_mode').value;
    const btnParcelado = document.getElementById('btnParcelado');
    const btnRecorrente = document.getElementById('btnRecorrente');
    
    if (mode === 'parcelado') {
        btnParcelado.className = `px-6 py-2 rounded-md font-semibold transition-all ${colorClass} text-white shadow-sm`;
        btnRecorrente.className = 'px-6 py-2 rounded-md font-semibold transition-all text-gray-600 hover:bg-gray-200';
    } else {
        btnRecorrente.className = `px-6 py-2 rounded-md font-semibold transition-all ${colorClass} text-white shadow-sm`;
        btnParcelado.className = 'px-6 py-2 rounded-md font-semibold transition-all text-gray-600 hover:bg-gray-200';
    }
}

function setMode(mode) {
    document.getElementById('trans_mode').value = mode;
    const type = document.getElementById('trans_type').value;
    const colorClass = type === 'despesa' ? 'bg-red-500' : 'bg-primary';
    
    updateModeButtonsColor(colorClass);

    const parcelasContainer = document.getElementById('parcelas_container');
    const recorrenciaContainer = document.getElementById('recorrencia_container');
    
    const labelInstallments = document.getElementById('label_installments');
    const labelAmount = document.getElementById('label_amount');
    const labelEventDate = document.getElementById('label_event_date');

    if (mode === 'parcelado') {
        parcelasContainer.classList.remove('hidden');
        recorrenciaContainer.classList.add('hidden');
        labelInstallments.textContent = 'Número de parcelas *';
        labelAmount.textContent = 'Valor da parcela *';
        labelEventDate.textContent = 'Data da Compra *';
    } else {
        parcelasContainer.classList.add('hidden');
        recorrenciaContainer.classList.remove('hidden');
        labelInstallments.textContent = 'Número de lançamentos *';
        labelAmount.textContent = 'Valor do lançamento *';
        labelEventDate.textContent = 'Data inicial *';
    }
}

function filterCategoriesByType(type) {
    const select = document.getElementById('trans_category');
    const optgroupDespesa = document.getElementById('optgroup_despesa');
    const optgroupReceita = document.getElementById('optgroup_receita');
    
    if (optgroupDespesa) optgroupDespesa.style.display = type === 'despesa' ? '' : 'none';
    if (optgroupReceita) optgroupReceita.style.display = type === 'receita' ? '' : 'none';
    
    select.value = '';
    updateSubcategories();
}

function updateSubcategories() {
    const catId = document.getElementById('trans_category').value;
    const subSelect = document.getElementById('trans_subcategory');
    const subLabel = subSelect.previousElementSibling;
    subSelect.innerHTML = '<option value="">---</option>';
    if (!catId) {
        subLabel.textContent = 'Subcategoria';
        return;
    }
    const filtered = SUBCATEGORIES.filter(s => s.category_id == catId);
    if (filtered.length > 0) {
        subLabel.textContent = 'Subcategoria *';
        subSelect.required = true;
        filtered.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.name;
            subSelect.appendChild(opt);
        });
    } else {
        subLabel.textContent = 'Subcategoria';
        subSelect.required = false;
    }
}

function openTransactionModal() {
    document.getElementById('transactionModal').classList.remove('hidden');
    document.getElementById('transactionModal').classList.add('flex');
    setType('despesa');
    setMode('parcelado');
    document.getElementById('trans_event_date').focus();
}

function closeTransactionModal() {
    document.getElementById('transactionModal').classList.add('hidden');
    document.getElementById('transactionModal').classList.remove('flex');
}

document.getElementById('trans_amount').addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value) {
        value = (parseInt(value) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    e.target.value = value;
});

document.getElementById('transactionForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('action', 'create_complex');
    const eventDate = document.getElementById('trans_event_date').value;
    const effectiveDate = document.getElementById('trans_effective_date').value;
    
    if (effectiveDate < eventDate) {
        alert('A data de pagamento não pode ser menor que a data da compra.');
        return;
    }

    fetch('transactions.php', { method: 'POST', body: formData })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            closeTransactionModal();
            // Usa fetchTransactions para atualizar sem recarregar a página
            if (typeof fetchTransactions === 'function') fetchTransactions(1);
            else location.reload();
        } else {
            alert(data.error || 'Erro ao salvar lançamento');
        }
    });
});
</script>
