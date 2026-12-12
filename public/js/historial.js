(function () {
  "use strict";

  const TIME_ZONE = "America/Bogota";
  const moneyFormatter = new Intl.NumberFormat("es-CO", { maximumFractionDigits: 2 });
  const dateTimeFormatter = new Intl.DateTimeFormat("es-CO", {
    day: "2-digit",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    hour12: true,
    timeZone: TIME_ZONE
  });
  let accounts = [];
  let busy = false;

  function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function formatCOP(amount) {
    return "$" + moneyFormatter.format(Number(amount) || 0);
  }

  function formatDate(value) {
    if (!value) return "Sin fecha";
    const normalized = String(value).trim().replace(" ", "T");
    const utcValue = /(?:Z|[+-]\d{2}:\d{2})$/i.test(normalized) ? normalized : normalized + "Z";
    const date = new Date(utcValue);
    return Number.isNaN(date.getTime()) ? "Fecha no disponible" : dateTimeFormatter.format(date);
  }

  function todayInBogota() {
    const parts = new Intl.DateTimeFormat("en-CA", {
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      timeZone: TIME_ZONE
    }).formatToParts(new Date());
    const values = {};
    parts.forEach(function (part) {
      values[part.type] = part.value;
    });
    return values.year + "-" + values.month + "-" + values.day;
  }

  function isValidDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || "")) return false;
    const date = new Date(value + "T00:00:00.000Z");
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
  }

  function initialDateRange(today) {
    const parameters = new URLSearchParams(window.location.search);
    const hasDateParameter = parameters.has("fecha_desde") || parameters.has("fecha_hasta");
    if (!hasDateParameter) return { fechaDesde: today, fechaHasta: today, invalido: false };

    const fechaDesde = parameters.get("fecha_desde");
    const fechaHasta = parameters.get("fecha_hasta");
    if (!isValidDate(fechaDesde) || !isValidDate(fechaHasta) || fechaHasta < fechaDesde) {
      return { fechaDesde: today, fechaHasta: today, invalido: true };
    }

    return { fechaDesde: fechaDesde, fechaHasta: fechaHasta, invalido: false };
  }

  function setError(message) {
    const error = document.getElementById("historial-error");
    error.textContent = message || "";
    error.hidden = !message;
  }

  function methodLabel(method) {
    return method === "efectivo" ? "Efectivo" : method === "tarjeta" ? "Tarjeta" : method;
  }

  function renderSummary(summary) {
    document.getElementById("historial-total-vendido").textContent = formatCOP(summary.totalVendido);
    document.getElementById("historial-cuentas-cerradas").textContent = String(summary.cuentasCerradas || 0);
    document.getElementById("historial-total-efectivo").textContent = formatCOP(summary.efectivo);
    document.getElementById("historial-total-tarjeta").textContent = formatCOP(summary.tarjeta);
  }

  function receiptButton(account) {
    const button = createElement("button", "btn btn--contorno historial-ver-comprobante", "Ver comprobante");
    button.type = "button";
    button.addEventListener("click", function () {
      window.vinotintoComprobante.showHistory(account);
    });
    return button;
  }

  function renderDesktopRow(account) {
    const row = document.createElement("tr");
    const values = [
      formatDate(account.fechaCierre),
      "Mesa " + account.mesa,
      formatCOP(account.totalConDescuento),
      Number(account.descuento) + "%",
      formatCOP(account.totalPagado),
      (account.metodos || []).map(methodLabel).join(", ") || "Sin registro",
      (account.cobradores || []).join(", ") || "Sin registro"
    ];
    values.forEach(function (value, index) {
      const cell = document.createElement("td");
      cell.textContent = value;
      if (index === 0) cell.className = "historial-fecha";
      row.append(cell);
    });
    const action = document.createElement("td");
    action.append(receiptButton(account));
    row.append(action);
    return row;
  }

  function renderMobileCard(account) {
    const card = createElement("article", "historial-tarjeta tarjeta");
    const heading = createElement("div", "historial-tarjeta__encabezado");
    heading.append(
      createElement("span", "etiqueta", "Mesa " + account.mesa),
      createElement("time", "", formatDate(account.fechaCierre))
    );
    const rows = createElement("dl", "historial-tarjeta__datos");
    [
      ["Total", formatCOP(account.totalConDescuento)],
      ["Descuento", Number(account.descuento) + "%"],
      ["Total pagado", formatCOP(account.totalPagado)],
      ["Métodos", (account.metodos || []).map(methodLabel).join(", ") || "Sin registro"],
      ["Cobró", (account.cobradores || []).join(", ") || "Sin registro"]
    ].forEach(function (detail) {
      const line = createElement("div");
      line.append(createElement("dt", "", detail[0]), createElement("dd", "", detail[1]));
      rows.append(line);
    });
    card.append(heading, rows, receiptButton(account));
    return card;
  }

  function renderAccounts() {
    const desktop = document.getElementById("historial-tabla-contenedor");
    const mobile = document.getElementById("historial-movil");
    const empty = document.getElementById("historial-vacio");
    const rows = document.getElementById("historial-filas");
    rows.replaceChildren();
    mobile.replaceChildren();

    const hasAccounts = accounts.length > 0;
    desktop.hidden = !hasAccounts;
    mobile.hidden = !hasAccounts;
    empty.hidden = hasAccounts;
    if (!hasAccounts) return;

    accounts.forEach(function (account) {
      rows.append(renderDesktopRow(account));
      mobile.append(renderMobileCard(account));
    });
  }

  async function loadHistory(filters) {
    if (busy) return;
    busy = true;
    const loading = document.getElementById("historial-cargando");
    const buttons = document.querySelectorAll("#historial-filtros button, #historial-actualizar");
    buttons.forEach(function (button) { button.disabled = true; });
    loading.hidden = false;
    setError("");

    try {
      const result = await window.vinotintoStorage.getSalesHistory(filters);
      accounts = Array.isArray(result.items) ? result.items : [];
      renderSummary(result.resumen || {});
      renderAccounts();
    } catch (error) {
      setError(error.message);
      window.vinotintoUI.showToast(error.message, "error");
    } finally {
      loading.hidden = true;
      buttons.forEach(function (button) { button.disabled = false; });
      busy = false;
    }
  }

  function currentFilters() {
    return {
      fecha_desde: document.getElementById("historial-fecha-desde").value,
      fecha_hasta: document.getElementById("historial-fecha-hasta").value,
      metodo_pago: document.getElementById("historial-metodo").value
    };
  }

  async function initialize() {
    const session = await window.vinotintoUI.protectPage(["Administrador", "Mesero"]);
    if (!session) return;

    const today = todayInBogota();
    const initialRange = initialDateRange(today);
    document.getElementById("historial-fecha-desde").value = initialRange.fechaDesde;
    document.getElementById("historial-fecha-hasta").value = initialRange.fechaHasta;
    document.getElementById("historial-filtros").addEventListener("submit", function (event) {
      event.preventDefault();
      const filters = currentFilters();
      if (!isValidDate(filters.fecha_desde) || !isValidDate(filters.fecha_hasta)) {
        setError("Selecciona fechas válidas para el periodo.");
        return;
      }
      if (filters.fecha_hasta < filters.fecha_desde) {
        setError("La fecha final debe ser igual o posterior a la fecha inicial.");
        return;
      }
      loadHistory(filters);
    });
    document.getElementById("historial-limpiar").addEventListener("click", function () {
      document.getElementById("historial-fecha-desde").value = today;
      document.getElementById("historial-fecha-hasta").value = today;
      document.getElementById("historial-metodo").value = "";
      loadHistory(currentFilters());
    });
    document.getElementById("historial-actualizar").addEventListener("click", function () {
      loadHistory(currentFilters());
    });

    await loadHistory(currentFilters());
    if (initialRange.invalido) {
      setError("El rango de fechas del enlace no es válido. Se muestran las cuentas de hoy.");
    }
  }

  document.addEventListener("DOMContentLoaded", initialize);
})();
