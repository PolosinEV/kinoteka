<?php
// Обновление структуры базы. Файлы migrations/NNN_имя.sql выполняются по порядку номеров,
// номер последнего выполненного хранится в таблице meta (k = 'schema').
// Уже выпущенные файлы не меняем: каждое новое изменение базы — новый файл.
// Точка с запятой в файле — только в конце команды.
require_once __DIR__ . '/db.php';

function migration_files(): array {
    $out = [];
    foreach (glob(__DIR__ . '/../migrations/*.sql') ?: [] as $f)
        if (preg_match('/^(\d+)_/', basename($f), $m)) $out[(int)$m[1]] = $f;
    ksort($out);
    return $out;
}

function schema_version(): int {
    try { return (int)db()->query("SELECT v FROM meta WHERE k = 'schema'")->fetchColumn(); }
    catch (PDOException $e) {
        if ($e->getCode() === '42S02') return 0; // таблиц ещё нет
        throw $e;
    }
}

function pending_migrations(): array {
    $cur = schema_version();
    return array_filter(migration_files(), fn($n) => $n > $cur, ARRAY_FILTER_USE_KEY);
}

// Выполнить недостающие обновления. Возвращает имена выполненных файлов
function run_migrations(): array {
    $pdo = db();
    $lock = 'kinoteka_migrate_' . cfg('db_name');
    $st = $pdo->prepare('SELECT GET_LOCK(?, 10)'); $st->execute([$lock]);
    if (!$st->fetchColumn()) throw new RuntimeException(t('Обновление базы уже выполняется, подождите.'));
    $st->closeCursor();
    $done = [];
    try {
        foreach (pending_migrations() as $n => $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
            foreach (array_filter(array_map('trim', explode(';', $sql)), 'strlen') as $q) {
                try { $pdo->exec($q); }
                catch (Throwable $e) { throw new RuntimeException(basename($file) . ': ' . $e->getMessage(), 0, $e); }
            }
            $pdo->prepare("REPLACE INTO meta (k, v) VALUES ('schema', ?)")->execute([(string)$n]);
            $done[] = basename($file);
        }
    } finally {
        $pdo->prepare('DO RELEASE_LOCK(?)')->execute([$lock]);
    }
    return $done;
}
