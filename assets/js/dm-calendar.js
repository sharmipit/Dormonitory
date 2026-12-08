/* Branded date-range calendar (replaces the browser's default date picker)
   Markup (see admin/visitor-management.php):
     <div class="dm-cal-field" data-dm-cal data-min="2026-01-05" data-max="2026-12-06">
       <button type="button" class="dm-cal-trigger"><i class="bi bi-calendar3"></i><span class="dm-cal-label">All dates</span></button>
       <button type="button" class="dm-cal-clear" aria-label="Clear dates"><i class="bi bi-x-lg"></i></button>
       <input type="hidden" name="from" data-cal-from> <input type="hidden" name="to" data-cal-to>
     </div>
   Constraint logic:
     - only days between data-min and data-max can be picked (everything else is greyed out and unclickable)
     - month / year arrows stop at the first and last month that have selectable days
     - choosing an earlier day as the 2nd click swaps the two ends automatically
     - presets (Today, Last 7 / 30 days, This month) are clipped to the allowed range
     - Apply writes the dates into the hidden inputs and submits the surrounding form
   Keyboard: arrows move by day / week, Enter picks, Esc closes. */
(() => {
  "use strict";

  const MONTHS = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
  const MON = MONTHS.map((m) => m.slice(0, 3));
  const WEEKDAYS = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];

  const pad = (n) => String(n).padStart(2, "0");
  const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const day0 = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate());
  const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
  const monthIdx = (d) => d.getFullYear() * 12 + d.getMonth();
  const same = (a, b) => !!a && !!b && a.getTime() === b.getTime();
  const clamp = (d, lo, hi) => (d < lo ? lo : d > hi ? hi : d);

  // "2026-12-06" -> local Date (never goes through UTC, so no off-by-one day)
  function parse(s) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || "");
    if (!m) return null;
    const d = new Date(+m[1], +m[2] - 1, +m[3]);
    return d.getMonth() === +m[2] - 1 ? d : null;
  }

  const fmtFull = (d) => `${MON[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
  function rangeText(a, b) {
    if (!a) return "";
    if (!b || same(a, b)) return fmtFull(a);
    if (a.getFullYear() === b.getFullYear()) return `${MON[a.getMonth()]} ${a.getDate()} \u2013 ${MON[b.getMonth()]} ${b.getDate()}, ${b.getFullYear()}`;
    return `${fmtFull(a)} \u2013 ${fmtFull(b)}`;
  }

  const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  };

  /* ---------- One shared popup for every calendar on the page ---------- */
  let ui = null;
  let cur = null; // the instance that is open right now

  function ensureUi() {
    if (ui) return ui;
    const backdrop = el("div", "dm-cal-backdrop");
    backdrop.hidden = true;
    const pop = el("div", "dm-cal-pop");
    pop.hidden = true;
    pop.setAttribute("role", "dialog");
    pop.setAttribute("aria-modal", "true");
    pop.setAttribute("aria-label", "Choose a date range");

    const presets = el("div", "dm-cal-presets");

    const head = el("div", "dm-cal-head");
    const prev = el("button", "dm-cal-nav");
    prev.type = "button";
    prev.setAttribute("aria-label", "Previous");
    prev.innerHTML = '<i class="bi bi-chevron-left"></i>';
    const title = el("button", "dm-cal-title");
    title.type = "button";
    const next = el("button", "dm-cal-nav");
    next.type = "button";
    next.setAttribute("aria-label", "Next");
    next.innerHTML = '<i class="bi bi-chevron-right"></i>';
    head.append(prev, title, next);

    const body = el("div", "dm-cal-body");

    const foot = el("div", "dm-cal-foot");
    const summary = el("div", "dm-cal-summary");
    summary.setAttribute("aria-live", "polite");
    const actions = el("div", "dm-cal-actions");
    const clearBtn = el("button", "dm-cal-btn is-ghost", "Clear");
    clearBtn.type = "button";
    const applyBtn = el("button", "dm-cal-btn is-primary", "Apply");
    applyBtn.type = "button";
    actions.append(clearBtn, applyBtn);
    foot.append(summary, actions);

    pop.append(presets, head, body, foot);
    document.body.append(backdrop, pop);

    ui = { backdrop, pop, presets, prev, title, next, body, summary, clearBtn, applyBtn };

    backdrop.addEventListener("click", close);
    prev.addEventListener("click", () => cur && step(-1));
    next.addEventListener("click", () => cur && step(1));
    title.addEventListener("click", () => {
      if (!cur) return;
      cur.mode = cur.mode === "days" ? "months" : "days";
      render();
    });
    applyBtn.addEventListener("click", () => cur && apply());
    clearBtn.addEventListener("click", () => cur && clearSelection());

    document.addEventListener("keydown", (e) => {
      if (cur && e.key === "Escape") {
        e.preventDefault();
        e.stopPropagation();
        close();
      }
    }, true);
    window.addEventListener("resize", () => cur && position());
    window.addEventListener("scroll", () => cur && position(), true);
    return ui;
  }

  /* ---------- Open / close / position ---------- */
  function open(inst) {
    ensureUi();
    cur = inst;
    // Start from what is currently applied
    inst.start = parse(inst.fromIn.value);
    inst.end = parse(inst.toIn.value);
    inst.hover = null;
    inst.mode = "days";
    const anchor = inst.end || inst.start || inst.max;
    inst.view = { y: anchor.getFullYear(), m: anchor.getMonth() };
    inst.focus = inst.end || inst.start || inst.max;

    ui.backdrop.hidden = false;
    ui.pop.hidden = false;
    inst.trigger.setAttribute("aria-expanded", "true");
    render(true);
  }

  function close() {
    if (!cur) return;
    const inst = cur;
    cur = null;
    ui.backdrop.hidden = true;
    ui.pop.hidden = true;
    inst.trigger.setAttribute("aria-expanded", "false");
    inst.trigger.focus({ preventScroll: true });
  }

  function position() {
    const r = cur.trigger.getBoundingClientRect();
    const w = ui.pop.offsetWidth;
    const h = ui.pop.offsetHeight;
    const left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8));
    const below = window.innerHeight - r.bottom - 8;
    let top = h <= below || r.top < h + 16 ? r.bottom + 8 : r.top - 8 - h;
    top = Math.max(8, Math.min(top, window.innerHeight - h - 8));
    ui.pop.style.left = left + "px";
    ui.pop.style.top = top + "px";
  }

  /* ---------- Actions ---------- */
  function submitForm(inst) {
    const form = inst.form;
    if (!form) return;
    if (form.requestSubmit) form.requestSubmit();
    else form.submit();
  }

  function apply() {
    const inst = cur;
    if (!inst.start) return;
    const end = inst.end || inst.start;
    inst.fromIn.value = iso(inst.start);
    inst.toIn.value = iso(end);
    setLabel(inst);
    cur = null;
    ui.backdrop.hidden = true;
    ui.pop.hidden = true;
    inst.trigger.setAttribute("aria-expanded", "false");
    submitForm(inst);
  }

  function clearSelection() {
    const inst = cur;
    const wasApplied = !!(inst.fromIn.value || inst.toIn.value);
    inst.start = inst.end = inst.hover = null;
    if (wasApplied) {
      clearApplied(inst);
      cur = null;
      ui.backdrop.hidden = true;
      ui.pop.hidden = true;
      inst.trigger.setAttribute("aria-expanded", "false");
      submitForm(inst);
      return;
    }
    render();
  }

  function clearApplied(inst) {
    inst.fromIn.value = "";
    inst.toIn.value = "";
    setLabel(inst);
  }

  function pick(date) {
    const inst = cur;
    if (!inst.start || (inst.start && inst.end)) {
      inst.start = date;
      inst.end = null;
    } else if (date < inst.start) {
      // Second click before the first one: swap so the range is always start <= end
      inst.end = inst.start;
      inst.start = date;
    } else {
      inst.end = date;
    }
    inst.hover = null;
    inst.focus = date;
    render(true);
  }

  function step(dir) {
    const inst = cur;
    if (inst.mode === "months") {
      inst.view.y += dir;
    } else {
      const d = new Date(inst.view.y, inst.view.m + dir, 1);
      inst.view = { y: d.getFullYear(), m: d.getMonth() };
    }
    render();
  }

  function presetRange(inst, key) {
    const hi = inst.max;
    let lo;
    if (key === "today") lo = hi;
    else if (key === "7") lo = addDays(hi, -6);
    else if (key === "30") lo = addDays(hi, -29);
    else lo = new Date(hi.getFullYear(), hi.getMonth(), 1);
    return [clamp(lo, inst.min, hi), hi];
  }

  /* ---------- Rendering ---------- */
  function render(focusDay) {
    const inst = cur;
    if (!inst) return;
    const { min, max, view } = inst;

    // Presets
    ui.presets.replaceChildren();
    [["today", "Today"], ["7", "Last 7 days"], ["30", "Last 30 days"], ["month", "This month"]].forEach(([key, label]) => {
      const chip = el("button", "dm-cal-chip", label);
      chip.type = "button";
      chip.addEventListener("click", () => {
        const [a, b] = presetRange(inst, key);
        inst.start = a;
        inst.end = b;
        inst.hover = null;
        inst.mode = "days";
        inst.view = { y: b.getFullYear(), m: b.getMonth() };
        inst.focus = b;
        render(true);
      });
      ui.presets.appendChild(chip);
    });

    // Header (arrows stop where there is nothing left to pick)
    if (inst.mode === "months") {
      ui.title.textContent = String(view.y);
      ui.prev.disabled = view.y <= min.getFullYear();
      ui.next.disabled = view.y >= max.getFullYear();
      ui.title.setAttribute("aria-label", "Back to days");
      renderMonths();
    } else {
      ui.title.textContent = `${MONTHS[view.m]} ${view.y}`;
      const vi = view.y * 12 + view.m;
      ui.prev.disabled = vi <= monthIdx(min);
      ui.next.disabled = vi >= monthIdx(max);
      ui.title.setAttribute("aria-label", "Choose month and year");
      renderDays(focusDay);
    }

    updateFooter();
    position();
  }

  function renderMonths() {
    const inst = cur;
    ui.body.replaceChildren();
    const grid = el("div", "dm-cal-months");
    for (let i = 0; i < 12; i++) {
      const idx = inst.view.y * 12 + i;
      const b = el("button", "dm-cal-month" + (i === inst.view.m ? " is-current" : ""), MON[i]);
      b.type = "button";
      b.disabled = idx < monthIdx(inst.min) || idx > monthIdx(inst.max);
      b.addEventListener("click", () => {
        inst.view.m = i;
        inst.mode = "days";
        render();
      });
      grid.appendChild(b);
    }
    ui.body.appendChild(grid);
  }

  function renderDays(focusDay) {
    const inst = cur;
    const { y, m } = inst.view;
    ui.body.replaceChildren();

    const week = el("div", "dm-cal-week");
    WEEKDAYS.forEach((w) => week.appendChild(el("div", "dm-cal-wd", w)));

    const grid = el("div", "dm-cal-grid");
    grid.setAttribute("role", "grid");
    const offset = new Date(y, m, 1).getDay();
    const daysIn = new Date(y, m + 1, 0).getDate();
    const today = day0(new Date());
    inst.cells = [];

    for (let i = 0; i < offset; i++) grid.appendChild(el("div", "dm-cal-cell"));

    // Keyboard focus lands on one day only (roving tabindex)
    const focusable = clamp(inst.focus, inst.min, inst.max);
    let focusInMonth = focusable.getFullYear() === y && focusable.getMonth() === m;

    for (let d = 1; d <= daysIn; d++) {
      const date = new Date(y, m, d);
      const col = (offset + d - 1) % 7;
      const cell = el("div", "dm-cal-cell" + (col === 0 ? " is-row-start" : "") + (col === 6 ? " is-row-end" : ""));
      const btn = el("button", "dm-cal-day" + (same(date, today) ? " is-today" : ""), String(d));
      btn.type = "button";
      btn.disabled = date < inst.min || date > inst.max;
      btn.setAttribute("aria-label", fmtFull(date));
      btn.tabIndex = -1;
      if (!btn.disabled) {
        btn.addEventListener("click", () => pick(date));
        btn.addEventListener("mouseenter", () => {
          if (inst.start && !inst.end) {
            inst.hover = date;
            paint();
          }
        });
        btn.addEventListener("focus", () => { inst.focus = date; });
      }
      cell.appendChild(btn);
      grid.appendChild(cell);
      inst.cells.push({ cell, btn, date });
    }

    grid.addEventListener("mouseleave", () => {
      if (inst.hover) {
        inst.hover = null;
        paint();
      }
    });
    grid.addEventListener("keydown", onGridKey);

    ui.body.append(week, grid);

    // Make sure exactly one enabled day is reachable with Tab
    let tabCell = inst.cells.find((c) => same(c.date, focusable) && !c.btn.disabled);
    if (!tabCell && !focusInMonth) tabCell = inst.cells.find((c) => !c.btn.disabled);
    if (tabCell) {
      tabCell.btn.tabIndex = 0;
      if (focusDay) tabCell.btn.focus({ preventScroll: true });
    }
    paint();
  }

  // Updates only the classes (no rebuild), so hovering never destroys the button under the mouse
  function paint() {
    const inst = cur;
    if (!inst || !inst.cells) return;
    let lo = null;
    let hi = null;
    if (inst.start && inst.end) {
      lo = inst.start;
      hi = inst.end;
    } else if (inst.start && inst.hover) {
      lo = inst.hover < inst.start ? inst.hover : inst.start;
      hi = inst.hover < inst.start ? inst.start : inst.hover;
    } else if (inst.start) {
      lo = hi = inst.start;
    }
    const ranged = !!lo && !same(lo, hi);

    inst.cells.forEach(({ cell, btn, date }) => {
      const isLo = same(date, lo);
      const isHi = same(date, hi);
      btn.classList.toggle("is-start", isLo);
      btn.classList.toggle("is-end", isHi);
      btn.setAttribute("aria-pressed", isLo || isHi ? "true" : "false");
      cell.classList.toggle("in-range", ranged && date > lo && date < hi);
      cell.classList.toggle("is-start-cell", isLo);
      cell.classList.toggle("is-end-cell", isHi);
      cell.classList.toggle("has-range", ranged);
    });
  }

  function updateFooter() {
    const inst = cur;
    ui.summary.classList.remove("is-ready");
    if (!inst.start) {
      ui.summary.textContent = "Pick a start date";
    } else if (!inst.end) {
      ui.summary.textContent = `${fmtFull(inst.start)} \u2192 pick an end date (or Apply for one day)`;
      ui.summary.classList.add("is-ready");
    } else {
      const days = Math.round((inst.end - inst.start) / 864e5) + 1;
      ui.summary.textContent = `${rangeText(inst.start, inst.end)} \u00b7 ${days} day${days === 1 ? "" : "s"}`;
      ui.summary.classList.add("is-ready");
    }
    ui.applyBtn.disabled = !inst.start;
    ui.clearBtn.textContent = inst.fromIn.value ? "Clear filter" : "Reset";
  }

  function onGridKey(e) {
    const inst = cur;
    const delta = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    if (delta === undefined) return;
    e.preventDefault();
    const from = clamp(inst.focus, inst.min, inst.max);
    const to = clamp(addDays(from, delta), inst.min, inst.max);
    inst.focus = to;
    inst.view = { y: to.getFullYear(), m: to.getMonth() };
    render(true);
  }

  /* ---------- Per-field setup ---------- */
  function setLabel(inst) {
    const a = parse(inst.fromIn.value);
    const b = parse(inst.toIn.value);
    const set = !!(a && b);
    inst.label.textContent = set ? rangeText(a, b) : "All dates";
    inst.field.classList.toggle("is-set", set);
    inst.trigger.setAttribute("aria-label", set ? "Date filter: " + rangeText(a, b) : "Filter by date");
  }

  function attach(field) {
    if (field.dataset.calReady) return;
    const trigger = field.querySelector(".dm-cal-trigger");
    const fromIn = field.querySelector("[data-cal-from]");
    const toIn = field.querySelector("[data-cal-to]");
    if (!trigger || !fromIn || !toIn) return;
    field.dataset.calReady = "1";

    let max = parse(field.dataset.max) || day0(new Date());
    let min = parse(field.dataset.min) || max;
    if (min > max) min = max;

    const inst = {
      field, trigger, fromIn, toIn, min, max,
      label: field.querySelector(".dm-cal-label"),
      form: field.closest("form") || fromIn.form,
      start: null, end: null, hover: null, focus: max,
      view: { y: max.getFullYear(), m: max.getMonth() },
      mode: "days", cells: [],
    };

    trigger.setAttribute("aria-haspopup", "dialog");
    trigger.setAttribute("aria-expanded", "false");
    trigger.addEventListener("click", () => (cur === inst ? close() : open(inst)));

    const clearBtn = field.querySelector(".dm-cal-clear");
    if (clearBtn) {
      clearBtn.addEventListener("click", () => {
        clearApplied(inst);
        submitForm(inst);
      });
    }

    // Empty hidden inputs are not sent, so the URL stays clean when no dates are chosen
    if (inst.form) {
      inst.form.addEventListener("submit", () => {
        fromIn.disabled = !fromIn.value;
        toIn.disabled = !toIn.value;
      });
      window.addEventListener("pageshow", () => { fromIn.disabled = false; toIn.disabled = false; });
    }

    setLabel(inst);
  }

  function init() { document.querySelectorAll("[data-dm-cal]").forEach(attach); }

  window.DMCalendar = { attach, init };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();