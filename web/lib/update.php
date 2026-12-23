<?php
// Обновление сайта из выпусков на GitHub: проверка новой версии и замена файлов.
// config.php не меняется. Прежние файлы и копия базы сохраняются в папке backups.
require_once __DIR__ . '/repo.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/sync.php';

const UPDATE_REPO = 'PolosinEV/kinoteka';
const SITE = __DIR__ . '/..';

// Кинотека поставлена установщиком: файлы сайта защищены от записи, обновляет их новый установщик
function by_installer(): bool { return is_file(SITE . '/../setup/setup.php'); }

// Последний выпуск. Ответ хранится сутки, чтобы не обращаться к GitHub на каждой странице
function update_info(bool $force = false): array {
    $row = db()->query("SELECT v FROM meta WHERE k = 'update'")->fetchColumn();
    $u = json_decode((string)$row, true);
    if ($force || !is_array($u) || time() - $u['at'] > 86400 || $u['at'] > time()) {
        $u = ['at' => time(), 'version' => null];
        try {
            [$code, $body, $err] = http_get((getenv('KINOTEKA_API') ?: 'https://api.github.com') . '/repos/' . UPDATE_REPO . '/releases/latest', ['Accept: application/vnd.github+json'], $force ? 20 : 4);
            $r = json_decode($body, true);
            if ($code !== 200 || !preg_match('/^v(\d+\.\d+\.\d+)$/', $r['tag_name'] ?? '', $m)) throw new RuntimeException($err ?: "HTTP $code");
            $u = ['at' => time(), 'version' => $m[1]];
            foreach ($r['assets'] as $a) if ($a['name'] === "kinoteka-web-$m[1].zip") $u['sha'] = (string)($a['digest'] ?? '');
        } catch (Throwable $e) { $u['error'] = mb_substr($e->getMessage(), 0, 150); }
        db()->prepare("REPLACE INTO meta (k, v) VALUES ('update', ?)")->execute([json_encode($u, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    }
    // адреса не хранятся: в поле meta.v помещается только 255 знаков
    if ($u['version']) {
        $repo = (getenv('KINOTEKA_API') ?: 'https://github.com') . '/' . UPDATE_REPO . '/releases';
        $u['page'] = "$repo/tag/v$u[version]";
        $u['exe'] = "$repo/download/v$u[version]/kinoteka-setup-$u[version].exe";
        if (!empty($u['sha'])) $u['zip'] = "$repo/download/v$u[version]/kinoteka-web-$u[version].zip";
    }
    $u['new'] = $u['version'] && version_compare($u['version'], app_version(), '>');
    return $u;
}

function remove_tree(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f)
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
}

function put_file(string $from, string $to): void {
    if ((!is_dir(dirname($to)) && !@mkdir(dirname($to), 0777, true)) || !@copy($from, $to)) throw new RuntimeException(t('Не удалось записать %s', substr($to, strlen(SITE) + 1)));
}

// Скачать выпуск и заменить файлы сайта. При ошибке прежние файлы возвращаются
function update_apply(array $u): void {
    if (by_installer() || empty($u['new']) || empty($u['zip'])) throw new RuntimeException(t('Обновление недоступно.'));
    $lock = 'kinoteka_update_' . cfg('db_name');
    $st = db()->prepare('SELECT GET_LOCK(?, 0)'); $st->execute([$lock]);
    if (!$st->fetchColumn()) throw new RuntimeException(t('Обновление уже выполняется, подождите.'));
    $st->closeCursor();
    $dir = SITE . '/backups/' . date('Y-m-d_H-i-s') . '_' . app_version();
    $new = "$dir/new"; $old = "$dir/site";
    $done = [];
    try {
        if (!@mkdir($new, 0777, true)) throw new RuntimeException(t('Не удалось записать %s', 'backups'));
        // папка закрыта от браузера: внутри копия базы
        if (@file_put_contents(SITE . '/backups/.htaccess', "Require all denied\n") === false) throw new RuntimeException(t('Не удалось записать %s', 'backups'));

        [$code, $zip, $err] = http_get($u['zip'], [], 600);
        if ($code !== 200) throw new RuntimeException(t('Не удалось скачать обновление: %s', $err ?: "HTTP $code"));
        if (!hash_equals($u['sha'], 'sha256:' . hash('sha256', $zip))) throw new RuntimeException(t('Файл обновления повреждён, попробуйте ещё раз.'));
        file_put_contents("$dir/new.zip", $zip); unset($zip);
        (new PharData("$dir/new.zip"))->extractTo($new);
        @unlink("$dir/new.zip");
        if (trim((string)@file_get_contents("$new/VERSION")) !== $u['version']) throw new RuntimeException(t('Файл обновления повреждён, попробуйте ещё раз.'));

        backup_create("$dir/base.json.gz");
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($new, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = str_replace('\\', '/', substr($f->getPathname(), strlen($new) + 1));
        $files = array_diff($files, ['config.php', 'VERSION']);
        $files[] = 'VERSION'; // последним: по нему видно, что замена закончена
        foreach ($files as $f) if (is_file(SITE . "/$f")) put_file(SITE . "/$f", "$old/$f");
        foreach ($files as $f) { $done[] = $f; put_file("$new/$f", SITE . "/$f"); }
    } catch (Throwable $e) {
        $ok = true;
        foreach ($done as $f) $ok = (is_file("$old/$f") ? @copy("$old/$f", SITE . "/$f") : (!is_file(SITE . "/$f") || @unlink(SITE . "/$f"))) && $ok;
        remove_tree($ok ? $dir : $new); // если вернуть удалось не всё, прежние файлы остаются в backups
        throw $e;
    } finally {
        if (function_exists('opcache_reset')) @opcache_reset();
        db()->prepare('DO RELEASE_LOCK(?)')->execute([$lock]);
    }
    remove_tree($new);
    // старые приложения и копии больше не нужны: оставляем новое приложение и три последние копии
    $app = app_latest();
    foreach (glob(SITE . '/download/kinoteka-*.apk') ?: [] as $f) if ($app && basename($f) !== basename($app['file'])) @unlink($f);
    foreach (array_slice(array_reverse(glob(SITE . '/backups/*', GLOB_ONLYDIR) ?: []), 3) as $d) remove_tree($d);
}
