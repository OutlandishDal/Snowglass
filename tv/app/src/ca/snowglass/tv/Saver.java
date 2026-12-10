package ca.snowglass.tv;

import android.content.Context;
import android.content.SharedPreferences;
import android.provider.Settings;

/**
 * Keeps the TV's screensaver ("featured photos" ambient mode) from covering Snowglass.
 * Only while Snowglass is on screen: the TV's own setting is put back as soon as guests
 * leave for TV, and after a crash the service puts it back on its next tick.
 * Needs WRITE_SECURE_SETTINGS, which only adb can grant (the installer does);
 * without it this does nothing.
 */
final class Saver {
    private static final String KEY = "screensaver_enabled", SAVED = "ssSaved";

    private static SharedPreferences p(Context c) { return c.getSharedPreferences("snowglass", Context.MODE_PRIVATE); }

    static void hold(Context c) {
        try {
            SharedPreferences p = p(c);
            if (!p.contains(SAVED)) {
                int was = Settings.Secure.getInt(c.getContentResolver(), KEY, 1);
                if (was == 0) return;              // already off: nothing to do or put back
                p.edit().putInt(SAVED, was).commit();
            }
            Settings.Secure.putInt(c.getContentResolver(), KEY, 0);
        } catch (Throwable ignored) { }
    }

    static void release(Context c) {
        try {
            SharedPreferences p = p(c);
            if (!p.contains(SAVED)) return;
            Settings.Secure.putInt(c.getContentResolver(), KEY, p.getInt(SAVED, 1));
            p.edit().remove(SAVED).commit();
        } catch (Throwable ignored) { }
    }
}
