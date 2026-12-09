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
 * - settings: tv-config.json in the GitHub repo (edit it on github.com),
 * - updates: tv/latest.json + tv/SnowglassTV.apk in the repo; installed silently
 *   (Android 12 self-update, REQUEST_INSTALL_PACKAGES granted over adb once).
 */
public class Remote {
    static final String TAG = "Snowglass";
    static final String BASE = "https://raw.githubusercontent.com/OutlandishDal/Snowglass/main/";
    static final String CONFIG = BASE + "tv-config.json";
    static final String LATEST = BASE + "tv/latest.json";

    static SharedPreferences prefs(Context c) { return c.getSharedPreferences("snowglass", Context.MODE_PRIVATE); }

    static String get(String url) throws Exception {
        HttpURLConnection h = (HttpURLConnection) new URL(url + "?t=" + (System.currentTimeMillis() / 60000)).openConnection();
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

    /** Reads tv-config.json and stores what changed. Returns true if the page should reload. */
    static boolean syncConfig(Context c) {
        try {
            JSONObject j = new JSONObject(get(CONFIG));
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
            e.putLong("configSeen", System.currentTimeMillis());
            e.apply();
            return reload;
        } catch (Exception ex) {
            Log.w(TAG, "config: " + ex);
            return false;
        }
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
