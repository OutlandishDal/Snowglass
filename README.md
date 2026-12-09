# Snowglass

A snow globe snow report for BC and Alberta ski hills: resort snow reports, forecasts, lift status and webcams, with Open-Meteo weather as a fallback.

- **Dashboard:** https://outlandishdal.github.io/Snowglass/
- **TV / wallpaper view:** https://outlandishdal.github.io/Snowglass/tv.html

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
| `tb` | Pixels to leave at the bottom (for a taskbar) | 0 on the web |

Keys: Left/Right change hill, Up/Down change webcam, Enter or Space pauses the tour. The first click or key press goes full screen.

## Putting it on a TV

- **Smart TV browser** (LG, Samsung, Android/Google TV): open the browser, go to the `tv.html` address and bookmark it.
- **Fire TV Stick:** install the *Silk Browser* or a kiosk app (for example *Fully Kiosk Browser*), set the `tv.html` address as its start page.
- **Google TV / Android TV as the default on power-on:** a kiosk browser such as *Fully Kiosk Browser* can be set to start on boot with the `tv.html` address.
- **Chromecast from a computer:** open the `tv.html` address in Chrome, then Cast tab.
- **A small PC or laptop connected to the TV:** start Chrome or Edge in kiosk mode at login, for example a shortcut in the Startup folder:
  `msedge --kiosk https://outlandishdal.github.io/Snowglass/tv.html --edge-kiosk-type=fullscreen`

## Windows live wallpaper

Snowglass-wallpaper.html also works in Lively Wallpaper: add it as a web page wallpaper using the `tv.html` address (with `&tb=48` to leave room for the taskbar).
