# Проверка готового установщика на чистой Windows (выполняется на GitHub). Не запускайте на компьютере с Кинотекой
$ErrorActionPreference = 'Stop'
$app = "$env:ProgramFiles\Kinoteka"
$version = (Get-Content web/VERSION).Trim()
$new = (Resolve-Path "out/kinoteka-setup-$version.exe").Path

function Setup($exe, $arguments) {
    $p = Start-Process $exe "/VERYSILENT /SUPPRESSMSGBOXES $arguments" -Wait -PassThru
    if ($p.ExitCode -ne 0) { Get-Content "$app\data\logs\*.log" -Tail 60 -ErrorAction Continue; throw "Установщик завершился с кодом $($p.ExitCode)" }
}
function Check($what, $ok) { if (-not $ok) { throw "Не прошло: $what" }; Write-Host "OK  $what" }
function Page($path) { (Invoke-WebRequest "http://127.0.0.1:8099/$path" -UseBasicParsing).Content }
function Site($title) {
    Check 'службы работают' ((Get-Service KinotekaWeb, KinotekaDB | Where-Object Status -eq Running).Count -eq 2)
    Check "сайт открывается ($title)" ((Page '').Contains($title))
    Check 'примеры в каталоге' ((Page 'catalog.php') -match '1974')
    $code = (Invoke-WebRequest 'http://127.0.0.1:8099/config.php' -UseBasicParsing -SkipHttpErrorCheck).StatusCode
    Check 'config.php закрыт' ($code -eq 403)
    Invoke-WebRequest 'http://127.0.0.1:8099/admin/index.php' -Method Post -Body @{ action = 'login'; password = 'test-1' } -SessionVariable web | Out-Null
    foreach ($p in 'index', 'settings', 'update') { Check "админка: $p" ((Invoke-WebRequest "http://127.0.0.1:8099/admin/$p.php" -WebSession $web).Content.Contains('</html>')) }
}
function Uninstall {
    Start-Process "$app\unins000.exe" '/VERYSILENT /SUPPRESSMSGBOXES' -Wait
    Start-Sleep 5
    Check 'службы удалены' (-not (Get-Service KinotekaWeb, KinotekaDB -ErrorAction SilentlyContinue))
    if (Test-Path $app) { Remove-Item $app -Recurse -Force }
}
# Обновление сайта кнопкой: копия сайта на отдельном порту и поддельный выпуск 99.0.0
function UpdateButton {
    $site = "$env:RUNNER_TEMP\button\site"; $api = "$env:RUNNER_TEMP\button\api"
    New-Item -ItemType Directory -Force $api | Out-Null
    Copy-Item "$app\www" $site -Recurse
    $zip = "$api\kinoteka-web-99.0.0.zip"
    Copy-Item "out/kinoteka-web-$version.zip" $zip
    $z = [IO.Compression.ZipFile]::Open($zip, 'Update')
    $z.GetEntry('VERSION').Delete()
    $w = [IO.StreamWriter]::new($z.CreateEntry('VERSION').Open()); $w.Write('99.0.0'); $w.Dispose(); $z.Dispose()
    $asset = @{ name = 'kinoteka-web-99.0.0.zip'; digest = 'sha256:' + (Get-FileHash $zip).Hash.ToLower() }
    @{ tag_name = 'v99.0.0'; assets = @($asset) } | ConvertTo-Json -Depth 4 | Set-Content "$api\latest.json"
    '<?php if ($_SERVER["REQUEST_URI"] === "/repos/PolosinEV/kinoteka/releases/latest") readfile(__DIR__ . "/latest.json"); elseif ($_SERVER["REQUEST_URI"] === "/PolosinEV/kinoteka/releases/download/v99.0.0/kinoteka-web-99.0.0.zip") readfile(__DIR__ . "/kinoteka-web-99.0.0.zip"); else http_response_code(404);' | Set-Content "$api\router.php"
    $php = "$app\php\php.exe"
    $env:KINOTEKA_API = 'http://127.0.0.1:8098'
    $servers = @(
        Start-Process $php "-S 127.0.0.1:8098 -t `"$api`" `"$api\router.php`"" -PassThru
        Start-Process $php "-S 127.0.0.1:8097 -t `"$site`"" -PassThru
    )
    try {
        Start-Sleep 3
        $config = (Get-FileHash "$site\config.php").Hash
        $url = 'http://127.0.0.1:8097/admin'
        Invoke-WebRequest "$url/index.php" -Method Post -Body @{ action = 'login'; password = 'test-1' } -SessionVariable web | Out-Null
        $page = (Invoke-WebRequest "$url/update.php" -WebSession $web).Content
        $csrf = [regex]::Match($page, 'name="csrf" value="([^"]+)"').Groups[1].Value
        $page = (Invoke-WebRequest "$url/update.php" -Method Post -Body @{ csrf = $csrf; action = 'check' } -WebSession $web).Content
        Check 'админка видит новую версию' ($page.Contains('99.0.0'))
        $page = (Invoke-WebRequest "$url/update.php" -Method Post -Body @{ csrf = $csrf; action = 'site' } -WebSession $web).Content
        $now = (Get-Content "$site\VERSION").Trim()
        if ($now -ne '99.0.0') { Write-Host ([regex]::Match($page, 'msg msg[^<]*').Value) }
        Check 'сайт обновился кнопкой' ($now -eq '99.0.0')
        Check 'config.php сохранён' ((Get-FileHash "$site\config.php").Hash -eq $config)
        Check 'копия базы и прежние файлы сохранены' ((Test-Path "$site\backups\*\base.json.gz") -and (Test-Path "$site\backups\*\site\VERSION"))
    } finally { $servers | Stop-Process; Remove-Item Env:KINOTEKA_API }
}
$answers = '/NASHOST=192.168.1.10 /NASPATH=Movies /ADMINPASS=test-1 /PORT=8099 /SAMPLES=1'

Write-Host '--- Чистая установка'
Setup $new "$answers /LANG=en"
Site 'home media library'
Check 'версия' ((Get-Content "$app\www\VERSION").Trim() -eq $version)
UpdateButton
Uninstall

# Предыдущий выпуск: последний опубликованный, кроме собираемого
$old = gh release list --json tagName,isDraft --jq '.[]|select(.isDraft|not)|.tagName' | Where-Object { $_ -ne "v$version" } | Select-Object -First 1
if (-not $old) { Write-Host 'Прошлых выпусков нет, обновление не проверяется'; exit 0 }
Write-Host "--- Обновление с $old"
gh release download $old --pattern 'kinoteka-setup-*.exe' --dir old
Setup (Get-ChildItem old/*.exe)[0].FullName $answers
$config = (Get-FileHash "$app\www\config.php").Hash
Setup $new ''
Site 'kinoteka-lang'
Check 'версия обновилась' ((Get-Content "$app\www\VERSION").Trim() -eq $version)
Check 'config.php не изменился' ((Get-FileHash "$app\www\config.php").Hash -eq $config)
