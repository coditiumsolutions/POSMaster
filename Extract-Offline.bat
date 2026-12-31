@echo off
setlocal EnableExtensions
title POSMaster Offline Extractor

REM Windows Extract All often drops files from the large offline zip.
REM This bat uses .NET ZipFile so every file is copied.

set "STARTDIR=%~dp0"
pushd "%STARTDIR%" 2>nul

set "PS1=%STARTDIR%scripts\extract-offline.ps1"
if not exist "%PS1%" (
  echo ERROR: scripts\extract-offline.ps1 was not found.
  echo Copy the full unzip helper folder, or download Extract-Offline again.
  pause
  exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%PS1%" %*
set EXITCODE=%ERRORLEVEL%
if not "%EXITCODE%"=="0" (
  echo.
  echo Extract failed. Code %EXITCODE%
  pause
  popd
  exit /b %EXITCODE%
)

echo.
pause
popd
exit /b 0
