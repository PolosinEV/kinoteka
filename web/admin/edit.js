// Автозаполнение карточки в редакторе
(() => {
  const $ = s => document.querySelector(s);
  const csrf = document.querySelector('meta[name=csrf]').content;
  const res = $('#fres');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const typeName = { movie: t('Фильм'), series: t('Сериал'), mini: t('Мини-сериал') };

  async function call(params) {
    const body = new URLSearchParams({ ...params, csrf });
    const r = await fetch('api.php', { method: 'POST', body, headers: { 'X-CSRF': csrf } });
    const j = await r.json().catch(() => ({ error: t('Некорректный ответ сервера') }));
    if (!r.ok || j.error) throw new Error(j.error || ('HTTP ' + r.status));
    return j;
  }

  async function search() {
    const q = $('#fq').value.trim();
    if (!q) return;
    res.innerHTML = '<p class="hint">' + t('Ищу…') + '</p>';
    try {
      const { items } = await call({ a: 'search', source: $('#src').value, q });
      if (!items.length) { res.innerHTML = '<p class="hint">' + t('Ничего не найдено. Попробуйте другое название.') + '</p>'; return; }
      res.innerHTML = items.map((x, i) => `<button type="button" class="fres__item" data-i="${i}">
        ${x.poster ? `<img src="${esc(x.poster)}" alt="" loading="lazy">` : '<span class="noimg"></span>'}
        <span><b>${esc(x.title)}</b><small>${[x.year, typeName[x.type], x.orig].filter(Boolean).map(esc).join(' · ')}</small></span></button>`).join('');
      res.querySelectorAll('.fres__item').forEach(b => b.addEventListener('click', () => load(items[b.dataset.i].source, items[b.dataset.i].id)));
    } catch (e) { res.innerHTML = `<p class="msg msg--err">${esc(e.message)}</p>`; }
  }

  async function load(source, id) {
    res.innerHTML = '<p class="hint">' + t('Загружаю данные…') + '</p>';
    try {
      const { item: m } = await call({ a: 'get', source, id });
      const set = (f, v) => { if (v !== undefined && v !== null && v !== '' && !(Array.isArray(v) && !v.length)) $('#f_' + f).value = Array.isArray(v) ? v.join(', ') : v; };
      // другой фильм — прежние рейтинги не подходят
      if (['kp', 'imdb'].some(f => m[f] && m[f] !== $('#f_' + f).value.trim())) ['kp_rating', 'imdb_rating'].forEach(f => $('#f_' + f).value = '');
      ['tmdb', 'tmdb_at'].forEach(f => $('#f_' + f).value = m[f] || '');
      ['kp_rating', 'imdb_rating'].forEach(f => { if (m[f]) $('#f_' + f).value = (+m[f]).toFixed(1); });
      ['title', 'orig', 'year', 'runtime', 'description', 'kp', 'imdb', 'wiki', 'genres', 'directors', 'cast', 'countries'].forEach(f => set(f, m[f]));
      if (m.type && !$('#f_type').dataset.touched) $('#f_type').value = m.type;
      if (m.g?.length) document.querySelectorAll('#gchips input').forEach(c => c.checked = m.g.includes(c.value));
      if (m.poster_url) {
        $('#poster_url').value = m.poster_url;
        $('#pprev').innerHTML = `<img src="${esc(m.poster_url)}" alt="">`;
      }
      res.innerHTML = `<p class="msg msg--ok">${t('Данные «%s» подставлены в форму. Проверьте их и нажмите «Сохранить».', esc(m.title))}</p>`;
    } catch (e) { res.innerHTML = `<p class="msg msg--err">${esc(e.message)}</p>`; }
  }

  $('#colladd').addEventListener('click', () => {
    const last = $('#collist').lastElementChild;
    if (!last.value.trim()) return last.focus(); // пустое поле уже есть
    const inp = last.cloneNode(); inp.value = ''; inp.removeAttribute('id');
    $('#collist').append(inp); inp.focus();
  });
  $('#fbtn').addEventListener('click', search);
  $('#fq').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
  $('#kpid')?.addEventListener('click', e => { const id = $('#f_kp').value.trim(); if (id) load(e.target.dataset.source, id); else alert(t('Сначала укажите ID Кинопоиска')); });
  $('#f_type').addEventListener('change', e => e.target.dataset.touched = 1);
})();
