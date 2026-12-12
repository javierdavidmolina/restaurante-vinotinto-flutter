<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#2E0508">
  <meta name="description" content="Administración del menú del Restaurante Vinotinto.">
  <title>Menú | Restaurante Vinotinto</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700&family=Lato:ital,wght@0,300;0,400;0,700;1,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/identidad.css') }}">
  <link rel="stylesheet" href="{{ asset('css/app.css') }}">
  <script src="{{ asset('js/storage.js') }}" defer></script>
  <script src="{{ asset('js/ui.js') }}" defer></script>
  <script src="{{ asset('js/menu.js') }}" defer></script>
</head>
<body class="app-shell" data-page="menu">
  <header class="app-header">
    <div class="app-header__marca">
      <a class="app-header__logo-link" href="dashboard.html" aria-label="Restaurante Vinotinto, inicio">
        <img class="app-header__logo" src="{{ asset('img/logo.png') }}" alt="">
      </a>
      <span class="app-header__nombre">Restaurante <strong>Vinotinto</strong></span>
    </div>

    <button class="app-header__menu" id="menu-toggle" type="button" aria-controls="app-sidebar"
      aria-expanded="false" aria-label="Abrir menú">
      <svg aria-hidden="true" viewBox="0 0 24 24">
        <path d="M4 7h16M4 12h16M4 17h16"></path>
      </svg>
    </button>

    <div class="app-header__usuario">
      <div class="app-header__identidad">
        <span class="app-header__saludo">Sesión activa</span>
        <strong id="usuario-nombre">Usuario</strong>
        <span class="badge-rol" id="usuario-rol">Rol</span>
      </div>
      <button class="btn btn--contorno app-header__salir" id="cerrar-sesion" type="button">
        <svg aria-hidden="true" viewBox="0 0 24 24">
          <path d="M10 17l5-5-5-5m5 5H3m9-9h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path>
        </svg>
        <span>Cerrar sesión</span>
      </button>
    </div>
  </header>

  <div class="app-layout">
    <aside class="app-sidebar" id="app-sidebar" aria-label="Navegación principal">
      <div class="app-sidebar__encabezado">
        <span class="etiqueta">Administración</span>
        <span class="app-sidebar__sello">✦ <span>Casa Vinotinto</span> ✦</span>
      </div>
      <nav class="app-nav" id="app-nav"></nav>
      <div class="app-sidebar__pie">
        <span class="app-sidebar__estrella" aria-hidden="true">✦</span>
        <p>Tradición, sabor<br>y hospitalidad</p>
      </div>
    </aside>
    <button class="app-overlay" id="sidebar-overlay" type="button" aria-label="Cerrar menú" tabindex="-1" hidden></button>

    <main class="app-main">
      <div class="app-contenido menu-admin-pagina">
        <div class="app-miga">
          <span>Restaurante Vinotinto</span>
          <span aria-hidden="true">/</span>
          <strong>Menú</strong>
        </div>

        <section class="menu-admin-hero" aria-labelledby="menu-admin-titulo">
          <div>
            <span class="etiqueta">Administración de carta</span>
            <h1 id="menu-admin-titulo">Menú del restaurante</h1>
            <p>Activa los productos disponibles y desactiva temporalmente los que no estén en servicio.</p>
          </div>
          <span class="menu-admin-hero__ornamento" aria-hidden="true">✦</span>
          <div class="divisor menu-admin-hero__divisor" aria-hidden="true"><span>✦</span></div>
        </section>

        <section class="menu-admin-contenido" aria-labelledby="menu-admin-lista-titulo">
          <div class="menu-admin-barra">
            <div>
              <span class="etiqueta">Catálogo</span>
              <h2 id="menu-admin-lista-titulo">Productos</h2>
              <p>Agregar y editar productos sigue disponible en la página Pedidos.</p>
            </div>
            <button class="btn btn--contorno menu-admin-actualizar" id="menu-admin-actualizar" type="button">
              Actualizar
            </button>
          </div>

          <div class="menu-admin-filtros" role="group" aria-label="Filtrar productos por estado">
            <button class="menu-admin-filtro menu-admin-filtro--activo" type="button" data-filtro="todos" aria-pressed="true">Todos</button>
            <button class="menu-admin-filtro" type="button" data-filtro="activos" aria-pressed="false">Activos</button>
            <button class="menu-admin-filtro" type="button" data-filtro="desactivados" aria-pressed="false">Desactivados</button>
          </div>

          <p class="menu-admin-error" id="menu-admin-error" role="alert" hidden></p>
          <div class="menu-admin-lista" id="menu-admin-lista" aria-live="polite"></div>
        </section>
      </div>
    </main>
  </div>
</body>
</html>
