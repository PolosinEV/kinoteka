<?php
// Импорт movies_list.csv: сравнение с базой и применение изменений
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/scan.php';
require_once __DIR__ . '/../lib/meta.php';
require_login();
set_time_limit(900);
ini_set('memory_limit', '512M');

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kinoteka_import_' . preg_replace('/\W/', '', session_id()) . '.csv';
$step = 'upload'; $err = null; $found = ''; $sample = ''; $plan = null; $log = null; $moved = 0; $old = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['action'] ?? '') === 'upload') {
            if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) throw new RuntimeException(t('Файл не выбран или слишком большой для загрузки (upload_max_filesize в php.ini).'));
            move_uploaded_file($_FILES['csv']['tmp_name'], $tmp);
            $plan = build_plan(read_csv($tmp));
            $files = array_column(read_csv($tmp), 'full');
            // ни один файл не лежит в указанной папке: адрес не задан или не совпал
            $step = $files && !$plan['inside'] ? 'root' : 'preview';
            if ($step === 'root') { $found = guess_root($files); $sample = $files[0]; }
            elseif (($old = moved_from(read_csv($tmp), nas_root())) !== '') $step = 'move';
        } elseif (($_POST['action'] ?? '') === 'root') {
            $new = nas_root_clean((string)($_POST['root'] ?? '')); $go = !empty($_POST['go']);
            if (!isset($_POST['same']) && !$go && root_question($old = nas_root(), $new)) $step = 'move';
            else { $moved = root_apply(); $new = nas_root(); }
            if ($go) {
                if (!is_file($tmp)) throw new RuntimeException(t('Файл импорта не найден, загрузите его заново.'));
                $rows = read_csv($tmp); $plan = build_plan($rows);
                $step = !isset($_POST['same']) && ($old = moved_from($rows, $new)) !== '' ? 'move' : 'preview';
            }
        } elseif (($_POST['action'] ?? '') === 'apply') {
            if (!is_file($tmp)) throw new RuntimeException(t('Файл импорта не найден, загрузите его заново.'));
            $plan = build_plan(read_csv($tmp));
            $in = json_decode((string)($_POST['packed'] ?? ''), true) ?: $_POST; // форма приходит одним полем: PHP принимает не больше 1000 полей
            $log = apply_plan($plan, [
                'new' => $in['new'] ?? [], 'edit' => $in['edit'] ?? [], 'eps' => $in['eps'] ?? [],
                'del' => $in['del'] ?? [], 'deleps' => $in['deleps'] ?? [],
            ], !empty($in['autofill']));
            @unlink($tmp);
            $step = 'done';
        }
    } catch (Throwable $e) { $err = $e->getMessage(); $step = 'upload'; }
}

ob_start(); ?>
<div class="head"><div><h1><?= t('Импорт CSV') ?></h1><p class="sub"><?= t('Обновление каталога по свежей выгрузке movies_list.csv с NAS') ?></p></div></div>
<?php if ($err): ?><p class="msg msg--err"><?= h($err) ?></p><?php endif; ?>

<?php if ($moved): ?><p class="msg msg--ok"><?= t('Адрес заменён в карточках: %s.', $moved) ?></p><?php endif; ?>

<?php if ($step === 'move'): echo move_form($old, $new ?? nas_root(), !empty($plan)); ?>

<?php elseif ($step === 'root'): ?>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="go" value="1">
  <h2><?= t('Проверьте папку с фильмами') ?></h2>
  <p><?= nas_root() === '' ? t('Адрес папки ещё не указан.') : t('В настройках указана папка %s, но в списке таких файлов нет.', '<b>' . h(nas_root()) . '</b>') ?> <?= $found !== '' ? t('Адрес ниже взят из вашего файла. Если он верный, нажмите кнопку.') : '' ?></p>
  <p class="hint"><?= t('Пример файла из списка: %s', h($sample)) ?></p>
  <?= root_field($found, t('Сохранить и продолжить')) ?>
</form>

<?php elseif ($step === 'upload'): $root = nas_root(); ?>
<form method="post" class="card">
  <?= csrf_field() ?>
  <h2><?= t('Папка с фильмами') ?></h2>
  <?= root_field($root, t('Сохранить')) ?>
</form>
<form method="post" enctype="multipart/form-data" class="card">
  <?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <h2><?= t('1. Выгрузите список файлов с NAS') ?></h2>
  <?php if ($root === ''): ?><p class="msg msg--err"><?= t('Сначала укажите папку с фильмами: её адрес попадёт в команду.') ?></p><?php else: ?>
  <p><?= t('Откройте PowerShell на компьютере, где подключён NAS, и выполните:') ?></p>
  <pre class="code">$ext = '.mkv','.mp4','.avi','.m4v','.mov','.wmv','.ts','.m2ts','.iso','.mpg','.mpeg','.webm','.flv','.vob'
Get-ChildItem -LiteralPath '<?= h(str_replace("'", "''", $root) . (str_ends_with($root, ':') ? '\\' : '')) ?>' -Recurse -File |
  Where-Object { $ext -contains $_.Extension.ToLower() } |
  Select-Object @{n='Path';e={$_.FullName}}, Length, LastWriteTime |
  Export-Csv "$env:USERPROFILE\Downloads\movies_list.csv" -NoTypeInformation -Encoding UTF8</pre>
  <?php endif; ?>
  <h2><?= t('2. Загрузите файл') ?></h2>
  <div class="fill__bar"><input type="file" name="csv" accept=".csv,text/csv" required><button class="btn btn--primary"><?= t('Проверить изменения') ?></button></div>
  <p class="hint"><?= t('Сначала покажу, что изменится: новые фильмы и сериалы, новые серии, пропавшие файлы. В базу ничего не запишется, пока вы не подтвердите.') ?></p>
</form>

<?php elseif ($step === 'preview'):
  $nNew = count($plan['new_items']); $nEps = array_sum(array_map('count', $plan['new_eps'])); $nMis = count($plan['missing_items']); $nMisE = count($plan['missing_eps']);
  // примеры из установщика не в счёт: их файлов на NAS никогда не было
  $bulk = $nMis - $plan['samples'] > 0.3 * max(1, count($plan['titles']) - $plan['other'] - $plan['samples']); ?>
<form method="post" class="card" id="apply">
  <?= csrf_field() ?><input type="hidden" name="action" value="apply">
  <p><?= t('Видеофайлов в выгрузке: %s. Новых карточек: %s, новых серий в существующих сериалах: %s, пропало карточек: %s, пропало серий: %s.', (int)$plan['rows'], "<b>$nNew</b>", "<b>$nEps</b>", "<b>$nMis</b>", "<b>$nMisE</b>") ?>
     <?= t('Размеры и число файлов существующих карточек обновятся автоматически.') ?></p>
  <?php if ($plan['outside']): ?><p class="msg msg--err"><?= t('Файлов вне папки %s: %s. Они пропущены, например: %s', h(nas_root()), count($plan['outside']), h($plan['outside'][0])) ?></p><?php endif; ?>
  <?php if ($plan['other']): ?><p class="hint"><?= t('Карточек вне папки %s: %s. Этот импорт их не удалит.', h(nas_root()), $plan['other']) ?></p><?php endif; ?>
  <?php if ($bulk): ?><p class="msg msg--err"><?= t('Пропала большая часть каталога. Похоже, выгрузка неполная (NAS был недоступен?). Удаление по умолчанию выключено.') ?></p><?php endif; ?>

  <?php if ($nNew): ?>
  <h2><?= t('Новые фильмы и сериалы') ?></h2>
  <p class="hint"><?= t('Проверьте название, год и тип. Снимите галочку, чтобы пропустить.') ?></p>
  <div class="fill__bar" style="margin:10px 0">
    <button type="button" class="btn" data-all="1"><?= t('Выбрать все') ?></button><button type="button" class="btn" data-all=""><?= t('Снять все') ?></button>
  </div>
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
  <label class="check mt"><input type="checkbox" name="autofill" value="1"<?= $nNew > 50 ? '' : ' checked' ?>> <?= t('Сразу заполнить описания и постеры') ?> (<?= h(source_name(default_source())) ?>)</label>
  <p class="hint"><?= t('Для каждой новой карточки возьмётся первый подходящий результат поиска. Если что-то подтянется неверно, поправьте в редакторе.') ?><?php if ($nNew > 50) echo ' ' . t('Новых карточек много, поэтому заполнение выключено: оно займёт много времени и может упереться в дневной лимит источника.'); ?></p>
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
    <label class="check imp__ep"><input type="checkbox" name="del[<?= h($it['id']) ?>]" value="1"<?= $bulk || !empty($it['sample']) ? '' : ' checked' ?>> <?= h($it['title']) ?> <span class="sub"><?= h($it['file'] ?: $it['path']) ?></span></label>
  <?php endforeach; endif; ?>

  <?php if ($nMisE): ?>
  <h2><?= t('Пропавшие серии') ?></h2>
  <?php foreach ($plan['missing_eps'] as $e): ?>
    <label class="check imp__ep"><input type="checkbox" name="deleps[<?= (int)$e['id'] ?>]" value="1"<?= $bulk ? '' : ' checked' ?>> <?= h($e['item_title']) ?> · <?= h(auto_name($e['title'])) ?> <span class="sub"><?= h(basename(str_replace('\\', '/', $e['path']))) ?></span></label>
  <?php endforeach; endif; ?>

  <div class="form__foot pick__foot" style="flex-wrap:wrap"><button class="btn btn--primary"><?= t('Применить изменения') ?></button><a class="btn" href="import.php"><?= t('Отмена') ?></a><?php if ($nNew): ?><span class="sub" id="pickbar" aria-live="polite" style="margin:0"><?= t('Выбрано: %s из %s', '<b id="picked">' . $nNew . '</b>', $nNew) ?></span><?php endif; ?></div>
</form>

<script>
// Все поля формы — одним, иначе PHP отбросит всё после первой тысячи
const boxes = [...document.querySelectorAll('.imp__row > [type=checkbox]')], picked = document.getElementById('picked');
const count = () => { if (picked) picked.textContent = boxes.filter(b => b.checked).length; };
document.querySelectorAll('[data-all]').forEach(b => b.onclick = () => { boxes.forEach(x => x.checked = !!b.dataset.all); count(); });
boxes.forEach(b => b.onchange = count);
addEventListener('pageshow', count);
document.getElementById('apply').addEventListener('submit', e => {
  const f = e.target, d = {};
  for (const [k, v] of new FormData(f)) {
    const p = k.replaceAll(']', '').split('['); let o = d;
    p.slice(0, -1).forEach(x => o = o[x] ??= {}); o[p.at(-1)] = v;
  }
  const h = document.createElement('input'); h.type = 'hidden'; h.name = 'packed'; h.value = JSON.stringify(d);
  f.querySelectorAll('input,select').forEach(x => { if (x.type !== 'hidden') x.disabled = true; });
  f.append(h);
});
</script>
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
