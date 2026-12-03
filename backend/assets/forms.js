/*
 * Backend form handler. Works with any markup:
 *   <form data-ajax method="post" action="..."> ... <p class="form-msg"></p></form>
 * Fires "form:success" on the form after the server accepts it (detail: the submitted FormData).
 * The server validates everything again.
 */
(() => {
  'use strict';
  const RULES = {
    name: v => /^[\p{L}\p{M} .'-]{2,80}$/u.test(v) || 'Please enter your name (letters only).',
    phone: v => (/^\+?[0-9 ()-]+$/.test(v) && /^\d{10,15}$/.test(v.replace(/\D/g, ''))) || 'Please enter a valid phone number.',
    email: v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) || 'Please enter a valid email address.'
  };
  const MARKUP = /<\s*[a-z!/?]|javascript\s*:/i;

  const fields = form => [...form.elements].filter(el => el.name && el.type !== 'hidden' && el.name !== 'website');
  // custom widgets can set data-proxy="selector" to show the error on another element
  const visible = el => (el.dataset.proxy && el.parentElement.querySelector(el.dataset.proxy)) || el;

  function check(el) {
    const v = el.value.trim();
    if (!v) return el.required ? 'This field is required.' : '';
    if (el.tagName !== 'SELECT' && MARKUP.test(v)) return 'HTML or scripts are not allowed.';
    const rule = RULES[el.name];
    const result = rule ? rule(v) : true;
    return result === true ? '' : result;
  }

  function mark(el, message) {
    const target = visible(el);
    target.classList.toggle('invalid', Boolean(message));
    target.setAttribute('aria-invalid', Boolean(message));
    target.title = message || '';
  }

  function say(box, text, type) {
    if (!box) return;
    box.className = 'form-msg ' + type;
    box.textContent = text;
  }

  document.querySelectorAll('form[data-ajax]').forEach(form => {
    const box = form.querySelector('.form-msg');
    let busy = false;
    form.noValidate = true;

    const clear = e => { if (e.target.name) mark(e.target, ''); };
    form.addEventListener('input', clear);
    form.addEventListener('change', clear);

    form.addEventListener('submit', async e => {
      e.preventDefault();
      if (busy) return;
      const checked = fields(form).map(el => [el, check(el)]);
      checked.forEach(([el, message]) => mark(el, message));
      const first = checked.find(([, message]) => message);
      if (first) {
        say(box, first[1], 'error');
        visible(first[0]).focus();
        return;
      }
      busy = true;
      const button = form.querySelector('[type="submit"]');
      if (button) button.disabled = true;
      say(box, 'Sending…', '');
      const data = new FormData(form);
      try {
        const response = await fetch(form.getAttribute('action'), { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const result = await response.json();
        if (result.ok) {
          form.reset();
          say(box, result.message, 'success');
          form.dispatchEvent(new CustomEvent('form:success', { detail: data }));
        } else {
          Object.entries(result.errors || {}).forEach(([name, message]) => {
            if (form.elements[name]) mark(form.elements[name], message);
          });
          say(box, [result.message, ...Object.values(result.errors || {})].join(' '), 'error');
        }
      } catch {
        say(box, 'Could not send. Please check your connection and try again.', 'error');
      } finally {
        busy = false;
        if (button) button.disabled = false;
      }
    });
  });
})();
