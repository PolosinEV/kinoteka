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
}
function Uninstall {
    Start-Process "$app\unins000.exe" '/VERYSILENT /SUPPRESSMSGBOXES' -Wait
    Start-Sleep 5
    Check 'службы удалены' (-not (Get-Service KinotekaWeb, KinotekaDB -ErrorAction SilentlyContinue))
    if (Test-Path $app) { Remove-Item $app -Recurse -Force }
}
$answers = '/NASHOST=192.168.1.10 /NASPATH=Movies /ADMINPASS=test-1 /PORT=8099 /SAMPLES=1'

Write-Host '--- Чистая установка'
Setup $new "$answers /LANG=en"
Site 'home media library'
Check 'версия' ((Get-Content "$app\www\VERSION").Trim() -eq $version)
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
