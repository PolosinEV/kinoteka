<?php
// Разбор movies_list.csv и сравнение с базой: новые фильмы/сериалы, новые серии, пропавшие файлы
require_once __DIR__ . '/repo.php';

const VID_RX = '/\.(mkv|mp4|avi|m4v|mov|wmv|ts|m2ts|iso|mpg|mpeg|webm|flv|vob)$/i';
const SERIES_RX = '/^(tv ?series|series|сериалы|tv)$/iu'; // папка, внутри которой лежат сериалы
const JUNK_RX = '/\b(web-?dl(?:rip)?|webrip|bdrip(?:-avc)?|bd-?remux|dvdrip|satrip|hdtv|hdrip|bluray|blu-ray|\d{3,4}p|x26[45]|h\.?26[45]|hevc|avc|aac|ac3|flac|dts(?:-hd)?|ddp?5\.1|lostfilm|rus|eng|subs?|nf|amzn|itunes)\b/i';

function stem(string $n): string { return preg_replace(VID_RX, '', $n); }

function clean_title(string $s): string {
    $s = preg_replace('/\[[^\]]*\]/u', '', $s);
    $s = preg_replace('/\((?:DVDRip|BluRay[^)]*)\)/iu', '', $s);
    $s = str_replace('_', ' ', $s);
    $s = preg_replace('/(?<=\w)\.(?=\w)/u', ' ', $s);
    $s = preg_replace(JUNK_RX, '', $s);
    $s = preg_replace('/\s*-\s*$/u', '', $s);
    return trim(preg_replace('/\s{2,}/u', ' ', $s), " .-_");
}

// «Название (2001)» → [Название, 2001]
function title_year(string $name): array {
    $s = stem($name);
    if (preg_match('/^(?:\d+\.\s+)?(.+?)\s*\((\d{4})\)\s*$/u', $s, $m)) return [trim($m[1]), (int)$m[2]];
    if (preg_match('/^(.+?) \((\d{4})\. .+\)$/u', $s, $m)) return [trim($m[1]), (int)$m[2]];
    $c = clean_title($s);
    if (preg_match('/^(.+?)[\s(]+((?:19|20)\d{2})\b/u', $c, $m) && mb_strlen(trim($m[1])) > 1) return [trim($m[1], ' ('), (int)$m[2]];
    return [$c !== '' ? $c : $s, null];
}

function season_of_dir(string $d): ?int {
    foreach (['/[Ss]eason[ _]?(\d+)/u', '/(\d+)\s*[Сс]езон/u', '/[Сс]езон\s*(\d+)/u', '/(\d+)\.sezon/u', '/\b[Ss](\d{2})\b/u', '/\.[Ss](\d{2})\./u', '/^S(\d+)$/u'] as $rx)
        if (preg_match($rx, $d, $m)) return (int)$m[1];
    return null;
}

// Имя файла серии → [сезон|null, номер|null, название]
function epinfo(string $name): array {
    $st = stem($name);
    foreach (['/[Ss](\d{1,2})[ ._]?[Ee][Pp]?(\d{1,3})/u', '/\b(\d{1,2})x(\d{2})\b/u'] as $rx)
        if (preg_match($rx, $st, $m, PREG_OFFSET_CAPTURE)) {
            $rest = substr($st, $m[0][1] + strlen($m[0][0]));
            return [(int)$m[1][0], (int)$m[2][0], clean_title($rest)];
        }
    if (preg_match('/^(\d{1,3})(?:-\d+)?[ .\-_]+(.*)$/u', $st, $m)) return [null, (int)$m[1], clean_title($m[2])];
    if (preg_match('/(\d{1,3})\s*сер/u', $st, $m)) return [null, (int)$m[1], ''];
    return [null, null, clean_title($st)];
}

function ep_title(string $t, int $num): string {
    return ($t === '' || ctype_digit($t) || !preg_match('/[\p{L}\p{N}]{2}/u', $t)) ? "Серия $num" : $t;
}

// Определить сезон и серию по относительному пути внутри папки сериала
function ep_place(array $rel, string $type): array {
    $dirs = array_slice($rel, 0, -1); $name = end($rel);
    if ($type === 'mini') $dirs = [];
    $sd = null;
    foreach (array_reverse($dirs) as $d) if (($sd = season_of_dir($d)) !== null) break;
    [$s, $e, $t] = epinfo($name);
    $sn = $sd ?? $s;
    if ($sn) $label = "Сезон $sn";
    elseif ($type === 'mini') $label = 'Серии';
    elseif ($dirs) $label = clean_title(end($dirs)) ?: end($dirs);
    else $label = 'Серии';
    return [$label, $sn, $e, $t];
}

function parse_date(string $s): string {
    foreach (['d.m.Y H:i:s', 'd.m.Y G:i:s', 'm/d/Y g:i:s A', 'm/d/Y H:i:s', 'Y-m-d H:i:s', 'd.m.Y'] as $f) {
        $d = DateTime::createFromFormat($f, trim($s));
        if ($d) return $d->format('Y-m-d');
    }
    $t = strtotime($s);
    return $t ? date('Y-m-d', $t) : date('Y-m-d');
}

function read_csv(string $file): array {
    $fh = fopen($file, 'r');
    if (!$fh) throw new RuntimeException(t('Не удалось открыть файл'));
    $head = fgetcsv($fh, 0, ',', '"', '');
    if (!$head) throw new RuntimeException(t('Пустой файл'));
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
    $delim = ',';
    if (count($head) === 1 && str_contains($head[0], ';')) { rewind($fh); fgets($fh); $head = explode(';', trim(preg_replace('/^\xEF\xBB\xBF/', '', $head[0]), '"')); $delim = ';'; }
    $idx = array_flip(array_map(fn($h) => strtolower(trim($h, "\" \t")), $head));
    if (!isset($idx['path'])) throw new RuntimeException(t('В файле нет колонки Path. Нужен CSV, выгруженный командой PowerShell.'));
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
        $p = trim($r[$idx['path']] ?? '');
        if ($p === '' || !preg_match(VID_RX, $p)) continue;
        if (stripos(basename(str_replace('\\', '/', $p)), 'sample') !== false) continue;
        $rows[] = ['full' => $p, 'size' => (int)($r[$idx['length']] ?? 0), 'date' => parse_date($r[$idx['lastwritetime']] ?? '')];
    }
    fclose($fh);
    return $rows;
}

function lc(string $p): string { return mb_strtolower(rtrim($p, '\\')); }

// Общая папка всех файлов списка: подсказка, если адрес медиатеки не указан или не совпал
function guess_root(array $paths): string {
    $c = null;
    foreach ($paths as $p) {
        $d = array_slice(explode('\\', $p), 0, -1);
        if ($c === null) { $c = $d; continue; }
        $n = 0;
        while (isset($c[$n], $d[$n]) && mb_strtolower($c[$n]) === mb_strtolower($d[$n])) $n++;
        $c = array_slice($c, 0, $n);
    }
    $c ??= []; $min = ($c[0] ?? 'x') === '' ? 4 : 1; // \\сервер\папка или диск
    if (count($c) > $min && preg_match(SERIES_RX, end($c))) array_pop($c);
    return count($c) >= $min ? implode('\\', $c) : '';
}

// Лежит ли файл в папке
function under(?string $p, string $root): bool { return $root !== '' && str_starts_with(lc((string)$p) . '\\', lc($root) . '\\'); }

// Вымышленные карточки из установщика: файлов на NAS у них нет и не было
function is_sample(array $it, string $root): bool {
    return under($it['path'], $root) && in_array(substr(lc((string)$it['path']), strlen(lc($root)) + 1), [
        'примеры\последний рейс авроры (1974)', 'примеры\маяк на краю города',
        'samples\the last flight of aurora (1974)', 'samples\the lighthouse at the edge of town'], true);
}

function cards_under(string $root): int {
    return count(array_filter(db()->query('SELECT path, file FROM items')->fetchAll(), fn($i) => under($i['file'] ?: $i['path'], $root)));
}

// Меняется адрес папки: спросить, та же ли она? Не спрашиваем, если по новому адресу карточки уже есть
function root_question(string $old, string $new): bool {
    return $old !== '' && lc($old) !== lc($new) && !cards_under($new) && cards_under($old);
}

// Прежний адрес той же папки: в ней лежат те же файлы, что и в списке. Пусто, если совпало меньше половины
function moved_from(array $rows, string $root): string {
    if ($root === '' || cards_under($root)) return '';
    $have = [];
    foreach ($rows as $f) if (under($f['full'], $root))
        for ($d = substr(lc($f['full']), strlen(lc($root)) + 1); $d !== ''; $d = substr($d, 0, (int)strrpos($d, '\\'))) $have[$d] = true;
    $votes = [];
    foreach (db()->query('SELECT path, file FROM items') as $i) {
        $parts = explode('\\', (string)($i['file'] ?: $i['path']));
        for ($n = ($parts[0] === '' ? 4 : 1); $n < count($parts); $n++)
            if (isset($have[lc(implode('\\', array_slice($parts, $n)))])) { $b = implode('\\', array_slice($parts, 0, $n)); $votes[$b] = ($votes[$b] ?? 0) + 1; break; }
    }
    arsort($votes); $old = (string)array_key_first($votes);
    return $votes && $votes[$old] * 2 >= cards_under($old) ? $old : '';
}

// Заменить адрес папки в карточках, сериях и истории просмотра
function move_root(string $old, string $new): int {
    $pdo = db(); $n = cards_under($old); $len = mb_strlen($old);
    $pdo->beginTransaction();
    foreach ([['items', 'path', ', updated_at = updated_at'], ['items', 'file', ', updated_at = updated_at'], ['episodes', 'path', ''], ['history', 'path', ', path_key = MD5(path)']] as [$table, $col, $more])
        $pdo->prepare("UPDATE IGNORE $table SET $col = CONCAT(?, SUBSTRING($col, ?))$more WHERE LOWER(LEFT(CONCAT($col, '\\\\'), ?)) COLLATE utf8mb4_bin = ?")
            ->execute([$new, $len + 1, $len + 1, mb_strtolower($old) . '\\']);
    $pdo->commit();
    return $n;
}

// Серии среди фильмов, даже если всё свалено в одну папку. Узнаём по имени файла:
// точно серия — «Название.S01E02», «Название 1x02»; похоже на серию — «2 серия», «2 из 6», «E02», «Название 02», «2 Название»
const EP_SURE = '/(?<![\p{L}\d])(?:S\d{1,2}[ ._-]?EP?(\d{1,3})|\d{1,2}x(\d{2}))(?!\d)/iu';
const EP_LIKE = '/(?<![\p{L}\d])(?:(\d{1,3})(?:-?я)?\s*сери[яи]|сери[яи]\s*(\d{1,3})|(\d{1,3})\s*из\s*\d{1,3}|(?:EP?|Episode)[ ._]?(\d{2,3}))(?![\p{L}\d])/iu';
const EP_TAIL = '/[ ._-]+(\d{2,3})(?=\s*(?:$|[\[(](?!(?:19|20)\d{2}[\])])|\s-\s))/u';
const COMMON_DIR = '/^(movies?|films?|video|видео|фильмы?|кино|сериалы|мультфильмы|мультики|аниме|anime|downloads?|загрузки|торренты|torrents?|новая папка.*|new folder.*|разное|temp)$/iu';
const SEASON_DIR = '/^(season|сезон|s)[ ._]*\d+|^\d+[ ._-]*(й\s*)?(сезон|season)/iu';

// Название сериала из имени папки или начала имени файла → [название, год]
function show_title(string $n): array {
    $n = preg_replace('/(?<![\p{L}\d])(?:S\d{1,2}(?!\p{L})|(?:season|сезон)[ ._]*\d+|\d+[ ._-]*(?:й\s*)?(?:season|сезон)).*$/iu', '', str_replace('_', ' ', $n));
    if (preg_match('/^(.+?)\s*\((\d{4})\)[\s.-]*$/u', $n, $m)) return [$m[1], (int)$m[2]];
    if (preg_match('/^(.+?)[ .(\[]+((?:19|20)\d{2})[ .)\]-]*$/u', $n, $m)) return [clean_title($m[1] . '.x') === '' ? $m[1] : clean_title($m[1]), (int)$m[2]];
    return [trim(clean_title($n), " .-_(["), null];
}

// Файл → группа: key, dir, whole (вся папка — один сериал), title, year, num, coll (в папке есть и другое)
function mini_groups(array $files, array $all, string $root): array {
    $dirs = [];
    foreach ($files as $f) {
        $dir = substr($f['full'], 0, strrpos($f['full'], '\\')); $season = false;
        if (strlen($dir) > strlen($root) && preg_match(SEASON_DIR, substr($dir, strrpos($dir, '\\') + 1))) { $dir = substr($dir, 0, strrpos($dir, '\\')); $season = true; }
        $st = stem(substr($f['full'], strrpos($f['full'], '\\') + 1)); $x = ['f' => $f['full'], 'dir' => $dir, 'season' => $season, 'num' => null, 'show' => null, 'sure' => false];
        foreach ([EP_SURE, EP_LIKE, EP_TAIL] as $i => $rx) if (preg_match($rx, $st, $m, PREG_OFFSET_CAPTURE)) {
            $x['num'] = (int)end($m)[0]; $x['sure'] = $i === 0; $x['dash'] = $i === 2; $x['show'] = show_title(substr($st, 0, $m[0][1])); break;
        }
        if (preg_match('/^(\d{1,3})(?:[ ._-]+(.*\p{L}.*))?$/u', $st, $m)) { $x['lead'] = (int)$m[1]; $x['name'] = isset($m[2]) ? show_title($m[2]) : null; }
        $dirs[lc($dir)][] = $x;
    }
    $out = []; $whole = [];
    foreach ($dirs as $ld => $list) {
        $dir = $list[0]['dir']; $name = substr($dir, strrpos($dir, '\\') + 1); $n = count($list);
        [$ft, $fy] = show_title($name);
        $has = fn($fn) => count(array_filter($list, $fn));
        $sure = $has(fn($x) => $x['sure']); $marked = $has(fn($x) => $x['num'] !== null && empty($x['dash'])); $dash = $has(fn($x) => $x['num'] !== null);
        $plain = $has(fn($x) => isset($x['lead']) && empty($x['name'][1])); $bare = $has(fn($x) => isset($x['lead']) && $x['name'] === null);
        $shows = []; foreach ($list as $x) if ($x['sure'] && $x['show'][0] !== '') $shows[mb_strtolower($x['show'][0])] = true;
        $own = strlen($dir) > strlen($root) && $ft !== '' && !preg_match(COMMON_DIR, $name) && count($shows) < 2;
        // «01. Пилот», «02. Прачечная» — серии; «1. Гарри Поттер и…» в папке «Гарри Поттер» — разные фильмы
        // «Штрафбат 01», «Штрафбат 02» — серии; «Рокки 2», «Рокки 3» без нуля — разные фильмы
        $zero = fn($g) => count(array_unique(array_map(fn($x) => mb_strtolower($x['show'][0] ?? ''), $g))) === 1 && array_filter($g, fn($x) => $x['num'] > 0 && $x['num'] < 10);
        $alien = !$has(fn($x) => isset($x['name']) && mb_stripos($x['name'][0], $ft) !== false);
        $split = season_of_dir($name) !== null;
        if ($own && ($split || $sure === $n || $has(fn($x) => $x['season']) || $n > 1 && ($marked === $n || $bare === $n || $plain === $n && ($fy || $n >= 8 || $n > 2 && $alien) || $dash === $n && $zero($list)))) {
            // «Друзья 1 сезон» и «Друзья 2 сезон» рядом — один сериал
            $g = ['key' => $split ? lc(substr($dir, 0, strrpos($dir, '\\'))) . '|' . mb_strtolower($ft) : $ld, 'dir' => $split ? substr($dir, 0, strrpos($dir, '\\')) : $dir, 'whole' => !$split, 'title' => $ft, 'year' => $fy, 'coll' => false];
            foreach ($list as $x) $out[lc($x['f'])] = $g + ['num' => $x['num'] ?? $x['lead'] ?? null];
            if (!$split) $whole[$ld] = $g;
            continue;
        }
        // папка общая: собираем по названию
        $same = [];
        foreach ($list as $x) {
            if ($x['num'] !== null && $x['show'][0] !== '') $same['s|' . mb_strtolower($x['show'][0])][] = $x + ['t' => $x['show']];
            elseif (isset($x['name'])) $same['n|' . mb_strtolower(implode('|', $x['name']))][] = $x + ['t' => $x['name']];
        }
        foreach ($same as $k => $g) {
            $nums = count(array_unique(array_map(fn($x) => $x['num'] ?? $x['lead'], $g))); $isSure = (bool)array_filter($g, fn($x) => $x['sure']);
            if (!$isSure && ($nums < 2 || !empty($g[0]['dash']) && !$zero($g))) continue;
            $year = max(array_map(fn($x) => $x['t'][1] ?? 0, $g)) ?: ($own ? $fy : null);
            foreach ($g as $x) $out[lc($x['f'])] = ['key' => $ld . '|' . $k, 'dir' => $dir, 'whole' => $own && count($g) === ($all[$ld] ?? 0), 'title' => $x['t'][0], 'year' => $year, 'coll' => $own, 'num' => $x['num'] ?? $x['lead']];
        }
    }
    // «Спецвыпуски» и другие подпапки внутри папки сериала
    foreach ($files as $f) for ($d = $lf = lc($f['full']); !isset($out[$lf]) && ($p = strrpos($d, '\\')) !== false && $p > strlen($root); ) {
        $d = substr($d, 0, $p);
        if (isset($whole[$d])) $out[$lf] = $whole[$d] + ['num' => null];
    }
    return $out;
}
// Название серии без названия самого сериала: «Два капитана (Татариновы) 2 из 6 с. Шкипер» → «Татариновы»
function mini_ep_title(string $t, string $show): string {
    $t = preg_replace('/\s*\b\d{1,3}\s*из\s*\d{1,3}\b.*$/u', '', $t);
    $t = preg_replace('/^.*?\s-\s\d{2,3}\s-\s|(?<=\p{L})[ ._-]+0\d$/u', '', $t);
    $t = preg_replace('/(?<![\p{L}\d])(?:EP?|Episode)[ ._]?\d{2,3}(?![\p{L}\d])/iu', '', $t);
    if (mb_stripos($t, $show) === 0) $t = mb_substr($t, mb_strlen($show));
    $t = preg_replace('/^\W*\(?(?:19|20)\d{2}\)?\W*$/u', '', $t);
    return trim($t, " .-_()");
}

// Главная функция: строит план изменений
function build_plan(array $rows): array {
    $pdo = db();
    $root = lc(nas_root());
    $items = $pdo->query("SELECT i.id, i.type, i.title, i.path, i.file, c.name AS collection FROM items i LEFT JOIN collections c ON c.id = i.collection_id")->fetchAll();
    $byFile = []; $byFolder = [];
    foreach ($items as $it) {
        if ($it['file']) $byFile[lc($it['file'])] = $it['id'];
        if ($it['path'] && !preg_match(VID_RX, $it['path'])) $byFolder[lc($it['path'])] = $it['id'];
        elseif ($it['path'] && !$it['file']) $byFile[lc($it['path'])] = $it['id'];
    }
    $itemById = array_column($items, null, 'id');
    $eps = $pdo->query("SELECT e.id, e.path, s.item_id FROM episodes e JOIN seasons s ON s.id = e.season_id")->fetchAll();
    $epFile = []; $epFolder = [];
    foreach ($eps as $e) { if (preg_match(VID_RX, $e['path'])) $epFile[lc($e['path'])] = $e; else $epFolder[lc($e['path'])] = $e; }

    $seenItem = []; $seenEp = []; $itemSize = []; $itemFiles = []; $epSize = [];
    $newEps = []; $unknown = []; $known = []; // known: файл → сериал, в котором он уже есть
    foreach ($rows as $f) {
        $lf = lc($f['full']);
        $owner = null; $ep = null;
        if (isset($epFile[$lf])) $ep = $epFile[$lf];
        if (!$ep && isset($byFile[$lf])) $owner = $byFile[$lf];
        if (!$ep && !$owner) {
            // поднимаемся по папкам: диск Blu-ray серии → папка фильма/сериала
            $dir = $lf;
            while (($pos = strrpos($dir, '\\')) !== false && strlen($dir) > strlen($root)) {
                $dir = substr($dir, 0, $pos);
                if (isset($epFolder[$dir])) { $ep = $epFolder[$dir]; break; }
                if (isset($byFolder[$dir])) { $owner = $byFolder[$dir]; break; }
            }
        }
        if ($ep) {
            $seenEp[$ep['id']] = true; $epSize[$ep['id']] = ($epSize[$ep['id']] ?? 0) + $f['size'];
            $owner = $ep['item_id'];
        } elseif ($owner && $itemById[$owner]['type'] !== 'movie' && !isset($byFile[$lf])) {
            // новая серия существующего сериала
            $base = rtrim($itemById[$owner]['path'], '\\');
            $rel = explode('\\', substr($f['full'], strlen($base) + 1));
            [$label, $sn, $num, $t] = ep_place($rel, $itemById[$owner]['type']);
            $newEps[$owner][] = ['key' => md5($lf), 'season' => $label, 'sn' => $sn, 'num' => $num, 'title' => $t, 'path' => $f['full'], 'size' => $f['size']];
        } elseif (!$owner) { $unknown[] = $f; continue; }
        if ($itemById[$owner]['type'] !== 'movie') $known[$lf] = $owner;
        $seenItem[$owner] = true;
        $itemSize[$owner] = ($itemSize[$owner] ?? 0) + $f['size'];
        $itemFiles[$owner] = ($itemFiles[$owner] ?? 0) + 1;
    }

    // группировка неизвестных файлов в новые карточки
    $groups = [];
    $folderColl = [];
    foreach ($items as $it) {
        $p = $it['file'] ?: $it['path'];
        if ($it['collection'] && under($p, nas_root())) { $parts = explode('\\', substr($p, strlen(nas_root()) + 1)); if (count($parts) > 2) $folderColl[mb_strtolower($parts[0] . '\\' . $parts[1])] = $it['collection']; }
    }
    $nasRoot = nas_root(); $outside = []; // файлы вне папки медиатеки
    $inside = []; $all = [];
    foreach ($rows as $f) if ($nasRoot !== '' && str_starts_with(lc($f['full']), lc($nasRoot) . '\\')) $inside[] = $f;
    foreach ($rows as $f) for ($d = lc($f['full']); ($p = strrpos($d, '\\')) !== false && $p >= strlen(lc($nasRoot)); ) { $d = substr($d, 0, $p); $all[$d] = ($all[$d] ?? 0) + 1; }
    $minis = mini_groups($inside, $all, $nasRoot);
    $ownerOf = [];
    foreach ($known as $lf => $id) if (isset($minis[$lf])) $ownerOf[$minis[$lf]['key']] = $id;
    foreach ($unknown as $f) {
        if ($nasRoot === '' || !str_starts_with(lc($f['full']), lc($nasRoot) . '\\')) { $outside[] = $f['full']; continue; }
        $parts = explode('\\', substr($f['full'], strlen($nasRoot) + 1));
        $top = $parts[0];
        $isSeries = count($parts) > 2 && !preg_match('/^(movies|фильмы)$/iu', $top) && preg_match(SERIES_RX, $top);
        if ($isSeries) {
            $key = $nasRoot . '\\' . $parts[0] . '\\' . $parts[1];
            $g = &$groups[lc($key)];
            $g ??= ['type' => 'series', 'folder' => $key, 'name' => $parts[1], 'files' => [], 'rel' => []];
            $g['files'][] = $f + ['rel' => array_slice($parts, 2)];
            unset($g); continue;
        }
        if ($m = $minis[lc($f['full'])] ?? null) {
            $rel = explode('\\', substr($f['full'], strlen($m['dir']) + 1));
            if ($id = $ownerOf[$m['key']] ?? null) { // новая серия уже добавленного сериала
                [$label, $sn, $num, $t] = ep_place($rel, $itemById[$id]['type']);
                $newEps[$id][] = ['key' => md5(lc($f['full'])), 'season' => $label, 'sn' => $sn, 'num' => $m['num'] ?? $num, 'title' => mini_ep_title($t, $m['title']), 'path' => $f['full'], 'size' => $f['size']];
                $seenItem[$id] = true; $itemSize[$id] = ($itemSize[$id] ?? 0) + $f['size']; $itemFiles[$id] = ($itemFiles[$id] ?? 0) + 1;
                continue;
            }
            $g = &$groups['mini|' . $m['key']];
            $g ??= ['type' => 'series', 'mini' => $m, 'folder' => $m['whole'] ? $m['dir'] : $f['full'], 'name' => $m['title'], 'files' => [],
                'coll_dir' => $m['coll'] && !$m['whole'] && count($parts) > 2 ? $parts[0] . '\\' . $parts[1] : null, 'parts' => $parts];
            $g['files'][] = $f + ['rel' => $rel, 'num' => $m['num']];
            unset($g); continue;
        }
        $bd = null;
        foreach ($parts as $i => $p) if (in_array(strtoupper($p), ['BDMV', 'VIDEO_TS'])) { $bd = $i; break; }
        if ($bd !== null && $bd > 0) { $key = $nasRoot . '\\' . implode('\\', array_slice($parts, 0, $bd)); $name = $parts[$bd - 1]; $isFolder = true; }
        else { $key = $f['full']; $name = end($parts); $isFolder = false; }
        $g = &$groups[lc($key)];
        $g ??= ['type' => 'movie', 'folder' => $isFolder ? $key : null, 'file' => $isFolder ? null : $key, 'name' => $name, 'files' => [],
            'coll_dir' => ($bd ?? count($parts) - 1) > 1 ? $parts[0] . '\\' . $parts[1] : null, 'parts' => $parts];
        $g['files'][] = $f;
        unset($g);
    }
    // сколько новых фильмов в каждой подпапке (для определения коллекций)
    $perDir = [];
    foreach ($groups as $g) if (!empty($g['coll_dir'])) $perDir[$g['coll_dir']] = ($perDir[$g['coll_dir']] ?? 0) + 1;

    $newItems = [];
    foreach ($groups as $k => $g) {
        $size = array_sum(array_column($g['files'], 'size'));
        $added = min(array_column($g['files'], 'date'));
        $item = ['key' => md5($k), 'type' => $g['type'], 'size' => $size, 'files' => count($g['files']), 'added' => $added, 'collection' => '', 'seasons' => []];
        if ($g['type'] === 'series') {
            [$title, $year] = title_year($g['name']);
            $title = preg_replace('/\s*\b[Ss]\d{2}\b.*$/u', '', $title) ?: $title;
            $item += ['title' => $title, 'year' => $year, 'path' => $g['folder'], 'file' => null];
            if (count($g['files']) <= 12 && !array_filter($g['files'], fn($f) => count($f['rel']) > 1 || epinfo(end($f['rel']))[0])) $item['type'] = 'mini';
            if ($m = $g['mini'] ?? null) {
                $item['title'] = $m['title']; $item['year'] = $m['year'];
                $sn = array_unique(array_map(fn($f) => ep_place($f['rel'], 'series')[1] ?: 1, $g['files']));
                $item['type'] = count($g['files']) <= 12 && count($sn) === 1 ? 'mini' : 'series';
                if ($g['coll_dir']) $item['collection'] = $folderColl[mb_strtolower($g['coll_dir'])] ?? preg_replace('/\s*\(\d{4}(?:-\d{4})?\)\s*$/u', '', $g['parts'][1]);
            }
            $seasons = [];
            foreach ($g['files'] as $f) {
                [$label, $sn, $num, $t] = ep_place($f['rel'], $item['type']);
                if ($m) { $num = $f['num'] ?? $num; $t = mini_ep_title($t, $m['title']); }
                $seasons[$label]['sn'] = $sn;
                $seasons[$label]['eps'][] = ['num' => $num, 'title' => $t, 'path' => $f['full'], 'size' => $f['size']];
            }
            uksort($seasons, fn($a, $b) => [$seasons[$a]['sn'] === null, $seasons[$a]['sn'] ?? 0, $a] <=> [$seasons[$b]['sn'] === null, $seasons[$b]['sn'] ?? 0, $b]);
            foreach ($seasons as $label => $s) {
                usort($s['eps'], fn($a, $b) => [$a['num'] === null, $a['num'] ?? 0, $a['path']] <=> [$b['num'] === null, $b['num'] ?? 0, $b['path']]);
                foreach ($s['eps'] as $i => &$e) { $e['num'] ??= $i + 1; $e['title'] = ep_title($e['title'], $e['num']); } unset($e);
                $item['seasons'][] = ['name' => $label, 'eps' => $s['eps']];
            }
        } else {
            $single = $g['coll_dir'] && ($perDir[$g['coll_dir']] ?? 0) === 1 && !isset($folderColl[mb_strtolower($g['coll_dir'])]);
            $src = $single ? $g['parts'][1] : $g['name'];
            // «Начало (2010)\inception.mkv»: название берём у папки, если видео в ней одно
            if (count($g['parts']) === 2 && ($all[lc($nasRoot . '\\' . $g['parts'][0])] ?? 0) === 1 && preg_match('/\(\d{4}\)\s*$/', $g['parts'][0])) $src = $g['parts'][0];
            [$title, $year] = title_year($src);
            if (!$year) [, $year] = title_year($g['name']);
            $title = preg_replace('/^\d+\.\s*/u', '', $title);
            if ($g['coll_dir'] && !$single) {
                $item['collection'] = $folderColl[mb_strtolower($g['coll_dir'])] ?? preg_replace('/\s*\(\d{4}(?:-\d{4})?\)\s*$/u', '', $g['parts'][1]);
            }
            $item += ['title' => $title, 'year' => $year, 'path' => $g['folder'] ?? $g['file'], 'file' => $g['file']];
        }
        $newItems[] = $item;
    }
    usort($newItems, fn($a, $b) => strcmp($a['path'], $b['path']));

    $missingItems = [];
    $other = 0; // карточки из других папок: в этом списке их и не должно быть
    $samples = 0;
    foreach ($items as $it) {
        if (!isset($seenItem[$it['id']]) && is_sample($it, $nasRoot)) { $samples++; $missingItems[] = $it + ['sample' => true]; }
        elseif (!under($it['file'] ?: $it['path'], $nasRoot)) $other++;
        elseif (!isset($seenItem[$it['id']])) $missingItems[] = $it;
    }
    $missingEps = [];
    $epTitles = [];
    if ($eps) {
        foreach ($pdo->query("SELECT e.id, e.title, e.path, i.title AS item_title, i.id AS item_id FROM episodes e JOIN seasons s ON s.id = e.season_id JOIN items i ON i.id = s.item_id") as $e)
            if (!isset($seenEp[$e['id']]) && isset($seenItem[$e['item_id']]) && under($e['path'], $nasRoot)) $missingEps[] = $e;
    }
    return ['outside' => $outside, 'inside' => count($inside), 'other' => $other, 'samples' => $samples, 'rows' => count($rows), 'new_items' => $newItems, 'new_eps' => $newEps, 'missing_items' => $missingItems, 'missing_eps' => $missingEps,
        'item_size' => $itemSize, 'item_files' => $itemFiles, 'ep_size' => $epSize, 'titles' => array_column($items, 'title', 'id')];
}

// Применить выбранные изменения
function apply_plan(array $plan, array $sel, bool $autofill): array {
    $pdo = db();
    $log = ['added' => 0, 'eps' => 0, 'deleted' => 0, 'eps_deleted' => 0, 'filled' => 0, 'errors' => []];
    $pdo->beginTransaction();
    // размеры существующих
    $u = $pdo->prepare("UPDATE items SET size = ?, files = ? WHERE id = ? AND (size <> ? OR files <> ?)");
    foreach ($plan['item_size'] as $id => $s) $u->execute([$s, $plan['item_files'][$id], $id, $s, $plan['item_files'][$id]]);
    $ue = $pdo->prepare("UPDATE episodes SET size = ? WHERE id = ?");
    foreach ($plan['ep_size'] as $id => $s) $ue->execute([$s, $id]);

    $insS = $pdo->prepare("INSERT INTO seasons (item_id, pos, name) VALUES (?,?,?)");
    $insE = $pdo->prepare("INSERT INTO episodes (season_id, pos, num, title, path, size) VALUES (?,?,?,?,?,?)");
    $created = [];
    foreach ($plan['new_items'] as $it) {
        if (empty($sel['new'][$it['key']])) continue;
        $ov = $sel['edit'][$it['key']] ?? [];
        $data = ['type' => $ov['type'] ?? $it['type'], 'title' => $ov['title'] ?? $it['title'], 'year' => $ov['year'] ?? $it['year'],
            'collection' => $ov['collection'] ?? $it['collection'], 'size' => $it['size'], 'files' => $it['files'], 'added' => $it['added'],
            'path' => $it['path'], 'file' => $it['file']];
        $id = save_item($data);
        foreach ($it['seasons'] as $si => $s) {
            $insS->execute([$id, $si, $s['name']]);
            $sid = (int)$pdo->lastInsertId();
            foreach ($s['eps'] as $ei => $e) $insE->execute([$sid, $ei, $e['num'], $e['title'], $e['path'], $e['size']]);
        }
        recount_item($id);
        $created[] = [$id, $data];
        $log['added']++;
    }
    foreach ($plan['new_eps'] as $itemId => $list) {
        $pick = array_filter($list, fn($e) => !empty($sel['eps'][$e['key']]));
        if (!$pick) continue;
        $st = $pdo->prepare("SELECT id, name, pos FROM seasons WHERE item_id = ? ORDER BY pos");
        $st->execute([$itemId]);
        $seasons = []; $maxPos = -1;
        foreach ($st as $s) { $seasons[$s['name']] = (int)$s['id']; $maxPos = max($maxPos, (int)$s['pos']); }
        foreach ($pick as $e) {
            if (!isset($seasons[$e['season']])) { $insS->execute([$itemId, ++$maxPos, $e['season']]); $seasons[$e['season']] = (int)$pdo->lastInsertId(); }
            $sid = $seasons[$e['season']];
            $m = $pdo->prepare("SELECT COALESCE(MAX(pos), -1) + 1, COALESCE(MAX(num), 0) + 1 FROM episodes WHERE season_id = ?");
            $m->execute([$sid]); [$pos, $nextNum] = $m->fetch(PDO::FETCH_NUM);
            $num = $e['num'] ?? (int)$nextNum;
            $insE->execute([$sid, $pos, $num, ep_title($e['title'], $num), $e['path'], $e['size']]);
            $log['eps']++;
        }
        // размер и число файлов уже посчитаны выше вместе с новыми сериями
        $pdo->prepare("UPDATE items SET updated_at = NOW() WHERE id = ?")->execute([$itemId]);
        recount_item($itemId);
    }
    $del = $pdo->prepare("DELETE FROM items WHERE id = ?");
    foreach ($plan['missing_items'] as $it) if (!empty($sel['del'][$it['id']])) { $del->execute([$it['id']]); $log['deleted']++; }
    $delE = $pdo->prepare("DELETE FROM episodes WHERE id = ?");
    $touched = [];
    foreach ($plan['missing_eps'] as $e) if (!empty($sel['deleps'][$e['id']])) { $delE->execute([$e['id']]); $log['eps_deleted']++; $touched[$e['item_id']] = true; }
    foreach (array_keys($touched) as $id) recount_item($id);
    $pdo->exec("DELETE s FROM seasons s LEFT JOIN episodes e ON e.season_id = s.id WHERE e.id IS NULL AND s.item_id IN (SELECT id FROM items WHERE type <> 'movie')");
    bump();
    $pdo->commit();

    if ($autofill) {
        require_once __DIR__ . '/meta.php';
        foreach ($created as [$id, $data]) {
            try { if (autofill_item($id, $data)) $log['filled']++; usleep(700000); }
            catch (Throwable $e) { $log['errors'][] = $data['title'] . ': ' . $e->getMessage(); }
        }
        bump();
    }
    return $log;
}
