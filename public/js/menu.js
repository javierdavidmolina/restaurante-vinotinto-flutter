(function () {
  "use strict";

  const CATEGORY_ORDER = Object.freeze(["Entradas", "Platos fuertes", "Bebidas", "Postres"]);
  const moneyFormatter = new Intl.NumberFormat("es-CO", { maximumFractionDigits: 0 });
  let products = [];
  let filter = "todos";
  let busyId = null;

  function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function formatCOP(amount) {
    return "$" + moneyFormatter.format(Number(amount) || 0);
  }

  function setError(message) {
    const error = document.getElementById("menu-admin-error");
    error.textContent = message || "";
    error.hidden = !message;
  }

  function compareProducts(first, second) {
    const firstCategory = CATEGORY_ORDER.indexOf(first.categoria);
    const secondCategory = CATEGORY_ORDER.indexOf(second.categoria);
    const firstRank = firstCategory < 0 ? CATEGORY_ORDER.length : firstCategory;
    const secondRank = secondCategory < 0 ? CATEGORY_ORDER.length : secondCategory;
    return firstRank - secondRank
      || first.categoria.localeCompare(second.categoria, "es")
      || first.nombre.localeCompare(second.nombre, "es");
  }

  function filteredProducts() {
    return products.filter(function (product) {
      if (filter === "activos") return product.activo;
      if (filter === "desactivados") return !product.activo;
      return true;
    }).sort(compareProducts);
  }

  function renderProducts() {
    const list = document.getElementById("menu-admin-lista");
    list.replaceChildren();
    const visibleProducts = filteredProducts();

    if (visibleProducts.length === 0) {
      const empty = createElement("div", "menu-admin-vacio tarjeta");
      empty.append(
        createElement("span", "menu-admin-vacio__estrella", "✦"),
        createElement(
          "p",
          "",
          products.length === 0
            ? "Todavía no hay productos en el menú."
            : "No hay productos para este filtro."
        )
      );
      list.append(empty);
      return;
    }

    const groups = [];
    visibleProducts.forEach(function (product) {
      let group = groups.find(function (entry) { return entry.category === product.categoria; });
      if (!group) {
        group = { category: product.categoria, items: [] };
        groups.push(group);
      }
      group.items.push(product);
    });

    groups.forEach(function (group) {
      const section = createElement("section", "menu-admin-categoria");
      const title = createElement("h3", "", group.category);
      const grid = createElement("div", "menu-admin-productos");
      section.append(title, grid);

      group.items.forEach(function (product) {
        const card = createElement("article", "menu-admin-producto tarjeta");
        const header = createElement("div", "menu-admin-producto__encabezado");
        const titleGroup = createElement("div");
        titleGroup.append(
          createElement("h4", "", product.nombre),
          createElement("p", "menu-admin-producto__descripcion", product.descripcion)
        );
        const status = createElement(
          "span",
          "menu-admin-estado menu-admin-estado--" + (product.activo ? "activo" : "desactivado"),
          product.activo ? "Activo" : "Desactivado"
        );
        header.append(titleGroup, status);

        const footer = createElement("div", "menu-admin-producto__pie");
        footer.append(createElement("strong", "menu-admin-producto__precio", formatCOP(product.precio)));
        const action = createElement(
          "button",
          product.activo ? "btn btn--contorno menu-admin-producto__accion" : "btn btn--primario menu-admin-producto__accion",
          product.activo ? "Desactivar" : "Activar"
        );
        action.type = "button";
        action.disabled = busyId === product.id;
        action.setAttribute(
          "aria-label",
          (product.activo ? "Desactivar " : "Activar ") + product.nombre
        );
        action.addEventListener("click", function () {
          changeStatus(product);
        });
        footer.append(action);
        card.append(header, footer);
        grid.append(card);
      });

      list.append(section);
    });
  }

  function setFilter(nextFilter) {
    filter = nextFilter;
    document.querySelectorAll(".menu-admin-filtro").forEach(function (button) {
      const selected = button.dataset.filtro === filter;
      button.classList.toggle("menu-admin-filtro--activo", selected);
      button.setAttribute("aria-pressed", String(selected));
    });
    renderProducts();
  }

  async function loadProducts(showToast) {
    const refresh = document.getElementById("menu-admin-actualizar");
    refresh.disabled = true;
    setError("");
    try {
      products = await window.vinotintoStorage.getProducts();
      renderProducts();
    } catch (error) {
      setError("No se pudieron cargar los productos. Intenta actualizar. " + error.message);
      if (showToast) window.vinotintoUI.showToast(error.message, "error");
    } finally {
      refresh.disabled = false;
    }
  }

  async function changeStatus(product) {
    if (busyId) return;

    const nextActive = !product.activo;
    const confirmation = nextActive
      ? "¿Quieres activar " + product.nombre + "? Volverá a aparecer en Pedidos."
      : "¿Quieres desactivar " + product.nombre + "? No aparecerá en pedidos nuevos; los pedidos existentes se conservan.";
    const confirmed = await window.vinotintoUI.confirm(confirmation, {
      title: nextActive ? "Activar producto" : "Desactivar producto",
      confirmText: nextActive ? "Activar" : "Desactivar"
    });
    if (!confirmed) return;

    busyId = product.id;
    renderProducts();
    setError("");
    try {
      const result = await window.vinotintoStorage.setProductActive(product.id, nextActive);
      products = products.map(function (item) {
        return item.id === product.id ? Object.assign({}, item, result.item) : item;
      });
      window.vinotintoUI.showToast(
        product.nombre + (nextActive ? " activado." : " desactivado.")
      );
    } catch (error) {
      setError(error.message);
      window.vinotintoUI.showToast(error.message, "error");
    } finally {
      busyId = null;
      renderProducts();
    }
  }

  async function initialize() {
    const session = await window.vinotintoUI.protectPage(["Administrador"]);
    if (!session) return;

    document.querySelectorAll(".menu-admin-filtro").forEach(function (button) {
      button.addEventListener("click", function () {
        setFilter(button.dataset.filtro);
      });
    });
    document.getElementById("menu-admin-actualizar").addEventListener("click", function () {
      loadProducts(true);
    });
    await loadProducts(false);
  }

  document.addEventListener("DOMContentLoaded", initialize);
})();
