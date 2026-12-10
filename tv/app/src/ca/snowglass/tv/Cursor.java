package ca.snowglass.tv;

import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.graphics.Path;
import android.os.SystemClock;
import android.view.MotionEvent;
import android.view.View;

/**
 * A pointer the remote's arrows move around the screen; OK clicks whatever is under it.
 * It appears on the first arrow press and fades after a few seconds without one.
 */
final class Cursor extends View {
    private final Paint fill = new Paint(Paint.ANTI_ALIAS_FLAG), edge = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Path arrow = new Path();
    private float x = -1, y = -1, s = 1;
    private final Runnable fade = new Runnable() { public void run() { animate().alpha(0f).setDuration(400).start(); } };

    Cursor(Context c) {
        super(c);
        fill.setColor(0xFFFFFFFF);
        edge.setColor(0xFF0C1A2C);
        edge.setStyle(Paint.Style.STROKE);
        edge.setStrokeJoin(Paint.Join.ROUND);
        setAlpha(0f);
        setFocusable(false);
        setClickable(false);
    }

    boolean shown() { return getAlpha() > 0.5f; }

    private void unit() {
        s = Math.max(1f, getWidth() / 960f);
        arrow.reset();                       // classic pointer, tip at (0,0)
        float u = 2.2f * s;
        arrow.moveTo(0, 0); arrow.lineTo(0, 17 * u); arrow.lineTo(4.5f * u, 13 * u);
        arrow.lineTo(7.5f * u, 20 * u); arrow.lineTo(10.5f * u, 18.7f * u); arrow.lineTo(7.6f * u, 12 * u);
        arrow.lineTo(13 * u, 12 * u); arrow.close();
        edge.setStrokeWidth(2.2f * s);
        fill.setShadowLayer(6 * s, 0, 2 * s, 0x99000000);
        setLayerType(LAYER_TYPE_SOFTWARE, null);
    }

    void show() {
        if (x < 0) { x = getWidth() / 2f; y = getHeight() / 2f; }
        removeCallbacks(fade);
        animate().cancel();
        setAlpha(1f);
        postDelayed(fade, 5000);
        invalidate();
    }

    /** Arrow press: dx/dy are -1, 0 or 1; holding the arrow speeds it up. */
    void move(int dx, int dy, int repeat) {
        boolean was = shown();
        show();
        if (!was && repeat == 0) return;      // first press only brings it up
        float step = Math.min(12 + repeat * 5, 48) * s;
        x = Math.max(0, Math.min(getWidth() - 2, x + dx * step));
        y = Math.max(0, Math.min(getHeight() - 2, y + dy * step));
        invalidate();
    }

    /** OK: a tap at the pointer, sent to the page view. */
    void click(View target) {
        show();
        long t = SystemClock.uptimeMillis();
        MotionEvent d = MotionEvent.obtain(t, t, MotionEvent.ACTION_DOWN, x, y, 0);
        MotionEvent u = MotionEvent.obtain(t, t + 60, MotionEvent.ACTION_UP, x, y, 0);
        target.dispatchTouchEvent(d);
        target.dispatchTouchEvent(u);
        d.recycle(); u.recycle();
    }

    @Override protected void onSizeChanged(int w, int h, int ow, int oh) { unit(); }

    @Override protected void onDraw(Canvas c) {
        if (x < 0) return;
        c.save();
        c.translate(x, y);
        c.drawPath(arrow, fill);
        c.drawPath(arrow, edge);
        c.restore();
    }
}
