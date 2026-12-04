/* Shared by the four login / signup pages.
   1) Runs Bootstrap-style validation when the form is submitted.
   2) If the fields are valid, opens the reCAPTCHA modal instead of submitting.
   3) When the captcha is solved, closes the modal and submits the form for real
      (the captcha widget lives inside the form, so its token is posted with the fields). */
(() => {
  "use strict";

  const form = document.querySelector("form.needs-validation");
  const modal = document.getElementById("captchaModal");
  if (!form || !modal) return;

  const box = document.getElementById("captchaBox");
  const msg = document.getElementById("captchaMsg");
  const cancelBtn = document.getElementById("captchaCancel");
  const submitBtn = form.querySelector('button[type="submit"]');
  const idleLabel = submitBtn ? submitBtn.innerHTML : "";
  const busyLabel = form.dataset.busyText || "Please wait...";

  let widgetId = null;
  let lastFocus = null;

  function setMessage(text) {
    msg.textContent = text || "";
  }

  function renderCaptcha() {
    if (typeof grecaptcha === "undefined" || !grecaptcha.render) {
      setMessage("The captcha could not load. Check your internet connection, then close this and try again.");
      return;
    }
    setMessage("");
    if (widgetId === null) {
      widgetId = grecaptcha.render(box, {
        sitekey: modal.dataset.sitekey,
        callback: onSolved,
        "expired-callback": () => setMessage("The captcha expired. Please tick the box again."),
        "error-callback": () => setMessage("Captcha error. Please close this and try again."),
      });
    } else {
      grecaptcha.reset(widgetId);
    }
  }

  function openModal() {
    lastFocus = document.activeElement;
    modal.classList.add("open");
    modal.setAttribute("aria-hidden", "false");
    renderCaptcha();
    cancelBtn.focus();
  }

  function closeModal() {
    modal.classList.remove("open");
    modal.setAttribute("aria-hidden", "true");
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  function onSolved() {
    closeModal();
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = busyLabel;
    }
    form.submit();
  }

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    form.classList.add("was-validated");
    if (!form.checkValidity()) {
      event.stopPropagation();
      const firstBad = form.querySelector(":invalid");
      if (firstBad) firstBad.focus();
      return;
    }
    openModal();
  });

  cancelBtn.addEventListener("click", closeModal);
  modal.addEventListener("click", (e) => {
    if (e.target === modal) closeModal();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && modal.classList.contains("open")) closeModal();
  });

  // Coming back with the browser's Back button: put the button back to normal
  window.addEventListener("pageshow", () => {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerHTML = idleLabel;
    }
  });
})();
