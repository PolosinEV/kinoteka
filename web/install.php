<?php
// Первая установка: создаёт базу и пустые таблицы. Существующие данные никогда не удаляет.
require __DIR__ . '/lib/migrate.php';
header('Content-Type: text/html; charset=utf-8');

function page(string $title, string $body): void {
    echo "<!doctype html><html lang='" . lang() . "'><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>" . t('Кинотека — установка') . "</title>
    <style>body{font:16px/1.5 system-ui,sans-serif;background:#161210;color:#f3e9dc;max-width:640px;margin:60px auto;padding:0 20px}
    h1{font-size:26px}a,button{color:#161210;background:#f2c14e;border:0;border-radius:10px;padding:10px 18px;text-decoration:none;font:inherit;font-weight:600;cursor:pointer}
    code{background:#2a221d;padding:2px 6px;border-radius:6px}.err{color:#ff8a6a}</style>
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
        page(t('Установка Кинотеки %s', $e(app_version())), '<p>' . t('В базе %s будут созданы пустые таблицы.', '<code>' . $e(cfg('db_name')) . '</code>') . "</p><form method='post'><button>" . t('Установить') . '</button></form>');
    run_migrations();
} catch (Throwable $x) {
    page(t('Не удалось подготовить базу'), "<p class='err'>" . $e($x->getMessage()) . '</p><p>' . t('Проверьте, что MySQL запущен, и настройки в config.php.') . '</p>');
}
page(t('Готово'), '<p>' . t('Каталог пуст. Добавьте карточки вручную или загрузите список файлов в админке, раздел «Импорт CSV».') . "</p><p><a href='admin/'>" . t('Открыть админку') . '</a></p>');
