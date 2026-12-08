/* Input rules shared by every page. Mirrors config/format.php (the server re-checks everything anyway).
   Add data-rule="..." to an input and this script does the rest:
     name    letters, spaces, ' . -  |  max 50 characters, 4 words  |  Title Case when you leave the field
     phone   digits only, 11 digits  (+63 numbers are converted to 09...)
     email   no spaces, lower case, max 100 characters
     room    letters, numbers, spaces, hyphen  |  upper case, max 20 characters, 3 words
     search  no control characters, single spaces, max 100 characters
   Also exposes window.DMRules.nameError(value, label) for pages that validate by hand. */
(() => {
  "use strict";

  const NAME_MAX = 50, NAME_WORDS = 4, NAME_MIN = 2;
  const EMAIL_MAX = 100;
  const ROOM_MAX = 20, ROOM_WORDS = 3;
  const SEARCH_MAX = 100;

  // Same shape as NAME_REGEX in config/format.php
  const NAME_RE = /^[\p{L}\p{M}]+(?:[.'\-][\p{L}\p{M}]+)*\.?(?: [\p{L}\p{M}]+(?:[.'\-][\p{L}\p{M}]+)*\.?)*$/u;

  /* ---------- Names ---------- */
  function titleCase(s) {
    return s.split(" ").map((word) =>
      word.split(/([.'\-])/).map((p) => {
        if (!/^[\p{L}\p{M}]+$/u.test(p)) return p;
        // Only fix ALL-lower / ALL-upper words; leave McDonald, DeLeon, etc. alone
        if (p === p.toUpperCase() || p === p.toLowerCase()) return p.charAt(0).toUpperCase() + p.slice(1).toLowerCase();
        return p;
      }).join("")
    ).join(" ");
  }

  // live = true while typing (keeps one trailing space so the user can start the next word)
  function cleanName(raw, live) {
    let s = String(raw)
      .replace(/[\u2018\u2019`]/g, "'")
      .replace(/[^\p{L}\p{M}\s.'\-]/gu, "")      // digits and all other symbols
      .replace(/\s+/g, " ")
      .replace(/(^| )[.'\-]+/g, "$1")             // a symbol can never start a word
      .replace(/([.'\-])[.'\-]+/g, "$1");         // no repeated symbols
    if (!live) s = s.trim();
    if (s.charAt(0) === " ") s = s.slice(1);
    const words = s.split(" ");
    if (words.length > NAME_WORDS) s = words.slice(0, NAME_WORDS).join(" ");
    return s.slice(0, NAME_MAX);
  }

  function formatName(raw) {
    let s = cleanName(raw, false).replace(/[\-']+(?= |$)/g, ""); // no dangling - or '
    return titleCase(s);
  }

  // Returns "" when valid, otherwise a message (same wording as the server)
  function nameError(value, label) {
    label = label || "Name";
    const v = formatName(value);
    if (!v) return label + " is required.";
    if (v.length < NAME_MIN) return label + " must be at least " + NAME_MIN + " characters.";
    if (v.length > NAME_MAX) return label + " must be " + NAME_MAX + " characters or fewer.";
    if (v.split(" ").length > NAME_WORDS) return label + " can have at most " + NAME_WORDS + " words.";
    if (!NAME_RE.test(v)) return label + " can only contain letters, spaces, apostrophes, periods and hyphens (no numbers or repeated symbols).";
    return "";
  }

  /* ---------- Other fields ---------- */
  function cleanPhone(raw) {
    let d = String(raw).replace(/\D+/g, "");
    if (d.length === 12 && d.startsWith("63")) d = "0" + d.slice(2);
    return d.slice(0, 11);
  }

  function cleanRoom(raw, live) {
    let s = String(raw).toUpperCase().replace(/[^A-Z0-9 \-]/g, "").replace(/\s+/g, " ").replace(/(^| )-+/g, "$1").replace(/-{2,}/g, "-");
    if (!live) s = s.trim().replace(/-+$/g, "");
    if (s.charAt(0) === " ") s = s.slice(1);
    const words = s.split(" ");
    if (words.length > ROOM_WORDS) s = words.slice(0, ROOM_WORDS).join(" ");
    return s.slice(0, ROOM_MAX);
  }

  function cleanSearch(raw, live) {
    let s = String(raw).replace(/[\u0000-\u001f\u007f]/g, "").replace(/\s+/g, " ");
    if (!live) s = s.trim();
    return s.slice(0, SEARCH_MAX);
  }

  /* ---------- Wiring ---------- */
  const RULES = {
    name:   { max: NAME_MAX,   live: (v) => cleanName(v, true),   done: formatName },
    phone:  { max: 11,         live: cleanPhone,                  done: cleanPhone },
    email:  { max: EMAIL_MAX,  live: (v) => v.replace(/\s+/g, ""), done: (v) => v.replace(/\s+/g, "").toLowerCase() },
    room:   { max: ROOM_MAX,   live: (v) => cleanRoom(v, true),   done: (v) => cleanRoom(v, false) },
    search: { max: SEARCH_MAX, live: (v) => cleanSearch(v, true), done: (v) => cleanSearch(v, false) },
  };

  const seenForms = new WeakSet();

  function bind(el) {
    const rule = RULES[el.dataset.rule];
    if (!rule || el.dataset.ruleBound) return;
    el.dataset.ruleBound = "1";
    el.maxLength = rule.max;
    if (el.dataset.rule === "name") { el.autocapitalize = "words"; el.spellcheck = false; }

    el.addEventListener("input", () => {
      const before = el.value;
      const after = rule.live(before);
      if (after === before) return;
      const pos = el.selectionStart;
      el.value = after;
      try { el.setSelectionRange(Math.min(pos ?? after.length, after.length), Math.min(pos ?? after.length, after.length)); } catch (e) { /* some input types have no cursor */ }
    });

    el.addEventListener("blur", () => {
      const after = rule.done(el.value);
      if (after !== el.value) {
        el.value = after;
        el.dispatchEvent(new Event("input", { bubbles: true }));
      }
    });

    // Enter-to-submit never blurs the field, so tidy everything once more right before the form leaves
    const form = el.form;
    if (form && !seenForms.has(form)) {
      seenForms.add(form);
      form.addEventListener("submit", () => {
        form.querySelectorAll("[data-rule]").forEach((f) => {
          const r = RULES[f.dataset.rule];
          if (r) f.value = r.done(f.value);
        });
      }, true);
    }
  }

  function init() { document.querySelectorAll("[data-rule]").forEach(bind); }

  window.DMRules = { cleanName, formatName, nameError, cleanPhone, cleanRoom, cleanSearch, init };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();