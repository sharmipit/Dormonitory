/* Adds a show / hide (eye) button to every password field that sits in an .input-group-custom. */
(() => {
  "use strict";

  document.querySelectorAll('.input-group-custom input[type="password"]').forEach((input) => {
    const group = input.closest(".input-group-custom");
    if (!group) return;

    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "toggle-password";
    btn.setAttribute("aria-label", "Show password");
    btn.setAttribute("aria-pressed", "false");
    btn.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i>';

    input.classList.add("has-toggle");
    group.appendChild(btn);

    // Keep the cursor in the field when the button is pressed
    btn.addEventListener("mousedown", (e) => e.preventDefault());

    btn.addEventListener("click", () => {
      const show = input.type === "password";
      input.type = show ? "text" : "password";
      btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
      btn.setAttribute("aria-pressed", show ? "true" : "false");
      const icon = btn.querySelector("i");
      icon.classList.toggle("bi-eye", !show);
      icon.classList.toggle("bi-eye-slash", show);
    });
  });
})();
