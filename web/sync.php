<?php
// Обмен с приложением. POST: JSON {history: [{id, path, pos, dur, done, ago}], fav: {id: true или false}}.
// Ответ: общая история, избранное и версия приложения на сервере
require __DIR__ . '/lib/sync.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SERVER['HTTP_X_KINOTEKA'])) { http_response_code(400); exit(json_encode(['error' => t('Неверный запрос')])); }
try {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { http_response_code(400); exit(json_encode(['error' => t('Неверный запрос')])); }
    $pdo = db();
    $pdo->beginTransaction();
    foreach ((array)($in['history'] ?? []) as $h) if (is_array($h)) history_put($pdo, $h);
    foreach ((array)($in['fav'] ?? []) as $id => $on) if (item_exists($pdo, (string)$id)) favorite_set($pdo, (string)$id, (bool)$on);
    $pdo->commit();
    echo json_encode([
        'history' => history_list($pdo),
        'fav' => $pdo->query('SELECT item_id FROM favorites ORDER BY added_at DESC')->fetchAll(PDO::FETCH_COLUMN),
        'app' => app_latest(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
