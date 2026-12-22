<?php
// Разбор movies_list.csv и сравнение с базой: новые фильмы/сериалы, новые серии, пропавшие файлы
require_once __DIR__ . '/repo.php';

const VID_RX = '/\.(mkv|mp4|avi|m4v|mov|wmv|ts|m2ts|iso|mpg|mpeg|webm|flv|vob)$/i';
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
    if (preg_match('/^(?:\d+\.?\s+)?(.+?)\s*\((\d{4})\)\s*$/u', $s, $m)) return [trim($m[1]), (int)$m[2]];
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

// Главная функция: строит план изменений
function build_plan(array $rows): array {
    $pdo = db();
    $root = lc(cfg('nas_root'));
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
    $newEps = []; $unknown = [];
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
        $seenItem[$owner] = true;
        $itemSize[$owner] = ($itemSize[$owner] ?? 0) + $f['size'];
        $itemFiles[$owner] = ($itemFiles[$owner] ?? 0) + 1;
    }

    // группировка неизвестных файлов в новые карточки
    $groups = [];
    $folderColl = [];
    foreach ($items as $it) {
        $p = $it['file'] ?: $it['path'];
        if ($it['collection'] && $p) { $parts = explode('\\', substr($p, strlen(cfg('nas_root')) + 1)); if (count($parts) > 2) $folderColl[mb_strtolower($parts[0] . '\\' . $parts[1])] = $it['collection']; }
    }
    $nasRoot = rtrim(cfg('nas_root'), '\\');
    foreach ($unknown as $f) {
        if (stripos($f['full'], $nasRoot . '\\') !== 0) continue;
        $parts = explode('\\', substr($f['full'], strlen($nasRoot) + 1));
        $top = $parts[0];
        $isSeries = count($parts) > 2 && !preg_match('/^(movies|фильмы)$/iu', $top) && preg_match('/^(tv ?series|series|сериалы|tv)$/iu', $top);
        if ($isSeries) {
            $key = $nasRoot . '\\' . $parts[0] . '\\' . $parts[1];
            $g = &$groups[lc($key)];
            $g ??= ['type' => 'series', 'folder' => $key, 'name' => $parts[1], 'files' => [], 'rel' => []];
            $g['files'][] = $f + ['rel' => array_slice($parts, 2)];
            unset($g); continue;
        }
        $bd = null;
        foreach ($parts as $i => $p) if (in_array(strtoupper($p), ['BDMV', 'VIDEO_TS'])) { $bd = $i; break; }
        if ($bd !== null && $bd > 0) { $key = $nasRoot . '\\' . implode('\\', array_slice($parts, 0, $bd)); $name = $parts[$bd - 1]; $isFolder = true; }
        else { $key = $f['full']; $name = end($parts); $isFolder = false; }
        $g = &$groups[lc($key)];
        $g ??= ['type' => 'movie', 'folder' => $isFolder ? $key : null, 'file' => $isFolder ? null : $key, 'name' => $name, 'files' => [],
            'coll_dir' => count($parts) > 2 ? $parts[0] . '\\' . $parts[1] : null, 'parts' => $parts];
        $g['files'][] = $f;
        unset($g);
    }
    // сколько новых фильмов в каждой подпапке (для определения коллекций)
    $perDir = [];
    foreach ($groups as $g) if ($g['type'] === 'movie' && $g['coll_dir']) $perDir[$g['coll_dir']] = ($perDir[$g['coll_dir']] ?? 0) + 1;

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
            $seasons = [];
            foreach ($g['files'] as $f) {
                [$label, $sn, $num, $t] = ep_place($f['rel'], $item['type']);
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
    foreach ($items as $it) if (!isset($seenItem[$it['id']])) $missingItems[] = $it;
    $missingEps = [];
    $epTitles = [];
    if ($eps) {
        foreach ($pdo->query("SELECT e.id, e.title, e.path, i.title AS item_title, i.id AS item_id FROM episodes e JOIN seasons s ON s.id = e.season_id JOIN items i ON i.id = s.item_id") as $e)
            if (!isset($seenEp[$e['id']]) && isset($seenItem[$e['item_id']])) $missingEps[] = $e;
    }
    return ['rows' => count($rows), 'new_items' => $newItems, 'new_eps' => $newEps, 'missing_items' => $missingItems, 'missing_eps' => $missingEps,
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
