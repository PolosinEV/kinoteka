<?php
// Версия программы и обновление структуры базы
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/update.php';
require_once __DIR__ . '/../lib/source.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    set_time_limit(900);
    $act = $_POST['action'] ?? '';
    if ($act === 'check') update_info(true);
    elseif ($act === 'site') {
        try { $u = update_info(true); update_apply($u); flash(t('Кинотека обновлена до версии %s', $u['version'])); }
        catch (Throwable $e) { flash(t('Кинотека не обновлена.') . ' ' . $e->getMessage(), 'err'); }
    }
    else try { $done = run_migrations(); if ($done) bump(); flash($done ? t('База обновлена: %s', implode(', ', $done)) : t('База уже обновлена')); }
    catch (Throwable $e) { flash(t('Обновление остановлено.') . ' ' . $e->getMessage(), 'err'); }
    header('Location: update.php'); exit;
}
$pend = pending_migrations();
$u = $pend ? null : update_info();
ob_start(); ?>
<div class="head"><div><h1><?= t('Настройки') ?></h1><p class="sub"><?= t('Кинотека') ?> <?= h(app_version()) ?> · <?= t('структура базы %s', schema_version()) ?></p></div></div>
<?= tabs() ?>
<?= flash() ?>
<form method="post" class="card">
<?php if ($pend): ?>
  <?= csrf_field() ?>
  <h2><?= t('Нужно обновить базу') ?></h2>
  <p><?= t('Файлы программы новее базы. Будут выполнены: %s.', h(implode(', ', array_map('basename', $pend)))) ?></p>
  <p class="hint"><?= t('Перед обновлением скачайте копию базы.') ?></p>
  <div class="form__foot"><a class="btn" href="backup.php?download=1"><?= t('Скачать копию базы') ?></a><button class="btn btn--primary"><?= t('Обновить базу') ?></button></div>
<?php else: ?>
  <h2><?= t('База в порядке') ?></h2>
  <p><?= t('Обновление не требуется.') ?></p>
<?php endif; ?>
</form>
<?php if ($u): ?>
<form method="post" class="card">
  <?= csrf_field() ?>
<?php if ($u['new']): ?>
  <h2><?= t('Вышла версия %s', h($u['version'])) ?></h2>
  <?php if (by_installer()): ?>
  <p><?= t('Скачайте новый установщик и запустите его на этом компьютере. Данные и настройки сохранятся.') ?></p>
  <?php elseif (!empty($u['zip'])): ?>
  <p><?= t('Файлы сайта заменятся новыми. Настройки сохранятся, прежние файлы и копия базы останутся в папке backups.') ?></p>
  <?php endif; ?>
  <div class="form__foot"><a class="btn" href="<?= h($u['page']) ?>" target="_blank" rel="noopener"><?= t('Что нового') ?></a>
  <?php if (by_installer()): ?><a class="btn btn--primary" href="<?= h($u['exe']) ?>"><?= t('Скачать установщик') ?></a>
  <?php elseif (!empty($u['zip'])): ?><button class="btn btn--primary" name="action" value="site"><?= t('Обновить Кинотеку') ?></button><?php endif; ?></div>
<?php else: ?>
  <h2><?= isset($u['error']) ? t('Не удалось проверить новую версию') : t('Установлена последняя версия') ?></h2>
  <p class="hint"><?= isset($u['error']) ? h($u['error']) : t('Кинотека проверяет новую версию раз в сутки.') ?></p>
  <div class="form__foot"><button class="btn" name="action" value="check"><?= t('Проверить сейчас') ?></button></div>
<?php endif; ?>
</form>
<?php endif; ?>
<div class="card credits">
  <h2><?= t('Источники данных') ?></h2>
  <p><a href="https://<?= lang() ?>.wikipedia.org" target="_blank" rel="noopener"><?= t('Википедия') ?></a>, <a href="https://www.wikidata.org" target="_blank" rel="noopener"><?= t('Викиданные') ?></a></p>
  <?= source_credits() ?>
</div>
<?php
layout('О программе', ob_get_clean());
