<?php
// Общее избранное: POST id, on = 1 или 0. Заголовок X-Kinoteka не даёт чужим сайтам менять список
require __DIR__ . '/lib/sync.php';
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SERVER['HTTP_X_KINOTEKA'])) { http_response_code(400); exit(json_encode(['error' => t('Неверный запрос')])); }
try {
    $pdo = db();
    $id = (string)($_POST['id'] ?? ''); $on = !empty($_POST['on']);
    if (!item_exists($pdo, $id)) { http_response_code(404); exit(json_encode(['error' => t('Карточка не найдена')])); }
    favorite_set($pdo, $id, $on);
    echo json_encode(['id' => $id, 'fav' => $on], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
