document.addEventListener('DOMContentLoaded', () => {
  const method = document.querySelector('select[name="delivery_method"]');
  const postal = document.querySelector('[data-postal-fields]');
  if (!method || !postal) return;

  const sync = () => {
    const required = method.value === 'direct_mail';
    postal.hidden = !required;
    postal.querySelectorAll('[data-postal-required]').forEach((field) => {
      field.required = required;
      field.disabled = !required;
    });
  };

  method.addEventListener('change', sync);
  sync();
});
