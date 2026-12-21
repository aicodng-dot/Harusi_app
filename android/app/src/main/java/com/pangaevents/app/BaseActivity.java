package com.pangaevents.app;

import android.content.ActivityNotFoundException;
import android.content.Context;
import android.content.Intent;
import android.graphics.Insets;
import android.graphics.Paint;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowInsets;
import android.view.inputmethod.InputMethodManager;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.ComponentActivity;
import androidx.activity.OnBackPressedCallback;

/** Shared behaviour: chosen language, language switch, links and API failure wording. */
public abstract class BaseActivity extends ComponentActivity {
    public static final String EXTRA_DESIGN = "design";
    public static final String EXTRA_STATUS = "status";
    public static final String EXTRA_ERROR = "error";
    public static final String EXTRA_IDENTIFIER = "identifier";

    @Override
    protected void attachBaseContext(Context base) {
        super.attachBaseContext(Lang.wrap(base));
    }

    /**
     * The back key, the back button and the back gesture (Android 13+ no longer calls onBackPressed for
     * gestures) all arrive here through the AndroidX dispatcher, on every Android version the app supports.
     */
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                if (onBack()) {
                    return;
                }
                // Not handled by the screen: the system's usual back (close, or leave the app from its first screen).
                setEnabled(false);
                getOnBackPressedDispatcher().onBackPressed();
                setEnabled(true);
            }
        });
    }

    /** A screen's own back step; return false to let the usual back happen. */
    protected boolean onBack() {
        return false;
    }

    /**
     * Android 15+ draws apps edge to edge. Like the website's safe-area padding, the
     * header grows under the status bar and the screen stops above the navigation bar
     * and the keyboard.
     */
    @Override
    public void onContentChanged() {
        super.onContentChanged();
        if (Build.VERSION.SDK_INT < 35) {
            return;
        }
        ViewGroup content = findViewById(android.R.id.content);
        View root = content.getChildCount() == 0 ? null : content.getChildAt(0);
        if (root == null) {
            return;
        }
        View header = padHeaderForStatusBar() && root instanceof ViewGroup && ((ViewGroup) root).getChildCount() > 0
            ? ((ViewGroup) root).getChildAt(0) : root;
        final int headerTop = header.getPaddingTop();
        final int rootTop = root.getPaddingTop();
        final int rootBottom = root.getPaddingBottom();
        final int rootLeft = root.getPaddingLeft();
        final int rootRight = root.getPaddingRight();
        root.setOnApplyWindowInsetsListener((v, insets) -> {
            Insets bars = insets.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout());
            Insets ime = insets.getInsets(WindowInsets.Type.ime());
            if (header == root) {
                root.setPadding(rootLeft + bars.left, rootTop + bars.top, rootRight + bars.right, rootBottom + Math.max(bars.bottom, ime.bottom));
            } else {
                header.setPadding(header.getPaddingLeft(), headerTop + bars.top, header.getPaddingRight(), header.getPaddingBottom());
                root.setPadding(rootLeft + bars.left, rootTop, rootRight + bars.right, rootBottom + Math.max(bars.bottom, ime.bottom));
            }
            return WindowInsets.CONSUMED;
        });
        root.requestApplyInsets();
    }

    /** False for full-screen overlays, which pad as a whole. */
    protected boolean padHeaderForStatusBar() {
        return true;
    }

    /** Website buttons centre the icon together with the label; drawableStart alone pins it left. */
    protected static void centerIcon(TextView button) {
        button.addOnLayoutChangeListener((v, l, t, r, b, ol, ot, or, ob) -> {
            android.graphics.drawable.Drawable icon = button.getCompoundDrawablesRelative()[0];
            if (icon == null || r - l == 0) return;
            float text = button.getPaint().measureText(button.getText().toString());
            int content = Math.round(text) + icon.getBounds().width() + button.getCompoundDrawablePadding();
            int side = Math.max(Images.dp(button.getContext(), 8), (r - l - content) / 2);
            if (button.getPaddingStart() != side) {
                button.setPaddingRelative(side, button.getPaddingTop(), side, button.getPaddingBottom());
            }
        });
    }

    /** SW / EN switch: highlights the current language and re-creates the screen on change. */
    protected void bindLanguages(TextView sw, TextView en, int activeColor, int idleColor) {
        bindLanguages(sw, en, activeColor, idleColor, true);
    }

    protected void bindLanguages(TextView sw, TextView en, int activeColor, int idleColor, boolean underlineActive) {
        String current = Lang.current(this);
        styleLanguage(sw, Lang.SW.equals(current), activeColor, idleColor, underlineActive);
        styleLanguage(en, Lang.EN.equals(current), activeColor, idleColor, underlineActive);
        sw.setOnClickListener(v -> switchLanguage(Lang.SW));
        en.setOnClickListener(v -> switchLanguage(Lang.EN));
    }

    protected void styleLanguage(TextView view, boolean active, int activeColor, int idleColor, boolean underlineActive) {
        view.setTextColor(active ? activeColor : idleColor);
        view.setSelected(active);
        if (active && underlineActive) {
            view.setPaintFlags(view.getPaintFlags() | Paint.UNDERLINE_TEXT_FLAG);
        } else {
            view.setPaintFlags(view.getPaintFlags() & ~Paint.UNDERLINE_TEXT_FLAG);
        }
        view.setContentDescription(view.getText() + (active ? " ✓" : ""));
    }

    protected void switchLanguage(String code) {
        if (code.equals(Lang.current(this))) {
            return;
        }
        Lang.set(this, code);
        recreate();
    }

    protected static void underline(TextView view) {
        view.setPaintFlags(view.getPaintFlags() | Paint.UNDERLINE_TEXT_FLAG);
    }

    /** Website-only documents (privacy policy, terms) open in the browser, in the current language. */
    protected void openWebsite(String path) {
        Uri uri = Uri.parse(BuildConfig.API_BASE_URL + path).buildUpon().appendQueryParameter("lang", Lang.current(this)).build();
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, R.string.app_open_browser_failed, Toast.LENGTH_LONG).show();
        }
    }

    protected void hideKeyboard() {
        View focus = getCurrentFocus();
        if (focus != null) {
            ((InputMethodManager) getSystemService(INPUT_METHOD_SERVICE)).hideSoftInputFromWindow(focus.getWindowToken(), 0);
        }
    }

    /**
     * Words for a failed call that has no field errors: network, throttling and
     * server failures get app wording; otherwise the backend's localized message.
     */
    protected String failureMessage(ApiClient.Result result, int throttledRes, int throttledGenericRes, int unexpectedRes) {
        if (result.networkFailure()) {
            return getString(R.string.app_network_error);
        }
        if (result.throttled()) {
            return result.retryAfterSeconds > 0
                ? getString(throttledRes, String.valueOf(result.retryAfterSeconds))
                : getString(throttledGenericRes);
        }
        if (result.serverError() || result.message().isEmpty()) {
            return getString(unexpectedRes);
        }
        return result.message();
    }

    /** Signs out locally and returns to Sign In with the session-ended notice. */
    protected void sessionEnded() {
        SessionStore.clear(this);
        Intent intent = new Intent(this, SignInActivity.class)
            .putExtra(EXTRA_ERROR, getString(R.string.app_session_expired))
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        startActivity(intent);
        finish();
    }
}
