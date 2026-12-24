<?php
// Автозаполнение карточки: Википедия/Викиданные и источники, подключённые в настройках
require_once __DIR__ . '/repo.php';
require_once __DIR__ . '/source.php';

function trim_desc(?string $t, int $n = 1100): string {
    $t = trim(preg_replace("/[ \t]+/u", ' ', (string)$t));
    $t = preg_replace("/\n{2,}/u", "\n", $t);
    if (mb_strlen($t) <= $n) return $t;
    $cut = mb_substr($t, 0, $n);
    $p = max(mb_strrpos($cut, '. ') ?: 0, mb_strrpos($cut, "\n") ?: 0);
    return $p > $n * 0.5 ? mb_substr($cut, 0, $p + 1) : $cut . '…';
}

// Источник по умолчанию: подключённый для этого языка, иначе любой подключённый, иначе Википедия
function default_source(): string {
    $r = array_filter(sources(), fn($s) => source_ready($s['id']));
    foreach ($r as $s) if (in_array(lang(), (array)($s['langs'] ?? []), true)) return $s['id'];
    return array_key_first($r) ?? 'wiki';
}

// ---------- Википедия + Викиданные (без ключа) ----------
function wp(array $q, string $lang): array {
    return http_json("https://$lang.wikipedia.org/w/api.php?" . http_build_query($q + ['format' => 'json', 'formatversion' => 2]));
}

function wiki_search(string $query): array {
    $j = wp(['action' => 'query', 'generator' => 'search', 'gsrsearch' => $query, 'gsrlimit' => 10, 'gsrnamespace' => 0,
        'prop' => 'pageimages|description', 'piprop' => 'thumbnail', 'pithumbsize' => 160], lang());
    $pages = $j['query']['pages'] ?? [];
    usort($pages, fn($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
    $out = [];
    foreach ($pages as $p) {
        preg_match('/\b(18|19|20)\d{2}\b/', ($p['title'] ?? '') . ' ' . ($p['description'] ?? ''), $m);
        $out[] = ['source' => 'wiki', 'id' => $p['title'], 'title' => $p['title'], 'orig' => $p['description'] ?? '',
            'year' => $m ? (int)$m[0] : null, 'type' => null, 'poster' => $p['thumbnail']['source'] ?? null];
    }
    return $out;
}

// Постер из карточки-шаблона статьи (поле «Постер»/«Изображение»/image)
function wiki_infobox_image(string $title, string $lang): string {
    try {
        $j = wp(['action' => 'parse', 'page' => $title, 'prop' => 'wikitext', 'section' => 0, 'redirects' => 1], $lang);
        $w = $j['parse']['wikitext'] ?? '';
        if (!preg_match('/\|\s*(?:Постер|Изображение|постер|изображение|image|poster)\s*=\s*(?:\[\[(?:Файл|File|Image|Изображение):)?([^\n|\]]+\.(?:jpe?g|png|gif|webp))/iu', $w, $m)) return '';
        $f = trim($m[1]);
        $j = wp(['action' => 'query', 'titles' => 'File:' . $f, 'prop' => 'imageinfo', 'iiprop' => 'url', 'iiurlwidth' => 400], $lang);
        $ii = $j['query']['pages'][0]['imageinfo'][0] ?? null;
        return $ii['thumburl'] ?? $ii['url'] ?? '';
    } catch (Throwable $e) { return ''; }
}

function wd_labels(array $ids): array {
    $ids = array_values(array_unique(array_filter($ids)));
    $out = [];
    foreach (array_chunk($ids, 50) as $chunk) {
        $j = http_json('https://www.wikidata.org/w/api.php?' . http_build_query(['action' => 'wbgetentities', 'ids' => implode('|', $chunk),
            'props' => 'labels', 'languages' => lang() . '|mul|en|ru', 'format' => 'json']));
        foreach ($j['entities'] ?? [] as $id => $e) $out[$id] = $e['labels'][lang()]['value'] ?? $e['labels']['mul']['value'] ?? $e['labels']['en']['value'] ?? $e['labels']['ru']['value'] ?? null;
    }
    return $out;
}

function wiki_get(string $title): array {
    $j = wp(['action' => 'query', 'titles' => $title, 'redirects' => 1, 'prop' => 'extracts|pageprops|pageimages|info',
        'exintro' => 1, 'explaintext' => 1, 'ppprop' => 'wikibase_item', 'piprop' => 'original', 'inprop' => 'url'], lang());
    $p = $j['query']['pages'][0] ?? null;
    if (!$p || isset($p['missing'])) throw new RuntimeException(t('Статья не найдена'));
    $desc = trim_desc($p['extract'] ?? '');
    $res = ['title' => preg_replace('/\s*\([^()]*(?:фильм|сериал|film|series|sitcom|anime)[^()]*\)$/iu', '', $p['title']),
        'orig' => '', 'year' => null, 'type' => null, 'description' => $desc, 'runtime' => null, 'genres' => [], 'g' => [],
        'directors' => [], 'cast' => [], 'countries' => [], 'kp' => '', 'imdb' => '', 'wiki' => $p['fullurl'] ?? '',
        'poster_url' => $p['original']['source'] ?? ''];
    $head = mb_substr($desc, 0, 200);
    if (preg_match('/мини-сериал|mini-?series|limited series/iu', $head)) $res['type'] = 'mini';
    elseif (preg_match('/^[^.]*?\bis an? [^.,]*\bfilm\b/iu', $head)) $res['type'] = 'movie'; // «is a film based on the TV series»
    else $res['type'] = preg_match('/сериал|(television|TV|streaming|animated|web|drama|comedy|anime) series|sitcom/iu', $head) ? 'series' : 'movie';
    $qid = $p['pageprops']['wikibase_item'] ?? null;
    if ($qid) {
        $e = http_json('https://www.wikidata.org/w/api.php?' . http_build_query(['action' => 'wbgetentities', 'ids' => $qid, 'props' => 'claims|labels|sitelinks', 'languages' => 'en|mul', 'sitefilter' => 'enwiki', 'format' => 'json']))['entities'][$qid] ?? [];
        $c = $e['claims'] ?? [];
        $ids = fn($pr, $lim) => array_slice(array_values(array_filter(array_map(fn($x) => $x['mainsnak']['datavalue']['value']['id'] ?? null, $c[$pr] ?? []))), 0, $lim);
        $val = fn($pr) => $c[$pr][0]['mainsnak']['datavalue']['value'] ?? null;
        $g = $ids('P136', 6); $d = $ids('P57', 3); $a = $ids('P161', 8); $co = $ids('P495', 3);
        $L = wd_labels(array_merge($g, $d, $a, $co));
        $pick = fn($list) => array_values(array_filter(array_map(fn($x) => $L[$x] ?? null, $list)));
        $res['genres'] = $pick($g); $res['directors'] = $pick($d); $res['cast'] = $pick($a); $res['countries'] = $pick($co);
        $res['imdb'] = (string)($val('P345') ?? ''); $res['kp'] = (string)($val('P2603') ?? '');
        $dur = $val('P2047'); if ($dur) $res['runtime'] = (int)round((float)$dur['amount']);
        $date = $val('P577') ?? $val('P580');
        if ($date && preg_match('/^[+-]?(\d{4})/', $date['time'], $m)) $res['year'] = (int)$m[1];
        $res['orig'] = preg_replace('/\s*\([^()]*(film|series|miniseries|TV)[^()]*\)$/i', '', $e['sitelinks']['enwiki']['title'] ?? ($e['labels']['en']['value'] ?? $e['labels']['mul']['value'] ?? ''));
        // на английском оригинальное название — это название на языке фильма
        if (lang() === 'en') $res['orig'] = (string)($val('P1476')['text'] ?? '');
    }
    if (!$res['poster_url']) $res['poster_url'] = wiki_infobox_image($p['title'], lang()) ?: (lang() !== 'en' && ($en = $e['sitelinks']['enwiki']['title'] ?? null) ? wiki_infobox_image($en, 'en') : '');
    if (!$res['year'] && preg_match('/\b(19|20)\d{2}\b/', mb_substr($desc, 0, 300), $m)) $res['year'] = (int)$m[0];
    $res['g'] = norm_genres($res['genres'], $desc);
    return $res;
}

// Поиск по выбранному источнику: подключённый в настройках или 'wiki'
function meta_search(string $source, string $q): array {
    return isset(sources()[$source]) ? source_search(sources()[$source], $q) : wiki_search($q);
}
function meta_get(string $source, string $id, string $lang = ''): array {
    return isset(sources()[$source]) ? source_get(sources()[$source], $id, $lang) : wiki_get($id);
}

// Скачать постер по ссылке и сохранить в базу
function poster_from_url(string $id, string $url): bool {
    if (!$url) return false;
    [$code, $body] = http_get($url, [], 30);
    if ($code !== 200 || $body === '') return false;
    $p = make_poster($body);
    if (!$p) return false;
    set_poster($id, $p[0], $p[1]);
    db()->prepare("UPDATE items SET wide = ? WHERE id = ?")->execute([$p[2] ? 1 : 0, $id]);
    return true;
}

// Записать найденные данные в карточку (используется при импорте)
function apply_meta(string $id, array $m, bool $keepTitle = false): void {
    $cur = load_item($id);
    if (!$cur) return;
    $d = $cur;
    foreach (['orig', 'description', 'runtime', 'kp', 'imdb', 'wiki', 'kp_rating', 'imdb_rating'] as $k) if (!empty($m[$k])) $d[$k] = $m[$k];
    if (!$keepTitle && !empty($m['title'])) $d['title'] = $m['title'];
    if (empty($d['year']) && !empty($m['year'])) $d['year'] = $m['year'];
    foreach (['g', 'genres', 'directors', 'cast', 'countries'] as $k) if (!empty($m[$k])) $d[$k] = $m[$k];
    $d['tmdb'] = $m['tmdb'] ?? null; $d['tmdb_at'] = $m['tmdb_at'] ?? null;
    if (array_key_exists('kp_rating', $m)) $d['rated_at'] = date('Y-m-d H:i:s');
    save_item($d, $id);
    if (!empty($m['poster_url'])) poster_from_url($id, $m['poster_url']);
}

// Автоматически найти фильм/сериал и заполнить карточку. Если источник недоступен — из Википедии
function autofill_item(string $id, array $data): bool {
    static $down = false;
    $source = $down ? 'wiki' : default_source();
    try { return autofill_from($source, $id, $data); }
    catch (RuntimeException $e) {
        if ($source === 'wiki' || $e->getCode() !== 0) throw $e;
        $down = true;
        return autofill_from('wiki', $id, $data);
    }
}
function autofill_from(string $source, string $id, array $data): bool {
    $q = $source !== 'wiki' ? $data['title'] : $data['title'] . ($data['year'] ? ' ' . $data['year'] : '') . ' ' . t($data['type'] === 'movie' ? 'фильм' : 'сериал');
    $res = meta_search($source, $q);
    if (!$res) return false;
    // в источниках тип известен точно: фильм не подставляем вместо сериала
    if ($source !== 'wiki') usort($res, fn($a, $b) => (($a['type'] === 'movie') !== ($data['type'] === 'movie')) <=> (($b['type'] === 'movie') !== ($data['type'] === 'movie')));
    $best = $res[0];
    if (!empty($data['year'])) foreach ($res as $r) if ($r['year'] && abs($r['year'] - $data['year']) <= 1) { $best = $r; break; }
    apply_meta($id, meta_get($source, $best['id']));
    return true;
}

// ---------- Рейтинги ----------
const RATE_DUE = '(kp IS NOT NULL OR imdb IS NOT NULL) AND (rated_at IS NULL OR rated_at < NOW() - INTERVAL 1 DAY)';

// Подключённый источник, который умеет отдавать рейтинги (или обновлять карточки: $what = 'refresh')
function source_with(string $what): ?array {
    foreach (sources() as $s) if (!empty($s[$what]) && source_ready($s['id'])) return $s;
    return null;
}

// Рейтинги одной карточки по ID Кинопоиска или IMDb
function source_ratings(array $s, ?string $kp, ?string $imdb): ?array {
    $by = $kp && isset($s['ratings']['by_kp']) ? 'by_kp' : 'by_imdb';
    if (!isset($s['ratings'][$by]) || ($by === 'by_imdb' && !$imdb)) return null;
    $j = source_call($s, $s['ratings'][$by], ['kp' => $kp, 'imdb' => $imdb]);
    if ($by === 'by_imdb') $j = source_path($j, $s['ratings']['imdb_item']);
    $r = is_array($j) ? source_item($s['get']['fields'], $j) : null;
    return $r && ($by === 'by_kp' || ($r['imdb'] ?? '') === $imdb) ? $r : null;
}

// Обновить рейтинги у нескольких карточек. Возвращает, сколько ещё осталось. Дата изменения карточки не меняется,
// иначе приложение заново скачало бы постеры
function ratings_step(int $n = 5): int {
    if (!$s = source_with('ratings')) return 0;
    $pdo = db();
    $up = $pdo->prepare('UPDATE items SET kp = COALESCE(kp, ?), imdb = COALESCE(imdb, ?), kp_rating = COALESCE(?, kp_rating), imdb_rating = COALESCE(?, imdb_rating), rated_at = NOW(), updated_at = updated_at WHERE id = ?');
    foreach ($pdo->query('SELECT id, kp, imdb FROM items WHERE ' . RATE_DUE . " ORDER BY rated_at IS NOT NULL, rated_at, id LIMIT $n")->fetchAll() as $i) {
        $r = null;
        try { $r = source_ratings($s, $i['kp'], $i['imdb']); }
        catch (RuntimeException $e) { if (!in_array($e->getCode(), [400, 404])) throw $e; } // нет такого ID — пропускаем
        $up->execute([($r['kp'] ?? '') ?: null, ($r['imdb'] ?? '') ?: null, rating_val($r['kp_rating'] ?? null), rating_val($r['imdb_rating'] ?? null), $i['id']]);
    }
    return (int)$pdo->query('SELECT COUNT(*) FROM items WHERE ' . RATE_DUE)->fetchColumn();
}

// Обновить несколько карточек, следующих за $after, каждую на её языке. Нужно источникам, которые запрещают хранить данные
// без обновления. Возвращает последний id или null, если карточки кончились
function refresh_step(string $after, array &$errors, int $n = 3): ?string {
    if (!$s = source_with('refresh')) return null;
    $st = db()->prepare("SELECT id, title, tmdb FROM items WHERE tmdb IS NOT NULL AND id > ? ORDER BY id LIMIT $n");
    $st->execute([$after]);
    $last = null;
    foreach ($st->fetchAll() as $i) {
        $last = $i['id'];
        $p = strrpos($i['tmdb'], '/');
        try { apply_meta($i['id'], source_get($s, substr($i['tmdb'], 0, $p), substr($i['tmdb'], $p + 1)), true); }
        catch (RuntimeException $e) { if ($e->getCode() !== 404) throw $e; $errors[] = $i['title']; }
    }
    return $last;
}
