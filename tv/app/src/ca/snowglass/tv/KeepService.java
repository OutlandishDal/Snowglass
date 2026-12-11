package ca.snowglass.tv;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.Service;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.os.Handler;
import android.os.IBinder;

/**
 * Small foreground service that hears the screen turning on (the box waking) and, depending on
 * the mode, brings Snowglass to the front. Modes: "wake" (boot + every wake), "boot" (only after
 * the box restarts, e.g. a power cut), "off" (never by itself). Set with:
 *   adb shell am start -n ca.snowglass.tv/.MainActivity --es mode wake|boot|off
 */
public class KeepService extends Service {
    static final String EXTRA_SHOW = "show";
    static final String EXTRA_MODE = "mode";
    private final Handler handler = new Handler();
    private BroadcastReceiver screenOn;

    static String mode(Context c) {
        return c.getSharedPreferences("snowglass", MODE_PRIVATE).getString(EXTRA_MODE, "wake");
    }

    static void setMode(Context c, String m) {
        if ("wake".equals(m) || "boot".equals(m) || "off".equals(m))
            c.getSharedPreferences("snowglass", MODE_PRIVATE).edit().putString(EXTRA_MODE, m).apply();
    }

    static void start(Context c) { start(c, false); }

    static void start(Context c, boolean show) {
        Intent i = new Intent(c, KeepService.class).putExtra(EXTRA_SHOW, show);
        if (android.os.Build.VERSION.SDK_INT >= 26) c.startForegroundService(i); else c.startService(i);
    }

    @Override
    public void onCreate() {
        super.onCreate();
        Notification.Builder nb;
        if (android.os.Build.VERSION.SDK_INT >= 26) {   // older Fire TV sticks run Android 7.1 (API 25)
            NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
            nm.createNotificationChannel(new NotificationChannel("keep", "Snowglass", NotificationManager.IMPORTANCE_MIN));
            nb = new Notification.Builder(this, "keep");
        } else {
            nb = new Notification.Builder(this).setPriority(Notification.PRIORITY_MIN);
        }
        startForeground(1, nb
                .setContentTitle("Snowglass")
                .setContentText("Shows Snowglass when the TV turns on")
                .setSmallIcon(android.R.drawable.star_on)
                .build());
        screenOn = new BroadcastReceiver() {
            @Override
            public void onReceive(Context c, Intent i) {
                if (Intent.ACTION_SCREEN_OFF.equals(i.getAction())) { syncSoon(true); return; }
                if ("wake".equals(mode(c)) && Remote.enabled(c) && !Remote.guestPaused(c)) showSoon(2500);
            }
        };
        IntentFilter f = new IntentFilter(Intent.ACTION_SCREEN_ON);
        f.addAction(Intent.ACTION_SCREEN_OFF);
        registerReceiver(screenOn, f);
        handler.postDelayed(tick, 20000);
    }

    /** Every 10 minutes: read the settings file from home; update the app when Snowglass isn't on screen. */
    private final Runnable tick = new Runnable() {
        public void run() {
            if (!MainActivity.onScreen) Saver.release(KeepService.this);  // screensaver back on if we crashed
            syncSoon(false); handler.postDelayed(this, 10 * 60 * 1000);
        }
    };

    private void syncSoon(final boolean screenOff) {
        new Thread(new Runnable() {
            public void run() {
                final boolean reload = Remote.syncConfig(KeepService.this);
                handler.post(new Runnable() {
                    public void run() { MainActivity.remoteChanged(reload); }
                });
                if (screenOff || !MainActivity.onScreen) Remote.checkUpdate(KeepService.this);
            }
        }).start();
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        if (intent != null && intent.getBooleanExtra(EXTRA_SHOW, false) && !"off".equals(mode(this)) && Remote.enabled(this) && !Remote.guestPaused(this)) showSoon(6000);
        return START_STICKY;
    }

    private final Runnable show = new Runnable() {
        public void run() {
            // singleTask + REORDER_TO_FRONT: an already-running Snowglass just comes forward,
            // it is not started again or reloaded.
            Intent a = new Intent(KeepService.this, MainActivity.class)
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_REORDER_TO_FRONT);
            try { startActivity(a); } catch (Exception ignored) { }
        }
    };

    private void showSoon(long delayMs) {
        handler.removeCallbacks(show);
        handler.postDelayed(show, delayMs);
    }

    @Override
    public void onDestroy() {
        if (screenOn != null) unregisterReceiver(screenOn);
        handler.removeCallbacksAndMessages(null);
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) { return null; }
}
