@echo off
rem One-click: put Snowglass on the TV (installs adb + TV Bro if needed). No admin rights needed.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0Snowglass-TV.ps1"
if errorlevel 1 pause
