/* CodeBzh — Admin : comptes utilisateurs (menu mobile) */
document.getElementById('btn-menu')?.addEventListener('click', () => {
  document.getElementById('admin-sidebar')?.classList.toggle('open');
  document.getElementById('sidebar-overlay')?.classList.toggle('open');
});
