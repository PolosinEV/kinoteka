<?php
// Список карточек
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/update.php';
require_once __DIR__ . '/../lib/meta.php';
require_login();
$pdo = db();

if (($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $pdo->prepare("DELETE FROM items WHERE id = ?")->execute([$_POST['id']]);
    bump();
    flash(t('Карточка удалена'));
    header('Location: index.php?' . http_build_query(array_intersect_key($_GET, array_flip(['q', 'type', 'f'])))); exit;
}

$q = trim($_GET['q'] ?? ''); $type = $_GET['type'] ?? ''; $f = $_GET['f'] ?? '';
$where = []; $args = [];
if ($q !== '') { $where[] = '(i.title LIKE ? OR i.orig LIKE ? OR i.path LIKE ? OR c.name LIKE ? OR EXISTS (SELECT 1 FROM item_collections x JOIN collections xc ON xc.id = x.collection_id WHERE x.item_id = i.id AND xc.name LIKE ?))'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%"); }
if (in_array($type, ['movie', 'series', 'mini'])) { $where[] = 'i.type = ?'; $args[] = $type; }
if ($f === 'noposter') $where[] = 'p.item_id IS NULL';
if ($f === 'norating') $where[] = 'i.kp_rating IS NULL AND i.imdb_rating IS NULL';
if ($f === 'nodesc') $where[] = "(i.description IS NULL OR i.description = '')";
$sql = "SELECT i.id, i.type, i.title, i.orig, i.year, i.size, i.files, i.episodes, i.added, i.wide, i.kp_rating, i.imdb_rating, UNIX_TIMESTAMP(i.updated_at) AS v, CONCAT_WS(', ', c.name, (SELECT GROUP_CONCAT(xc.name ORDER BY x.pos SEPARATOR ', ') FROM item_collections x JOIN collections xc ON xc.id = x.collection_id WHERE x.item_id = i.id)) AS collection, (p.item_id IS NOT NULL) AS has_poster,
        (i.description IS NOT NULL AND i.description <> '') AS has_desc
    FROM items i LEFT JOIN collections c ON c.id = i.collection_id LEFT JOIN posters p ON p.item_id = i.id"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ($f === 'new' ? ' ORDER BY i.updated_at DESC LIMIT 60' : ' ORDER BY i.title');
$st = $pdo->prepare($sql); $st->execute($args); $rows = $st->fetchAll();
$tot = $pdo->query("SELECT COUNT(*) n, SUM(type='movie') m, SUM(type='series') s, SUM(type='mini') mi FROM items")->fetch();

$sel = fn($name, $opts, $cur) => '<select name="' . $name . '" onchange="this.form.submit()">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '"' . ($cur === (string)$k ? ' selected' : '') . '>' . $v . '</option>', array_keys($opts), $opts)) . '</select>';
ob_start(); ?>
<div class="head">
  <div><h1><?= t('Каталог') ?></h1><p class="sub"><?= t('Всего %d: фильмов %d, сериалов %d, мини-сериалов %d', $tot['n'], $tot['m'], $tot['s'], $tot['mi']) ?></p></div>
  <a class="btn btn--primary" href="edit.php">+ <?= t('Новая карточка') ?></a>
</div>
<?= tabs() ?>
<?= flash() ?>
<?php if (($u = update_info())['new']): ?><p class="msg msg--ok"><a href="update.php"><?= t('Вышла версия %s', h($u['version'])) ?></a></p><?php endif; ?>
<form class="filters" method="get">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="<?= t('Название, папка, коллекция') ?>">
  <?= $sel('type', ['' => t('Все типы'), 'movie' => t('Фильмы'), 'series' => t('Сериалы'), 'mini' => t('Мини-сериалы')], $type) ?>
  <?= $sel('f', ['' => t('Без фильтра'), 'noposter' => t('Без постера'), 'nodesc' => t('Без описания'), ...(source_with('ratings') || $f === 'norating' ? ['norating' => t('Без рейтинга')] : []), 'new' => t('Недавно изменённые')], $f) ?>
  <button class="btn"><?= t('Найти') ?></button>
</form>
<p class="sub"><?= t('Найдено: %s', count($rows)) ?></p>
<div class="table">
<?php foreach ($rows as $r): ?>
  <div class="row">
    <a class="thumb<?= $r['wide'] ? ' thumb--wide' : '' ?>" href="edit.php?id=<?= rawurlencode($r['id']) ?>"><?= $r['has_poster'] ? '<img loading="lazy" src="../poster.php?id=' . rawurlencode($r['id']) . '&v=' . $r['v'] . '" alt="">' : '<span class="noimg"></span>' ?></a>
    <div class="row__main">
      <a class="row__title" href="edit.php?id=<?= rawurlencode($r['id']) ?>"><?= h($r['title']) ?></a>
      <div class="row__meta"><span class="tag tag--<?= $r['type'] ?>"><?= type_name($r['type']) ?></span><?= $r['year'] ? ' ' . (int)$r['year'] : '' ?>
        <?= $r['collection'] ? ' · ' . h($r['collection']) : '' ?> · <?= fmt_size($r['size']) ?><?= $r['type'] !== 'movie' ? ' · ' . t('серий: %d', $r['episodes']) : '' ?> · <?= t('добавлено %s', fmt_date($r['added'])) ?><?= $r['kp_rating'] ? ' · ' . t('Кинопоиск') . ' ' . fmt_num($r['kp_rating'], 1) : '' ?><?= $r['imdb_rating'] ? ' · IMDb ' . fmt_num($r['imdb_rating'], 1) : '' ?>
        <?= !$r['has_desc'] ? ' · <b class="warn">' . t('нет описания') . '</b>' : '' ?><?= !$r['has_poster'] ? ' · <b class="warn">' . t('нет постера') . '</b>' : '' ?></div>
    </div>
    <div class="row__act">
      <a class="btn btn--sm" href="edit.php?id=<?= rawurlencode($r['id']) ?>"><?= t('Изменить') ?></a>
      <form method="post"<?= ask(t('Удалить карточку «%s»? Файлы на NAS не затрагиваются.', $r['title'])) ?>>
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($r['id']) ?>">
        <button class="btn btn--sm btn--danger"><?= t('Удалить') ?></button></form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php layout('Карточки', ob_get_clean());
