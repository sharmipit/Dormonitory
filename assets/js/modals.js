/* Shared Modal Behaviour Functions */

(() => {
  "use strict";

  const lastFocus = new WeakMap();
  const resolve = (m) => (typeof m === "string" ? document.getElementById(m) : m);

  function open(modal, focusEl) {
    modal = resolve(modal);
    if (!modal) return;
    lastFocus.set(modal, document.activeElement);
    modal.classList.add("open");
    modal.setAttribute("aria-hidden", "false");
    // Always start at the top: focusing something below the fold would scroll the card down
    const scroller = modal.querySelector(".dm-scroll");
    if (scroller) scroller.scrollTop = 0;
    const target = focusEl || modal.querySelector("[data-dm-focus]") || modal.querySelector(".dm-x");
    if (target) target.focus({ preventScroll: true });
  }

  function close(modal) {
    modal = resolve(modal);
    if (!modal) return;
    modal.classList.remove("open");
    modal.setAttribute("aria-hidden", "true");
    // Hints go back into hiding for the next time the dialog opens
    modal.querySelectorAll(".dm-field.is-touched").forEach((f) => f.classList.remove("is-touched"));
    const prev = lastFocus.get(modal);
    if (prev && prev.focus && document.contains(prev)) prev.focus({ preventScroll: true });
  }

  window.DM = { open, close };

  /* ---------- Field hints: shown only after the user interacts with the field ---------- */
  function touch(el) {
    const field = el && el.closest ? el.closest(".dm-field") : null;
    if (field) field.classList.add("is-touched");
  }
  document.addEventListener("input", (e) => touch(e.target));
  document.addEventListener("change", (e) => touch(e.target));
  // Read-only fields cannot be typed in, so focusing them is their "interaction"
  document.addEventListener("focusin", (e) => {
    if (e.target.matches && e.target.matches("input[readonly]")) touch(e.target);
  });

  // Only close on a backdrop click when the press ALSO started on the backdrop
  // (so selecting text inside a modal and releasing outside does not close it)
  let pressedOnBackdrop = false;
  document.addEventListener("pointerdown", (e) => {
    pressedOnBackdrop = e.target.classList.contains("dm-overlay");
  });

  document.addEventListener("click", (e) => {
    const closer = e.target.closest("[data-dm-close]");
    if (closer) {
      close(closer.closest(".dm-overlay"));
      return;
    }
    if (pressedOnBackdrop && e.target.classList.contains("dm-overlay")) close(e.target);
  });

  document.addEventListener("keydown", (e) => {
    if (e.key !== "Escape") return;
    const openModals = document.querySelectorAll(".dm-overlay.open");
    if (openModals.length) close(openModals[openModals.length - 1]);
  });
})();