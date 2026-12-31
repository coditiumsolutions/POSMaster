# Reliably extract the POSMaster offline installer zip.
# Windows "Extract All" / Expand-Archive often drops files from this large zip.
#
# Usage:
#   Extract-Offline.bat
#   Extract-Offline.bat "C:\Users\...\posmaster-offline-installer.zip"

[CmdletBinding()]
param(
    [string]$ZipPath = ''
)

$ErrorActionPreference = 'Stop'
$Host.UI.RawUI.WindowTitle = 'POSMaster Offline Extractor'

function Write-Step([string]$Message) {
    Write-Host ''
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Write-Ok([string]$Message) {
    Write-Host "    OK: $Message" -ForegroundColor Green
}

function Find-InstallerZip {
    $names = @('*offline-installer*.zip', 'POSMaster-Offline-Setup.zip')
    $roots = @(
        (Get-Location).Path,
        [Environment]::GetFolderPath('Desktop'),
        (Join-Path $env:USERPROFILE 'Downloads'),
        (Join-Path $env:USERPROFILE 'Desktop')
    ) | Where-Object { $_ -and (Test-Path $_) } | Select-Object -Unique

    $found = @()
    foreach ($root in $roots) {
        foreach ($name in $names) {
            $found += Get-ChildItem -LiteralPath $root -Filter $name -File -ErrorAction SilentlyContinue
        }
    }

    return $found |
        Sort-Object LastWriteTime -Descending |
        Select-Object -Unique -Property FullName, LastWriteTime, Length
}

if ([string]::IsNullOrWhiteSpace($ZipPath)) {
    $candidates = @(Find-InstallerZip)
    if ($candidates.Count -eq 1) {
        $ZipPath = $candidates[0].FullName
    } elseif ($candidates.Count -gt 1) {
        Write-Host 'Found more than one installer zip. Using the newest:'
        $candidates | ForEach-Object { Write-Host ("  " + $_.FullName) }
        $ZipPath = $candidates[0].FullName
    }
}

if ([string]::IsNullOrWhiteSpace($ZipPath) -or -not (Test-Path -LiteralPath $ZipPath)) {
    Write-Host ''
    Write-Host 'Could not find the offline installer zip automatically.'
    Write-Host 'Paste the full path of posmaster-offline-installer.zip:'
    $ZipPath = Read-Host 'Zip path'
}

if ([string]::IsNullOrWhiteSpace($ZipPath) -or -not (Test-Path -LiteralPath $ZipPath)) {
    throw "Installer zip not found: $ZipPath"
}

$ZipPath = (Resolve-Path -LiteralPath $ZipPath).Path
$desktop = [Environment]::GetFolderPath('Desktop')
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$extractRoot = Join-Path $desktop 'POSMaster-Offline-Extract'
if (Test-Path -LiteralPath $extractRoot) {
    $extractRoot = Join-Path $desktop ("POSMaster-Offline-Extract-" + $stamp)
}

Write-Host ''
Write-Host 'POSMaster Offline Extractor' -ForegroundColor White
Write-Host ("Zip    : " + $ZipPath)
Write-Host ("Target : " + $extractRoot)
Write-Host ''
Write-Host 'Windows Extract All can skip files in this package. This extractor copies every file.'

Write-Step 'Extracting with .NET ZipFile'
New-Item -ItemType Directory -Force -Path $extractRoot | Out-Null
Add-Type -AssemblyName System.IO.Compression.FileSystem
[System.IO.Compression.ZipFile]::ExtractToDirectory($ZipPath, $extractRoot)

$installBat = Get-ChildItem -LiteralPath $extractRoot -Filter 'Install-Offline.bat' -Recurse -File -ErrorAction SilentlyContinue |
    Select-Object -First 1
if (-not $installBat) {
    throw "Extract finished, but Install-Offline.bat was not found in $extractRoot. The zip is incomplete. Download it again."
}

$setupDir = $installBat.Directory.FullName
$required = @(
    'artisan',
    'Install-Offline.bat',
    'scripts\install-offline.ps1',
    'vendor\autoload.php',
    'vendor\symfony\deprecation-contracts\function.php'
)
$missing = @()
foreach ($rel in $required) {
    if (-not (Test-Path -LiteralPath (Join-Path $setupDir $rel))) {
        $missing += $rel
    }
}

$manifestPath = Join-Path $setupDir 'package-manifest.json'
$fileCount = @(Get-ChildItem -LiteralPath $setupDir -Recurse -File -ErrorAction SilentlyContinue).Count
if (Test-Path -LiteralPath $manifestPath) {
    try {
        $manifest = Get-Content -LiteralPath $manifestPath -Raw | ConvertFrom-Json
        $expected = [int]$manifest.file_count
        if ($expected -gt 0 -and $fileCount -lt $expected) {
            $missing += "file count $fileCount is less than package-manifest $expected"
        } else {
            Write-Ok "File count $fileCount matches package manifest"
        }
    } catch {
        Write-Host "    WARN: package-manifest.json could not be read: $($_.Exception.Message)" -ForegroundColor Yellow
    }
}

if ($missing.Count -gt 0) {
    throw @"
Extracted folder is incomplete:
  $($missing -join "`n  ")
Download the zip again, then run Extract-Offline.bat. Do not use Windows Extract All.
"@
}

Write-Ok "Extracted to $setupDir"
Write-Ok "Files: $fileCount"
Write-Host ''
Write-Host 'Next:' -ForegroundColor Green
Write-Host "  1. Open $setupDir"
Write-Host '  2. Double-click Install-Offline.bat'
Write-Host '  3. After install, run Start-Offline.bat from the installed folder'
Write-Host '     %USERPROFILE%\POSMaster-Offline-<site>'
Write-Host '  4. Open the URL printed by Start-Offline.bat, also saved in LOCAL-URL.txt'
Write-Host ''
