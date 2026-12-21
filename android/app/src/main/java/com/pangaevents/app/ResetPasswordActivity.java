package com.pangaevents.app;

import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.ImageView;
import android.widget.TextView;

import org.json.JSONException;
import org.json.JSONObject;

import java.util.List;

/**
 * Website "Reset Your Password" (reference_ui/reset_password), opened from the
 * emailed link https://host/reset-password/{token}?email=... when the app handles it.
 */
public class ResetPasswordActivity extends BaseActivity {
    private String token;
    private String email;
    private Forms.Field password;
    private Forms.Field confirm;
    private Forms.Submit submit;
    private TextView alert;
    private boolean linkValid;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_reset_password);
        RecoveryHeader.bind(this, v -> backToLogin(null));

        Uri link = getIntent().getData();
        List<String> segments = link == null ? null : link.getPathSegments();
        token = segments != null && segments.size() == 2 && "reset-password".equals(segments.get(0)) ? segments.get(1) : "";
        String queryEmail = link == null ? null : link.getQueryParameter("email");
        email = queryEmail == null || queryEmail.length() > 255 ? "" : queryEmail;
        if (link != null && savedInstanceState == null) {
            String lang = link.getQueryParameter("lang");
            if (Lang.SW.equals(lang) || Lang.EN.equals(lang)) {
                if (!lang.equals(Lang.current(this))) {
                    Lang.set(this, lang);
                    recreate();
                    return;
                }
            }
        }

        EditText passwordInput = findViewById(R.id.password);
        EditText confirmInput = findViewById(R.id.confirm);
        password = new Forms.Field(findViewById(R.id.password_field), passwordInput, findViewById(R.id.password_error));
        confirm = new Forms.Field(findViewById(R.id.confirm_field), confirmInput, findViewById(R.id.confirm_error));
        Forms.bindPasswordToggle((ImageButton) findViewById(R.id.password_toggle), passwordInput, getString(R.string.reset_show_password), getString(R.string.reset_hide_password));
        Forms.bindPasswordToggle((ImageButton) findViewById(R.id.confirm_toggle), confirmInput, getString(R.string.reset_show_confirm), getString(R.string.reset_hide_confirm));
        alert = findViewById(R.id.alert_error);
        TextView back = findViewById(R.id.back_login);
        back.setOnClickListener(v -> backToLogin(null));
        confirmInput.setOnEditorActionListener((v, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_DONE) {
                attempt();
                return true;
            }
            return false;
        });
        findViewById(R.id.submit).setOnClickListener(v -> {
            if (linkValid) {
                attempt();
            } else {
                startActivity(new Intent(this, ForgotPasswordActivity.class));
                finish();
            }
        });
        checkLink();
    }

    /** The website renders one generic invalid state for any bad, used or expired link. */
    private void checkLink() {
        if (token.isEmpty() || email.isEmpty()) {
            show(false, 60);
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("token", token);
            body.put("email", email);
        } catch (JSONException ignored) {
            // Plain strings cannot fail.
        }
        ApiClient.post(this, "api/v1/customer/reset-password/status", body, null, result -> {
            if (result.ok()) {
                show(result.data().optBoolean("valid"), result.data().optInt("expire_minutes", 60));
                return;
            }
            // Cannot check right now: show the form; the reset itself re-validates the link.
            show(true, 60);
            Forms.showAlert(alert, failureMessage(result, R.string.reset_throttled, R.string.reset_throttled_generic, R.string.app_server_error));
        });
    }

    private void show(boolean valid, int minutes) {
        linkValid = valid;
        findViewById(R.id.checking).setVisibility(View.GONE);
        findViewById(R.id.content).setVisibility(View.VISIBLE);
        ImageView badgeIcon = findViewById(R.id.badge_icon);
        TextView heading = findViewById(R.id.heading);
        TextView intro = findViewById(R.id.intro);
        TextView label = findViewById(R.id.submit_label);
        if (valid) {
            heading.setText(R.string.reset_heading);
            intro.setText(R.string.reset_intro);
            label.setText(R.string.reset_submit);
            findViewById(R.id.submit_arrow).setVisibility(View.GONE);
            submit = new Forms.Submit(findViewById(R.id.submit), findViewById(R.id.submit_spinner), label, getString(R.string.reset_submitting));
        } else {
            findViewById(R.id.badge).setBackgroundResource(R.drawable.bg_reset_badge_invalid);
            badgeIcon.setImageResource(R.drawable.ic_reset_broken);
            badgeIcon.setImageTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.fp_invalid)));
            heading.setText(R.string.reset_invalid_heading);
            intro.setText(getString(R.string.reset_invalid_body, String.valueOf(minutes)));
            findViewById(R.id.form).setVisibility(View.GONE);
            label.setText(R.string.reset_request_new);
            findViewById(R.id.submit_arrow).setVisibility(View.VISIBLE);
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            heading.setAccessibilityHeading(true);
        }
    }

    private void attempt() {
        if (submit == null || submit.running()) {
            return;
        }
        password.clear();
        confirm.clear();
        Forms.showAlert(alert, null);
        String first = password.text();
        String second = confirm.text();
        boolean valid = true;
        if (first.isEmpty()) {
            password.fail(getString(R.string.reset_password_required));
            valid = false;
        } else if (!FormRules.validNewPassword(first)) {
            password.fail(getString(first.length() < FormRules.PASSWORD_MIN ? R.string.reset_password_min : R.string.register_password_error));
            valid = false;
        }
        if (second.isEmpty()) {
            confirm.fail(getString(R.string.reset_confirm_required));
            valid = false;
        } else if (valid && !first.equals(second)) {
            confirm.fail(getString(R.string.reset_password_mismatch));
            valid = false;
        }
        if (!valid) {
            Forms.showAlert(alert, getString(R.string.reset_check_fields));
            (password.container.isSelected() ? password.input : confirm.input).requestFocus();
            return;
        }
        if (!submit.start()) {
            return;
        }
        hideKeyboard();
        JSONObject body = new JSONObject();
        try {
            body.put("token", token);
            body.put("email", email);
            body.put("password", first);
            body.put("password_confirmation", second);
        } catch (JSONException ignored) {
            // Plain strings cannot fail.
        }
        ApiClient.post(this, "api/v1/customer/reset-password", body, null, result -> {
            if (result.ok()) {
                // Like the website: a reset never signs in; return to Log In with the success notice.
                SessionStore.clear(this);
                backToLogin(result.message());
                return;
            }
            submit.stop();
            if (result.fieldError("link") != null) {
                show(false, 60);
                return;
            }
            String passwordError = result.fieldError("password");
            if (passwordError != null) {
                if (passwordError.equals(getString(R.string.reset_password_mismatch))) {
                    confirm.fail(passwordError);
                } else {
                    password.fail(passwordError);
                }
                Forms.showAlert(alert, getString(R.string.reset_check_fields));
                return;
            }
            String formError = result.fieldError("form");
            Forms.showAlert(alert, formError != null ? formError
                : failureMessage(result, R.string.reset_throttled, R.string.reset_throttled_generic, R.string.reset_unexpected_error));
        });
    }

    private void backToLogin(String status) {
        Intent intent = new Intent(this, SignInActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        if (status != null) {
            intent.putExtra(EXTRA_STATUS, status).putExtra(EXTRA_IDENTIFIER, email);
        }
        startActivity(intent);
        finish();
    }

    @Override
    protected boolean onBack() {
        backToLogin(null);
        return true;
    }
}
