# Owner branding

Owners now manage their branding themselves at **https://snowglass.ca** (see `server/README.md`).
The TV page reads it from there first; the folders below are the fallback when snowglass.ca can't be reached.

Each owner gets a folder here named with a short id (letters, digits, dashes), for example `bwsc`.

```
customers/<id>/config.js   settings (copy bwsc/config.js and edit)
customers/<id>/logo.png    light logo on a transparent background (about 900 x 120 px)
```

The owner's TV opens `https://outlandishdal.github.io/Snowglass/tv.html?c=<id>`.

Settings in `config.js`: `name`, `logo`, `link` (opened by the logo), `linkLabel`, `hill` (start hill),
`hills` (hills the arrows step through), `tour` (change hill on its own), `qr` (optional QR code image of the link, shown on TVs; make one with any QR generator) and `qrLabel`.

This repository is public: put no email addresses, phone numbers or other personal details here.
Keep the list of which owner has which id somewhere private.
