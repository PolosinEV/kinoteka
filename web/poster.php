<?php
// Отдаёт постер из таблицы posters
require __DIR__ . '/lib/db.php';
$id = $_GET['id'] ?? '';
$st = db()->prepare("SELECT mime, data FROM posters WHERE item_id = ?");
$st->execute([$id]);
$p = $st->fetch();
if (!$p) { http_response_code(404); exit; }
header('Content-Type: ' . $p['mime']);
header('Content-Length: ' . strlen($p['data']));
header('Cache-Control: public, max-age=31536000, immutable');
echo $p['data'];
