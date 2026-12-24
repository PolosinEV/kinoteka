// Добавление источников, проверка ключей, обновление рейтингов и карточек по частям
(() => {
  const $ = s => document.querySelector(s);
  const csrf = $('meta[name=csrf]').content;
  async function call(params) {
    const r = await fetch('api.php', { method: 'POST', body: new URLSearchParams({ ...params, csrf }) });
    const j = await r.json().catch(() => ({ error: t('Некорректный ответ сервера') }));
    if (!r.ok || j.error) throw new Error(j.error || 'HTTP ' + r.status);
    return j;
  }
  const say = (el, text, err) => { el.textContent = text; el.className = err === undefined ? 'hint' : 'msg msg--' + (err ? 'err' : 'ok'); };

  // выбор файла сразу отправляет форму
  $('#pick').addEventListener('click', () => $('#source').click());
  $('#source').addEventListener('change', e => { if (e.target.files.length) $('#add').submit(); });
  document.querySelectorAll('button[data-ask][name=action]').forEach(b => b.addEventListener('click', e => { if (!confirm(b.dataset.ask)) e.preventDefault(); }));

  document.querySelectorAll('[data-check]').forEach(b => b.addEventListener('click', async () => {
    const f = b.form, out = f.querySelector('[data-out]'); b.disabled = true; say(out, t('Проверяю…'));
    try { say(out, (await call({ a: 'check', source: f.dataset.key, key: f.elements.key.value.trim() })).text, false); }
    catch (x) { say(out, x.message, true); }
    b.disabled = false;
  }));
  // Enter в поле ключа — «Сохранить», а не первая кнопка формы («Удалить»)
  document.querySelectorAll('[data-key] input[name=key]').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); i.form.requestSubmit(i.form.querySelector('.btn--primary')); } }));
  // ключ только что сохранили — проверяем его
  const fresh = new URLSearchParams(location.search).get('check');
  if (fresh) { document.querySelector(`[data-key="${CSS.escape(fresh)}"] [data-check]`)?.click(); history.replaceState(null, '', 'settings.php'); }

  $('#rate')?.addEventListener('click', async e => {
    const b = e.target, out = $('#rate-out'); b.disabled = true;
    try {
      for (let left = 1; left;) { ({ left } = await call({ a: 'ratings' })); say(out, t('Осталось карточек: %s', left)); }
      say(out, t('Рейтинги обновлены.'), false);
    } catch (x) { say(out, x.message, true); }
    b.disabled = false;
  });

  $('#refresh')?.addEventListener('click', async e => {
    if (!confirm(e.target.dataset.ask)) return;
    const out = $('#refresh-out'), bad = []; let after = '';
    e.target.disabled = true; say(out, t('Обновляю…'));
    try {
      while (after !== null) { const j = await call({ a: 'refresh', after }); bad.push(...j.errors); after = j.last; }
      say(out, bad.length ? t('Готово. Не найдены в источнике: %s', bad.join(', ')) : t('Карточки обновлены.'), bad.length > 0);
    } catch (x) { say(out, x.message, true); }
    e.target.disabled = false;
  });
})();
