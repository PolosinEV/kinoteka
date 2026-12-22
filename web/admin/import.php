<?php
// Импорт movies_list.csv: сравнение с базой и применение изменений
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/scan.php';
require_once __DIR__ . '/../lib/meta.php';
require_login();
set_time_limit(900);
ini_set('memory_limit', '512M');

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kinoteka_import_' . preg_replace('/\W/', '', session_id()) . '.csv';
$step = 'upload'; $err = null; $plan = null; $log = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['action'] ?? '') === 'upload') {
            if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) throw new RuntimeException(t('Файл не выбран или слишком большой для загрузки (upload_max_filesize в php.ini).'));
            move_uploaded_file($_FILES['csv']['tmp_name'], $tmp);
            $plan = build_plan(read_csv($tmp));
            $step = 'preview';
        } elseif (($_POST['action'] ?? '') === 'apply') {
            if (!is_file($tmp)) throw new RuntimeException(t('Файл импорта не найден, загрузите его заново.'));
            $plan = build_plan(read_csv($tmp));
            $log = apply_plan($plan, [
                'new' => $_POST['new'] ?? [], 'edit' => $_POST['edit'] ?? [], 'eps' => $_POST['eps'] ?? [],
                'del' => $_POST['del'] ?? [], 'deleps' => $_POST['deleps'] ?? [],
            ], !empty($_POST['autofill']));
            @unlink($tmp);
            $step = 'done';
        }
    } catch (Throwable $e) { $err = $e->getMessage(); $step = 'upload'; }
}

$kpOk = kp_available();
ob_start(); ?>
<div class="head"><div><h1><?= t('Импорт CSV') ?></h1><p class="sub"><?= t('Обновление каталога по свежей выгрузке movies_list.csv с NAS') ?></p></div></div>
<?php if ($err): ?><p class="msg msg--err"><?= h($err) ?></p><?php endif; ?>

<?php if ($step === 'upload'): ?>
<form method="post" enctype="multipart/form-data" class="card">
  <?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <h2><?= t('1. Выгрузите список файлов с NAS') ?></h2>
  <p><?= t('Откройте PowerShell на компьютере, где подключён NAS, и выполните:') ?></p>
  <pre class="code">$ext = '.mkv','.mp4','.avi','.m4v','.mov','.wmv','.ts','.m2ts','.iso','.mpg','.mpeg','.webm','.flv','.vob'
Get-ChildItem -LiteralPath '<?= h(cfg('nas_root')) ?>' -Recurse -File |
  Where-Object { $ext -contains $_.Extension.ToLower() } |
  Select-Object @{n='Path';e={$_.FullName}}, Length, LastWriteTime |
  Export-Csv "$env:USERPROFILE\Downloads\movies_list.csv" -NoTypeInformation -Encoding UTF8</pre>
  <h2><?= t('2. Загрузите файл') ?></h2>
  <div class="fill__bar"><input type="file" name="csv" accept=".csv,text/csv" required><button class="btn btn--primary"><?= t('Проверить изменения') ?></button></div>
  <p class="hint"><?= t('Сначала покажу, что изменится: новые фильмы и сериалы, новые серии, пропавшие файлы. В базу ничего не запишется, пока вы не подтвердите.') ?></p>
</form>

<?php elseif ($step === 'preview'):
  $nNew = count($plan['new_items']); $nEps = array_sum(array_map('count', $plan['new_eps'])); $nMis = count($plan['missing_items']); $nMisE = count($plan['missing_eps']);
  $bulk = $nMis > 0.3 * max(1, count($plan['titles'])); ?>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="action" value="apply">
  <p><?= t('Видеофайлов в выгрузке: %s. Новых карточек: %s, новых серий в существующих сериалах: %s, пропало карточек: %s, пропало серий: %s.', (int)$plan['rows'], "<b>$nNew</b>", "<b>$nEps</b>", "<b>$nMis</b>", "<b>$nMisE</b>") ?>
     <?= t('Размеры и число файлов существующих карточек обновятся автоматически.') ?></p>
  <?php if ($bulk): ?><p class="msg msg--err"><?= t('Пропала большая часть каталога. Похоже, выгрузка неполная (NAS был недоступен?). Удаление по умолчанию выключено.') ?></p><?php endif; ?>

  <?php if ($nNew): ?>
  <h2><?= t('Новые фильмы и сериалы') ?></h2>
  <p class="hint"><?= t('Проверьте название, год и тип. Снимите галочку, чтобы пропустить.') ?></p>
  <div class="imp">
  <?php foreach ($plan['new_items'] as $it): $k = $it['key']; ?>
    <div class="imp__row">
      <input type="checkbox" name="new[<?= $k ?>]" value="1" checked aria-label="<?= t('Добавить') ?>">
      <div class="imp__fields">
        <input name="edit[<?= $k ?>][title]" value="<?= h($it['title']) ?>" aria-label="<?= t('Название') ?>">
        <input name="edit[<?= $k ?>][year]" value="<?= h($it['year']) ?>" class="imp__year" placeholder="<?= t('год') ?>" aria-label="<?= t('Год') ?>">
        <select name="edit[<?= $k ?>][type]" aria-label="<?= t('Тип') ?>"><?php foreach (['movie', 'series', 'mini'] as $t) echo '<option value="' . $t . '"' . ($it['type'] === $t ? ' selected' : '') . '>' . type_name($t) . '</option>'; ?></select>
        <input name="edit[<?= $k ?>][collection]" value="<?= h($it['collection']) ?>" placeholder="<?= t('коллекция') ?>" aria-label="<?= t('Коллекция') ?>">
      </div>
      <div class="imp__path"><?= h($it['path']) ?> · <?= fmt_size($it['size']) ?> · <?= t('файлов: %s', (int)$it['files']) ?><?php if ($it['seasons']) echo ' · ' . h(implode(', ', array_map(fn($s) => auto_name($s['name']) . ' (' . count($s['eps']) . ')', $it['seasons']))); ?></div>
    </div>
  <?php endforeach; ?>
  </div>
  <label class="check mt"><input type="checkbox" name="autofill" value="1" checked> <?= t('Сразу заполнить описания и постеры') ?> (<?= $kpOk ? t('Кинопоиск') : t('Википедия') ?>)</label>
  <p class="hint"><?= t('Для каждой новой карточки возьмётся первый подходящий результат поиска. Если что-то подтянется неверно, поправьте в редакторе.') ?></p>
  <?php endif; ?>

  <?php if ($nEps): ?>
  <h2><?= t('Новые серии') ?></h2>
  <?php foreach ($plan['new_eps'] as $iid => $list): ?>
    <details class="season" open><summary><?= h($plan['titles'][$iid] ?? $iid) ?> <span class="sub">· +<?= count($list) ?></span></summary>
    <?php foreach ($list as $e): ?>
      <label class="check imp__ep"><input type="checkbox" name="eps[<?= $e['key'] ?>]" value="1" checked> <?= h(auto_name($e['season'])) ?> · <?= h(auto_name(ep_title($e['title'], $e['num'] ?? 0))) ?> <span class="sub"><?= h(basename(str_replace('\\', '/', $e['path']))) ?></span></label>
    <?php endforeach; ?></details>
  <?php endforeach; endif; ?>

  <?php if ($nMis): ?>
  <h2><?= t('Нет на диске') ?></h2>
  <p class="hint"><?= t('Этих карточек нет в выгрузке. Отметьте те, что нужно удалить из каталога.') ?></p>
  <?php foreach ($plan['missing_items'] as $it): ?>
    <label class="check imp__ep"><input type="checkbox" name="del[<?= h($it['id']) ?>]" value="1"<?= $bulk ? '' : ' checked' ?>> <?= h($it['title']) ?> <span class="sub"><?= h($it['file'] ?: $it['path']) ?></span></label>
  <?php endforeach; endif; ?>

  <?php if ($nMisE): ?>
  <h2><?= t('Пропавшие серии') ?></h2>
  <?php foreach ($plan['missing_eps'] as $e): ?>
    <label class="check imp__ep"><input type="checkbox" name="deleps[<?= (int)$e['id'] ?>]" value="1"<?= $bulk ? '' : ' checked' ?>> <?= h($e['item_title']) ?> · <?= h(auto_name($e['title'])) ?> <span class="sub"><?= h(basename(str_replace('\\', '/', $e['path']))) ?></span></label>
  <?php endforeach; endif; ?>

  <div class="form__foot"><button class="btn btn--primary"><?= t('Применить изменения') ?></button><a class="btn" href="import.php"><?= t('Отмена') ?></a></div>
</form>

<?php else: ?>
<div class="card">
  <h2><?= t('Готово') ?></h2>
  <p><?= t('Добавлено карточек: %s, новых серий: %s, удалено карточек: %s, удалено серий: %s.', "<b>$log[added]</b>", "<b>$log[eps]</b>", "<b>$log[deleted]</b>", "<b>$log[eps_deleted]</b>") ?>
  <?= $log['filled'] ? t('Заполнено автоматически: %s.', "<b>$log[filled]</b>") : '' ?></p>
  <?php if ($log['errors']): ?><p class="msg msg--err"><?= t('Не удалось заполнить: %s', h(implode('; ', $log['errors']))) ?></p><?php endif; ?>
  <p><a class="btn btn--primary" href="index.php?f=new"><?= t('Посмотреть новые карточки') ?></a> <a class="btn" href="../" target="_blank"><?= t('Открыть сайт') ?></a></p>
</div>
<?php endif;
layout('Импорт CSV', ob_get_clean());
