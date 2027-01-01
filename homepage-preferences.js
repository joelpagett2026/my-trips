(() => {
  const keyPrefix = 'mytrips.homepage.';
  const dashboardGroups = document.querySelectorAll('.quick-links-panel, .main-grid');
  const emptyMessage = document.querySelector('.homepage-empty');
  const switches = document.querySelectorAll('[data-homepage-toggle]');
  const status = document.getElementById('homepage-sections-status');

  function isVisible(section) {
    try {
      const saved = localStorage.getItem(keyPrefix + section);
      if (saved === 'on' || saved === 'off') return saved === 'on';
    } catch {
      // The homepage can still show its defaults when browser storage is blocked.
    }
    return section !== 'christmas';
  }

  function refresh() {
    let hasVisibleSection = false;
    for (const group of dashboardGroups) {
      const links = group.querySelectorAll('a.coming-item[href], a.dash-card[href]');
      for (const link of links) {
        const section = link.getAttribute('href').replace(/^\/|\/$/g, '');
        link.hidden = !isVisible(section);
      }
      group.hidden = !Array.from(links).some(link => !link.hidden);
      hasVisibleSection ||= !group.hidden;
    }
    if (emptyMessage) emptyMessage.hidden = hasVisibleSection;

    for (const toggle of switches) {
      toggle.checked = isVisible(toggle.dataset.homepageToggle);
      toggle.disabled = false;
    }
  }

  for (const toggle of switches) {
    toggle.addEventListener('change', () => {
      const section = toggle.dataset.homepageToggle;
      try {
        localStorage.setItem(keyPrefix + section, toggle.checked ? 'on' : 'off');
        status.hidden = true;
      } catch {
        toggle.checked = isVisible(section);
        status.textContent = 'Your choice could not be saved. Check that this browser allows site storage.';
        status.hidden = false;
      }
    });
  }

  refresh();
  window.addEventListener('pageshow', refresh);
  window.addEventListener('storage', event => {
    if (event.key === null || event.key.startsWith(keyPrefix)) refresh();
  });
})();
