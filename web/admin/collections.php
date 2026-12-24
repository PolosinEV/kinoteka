<?php
// Коллекции: список, создание и массовый выбор карточек
require __DIR__ . '/_inc.php';
require_login();
$pdo = db();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null; // 0 — новая коллекция
$coll = ['id' => 0, 'name' => ''];
if ($id) {
    $st = $pdo->prepare('SELECT id, name FROM collections WHERE id = ?'); $st->execute([$id]);
    if (!$coll = $st->fetch()) { flash(t('Коллекция не найдена'), 'err'); header('Location: collections.php'); exit; }
}
$picked = $id ? coll_items($id) : [];
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id !== null) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete' && $id) {
        $pdo->beginTransaction();
        foreach ($picked as $x) coll_remove($x, $id);
        $pdo->prepare('DELETE FROM collections WHERE id = ?')->execute([$id]);
        $pdo->commit();
        bump(); flash(t('Коллекция «%s» удалена. Карточки остались в каталоге.', $coll['name'])); header('Location: collections.php'); exit;
    }
    $name = trim((string)($_POST['name'] ?? ''));
    $want = json_decode((string)($_POST['ids'] ?? ''), true);
    $st = $pdo->prepare('SELECT 1 FROM collections WHERE name = ? AND id <> ?'); $st->execute([$name, $id]);
    if ($name === '' || mb_strlen($name) > 190) $err = t('Введите название до 190 символов.');
    elseif (!is_array($want)) $err = t('Список карточек не получен, попробуйте ещё раз.');
    elseif ($st->fetchColumn()) $err = t('Коллекция с таким названием уже есть. Откройте её в списке.');
    else {
        $pdo->beginTransaction();
        if ($id) $pdo->prepare('UPDATE collections SET name = ? WHERE id = ?')->execute([$name, $id]);
        else { $pdo->prepare('INSERT INTO collections (name) VALUES (?)')->execute([$name]); $id = (int)$pdo->lastInsertId(); }
        foreach (array_diff($picked, $want) as $x) coll_remove($x, $id);
        foreach (array_diff($want, $picked) as $x) coll_add((string)$x, $id);
        $pdo->commit();
        bump(); flash(t('Коллекция «%s» сохранена. Карточек: %s.', $name, count(coll_items($id)))); header('Location: collections.php'); exit;
    }
    $coll['name'] = $name; if (is_array($want)) $picked = $want;
}

ob_start();
if ($id === null):
    $rows = $pdo->query('SELECT c.id, c.name, (SELECT COUNT(*) FROM items i WHERE i.collection_id = c.id OR i.studio_id = c.id
        OR EXISTS (SELECT 1 FROM item_collections x WHERE x.item_id = i.id AND x.collection_id = c.id)) AS n FROM collections c ORDER BY c.name COLLATE utf8mb4_unicode_ci')->fetchAll(); ?>
<div class="head"><div><h1><?= t('Каталог') ?></h1><p class="sub"><?= t('Всего %s. Пустые на сайте не показываются.', count($rows)) ?></p></div>
  <a class="btn btn--primary" href="collections.php?id=0">+ <?= t('Новая коллекция') ?></a></div>
<?= tabs() ?>
<?= flash() ?>
<div class="table">
<?php foreach ($rows as $r): ?>
  <div class="row row--coll"><div class="row__main"><a class="row__title" href="collections.php?id=<?= (int)$r['id'] ?>"><?= h($r['name']) ?></a>
    <div class="row__meta"><?= t('Карточек: %s', (int)$r['n']) ?></div></div>
    <div class="row__act"><a class="btn btn--sm" href="collections.php?id=<?= (int)$r['id'] ?>"><?= t('Изменить') ?></a></div></div>
<?php endforeach; ?>
</div>
<?php else:
    $items = $pdo->query('SELECT i.id, i.type, i.title, i.orig, i.year, i.wide, UNIX_TIMESTAMP(i.updated_at) AS v, (p.item_id IS NOT NULL) AS has_poster
        FROM items i LEFT JOIN posters p ON p.item_id = i.id ORDER BY i.title')->fetchAll();
    $on = array_flip($picked); ?>
<div class="head"><div><h1><?= $id ? h($coll['name']) : t('Новая коллекция') ?></h1><p class="sub"><?= t('Отметьте карточки, которые входят в коллекцию') ?></p></div>
  <a class="btn" href="collections.php">← <?= t('К списку') ?></a></div>
<?php if ($err): ?><p class="msg msg--err"><?= h($err) ?></p><?php endif; ?>
<form method="post" class="card" id="cform">
  <?= csrf_field() ?><input type="hidden" name="ids">
  <label><?= t('Название') ?><input name="name" required maxlength="190" value="<?= h($coll['name']) ?>" placeholder="<?= t('например, Гарри Поттер') ?>"></label>
  <div class="fill__bar pick__bar">
    <input type="search" id="cq" placeholder="<?= t('Найти по названию или году') ?>" aria-label="<?= t('Найти карточку') ?>">
    <label class="check"><input type="checkbox" id="conly"> <?= t('Только выбранные') ?></label>
    <button type="button" class="btn btn--sm" id="call"><?= t('Отметить найденные') ?></button>
    <button type="button" class="btn btn--sm" id="cnone"><?= t('Снять с найденных') ?></button>
  </div>
  <div class="pick" id="pick">
  <?php foreach ($items as $r): ?>
    <label class="pick__item" data-s="<?= h(mb_strtolower($r['title'] . ' ' . $r['orig'] . ' ' . $r['year'])) ?>"><input type="checkbox" value="<?= h($r['id']) ?>"<?= isset($on[$r['id']]) ? ' checked' : '' ?>>
      <span class="thumb<?= $r['wide'] ? ' thumb--wide' : '' ?>"><?= $r['has_poster'] ? '<img loading="lazy" src="../poster.php?id=' . rawurlencode($r['id']) . '&v=' . $r['v'] . '" alt="">' : '<span class="noimg"></span>' ?></span>
      <span class="pick__t"><b><?= h($r['title']) ?></b><small><?= $r['year'] ? (int)$r['year'] . ' · ' : '' ?><?= type_name($r['type']) ?></small></span></label>
  <?php endforeach; ?>
  </div>
  <div class="form__foot pick__foot"><button class="btn btn--primary"><?= t('Сохранить') ?></button><a class="btn" href="collections.php"><?= t('Отмена') ?></a><span class="sub" id="ccount"></span></div>
</form>
<?php if ($id): ?>
<form method="post" class="danger-zone"<?= ask(t('Удалить коллекцию? Карточки останутся в каталоге.')) ?>>
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn--danger"><?= t('Удалить коллекцию') ?></button>
</form>
<?php endif; ?>
<script src="collections.js?v=<?= rawurlencode(app_version()) ?>"></script>
<?php endif;
layout('Коллекции', ob_get_clean());
