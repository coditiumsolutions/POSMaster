# Build a portable zip for client PCs.
# Run on a machine that already has the full POSMaster project.
# Output: POSMaster-Offline-Setup.zip (Desktop by default)

[CmdletBinding()]
param(
    [string]$SourceDir = '',
    [string]$OutputZip = ''
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($SourceDir)) {
    $SourceDir = Split-Path -Parent $PSScriptRoot
}
$SourceDir = (Resolve-Path $SourceDir).Path

if (-not (Test-Path (Join-Path $SourceDir 'artisan'))) {
    throw "Not a POSMaster project (artisan missing): $SourceDir"
}
if (-not (Test-Path (Join-Path $SourceDir 'scripts\install-offline.ps1'))) {
    throw "Missing scripts\install-offline.ps1 in $SourceDir"
}
if (-not (Test-Path (Join-Path $SourceDir 'Install-Offline.bat'))) {
    throw "Missing Install-Offline.bat in $SourceDir"
}

if ([string]::IsNullOrWhiteSpace($OutputZip)) {
    $OutputZip = Join-Path ([Environment]::GetFolderPath('Desktop')) 'POSMaster-Offline-Setup.zip'
}

$stageRoot = Join-Path $env:TEMP ('POSMaster-Offline-Setup-' + [guid]::NewGuid().ToString('N'))
$stage = Join-Path $stageRoot 'POSMaster-Offline-Setup'
New-Item -ItemType Directory -Force -Path $stage | Out-Null

Write-Host "Source : $SourceDir"
Write-Host "Staging: $stage"
Write-Host "Zip    : $OutputZip"

$excludeDirs = @(
    '.git', '.cursor', 'node_modules', 'POSMaster', 'test',
    'storage\framework\cache', 'storage\framework\sessions', 'storage\framework\views',
    'storage\logs'
)

$xd = @()
foreach ($d in $excludeDirs) { $xd += $d }
$roboArgs = @($SourceDir, $stage, '/E', '/R:1', '/W:1', '/NFL', '/NDL', '/NJH', '/NJS', '/XD') + $xd
& robocopy @roboArgs | Out-Null
if ($LASTEXITCODE -ge 8) {
    throw "Robocopy failed with exit code $LASTEXITCODE"
}

# Ensure empty storage dirs exist in the package
@(
    'storage\app',
    'storage\framework\cache',
    'storage\framework\sessions',
    'storage\framework\views',
    'storage\logs',
    'bootstrap\cache'
) | ForEach-Object {
    New-Item -ItemType Directory -Force -Path (Join-Path $stage $_) | Out-Null
}

# Client readme (one-step)
$readme = @"
POSMaster Offline Setup
=======================

ON THE CLIENT PC (needs XAMPP installed at C:\xampp):

1. Unzip this folder anywhere (Desktop is fine).
2. Open the unzipped folder: POSMaster-Offline-Setup
3. Double-click Install-Offline.bat
4. When finished, open:
   %USERPROFILE%\POSMaster-Offline
5. Double-click Start-Offline.bat
6. Browser: http://127.0.0.1:8000
7. Login -> Connection-Mode -> Pull from Online
8. Then Go Offline when you want to work without internet

Do NOT copy only Install-Offline.bat.
Always unzip this full package first.
"@
Set-Content -Path (Join-Path $stage 'README-OFFLINE.txt') -Value $readme -Encoding UTF8

if (Test-Path $OutputZip) {
    Remove-Item $OutputZip -Force
}

Compress-Archive -Path $stage -DestinationPath $OutputZip -Force
Remove-Item $stageRoot -Recurse -Force

Write-Host ''
Write-Host 'Package ready:' -ForegroundColor Green
Write-Host "  $OutputZip"
Write-Host ''
Write-Host 'Copy that ZIP to the client PC, unzip it, then run Install-Offline.bat inside the unzipped folder.'
