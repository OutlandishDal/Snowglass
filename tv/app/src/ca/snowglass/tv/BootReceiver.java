package ca.snowglass.tv;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

/** After the box starts (or the app is updated): start the service and show Snowglass. */
public class BootReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context c, Intent i) {
        KeepService.start(c, Intent.ACTION_BOOT_COMPLETED.equals(i.getAction()));
    }
}
