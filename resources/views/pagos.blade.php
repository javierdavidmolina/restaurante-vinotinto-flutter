<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#2E0508">
  <meta name="description" content="Cuentas y pagos del Restaurante Vinotinto.">
  <title>Pagos | Restaurante Vinotinto</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700&family=Lato:ital,wght@0,300;0,400;0,700;1,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/identidad.css') }}">
  <link rel="stylesheet" href="{{ asset('css/app.css') }}">
  <script src="{{ asset('js/storage.js') }}" defer></script>
  <script src="{{ asset('js/ui.js') }}" defer></script>
  <script src="{{ asset('js/comprobante.js') }}" defer></script>
  <script src="{{ asset('js/pagos.js') }}" defer></script>
</head>
<body class="app-shell" data-page="pagos">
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
      <div class="app-contenido pagos-pagina">
        <div class="app-miga">
          <span>Restaurante Vinotinto</span>
          <span aria-hidden="true">/</span>
          <strong>Pagos</strong>
        </div>

        <section class="pagos-hero" aria-labelledby="pagos-titulo">
          <div>
            <span class="etiqueta">Atención de mesa</span>
            <h1 id="pagos-titulo">Cuentas y pagos</h1>
            <p>Consulta el consumo, registra abonos y cierra la cuenta con su comprobante.</p>
          </div>
          <span class="pagos-hero__ornamento" aria-hidden="true">✦</span>
          <div class="divisor pagos-hero__divisor" aria-hidden="true"><span>✦</span></div>
        </section>

        <div class="pagos-columnas">
          <section class="pagos-cuentas" aria-labelledby="pagos-cuentas-titulo">
            <div class="pagos-seccion__encabezado">
              <div>
                <span class="etiqueta">Servicio activo</span>
                <h2 id="pagos-cuentas-titulo">Cuentas abiertas</h2>
              </div>
              <button class="btn btn--contorno pagos-actualizar" id="pagos-actualizar" type="button">
                Actualizar
              </button>
            </div>
            <p class="pagos-error" id="pagos-lista-error" role="alert" hidden></p>
            <div class="pagos-cuentas__lista" id="pagos-cuentas-lista" aria-live="polite"></div>
          </section>

          <section class="pagos-detalle tarjeta" aria-label="Detalle de la cuenta seleccionada">
            <div class="pagos-detalle__vacio" id="pagos-detalle-vacio">
              <span aria-hidden="true">✦</span>
              <h2>Elige una cuenta</h2>
              <p>Selecciona una mesa para consultar sus productos y registrar un pago.</p>
            </div>
            <div id="pagos-detalle-contenido" hidden>
              <div class="pagos-detalle__encabezado">
                <div>
                  <span class="etiqueta">Detalle de la cuenta</span>
                  <h2 id="pagos-detalle-titulo-activo"></h2>
                </div>
                <span class="pedido-estado" id="pagos-estado-cocina"></span>
              </div>
              <p class="pagos-detalle__numero" id="pagos-detalle-numero"></p>
              <div class="pagos-productos" id="pagos-productos"></div>

              <div class="pagos-resumen" aria-live="polite">
                <div><span>Consumo</span><strong id="pagos-total-original"></strong></div>
                <div><span>Descuento</span><strong id="pagos-resumen-descuento"></strong></div>
                <div><span>Total con descuento</span><strong id="pagos-total-descuento"></strong></div>
                <div><span>Abonos acumulados</span><strong id="pagos-abonos"></strong></div>
                <div class="pagos-resumen__saldo"><span>Saldo pendiente</span><strong id="pagos-saldo"></strong></div>
              </div>

              <form class="pagos-formulario" id="pagos-formulario" novalidate>
                <div class="pagos-formulario__fila">
                  <div>
                    <label for="pagos-descuento">Descuento (%)</label>
                    <input id="pagos-descuento" name="descuento" type="number" min="0" max="100" step="0.01" value="0" required>
                    <small id="pagos-descuento-ayuda">Puedes ajustarlo antes del primer abono.</small>
                  </div>
                  <div>
                    <label for="pagos-metodo">Método de pago</label>
                    <select id="pagos-metodo" name="metodo_pago" required>
                      <option value="efectivo">Efectivo</option>
                      <option value="tarjeta">Tarjeta</option>
                    </select>
                  </div>
                </div>
                <div>
                  <label for="pagos-recibido">Monto recibido (COP)</label>
                  <input id="pagos-recibido" name="monto" type="number" min="0.01" step="0.01" inputmode="decimal" required>
                  <small id="pagos-recibido-ayuda">Si el efectivo supera el saldo, se calculará el cambio.</small>
                </div>
                <p class="pagos-error" id="pagos-form-error" role="alert" hidden></p>
                <button class="btn btn--primario pagos-enviar" id="pagos-enviar" type="submit">Registrar pago</button>
              </form>
            </div>
          </section>
        </div>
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
