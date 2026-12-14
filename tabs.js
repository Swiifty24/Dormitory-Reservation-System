// Shared accessible tabs (room.php detail tabs + profile.php settings tabs).
// Markup contract:
//   <div class="room-tabs" data-tabs [data-default-tab="profile"]
//        [data-hash-alias="settings:profile"]>
//     <div class="room-tablist" role="tablist">
//       <button role="tab" data-tab="overview" aria-controls="panel-overview">…</button>
//     </div>
//     <section role="tabpanel" data-tabpanel="overview" id="panel-overview">…</section>
//   </div>
// Without JS the tab row stays hidden and every panel stacks visibly (CSS).
(function () {
  'use strict';

  function initTabs(tabsRoot) {
    var tablist = tabsRoot.querySelector('[role="tablist"]');
    var tabs = Array.prototype.slice.call(tabsRoot.querySelectorAll('[role="tab"]'));
    var panels = Array.prototype.slice.call(tabsRoot.querySelectorAll('[data-tabpanel]'));
    if (!tablist || !tabs.length || !panels.length) return;

    tabsRoot.classList.add('is-enhanced'); // reveals the tab row; panels hide below

    function panelFor(key) {
      for (var i = 0; i < panels.length; i++) {
        if (panels[i].dataset.tabpanel === key) return panels[i];
      }
      return null;
    }
    function ensureTabVisible(tab) {
      // Keep the active tab in view when the row scrolls horizontally (<900px).
      var listRect = tablist.getBoundingClientRect();
      var tabRect = tab.getBoundingClientRect();
      if (tabRect.left < listRect.left) {
        tablist.scrollLeft -= (listRect.left - tabRect.left);
      } else if (tabRect.right > listRect.right) {
        tablist.scrollLeft += (tabRect.right - listRect.right);
      }
    }
    function selectTab(key, options) {
      options = options || {};
      var tab = null;
      tabs.forEach(function (candidate) {
        var selected = candidate.dataset.tab === key;
        candidate.setAttribute('aria-selected', selected ? 'true' : 'false');
        candidate.tabIndex = selected ? 0 : -1;
        if (selected) tab = candidate;
      });
      panels.forEach(function (panel) {
        panel.hidden = panel.dataset.tabpanel !== key;
      });
      if (!tab) return;
      ensureTabVisible(tab);
      if (key === 'location') {
        window.__roomLocationWanted = true;
        if (typeof window.roomMapShowLocation === 'function') {
          window.roomMapShowLocation();
        }
      }
      if (options.focus) tab.focus();
      if (options.hash !== false) {
        // replaceState: updates the hash without scrolling or history spam.
        try { history.replaceState(null, '', '#' + key); } catch (err) { /* hash is a nicety */ }
      }
    }
    function initialTab() {
      var key = (window.location.hash || '').slice(1);
      if (panelFor(key)) return key;
      // Legacy hash aliases, e.g. data-hash-alias="settings:profile".
      var aliasSpec = tabsRoot.dataset.hashAlias || '';
      var pairs = aliasSpec.split(',');
      for (var i = 0; i < pairs.length; i++) {
        var parts = pairs[i].split(':');
        if (parts.length === 2 && parts[0] === key && panelFor(parts[1])) {
          return parts[1];
        }
      }
      // No (valid) hash: the root's default tab, else the first tab.
      var fallback = tabsRoot.dataset.defaultTab || tabs[0].dataset.tab;
      return panelFor(fallback) ? fallback : tabs[0].dataset.tab;
    }

    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () { selectTab(tab.dataset.tab); });
      tab.addEventListener('keydown', function (event) {
        var next = null;
        if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
        else if (event.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
        else if (event.key === 'Home') next = tabs[0];
        else if (event.key === 'End') next = tabs[tabs.length - 1];
        if (!next) return;
        event.preventDefault();
        selectTab(next.dataset.tab, { focus: true });
      });
    });
    window.addEventListener('hashchange', function () {
      selectTab(initialTab(), { hash: false });
    });

    selectTab(initialTab());
  }

  document.querySelectorAll('[data-tabs], [data-room-tabs]').forEach(initTabs);

  // "Show password" toggles: <button data-pw-toggle="field-id">Show password</button>
  document.querySelectorAll('[data-pw-toggle]').forEach(function (button) {
    var target = document.getElementById(button.dataset.pwToggle);
    if (!target) return;
    button.addEventListener('click', function () {
      var show = target.type === 'password';
      target.type = show ? 'text' : 'password';
      button.textContent = show ? 'Hide password' : 'Show password';
      button.setAttribute('aria-pressed', show ? 'true' : 'false');
      target.focus();
    });
  });
})();
