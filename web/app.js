(() => {
  'use strict';
  const LANG = window.LANG.code, DATE = window.LANG.dict._dateStyle, DEC = window.LANG.dict._dec;
  const DATA = window.CATALOG || [];
  const $ = (s, el = document) => el.querySelector(s);
  const byId = new Map(DATA.map(d => [d.id, d]));
  const IS_LOCAL = location.protocol === 'file:';
  const TYPE = { movie: t('Фильм'), series: t('Сериал'), mini: t('Мини-сериал') };
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  };

  // ---------- helpers
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const norm = s => String(s || '').toLowerCase().replace(/ё/g, 'е').replace(/[«»"“”„'’.,:;!?()\-–—…/\\]+/g, ' ').replace(/\s+/g, ' ').trim();
  const fmtSize = b => {
    if (b >= 1e12) return (b / 1e12).toFixed(2).replace('.', DEC) + ' ' + t('ТБ');
    if (b >= 1e9) return (b / 1e9).toFixed(b >= 1e11 ? 0 : 1).replace('.', DEC) + ' ' + t('ГБ');
    return Math.max(1, Math.round(b / 1e6)) + ' ' + t('МБ');
  };
  const fmtRuntime = m => m ? (m >= 60 ? t('%s ч', Math.floor(m / 60)) + (m % 60 ? ' ' + t('%s мин', m % 60) : '') : t('%s мин', m)) : '';
  const fileUrl = p => 'file:' + p.replace(/\\/g, '/').split('/').map((s, i) => i < 3 ? s : encodeURIComponent(s)).join('/');

  // «Смотреть в VLC»: только iPhone и iPad (iPad называет себя Mac, но у него есть касания)
  const IS_IOS = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
  const VIDEO = /\.(mkv|mp4|avi|m4v|mov|wmv|ts|m2ts|iso|mpg|mpeg|webm|flv|vob)$/i;
  const canVlc = p => IS_IOS && /^\\\\[^\\]+\\/.test(p || '') && VIDEO.test(p);
  let nasIp = {}; // имя NAS → IP: iPhone не всегда находит NAS по имени
  if (IS_IOS) fetch('nas.php').then(r => r.json()).then(x => { nasIp = x; }).catch(() => {});
  // Адрес кодируется дважды: сначала части пути, затем весь адрес внутри ссылки VLC
  function vlcUrl(p) {
    const [host, ...rest] = p.slice(2).split('\\');
    return 'vlc-x-callback://x-callback-url/stream?url=' + encodeURIComponent('smb://' + (nasIp[host.toLowerCase()] || host) + '/' + rest.map(encodeURIComponent).join('/'));
  }

  // «Открыть папку»: только Windows. Ссылку kinoteka: понимает компьютер, на котором запустили файл из openfolder.php
  const IS_WIN = !IS_LOCAL && /Windows NT/.test(navigator.userAgent);
  const canFolder = p => IS_WIN && /^(\\\\[^\\]+\\[^\\]|[a-z]:\\)/i.test(p || '');
  const dirOf = p => p.slice(0, Math.max(0, p.lastIndexOf('\\')));
  function folderUrl(p) {
    const url = 'kinoteka:' + encodeURIComponent(p);
    return url.length > 2000 ? 'kinoteka:' + encodeURIComponent(dirOf(p)) : url; // длиннее браузер не передаст
  }
  // Общая папка серий сезона. Пусто, если это папка всего сериала: для неё есть большая кнопка
  function seasonDir(d, s) {
    let dir = s.eps.length ? dirOf(s.eps[0].p || '') : '';
    for (const e of s.eps) while (dir && !(e.p || '').startsWith(dir + '\\')) dir = dirOf(dir);
    return dir.startsWith(d.path + '\\') && canFolder(dir) ? dir : '';
  }
  const decadeOf = y => Math.floor(y / 10) * 10;

  // collections (folders + studio)
  const COLL = new Map();
  for (const d of DATA) {
    d.collections = d.collections || (d.collection ? [d.collection] : []);
    d._c = [...new Set([...d.collections, d.studio].filter(Boolean))];
    for (const c of d._c) {
      if (!COLL.has(c)) COLL.set(c, []);
      COLL.get(c).push(d);
    }
  }
  for (const list of COLL.values()) list.sort((a, b) => a.year - b.year);

  // search index
  for (const d of DATA) {
    const eps = (d.seasons || []).flatMap(s => s.eps.map(e => e.t)).filter(x => !/^Серия \d+$/.test(x)).join(' ');
    d._t = norm(d.title + ' ' + (d.orig || ''));
    d._h = norm([d.title, d.orig, ...d._c, d.year, ...(d.g || []), ...(d.g || []).map(g => t(g)), ...(d.genres || []), ...(d.cast || []), ...(d.directors || []), ...(d.countries || [])].join(' '));
    d._e = norm(eps);
  }

  // ---------- state
  const st = { tab: 'all', q: '', genre: '', decade: '', sort: 'title', coll: '' };
  const el = {
    q: $('#q'), grid: $('#grid'), count: $('#count'), empty: $('#empty'), genres: $('#genres'),
    decade: $('#decade'), sort: $('#sort'), active: $('#active'), modal: $('#modal'), detail: $('#detail'), toast: $('#toast'), filters: $('#filters')
  };

  // ---------- header stats
  const totals = { movie: 0, series: 0, mini: 0 };
  let bytes = 0, epsTotal = 0;
  DATA.forEach(d => { totals[d.type]++; bytes += d.size; epsTotal += d.type === 'series' ? (d.eps || 0) : 0; });
  $('#stats').innerHTML = `<b>${totals.movie}</b> ${tn(totals.movie, 'фильм|фильма|фильмов')} · <b>${totals.series}</b> ${tn(totals.series, 'сериал|сериала|сериалов')} (${epsTotal.toLocaleString(LANG)} ${tn(epsTotal, 'серия|серии|серий')}) · <b>${totals.mini}</b> ${tn(totals.mini, 'мини-сериал|мини-сериала|мини-сериалов')} · <b>${fmtSize(bytes)}</b>`;
  const built = window.CATALOG_BUILT ? new Date(window.CATALOG_BUILT) : null;
  $('#built').textContent = built ? built.toLocaleDateString(LANG, { day: 'numeric', month: 'long', year: 'numeric' }) : '';

  // genres chips
  const gCount = {};
  DATA.forEach(d => (d.g || []).forEach(g => gCount[g] = (gCount[g] || 0) + 1));
  const genres = Object.keys(gCount).sort((a, b) => gCount[b] - gCount[a]);
  el.genres.innerHTML = `<button class="chip" data-genre="" aria-pressed="true">${t('Все жанры')}</button>` +
    genres.map(g => `<button class="chip" data-genre="${esc(g)}" aria-pressed="false">${esc(t(g))}</button>`).join('');
  const decades = [...new Set(DATA.map(d => decadeOf(d.year)))].sort((a, b) => b - a);
  el.decade.innerHTML += decades.map(d => `<option value="${d}">${t('%s-е', d)}</option>`).join('');

  // сортировка по рейтингу нужна, когда рейтинги есть
  for (const k of ['kp', 'imdb']) if (!DATA.some(d => d['rating_' + k])) el.sort.querySelector(`[value=${k}]`).remove();

  // ---------- filtering
  function filtered(ignoreTab) {
    const q = norm(st.q);
    const words = q ? q.split(' ') : [];
    let list = DATA.filter(d => {
      if (!ignoreTab && st.tab === 'fav' && !d.fav) return false;
      if (!ignoreTab && !['all', 'fav', 'coll'].includes(st.tab) && d.type !== st.tab) return false;
      if (st.coll && !d._c.includes(st.coll)) return false;
      if (st.genre && !(d.g || []).includes(st.genre)) return false;
      if (st.decade && decadeOf(d.year) !== +st.decade) return false;
      if (words.length) {
        d._score = 0;
        for (const w of words) {
          if (d._t.includes(w)) d._score += 3;
          else if (d._h.includes(w)) d._score += 1;
          else if (d._e.includes(w)) d._score += .5;
          else return false;
        }
        if (d._t.startsWith(q)) d._score += 5;
      }
      return true;
    });
    const s = st.sort;
    const cmp = {
      title: (a, b) => a.title.localeCompare(b.title, LANG),
      new: (a, b) => b.year - a.year || a.title.localeCompare(b.title, LANG),
      old: (a, b) => a.year - b.year || a.title.localeCompare(b.title, LANG),
      added: (a, b) => b.added.localeCompare(a.added) || a.title.localeCompare(b.title, LANG),
      size: (a, b) => b.size - a.size,
      kp: (a, b) => (b.rating_kp || 0) - (a.rating_kp || 0) || a.title.localeCompare(b.title, LANG),
      imdb: (a, b) => (b.rating_imdb || 0) - (a.rating_imdb || 0) || a.title.localeCompare(b.title, LANG)
    }[s];
    list.sort(words.length && s === 'title' ? (a, b) => b._score - a._score || cmp(a, b) : cmp);
    return list;
  }

  function cardSub(d) {
    const bits = [d.year];
    if (d.type === 'series') bits.push(`${d.seasons.length > 1 ? d.seasons.length + ' ' + tn(d.seasons.length, 'сезон|сезона|сезонов') : (d.eps + ' ' + tn(d.eps, 'серия|серии|серий'))}`);
    else if (d.type === 'mini') bits.push(`${d.eps} ${tn(d.eps, 'серия|серии|серий')}`);
    else if (d.g && d.g[0]) bits.push(t(d.g[0]).toLowerCase());
    return bits.filter(Boolean).join(' · ');
  }
  function posterHTML(d, cls = 'poster') {
    const inner = d.poster
      ? `<img src="${esc(d.poster)}" alt="" loading="lazy" decoding="async">`
      : `<div class="noposter"><span>${esc(d.title)}</span></div>`;
    return `<div class="${cls}${d.wide ? ' poster--wide' : ''}">${inner}</div>`;
  }
  const heart = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5S3.5 15.4 3.5 9.3A4.8 4.8 0 0 1 12 6.4a4.8 4.8 0 0 1 8.5 2.9c0 6.1-8.5 11.2-8.5 11.2Z"/></svg>';
  function favBtn(d, cls) { const s = d.fav ? t('Убрать из избранного') : t('В избранное'); return `<button class="${cls}" data-fav="${esc(d.id)}" aria-pressed="${!!d.fav}" title="${s}" aria-label="${s}: ${esc(d.title)}">${heart}${cls === 'fav' ? '' : `<span>${d.fav ? t('В избранном') : t('В избранное')}</span>`}</button>`; }
  async function toggleFav(id) {
    const d = byId.get(id), on = !d.fav;
    try {
      const r = await fetch('favorite.php', { method: 'POST', headers: { 'X-Kinoteka': '1' }, body: new URLSearchParams({ id, on: on ? 1 : '' }) });
      if (!r.ok) throw 0;
    } catch (e) { return toast(t('Не удалось изменить избранное')); }
    d.fav = on;
    document.querySelectorAll('[data-fav]').forEach(b => { if (b.dataset.fav === id) b.outerHTML = favBtn(d, b.className); });
    if (st.tab === 'fav') render(); else renderCounts();
    toast(on ? t('Добавлено в избранное') : t('Убрано из избранного'));
  }
  // Рейтинг на постере: выбранный в сортировке, иначе Кинопоиск на русском и IMDb на других языках
  const fmtRating = r => r.toFixed(1).replace('.', DEC);
  function rating(d) {
    const kp = d.rating_kp && [t('КП'), d.rating_kp], im = d.rating_imdb && ['IMDb', d.rating_imdb];
    const r = st.sort === 'imdb' ? im : st.sort === 'kp' ? kp : LANG === 'ru' ? kp || im : im || kp;
    return r ? `<span class="poster__rate">${r[0]} <b>${fmtRating(r[1])}</b></span>` : '';
  }
  function cardHTML(d, small) {
    const badge = d.type !== 'movie' ? `<span class="badge badge--${d.type}">${TYPE[d.type]}</span>` : '';
    return `<div class="cell"><button class="card" data-id="${esc(d.id)}" aria-label="${esc(d.title)}${d.year ? `, ${d.year}` : ''}">
      <div class="poster${d.wide ? ' poster--wide' : ''}">${d.poster ? `<img src="${esc(d.poster)}" alt="" loading="lazy" decoding="async">` : `<div class="noposter"><span>${esc(d.title)}</span></div>`}${badge}${rating(d)}${small ? '' : `<span class="poster__meta">${fmtSize(d.size)}</span>`}</div>
      <div class="card__title">${esc(d.title)}</div>
      <div class="card__sub">${esc(cardSub(d))}</div>
    </button>${small ? '' : favBtn(d, 'fav')}</div>`;
  }

  function renderCounts() {
    const base = filtered(true);
    const c = { all: base.length, fav: base.filter(d => d.fav).length, movie: 0, series: 0, mini: 0 };
    base.forEach(d => c[d.type]++);
    document.querySelectorAll('.tabs button').forEach(b => {
      const tab = b.dataset.tab;
      b.querySelector('span').textContent = tab === 'coll' ? COLL.size : c[tab];
      b.setAttribute('aria-selected', String(tab === st.tab));
    });
  }
  function renderActive() {
    const tags = [];
    if (st.coll) tags.push(['coll', t('Коллекция') + ': ' + st.coll]);
    if (st.genre) tags.push(['genre', t(st.genre)]);
    if (st.decade) tags.push(['decade', t('%s-е', st.decade)]);
    el.active.hidden = !tags.length;
    el.active.innerHTML = tags.map(([k, v]) => `<span class="tag">${esc(v)}<button data-clear="${k}" aria-label="${t('Убрать фильтр')}"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></span>`).join('');
  }
  function render() {
    renderCounts(); renderActive();
    document.querySelectorAll('.chip').forEach(c => c.setAttribute('aria-pressed', String(c.dataset.genre === st.genre)));
    if (st.tab === 'coll' && !st.coll) return renderCollections();
    el.grid.className = 'grid';
    const list = filtered();
    el.count.textContent = `${list.length} ${tn(list.length, 'позиция|позиции|позиций')}`;
    el.empty.hidden = list.length > 0;
    const noFav = st.tab === 'fav' && !DATA.some(d => d.fav);
    $('#empty-t').textContent = noFav ? t('В избранном пока пусто') : t('Ничего не нашлось');
    $('#empty-p').textContent = noFav ? t('Нажмите на сердечко на постере, и фильм появится здесь.') : t('Попробуйте другое название или сбросьте фильтры.');
    $('#reset').hidden = noFav;
    el.grid.innerHTML = list.map(d => cardHTML(d)).join('');
  }
  function renderCollections() {
    el.grid.className = 'grid grid--coll';
    const q = norm(st.q);
    const list = [...COLL.entries()].filter(([name, items]) => {
      const pass = items.filter(d => (!st.genre || (d.g || []).includes(st.genre)) && (!st.decade || decadeOf(d.year) === +st.decade));
      if (!pass.length) return false;
      return !q || norm(name).includes(q) || items.some(d => d._t.includes(q));
    }).sort((a, b) => b[1].length - a[1].length || a[0].localeCompare(b[0], LANG));
    el.count.textContent = `${list.length} ${tn(list.length, 'коллекция|коллекции|коллекций')}`;
    el.empty.hidden = list.length > 0;
    el.grid.innerHTML = list.map(([name, items]) => {
      const imgs = items.filter(d => d.poster && !d.wide).slice(0, 3);
      const y1 = items[0].year, y2 = items[items.length - 1].year;
      return `<button class="coll" data-coll="${esc(name)}">
        <div class="coll__stack">${imgs.map(d => `<img src="${esc(d.poster)}" alt="" loading="lazy">`).join('') || '<div class="ph"></div>'}</div>
        <div class="coll__name">${esc(name)}</div>
        <div class="coll__sub">${items.length} ${tn(items.length, 'фильм|фильма|фильмов')} · ${y1 === y2 ? y1 : y1 + '–' + y2}</div>
      </button>`;
    }).join('');
  }

  // ---------- detail
  const copyIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>';
  const openIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>';
  const folderIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>';
  const playIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l12-7.5z" fill="currentColor"/></svg>';
  const vlcStore = 'href="https://apps.apple.com/app/id650377962" target="_blank" rel="noopener"';
  const vlcHint = `<p class="vlc-hint">${t('Нужен бесплатный плеер VLC.')} <a ${vlcStore}>${t('Установить из App Store')}</a></p>`;
  const folderHint = `<p class="vlc-hint">${t('Не открывается?')} <a href="openfolder.php" download data-setup>${t('Настроить этот компьютер')}</a></p>
    <details class="setup-info"><summary>${t('Что делает этот файл?')}</summary><ul>
      <li>${t('Добавляет в Windows ссылки kinoteka:, чтобы кнопка на сайте могла открыть папку в проводнике.')}</li>
      <li>${t('Создаёт один файл, %LOCALAPPDATA%\\Kinoteka\\folder.js, и один раздел реестра, HKEY_CURRENT_USER\\Software\\Classes\\kinoteka. Права администратора не нужны.')}</li>
      <li>${t('Ничего не собирает и не отправляет: не читает ваши файлы, пароли и историю браузера, не выходит в интернет и не работает в фоне.')}</li>
      <li>${t('Открывает только папки медиатеки и не запускает файлы.')}</li>
      <li>${t('Это обычный текст: до запуска его можно открыть в Блокноте и прочитать. Чтобы всё удалить, запустите файл ещё раз и выберите «Нет».')}</li>
    </ul></details>`;
  function linkBtn(href, label) { return `<a class="btn btn--ghost btn--sm" href="${esc(href)}" target="_blank" rel="noopener">${label}</a>`; }
  function personBtns(list) { return list.map(n => `<button data-search="${esc(n)}">${esc(n)}</button>`).join(', '); }

  function openDetail(id, push = true) {
    const d = byId.get(id); if (!d) return;
    const facts = [];
    if (d.countries?.length) facts.push([t('Страна'), esc(d.countries.join(', '))]);
    if (d.directors?.length) facts.push([d.directors.length > 1 ? t('Режиссёры') : t('Режиссёр'), personBtns(d.directors)]);
    if (d.cast?.length) facts.push([t('В ролях'), personBtns(d.cast)]);
    if (d.runtime && d.type === 'movie') facts.push([t('Длительность'), fmtRuntime(d.runtime)]);
    if (d.type !== 'movie') facts.push([t('Серий на диске'), `${d.eps}${d.seasons.length > 1 ? ' · ' + d.seasons.length + ' ' + tn(d.seasons.length, 'раздел|раздела|разделов') : ''}`]);
    if (d.collections.length) facts.push([d.collections.length > 1 ? t('Коллекции') : t('Коллекция'), d.collections.map(c => `<button data-coll="${esc(c)}">${esc(c)}</button>`).join(', ')]);
    if (d.studio) facts.push([t('Студия'), `<button data-coll="${esc(d.studio)}">${esc(d.studio)}</button>`]);
    facts.push([t('На диске'), `${fmtSize(d.size)} · ${d.files} ${tn(d.files, 'файл|файла|файлов')} · ${t('добавлено %s', new Date(d.added).toLocaleDateString(LANG, { dateStyle: DATE }))}`]);

    const links = [];
    if (d.kp) links.push(linkBtn(`https://www.kinopoisk.ru/${d.type === 'movie' ? 'film' : 'series'}/${d.kp}/`, t('Кинопоиск')));
    if (d.imdb) links.push(linkBtn(`https://www.imdb.com/title/${d.imdb}/`, 'IMDb'));
    if (d.wiki) links.push(linkBtn(d.wiki, t('Википедия')));

    const path = d.file || d.path;
    const pathBox = `<div class="box"><div class="box__head"><h3>${d.file ? t('Файл на NAS') : t('Папка на NAS')}</h3></div>
      <div class="path"><code>${esc(path)}</code>
        <button class="btn btn--ghost btn--sm" data-copy="${esc(path)}">${copyIcon}<span>${t('Копировать')}</span></button>
        ${IS_LOCAL ? `<a class="btn btn--sm" href="${esc(fileUrl(path))}" target="_blank" rel="noopener">${openIcon}<span>${t('Открыть')}</span></a>` : ''}
      </div></div>`;

    let epBox = '';
    if (d.seasons?.length) {
      epBox = `<div class="box" id="epbox"><div class="box__head"><h3>${d.type === 'mini' ? t('Серии') : t('Сезоны и серии')}</h3><span class="box__right"><span id="epdir"></span><span class="ep__s">${d.eps} ${tn(d.eps, 'файл|файла|файлов')}</span></span></div>
        ${d.seasons.length > 1 ? `<div class="seasons">${d.seasons.map((s, i) => `<button data-season="${i}" aria-pressed="${i === 0}">${esc(autoName(s.name))} <span class="ep__s">${s.eps.length}</span></button>`).join('')}</div>` : ''}
        <ul class="eps" id="eps"></ul>${d.seasons.some(s => s.eps.some(e => canVlc(e.p))) ? vlcHint : ''}</div>`;
    }

    const desc = (d.desc || t('Описание пока не найдено.')).split(/\n+/).map(p => `<p>${esc(p)}</p>`).join('');
    const rel = (d.collections.length ? d.collections : d._c).map(c => [c, COLL.get(c).filter(x => x.id !== d.id)]).filter(r => r[1].length);

    el.detail.innerHTML = `
      <div class="d">
        <div class="d__side">
          <div class="d__poster${d.wide ? ' poster--wide' : ''}">${d.poster ? `<img src="${esc(d.poster)}" alt="${t('Постер')}: ${esc(d.title)}">` : `<div class="noposter"><span>${esc(d.title)}</span></div>`}</div>
          ${links.length ? `<div class="d__links">${links.join('')}</div>` : ''}
        </div>
        <div class="d__main">
          <div class="d__kicker"><span class="pill pill--${d.type}">${TYPE[d.type]}</span>${d.year ? `<span>${d.year}</span>` : ''}${d.runtime && d.type === 'movie' ? `<span>· ${fmtRuntime(d.runtime)}</span>` : ''}${d.type !== 'movie' && d.runtime ? `<span>· ${t('серия ~%s мин', d.runtime)}</span>` : ''}${d.rating_kp ? `<span class="rate">${t('Кинопоиск')} <b>${fmtRating(d.rating_kp)}</b></span>` : ''}${d.rating_imdb ? `<span class="rate">IMDb <b>${fmtRating(d.rating_imdb)}</b></span>` : ''}</div>
          <h2 class="d__title" id="d-title">${esc(d.title)}</h2>
          ${d.orig && norm(d.orig) !== norm(d.title) ? `<p class="d__orig">${esc(d.orig)}</p>` : ''}
          ${canVlc(d.file) && d.type === 'movie' ? `<div class="d__watch"><button class="btn" data-vlc="${esc(d.file)}">${playIcon}<span>${t('Смотреть в VLC')}</span></button>${favBtn(d, 'btn btn--ghost d__fav')}</div>${vlcHint}`
            : canFolder(path) ? `<div class="d__watch d__watch--pc"><button class="btn" data-folder="${esc(path)}">${folderIcon}<span>${t('Открыть папку')}</span></button>${favBtn(d, 'btn btn--ghost d__fav')}</div>${folderHint}`
            : favBtn(d, 'btn btn--ghost btn--sm d__fav')}
          ${d.g?.length ? `<div class="d__genres">${d.g.map(g => `<button data-genre-go="${esc(g)}">${esc(t(g))}</button>`).join('')}</div>` : ''}
          <div class="d__desc">${desc}</div>
          <dl class="facts">${facts.map(([k, v]) => `<dt>${k}</dt><dd>${v}</dd>`).join('')}</dl>
          ${pathBox}
          ${epBox}
        </div>
      </div>
      ${rel.map(([c, list]) => `<div class="related"><h3>${t('Ещё из коллекции «%s»', esc(c))}</h3><div class="related__row">${list.map(x => cardHTML(x, true)).join('')}</div></div>`).join('')}`;
    if (d.seasons?.length) renderEps(d, 0);
    el.modal.hidden = false; document.body.classList.add('lock');
    const sheet = $('.sheet', el.modal); sheet.scrollTop = 0; sheet.focus({ preventScroll: true });
    if (push) { try { history.pushState({ id }, '', '#' + encodeURIComponent(id)); } catch (e) {} }
  }
  function renderEps(d, i) {
    const s = d.seasons[i], dir = seasonDir(d, s);
    $('#epdir').innerHTML = dir ? `<button class="btn btn--ghost btn--sm" data-folder="${esc(dir)}" title="${esc(dir)}">${folderIcon}<span>${t('Папка сезона')}</span></button>` : '';
    $('#eps').innerHTML = s.eps.map(e => `<li class="ep">
      <span class="ep__n">${String(e.e).padStart(2, '0')}</span>
      <span class="ep__t" title="${esc(autoName(e.t))}">${esc(autoName(e.t))}</span>
      <span class="ep__s">${e.s ? fmtSize(e.s) : ''}</span>
      <span style="display:flex;align-items:center;gap:2px">
        ${canVlc(e.p) ? `<button class="mini-btn mini-btn--play" data-vlc="${esc(e.p)}" aria-label="${t('Смотреть в VLC')}: ${esc(autoName(e.t))}">${playIcon}</button>` : ''}
        <button class="mini-btn" data-copy="${esc(e.p)}" aria-label="${t('Копировать путь')}">${copyIcon}</button>
        ${IS_LOCAL ? `<a class="mini-btn" href="${esc(fileUrl(e.p))}" target="_blank" rel="noopener" aria-label="${t('Открыть файл')}">${openIcon}</a>` : ''}
      </span></li>`).join('');
    document.querySelectorAll('.seasons button').forEach(b => b.setAttribute('aria-pressed', String(+b.dataset.season === i)));
  }
  let lastFocus = null;
  function closeDetail(push = true) {
    if (el.modal.hidden) return;
    el.modal.hidden = true; document.body.classList.remove('lock'); hideVlcAsk();
    if (push) { try { history.pushState({}, '', location.pathname + location.search); } catch (e) {} }
    if (lastFocus) lastFocus.focus({ preventScroll: true });
  }

  // ---------- VLC не открылся
  // Узнать, установлен ли VLC, сайт не может: если через пару секунд страница ещё на экране, предлагаем установить
  let vlcTimer, vlcAsk;
  function hideVlcAsk() { clearTimeout(vlcTimer); if (vlcAsk) { vlcAsk.remove(); vlcAsk = null; } }
  function openVlc(p) {
    hideVlcAsk();
    vlcTimer = setTimeout(() => {
      if (document.hidden) return;
      vlcAsk = document.createElement('div');
      vlcAsk.className = 'vlc-ask'; vlcAsk.setAttribute('role', 'status');
      vlcAsk.innerHTML = `<b>${t('VLC не открылся')}</b><p>${t('Возможно, плеер ещё не установлен. Он бесплатный.')}</p><div><a class="btn" ${vlcStore}>${t('Установить из App Store')}</a><button class="btn btn--ghost" type="button">${t('Закрыть')}</button></div>`;
      vlcAsk.addEventListener('click', e => { if (e.target.closest('.btn')) hideVlcAsk(); });
      document.body.appendChild(vlcAsk);
    }, 2500);
    location.href = vlcUrl(p);
  }
  document.addEventListener('visibilitychange', () => { if (document.hidden) hideVlcAsk(); });
  window.addEventListener('pagehide', hideVlcAsk);

  // ---------- copy
  async function copy(text) {
    let ok = false;
    try { await navigator.clipboard.writeText(text); ok = true; } catch (e) {
      const ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select(); try { ok = document.execCommand('copy'); } catch (e2) {} ta.remove();
    }
    toast(ok ? t('Путь скопирован — вставьте его в проводник или VLC') : t('Не удалось скопировать'));
  }
  let tt; function toast(msg) { el.toast.textContent = msg; el.toast.classList.add('show'); clearTimeout(tt); tt = setTimeout(() => el.toast.classList.remove('show'), 2200); }

  // ---------- events
  let qt;
  el.q.addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => { st.q = el.q.value; render(); }, 90); });
  el.genres.addEventListener('click', e => { const b = e.target.closest('.chip'); if (!b) return; st.genre = b.dataset.genre; render(); });
  el.decade.addEventListener('change', () => { st.decade = el.decade.value; render(); });
  el.sort.addEventListener('change', () => { st.sort = el.sort.value; render(); });
  document.querySelector('.tabs').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    st.tab = b.dataset.tab; if (st.tab === 'coll') st.coll = ''; render();
  });
  el.active.addEventListener('click', e => {
    const b = e.target.closest('[data-clear]'); if (!b) return;
    const k = b.dataset.clear; st[k] = ''; if (k === 'decade') el.decade.value = ''; render();
  });
  $('#reset').addEventListener('click', resetAll);
  function resetAll() { Object.assign(st, { q: '', genre: '', decade: '', coll: '' }); el.q.value = ''; el.decade.value = ''; render(); }
  document.querySelector('[data-home]').addEventListener('click', e => { e.preventDefault(); st.tab = 'all'; resetAll(); window.scrollTo({ top: 0, behavior: 'smooth' }); });

  el.grid.addEventListener('click', e => {
    const f = e.target.closest('[data-fav]'); if (f) return toggleFav(f.dataset.fav);
    const c = e.target.closest('.card'); if (c) { lastFocus = c; return openDetail(c.dataset.id); }
    const k = e.target.closest('.coll'); if (k) { st.coll = k.dataset.coll; st.tab = 'all'; render(); window.scrollTo({ top: el.filters.offsetTop - 80, behavior: 'smooth' }); }
  });
  el.modal.addEventListener('click', e => {
    if (e.target.closest('[data-close]')) return closeDetail();
    const f = e.target.closest('[data-fav]'); if (f) return toggleFav(f.dataset.fav);
    const v = e.target.closest('[data-vlc]'); if (v) return openVlc(v.dataset.vlc);
    const fo = e.target.closest('[data-folder]'); if (fo) { location.href = folderUrl(fo.dataset.folder); return; }
    const su = e.target.closest('[data-setup]'); if (su) { setTimeout(() => { su.parentElement.textContent = t('Запустите скачанный файл kinoteka-folder.cmd, затем снова нажмите «Открыть папку». Если браузер предупредит о файле, выберите «Сохранить».'); }, 300); return; }
    const cp = e.target.closest('[data-copy]'); if (cp) return copy(cp.dataset.copy);
    const se = e.target.closest('[data-season]'); if (se) return renderEps(currentDetail(), +se.dataset.season);
    const c = e.target.closest('.card'); if (c) return openDetail(c.dataset.id);
    const sq = e.target.closest('[data-search]'); if (sq) { closeDetail(); st.tab = 'all'; st.coll = ''; st.genre = ''; el.q.value = sq.dataset.search; st.q = el.q.value; render(); return window.scrollTo({ top: 0 }); }
    const g = e.target.closest('[data-genre-go]'); if (g) { closeDetail(); st.genre = g.dataset.genreGo; st.coll = ''; render(); return; }
    const co = e.target.closest('[data-coll]'); if (co) { closeDetail(); st.coll = co.dataset.coll; st.tab = 'all'; render(); return; }
  });
  let curId = null;
  const _open = openDetail;
  openDetail = function (id, push) { curId = id; _open(id, push); };
  function currentDetail() { return byId.get(curId); }

  $('#random').addEventListener('click', () => {
    const list = st.tab === 'coll' && !st.coll ? DATA : filtered();
    if (!list.length) return toast(t('В текущей выборке пусто'));
    lastFocus = $('#random');
    openDetail(list[Math.floor(Math.random() * list.length)].id);
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { if (!el.modal.hidden) closeDetail(); else if (document.activeElement === el.q && el.q.value) { el.q.value = ''; st.q = ''; render(); } }
    if (e.key === '/' && document.activeElement !== el.q && el.modal.hidden) { e.preventDefault(); el.q.focus(); }
  });
  window.addEventListener('popstate', () => {
    const id = decodeURIComponent(location.hash.slice(1));
    if (id && byId.has(id)) openDetail(id, false); else closeDetail(false);
  });

  // theme
  const root = document.documentElement;
  const saved = store.get('kinoteka-theme');
  if (saved) root.dataset.theme = saved;
  $('#theme').addEventListener('click', () => { root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark'; store.set('kinoteka-theme', root.dataset.theme); });

  render();
  const startId = decodeURIComponent(location.hash.slice(1));
  if (startId && byId.has(startId)) openDetail(startId, false);
})();
