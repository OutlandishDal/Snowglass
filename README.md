# Snowglass

A snow globe snow report for BC and Alberta ski hills: resort snow reports, forecasts, lift status and webcams, with Open-Meteo weather as a fallback.

- **TV view (BigCams), also the home page:** https://tv.snowglasstv.com/ (same as /tv.html; `index.html` is a copy of `tv.html`)
- **All-hills dashboard:** https://tv.snowglasstv.com/Snowglass.html

A GitHub Action (`.github/workflows/site.yml`) runs every 15 minutes, fetches the resort pages and weather with `scripts/update.py`, writes `resort-data.js` and `weather-data.js`, and republishes the site.

## TV view options

Add these to the `tv.html` address, for example `tv.html?hills=bigwhite,whistler&hillsec=45`.

| Option | Meaning | Default |
|---|---|---|
| `hills` | Hills in the tour, comma separated | `bigwhite,whistler,sunpeaks` |
| `hill` | Hill to start on | first in `hills` |
| `view` | `cam` (snow globe webcams) or `scene` | `cam` |
| `hillsec` | Seconds per hill | 30 |
| `camsec` | Seconds per webcam | 5 |
| `tour=0` | Stay on one hill | tour on |
| `flightsec` | Seconds between mountain flights (3D videos in `img/flights`), once *Mountain flights* is turned on in the menu | 300 |
| `setup` | `1` always shows the first-visit questions, `0` never does | shown once |
| `demo=1` | Used by the free demo page (snowglasstv.com/demo.php): takes the rental's name, logo, mountain and layout from that page and remembers nothing | off |
| `tb` | Pixels to leave at the bottom (for a taskbar) | 0 on the web |

Keys: Left/Right change hill, Up/Down change webcam, Enter or Space pauses the tour. The first click or key press goes full screen.

In BigCams and Retro TV, the two small buttons at the top left of the webcam show the hill's map and play its 3D flight right away. Each appears only on hills that have one.

**First visit:** the web version (no `?c=` owner, not the TV app) asks for the home mountain, then offers a shortcut for the desktop or home screen. Only hills with webcams are ticked to start with. Change this under Options > Hills to cycle, and get the shortcut later from Options > Save a shortcut.

## Putting it on a TV

### Snowglass TV app: no PC needed (Fire TV with Fire OS, Android TV, Google TV)

1. Install the free **Downloader** app (by AFTVnews) from the TV's app store.
2. Allow it to install apps. On Android or Google TV: Settings > Apps > Security & restrictions > Unknown sources > Downloader. On Fire TV: Settings > My Fire TV > Developer options > Install unknown apps > Downloader. If Developer options is hidden, open Settings > My Fire TV > About and click the device name 7 times.
3. In Downloader, type `snowglasstv.com/tv` and choose Install.
4. Open Snowglass. The first time, it asks to *open when the TV turns on*. Choose Allow and switch Snowglass on. Some TVs (most Google TV and Fire TV) hide that setting. On those, Snowglass opens from its tile, or the PC installer below can switch it on.
5. Hold OK for 3 seconds, then choose *Owner: manage this TV* to get the code to add the TV at snowglasstv.com.

While Snowglass is on screen, the TV's screensaver stays off on every TV. Fire TV sticks running Vega OS (Fire TV Stick 4K Select, Fire TV Stick 4K 3rd gen, Fire TV Stick HD 2nd gen) can't install apps from outside the Amazon Appstore.

### Other ways

- **Smart TV browser** (LG, Samsung, Android/Google TV): open the browser, go to the `tv.html` address and bookmark it.
- **Fire TV Stick:** install the *Silk Browser* or a kiosk app (for example *Fully Kiosk Browser*), set the `tv.html` address as its start page.
- **Google TV / Android TV as the default on power-on:** a kiosk browser such as *Fully Kiosk Browser* can be set to start on boot with the `tv.html` address.
- **Hisense / Google TV with no Google account (no Play Store), from a Windows PC:** see `tv/`.
  1. On the TV: Settings > System > About > click *Android TV OS build* 7 times. Then Settings > System > Developer options: turn on *USB debugging* (and *Network debugging* or *Wireless debugging* if listed).
  2. Find the TV's IP: Settings > Network & Internet > your network > IP address.
  3. On the PC double-click `tv/Snowglass-TV.cmd`, type the IP, accept *Always allow* on the TV. It fetches adb, installs the TV Bro browser from its GitHub releases and opens Snowglass. Press OK on the remote for full screen.
  4. Once, in TV Bro: Settings > Home page > Custom, enter the `tv.html` address, so opening TV Bro starts on Snowglass.
  5. Later, `tv/Open-Snowglass-on-TV.cmd` reopens it from the PC in one click.
  Limit: Google TV comes back from standby to its home screen, and a normal app can't change that without root or replacing the launcher. So it's one press (TV Bro tile, pin it first in the Apps row) or one click from the PC.
- **Chromecast from a computer:** open the `tv.html` address in Chrome, then Cast tab.
- **A small PC or laptop connected to the TV:** start Chrome or Edge in kiosk mode at login, for example a shortcut in the Startup folder:
  `msedge --kiosk https://tv.snowglasstv.com/tv.html --edge-kiosk-type=fullscreen`

## Windows live wallpaper

Snowglass-wallpaper.html also works in Lively Wallpaper: add it as a web page wallpaper using the `tv.html` address (with `&tb=48` to leave room for the taskbar).

## Managing the rental TV from anywhere

The Snowglass TV app (`tv/SnowglassTV.apk`, source in `tv/app`) checks this repo every 10 minutes. Nothing on the TV is reachable from the internet; it only reads from GitHub.

**Change settings:** edit [`tv-config.json`](tv-config.json) on github.com (pencil icon, then *Commit changes*). The TV picks it up within about 15 minutes.

| Setting | Values | What it does |
|---|---|---|
| `mode` | `"wake"`, `"boot"`, `"off"` | Show Snowglass every time the TV turns on / only after a power cut or restart / never by itself |
| `enabled` | `true` / `false` | `false` is the off switch: Snowglass closes and never shows itself until set back to `true` |
| `url` | a web address | The page the TV shows. `?c=bwsc` adds the BigWhiteSkiCondo branding; `&lite=1` forces the light version |
| `reload` | any number | Change the number to make the TV reload the page once |

Keep the quotes and commas as they are. On the TV, holding OK for 3 seconds opens the same choices for `mode`.

**Version:** the bottom line of the Options menu shows when the page last changed (written by `site.yml` from the last commit), the TV app version and how often the page had to restart (app 2.9+).

**App updates:** a new `tv/SnowglassTV.apk` plus a higher `version` in `tv/latest.json` makes the TV update itself the next time Snowglass is not on screen (signed with the same key; Android 12 self-update, no on-screen prompt). If Android ever refuses a silent update, run `tv/Install-Snowglass-App.cmd` from a PC on the rental's network.
