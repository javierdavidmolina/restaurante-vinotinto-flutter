(function () {
  "use strict";

  const moneyFormatter = new Intl.NumberFormat("es-CO", { maximumFractionDigits: 2 });
  let accounts = [];
  let selectedId = null;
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

  function slugify(value) {
    return String(value || "")
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLocaleLowerCase("es")
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-|-$/g, "");
  }

  function setError(element, message) {
    element.textContent = message || "";
    element.hidden = !message;
  }

  function selectedAccount() {
    return accounts.find(function (account) {
      return account.id === selectedId;
    }) || null;
  }

  function getTotals(account) {
    const discount = Number(document.getElementById("pagos-descuento").value);
    const total = Math.round(Number(account.total) * (1 - discount / 100));
    const balance = Math.round(Math.max(0, total - Number(account.abonos || 0)) * 100) / 100;
    return { discount: discount, total: total, balance: balance };
  }

  function renderAccounts() {
    const list = document.getElementById("pagos-cuentas-lista");
    const error = document.getElementById("pagos-lista-error");
    list.replaceChildren();

    if (accounts.length === 0) {
      const empty = createElement("div", "pagos-vacio tarjeta");
      empty.append(
        createElement("span", "pagos-vacio__estrella", "✦"),
        createElement("p", "", "No hay cuentas abiertas para cobrar.")
      );
      list.append(empty);
      return;
    }

    accounts.forEach(function (account) {
      const card = createElement("article", "pagos-cuenta tarjeta");
      if (account.id === selectedId) card.classList.add("pagos-cuenta--activa");

      const heading = createElement("div", "pagos-cuenta__encabezado");
      const title = createElement("div");
      title.append(
        createElement("span", "etiqueta", "Mesa " + account.mesa),
        createElement("h3", "", "Pedido #" + account.numero)
      );
      const kitchen = createElement("span", "pedido-estado", account.estadoCocina || "En cocina");
      kitchen.classList.add("pedido-estado--" + slugify(account.estadoCocina || "En cocina"));
      heading.append(title, kitchen);

      const amounts = createElement("div", "pagos-cuenta__montos");
      [
        ["Total", formatCOP(account.total)],
        ["Abonos", formatCOP(account.abonos)],
        ["Saldo pendiente", formatCOP(account.saldo)]
      ].forEach(function (entry, index) {
        const row = createElement("div", index === 2 ? "pagos-cuenta__saldo" : "");
        row.append(createElement("span", "", entry[0]), createElement("strong", "", entry[1]));
        amounts.append(row);
      });

      const choose = createElement(
        "button",
        "btn btn--contorno pagos-cuenta__elegir",
        account.id === selectedId ? "Cuenta seleccionada" : "Ver cuenta"
      );
      choose.type = "button";
      choose.setAttribute("aria-pressed", String(account.id === selectedId));
      choose.addEventListener("click", function () {
        selectedId = account.id;
        renderAccounts();
        renderDetail();
      });
      card.append(heading, amounts, choose);
      list.append(card);
    });

    setError(error, "");
  }

  function renderProducts(account) {
    const list = document.getElementById("pagos-productos");
    list.replaceChildren();
    const heading = createElement("div", "pagos-productos__encabezado");
    heading.append(
      createElement("span", "", "Productos"),
      createElement("span", "", "Subtotal")
    );
    list.append(heading);

    (Array.isArray(account.items) ? account.items : []).forEach(function (item) {
      const row = createElement("div", "pagos-producto");
      const description = createElement("div", "pagos-producto__descripcion");
      description.append(
        createElement("strong", "", item.cantidad + " × " + item.nombre),
        createElement("small", "", item.categoria || "Producto")
      );
      row.append(description, createElement("strong", "pagos-producto__subtotal", formatCOP(item.subtotal)));
      list.append(row);
    });
  }

  function updateSummary() {
    const account = selectedAccount();
    if (!account) return;

    const discountInput = document.getElementById("pagos-descuento");
    const amountInput = document.getElementById("pagos-recibido");
    const amountHelp = document.getElementById("pagos-recibido-ayuda");
    const submit = document.getElementById("pagos-enviar");
    const error = document.getElementById("pagos-form-error");
    const discount = Number(discountInput.value);
    const validDiscount = discountInput.value !== ""
      && Number.isFinite(discount)
      && discount >= 0
      && discount <= 100;

    if (!validDiscount) {
      setError(error, "El descuento debe estar entre 0 y 100 por ciento.");
      submit.disabled = true;
      return;
    }

    const totals = getTotals(account);
    document.getElementById("pagos-resumen-descuento").textContent = discount + "%";
    document.getElementById("pagos-total-descuento").textContent = formatCOP(totals.total);
    document.getElementById("pagos-saldo").textContent = formatCOP(totals.balance);

    const noBalance = totals.balance === 0;
    amountInput.disabled = noBalance;
    amountInput.required = !noBalance;
    amountInput.min = noBalance ? "0" : "0.01";
    if (noBalance) {
      amountInput.value = "0";
      amountHelp.textContent = "El descuento cubre el consumo; se cerrará sin generar un cobro.";
      submit.textContent = "Cerrar cuenta sin cobro";
    } else {
      if (amountInput.value === "0") amountInput.value = "";
      amountHelp.textContent = "Si el efectivo supera el saldo, se calculará el cambio.";
      submit.textContent = "Registrar pago";
    }

    const received = Number(amountInput.value);
    let message = "";
    if (!noBalance && amountInput.value && (!Number.isFinite(received) || received <= 0)) {
      message = "El monto recibido debe ser mayor a cero.";
    } else if (
      !noBalance
      && document.getElementById("pagos-metodo").value === "tarjeta"
      && Number.isFinite(received)
      && received > totals.balance
    ) {
      message = "El pago con tarjeta no puede superar el saldo pendiente.";
    }
    setError(error, message);
    submit.disabled = busy || Boolean(message);
  }

  function renderDetail() {
    const account = selectedAccount();
    const empty = document.getElementById("pagos-detalle-vacio");
    const content = document.getElementById("pagos-detalle-contenido");
    empty.hidden = Boolean(account);
    content.hidden = !account;
    if (!account) return;

    document.getElementById("pagos-detalle-titulo-activo").textContent = "Mesa " + account.mesa;
    document.getElementById("pagos-detalle-numero").textContent =
      "Pedido #" + account.numero + " · Atendido por " + account.usuario;
    const kitchen = document.getElementById("pagos-estado-cocina");
    kitchen.textContent = account.estadoCocina || "En cocina";
    kitchen.className = "pedido-estado pedido-estado--" + slugify(account.estadoCocina || "En cocina");
    document.getElementById("pagos-total-original").textContent = formatCOP(account.total);
    document.getElementById("pagos-abonos").textContent = formatCOP(account.abonos);

    const discountInput = document.getElementById("pagos-descuento");
    const discountHelp = document.getElementById("pagos-descuento-ayuda");
    discountInput.value = Number(account.descuento || 0);
    discountInput.disabled = Number(account.cantidadPagos) > 0;
    discountHelp.textContent = discountInput.disabled
      ? "El descuento quedó fijado al registrar el primer abono."
      : "Puedes ajustarlo antes del primer abono.";
    renderProducts(account);
    updateSummary();
  }

  async function submitPayment(event) {
    event.preventDefault();
    if (busy) return;

    const account = selectedAccount();
    if (!account) return;
    const totals = getTotals(account);
    if (!Number.isFinite(totals.discount) || totals.discount < 0 || totals.discount > 100) {
      setError(document.getElementById("pagos-form-error"), "El descuento debe estar entre 0 y 100 por ciento.");
      return;
    }
    const method = document.getElementById("pagos-metodo").value;
    const receivedInput = document.getElementById("pagos-recibido");
    const received = totals.balance === 0 ? 0 : Number(receivedInput.value);
    const error = document.getElementById("pagos-form-error");

    if (totals.balance > 0 && (!Number.isFinite(received) || received <= 0)) {
      setError(error, "El monto recibido debe ser mayor a cero.");
      return;
    }
    if (method === "tarjeta" && received > totals.balance) {
      setError(error, "El pago con tarjeta no puede superar el saldo pendiente.");
      return;
    }

    const change = method === "efectivo" ? Math.max(0, received - totals.balance) : 0;
    const message = totals.balance === 0
      ? "El saldo quedó en cero. ¿Deseas cerrar esta cuenta sin registrar un cobro?"
      : "¿Confirmas el pago de " + formatCOP(Math.min(received, totals.balance))
        + (change > 0 ? " y devolver " + formatCOP(change) + " de cambio?" : "?");
    const confirmed = await window.vinotintoUI.confirm(message, {
      title: totals.balance === 0 ? "Cerrar cuenta" : "Confirmar pago",
      confirmText: totals.balance === 0 ? "Cerrar cuenta" : "Registrar pago"
    });
    if (!confirmed) return;

    busy = true;
    document.getElementById("pagos-enviar").disabled = true;
    setError(error, "");
    try {
      const result = await window.vinotintoStorage.registerPayment(account.id, {
        metodo_pago: method,
        monto: received,
        descuento: totals.discount
      });

      if (result.cerrada) {
        window.vinotintoComprobante.showPayment(result, account);
        window.vinotintoUI.showToast(
          result.pago ? "Cuenta cerrada y pago registrado." : "Cuenta cerrada sin saldo pendiente."
        );
      } else {
        window.vinotintoUI.showToast("Abono registrado. La cuenta sigue abierta.");
      }
      selectedId = result.cerrada ? null : account.id;
      await refreshAccounts(true);
    } catch (requestError) {
      setError(error, requestError.message);
      window.vinotintoUI.showToast(requestError.message, "error");
    } finally {
      busy = false;
      updateSummary();
    }
  }

  async function refreshAccounts(quiet) {
    const refresh = document.getElementById("pagos-actualizar");
    const listError = document.getElementById("pagos-lista-error");
    refresh.disabled = true;
    setError(listError, "");
    try {
      accounts = await window.vinotintoStorage.paymentAccounts();
      if (selectedId && !accounts.some(function (account) { return account.id === selectedId; })) {
        selectedId = null;
      }
      renderAccounts();
      renderDetail();
    } catch (error) {
      setError(listError, error.message);
      if (!quiet) window.vinotintoUI.showToast(error.message, "error");
    } finally {
      refresh.disabled = false;
    }
  }

  async function initialize() {
    const session = await window.vinotintoUI.protectPage(["Administrador", "Mesero"]);
    if (!session) return;

    document.getElementById("pagos-actualizar").addEventListener("click", function () {
      refreshAccounts(false);
    });
    document.getElementById("pagos-descuento").addEventListener("input", updateSummary);
    document.getElementById("pagos-recibido").addEventListener("input", updateSummary);
    document.getElementById("pagos-metodo").addEventListener("change", updateSummary);
    document.getElementById("pagos-formulario").addEventListener("submit", submitPayment);
    await refreshAccounts(false);
  }

  document.addEventListener("DOMContentLoaded", initialize);
})();
