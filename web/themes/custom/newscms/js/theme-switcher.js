(function (Drupal, once) {
  'use strict';

  const STORAGE_KEY = 'newscms_visual_theme';

  function applyTheme(themeKey) {
    const valid = ['default', 'newspaper', 'digital_magazine', 'tech_blog', 'sports_news'];
    const target = valid.includes(themeKey) ? themeKey : 'default';
    document.documentElement.setAttribute('data-newscms-theme', target);
    return target;
  }

  Drupal.behaviors.newscmsThemeSwitcher = {
    attach: function (context) {
      // Live Spanish date in top bar.
      once('newscms-date', '#fecha-actual', context).forEach(function (el) {
        try {
          const formatted = new Intl.DateTimeFormat('es-PE', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
          }).format(new Date());
          el.textContent = formatted.charAt(0).toUpperCase() + formatted.slice(1);
        } catch (e) {
          el.textContent = new Date().toLocaleDateString('es-PE');
        }
      });

      // Theme selector dropdown.
      once('newscms-theme-select', '#newscms-theme-select', context).forEach(function (select) {
        const container = select.closest('.selector-tema-bar');
        const defaultTheme = (container && container.getAttribute('data-default-theme')) || 'default';
        const saved = window.localStorage.getItem(STORAGE_KEY) || defaultTheme;
        const active = applyTheme(saved);
        select.value = active;

        select.addEventListener('change', function () {
          const chosen = applyTheme(select.value);
          window.localStorage.setItem(STORAGE_KEY, chosen);
        });
      });

      // Mobile navigation toggle.
      once('newscms-mobile-menu', '#boton-menu', context).forEach(function (btn) {
        const nav = document.getElementById('menu-principal');
        if (!nav) return;
        btn.addEventListener('click', function () {
          const expanded = btn.getAttribute('aria-expanded') === 'true';
          btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
          nav.classList.toggle('nav-abierta', !expanded);
        });
      });
    },
  };
})(Drupal, once);
