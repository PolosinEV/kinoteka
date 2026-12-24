<?php
// Настройки, версия и подключение к базе
require_once __DIR__ . '/lang.php';

function app_version(): string {
    return trim((string)@file_get_contents(__DIR__ . '/../VERSION')) ?: '?';
}

function cfg(string $k, $def = null) {
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/../config.php';
        if (!is_file($f)) throw new RuntimeException(t('Нет файла config.php. Скопируйте config.sample.php в config.php и заполните его.'));
        $c = require $f;
    }
    return $c[$k] ?? $def;
}

// Ключ API источника: сначала введённый в админке, затем из config.php. $test — ключ только на время этого запроса
function api_key(string $k, ?string $test = null): string {
    static $try = [];
    if ($test !== null) $try[$k] = $test;
    if (isset($try[$k])) return $try[$k];
    return saved_key($k) ?: trim((string)cfg($k . '_api_key'));
}
function saved_key(string $k): string {
    try {
        $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
        $st->execute([$k . '_api_key']);
        return (string)$st->fetchColumn();
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') return ''; // база ещё не обновлена
        throw $e;
    }
}

// Папка медиатеки: введённая в админке, иначе из config.php. Без обратной косой черты в конце
function nas_root(): string {
    try { $v = db()->query("SELECT v FROM settings WHERE k = 'nas_root'")->fetchColumn(); }
    catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; $v = ''; } // база ещё не обновлена
    return rtrim((string)($v ?: cfg('nas_root', '')), '\\');
}
// Привести адрес к одному виду: \\192.168.1.10\Movies, \\NAS\Movies или D:\Movies
function nas_root_clean(string $v): string {
    $v = rtrim(str_replace('/', '\\', trim($v, " \t\"'")), '\\');
    if (preg_match('/^[\w.-]+\\\\[^\\\\]/u', $v)) $v = '\\\\' . $v; // забыли две черты в начале
    if (!preg_match('/^(\\\\\\\\[^\\\\\s]+\\\\[^\\\\]+|[A-Za-z]:(\\\\|$))/u', $v) || preg_match('/[<>"|?*]/', $v) || mb_strlen($v) > 250)
        throw new RuntimeException(t('Укажите адрес вместе с папкой, например %s', '\\\\192.168.1.10\\Movies'));
    return $v;
}
function nas_root_save(string $v): void {
    db()->prepare("REPLACE INTO settings (k, v) VALUES ('nas_root', ?)")->execute([nas_root_clean($v)]);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = 'mysql:host=' . cfg('db_host', '127.0.0.1') . ';port=' . cfg('db_port', 3306) . ';dbname=' . cfg('db_name', 'kinoteka') . ';charset=utf8mb4';
    $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
