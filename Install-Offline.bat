@echo off
setlocal EnableExtensions
title POSMaster Offline Installer
cd /d "%~dp0"

echo.
echo  POSMaster Offline Installer
echo  ---------------------------
echo  Copies the app to %%USERPROFILE%%\POSMaster-Offline
echo  configures Online + Offline database settings, starts XAMPP MySQL,
echo  and optionally launches the local server.
echo.

where powershell >nul 2>&1
if errorlevel 1 (
  echo ERROR: PowerShell is required.
  pause
  exit /b 1
)

set "PS1=%~dp0scripts\install-offline.ps1"

REM If this .bat was copied alone (e.g. to Desktop), find the real project.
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
  echo Could not find scripts\install-offline.ps1 next to this bat file.
  echo.
  echo On the CLIENT PC you must unzip the FULL package first
  echo ^(POSMaster-Offline-Setup.zip^), then run Install-Offline.bat
  echo from INSIDE that unzipped folder.
  echo.
  echo Do NOT copy only Install-Offline.bat.
  echo.
  echo If you already unzipped the full project, type that folder path below
  echo ^(the folder that contains artisan and scripts\^):
  echo.
  set /p "PROJECTDIR=POSMaster project folder: "
  if "%PROJECTDIR%"=="" (
    echo No path entered.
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
  echo Correct way:
  echo   1. On your main PC run Build-Offline-Package.bat
  echo   2. Copy POSMaster-Offline-Setup.zip to the client
  echo   3. Unzip it
  echo   4. Open the unzipped folder and run Install-Offline.bat
  echo.
  pause
  exit /b 1
)

echo Using installer:
echo   %PS1%
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%PS1%" %*
set EXITCODE=%ERRORLEVEL%
if not "%EXITCODE%"=="0" (
  echo.
  echo Installer finished with errors. Code %EXITCODE%
  pause
)
exit /b %EXITCODE%
