package ca.snowglass.tv;

import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.os.Build;
import android.os.Handler;
import android.util.Log;
import android.view.PixelCopy;
import android.view.View;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;

/**
 * "See this TV" at snowglasstv.com: lets the owner check what Snowglass really shows on this TV.
 * Runs only while Snowglass is on screen (MainActivity starts it in onResume, stops it in onPause).
 * It asks the site every 15 s whether the owner has the picture open, and sends one only then.
 * The picture is of Snowglass's own window, so it can never hold what guests watch in other apps.
 * The same answer tells it when the owner pressed Reset or Reload, so that happens in seconds too.
 * Anything that goes wrong here is ignored: it must never disturb what is on the TV.
 */
final class Look {
    static final String SITE = "https://snowglasstv.com/api/shot.php";
    private static final int WIDE = 1280;
    private final MainActivity act;
    private final Handler handler = new Handler();
    private volatile boolean on;
    private int round; // answers that belong to an earlier start() are dropped

    Look(MainActivity a) { act = a; }

    void start() { stop(); on = true; later(3000); }

    void stop() { on = false; round++; handler.removeCallbacksAndMessages(null); }

    private void later(long ms) {
        final int mine = round;
        handler.postDelayed(new Runnable() { public void run() { if (on && mine == round) ask(null, mine); } }, ms);
    }

    /** Asks the site (jpeg == null) or sends it a picture, then does what it answers. */
    private void ask(final byte[] jpeg, final int mine) {
        new Thread(new Runnable() {
            public void run() {
                JSONObject j = null;
                try {
                    j = new JSONObject(talk(jpeg));
                    String cfg = j.optString("cfg", "");
                    if (on && cfg.length() > 0 && !cfg.equals(Remote.prefs(act).getString("cfg", ""))) synced(Remote.syncConfig(act));
                } catch (Throwable ex) { Log.w(Remote.TAG, "look: " + ex); }
                final JSONObject a = j;
                handler.post(new Runnable() { public void run() {
                    if (!on || mine != round) return;
                    boolean want = a != null && a.optBoolean("want", false);
                    long every = Math.max(4, Math.min(600, a == null ? 60 : a.optInt("every", 15))) * 1000L;
                    if (want && jpeg == null) picture(mine); // asked for: send one now
                    else later(want && Build.VERSION.SDK_INT < 26 ? Math.max(every, 10000) : every);
                } });
            }
        }).start();
    }

    private void synced(final boolean reload) {
        handler.post(new Runnable() { public void run() { MainActivity.remoteChanged(reload); } });
    }

    private void picture(final int mine) {
        try {
            View v = act.getWindow().getDecorView();
            if (v.getWidth() < 1 || v.getHeight() < 1) { later(4000); return; }
            int w = Math.min(WIDE, v.getWidth()), h = Math.max(1, Math.round(w * (float) v.getHeight() / v.getWidth()));
            final Bitmap b = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888);
            if (Build.VERSION.SDK_INT >= 26) {
                PixelCopy.request(act.getWindow(), b, new PixelCopy.OnPixelCopyFinishedListener() {
                    public void onPixelCopyFinished(int result) {
                        if (!on || mine != round) return;
                        if (result == PixelCopy.SUCCESS) send(b, mine);
                        else { Log.w(Remote.TAG, "look: copy " + result); later(4000); }
                    }
                }, handler);
            } else {   // Android 7.1 and older (older Fire TV sticks): have the views draw themselves
                Canvas c = new Canvas(b);
                c.scale(w / (float) v.getWidth(), h / (float) v.getHeight());
                v.draw(c);
                send(b, mine);
            }
        } catch (Throwable ex) {
            Log.w(Remote.TAG, "look: " + ex);
            later(15000);
        }
    }

    private void send(final Bitmap b, final int mine) {
        new Thread(new Runnable() {
            public void run() {
                byte[] out = null;
                try {
                    ByteArrayOutputStream o = new ByteArrayOutputStream(200000);
                    if (b.compress(Bitmap.CompressFormat.JPEG, 80, o)) out = o.toByteArray();
                } catch (Throwable ex) { Log.w(Remote.TAG, "look: " + ex); }
                final byte[] jpeg = out;
                handler.post(new Runnable() { public void run() {
                    if (!on || mine != round) return;
                    if (jpeg != null) ask(jpeg, mine); else later(15000);
                } });
            }
        }).start();
    }

    private String talk(byte[] jpeg) throws Exception {
        HttpURLConnection h = (HttpURLConnection) new URL(SITE + "?id=" + Remote.deviceId(act)).openConnection();
        h.setConnectTimeout(15000);
        h.setReadTimeout(20000);
        h.setUseCaches(false);
        try {
            if (jpeg != null) {
                h.setDoOutput(true);
                h.setRequestMethod("POST");
                h.setRequestProperty("Content-Type", "image/jpeg");
                h.setFixedLengthStreamingMode(jpeg.length);
                OutputStream out = h.getOutputStream();
                out.write(jpeg);
                out.close();
            }
            int code = h.getResponseCode();
            if (code == 409) return "{\"want\":false,\"every\":15}"; // the owner closed the picture meanwhile
            if (code != 200) throw new Exception("HTTP " + code);
            InputStream in = h.getInputStream();
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            byte[] buf = new byte[4096];
            int n;
            while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
            return b.toString("UTF-8");
        } finally { h.disconnect(); }
    }
}
