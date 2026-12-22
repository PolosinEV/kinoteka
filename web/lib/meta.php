<?php
// Автозаполнение карточки: Кинопоиск (kinopoiskapiunofficial.tech или kinopoisk.dev) и Википедия/Викиданные
require_once __DIR__ . '/repo.php';

function trim_desc(?string $t, int $n = 1100): string {
    $t = trim(preg_replace("/[ \t]+/u", ' ', (string)$t));
    $t = preg_replace("/\n{2,}/u", "\n", $t);
    if (mb_strlen($t) <= $n) return $t;
    $cut = mb_substr($t, 0, $n);
    $p = max(mb_strrpos($cut, '. ') ?: 0, mb_strrpos($cut, "\n") ?: 0);
    return $p > $n * 0.5 ? mb_substr($cut, 0, $p + 1) : $cut . '…';
}

function kp_available(): bool { return cfg('kp_api_key') !== ''; }

function kp_type(string $t, bool $serial = false): string {
    $t = strtoupper($t);
    if ($t === 'MINI_SERIES' || $t === 'MINI-SERIES') return 'mini';
    if (in_array($t, ['TV_SERIES', 'TV_SHOW', 'TV-SERIES', 'ANIMATED-SERIES', 'ANIME-SERIES']) || $serial) return 'series';
    return 'movie';
}

// ---------- kinopoiskapiunofficial.tech ----------
function kpu(string $path, array $q = []): array {
    return http_json('https://kinopoiskapiunofficial.tech' . $path . ($q ? '?' . http_build_query($q) : ''), ['X-API-KEY: ' . cfg('kp_api_key')]);
}

// ---------- kinopoisk.dev ----------
function kpd(string $path, array $q = []): array {
    return http_json(rtrim(cfg('kp_dev_url'), '/') . $path . ($q ? '?' . http_build_query($q) : ''), ['X-API-KEY: ' . cfg('kp_api_key')]);
}

function kp_search(string $query): array {
    $out = [];
    if (cfg('kp_provider') === 'dev') {
        $j = kpd('/v1.4/movie/search', ['query' => $query, 'page' => 1, 'limit' => 10]);
        foreach ($j['docs'] ?? [] as $f) $out[] = [
            'source' => 'kp', 'id' => (string)$f['id'], 'title' => $f['name'] ?? $f['alternativeName'] ?? '',
            'orig' => $f['alternativeName'] ?? $f['enName'] ?? '', 'year' => $f['year'] ?? null,
            'type' => kp_type($f['type'] ?? '', !empty($f['isSeries'])), 'poster' => $f['poster']['previewUrl'] ?? $f['poster']['url'] ?? null,
        ];
    } else {
        $j = kpu('/api/v2.1/films/search-by-keyword', ['keyword' => $query, 'page' => 1]);
        foreach ($j['films'] ?? [] as $f) $out[] = [
            'source' => 'kp', 'id' => (string)$f['filmId'], 'title' => $f['nameRu'] ?? $f['nameEn'] ?? '',
            'orig' => $f['nameEn'] ?? '', 'year' => is_numeric($f['year'] ?? null) ? (int)$f['year'] : null,
            'type' => kp_type($f['type'] ?? ''), 'poster' => $f['posterUrlPreview'] ?? null,
        ];
    }
    return $out;
}

function kp_get(string $id): array {
    if (cfg('kp_provider') === 'dev') {
        $f = kpd('/v1.4/movie/' . rawurlencode($id));
        $dirs = []; $cast = [];
        foreach ($f['persons'] ?? [] as $p) {
            $n = $p['name'] ?: ($p['enName'] ?? '');
            if (!$n) continue;
            if (($p['enProfession'] ?? '') === 'director' && count($dirs) < 3) $dirs[] = $n;
            if (($p['enProfession'] ?? '') === 'actor' && count($cast) < 8) $cast[] = $n;
        }
        $raw = array_map(fn($g) => $g['name'], $f['genres'] ?? []);
        $desc = trim_desc($f['description'] ?? $f['shortDescription'] ?? '');
        return [
            'title' => $f['name'] ?? $f['alternativeName'] ?? '', 'orig' => $f['alternativeName'] ?? $f['enName'] ?? '',
            'year' => $f['year'] ?? null, 'type' => kp_type($f['type'] ?? '', !empty($f['isSeries'])),
            'description' => $desc, 'runtime' => $f['movieLength'] ?? $f['seriesLength'] ?? null,
            'genres' => $raw, 'g' => norm_genres($raw, $desc), 'directors' => $dirs, 'cast' => $cast,
            'countries' => array_map(fn($c) => $c['name'], $f['countries'] ?? []),
            'kp' => (string)$f['id'], 'imdb' => $f['externalId']['imdb'] ?? '', 'wiki' => '',
            'poster_url' => $f['poster']['url'] ?? $f['poster']['previewUrl'] ?? '',
        ];
    }
    $f = kpu('/api/v2.2/films/' . rawurlencode($id));
    $dirs = []; $cast = [];
    try {
        foreach (kpu('/api/v1/staff', ['filmId' => $id]) as $p) {
            $n = $p['nameRu'] ?: ($p['nameEn'] ?? '');
            if (!$n) continue;
            if ($p['professionKey'] === 'DIRECTOR' && count($dirs) < 3) $dirs[] = $n;
            if ($p['professionKey'] === 'ACTOR' && count($cast) < 8) $cast[] = $n;
        }
    } catch (Throwable $e) {}
    $raw = array_map(fn($g) => $g['genre'], $f['genres'] ?? []);
    $desc = trim_desc($f['description'] ?? $f['shortDescription'] ?? '');
    return [
        'title' => $f['nameRu'] ?? $f['nameOriginal'] ?? $f['nameEn'] ?? '', 'orig' => $f['nameOriginal'] ?? $f['nameEn'] ?? '',
        'year' => $f['year'] ?? $f['startYear'] ?? null, 'type' => kp_type($f['type'] ?? '', !empty($f['serial'])),
        'description' => $desc, 'runtime' => $f['filmLength'] ?? null,
        'genres' => $raw, 'g' => norm_genres($raw, $desc), 'directors' => $dirs, 'cast' => $cast,
        'countries' => array_map(fn($c) => $c['country'], $f['countries'] ?? []),
        'kp' => (string)$f['kinopoiskId'], 'imdb' => $f['imdbId'] ?? '', 'wiki' => '',
        'poster_url' => $f['posterUrl'] ?? $f['posterUrlPreview'] ?? '',
    ];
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

// Поиск по выбранному источнику: 'kp' или 'wiki'
function meta_search(string $source, string $q): array {
    return $source === 'kp' ? kp_search($q) : wiki_search($q);
}
function meta_get(string $source, string $id): array {
    return $source === 'kp' ? kp_get($id) : wiki_get($id);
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
    foreach (['orig', 'description', 'runtime', 'kp', 'imdb', 'wiki'] as $k) if (!empty($m[$k])) $d[$k] = $m[$k];
    if (!$keepTitle && !empty($m['title'])) $d['title'] = $m['title'];
    if (empty($d['year']) && !empty($m['year'])) $d['year'] = $m['year'];
    foreach (['g', 'genres', 'directors', 'cast', 'countries'] as $k) if (!empty($m[$k])) $d[$k] = $m[$k];
    save_item($d, $id);
    if (!empty($m['poster_url'])) poster_from_url($id, $m['poster_url']);
}

// Автоматически найти фильм/сериал и заполнить карточку
function autofill_item(string $id, array $data): bool {
    $useKp = kp_available();
    $source = $useKp ? 'kp' : 'wiki';
    $q = $useKp ? $data['title'] : $data['title'] . ($data['year'] ? ' ' . $data['year'] : '') . ' ' . t($data['type'] === 'movie' ? 'фильм' : 'сериал');
    $res = meta_search($source, $q);
    if (!$res) return false;
    $best = $res[0];
    if (!empty($data['year'])) foreach ($res as $r) if ($r['year'] && abs($r['year'] - $data['year']) <= 1) { $best = $r; break; }
    apply_meta($id, meta_get($source, $best['id']));
    return true;
}
