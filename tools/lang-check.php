<?php
// Проверка словарей сайта, приложения и установщика: php tools/lang-check.php
// Показывает тексты без перевода, лишние строки и расхождения в %s. Код выхода 1, если перевод неполный.
$root = dirname(__DIR__);
require_once "$root/web/lib/repo.php";
$bad = false;

function check(string $what, array $dicts, array $used, array $service): void {
    global $bad;
    $used = array_fill_keys($used, true);
    foreach ($dicts as $code => $d) {
        foreach ($service as $k) if (!isset($d[$k])) { echo "$what, $code: нет $k\n"; $bad = true; }
        if ($code === 'ru') continue;
        foreach (array_keys($used) as $s) {
            if (!isset($d[$s])) { echo "$what, $code: нет перевода: $s\n"; $bad = true; }
            elseif (preg_match_all('/%[sd]/', $s) !== preg_match_all('/%[sd]/', $d[$s])) { echo "$what, $code: разное число %s: $s\n"; $bad = true; }
        }
        foreach (array_keys($d) as $s) if ($s[0] !== '_' && !isset($used[$s])) echo "$what, $code: не используется: $s\n";
    }
    echo "$what: языки " . implode(', ', array_keys($dicts)) . ', текстов ' . count($used) . "\n";
}

function dicts(string $mask, callable $read): array {
    $r = [];
    foreach (glob($mask) as $f) $r[pathinfo($f, PATHINFO_FILENAME)] = $read($f);
    return $r;
}

$common = array_merge(array_keys(MAIN_GENRES), ['Сезон %s', 'Серия %s', 'Серия', 'Серии']);

// сайт
$w = "$root/web"; $used = $common;
foreach (array_merge(glob("$w/*.{php,js}", GLOB_BRACE), glob("$w/admin/*.{php,js}", GLOB_BRACE), glob("$w/lib/*.php")) as $f)
    if (preg_match_all("/\\b(?:tn\\([^']*|t\\((?:[^'()]*\\? )?)'([^'\\n]*[А-Яа-яЁё][^'\\n]*)'/u", file_get_contents($f), $m)) array_push($used, ...str_replace('\\\\', '\\', $m[1]));
check('Сайт', dicts("$w/lang/*.php", fn($f) => require $f), array_merge($used, ['фильм', 'сериал']), ['_name', '_plural', '_date', '_dateStyle', '_dec', '_thousands']);

// приложение
$a = "$root/android/app/src/main"; $used = $common;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$a/java", FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getFilename() === 'Lang.kt') continue;
    $s = file_get_contents($f);
    if (preg_match_all('/\b(?:tn\([^"]*|t\()"([^"\n]*[А-Яа-яЁё][^"\n]*)"/u', $s, $m)) array_push($used, ...$m[1]);
    foreach (preg_grep('/^enum class .*ru: String/', explode("\n", $s)) as $l) if (preg_match_all('/"([^"]+)"/', $l, $m)) array_push($used, ...$m[1]);
}
check('Приложение', dicts("$a/assets/lang/*.json", fn($f) => json_decode(file_get_contents($f), true, 512, JSON_THROW_ON_ERROR)), $used, ['_name', '_dec']);

// установщик: setup.php и окна мастера
$i = "$root/installer";
preg_match_all("/\\btr\\('([^']+)'/u", file_get_contents("$i/setup.php"), $m);
check('Настройка Windows', dicts("$i/lang/*.php", fn($f) => require $f), $m[1], []);
preg_match_all("/(?:\\{cm:|CustomMessage\\(')(\\w+)/", file_get_contents("$i/kinoteka.iss"), $m);
$isl = dicts("$i/lang/*.isl", function ($f) { preg_match_all('/^(\w+)=(.*)$/m', file_get_contents($f), $m); return array_combine($m[1], $m[2]); });
$used = array_fill_keys(array_merge($m[1], array_keys($isl['ru'])), true);
foreach ($isl as $code => $d) foreach (array_keys($used) as $k)
    if (trim($d[$k] ?? '') === '' || preg_match_all('/%\d/', $d[$k]) !== preg_match_all('/%\d/', $isl['ru'][$k] ?? '')) { echo "Мастер установки, $code: нет перевода: $k\n"; $bad = true; }
echo 'Мастер установки: языки ' . implode(', ', array_keys($isl)) . ', текстов ' . count($used) . "\n";

echo $bad ? "Перевод неполный\n" : "Все словари полные\n";
exit($bad ? 1 : 0);
