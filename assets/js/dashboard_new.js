// ========================================
// DASHBOARD NOVO - JAVASCRIPT
// ========================================

// Variáveis globais
let categoryChart = null;
let monthlyChart = null;
let dashboardData = null;
let transactionsTable = null; // Para a tabela DataTables

// ========================================
// INICIALIZAÇÃO
// ========================================

document.addEventListener('DOMContentLoaded', function() {
    console.log('Dashboard carregado');
    
    // Carregar dados do backend
    loadDashboardData();
    
    // Configurar event listeners
    setupEventListeners();
    
    // O dashboard agora é a única aba, então não precisamos de listeners de aba.
});

// ========================================
// CARREGAR DADOS DO BACKEND
// ========================================

function loadDashboardData() {
    const urlParams = new URLSearchParams(window.location.search);
    const months = urlParams.get('months');
    const year = urlParams.get('year') || new Date().getFullYear(); // Pega o ano da URL ou o ano atual
    
    let apiUrl = `../api/dashboard_data.php?year=${year}`;
    if (months) {
        apiUrl += `&months=${months}`;
    }
    
    fetch(apiUrl)
        .then(response => {
            if (!response.ok) {
                throw new Error(`Erro HTTP! Status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Dados recebidos:', data);
            dashboardData = data;
            
            // Atualizar KPIs
            updateKPIs(data.kpis);
            
            // Criar gráficos
            createCategoryChart(data.percentual_por_tipo);
            createMonthlyChart(data.receitas_x_gastos);
            
            // As abas "Dados" e "Tabelas" foram removidas.
            // O dashboard principal está pronto.
        })
        .catch(error => {
            console.error('Erro ao carregar dados:', error);
            // Não mostrar erro, apenas deixar os KPIs e gráficos vazios/com zero
        });
}

// ========================================
// ATUALIZAR KPIs
// ========================================

function updateKPIs(kpis) {
    const totalReceitasEl = document.getElementById('total-receitas');
    const totalDespesasEl = document.getElementById('total-despesas');
    const saldoGeralEl = document.getElementById('saldo-geral');
    
    if (totalReceitasEl) {
        totalReceitasEl.textContent = formatCurrency(kpis.total_receitas);
    }
    
    if (totalDespesasEl) {
        totalDespesasEl.textContent = formatCurrency(kpis.total_despesas);
    }
    
    // Calcular e exibir saldo geral
    if (saldoGeralEl) {
        const saldoGeral = kpis.total_receitas - kpis.total_despesas;
        saldoGeralEl.textContent = formatCurrency(saldoGeral);
        // Aplicar cor verde se positivo, vermelho se negativo
        if (saldoGeral >= 0) {
            saldoGeralEl.style.color = '#4caf50'; // Verde
        } else {
            saldoGeralEl.style.color = '#dc3545'; // Vermelho
        }
    }
}



// ========================================
// CRIAR GRÁFICO DE ROSCA (PERCENTUAL POR CATEGORIA)
// ========================================

function createCategoryChart(categoryData) {
    const ctx = document.getElementById('categoryChart');
    
    if (!ctx) {
        console.error('Canvas para categoryChart não encontrado');
        return;
    }
    
    // Destruir gráfico anterior se existir
    if (categoryChart) {
        categoryChart.destroy();
    }
    
    const receita = categoryData.receita || { total: 0, percentual: 0 };
    const despesa = categoryData.despesa || { total: 0, percentual: 0 };
    
    categoryChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Receita', 'Despesa'],
            datasets: [{
                data: [receita.percentual, despesa.percentual],
                backgroundColor: ['#4caf50', '#333333'], // Verde para Receita, Cinza para Despesa
                borderColor: ['#1f7a1f', '#1a1a1a'], // Verde Escuro para Receita, Preto para Despesa
                borderWidth: 2,
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        font: { size: 12, weight: 'bold' },
                        color: '#333333',
                        padding: 15,
                        usePointStyle: true
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.label + ': ' + context.parsed + '%';
                        }
                    }
                }
            }
        }
    });
}

// ========================================
// CRIAR GRÁFICO DE LINHA (RECEITAS X GASTOS)
// ========================================

function createMonthlyChart(monthlyData) {
    const ctx = document.getElementById('monthlyChart');
    
    if (!ctx) {
        console.error('Canvas para monthlyChart não encontrado');
        return;
    }
    
    // Destruir gráfico anterior se existir
    if (monthlyChart) {
        monthlyChart.destroy();
    }
    
    // Preparar dados para o gráfico
    const labels = monthlyData.map(item => item.mes_abbr);
    const receitas = monthlyData.map(item => item.receita);
    const despesas = monthlyData.map(item => item.despesa);
    
    monthlyChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Receita',
                    data: receitas,
                    borderColor: '#4caf50', // Verde
                    backgroundColor: 'rgba(76, 175, 80, 0.1)',
                    borderWidth: 3,
                    fill: false,
                    tension: 0.4,
                    pointRadius: 5,
                    pointBackgroundColor: '#4caf50',
                    pointBorderColor: '#1f7a1f',
                    pointBorderWidth: 2,
                    pointHoverRadius: 7
                },
                {
                    label: 'Despesa',
                    data: despesas,
                    borderColor: '#333333',
                    backgroundColor: 'rgba(51, 51, 51, 0.1)',
                    borderWidth: 3,
                    fill: false,
                    tension: 0.4,
                    pointRadius: 5,
                    pointBackgroundColor: '#333333',
                    pointBorderColor: '#1a1a1a',
                    pointBorderWidth: 2,
                    pointHoverRadius: 7
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        font: { size: 12, weight: 'bold' },
                        color: '#333333',
                        padding: 15,
                        usePointStyle: true
                    }
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    padding: 12,
                    titleFont: { size: 13, weight: 'bold' },
                    bodyFont: { size: 12 },
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + formatCurrency(context.parsed.y);
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)',
                        drawBorder: true
                    },
                    ticks: {
                        font: { size: 11 },
                        color: '#666666',
                        callback: function(value) {
                            return 'R$ ' + value.toLocaleString('pt-BR');
                        }
                    }
                },
                x: {
                    grid: {
                        display: false
                    },
                    ticks: {
                        font: { size: 11, weight: 'bold' },
                        color: '#333333'
                    }
                }
            }
        }
    });
}

// ========================================
// CONFIGURAR EVENT LISTENERS
// ========================================

function setupEventListeners() {
    // Abas
    const tabBtns = document.querySelectorAll('.tab-btn');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const tabName = this.getAttribute('data-tab');
            switchTab(tabName);
        });
    });
    
    // --- Lógica do Filtro de Mês ---
    const filterToggleBtn = document.getElementById('filterToggleBtn');
    const monthFilterContainer = document.getElementById('monthFilterContainer');
    const monthButtons = document.querySelectorAll('.filter-btn-month');
    const applyMonthFilterBtn = document.getElementById('applyMonthFilter');

    // 1. Mostrar/Esconder o container de meses
    if (filterToggleBtn) {
        filterToggleBtn.addEventListener('click', function() {
            monthFilterContainer.classList.toggle('hidden');
        });
    }

    // 2. Seleção Múltipla de Meses
    monthButtons.forEach(button => {
        button.addEventListener('click', function() {
            this.classList.toggle('active');
        });
    });

    // 3. Aplicar Filtro
    if (applyMonthFilterBtn) {
        applyMonthFilterBtn.addEventListener('click', function() {
            const selectedMonths = Array.from(monthButtons)
                .filter(btn => btn.classList.contains('active'))
                .map(btn => btn.dataset.month);

            monthFilterContainer.classList.add('hidden'); // Esconde o filtro

            // Recarrega a página com os meses selecionados na URL
            // O formato será ?months=01,03,05
            const url = new URL(window.location.href);
            
            if (selectedMonths.length > 0) {
                url.searchParams.set('months', selectedMonths.join(','));
            } else {
                url.searchParams.delete('months');
            }
            
            // Mantém o ano atual se estiver na URL
            const currentYear = url.searchParams.get('year') || new Date().getFullYear();
            url.searchParams.set('year', currentYear);
            
            window.location.href = url.toString();
        });
    }

    // 4. Manter estado ativo dos botões de mês (se houver filtro na URL)
    const urlParams = new URLSearchParams(window.location.search);
    const activeMonths = urlParams.get('months') ? urlParams.get('months').split(',') : [];

    monthButtons.forEach(button => {
        if (activeMonths.includes(button.dataset.month)) {
            button.classList.add('active');
        }
    });
}

// ========================================
// TROCAR ABA
// ========================================

function switchTab(tabName) {
    // Remover classe active de todos os botões e conteúdos
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    document.querySelectorAll('.tab-content').forEach(content => {
        content.classList.remove('active');
    });
    
    // Adicionar classe active ao botão e conteúdo clicado
    document.querySelector(`[data-tab="${tabName}"]`).classList.add('active');
    document.getElementById(tabName).classList.add('active');
    
    // Redimensionar gráficos se necessário
    if (tabName === 'dashboard') {
        setTimeout(() => {
            if (categoryChart) categoryChart.resize();
            if (monthlyChart) monthlyChart.resize();
        }, 100);
    } else if (tabName === 'tabelas' && transactionsTable) {
        // Redesenhar a tabela DataTables quando a aba for ativada
        setTimeout(() => {
            transactionsTable.columns.adjust().draw();
        }, 100);
    }
}

// ========================================
// FUNÇÕES UTILITÁRIAS
// ========================================

function formatCurrency(value) {
    return new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL'
    }).format(value);
}



// A função loadDashboardDataForMonth foi integrada na loadDashboardData para suportar múltiplos meses.
// A função loadDashboardData agora lê os parâmetros 'months' e 'year' da URL.
