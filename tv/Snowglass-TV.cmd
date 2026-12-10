@echo off
rem One-click: put Snowglass on the TV (gets adb, connects, installs the Snowglass app). No admin rights needed.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0Snowglass-TV.ps1"
if errorlevel 1 pause
