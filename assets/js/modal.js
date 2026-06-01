document.addEventListener("DOMContentLoaded", () => {
  const modalOverlay = document.getElementById("modalOverlay");
  const modal = document.getElementById("modal");
  const modalTitle = document.getElementById("modalTitle");
  const modalForm = document.getElementById("modalForm");
  const modalConfirmDelete = document.getElementById("modalConfirmDelete");
  const modalConfirmName = document.getElementById("modalConfirmName");
  const btnAdd = document.getElementById("btnAdd");
  const closeModalBtn = document.getElementById("closeModal");
  const cancelDeleteBtn = document.getElementById("cancelDelete");
  const confirmDeleteBtn = document.getElementById("confirmDeleteBtn");

  let currentMode = "add";
  let deleteId = null;

  function openModal(mode, data = {}) {
    currentMode = mode;
    modalOverlay.classList.add("show");
    modal.classList.add("show");

    if (mode === "add") {
      modalTitle.textContent = "Adicionar";
      modalForm.style.display = "block";
      modalConfirmDelete.style.display = "none";
      modalForm.reset();
      if (modalForm.querySelector("input")) {
        modalForm.querySelector("input").focus();
      }
    } else if (mode === "edit") {
      modalTitle.textContent = "Editar";
      modalForm.style.display = "block";
      modalConfirmDelete.style.display = "none";
      for (const key in data) {
        const input = modalForm.querySelector(`[name='${key}']`);
        if (input) input.value = data[key];
      }
      if (modalForm.querySelector("input")) {
        modalForm.querySelector("input").focus();
      }
    } else if (mode === "delete") {
      modalTitle.textContent = "Confirmar exclusão";
      modalForm.style.display = "none";
      modalConfirmDelete.style.display = "block";
      modalConfirmName.textContent = data.name || "";
      deleteId = data.id;
    }
  }

  function closeModal() {
    modalOverlay.classList.remove("show");
    modal.classList.remove("show");
  }

  if (btnAdd) {
    btnAdd.addEventListener("click", () => openModal("add"));
  }
  if (closeModalBtn) {
    closeModalBtn.addEventListener("click", closeModal);
  }
  if (cancelDeleteBtn) {
    cancelDeleteBtn.addEventListener("click", closeModal);
  }

  document.querySelectorAll(".btn-edit").forEach(btn => {
    btn.addEventListener("click", () => {
      const tr = btn.closest("tr");
      const data = {};
      tr.querySelectorAll("[data-field]").forEach(span => {
        data[span.dataset.field] = span.textContent.trim();
      });
      data.id = tr.dataset.id;
      openModal("edit", data);
    });
  });

  document.querySelectorAll(".btn-delete").forEach(btn => {
    btn.addEventListener("click", () => {
      const tr = btn.closest("tr");
      const id = tr.dataset.id;
      const nameCell = tr.querySelector("[data-field='name']") || tr.querySelector("td");
      const name = nameCell ? nameCell.textContent.trim() : "";
      openModal("delete", { id, name });
    });
  });

  if (confirmDeleteBtn) {
    confirmDeleteBtn.addEventListener("click", () => {
      if (deleteId) {
        const form = document.createElement("form");
        form.method = "POST";
        form.action = window.location.href;
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = "delete_id";
        input.value = deleteId;
        form.appendChild(input);
        document.body.appendChild(form);
        form.submit();
      }
    });
  }

  window.addEventListener("click", e => {
    if (e.target === modalOverlay) closeModal();
  });

  document.addEventListener("keydown", e => {
    if (e.key === "Escape") closeModal();
  });
});

/**
 * Exibe uma notificação no canto superior direito da tela.
 * @param {string} message A mensagem a ser exibida.
 * @param {string} type O tipo de notificação ('success' ou 'error').
 */
window.showNotification = function(message, type = 'success') {
    let notification = document.getElementById('globalNotification');
    if (!notification) {
        notification = document.createElement('div');
        notification.id = 'globalNotification';
        notification.className = 'notification';
        document.body.appendChild(notification);
    }

    notification.textContent = message;
    notification.className = 'notification show';
    
    if (type === 'error') {
        notification.classList.add('error');
    } else {
        notification.classList.remove('error');
    }

    // Remove a notificação após 3 segundos
    setTimeout(() => {
        notification.classList.remove('show');
    }, 3000);
}
