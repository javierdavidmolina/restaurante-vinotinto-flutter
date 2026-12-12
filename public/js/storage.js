(function () {
  "use strict";

  const RESOURCES = Object.freeze({
    vinotinto_menu: "menu",
    vinotinto_pedidos: "pedidos",
    vinotinto_reservas: "reservas",
    vinotinto_novedades: "novedades"
  });
  const cache = new Map();
  let csrfToken = "";
  let pollingStarted = false;

  function clone(value) {
    return value === undefined ? undefined : JSON.parse(JSON.stringify(value));
  }

  function identity(resource, item) {
    return resource === "novedades" ? item.ticket : item.id;
  }

  async function request(method, url, body) {
    const headers = { Accept: "application/json" };
    if (body !== undefined) headers["Content-Type"] = "application/json";
    if (csrfToken) headers["X-CSRF-TOKEN"] = csrfToken;

    const response = await window.fetch(url, {
      method: method,
      credentials: "same-origin",
      headers: headers,
      body: body === undefined ? undefined : JSON.stringify(body)
    });
    const payload = response.status === 204 ? {} : await response.json();
    if (payload.csrf_token) csrfToken = payload.csrf_token;
    if (!response.ok) {
      const validationMessage = payload.errors
        ? Object.values(payload.errors).flat()[0]
        : "";
      throw new Error(validationMessage || payload.message || "No fue posible completar la solicitud.");
    }
    return payload;
  }

  async function getSession() {
    return request("GET", "/api/session");
  }

  async function login(usuario, password) {
    return request("POST", "/api/login", { usuario: usuario, password: password });
  }

  async function logout() {
    const result = await request("POST", "/api/logout", {});
    cache.clear();
    return result;
  }

  async function dashboard() {
    return request("GET", "/api/dashboard");
  }

  async function paymentAccounts() {
    const result = await request("GET", "/api/pagos");
    return Array.isArray(result.items) ? result.items : [];
  }

  async function registerPayment(orderId, payment) {
    return request("POST", "/api/pedidos/" + encodeURIComponent(orderId) + "/pagos", payment);
  }

  async function getProducts() {
    const result = await request("GET", "/api/productos");
    return Array.isArray(result.items) ? result.items : [];
  }

  async function setProductActive(productId, active) {
    return request("PATCH", "/api/productos/" + encodeURIComponent(productId) + "/estado", {
      activo: active
    });
  }

  async function getSalesHistory(filters) {
    const parameters = new URLSearchParams();
    Object.keys(filters || {}).forEach(function (key) {
      if (filters[key] !== undefined && filters[key] !== null && filters[key] !== "") {
        parameters.set(key, filters[key]);
      }
    });
    const query = parameters.toString();
    return request("GET", "/api/historial" + (query ? "?" + query : ""));
  }

  async function fetchResource(key) {
    const resource = RESOURCES[key];
    if (!resource) throw new Error("Recurso de datos desconocido.");
    const result = await request("GET", "/api/data/" + resource);
    const items = Array.isArray(result.items) ? result.items : [];
    cache.set(key, clone(items));
    return items;
  }

  async function load(keys) {
    await Promise.all(keys.map(fetchResource));
    startPolling();
  }

  function get(key) {
    return clone(cache.get(key) || null);
  }

  async function set(key, value) {
    const resource = RESOURCES[key];
    if (!resource || !Array.isArray(value)) {
      throw new TypeError("El recurso o los datos que intentas guardar no son válidos.");
    }

    const previous = cache.get(key) || [];
    const previousById = new Map(previous.map(function (item) {
      return [identity(resource, item), item];
    }));
    const currentById = new Map(value.map(function (item) {
      return [identity(resource, item), item];
    }));
    const upsert = value.filter(function (item) {
      const id = identity(resource, item);
      return !previousById.has(id)
        || JSON.stringify(previousById.get(id)) !== JSON.stringify(item);
    });
    const deleted = previous.filter(function (item) {
      return !currentById.has(identity(resource, item));
    }).map(function (item) {
      return identity(resource, item);
    });

    if (upsert.length === 0 && deleted.length === 0) return true;

    try {
      const result = await request("PUT", "/api/data/" + resource, {
        upsert: upsert,
        delete: deleted
      });
      const savedItems = Array.isArray(result.items) ? result.items : [];
      const mappings = result.mappings || {};
      cache.set(key, clone(savedItems));
      value.forEach(function (item) {
        const oldId = identity(resource, item);
        const newId = mappings[oldId] || oldId;
        const saved = savedItems.find(function (record) {
          return identity(resource, record) === newId;
        });
        if (saved) Object.assign(item, saved);
      });
      return true;
    } catch (error) {
      console.error("No fue posible guardar los cambios.", error);
      if (window.vinotintoUI) window.vinotintoUI.showToast(error.message, "error");
      return false;
    }
  }

  async function refresh(key) {
    const previous = JSON.stringify(cache.get(key) || []);
    const items = await fetchResource(key);
    if (JSON.stringify(items) !== previous) {
      window.dispatchEvent(new StorageEvent("storage", { key: key }));
    }
  }

  function startPolling() {
    if (pollingStarted) return;
    pollingStarted = true;
    window.setInterval(function () {
      if (document.hidden) return;
      Array.from(cache.keys()).forEach(function (key) {
        refresh(key).catch(function (error) {
          console.error("No fue posible actualizar los datos desde el servidor.", error);
          window.dispatchEvent(new CustomEvent("vinotinto:data-error", {
            detail: { key: key, message: error.message }
          }));
        });
      });
    }, 10000);
  }

  window.vinotintoStorage = Object.freeze({
    get: get,
    set: set,
    getSession: getSession,
    dashboard: dashboard,
    paymentAccounts: paymentAccounts,
    registerPayment: registerPayment,
    getProducts: getProducts,
    setProductActive: setProductActive,
    getSalesHistory: getSalesHistory,
    login: login,
    logout: logout,
    load: load
  });
})();
