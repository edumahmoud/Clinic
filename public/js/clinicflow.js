(() => {
  'use strict';

  const RELEASE_AFTER = 15000;

  function lock(button) {
    if (!button || button.dataset.busy === '1') {
      return;
    }

    button.dataset.busy = '1';
    button.setAttribute('aria-busy', 'true');
    button.dataset.releaseTimer = String(window.setTimeout(() => unlock(button), RELEASE_AFTER));

    // The press that locked the button must still reach Livewire, so the attribute
    // that stops the browser from sending it again goes on a tick later.
    window.setTimeout(() => {
      if (button.dataset.busy === '1') {
        button.disabled = true;
      }
    }, 0);
  }

  function unlock(button) {
    if (!button) {
      return;
    }

    window.clearTimeout(Number(button.dataset.releaseTimer || 0));
    delete button.dataset.releaseTimer;
    delete button.dataset.busy;
    button.removeAttribute('aria-busy');
    button.disabled = false;
  }

  function unlockAll(scope) {
    (scope || document).querySelectorAll('[data-guard][data-busy]').forEach(unlock);
  }

  // A thumb on a slow connection presses before the screen answers. The first press
  // locks the button; every press after it is dropped here, and the server drops it
  // again if it ever arrives.
  document.addEventListener('pointerdown', (event) => {
    const button = event.target.closest('[data-guard]');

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
    const button = event.target.closest('[data-guard]');

    if (button && button.dataset.busy === '1' && button.disabled) {
      event.preventDefault();
      event.stopImmediatePropagation();
    }
  }, true);

  // Every press ends when the component answers: the button comes back whether the
  // work succeeded, was refused, or was itself the repeat.
  function watchCommits() {
    window.Livewire.hook('commit', ({ component, succeed, fail }) => {
      const done = () => unlockAll(component.el);
      succeed(done);
      fail(done);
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

    const button = form.querySelector('[data-guard]');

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

    const shell = document.querySelector('.shell');

    if (shell && shell.classList.contains('is-nav-open')) {
      toggleNav();
    }
  });
})();
