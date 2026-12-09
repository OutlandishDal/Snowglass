package ca.snowglass.tv;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageInstaller;
import android.util.Log;

/** Result of a self-update. If Android wants someone to confirm on screen, skip it (guests). */
public class UpdateReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context c, Intent i) {
        int status = i.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE);
        Log.i(Remote.TAG, "update status " + status + " " + i.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE));
        if (status != PackageInstaller.STATUS_SUCCESS) {
            int v = Remote.prefs(c).getInt("tryingVersion", 0);
            Remote.prefs(c).edit().putInt("failedVersion", v).apply();
        }
    }
}
