package com.pangaevents.app;

import android.view.View;
import android.widget.TextView;

/** Binds the shared emerald account header (view_auth_header). */
final class AuthHeader {
    private AuthHeader() {}

    static void bind(BaseActivity activity, View.OnClickListener back) {
        activity.findViewById(R.id.header_back).setOnClickListener(back);
        TextView wordmark = activity.findViewById(R.id.header_wordmark);
        wordmark.setText(SignInActivity.wordmark(activity.getColor(R.color.wordmark_accent)));
        wordmark.setContentDescription(activity.getString(R.string.app_name));
        activity.bindLanguages(activity.findViewById(R.id.lang_sw), activity.findViewById(R.id.lang_en),
            activity.getColor(R.color.language_active), activity.getColor(R.color.white));
    }
}
