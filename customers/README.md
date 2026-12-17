# Owner branding

Owners now manage their branding themselves at **https://snowglasstv.com** (see `server/README.md`).
The TV page reads it from there first; the folders below are the fallback when snowglasstv.com can't be reached.

Each owner gets a folder here named with a short id (letters, digits, dashes), for example `bwsc`.

```
customers/<id>/config.js   settings (copy bwsc/config.js and edit)
customers/<id>/logo.png    light logo on a transparent background (about 900 x 120 px)
```

The owner's TV opens `https://tv.snowglasstv.com/tv.html?c=<id>`.

Settings in `config.js`: `name`, `logo`, `link` (opened by the logo), `linkLabel`, `hill` (start hill),
`hills` (hills the arrows step through), `tour` (change hill on its own), `camsOnly` (true = the hills rotation only uses mountains with live webcams: Big White, Whistler, Sun Peaks, SilverStar, Revelstoke, Mt Seymour; if none of `hills` has cams, every cam hill is used), `qr` (optional QR code image of the link, shown on TVs; make one with any QR generator) and `qrLabel`.

`remote`: true/false (default true): Options → Phone remote shows a QR code; guests scan it to switch mountains, scene/webcams, webcams, the trail map and the tour from their phone (remote.html, relayed through the free public ntfy.sh service on a random code kept on that screen).

`look`: how the webcam is shown, `'globe'` (snow globe, the default) or `'frame'` (picture frame, calmer). A TV link can
override it with `&look=globe` or `&look=frame`.

`welcome`: the welcome screen is currently off for everyone (straight to the main screen); it only shows with `?welcome=1`.
Keys kept for later: `welcome` (text, `false` = off) and `welcomeSeconds`.

`hillLogos`: optional pictures shown in place of a hill's name, e.g. `{ bigwhite: 'bigwhite-logo.png' }` (files in the
owner's folder). Hills without one show their name and province, e.g. "Big White BC".

`adEvery`: on TVs the owner block (logo + QR code) takes the forecast spot once every this many beats instead of
staying on screen (default 3; `0` keeps it always on screen). `camEvery`: seconds per webcam (default 8).

`maps`: full-screen maps per hill, e.g. `{ bigwhite: 'bigwhite-map.jpg' }`, or a list that takes turns (the next one each time a map shows): `{ bigwhite: ['bigwhite-map.jpg', { file: 'bigwhite-village-map.jpg', label: 'Village map' }] }` (`label` is the heading, default 'Trail map'), shown for `mapSeconds` (default 20) every
`mapEvery` seconds (default 180), with the owner's logo in the corner (`mapLogos: 'both'` adds the Snowglass logo).

`swapEvery`: one beat, in seconds, for the panels that take turns (default 18). On each beat the conditions tiles and the
events card swap, and so do the forecast cards and the 7-day snowfall chart; a rider along the bottom (snowboarder, skier, yeti, liftie, snow shower, cross-country skier, sled) is the countdown.

Resort news (Big White from the resort's calendar, Whistler from Tourism Whistler's calendar): `events` (true/false: the resort's events card
takes the place of the conditions tiles and the two swap back and forth), `eventDays` (only events starting within this many days, default 21), `eventCount` (events shown at a time, 2 or 4,
default 2), `eventScroll` (true: the card scrolls slowly through all upcoming events instead) and `alerts` (true/false, copy the resort's coloured alert bar, e.g. lift
closures, across the top of the screen). Both default to on.
Events source per hill: `eventSources` ({hillId: source}) overrides the default for that hill. A source is a URL of an
iCal (.ics) feed or a JSON list (Tourism Whistler's format, or `[{title, start, end, url, img, body}]`), `'resort'` for the
resort calendar the data job saves, or `false` for no events on that hill. Defaults: `bigwhite: 'resort'`,
`whistler: 'https://www.whistler.com/json/events/listing/'`. The page reads the URL directly when the site allows it; the data
job (`scripts/update.py`) also saves a copy of every URL listed here, used when the page can't reach it.
Alert sources are set in `scripts/update.py` (`alert` entry of that resort).

This repository is public: put no email addresses, phone numbers or other personal details here.
Keep the list of which owner has which id somewhere private.

`layout`: `'retro'` (BigCams with the webcam inside an old wooden TV), `'classic'` (scene, globe or frame, condition tiles) or `'live'` (default, BigCams: big webcam on the left; new-snow ring + lifts, events and the booking card stacked on the right). The screen's options menu can switch it (remembered on that screen), and `?layout=live` on the link overrides both.

`camsLabelled`: `{hillId: true|false}`. In the live webcam layout, a hill whose webcam pictures already show the cam's name (Big White) gets only the picture time on the bar under the webcam; other hills (Sun Peaks, Whistler, ...) also get the cam name on the left. Set this only to override the built-in setting.
