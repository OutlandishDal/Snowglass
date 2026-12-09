# Removes the Snowglass TV app from the box (it stops opening by itself).
$ErrorActionPreference = 'Continue'
$Here = Split-Path -Parent $MyInvocation.MyCommand.Path
$Adb  = Join-Path $Here 'platform-tools\adb.exe'
$Ip = (Get-Content (Join-Path $Here 'tv-ip.txt') -Raw).Trim()
& $Adb connect "${Ip}:5555" 2>&1 | ForEach-Object { "$_" }
& $Adb -s "${Ip}:5555" uninstall ca.snowglass.tv 2>&1 | ForEach-Object { "$_" }
Read-Host 'Press Enter to close'
