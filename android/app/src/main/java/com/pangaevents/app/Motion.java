package com.pangaevents.app;

import android.animation.ValueAnimator;
import android.content.Context;
import android.os.Build;
import android.provider.Settings;

/** prefers-reduced-motion: honour the system animation scale and "Remove animations". */
public final class Motion {
    private Motion() {}

    public static boolean enabled(Context context) {
        if (Build.VERSION.SDK_INT >= 26 && !ValueAnimator.areAnimatorsEnabled()) {
            return false;
        }
        float scale = Settings.Global.getFloat(context.getContentResolver(), Settings.Global.ANIMATOR_DURATION_SCALE, 1f);
        return scale > 0f;
    }
}
