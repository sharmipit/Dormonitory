/* Dropdown Component */

(() => {
  'use strict';

  const MAX_MENU_HEIGHT = 280;
  const MIN_SPACE_BELOW = 170; // below this, and with more room above, the list flips up
  const instances = new WeakMap();
  let menu = null;
  let list = null;
  let openFor = null;

  function ensureMenu() {
    if (menu) return menu;
    menu = document.createElement('div');
    menu.className = 'ui-sel-menu';
    menu.setAttribute('role', 'listbox');
    menu.hidden = true;

    list = document.createElement('div');
    list.className = 'ui-sel-scroll';
    menu.appendChild(list);

    // Keep focus on the button while the pointer is on the list
    menu.addEventListener('mousedown', (e) => e.preventDefault());
    document.body.appendChild(menu);
    return menu;
  }

  function refresh(select) {
    const inst = instances.get(select);
    if (!inst) return;
    const opt = select.options[select.selectedIndex];
    inst.label.textContent = opt ? opt.textContent.trim() : '';
    inst.btn.classList.toggle('is-placeholder', !!opt && opt.value === '' && select.dataset.placeholder !== undefined);
    inst.btn.disabled = select.disabled;
  }

  function position(btn) {
    const r = btn.getBoundingClientRect();
    menu.style.minWidth = r.width + 'px';
    menu.style.left = r.left + 'px';

    // Measure the list at its full natural height before limiting it
    list.style.maxHeight = 'none';
    list.style.overflowY = 'hidden';
    const natural = menu.offsetHeight;
    const chrome = natural - list.offsetHeight; // menu padding + border

    const spaceBelow = window.innerHeight - r.bottom - 14;
    const spaceAbove = r.top - 14;
    // Prefer opening below; only flip up when there is hardly any room underneath
    const flip = spaceBelow < MIN_SPACE_BELOW && spaceAbove > spaceBelow;
    const space = flip ? spaceAbove : Math.max(120, spaceBelow);

    const height = Math.min(natural, MAX_MENU_HEIGHT, space);
    list.style.maxHeight = Math.max(40, height - chrome) + 'px';
    // Scrollbar only when the options do not fit
    list.style.overflowY = natural > height ? 'auto' : 'hidden';
    menu.style.top = (flip ? r.top - 6 - height : r.bottom + 6) + 'px';

    const w = menu.offsetWidth;
    if (r.left + w > window.innerWidth - 8) menu.style.left = Math.max(8, window.innerWidth - 8 - w) + 'px';
  }

  function close() {
    if (!openFor) return;
    const inst = instances.get(openFor);
    inst.btn.setAttribute('aria-expanded', 'false');
    inst.wrap.classList.remove('is-open');
    menu.hidden = true;
    openFor = null;
  }

  function choose(select, index) {
    const inst = instances.get(select);
    const changed = select.selectedIndex !== index;
    select.selectedIndex = index;
    refresh(select);
    close();
    inst.btn.focus();
    if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function setActive(items, index) {
    items.forEach((n, i) => n.classList.toggle('is-active', i === index));
    if (items[index]) items[index].scrollIntoView({ block: 'nearest' });
  }

  function open(select) {
    const inst = instances.get(select);
    if (!inst || select.disabled) return;
    close();

    ensureMenu();
    list.replaceChildren();
    Array.from(select.options).forEach((opt, i) => {
      const item = document.createElement('div');
      item.className = 'ui-sel-opt';
      item.setAttribute('role', 'option');
      if (opt.disabled) item.classList.add('is-disabled');
      const selected = i === select.selectedIndex;
      if (selected) item.classList.add('is-selected');
      item.setAttribute('aria-selected', selected ? 'true' : 'false');

      const text = document.createElement('span');
      text.textContent = opt.textContent.trim();
      item.appendChild(text);
      if (selected) {
        const check = document.createElement('i');
        check.className = 'bi bi-check2';
        item.appendChild(check);
      }
      item.addEventListener('click', () => { if (!opt.disabled) choose(select, i); });
      list.appendChild(item);
    });

    menu.hidden = false;
    list.scrollTop = 0;
    position(inst.btn);
    inst.btn.setAttribute('aria-expanded', 'true');
    inst.wrap.classList.add('is-open');
    openFor = select;
    const current = list.querySelector('.is-selected');
    if (current) current.scrollIntoView({ block: 'nearest' });
  }

  function enhance(select) {
    if (instances.has(select)) return;

    const wrap = document.createElement('div');
    wrap.className = 'ui-sel' + (select.dataset.ui === 'filter' ? ' ui-sel--filter' : '');

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ui-sel-btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    if (select.getAttribute('aria-label')) btn.setAttribute('aria-label', select.getAttribute('aria-label'));

    const label = document.createElement('span');
    label.className = 'ui-sel-label';
    const icon = document.createElement('span');
    icon.className = 'ui-sel-icon';
    icon.innerHTML = '<i class="bi bi-chevron-down"></i>';
    btn.append(label, icon);

    select.parentNode.insertBefore(wrap, select);
    wrap.append(btn, select);
    select.classList.add('ui-sel-native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    instances.set(select, { wrap, btn, label });

    // Labels and "required" focus requests land on the visible button
    select.addEventListener('focus', () => btn.focus());
    select.addEventListener('change', () => refresh(select));
    if (select.form) select.form.addEventListener('reset', () => setTimeout(() => refresh(select)));

    btn.addEventListener('click', () => (openFor === select ? close() : open(select)));

    btn.addEventListener('keydown', (e) => {
      if (select.disabled) return;
      const k = e.key;
      if (openFor !== select) {
        if (k === 'ArrowDown' || k === 'ArrowUp' || k === 'Enter' || k === ' ') {
          e.preventDefault();
          open(select);
        }
        return;
      }
      if (k === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
      if (k === 'Tab') { close(); return; }

      const items = Array.from(list.children);
      let idx = items.findIndex((n) => n.classList.contains('is-active'));
      if (idx < 0) idx = items.findIndex((n) => n.classList.contains('is-selected'));
      const step = (d) => {
        let j = idx;
        do { j += d; } while (j >= 0 && j < items.length && items[j].classList.contains('is-disabled'));
        if (j >= 0 && j < items.length) idx = j;
        setActive(items, idx);
      };
      if (k === 'ArrowDown') { e.preventDefault(); step(1); }
      else if (k === 'ArrowUp') { e.preventDefault(); step(-1); }
      else if (k === 'Home') { e.preventDefault(); idx = -1; step(1); }
      else if (k === 'End') { e.preventDefault(); idx = items.length; step(-1); }
      else if (k === 'Enter' || k === ' ') {
        e.preventDefault();
        if (idx >= 0 && !items[idx].classList.contains('is-disabled')) choose(select, idx);
      }
    });

    refresh(select);
  }

  function init() {
    document.querySelectorAll('select.ui-select').forEach(enhance);
  }

  document.addEventListener('mousedown', (e) => {
    if (!openFor) return;
    const inst = instances.get(openFor);
    if (menu.contains(e.target) || inst.btn.contains(e.target)) return;
    close();
  });
  window.addEventListener('resize', close);
  window.addEventListener('scroll', (e) => { if (openFor && !menu.contains(e.target)) close(); }, true);

  window.DMSelect = { enhance, refresh, init };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();