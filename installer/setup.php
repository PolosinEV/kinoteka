<?php
// Настройка Кинотеки на Windows. Запускает установщик, вручную обычно не нужен:
//   php.exe setup.php install ответы.txt итог.txt   первая установка
//   php.exe setup.php update  -          итог.txt   обновление с сохранением данных
//   php.exe setup.php stop                          остановить службы
//   php.exe setup.php remove                        удалить службы и правило брандмауэра
// Четвёртый параметр — язык сообщений и нового сайта: ru или en.
// Журнал: data\logs\setup.log. Код возврата 0 — успешно.
error_reporting(E_ALL & ~E_DEPRECATED);
set_time_limit(0);

const DB_SERVICE = 'KinotekaDB';
const WEB_SERVICE = 'KinotekaWeb';
const DB_PORT = 33306;
const ADMINS = '*S-1-5-32-544'; // группа «Администраторы» на любом языке Windows
const SYSTEM = '*S-1-5-18';

$APP = dirname(__DIR__);
$DATA = $APP . '\\data';
$WWW = $APP . '\\www';

// Язык передаёт установщик последним параметром. Тексты — в lang\<код>.php, журнал всегда на русском
$code = basename($argv[4] ?? 'ru');
define('LANG', is_file(__DIR__ . '\\lang\\' . $code . '.php') ? $code : 'ru');
$_COOKIE['kinoteka-lang'] = LANG; // сообщения из кода сайта — на том же языке

// ---------- вспомогательное ----------

function tr(string $s, ...$args): string {
    static $d = null;
    $d ??= LANG === 'ru' ? [] : require __DIR__ . '\\lang\\' . LANG . '.php';
    return vsprintf($d[$s] ?? $s, $args);
}

function note(string $s): void {
    global $DATA;
    $line = date('Y-m-d H:i:s ') . trim($s) . "\r\n";
    echo $line;
    @file_put_contents($DATA . '\\logs\\setup.log', $line, FILE_APPEND);
}

// Запустить программу. Возвращает [код, вывод]. $title — что писать в журнал вместо команды с паролем
function run(array $cmd, ?string $title = null, array $env = []): array {
    $out = tempnam(sys_get_temp_dir(), 'kin');
    $p = proc_open($cmd, [['file', 'NUL', 'r'], ['file', $out, 'w'], ['file', $out, 'a']], $pipes, null, $env ? $env + getenv() : null, ['bypass_shell' => true]);
    $code = $p ? proc_close($p) : -1;
    $text = trim((string)@file_get_contents($out));
    @unlink($out);
    if ($text !== '' && !mb_check_encoding($text, 'UTF-8'))
        $text = (string)sapi_windows_cp_conv(sapi_windows_cp_get('oem'), 65001, $text);
    if ($title !== '') note(($title ?? implode(' ', $cmd)) . " → $code" . ($text !== '' && $code !== 0 ? "\r\n" . $text : ''));
    return [$code, $text];
}

function must(array $cmd, string $fail, ?string $title = null): void {
    [$code] = run($cmd, $title);
    if ($code !== 0) throw new RuntimeException($fail);
}

function fill(string $from, string $to, array $vars): void {
    $s = strtr(file_get_contents($from), $vars);
    if (file_put_contents($to, $s) === false) throw new RuntimeException(tr('Не удалось записать %s', $to));
}

function remove_dir(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f)
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
}

// Часовой пояс Windows. PHP не знает её названий поясов, поэтому берём смещение от UTC
function timezone(): string {
    [, $s] = run(['reg', 'query', 'HKLM\\SYSTEM\\CurrentControlSet\\Control\\TimeZoneInformation', '/v', 'ActiveTimeBias'], '');
    if (!preg_match('/0x([0-9a-f]+)/i', $s, $m)) return 'UTC';
    $bias = hexdec($m[1]);
    if ($bias > 0x7fffffff) $bias -= 0x100000000;
    $h = (int)round($bias / 60); // знак в Etc/GMT обратный: Москва — Etc/GMT-3
    return $h === 0 ? 'UTC' : 'Etc/GMT' . ($h > 0 ? '+' : '') . $h;
}

// ---------- службы ----------

function service_state(string $name): string { // '' — службы нет
    [$code, $s] = run(['sc', 'query', $name], '');
    return $code === 0 && preg_match('/\b\d\s+(STOPPED|START_PENDING|STOP_PENDING|RUNNING)/', $s, $m) ? $m[1] : '';
}

function service_stop(string $name): void {
    for ($i = 0; $i < 120; $i++) {
        $state = service_state($name);
        if ($state === '' || $state === 'STOPPED') return;
        // Пока служба запускается, команду остановки она не принимает, поэтому ждём RUNNING. Повторяем раз в 30 секунд
        if ($state === 'RUNNING' && $i >= ($next ?? 0)) { run(['sc', 'stop', $name]); $next = $i + 30; }
        sleep(1);
    }
    throw new RuntimeException(tr('Служба %s не остановилась. Перезагрузите компьютер и повторите.', $name));
}

// Запустить службу и дождаться ответа. Если под отдельной учётной записью не вышло — под системной
function service_start(string $name, callable $ready): void {
    foreach (['', 'LocalSystem'] as $user) {
        if ($user) {
            note("$name не запустилась под своей учётной записью, пробуем $user");
            service_stop($name);
            run(['sc', 'config', $name, 'obj=', $user]);
        }
        run(['sc', 'start', $name]);
        for ($i = 0; $i < 60; $i++) {
            if ($ready()) { note("$name работает"); return; }
            if (service_state($name) === 'STOPPED') break;
            sleep(1);
        }
    }
    throw new RuntimeException($name === DB_SERVICE ? tr('Не запустилась база данных. Подробности: %s', 'data\\logs\\mariadb.log') : tr('Не запустился веб-сервер. Возможно, порт %s занят другой программой.', port()));
}

function db_ready(): bool {
    try {
        new PDO('mysql:host=127.0.0.1;port=' . DB_PORT, cfg('db_user'), cfg('db_pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        return true;
    } catch (PDOException $e) { return false; }
}

function web_ready(): bool {
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    return str_contains((string)@file_get_contents('http://127.0.0.1:' . port() . '/', false, $ctx), 'kinoteka-lang');
}

function port(): int {
    global $DATA;
    $p = (int)trim((string)@file_get_contents($DATA . '\\port.txt'));
    return $p > 0 && $p < 65536 ? $p : 80;
}

// ---------- шаги ----------

function write_configs(): void {
    global $APP, $DATA;
    $vars = ['@APP@' => str_replace('\\', '/', $APP), '@PORT@' => (string)port(), '@TZ@' => timezone()];
    fill(__DIR__ . '\\conf\\httpd.conf', $APP . '\\apache\\conf\\httpd.conf', $vars);
    fill(__DIR__ . '\\conf\\my.ini', $APP . '\\mariadb\\my.ini', $vars);
    fill(__DIR__ . '\\conf\\php.ini', $APP . '\\php\\php.ini', $vars);
    date_default_timezone_set($vars['@TZ@']);
}

function make_dirs(): void {
    global $DATA;
    foreach (['', '\\logs', '\\tmp', '\\sessions', '\\backups', '\\mysql'] as $d)
        if (!is_dir($DATA . $d) && !@mkdir($DATA . $d, 0777, true)) throw new RuntimeException(tr('Не удалось создать папку %s', $DATA . $d));
}

// Службы работают под отдельными учётными записями и видят только свои папки
function set_permissions(): void {
    global $DATA, $WWW;
    $db = 'NT SERVICE\\' . DB_SERVICE;
    $web = 'NT SERVICE\\' . WEB_SERVICE;
    run(['icacls', $DATA, '/inheritance:r', '/grant:r', ADMINS . ':(OI)(CI)F', '/grant:r', SYSTEM . ':(OI)(CI)F']);
    run(['icacls', $DATA . '\\mysql', '/grant', $db . ':(OI)(CI)F', '/T', '/C', '/Q']);
    foreach (['logs', 'tmp'] as $d)
        run(['icacls', "$DATA\\$d", '/grant', $db . ':(OI)(CI)M', '/grant', $web . ':(OI)(CI)M', '/T', '/C', '/Q']);
    run(['icacls', $DATA . '\\sessions', '/grant', $web . ':(OI)(CI)M', '/T', '/C', '/Q']);
    run(['icacls', $WWW . '\\config.php', '/inheritance:r', '/grant:r', ADMINS . ':F', '/grant:r', SYSTEM . ':F', '/grant:r', $web . ':R']);
}

function register_services(): void {
    global $APP;
    if (service_state(DB_SERVICE) === '') {
        $bin = "\"$APP\\mariadb\\bin\\mariadbd.exe\" \"--defaults-file=$APP\\mariadb\\my.ini\" " . DB_SERVICE;
        must(['sc', 'create', DB_SERVICE, 'binPath=', $bin, 'start=', 'auto', 'obj=', 'NT SERVICE\\' . DB_SERVICE, 'DisplayName=', 'Kinoteka: MariaDB'], tr('Не удалось создать службу базы данных.'));
    }
    if (service_state(WEB_SERVICE) === '') {
        run([$APP . '\\apache\\bin\\httpd.exe', '-k', 'install', '-n', WEB_SERVICE]);
        if (service_state(WEB_SERVICE) === '') throw new RuntimeException(tr('Не удалось создать службу веб-сервера.'));
        run(['sc', 'config', WEB_SERVICE, 'obj=', 'NT SERVICE\\' . WEB_SERVICE, 'DisplayName=', 'Kinoteka: Apache']);
    }
}

// Сайт открыт только для компьютеров своей сети
function firewall(bool $add): void {
    run(['netsh', 'advfirewall', 'firewall', 'delete', 'rule', 'name=Kinoteka'], '');
    if ($add) run(['netsh', 'advfirewall', 'firewall', 'add', 'rule', 'name=Kinoteka', 'dir=in', 'action=allow', 'protocol=TCP', 'localport=' . port(), 'remoteip=localsubnet', 'profile=any']);
}

function remove_services(): void {
    foreach ([WEB_SERVICE, DB_SERVICE] as $s) {
        service_stop($s);
        if (service_state($s) !== '') run(['sc', 'delete', $s]);
    }
}

function read_answers(string $file): array {
    $a = [];
    foreach (preg_split('/\r?\n/', ltrim((string)file_get_contents($file), "\u{FEFF}")) as $l)
        if (str_contains($l, '=')) { [$k, $v] = explode('=', $l, 2); $a[$k] = $v; }
    @unlink($file); // внутри пароль админки
    if (($a['admin'] ?? '') === '') throw new RuntimeException(tr('Не задан пароль админки.'));
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $a['db'] ?? '')) throw new RuntimeException(tr('Имя базы: только латинские буквы, цифры и подчёркивание.'));
    if (!preg_match('/^\\\\\\\\[^\\\\]+\\\\[^\\\\]/', $a['root'] ?? '')) throw new RuntimeException(tr('Не задана папка медиатеки.'));
    if ((int)($a['port'] ?? 0) < 1 || (int)$a['port'] > 65535) throw new RuntimeException(tr('Неверный порт сайта.'));
    return $a;
}

// config.php получается из образца: пояснения в нём сохраняются
function write_site_config(array $a): void {
    global $WWW;
    $s = file_get_contents($WWW . '\\config.sample.php');
    $set = ['lang' => LANG, 'db_port' => DB_PORT, 'db_name' => $a['db'], 'db_pass' => bin2hex(random_bytes(16)),
        'admin_password' => $a['admin'], 'nas_root' => $a['root']];
    foreach ($set as $k => $v) {
        $s = preg_replace_callback("/^(\\s*'$k'\\s*=>\\s*).*,\\s*$/m", fn($m) => $m[1] . var_export($v, true) . ",\n", $s, 1, $n);
        if ($n !== 1) throw new RuntimeException("В config.sample.php нет строки $k");
    }
    $s = preg_replace('~^// Образец.*?(?=^return)~msu', "// Настройки Кинотеки. При обновлении этот файл сохраняется.\n// Kinoteka settings. This file is kept during updates.\n", str_replace("\r\n", "\n", $s));
    if (file_put_contents($WWW . '\\config.php', $s) === false) throw new RuntimeException(tr('Не удалось записать %s', 'config.php'));
}

// Папки примеров перечислены и в www\lib\scan.php, is_sample(): импорт не считает примеры пропавшими фильмами
function add_samples(): void {
    require_once $GLOBALS['WWW'] . '\\lib\\repo.php';
    $root = cfg('nas_root') . '\\' . tr('Примеры');
    $about = "\n\n" . tr('Это вымышленная карточка для знакомства с каталогом. Видеофайла на NAS нет, поэтому она не воспроизводится. Удалить её можно в админке.');
    $dir = $root . '\\' . tr('Последний рейс Авроры') . ' (1974)';
    $film = save_item(['type' => 'movie', 'title' => tr('Последний рейс «Авроры»'), 'orig' => tr('Пример фильма'), 'year' => 1974, 'runtime' => 104,
        'collection' => tr('Примеры'), 'g' => ['Фантастика', 'Приключения'], 'directors' => [tr('Вымышленный Режиссёр')], 'cast' => [tr('Первый Актёр'), tr('Вторая Актриса')], 'countries' => [tr('СССР')],
        'description' => tr('Экипаж пассажирского лайнера «Аврора» получает сигнал со станции, которую закрыли двадцать лет назад. До Земли остаётся один рейс, и он меняет курс.') . $about,
        'path' => $dir, 'file' => $dir . '\\' . tr('Последний рейс Авроры') . ' (1974).mkv', 'size' => 8 * 1024 ** 3, 'files' => 1]);
    $series = save_item(['type' => 'series', 'title' => tr('Маяк на краю города'), 'orig' => tr('Пример сериала'), 'year' => 1978, 'runtime' => 45,
        'collection' => tr('Примеры'), 'g' => ['Детектив', 'Драма'], 'directors' => [tr('Вымышленный Режиссёр')], 'cast' => [tr('Вторая Актриса'), tr('Третий Актёр')], 'countries' => [tr('СССР')],
        'description' => tr('Смотрительница маяка каждую ночь записывает в журнал суда, которых нет ни в одном порту.') . $about,
        'path' => $root . '\\' . tr('Маяк на краю города'), 'size' => 6 * 2 * 1024 ** 3, 'files' => 6]);
    $pdo = db();
    $is = $pdo->prepare('INSERT INTO seasons (item_id, pos, name) VALUES (?,?,?)');
    $ie = $pdo->prepare('INSERT INTO episodes (season_id, pos, num, title, path, size) VALUES (?,?,?,?,?,?)');
    foreach ([[tr('Туман'), tr('Чужой сигнал'), tr('Журнал')], [tr('Второй огонь'), tr('Прилив'), tr('Утро')]] as $s => $names) {
        $is->execute([$series, $s, 'Сезон ' . ($s + 1)]);
        $sid = (int)$pdo->lastInsertId();
        foreach ($names as $i => $name)
            $ie->execute([$sid, $i, $i + 1, $name, sprintf('%s\\%s\\%s\\S%02dE%02d %s.mkv', $root, tr('Маяк на краю города'), tr('Сезон %s', $s + 1), $s + 1, $i + 1, $name), 2 * 1024 ** 3]);
    }
    recount_item($series);
    foreach ([$film => 'film.jpg', $series => 'series.jpg'] as $id => $f) set_poster($id, file_get_contents(__DIR__ . '\\samples\\' . LANG . '\\' . $f), 'image/jpeg');
    bump();
}

// Адрес для телевизора и телефона: IP этого компьютера в домашней сети
function site_url(): string {
    $host = parse_url('http:' . str_replace('\\', '/', (string)cfg('nas_root')), PHP_URL_HOST) ?: '192.0.2.1';
    $ip = '';
    foreach ([$host, '192.0.2.1'] as $h) {
        $s = @stream_socket_client("udp://$h:445", $e, $m, 3); // данные не отправляются, нужен только свой адрес
        if ($s) $ip = (string)preg_replace('/:\d+$/', '', (string)stream_socket_get_name($s, false));
        if (preg_match('/^\d+\.\d+\.\d+\.\d+$/', $ip) && !str_starts_with($ip, '127.') && $ip !== '0.0.0.0') break;
        $ip = '';
    }
    return 'http://' . ($ip ?: gethostname()) . (port() === 80 ? '' : ':' . port());
}

function install(string $answers): void {
    global $APP, $DATA, $WWW;
    if (is_file($WWW . '\\config.php') || is_dir($DATA . '\\mysql\\mysql')) throw new RuntimeException(tr('В этой папке уже есть данные Кинотеки. Выберите другую папку.'));
    $a = read_answers($answers);
    make_dirs();
    try {
        file_put_contents($DATA . '\\port.txt', (string)(int)$a['port']);
        write_configs();
        write_site_config($a);
        rmdir($DATA . '\\mysql'); mkdir($DATA . '\\mysql');
        must([$APP . '\\mariadb\\bin\\mariadb-install-db.exe', "--datadir=$DATA\\mysql", '--password=' . cfg('db_pass'), "--config=$APP\\mariadb\\my.ini"], tr('Не удалось создать базу данных.'), 'mariadb-install-db');
        register_services();
        set_permissions();
        service_start(DB_SERVICE, 'db_ready');
        $pdo = new PDO('mysql:host=127.0.0.1;port=' . DB_PORT, cfg('db_user'), cfg('db_pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE DATABASE `' . cfg('db_name') . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        note('Таблицы: ' . implode(', ', run_migrations()));
        if (($a['samples'] ?? '') === '1') { add_samples(); note('Примеры добавлены'); }
        firewall(true);
        service_start(WEB_SERVICE, 'web_ready');
    } catch (Throwable $e) { // чтобы установку можно было повторить с чистого места
        note('Ошибка: ' . $e->getMessage() . '. Отменяем установку');
        try { remove_services(); } catch (Throwable $x) { note($x->getMessage()); }
        firewall(false);
        remove_dir($DATA . '\\mysql');
        @unlink($WWW . '\\config.php');
        throw $e;
    }
}

function update(): void {
    global $APP, $DATA;
    make_dirs();
    write_configs();
    register_services();
    set_permissions();
    service_start(DB_SERVICE, 'db_ready');
    // Служебные таблицы самой MariaDB. Каталог от них не зависит, поэтому сбой здесь не останавливает обновление
    [$code] = run([$APP . '\\mariadb\\bin\\mariadb-upgrade.exe', '-h127.0.0.1', '-P' . DB_PORT, '-u' . cfg('db_user')], null, ['MYSQL_PWD' => (string)cfg('db_pass')]);
    if ($code !== 0) note('Внимание: служебные таблицы MariaDB не обновлены, это можно повторить запуском установщика');
    if (pending_migrations()) {
        require_once $GLOBALS['WWW'] . '\\lib\\backup.php';
        $file = $DATA . '\\backups\\kinoteka-' . date('Y-m-d-His') . '.json.gz';
        backup_create($file);
        note("Копия базы: $file");
        note('Обновлена база: ' . implode(', ', run_migrations()));
        require_once $GLOBALS['WWW'] . '\\lib\\repo.php';
        bump();
    }
    firewall(true);
    service_start(WEB_SERVICE, 'web_ready');
}

// ---------- запуск ----------

$mode = $argv[1] ?? '';
$result = $argv[3] ?? '';
try {
    if (is_file($WWW . '\\lib\\migrate.php')) require_once $WWW . '\\lib\\migrate.php';
    @mkdir($DATA . '\\logs', 0777, true);
    note("=== $mode, Кинотека " . app_version());
    switch ($mode) {
        case 'install': install($argv[2]); break;
        case 'update': update(); break;
        case 'stop': service_stop(WEB_SERVICE); service_stop(DB_SERVICE); break;
        case 'remove': remove_services(); firewall(false); break;
        default: throw new RuntimeException(tr('Неизвестная команда.'));
    }
    if ($result !== '') file_put_contents($result, "\u{FEFF}" . site_url());
    note('Готово');
} catch (Throwable $e) {
    note('Ошибка: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    if ($result !== '') file_put_contents($result, "\u{FEFF}" . $e->getMessage());
    exit(1);
}
