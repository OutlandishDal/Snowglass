package ca.snowglass.tv;

import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageInfo;
import android.content.pm.PackageInstaller;
import android.os.Build;
import android.util.Log;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;

/**
 * Remote management from home, with no inbound connection to the box:
 * - settings: the owner site (snowglasstv.com). The app checks in with its own random id and the
 *   pairing code it shows in the owner menu; once an owner adds the TV with that code, the site
 *   answers with this TV's settings. A TV not added to anyone still follows tv-config.json in the
 *   GitHub repo (how TVs were run before the owner site), and an added TV keeps its last settings
 *   when the site can't be reached.
 * - updates: tv/latest.json + tv/SnowglassTV.apk in the repo; installed silently
 *   (Android 12 self-update, REQUEST_INSTALL_PACKAGES granted over adb once).
 */
public class Remote {
    static final String TAG = "Snowglass";
    static final String BASE = "https://raw.githubusercontent.com/OutlandishDal/Snowglass/main/";
    static final String CONFIG = BASE + "tv-config.json";
    static final String LATEST = BASE + "tv/latest.json";
    static final String SITE = "https://snowglasstv.com/api/tv.php";
    static final String CODE_CHARS = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789"; // no 0/O, 1/I

    /** This TV's own random id (made once, kept). */
    static synchronized String deviceId(Context c) {
        String id = prefs(c).getString("deviceId", null);
        if (id == null) {
            java.security.SecureRandom r = new java.security.SecureRandom();
            StringBuilder b = new StringBuilder();
            for (int i = 0; i < 32; i++) b.append(Character.forDigit(r.nextInt(16), 16));
            id = b.toString();
            prefs(c).edit().putString("deviceId", id).apply();
        }
        return id;
    }

    /** The code an owner types at snowglasstv.com to add this TV, e.g. "K7P2QX" (shown as K7P-2QX). */
    static synchronized String pairCode(Context c) {
        String code = prefs(c).getString("pairCode", null);
        if (code == null) {
            java.security.SecureRandom r = new java.security.SecureRandom();
            StringBuilder b = new StringBuilder();
            for (int i = 0; i < 6; i++) b.append(CODE_CHARS.charAt(r.nextInt(CODE_CHARS.length())));
            code = b.toString();
            prefs(c).edit().putString("pairCode", code).apply();
        }
        return code;
    }
    static String pairCodeShown(Context c) { String k = pairCode(c); return k.substring(0, 3) + "-" + k.substring(3); }
    /** A guest chose "Pause Snowglass until checkout": it doesn't open by itself until then. */
    static boolean guestPaused(Context c) { return prefs(c).getLong("guestUntil", 0) > System.currentTimeMillis(); }
    static long guestUntil(Context c) { return prefs(c).getLong("guestUntil", 0); }
    /** Pause until the next checkout from the owner's booking calendar, or 7 days if there is none. */
    static long pauseGuest(Context c) {
        long now = System.currentTimeMillis(), co = prefs(c).getLong("checkout", 0);
        long until = co > now && co < now + 30L * 86400000 ? co : now + 7L * 86400000;
        prefs(c).edit().putLong("guestUntil", until).apply();
        return until;
    }
    static void resumeGuest(Context c) { prefs(c).edit().remove("guestUntil").remove("pausedAt").apply(); }
    /** "Turn off for 7 days" from the page's menu: no auto-start until then; opening Snowglass by hand turns it back on. */
    static long pauseDays(Context c, int days) {
        long now = System.currentTimeMillis(), until = now + Math.max(1, Math.min(30, days)) * 86400000L;
        prefs(c).edit().putLong("guestUntil", until).putLong("pausedAt", now).apply();
        return until;
    }
    static long pausedAt(Context c) { return prefs(c).getLong("pausedAt", 0); }
    /** Set by a reset from home: the page should forget what guests changed (hill, view) when it reloads. */
    static boolean takeClearPage(Context c) {
        boolean b = prefs(c).getBoolean("clearPage", false);
        if (b) prefs(c).edit().remove("clearPage").apply();
        return b;
    }

    static boolean paired(Context c) { return prefs(c).getBoolean("paired", false); }
    static String tvName(Context c) { return prefs(c).getString("tvName", ""); }

    /** The page's browser process ended by itself; memory = the box closed it to free memory. */
    static void pageGone(Context c, boolean memory) {
        SharedPreferences p = prefs(c);
        p.edit().putInt("goneCount", p.getInt("goneCount", 0) + 1).putLong("goneAt", System.currentTimeMillis()).putBoolean("goneMemory", memory).apply();
    }

    static SharedPreferences prefs(Context c) { return c.getSharedPreferences("snowglass", Context.MODE_PRIVATE); }

    static String get(String url) throws Exception {
        HttpURLConnection h = (HttpURLConnection) new URL(url + (url.indexOf('?') < 0 ? "?t=" : "&t=") + (System.currentTimeMillis() / 60000)).openConnection();
        h.setConnectTimeout(15000);
        h.setReadTimeout(30000);
        h.setUseCaches(false);
        try {
            if (h.getResponseCode() != 200) throw new Exception("HTTP " + h.getResponseCode());
            InputStream in = h.getInputStream();
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            byte[] buf = new byte[16384];
            int n;
            while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
            return b.toString("UTF-8");
        } finally { h.disconnect(); }
    }

    /** Checks in with the owner site (or, for a TV no owner has added, tv-config.json). Returns true if the page should reload. */
    static boolean syncConfig(Context c) {
        SharedPreferences p = prefs(c);
        try {
            String v = "";
            try { v = c.getPackageManager().getPackageInfo(c.getPackageName(), 0).versionName; } catch (Exception ignored) { }
            JSONObject j = new JSONObject(get(SITE + "?id=" + deviceId(c) + "&code=" + pairCode(c) + "&v=" + java.net.URLEncoder.encode(v, "UTF-8") + "&guest=" + (guestPaused(c) ? guestUntil(c) / 1000 : 0)));
            p.edit().putLong("siteSeen", System.currentTimeMillis()).apply();
            if (j.optBoolean("paired", false)) {
                p.edit().putBoolean("paired", true).putBoolean("everPaired", true).putString("tvName", j.optString("name", "")).apply();
                return apply(c, j);
            }
            p.edit().putBoolean("paired", false).apply();
            if (p.getBoolean("everPaired", false)) return false; // removed from its account: keep its last settings
        } catch (Exception ex) {
            Log.w(TAG, "site: " + ex);
            if (p.getBoolean("everPaired", false)) return false; // the site is down: keep this TV's last settings
        }
        try {
            return apply(c, new JSONObject(get(CONFIG)));
        } catch (Exception ex) {
            Log.w(TAG, "config: " + ex);
            return false;
        }
    }

    /** Stores settings (mode, enabled, url, reload) and says whether the page should reload. */
    static boolean apply(Context c, JSONObject j) {
        SharedPreferences p = prefs(c);
        SharedPreferences.Editor e = p.edit();
        boolean reload = false;
        // Mode from home wins when it is changed there; the on-TV menu can still change it locally.
        String m = j.optString("mode", "");
        if (!m.isEmpty() && !m.equals(p.getString("remoteMode", ""))) {
            e.putString("remoteMode", m);
            if ("wake".equals(m) || "boot".equals(m) || "off".equals(m)) e.putString(KeepService.EXTRA_MODE, m);
        }
        e.putBoolean("enabled", j.optBoolean("enabled", true));
        String url = j.optString("url", "");
        if (url.startsWith("https://") && !url.equals(p.getString("url", MainActivity.URL))) { e.putString("url", url); reload = true; }
        String r = String.valueOf(j.opt("reload"));
        if (!r.equals(p.getString("reloadToken", r))) reload = true;
        e.putString("reloadToken", r);
        long co = j.optLong("pauseUntil", 0);
        e.putLong("checkout", co > 0 ? co * 1000 : 0);
        // Reset from home (owner's button, or a checkout in the booking calendar): back to normal.
        if (j.has("reset")) {
            String rs = String.valueOf(j.opt("reset"));
            if (!rs.equals(p.getString("resetToken", rs))) {
                e.remove("guestUntil");
                if ("wake".equals(m) || "boot".equals(m) || "off".equals(m)) e.putString(KeepService.EXTRA_MODE, m);
                e.putBoolean("clearPage", true);
                reload = true;
            }
            e.putString("resetToken", rs);
        }
        e.putString("cfg", j.optString("cfg", "")); // Look checks in at once when the site's differs
        e.putLong("configSeen", System.currentTimeMillis());
        e.apply();
        return reload;
    }

    static boolean enabled(Context c) { return prefs(c).getBoolean("enabled", true); }
    static String url(Context c) { return prefs(c).getString("url", MainActivity.URL); }

    /** If tv/latest.json names a newer version, download it and install it over this app. */
    static void checkUpdate(Context c) {
        try {
            JSONObject j = new JSONObject(get(LATEST));
            int want = j.getInt("version");
            PackageInfo pi = c.getPackageManager().getPackageInfo(c.getPackageName(), 0);
            if (want <= pi.versionCode) return;
            if (prefs(c).getInt("failedVersion", 0) == want) return; // don't retry a failing update forever
            String apk = j.optString("apk", BASE + "tv/SnowglassTV.apk");
            if (!apk.startsWith("https://")) return;
            Log.i(TAG, "updating " + pi.versionCode + " -> " + want);
            prefs(c).edit().putInt("tryingVersion", want).apply();
            install(c, apk);
        } catch (Exception ex) {
            Log.w(TAG, "update: " + ex);
        }
    }

    static void install(Context c, String apkUrl) throws Exception {
        PackageInstaller inst = c.getPackageManager().getPackageInstaller();
        PackageInstaller.SessionParams sp = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
        sp.setAppPackageName(c.getPackageName());
        if (Build.VERSION.SDK_INT >= 31) sp.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED);
        int id = inst.createSession(sp);
        PackageInstaller.Session s = inst.openSession(id);
        HttpURLConnection h = (HttpURLConnection) new URL(apkUrl).openConnection();
        h.setConnectTimeout(15000);
        h.setReadTimeout(60000);
        try {
            if (h.getResponseCode() != 200) throw new Exception("HTTP " + h.getResponseCode());
            InputStream in = h.getInputStream();
            OutputStream out = s.openWrite("snowglass.apk", 0, -1);
            byte[] buf = new byte[65536];
            int n;
            while ((n = in.read(buf)) > 0) out.write(buf, 0, n);
            s.fsync(out);
            out.close();
        } catch (Exception ex) {
            s.abandon();
            throw ex;
        } finally { h.disconnect(); }
        Intent done = new Intent(c, UpdateReceiver.class);
        PendingIntent pend = PendingIntent.getBroadcast(c, id, done, PendingIntent.FLAG_UPDATE_CURRENT);
        s.commit(pend.getIntentSender());
        s.close();
    }
}
