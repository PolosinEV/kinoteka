<?php
// Избранное, история просмотра и версия приложения (favorite.php, sync.php и index.php)
require_once __DIR__ . '/db.php';

function item_exists(PDO $pdo, string $id): bool {
    $st = $pdo->prepare('SELECT 1 FROM items WHERE id = ?'); $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

function favorite_set(PDO $pdo, string $id, bool $on): void {
    $pdo->prepare($on ? 'INSERT IGNORE INTO favorites (item_id) VALUES (?)' : 'DELETE FROM favorites WHERE item_id = ?')->execute([$id]);
    $pdo->prepare("REPLACE INTO meta (k, v) VALUES ('version', ?)")->execute([(string)microtime(true)]);
}

// Записать просмотр. ago — сколько секунд назад он был: так часы телевизора и телефона не важны.
// Более старая запись не заменяет новую. pos = 0 и done = 0 означает «сброшено»
function history_put(PDO $pdo, array $h): void {
    $id = (string)($h['id'] ?? ''); $path = (string)($h['path'] ?? '');
    if (!item_exists($pdo, $id)) return;
    $int = fn($k) => min(max(0, (int)($h[$k] ?? 0)), 2000000000);
    $pdo->prepare('INSERT INTO history (item_id, path_key, path, pos, dur, done, seen) VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE pos = IF(VALUES(seen) >= seen, VALUES(pos), pos), dur = IF(VALUES(seen) >= seen, VALUES(dur), dur),
            done = IF(VALUES(seen) >= seen, VALUES(done), done), seen = GREATEST(seen, VALUES(seen))')
        ->execute([$id, md5($path), $path, $int('pos'), $int('dur'), empty($h['done']) ? 0 : 1, max(0, time() - $int('ago'))]);
}

function history_list(PDO $pdo): array {
    $now = time(); $out = [];
    foreach ($pdo->query('SELECT item_id, path, pos, dur, done, seen FROM history ORDER BY seen DESC LIMIT 5000') as $r)
        $out[] = ['id' => $r['item_id'], 'path' => $r['path'], 'pos' => (int)$r['pos'], 'dur' => (int)$r['dur'],
            'done' => (bool)$r['done'], 'ago' => max(0, $now - (int)$r['seen'])];
    return $out;
}

// Самый новый файл download/kinoteka-X.Y.Z.apk
function app_latest(): ?array {
    $files = array_filter(array_map('basename', glob(__DIR__ . '/../download/kinoteka-*.apk') ?: []),
        fn($f) => preg_match('/^kinoteka-\d+\.\d+\.\d+\.apk$/', $f));
    if (!$files) return null;
    usort($files, 'version_compare');
    $f = end($files);
    return ['version' => substr($f, 9, -4), 'file' => 'download/' . $f, 'size' => filesize(__DIR__ . '/../download/' . $f)];
}
