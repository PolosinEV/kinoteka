<?php
// Создание и редактирование карточки
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/meta.php';
require_login();
$pdo = db();
$id = $_GET['id'] ?? null;
$item = $id !== null ? load_item($id) : null;
if ($id !== null && !$item) { flash(t('Карточка не найдена'), 'err'); header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete' && $item) {
        $pdo->prepare("DELETE FROM items WHERE id = ?")->execute([$item['id']]);
        bump(); flash(t('Карточка «%s» удалена', $item['title'])); header('Location: index.php'); exit;
    }
    $d = $_POST;
    $d['g'] = array_merge($_POST['g'] ?? [], list_split($_POST['g_extra'] ?? ''));
    $d['size'] = $item['size'] ?? 0; $d['files'] = $item['files'] ?? 0;
    if (isset($_POST['size_gb']) && $_POST['size_gb'] !== '') $d['size'] = (int)round((float)str_replace(',', '.', $_POST['size_gb']) * 1e9);
    if (isset($_POST['files']) && $_POST['files'] !== '') $d['files'] = (int)$_POST['files'];
    if ($item && $item['size'] && isset($_POST['size_gb']) && abs($d['size'] - $item['size']) < 0.006 * 1e9) $d['size'] = $item['size'];
    // рейтинги запрашивали для этих же ID — повторно не нужно
    if ($item && trim($d['kp'] ?? '') === (string)$item['kp'] && trim($d['imdb'] ?? '') === (string)$item['imdb']) $d['rated_at'] = $item['rated_at'];
    $pdo->beginTransaction();
    $newId = save_item($d, $item['id'] ?? null);
    // сезоны и серии
    // поля показывают перевод автоматических названий: если текст не меняли, оставляем то, что в базе
    $old = $item['seasons'] ?? [];
    $keep = fn($new, $was, $def) => $was !== null && trim($new) === auto_name($was) ? $was : (trim($new) ?: $def);
    $sn = array_column($old, 'name', 'id'); $en = array_column(array_merge(...array_column($old, 'eps')), 'title', 'id');
    foreach ($_POST['season'] ?? [] as $sid => $name) $pdo->prepare("UPDATE seasons SET name = ? WHERE id = ? AND item_id = ?")->execute([$keep($name, $sn[$sid] ?? null, 'Серии'), (int)$sid, $newId]);
    $ue = $pdo->prepare("UPDATE episodes e JOIN seasons s ON s.id = e.season_id SET e.title = ?, e.num = ? WHERE e.id = ? AND s.item_id = ?");
    foreach ($_POST['ep'] ?? [] as $eid => $e) $ue->execute([$keep($e['t'], $en[$eid] ?? null, 'Серия'), ($e['n'] ?? '') !== '' ? (int)$e['n'] : null, (int)$eid, $newId]);
    $de = $pdo->prepare("DELETE e FROM episodes e JOIN seasons s ON s.id = e.season_id WHERE e.id = ? AND s.item_id = ?");
    foreach ($_POST['ep_del'] ?? [] as $eid => $v) $de->execute([(int)$eid, $newId]);
    $pdo->prepare("DELETE s FROM seasons s LEFT JOIN episodes e ON e.season_id = s.id WHERE s.item_id = ? AND e.id IS NULL")->execute([$newId]);
    recount_item($newId);
    $pdo->commit();
    // постер
    $msg = '';
    if (!empty($_POST['poster_del'])) $pdo->prepare("DELETE FROM posters WHERE item_id = ?")->execute([$newId]);
    if (!empty($_FILES['poster_file']['tmp_name']) && is_uploaded_file($_FILES['poster_file']['tmp_name'])) {
        $p = make_poster(file_get_contents($_FILES['poster_file']['tmp_name']));
        if ($p) { set_poster($newId, $p[0], $p[1]); if (empty($_POST['wide_manual'])) $pdo->prepare("UPDATE items SET wide = ? WHERE id = ?")->execute([$p[2] ? 1 : 0, $newId]); }
        else $msg = ' ' . t('Не удалось прочитать файл постера.');
    } elseif (trim($_POST['poster_url'] ?? '') !== '') {
        if (!poster_from_url($newId, trim($_POST['poster_url']))) $msg = ' ' . t('Не удалось скачать постер по ссылке.');
    }
    bump();
    flash(($item ? t('Изменения сохранены.') : t('Карточка создана.')) . $msg, $msg ? 'err' : 'ok');
    header('Location: edit.php?id=' . rawurlencode($newId)); exit;
}

$d = $item ?? ['type' => 'movie', 'title' => '', 'orig' => '', 'year' => '', 'collections' => [], 'studio' => '', 'runtime' => '', 'description' => '',
    'wiki' => '', 'kp' => '', 'imdb' => '', 'kp_rating' => '', 'imdb_rating' => '', 'tmdb' => '', 'tmdb_at' => '', 'wide' => 0, 'size' => 0, 'files' => 0, 'added' => date('Y-m-d'), 'path' => '', 'file' => '',
    'g' => [], 'genres' => [], 'directors' => [], 'cast' => [], 'countries' => [], 'seasons' => [], 'has_poster' => false, 'updated_at' => ''];
$colls = $pdo->query("SELECT name FROM collections ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$extraG = array_diff($d['g'], array_keys(MAIN_GENRES));
$src = default_source(); $srcs = array_unique([$src, ...array_keys(sources()), 'wiki']);
$byId = current(array_filter(sources(), fn($s) => ($s['id_field'] ?? '') === 'kp' && source_ready($s['id']))); // источник с ID Кинопоиска
$hide = fn(...$f) => sources() || array_filter($f, fn($k) => !empty($d[$k])) ? '' : ' hidden'; // без источников эти поля пустые и не нужны
$v = fn($k) => h($d[$k] ?? '');
ob_start(); ?>
<div class="head">
  <div><h1><?= $item ? h($item['title']) : t('Новая карточка') ?></h1>
  <?php if ($item): ?><p class="sub"><?= type_name($item['type']) ?> · id: <?= h($item['id']) ?> · <a href="../#<?= h(rawurlencode($item['id'])) ?>" target="_blank"><?= t('открыть на сайте') ?></a></p><?php endif; ?></div>
  <a class="btn" href="index.php">← <?= t('К списку') ?></a>
</div>
<?= flash() ?>

<section class="card fill">
  <h2><?= t('Заполнить автоматически') ?></h2>
  <div class="fill__bar">
    <select id="src">
      <?php foreach ($srcs as $s) { $ok = $s === 'wiki' || source_ready($s); echo '<option value="' . $s . '"' . ($ok ? '' : ' disabled') . '>' . h(source_name($s)) . ($ok ? '' : ' (' . t('нет ключа API') . ')') . '</option>'; } ?>
    </select>
    <input id="fq" type="search" value="<?= h(trim(($d['title'] ?? '') . ' ' . ($d['year'] ?? ''))) ?>" placeholder="<?= t('Название и год') ?>">
    <button class="btn btn--primary" type="button" id="fbtn"><?= t('Найти') ?></button>
    <?php if ($byId): ?><button class="btn" type="button" id="kpid" data-source="<?= h($byId['id']) ?>" title="<?= t('Загрузить по ID Кинопоиска из поля ниже') ?>"><?= t('По ID Кинопоиска') ?></button><?php endif; ?>
  </div>
  <p class="hint"><?= t('Найденные данные подставятся в форму. Проверьте их и нажмите «Сохранить».') . ' <a href="settings.php">' . t('Добавить источник') . '</a>' ?></p>
  <div id="fres" class="fres"></div>
</section>

<form method="post" enctype="multipart/form-data" class="card form" id="form">
  <?= csrf_field() ?>
  <div class="form__grid">
    <div class="poster-col">
      <div class="poster-prev<?= $d['wide'] ? ' is-wide' : '' ?>" id="pprev"><?= !empty($d['has_poster']) ? '<img src="../poster.php?id=' . rawurlencode($d['id']) . '&v=' . strtotime($d['updated_at']) . '" alt="">' : '<span>' . t('Нет постера') . '</span>' ?></div>
      <label><?= t('Загрузить файл') ?><input type="file" name="poster_file" accept="image/*"></label>
      <label><?= t('или ссылка на картинку') ?><input type="url" name="poster_url" id="poster_url" placeholder="https://..."></label>
      <?php if (!empty($d['has_poster'])): ?><label class="check"><input type="checkbox" name="poster_del" value="1"> <?= t('Удалить постер') ?></label><?php endif; ?>
      <label class="check"><input type="checkbox" name="wide" value="1" id="wide"<?= $d['wide'] ? ' checked' : '' ?>> <?= t('Широкая картинка (логотип)') ?></label>
    </div>
    <div class="fields">
      <div class="cols3">
        <label><?= t('Тип') ?><select name="type" id="f_type"><?php foreach (['movie', 'series', 'mini'] as $t) echo '<option value="' . $t . '"' . ($d['type'] === $t ? ' selected' : '') . '>' . type_name($t) . '</option>'; ?></select></label>
        <label><?= t('Год') ?><input type="number" name="year" id="f_year" min="1890" max="2100" value="<?= $v('year') ?>"></label>
        <label><?= t('Длительность, мин') ?><input type="number" name="runtime" id="f_runtime" min="0" value="<?= $v('runtime') ?>"></label>
      </div>
      <label><?= t('Название') ?><input name="title" id="f_title" required value="<?= $v('title') ?>"></label>
      <label><?= t('Оригинальное название') ?><input name="orig" id="f_orig" value="<?= $v('orig') ?>"></label>
      <div class="cols2">
        <div class="colls"><label for="coll0"><?= t('Коллекции') ?></label>
          <div id="collist"><?php foreach ($d['collections'] ?: [''] as $i => $c): ?><input name="collections[]" list="colls"<?= $i ? '' : ' id="coll0"' ?> value="<?= h($c) ?>" placeholder="<?= t('выберите или впишите новую') ?>" aria-label="<?= t('Коллекция') ?>"><?php endforeach; ?></div>
          <button class="btn btn--sm" type="button" id="colladd" title="<?= t('Добавить ещё одну коллекцию') ?>" aria-label="<?= t('Добавить ещё одну коллекцию') ?>">+</button></div>
        <label><?= t('Студия') ?><input name="studio" list="colls" value="<?= $v('studio') ?>" placeholder="<?= t('например, Студия Ghibli') ?>"></label>
      </div>
      <datalist id="colls"><?php foreach ($colls as $c) echo '<option value="' . h($c) . '">'; ?></datalist>
      <label><?= t('Описание') ?><textarea name="description" id="f_description" rows="7"><?= $v('description') ?></textarea></label>
      <fieldset><legend><?= t('Жанры каталога (для фильтра на сайте)') ?></legend>
        <div class="gchips" id="gchips"><?php foreach (array_keys(MAIN_GENRES) as $g) echo '<label class="gchip"><input type="checkbox" name="g[]" value="' . h($g) . '"' . (in_array($g, $d['g']) ? ' checked' : '') . '><span>' . h(t($g)) . '</span></label>'; ?></div>
        <label class="mt"><?= t('Другие жанры через запятую') ?><input name="g_extra" value="<?= h(implode(', ', $extraG)) ?>"></label>
      </fieldset>
      <label><?= t('Жанры из источника (для поиска)') ?><input name="genres" id="f_genres" value="<?= h(implode(', ', $d['genres'])) ?>"></label>
      <label><?= t('Режиссёры') ?><input name="directors" id="f_directors" value="<?= h(implode(', ', $d['directors'])) ?>"></label>
      <label><?= t('В ролях') ?><textarea name="cast" id="f_cast" rows="2"><?= h(implode(', ', $d['cast'])) ?></textarea></label>
      <label><?= t('Страны') ?><input name="countries" id="f_countries" value="<?= h(implode(', ', $d['countries'])) ?>"></label>
      <div class="cols3">
        <label<?= $hide('kp') ?>><?= t('ID Кинопоиска') ?><input name="kp" id="f_kp" value="<?= $v('kp') ?>"></label>
        <label<?= $hide('imdb') ?>>IMDb (tt…)<input name="imdb" id="f_imdb" value="<?= $v('imdb') ?>"></label>
        <label><?= t('Википедия') ?><input name="wiki" id="f_wiki" type="url" value="<?= $v('wiki') ?>"></label>
      </div>
      <div class="cols3"<?= $hide('kp_rating', 'imdb_rating') ?>>
        <label><?= t('Рейтинг Кинопоиска') ?><input type="number" name="kp_rating" id="f_kp_rating" min="0" max="10" step="0.1" value="<?= $v('kp_rating') ?>"></label>
        <label><?= t('Рейтинг IMDb') ?><input type="number" name="imdb_rating" id="f_imdb_rating" min="0" max="10" step="0.1" value="<?= $v('imdb_rating') ?>"></label>
      </div>
      <input type="hidden" name="tmdb" id="f_tmdb" value="<?= $v('tmdb') ?>"><input type="hidden" name="tmdb_at" id="f_tmdb_at" value="<?= $v('tmdb_at') ?>">
      <h3><?= t('Файлы на NAS') ?></h3>
      <label><?= t('Папка') ?><input name="path" value="<?= $v('path') ?>" placeholder="<?= h(nas_root() ?: '\\\\192.168.1.10\\Movies') ?>\..."></label>
      <label><?= t('Файл (для фильма из одного файла)') ?><input name="file" value="<?= $v('file') ?>"></label>
      <div class="cols3">
        <label><?= t('Размер, ГБ') ?><input name="size_gb" value="<?= $d['size'] ? h(number_format($d['size'] / 1e9, 2, '.', '')) : '' ?>"></label>
        <label><?= t('Файлов') ?><input type="number" name="files" min="0" value="<?= (int)$d['files'] ?>"></label>
        <label><?= t('Добавлено') ?><input type="date" name="added" value="<?= $v('added') ?>"></label>
      </div>
    </div>
  </div>

  <?php if ($d['seasons']): ?>
  <h3><?= t('Сезоны и серии') ?></h3>
  <?php foreach ($d['seasons'] as $s): ?>
    <details class="season"><summary><?= h(auto_name($s['name'])) ?> <span class="sub">· <?= count($s['eps']) ?></span></summary>
      <label><?= t('Название раздела') ?><input name="season[<?= (int)$s['id'] ?>]" value="<?= h(auto_name($s['name'])) ?>"></label>
      <div class="eps">
      <?php foreach ($s['eps'] as $e): ?>
        <div class="ep"><input class="ep__n" name="ep[<?= (int)$e['id'] ?>][n]" value="<?= h($e['num']) ?>" aria-label="<?= t('Номер') ?>">
          <input name="ep[<?= (int)$e['id'] ?>][t]" value="<?= h(auto_name($e['title'])) ?>" aria-label="<?= t('Название серии') ?>">
          <span class="ep__p" title="<?= h($e['path']) ?>"><?= h(basename(str_replace('\\', '/', $e['path']))) ?> · <?= fmt_size($e['size']) ?></span>
          <label class="check" title="<?= t('Удалить серию из каталога') ?>"><input type="checkbox" name="ep_del[<?= (int)$e['id'] ?>]" value="1"> <?= t('удалить') ?></label></div>
      <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; endif; ?>

  <div class="form__foot">
    <button class="btn btn--primary"><?= t('Сохранить') ?></button>
    <a class="btn" href="index.php"><?= t('Отмена') ?></a>
  </div>
</form>
<?php if ($item): ?>
<form method="post" class="danger-zone"<?= ask(t('Удалить карточку? Файлы на NAS не затрагиваются.')) ?>>
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn--danger"><?= t('Удалить карточку') ?></button>
</form>
<?php endif; ?>
<script src="edit.js?v=<?= rawurlencode(app_version()) ?>"></script>
<?php layout($item ? $item['title'] : t('Новая карточка'), ob_get_clean());
