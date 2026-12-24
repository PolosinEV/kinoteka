<?php
// Настройки: источники данных, их ключи, обновление рейтингов и карточек
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/meta.php';
require_once __DIR__ . '/../lib/scan.php';
require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $k = is_string($_POST['k'] ?? null) ? $_POST['k'] : ''; $a = $_POST['action'] ?? ''; $to = '';
    if ($a === 'root') {
        try {
            $new = nas_root_clean((string)($_POST['root'] ?? ''));
            if (!isset($_POST['same']) && root_question(nas_root(), $new)) $to = '?root=' . rawurlencode($new);
            else { $n = root_apply(); flash($n ? t('Адрес заменён в карточках: %s.', $n) : t('Папка с фильмами сохранена.')); }
        }
        catch (RuntimeException $e) { flash($e->getMessage(), 'err'); }
    } elseif ($a === 'add') {
        try {
            $f = $_FILES['source']['tmp_name'] ?? '';
            if (!$f || !is_uploaded_file($f)) throw new RuntimeException(t('Файл не выбран.'));
            $s = source_parse((string)file_get_contents($f));
            $pdo->prepare('REPLACE INTO settings (k, v) VALUES (?, ?)')->execute(['source_' . $s['id'], json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            bump(); // приложение перечитает подписи источников
            flash(t('Источник «%s» добавлен.', source_text($s['name'])) . (empty($s['auth']) || api_key($s['id']) !== '' ? '' : ' ' . t('Остался один шаг: ввести ключ.')));
            $to = '#src-' . $s['id'];
        } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); }
    } elseif (isset(sources()[$k])) {
        $v = trim((string)($_POST['key'] ?? ''));
        if ($a === 'del') {
            $n = source_name($k);
            $pdo->prepare('DELETE FROM settings WHERE k IN (?, ?)')->execute(['source_' . $k, $k . '_api_key']);
            bump();
            flash(t('Источник «%s» удалён.', $n));
        } elseif (!preg_match('/^[\x21-\x7e]{8,1000}$/', $v)) flash(t('Вставьте ключ целиком, без пробелов.'), 'err');
        else {
            $pdo->prepare('REPLACE INTO settings (k, v) VALUES (?, ?)')->execute([$k . '_api_key', $v]);
            flash(t('Ключ сохранён.'));
            $to = '?check=' . $k . '#src-' . $k; // сразу проверим новый ключ
        }
    }
    header('Location: settings.php' . $to); exit;
}

$n = $pdo->query("SELECT COUNT(*) n, SUM(kp_rating IS NOT NULL OR imdb_rating IS NOT NULL) rated, SUM(kp IS NULL AND imdb IS NULL) noid,
    SUM(tmdb IS NOT NULL) tmdb, SUM(tmdb IS NOT NULL AND (tmdb_at IS NULL OR tmdb_at < CURDATE() - INTERVAL 5 MONTH)) old FROM items")->fetch();
$rate = source_with('ratings'); $fresh = source_with('refresh');
ob_start(); ?>
<div class="head"><div><h1><?= t('Настройки') ?></h1><p class="sub"><?= t('Папка с фильмами, источники описаний и рейтингов') ?></p></div></div>
<?= tabs() ?>
<?= flash() ?>
<?php if (is_string($_GET['root'] ?? null) && root_question(nas_root(), $_GET['root'])) { echo move_form(nas_root(), $_GET['root']); layout(t('Настройки'), ob_get_clean()); exit; } ?>
<form method="post" class="card">
  <?= csrf_field() ?>
  <h2><?= t('Папка с фильмами') ?></h2>
  <?= root_field(nas_root(), t('Сохранить')) ?>
  <p class="hint"><?= t('Если адрес папки изменился, сайт предложит заменить его в карточках. Фильмы с другого NAS добавляются так же: укажите его папку и загрузите её список.') ?></p>
</form>

<form method="post" enctype="multipart/form-data" class="card" id="add">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <h2><?= t('Источники данных') ?></h2>
  <p><?= t('Википедия уже работает, ключ ей не нужен. Другие источники можно добавить самостоятельно: выберите файл источника с расширением .json.') ?></p>
  <input type="file" name="source" id="source" accept=".json,application/json" hidden>
  <button class="btn btn--primary" type="button" id="pick"><?= t('Добавить источник') ?></button>
  <p class="hint"><?= t('Добавляйте только файлы, которым доверяете. У каждого источника свои правила использования.') ?></p>
</form>

<?php foreach (sources() as $k => $s): $key = api_key($k); $steps = (array)source_text($s['key_steps'] ?? []); ?>
<form method="post" class="card src" id="src-<?= h($k) ?>" data-key="<?= h($k) ?>">
  <?= csrf_field() ?><input type="hidden" name="k" value="<?= h($k) ?>">
  <div class="src__head"><h2><?= h(source_name($k)) ?></h2><button class="btn btn--danger btn--sm" name="action" value="del" data-ask="<?= t('Удалить источник и его ключ? Карточки останутся в каталоге.') ?>"><?= t('Удалить') ?></button></div>
  <p><?= h(source_text($s['about'] ?? '')) ?></p>
  <?php if (!empty($s['auth'])): ?>
  <?php if ($steps || isset($s['key_url'])): ?><details<?= $key === '' ? ' open' : '' ?>><summary><?= t('Как получить ключ') ?></summary>
    <ol class="steps"><?php if (isset($s['key_url'])): ?><li><?= t('Откройте сайт') ?> <a href="<?= h($s['key_url']) ?>" target="_blank" rel="noopener"><?= h(parse_url($s['key_url'], PHP_URL_HOST)) ?></a>.</li><?php endif; ?><?php foreach ($steps as $x) echo '<li>' . h($x) . '</li>'; ?></ol></details><?php endif; ?>
  <div class="fill__bar">
    <input type="search" name="key" autocomplete="off" spellcheck="false" aria-label="<?= t('Ключ') ?>" placeholder="<?= $key !== '' ? '•••• ' . h(substr($key, -4)) : t('Вставьте ключ') ?>">
    <button class="btn btn--primary"><?= t('Сохранить') ?></button>
    <?php if ($key !== ''): ?><button class="btn" type="button" data-check><?= t('Проверить') ?></button><?php endif; ?>
  </div>
  <?php endif; ?>
  <p class="hint" data-out aria-live="polite"><?= source_ready($k) ? t('Источник подключён.') : t('Источник заработает после ввода ключа.') ?></p>
  <p class="hint"><?= t('Обращается к сайтам: %s', h(implode(', ', source_hosts($s)))) ?></p>
</form>
<?php endforeach; ?>

<?php if ($rate): ?>
<div class="card">
  <h2><?= t('Рейтинги') ?></h2>
  <p><?= t('С рейтингом карточек: %s из %s.', (int)$n['rated'], (int)$n['n']) ?>
  <?php if ($n['noid']): ?><?= t('Без ID Кинопоиска и IMDb: %s. Рейтинг для них не найти, пока вы не заполните карточку из источника.', (int)$n['noid']) ?> <a href="index.php?f=norating"><?= t('Показать карточки без рейтинга') ?></a><?php endif; ?></p>
  <p class="hint"><?= t('На каждую карточку уходит один запрос к источнику «%s». Если дневной лимит кончится, продолжите на следующий день.', h(source_name($rate['id']))) ?></p>
  <div class="form__foot"><button class="btn btn--primary" id="rate"><?= t('Обновить рейтинги') ?></button></div>
  <p class="hint" id="rate-out" aria-live="polite"></p>
</div>
<?php endif; ?>

<?php if ($n['tmdb'] && $fresh): $name = h(source_name($fresh['id'])); ?>
<div class="card">
  <h2><?= t('Карточки из %s', $name) ?></h2>
  <p><?= t('Карточек: %s', (int)$n['tmdb']) ?>. <?= t('Не обновлялись больше 5 месяцев: %s.', (int)$n['old']) ?></p>
  <p class="hint"><?= t('По условиям источника данные нельзя хранить дольше 6 месяцев без обновления. Язык карточек не изменится.') ?></p>
  <div class="form__foot"><button class="btn" id="refresh" data-ask="<?= t('Описание, жанры, актёры и постер в этих карточках заменятся свежими. Ваши правки в этих полях пропадут. Продолжить?') ?>"><?= t('Обновить карточки') ?></button></div>
  <p class="hint" id="refresh-out" aria-live="polite"></p>
</div>
<?php endif; ?>
<script src="settings.js?v=<?= rawurlencode(app_version()) ?>"></script>
<?php layout(t('Настройки'), ob_get_clean());
