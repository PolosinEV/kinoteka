<?php
// Файл настройки кнопки «Открыть папку» для Windows: kinoteka-folder.cmd.
// Внутри один сценарий: без параметра он настраивает компьютер, со ссылкой kinoteka: открывает папку
require __DIR__ . '/lib/db.php';

// Где разрешено открывать папки: медиатека из настроек и общие папки карточек, которые лежат вне её
$roots = [];
$inside = function (string $p) use (&$roots): bool {
    foreach ($roots as $r) if (str_starts_with(mb_strtolower($p) . '\\', mb_strtolower($r) . '\\')) return true;
    return false;
};
try {
    if (($r = nas_root()) !== '') $roots[] = $r;
    foreach (db()->query('SELECT path FROM items UNION SELECT path FROM episodes')->fetchAll(PDO::FETCH_COLUMN) as $p)
        if (!$inside((string)$p) && preg_match('/^(\\\\\\\\[^\\\\]+\\\\[^\\\\]+|[A-Za-z]:)(?=\\\\)/u', (string)$p, $m)) $roots[] = $m[1];
} catch (Throwable $e) {
    http_response_code(500);
    exit(t('Кинотека: ошибка базы данных'));
}

// json_encode оставляет только латиницу (\uXXXX), поэтому кодировка Windows не важна
$js = fn($v) => json_encode($v, JSON_UNESCAPED_SLASHES);
$text = $js([
    'done' => t('Готово. Кнопка «Открыть папку» на сайте теперь открывает проводник. Скачанный файл можно удалить.'),
    'again' => t('Этот компьютер уже настроен.') . "\n\n" . t('Да: настроить заново') . "\n" . t('Нет: удалить настройку') . "\n" . t('Отмена: ничего не менять'),
    'removed' => t('Настройка удалена.'),
    'fail' => t('Не получилось настроить компьютер:'),
    'outside' => t('Эта папка не входит в медиатеку. Если адрес медиатеки изменился, скачайте на сайте файл настройки и запустите его ещё раз.'),
    'missing' => t('Папка не найдена или NAS недоступен:'),
    'title' => t('Кинотека'),
]);
$roots = $js($roots);
// То же объяснение, что и на сайте: его видно, если открыть файл в Блокноте
$about = '// ' . implode("\n// ", [
    t('Что делает этот файл?'),
    t('Добавляет в Windows ссылки kinoteka:, чтобы кнопка на сайте могла открыть папку в проводнике.'),
    t('Создаёт один файл, %LOCALAPPDATA%\\Kinoteka\\folder.js, и один раздел реестра, HKEY_CURRENT_USER\\Software\\Classes\\kinoteka. Права администратора не нужны.'),
    t('Ничего не собирает и не отправляет: не читает ваши файлы, пароли и историю браузера, не выходит в интернет и не работает в фоне.'),
    t('Открывает только папки медиатеки и не запускает файлы.'),
    t('Это обычный текст: до запуска его можно открыть в Блокноте и прочитать. Чтобы всё удалить, запустите файл ещё раз и выберите «Нет».'),
]);

$cmd = <<<'CMD'
@if (@CodeSection == @Batch) @then
@echo off
rem Kinoteka: "Open folder" button setup. No administrator rights needed.
rem Adds the kinoteka: link type for the current user:
rem   %LOCALAPPDATA%\Kinoteka\folder.js
rem   HKEY_CURRENT_USER\Software\Classes\kinoteka
rem Nothing is collected or sent anywhere. The full text of the script is below.
rem Run this file again to update or remove it.
start "" "%SystemRoot%\System32\wscript.exe" //nologo //E:JScript "%~f0"
exit /b
@end

{ABOUT}

var ROOTS = {ROOTS};
var TEXT = {TEXT};
var KEY = "HKCU\\Software\\Classes\\kinoteka\\";
var shell = new ActiveXObject("WScript.Shell");
var fso = new ActiveXObject("Scripting.FileSystemObject");
var windir = shell.ExpandEnvironmentStrings("%SystemRoot%");
var dir = shell.ExpandEnvironmentStrings("%LOCALAPPDATA%") + "\\Kinoteka";

function say(text, buttons) { return shell.Popup(text, 0, TEXT.title, buttons); }

// Only folders of the media library, no "..", no wildcards or quotes
function allowed(p) {
  if (/[<>"|?*\/\x00-\x1f]/.test(p) || /(^|\\)\.\.?(\\|$)/.test(p)) return false;
  for (var i = 0; i < ROOTS.length; i++)
    if ((p + "\\").toLowerCase().indexOf(ROOTS[i].toLowerCase() + "\\") === 0) return true;
  return false;
}

// A folder is opened, a file is only highlighted in its folder and never started
function openFolder(link) {
  var p = "";
  try { p = decodeURIComponent(link.replace(/^kinoteka:/i, "")).replace(/\\+$/, ""); } catch (e) {}
  if (!allowed(p)) return say(TEXT.outside, 48);
  var up = p.replace(/\\[^\\]*$/, ""), args = "";
  if (fso.FolderExists(p + "\\")) args = '"' + p + (/:$/.test(p) ? "\\" : "") + '"';
  else if (fso.FileExists(p)) args = '/select,"' + p + '"';
  else if (allowed(up) && fso.FolderExists(up + "\\")) args = '"' + up + '"';
  if (!args) return say(TEXT.missing + "\n" + p, 48);
  shell.Run('"' + windir + '\\explorer.exe" ' + args, 1, false);
}

function remove() {
  var keys = ["shell\\open\\command\\", "shell\\open\\", "shell\\", ""];
  for (var i = 0; i < keys.length; i++) try { shell.RegDelete(KEY + keys[i]); } catch (e) {}
  try { fso.DeleteFile(dir + "\\folder.js", true); } catch (e) {}
  try { if (!fso.GetFolder(dir).Files.Count && !fso.GetFolder(dir).SubFolders.Count) fso.DeleteFolder(dir); } catch (e) {}
}

function setup() {
  if (fso.FileExists(dir + "\\folder.js")) {
    var answer = say(TEXT.again, 3 + 32);
    if (answer === 7) { remove(); return say(TEXT.removed, 64); }
    if (answer !== 6) return;
  }
  try {
    if (!fso.FolderExists(dir)) fso.CreateFolder(dir);
    var src = fso.OpenTextFile(WScript.ScriptFullName, 1), code = src.ReadAll(); src.Close();
    var out = fso.CreateTextFile(dir + "\\folder.js", true); out.Write(code); out.Close();
    shell.RegWrite(KEY, "URL:Kinoteka", "REG_SZ");
    shell.RegWrite(KEY + "URL Protocol", "", "REG_SZ");
    shell.RegWrite(KEY + "shell\\open\\command\\", '"' + windir + '\\System32\\wscript.exe" //nologo //E:JScript "' + dir + '\\folder.js" "%1"', "REG_SZ");
    say(TEXT.done, 64);
  } catch (e) { say(TEXT.fail + "\n" + e.message, 16); }
}

if (WScript.Arguments.length) openFolder(WScript.Arguments(0)); else setup();
CMD;

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="kinoteka-folder.cmd"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
echo preg_replace('/\r?\n/', "\r\n", strtr($cmd, ['{ABOUT}' => $about, '{ROOTS}' => $roots, '{TEXT}' => $text])) . "\r\n";
