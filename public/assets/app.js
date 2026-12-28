'use strict';

// ============================================================================
// Workspace Entry Point & Global Event Listeners
// ============================================================================

function render() {
  nav();
  ({ dashboard, form, reports, activities, wages, workers }[screen])();
}

function syncMenu() {
  const mobile = window.matchMedia('(max-width:730px)').matches;
  const expanded = mobile
    ? document.body.classList.contains('menu-open')
    : !document.body.classList.contains('sidebar-collapsed');
  $('#menu').setAttribute('aria-expanded', String(expanded));
  $('#menu').setAttribute('aria-label', expanded ? 'Collapse sidebar' : 'Expand sidebar');
}

$('#menu').onclick = () => {
  if (window.matchMedia('(max-width:730px)').matches) document.body.classList.toggle('menu-open');
  else document.body.classList.toggle('sidebar-collapsed');
  syncMenu();
};

$('#sidebarBackdrop').onclick = () => {
  document.body.classList.remove('menu-open');
  syncMenu();
};

window.addEventListener('resize', () => {
  if (!window.matchMedia('(max-width:730px)').matches) document.body.classList.remove('menu-open');
  syncMenu();
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    document.body.classList.remove('menu-open');
    syncMenu();
    $('#profileMenu').open = false;
  }
});

document.addEventListener('click', (e) => {
  if (!$('#profileMenu').contains(e.target)) $('#profileMenu').open = false;
});

syncMenu();
render();
