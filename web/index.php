<?php
require __DIR__ . '/lib/migrate.php';
require __DIR__ . '/lib/sync.php';
require_once __DIR__ . '/lib/source.php';
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
$ver = rawurlencode(app_version());
try { $pending = (bool)pending_migrations(); } catch (Throwable $e) { $pending = false; }
try { $credits = source_credits(); } catch (Throwable $e) { $credits = ''; }
try { $root = nas_root(); } catch (Throwable $e) { $root = ''; }
$apk = app_latest(); // самый новый файл download/kinoteka-X.Y.Z.apk
?>
<!doctype html>
<html lang="<?= lang() ?>" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= t('Кинотека — домашняя медиатека') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@500;700&family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=<?= $ver ?>">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23161210'/%3E%3Crect x='6' y='9' width='20' height='3' fill='%23e8572a'/%3E%3Crect x='6' y='14.5' width='20' height='3' fill='%23ef8f2f'/%3E%3Crect x='6' y='20' width='20' height='3' fill='%23f2c14e'/%3E%3C/svg%3E">
</head>
<body>
<a class="skip" href="#grid"><?= t('К каталогу') ?></a>
<header class="top">
  <div class="top__inner">
    <a class="brand" href="#" aria-label="<?= t('Кинотека — на главную') ?>" data-home>
      <span class="brand__stripes" aria-hidden="true"><i></i><i></i><i></i></span>
      <span class="brand__name"><?= t('Кинотека') ?></span>
    </a>
    <div class="search">
      <svg class="search__icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      <input id="q" type="search" placeholder="<?= t('Название, актёр, режиссёр, жанр…') ?>" autocomplete="off" aria-label="<?= t('Поиск по каталогу') ?>">
      <kbd class="search__kbd" aria-hidden="true">/</kbd>
    </div>
    <div class="top__actions">
      <button class="btn btn--ghost" id="random" title="<?= t('Случайный выбор') ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="8.5" cy="8.5" r="1.3"/><circle cx="15.5" cy="15.5" r="1.3"/><circle cx="15.5" cy="8.5" r="1.3"/><circle cx="8.5" cy="15.5" r="1.3"/></svg>
        <span><?= t('Что посмотреть?') ?></span>
      </button>
      <?= lang_select() ?>
      <button class="icon-btn" id="theme" aria-label="<?= t('Сменить тему') ?>">
        <svg class="i-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.5"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        <svg class="i-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></svg>
      </button>
    </div>
  </div>
</header>

<main class="wrap">
<?php if ($pending): ?>  <p class="notice"><?= t('Файлы сайта обновлены, осталось обновить базу.') ?> <a href="admin/"><?= t('Открыть админку') ?></a></p>
<?php endif; ?>
  <section class="hero" aria-label="<?= t('Сводка') ?>">
    <div class="hero__text">
      <p class="eyebrow"><?= htmlspecialchars($root, ENT_QUOTES, 'UTF-8') ?></p>
      <h1 class="hero__title"><?= t('Домашняя медиатека') ?></h1>
      <p class="hero__stats" id="stats"></p>
    </div>
  </section>

  <nav class="tabs" role="tablist" aria-label="<?= t('Тип') ?>">
    <button role="tab" data-tab="all" aria-selected="true"><?= t('Всё') ?> <span></span></button>
    <button role="tab" data-tab="fav"><?= t('Избранное') ?> <span></span></button>
    <button role="tab" data-tab="movie"><?= t('Фильмы') ?> <span></span></button>
    <button role="tab" data-tab="series"><?= t('Сериалы') ?> <span></span></button>
    <button role="tab" data-tab="mini"><?= t('Мини-сериалы') ?> <span></span></button>
    <button role="tab" data-tab="coll"><?= t('Коллекции') ?> <span></span></button>
  </nav>

  <div class="filters" id="filters">
    <div class="chips" id="genres" aria-label="<?= t('Жанры') ?>"></div>
    <div class="filters__right">
      <label class="sel"><span class="sr"><?= t('Десятилетие') ?></span>
        <select id="decade"><option value=""><?= t('Все годы') ?></option></select>
      </label>
      <label class="sel"><span class="sr"><?= t('Сортировка') ?></span>
        <select id="sort">
          <option value="title"><?= t('По названию') ?></option>
          <option value="new"><?= t('Сначала новые') ?></option>
          <option value="old"><?= t('Сначала старые') ?></option>
          <option value="added"><?= t('Недавно добавленные') ?></option>
          <option value="size"><?= t('По размеру') ?></option>
          <option value="kp"><?= t('По рейтингу Кинопоиска') ?></option>
          <option value="imdb"><?= t('По рейтингу IMDb') ?></option>
        </select>
      </label>
    </div>
  </div>

  <div class="active" id="active" hidden></div>
  <p class="count" id="count" aria-live="polite"></p>
  <section id="grid" class="grid" aria-label="<?= t('Каталог') ?>"></section>
  <div class="empty" id="empty" hidden>
    <p class="empty__title" id="empty-t"><?= t('Ничего не нашлось') ?></p>
    <p id="empty-p"><?= t('Попробуйте другое название или сбросьте фильтры.') ?></p>
    <button class="btn" id="reset"><?= t('Сбросить фильтры') ?></button>
  </div>
</main>

<footer class="foot">
<?php if ($apk): ?>  <p><a href="<?= $apk['file'] ?>" download><?= t('Скачать приложение для Android TV, телефона и планшета') ?></a>, <?= t('версия %s', $apk['version']) ?>, <?= round($apk['size'] / 1e6) ?> <?= t('МБ') ?>.</p>
<?php endif; ?>
  <p><?= t('Описания и постеры:') ?> <a href="https://<?= lang() ?>.wikipedia.org" target="_blank" rel="noopener"><?= t('Википедия') ?></a>, <a href="https://www.wikidata.org" target="_blank" rel="noopener"><?= t('Викиданные') ?></a>. <?= t('Каталог собран') ?> <span id="built"></span>, <?= t('версия %s', htmlspecialchars(app_version())) ?>.</p>
<?= $credits ?></footer>

<div class="modal" id="modal" hidden>
  <div class="modal__backdrop" data-close></div>
  <article class="sheet" role="dialog" aria-modal="true" aria-labelledby="d-title" tabindex="-1">
    <button class="icon-btn sheet__close" data-close aria-label="<?= t('Закрыть') ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
    </button>
    <div class="sheet__body" id="detail"></div>
  </article>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<?= lang_js() ?>
<script src="lang.js?v=<?= $ver ?>"></script>
<script src="catalog.php"></script>
<script src="app.js?v=<?= $ver ?>"></script>
</body>
</html>
