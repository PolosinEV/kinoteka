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

// Поле «Папка с фильмами» в настройках и на странице импорта
function root_field(string $value, string $button): string {
    return '<input type="hidden" name="action" value="root"><div class="fill__bar"><input type="search" name="root" required autocomplete="off" spellcheck="false" value="' . h($value) . '" placeholder="\\\\192.168.1.10\\Movies" aria-label="' . t('Папка с фильмами') . '"><button class="btn btn--primary">' . $button . '</button></div>
      <p class="hint">' . t('Адрес, по которому папка открывается в проводнике Windows: %s, %s или %s.', '\\\\192.168.1.10\\Movies', '\\\\NAS\\Movies', 'D:\\Movies') . '</p>';
}

// Значок в шапке, подсказка появляется при наведении
function icon(string $path): string { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $path . '"/></svg>'; }

// Разделы меню и страницы в них. Новая страница добавляется строкой в нужный раздел
function sections(): array {
    return [
        [t('Каталог'), ['index.php' => t('Карточки'), 'collections.php' => t('Коллекции')], ['edit.php']],
        [t('Импорт'), ['import.php' => t('Импорт CSV')], []],
        [t('Настройки'), ['settings.php' => t('Папка и источники'), 'backup.php' => t('Бэкап'), 'update.php' => t('О программе')], []],
    ];
}

// Ссылки меню или вкладок: [адрес, текст, открыта ли сейчас]
function nav_links(array $links): string {
    return implode('', array_map(fn($l) => '<a href="' . $l[0] . '"' . ($l[2] ? ' aria-current="page"' : '') . '>' . $l[1] . '</a>', $links));
}

// Вкладки текущего раздела, ставятся под заголовком страницы
function tabs(): string {
    $cur = basename($_SERVER['SCRIPT_NAME']);
    foreach (sections() as [$name, $pages]) if (isset($pages[$cur]))
        return '<nav class="tabs" aria-label="' . $name . '">' . nav_links(array_map(fn($f, $n) => [$f, $n, $f === $cur], array_keys($pages), $pages)) . '</nav>';
    return '';
}

// Вопрос при смене адреса: та же папка или другая. $go — продолжить импорт после ответа
function move_form(string $old, string $new, bool $go = false): string {
    return '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="action" value="root"><input type="hidden" name="old" value="' . h($old) . '"><input type="hidden" name="root" value="' . h($new) . '">' . ($go ? '<input type="hidden" name="go" value="1">' : '') . '
      <h2>' . t('Это та же папка?') . '</h2>
      <p>' . t('Прежний адрес: %s, карточек с ним: %s. Новый адрес: %s.', '<b>' . h($old) . '</b>', cards_under($old), '<b>' . h($new) . '</b>') . '</p>
      <p>' . t('Если папка та же, замените адрес в карточках. Иначе при импорте фильмы добавятся второй раз. Описания, постеры, избранное и история просмотра сохранятся.') . '</p>
      <p>' . t('Если это другая папка, например на втором NAS, прежние карточки останутся без изменений.') . '</p>
      <p class="hint"><a href="backup.php?download=1">' . t('Скачать копию базы') . '</a> ' . t('(на случай, если захотите вернуть всё как было)') . '</p>
      <div class="form__foot" style="flex-wrap:wrap"><button class="btn btn--primary" name="same" value="1">' . t('Та же, заменить адрес') . '</button><button class="btn" name="same" value="0">' . t('Это другая папка') . '</button><a class="btn" href="' . basename($_SERVER['SCRIPT_NAME']) . '">' . t('Отмена') . '</a></div></form>';
}

// Сохранить адрес после ответа на вопрос. Возвращает, в скольких карточках он заменён
function root_apply(): int {
    $new = nas_root_clean((string)($_POST['root'] ?? '')); $old = (string)($_POST['old'] ?? '');
    $n = !empty($_POST['same']) && root_question($old, $new) ? move_root($old, $new) : 0;
    nas_root_save($new); bump();
    return $n;
}

function layout(string $title, string $body, bool $nav = true): void {
    $cur = basename($_SERVER['SCRIPT_NAME']);
    $menu = nav_links(array_map(fn($s) => [array_key_first($s[1]), $s[0], isset($s[1][$cur]) || in_array($cur, $s[2])], sections()));
    $icons = '<div class="icons"><a href="../" target="_blank" aria-label="' . t('Открыть сайт') . '" data-tip="' . t('Открыть сайт') . '">' . icon('M14 4h6v6M20 4l-9 9M18 14v6H4V6h6') . '</a>'
        . '<span data-tip="' . t('Язык') . '">' . icon('M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18M3 12h18M12 3c5 5 5 13 0 18M12 3c-5 5-5 13 0 18') . lang_select() . '</span>'
        . '<a href="logout.php" aria-label="' . t('Выход') . '" data-tip="' . t('Выход') . '">' . icon('M10 4H4v16h6M15 8l4 4-4 4M19 12H9') . '</a></div>';
    echo '<!doctype html><html lang="' . lang() . '" data-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>' . h($title) . ' — ' . t('Кинотека') . '</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@500;700&family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css?v=' . rawurlencode(app_version()) . '"><meta name="csrf" content="' . csrf() . '"></head><body>
    <header class="top"><div class="top__inner"><a class="brand" href="index.php"><span class="brand__stripes"><i></i><i></i><i></i></span><span>' . t('Кинотека') . '</span><small>' . t('админка') . '</small></a>'
    . ($nav ? '<nav class="menu" aria-label="' . t('Меню') . '">' . $menu . '</nav>' . $icons : lang_select()) . '</div></header><main class="wrap">' . lang_js() . '<script src="../lang.js?v=' . rawurlencode(app_version()) . '"></script>' . $body . '</main></body></html>';
}
