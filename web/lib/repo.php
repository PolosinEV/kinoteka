<?php
// Общие функции работы с каталогом в MySQL
require_once __DIR__ . '/db.php';

// Основные жанры каталога (фильтр на сайте) и правила их подбора по исходным жанрам/описанию на русском и английском.
// В базе жанры хранятся по-русски, при показе переводятся
const MAIN_GENRES = [
    'Анимация' => ['анимац', 'мульт', 'аниме', 'animat', 'anime', 'cartoon'], 'Супергерои' => ['супергеро', 'superhero'], 'Боевик' => ['боевик', 'экшен', ' action'],
    'Комедия' => ['комед', 'ситком', 'сатир', 'comed', 'sitcom', 'satir'], 'Приключения' => ['приключен', 'охота за сокров', 'adventur'],
    'Фантастика' => ['фантаст', 'антиутоп', 'путешествиях во времени', 'космическ', 'science fiction', 'sci-fi', 'dystop', 'time travel'], 'Фэнтези' => ['фэнтез', 'сказк', 'fantasy', 'fairy tale'],
    'Триллер' => ['триллер', 'thriller'], 'Драма' => ['драм', 'drama'], 'Криминал' => ['криминал', 'ограблен', 'гангстер', 'полицейск', 'crime', 'heist', 'gangster', 'police'],
    'Детектив' => ['детектив', 'тайна', 'мистери', 'detective', 'mystery'], 'Ужасы' => ['ужас', 'слэшер', 'зомби', 'horror', 'slasher', 'zombie'],
    'Мелодрама' => ['романтич', 'о любви', 'мелодрам', 'romance', 'romantic', 'melodrama'], 'Семейный' => ['семейн', 'детск', 'family', 'children'], 'Мюзикл' => ['музыкальн', 'мюзикл', 'musical'],
    'Катастрофа' => ['катастроф', 'disaster'], 'Шпионский' => ['шпион', ' spy', 'espionage'], 'Спорт' => ['спорт', ' sport'], 'Биография' => ['биограф', 'biograph', 'biopic'],
    'Военный' => ['военн', 'war film', 'military'], 'Документальный' => ['документ', 'documentar'],
];

function norm_genres(array $raw, string $desc = ''): array {
    $out = [];
    $txt = ' ' . mb_strtolower(implode(' ', $raw));
    foreach (MAIN_GENRES as $g => $keys) foreach ($keys as $k) if (mb_strpos($txt, $k) !== false) { $out[] = $g; break; }
    $head = mb_strtolower(mb_substr($desc, 0, 260));
    if (!in_array('Анимация', $out) && preg_match('/мультфильм|мультсериал|аниме|анимацион|animated|anime/u', $head)) array_unshift($out, 'Анимация');
    if (!$out) foreach (MAIN_GENRES as $g => $keys) foreach ($keys as $k) if (mb_strpos($head, $k) !== false) { $out[] = $g; break; }
    return array_slice(array_values(array_unique($out)), 0, 5);
}

// Получить id из справочника (collections, genres, people, countries), создав запись при необходимости
function dict_id(string $table, ?string $name): ?int {
    static $cache = [];
    $name = trim((string)$name);
    if ($name === '') return null;
    if (isset($cache[$table][$name])) return $cache[$table][$name];
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM $table WHERE name = ?");
    $st->execute([$name]);
    $id = $st->fetchColumn();
    if (!$id) { $pdo->prepare("INSERT INTO $table (name) VALUES (?)")->execute([$name]); $id = $pdo->lastInsertId(); }
    return $cache[$table][$name] = (int)$id;
}

function slugify(string $title, $year): string {
    $s = mb_strtolower(trim($title . ($year ? '-' . $year : '')));
    $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
    $s = trim($s, '-');
    return mb_substr($s !== '' ? $s : 'item', 0, 150);
}

function unique_id(string $base): string {
    $st = db()->prepare("SELECT 1 FROM items WHERE id = ?");
    $id = $base; $n = 2;
    while (true) { $st->execute([$id]); if (!$st->fetchColumn()) return $id; $id = $base . '-' . $n++; }
}

// Отметить изменение каталога (сбрасывает кэш catalog.php)
function bump(): void {
    db()->prepare("REPLACE INTO meta (k, v) VALUES ('version', ?), ('built', ?)")->execute([(string)microtime(true), date('Y-m-d')]);
}

function list_split($v): array {
    if (is_array($v)) return array_values(array_filter(array_map('trim', $v), 'strlen'));
    return array_values(array_filter(array_map('trim', preg_split('/[,\n;]+/u', (string)$v)), 'strlen'));
}

// Карточка может входить в несколько коллекций: первая хранится в items.collection_id, остальные в item_collections
function coll_items(int $cid): array {
    $st = db()->prepare('SELECT id FROM items WHERE collection_id = ? OR studio_id = ? UNION SELECT item_id FROM item_collections WHERE collection_id = ?');
    $st->execute([$cid, $cid, $cid]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}
function coll_add(string $id, int $cid): void {
    $st = db()->prepare('UPDATE items SET collection_id = ? WHERE id = ? AND collection_id IS NULL');
    $st->execute([$cid, $id]);
    if (!$st->rowCount()) db()->prepare('INSERT IGNORE INTO item_collections (item_id, collection_id, pos)
        SELECT i.id, ?, (SELECT COALESCE(MAX(x.pos), 0) + 1 FROM item_collections x WHERE x.item_id = i.id) FROM items i WHERE i.id = ? AND i.collection_id <> ?')->execute([$cid, $id, $cid]);
}
function coll_remove(string $id, int $cid): void {
    $pdo = db();
    $pdo->prepare('DELETE FROM item_collections WHERE item_id = ? AND collection_id = ?')->execute([$id, $cid]);
    $pdo->prepare('UPDATE items SET studio_id = NULL WHERE id = ? AND studio_id = ?')->execute([$id, $cid]);
    // на место первой коллекции встаёт следующая
    $st = $pdo->prepare('UPDATE items SET collection_id = (SELECT x.collection_id FROM item_collections x WHERE x.item_id = items.id ORDER BY x.pos LIMIT 1) WHERE id = ? AND collection_id = ?');
    $st->execute([$id, $cid]);
    if ($st->rowCount()) $pdo->prepare('DELETE x FROM item_collections x JOIN items i ON i.id = x.item_id AND i.collection_id = x.collection_id WHERE i.id = ?')->execute([$id]);
}

// Загрузить карточку целиком (для редактора)
function load_item(string $id): ?array {
    $pdo = db();
    $st = $pdo->prepare("SELECT i.*, c.name AS collection, s.name AS studio, (p.item_id IS NOT NULL) AS has_poster
        FROM items i LEFT JOIN collections c ON c.id = i.collection_id LEFT JOIN collections s ON s.id = i.studio_id
        LEFT JOIN posters p ON p.item_id = i.id WHERE i.id = ?");
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return null;
    $q = fn($sql) => (function () use ($pdo, $sql, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s->fetchAll(PDO::FETCH_COLUMN); })();
    $d['collections'] = array_merge($d['collection'] !== null ? [$d['collection']] : [], $q("SELECT c.name FROM item_collections x JOIN collections c ON c.id = x.collection_id WHERE x.item_id = ? ORDER BY x.pos"));
    $d['g'] = $q("SELECT g.name FROM item_genres x JOIN genres g ON g.id = x.genre_id WHERE x.item_id = ? AND x.source = 'main' ORDER BY x.pos");
    $d['genres'] = $q("SELECT g.name FROM item_genres x JOIN genres g ON g.id = x.genre_id WHERE x.item_id = ? AND x.source = 'wikidata' ORDER BY x.pos");
    $d['directors'] = $q("SELECT p.name FROM item_people x JOIN people p ON p.id = x.person_id WHERE x.item_id = ? AND x.role = 'director' ORDER BY x.pos");
    $d['cast'] = $q("SELECT p.name FROM item_people x JOIN people p ON p.id = x.person_id WHERE x.item_id = ? AND x.role = 'actor' ORDER BY x.pos");
    $d['countries'] = $q("SELECT c.name FROM item_countries x JOIN countries c ON c.id = x.country_id WHERE x.item_id = ? ORDER BY x.pos");
    $st = $pdo->prepare("SELECT * FROM seasons WHERE item_id = ? ORDER BY pos");
    $st->execute([$id]);
    $d['seasons'] = $st->fetchAll();
    $es = $pdo->prepare("SELECT * FROM episodes WHERE season_id = ? ORDER BY pos");
    foreach ($d['seasons'] as &$s) { $es->execute([$s['id']]); $s['eps'] = $es->fetchAll(); }
    return $d;
}

// Рейтинг от 0,1 до 10 или null
function rating_val($v): ?float {
    $r = round((float)str_replace(',', '.', (string)$v), 1);
    return $r > 0 && $r <= 10 ? $r : null;
}

// Сохранить основные поля карточки. $d — массив полей, $oldId — id существующей карточки или null
function save_item(array $d, ?string $oldId = null): string {
    $pdo = db();
    // collections — полный список из редактора; импорт передаёт только collection
    $colls = isset($d['collections']) ? array_values(array_unique(array_filter(array_map('trim', (array)$d['collections']), 'strlen'))) : null;
    if ($colls !== null) $d['collection'] = $colls[0] ?? null;
    $f = [
        'type' => in_array($d['type'] ?? '', ['movie', 'series', 'mini']) ? $d['type'] : 'movie',
        'title' => trim($d['title'] ?? '') ?: t('Без названия'),
        'orig' => trim($d['orig'] ?? '') ?: null,
        'year' => ($d['year'] ?? '') !== '' ? (int)$d['year'] : null,
        'collection_id' => dict_id('collections', $d['collection'] ?? null),
        'studio_id' => dict_id('collections', $d['studio'] ?? null),
        'runtime' => ($d['runtime'] ?? '') !== '' ? (int)$d['runtime'] : null,
        'description' => trim(str_replace("\r\n", "\n", $d['description'] ?? '')) ?: null,
        'wiki' => trim($d['wiki'] ?? '') ?: null,
        'kp' => trim($d['kp'] ?? '') ?: null,
        'imdb' => trim($d['imdb'] ?? '') ?: null,
        'kp_rating' => rating_val($d['kp_rating'] ?? null),
        'imdb_rating' => rating_val($d['imdb_rating'] ?? null),
        'rated_at' => $d['rated_at'] ?? null,
        'tmdb' => trim($d['tmdb'] ?? '') ?: null,
        'tmdb_at' => trim($d['tmdb_at'] ?? '') ?: null,
        'wide' => !empty($d['wide']) ? 1 : 0,
        'size' => (int)($d['size'] ?? 0),
        'files' => (int)($d['files'] ?? 0),
        'added' => ($d['added'] ?? '') ?: date('Y-m-d'),
        'path' => trim($d['path'] ?? '') ?: null,
        'file' => trim($d['file'] ?? '') ?: null,
    ];
    if ($oldId === null) {
        $id = unique_id(slugify($f['title'], $f['year']));
        $cols = array_keys($f);
        $pdo->prepare("INSERT INTO items (id, " . implode(',', $cols) . ") VALUES (?" . str_repeat(',?', count($cols)) . ")")
            ->execute(array_merge([$id], array_values($f)));
    } else {
        $id = $oldId;
        $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($f)));
        $pdo->prepare("UPDATE items SET $set, updated_at = NOW() WHERE id = ?")->execute(array_merge(array_values($f), [$id]));
    }
    if ($colls !== null) {
        $pdo->prepare('DELETE FROM item_collections WHERE item_id = ?')->execute([$id]);
        $xc = $pdo->prepare('INSERT INTO item_collections (item_id, collection_id, pos) VALUES (?,?,?)');
        foreach (array_slice($colls, 1) as $i => $c) $xc->execute([$id, dict_id('collections', $c), $i + 1]);
    }
    // жанры, люди, страны
    $pdo->prepare("DELETE FROM item_genres WHERE item_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM item_people WHERE item_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM item_countries WHERE item_id = ?")->execute([$id]);
    $ig = $pdo->prepare("INSERT IGNORE INTO item_genres (item_id, genre_id, source, pos) VALUES (?,?,?,?)");
    foreach (list_split($d['g'] ?? []) as $i => $g) $ig->execute([$id, dict_id('genres', $g), 'main', $i]);
    foreach (list_split($d['genres'] ?? []) as $i => $g) $ig->execute([$id, dict_id('genres', $g), 'wikidata', $i]);
    $ip = $pdo->prepare("INSERT IGNORE INTO item_people (item_id, person_id, role, pos) VALUES (?,?,?,?)");
    foreach (list_split($d['directors'] ?? []) as $i => $p) $ip->execute([$id, dict_id('people', $p), 'director', $i]);
    foreach (list_split($d['cast'] ?? []) as $i => $p) $ip->execute([$id, dict_id('people', $p), 'actor', $i]);
    $ic = $pdo->prepare("INSERT IGNORE INTO item_countries (item_id, country_id, pos) VALUES (?,?,?)");
    foreach (list_split($d['countries'] ?? []) as $i => $c) $ic->execute([$id, dict_id('countries', $c), $i]);
    recount_item($id);
    return $id;
}

// Пересчитать число серий у сериала
function recount_item(string $id): void {
    db()->prepare("UPDATE items i SET episodes = (SELECT COUNT(*) FROM episodes e JOIN seasons s ON s.id = e.season_id WHERE s.item_id = i.id)
        WHERE i.id = ? AND i.type <> 'movie'")->execute([$id]);
}

// Привести картинку к постеру ≤360×540 JPEG. Возвращает [bytes, mime, wide] или null
function make_poster(string $bytes): ?array {
    if ($bytes === '') return null;
    if (!function_exists('imagecreatefromstring')) {
        $info = @getimagesizefromstring($bytes);
        if (!$info) return null;
        return [$bytes, $info['mime'], $info[0] > $info[1] * 0.9];
    }
    $im = @imagecreatefromstring($bytes);
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im);
    $k = min(1, 360 / $w, 540 / $h);
    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start(); imagejpeg($out, null, 84); $jpg = ob_get_clean();
    return [$jpg, 'image/jpeg', $w > $h * 0.9];
}

function set_poster(string $id, string $bytes, string $mime): void {
    $st = db()->prepare("REPLACE INTO posters (item_id, mime, data) VALUES (?,?,?)");
    $st->bindValue(1, $id); $st->bindValue(2, $mime); $st->bindValue(3, $bytes, PDO::PARAM_LOB);
    $st->execute();
    db()->prepare("UPDATE items SET updated_at = NOW() WHERE id = ?")->execute([$id]);
}

// Сертификаты сайтов проверяются по lib/cacert.pem (набор Mozilla с https://curl.se/docs/caextract.html) и хранилищу Windows
function http_get(string $url, array $headers = [], int $timeout = 20): array {
    $headers[] = 'User-Agent: KinotekaHomeCatalog/' . app_version() . ' (self-hosted home media catalog)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_CAINFO => __DIR__ . '/cacert.pem', CURLOPT_ENCODING => '']);
        if (defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        return [$code, $body === false ? '' : $body, $err];
    }
    $ctx = stream_context_create(['http' => ['header' => implode("\r\n", $headers), 'timeout' => $timeout, 'ignore_errors' => true],
        'ssl' => ['cafile' => __DIR__ . '/cacert.pem']]);
    $body = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1];
    return [$code, $body === false ? '' : $body, $body === false ? 'request failed' : ''];
}

function http_json(string $url, array $headers = [], int $timeout = 20): array {
    for ($try = 0; ; $try++) {
        [$code, $body, $err] = http_get($url, array_merge(['Accept: application/json'], $headers), $timeout);
        if ($code !== 429 || $try >= 3) break;
        sleep(2 + 3 * $try); // слишком много запросов — ждём и повторяем
    }
    if ($code !== 200) throw new RuntimeException("HTTP $code" . ($err ? " ($err)" : '') . ' — ' . mb_substr(strip_tags($body), 0, 200), $code);
    $j = json_decode($body, true);
    if (!is_array($j)) throw new RuntimeException(t('Некорректный ответ сервера'));
    return $j;
}
