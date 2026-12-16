# Snowglass owner site (snowglasstv.com)

Where rental owners sign in to manage the Snowglass snow report on their TVs: logo, booking link
(with an automatic QR code), hills, and each TV's auto-start mode, kill switch and reload.

Plain PHP 8 + SQLite, made for IONOS shared web hosting (no build step, no Composer).

| Path | What |
|---|---|
| `index.php` | owner dashboard (TVs, branding, hills) |
| `admin.php` | admin: rentals, sign-ins and invite links, TVs not yet added |
| `setup.php` | first run only: makes the admin account (closed once any account exists) |
| `login.php`, `invite.php`, `account.php` | sign-in, invite/reset link, change password |
| `api/tv.php` | the TV app checks in here every 10 minutes |
| `tv/` | snowglasstv.com/tv: short link for the Downloader app, redirects to the latest APK |
| `api/customer.php?c=<id>` | an owner's branding for `tv.html?c=<id>` (script, or `&f=json`) |
| `inc/` | shared code; `inc/config.php` (host only) overrides settings, see `config.sample.php` |
| `data/` | the SQLite database (host only, blocked from the web) |
| `files/<id>/` | uploaded logos and QR codes (public) |

Owner emails, passwords and uploads live only on the host, never in this repository.

## How a TV gets its settings

1. The TV app (1.7+) makes a random id and a 6-letter pairing code, and checks in at
   `api/tv.php?id=…&code=…&v=…` every 10 minutes.
2. Until an owner adds it, the site answers `{"paired":false}` and the TV follows `tv-config.json` in this repo.
3. The owner holds OK on the remote for 3 s, chooses *Manage from a phone or PC*, and types the code under
   *Add TV* at snowglasstv.com. From then on the site sends the TV its mode, on/off, page address and reload counter.
   If the site is down, the TV keeps its last settings.

## Guests, resets and the booking calendar

- On the TV, anyone can hold OK for 3 s: *Pause Snowglass until checkout and go to TV* (it then never opens by
  itself until the next checkout, or 7 days without a calendar), *Reload Snowglass*, and *Owner: manage this TV*
  (pairing code; the auto-start choice only for TVs not added at snowglasstv.com). HOME always leaves Snowglass.
- **Reset TV** on the dashboard (and every checkout in the owner's iCal calendar, if connected) puts the TV back
  to normal: Snowglass on, guest pause cleared, owner's mode, page reloaded with its saved hill/view forgotten.
- The calendar (Airbnb/VRBO/Booking.com .ics export) is re-read at most every 30 minutes when a TV checks in.
  Only stay dates are kept (`inc/calendar.php`); guest names in the feed are never stored.

## Deploying

`.github/workflows/owner-site.yml` uploads `server/` over SFTP when it changes on `main`.
Set repository secrets `IONOS_SFTP_HOST`, `IONOS_SFTP_USER` and `IONOS_SFTP_PASSWORD`. snowglasstv.com
points to the webspace folder `/snowglasstv`, the workflow's default (set `IONOS_SITE_DIR` only for another folder). To make the admin account on a
fresh site, add a secret `SNOWGLASS_SETUP_KEY` (any random text, 16+ characters), run the deploy, then
open `https://snowglasstv.com/setup.php?key=<that key>`. Without the key the page answers "Not found",
and once any account exists it stays "Not found" and the key file on the host is deleted. Remove the
secret afterwards.

Local test: `php -S 127.0.0.1:8099 -t server` (put `<?php return ['site_url'=>'http://127.0.0.1:8099'];` in `server/inc/config.php`).
