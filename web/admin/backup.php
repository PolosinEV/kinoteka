<?php
// Резервная копия базы и восстановление
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/backup.php';
require_login();
set_time_limit(900);

if (isset($_GET['download'])) {
    $tmp = tempnam(sys_get_temp_dir(), 'kin');
    try { backup_create($tmp); }
    catch (Throwable $e) { @unlink($tmp); flash(t('Копия не создана.') . ' ' . $e->getMessage(), 'err'); header('Location: backup.php'); exit; }
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="kinoteka-backup-' . date('Y-m-d_H-i') . '.json.gz"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    unlink($tmp); exit;
}
if (pending_migrations()) { header('Location: update.php'); exit; }

$limit = min(array_map(fn($k) => ini_parse_quantity_safe((string)ini_get($k)), ['upload_max_filesize', 'post_max_size']));
function ini_parse_quantity_safe(string $v): int {
    $n = (int)$v;
    if ($n <= 0) return PHP_INT_MAX;
    return $n * (['k' => 1 << 10, 'm' => 1 << 20, 'g' => 1 << 30][strtolower(substr(trim($v), -1))] ?? 1);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $big = t('Файл не выбран или больше разрешённого размера. Увеличьте upload_max_filesize и post_max_size в php.ini и перезапустите Apache.');
    if (!$_POST) { flash($big, 'err'); header('Location: backup.php'); exit; } // PHP отбросил слишком большой запрос
    csrf_check();
    try {
        $f = $_FILES['backup']['tmp_name'] ?? '';
        if ($f === '' || !is_uploaded_file($f)) throw new RuntimeException($big);
        $head = backup_restore($f);
        bump();
        $n = db()->query('SELECT COUNT(*) FROM items')->fetchColumn();
        flash(t('База восстановлена из копии от %s. Карточек: %s.', $head['created'], $n) . (array_filter(array_keys(sources()), fn($k) => !source_ready($k)) ? ' ' . t('Введите ключи источников в настройках.') : ''));
    } catch (Throwable $e) { flash(t('База не изменена.') . ' ' . $e->getMessage(), 'err'); }
    header('Location: backup.php'); exit;
}
ob_start(); ?>
<div class="head"><div><h1><?= t('Настройки') ?></h1><p class="sub"><?= t('Карточки, постеры, коллекции, избранное и источники в одном файле') ?></p></div></div>
<?= tabs() ?>
<?= flash() ?>
<section class="card">
  <h2><?= t('Скачать копию') ?></h2>
  <p><?= t('Храните файл не на том же диске, где работает сайт. Источники данных входят в копию без ключей. Ключи и настройки из config.php в неё не входят.') ?></p>
  <a class="btn btn--primary" href="backup.php?download=1"><?= t('Скачать копию базы') ?></a>
</section>
<form method="post" enctype="multipart/form-data" class="card"<?= ask(t('Заменить все текущие данные содержимым копии?')) ?>>
  <?= csrf_field() ?>
  <h2><?= t('Восстановить из копии') ?></h2>
  <p><?= t('Текущие карточки, коллекции и избранное будут заменены. Если с файлом что-то не так, база останется прежней.') ?></p>
  <div class="fill__bar"><input type="file" name="backup" accept=".gz" required><button class="btn btn--danger"><?= t('Восстановить') ?></button></div>
  <?php if ($limit < PHP_INT_MAX): ?><p class="hint"><?= t('Сервер принимает файлы до %d МБ.', $limit / (1 << 20)) ?></p><?php endif; ?>
</form>
<?php layout('Бэкап', ob_get_clean());
