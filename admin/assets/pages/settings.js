/* CodeBzh — Admin : paramètres (onglets) */
function switchTab(name) {
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.settings-tab-btn').forEach(b => {
    b.classList.remove('active');
    b.setAttribute('aria-selected','false');
  });
  document.getElementById('panel-' + name).classList.add('active');
  const btn = document.querySelector(`.settings-tab-btn[data-tab="${name}"]`);
  if (btn) { btn.classList.add('active'); btn.setAttribute('aria-selected','true'); }
  history.replaceState(null,'','?tab=' + name);
}
Actions.register({ switchTab });

initMobileSidebar();
initNotificationPanel();
updateConvListBadges();
