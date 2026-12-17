@echo off
setlocal EnableExtensions
title Build POSMaster Offline Package

echo.
echo  Builds POSMaster-Offline-Setup.zip on your Desktop
echo  Copy that ZIP to the client PC, unzip, then run Install-Offline.bat
echo.

set "PS1=%~dp0scripts\build-offline-package.ps1"

if not exist "%PS1%" (
  if exist "D:\PHP\POSMaster\scripts\build-offline-package.ps1" set "PS1=D:\PHP\POSMaster\scripts\build-offline-package.ps1"
)
if not exist "%PS1%" (
  if exist "C:\xampp\htdocs\POSMaster\scripts\build-offline-package.ps1" set "PS1=C:\xampp\htdocs\POSMaster\scripts\build-offline-package.ps1"
)

if not exist "%PS1%" (
  echo.
  echo ERROR: scripts\build-offline-package.ps1 not found.
  echo.
  echo Run this bat from the full POSMaster project folder, for example:
  echo   D:\PHP\POSMaster\Build-Offline-Package.bat
  echo.
  echo Do not run it from a shared folder that only has this .bat file.
  echo.
  pause
  exit /b 1
)

echo Using:
echo   %PS1%
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%PS1%"
set EXITCODE=%ERRORLEVEL%
echo.
if not "%EXITCODE%"=="0" (
  echo Build failed. Code %EXITCODE%
) else (
  echo Done. Check your Desktop for POSMaster-Offline-Setup.zip
)
pause
exit /b %EXITCODE%
