function initCharts(labels, receitas, despesas, saldoAcum, catDesp, catRec) {
  // Gráfico de Barras: Receitas x Despesas (mensal)
  new Chart(document.getElementById('bar1'), {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [
        { label: 'Receitas', data: receitas, backgroundColor: 'rgba(75, 192, 192, 0.6)' },
        { label: 'Despesas', data: despesas, backgroundColor: 'rgba(255, 99, 132, 0.6)' }
      ]
    },
    options: {
      responsive: true,
      scales: {
        x: { stacked: false },
        y: { stacked: false }
      }
    }
  });

  // Gráfico de Linha: Saldo Acumulado
  new Chart(document.getElementById('line1'), {
    type: 'line',
    data: {
      labels: labels,
      datasets: [
        { label: 'Saldo Acumulado', data: saldoAcum, tension: 0.3, borderColor: 'rgba(54, 162, 235, 1)', backgroundColor: 'rgba(54, 162, 235, 0.2)', fill: true }
      ]
    },
    options: {
      responsive: true,
      scales: {
        y: { beginAtZero: false }
      }
    }
  });

  // Gráfico de Pizza: Despesas por Categoria (mês atual)
  new Chart(document.getElementById('pie1'), {
    type: 'pie',
    data: {
      labels: Object.keys(catDesp),
      datasets: [
        {
          data: Object.values(catDesp),
          backgroundColor: [
            '#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40',
            '#FFCD56', '#4DB6AC', '#F06292', '#BA68C8', '#4FC3F7', '#81C784'
          ]
        }
      ]
    },
    options: {
      responsive: true,
      plugins: {
        legend: { position: 'top' }
      }
    }
  });

  // Gráfico de Pizza: Receitas por Categoria (mês atual)
  new Chart(document.getElementById('pie2'), {
    type: 'pie',
    data: {
      labels: Object.keys(catRec),
      datasets: [
        {
          data: Object.values(catRec),
          backgroundColor: [
            '#4BC0C0', '#FFCE56', '#36A2EB', '#FF6384', '#9966FF', '#FF9F40',
            '#81C784', '#F06292', '#BA68C8', '#4FC3F7', '#FFCD56', '#4DB6AC'
          ]
        }
      ]
    },
    options: {
      responsive: true,
      plugins: {
        legend: { position: 'top' }
      }
    }
  });
}
