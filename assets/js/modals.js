/* Shared modal behaviour for every .dm-overlay on the portal pages.
   - DM.open(idOrElement, focusEl?) / DM.close(idOrElement)
   - any element with [data-dm-close] closes the modal it sits in
   - clicking the dark backdrop or pressing Escape closes the top-most open modal
   - [data-dm-focus] marks the element that gets focus when a modal opens */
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
    const prev = lastFocus.get(modal);
    if (prev && prev.focus && document.contains(prev)) prev.focus({ preventScroll: true });
  }

  window.DM = { open, close };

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
