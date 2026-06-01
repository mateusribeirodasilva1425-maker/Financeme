// Dashboard dinâmico - Despesas, Receitas e Evolução Mensal
(function(){

  // Helper: cria paleta básica repetitiva
  function palette(n) {
    const base = ['#1B5E20','#2E7D32','#388E3C','#66BB6A','#81C784','#A5D6A7','#C8E6C9','#E8F5E9'];
    const out = [];
    for (let i=0;i<n;i++) out.push(base[i % base.length]);
    return out;
  }

  // DESPESAS - pizza
  (function(){
    const el = document.getElementById('chart-despesas');
    if (!el) return;
    const ctx = el.getContext('2d');
    fetch('api/chart_data.php')
      .then(res => res.json())
      .then(data => {
        const rows = data.despesas_por_categoria || [];
        const labels = rows.map(r => r.categoria + ' (' + r.percent + '%)');
        const values = rows.map(r => r.total);
        const colors = palette(values.length);
        new Chart(ctx, {
          type: 'pie',
          data: { labels: labels, datasets: [{ data: values, backgroundColor: colors }] },
          options: {
            plugins: {
              legend: { labels: { color: '#F1F8E9' } },
              tooltip: {
                callbacks: {
                  label: function(context) {
                    const val = context.raw || 0;
                    const total = values.reduce((a,b)=>a+b,0);
                    const perc = total ? ((val/total)*100).toFixed(1) : 0;
                    return context.label + ': ' + val + ' (' + perc + '%)';
                  }
                }
              }
            }
          }
        });
      }).catch(err => console.error('Erro despesas:', err));
  })();

  // RECEITAS - pizza
  (function(){
    const el = document.getElementById('chart-receitas');
    if (!el) return;
    const ctx = el.getContext('2d');
    fetch('api/chart_income.php')
      .then(res => res.json())
      .then(data => {
        const rows = data.receitas_por_categoria || [];
        const labels = rows.map(r => r.categoria + ' (' + r.percent + '%)');
        const values = rows.map(r => r.total);
        const colors = palette(values.length);
        new Chart(ctx, {
          type: 'pie',
          data: { labels: labels, datasets: [{ data: values, backgroundColor: colors }] },
          options: { plugins: { legend: { labels: { color: '#F1F8E9' } } , tooltip: { callbacks: { label: function(context){ const val = context.raw||0; const total = values.reduce((a,b)=>a+b,0); const perc = total?((val/total)*100).toFixed(1):0; return context.label + ': ' + val + ' (' + perc + '%)'; } } } } }
        });
      }).catch(err => console.error('Erro receitas:', err));
  })();

  // MENSAL - linha com receitas e despesas
  (function(){
    const el = document.getElementById('chart-mensal');
    if (!el) return;
    const ctx = el.getContext('2d');
    fetch('api/chart_monthly.php')
      .then(res => res.json())
      .then(data => {
        const rows = data.monthly || [];
        const labels = rows.map(r => r.ym);
        const receitas = rows.map(r => r.receitas);
        const despesas = rows.map(r => r.despesas);
        new Chart(ctx, {
          type: 'line',
          data: {
            labels: labels,
            datasets: [
              { label: 'Receitas', data: receitas, fill: false, tension: 0.3 },
              { label: 'Despesas', data: despesas, fill: false, tension: 0.3 }
            ]
          },
          options: {
            plugins: { legend: { labels: { color: '#F1F8E9' } } },
            scales: {
              x: { ticks: { color: '#F1F8E9' } },
              y: { ticks: { color: '#F1F8E9' } }
            }
          }
        });
      }).catch(err => console.error('Erro mensal:', err));
  })();

  // Painel resumo rápido (se existir elemento)
  (function(){
    const el = document.getElementById('summary-panel');
    if (!el) return;
    Promise.all([fetch('api/chart_data.php').then(r=>r.json()), fetch('api/chart_income.php').then(r=>r.json())])
      .then(([dDesp,dRec])=>{
        const totalDesp = dDesp.total_despesas || 0;
        const totalRec = dRec.total_receitas || 0;
        const saldo = (totalRec - totalDesp).toFixed(2);
        el.innerHTML = `<div><strong>Total Receitas:</strong> ${totalRec}</div>
                        <div><strong>Total Despesas:</strong> ${totalDesp}</div>
                        <div><strong>Saldo:</strong> ${saldo}</div>`;
      }).catch(()=>{ el.innerHTML = '<em>Resumo indisponível</em>'; });
  })();

})();