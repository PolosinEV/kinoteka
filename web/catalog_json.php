<?php
// Каталог в JSON для приложения Android TV
require __DIR__ . '/lib/catalog.php';
require_once __DIR__ . '/lib/source.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
try {
    $pdo = db();
    $ver = catalog_version($pdo);
    $etag = '"' . md5($ver . filemtime(__FILE__)) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: no-cache');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) ob_start('ob_gzhandler');
    echo json_encode(['version' => $ver, 'built' => catalog_built($pdo), 'credits' => source_credits_text(), 'items' => catalog_items($pdo)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
