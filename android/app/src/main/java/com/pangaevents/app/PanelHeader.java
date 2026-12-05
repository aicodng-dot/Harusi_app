package com.pangaevents.app;

import android.content.Intent;
import android.widget.TextView;

/** Binds the brand header used by the panel screens (register, artwork) and the landing page. */
final class PanelHeader {
    private PanelHeader() {}

    static void bind(BaseActivity activity) {
        TextView wordmark = activity.findViewById(R.id.brand_wordmark);
        wordmark.setText(SignInActivity.wordmark(activity.getColor(R.color.bright)));
        activity.findViewById(R.id.brand).setOnClickListener(v -> {
            if (!(activity instanceof LandingActivity)) {
                activity.startActivity(new Intent(activity, LandingActivity.class).putExtra(LandingActivity.EXTRA_SHOW, true)
                    .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP));
                activity.finish();
            }
        });
        activity.bindLanguages(activity.findViewById(R.id.lang_sw), activity.findViewById(R.id.lang_en),
            activity.getColor(R.color.bright), activity.getColor(R.color.white));
    }
}
