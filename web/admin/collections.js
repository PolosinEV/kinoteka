// Массовый выбор карточек коллекции
(() => {
  const $ = s => document.querySelector(s);
  const rows = [...document.querySelectorAll('.pick__item')].map(el => ({ el, box: el.querySelector('input'), s: el.dataset.s.replace(/ё/g, 'е') }));
  const visible = () => rows.filter(r => !r.el.hidden);
  function filter() {
    const words = $('#cq').value.toLowerCase().replace(/ё/g, 'е').split(/\s+/).filter(Boolean);
    const only = $('#conly').checked;
    rows.forEach(r => { r.el.hidden = (only && !r.box.checked) || !words.every(w => r.s.includes(w)); });
    count();
  }
  function count() { $('#ccount').textContent = t('Выбрано: %s, показано: %s', rows.filter(r => r.box.checked).length, visible().length); }
  $('#cq').addEventListener('input', filter);
  $('#cq').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
  $('#conly').addEventListener('change', filter);
  $('#call').addEventListener('click', () => { visible().forEach(r => r.box.checked = true); count(); });
  $('#cnone').addEventListener('click', () => { visible().forEach(r => r.box.checked = false); count(); });
  $('#pick').addEventListener('change', count);
  // один список вместо сотен полей: у PHP есть предел числа полей формы
  $('#cform').addEventListener('submit', e => { e.target.elements.ids.value = JSON.stringify(rows.filter(r => r.box.checked).map(r => r.box.value)); });
  filter();
})();
