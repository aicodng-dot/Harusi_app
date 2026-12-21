package com.pangaevents.app;

import android.content.Context;
import android.graphics.Matrix;
import android.graphics.RectF;
import android.graphics.drawable.Drawable;
import android.util.AttributeSet;
import android.view.GestureDetector;
import android.view.MotionEvent;
import android.view.ScaleGestureDetector;
import android.widget.ImageView;

/** Full-size artwork viewer: fit to screen, pinch or double-tap to zoom, drag to pan. */
public class ZoomImageView extends ImageView {
    private static final float MAX_ZOOM = 4f;

    private final Matrix matrix = new Matrix();
    private final ScaleGestureDetector scaler;
    private final GestureDetector gestures;
    private float fitScale = 1f;

    public ZoomImageView(Context context) {
        this(context, null);
    }

    public ZoomImageView(Context context, AttributeSet attrs) {
        super(context, attrs);
        setScaleType(ScaleType.MATRIX);
        scaler = new ScaleGestureDetector(context, new ScaleGestureDetector.SimpleOnScaleGestureListener() {
            @Override
            public boolean onScale(ScaleGestureDetector detector) {
                zoomBy(detector.getScaleFactor(), detector.getFocusX(), detector.getFocusY());
                return true;
            }
        });
        gestures = new GestureDetector(context, new GestureDetector.SimpleOnGestureListener() {
            @Override
            public boolean onScroll(MotionEvent e1, MotionEvent e2, float dx, float dy) {
                matrix.postTranslate(-dx, -dy);
                clamp();
                return true;
            }

            @Override
            public boolean onDoubleTap(MotionEvent e) {
                if (currentScale() > fitScale * 1.05f) {
                    fit();
                } else {
                    zoomBy(2.5f, e.getX(), e.getY());
                }
                return true;
            }
        });
    }

    @Override
    public void setImageDrawable(Drawable drawable) {
        super.setImageDrawable(drawable);
        post(this::fit);
    }

    @Override
    protected void onSizeChanged(int w, int h, int oldw, int oldh) {
        super.onSizeChanged(w, h, oldw, oldh);
        fit();
    }

    @Override
    public boolean onTouchEvent(MotionEvent event) {
        scaler.onTouchEvent(event);
        gestures.onTouchEvent(event);
        return true;
    }

    public void fit() {
        Drawable drawable = getDrawable();
        if (drawable == null || getWidth() == 0) return;
        float dw = drawable.getIntrinsicWidth();
        float dh = drawable.getIntrinsicHeight();
        fitScale = Math.min(getWidth() / dw, getHeight() / dh);
        matrix.setScale(fitScale, fitScale);
        matrix.postTranslate((getWidth() - dw * fitScale) / 2f, (getHeight() - dh * fitScale) / 2f);
        setImageMatrix(matrix);
    }

    private void zoomBy(float factor, float x, float y) {
        float target = Math.max(fitScale, Math.min(fitScale * MAX_ZOOM, currentScale() * factor));
        float applied = target / currentScale();
        matrix.postScale(applied, applied, x, y);
        clamp();
    }

    private float currentScale() {
        float[] values = new float[9];
        matrix.getValues(values);
        return values[Matrix.MSCALE_X];
    }

    /** Keeps the image covering the view when larger, centred when smaller. */
    private void clamp() {
        Drawable drawable = getDrawable();
        if (drawable == null) return;
        RectF bounds = new RectF(0, 0, drawable.getIntrinsicWidth(), drawable.getIntrinsicHeight());
        matrix.mapRect(bounds);
        float dx = 0;
        float dy = 0;
        if (bounds.width() <= getWidth()) dx = (getWidth() - bounds.width()) / 2f - bounds.left;
        else if (bounds.left > 0) dx = -bounds.left;
        else if (bounds.right < getWidth()) dx = getWidth() - bounds.right;
        if (bounds.height() <= getHeight()) dy = (getHeight() - bounds.height()) / 2f - bounds.top;
        else if (bounds.top > 0) dy = -bounds.top;
        else if (bounds.bottom < getHeight()) dy = getHeight() - bounds.bottom;
        matrix.postTranslate(dx, dy);
        setImageMatrix(matrix);
    }
}
