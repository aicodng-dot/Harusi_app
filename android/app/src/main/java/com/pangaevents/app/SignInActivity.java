package com.pangaevents.app;

import android.content.Intent;
import android.os.Bundle;
import android.text.SpannableStringBuilder;
import android.text.Spanned;
import android.text.style.ForegroundColorSpan;
import android.view.inputmethod.EditorInfo;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.ProgressBar;
import android.widget.TextView;

import org.json.JSONException;
import org.json.JSONObject;

/** Website "Log in to your account" (reference_ui/03_login) for the customer app. */
public class SignInActivity extends BaseActivity {
    private Forms.Field identifier;
    private Forms.Field password;
    private Forms.Submit submit;
    private CheckBox remember;
    private TextView alertError;
    private TextView alertStatus;
    private String design;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_sign_in);
        design = validDesign(getIntent().getStringExtra(EXTRA_DESIGN));

        AuthHeader.bind(this, v -> backToLanding());
        identifier = new Forms.Field(findViewById(R.id.identifier_field), findViewById(R.id.identifier), findViewById(R.id.identifier_error));
        password = new Forms.Field(findViewById(R.id.password_field), findViewById(R.id.password), findViewById(R.id.password_error));
        remember = findViewById(R.id.remember);
        alertError = findViewById(R.id.alert_error);
        alertStatus = findViewById(R.id.alert_status);
        submit = new Forms.Submit(findViewById(R.id.submit), findViewById(R.id.submit_spinner), findViewById(R.id.submit_label), getString(R.string.login_signing_in));

        Forms.bindPasswordToggle((ImageButton) findViewById(R.id.password_toggle), (EditText) findViewById(R.id.password),
            getString(R.string.login_show_password), getString(R.string.login_hide_password));
        TextView forgot = findViewById(R.id.forgot);
        TextView register = findViewById(R.id.register);
        underline(forgot);
        underline(register);
        forgot.setOnClickListener(v -> startActivity(new Intent(this, ForgotPasswordActivity.class)));
        register.setOnClickListener(v -> {
            startActivity(new Intent(this, RegisterActivity.class).putExtra(EXTRA_DESIGN, design));
            finish();
        });
        findViewById(R.id.submit).setOnClickListener(v -> attempt());
        password.input.setOnEditorActionListener((v, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_DONE) {
                attempt();
                return true;
            }
            return false;
        });

        Intent intent = getIntent();
        if (savedInstanceState == null && intent.getStringExtra(EXTRA_IDENTIFIER) != null) {
            identifier.input.setText(intent.getStringExtra(EXTRA_IDENTIFIER));
        }
        Forms.showAlert(alertStatus, intent.getStringExtra(EXTRA_STATUS));
        Forms.showAlert(alertError, intent.getStringExtra(EXTRA_ERROR));
    }

    private void attempt() {
        if (submit.running()) {
            return;
        }
        identifier.clear();
        password.clear();
        Forms.showAlert(alertError, null);
        Forms.showAlert(alertStatus, null);

        boolean valid = true;
        if (FormRules.blank(identifier.text())) {
            identifier.fail(getString(R.string.login_identifier_required));
            valid = false;
        }
        if (password.text().isEmpty()) {
            password.fail(getString(R.string.login_password_required));
            valid = false;
        }
        if (!valid) {
            (identifier.container.isSelected() ? identifier.input : password.input).requestFocus();
            return;
        }
        if (!submit.start()) {
            return;
        }
        hideKeyboard();

        JSONObject body = new JSONObject();
        try {
            body.put("identifier", identifier.text().trim());
            body.put("password", password.text());
            body.put("device_name", Forms.deviceName());
            if (design != null) {
                body.put("design", design);
            }
        } catch (JSONException ignored) {
            // Plain string values cannot fail.
        }
        ApiClient.post(this, "api/v1/customer/login", body, null, result -> {
            if (result.ok()) {
                Account.signedIn(this, result, remember.isChecked());
                return;
            }
            submit.stop();
            if (result.unauthenticated()) {
                identifier.fail(null);
                password.fail(null);
                password.input.setText("");
                Forms.showAlert(alertError, result.message().isEmpty() ? getString(R.string.login_invalid_credentials) : result.message());
                return;
            }
            String identifierError = result.fieldError("identifier");
            String passwordError = result.fieldError("password");
            if (identifierError != null || passwordError != null) {
                if (identifierError != null) identifier.fail(identifierError);
                if (passwordError != null) password.fail(passwordError);
                return;
            }
            Forms.showAlert(alertError, failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.login_unexpected_error));
        });
    }

    private void backToLanding() {
        startActivity(new Intent(this, LandingActivity.class).putExtra(LandingActivity.EXTRA_SHOW, true)
            .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP));
        finish();
    }

    @Override
    protected boolean onBack() {
        backToLanding();
        return true;
    }

    static String validDesign(String design) {
        return design != null && Designs.isValidChoice(design) ? design : null;
    }

    /** "Panga" white + "Events" gold, as in the website wordmark. */
    static CharSequence wordmark(int accent) {
        SpannableStringBuilder text = new SpannableStringBuilder("PangaEvents");
        text.setSpan(new ForegroundColorSpan(accent), 5, 11, Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        return text;
    }
}
