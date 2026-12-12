(function () {
  "use strict";

  const moneyFormatter = new Intl.NumberFormat("es-CO", { maximumFractionDigits: 2 });
  const dateTimeFormatter = new Intl.DateTimeFormat("es-CO", {
    day: "2-digit",
    month: "long",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    hour12: true,
    timeZone: "America/Bogota"
  });

  function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function formatCOP(amount) {
    return "$" + moneyFormatter.format(Number(amount) || 0);
  }

  function parseUtcDate(value) {
    if (!value) return null;
    const normalized = String(value).trim().replace(" ", "T");
    const utcValue = /(?:Z|[+-]\d{2}:\d{2})$/i.test(normalized) ? normalized : normalized + "Z";
    const date = new Date(utcValue);
    return Number.isNaN(date.getTime()) ? null : date;
  }

  function formatDate(value) {
    const date = parseUtcDate(value);
    return date ? dateTimeFormatter.format(date) : "Fecha no disponible";
  }

  function appendRow(container, label, value, className) {
    const row = createElement("div", "pagos-recibo__fila" + (className ? " " + className : ""));
    row.append(createElement("span", "", label), createElement("strong", "", value));
    container.append(row);
  }

  function render(options) {
    const receipt = document.getElementById("comprobante-contenido");
    const account = options.account;
    receipt.replaceChildren();

    const meta = createElement("div", "pagos-recibo__meta");
    meta.append(
      createElement("p", "", "Pedido #" + account.numero + " · Mesa " + account.mesa),
      createElement("p", "", formatDate(options.date)),
      createElement("p", "", "Estado de cocina: " + (account.estadoCocina || "Sin dato"))
    );
    receipt.append(meta);

    const products = createElement("div", "pagos-recibo__productos");
    (Array.isArray(options.items) ? options.items : []).forEach(function (item) {
      const row = createElement("div", "pagos-recibo__producto");
      row.append(
        createElement("span", "", item.cantidad + " × " + item.nombre),
        createElement("strong", "", formatCOP(item.subtotal))
      );
      products.append(row);
    });
    receipt.append(products);

    const totals = createElement("div", "pagos-recibo__totales");
    options.renderTotals(totals);
    receipt.append(totals);

    const footer = createElement("div", "pagos-recibo__pie");
    options.renderFooter(footer);
    footer.append(createElement("strong", "", "Gracias por visitarnos"));
    receipt.append(footer);

    const dialog = document.getElementById("pagos-comprobante");
    if (!dialog.open) dialog.showModal();
  }

  function showPayment(result, order) {
    const account = result.cuenta;
    const payment = result.pago;
    const previousPayments = Math.max(0, Number(account.abonos) - Number(payment ? payment.monto : 0));

    render({
      account: account,
      items: order.items,
      date: payment ? payment.fechaPago : account.fechaCierre,
      renderTotals: function (totals) {
        appendRow(totals, "Consumo", formatCOP(account.total));
        appendRow(totals, "Descuento", Number(account.descuento) + "%");
        appendRow(totals, "Total con descuento", formatCOP(account.totalConDescuento));
        if (previousPayments > 0) appendRow(totals, "Abonos anteriores", formatCOP(previousPayments));
        appendRow(totals, payment ? "Pago registrado" : "Cobro", payment ? formatCOP(payment.monto) : "Sin cobro");
        if (result.cambio > 0) appendRow(totals, "Cambio", formatCOP(result.cambio), "pagos-recibo__cambio");
        appendRow(totals, "Saldo", formatCOP(account.saldo), "pagos-recibo__saldo");
      },
      renderFooter: function (footer) {
        footer.append(
          createElement("p", "", payment ? "Método: " + payment.metodo : "Cuenta cerrada sin cobro"),
          createElement("p", "", "Atendido por: " + (payment ? payment.usuario : result.cobrador))
        );
      }
    });
  }

  function showHistory(account) {
    const payments = Array.isArray(account.pagos) ? account.pagos : [];
    const firstPayment = payments[0];
    render({
      account: account,
      items: account.items,
      date: account.fechaCierre,
      renderTotals: function (totals) {
        appendRow(totals, "Consumo", formatCOP(account.total));
        appendRow(totals, "Descuento", Number(account.descuento) + "%");
        appendRow(totals, "Total con descuento", formatCOP(account.totalConDescuento));
        appendRow(totals, "Total pagado", formatCOP(account.totalPagado));
        payments.forEach(function (payment) {
          const label = (payment.esAbono ? "Abono" : "Pago final")
            + " · " + payment.metodo
            + " · " + formatDate(payment.fechaPago)
            + " · " + payment.usuario;
          appendRow(totals, label, formatCOP(payment.monto), "pagos-recibo__pago");
        });
        if (payments.length === 0) appendRow(totals, "Cobro", "Sin cobro");
        appendRow(totals, "Saldo", formatCOP(account.saldo), "pagos-recibo__saldo");
      },
      renderFooter: function (footer) {
        if (firstPayment) {
          footer.append(createElement("p", "", "Pagos registrados: " + payments.length));
          footer.append(createElement("p", "", "Cobrado por: " + account.cobradores.join(", ")));
        } else {
          footer.append(createElement("p", "", "Cuenta cerrada sin cobro"));
        }
      }
    });
  }

  window.vinotintoComprobante = Object.freeze({
    showPayment: showPayment,
    showHistory: showHistory
  });

  document.addEventListener("DOMContentLoaded", function () {
    const dialog = document.getElementById("pagos-comprobante");
    const closeButton = document.getElementById("comprobante-cerrar");
    const printButton = document.getElementById("comprobante-imprimir");
    if (closeButton) {
      closeButton.addEventListener("click", function () {
        dialog.close();
      });
    }
    if (printButton) {
      printButton.addEventListener("click", function () {
        window.print();
      });
    }
  });
})();
