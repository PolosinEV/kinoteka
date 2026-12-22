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
