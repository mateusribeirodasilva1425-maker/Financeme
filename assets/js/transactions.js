/*
 * transactions.js - Lógica JavaScript para a página de Lançamentos
 * Implementa adição/edição inline, exclusão múltipla e totalizador dinâmico.
 */

let currentPage = 1;
let perPage = 150;
let isAddingNew = false;
let sortColumn = null;
let sortDirection = 'asc'; // 'asc' ou 'desc'

// Função para mostrar ou esconder o spinner de carregamento
function showLoading(show = true) {
    const spinner = document.getElementById('loadingSpinner');
    if (spinner) spinner.style.display = show ? 'block' : 'none';
}

// Função para formatar o valor como moeda brasileira
function formatCurrency(value) {
    return `R$ ${parseFloat(value).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

// Função para formatar data de AAAA-MM-DD para DD/MM/AAAA
function formatDate(dateStr) {
    if (!dateStr || dateStr === '-') return '-';
    const parts = dateStr.split('-');
    if (parts.length === 3) {
        return `${parts[2]}/${parts[1]}/${parts[0]}`;
    }
    return dateStr;
}

// Função para renderizar o corpo da tabela de transações
function renderTable(items) {
    const tbody = document.getElementById('tableBody');
    tbody.innerHTML = '';

    if (items.length === 0 && !isAddingNew) {
        tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; white-space: nowrap; padding: 20px;">Nenhum lançamento encontrado.</td></tr>';
        return;
    }

    items.forEach(t => {
        const tr = createRow(t);
        tbody.appendChild(tr);
    });
}

// Função para criar uma linha da tabela (visualização)
function createRow(t) {
    const tr = document.createElement('tr');
    tr.setAttribute('data-id', t.id);
    tr.classList.add('transaction-row');
    tr.setAttribute('data-original-html', '');

    const amountClass = t.type === 'receita' ? 'amount-receita' : 'amount-despesa';
    const statusClass = t.status === 'Concluído' ? 'status-concluido' : 'status-pendente';

    tr.innerHTML = `
        <td data-label="Selecionar"><input type="checkbox" class="row-checkbox" value="${t.id}"></td>
        <td data-label="Data Evento" class="editable" data-field="event_date">${formatDate(t.event_date)}</td>
        <td data-label="Efetivação" class="editable" data-field="effective_date">${formatDate(t.effective_date)}</td>
        <td data-label="Categoria" class="editable" data-field="category_id" data-value="${t.category_id || ''}">${t.cat_name || ''}</td>
        <td data-label="Subcategoria" class="editable" data-field="subcategory_id" data-value="${t.subcategory_id || ''}">${t.subcat_name || ''}</td>
        <td data-label="Instituição" class="editable" data-field="institution_id" data-value="${t.institution_id || ''}">${t.inst_name || ''}</td>
        <td data-label="Cartão" class="editable" data-field="card_id" data-value="${t.card_id || ''}">${t.card_name || ''}</td>
        <td data-label="Descrição" class="editable" data-field="description" style="white-space: normal; word-wrap: break-word; overflow-wrap: break-word; max-width: 200px;">${t.description || '-'}</td>
        <td data-label="Valor" style="position: relative;">
            <span class="${amountClass} amount-tag">${formatCurrency(t.amount)}</span>
        </td>
        <td data-label="Status"><span class="${statusClass} status-tag status-toggle" title="Clique para alternar status" style="cursor:pointer;">${t.status}</span></td>
    `;
    
    tr.setAttribute('data-original-html', tr.innerHTML);

    // Linha clicável para edição automática
    tr.addEventListener('click', (e) => {
        if (e.target.classList.contains('row-checkbox') || e.target.closest('.status-toggle')) {
            return;
        }
        startInlineEdit(tr, t);
    });

    // Adiciona o listener para alternar status
    tr.querySelector('.status-toggle').addEventListener('click', (e) => {
        e.stopPropagation();
        toggleStatus(t);
    });

    return tr;
}

// Função para alternar o status rapidamente
function toggleStatus(t) {
    const newStatus = t.status === 'Concluído' ? 'Pendente' : 'Concluído';
    const data = {
        action: 'update',
        id: t.id,
        status: newStatus
    };

    showLoading();
    fetch('', { method: 'POST', body: new URLSearchParams(data) })
        .then(r => {
            if (!r.ok) throw new Error('Erro na resposta do servidor: ' + r.statusText);
            return r.text().then(text => {
                try { return JSON.parse(text); }
                catch (e) { throw new Error('Erro de comunicação com o banco de dados (Resposta inválida)'); }
            });
        })
        .then(res => {
            showLoading(false);
            if (res.ok) {
                showNotification(`Status alterado para ${newStatus}`, 'success');
                fetchTransactions(currentPage);
            } else {
                showNotification(res.error || 'Erro ao alternar status.', 'error');
            }
        })
        .catch(err => {
            showLoading(false);
            showNotification(err.message || 'Erro de comunicação com o servidor.', 'error');
            console.error(err);
        });
}

// Função para iniciar a edição inline
function startInlineEdit(row, data) {
    if (row.classList.contains('editing')) return;

    // Cancela outras edições
    document.querySelectorAll('.transaction-row.editing').forEach(r => {
        r.classList.remove('editing');
        r.innerHTML = r.getAttribute('data-original-html');
        // Reaplica listeners de status
        const st = r.querySelector('.status-toggle');
        if (st) {
            const rowId = r.getAttribute('data-id');
            st.addEventListener('click', (e) => { e.stopPropagation(); });
        }
    });

    cancelNewRow();
    row.classList.add('editing');

    const commonStyle = 'width: 100%; padding: 2px 4px; font-size: 12px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; height: 28px;';

    // ---- Data Evento ----
    const cellEventDate = row.querySelector('[data-field="event_date"]');
    if (cellEventDate) {
        cellEventDate.innerHTML = `<input type="date" class="inline-input" data-field="event_date" value="${data.event_date || ''}" required style="${commonStyle}">`;
    }

    // ---- Data Efetivação ----
    const cellEffDate = row.querySelector('[data-field="effective_date"]');
    if (cellEffDate) {
        cellEffDate.innerHTML = `<input type="date" class="inline-input" data-field="effective_date" value="${data.effective_date || ''}" style="${commonStyle}">`;
    }

    // ---- Categoria ----
    const cellCat = row.querySelector('[data-field="category_id"]');
    if (cellCat) {
        let opts = '<option value="">--</option>';
        opts += '<optgroup label="Despesas">';
        CATEGORIES.filter(c => c.type === 'despesa').forEach(c => {
            opts += `<option value="${c.id}" ${c.id == data.category_id ? 'selected' : ''}>${c.name}</option>`;
        });
        opts += '</optgroup><optgroup label="Receitas">';
        CATEGORIES.filter(c => c.type === 'receita').forEach(c => {
            opts += `<option value="${c.id}" ${c.id == data.category_id ? 'selected' : ''}>${c.name}</option>`;
        });
        opts += '</optgroup>';
        cellCat.innerHTML = `<select class="inline-input" data-field="category_id" required style="${commonStyle}">${opts}</select>`;

        // Ao mudar categoria, atualiza subcategorias
        cellCat.querySelector('select').addEventListener('change', function() {
            updateInlineSubcategories(row, this.value, null);
        });
    }

    // ---- Subcategoria (filtrada pela categoria atual) ----
    const cellSub = row.querySelector('[data-field="subcategory_id"]');
    if (cellSub) {
        buildSubcategorySelect(cellSub, data.category_id, data.subcategory_id, commonStyle);
    }

    // ---- Instituição ----
    const cellInst = row.querySelector('[data-field="institution_id"]');
    if (cellInst) {
        let opts = '<option value="">--</option>';
        INSTITUTIONS.forEach(i => {
            opts += `<option value="${i.id}" ${i.id == data.institution_id ? 'selected' : ''}>${i.name}</option>`;
        });
        cellInst.innerHTML = `<select class="inline-input" data-field="institution_id" style="${commonStyle}">${opts}</select>`;
    }

    // ---- Cartão ----
    const cellCard = row.querySelector('[data-field="card_id"]');
    if (cellCard) {
        let opts = '<option value="">--</option>';
        CARDS.forEach(c => {
            opts += `<option value="${c.id}" ${c.id == data.card_id ? 'selected' : ''}>${c.name}</option>`;
        });
        cellCard.innerHTML = `<select class="inline-input" data-field="card_id" style="${commonStyle}">${opts}</select>`;
    }

    // ---- Descrição ----
    const cellDesc = row.querySelector('[data-field="description"]');
    if (cellDesc) {
        const descVal = (data.description && data.description !== '-') ? data.description : '';
        cellDesc.innerHTML = `<textarea class="inline-input" data-field="description" style="${commonStyle} min-height: 24px; max-height: 40px; resize: none; white-space: nowrap; overflow-x: auto; overflow-y: hidden;">${descVal}</textarea>`;
    }

    // ---- Valor ----
    const valueCell = row.querySelector('[data-label="Valor"]');
    if (valueCell) {
        valueCell.innerHTML = `<input type="number" class="inline-input" data-field="amount" min="0.01" step="0.01" value="${data.amount}" required style="${commonStyle}">`;
    }

    // ---- Status + Botões ----
    const statusCell = row.querySelector('[data-label="Status"]');
    if (statusCell) {
        statusCell.innerHTML = `<select class="inline-input" data-field="status" required style="${commonStyle}">
            <option value="Pendente" ${data.status === 'Pendente' ? 'selected' : ''}>Pendente</option>
            <option value="Concluído" ${data.status === 'Concluído' ? 'selected' : ''}>Concluído</option>
        </select>`;

        statusCell.style.display = 'flex';
        statusCell.style.alignItems = 'center';
        statusCell.style.gap = '4px';

        const buttonContainer = document.createElement('div');
        buttonContainer.style.cssText = 'display:flex; gap:2px; align-items:center; flex-shrink:0;';
        buttonContainer.innerHTML = `
            <button class="save-edit-btn" title="Salvar" style="background:#4CAF50;color:white;border:none;padding:2px 4px;border-radius:4px;cursor:pointer;font-size:10px;min-width:24px;height:24px;display:flex;align-items:center;justify-content:center;"><i class="fa fa-check"></i></button>
            <button class="cancel-edit-btn" title="Cancelar" style="background:#9e9e9e;color:white;border:none;padding:2px 4px;border-radius:4px;cursor:pointer;font-size:10px;min-width:24px;height:24px;display:flex;align-items:center;justify-content:center;"><i class="fa fa-times"></i></button>
        `;
        statusCell.appendChild(buttonContainer);

        buttonContainer.querySelector('.save-edit-btn').onclick = (e) => {
            e.stopPropagation();
            saveInlineEdit(row, data.id);
        };
        buttonContainer.querySelector('.cancel-edit-btn').onclick = (e) => {
            e.stopPropagation();
            row.classList.remove('editing');
            row.innerHTML = row.getAttribute('data-original-html');
            // Reaplica listener de status
            const st = row.querySelector('.status-toggle');
            if (st) st.addEventListener('click', (ev) => { ev.stopPropagation(); toggleStatus(data); });
            row.addEventListener('click', (ev) => {
                if (ev.target.classList.contains('row-checkbox') || ev.target.closest('.status-toggle')) return;
                startInlineEdit(row, data);
            });
        };
    }
}

// Constrói o select de subcategorias filtrado por categoria
function buildSubcategorySelect(cell, categoryId, selectedSubId, commonStyle) {
    const filtered = categoryId ? SUBCATEGORIES.filter(s => s.category_id == categoryId) : [];
    let opts = '<option value="">--</option>';
    filtered.forEach(s => {
        opts += `<option value="${s.id}" ${s.id == selectedSubId ? 'selected' : ''}>${s.name}</option>`;
    });
    cell.innerHTML = `<select class="inline-input" data-field="subcategory_id" style="${commonStyle}">${opts}</select>`;
}

// Atualiza subcategorias inline ao mudar categoria
function updateInlineSubcategories(row, categoryId, selectedSubId) {
    const commonStyle = 'width: 100%; padding: 2px 4px; font-size: 12px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; height: 28px;';
    const cellSub = row.querySelector('[data-field="subcategory_id"]');
    if (cellSub) {
        buildSubcategorySelect(cellSub, categoryId, selectedSubId, commonStyle);
    }
}

function saveInlineEdit(row, id) {
    const data = { action: 'update', id: id };
    let isValid = true;

    row.querySelectorAll('.inline-input').forEach(input => {
        const field = input.getAttribute('data-field');
        if (!field) return;

        // Valida campos obrigatórios
        if (input.hasAttribute('required') && !input.value.trim()) {
            isValid = false;
            input.style.border = '2px solid red';
        } else {
            input.style.border = '';
            // Envia o valor (vazio vira string vazia, o PHP trata como null)
            data[field] = input.value;
        }
    });

    if (!isValid) return showNotification('Preencha os campos obrigatórios.', 'error');

    // Garante que campos não-obrigatórios vazios sejam enviados como string vazia
    const allFields = ['event_date', 'effective_date', 'category_id', 'subcategory_id',
                       'institution_id', 'card_id', 'description', 'amount', 'status'];
    allFields.forEach(f => {
        if (!(f in data)) {
            const el = row.querySelector(`[data-field="${f}"]`);
            if (el) data[f] = el.value || '';
        }
    });

    showLoading();
    fetch('', { method: 'POST', body: new URLSearchParams(data) })
        .then(r => {
            if (!r.ok) throw new Error('Erro na resposta do servidor: ' + r.statusText);
            return r.text().then(text => {
                try { return JSON.parse(text); }
                catch (e) {
                    console.error('Resposta não é JSON:', text);
                    throw new Error('Erro de comunicação com o banco de dados (Resposta inválida)');
                }
            });
        })
        .then(res => {
            showLoading(false);
            if (res.ok) {
                showNotification('Lançamento atualizado com sucesso!', 'success');
                fetchTransactions(currentPage);
            } else {
                showNotification(res.error || 'Erro ao atualizar lançamento', 'error');
            }
        })
        .catch(err => {
            showLoading(false);
            showNotification(err.message || 'Erro de comunicação com o servidor.', 'error');
            console.error(err);
        });
}

function createNewRow() {
    if (isAddingNew) return;
    isAddingNew = true;
    
    const tbody = document.getElementById('tableBody');
    const tr = document.createElement('tr');
    tr.id = 'new-transaction-row';
    
    tr.innerHTML = `
        <td></td>
        <td><input type="date" id="new-event_date" value="${new Date().toISOString().slice(0, 10)}" tabindex="1" style="width: 100%;"></td>
        <td><input type="date" id="new-effective_date" value="${new Date().toISOString().slice(0, 10)}" tabindex="2" style="width: 100%;"></td>
        <td>
            <select id="new-category_id" tabindex="3" style="width: 100%;">
                <option value="">-- Cat --</option>
                <optgroup label="Despesas">
                    ${CATEGORIES.filter(c => c.type === 'despesa').map(c => `<option value="${c.id}">${c.name}</option>`).join('')}
                </optgroup>
                <optgroup label="Receitas">
                    ${CATEGORIES.filter(c => c.type === 'receita').map(c => `<option value="${c.id}">${c.name}</option>`).join('')}
                </optgroup>
            </select>
        </td>
        <td><select id="new-subcategory_id" tabindex="4" style="width: 100%;"><option value="">-- Sub --</option></select></td>
        <td><select id="new-institution_id" tabindex="5" style="width: 100%;"><option value="">-- Inst --</option>${INSTITUTIONS.map(i => `<option value="${i.id}">${i.name}</option>`).join('')}</select></td>
        <td><select id="new-card_id" tabindex="6" style="width: 100%;"><option value="">-- Cartão --</option>${CARDS.map(c => `<option value="${c.id}">${c.name}</option>`).join('')}</select></td>
        <td><textarea id="new-description" placeholder="Desc..." tabindex="7" style="width: 100%; min-height: 32px; max-height: 60px; resize: none; white-space: nowrap; overflow-x: auto; overflow-y: hidden;"></textarea></td>
        <td><div style="position: relative;"><span style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); color: #999;">R$</span><input type="text" id="new-amount" placeholder="0,00" style="padding-left: 28px; width: 100%;" inputmode="decimal" tabindex="8"></div></td>
        <td><select id="new-status" tabindex="9" style="width: 100%;"><option value="Pendente">Pendente</option><option value="Concluído">Concluído</option></select></td>
        <td>
            <button onclick="saveNewTransaction()" class="btn-primary btn-small" tabindex="10"><i class="fa fa-save"></i></button>
            <button onclick="cancelNewRow()" class="btn-secondary btn-small" tabindex="11"><i class="fa fa-times"></i></button>
        </td>
    `;
    tbody.prepend(tr);
    document.getElementById('new-event_date').focus();
}

function cancelNewRow() {
    const row = document.getElementById('new-transaction-row');
    if (row) {
        row.remove();
        isAddingNew = false;
        const sa = document.getElementById('selectAll');
        if (sa) sa.checked = false;
    }
}

function saveNewTransaction() {
    const amountInput = document.getElementById('new-amount').value.trim();
    const amountFormatted = amountInput.replace(/\./g, '').replace(',', '.');
    
    const data = {
        action: 'create',
        event_date: document.getElementById('new-event_date').value,
        effective_date: document.getElementById('new-effective_date').value,
        category_id: document.getElementById('new-category_id').value,
        subcategory_id: document.getElementById('new-subcategory_id').value,
        institution_id: document.getElementById('new-institution_id').value,
        card_id: document.getElementById('new-card_id').value,
        description: document.getElementById('new-description').value,
        amount: amountFormatted,
        status: document.getElementById('new-status').value
    };

    const subSelect = document.getElementById('new-subcategory_id');
    if (!data.event_date || !data.category_id || !amountInput || (subSelect.required && !data.subcategory_id)) {
        return showNotification('Campos obrigatórios!', 'error');
    }

    showLoading();
    fetch('', { method: 'POST', body: new URLSearchParams(data) })
        .then(r => r.json())
        .then(res => {
            showLoading(false);
            if (res.ok) {
                showNotification('Adicionado!', 'success');
                isAddingNew = false;
                const row = document.getElementById('new-transaction-row');
                if (row) row.remove();
                fetchTransactions(currentPage);
            } else {
                showNotification(res.error, 'error');
            }
        })
        .catch(err => {
            showLoading(false);
            showNotification('Erro ao adicionar lançamento', 'error');
            console.error(err);
        });
}

function fetchTransactions(page = 1) {
    currentPage = page;
    showLoading();
    
    const data = {
        action: 'list',
        desc: document.getElementById('filterDesc') ? document.getElementById('filterDesc').value : '',
        category_type: document.getElementById('filterCategoryType') ? document.getElementById('filterCategoryType').value : '',
        category_id: document.getElementById('filterCategory') ? document.getElementById('filterCategory').value : '',
        subcategory_id: document.getElementById('filterSubcategory') ? document.getElementById('filterSubcategory').value : '',
        institution_id: document.getElementById('filterInstitution') ? document.getElementById('filterInstitution').value : '',
        card_id: document.getElementById('filterCard') ? document.getElementById('filterCard').value : '',
        status: document.getElementById('filterStatus') ? document.getElementById('filterStatus').value : '',
        date_from: document.getElementById('filterDateFrom') ? document.getElementById('filterDateFrom').value : '',
        date_to: document.getElementById('filterDateTo') ? document.getElementById('filterDateTo').value : '',
        page: page,
        perPage: perPage,
        sort_column: sortColumn,
        sort_direction: sortDirection
    };
    
    fetch('', { method: 'POST', body: new URLSearchParams(data) })
        .then(r => {
            if (!r.ok) throw new Error('Erro na resposta do servidor: ' + r.statusText);
            return r.text().then(text => {
                try { return JSON.parse(text); }
                catch (e) { throw new Error('Erro de comunicação com o banco de dados (Resposta inválida)'); }
            });
        })
        .then(res => {
            showLoading(false);
            if (res.ok) {
                renderTable(res.items);
                renderPagination(res.total, res.page, res.perPage);
                updateTotalSummary(res.totalAmount);
            } else {
                showNotification(res.error || 'Erro ao carregar lançamentos.', 'error');
            }
        })
        .catch(err => {
            showLoading(false);
            showNotification(err.message || 'Erro de comunicação com o servidor.', 'error');
            console.error(err);
        });
}

function renderPagination(total, page, perPage) {
    const container = document.getElementById('pagination');
    if (!container) return;
    container.innerHTML = '';
    const totalPages = Math.ceil(total / perPage);
    if (totalPages <= 1) return;
    
    const btnPrev = document.createElement('button');
    btnPrev.innerHTML = '<i class="fa fa-chevron-left"></i>';
    btnPrev.disabled = page === 1;
    btnPrev.onclick = () => page > 1 && fetchTransactions(page - 1);
    btnPrev.style.cssText = 'width: 32px; height: 32px; padding: 4px; border: 1px solid #ddd; border-radius: 4px; background: white; cursor: pointer; font-size: 14px; color: #333; transition: all 0.2s;';
    if (btnPrev.disabled) btnPrev.style.opacity = '0.5';
    container.appendChild(btnPrev);
    
    const pageInfo = document.createElement('span');
    pageInfo.style.cssText = 'padding: 0 12px; font-size: 13px; color: #666; display: flex; align-items: center;';
    pageInfo.textContent = 'Página ' + page + ' de ' + totalPages;
    container.appendChild(pageInfo);
    
    const btnNext = document.createElement('button');
    btnNext.innerHTML = '<i class="fa fa-chevron-right"></i>';
    btnNext.disabled = page === totalPages;
    btnNext.onclick = () => page < totalPages && fetchTransactions(page + 1);
    btnNext.style.cssText = 'width: 32px; height: 32px; padding: 4px; border: 1px solid #ddd; border-radius: 4px; background: white; cursor: pointer; font-size: 14px; color: #333; transition: all 0.2s;';
    if (btnNext.disabled) btnNext.style.opacity = '0.5';
    container.appendChild(btnNext);
}

function updateTotalSummary(totalAmount) {
    const summary = document.getElementById('totalSummary');
    if (!summary) return;
    
    const total = parseFloat(totalAmount || 0);
    const colorClass = total >= 0 ? 'text-primary' : 'text-red-500';
    summary.innerHTML = `<strong>Total:</strong> <span class="${colorClass} font-bold">${formatCurrency(total)}</span>`;
}

function clearFilters() {
    const fields = ['filterId', 'filterDesc', 'filterCategoryType', 'filterCategory', 'filterSubcategory', 'filterInstitution', 'filterCard', 'filterStatus', 'filterDateFrom', 'filterDateTo', 'filterPeriod', 'filterValue'];
    fields.forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
    // Recarrega subcategorias no filtro
    const subSel = document.getElementById('filterSubcategory');
    if (subSel) {
        subSel.innerHTML = '<option value="">-- Todas --</option>';
        SUBCATEGORIES.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.name;
            subSel.appendChild(opt);
        });
    }
    const periodLabel = document.getElementById('periodLabel');
    if (periodLabel) periodLabel.textContent = 'Todo o Período';
    fetchTransactions(1);
}

function deleteTransaction(ids) {
    if (!confirm(`Excluir ${ids.length} item(s)?`)) return;
    showLoading();
    const fd = new FormData();
    fd.append('action', 'delete');
    ids.forEach(id => fd.append('ids[]', id));
    fetch('', { method: 'POST', body: fd }).then(r => r.json()).then(res => {
        showLoading(false);
        if (res.ok) { fetchTransactions(currentPage); showNotification('Excluído!', 'success'); }
    });
}

function handleCheckboxSelection() {
    const selected = document.querySelectorAll('.row-checkbox:checked').length;
    const btn = document.getElementById('btnDeleteSelected');
    if (btn) {
        btn.style.display = selected > 0 ? 'inline-flex' : 'none';
        btn.style.alignItems = 'center';
        btn.style.justifyContent = 'center';
    }
}

// Listener para o checkbox mestre (selecionar todos)
document.addEventListener('change', function(e) {
    if (e.target && e.target.id === 'selectAll') {
        const checkboxes = document.querySelectorAll('.row-checkbox');
        checkboxes.forEach(cb => {
            cb.checked = e.target.checked;
        });
        handleCheckboxSelection();
    }
    
    if (e.target && e.target.classList.contains('row-checkbox')) {
        handleCheckboxSelection();
        
        // Atualiza o checkbox mestre se necessário
        const master = document.getElementById('selectAll');
        if (master) {
            const all = document.querySelectorAll('.row-checkbox');
            const checked = document.querySelectorAll('.row-checkbox:checked');
            master.checked = (all.length > 0 && all.length === checked.length);
        }
    }
});

document.addEventListener('DOMContentLoaded', function() {
    
    // Máscara de moeda no campo de valor do filtro
    const filterValue = document.getElementById('filterValue');
    if (filterValue) {
        filterValue.addEventListener('input', (e) => {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                value = (parseInt(value) / 100).toFixed(2);
                value = value.replace('.', ',').replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
                e.target.value = value;
            }
        });
    }

    // Filtro por tipo de categoria: atualiza lista de categorias
    const filterCategoryType = document.getElementById('filterCategoryType');
    if (filterCategoryType) {
        filterCategoryType.addEventListener('change', function() {
            const type = this.value;
            const catSel = document.getElementById('filterCategory');
            if (!catSel) return;
            catSel.innerHTML = '<option value="">-- Todas --</option>';
            CATEGORIES.filter(c => !type || c.type === type).forEach(c => {
                const opt = document.createElement('option');
                opt.value = c.id;
                opt.dataset.type = c.type;
                opt.textContent = c.name + (type ? '' : ` (${c.type === 'receita' ? 'Receita' : 'Despesa'})`);
                catSel.appendChild(opt);
            });
            // Limpa subcategoria
            const subSel = document.getElementById('filterSubcategory');
            if (subSel) {
                subSel.innerHTML = '<option value="">-- Todas --</option>';
                SUBCATEGORIES.forEach(s => {
                    const opt = document.createElement('option');
                    opt.value = s.id;
                    opt.textContent = s.name;
                    subSel.appendChild(opt);
                });
            }
        });
    }

    // Filtro de categoria: atualiza subcategorias
    const filterCategory = document.getElementById('filterCategory');
    if (filterCategory) {
        filterCategory.addEventListener('change', function() {
            const catId = this.value;
            const subSel = document.getElementById('filterSubcategory');
            if (!subSel) return;
            subSel.innerHTML = '<option value="">-- Todas --</option>';
            const filtered = catId ? SUBCATEGORIES.filter(s => s.category_id == catId) : SUBCATEGORIES;
            filtered.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.name;
                subSel.appendChild(opt);
            });
        });
    }
    
    // Filtro de Período Rápido
    const filterPeriod = document.getElementById('filterPeriod');
    if (filterPeriod) {
        filterPeriod.addEventListener('change', function() {
            const period = this.value;
            const dateFrom = document.getElementById('filterDateFrom');
            const dateTo = document.getElementById('filterDateTo');
            const today = new Date();
            
            if (period === 'today') {
                const dateStr = today.toISOString().slice(0, 10);
                dateFrom.value = dateStr;
                dateTo.value = dateStr;
            } else if (period === 'this_month') {
                dateFrom.value = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().slice(0, 10);
                dateTo.value = new Date(today.getFullYear(), today.getMonth() + 1, 0).toISOString().slice(0, 10);
            } else if (period === 'last_month') {
                dateFrom.value = new Date(today.getFullYear(), today.getMonth() - 1, 1).toISOString().slice(0, 10);
                dateTo.value = new Date(today.getFullYear(), today.getMonth(), 0).toISOString().slice(0, 10);
            } else if (period === 'this_year') {
                dateFrom.value = new Date(today.getFullYear(), 0, 1).toISOString().slice(0, 10);
                dateTo.value = new Date(today.getFullYear(), 11, 31).toISOString().slice(0, 10);
            } else if (period === 'last_30_days') {
                const thirtyDaysAgo = new Date(today);
                thirtyDaysAgo.setDate(today.getDate() - 30);
                dateFrom.value = thirtyDaysAgo.toISOString().slice(0, 10);
                dateTo.value = today.toISOString().slice(0, 10);
            }
            fetchTransactions(1);
        });
    }
    
    // Atualizar subcategorias ao mudar categoria no novo lançamento
    document.addEventListener('change', (e) => {
        if (e.target.id === 'new-category_id') {
            const catId = e.target.value;
            const subSelect = document.getElementById('new-subcategory_id');
            subSelect.innerHTML = '<option value="">-- Sub --</option>';
            if (catId) {
                const filtered = SUBCATEGORIES.filter(s => s.category_id == catId);
                if (filtered.length > 0) {
                    subSelect.required = true;
                    subSelect.style.border = '1px solid #ff0000';
                    filtered.forEach(s => {
                        const opt = document.createElement('option');
                        opt.value = s.id;
                        opt.textContent = s.name;
                        subSelect.appendChild(opt);
                    });
                } else {
                    subSelect.required = false;
                    subSelect.style.border = '';
                }
            } else {
                subSelect.required = false;
                subSelect.style.border = '';
            }
        }
    });
    
    // Formatar valor no novo lançamento
    document.addEventListener('input', (e) => {
        if (e.target.id === 'new-amount') {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                value = (parseInt(value) / 100).toFixed(2);
                value = value.replace('.', ',').replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
                e.target.value = value;
            }
        }
    });
    
    document.addEventListener('input', (e) => {
        if (e.target.id === 'trans_amount') {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                value = (parseInt(value) / 100).toFixed(2);
                value = value.replace('.', ',').replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
                e.target.value = value;
            }
        }
    });

    // =============================================
    // CALENDÁRIO DE PERÍODO
    // =============================================
    const monthNamesShort = ["Jan", "Fev", "Mar", "Abr", "Mai", "Jun", "Jul", "Ago", "Set", "Out", "Nov", "Dez"];
    const monthNamesFull = ["Janeiro", "Fevereiro", "Março", "Abril", "Maio", "Junho", "Julho", "Agosto", "Setembro", "Outubro", "Novembro", "Dezembro"];
    let pickerYear = new Date().getFullYear();

    function applyPeriodDates(startDate, endDate) {
        const dateFrom = document.getElementById('filterDateFrom');
        const dateTo = document.getElementById('filterDateTo');
        if (dateFrom) dateFrom.value = startDate.toISOString().slice(0, 10);
        if (dateTo) dateTo.value = endDate.toISOString().slice(0, 10);

        const fmtDate = d => `${String(d.getDate()).padStart(2,'0')}/${monthNamesShort[d.getMonth()]}/${d.getFullYear().toString().slice(-2)}`;
        const label = `${fmtDate(startDate)} - ${fmtDate(endDate)}`;
        const periodLabel = document.getElementById('periodLabel');
        if (periodLabel) periodLabel.textContent = label;

        fetchTransactions(1);
    }

    window.applyQuickPeriod = function(type) {
        const today = new Date();
        let start, end;
        if (type === 'this_month') {
            start = new Date(today.getFullYear(), today.getMonth(), 1);
            end   = new Date(today.getFullYear(), today.getMonth() + 1, 0);
        } else if (type === 'last_month') {
            start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            end   = new Date(today.getFullYear(), today.getMonth(), 0);
        } else if (type === 'last_3_months') {
            start = new Date(today.getFullYear(), today.getMonth() - 2, 1);
            end   = new Date(today.getFullYear(), today.getMonth() + 1, 0);
        } else if (type === 'this_year') {
            start = new Date(today.getFullYear(), 0, 1);
            end   = new Date(today.getFullYear(), 11, 31);
        } else if (type === 'next_3_months') {
            start = new Date(today.getFullYear(), today.getMonth(), 1);
            end   = new Date(today.getFullYear(), today.getMonth() + 3, 0);
        } else if (type === 'last_30_days') {
            end   = new Date(today);
            start = new Date(today);
            start.setDate(today.getDate() - 29);
        } else {
            return;
        }
        applyPeriodDates(start, end);
        closeMonthPicker();
    };

    function renderMonthsGrid() {
        const grid = document.getElementById('monthsGrid');
        const yearDisplay = document.getElementById('currentYearDisplay');
        if (!grid) return;
        grid.innerHTML = '';
        if (yearDisplay) yearDisplay.textContent = pickerYear;
        monthNamesFull.forEach((name, index) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'p-3 text-sm font-medium hover:bg-primary hover:text-white rounded-lg border border-gray-100 transition-all';
            btn.textContent = name.slice(0, 3);
            btn.onclick = () => {
                const start = new Date(pickerYear, index, 1);
                const end   = new Date(pickerYear, index + 1, 0);
                applyPeriodDates(start, end);
                closeMonthPicker();
            };
            grid.appendChild(btn);
        });
    }

    function fillDays(selectId, month, year, currentDay) {
        const sel = document.getElementById(selectId);
        if (!sel) return;
        const daysInMonth = new Date(year, month, 0).getDate();
        const prev = parseInt(sel.value) || currentDay || 1;
        sel.innerHTML = '';
        for (let d = 1; d <= daysInMonth; d++) {
            const opt = document.createElement('option');
            opt.value = d;
            opt.textContent = String(d).padStart(2, '0');
            if (d === Math.min(prev, daysInMonth)) opt.selected = true;
            sel.appendChild(opt);
        }
    }

    function fillYears(selectId, currentYear) {
        const sel = document.getElementById(selectId);
        if (!sel) return;
        sel.innerHTML = '';
        for (let y = currentYear - 5; y <= currentYear + 5; y++) {
            const opt = document.createElement('option');
            opt.value = y;
            opt.textContent = y;
            if (y === currentYear) opt.selected = true;
            sel.appendChild(opt);
        }
    }

    function initCustomTab() {
        const today = new Date();
        const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
        const endOfMonth   = new Date(today.getFullYear(), today.getMonth() + 1, 0);

        const smSel = document.getElementById('customStartMonth');
        const emSel = document.getElementById('customEndMonth');
        if (smSel) smSel.value = startOfMonth.getMonth() + 1;
        if (emSel) emSel.value = endOfMonth.getMonth() + 1;

        fillYears('customStartYear', startOfMonth.getFullYear());
        fillYears('customEndYear', endOfMonth.getFullYear());
        fillDays('customStartDay', startOfMonth.getMonth() + 1, startOfMonth.getFullYear(), 1);
        fillDays('customEndDay', endOfMonth.getMonth() + 1, endOfMonth.getFullYear(), endOfMonth.getDate());

        ['customStartMonth', 'customStartYear'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => {
                const m = parseInt(document.getElementById('customStartMonth').value);
                const y = parseInt(document.getElementById('customStartYear').value);
                fillDays('customStartDay', m, y);
            });
        });
        ['customEndMonth', 'customEndYear'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => {
                const m = parseInt(document.getElementById('customEndMonth').value);
                const y = parseInt(document.getElementById('customEndYear').value);
                fillDays('customEndDay', m, y);
            });
        });
    }

    window.applyCustomPeriod = function() {
        const sm = parseInt(document.getElementById('customStartMonth').value);
        const sd = parseInt(document.getElementById('customStartDay').value);
        const sy = parseInt(document.getElementById('customStartYear').value);
        const em = parseInt(document.getElementById('customEndMonth').value);
        const ed = parseInt(document.getElementById('customEndDay').value);
        const ey = parseInt(document.getElementById('customEndYear').value);

        const start = new Date(sy, sm - 1, sd);
        const end   = new Date(ey, em - 1, ed);

        if (start > end) {
            alert('A data de início deve ser anterior à data de fim.');
            return;
        }
        applyPeriodDates(start, end);
        closeMonthPicker();
    };

    window.clearPeriodFilter = function() {
        const dateFrom = document.getElementById('filterDateFrom');
        const dateTo = document.getElementById('filterDateTo');
        if (dateFrom) dateFrom.value = '';
        if (dateTo) dateTo.value = '';
        
        const periodLabel = document.getElementById('periodLabel');
        if (periodLabel) periodLabel.textContent = 'Todo o Período';
        
        isAddingNew = false;
        const newRow = document.getElementById('new-transaction-row');
        if (newRow) newRow.remove();
        
        fetchTransactions(1);
        
        const modal = document.getElementById('monthPickerModal');
        if (modal && !modal.classList.contains('hidden')) {
            closeMonthPicker();
        }
    };

    window.switchPickerTab = function(tab) {
        const tabQuick  = document.getElementById('pickerTabQuick');
        const tabCustom = document.getElementById('pickerTabCustom');
        const btnQuick  = document.getElementById('tabQuick');
        const btnCustom = document.getElementById('tabCustom');
        if (tab === 'quick') {
            tabQuick.classList.remove('hidden');
            tabCustom.classList.add('hidden');
            btnQuick.className  = 'flex-1 py-2 rounded-md text-sm font-semibold transition-all bg-white text-primary shadow-sm';
            btnCustom.className = 'flex-1 py-2 rounded-md text-sm font-semibold transition-all text-gray-500 hover:bg-gray-200';
        } else {
            tabQuick.classList.add('hidden');
            tabCustom.classList.remove('hidden');
            btnQuick.className  = 'flex-1 py-2 rounded-md text-sm font-semibold transition-all text-gray-500 hover:bg-gray-200';
            btnCustom.className = 'flex-1 py-2 rounded-md text-sm font-semibold transition-all bg-white text-primary shadow-sm';
        }
    };

    window.openMonthPicker = function() {
        document.getElementById('monthPickerModal').classList.remove('hidden');
        document.getElementById('monthPickerModal').classList.add('flex');
        switchPickerTab('quick');
        renderMonthsGrid();
    };

    window.closeMonthPicker = function() {
        document.getElementById('monthPickerModal').classList.add('hidden');
        document.getElementById('monthPickerModal').classList.remove('flex');
    };

    const btnPrevYear = document.getElementById('prevYear');
    const btnNextYear = document.getElementById('nextYear');
    if (btnPrevYear) btnPrevYear.onclick = () => { pickerYear--; renderMonthsGrid(); };
    if (btnNextYear) btnNextYear.onclick = () => { pickerYear++; renderMonthsGrid(); };

    const btnPrev = document.getElementById('btnPrevPeriod');
    const btnNext = document.getElementById('btnNextPeriod');
    if (btnPrev) {
        btnPrev.onclick = () => {
            const dateFrom = document.getElementById('filterDateFrom');
            const dateTo   = document.getElementById('filterDateTo');
            if (!dateFrom.value || !dateTo.value) return;
            const start = new Date(dateFrom.value + 'T00:00:00');
            const end   = new Date(dateTo.value + 'T00:00:00');
            const diffDays = Math.round((end - start) / 86400000);
            start.setDate(start.getDate() - (diffDays + 1));
            end.setDate(end.getDate() - (diffDays + 1));
            applyPeriodDates(start, end);
        };
    }
    if (btnNext) {
        btnNext.onclick = () => {
            const dateFrom = document.getElementById('filterDateFrom');
            const dateTo   = document.getElementById('filterDateTo');
            if (!dateFrom.value || !dateTo.value) return;
            const start = new Date(dateFrom.value + 'T00:00:00');
            const end   = new Date(dateTo.value + 'T00:00:00');
            const diffDays = Math.round((end - start) / 86400000);
            start.setDate(start.getDate() + (diffDays + 1));
            end.setDate(end.getDate() + (diffDays + 1));
            applyPeriodDates(start, end);
        };
    }

    const btnOpenPicker = document.getElementById('btnOpenMonthPicker');
    if (btnOpenPicker) btnOpenPicker.onclick = openMonthPicker;

    initCustomTab();

    // Inicializar com os próximos 3 meses
    applyQuickPeriod('next_3_months');
    
    const btnFilter = document.getElementById('btnFilter');
    if (btnFilter) {
        btnFilter.onclick = () => {
            fetchTransactions(1);
            updateFilterButtonStyle();
            if (typeof closeFilterModal === 'function') {
                setTimeout(() => closeFilterModal(), 300);
            }
        };
    }

    const btnGoToCards = document.getElementById('btnGoToCards');
    if (btnGoToCards) {
        btnGoToCards.onclick = () => {
            const filterDesc = document.getElementById('filterDesc') ? document.getElementById('filterDesc').value : '';
            const filterCard = document.getElementById('filterCard') ? document.getElementById('filterCard').value : '';
            const filterInst = document.getElementById('filterInstitution') ? document.getElementById('filterInstitution').value : '';

            // CORREÇÃO: capturar os filtros de data ativos para passar ao cards.php
            const dateFrom = document.getElementById('filterDateFrom') ? document.getElementById('filterDateFrom').value : '';
            const dateTo   = document.getElementById('filterDateTo')   ? document.getElementById('filterDateTo').value   : '';

            // Prioridade: filterCard > filterDesc > filterInst
            const params = new URLSearchParams();

            if (filterCard) {
                params.set('card_id', filterCard);
            } else if (filterDesc) {
                params.set('filter', filterDesc);
            } else if (filterInst) {
                params.set('institution', filterInst);
            }

            // Sempre passa os filtros de data quando existirem
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo)   params.set('date_to',   dateTo);

            const queryString = params.toString();
            window.location.href = queryString ? 'cards.php?' + queryString : 'cards.php';
        };
    }

    function updateFilterButtonStyle() {
        const btn = document.getElementById('btnToggleFilters');
        if (!btn) return;
        
        const filters = [
            'filterDesc', 'filterCategoryType', 'filterCategory', 'filterSubcategory', 
            'filterInstitution', 'filterCard', 'filterStatus', 'filterValue'
        ];
        
        let isActive = false;
        filters.forEach(id => {
            const el = document.getElementById(id);
            if (el && el.value !== '') isActive = true;
        });
        
        if (isActive) {
            btn.style.backgroundColor = '#f44336'; // Vermelho
            btn.style.color = 'white';
            btn.style.borderRadius = '6px';
            btn.innerHTML = '<i class="fa fa-filter"></i><span style="position:absolute; top:-2px; right:-2px; width:8px; height:8px; background:#ffeb3b; border-radius:50%; border:1px solid #f44336;"></span>';
            btn.style.position = 'relative';
        } else {
            btn.style.backgroundColor = '';
            btn.style.color = '';
            btn.innerHTML = '<i class="fa fa-filter"></i>';
        }
    }
    
    // Inicializar o estilo do botão de filtro
    updateFilterButtonStyle();
    
    const btnClearFilters = document.getElementById('btnClearFilters');
    if (btnClearFilters) {
        btnClearFilters.onclick = () => {
            clearFilters();
            updateFilterButtonStyle();
            if (typeof closeFilterModal === 'function') {
                setTimeout(() => closeFilterModal(), 300);
            }
        };
    }

    const btnAdd = document.getElementById('btnAddInline');
    if (btnAdd) {
        btnAdd.onclick = function() {
            document.querySelectorAll('.transaction-row.editing').forEach(r => {
                r.classList.remove('editing');
                r.innerHTML = r.getAttribute('data-original-html');
            });
            createNewRow();
        };
    }

    const selectAll = document.getElementById('selectAll');
    if (selectAll) {
        selectAll.onchange = function() {
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = this.checked);
            handleCheckboxSelection();
        };
    }

    const tableBody = document.getElementById('tableBody');
    if (tableBody) {
        tableBody.onchange = (e) => {
            if (e.target.classList.contains('row-checkbox')) handleCheckboxSelection();
        };
    }

    const btnDeleteSelected = document.getElementById('btnDeleteSelected');
    if (btnDeleteSelected) {
        btnDeleteSelected.onclick = () => {
            const ids = Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
            if (ids.length) deleteTransaction(ids);
        };
    }
});

// Listener para seletor de quantidade de itens por página
document.addEventListener('DOMContentLoaded', function() {
    const perPageSelect = document.getElementById('perPageSelect');
    if (perPageSelect) {
        perPageSelect.value = perPage;
        perPageSelect.addEventListener('change', (e) => {
            perPage = parseInt(e.target.value);
            currentPage = 1;
            fetchTransactions(1);
        });
    }
    
    // Inicializa listeners de ordenação uma única vez via delegação
    initSortListeners();
});

// Função para adicionar listeners de ordenação aos headers usando delegação
function initSortListeners() {
    const thead = document.querySelector('.table-list-modern thead');
    if (!thead) return;

    // Remove listener antigo se existir para evitar duplicidade
    const newThead = thead.cloneNode(true);
    thead.parentNode.replaceChild(newThead, thead);

    newThead.addEventListener('click', function(e) {
        const th = e.target.closest('th');
        if (!th) return;

        const headers = Array.from(newThead.querySelectorAll('th'));
        const columnIndex = headers.indexOf(th);
        
        // Pula a coluna de checkbox (índice 0)
        if (columnIndex === 0) return;
        
        const icon = th.querySelector('i');
        if (!icon) return;
        
        e.preventDefault();
        e.stopPropagation();
        
        const columnNames = ['', 'event_date', 'effective_date', 'category_id', 'subcategory_id', 'institution_id', 'card_id', 'description', 'amount', 'status'];
        const newColumn = columnNames[columnIndex];
        
        if (sortColumn === newColumn) {
            sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            sortColumn = newColumn;
            sortDirection = 'asc';
        }
        
        // Atualiza visual dos ícones
        headers.forEach(h => {
            const i = h.querySelector('i');
            if (i) {
                i.className = 'fa fa-sort';
                i.style.color = '#999';
            }
        });
        
        if (icon) {
            icon.className = sortDirection === 'asc' ? 'fa fa-sort-up' : 'fa fa-sort-down';
            icon.style.color = '#333';
        }
        
        fetchTransactions(1);
    });
}
