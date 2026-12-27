<?php
// Адреса NAS для кнопки «Смотреть в VLC»: iPhone часто не находит NAS по имени, а сервер находит.
// Ответ: {"movienas": "192.168.1.10"}. Имена берутся только из каталога, не из запроса
require __DIR__ . '/lib/db.php';
header('Content-Type: application/json; charset=utf-8');
$out = [];
try {
    $st = db()->prepare("SELECT DISTINCT LOWER(SUBSTRING_INDEX(SUBSTRING(path, 3), ?, 1)) FROM items WHERE LEFT(path, 2) = ?");
    $st->execute(['\\', '\\\\']);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $host) {
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) continue;
        $ip = gethostbyname($host);
        // нужен только адрес домашней сети: 10.x, 172.16–31.x, 192.168.x
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE)) $out[$host] = $ip;
    }
} catch (Throwable $e) {} // без адресов кнопка возьмёт имя NAS из пути
echo json_encode((object)$out);
