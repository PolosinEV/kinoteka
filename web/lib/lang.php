<?php
// Язык сайта и админки. Тексты в коде написаны по-русски, переводы лежат в lang/<код>.php.
// Новый язык появляется в списке сам, как только в папке lang есть его файл.

// Все языки: код => название
function langs(): array {
    static $l = null;
    if ($l === null) {
        $l = [];
        foreach (glob(__DIR__ . '/../lang/*.php') as $f) $l[basename($f, '.php')] = (require $f)['_name'];
        uksort($l, fn($a, $b) => [$a !== 'ru', $a] <=> [$b !== 'ru', $b]);
    }
    return $l;
}

// Выбор посетителя (cookie), иначе параметр lang из config.php, иначе русский
function lang(): string {
    static $c = null;
    if ($c !== null) return $c;
    $def = is_file(__DIR__ . '/../config.php') ? cfg('lang', 'ru') : 'ru';
    foreach ([$_COOKIE['kinoteka-lang'] ?? '', $def] as $x) if (is_string($x) && isset(langs()[$x])) return $c = $x;
    return $c = 'ru';
}

function lang_data(): array {
    static $d = null;
    return $d ??= require __DIR__ . '/../lang/' . lang() . '.php';
}

// Перевод строки. Нет перевода — остаётся русский текст. %s и %d заменяются на $args
function t(string $s, ...$args): string {
    $s = lang_data()[$s] ?? $s;
    return $args ? vsprintf($s, $args) : $s;
}

// Слово для числа: tn(5, 'фильм|фильма|фильмов')
function tn(int $n, string $forms): string {
    $f = explode('|', t($forms));
    return $f[min((lang_data()['_plural'])($n), count($f) - 1)];
}

// Автоматические названия «Сезон 1», «Серия 5», «Серии» хранятся в базе по-русски и переводятся при показе
function auto_name(?string $s): string {
    if (preg_match('/^(Сезон|Серия) (\d+)$/u', (string)$s, $m)) return t($m[1] . ' %s', $m[2]);
    return in_array($s, ['Серия', 'Серии'], true) ? t($s) : (string)$s;
}

function fmt_num(float $n, int $dec = 0): string { return number_format($n, $dec, lang_data()['_dec'], lang_data()['_thousands']); }

function fmt_date(string $d): string { return date(lang_data()['_date'], strtotime($d)); }

// Список выбора языка
function lang_select(): string {
    $o = '';
    foreach (langs() as $k => $n) $o .= '<option value="' . $k . '"' . ($k === lang() ? ' selected' : '') . '>' . $n . '</option>';
    return '<select class="lang" aria-label="' . t('Язык') . '" onchange="document.cookie=\'kinoteka-lang=\'+this.value+\';path=/;max-age=31536000;samesite=lax\';location.reload()">' . $o . '</select>';
}

// Тексты для скриптов, подключать перед lang.js
function lang_js(): string {
    $d = array_filter(lang_data(), fn($v, $k) => is_string($v) && !in_array($k, ['_name', '_date']), ARRAY_FILTER_USE_BOTH);
    return '<script>window.LANG=' . json_encode(['code' => lang(), 'dict' => (object)$d], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
}
