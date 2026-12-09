# Snowglass on an Android / Google TV, from a Windows PC, over network ADB.
# - Downloads Google's Android platform-tools (adb) into this folder if missing (no admin rights).
# - Connects to the TV (plain network debugging on :5555, or Android 11+ wireless-debugging pairing).
# - Installs the TV Bro browser from its official GitHub releases (skips if already installed).
# - Opens Snowglass in TV Bro.
# Usage: run Snowglass-TV.cmd (setup) or Open-Snowglass-on-TV.cmd (just reopen, -OpenOnly).

param(
  [string]$TvIp = '',
  [string]$Url = 'https://outlandishdal.github.io/Snowglass/tv.html',
  [switch]$OpenOnly
)

# 'Continue', not 'Stop': in Windows PowerShell 5.1, adb's normal messages on stderr
# (e.g. "daemon not running; starting now") would otherwise end the script.
$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$Here    = Split-Path -Parent $MyInvocation.MyCommand.Path
$Tools   = Join-Path $Here 'platform-tools'
$Adb     = Join-Path $Tools 'adb.exe'
$IpFile  = Join-Path $Here 'tv-ip.txt'
$Pkg     = 'com.phlox.tvwebbrowser'   # TV Bro
try { Start-Transcript (Join-Path $Here 'last-run-log.txt') -Force | Out-Null } catch {}

function Say($msg, $color = 'Gray') { Write-Host $msg -ForegroundColor $color }
function Fail($msg) { Say ''; Say "PROBLEM: $msg" Red; Say ''; exit 1 }
function AdbRun { & $Adb @args 2>&1 | ForEach-Object { "$_" } | Out-String }

# ---------- 1. adb ----------
if (-not (Test-Path $Adb)) {
  Say 'Downloading Android platform-tools (adb) from Google...' Cyan
  $zip = Join-Path $env:TEMP 'platform-tools-windows.zip'
  try {
    Invoke-WebRequest 'https://dl.google.com/android/repository/platform-tools-latest-windows.zip' -OutFile $zip -UseBasicParsing -ErrorAction Stop
  } catch { Fail "Couldn't download adb: $($_.Exception.Message)" }
  Expand-Archive $zip -DestinationPath $Here -Force -ErrorAction Stop
  Remove-Item $zip -ErrorAction SilentlyContinue
  if (-not (Test-Path $Adb)) { Fail 'adb.exe was not found after unzipping.' }
}
& $Adb start-server 2>&1 | Out-Null

# ---------- 2. connect ----------
if (-not $TvIp -and (Test-Path $IpFile)) { $TvIp = (Get-Content $IpFile -Raw).Trim() }
if (-not $TvIp -or -not $OpenOnly) {
  $prompt = 'TV IP address (TV: Settings > Network & Internet > your Wi-Fi/Ethernet > IP address)'
  if ($TvIp) { $prompt += " [Enter = $TvIp]" }
  $typed = (Read-Host $prompt).Trim()
  if ($typed) { $TvIp = $typed }
}
if (-not $TvIp) { Fail 'No TV IP address given.' }
$TvIp = $TvIp -replace ':\d+$', ''
Set-Content $IpFile $TvIp

function Connected { (AdbRun devices) -match [regex]::Escape($TvIp) + ':\d+\s+device\b' }
function Serial { $m = [regex]::Match((AdbRun devices), [regex]::Escape($TvIp) + ':\d+(?=\s+device\b)'); $m.Value }

Say "Connecting to $TvIp ..." Cyan
if (-not (Connected)) {
  $out = AdbRun connect "${TvIp}:5555"
  Say $out.Trim()
  $told = $false
  for ($i = 0; $i -lt 40 -and -not (Connected); $i++) {
    if (-not $told -and ((AdbRun devices) -match 'unauthorized')) {
      Say '>>> Look at the TV: tick "Always allow from this computer", then OK.' Yellow; $told = $true
    }
    Start-Sleep 1
    if ($i % 5 -eq 4) { AdbRun connect "${TvIp}:5555" | Out-Null }
  }
}
if (-not (Connected)) {
  Say ''
  Say 'Plain network debugging did not answer. Trying Wireless debugging (pairing code) instead.' Yellow
  Say 'On the TV: Settings > System > Developer options > Wireless debugging > Pair device with pairing code.'
  $pairAddr = (Read-Host 'Type the IP:port shown under the pairing code (e.g. 192.168.1.50:37123)').Trim()
  $code     = (Read-Host 'Type the 6-digit pairing code').Trim()
  Say (AdbRun pair $pairAddr $code).Trim()
  $port = (Read-Host 'Now type the port from the main Wireless debugging screen ("IP address & Port", the number after the colon)').Trim()
  Say (AdbRun connect "${TvIp}:$port").Trim()
  for ($i = 0; $i -lt 15 -and -not (Connected); $i++) { Start-Sleep 1 }
}
if (-not (Connected)) {
  Fail "Couldn't connect to the TV. Check: PC and TV on the same network, Developer options > USB debugging (and Network/Wireless debugging) ON, and accept the prompt on the TV."
}
$S = Serial
Say "Connected ($S)." Green

# ---------- 3. TV Bro ----------
# The package name differs between TV Bro builds, so look it up on the TV.
function FindTvBro {
  $list = AdbRun -s $S shell pm list packages
  $m = [regex]::Matches($list, 'package:(\S*(tvbro|tvwebbrowser|phlox)\S*)', 'IgnoreCase')
  if (-not $m.Count) { return $null }
  # Prefer the build that uses the box's own Chrome WebView over the bundled Gecko engine.
  $names = @($m | ForEach-Object { $_.Groups[1].Value.Trim() })
  $plain = $names | Where-Object { $_ -notmatch '\.gecko$' } | Select-Object -First 1
  if ($plain) { return $plain } else { return $names[0] }
}
$found = FindTvBro
if ($found) { $Pkg = $found }
$installed = [bool]$found
# Gecko build installed only: on some boxes (e.g. TELUS TV) Gecko draws a blank page,
# so in setup mode also install the WebView build if the release has one.
$wantPlain = $installed -and ($found -match 'gecko') -and -not $OpenOnly
if ((-not $installed -or $wantPlain) -and -not $OpenOnly) {
  Say 'Finding the latest TV Bro release on GitHub (github.com/truefedex/tv-bro)...' Cyan
  try {
    $rels = @(Invoke-RestMethod 'https://api.github.com/repos/truefedex/tv-bro/releases?per_page=30' -Headers @{ 'User-Agent' = 'snowglass-tv-setup' } -ErrorAction Stop)
  } catch { Fail "Couldn't reach GitHub releases: $($_.Exception.Message)" }
  $rels = @($rels | Where-Object { -not $_.draft -and -not $_.prerelease })
  # 'Plain' = uses the box's own Chrome WebView: named geckoExcluded, or no gecko at all.
  function IsPlain($n) { ($n -match 'geckoExcluded') -or ($n -notmatch 'gecko') }
  $rel = $rels[0]
  $apks = @($rel.assets | Where-Object { $_.name -like '*.apk' })
  if ($wantPlain -or -not $installed) {
    # Newest release that has a WebView build (newest TV Bro releases may ship Gecko only).
    $withPlain = $rels | Where-Object { @($_.assets | Where-Object { $_.name -like '*.apk' -and (IsPlain $_.name) }).Count } | Select-Object -First 1
    if ($withPlain) {
      $rel = $withPlain
      $apks = @($rel.assets | Where-Object { $_.name -like '*.apk' -and (IsPlain $_.name) })
    } elseif ($wantPlain) { $apks = @(); Say 'No WebView build found in TV Bro releases; keeping the Gecko one.' Yellow }
  }
  if (-not $apks -and -not $wantPlain) { Fail "Release $($rel.tag_name) has no .apk file. Download TV Bro by hand from https://github.com/truefedex/tv-bro/releases" }
  if ($apks.Count) {
  $abi = (& $Adb -s $S shell getprop ro.product.cpu.abi 2>&1 | Out-String).Trim()
  # Prefer: matches TV CPU type, then the 'generic' (no Google services) build, then universal.
  $pick = $apks | Sort-Object @{ Expression = {
      $n = $_.name.ToLower(); $score = 0
      if ($abi -and $n.Contains(($abi -split '-')[0].ToLower())) { $score -= 4 }
      elseif ($n -match 'arm64|armeabi|x86') { $score += 4 }
      if ($n -match 'generic') { $score -= 2 }
      if ($n -match 'google|play') { $score += 1 }
      if ($n -match 'debug') { $score += 8 }
      if ($n -match 'geckoIncluded') { $score += 3 }
      $score } } | Select-Object -First 1
  Say "Release $($rel.tag_name), file $($pick.name) (TV CPU: $abi)"
  $apk = Join-Path $env:TEMP $pick.name
  try { Invoke-WebRequest $pick.browser_download_url -OutFile $apk -UseBasicParsing -ErrorAction Stop } catch { Fail "Couldn't download TV Bro: $($_.Exception.Message)" }
  Say 'Installing TV Bro on the TV (can take a minute)...' Cyan
  $before = AdbRun -s $S shell pm list packages
  $res = AdbRun -s $S install -r $apk
  Say $res.Trim()
  if ($res -match 'DOWNGRADE|UPDATE_INCOMPATIBLE' -and $found) {
    Say "Removing the old $found first, then installing again..." Yellow
    AdbRun -s $S uninstall $found | Out-Null
    $res = AdbRun -s $S install $apk
    Say $res.Trim()
  }
  if ($res -notmatch 'Success') { Fail 'Install did not report Success (see message above).' }
  Remove-Item $apk -ErrorAction SilentlyContinue
  $found = FindTvBro
  if (-not $found) {
    # Unknown name: take the package that appeared with this install.
    $after = (AdbRun -s $S shell pm list packages) -split "`r?`n" | ForEach-Object { $_.Trim() } | Where-Object { $_ -like 'package:*' }
    $new = $after | Where-Object { $before -notmatch [regex]::Escape($_) + '(\r|\n|$)' } | Select-Object -First 1
    if ($new) { $found = $new.Substring(8) }
  }
  if ($found) { $Pkg = $found }
  if ($Pkg -notmatch '\.gecko$') {
    $geckoPkg = [regex]::Match((AdbRun -s $S shell pm list packages), 'package:(\S+\.gecko)\b').Groups[1].Value
    if ($geckoPkg) { Say "Removing the Gecko build ($geckoPkg), which can't draw on this box..."; AdbRun -s $S uninstall $geckoPkg | Out-Null }
  }
  }
} elseif ($installed) {
  Say 'TV Bro is already installed.' Green
} else {
  Fail 'TV Bro is not installed yet: run Snowglass-TV.cmd first.'
}

# ---------- 4. open Snowglass ----------
Say "Opening $Url in TV Bro..." Cyan
& $Adb -s $S shell input keyevent KEYCODE_WAKEUP 2>&1 | Out-Null
Say "(TV Bro package: $Pkg)"
# Find TV Bro's own start screen and hand it the address.
$comp = ''
foreach ($cat in 'android.intent.category.LEANBACK_LAUNCHER', 'android.intent.category.LAUNCHER') {
  $r = (AdbRun -s $S shell cmd package resolve-activity --brief -c $cat $Pkg).Trim() -split "`r?`n" | Select-Object -Last 1
  if ($r -match '^\S+/\S+$') { $comp = $r.Trim(); break }
}
if (-not $comp) { $comp = "$Pkg/com.phlox.tvwebbrowser.activity.main.MainActivity" }
$ok = $false
if ($comp) {
  $out = AdbRun -s $S shell am start -a android.intent.action.VIEW -d $Url -n $comp
  $ok = $out -notmatch 'Error'
}
if (-not $ok) {
  $out = AdbRun -s $S shell am start -a android.intent.action.VIEW -d $Url -p $Pkg
  $ok = $out -notmatch 'Error'
}
if (-not $ok) {
  AdbRun -s $S shell monkey -p $Pkg 1 | Out-Null
  Say 'TV Bro is open, but it would not take the address from here. Type it in TV Bro once and set it as the home page (below).' Yellow
}
Say ''
Say 'Done. On the TV press OK once on the remote and Snowglass goes full screen.' Green
Say 'Make it the start page (one time, on the TV): TV Bro menu > Settings > Home page > Custom, and enter:' Yellow
Say "  $Url" White
Say ''
if (-not $OpenOnly) { Read-Host 'Press Enter to close' }
