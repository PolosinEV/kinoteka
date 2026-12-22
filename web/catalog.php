<?php
// Отдаёт каталог из MySQL в формате для сайта (window.CATALOG)
require __DIR__ . '/lib/catalog.php';
header('Content-Type: application/javascript; charset=utf-8');
try {
    $pdo = db();
    $etag = '"' . md5(catalog_version($pdo) . filemtime(__FILE__)) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: no-cache');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) ob_start('ob_gzhandler');
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
    echo 'window.CATALOG=' . json_encode(catalog_items($pdo), $flags) . ";\n";
    echo 'window.CATALOG_BUILT=' . json_encode(catalog_built($pdo)) . ";\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'window.CATALOG=[];console.error(' . json_encode(t('Кинотека: ошибка базы данных') . ' — ' . $e->getMessage(), JSON_UNESCAPED_UNICODE) . ');';
}
