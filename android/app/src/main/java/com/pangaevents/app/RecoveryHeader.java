package com.pangaevents.app;

import android.content.Intent;
import android.view.View;

/** Binds the light recovery header (view_recovery_header). */
final class RecoveryHeader {
    private RecoveryHeader() {}

    static void bind(BaseActivity activity, View.OnClickListener back) {
        activity.findViewById(R.id.header_back).setOnClickListener(back);
        activity.findViewById(R.id.brand).setOnClickListener(v -> {
            activity.startActivity(new Intent(activity, LandingActivity.class).putExtra(LandingActivity.EXTRA_SHOW, true)
                .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP));
            activity.finish();
        });
        activity.bindLanguages(activity.findViewById(R.id.lang_sw), activity.findViewById(R.id.lang_en),
            activity.getColor(R.color.white), activity.getColor(R.color.fp_chip_muted), false);
    }
}
