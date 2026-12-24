<?php
// Первая установка: создаёт базу и пустые таблицы. Существующие данные никогда не удаляет.
require __DIR__ . '/lib/migrate.php';
header('Content-Type: text/html; charset=utf-8');

function page(string $title, string $body): void {
    echo "<!doctype html><html lang='" . lang() . "'><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>" . t('Кинотека — установка') . "</title>
    <style>body{font:16px/1.5 system-ui,sans-serif;background:#161210;color:#f3e9dc;max-width:640px;margin:60px auto;padding:0 20px}
    h1{font-size:26px}a,button{color:#161210;background:#f2c14e;border:0;border-radius:10px;padding:10px 18px;text-decoration:none;font:inherit;font-weight:600;cursor:pointer}
    code{background:#2a221d;padding:2px 6px;border-radius:6px}.err{color:#ff8a6a}input{font:inherit;width:100%;box-sizing:border-box;padding:10px;border-radius:10px;border:1px solid #5a4c42;background:#221d1a;color:inherit}.s{font-size:14px;color:#b4a594}</style>
    <h1>$title</h1>$body<p>" . lang_select() . "</p></html>";
    exit;
}
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

if (!is_file(__DIR__ . '/config.php'))
    page(t('Нужен файл настроек'), '<p>' . t('Скопируйте config.sample.php в config.php, заполните его и обновите эту страницу.') . '</p>');

try {
    try { db(); }
    catch (PDOException $x) {
        if (($x->errorInfo[1] ?? $x->getCode()) != 1049) throw $x; // 1049 — такой базы ещё нет
        $srv = new PDO('mysql:host=' . cfg('db_host', '127.0.0.1') . ';port=' . cfg('db_port', 3306) . ';charset=utf8mb4', cfg('db_user'), cfg('db_pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
            $srv->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', cfg('db_name', 'kinoteka')) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $srv = null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $new = true;
    }
    if (empty($new)) {
        $exists = (bool)db()->query("SHOW TABLES LIKE 'items'")->fetchColumn();
        if ($exists) page(t('Кинотека уже установлена'), '<p>' . t('Данные не тронуты. Обновление базы выполняется в админке.') . "</p><p><a href='./'>" . t('Открыть сайт') . "</a> <a href='admin/'>" . t('Админка') . '</a></p>');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST')
        page(t('Установка Кинотеки %s', $e(app_version())), '<p>' . t('В базе %s будут созданы пустые таблицы.', '<code>' . $e(cfg('db_name')) . '</code>') . "</p><form method='post'><p><label>" . t('Папка с фильмами') . "<br><input name='root' value='" . $e($_POST['root'] ?? cfg('nas_root', '')) . "' placeholder='\\\\192.168.1.10\\Movies'></label></p><p class='s'>" . t('Адрес, по которому папка открывается в проводнике Windows: %s, %s или %s.', '\\\\192.168.1.10\\Movies', '\\\\NAS\\Movies', 'D:\\Movies') . ' ' . t('Можно пропустить и указать позже в настройках.') . '</p><button>' . t('Установить') . '</button></form>');
    run_migrations();
    if (trim((string)($_POST['root'] ?? '')) !== '') try { nas_root_save($_POST['root']); } catch (RuntimeException $x) { $warn = $x->getMessage(); }
} catch (Throwable $x) {
    page(t('Не удалось подготовить базу'), "<p class='err'>" . $e($x->getMessage()) . '</p><p>' . t('Проверьте, что MySQL запущен, и настройки в config.php.') . '</p>');
}
page(t('Готово'), (isset($warn) ? "<p class='err'>" . t('Папка с фильмами не сохранена.') . ' ' . $e($warn) . '. ' . t('Её можно указать в админке, раздел «Настройки».') . '</p>' : '') . '<p>' . t('Каталог пуст. Добавьте карточки вручную или загрузите список файлов в админке, раздел «Импорт».') . "</p><p><a href='admin/'>" . t('Открыть админку') . '</a></p>');
