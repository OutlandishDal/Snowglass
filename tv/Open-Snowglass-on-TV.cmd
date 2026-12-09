@echo off
rem Reopen Snowglass on the TV (after setup has been run once).
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0Snowglass-TV.ps1" -OpenOnly
if errorlevel 1 pause
