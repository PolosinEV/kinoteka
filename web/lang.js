// Перевод текстов в скриптах. Словарь приходит из lang/<код>.php через window.LANG
(() => {
  const { code, dict } = window.LANG;
  const order = ['zero', 'one', 'two', 'few', 'many', 'other'];
  const rule = new Intl.PluralRules(code);
  const cats = order.filter(c => rule.resolvedOptions().pluralCategories.includes(c));
  window.t = (s, ...args) => { let i = 0; return (dict[s] ?? s).replace(/%s/g, () => args[i++]); };
  // слово для числа: tn(5, 'фильм|фильма|фильмов')
  window.tn = (n, forms) => { const f = t(forms).split('|'); return f[Math.min(cats.indexOf(rule.select(n)), f.length - 1)]; };
  // «Сезон 1», «Серия 5», «Серии» хранятся в базе по-русски
  window.autoName = s => { const m = /^(Сезон|Серия) (\d+)$/.exec(s); return m ? t(m[1] + ' %s', m[2]) : s === 'Серия' || s === 'Серии' ? t(s) : s; };
})();
