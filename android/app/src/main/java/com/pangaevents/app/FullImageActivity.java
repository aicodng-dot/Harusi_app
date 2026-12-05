package com.pangaevents.app;

import android.graphics.Color;
import android.os.Bundle;
import android.view.Gravity;
import android.widget.FrameLayout;
import android.widget.ImageButton;
import android.widget.ProgressBar;

/** "View Full Size": the original artwork at full resolution, zoomable. */
public class FullImageActivity extends BaseActivity {
    public static final String EXTRA_INDEX = "index";

    @Override
    protected boolean padHeaderForStatusBar() {
        return false;
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        Designs.Card card = Designs.CARDS[Math.max(0, Math.min(Designs.CARDS.length - 1, getIntent().getIntExtra(EXTRA_INDEX, 0)))];

        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.parseColor("#031B16"));
        ProgressBar spinner = new ProgressBar(this);
        spinner.setIndeterminateTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.bright)));
        root.addView(spinner, new FrameLayout.LayoutParams(Images.dp(this, 40), Images.dp(this, 40), Gravity.CENTER));

        ZoomImageView image = new ZoomImageView(this, null);
        image.setContentDescription(getString(R.string.landing_preview, card.name));
        root.addView(image, new FrameLayout.LayoutParams(FrameLayout.LayoutParams.MATCH_PARENT, FrameLayout.LayoutParams.MATCH_PARENT));

        ImageButton close = new ImageButton(this);
        close.setImageResource(R.drawable.ic_close);
        close.setImageTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.emerald)));
        close.setBackgroundResource(R.drawable.btn_icon_round);
        close.setContentDescription(getString(R.string.landing_close));
        int pad = Images.dp(this, 11);
        close.setPadding(pad, pad, pad, pad);
        close.setScaleType(ImageButton.ScaleType.FIT_CENTER);
        FrameLayout.LayoutParams closeParams = new FrameLayout.LayoutParams(Images.dp(this, 44), Images.dp(this, 44), Gravity.END | Gravity.TOP);
        closeParams.setMargins(0, Images.dp(this, 12), Images.dp(this, 12), 0);
        root.addView(close, closeParams);
        close.setOnClickListener(v -> finish());

        setContentView(root);
        // Original files reach 2400 x 3360; decode up to 2048 on the long side.
        Images.into(image, card.full(), 2048, bitmap -> spinner.setVisibility(android.view.View.GONE));
    }
}
