(function () {
  var sidebar = document.getElementById('appSidebar');
  var toggle = document.getElementById('globalSidebarToggle');
  var backdrop = document.querySelector('.sidebar-backdrop');

  // Apply or remove collapsed state on body
  function applyCollapsed(collapsed) {
    if (collapsed) {
      sidebar.classList.add('closed');
      document.body.classList.add('sidebar-collapsed');
      // Adicionar classe para recolhimento total do dashboard
      document.body.classList.add('dashboard-full-width');
    } else {
      sidebar.classList.remove('closed');
      document.body.classList.remove('sidebar-collapsed');
      // Remover classe para recolhimento total do dashboard
      document.body.classList.remove('dashboard-full-width');
    }
    localStorage.setItem('finance_sidebar_collapsed', collapsed ? '1' : '0');
  }

  // Initialize from storage
  if (localStorage.getItem('finance_sidebar_collapsed') === '1') {
    applyCollapsed(true);
  }

  // Ocultar sidebar automaticamente ao navegar entre páginas (desktop)
  var links = sidebar.querySelectorAll('nav a');
  links.forEach(function (link) {
    link.addEventListener('click', function (event) {
      if (window.innerWidth > 900) {
        // Desktop: colapsar sidebar automaticamente
        applyCollapsed(true);
      }
    });
  });

  // Toggle behavior
  toggle.addEventListener('click', function (e) {


    if (window.innerWidth <= 900) {
      // mobile overlay
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('show');
      document.body.style.overflow = sidebar.classList.contains('open') ? 'hidden' : 'auto';
    } else {
      // Desktop: toggle o estado
      applyCollapsed(!sidebar.classList.contains('closed'));
    }
  });

  backdrop.addEventListener('click', function () {
    sidebar.classList.remove('open');
    backdrop.classList.remove('show');
    document.body.style.overflow = 'auto';
  });

  window.addEventListener('resize', function () {
    if (window.innerWidth > 900) {
      sidebar.classList.remove('open');
      backdrop.classList.remove('show');
      document.body.style.overflow = 'auto';
    }
  });


})();
