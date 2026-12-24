<?php
// Подключаемые источники данных. Источник — это файл .json: адреса запросов и список, какое поле ответа куда положить.
// Программного кода в нём нет. Файлы добавляют в админке, раздел «Настройки», они хранятся в таблице settings
require_once __DIR__ . '/db.php';

const SOURCE_FIELDS = ['id', 'title', 'orig', 'year', 'type', 'poster', 'poster_url', 'description', 'runtime', 'genres', 'directors', 'cast', 'countries', 'kp', 'imdb', 'kp_rating', 'imdb_rating'];

function sources(): array {
    static $s = null;
    if ($s !== null) return $s;
    $s = [];
    try {
        foreach (db()->query("SELECT v FROM settings WHERE k LIKE 'source\\_%' ORDER BY k") as $r)
            if (is_array($j = json_decode($r['v'], true))) $s[$j['id']] = $j;
    } catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; } // база ещё не обновлена
    return $s;
}
// Источник добавлен, и ключ введён
function source_ready(string $id): bool { return isset(sources()[$id]) && (empty(sources()[$id]['auth']) || api_key($id) !== ''); }

// Текст источника на языке посетителя
function source_text($v) { return is_array($v) && !array_is_list($v) ? ($v[lang()] ?? $v['en'] ?? reset($v)) : $v; }
function source_name(string $id): string { return isset(sources()[$id]) ? (string)source_text(sources()[$id]['name']) : t('Википедия'); }

function source_urls(array $s): array {
    $r = $s['ratings'] ?? [];
    return array_values(array_filter([$s['search']['url'] ?? '', ...array_values((array)($s['get']['requests'] ?? [])), $s['check']['url'] ?? '', $r['by_kp'] ?? '', $r['by_imdb'] ?? '']));
}
// Сайты, к которым обращается источник: их видно в настройках
function source_hosts(array $s): array { return array_values(array_unique(array_map(fn($u) => parse_url($u, PHP_URL_HOST), source_urls($s)))); }

// Проверить файл источника перед добавлением
function source_parse(string $json): array {
    $bad = fn($why) => new RuntimeException(t('Файл источника не подходит: %s.', $why));
    if (strlen($json) > 60000) throw $bad(t('он слишком большой'));
    $s = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), true);
    if (!is_array($s) || ($s['kinoteka_source'] ?? 0) !== 1) throw $bad(t('это не файл источника Кинотеки'));
    if (!is_string($s['id'] ?? null) || !preg_match('/^[a-z][a-z0-9]{1,19}$/', $s['id']) || $s['id'] === 'wiki' || empty($s['name'])) throw $bad(t('нет имени'));
    foreach (['search', 'get'] as $k) if (!is_array($s[$k]['fields'] ?? null)) throw $bad(t('не описаны поля'));
    if (!is_string($s['search']['url'] ?? null) || !is_string($s['get']['requests']['main'] ?? null)) throw $bad(t('нет адресов запросов'));
    // адрес сайта записан в файле явно и только https
    $site = fn($u) => is_string($u) && preg_match('~^https://([a-z0-9-]+\.)+[a-z]{2,}(/|$)~', $u);
    foreach (source_urls($s) as $u) if (!$site($u)) throw $bad(t('недопустимый адрес'));
    foreach ([$s['key_url'] ?? null, $s['credit']['url'] ?? null] as $u) if ($u !== null && !$site($u)) throw $bad(t('недопустимый адрес'));
    if (isset($s['credit']['logo']) && !preg_match('~^data:image/(svg\+xml|png);base64,[A-Za-z0-9+/=]+$~', $s['credit']['logo'])) throw $bad(t('недопустимый логотип'));
    return $s;
}

// Запрос к источнику. Код исключения — ответ сервера, 0 — связи нет
function source_call(array $s, string $url, array $vars): array {
    $key = api_key($s['id']); $lang = $vars['lang'] ?? lang();
    $vars += ['lang' => $lang, 'locale' => ['ru' => 'ru-RU', 'en' => 'en-US'][$lang] ?? $lang, 'key' => $key];
    $put = fn(string $t, bool $enc) => preg_replace_callback('/\{(\w+)\}/', fn($m) => $enc ? str_replace('%2F', $m[1] === 'id' ? '/' : '%2F', rawurlencode((string)($vars[$m[1]] ?? ''))) : (string)($vars[$m[1]] ?? ''), $t);
    $auth = strlen($key) > 40 && isset($s['auth_long']) ? $s['auth_long'] : ($s['auth'] ?? []);
    $url = $put($url, true); $h = [];
    foreach ($auth['query'] ?? [] as $k => $v) $url .= (str_contains($url, '?') ? '&' : '?') . rawurlencode($k) . '=' . $put($v, true);
    foreach ($auth['headers'] ?? [] as $k => $v) $h[] = "$k: " . $put($v, false);
    try { return http_json($url, $h, min(30, max(3, (int)($s['timeout'] ?? 20)))); }
    catch (RuntimeException $e) {
        $n = source_name($s['id']); $c = $e->getCode();
        if ($c === 0) throw new RuntimeException(t('%s не отвечает. Возможно, он недоступен с этого сервера. Выберите другой источник.', $n), 0);
        if ($c === 401) throw new RuntimeException(t('%s не принял ключ API. Проверьте его в настройках.', $n), $c);
        if (in_array($c, [402, 403, 429])) throw new RuntimeException(t('%s отклонил запрос: исчерпан лимит или ключ не действует. Лимит обновится завтра.', $n), $c);
        if ($c >= 500) throw new RuntimeException(t('%s временно не работает (ошибка %s). Попробуйте позже или выберите другой источник.', $n, $c), $c);
        throw $e;
    }
}

// Значение по пути: a.b, список: a[].name, отбор: a[job=Director].name, элемент: a[0], запасное поле: nameRu/nameEn
function source_path(array $data, string $path) {
    $cur = [$data]; $many = false;
    foreach (explode('.', $path) as $seg) {
        if (!preg_match('~^(@?\w+(?:/\w+)*)(\[(?:(\d+)|(\w+)=([^\]]*))?\])?$~', $seg, $m, PREG_UNMATCHED_AS_NULL)) return null;
        $next = [];
        foreach ($cur as $c) {
            $v = null;
            foreach (explode('/', $m[1]) as $k) if (is_array($c) && !empty($c[$k])) { $v = $c[$k]; break; }
            if ($v === null) continue;
            if ($m[2] === null) $next[] = $v;
            elseif (!is_array($v)) continue;
            elseif ($m[3] !== null) { if (isset($v[(int)$m[3]])) $next[] = $v[(int)$m[3]]; }
            else { $many = true; foreach ($v as $x) if ($m[4] === null || (string)($x[$m[4]] ?? '') === $m[5]) $next[] = $x; }
        }
        $cur = $next;
    }
    return $many ? $cur : ($cur[0] ?? null);
}

function source_field($f, array $d) {
    if (is_string($f)) $f = ['path' => $f];
    if (isset($f['template'])) return preg_replace_callback('/\{([^}]+)\}/', fn($m) => (string)source_path($d, $m[1]), $f['template']);
    $v = null;
    foreach (explode('|', $f['path'] ?? '') as $p) if ($v = source_path($d, $p)) break;
    if (isset($f['lookup']) && is_array($v)) { // названия лежат в отдельном справочнике
        $names = array_column((array)source_path($d, $f['lookup']['in']), $f['lookup']['value'], $f['lookup']['key']);
        $v = array_map(fn($x) => $names[$x] ?? $x, $v);
    }
    $map = fn($x) => isset($f['map']) ? ($f['map'][(string)$x] ?? $f['map']['*'] ?? $x) : $x;
    if (is_array($v)) return array_slice(array_values(array_unique(array_map($map, array_filter($v, 'is_scalar')))), 0, (int)($f['limit'] ?? 20));
    return $v ? ($f['prefix'] ?? '') . $map($v) : ($f['default'] ?? null);
}

// Ответ источника → поля карточки
function source_item(array $fields, array $d): array {
    $r = [];
    foreach (array_intersect_key($fields, array_flip(SOURCE_FIELDS)) as $k => $f) {
        $v = source_field($f, $d);
        $r[$k] = match ($k) {
            'genres', 'directors', 'cast', 'countries' => array_map('strval', (array)$v),
            'year', 'runtime' => (int)substr((string)(is_array($v) ? '' : $v), 0, 4) ?: null,
            'type' => in_array($v, ['movie', 'series', 'mini'], true) ? $v : null,
            'poster', 'poster_url' => is_string($v) && str_starts_with($v, 'https://') ? $v : '',
            'kp_rating', 'imdb_rating' => is_numeric($v) ? (float)$v : null,
            default => is_scalar($v) ? (string)$v : '',
        };
    }
    return $r;
}

function source_search(array $s, string $q): array {
    $c = $s['search'];
    // источник не понимает год в запросе: убираем его и ставим выше совпадения по году
    $year = !empty($c['strip_year']) && preg_match('/^(.+?)\s+\(?((?:18|19|20)\d{2})\)?$/u', $q, $m) ? (int)$m[2] : 0;
    $find = fn($q) => (array)source_path(source_call($s, $c['url'], ['q' => $q]), $c['items']);
    $list = $find($year ? $m[1] : $q);
    if ($year && !$list) $list = $find($q); // год был частью названия
    $out = [];
    foreach ($list as $f) {
        foreach ($c['only'] ?? [] as $k => $ok) if (!in_array($f[$k] ?? null, $ok, true)) continue 2;
        $out[] = ['source' => $s['id']] + source_item($c['fields'], $f);
    }
    if ($year) usort($out, fn($a, $b) => (abs(($a['year'] ?? 0) - $year) > 1) <=> (abs(($b['year'] ?? 0) - $year) > 1));
    return array_slice($out, 0, 12);
}

function source_get(array $s, string $id, string $lang = ''): array {
    if (!preg_match('~^[\w-]+(/[\w-]+)?$~', $id)) throw new RuntimeException(t('Неверный запрос'));
    $lang = $lang ?: lang(); $d = [];
    foreach ($s['get']['requests'] as $k => $url) {
        try { $j = source_call($s, $url, ['id' => $id, 'lang' => $lang]); }
        catch (RuntimeException $e) { if ($k === 'main') throw $e; continue; } // без дополнительных данных карточка тоже полезна
        if ($k === 'main') $d += $j; else $d["@$k"] = $j;
    }
    $r = source_item($s['get']['fields'], $d) + ['title' => '', 'orig' => '', 'description' => '', 'genres' => [], 'kp' => '', 'imdb' => '', 'wiki' => ''];
    $r['description'] = trim_desc($r['description']);
    $r['g'] = norm_genres(array_map(fn($g) => $s['get']['genre_map'][$g] ?? $g, $r['genres']), $r['description']);
    // источник требует обновлять данные: запоминаем, откуда и когда они взяты (колонки tmdb и tmdb_at)
    if (!empty($s['refresh'])) $r += ['tmdb' => "$id/$lang", 'tmdb_at' => date('Y-m-d')];
    return $r;
}

// Проверка ключа
function source_check(array $s): string {
    try { $j = source_call($s, $s['check']['url'] ?? $s['search']['url'], ['q' => 'a']); }
    catch (RuntimeException $e) {
        throw in_array($e->getCode(), $s['check']['bad_key'] ?? [], true) ? new RuntimeException(t('%s не принял ключ API. Проверьте его в настройках.', source_name($s['id']))) : $e;
    }
    $max = isset($s['check']['limit']) ? source_path($j, $s['check']['limit']) : 0;
    return t('Ключ подходит, %s доступен.', source_name($s['id'])) . ($max > 0 ? ' ' . t('Запросов сегодня: %s из %s.', (int)source_path($j, $s['check']['used']), (int)$max) : '');
}

// Те же подписи текстом: их показывает приложение
function source_credits_text(): string {
    $out = [];
    foreach (sources() as $s) if (!empty($s['credit'])) $out[] = source_name($s['id']) . (isset($s['credit']['url']) ? ' (' . $s['credit']['url'] . ')' : '') . (isset($s['credit']['text']) ? '. ' . source_text($s['credit']['text']) : '');
    return implode("\n", $out);
}

// Подписи источников, которых требуют их правила
function source_credits(): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); $out = '';
    foreach (sources() as $s) {
        if (empty($s['credit'])) continue;
        $c = $s['credit']; $name = isset($c['logo']) ? '<img src="' . $e($c['logo']) . '" alt="' . $e(source_name($s['id'])) . '" width="110">' : $e(source_name($s['id']));
        $out .= '<p>' . (isset($c['url']) ? '<a href="' . $e($c['url']) . '" target="_blank" rel="noopener">' . $name . '</a>' : $name) . (isset($c['text']) ? '<br>' . $e(source_text($c['text'])) : '') . "</p>\n";
    }
    return $out;
}
