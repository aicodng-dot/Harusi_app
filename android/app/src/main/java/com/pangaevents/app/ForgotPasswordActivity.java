package com.pangaevents.app;

import android.content.Intent;
import android.graphics.Typeface;
import android.os.Bundle;
import android.text.SpannableStringBuilder;
import android.text.Spanned;
import android.text.style.ForegroundColorSpan;
import android.text.style.StyleSpan;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.TextView;

import org.json.JSONException;
import org.json.JSONObject;

/** Website "Forgot Password?" (reference_ui/11_forgot_password). */
public class ForgotPasswordActivity extends BaseActivity {
    private Forms.Field identifier;
    private Forms.Submit submit;
    private TextView alert;
    private View accepted;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_forgot_password);
        RecoveryHeader.bind(this, v -> backToLogin());

        identifier = new Forms.Field(findViewById(R.id.identifier_field), findViewById(R.id.identifier), findViewById(R.id.identifier_error));
        alert = findViewById(R.id.alert_error);
        accepted = findViewById(R.id.accepted);
        ((TextView) findViewById(R.id.submit_label)).setText(R.string.recovery_submit);
        submit = new Forms.Submit(findViewById(R.id.submit), findViewById(R.id.submit_spinner), findViewById(R.id.submit_label), getString(R.string.recovery_submitting));
        findViewById(R.id.submit).setOnClickListener(v -> attempt());
        identifier.input.setOnEditorActionListener((v, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_SEND) {
                attempt();
                return true;
            }
            return false;
        });

        // "Back to Login" with the link word bold, as on the website.
        TextView back = findViewById(R.id.back_login);
        String prefix = getString(R.string.recovery_back_prefix) + " ";
        SpannableStringBuilder text = new SpannableStringBuilder(prefix + getString(R.string.recovery_back_link));
        text.setSpan(new StyleSpan(Typeface.BOLD), prefix.length(), text.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        text.setSpan(new ForegroundColorSpan(getColor(R.color.fp_ink)), prefix.length(), text.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        back.setText(text);
        back.setOnClickListener(v -> backToLogin());
    }

    private void attempt() {
        if (submit.running()) {
            return;
        }
        identifier.clear();
        Forms.showAlert(alert, null);
        String value = identifier.text().trim();
        if (value.isEmpty()) {
            identifier.fail(getString(R.string.recovery_identifier_required));
            identifier.input.requestFocus();
            return;
        }
        if (!submit.start()) {
            return;
        }
        hideKeyboard();
        JSONObject body = new JSONObject();
        try {
            body.put("identifier", value);
        } catch (JSONException ignored) {
            // A plain string cannot fail.
        }
        ApiClient.post(this, "api/v1/customer/forgot-password", body, null, result -> {
            submit.stop();
            if (result.ok()) {
                ((TextView) findViewById(R.id.accepted_title)).setText(result.message());
                ((TextView) findViewById(R.id.accepted_hint)).setText(result.data().optString("hint"));
                accepted.setVisibility(View.VISIBLE);
                ((TextView) findViewById(R.id.submit_label)).setText(R.string.recovery_resend);
                submit = new Forms.Submit(findViewById(R.id.submit), findViewById(R.id.submit_spinner), findViewById(R.id.submit_label), getString(R.string.recovery_submitting));
                accepted.announceForAccessibility(result.message());
                return;
            }
            String fieldError = result.fieldError("identifier");
            if (fieldError != null) {
                accepted.setVisibility(View.GONE);
                identifier.fail(fieldError);
                return;
            }
            Forms.showAlert(alert, failureMessage(result, R.string.recovery_throttled, R.string.recovery_throttled_generic, R.string.app_server_error));
        });
    }

    private void backToLogin() {
        Intent intent = new Intent(this, SignInActivity.class).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        String value = identifier == null ? "" : identifier.text().trim();
        if (!value.isEmpty()) {
            intent.putExtra(EXTRA_IDENTIFIER, value);
        }
        startActivity(intent);
        finish();
    }

    @Override
    protected boolean onBack() {
        backToLogin();
        return true;
    }
}
