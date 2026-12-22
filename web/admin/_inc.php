<?php
// Общие функции админки: вход, защита форм, оформление страниц
require_once __DIR__ . '/../lib/repo.php';
require_once __DIR__ . '/../lib/migrate.php';
session_name('kinoteka_admin');
session_start();

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_check(): void {
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? ''))) { http_response_code(400); exit(t('Сессия устарела, обновите страницу.')); }
}

function logged_in(): bool { return !empty($_SESSION['admin']); }

function require_login(): void {
    if (logged_in()) {
        // файлы новее базы — сначала обновляем базу
        if (!in_array(basename($_SERVER['SCRIPT_NAME']), ['update.php', 'backup.php']) && pending_migrations()) { header('Location: update.php'); exit; }
        return;
    }
    if (($_POST['action'] ?? '') === 'login') {
        if ((string)cfg('admin_password') === '') $err = t('Задайте admin_password в config.php');
        elseif (hash_equals((string)cfg('admin_password'), (string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: ' . $_SERVER['REQUEST_URI']); exit;
        }
        else $err = t('Неверный пароль');
    }
    layout(t('Вход'), '<form method="post" class="card login">
        <h1>' . t('Админка Кинотеки') . '</h1>' . (isset($err) ? '<p class="msg msg--err">' . $err . '</p>' : '') . '
        <input type="hidden" name="action" value="login">
        <label>' . t('Пароль') . '<input type="password" name="password" autofocus required></label>
        <button class="btn btn--primary">' . t('Войти') . '</button>
        <p class="hint">' . t('Пароль задаётся в config.php → admin_password') . '</p></form>', false);
    exit;
}

function flash(?string $msg = null, string $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
    return $f ? '<p class="msg msg--' . $f[1] . '">' . h($f[0]) . '</p>' : '';
}

function type_name(string $t): string { return ['movie' => t('Фильм'), 'series' => t('Сериал'), 'mini' => t('Мини-сериал')][$t] ?? $t; }

// Вопрос перед отправкой формы
function ask(string $q): string { return ' onsubmit="return confirm(' . h(json_encode($q, JSON_UNESCAPED_UNICODE)) . ')"'; }

function fmt_size($b): string {
    $b = (float)$b;
    if ($b >= 1e12) return fmt_num($b / 1e12, 2) . ' ' . t('ТБ');
    if ($b >= 1e9) return fmt_num($b / 1e9, $b >= 1e11 ? 0 : 1) . ' ' . t('ГБ');
    return max(1, round($b / 1e6)) . ' ' . t('МБ');
}

function layout(string $title, string $body, bool $nav = true): void {
    $cur = basename($_SERVER['SCRIPT_NAME']);
    $link = fn($href, $text) => '<a href="' . $href . '"' . ($cur === $href ? ' aria-current="page"' : '') . '>' . $text . '</a>';
    echo '<!doctype html><html lang="' . lang() . '" data-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>' . h($title) . ' — ' . t('Кинотека') . '</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@500;700&family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css?v=' . rawurlencode(app_version()) . '"><meta name="csrf" content="' . csrf() . '"></head><body>
    <header class="top"><div class="top__inner"><a class="brand" href="index.php"><span class="brand__stripes"><i></i><i></i><i></i></span><span>' . t('Кинотека') . '</span><small>' . t('админка') . '</small></a>'
    . ($nav ? '<nav>' . $link('index.php', t('Карточки')) . '<a href="edit.php"' . ($cur === 'edit.php' && !isset($_GET['id']) ? ' aria-current="page"' : '') . '>' . t('Новая карточка') . '</a>' . $link('collections.php', t('Коллекции')) . $link('import.php', t('Импорт CSV')) . $link('backup.php', t('Бэкап')) . $link('update.php', t('О программе')) . '<a href="../" target="_blank">' . t('Открыть сайт') . '</a><a href="logout.php">' . t('Выход') . '</a></nav>' : '')
    . lang_select() . '</div></header><main class="wrap">' . lang_js() . '<script src="../lang.js?v=' . rawurlencode(app_version()) . '"></script>' . $body . '</main></body></html>';
}
