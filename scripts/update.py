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
                 'lifts':    ('https://www.bigwhite.com/mountain-conditions/lift-status-hours', '', 30000),
                 # per-hill extras: the resort's events calendar and the coloured alert bar on its home page
                 'events':   ('https://www.bigwhite.com/events-activities/event/events-calendar', 'slice:<div class="views-row clearfix', 90000),
                 'alert':    ('https://www.bigwhite.com/', 'slice:block-emergencynotice', 4000)},
  'revelstoke': {'report':   ('https://www.revelstokemountainresort.com/conditions/snow-report', '(?i)new snow', 9000),
                 'lifts':    ('https://www.revelstokemountainresort.com/mountain/conditions/lifts-grooming/', '', 30000)},
  # Whistler's own site refuses automated requests; this public, CORS-open feed republishes its lift status
  'whistler':   {'lifts':    ('https://jacobschulman.github.io/ski-run-scraper/data/whistlerblackcomb/lifts/index.json', 'raw', 0)},
  'sunpeaks':   {'report':   ('https://www.sunpeaksresort.com/ski-ride/weather-conditions-cams/weather-snow-report', '(?i)updated', 7000),
                 'lifts':    ('https://www.sunpeaksresort.com/ski-ride/weather-conditions-cams/lifts-trail-status', 'Lift Status Lift Name', 3000)},
}

# Webcams: when each still was taken (Last-Modified), read here because most cam servers don't let
# browsers read that header. Big White renames its cam files (village_828 -> village_114), so its
# current names are read from the resort's webcam page.
CAM_URLS = [
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/view%20of%20mt%20todd.jpg',
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/sundance.jpg',
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/ele_view_of_morrisey.jpg',
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/ele_view_of_OSV.jpg',
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/Village%20Day%20Lodge%20Slopeside.jpg',
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/Village%20Clock%20Tower.jpg',
  'https://www.sunpeaksresort.com/sites/default/files/spr_website_data/webcams/Valley.jpg',
  'https://www.revelstokemountainresort.com/uploads/gnorm/gnorm.jpg',
  'https://live7.brownrice.com/cam-images/whistlerpeak.jpg',
  'https://live9.brownrice.com/cam-images/whistlerroundhouse.jpg',
  'https://streamer8.brownrice.com/cam-images/whistlerblackcomb.jpg',
  'https://streamer5.brownrice.com/cam-images/whistlersnowstack.jpg',
  'https://live5.brownrice.com/cam-images/whistlervillagefitz.jpg',
  'https://player.brownrice.com/snapshot/whistlervillage.jpg',
  'https://live9.brownrice.com/cam-images/whistlercreekside.jpg',
  'https://cdn.whistler.com/downloads/olympic_plaza.jpg',
  'https://s3-us-west-2.amazonaws.com/skisilverstar.webcams/webcams/SnowCam.jpg',
  'https://s3-us-west-2.amazonaws.com/skisilverstar.webcams/webcams/webcam.jpg',
]
BW_FILES = 'https://www.bigwhite.com/sites/default/files/'

def last_modified(url):
    from email.utils import parsedate_to_datetime
    bust = ('&' if '?' in url else '?') + 't=%d' % datetime.now().timestamp()   # past the CDN's cached copy
    for method in ('HEAD', 'GET'):
        try:
            req = urllib.request.Request(url + bust, headers=UA, method=method)
            with urllib.request.urlopen(req, timeout=20) as r:
                lm = r.headers.get('Last-Modified')
                if lm: return parsedate_to_datetime(lm).astimezone(timezone.utc).isoformat()
                return None
        except Exception: continue
    return None

def cams():
    out = {'times': {}, 'missing': []}
    urls = list(CAM_URLS)
    try:
        page = get('https://www.bigwhite.com/mountain-conditions/webcams')
        names = []
        for n in re.findall(r'/sites/default/files/([a-z0-9]+_\d{2,4})\.jpg', page):
            if n not in names: names.append(n)
        out['bigwhite'] = names
        urls += [BW_FILES + n + '.jpg' for n in names]
    except Exception as e: out['bigwhiteError'] = str(e)[:200]
    for u in urls:
        t = last_modified(u)
        if t: out['times'][u] = t
        else: out['missing'].append(u)
    return out

def main():
    now = datetime.now(timezone.utc).isoformat()
    data = {}
    for rid, pages in RESORTS.items():
        o = {'fetched': now}
        for k, (url, anchor, mx) in pages.items():
            try:
                if anchor == 'raw': o[k] = get(url)[:60000]
                elif anchor.startswith('slice:'):     # raw HTML from a marker on: the page parses it (events list, alert bar)
                    h = get(url); i = h.find(anchor[6:]); o[k] = h[max(0, i - 200):max(0, i - 200) + mx] if i >= 0 else ''
                else: o[k] = text(get(url), anchor, mx)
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
    data['_cams'] = cams()
    data['_status'] = {'ran': now, 'weatherError': werr}
    (OUT / 'resort-data.js').write_text('window.SG_RESORT=' + json.dumps(data, ensure_ascii=False) + ';', encoding='utf-8')
    print(json.dumps({k: [x for x in v if x != 'fetched'] if isinstance(v, dict) else v for k, v in data.items()})); print('cams without a time:', data['_cams'].get('missing')); print('big white cams:', data['_cams'].get('bigwhite'))

if __name__ == '__main__': main()
