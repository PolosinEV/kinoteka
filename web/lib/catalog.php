<?php
// Сборка каталога из MySQL (используется catalog.php для сайта и catalog_json.php для приложения)
require_once __DIR__ . '/db.php';

function catalog_version(PDO $pdo): string {
    return (string)$pdo->query("SELECT CONCAT(COUNT(*), '-', IFNULL(UNIX_TIMESTAMP(MAX(updated_at)),0), '-', IFNULL((SELECT v FROM meta WHERE k = 'version'), '')) FROM items")->fetchColumn();
}

function catalog_items(PDO $pdo): array {
    $items = [];
    $rows = $pdo->query("SELECT i.*, c.name AS coll, s.name AS studio_name, (p.item_id IS NOT NULL) AS has_poster, (f.item_id IS NOT NULL) AS fav
        FROM items i
        LEFT JOIN collections c ON c.id = i.collection_id
        LEFT JOIN collections s ON s.id = i.studio_id
        LEFT JOIN posters p ON p.item_id = i.id
        LEFT JOIN favorites f ON f.item_id = i.id
        ORDER BY i.title");
    foreach ($rows as $r) {
        $d = [
            'id' => $r['id'], 'type' => $r['type'], 'title' => $r['title'], 'orig' => (string)$r['orig'],
            'year' => $r['year'] !== null ? (int)$r['year'] : null,
            'collection' => $r['coll'], 'studio' => $r['studio_name'],
            'collections' => $r['coll'] !== null ? [$r['coll']] : [], 'fav' => (bool)$r['fav'],
            'genres' => [], 'directors' => [], 'cast' => [], 'countries' => [], 'g' => [],
            'runtime' => $r['runtime'] !== null ? (int)$r['runtime'] : null,
            'desc' => $r['description'], 'wiki' => $r['wiki'], 'kp' => $r['kp'], 'imdb' => $r['imdb'],
            'rating_kp' => isset($r['kp_rating']) ? (float)$r['kp_rating'] : null, 'rating_imdb' => isset($r['imdb_rating']) ? (float)$r['imdb_rating'] : null,
            'poster' => $r['has_poster'] ? 'poster.php?id=' . rawurlencode($r['id']) . '&v=' . strtotime($r['updated_at']) : null,
            'wide' => (bool)$r['wide'], 'size' => (int)$r['size'], 'files' => (int)$r['files'],
            'added' => $r['added'], 'path' => $r['path'],
        ];
        if ($r['file'] !== null) $d['file'] = $r['file'];
        if ($r['type'] !== 'movie') { $d['seasons'] = []; $d['eps'] = (int)$r['episodes']; }
        $items[$r['id']] = $d;
    }

    foreach ($pdo->query("SELECT ig.item_id, ig.source, g.name FROM item_genres ig JOIN genres g ON g.id = ig.genre_id ORDER BY ig.item_id, ig.source, ig.pos") as $r)
        if (isset($items[$r['item_id']])) $items[$r['item_id']][$r['source'] === 'main' ? 'g' : 'genres'][] = $r['name'];
    foreach ($pdo->query("SELECT ip.item_id, ip.role, p.name FROM item_people ip JOIN people p ON p.id = ip.person_id ORDER BY ip.item_id, ip.role, ip.pos") as $r)
        if (isset($items[$r['item_id']])) $items[$r['item_id']][$r['role'] === 'director' ? 'directors' : 'cast'][] = $r['name'];
    foreach ($pdo->query("SELECT ic.item_id, c.name FROM item_countries ic JOIN countries c ON c.id = ic.country_id ORDER BY ic.item_id, ic.pos") as $r)
        if (isset($items[$r['item_id']])) $items[$r['item_id']]['countries'][] = $r['name'];

    foreach ($pdo->query("SELECT x.item_id, c.name FROM item_collections x JOIN collections c ON c.id = x.collection_id ORDER BY x.item_id, x.pos") as $r)
        if (isset($items[$r['item_id']])) $items[$r['item_id']]['collections'][] = $r['name'];

    $seasonIdx = [];
    foreach ($pdo->query("SELECT id, item_id, name FROM seasons ORDER BY item_id, pos") as $r) {
        if (!isset($items[$r['item_id']]['seasons'])) continue;
        $items[$r['item_id']]['seasons'][] = ['name' => $r['name'], 'eps' => []];
        $seasonIdx[$r['id']] = [$r['item_id'], count($items[$r['item_id']]['seasons']) - 1];
    }
    foreach ($pdo->query("SELECT season_id, num, title, path, size FROM episodes ORDER BY season_id, pos") as $r) {
        if (!isset($seasonIdx[$r['season_id']])) continue;
        [$iid, $si] = $seasonIdx[$r['season_id']];
        $ep = ['t' => $r['title'], 'p' => $r['path'], 's' => (int)$r['size']];
        if ($r['num'] !== null) $ep['e'] = (int)$r['num'];
        $items[$iid]['seasons'][$si]['eps'][] = $ep;
    }

    return array_values($items);
}

function catalog_built(PDO $pdo): string {
    return $pdo->query("SELECT v FROM meta WHERE k = 'built'")->fetchColumn() ?: date('Y-m-d');
}
