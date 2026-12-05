package com.pangaevents.app;

import android.content.Intent;
import android.os.Bundle;
import android.view.GestureDetector;
import android.view.KeyEvent;
import android.view.MotionEvent;
import android.view.animation.DecelerateInterpolator;
import android.widget.ImageView;
import android.widget.TextView;

/** The website design dialog: one sample at full preview size, browsable in a loop. */
public class DesignPreviewActivity extends BaseActivity {
    public static final String EXTRA_INDEX = "index";

    private int index;
    private ImageView image;
    private boolean motion;

    @Override
    protected boolean padHeaderForStatusBar() {
        return false;
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_design_preview);
        motion = Motion.enabled(this);
        index = savedInstanceState != null ? savedInstanceState.getInt(EXTRA_INDEX) : getIntent().getIntExtra(EXTRA_INDEX, 0);
        image = findViewById(R.id.image);
        image.setClipToOutline(true);

        int screenHeight = getResources().getDisplayMetrics().heightPixels;
        image.setMaxHeight(Math.min(Math.round(screenHeight * 0.62f), Images.dp(this, 656)));

        findViewById(R.id.backdrop).setOnClickListener(v -> finish());
        findViewById(R.id.close).setOnClickListener(v -> finish());
        findViewById(R.id.previous).setOnClickListener(v -> move(-1));
        findViewById(R.id.next).setOnClickListener(v -> move(1));
        findViewById(R.id.use).setOnClickListener(v -> use());
        findViewById(R.id.full_size).setOnClickListener(v ->
            startActivity(new Intent(this, FullImageActivity.class).putExtra(FullImageActivity.EXTRA_INDEX, index)));

        // Swipe the artwork to move between designs (touch equivalent of the arrow keys).
        GestureDetector swipe = new GestureDetector(this, new GestureDetector.SimpleOnGestureListener() {
            @Override
            public boolean onDown(MotionEvent e) {
                return true;
            }

            @Override
            public boolean onFling(MotionEvent start, MotionEvent end, float vx, float vy) {
                if (start == null || Math.abs(vx) < Math.abs(vy) || Math.abs(end.getX() - start.getX()) < Images.dp(DesignPreviewActivity.this, 40)) {
                    return false;
                }
                move(vx < 0 ? 1 : -1);
                return true;
            }

            @Override
            public boolean onSingleTapUp(MotionEvent e) {
                findViewById(R.id.full_size).performClick();
                return true;
            }
        });
        findViewById(R.id.stage).setOnTouchListener((v, event) -> swipe.onTouchEvent(event));
        show(0);
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        outState.putInt(EXTRA_INDEX, index);
    }

    @Override
    public boolean onKeyDown(int keyCode, KeyEvent event) {
        if (keyCode == KeyEvent.KEYCODE_DPAD_LEFT || keyCode == KeyEvent.KEYCODE_DPAD_RIGHT) {
            move(keyCode == KeyEvent.KEYCODE_DPAD_LEFT ? -1 : 1);
            return true;
        }
        return super.onKeyDown(keyCode, event);
    }

    private void move(int direction) {
        index = (index + direction + Designs.CARDS.length) % Designs.CARDS.length;
        show(direction);
    }

    private void show(int direction) {
        Designs.Card card = Designs.CARDS[index];
        ((TextView) findViewById(R.id.title)).setText(card.name);
        image.setContentDescription(getString(R.string.landing_preview, card.name) + " · " + occasion(card.occasion));
        int maxSide = Math.max(getResources().getDisplayMetrics().widthPixels, Math.round(getResources().getDisplayMetrics().heightPixels * 0.62f));
        image.setImageDrawable(null);
        Images.into(image, card.full(), maxSide, bitmap -> {
            if (motion && direction != 0) {
                image.setAlpha(0f);
                image.setTranslationX(Images.dp(this, 16) * direction);
                image.animate().alpha(1f).translationX(0f).setDuration(220).setInterpolator(new DecelerateInterpolator()).start();
            }
        });
        findViewById(R.id.use).setContentDescription(getString(R.string.landing_use) + " · " + card.name);
    }

    private String occasion(String key) {
        switch (key) {
            case "send_offs": return getString(R.string.landing_send_offs);
            case "kitchen": return getString(R.string.landing_kitchen);
            case "ladies_gala": return getString(R.string.landing_ladies_gala);
            default: return getString(R.string.landing_weddings);
        }
    }

    private void use() {
        String slug = Designs.CARDS[index].slug;
        if (SessionStore.token(this) == null) {
            startActivity(new Intent(this, RegisterActivity.class).putExtra(EXTRA_DESIGN, slug));
            finish();
            return;
        }
        LandingActivity.chooseSignedIn(this, slug);
    }

    @Override
    public void finish() {
        super.finish();
        overridePendingTransition(0, android.R.anim.fade_out);
    }
}
