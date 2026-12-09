package ca.snowglass.tv;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Color;
import android.os.Bundle;
import android.os.Handler;
import android.view.View;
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
        setContentView(web);
        web.loadUrl(URL);
        KeepService.start(this);
    }

    @Override
    protected void onResume() {
        super.onResume();
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_FULLSCREEN
                | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY
                | View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN | View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);
        if (web != null) web.onResume();
    }

    @Override
    protected void onPause() {
        if (web != null) web.onPause();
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
