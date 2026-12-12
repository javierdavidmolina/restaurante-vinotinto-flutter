<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#2E0508">
  <meta name="description" content="Historial de ventas y pagos del Restaurante Vinotinto.">
  <title>Historial | Restaurante Vinotinto</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700&family=Lato:ital,wght@0,300;0,400;0,700;1,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/identidad.css') }}">
  <link rel="stylesheet" href="{{ asset('css/app.css') }}">
  <script src="{{ asset('js/storage.js') }}" defer></script>
  <script src="{{ asset('js/ui.js') }}" defer></script>
  <script src="{{ asset('js/comprobante.js') }}" defer></script>
  <script src="{{ asset('js/historial.js') }}" defer></script>
</head>
<body class="app-shell" data-page="historial">
  <header class="app-header">
    <div class="app-header__marca">
      <a class="app-header__logo-link" href="dashboard.html" aria-label="Restaurante Vinotinto, inicio">
        <img class="app-header__logo" src="{{ asset('img/logo.png') }}" alt="">
      </a>
      <span class="app-header__nombre">Restaurante <strong>Vinotinto</strong></span>
    </div>
    <button class="app-header__menu" id="menu-toggle" type="button" aria-controls="app-sidebar"
      aria-expanded="false" aria-label="Abrir menú">
      <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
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
      <div class="app-contenido historial-pagina">
        <div class="app-miga">
          <span>Restaurante Vinotinto</span><span aria-hidden="true">/</span><strong>Historial</strong>
        </div>
        <section class="historial-hero" aria-labelledby="historial-titulo">
          <div>
            <span class="etiqueta">Registro de ventas</span>
            <h1 id="historial-titulo">Historial de cuentas</h1>
            <p>Consulta cierres, recaudos y comprobantes del servicio.</p>
          </div>
          <span class="historial-hero__ornamento" aria-hidden="true">✦</span>
          <div class="divisor historial-hero__divisor" aria-hidden="true"><span>✦</span></div>
        </section>

        <section class="historial-resumen" aria-label="Resumen del periodo">
          <article class="historial-metrica tarjeta">
            <span class="etiqueta">Recaudo del periodo</span>
            <strong id="historial-total-vendido">$0</strong>
            <span>Pagos registrados en las cuentas mostradas</span>
          </article>
          <article class="historial-metrica tarjeta">
            <span class="etiqueta">Cuentas cerradas</span>
            <strong id="historial-cuentas-cerradas">0</strong>
            <span>Pedidos con cuenta finalizada</span>
          </article>
          <article class="historial-metrica tarjeta">
            <span class="etiqueta">Efectivo</span>
            <strong id="historial-total-efectivo">$0</strong>
            <span>Abonos y pagos recibidos</span>
          </article>
          <article class="historial-metrica tarjeta">
            <span class="etiqueta">Tarjeta</span>
            <strong id="historial-total-tarjeta">$0</strong>
            <span>Abonos y pagos recibidos</span>
          </article>
        </section>

        <section class="historial-panel tarjeta" aria-labelledby="historial-lista-titulo">
          <form class="historial-filtros" id="historial-filtros">
            <div>
              <label for="historial-fecha-desde">Desde</label>
              <input id="historial-fecha-desde" name="fecha_desde" type="date" required>
            </div>
            <div>
              <label for="historial-fecha-hasta">Hasta</label>
              <input id="historial-fecha-hasta" name="fecha_hasta" type="date" required>
            </div>
            <div>
              <label for="historial-metodo">Método de pago</label>
              <select id="historial-metodo" name="metodo_pago">
                <option value="">Todos los métodos</option>
                <option value="efectivo">Efectivo</option>
                <option value="tarjeta">Tarjeta</option>
              </select>
            </div>
            <div class="historial-filtros__acciones">
              <button class="btn btn--primario" type="submit">Aplicar filtros</button>
              <button class="btn btn--contorno" id="historial-limpiar" type="button">Limpiar</button>
            </div>
          </form>

          <div class="historial-lista__encabezado">
            <div>
              <span class="etiqueta">Cuentas finalizadas</span>
              <h2 id="historial-lista-titulo">Ventas cerradas</h2>
            </div>
            <button class="btn btn--contorno" id="historial-actualizar" type="button">Actualizar</button>
          </div>
          <p class="historial-mensaje" id="historial-error" role="alert" hidden></p>
          <div class="historial-cargando" id="historial-cargando" role="status" hidden>
            Consultando el historial…
          </div>
          <div class="historial-vacio" id="historial-vacio" hidden>
            <span aria-hidden="true">✦</span>
            <h3>No hay cuentas para este periodo</h3>
            <p>Prueba con otras fechas o limpia el filtro de método de pago.</p>
          </div>
          <div class="historial-tabla-contenedor" id="historial-tabla-contenedor" hidden>
            <table class="historial-tabla">
              <thead>
                <tr>
                  <th scope="col">Cierre</th>
                  <th scope="col">Mesa</th>
                  <th scope="col">Total</th>
                  <th scope="col">Descuento</th>
                  <th scope="col">Pagado</th>
                  <th scope="col">Métodos</th>
                  <th scope="col">Cobró</th>
                  <th scope="col"><span class="visually-hidden">Comprobante</span></th>
                </tr>
              </thead>
              <tbody id="historial-filas"></tbody>
            </table>
          </div>
          <div class="historial-movil" id="historial-movil" hidden></div>
        </section>
        <footer class="app-pie">Restaurante Vinotinto <span>·</span> Bogotá</footer>
      </div>
    </main>
  </div>

  <dialog class="app-modal pagos-modal" id="pagos-comprobante" aria-labelledby="comprobante-titulo">
    <article class="app-modal__tarjeta app-modal__tarjeta--form tarjeta pagos-comprobante">
      <div class="pagos-comprobante__marca" aria-hidden="true">✦ Casa Vinotinto ✦</div>
      <h2 id="comprobante-titulo">Comprobante de pago</h2>
      <div id="comprobante-contenido"></div>
      <div class="app-modal__acciones pagos-comprobante__acciones">
        <button class="btn btn--contorno" id="comprobante-cerrar" type="button">Cerrar</button>
        <button class="btn btn--primario" id="comprobante-imprimir" type="button">Imprimir</button>
      </div>
    </article>
  </dialog>
</body>
</html>
