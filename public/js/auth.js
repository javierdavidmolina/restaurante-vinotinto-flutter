(function () {
  "use strict";

  async function initializeLogin() {
    let sessionUnavailable = false;
    try {
      const session = await window.vinotintoStorage.getSession();
      if (session.user) {
        window.location.replace("dashboard.html");
        return;
      }
    } catch (error) {
      console.error("No fue posible consultar la sesión.", error);
      sessionUnavailable = true;
    }

    {
      const form = document.getElementById("login-form");
      const usernameInput = document.getElementById("usuario");
      const passwordInput = document.getElementById("contrasena");
      const errorMessage = document.getElementById("login-error");
      const visibilityButton = document.getElementById("mostrar-contrasena");

      function showError(message) {
        errorMessage.textContent = message;
        errorMessage.hidden = false;
        form.classList.add("login__formulario--error");
      }

      function clearError() {
        errorMessage.textContent = "";
        errorMessage.hidden = true;
        form.classList.remove("login__formulario--error");
      }

      if (sessionUnavailable) {
        showError("No fue posible conectar con el servidor. Comprueba la conexión e inténtalo de nuevo.");
      }

      visibilityButton.addEventListener("click", function () {
        const showPassword = passwordInput.type === "password";
        passwordInput.type = showPassword ? "text" : "password";
        visibilityButton.setAttribute("aria-pressed", String(showPassword));
        visibilityButton.setAttribute(
          "aria-label",
          showPassword ? "Ocultar contraseña" : "Mostrar contraseña"
        );
        visibilityButton.querySelector("span").textContent = showPassword ? "Ocultar" : "Mostrar";
        passwordInput.focus();
      });

      form.addEventListener("input", clearError);
      form.addEventListener("submit", async function (event) {
        event.preventDefault();
        clearError();

        try {
          const result = await window.vinotintoStorage.login(
            usernameInput.value.trim().toLowerCase(),
            passwordInput.value
          );
          if (result.user) {
            window.location.assign("dashboard.html");
          } else {
            showError("No se pudo iniciar sesión. Inténtalo de nuevo.");
          }
        } catch (error) {
          showError(error.message);
          usernameInput.focus();
        }
      });
    }
  }

  document.addEventListener("DOMContentLoaded", initializeLogin);
})();
