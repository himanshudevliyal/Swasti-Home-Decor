(() => {
  'use strict';
  const slugify = s => s.toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 150);

  // back button of the rail (falls back to the dashboard link)
  document.querySelector('[data-back]')?.addEventListener('click', e => {
    if (document.referrer.startsWith(location.origin) && history.length > 1) { e.preventDefault(); history.back(); }
  });

  // light / dark theme, remembered in a cookie
  document.querySelectorAll('[data-theme-set]').forEach(button => button.addEventListener('click', () => {
    const theme = button.dataset.themeSet;
    if (document.documentElement.dataset.theme === theme) return;
    document.documentElement.dataset.theme = theme;
    document.cookie = 'admin_theme=' + theme + '; path=/; max-age=31536000; SameSite=Lax';
    document.querySelectorAll('[data-theme-set]').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
    // the text editor picks its skin when it starts: restart it, keeping what was typed
    if (window.tinymce && window.tinymce.activeEditor) {
      window.tinymce.triggerSave();
      window.tinymce.remove();
      startEditor();
    }
  }));

  // user menu closes on outside click or Escape
  const menu = document.querySelector('.usermenu');
  if (menu) {
    document.addEventListener('click', e => { if (!menu.contains(e.target)) menu.open = false; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') menu.open = false; });
    document.querySelector('.topnav nav a.on')?.scrollIntoView({ block: 'nearest', inline: 'center' });
  }

  // print or save as PDF
  document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

  // themed dropdown in place of the browser's list; the real select stays in the form and keeps the value
  let openList = null;
  function enhanceSelect(select) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = ('dd-field ' + select.className).trim();
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    const caption = (select.getAttribute('aria-label') || select.closest('label')?.firstChild?.textContent || 'Choose').trim();
    const statusList = select.hasAttribute('data-autosubmit') || select.hasAttribute('data-status');
    const show = () => {
      button.textContent = select.selectedOptions[0]?.textContent || '';
      button.setAttribute('aria-label', caption + ': ' + button.textContent);
    };
    select.classList.add('dd-native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.after(button);
    select.addEventListener('change', show);
    show();

    let menu = null;
    const close = focus => {
      if (!menu) return;
      menu.remove();
      menu = null;
      openList = null;
      button.setAttribute('aria-expanded', 'false');
      if (focus) button.focus();
    };
    const pick = option => {
      const changed = select.value !== option.value;
      select.value = option.value;
      close(true);
      if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const open = () => {
      openList?.close();
      menu = document.createElement('div');
      menu.className = 'dd-menu';
      menu.setAttribute('role', 'listbox');
      menu.setAttribute('aria-label', caption);
      [...select.options].forEach(option => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'dd-item';
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', String(option.selected));
        item.disabled = option.disabled;
        if (statusList) {
          const dot = document.createElement('i');
          dot.className = 'tag ' + option.value;
          item.append(dot);
        }
        item.append(option.textContent);
        item.addEventListener('click', () => pick(option));
        menu.append(item);
      });
      document.body.append(menu);
      const r = button.getBoundingClientRect();
      menu.style.minWidth = r.width + 'px';
      const left = Math.max(8, Math.min(r.left, document.documentElement.clientWidth - menu.offsetWidth - 8));
      const below = r.bottom + 6 + menu.offsetHeight <= innerHeight || r.top < menu.offsetHeight + 6;
      menu.style.left = (left + scrollX) + 'px';
      menu.style.top = ((below ? r.bottom + 6 : r.top - menu.offsetHeight - 6) + scrollY) + 'px';
      button.setAttribute('aria-expanded', 'true');
      openList = { close, button, get menu() { return menu; } };
      const current = menu.querySelector('[aria-selected=true]') || menu.firstElementChild;
      current?.focus({ preventScroll: true });
      current?.scrollIntoView({ block: 'nearest' });
      menu.addEventListener('keydown', e => {
        const items = [...menu.querySelectorAll('.dd-item:not(:disabled)')], at = items.indexOf(document.activeElement);
        let next = null;
        if (e.key === 'ArrowDown') next = items[Math.min(items.length - 1, at + 1)];
        else if (e.key === 'ArrowUp') next = items[Math.max(0, at - 1)];
        else if (e.key === 'Home') next = items[0];
        else if (e.key === 'End') next = items[items.length - 1];
        else if (e.key === 'Tab') return close(true);
        else if (e.key.length === 1) next = [...items.slice(at + 1), ...items].find(i => i.textContent.toLowerCase().startsWith(e.key.toLowerCase()));
        else return;
        e.preventDefault();
        next?.focus();
      });
    };
    button.addEventListener('click', () => menu ? close() : open());
    button.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!menu) open(); }
    });
  }
  document.querySelectorAll('select').forEach(enhanceSelect);
  document.addEventListener('mousedown', e => {
    if (openList && !openList.menu.contains(e.target) && e.target !== openList.button) openList.close();
  });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape' || !openList) return;
    e.stopImmediatePropagation(); // close only the list, not the calendar behind it
    openList.close(true);
  });

  // themed calendar in place of the browser's date popup (without JavaScript the normal field still works)
  const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const pad = n => String(n).padStart(2, '0');
  const iso = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  const parse = v => /^\d{4}-\d{2}-\d{2}$/.test(v) ? new Date(+v.slice(0, 4), +v.slice(5, 7) - 1, +v.slice(8)) : null;
  const nice = d => pad(d.getDate()) + ' ' + MONTHS[d.getMonth()].slice(0, 3) + ' ' + d.getFullYear();
  let openPicker = null;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    if (tag === 'button') node.type = 'button';
    return node;
  }

  document.querySelectorAll('input[type=date]').forEach(input => {
    const min = input.min, max = input.max, required = input.required;
    const caption = (input.closest('label')?.firstChild?.textContent || 'Date').trim();
    const trigger = el('button', 'dp-field');
    trigger.setAttribute('aria-haspopup', 'dialog');
    const show = () => {
      const d = parse(input.value);
      trigger.textContent = d ? nice(d) : 'Select date';
      trigger.classList.toggle('empty', !d);
      trigger.setAttribute('aria-label', caption + ': ' + trigger.textContent);
    };
    input.type = 'hidden';
    input.after(trigger);
    show();

    let pop = null, view = null;
    const close = focus => {
      if (!pop) return;
      pop.remove();
      pop = null;
      openPicker = null;
      if (focus) trigger.focus();
    };
    const allowed = value => (!min || value >= min) && (!max || value <= max);
    const choose = value => {
      input.value = value;
      show();
      close(true);
      input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const render = focusDay => {
      const selected = input.value, today = iso(new Date());
      const head = el('div', 'dp-head');
      const prev = el('button', 'dp-arrow', '\u2039'), next = el('button', 'dp-arrow', '\u203a');
      prev.setAttribute('aria-label', 'Previous month');
      next.setAttribute('aria-label', 'Next month');
      const month = el('select'), year = el('select');
      month.setAttribute('aria-label', 'Month');
      year.setAttribute('aria-label', 'Year');
      MONTHS.forEach((name, i) => month.add(new Option(name, i, false, i === view.getMonth())));
      const now = new Date().getFullYear();
      const first = Math.min(min ? +min.slice(0, 4) : now - 6, view.getFullYear());
      const last = Math.max(max ? +max.slice(0, 4) : now + 3, view.getFullYear());
      for (let y = first; y <= last; y++) year.add(new Option(y, y, false, y === view.getFullYear()));
      const move = (y, m) => { view = new Date(y, m, 1); render(); };
      prev.addEventListener('click', () => move(view.getFullYear(), view.getMonth() - 1));
      next.addEventListener('click', () => move(view.getFullYear(), view.getMonth() + 1));
      month.addEventListener('change', () => move(view.getFullYear(), +month.value));
      year.addEventListener('change', () => move(+year.value, view.getMonth()));
      head.append(prev, month, year, next);

      const grid = el('div', 'dp-grid');
      ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].forEach(d => grid.append(el('span', 'dp-dow', d)));
      const start = (new Date(view.getFullYear(), view.getMonth(), 1).getDay() + 6) % 7;
      for (let i = 0; i < start; i++) grid.append(el('span'));
      const days = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
      for (let n = 1; n <= days; n++) {
        const value = iso(new Date(view.getFullYear(), view.getMonth(), n));
        const day = el('button', 'dp-day', n);
        day.dataset.date = value;
        day.disabled = !allowed(value);
        if (value === today) day.classList.add('today');
        if (value === selected) { day.classList.add('on'); day.setAttribute('aria-pressed', 'true'); }
        day.addEventListener('click', () => choose(value));
        grid.append(day);
      }

      const foot = el('div', 'dp-foot');
      const clear = el('button', 'dp-link', 'Clear'), todayButton = el('button', 'dp-link', 'Today');
      clear.hidden = required;
      todayButton.disabled = !allowed(today);
      clear.addEventListener('click', () => choose(''));
      todayButton.addEventListener('click', () => choose(today));
      foot.append(clear, todayButton);
      openList?.close();
      pop.replaceChildren(head, grid, foot);
      head.querySelectorAll('select').forEach(enhanceSelect);
      if (focusDay) pop.querySelector('[data-date="' + focusDay + '"]')?.focus();
    };
    const place = () => {
      const r = trigger.getBoundingClientRect();
      const left = Math.max(8, Math.min(r.left, document.documentElement.clientWidth - pop.offsetWidth - 8));
      const below = r.bottom + 8 + pop.offsetHeight <= innerHeight || r.top < pop.offsetHeight + 8;
      pop.style.left = (left + scrollX) + 'px';
      pop.style.top = ((below ? r.bottom + 8 : r.top - pop.offsetHeight - 8) + scrollY) + 'px';
    };
    trigger.addEventListener('click', () => {
      if (pop) return close();
      openPicker?.close();
      pop = el('div', 'dp');
      pop.setAttribute('role', 'dialog');
      pop.setAttribute('aria-label', 'Choose date');
      const start = parse(input.value) || parse(max && iso(new Date()) > max ? max : iso(new Date()));
      view = new Date(start.getFullYear(), start.getMonth(), 1);
      document.body.append(pop);
      render();
      place();
      openPicker = { close, trigger, get pop() { return pop; } };
      (pop.querySelector('.dp-day.on') || pop.querySelector('.dp-day.today') || pop.querySelector('.dp-day:not(:disabled)'))?.focus({ preventScroll: true });
      // arrow keys move between days
      pop.addEventListener('keydown', e => {
        const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
        if (!step || !e.target.dataset.date) return;
        e.preventDefault();
        const d = parse(e.target.dataset.date);
        d.setDate(d.getDate() + step);
        if (!allowed(iso(d))) return;
        view = new Date(d.getFullYear(), d.getMonth(), 1);
        render(iso(d));
      });
    });
  });
  document.addEventListener('mousedown', e => {
    if (openPicker && !e.target.closest('.dd-menu') && !openPicker.pop.contains(e.target) && !e.target.closest('label')?.contains(openPicker.trigger) && e.target !== openPicker.trigger) openPicker.close();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') openPicker?.close(true); });

  // confirm destructive actions
  document.addEventListener('submit', e => {
    const message = e.target.dataset.confirm;
    if (message && !window.confirm(message)) e.preventDefault();
  });

  // status dropdown in the list saves as soon as it changes
  document.addEventListener('change', e => {
    if (e.target.matches('[data-autosubmit]')) e.target.form.requestSubmit();
  });

  // the cancel reason is only relevant for cancelled leads
  const status = document.querySelector('[data-status]'), reason = document.querySelector('[data-reason]');
  if (status && reason) {
    const toggle = () => { reason.hidden = status.value !== 'cancelled'; };
    status.addEventListener('change', toggle);
    toggle();
  }

  // preview of the chosen pictures
  document.addEventListener('change', e => {
    if (!e.target.matches('input[type=file]')) return;
    let box = e.target.parentElement.querySelector('.file-preview');
    if (!box) {
      box = document.createElement('span');
      box.className = 'file-preview';
      e.target.after(box);
    }
    box.replaceChildren(...[...e.target.files].slice(0, 10).map(file => {
      const figure = document.createElement('span'), img = document.createElement('img'), name = document.createElement('small');
      img.src = URL.createObjectURL(file);
      img.alt = '';
      img.addEventListener('load', () => URL.revokeObjectURL(img.src));
      name.textContent = `${file.name} (${Math.max(1, Math.round(file.size / 1024))} KB)${file.size > 5 * 1024 * 1024 ? ' - too large, max 5 MB' : ''}`;
      figure.append(img, name);
      return figure;
    }));
  });

  // add / remove FAQ and specification rows
  document.addEventListener('click', e => {
    if (e.target.matches('[data-add]')) {
      const box = e.target.closest('fieldset');
      box.querySelector('[data-rows]').appendChild(box.querySelector('template').content.cloneNode(true));
    }
    if (e.target.matches('[data-remove]')) e.target.closest('.rep-row, .schema-box').remove();
  });

  // suggest a slug while typing the title of a new item
  const title = document.querySelector('[data-title]'), slug = document.querySelector('[data-slug]');
  if (title && slug) {
    let manual = slug.value !== '';
    slug.addEventListener('input', () => { manual = slug.value !== ''; });
    title.addEventListener('input', () => { if (!manual) slug.placeholder = slugify(title.value); });
  }

  // rich text editor (self-hosted); the server cleans the HTML again
  function startEditor() {
    const dark = document.documentElement.dataset.theme === 'dark';
    window.tinymce.init({
      skin: dark ? 'oxide-dark' : 'oxide',
      content_css: dark ? 'dark' : 'default',
      selector: '[data-editor]',
      license_key: 'gpl',
      height: 460,
      menubar: false,
      branding: false,
      promotion: false,
      plugins: 'lists link table autolink wordcount',
      toolbar: 'undo redo | blocks | bold italic underline strikethrough | bullist numlist blockquote | link table hr | removeformat',
      block_formats: 'Paragraph=p; Heading 2=h2; Heading 3=h3; Heading 4=h4'
    });
  }
  if (window.tinymce && document.querySelector('[data-editor]')) startEditor();
})();
