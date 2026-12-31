@echo off
setlocal EnableExtensions
title POSMaster Offline Installer

REM pushd maps UNC paths (\\server\share\...) to a temporary drive letter.
REM CMD cannot use UNC as the current directory (cd /d fails on network shares).
set "STARTDIR=%~dp0"
pushd "%STARTDIR%" 2>nul
if errorlevel 1 (
  echo.
  echo ERROR: Could not open installer folder:
  echo   %STARTDIR%
  echo.
  echo If this is a network path, copy POSMaster-Offline-Setup to the local
  echo Desktop first, then run Install-Offline.bat from that local folder.
  echo.
  pause
  exit /b 1
)

echo.
echo  POSMaster Offline Installer
echo  ---------------------------
echo  Copies the app to %%USERPROFILE%%\POSMaster-Offline-^<site^>
echo  restores the shop database if offline-data.sql is included,
echo  starts XAMPP MySQL, and optionally launches the local server.
echo  After this install, the PC can run without internet.
echo.
echo  If this folder is missing files, unzip again with Extract-Offline.bat.
echo  Do not use Windows Extract All for the large installer zip.
echo.
echo  Running from:
echo    %CD%
echo.

where powershell >nul 2>&1
if errorlevel 1 (
  echo ERROR: PowerShell is required.
  popd
  pause
  exit /b 1
)

set "PS1=%CD%\scripts\install-offline.ps1"

if not exist "%CD%\artisan" (
  echo ERROR: artisan is missing. This unzipped folder is incomplete.
  echo Run Extract-Offline.bat on the installer zip, then try again.
  pause
  popd
  exit /b 1
)
if not exist "%CD%\vendor\autoload.php" (
  echo ERROR: vendor is missing. This unzipped folder is incomplete.
  echo Run Extract-Offline.bat on the installer zip, then try again.
  pause
  popd
  exit /b 1
)

if not exist "%PS1%" (
  echo Looking for scripts\install-offline.ps1 ...
  if exist "D:\PHP\POSMaster\scripts\install-offline.ps1" set "PS1=D:\PHP\POSMaster\scripts\install-offline.ps1"
)
if not exist "%PS1%" (
  if exist "C:\xampp\htdocs\POSMaster\scripts\install-offline.ps1" set "PS1=C:\xampp\htdocs\POSMaster\scripts\install-offline.ps1"
)
if not exist "%PS1%" (
  if exist "%USERPROFILE%\POSMaster\scripts\install-offline.ps1" set "PS1=%USERPROFILE%\POSMaster\scripts\install-offline.ps1"
)
if not exist "%PS1%" (
  if exist "%USERPROFILE%\Desktop\POSMaster\scripts\install-offline.ps1" set "PS1=%USERPROFILE%\Desktop\POSMaster\scripts\install-offline.ps1"
)

if not exist "%PS1%" (
  echo.
  echo Could not find scripts\install-offline.ps1.
  echo.
  echo Prefer: copy the unzipped POSMaster-Offline-Setup folder to this PC
  echo Desktop, then run Install-Offline.bat from that local folder.
  echo.
  echo Or type the full project folder path below
  echo ^(folder that contains artisan and scripts\^):
  echo.
  set /p "PROJECTDIR=POSMaster project folder: "
  if "%PROJECTDIR%"=="" (
    echo No path entered.
    popd
    pause
    exit /b 1
  )
  set "PS1=%PROJECTDIR%\scripts\install-offline.ps1"
)

if not exist "%PS1%" (
  echo.
  echo ERROR: Still not found:
  echo   %PS1%
  echo.
  pause
  popd
  exit /b 1
)

echo Using installer:
echo   %PS1%
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%PS1%" -SourceDir "%CD%" %*
set EXITCODE=%ERRORLEVEL%
popd
if not "%EXITCODE%"=="0" (
  echo.
  echo Installer finished with errors. Code %EXITCODE%
  pause
)
exit /b %EXITCODE%
