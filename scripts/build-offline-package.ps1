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
foreach ($d in $excludeDirs) { $xd += (Join-Path $SourceDir $d) }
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

1. Do not use Windows Extract All. Run Extract-Offline.bat on the zip.
2. Open the extracted folder: POSMaster-Offline-Setup
3. If you have offline-data.sql in this folder, Install-Offline.bat restores it.
4. Double-click Install-Offline.bat
5. When finished, open:
   %USERPROFILE%\POSMaster-Offline-<site>
6. Double-click Start-Offline.bat
7. Open the URL printed by Start-Offline.bat, also saved in LOCAL-URL.txt
8. Login with the same username/password as the online site.
9. If this package has no database dump: Connection-Mode -> Pull from Online once.

Do NOT copy only Install-Offline.bat.
Always extract this full package with Extract-Offline.bat first.
Then run Start-Offline.bat from the installed folder, not from the unzipped zip.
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
