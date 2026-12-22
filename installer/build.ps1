# Сборка установщика. Запуск в Windows: powershell -ExecutionPolicy Bypass -File build.ps1
# Нужен Inno Setup 7 (https://jrsoftware.org/isdl.php). Готовый файл: output\kinoteka-setup-X.Y.Z.exe
param([string]$Iscc = "$env:ProgramFiles\Inno Setup 7\ISCC.exe")
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
Set-Location $PSScriptRoot

# Чтобы обновить компонент, замените адрес и сумму SHA-256 с сайта разработчика
$parts = @{
    apache  = 'https://www.apachelounge.com/download/VS18/binaries/httpd-2.4.72-261209-Win64-VS18.zip', '12940ba85884332b3cbf6c0e3b03dd74819087df6bc42032b4105b7d847c61a2'
    php     = 'https://downloads.php.net/~windows/releases/archives/php-8.4.29-Win32-vs17-x64.zip', 'd330ec78316846eb34635bd4f84f0faac78245127e07fab78448478a7ee2b1d6'
    mariadb = 'https://downloads.mariadb.org/rest-api/mariadb/11.8.10/mariadb-11.8.10-winx64.zip', '05d04b46763ea3dc9111bfc82dc061e0a158c682a73d31ba34b13f2653c88d17'
    vcredist = 'https://download.visualstudio.microsoft.com/download/pr/c5d455ba-0384-409f-a5c4-c8faba4b0205/7ACA0477C32519E54D888102ECF02495C8C05F83D61858A73BF75958DDC29835/VC_redist.x64.exe', '7aca0477c32519e54d888102ecf02495c8c05f83d61858a73bf75958ddc29835'
}
# Что берём из архивов. Остальное (документация, инструменты разработчика) не нужно
$files = @{
    apache  = 'LICENSE.txt', 'NOTICE.txt', 'conf/mime.types', 'bin/httpd.exe', 'bin/libhttpd.dll', 'bin/libapr-1.dll', 'bin/libapriconv-1.dll', 'bin/libaprutil-1.dll',
              'bin/libexpat.dll', 'bin/pcre2-8.dll', 'modules/mod_authz_core.so', 'modules/mod_authz_host.so', 'modules/mod_dir.so', 'modules/mod_mime.so', 'modules/mod_rewrite.so'
    php     = 'license.txt', 'readme-redist-bins.txt', 'php.exe', 'php8ts.dll', 'php8apache2_4.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libssh2.dll', 'nghttp2.dll',
              'brotlicommon.dll', 'brotlidec.dll', 'ext/php_curl.dll', 'ext/php_gd.dll', 'ext/php_mbstring.dll', 'ext/php_openssl.dll', 'ext/php_pdo_mysql.dll'
    mariadb = 'COPYING', 'CREDITS', 'THIRDPARTY', 'bin/*.dll', 'bin/mariadbd.exe', 'bin/mysqld.exe', 'bin/mariadb-install-db.exe', 'bin/mariadb-upgrade.exe', 'bin/mariadb-check.exe',
              'bin/mariadb.exe', 'bin/mariadb-admin.exe', 'bin/mariadb-dump.exe', 'share/*.sql', 'share/charsets/*', 'share/english/*', 'share/russian/*',
              'lib/plugin/caching_sha2_password.dll', 'lib/plugin/client_ed25519.dll', 'lib/plugin/dialog.dll', 'lib/plugin/mysql_clear_password.dll', 'lib/plugin/sha256_password.dll'
}

New-Item -ItemType Directory -Force output/cache | Out-Null
if (Test-Path output/stage) { Remove-Item output/stage -Recurse -Force }
New-Item -ItemType Directory -Force output/stage | Out-Null

foreach ($name in $parts.Keys) {
    $url, $sha = $parts[$name]
    $file = Join-Path 'output/cache' ($url -split '/')[-1]
    if (-not (Test-Path $file)) {
        Write-Host "Скачиваю $name"
        Invoke-WebRequest $url -OutFile $file -UseBasicParsing -UserAgent 'Mozilla/5.0'
    }
    if ((Get-FileHash $file -Algorithm SHA256).Hash -ne $sha) { Remove-Item $file; throw "Контрольная сумма не совпала: $url" }
    if ($name -eq 'vcredist') { Copy-Item $file output/stage/vc_redist.x64.exe; continue }

    Write-Host "Распаковываю $name"
    $unpacked = "output/unpacked-$name"
    if (Test-Path $unpacked) { Remove-Item $unpacked -Recurse -Force }
    Expand-Archive $file $unpacked
    $root = switch ($name) { 'apache' { "$unpacked/Apache24" } 'php' { $unpacked } 'mariadb' { (Get-ChildItem $unpacked -Directory)[0].FullName } }
    foreach ($mask in $files[$name]) {
        $dest = Join-Path "output/stage/$name" (Split-Path $mask)
        New-Item -ItemType Directory -Force $dest | Out-Null
        $found = @(Get-ChildItem (Join-Path $root $mask) -File)
        if (-not $found) { throw "В архиве $name нет $mask" }
        $found | Copy-Item -Destination $dest
    }
    Remove-Item $unpacked -Recurse -Force
}

Write-Host 'Собираю установщик'
& $Iscc /Qp kinoteka.iss
if ($LASTEXITCODE -ne 0) { throw "Inno Setup завершился с кодом $LASTEXITCODE" }
Get-ChildItem output/*.exe | Get-FileHash -Algorithm SHA256 | Format-List Path, Hash
