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
 * Small foreground service that stays running so it hears the screen turning on
 * (the box waking from standby) and brings Snowglass to the front a moment later.
 */
public class KeepService extends Service {
    static final String EXTRA_SHOW = "show";
    private final Handler handler = new Handler();
    private BroadcastReceiver screenOn;

    static void start(Context c) { start(c, false); }

    static void start(Context c, boolean show) {
        Intent i = new Intent(c, KeepService.class).putExtra(EXTRA_SHOW, show);
        c.startForegroundService(i);
    }

    @Override
    public void onCreate() {
        super.onCreate();
        NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        nm.createNotificationChannel(new NotificationChannel("keep", "Snowglass", NotificationManager.IMPORTANCE_MIN));
        Notification n = new Notification.Builder(this, "keep")
                .setContentTitle("Snowglass")
                .setContentText("Opens Snowglass when the TV turns on")
                .setSmallIcon(android.R.drawable.star_on)
                .build();
        startForeground(1, n);
        screenOn = new BroadcastReceiver() {
            @Override
            public void onReceive(Context c, Intent i) { showSoon(3000); }
        };
        registerReceiver(screenOn, new IntentFilter(Intent.ACTION_SCREEN_ON));
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        if (intent != null && intent.getBooleanExtra(EXTRA_SHOW, false)) showSoon(8000);
        return START_STICKY;
    }

    private void showSoon(long delayMs) {
        handler.removeCallbacksAndMessages(null);
        handler.postDelayed(new Runnable() {
            public void run() {
                Intent a = new Intent(KeepService.this, MainActivity.class)
                        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_REORDER_TO_FRONT)
                        .putExtra("reload", true);
                try { startActivity(a); } catch (Exception ignored) { }
            }
        }, delayMs);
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
