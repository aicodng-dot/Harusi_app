package com.pangaevents.app;

import android.content.Intent;
import android.os.Bundle;
import android.text.SpannableStringBuilder;
import android.text.Spanned;
import android.text.TextPaint;
import android.text.method.LinkMovementMethod;
import android.text.style.ClickableSpan;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.ImageView;
import android.widget.TextView;

import org.json.JSONException;
import org.json.JSONObject;

/** Website "Create a New Account" (landing/register.blade.php): name, email, password, terms. */
public class RegisterActivity extends BaseActivity {
    private Forms.Field name;
    private Forms.Field email;
    private Forms.Field password;
    private Forms.Submit submit;
    private CheckBox terms;
    private TextView termsError;
    private TextView alert;
    private String design;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_register);
        design = SignInActivity.validDesign(getIntent().getStringExtra(EXTRA_DESIGN));
        PanelHeader.bind(this);

        EditText nameInput = findViewById(R.id.name);
        EditText emailInput = findViewById(R.id.email);
        EditText passwordInput = findViewById(R.id.password);
        name = new Forms.Field(nameInput, nameInput, findViewById(R.id.name_error));
        email = new Forms.Field(emailInput, emailInput, findViewById(R.id.email_error));
        password = new Forms.Field(passwordInput, passwordInput, findViewById(R.id.password_error));
        terms = findViewById(R.id.terms);
        termsError = findViewById(R.id.terms_error);
        alert = findViewById(R.id.alert_error);
        submit = new Forms.Submit(findViewById(R.id.submit), findViewById(R.id.submit_spinner), findViewById(R.id.submit_label), getString(R.string.register_submitting));
        Forms.bindPasswordToggle((ImageButton) findViewById(R.id.password_toggle), passwordInput,
            getString(R.string.register_show_password), getString(R.string.register_hide_password));

        showDesign();
        bindTerms();
        TextView privacy = findViewById(R.id.privacy);
        underline(privacy);
        privacy.setOnClickListener(v -> openWebsite("privacy"));
        TextView login = findViewById(R.id.login);
        underline(login);
        login.setOnClickListener(v -> {
            startActivity(new Intent(this, SignInActivity.class).putExtra(EXTRA_DESIGN, design));
            finish();
        });
        terms.setOnCheckedChangeListener((button, checked) -> {
            if (checked) termsError.setVisibility(View.GONE);
        });
        findViewById(R.id.submit).setOnClickListener(v -> attempt());
        passwordInput.setOnEditorActionListener((v, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_DONE) {
                hideKeyboard();
                return true;
            }
            return false;
        });
    }

    private void showDesign() {
        if (Designs.OWN.equals(design)) {
            findViewById(R.id.own_status).setVisibility(View.VISIBLE);
            return;
        }
        Designs.Card card = design == null ? null : Designs.find(design);
        if (card == null) {
            return;
        }
        findViewById(R.id.selection).setVisibility(View.VISIBLE);
        ((TextView) findViewById(R.id.selection_name)).setText(card.name);
        Images.into((ImageView) findViewById(R.id.selection_image), card.thumb(), Images.dp(this, 96));
    }

    /** "I agree to the Terms and Conditions" with the terms opening the website document. */
    private void bindTerms() {
        TextView label = findViewById(R.id.terms_label);
        String agree = getString(R.string.register_agree) + " ";
        String link = getString(R.string.register_terms);
        SpannableStringBuilder text = new SpannableStringBuilder(agree + link);
        text.setSpan(new ClickableSpan() {
            @Override
            public void onClick(View widget) {
                openWebsite("terms");
            }

            @Override
            public void updateDrawState(TextPaint paint) {
                paint.setColor(getColor(R.color.green_button));
                paint.setUnderlineText(true);
            }
        }, agree.length(), agree.length() + link.length(), Spanned.SPAN_EXCLUSIVE_EXCLUSIVE);
        label.setText(text);
        label.setMovementMethod(LinkMovementMethod.getInstance());
        label.setOnClickListener(v -> terms.toggle());
    }

    private void attempt() {
        if (submit.running()) {
            return;
        }
        name.clear();
        email.clear();
        password.clear();
        termsError.setVisibility(View.GONE);
        Forms.showAlert(alert, null);

        boolean valid = true;
        if (!FormRules.validName(name.text())) {
            name.fail(getString(R.string.register_name_error));
            valid = false;
        }
        if (!FormRules.plausibleEmail(email.text())) {
            email.fail(getString(R.string.register_email_error));
            valid = false;
        }
        if (!FormRules.validNewPassword(password.text())) {
            password.fail(getString(R.string.register_password_error));
            valid = false;
        }
        if (!terms.isChecked()) {
            showTermsError(getString(R.string.register_terms_required));
            valid = false;
        }
        if (!valid) {
            focusFirstError();
            return;
        }
        if (!submit.start()) {
            return;
        }
        hideKeyboard();

        JSONObject body = new JSONObject();
        try {
            body.put("name", name.text());
            body.put("email", email.text());
            body.put("password", password.text());
            body.put("terms", true);
            body.put("device_name", Forms.deviceName());
            if (design != null) {
                body.put("design", design);
            }
        } catch (JSONException ignored) {
            // Plain values cannot fail.
        }
        ApiClient.post(this, "api/v1/customer/register", body, null, result -> {
            if (result.ok()) {
                // A new website account stays signed in for the browser session; the app keeps it until expiry.
                Account.signedIn(this, result, true);
                return;
            }
            submit.stop();
            if (result.hasFieldErrors()) {
                showField(name, result.fieldError("name"));
                showField(email, result.fieldError("email"));
                showField(password, result.fieldError("password"));
                if (result.fieldError("terms") != null) showTermsError(result.fieldError("terms"));
                String form = result.fieldError("form") != null ? result.fieldError("form") : result.fieldError("design");
                Forms.showAlert(alert, form);
                focusFirstError();
                return;
            }
            Forms.showAlert(alert, failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.register_unexpected_error));
        });
    }

    private void showField(Forms.Field field, String message) {
        if (message != null) {
            field.fail(message);
        }
    }

    private void showTermsError(String message) {
        termsError.setText(message);
        termsError.setVisibility(View.VISIBLE);
    }

    private void focusFirstError() {
        for (Forms.Field field : new Forms.Field[] {name, email, password}) {
            if (field.container.isSelected()) {
                field.input.requestFocus();
                return;
            }
        }
        if (termsError.getVisibility() == View.VISIBLE) {
            terms.requestFocus();
        }
    }
}
