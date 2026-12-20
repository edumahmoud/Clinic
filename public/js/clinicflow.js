(() => {
  'use strict';

  const RELEASE_AFTER = 15000;

  function lock(button) {
    if (!button || button.dataset.busy === '1') {
      return;
    }

    button.dataset.busy = '1';
    button.setAttribute('aria-busy', 'true');
    button.dataset.releaseTimer = String(window.setTimeout(() => {
      // A press that never comes back must not spin for ever in silence: the button
      // comes back and the screen says the wait was longer than it should be.
      if (button.dataset.busy === '1') {
        dialog(document.body.dataset.slowMessage || '', true);
      }

      unlock(button);
    }, RELEASE_AFTER));

    // Only a form's submit button is disabled, and only on the next tick so the press
    // that locked it still lands. A wire:click button must stay enabled: a disabled
    // button swallows its own click, so Livewire would never hear the press and the
    // button would sit busy until the timer gave up.
    if (button.type === 'submit') {
      window.setTimeout(() => {
        if (button.dataset.busy === '1') {
          button.disabled = true;
        }
      }, 0);
    }
  }

  function unlock(button) {
    if (!button) {
      return;
    }

    window.clearTimeout(Number(button.dataset.releaseTimer || 0));
    delete button.dataset.releaseTimer;
    delete button.dataset.busy;
    delete button.dataset.sent;
    button.removeAttribute('aria-busy');
    button.disabled = false;
  }

  function unlockAll(scope) {
    (scope || document).querySelectorAll('[data-busy]').forEach(unlock);
  }

  // A thumb on a slow connection presses before the screen answers. The first press
  // locks the button; every press after it is dropped here, and the server drops it
  // again if it ever arrives.
  // Every button that talks to the server locks the same way: a form's submit, a
  // wire:click action, a wire:submit. One pattern on every screen, so a press never
  // looks ignored while the request is in the air.
  const GUARDED = '[data-guard], button[wire\\:click], button[wire\\:submit]';

  document.addEventListener('pointerdown', (event) => {
    const button = event.target.closest(GUARDED);

    if (!button || button.disabled) {
      return;
    }

    if (button.dataset.busy === '1') {
      event.preventDefault();
      event.stopImmediatePropagation();
      return;
    }

    lock(button);
  }, true);

  document.addEventListener('click', (event) => {
    const button = event.target.closest(GUARDED);

    // A second press while the first is still in the air is dropped here, whether the
    // button was disabled or only marked busy.
    if (button && button.dataset.busy === '1' && button.dataset.sent === '1') {
      event.preventDefault();
      event.stopImmediatePropagation();

      return;
    }

    if (button) {
      button.dataset.sent = '1';
    }
  }, true);

  // Every press ends when the component answers: the button comes back whether the
  // work succeeded, was refused, or was itself the repeat.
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
    window.Livewire.hook('commit', ({ component, succeed, fail }) => {
      succeed(() => {
        unlockAll(component.el);
        announce(component.el);
      });
      fail(() => unlockAll(component.el));
    });
  }

  // Livewire boots from a script at the end of the body, which may already have run by
  // the time this file does.
  if (window.Livewire && typeof window.Livewire.hook === 'function') {
    watchCommits();
  } else {
    document.addEventListener('livewire:init', watchCommits);
  }

  // A form that is not Livewire (sign out, language) still ends.
  document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || form.closest('[wire\\:id]')) {
      return;
    }

    const button = form.querySelector(GUARDED);

    if (button) {
      lock(button);
    }
  }, true);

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
      event.preventDefault();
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

    event.preventDefault();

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
