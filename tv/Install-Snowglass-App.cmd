@echo off
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0Install-Snowglass-App.ps1"
if errorlevel 1 pause
