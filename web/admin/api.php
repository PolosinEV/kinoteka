<?php
// AJAX для редактора: поиск и получение данных из Кинопоиска / Википедии
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/meta.php';
header('Content-Type: application/json; charset=utf-8');
if (!logged_in()) { http_response_code(401); echo json_encode(['error' => t('Нужно войти')]); exit; }
csrf_check();
$a = $_POST['a'] ?? ''; $src = ($_POST['source'] ?? 'wiki') === 'kp' ? 'kp' : 'wiki';
try {
    if ($src === 'kp' && !kp_available()) throw new RuntimeException(t('Не задан ключ API Кинопоиска в config.php (kp_api_key)'));
    if ($a === 'search') $out = ['items' => meta_search($src, trim($_POST['q'] ?? ''))];
    elseif ($a === 'get') $out = ['item' => meta_get($src, trim($_POST['id'] ?? ''))];
    else throw new RuntimeException(t('Неизвестное действие'));
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
