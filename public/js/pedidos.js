(function () {
  "use strict";

  const STORAGE_KEY = window.vinotintoUI.dataKeys.pedidos;
  const MENU_KEY = "vinotinto_menu";
  const CATEGORIES = Object.freeze(["Entradas", "Platos fuertes", "Bebidas", "Postres"]);

  const cart = new Map();
  const moneyFormatter = new Intl.NumberFormat("es-CO", { maximumFractionDigits: 0 });
  const dateTimeFormatter = new Intl.DateTimeFormat("es-CO", {
    day: "2-digit",
    month: "short",
    hour: "2-digit",
    minute: "2-digit",
    hour12: true
  });
  let session;
  let menuAvailable = false;
  let menuLoading = false;

  function readMenu() {
    const value = window.vinotintoStorage.get(MENU_KEY);
    return Array.isArray(value) ? value.filter(function (product) {
      return product && typeof product === "object";
    }) : [];
  }

  function showMenuLoadError(error) {
    const panel = document.getElementById("menu-carga-error");
    const categories = document.getElementById("menu-categorias");
    const detail = error && error.message ? " " + error.message : "";
    document.getElementById("menu-carga-error-mensaje").textContent =
      "No se pudo cargar el menú, intenta de nuevo." + detail;
    panel.hidden = false;
    categories.hidden = true;
  }

  function reconcileCartWithMenu() {
    const activeProducts = new Set(readMenu().map(function (product) { return product.id; }));
    let removed = 0;
    Array.from(cart.keys()).forEach(function (productId) {
      if (!activeProducts.has(productId)) {
        cart.delete(productId);
        removed += 1;
      }
    });
    if (removed > 0) {
      renderCart();
      window.vinotintoUI.showToast(
        "Se retiraron de la cuenta " + removed + " producto(s) que ya no están activos.",
        "error"
      );
    }
  }

  async function loadMenu() {
    if (menuLoading) return;
    menuLoading = true;
    const retry = document.getElementById("menu-reintentar");
    retry.disabled = true;
    try {
      await window.vinotintoStorage.load([MENU_KEY]);
      menuAvailable = true;
      document.getElementById("menu-carga-error").hidden = true;
      document.getElementById("menu-categorias").hidden = false;
      reconcileCartWithMenu();
      renderMenu();
      renderCart();
    } catch (error) {
      menuAvailable = false;
      showMenuLoadError(error);
    } finally {
      menuLoading = false;
      retry.disabled = false;
    }
  }

  function canManageMenu() {
    return session && session.rol === "Administrador";
  }

  function formatCOP(amount) {
    return "$" + moneyFormatter.format(amount);
  }

  function readOrders() {
    const value = window.vinotintoStorage.get(STORAGE_KEY);
    return Array.isArray(value) ? value.filter(function (order) {
      return order && typeof order === "object";
    }) : [];
  }

  function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function renderMenu() {
    if (!menuAvailable) return;
    const container = document.getElementById("menu-categorias");
    container.replaceChildren();
    const menu = readMenu();

    CATEGORIES.forEach(function (category) {
      const products = menu.filter(function (product) {
        return product.categoria === category;
      });
      const section = createElement("section", "menu-categoria");
      section.setAttribute("aria-labelledby", "categoria-" + slugify(category));
      const heading = createElement("div", "menu-categoria__encabezado");
      const title = createElement("h3", "", category);
      title.id = "categoria-" + slugify(category);
      const count = createElement("span", "menu-categoria__cantidad", String(products.length).padStart(2, "0"));
      heading.append(title, count);

      const grid = createElement("div", "platos-grid");
      products.forEach(function (product) {
        const card = createElement("article", "plato-card tarjeta");
        const detail = createElement("div", "plato-card__detalle");
        detail.append(
          createElement("h4", "plato-card__nombre", product.nombre),
          createElement("p", "plato-card__descripcion", product.descripcion)
        );
        const footer = createElement("div", "plato-card__pie");
        footer.append(createElement("strong", "plato-card__precio", formatCOP(product.precio)));
        const addButton = createElement("button", "plato-card__agregar");
        addButton.type = "button";
        addButton.setAttribute("aria-label", "Agregar " + product.nombre + " a la cuenta");
        addButton.title = "Agregar a la cuenta";
        addButton.innerHTML = '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 5v14m-7-7h14"></path></svg>';
        addButton.addEventListener("click", function () {
          addToCart(product.id);
        });
        const actions = createElement("div", "plato-card__acciones");
        if (canManageMenu()) {
          const editButton = createElement("button", "plato-card__editar", "Editar");
          editButton.type = "button";
          editButton.setAttribute("aria-label", "Editar " + product.nombre);
          editButton.addEventListener("click", function () {
            editDish(product);
          });
          actions.append(editButton);
        }
        actions.append(addButton);
        footer.append(actions);
        card.append(detail, footer);
        grid.append(card);
      });
      section.append(heading, grid);
      container.append(section);
    });
  }

  function slugify(value) {
    return value.toLocaleLowerCase("es").normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/\s+/g, "-");
  }

  function addToCart(productId) {
    if (!menuAvailable) return;
    const product = readMenu().find(function (item) { return item.id === productId; });
    if (!product) return;
    const current = cart.get(productId);
    cart.set(productId, {
      product: product,
      quantity: current ? current.quantity + 1 : 1
    });
    renderCart();
    clearError();
  }

  function changeQuantity(productId, amount) {
    const current = cart.get(productId);
    if (!current) return;
    const quantity = current.quantity + amount;
    if (quantity < 1) return;
    cart.set(productId, { product: current.product, quantity: quantity });
    renderCart();
  }

  function removeFromCart(productId) {
    cart.delete(productId);
    renderCart();
  }

  function renderCart() {
    const container = document.getElementById("cuenta-items");
    const emptyState = document.getElementById("cuenta-vacia");
    const items = Array.from(cart.entries());
    container.replaceChildren();
    emptyState.hidden = items.length > 0;

    let total = 0;
    items.forEach(function (entry) {
      const productId = entry[0];
      const item = entry[1];
      const subtotal = item.product.precio * item.quantity;
      total += subtotal;

      const row = createElement("article", "cuenta-item");
      const description = createElement("div", "cuenta-item__descripcion");
      description.append(
        createElement("strong", "cuenta-item__nombre", item.product.nombre),
        createElement("span", "cuenta-item__precio", formatCOP(item.product.precio) + " c/u")
      );
      const controls = createElement("div", "cuenta-item__controles");
      const quantity = createElement("div", "cantidad-control");
      const decrease = createElement("button", "cantidad-control__boton", "−");
      decrease.type = "button";
      decrease.setAttribute("aria-label", "Disminuir " + item.product.nombre);
      decrease.disabled = item.quantity <= 1;
      decrease.addEventListener("click", function () { changeQuantity(productId, -1); });
      const quantityValue = createElement("span", "cantidad-control__valor", String(item.quantity));
      quantity.append(decrease, quantityValue);

      const increase = createElement("button", "cantidad-control__boton", "+");
      increase.type = "button";
      increase.setAttribute("aria-label", "Aumentar " + item.product.nombre);
      increase.addEventListener("click", function () { changeQuantity(productId, 1); });
      quantity.append(increase);

      const itemSubtotal = createElement("strong", "cuenta-item__subtotal", formatCOP(subtotal));
      const remove = createElement("button", "cuenta-item__quitar", "Quitar");
      remove.type = "button";
      remove.setAttribute("aria-label", "Quitar " + item.product.nombre + " de la cuenta");
      remove.addEventListener("click", function () { removeFromCart(productId); });
      controls.append(quantity, itemSubtotal, remove);
      row.append(description, controls);
      container.append(row);
    });
    document.getElementById("pedido-total").textContent = formatCOP(total);
  }

  function clearError() {
    const error = document.getElementById("pedido-error");
    error.hidden = true;
    error.textContent = "";
  }

  function showError(message) {
    const error = document.getElementById("pedido-error");
    error.textContent = message;
    error.hidden = false;
  }

  function normalizeText(value) {
    return String(value || "").toLocaleLowerCase("es").normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "");
  }

  function createEditDialog(product) {
    const dialog = createElement("dialog", "app-modal");
    const card = createElement("form", "app-modal__tarjeta app-modal__tarjeta--form tarjeta");
    card.method = "dialog";
    const heading = createElement("h2", "", "Editar plato");
    const nameLabel = createElement("label", "", "Nombre del plato");
    const nameInput = document.createElement("input");
    nameInput.id = "editar-plato-nombre";
    nameInput.type = "text";
    nameInput.maxLength = 80;
    nameInput.required = true;
    nameInput.value = product.nombre;
    const descriptionLabel = createElement("label", "", "Descripción");
    const descriptionInput = document.createElement("textarea");
    descriptionInput.id = "editar-plato-descripcion";
    descriptionInput.maxLength = 240;
    descriptionInput.rows = 4;
    descriptionInput.required = true;
    descriptionInput.value = product.descripcion;
    const error = createElement("p", "menu-platos__error");
    error.hidden = true;
    const actions = createElement("div", "app-modal__acciones");
    const cancel = createElement("button", "btn btn--contorno", "Cancelar");
    cancel.type = "button";
    const save = createElement("button", "btn btn--primario", "Guardar cambios");
    save.type = "submit";
    nameLabel.htmlFor = nameInput.id;
    descriptionLabel.htmlFor = descriptionInput.id;
    actions.append(cancel, save);
    card.append(heading, nameLabel, nameInput, descriptionLabel, descriptionInput, error, actions);
    dialog.append(card);
    document.body.append(dialog);
    cancel.addEventListener("click", function () { dialog.close(); });
    dialog.addEventListener("click", function (event) {
      if (event.target === dialog) dialog.close();
    });
    card.addEventListener("submit", async function (event) {
      event.preventDefault();
      const name = nameInput.value.trim();
      const description = descriptionInput.value.trim();
      if (!name || !description) {
        error.textContent = "Escribe el nombre y la descripción del plato.";
        error.hidden = false;
        return;
      }
      const menu = readMenu();
      const current = menu.find(function (item) { return item.id === product.id; });
      if (!current) {
        dialog.close();
        window.vinotintoUI.showToast("No se encontró el plato para actualizar.", "error");
        return;
      }
      current.nombre = name;
      current.descripcion = description;
      if (!await window.vinotintoStorage.set(MENU_KEY, menu)) return;
      cart.forEach(function (item, key) {
        if (key === current.id) cart.set(key, { product: current, quantity: item.quantity });
      });
      dialog.close();
      renderMenu();
      renderCart();
      window.vinotintoUI.showToast("Plato actualizado.");
    });
    dialog.addEventListener("close", function () { dialog.remove(); }, { once: true });
    dialog.showModal();
    nameInput.focus();
  }

  function editDish(product) {
    if (!canManageMenu()) {
      window.vinotintoUI.showToast("Solo el administrador puede editar platos.", "error");
      return;
    }
    createEditDialog(product);
  }

  async function createDish(event) {
    event.preventDefault();
    if (!canManageMenu()) {
      window.vinotintoUI.showToast("Solo el administrador puede agregar platos.", "error");
      return;
    }
    const form = document.getElementById("form-plato");
    const name = form.elements.nombre.value.trim();
    const category = form.elements.categoria.value;
    const description = form.elements.descripcion.value.trim();
    const price = Number(form.elements.precio.value);
    const error = document.getElementById("plato-error");
    error.hidden = true;
    if (!name || name.length > 80 || !description || description.length > 240
      || !CATEGORIES.includes(category) || !Number.isSafeInteger(price) || price < 1) {
      error.textContent = "Completa un nombre, descripción, categoría y precio válido.";
      error.hidden = false;
      return;
    }

    const menu = readMenu();
    const id = "plato-" + Date.now() + "-" + Math.random().toString(36).slice(2, 8);
    menu.push({ id: id, categoria: category, nombre: name, descripcion: description, precio: price });
    if (!await window.vinotintoStorage.set(MENU_KEY, menu)) return;
    form.reset();
    renderMenu();
    window.vinotintoUI.showToast(name + " agregado a " + category.toLocaleLowerCase("es") + ".");
  }

  function renderOrderHistory(session) {
    const searchTerm = normalizeText(document.getElementById("filtro-pedido").value.trim().replace(/^#/, ""));
    const sortOrder = document.getElementById("orden-pedidos").value;
    const orders = readOrders().filter(function (order) {
      return order.usuario === session.usuario;
    }).filter(function (order) {
      if (!searchTerm) return true;
      const items = Array.isArray(order.items) ? order.items : [];
      const searchable = [
        order.numero, order.id, order.mesa, order.estado,
        items.map(function (item) { return [item.nombre, item.categoria].join(" "); }).join(" ")
      ].join(" ");
      return normalizeText(searchable).includes(searchTerm);
    }).sort(function (first, second) {
      const difference = new Date(second.horaEntrada || 0) - new Date(first.horaEntrada || 0);
      return sortOrder === "antiguos" ? -difference : difference;
    });
    const list = document.getElementById("pedidos-lista");
    list.replaceChildren();
    document.getElementById("pedidos-contador").textContent =
      orders.length + (orders.length === 1 ? " pedido" : " pedidos");

    if (orders.length === 0) {
      const empty = createElement("div", "pedidos-vacio tarjeta");
      empty.append(
        createElement("span", "pedidos-vacio__estrella", "✧"),
        createElement("p", "", searchTerm
          ? "No se encontraron pedidos con esa búsqueda."
          : "Aún no has registrado pedidos en esta sesión.")
      );
      list.append(empty);
      return;
    }

    orders.forEach(function (order) {
      const card = createElement("article", "pedido-registro tarjeta");
      const top = createElement("div", "pedido-registro__superior");
      const title = createElement("div", "pedido-registro__titulo");
      const orderLabel = createElement("h3", "", "Pedido #" + order.numero);
      title.append(orderLabel, createElement("span", "", "Mesa " + order.mesa));
      const statusText = order.estado || "En cocina";
      const badge = createElement("span", "pedido-estado", statusText);
      badge.classList.add("pedido-estado--" + slugify(statusText));
      top.append(title, badge);

      const orderItems = Array.isArray(order.items) ? order.items : [];
      const summary = createElement("p", "pedido-registro__platos", orderItems.map(function (item) {
        return item.cantidad + " × " + item.nombre;
      }).join(" · "));
      const bottom = createElement("div", "pedido-registro__inferior");
      const time = new Date(order.horaEntrada);
      const timeText = Number.isNaN(time.getTime()) ? "Hora no disponible" : dateTimeFormatter.format(time);
      bottom.append(
        createElement("span", "pedido-registro__hora", "Ingresó a cocina · " + timeText),
        createElement("strong", "pedido-registro__total", formatCOP(Number(order.total) || 0))
      );
      card.append(top, summary, bottom);
      if (canEditOrder(order, session)) {
        const editButton = createElement("button", "btn btn--contorno pedido-registro__editar", "Editar pedido");
        editButton.type = "button";
        editButton.setAttribute("aria-label", "Editar pedido " + (order.numero || ""));
        editButton.addEventListener("click", function () {
          openOrderEditor(order, session);
        });
        card.append(editButton);
      }
      list.append(card);
    });
  }

  function canEditOrder(order, activeSession) {
    return ["Administrador", "Mesero"].includes(activeSession.rol)
      && order.usuario === activeSession.usuario
      && order.estadoCuenta !== "cerrada"
      && String(order.estado || "").trim().toLocaleLowerCase("es") === "en cocina";
  }

  function openOrderEditor(order, activeSession) {
    if (!canEditOrder(order, activeSession)) {
      window.vinotintoUI.showToast("Solo puedes editar tus pedidos mientras están en cocina.", "error");
      renderOrderHistory(activeSession);
      return;
    }

    const dialog = createElement("dialog", "app-modal app-modal--pedido");
    const form = createElement("form", "app-modal__tarjeta app-modal__tarjeta--form tarjeta pedido-edicion");
    form.method = "dialog";
    const title = createElement("h2", "", "Editar pedido #" + (order.numero || order.id));
    const tableLabel = createElement("label", "", "Mesa");
    const tableSelect = document.createElement("select");
    tableSelect.required = true;
    tableLabel.htmlFor = "editar-pedido-mesa";
    tableSelect.id = tableLabel.htmlFor;
    for (let table = 1; table <= 10; table += 1) {
      const option = document.createElement("option");
      option.value = String(table);
      option.textContent = "Mesa " + table;
      option.selected = Number(order.mesa) === table;
      tableSelect.append(option);
    }

    const itemHeading = createElement("h3", "", "Platos del pedido");
    const itemList = createElement("div", "pedido-edicion__items");
    let draftItems = (Array.isArray(order.items) ? order.items : []).map(function (item) {
      return {
        platoId: item.platoId || "",
        nombre: String(item.nombre || "Producto"),
        categoria: String(item.categoria || ""),
        precio: Number(item.precio) || 0,
        cantidad: Number.isSafeInteger(Number(item.cantidad)) && Number(item.cantidad) > 0
          ? Number(item.cantidad)
          : 1
      };
    });

    const menu = readMenu();
    const addRow = createElement("div", "pedido-edicion__agregar");
    const productSelect = document.createElement("select");
    productSelect.setAttribute("aria-label", "Agregar plato al pedido");
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Selecciona un plato";
    productSelect.append(placeholder);
    CATEGORIES.forEach(function (category) {
      const products = menu.filter(function (product) { return product.categoria === category; });
      if (products.length === 0) return;
      const group = document.createElement("optgroup");
      group.label = category;
      products.forEach(function (product) {
        const option = document.createElement("option");
        option.value = product.id;
        option.textContent = product.nombre + " · " + formatCOP(product.precio);
        group.append(option);
      });
      productSelect.append(group);
    });
    const addButton = createElement("button", "btn btn--contorno", "Agregar plato");
    addButton.type = "button";
    addRow.append(productSelect, addButton);

    const total = createElement("strong", "pedido-edicion__total");
    const error = createElement("p", "cuenta__error");
    error.setAttribute("role", "alert");
    error.hidden = true;
    const actions = createElement("div", "app-modal__acciones");
    const cancelButton = createElement("button", "btn btn--contorno", "Cancelar");
    cancelButton.type = "button";
    const saveButton = createElement("button", "btn btn--primario", "Guardar pedido");
    saveButton.type = "submit";
    actions.append(cancelButton, saveButton);
    form.append(title, tableLabel, tableSelect, itemHeading, itemList, addRow, total, error, actions);
    dialog.append(form);
    document.body.append(dialog);

    function renderDraftItems() {
      itemList.replaceChildren();
      draftItems.forEach(function (item, index) {
        const row = createElement("div", "pedido-edicion__item");
        const description = createElement("div", "pedido-edicion__detalle");
        description.append(
          createElement("strong", "", item.nombre),
          createElement("span", "", formatCOP(item.precio) + " c/u")
        );
        const quantity = createElement("div", "pedido-edicion__cantidad");
        const decrease = createElement("button", "cantidad-control__boton", "−");
        decrease.type = "button";
        decrease.setAttribute("aria-label", "Disminuir cantidad de " + item.nombre);
        decrease.disabled = item.cantidad <= 1;
        decrease.addEventListener("click", function () {
          draftItems[index].cantidad -= 1;
          renderDraftItems();
        });
        const count = createElement("span", "cantidad-control__valor", String(item.cantidad));
        const increase = createElement("button", "cantidad-control__boton", "+");
        increase.type = "button";
        increase.setAttribute("aria-label", "Aumentar cantidad de " + item.nombre);
        increase.disabled = !Number.isSafeInteger(item.cantidad)
          || item.cantidad >= Number.MAX_SAFE_INTEGER;
        increase.addEventListener("click", function () {
          draftItems[index].cantidad += 1;
          renderDraftItems();
        });
        const removeButton = createElement("button", "cuenta-item__quitar", "Quitar");
        removeButton.type = "button";
        removeButton.setAttribute("aria-label", "Quitar " + item.nombre + " del pedido");
        removeButton.addEventListener("click", function () {
          draftItems.splice(index, 1);
          renderDraftItems();
        });
        quantity.append(decrease, count, increase, removeButton);
        row.append(description, quantity);
        itemList.append(row);
      });
      const draftTotal = draftItems.reduce(function (sum, item) {
        return sum + item.precio * item.cantidad;
      }, 0);
      total.textContent = "Total: " + formatCOP(draftTotal);
    }

    addButton.addEventListener("click", function () {
      const product = menu.find(function (item) {
        return String(item.id) === productSelect.value;
      });
      if (!product) return;
      const existing = draftItems.find(function (item) {
        return item.platoId && String(item.platoId) === String(product.id);
      });
      if (existing) {
        if (!Number.isSafeInteger(existing.cantidad)
          || existing.cantidad >= Number.MAX_SAFE_INTEGER) return;
        existing.cantidad += 1;
      } else {
        draftItems.push({
          platoId: product.id,
          nombre: product.nombre,
          categoria: product.categoria,
          precio: Number(product.precio),
          cantidad: 1
        });
      }
      error.hidden = true;
      productSelect.value = "";
      renderDraftItems();
    });

    cancelButton.addEventListener("click", function () { dialog.close(); });
    dialog.addEventListener("click", function (event) {
      if (event.target === dialog) dialog.close();
    });
    form.addEventListener("submit", async function (event) {
      event.preventDefault();
      if (!tableSelect.value || draftItems.length === 0
        || draftItems.some(function (item) {
          return !Number.isSafeInteger(item.cantidad) || item.cantidad < 1
            || !Number.isSafeInteger(item.precio) || item.precio < 0;
        })) {
        error.textContent = "Selecciona una mesa y agrega al menos un plato válido.";
        error.hidden = false;
        return;
      }

      const orders = readOrders();
      const current = orders.find(function (item) { return item.id === order.id; });
      if (!current || !canEditOrder(current, activeSession)) {
        dialog.close();
        renderOrderHistory(activeSession);
        window.vinotintoUI.showToast("El pedido ya no está disponible para editar.", "error");
        return;
      }
      const updatedItems = draftItems.map(function (item) {
        return {
          platoId: item.platoId,
          nombre: item.nombre,
          categoria: item.categoria,
          precio: item.precio,
          cantidad: item.cantidad
        };
      });
      const updatedTotal = updatedItems.reduce(function (sum, item) {
        return sum + item.precio * item.cantidad;
      }, 0);
      if (!Number.isSafeInteger(updatedTotal)) {
        error.textContent = "El total del pedido supera el valor permitido.";
        error.hidden = false;
        return;
      }
      current.mesa = Number(tableSelect.value);
      current.items = updatedItems;
      current.total = updatedTotal;
      current.actualizadoEn = new Date().toISOString();
      if (!await window.vinotintoStorage.set(STORAGE_KEY, orders)) return;
      dialog.close();
      renderOrderHistory(activeSession);
      window.vinotintoUI.showToast(
        "El pedido #" + (current.numero || current.id) + " ha sido actualizado."
      );
    });

    dialog.addEventListener("close", function () { dialog.remove(); }, { once: true });
    renderDraftItems();
    dialog.showModal();
    tableSelect.focus();
  }

  async function confirmOrder(session) {
    clearError();
    if (!menuAvailable) {
      showError("No se pudo cargar el menú, intenta de nuevo antes de confirmar el pedido.");
      window.vinotintoUI.showToast("No se pudo cargar el menú. Intenta de nuevo.", "error");
      return;
    }
    const tableSelect = document.getElementById("mesa");
    const table = tableSelect.value;
    const items = Array.from(cart.values());
    if (!table) {
      showError("Selecciona una mesa antes de confirmar el pedido.");
      tableSelect.focus();
      window.vinotintoUI.showToast("Selecciona una mesa para continuar.", "error");
      return;
    }
    if (items.length === 0) {
      showError("Agrega al menos un plato a la cuenta antes de confirmar.");
      document.querySelector(".menu-platos").scrollIntoView({ behavior: "smooth", block: "start" });
      window.vinotintoUI.showToast("La cuenta está vacía. Agrega uno o más platos.", "error");
      return;
    }

    const total = items.reduce(function (sum, item) {
      return sum + item.product.precio * item.quantity;
    }, 0);
    const confirmed = await window.vinotintoUI.confirm(
      "¿Enviar a cocina el pedido de la mesa " + table + " por " + formatCOP(total) + "?",
      { title: "Confirmar pedido", confirmText: "Enviar a cocina" }
    );
    if (!confirmed) return;

    const orders = readOrders();
    const order = {
      id: "pedido-" + Date.now() + "-" + Math.random().toString(36).slice(2, 8),
      numero: nextOrderNumber(orders),
      mesa: Number(table),
      usuario: session.usuario,
      rol: session.rol,
      estado: "En cocina",
      horaEntrada: new Date().toISOString(),
      items: items.map(function (item) {
        return {
          platoId: item.product.id,
          nombre: item.product.nombre,
          categoria: item.product.categoria,
          precio: item.product.precio,
          cantidad: item.quantity
        };
      }),
      total: total
    };
    orders.push(order);
    if (!await window.vinotintoStorage.set(STORAGE_KEY, orders)) return;

    cart.clear();
    tableSelect.value = "";
    renderCart();
    renderOrderHistory(session);
    window.vinotintoUI.showToast("Pedido #" + order.numero + " enviado a cocina.");
  }

  function nextOrderNumber(orders) {
    return orders.reduce(function (highest, order) {
      const number = Number(order.numero);
      return Number.isFinite(number) ? Math.max(highest, number) : highest;
    }, 0) + 1;
  }

  async function initialize() {
    session = await window.vinotintoUI.protectPage(["Administrador", "Mesero"]);
    if (!session) return;
    await window.vinotintoStorage.load([STORAGE_KEY]);
    renderCart();
    renderOrderHistory(session);
    document.getElementById("form-plato").hidden = !canManageMenu();
    document.getElementById("form-plato").addEventListener("submit", createDish);
    document.getElementById("menu-reintentar").addEventListener("click", loadMenu);
    document.getElementById("filtro-pedido").addEventListener("input", function () {
      renderOrderHistory(session);
    });
    document.getElementById("orden-pedidos").addEventListener("change", function () {
      renderOrderHistory(session);
    });
    document.getElementById("confirmar-pedido").addEventListener("click", function () {
      confirmOrder(session);
    });
    document.getElementById("mesa").addEventListener("change", clearError);
    window.addEventListener("storage", function (event) {
      if (event.key === STORAGE_KEY) renderOrderHistory(session);
      if (event.key === MENU_KEY) {
        menuAvailable = true;
        document.getElementById("menu-carga-error").hidden = true;
        document.getElementById("menu-categorias").hidden = false;
        reconcileCartWithMenu();
        renderMenu();
        renderCart();
      }
    });
    window.addEventListener("vinotinto:data-error", function (event) {
      if (!event.detail || event.detail.key !== MENU_KEY) return;
      menuAvailable = false;
      showMenuLoadError(event.detail);
    });
    await loadMenu();
  }

  document.addEventListener("DOMContentLoaded", initialize);
})();
