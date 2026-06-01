/*
 * utils.js - Funções utilitárias globais
 */

/**
 * Exibe um popup de notificação no canto superior direito.
 * @param {string} message A mensagem a ser exibida.
 * @param {'success'|'error'|'info'} type O tipo de notificação (controla a cor).
 */
function showNotification(message, type = 'info') {
    const popup = document.getElementById('notification-popup');
    if (!popup) {
        console.error('Elemento #notification-popup não encontrado.');
        return;
    }

    // Limpa classes e conteúdo
    popup.className = '';
    popup.textContent = message;

    // Adiciona classes de estilo e mostra
    popup.classList.add(type, 'show');

    // Esconde após 3 segundos
    setTimeout(() => {
        popup.classList.remove('show');
    }, 3000);
}

// Adiciona a função ao escopo global (se necessário, para ser acessível em outros scripts)
window.showNotification = showNotification;
