(function () {
  'use strict';

  function mount() {
    const source = document.getElementById('pme-company-selector');
    if (!source) return;

    const profile = document.querySelector('#menu .sidebar-user-profile');
    const card = profile ? document.createElement('div') : source;
    if (profile) {
      card.id = source.id;
      card.className = source.className;
      card.dataset.current = source.dataset.current;
      while (source.firstChild) card.appendChild(source.firstChild);
      source.replaceWith();
      profile.prepend(card);
      const native = profile.querySelector('.profile');
      if (native) {
        const style = getComputedStyle(native);
        const toggle = card.querySelector('.pme-company-toggle');
        ['backgroundColor','color','borderColor','borderStyle','borderWidth','borderRadius','boxShadow',
          'paddingTop','paddingRight','paddingBottom','paddingLeft'].forEach(key => {
          toggle.style[key] = style[key];
        });
      }
    }

    const dialog = card.querySelector('#pme-company-dialog');
    if (!dialog) return;
    document.body.appendChild(dialog);
    const modal = window.jQuery(dialog);
    const form = dialog.querySelector('[data-pme-switch-form]');
    const input = dialog.querySelector('#pme-company-query');
    const results = dialog.querySelector('[data-pme-company-results]');
    const status = dialog.querySelector('[data-pme-company-status]');
    const more = dialog.querySelector('[data-pme-company-more]');
    const rowTemplate = dialog.querySelector('[data-pme-company-row]');
    const searchButton = card.querySelector('[data-pme-company-search]');
    const keyHint = searchButton.querySelector('kbd');
    const toggle = card.querySelector('.pme-company-toggle');
    let activeRequest, timer, page = 1, submitting = false;
    let shortcutKey = dialog.dataset.shortcutKey;
    let shortcutModifier = dialog.dataset.shortcutModifier;

    function addRow(company) {
      const row = rowTemplate.content.firstElementChild.cloneNode(true);
      const current = company.id === card.dataset.current;
      row.value = company.id;
      row.querySelector('strong').textContent = company.name;
      const detail = row.querySelector('small');
      detail.textContent = [company.slug, company.cnpj].filter(Boolean).join(' · ');
      detail.hidden = !detail.textContent;
      if (current) {
        row.disabled = true;
        row.setAttribute('aria-current', 'true');
        row.querySelector('.label').hidden = false;
        row.lastElementChild.remove();
      }
      results.appendChild(row);
    }

    async function load(nextPage) {
      if (activeRequest) activeRequest.abort();
      const controller = new AbortController();
      activeRequest = controller;
      const url = new URL(dialog.dataset.searchUrl, location.href);
      url.searchParams.set('search', input.value.trim());
      url.searchParams.set('page', nextPage);
      status.textContent = 'Buscando empresas…';
      more.hidden = true;
      try {
        const response = await fetch(url, {
          credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
          headers: {Accept:'application/json', 'X-Requested-With':'XMLHttpRequest'}
        });
        const payload = await response.json();
        if (controller.signal.aborted) return;
        if (!response.ok || !payload.ok || !Array.isArray(payload.data?.rows)) {
          throw new Error(payload.message || 'Não foi possível buscar as empresas.');
        }
        const data = payload.data;
        const focused = results.contains(document.activeElement) ? document.activeElement.value : null;
        if (nextPage === 1) results.replaceChildren();
        data.rows.forEach(addRow);
        if (focused) {
          const button = Array.from(results.children).find(row => row.value === focused);
          (button || input).focus();
        }
        page = data.page;
        status.textContent = results.children.length ? '' : 'Nenhuma empresa encontrada.';
        more.hidden = !data.more;
      } catch (error) {
        if (controller.signal.aborted) return;
        status.textContent = 'Não foi possível buscar as empresas. Tente novamente.';
        more.textContent = 'Tentar novamente';
        more.hidden = false;
        more.dataset.retry = nextPage;
      }
    }

    function reset() {
      clearTimeout(timer);
      if (activeRequest) activeRequest.abort();
      results.replaceChildren();
      more.hidden = true;
      more.textContent = 'Carregar mais';
      delete more.dataset.retry;
    }

    function showShortcut() {
      keyHint.hidden = !shortcutKey;
      if (shortcutKey) {
        const labels = {ctrl:'Control', alt:'Alt', shift:'Shift'};
        const keys = shortcutModifier.split('_').filter(part => labels[part]).map(part => labels[part]);
        const combination = [...keys, shortcutKey].join('+');
        keyHint.textContent = combination.replace('Control', 'Ctrl');
        searchButton.setAttribute('aria-keyshortcuts', combination);
      } else {
        searchButton.removeAttribute('aria-keyshortcuts');
      }
    }

    searchButton.addEventListener('click', () => modal.modal('show'));
    showShortcut();
    document.addEventListener('pme:shortcut-changed', event => {
      const settings = event.detail;
      if (!settings) return;
      shortcutKey = settings.shortcut_enabled ? settings.shortcut_key : '';
      shortcutModifier = settings.shortcut_modifier;
      showShortcut();
    });
    document.addEventListener('keydown', event => {
      if (!shortcutKey || submitting || event.defaultPrevented || event.repeat || event.isComposing || event.metaKey) return;
      const modifiers = shortcutModifier.split('_');
      if (event.ctrlKey !== modifiers.includes('ctrl') || event.altKey !== modifiers.includes('alt')
          || event.shiftKey !== modifiers.includes('shift') || event.getModifierState('AltGraph')) return;
      const key = /^[a-z]$/i.test(event.key) ? event.key.toUpperCase() : (event.code || event.key).replace(/^Key/, '');
      if (key !== shortcutKey || document.querySelector('.modal.in, .modal.show')) return;
      const target = event.target;
      if (target instanceof HTMLElement && (target.isContentEditable || target.closest('input,textarea,select,[contenteditable]'))) return;
      event.preventDefault();
      searchButton.click();
    });
    modal.on('shown.bs.modal', () => input.focus());
    modal.on('show.bs.modal', () => {
      form.reset();
      reset();
      card.querySelectorAll('[data-pme-recent] button').forEach(button => {
        addRow({id:button.value, name:button.querySelector('span').textContent});
      });
      load(1);
    });
    modal.on('hidden.bs.modal', () => {
      reset();
      toggle.focus();
    });
    input.addEventListener('input', () => {
      reset();
      status.textContent = 'Buscando empresas…';
      timer = setTimeout(() => load(1), 150);
    });
    input.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        reset();
        load(1);
      }
    });
    more.addEventListener('click', () => {
      const nextPage = Number(more.dataset.retry || page + 1);
      more.textContent = 'Carregar mais';
      delete more.dataset.retry;
      load(nextPage);
    });

    document.addEventListener('pme:selector-changed', event => {
      if (!Array.isArray(event.detail)) return;
      const template = card.querySelector('[data-pme-recent-template]');
      const csrf = form.querySelector('[data-pme-csrf]').value;
      card.querySelectorAll('[data-pme-recent]').forEach(row => row.remove());
      event.detail.slice(0, 3).forEach(company => {
        const row = template.content.cloneNode(true);
        const button = row.querySelector('button');
        button.value = company.id;
        button.querySelector('span').textContent = company.name;
        row.querySelector('input').value = csrf;
        template.before(row);
      });
      card.querySelector('[data-pme-recent-title]').hidden = event.detail.length === 0;
    });

    function submit(event) {
      const button = event.submitter;
      if (submitting || !button || button.name !== 'company_id' || !button.value || button.disabled) {
        event.preventDefault();
        return;
      }
      submitting = true;
      clearTimeout(timer);
      if (activeRequest) activeRequest.abort();
      card.setAttribute('aria-busy', 'true');
      toggle.disabled = true;
      if (event.target === form) {
        form.setAttribute('aria-busy', 'true');
        status.textContent = 'Abrindo ' + button.querySelector('strong').textContent + '…';
        more.hidden = true;
      } else {
        button.querySelector('span').textContent = 'Abrindo empresa…';
      }
    }
    card.addEventListener('submit', submit);
    form.addEventListener('submit', submit);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount);
  else mount();
  window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
})();
