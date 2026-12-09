#!/usr/bin/env python3
"""Snowglass data job (GitHub Actions): saves the resorts' own snow reports, forecasts and lift
status as resort-data.js, and the Open-Meteo weather model as weather-data.js, next to the site.
Same output as Snowglass-updater.ps1 on Windows."""
import html, json, re, sys, urllib.request
from datetime import datetime, timezone
from pathlib import Path

OUT = Path(sys.argv[1] if len(sys.argv) > 1 else '.')
UA = {'User-Agent': 'Mozilla/5.0 (compatible; Snowglass/1.2; +https://github.com/)'}

def get(url, timeout=40):
    with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=timeout) as r:
        return r.read().decode('utf-8', 'replace')

def text(h, anchor='', maxlen=6000):
    h = re.sub(r'(?s)<!--.*?-->', ' ', h)
    h = re.sub(r'(?is)<(script|style|noscript|svg)[^>]*>.*?</\1>', ' ', h)
    # status shown only as icons (Sun Peaks lift table): turn them into words before stripping tags
    h = re.sub(r'<span class="icon-open"></span>', ' Open ', h)
    h = re.sub(r'<span class="icon-close"></span>', ' Closed ', h)
    h = re.sub(r'<[^>]+>', ' ', h)
    h = re.sub(r'\s+', ' ', html.unescape(h)).strip()
    if anchor:
        m = re.search(anchor, h)
        if m: h = h[m.start():]
    return h[:maxlen]

RESORTS = {
  'bigwhite':   {'report':   ('https://www.bigwhite.com/daily-snow-report', 'Last Updated', 5000),
                 'forecast': ('https://www.bigwhite.com/weather-forecast', 'Last Updated', 5000),
                 'lifts':    ('https://www.bigwhite.com/mountain-conditions/lift-status-hours', '', 30000)},
  'revelstoke': {'report':   ('https://www.revelstokemountainresort.com/conditions/snow-report', '(?i)new snow', 9000),
                 'lifts':    ('https://www.revelstokemountainresort.com/mountain/conditions/lifts-grooming/', '', 30000)},
  # Whistler's own site refuses automated requests; this public, CORS-open feed republishes its lift status
  'whistler':   {'lifts':    ('https://jacobschulman.github.io/ski-run-scraper/data/whistlerblackcomb/lifts/index.json', 'raw', 0)},
  'sunpeaks':   {'report':   ('https://www.sunpeaksresort.com/ski-ride/weather-conditions-cams/weather-snow-report', '(?i)updated', 7000),
                 'lifts':    ('https://www.sunpeaksresort.com/ski-ride/weather-conditions-cams/lifts-trail-status', 'Lift Status Lift Name', 3000)},
}

def main():
    now = datetime.now(timezone.utc).isoformat()
    data = {}
    for rid, pages in RESORTS.items():
        o = {'fetched': now}
        for k, (url, anchor, mx) in pages.items():
            try: o[k] = get(url)[:60000] if anchor == 'raw' else text(get(url), anchor, mx)
            except Exception as e: o[k + 'Error'] = str(e)[:200]
        data[rid] = o
    werr = None
    try:
        url = (OUT / 'weather-url.txt').read_text().strip()
        w = get(url, 60)
        if w.lstrip().startswith('['):
            (OUT / 'weather-data.js').write_text("window.SG_WEATHER={fetched:'%s',data:%s};" % (now, w), encoding='utf-8')
        else: werr = 'Unexpected reply: ' + w[:300]
    except Exception as e: werr = str(e)[:200]
    data['_status'] = {'ran': now, 'weatherError': werr}
    (OUT / 'resort-data.js').write_text('window.SG_RESORT=' + json.dumps(data, ensure_ascii=False) + ';', encoding='utf-8')
    print(json.dumps({k: [x for x in v if x != 'fetched'] if isinstance(v, dict) else v for k, v in data.items()}))

if __name__ == '__main__': main()
