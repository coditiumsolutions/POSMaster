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

function Get-FreeListenPort([int]$StartPort) {
    for ($candidate = $StartPort; $candidate -le ($StartPort + 99); $candidate++) {
        if (-not (Test-TcpPort '127.0.0.1' $candidate 400)) {
            return $candidate
        }
    }
    throw "No free local port found from $StartPort to $($StartPort + 99)."
}

function Get-PortFromLocalUrlFile([string]$Path) {
    if (-not (Test-Path -LiteralPath $Path)) { return 0 }
    $raw = (Read-TextNoBom $Path).Trim()
    if ($raw -match ':(\d+)\s*$') { return [int]$Matches[1] }
    return 0
}

function Get-SiteKeyFromText([string]$Value) {
    $text = ([string]$Value).Trim().ToLower()
    if ($text -eq '') { return '' }
    if ($text -match '^https?://') {
        try {
            $hostName = ([Uri]$text).Host.ToLower()
            if ($hostName -and $hostName -notin @('127.0.0.1', 'localhost', '::1')) {
                $first = ($hostName.Split('.')[0] -replace '[^a-z0-9]+', '')
                if ($first -and $first -ne 'www') { return $first }
            }
        } catch {}
    }
    $text = $text -replace '^u\d+_', ''
    $text = $text -replace '^pos_', ''
    $text = $text -replace '_local$', ''
    $text = $text -replace '[^a-z0-9]+', ''
    return $text
}

function Get-LocalDbNameForSite([string]$SiteKey) {
    $safe = ($SiteKey -replace '[^a-z0-9]+', '').ToLower()
    if ([string]::IsNullOrWhiteSpace($safe) -or $safe -eq 'site') { return 'posmaster_local' }
    return "pos_$safe"
}

function Import-MysqlDump([string]$MysqlExe, [string]$Database, [string]$DumpPath) {
    $importPath = $DumpPath
    $first = ''
    try { $first = (Get-Content -LiteralPath $DumpPath -TotalCount 1 -ErrorAction Stop) } catch { $first = '' }
    $tempDump = $null
    if ($first -like '*sandbox mode*') {
        $tempDump = Join-Path $env:TEMP ('posmaster-dump-' + [guid]::NewGuid().ToString('N') + '.sql')
        $lines = [System.IO.File]::ReadAllLines($DumpPath)
        $utf8 = New-Object System.Text.UTF8Encoding $false
        [System.IO.File]::WriteAllLines($tempDump, $lines[1..($lines.Length - 1)], $utf8)
        $importPath = $tempDump
    }
    try {
        $importCmd = "`"$MysqlExe`" --default-character-set=utf8mb4 -u root `"$Database`""
        cmd.exe /c "$importCmd < `"$importPath`""
        if ($LASTEXITCODE -ne 0) {
            throw "Could not restore $DumpPath into $Database. Check XAMPP MySQL and try again."
        }
    } finally {
        if ($tempDump -and (Test-Path -LiteralPath $tempDump)) {
            Remove-Item -LiteralPath $tempDump -Force -ErrorAction SilentlyContinue
        }
    }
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

function Write-Utf8NoBom([string]$Path, [string]$Content) {
    $utf8 = New-Object System.Text.UTF8Encoding $false
    [System.IO.File]::WriteAllText($Path, $Content, $utf8)
}

function Read-TextNoBom([string]$Path) {
    if (-not (Test-Path -LiteralPath $Path)) { return '' }
    $content = [System.IO.File]::ReadAllText($Path)
    if ($content.Length -gt 0 -and [int][char]$content[0] -eq 0xFEFF) {
        $content = $content.Substring(1)
    }
    return $content
}

function Repair-EnvFile([string]$Path) {
    if (-not (Test-Path -LiteralPath $Path)) { return }
    $content = Read-TextNoBom $Path
    $lines = $content -split "`r?`n", -1
    $fixed = foreach ($line in $lines) {
        if ($line -match '^\s*#' -or $line -notmatch '=') {
            $line
            continue
        }
        $idx = $line.IndexOf('=')
        $key = $line.Substring(0, $idx)
        $val = $line.Substring($idx + 1)
        if ($val -match '[\\]') {
            $val = $val -replace '\\', '/'
        }
        "$key=$val"
    }
    Write-Utf8NoBom $Path (($fixed -join "`r`n").TrimEnd() + "`r`n")
}

function Get-RequiredOfflineFiles {
    return @(
        'artisan',
        'Install-Offline.bat',
        'scripts\install-offline.ps1',
        'vendor\autoload.php',
        'vendor\composer\autoload_real.php',
        'vendor\symfony\deprecation-contracts\function.php',
        'vendor\laravel\framework\src\Illuminate\Foundation\Application.php'
    )
}

function Get-MissingRequiredFiles([string]$Root) {
    $missing = @()
    foreach ($rel in (Get-RequiredOfflineFiles)) {
        if (-not (Test-Path -LiteralPath (Join-Path $Root $rel))) {
            $missing += $rel
        }
    }
    return $missing
}

function Get-PackageFileCount([string]$Root) {
    return @(Get-ChildItem -LiteralPath $Root -Recurse -File -ErrorAction SilentlyContinue).Count
}

function Assert-PackageComplete([string]$Root, [string]$Label) {
    $missing = @(Get-MissingRequiredFiles $Root)
    $manifestPath = Join-Path $Root 'package-manifest.json'
    if (Test-Path -LiteralPath $manifestPath) {
        try {
            $manifest = (Read-TextNoBom $manifestPath) | ConvertFrom-Json
            $expected = [int]$manifest.file_count
            $actual = Get-PackageFileCount $Root
            if ($expected -gt 0 -and $actual -lt $expected) {
                $missing += "file count $actual is less than package-manifest $expected"
            }
        } catch {
            Write-Warn "package-manifest.json could not be read: $($_.Exception.Message)"
        }
    }
    if ($missing.Count -gt 0) {
        throw @"
$Label is incomplete:
  $($missing -join "`n  ")
Unzip the installer again with Extract-Offline.bat. Windows Extract All can skip files in this package.
"@
    }
}

function Set-EnvValue([string]$Path, [string]$Key, [string]$Value) {
    $escaped = $Value
    if ($escaped -match '[\\]') {
        $escaped = $escaped -replace '\\', '/'
    }
    if ($escaped -match '[\s#''"$]') {
        $escaped = '"' + ($escaped -replace '"', '\"') + '"'
    }
    $line = "$Key=$escaped"
    if (-not (Test-Path $Path)) {
        Write-Utf8NoBom $Path ($line + "`r`n")
        return
    }
    $content = Get-Content $Path -Raw
    if ($null -eq $content) { $content = '' }
    if ($content.Length -gt 0 -and [int][char]$content[0] -eq 0xFEFF) {
        $content = $content.Substring(1)
    }
    if ($content -match "(?m)^$([regex]::Escape($Key))=") {
        $content = [regex]::Replace($content, "(?m)^$([regex]::Escape($Key))=.*$", $line, 1)
    } else {
        if ($content -ne '' -and -not $content.EndsWith("`n")) { $content += "`r`n" }
        $content += $line + "`r`n"
    }
    Write-Utf8NoBom $Path $content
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
        $siteInfo = (Read-TextNoBom $siteJsonPath) | ConvertFrom-Json
        if ($siteInfo.site_key) { $siteKey = [string]$siteInfo.site_key }
        if ($siteInfo.local_db_database) { $localDbName = [string]$siteInfo.local_db_database }
        Write-Ok "Site package found: $siteKey ($($siteInfo.online_url))"
    } catch {
        Write-Warn "site.json could not be read: $($_.Exception.Message)"
    }
} else {
    $srcEnvMap = Get-EnvMap (Join-Path $SourceDir '.env')
    $detected = Get-SiteKeyFromText ([string]$srcEnvMap['APP_URL'])
    if ([string]::IsNullOrWhiteSpace($detected)) {
        $detected = Get-SiteKeyFromText ([string]$srcEnvMap['DB_DATABASE'])
    }
    if (-not [string]::IsNullOrWhiteSpace($detected)) {
        $siteKey = $detected
        $localDbName = Get-LocalDbNameForSite $siteKey
        Write-Ok "Shop detected from this download: $siteKey"
    } else {
        Write-Warn 'No site.json found. Installer will use source .env (may be the master site).'
        Write-Warn 'For a specific shop: login online -> Connection-Mode -> Download Offline Installer.'
    }
}

if ([string]::IsNullOrWhiteSpace($TargetDir)) {
    $safeKey = ($siteKey -replace '[^a-zA-Z0-9_-]', '').ToLower()
    if ([string]::IsNullOrWhiteSpace($safeKey)) { $safeKey = 'site' }
    $TargetDir = Join-Path $env:USERPROFILE ("POSMaster-Offline-" + $safeKey)
}
$TargetDir = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($TargetDir)

$savedPort = Get-PortFromLocalUrlFile (Join-Path $TargetDir 'LOCAL-URL.txt')
if ($savedPort -ge 8000) {
    $Port = $savedPort
} else {
    $Port = Get-FreeListenPort $Port
}
$localUrl = "http://127.0.0.1:$Port"

Write-Host ''
Write-Host 'POSMaster Offline Installer' -ForegroundColor White
Write-Host ('Site   : ' + $siteKey)
Write-Host ('Source : ' + $SourceDir)
Write-Host ('Target : ' + $TargetDir)
Write-Host ('Port   : ' + $Port)
Write-Host ('Open   : ' + $localUrl)

if ($SourceDir -like '\\*') {
    Write-Warn 'Source is a network (UNC) path. Prefer copying the setup folder to Desktop first.'
}

if (-not (Test-Path -LiteralPath (Join-Path $SourceDir 'artisan'))) {
    throw "Source does not look like POSMaster (artisan missing): $SourceDir"
}
Assert-PackageComplete $SourceDir 'Installer folder'

$php = Find-PhpExe
if (-not $php) {
    throw 'PHP not found. Install XAMPP to C:\xampp (expected C:\xampp\php\php.exe).'
}
Write-Ok "PHP: $php"

# ---------- Copy project ----------
Write-Step "Copying project to $TargetDir"
# Always overwrite program files. A previous incomplete copy must be repaired.
$Force = $true
if (Test-Path -LiteralPath $TargetDir) {
    Write-Warn "Target already exists. Repairing/overwriting program files in $TargetDir"
}

$excludeDirNames = @(
    '.git', '.cursor', 'node_modules', 'POSMaster', 'test', 'tests',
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

function Invoke-PosRobocopy([string]$From, [string]$To, [switch]$OverwriteAll) {
    # Use full paths. Bare names such as "test" make robocopy skip every
    # vendor\*\\Test folder and leave Laravel unable to boot.
    $xd = @()
    foreach ($d in $script:excludeDirNames) {
        $xd += (Join-Path $From $d)
    }
    $roboArgs = @($From, $To, '/E', '/R:2', '/W:2', '/NFL', '/NDL', '/NJH', '/NJS', '/NP', '/XD') + $xd
    if ($OverwriteAll) { $roboArgs += @('/IS', '/IT') }
    & robocopy @roboArgs | Out-Null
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
$targetMissing = @(Get-MissingRequiredFiles $TargetDir)
if ($targetMissing.Count -gt 0) {
    Write-Warn 'Installed copy is missing files. Recopying with overwrite...'
    $rc = Invoke-PosRobocopy -From $copySource -To $TargetDir -OverwriteAll
    if ($rc -ge 8) {
        throw "Repair copy failed with robocopy exit code $rc"
    }
}
$missingInstalled = @(Get-MissingRequiredFiles $TargetDir)
if ($missingInstalled.Count -gt 0) {
    throw @"
Installed folder is incomplete:
  $($missingInstalled -join "`n  ")
Unzip the installer again with Extract-Offline.bat, then run Install-Offline.bat.
"@
}
$sourceCount = Get-PackageFileCount $copySource
$targetCount = Get-PackageFileCount $TargetDir
if ($targetCount -lt $sourceCount) {
    throw "Installed folder has $targetCount files, but the installer folder has $sourceCount. Copy did not finish. Run Install-Offline.bat again."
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
    if (Test-Path $exampleEnv) {
        Copy-Item $exampleEnv $dstEnv -Force
    } elseif (Test-Path $srcEnv) {
        Copy-Item $srcEnv $dstEnv -Force
    } else {
        throw 'No .env.example or .env found to configure.'
    }
}
Repair-EnvFile $dstEnv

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
Repair-EnvFile $dstEnv
if (-not (Test-Path -LiteralPath $dstEnv)) {
    throw "Installed .env was not created: $dstEnv"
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

$dumpCandidates = @(
    (Join-Path $SourceDir 'offline-data.sql'),
    (Join-Path $TargetDir 'offline-data.sql'),
    (Join-Path $SourceDir 'database.sql'),
    (Join-Path (Split-Path -Parent $SourceDir) 'database.sql')
)
$dumpPath = $dumpCandidates | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
$importedDump = $false
$localTableCount = 0
if (Test-Path $mysqlExe) {
    $countOut = & $mysqlExe -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$localDbName';"
    if ($LASTEXITCODE -eq 0 -and $countOut) {
        $localTableCount = [int]("$countOut".Trim())
    }
}

if ($dumpPath -and (Test-Path $mysqlExe)) {
    if ($localTableCount -gt 0) {
        Write-Ok "Local database $localDbName already has $localTableCount tables; dump restore skipped"
        $importedDump = $true
    } else {
        Write-Step "Restoring shop database from $dumpPath"
        Import-MysqlDump $mysqlExe $localDbName $dumpPath
        $importedDump = $true
        Write-Ok "Local database $localDbName restored from offline dump"
    }
} elseif ($dumpPath) {
    Write-Warn 'offline-data.sql found but mysql.exe is missing; Pull from Online later.'
}

# Dump restore can start Offline immediately. Without a dump, start Online so Pull can run.
$modePath = Join-Path $TargetDir 'storage\app\db_mode.json'
if ($importedDump) {
    $modeJson = @{
        mode = 'offline'
        last_pull_at = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
        last_push_at = $null
        local_ready = $true
        sync_busy = $null
    } | ConvertTo-Json
    Write-Utf8NoBom $modePath $modeJson
    Write-Ok 'Connection mode set to Offline (local dump ready, no internet needed)'
} else {
    $modeJson = @{
        mode = 'online'
        last_pull_at = $null
        last_push_at = $null
        local_ready = $false
        sync_busy = $null
    } | ConvertTo-Json
    Write-Utf8NoBom $modePath $modeJson
    Write-Ok 'Connection mode set to Online (Pull first, then Go Offline)'
}

# ---------- APP_KEY / caches ----------
Push-Location $TargetDir
try {
    Write-Step 'Preparing Laravel'
    $missingVendor = @(Get-MissingRequiredFiles $TargetDir)
    if ($missingVendor.Count -gt 0) {
        throw ("Installed vendor/app files are incomplete: " + ($missingVendor -join ', '))
    }

    $dstMap = Get-EnvMap $dstEnv
    if (-not $dstMap.ContainsKey('APP_KEY') -or [string]::IsNullOrWhiteSpace($dstMap['APP_KEY']) -or $dstMap['APP_KEY'] -eq 'your_app_key_here') {
        & $php artisan key:generate --force | Out-Host
    }

    & $php artisan config:clear | Out-Host
    if ($LASTEXITCODE -ne 0) { throw 'php artisan config:clear failed. Check the installed .env file.' }
    & $php artisan view:clear | Out-Host
    if ($LASTEXITCODE -ne 0) { throw 'php artisan view:clear failed.' }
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
if not exist "%~dp0.env" (
  echo .env is missing in the installed folder.
  echo Run Install-Offline.bat from the extracted installer folder, then try again.
  pause
  exit /b 1
)
if not exist "%~dp0vendor\symfony\deprecation-contracts\function.php" (
  echo Installed files are incomplete.
  echo Unzip with Extract-Offline.bat, then run Install-Offline.bat again.
  pause
  exit /b 1
)
powershell -ExecutionPolicy Bypass -File "%~dp0scripts\ensure-mysql.ps1"
if not exist "C:\xampp\php\php.exe" (
  echo PHP not found at C:\xampp\php\php.exe
  pause
  exit /b 1
)
echo.
echo Open this shop:
echo   $localUrl
echo The same address is saved in LOCAL-URL.txt
echo.
start "" "$localUrl"
C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=$Port
pause
"@
Set-Content -Path $startBat -Value $startBatContent -Encoding ASCII
Write-Utf8NoBom (Join-Path $TargetDir 'LOCAL-URL.txt') ($localUrl + "`r`n")
Write-Ok $startBat
Write-Ok (Join-Path $TargetDir 'LOCAL-URL.txt')

# ---------- Summary ----------
Write-Host ''
Write-Host 'Install complete.' -ForegroundColor Green
Write-Host ''
Write-Host "Open this shop at: $localUrl" -ForegroundColor Green
Write-Host "Installed folder : $TargetDir"
Write-Host ''
Write-Host 'Next steps:'
Write-Host "  1. Open $TargetDir"
Write-Host '  2. Run Start-Offline.bat from that installed folder'
Write-Host "  3. Browser address: $localUrl"
Write-Host '     Do not run artisan serve from the unzipped installer folder.'
if ($importedDump) {
    Write-Host '  4. Login with the same username/password as the online site'
    Write-Host '  5. Work offline. Internet is not required'
    Write-Host '  6. When online again: Push to Online, then Pull latest data'
} else {
    Write-Host '  4. Login -> Connection-Mode -> Pull from Online'
    Write-Host '  5. Click Go Offline to work without internet'
    Write-Host '  6. When online again: Push to Online, then Go Online'
}
Write-Host ''

if (-not $SkipServe) {
    $launch = Read-Host 'Start the server now? (Y/n)'
    if ($launch -notmatch '^(n|no)$') {
        Write-Step "Starting server at $localUrl"
        Start-Process $localUrl
        Set-Location $TargetDir
        & $php artisan serve --host=127.0.0.1 --port=$Port
    }
}
