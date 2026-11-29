function toggleMenu() {
  const menu = document.querySelector('.left-pane');
  const open = !menu.classList.contains('show');
  menu.classList.toggle('show', open);
  document.querySelector('.menu-overlay')?.classList.toggle('show', open);
  document.querySelector('.menu-toggle-btn')?.setAttribute('aria-expanded', String(open));
  if (open) menu.querySelector('a')?.focus();
}
function closeMenu() {
  document.querySelector('.left-pane')?.classList.remove('show');
  document.querySelector('.menu-overlay')?.classList.remove('show');
  document.querySelector('.menu-toggle-btn')?.setAttribute('aria-expanded', 'false');
}
document.addEventListener('DOMContentLoaded', () => {
  const header = document.querySelector('.header');
  if (header && !header.querySelector('.menu-toggle-btn')) {
    const button = document.createElement('button');
    button.className = 'menu-toggle-btn';
    button.type = 'button';
    button.textContent = '☰';
    button.setAttribute('aria-label', 'メニューを開閉');
    button.setAttribute('aria-controls', 'app-navigation');
    button.setAttribute('aria-expanded', 'false');
    button.addEventListener('click', toggleMenu);
    header.prepend(button);
  }
  document.querySelectorAll('.modern-card > table').forEach(table => {
    const wrap = document.createElement('div');
    wrap.className = 'table-scroll';
    wrap.tabIndex = 0;
    wrap.setAttribute('role', 'region');
    wrap.setAttribute('aria-label', '一覧表（横にスクロールできます）');
    table.before(wrap);
    wrap.append(table);
    if (table.querySelector('.day-cell, .log-cell')) table.classList.add('calendar-table');
  });
  document.querySelectorAll('.day-cell, .log-cell, .report-item[onclick]').forEach(cell => {
    cell.tabIndex = 0;
    cell.setAttribute('role', 'button');
    if (!cell.hasAttribute('aria-label')) cell.setAttribute('aria-label', cell.textContent.trim() || 'この日の作業日報を開く');
    cell.addEventListener('keydown', event => {
      if (event.target === cell && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault(); event.stopPropagation(); cell.click();
      }
    });
  });
});
document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && document.querySelector('.left-pane.show')) {
    closeMenu(); document.querySelector('.menu-toggle-btn')?.focus();
  }
});
window.addEventListener('resize', () => { if (innerWidth > 768) closeMenu(); });
