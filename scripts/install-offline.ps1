# POSMaster Offline Installer (Windows + XAMPP)
# Copies this project to a local folder, configures Online/Offline DB settings,
# starts XAMPP MySQL, and launches php artisan serve.
#
# Usage:
#   Double-click Install-Offline.bat
#   Or: powershell -ExecutionPolicy Bypass -File scripts\install-offline.ps1
#
# Optional params:
#   -TargetDir "D:\POSMaster-Offline"
#   -Port 8000
#   -SkipServe

[CmdletBinding()]
param(
    [string]$SourceDir = '',
    [string]$TargetDir = '',
    [int]$Port = 8000,
    [switch]$SkipServe,
    [switch]$Force
)

$ErrorActionPreference = 'Stop'
$Host.UI.RawUI.WindowTitle = 'POSMaster Offline Installer'

function Write-Step([string]$Message) {
    Write-Host ''
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Write-Ok([string]$Message) {
    Write-Host "    OK: $Message" -ForegroundColor Green
}

function Write-Warn([string]$Message) {
    Write-Host "    WARN: $Message" -ForegroundColor Yellow
}

function Write-Fail([string]$Message) {
    Write-Host "    FAIL: $Message" -ForegroundColor Red
}

function Test-TcpPort([string]$HostName, [int]$PortNumber, [int]$TimeoutMs = 800) {
    try {
        $client = New-Object System.Net.Sockets.TcpClient
        $iar = $client.BeginConnect($HostName, $PortNumber, $null, $null)
        $ok = $iar.AsyncWaitHandle.WaitOne($TimeoutMs)
        if ($ok -and $client.Connected) {
            $client.EndConnect($iar)
            $client.Close()
            return $true
        }
        $client.Close()
    } catch {}
    return $false
}

function Get-EnvMap([string]$Path) {
    $map = @{}
    if (-not (Test-Path $Path)) { return $map }
    foreach ($line in Get-Content $Path) {
        $trim = $line.Trim()
        if ($trim -eq '' -or $trim.StartsWith('#')) { continue }
        $idx = $trim.IndexOf('=')
        if ($idx -lt 1) { continue }
        $key = $trim.Substring(0, $idx).Trim()
        $val = $trim.Substring($idx + 1).Trim()
        if (($val.StartsWith('"') -and $val.EndsWith('"')) -or ($val.StartsWith("'") -and $val.EndsWith("'"))) {
            $val = $val.Substring(1, $val.Length - 2)
        }
        $map[$key] = $val
    }
    return $map
}

function Set-EnvValue([string]$Path, [string]$Key, [string]$Value) {
    $escaped = $Value
    if ($escaped -match '[\s#''"$]') {
        $escaped = '"' + ($Value -replace '"', '\"') + '"'
    }
    $line = "$Key=$escaped"
    if (-not (Test-Path $Path)) {
        Set-Content -Path $Path -Value $line -Encoding UTF8
        return
    }
    $content = Get-Content $Path -Raw
    if ($content -match "(?m)^$([regex]::Escape($Key))=") {
        $content = [regex]::Replace($content, "(?m)^$([regex]::Escape($Key))=.*$", $line, 1)
    } else {
        if (-not $content.EndsWith("`n")) { $content += "`r`n" }
        $content += $line + "`r`n"
    }
    Set-Content -Path $Path -Value $content -Encoding UTF8 -NoNewline
}

function Find-PhpExe {
    $candidates = @(
        'C:\xampp\php\php.exe',
        'C:\XAMPP\php\php.exe',
        (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source)
    ) | Where-Object { $_ -and (Test-Path $_) }
    if ($candidates.Count -gt 0) { return $candidates[0] }
    return $null
}

function Get-NativePath([string]$Path) {
    if ([string]::IsNullOrWhiteSpace($Path)) { return $Path }
    # Resolve-Path on UNC often returns "Microsoft.PowerShell.Core\FileSystem::\\server\share"
    # which robocopy/cmd cannot use. Strip the provider prefix.
    $Path = $Path -replace '^Microsoft\.PowerShell\.Core\\FileSystem::', ''
    try {
        $resolved = Resolve-Path -LiteralPath $Path -ErrorAction Stop
        $Path = $resolved.ProviderPath
        if ([string]::IsNullOrWhiteSpace($Path)) {
            $Path = $resolved.Path -replace '^Microsoft\.PowerShell\.Core\\FileSystem::', ''
        }
    } catch {
        # keep cleaned path
    }
    return $Path
}

function Ensure-Mysql {
    $ensure = Join-Path $PSScriptRoot 'ensure-mysql.ps1'
    if (Test-Path $ensure) {
        Write-Step 'Starting XAMPP MySQL (ensure-mysql.ps1)'
        & powershell -ExecutionPolicy Bypass -File $ensure
    }

    if (Test-TcpPort '127.0.0.1' 3306 1000) {
        Write-Ok 'MySQL is listening on 127.0.0.1:3306'
        return
    }

    $mysqlStart = 'C:\xampp\mysql_start.bat'
    if (Test-Path $mysqlStart) {
        Write-Step 'Trying C:\xampp\mysql_start.bat'
        Start-Process -FilePath $mysqlStart -WindowStyle Minimized
        for ($i = 0; $i -lt 30; $i++) {
            Start-Sleep -Milliseconds 500
            if (Test-TcpPort '127.0.0.1' 3306 800) {
                Write-Ok 'MySQL started via mysql_start.bat'
                return
            }
        }
    }

    throw 'MySQL is not running on port 3306. Install/start XAMPP MySQL, then run this installer again.'
}

# ---------- Resolve paths ----------
if ([string]::IsNullOrWhiteSpace($SourceDir)) {
    $SourceDir = Split-Path -Parent $PSScriptRoot
}
$SourceDir = Get-NativePath $SourceDir
$PSScriptRootNative = Get-NativePath $PSScriptRoot

# Optional per-site package (downloaded while logged into qasimmart / other shop)
$siteJsonPath = Join-Path $SourceDir 'site.json'
$envOfflinePath = Join-Path $SourceDir '.env.offline'
$siteInfo = $null
$siteKey = 'site'
$localDbName = 'posmaster_local'

if (Test-Path -LiteralPath $siteJsonPath) {
    try {
        $siteInfo = Get-Content -LiteralPath $siteJsonPath -Raw | ConvertFrom-Json
        if ($siteInfo.site_key) { $siteKey = [string]$siteInfo.site_key }
        if ($siteInfo.local_db_database) { $localDbName = [string]$siteInfo.local_db_database }
        Write-Ok "Site package found: $siteKey ($($siteInfo.online_url))"
    } catch {
        Write-Warn "site.json could not be read: $($_.Exception.Message)"
    }
} else {
    Write-Warn 'No site.json found. Installer will use source .env (may be the master site).'
    Write-Warn 'For a specific shop: login online -> Connection-Mode -> Download Offline Site Package,'
    Write-Warn 'then copy site.json + .env.offline into this setup folder before installing.'
}

if ([string]::IsNullOrWhiteSpace($TargetDir)) {
    $safeKey = ($siteKey -replace '[^a-zA-Z0-9_-]', '').ToLower()
    if ([string]::IsNullOrWhiteSpace($safeKey)) { $safeKey = 'site' }
    $TargetDir = Join-Path $env:USERPROFILE ("POSMaster-Offline-" + $safeKey)
}
$TargetDir = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($TargetDir)

Write-Host ''
Write-Host 'POSMaster Offline Installer' -ForegroundColor White
Write-Host ('Site   : ' + $siteKey)
Write-Host ('Source : ' + $SourceDir)
Write-Host ('Target : ' + $TargetDir)
Write-Host ('Port   : ' + $Port)

if ($SourceDir -like '\\*') {
    Write-Warn 'Source is a network (UNC) path. Prefer copying the setup folder to Desktop first.'
}

if (-not (Test-Path -LiteralPath (Join-Path $SourceDir 'artisan'))) {
    throw "Source does not look like POSMaster (artisan missing): $SourceDir"
}

$php = Find-PhpExe
if (-not $php) {
    throw 'PHP not found. Install XAMPP to C:\xampp (expected C:\xampp\php\php.exe).'
}
Write-Ok "PHP: $php"

# ---------- Copy project ----------
Write-Step "Copying project to $TargetDir"
if ((Test-Path -LiteralPath $TargetDir) -and -not $Force) {
    $answer = Read-Host "Target already exists. Overwrite files? (y/N)"
    if ($answer -notmatch '^(y|yes)$') {
        Write-Warn 'Copy skipped (existing target kept).'
    } else {
        $Force = $true
    }
}

$excludeDirs = @(
    '.git', '.cursor', 'node_modules', 'POSMaster', 'test',
    'storage\framework\cache', 'storage\framework\sessions', 'storage\framework\views',
    'storage\logs'
)

New-Item -ItemType Directory -Force -Path $TargetDir | Out-Null

# If source is UNC, stage to a local temp folder first so robocopy/cmd stay reliable.
$copySource = $SourceDir
$stageDir = $null
if ($SourceDir -like '\\*') {
    Write-Step 'Network source detected — copying to a local temp folder first'
    $stageDir = Join-Path $env:TEMP ('POSMaster-Offline-Stage-' + [guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Force -Path $stageDir | Out-Null
    $copySource = $stageDir
}

$robolog = Join-Path $env:TEMP 'posmaster-offline-robocopy.log'
$xd = @()
foreach ($d in $excludeDirs) { $xd += $d }

function Invoke-PosRobocopy([string]$From, [string]$To, [switch]$OverwriteAll) {
    $args = @($From, $To, '/E', '/R:2', '/W:2', '/NFL', '/NDL', '/NJH', '/NJS', '/NP', '/XD') + $script:xd
    if (-not $OverwriteAll) { $args += '/XO' }
    & robocopy @args | Out-Null
    return [int]$LASTEXITCODE
}

$rc = 0
if ($null -ne $stageDir) {
    $rc = Invoke-PosRobocopy -From $SourceDir -To $stageDir -OverwriteAll
    if ($rc -ge 8) {
        # Fallback: PowerShell copy when robocopy rejects UNC
        Write-Warn "Robocopy stage exit $rc — falling back to PowerShell copy from network share"
        try {
            Copy-Item -LiteralPath (Join-Path $SourceDir '*') -Destination $stageDir -Recurse -Force -ErrorAction Stop
            $rc = 1
        } catch {
            throw "Could not copy from network path [$SourceDir]. Copy the setup folder to Desktop and run Install-Offline.bat locally. Details: $($_.Exception.Message)"
        }
    }
}

$rc = Invoke-PosRobocopy -From $copySource -To $TargetDir -OverwriteAll:([bool]$Force)
# robocopy 0-7 = success-ish
if ($rc -ge 8) {
    throw @"
Robocopy failed with exit code $rc
Source: $copySource
Target: $TargetDir
Tip: copy POSMaster-Offline-Setup to the local Desktop (not a network share), then run Install-Offline.bat again.
"@
}
if ($null -ne $stageDir -and (Test-Path -LiteralPath $stageDir)) {
    Remove-Item -LiteralPath $stageDir -Recurse -Force -ErrorAction SilentlyContinue
}
Write-Ok 'Files copied'

# Ensure storage folders exist
@(
    'storage\app',
    'storage\framework\cache',
    'storage\framework\sessions',
    'storage\framework\views',
    'storage\logs',
    'bootstrap\cache'
) | ForEach-Object {
    New-Item -ItemType Directory -Force -Path (Join-Path $TargetDir $_) | Out-Null
}

# ---------- .env ----------
Write-Step 'Configuring .env (Online DB_* + Offline LOCAL_DB_*)'
$srcEnv = Join-Path $SourceDir '.env'
$dstEnv = Join-Path $TargetDir '.env'
$exampleEnv = Join-Path $SourceDir '.env.example'

if (-not (Test-Path $dstEnv)) {
    if (Test-Path $srcEnv) {
        Copy-Item $srcEnv $dstEnv -Force
    } elseif (Test-Path $exampleEnv) {
        Copy-Item $exampleEnv $dstEnv -Force
    } else {
        throw 'No .env or .env.example found to configure.'
    }
}

$srcMap = Get-EnvMap $srcEnv
if (Test-Path $envOfflinePath) {
    $offMap = Get-EnvMap $envOfflinePath
    foreach ($k in $offMap.Keys) { $srcMap[$k] = $offMap[$k] }
    Write-Ok 'Applied .env.offline from site package'
}

# Prefer site.json (downloaded while logged into that shop) over generic source .env
if ($null -ne $siteInfo) {
    if ($siteInfo.db_host) { $srcMap['DB_HOST'] = [string]$siteInfo.db_host }
    if ($siteInfo.db_port) { $srcMap['DB_PORT'] = [string]$siteInfo.db_port }
    if ($siteInfo.db_database) { $srcMap['DB_DATABASE'] = [string]$siteInfo.db_database }
    if ($siteInfo.db_username) { $srcMap['DB_USERNAME'] = [string]$siteInfo.db_username }
    if ($null -ne $siteInfo.db_password) { $srcMap['DB_PASSWORD'] = [string]$siteInfo.db_password }
    if ($siteInfo.app_key) { $srcMap['APP_KEY'] = [string]$siteInfo.app_key }
    if ($siteInfo.local_db_database) { $localDbName = [string]$siteInfo.local_db_database }
    Write-Ok "Using online DB credentials for site: $siteKey"
}

$dbHost = if ($srcMap.ContainsKey('DB_HOST')) { $srcMap['DB_HOST'] } else { '127.0.0.1' }
$dbPort = if ($srcMap.ContainsKey('DB_PORT')) { $srcMap['DB_PORT'] } else { '3306' }
$dbName = if ($srcMap.ContainsKey('DB_DATABASE')) { $srcMap['DB_DATABASE'] } else { '' }
$dbUser = if ($srcMap.ContainsKey('DB_USERNAME')) { $srcMap['DB_USERNAME'] } else { '' }
$dbPass = if ($srcMap.ContainsKey('DB_PASSWORD')) { $srcMap['DB_PASSWORD'] } else { '' }
$appKey = if ($srcMap.ContainsKey('APP_KEY')) { $srcMap['APP_KEY'] } else { '' }

# Local PC cannot use Hostinger's 127.0.0.1 as the online host
if ($dbHost -in @('127.0.0.1', 'localhost', '::1')) {
    Write-Warn "Online DB_HOST is $dbHost (server-local). For Pull from a PC, set public host (e.g. srv547.hstgr.io) in site.json."
}

Set-EnvValue $dstEnv 'APP_ENV' 'local'
Set-EnvValue $dstEnv 'APP_DEBUG' 'true'
Set-EnvValue $dstEnv 'APP_URL' "http://127.0.0.1:$Port"
Set-EnvValue $dstEnv 'DB_CONNECTION' 'mysql'
Set-EnvValue $dstEnv 'DB_HOST' $dbHost
Set-EnvValue $dstEnv 'DB_PORT' $dbPort
Set-EnvValue $dstEnv 'DB_DATABASE' $dbName
Set-EnvValue $dstEnv 'DB_USERNAME' $dbUser
Set-EnvValue $dstEnv 'DB_PASSWORD' $dbPass
Set-EnvValue $dstEnv 'LOCAL_DB_HOST' '127.0.0.1'
Set-EnvValue $dstEnv 'LOCAL_DB_PORT' '3306'
Set-EnvValue $dstEnv 'LOCAL_DB_DATABASE' $localDbName
Set-EnvValue $dstEnv 'LOCAL_DB_USERNAME' 'root'
Set-EnvValue $dstEnv 'LOCAL_DB_PASSWORD' ''
Set-EnvValue $dstEnv 'CACHE_DRIVER' 'file'
Set-EnvValue $dstEnv 'SESSION_DRIVER' 'file'
Set-EnvValue $dstEnv 'QUEUE_CONNECTION' 'sync'

if ($appKey -and $appKey -ne 'your_app_key_here') {
    Set-EnvValue $dstEnv 'APP_KEY' $appKey
}

# Keep site.json in the installed copy for reference
if (Test-Path $siteJsonPath) {
    Copy-Item $siteJsonPath (Join-Path $TargetDir 'site.json') -Force
}

Write-Ok "Online DB : $dbUser@$dbHost/$dbName"
Write-Ok "Offline DB: root@127.0.0.1/$localDbName"

# ---------- MySQL + local database ----------
Ensure-Mysql

Write-Step "Creating local database $localDbName"
$mysqlExe = 'C:\xampp\mysql\bin\mysql.exe'
if (Test-Path $mysqlExe) {
    & $mysqlExe -u root -e "CREATE DATABASE IF NOT EXISTS ``$localDbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    if ($LASTEXITCODE -ne 0) {
        Write-Warn 'mysql.exe create failed; Pull from Online can create/fill it later.'
    } else {
        Write-Ok "Database $localDbName ready"
    }
} else {
    Write-Warn 'mysql.exe not found; skip CREATE DATABASE (Pull can still work if DB exists).'
}

# Start in Online mode so first action is Pull
$modePath = Join-Path $TargetDir 'storage\app\db_mode.json'
$modeJson = @{
    mode = 'online'
    last_pull_at = $null
    last_push_at = $null
    local_ready = $false
    sync_busy = $null
} | ConvertTo-Json
Set-Content -Path $modePath -Value $modeJson -Encoding UTF8
Write-Ok 'Connection mode set to Online (Pull first, then Go Offline)'

# ---------- APP_KEY / caches ----------
Push-Location $TargetDir
try {
    Write-Step 'Preparing Laravel'
    if (-not (Test-Path (Join-Path $TargetDir 'vendor\autoload.php'))) {
        Write-Warn 'vendor/ missing. Run composer install in the target folder if needed.'
    }

    $dstMap = Get-EnvMap $dstEnv
    if (-not $dstMap.ContainsKey('APP_KEY') -or [string]::IsNullOrWhiteSpace($dstMap['APP_KEY']) -or $dstMap['APP_KEY'] -eq 'your_app_key_here') {
        & $php artisan key:generate --force | Out-Host
    }

    & $php artisan config:clear 2>$null | Out-Null
    & $php artisan view:clear 2>$null | Out-Null
    Write-Ok 'Config/view cache cleared'
} finally {
    Pop-Location
}

# ---------- Shortcut launcher ----------
Write-Step 'Writing Start-Offline.bat'
$startBat = Join-Path $TargetDir 'Start-Offline.bat'
$startBatContent = @"
@echo off
title POSMaster Offline
cd /d "%~dp0"
powershell -ExecutionPolicy Bypass -File "%~dp0scripts\ensure-mysql.ps1"
if not exist "C:\xampp\php\php.exe" (
  echo PHP not found at C:\xampp\php\php.exe
  pause
  exit /b 1
)
start "" "http://127.0.0.1:$Port"
C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=$Port
pause
"@
Set-Content -Path $startBat -Value $startBatContent -Encoding ASCII
Write-Ok $startBat

# ---------- Summary ----------
Write-Host ''
Write-Host 'Install complete.' -ForegroundColor Green
Write-Host ''
Write-Host 'Next steps:'
Write-Host "  1. Open $TargetDir"
Write-Host '  2. Run Start-Offline.bat'
Write-Host '  3. Login -> Connection-Mode -> Pull from Online'
Write-Host '  4. Click Go Offline to work without internet'
Write-Host '  5. When online again: Push to Online, then Go Online'
Write-Host ''

if (-not $SkipServe) {
    $launch = Read-Host 'Start the server now? (Y/n)'
    if ($launch -notmatch '^(n|no)$') {
        Write-Step "Starting server at http://127.0.0.1:$Port"
        Start-Process "http://127.0.0.1:$Port"
        Set-Location $TargetDir
        & $php artisan serve --host=127.0.0.1 --port=$Port
    }
}
