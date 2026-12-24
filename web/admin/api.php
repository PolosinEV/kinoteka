<?php
// AJAX админки: поиск и получение данных из источников, проверка ключей, обновление рейтингов и карточек
require __DIR__ . '/_inc.php';
require_once __DIR__ . '/../lib/meta.php';
header('Content-Type: application/json; charset=utf-8');
if (!logged_in()) { http_response_code(401); echo json_encode(['error' => t('Нужно войти')]); exit; }
csrf_check();
session_write_close(); // долгий запрос не должен держать остальные страницы админки
set_time_limit(300);
$a = $_POST['a'] ?? ''; $src = is_string($_POST['source'] ?? null) && isset(sources()[$_POST['source']]) ? $_POST['source'] : 'wiki';

try {
    if ($a === 'check' && trim($_POST['key'] ?? '') !== '') api_key($src, trim($_POST['key']));
    if ($src !== 'wiki' && !source_ready($src)) throw new RuntimeException(t('Не задан ключ API: %s. Его можно ввести в настройках.', source_name($src)));
    if ($a === 'search') $out = ['items' => meta_search($src, trim($_POST['q'] ?? ''))];
    elseif ($a === 'get') $out = ['item' => meta_get($src, trim($_POST['id'] ?? ''))];
    elseif ($a === 'check') $out = ['text' => source_check(sources()[$src] ?? throw new RuntimeException(t('Неизвестное действие')))];
    elseif ($a === 'ratings') { $out = ['left' => ratings_step()]; bump(); }
    elseif ($a === 'refresh') { $errors = []; $out = ['last' => refresh_step($_POST['after'] ?? '', $errors), 'errors' => $errors]; bump(); }
    else throw new RuntimeException(t('Неизвестное действие'));
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
