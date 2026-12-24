package ca.snowglass.tv;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.widget.Toast;
import android.content.Intent;
import android.graphics.Color;
import android.os.Bundle;
import android.os.Handler;
import android.view.Gravity;
import android.view.KeyEvent;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.ValueCallback;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.TextView;

/**
 * Full-screen Snowglass in the box's own Chrome WebView, made for a rental TV:
 * the page is loaded once and kept (no reload when brought back), recovers by itself
 * from network drops and browser crashes, and always shows guests how to get to TV.
 */
public class MainActivity extends Activity {
    static final String URL = "https://tv.snowglasstv.com/tv.html";
    static final int NAVY = 0xFF0C1A2C;  // matches the page's welcome screen
    private FrameLayout root;
    private WebView web;
    private TextView hint;
    private boolean loaded;
    private String loadedUrl;
    static volatile boolean onScreen;
    private boolean checkSetupOnResume;
    private static MainActivity current;

    /** Settings changed from home (tv-config.json): kill switch, new address, or a reload request. */
    static void remoteChanged(boolean reload) {
        MainActivity a = current;
        if (a == null) return;
        if (!Remote.enabled(a)) { a.moveTaskToBack(true); return; }
        if (a.web != null && (reload || !Remote.url(a).equals(a.loadedUrl))) {
            a.loadedUrl = Remote.url(a);
            final WebView w = a.web;
            final String u = a.loadedUrl;
            if (Remote.takeClearPage(a)) // reset: forget the hill/view guests picked, then start fresh
                w.evaluateJavascript("try{localStorage.clear()}catch(e){}", new ValueCallback<String>() {
                    public void onReceiveValue(String v) { w.loadUrl(u); }
                });
            else w.loadUrl(u);
        }
    }
    private final Handler handler = new Handler();
    private final Look look = new Look(this); // the owner's "See this TV"
    private final Runnable retry = new Runnable() {
        public void run() { if (web != null) web.loadUrl(loadedUrl); }
    };
    private final Runnable hideHint = new Runnable() {
        public void run() { if (hint != null) hint.animate().alpha(0f).setDuration(1200).start(); }
    };

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        current = this;
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        getWindow().getDecorView().setBackgroundColor(0xFF000000); // plain black until the page fades in
        root = new FrameLayout(this);
        hint = new TextView(this);
        hint.setText("Press HOME on the remote for TV and apps  \u00b7  hold OK for options");
        hint.setTextColor(0xEEFFFFFF);
        hint.setTextSize(16);
        hint.setPadding(36, 14, 36, 14);
        hint.setBackgroundColor(0x99000000);
        FrameLayout.LayoutParams hp = new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT,
                Gravity.BOTTOM | Gravity.CENTER_HORIZONTAL);
        hp.bottomMargin = 48;
        setContentView(root);
        makeWeb();
        root.addView(hint, hp);
        showHint();
        Intent i = getIntent();
        if (i != null && i.hasExtra(KeepService.EXTRA_MODE)) KeepService.setMode(this, i.getStringExtra(KeepService.EXTRA_MODE));
        KeepService.start(this);
    }

    private void makeWeb() {
        web = new WebView(this);
        web.setBackgroundColor(0); // see-through: the painting behind shows until the page paints
        web.setVisibility(View.INVISIBLE); // shown on first paint: no white flash
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setCacheMode(WebSettings.LOAD_DEFAULT); // paintings/globe come from the disk cache
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        web.addJavascriptInterface(new Bridge(), "SnowglassApp");
        web.setFocusable(true);
        web.setFocusableInTouchMode(true);
        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) { return leave(r.getUrl()); }
            @Override @SuppressWarnings("deprecation")   // Android 7.0 and older (older Fire TV sticks)
            public boolean shouldOverrideUrlLoading(WebView v, String url) {
                return android.os.Build.VERSION.SDK_INT < 24 && leave(android.net.Uri.parse(url));
            }
            /** Stay on Snowglass: a link to another site (e.g. the booking page behind the owner's
             *  logo) is not opened on the TV, where a guest could get stuck. Show the address instead. */
            private boolean leave(android.net.Uri u) {
                String host = u.getHost();
                String home = android.net.Uri.parse(loadedUrl == null ? URL : loadedUrl).getHost();
                if (host != null && (host.endsWith("outlandishdal.github.io") || host.endsWith(".snowglasstv.com") || host.equals(home))) return false;
                Toast.makeText(MainActivity.this, "Open on your phone: " + u, Toast.LENGTH_LONG).show();
                return true;
            }
            @Override
            public void onPageCommitVisible(WebView v, String url) { shown(v); }
            @Override
            public void onPageFinished(WebView v, String url) { if (android.os.Build.VERSION.SDK_INT < 23) shown(v); }
            private void shown(WebView v) {
                if (loaded && v.getVisibility() == View.VISIBLE) return;
                v.setVisibility(View.VISIBLE); loaded = true;
                if (Setup.firstRunDue(MainActivity.this) && !settingsOpen) handler.postDelayed(new Runnable() {
                    public void run() { if (onScreen && !settingsOpen && Setup.firstRunDue(MainActivity.this)) showSetup(); }
                }, 9000);
            }
            @Override
            public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                // No network (power cut, router restarting): keep trying every 20 s.
                if (r.isForMainFrame()) retrySoon();
            }
            @Override @SuppressWarnings("deprecation")   // Android 5 (Fire OS 5): main page errors only
            public void onReceivedError(WebView v, int code, String desc, String failingUrl) {
                if (android.os.Build.VERSION.SDK_INT < 23) retrySoon();
            }
            private void retrySoon() { loaded = false; handler.removeCallbacks(retry); handler.postDelayed(retry, 20000); }
            @Override
            public boolean onRenderProcessGone(WebView v, RenderProcessGoneDetail d) {
                // The browser part ran out of memory or crashed: start a fresh one instead of closing.
                // Counted, and shown in the page's menu.
                Remote.pageGone(MainActivity.this, !d.didCrash());
                root.removeView(web); web.destroy(); web = null; loaded = false;
                makeWeb();
                return true;
            }
        });
        root.addView(web, 0, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        web.requestFocus();
        loadedUrl = Remote.url(this);
        web.loadUrl(loadedUrl);
    }

    /** What the Snowglass page may ask of the app (only pages from the Snowglass site). */
    final class Bridge {
        @android.webkit.JavascriptInterface public int version() { return 1; }
        /** For the version line in the page's menu: this app's version, and how often the page had to be restarted. */
        @android.webkit.JavascriptInterface public String info() {
            org.json.JSONObject j = new org.json.JSONObject();
            try {
                j.put("app", getPackageManager().getPackageInfo(getPackageName(), 0).versionName);
                android.content.SharedPreferences p = Remote.prefs(MainActivity.this);
                j.put("crashes", p.getInt("goneCount", 0)).put("last", p.getLong("goneAt", 0)).put("memory", p.getBoolean("goneMemory", false));
            } catch (Exception ignored) { }
            return j.toString();
        }
        @android.webkit.JavascriptInterface public void pauseDays(final int days) {
            handler.post(new Runnable() { public void run() {
                if (web == null) return;
                String u = web.getUrl(), h = u == null ? null : android.net.Uri.parse(u).getHost();
                String home = android.net.Uri.parse(Remote.url(MainActivity.this)).getHost();
                if (h == null || !(h.endsWith("outlandishdal.github.io") || h.endsWith(".snowglasstv.com") || h.equals(home))) return;
                long until = Remote.pauseDays(MainActivity.this, days);
                String day = new java.text.SimpleDateFormat("EEEE MMM d", java.util.Locale.CANADA).format(new java.util.Date(until));
                Toast.makeText(MainActivity.this, "Snowglass is off until " + day + ". Open Snowglass from Apps to turn it back on.", Toast.LENGTH_LONG).show();
                moveTaskToBack(true);
            } });
        }
    }

    private boolean settingsOpen;

    /**
     * Hold OK 3 s: options anyone can use. Guests can pause Snowglass until checkout (it then never
     * opens by itself; the owner's calendar or Reset turns it back on) or reload it if it looks wrong.
     * When Snowglass auto-starts is the owner's choice, made at snowglasstv.com (or here for a TV not
     * added there yet).
     */
    private void showSettings() {
        settingsOpen = true;
        final boolean paused = Remote.guestPaused(this);
        String[] items = {
            paused ? "Show Snowglass again when the TV turns on" : "Pause Snowglass until checkout and go to TV",
            "Reload Snowglass (if it looks wrong)",
            "Owner: manage this TV",
            Setup.canAutoStart(this) ? "Owner: opens by itself when the TV turns on \u2713" : "Owner: let Snowglass open when the TV turns on"};
        AlertDialog d = new AlertDialog.Builder(this, AlertDialog.THEME_DEVICE_DEFAULT_DARK)
                .setTitle("Snowglass")
                .setItems(items, new DialogInterface.OnClickListener() {
                    public void onClick(DialogInterface dlg, int which) {
                        if (which == 0) {
                            if (paused) {
                                Remote.resumeGuest(MainActivity.this);
                                Toast.makeText(MainActivity.this, "Snowglass will show when the TV turns on", Toast.LENGTH_LONG).show();
                            } else {
                                long until = Remote.pauseGuest(MainActivity.this);
                                String day = new java.text.SimpleDateFormat("EEEE MMM d", java.util.Locale.CANADA).format(new java.util.Date(until));
                                Toast.makeText(MainActivity.this, "Snowglass won't open by itself until " + day
                                        + ". Open it from Apps any time.", Toast.LENGTH_LONG).show();
                                moveTaskToBack(true);
                            }
                        } else if (which == 1) {
                            if (web != null) { loaded = false; loadedUrl = Remote.url(MainActivity.this); web.loadUrl(loadedUrl); }
                        } else if (which == 2) {
                            handler.post(new Runnable() { public void run() {
                                if (Remote.paired(MainActivity.this)) showPairing(); else showModes();
                            } });
                        } else {
                            handler.post(new Runnable() { public void run() { showSetup(); } });
                        }
                    }
                })
                .setNegativeButton("Close", null)
                .create();
        d.setOnDismissListener(new DialogInterface.OnDismissListener() {
            public void onDismiss(DialogInterface dlg) { settingsOpen = false; if (web != null) web.requestFocus(); }
        });
        d.show();
    }

    /** Owner: ask for "Display over other apps" so Snowglass can open by itself (no PC needed). */
    private void showSetup() {
        if (Setup.canAutoStart(this)) {
            Toast.makeText(this, "Snowglass can already open by itself on this TV.", Toast.LENGTH_LONG).show();
            return;
        }
        settingsOpen = true;
        checkSetupOnResume = true;
        AlertDialog d = Setup.dialog(this, new Runnable() {
            public void run() { settingsOpen = false; if (web != null) web.requestFocus(); }
        });
        d.show();
    }

    /** Owner, TV not added at snowglasstv.com yet: when Snowglass shows itself, set here. */
    private void showModes() {
        settingsOpen = true;
        final String[] modes = {"wake", "boot", "off"};
        String[] labels = {
            "Show Snowglass every time the TV turns on",
            "Only after a power cut or restart",
            "Never by itself (open it from the Snowglass tile in Apps)"};
        String cur = KeepService.mode(this);
        int sel = 0;
        for (int k = 0; k < modes.length; k++) if (modes[k].equals(cur)) sel = k;
        AlertDialog d = new AlertDialog.Builder(this, AlertDialog.THEME_DEVICE_DEFAULT_DARK)
                .setTitle("Owner settings")
                .setSingleChoiceItems(labels, sel, new DialogInterface.OnClickListener() {
                    public void onClick(DialogInterface dlg, int which) {
                        KeepService.setMode(MainActivity.this, modes[which]);
                        Toast.makeText(MainActivity.this, "Saved", Toast.LENGTH_SHORT).show();
                        dlg.dismiss();
                    }
                })
                .setNeutralButton("Manage from a phone or PC", new DialogInterface.OnClickListener() {
                    public void onClick(DialogInterface dlg, int which) { handler.post(new Runnable() { public void run() { showPairing(); } }); }
                })
                .setNegativeButton("Close", null)
                .create();
        d.setOnDismissListener(new DialogInterface.OnDismissListener() {
            public void onDismiss(DialogInterface dlg) { settingsOpen = false; if (web != null) web.requestFocus(); }
        });
        d.show();
    }

    /**
     * Owner menu, second page: the code an owner types at snowglasstv.com to add this TV.
     * While it is open the app checks in every 10 s, so the TV confirms as soon as it is added.
     */
    private void showPairing() {
        settingsOpen = true;
        final TextView msg = new TextView(this);
        msg.setPadding(60, 30, 60, 10);
        msg.setTextSize(20);
        msg.setTextColor(Color.WHITE);
        msg.setLineSpacing(0, 1.2f);
        final AlertDialog d = new AlertDialog.Builder(this, AlertDialog.THEME_DEVICE_DEFAULT_DARK)
                .setTitle("Manage this TV at snowglasstv.com")
                .setView(msg)
                .setNegativeButton("Close", null)
                .create();
        final Runnable[] poll = new Runnable[1];
        final Runnable render = new Runnable() {
            public void run() {
                String name = Remote.tvName(MainActivity.this);
                msg.setText(Remote.paired(MainActivity.this)
                        ? "This TV is managed at snowglasstv.com" + (name.isEmpty() ? "" : " as \u201c" + name + "\u201d") + ".\n\n"
                          + "Sign in there to change when Snowglass turns on, reset it, or connect your booking calendar. "
                          + "To move it to another account, remove it there first. Its code is " + Remote.pairCodeShown(MainActivity.this) + "."
                        : "On your phone or computer, sign in at snowglasstv.com, choose Add TV and enter this code:\n\n"
                          + "        " + Remote.pairCodeShown(MainActivity.this) + "\n\nThis box confirms here once it's added.");
            }
        };
        render.run();
        poll[0] = new Runnable() {
            public void run() {
                if (!d.isShowing()) return;
                final boolean was = Remote.paired(MainActivity.this);
                new Thread(new Runnable() {
                    public void run() {
                        final boolean reload = Remote.syncConfig(MainActivity.this);
                        handler.post(new Runnable() {
                            public void run() {
                                render.run();
                                if (!was && Remote.paired(MainActivity.this))
                                    Toast.makeText(MainActivity.this, "Added at snowglasstv.com", Toast.LENGTH_LONG).show();
                                if (reload) remoteChanged(true);
                                if (d.isShowing()) handler.postDelayed(poll[0], 10000);
                            }
                        });
                    }
                }).start();
            }
        };
        d.setOnDismissListener(new DialogInterface.OnDismissListener() {
            public void onDismiss(DialogInterface dlg) { settingsOpen = false; handler.removeCallbacks(poll[0]); if (web != null) web.requestFocus(); }
        });
        d.show();
        handler.post(poll[0]);
    }

    private void showHint() {
        if (hint == null) return;
        handler.removeCallbacks(hideHint);
        hint.animate().cancel();
        hint.setAlpha(1f);
        handler.postDelayed(hideHint, 10000);
    }

    /** Remote buttons -> the key names the page listens for. */
    private static String jsKey(int code) {
        switch (code) {
            case KeyEvent.KEYCODE_DPAD_CENTER: case KeyEvent.KEYCODE_ENTER:
            case KeyEvent.KEYCODE_NUMPAD_ENTER: return "Enter";
            case KeyEvent.KEYCODE_DPAD_UP: return "ArrowUp";
            case KeyEvent.KEYCODE_DPAD_DOWN: return "ArrowDown";
            case KeyEvent.KEYCODE_DPAD_LEFT: return "ArrowLeft";
            case KeyEvent.KEYCODE_DPAD_RIGHT: return "ArrowRight";
            case KeyEvent.KEYCODE_MEDIA_PLAY_PAUSE: case KeyEvent.KEYCODE_MEDIA_PLAY:
            case KeyEvent.KEYCODE_MEDIA_PAUSE: case KeyEvent.KEYCODE_HEADSETHOOK: return "MediaPlayPause";
            case KeyEvent.KEYCODE_BACK: case KeyEvent.KEYCODE_ESCAPE: return "Escape";
            default: return null;
        }
    }

    /**
     * Remote buttons go straight to the page as key presses. Back leaves Snowglass unless the
     * page used it (closing the big webcam). Home is never touched, so guests can always leave.
     */
    @Override
    public boolean dispatchKeyEvent(KeyEvent e) {
        final String key = jsKey(e.getKeyCode());
        final boolean back = e.getKeyCode() == KeyEvent.KEYCODE_BACK;
        if (key == null) return super.dispatchKeyEvent(e);
        // Owner settings: hold OK for 3 seconds.
        if ("Enter".equals(key) && e.getAction() == KeyEvent.ACTION_DOWN && e.getRepeatCount() > 0) {
            if (!settingsOpen && e.getEventTime() - e.getDownTime() >= 3000) showSettings();
            return true;
        }
        if (e.getAction() != KeyEvent.ACTION_DOWN) return true;
        showHint();
        if (web == null || !loaded) { if (back) moveTaskToBack(true); return true; }
        if (back && e.getRepeatCount() > 0) return true;
        // Arrows and OK go to the page, which moves a highlight between its buttons.
        String js = "(function(){var t=document.activeElement&&document.activeElement!==document.documentElement"
                + "?document.activeElement:document.body;"
                + "var ev=new KeyboardEvent('keydown',{key:'" + key + "',bubbles:true,cancelable:true});"
                + "t.dispatchEvent(ev);t.dispatchEvent(new KeyboardEvent('keyup',{key:'" + key + "',bubbles:true}));"
                + "return ev.defaultPrevented;})()";
        web.evaluateJavascript(js, new ValueCallback<String>() {
            public void onReceiveValue(String handled) {
                if (back && !"true".equals(handled)) moveTaskToBack(true);
            }
        });
        return true;
    }

    @Override
    protected void onResume() {
        super.onResume();
        onScreen = true;
        if (!Remote.enabled(this)) { moveTaskToBack(true); return; }
        // Turned off from the menu, then opened again by hand: back on.
        if (Remote.guestPaused(this) && Remote.pausedAt(this) > 0 && System.currentTimeMillis() - Remote.pausedAt(this) > 60000) {
            Remote.resumeGuest(this);
            Toast.makeText(this, "Snowglass is back on: it will show when the TV turns on.", Toast.LENGTH_LONG).show();
        }
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_FULLSCREEN
                | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY
                | View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN | View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);
        if (web != null) { web.onResume(); web.resumeTimers(); web.requestFocus(); }
        Saver.hold(this);
        look.start();
        if (checkSetupOnResume && Setup.canAutoStart(this)) {
            checkSetupOnResume = false;
            Toast.makeText(this, "Done: Snowglass will open by itself when the TV turns on.", Toast.LENGTH_LONG).show();
        }
        showHint();
    }

    @Override
    protected void onPause() {
        // Stop the page (tour, webcam refresh, animation) while it's not on screen, so the box
        // stays quick for TV. It carries on from where it was when it comes back: no reload.
        if (web != null) { web.onPause(); web.pauseTimers(); }
        onScreen = false;
        look.stop();
        Saver.release(this);
        super.onPause();
    }

    @Override
    protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        setIntent(i);
        if (i != null && i.hasExtra(KeepService.EXTRA_MODE)) KeepService.setMode(this, i.getStringExtra(KeepService.EXTRA_MODE));
    }

    @Override
    protected void onDestroy() {
        handler.removeCallbacksAndMessages(null);
        if (current == this) current = null;
        onScreen = false;
        if (web != null) { web.destroy(); web = null; }
        super.onDestroy();
    }
}
