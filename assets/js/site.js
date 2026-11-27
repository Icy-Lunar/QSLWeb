document.addEventListener('DOMContentLoaded', () => {
  const themeSelect = document.getElementById('theme-preference');
  if (themeSelect && window.qslTheme) {
    const themeStatus = document.getElementById('theme-status');
    const labels = {
      system: '跟随系统 / System',
      light: '浅色 / Light',
      dark: '深色 / Dark'
    };
    themeSelect.value = window.qslTheme.getPreference();
    themeSelect.addEventListener('change', () => {
      window.qslTheme.setPreference(themeSelect.value);
      if (themeStatus) themeStatus.textContent = `主题已切换为 ${labels[themeSelect.value] || labels.system}`;
    });
  }

  document.getElementById('print-label')?.addEventListener('click', () => window.print());

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

  document.querySelectorAll('[data-copy-target]').forEach((button) => {
    button.addEventListener('click', async () => {
      const target = document.getElementById(button.dataset.copyTarget);
      if (!target) return;
      const original = button.dataset.copyLabel || button.textContent.trim();
      try {
        await navigator.clipboard.writeText(target.innerText.trim());
        button.textContent = '✓ 已复制 / Copied';
        setTimeout(() => { button.textContent = original; }, 1800);
      } catch (_) {
        const range = document.createRange();
        range.selectNodeContents(target);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        button.textContent = '已选中，请复制 / Selected — copy now';
      }
    });
  });
});

