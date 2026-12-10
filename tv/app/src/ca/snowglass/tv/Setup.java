package ca.snowglass.tv;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Context;
import android.content.DialogInterface;
import android.content.Intent;
import android.net.Uri;
import android.provider.Settings;
import android.widget.Toast;

/**
 * Setup an owner can do on the TV itself, without a PC: let Snowglass open by itself when the
 * TV turns on. Android only lets an app come to the front on its own with the "Display over
 * other apps" permission. Many Android TVs have it under Settings > Apps > Special app access;
 * Google TV and Fire TV usually hide it, and there the PC installer grants it instead.
 */
final class Setup {
    static final String HOW = "Settings › Apps › Special app access › Display over other apps › Snowglass";

    static boolean canAutoStart(Context c) {
        try { return Settings.canDrawOverlays(c); } catch (Throwable t) { return true; }
    }

    /** Opens the TV's own page for the permission. Returns false if this TV has none. */
    static boolean openPermission(Activity a) {
        Intent[] tries = {
            new Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION, Uri.parse("package:" + a.getPackageName())),
            new Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION),
        };
        for (Intent i : tries) {
            try {
                if (i.resolveActivity(a.getPackageManager()) == null) continue;
                a.startActivity(i);
                return true;
            } catch (Throwable ignored) { }
        }
        return false;
    }

    /** First time the owner opens Snowglass on a TV where it can't auto-start yet. */
    static boolean firstRunDue(Context c) {
        return !canAutoStart(c) && !c.getSharedPreferences("snowglass", Context.MODE_PRIVATE).getBoolean("setupShown", false)
                && !"off".equals(KeepService.mode(c));
    }

    static void markShown(Context c) {
        c.getSharedPreferences("snowglass", Context.MODE_PRIVATE).edit().putBoolean("setupShown", true).apply();
    }

    static AlertDialog dialog(final Activity a, final Runnable onClose) {
        return new AlertDialog.Builder(a, AlertDialog.THEME_DEVICE_DEFAULT_DARK)
                .setTitle("Let Snowglass open when the TV turns on")
                .setMessage("This TV needs one permission for Snowglass to come up by itself.\n\n"
                        + "Choose Allow, then switch Snowglass on and press Back.\n\n"
                        + "If your TV doesn't have that page, find it at\n" + HOW + ".\n"
                        + "Some TVs (most Google TV and Fire TV) hide it: there Snowglass opens from its tile in Apps, "
                        + "or the PC installer can switch it on.")
                .setPositiveButton("Allow", new DialogInterface.OnClickListener() {
                    public void onClick(DialogInterface d, int w) {
                        if (!openPermission(a))
                            Toast.makeText(a, "This TV has no page for it. Try " + HOW, Toast.LENGTH_LONG).show();
                    }
                })
                .setNegativeButton("Not now", null)
                .setOnDismissListener(new DialogInterface.OnDismissListener() {
                    public void onDismiss(DialogInterface d) { markShown(a); if (onClose != null) onClose.run(); }
                })
                .create();
    }
}
