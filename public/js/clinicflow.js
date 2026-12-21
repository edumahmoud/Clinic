(() => {
  'use strict';

  // What the server said, said once more where the eye is: the component keeps its
  // notice in the page, and the same words are shown once in a dialog.
  const announced = new WeakMap();

  // What an action did, said in the middle of the screen: a title, the words the
  // server used, and one button to close it. Nothing slides past in a corner.
  function dialog(text, isError) {
    const host = document.getElementById('dialog');

    if (!host || !text) {
      return;
    }

    const title = host.querySelector('#dialog-title');
    const body = host.querySelector('#dialog-text');

    if (title) {
      title.textContent = isError
        ? document.body.dataset.dialogError || ''
        : document.body.dataset.dialogOk || '';
    }

    if (body) {
      body.textContent = text;
    }

    host.hidden = false;
    host.classList.toggle('is-error', Boolean(isError));

    const closer = host.querySelector('[data-dialog-close]');

    if (closer instanceof HTMLElement) {
      closer.focus();
    }
  }

  function closeDialog() {
    const host = document.getElementById('dialog');

    if (host) {
      host.hidden = true;
    }
  }

  document.addEventListener('click', (event) => {
    const target = event.target;

    if (!(target instanceof Element)) {
      return;
    }

    if (target.closest('[data-dialog-close]') || target.id === 'dialog') {
      closeDialog();
    }
  });

  function announce(root) {
    const said = root.querySelector('.notice, .alert');

    if (!said) {
      announced.delete(root);
      return;
    }

    const text = (said.textContent || '').replace(/\s+/g, ' ').trim();

    if (text === '' || announced.get(root) === text) {
      return;
    }

    announced.set(root, text);
    dialog(text, said.classList.contains('alert'));
  }

  function watchCommits() {
    window.Livewire.hook('commit', ({ component, succeed }) => {
      succeed(() => announce(component.el));
    });
  }

  // Livewire boots from a script at the end of the body, which may already have run by
  // the time this file does.
  if (window.Livewire && typeof window.Livewire.hook === 'function') {
    watchCommits();
  } else {
    document.addEventListener('livewire:init', watchCommits);
  }

  // The navigation drawer below 960px.
  function toggleNav() {
    const shell = document.querySelector('.shell');

    if (!shell) {
      return;
    }

    const open = shell.classList.toggle('is-nav-open');
    const button = document.querySelector('[data-nav-toggle]');
    const backdrop = document.querySelector('[data-nav-close]');

    if (button) {
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (backdrop) {
      backdrop.hidden = !open;
    }
  }

  document.addEventListener('click', (event) => {
    if (event.target.closest('[data-nav-toggle]') || event.target.closest('[data-nav-close]')) {
      toggleNav();
    }
  });

  // The folded sidebar. The choice is the browser's to keep, so every page and every
  // reload opens the way the person left it; the head script applies it before paint.
  const NAV_KEY = 'clinicflow-nav';

  function applyCollapsed(collapsed) {
    document.documentElement.setAttribute('data-nav', collapsed ? 'collapsed' : 'expanded');

    const button = document.querySelector('[data-nav-collapse]');

    if (!button) {
      return;
    }

    button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    button.setAttribute('aria-label', collapsed
      ? (button.dataset.labelExpand || '')
      : (button.dataset.labelCollapse || ''));
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-nav-collapse]');

    if (!button) {
      return;
    }

    const collapsed = document.documentElement.getAttribute('data-nav') !== 'collapsed';

    try {
      window.localStorage.setItem(NAV_KEY, collapsed ? 'collapsed' : 'expanded');
    } catch (error) {
      // A browser that refuses storage still folds for this page.
    }

    applyCollapsed(collapsed);
  });

  // A Livewire navigation replaces the body, not the document, so the state holds and
  // only the button's own labels need saying again.
  document.addEventListener('livewire:navigated', () => {
    applyCollapsed(document.documentElement.getAttribute('data-nav') === 'collapsed');
  });

  // «نسخ الرسالة»: the confirmation is copied exactly as the patient will read it, so
  // the desk can paste it anywhere instead of retyping it.
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-copy]');

    if (!button) {
      return;
    }

    const text = button.getAttribute('data-copy') || '';
    const said = button.getAttribute('data-copied') || button.textContent;

    const done = () => {
      button.textContent = said;
      window.setTimeout(() => {
        button.textContent = button.getAttribute('data-label') || button.textContent;
      }, 2000);
    };

    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done).catch(() => {});

      return;
    }

    const field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', 'readonly');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();

    try {
      document.execCommand('copy');
      done();
    } catch (error) {
      // A browser that refuses still has the text in the dialog below.
    }

    document.body.removeChild(field);
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
      return;
    }

    closeDialog();

    const shell = document.querySelector('.shell');

    if (shell && shell.classList.contains('is-nav-open')) {
      toggleNav();
    }
  });
})();
