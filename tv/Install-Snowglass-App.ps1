param([switch]$NoAsk)
# Installs the Snowglass TV app (SnowglassTV.apk in this folder) on the TV box over network ADB,
# lets it bring itself to the front (so it opens when the box starts or wakes), and opens it.
# Run Snowglass-TV.cmd once first (it downloads adb and pairs with the TV).
$ErrorActionPreference = 'Continue'
$Here = Split-Path -Parent $MyInvocation.MyCommand.Path
$Adb  = Join-Path $Here 'platform-tools\adb.exe'
$Apk  = Join-Path $Here 'SnowglassTV.apk'
$Pkg  = 'ca.snowglass.tv'
function Say($m, $c = 'Gray') { Write-Host $m -ForegroundColor $c }
function A { & $Adb @args 2>&1 | ForEach-Object { "$_" } | Out-String }
function Fail($m) { Say ''; Say "PROBLEM: $m" Red; Say ''; exit 1 }
try { Start-Transcript (Join-Path $Here 'last-app-install-log.txt') -Force | Out-Null } catch {}

if (-not (Test-Path $Adb)) { Fail 'adb not found. Run Snowglass-TV.cmd once first.' }
# Get the newest built app from the Snowglass GitHub repo (falls back to the copy in this folder).
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$ProgressPreference = 'SilentlyContinue'
$tmp = "$Apk.new"
foreach ($br in 'main', 'claude/project-thread-gug2at') {
  try {
    Invoke-WebRequest "https://raw.githubusercontent.com/OutlandishDal/Snowglass/$br/tv/SnowglassTV.apk?t=$([DateTime]::UtcNow.Ticks)" -OutFile $tmp -UseBasicParsing -ErrorAction Stop
    Move-Item $tmp $Apk -Force; Say "Downloaded the latest SnowglassTV.apk."; break
  } catch { Remove-Item $tmp -ErrorAction SilentlyContinue }
}
if (-not (Test-Path $Apk)) { Fail 'SnowglassTV.apk is missing and could not be downloaded.' }
$IpFile = Join-Path $Here 'tv-ip.txt'
$Ip = if (Test-Path $IpFile) { (Get-Content $IpFile -Raw).Trim() } else { '' }
. (Join-Path $Here 'PickTv.ps1')
if (-not $NoAsk) { $Ip = Pick-Tv $Here $Ip }
if ($Ip) { Set-Content $IpFile $Ip }
if (-not $Ip) { Fail 'No TV IP address.' }
$S = "${Ip}:5555"

Say "Connecting to $Ip ..." Cyan
A start-server | Out-Null
Say (A connect $S).Trim()
for ($i = 0; $i -lt 20 -and ((A devices) -notmatch [regex]::Escape($S) + '\s+device\b'); $i++) { Start-Sleep 1 }
if ((A devices) -notmatch [regex]::Escape($S) + '\s+device\b') { Fail "Couldn't connect to the TV. Is it on, and is network debugging still on?" }

function AppVer { $d = (A -s $S shell dumpsys package $Pkg) -join "`n"; $n = [regex]::Match($d, 'versionName=(\S+)').Groups[1].Value; $c = [regex]::Match($d, 'versionCode=(\d+)').Groups[1].Value; if ($n) { "$n (build $c)" } else { '' } }
$OldVer = AppVer
if ($OldVer) { Say "Version on the TV now: $OldVer" } else { Say 'Snowglass is not on this TV yet.' }
Say 'Installing the Snowglass app...' Cyan
$r = A -s $S install -r $Apk
Say $r.Trim()
if ($r -notmatch 'Success') { Fail 'Install did not report Success (see above).' }
$NewVer = AppVer
if ($OldVer -and $OldVer -eq $NewVer) { Say "Version: $NewVer (already the newest)" Green } elseif ($OldVer) { Say "Updated: $OldVer  ->  $NewVer" Green } else { Say "Installed version: $NewVer" Green }

Say 'Letting it open itself when the box starts or wakes...' Cyan
A -s $S shell appops set $Pkg SYSTEM_ALERT_WINDOW allow | Out-Null
A -s $S shell appops set $Pkg REQUEST_INSTALL_PACKAGES allow | Out-Null  # lets it update itself from GitHub
A -s $S shell pm grant $Pkg android.permission.WRITE_SECURE_SETTINGS | Out-Null  # pauses the screensaver only while Snowglass is on screen
A -s $S shell dumpsys deviceidle whitelist "+$Pkg" | Out-Null
$ops = A -s $S shell appops get $Pkg SYSTEM_ALERT_WINDOW
Say ("  " + $ops.Trim())

# The Snowglass app replaces the TV Bro browser from the first setup. TV Bro left installed can pop up
# "Can not link to WebView component" over Snowglass after the TV updates its WebView, so remove it.
foreach ($old in @(A -s $S shell pm list packages | Select-String 'tvwebbrowser' | ForEach-Object { ($_ -replace '^package:', '').Trim() })) {
  Say "Removing the old TV Bro browser ($old)..." Cyan
  Say (A -s $S uninstall $old).Trim()
}

Say 'Opening Snowglass...' Cyan
Say (A -s $S shell am start -n "$Pkg/.MainActivity").Trim()
Say ''
Say 'Done. Snowglass now opens when the box starts up or wakes from standby.' Green
Say 'To watch TV, press Home. Owner settings on the TV: hold OK on the remote for 3 seconds while Snowglass is showing.' Yellow
Say ''
Read-Host 'Press Enter to close'
