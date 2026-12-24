<?php
// Резервная копия всей базы вместе с постерами в одном файле .json.gz
// Строки файла: заголовок, затем для каждой таблицы список колонок и её записи, в конце — число записей.
require_once __DIR__ . '/migrate.php';
require_once __DIR__ . '/source.php';

// Порядок важен: сначала таблицы, на которые ссылаются остальные. Из таблицы settings берём только источники:
// ключи API и адрес папки в копию не входят
const BACKUP_TABLES = ['collections', 'items', 'posters', 'genres', 'item_genres', 'people', 'item_people',
    'countries', 'item_countries', 'seasons', 'episodes', 'item_collections', 'favorites', 'history', 'meta'];

function backup_columns(string $table): array {
    return db()->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
}

function backup_create(string $file): void {
    $pdo = db();
    $have = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $gz = gzopen($file, 'wb6');
    if (!$gz) throw new RuntimeException(t('Не удалось создать временный файл.'));
    $n = 0;
    $put = function (array $row) use ($gz) {
        $s = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (gzwrite($gz, $s) !== strlen($s)) throw new RuntimeException(t('Не удалось записать копию: проверьте место на диске.'));
    };
    try {
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $put(['kinoteka' => app_version(), 'schema' => schema_version(), 'created' => date('Y-m-d H:i:s')]);
        foreach (array_intersect(BACKUP_TABLES, $have) as $t) {
            $put(['table' => $t, 'columns' => backup_columns($t)]);
            if ($t === 'posters') { // картинки читаем по одной, чтобы не занимать память
                $st = $pdo->prepare('SELECT * FROM posters WHERE item_id = ?');
                foreach ($pdo->query('SELECT item_id FROM posters')->fetchAll(PDO::FETCH_COLUMN) as $id) {
                    $st->execute([$id]);
                    $r = $st->fetch();
                    $r['data'] = base64_encode($r['data']);
                    $put(array_values($r)); $n++;
                }
                continue;
            }
            foreach ($pdo->query("SELECT * FROM `$t`" . ($t === 'meta' ? " WHERE k <> 'schema'" : ''), PDO::FETCH_NUM) as $r) { $put($r); $n++; }
        }
        if (in_array('settings', $have, true)) {
            $put(['table' => 'settings', 'columns' => ['k', 'v']]);
            foreach ($pdo->query("SELECT k, v FROM settings WHERE k LIKE 'source\\_%' ORDER BY k", PDO::FETCH_NUM) as $r) { $put($r); $n++; }
        }
        $put(['end' => $n]);
    } finally {
        $pdo->exec('ROLLBACK');
        gzclose($gz);
    }
}

// Заменить содержимое базы данными из копии. При любой ошибке база остаётся прежней
function backup_restore(string $file): array {
    $pdo = db();
    $gz = @gzopen($file, 'rb');
    $next = function () use (&$gz) {
        $s = $gz ? @gzgets($gz) : false;
        return $s === false ? null : json_decode($s, true);
    };
    $head = $next();
    if (!is_array($head) || !isset($head['kinoteka'], $head['schema'])) throw new RuntimeException(t('Это не резервная копия Кинотеки.'));
    if ($head['schema'] > schema_version()) throw new RuntimeException(t('Копия сделана в более новой версии (%s). Сначала обновите Кинотеку.', $head['kinoteka']));
    $pdo->beginTransaction();
    try {
        foreach (array_reverse(BACKUP_TABLES) as $t) $pdo->exec("DELETE FROM `$t`" . ($t === 'meta' ? " WHERE k <> 'schema'" : ''));
        $st = null; $table = ''; $data = null; $n = 0; $end = null;
        while (($r = $next()) !== null) {
            if (isset($r['end'])) { $end = $r['end']; break; }
            if (isset($r['table'])) {
                $table = $r['table']; $cols = $r['columns'];
                if ($table === 'settings') { // источники, которые уже есть на сайте, не трогаем: они могут быть новее
                    $st = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)'); $data = null;
                    continue;
                }
                if (!in_array($table, BACKUP_TABLES, true) || array_diff($cols, backup_columns($table))) throw new RuntimeException(t('Неизвестные данные в копии: %s', $table));
                $st = $pdo->prepare("INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
                $data = $table === 'posters' ? array_search('data', $cols, true) : null;
                continue;
            }
            if (!$st) throw new RuntimeException(t('Файл копии повреждён.'));
            if ($table === 'settings' && ($r[0] ?? '') !== 'source_' . source_parse((string)($r[1] ?? ''))['id']) throw new RuntimeException(t('Файл копии повреждён.'));
            if ($data !== null) $r[$data] = base64_decode($r[$data]);
            $st->execute($r); $n++;
        }
        if ($end !== $n) throw new RuntimeException(t('Файл копии повреждён или загружен не полностью.'));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    } finally {
        gzclose($gz);
    }
    return $head;
}
