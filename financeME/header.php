<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/database.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="style.css" />
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css" />
  <link rel="stylesheet" href="sidebar_custom.css" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            primary: '#4CAF50',
            secondary: '#f44336',
            vivid: '#ff5722',
          }
        }
      }
    }
  </script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

  <script src="https://code.jquery.com/jquery-3.5.1.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script defer src="../assets/js/modal.js"></script>
</head>
<body>
  <?php $is_categories_page = strpos($_SERVER['REQUEST_URI'], 'categories.php') !== false; ?>
  <button id="globalSidebarToggle" class="global-toggle" aria-label="Menu">
    <i class="fa-solid fa-bars"></i>
  </button>

  <!-- Sidebar -->
  <div class="sidebar-wrapper" id="appSidebar" role="navigation" aria-hidden="false">
    <div class="brand">
      <img src="logo.png" alt="logo" />
      <strong class="brand-text"></strong>
    </div>
    <nav>
      <a href="home.php"><i class="fa-solid fa-home"></i><span class="label">Home</span></a>
      <a href="institutions.php"><i class="fa-solid fa-landmark"></i><span class="label">Instituições</span></a>
      <a href="categories.php"><i class="fa-solid fa-tags"></i><span class="label">Categorias</span></a>
      <a href="cards.php"><i class="fa-solid fa-credit-card"></i><span class="label">Cartões</span></a>
      <a href="planning.php"><i class="fa-solid fa-calendar-check"></i><span class="label">Planejamento</span></a>
      <a href="transactions.php"><i class="fa-solid fa-file-invoice-dollar"></i><span class="label">Lançamentos</span></a>
      <a href="users.php"><i class="fa-solid fa-users"></i><span class="label">Usuários</span></a>
      <a href="settings.php"><i class="fa-solid fa-cog"></i><span class="label">Configurações</span></a>
      <a href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i><span class="label">Sair</span></a>
    </nav>
  </div>

  <div class="sidebar-backdrop" aria-hidden="true"></div>

  <script defer src="../assets/js/sidebar.js"></script>
  <style>
    /* Estilos Globais de Maximização */
    body, html {
      overflow-x: hidden !important;
      width: 100%;
    }
    h1, h2 {
      margin-top: 12px !important;
      margin-left: 60px !important; /* Aumentado para não sobrepor o botão do menu */
      font-size: 1.5em !important;
    }
    /* Garantir que o container de conteúdo ocupe todo o espaço */
    .content-wrap {
      width: calc(100% - 250px) !important;
      max-width: none !important;
      margin-left: 250px !important;
      padding: 0 !important;
      overflow-x: hidden !important;
      transition: all 0.3s ease;
    }
    body.sidebar-collapsed .content-wrap {
      width: 100% !important;
      margin-left: 0 !important;
    }
    @media (max-width: 900px) {
      .content-wrap {
        width: 100% !important;
        margin-left: 0 !important;
      }
    }
    /* Ajustes específicos para a página de lançamentos */
    .action-bar-top, .table-footer {
      width: 100% !important;
      padding: 12px 10px !important;
      box-sizing: border-box !important;
    }
    .table-list-modern {
      width: 100% !important;
      border-radius: 0 !important;
    }
  </style>
  <!-- end header -->
</body>
</html>
