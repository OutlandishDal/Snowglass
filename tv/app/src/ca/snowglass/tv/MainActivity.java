package ca.snowglass.tv;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Color;
import android.os.Bundle;
import android.os.Handler;
import android.view.KeyEvent;
import android.view.View;
import android.webkit.ValueCallback;
import android.view.WindowManager;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;

/** Full-screen Snowglass in the box's own Chrome WebView. */
public class MainActivity extends Activity {
    static final String URL = "https://outlandishdal.github.io/Snowglass/tv.html";
    private WebView web;
    private final Handler handler = new Handler();
    private final Runnable retry = new Runnable() {
        public void run() { if (web != null) web.loadUrl(URL); }
    };

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        web = new WebView(this);
        web.setBackgroundColor(Color.BLACK);
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) { return false; }
            @Override
            public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                // No network yet (e.g. right after boot): try again in 20 s.
                if (r.isForMainFrame()) { handler.removeCallbacks(retry); handler.postDelayed(retry, 20000); }
            }
        });
        web.setFocusable(true);
        web.setFocusableInTouchMode(true);
        setContentView(web);
        web.requestFocus();
        web.loadUrl(URL);
        KeepService.start(this);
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
     * Hand remote buttons straight to the page as key presses (the WebView would otherwise move
     * focus between buttons, or drop media keys). Back closes Snowglass unless the page used it
     * (e.g. to close the big webcam).
     */
    @Override
    public boolean dispatchKeyEvent(KeyEvent e) {
        final String key = jsKey(e.getKeyCode());
        if (key == null || web == null) return super.dispatchKeyEvent(e);
        if (e.getAction() != KeyEvent.ACTION_DOWN) return true;
        final boolean back = e.getKeyCode() == KeyEvent.KEYCODE_BACK;
        if (back && e.getRepeatCount() > 0) return true;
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
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_FULLSCREEN
                | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY
                | View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN | View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);
        if (web != null) { web.onResume(); web.resumeTimers(); }
    }

    @Override
    protected void onPause() {
        // Stop the page's timers (tour, webcam refresh, animation) while Snowglass is not on screen,
        // so it doesn't slow the box down when you're watching TV.
        if (web != null) { web.onPause(); web.pauseTimers(); }
        super.onPause();
    }

    @Override
    protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        // Brought back to the front after a long time away: refresh so data is current.
        if (web != null && i != null && i.getBooleanExtra("reload", false)) web.reload();
    }

    @Override
    protected void onDestroy() {
        handler.removeCallbacks(retry);
        if (web != null) { web.destroy(); web = null; }
        super.onDestroy();
    }
}
