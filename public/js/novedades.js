(function () {
  "use strict";

  const STORAGE_KEY = window.vinotintoUI.dataKeys.novedades;
  const TICKET_PATTERN = /^NOV-(\d+)$/;
  const PRIORITIES = ["Alta", "Media", "Baja"];
  const TYPES = ["Interna", "De cliente"];
  const MOTIVES = Object.freeze({
    Interna: Object.freeze([
      "Falla en el sistema o en la tablet",
      "Producto agotado",
      "Falla de un equipo de cocina (estufa, nevera, freidora)",
      "Retraso en la cocina",
      "Problema con el datáfono o la caja",
      "Mesa o reserva mal asignada",
      "Otro"
    ]),
    "De cliente": Object.freeze([
      "Demora en la atención",
      "Error en el pedido",
      "La cuenta no coincide con lo consumido",
      "Problema con el pago",
      "Mala atención del personal",
      "Problema con una reserva",
      "Otro"
    ])
  });
  const PAGE_SIZE = 6;
  let currentPage = 1;
  const dateTimeFormatter = new Intl.DateTimeFormat("es-CO", {
    day: "2-digit",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    hour12: true
  });

  function readTickets() {
    const tickets = window.vinotintoStorage.get(STORAGE_KEY);
    return Array.isArray(tickets) ? tickets.filter(function (ticket) {
      return ticket && typeof ticket === "object";
    }) : [];
  }

  function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function populateMotiveOptions(select, type, selectedMotive) {
    const motives = MOTIVES[type] || [];
    select.replaceChildren();
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = motives.length ? "Selecciona un motivo" : "Primero selecciona un tipo";
    select.append(placeholder);
    motives.forEach(function (motive) {
      const option = document.createElement("option");
      option.value = motive;
      option.textContent = motive;
      option.selected = motive === selectedMotive;
      select.append(option);
    });
    select.disabled = motives.length === 0;
  }

  function updateDetailField(container, input, motive) {
    const enabled = motive === "Otro";
    container.hidden = !enabled;
    input.disabled = !enabled;
    if (!enabled) input.value = "";
  }

  function ticketDescription(ticket) {
    const detail = String(ticket.descripcion || "").trim();
    if (!ticket.motivo) return detail;
    return detail ? ticket.motivo + "\nDetalle: " + detail : ticket.motivo;
  }

  function clearError() {
    const error = document.getElementById("novedad-error");
    error.textContent = "";
    error.hidden = true;
  }

  function showError(message) {
    const error = document.getElementById("novedad-error");
    error.textContent = message;
    error.hidden = false;
  }

  function nextTicketCode(tickets) {
    const maxNumber = tickets.reduce(function (max, ticket) {
      const match = TICKET_PATTERN.exec(String(ticket.ticket || ""));
      return match ? Math.max(max, Number(match[1])) : max;
    }, 0);
    return "NOV-" + String(maxNumber + 1).padStart(3, "0");
  }

  function priorityClass(priority) {
    return String(priority || "").toLocaleLowerCase("es");
  }

  function statusClass(status) {
    return String(status || "").toLocaleLowerCase("es").replace(/\s+/g, "-");
  }

  function renderTickets(session) {
    const canManageTickets = ["Mesero", "Chef"].includes(session.rol);
    const allTickets = readTickets();
    const typeFilter = document.getElementById("filtro-tipo").value;
    const statusFilter = document.getElementById("filtro-estado").value;
    const tickets = allTickets.filter(function (ticket) {
      const matchesType = !typeFilter || ticket.tipo === typeFilter;
      const matchesStatus = !statusFilter || ticket.estado === statusFilter;
      return canManageTickets && matchesType && matchesStatus;
    }).sort(function (first, second) {
      return new Date(second.fechaHora || 0) - new Date(first.fechaHora || 0);
    });

    const list = document.getElementById("novedades-lista");
    const empty = document.getElementById("novedades-vacio");
    const pageCount = Math.ceil(tickets.length / PAGE_SIZE);
    currentPage = Math.max(1, Math.min(currentPage, pageCount || 1));
    const visibleTickets = tickets.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE);
    list.replaceChildren();
    empty.hidden = tickets.length > 0;
    document.getElementById("tickets-contador").textContent =
      tickets.length + (tickets.length === 1 ? " ticket" : " tickets");

    renderPagination(tickets.length, session);
    visibleTickets.forEach(function (ticket) {
      const card = createElement("article", "ticket tarjeta");
      const header = createElement("div", "ticket__encabezado");
      const code = createElement("span", "ticket__codigo", ticket.ticket || "NOV-???");
      const status = createElement("span", "ticket__estado ticket__estado--" + statusClass(ticket.estado), ticket.estado || "Abierta");
      header.append(code, status);

      const meta = createElement("div", "ticket__meta");
      meta.append(
        createElement("span", "ticket__tipo", ticket.tipo || "Sin tipo"),
        createElement("span", "ticket__prioridad ticket__prioridad--" + priorityClass(ticket.prioridad), "Prioridad " + (ticket.prioridad || "—"))
      );
      const description = createElement("p", "ticket__descripcion", ticketDescription(ticket));
      const created = new Date(ticket.fechaHora);
      const createdLabel = Number.isNaN(created.getTime())
        ? "Fecha no disponible"
        : dateTimeFormatter.format(created);
      const footer = createElement("div", "ticket__pie");
      const author = createElement("span", "ticket__autor", "Creado por " + (ticket.usuario || "equipo"));
      const time = createElement("time", "ticket__fecha", createdLabel);
      if (!Number.isNaN(created.getTime())) time.dateTime = created.toISOString();
      footer.append(author, time);
      card.append(header, meta, description, footer);

      card.append(createTicketControls(ticket, session));
      list.append(card);
    });
  }

  function renderPagination(total, session) {
    ["novedades-paginacion-superior", "novedades-paginacion-inferior"].forEach(function (id) {
      const container = document.getElementById(id);
      container.replaceChildren();
      container.hidden = total < PAGE_SIZE;
      if (total < PAGE_SIZE) return;

      const previous = createElement("button", "btn btn--contorno", "Anterior");
      previous.type = "button";
      previous.disabled = currentPage === 1;
      previous.addEventListener("click", function () {
        currentPage -= 1;
        renderTickets(session);
      });
      const status = createElement("span", "", "Página " + currentPage + " de " + Math.ceil(total / PAGE_SIZE));
      const next = createElement("button", "btn btn--contorno", "Siguiente");
      next.type = "button";
      next.disabled = currentPage >= Math.ceil(total / PAGE_SIZE);
      next.addEventListener("click", function () {
        currentPage += 1;
        renderTickets(session);
      });
      container.append(previous, status, next);
    });
  }

  function createTicketControls(ticket, session) {
    const controls = createElement("div", "ticket__gestion");
    const label = createElement("label", "ticket__gestion-label", "Actualizar estado");
    const select = document.createElement("select");
    select.className = "ticket__gestion-select";
    select.setAttribute("aria-label", "Nuevo estado para " + ticket.ticket);
    ["Abierta", "En gestión", "Resuelta"].forEach(function (state) {
      const option = document.createElement("option");
      option.value = state;
      option.textContent = state;
      option.selected = state === ticket.estado;
      select.append(option);
    });
    label.htmlFor = "estado-" + ticket.ticket.toLowerCase();
    select.id = label.htmlFor;

    const button = createElement("button", "btn btn--contorno ticket__actualizar", "Guardar estado");
    button.type = "button";
    button.disabled = select.value === (ticket.estado || "Abierta");
    select.addEventListener("change", function () {
      button.disabled = select.value === (ticket.estado || "Abierta");
    });
    button.addEventListener("click", function () {
      updateTicketStatus(ticket.ticket, select.value, session);
    });
    controls.append(label, select, button);

    const editButton = createElement("button", "btn btn--contorno ticket__editar", "Editar novedad");
    editButton.type = "button";
    editButton.addEventListener("click", function () {
      editTicket(ticket, session);
    });
    controls.append(editButton);
    return controls;
  }

  function editTicket(ticket, session) {
    if (!["Mesero", "Chef"].includes(session.rol)) {
      window.vinotintoUI.showToast("No tienes permiso para editar novedades.", "error");
      return;
    }

    const dialog = createElement("dialog", "app-modal");
    const form = createElement("form", "app-modal__tarjeta app-modal__tarjeta--form tarjeta");
    form.method = "dialog";
    const title = createElement("h2", "", "Editar " + ticket.ticket);
    const typeLabel = createElement("label", "", "Tipo de novedad");
    const typeInput = document.createElement("select");
    TYPES.forEach(function (type) {
      const option = document.createElement("option");
      option.value = type;
      option.textContent = type;
      option.selected = type === ticket.tipo;
      typeInput.append(option);
    });
    const initialType = TYPES.includes(ticket.tipo) ? ticket.tipo : TYPES[0];
    typeInput.value = initialType;
    const motiveLabel = createElement("label", "", "Motivo");
    const motiveInput = document.createElement("select");
    const initialMotive = MOTIVES[initialType].includes(ticket.motivo)
      ? ticket.motivo
      : "Otro";
    populateMotiveOptions(motiveInput, initialType, initialMotive);
    const detailField = createElement("div", "novedad-campo");
    const descriptionLabel = createElement("label", "", "Detalle (opcional)");
    const descriptionInput = document.createElement("textarea");
    descriptionInput.maxLength = 1000;
    descriptionInput.rows = 4;
    descriptionInput.value = ticket.descripcion || "";
    const detailHelp = createElement("span", "novedad-campo__ayuda", "Máximo 1.000 caracteres.");
    detailField.append(descriptionLabel, descriptionInput, detailHelp);
    updateDetailField(detailField, descriptionInput, initialMotive);
    const priorityLabel = createElement("label", "", "Prioridad");
    const priorityInput = document.createElement("select");
    PRIORITIES.forEach(function (priority) {
      const option = document.createElement("option");
      option.value = priority;
      option.textContent = priority;
      option.selected = priority === ticket.prioridad;
      priorityInput.append(option);
    });
    const error = createElement("p", "novedad-error");
    error.hidden = true;
    const actions = createElement("div", "app-modal__acciones");
    const cancelButton = createElement("button", "btn btn--contorno", "Cancelar");
    cancelButton.type = "button";
    const saveButton = createElement("button", "btn btn--primario", "Guardar cambios");
    saveButton.type = "submit";
    typeLabel.htmlFor = "editar-novedad-tipo";
    typeInput.id = typeLabel.htmlFor;
    motiveLabel.htmlFor = "editar-novedad-motivo";
    motiveInput.id = motiveLabel.htmlFor;
    descriptionLabel.htmlFor = "editar-novedad-descripcion";
    descriptionInput.id = descriptionLabel.htmlFor;
    priorityLabel.htmlFor = "editar-novedad-prioridad";
    priorityInput.id = priorityLabel.htmlFor;
    actions.append(cancelButton, saveButton);
    form.append(
      title, typeLabel, typeInput, motiveLabel, motiveInput, detailField,
      priorityLabel, priorityInput, error, actions
    );
    dialog.append(form);
    document.body.append(dialog);
    cancelButton.addEventListener("click", function () { dialog.close(); });
    dialog.addEventListener("click", function (event) {
      if (event.target === dialog) dialog.close();
    });
    typeInput.addEventListener("change", function () {
      populateMotiveOptions(motiveInput, typeInput.value, "");
      updateDetailField(detailField, descriptionInput, "");
      clearError();
    });
    motiveInput.addEventListener("change", function () {
      updateDetailField(detailField, descriptionInput, motiveInput.value);
      clearError();
    });
    descriptionInput.addEventListener("input", clearError);
    form.addEventListener("submit", async function (event) {
      event.preventDefault();
      const type = typeInput.value;
      const motive = motiveInput.value;
      const description = motive === "Otro" ? descriptionInput.value.trim() : "";
      const priority = priorityInput.value;
      if (!TYPES.includes(type) || !MOTIVES[type].includes(motive) || description.length > 1000
        || !PRIORITIES.includes(priority)) {
        error.textContent = "Completa un tipo, motivo y prioridad válidos.";
        error.hidden = false;
        return;
      }
      const tickets = readTickets();
      const match = tickets.find(function (item) { return item.ticket === ticket.ticket; });
      if (!match) {
        dialog.close();
        window.vinotintoUI.showToast("No se encontró la novedad para actualizar.", "error");
        return;
      }
      match.tipo = type;
      match.motivo = motive;
      match.descripcion = description;
      match.prioridad = priority;
      match.actualizadaEn = new Date().toISOString();
      if (!await window.vinotintoStorage.set(STORAGE_KEY, tickets)) return;
      dialog.close();
      renderTickets(session);
      window.vinotintoUI.showToast("La novedad " + match.ticket + " ha sido actualizada.");
    });
    dialog.addEventListener("close", function () { dialog.remove(); }, { once: true });
    dialog.showModal();
    typeInput.focus();
  }

  async function updateTicketStatus(ticketCode, newStatus, session) {
    if (!["Mesero", "Chef"].includes(session.rol)) {
      window.vinotintoUI.showToast("No tienes permiso para actualizar novedades.", "error");
      return;
    }
    const allowedStates = ["Abierta", "En gestión", "Resuelta"];
    if (!allowedStates.includes(newStatus)) {
      window.vinotintoUI.showToast("El estado seleccionado no es válido.", "error");
      return;
    }

    const tickets = readTickets();
    const ticket = tickets.find(function (item) { return item.ticket === ticketCode; });
    if (!ticket) {
      renderTickets(session);
      window.vinotintoUI.showToast("No se encontró el ticket para actualizar.", "error");
      return;
    }

    if (ticket.estado === newStatus) return;
    ticket.estado = newStatus;
    ticket.estadoActualizadoEn = new Date().toISOString();
    if (!await window.vinotintoStorage.set(STORAGE_KEY, tickets)) return;

    renderTickets(session);
    window.vinotintoUI.showToast(ticketCode + " actualizado a «" + newStatus + "».");
  }

  async function createTicket(session) {
    clearError();
    const typeInput = document.getElementById("novedad-tipo");
    const motiveInput = document.getElementById("novedad-motivo");
    const descriptionInput = document.getElementById("novedad-descripcion");
    const priorityInput = document.querySelector('input[name="prioridad"]:checked');
    const type = typeInput.value;
    const motive = motiveInput.value;
    const description = motive === "Otro" ? descriptionInput.value.trim() : "";
    const priority = priorityInput ? priorityInput.value : "";

    if (!TYPES.includes(type)) {
      showError("Selecciona si la novedad es interna o de un cliente.");
      typeInput.focus();
      return;
    }
    if (!MOTIVES[type].includes(motive)) {
      showError("Selecciona un motivo para la novedad.");
      motiveInput.focus();
      return;
    }
    if (description.length > 1000) {
      showError("El detalle no puede superar los 1.000 caracteres.");
      descriptionInput.focus();
      return;
    }
    if (!PRIORITIES.includes(priority)) {
      showError("Selecciona una prioridad para el ticket.");
      document.querySelector(".novedad-prioridad input").focus();
      return;
    }

    const tickets = readTickets();
    const ticket = {
      ticket: nextTicketCode(tickets),
      tipo: type,
      motivo: motive,
      descripcion: description,
      prioridad: priority,
      fechaHora: new Date().toISOString(),
      estado: "Abierta",
      usuario: session.usuario,
      rol: session.rol
    };
    tickets.push(ticket);
    if (!await window.vinotintoStorage.set(STORAGE_KEY, tickets)) return;

    document.getElementById("form-novedad").reset();
    populateMotiveOptions(motiveInput, "", "");
    updateDetailField(
      document.getElementById("novedad-detalle-contenedor"),
      descriptionInput,
      ""
    );
    currentPage = 1;
    renderTickets(session);
    window.vinotintoUI.showToast(ticket.ticket + " creado y registrado como Abierta.");
  }

  async function initialize() {
    const session = await window.vinotintoUI.protectPage(["Mesero", "Chef"]);
    if (!session) return;
    await window.vinotintoStorage.load([STORAGE_KEY]);

    const filters = document.getElementById("novedad-filtros");
    filters.hidden = false;
    document.getElementById("tickets-subtitulo").textContent = "Seguimiento del equipo";
    document.getElementById("tickets-titulo").textContent = "Tickets registrados";

    renderTickets(session);
    document.getElementById("form-novedad").addEventListener("submit", async function (event) {
      event.preventDefault();
      createTicket(session);
    });
    const typeInput = document.getElementById("novedad-tipo");
    const motiveInput = document.getElementById("novedad-motivo");
    const detailContainer = document.getElementById("novedad-detalle-contenedor");
    const detailInput = document.getElementById("novedad-descripcion");
    typeInput.addEventListener("change", function () {
      populateMotiveOptions(motiveInput, typeInput.value, "");
      updateDetailField(detailContainer, detailInput, "");
      clearError();
    });
    motiveInput.addEventListener("change", function () {
      updateDetailField(detailContainer, detailInput, motiveInput.value);
      clearError();
    });
    document.getElementById("novedad-descripcion").addEventListener("input", clearError);
    document.querySelectorAll('input[name="prioridad"]').forEach(function (input) {
      input.addEventListener("change", clearError);
    });
    document.getElementById("filtro-tipo").addEventListener("change", function () {
      currentPage = 1;
      renderTickets(session);
    });
    document.getElementById("filtro-estado").addEventListener("change", function () {
      currentPage = 1;
      renderTickets(session);
    });
    window.addEventListener("storage", function (event) {
      if (event.key === STORAGE_KEY) renderTickets(session);
    });
  }

  document.addEventListener("DOMContentLoaded", initialize);
})();
