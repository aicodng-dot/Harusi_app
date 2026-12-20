package com.pangaevents.app;

import android.app.AlertDialog;
import android.content.Intent;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONException;
import org.json.JSONObject;

import java.util.UUID;

/**
 * Workflow 03 Add Guest / Edit Guest: name, optional phone and pass type (Single by
 * default). Entries are asked only for Special (3 to 100). One request key per new guest
 * makes retries and repeated taps add one guest; a possible duplicate is a warning the
 * customer can accept ("Save anyway"), never a silent merge.
 */
public class GuestFormActivity extends BaseActivity {
    static final String EXTRA_EVENT = "event_id";
    static final String EXTRA_GUEST = "guest";
    static final String[] PASSES = {"single", "double", "special"};
    static final int SPECIAL_MIN = 3;
    static final int SPECIAL_MAX = 100;

    private int eventId;
    private int guestId;
    private String token;
    private String requestKey = UUID.randomUUID().toString();
    private String pass = "single";
    private boolean busy;
    private boolean addedAny;
    private EditText name;
    private EditText phone;
    private EditText entries;
    private TextView passView;
    private TextView alert;
    private TextView notice;
    private View submit;
    private ProgressBar spinner;
    private TextView submitLabel;
    private TextView again;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        eventId = getIntent().getIntExtra(EXTRA_EVENT, 0);
        if (token == null || eventId <= 0) {
            sessionEnded();
            return;
        }
        setContentView(R.layout.activity_guest_form);
        JSONObject guest = GuestsActivity.json(getIntent().getStringExtra(EXTRA_GUEST));
        guestId = guest == null ? 0 : guest.optInt("id");
        boolean editing = guestId > 0;

        ((TextView) findViewById(R.id.bar_title)).setText(editing ? R.string.gb_form_edit_title : R.string.gb_form_add_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> finish());
        name = findViewById(R.id.gform_name);
        phone = findViewById(R.id.gform_phone);
        entries = findViewById(R.id.gform_entries);
        passView = findViewById(R.id.gform_pass);
        alert = findViewById(R.id.gform_alert);
        notice = findViewById(R.id.gform_notice);
        submit = findViewById(R.id.gform_submit);
        spinner = findViewById(R.id.gform_submit_spinner);
        submitLabel = findViewById(R.id.gform_submit_label);
        again = findViewById(R.id.gform_again);

        if (editing) {
            ((TextView) findViewById(R.id.gform_heading)).setText(guest.optString("name"));
            ((TextView) findViewById(R.id.gform_intro)).setText(R.string.gb_form_kept);
            again.setVisibility(View.GONE);
            submitLabel.setText(R.string.gb_form_save_changes);
        } else {
            submitLabel.setText(R.string.gb_form_save);
        }

        if (savedInstanceState != null) {
            pass = savedInstanceState.getString("pass", pass);
            requestKey = savedInstanceState.getString("request_key", requestKey);
            addedAny = savedInstanceState.getBoolean("added_any");
            if (addedAny) markAdded(null);
        } else if (editing) {
            name.setText(guest.optString("name"));
            phone.setText(guest.isNull("phone") ? "" : guest.optString("phone"));
            pass = guest.optString("pass_type", "single");
            entries.setText(String.valueOf(Math.max(SPECIAL_MIN, guest.optInt("allowed_entries", SPECIAL_MIN))));
        }
        if (entries.getText().length() == 0) entries.setText(String.valueOf(SPECIAL_MIN));

        passView.setOnClickListener(v -> pickPass());
        findViewById(R.id.gform_minus).setOnClickListener(v -> step(-1));
        findViewById(R.id.gform_plus).setOnClickListener(v -> step(1));
        submit.setOnClickListener(v -> save(false, false));
        again.setOnClickListener(v -> save(true, false));
        phone.setOnEditorActionListener((v, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_DONE) {
                hideKeyboard();
                return true;
            }
            return false;
        });
        clearOnType(name, R.id.gform_name_error);
        clearOnType(phone, R.id.gform_phone_error);
        clearOnType(entries, R.id.gform_entries_error);
        showPass();
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        out.putString("pass", pass);
        out.putString("request_key", requestKey);
        out.putBoolean("added_any", addedAny);
    }

    private void pickPass() {
        hideKeyboard();
        BottomSheet.Option[] options = new BottomSheet.Option[PASSES.length];
        for (int i = 0; i < PASSES.length; i++) {
            options[i] = new BottomSheet.Option(passLabel(PASSES[i]), 0, PASSES[i].equals(pass), false);
        }
        BottomSheet.show(this, getString(R.string.gb_form_pass), options, index -> {
            pass = PASSES[index];
            setError(R.id.gform_pass_error, null);
            showPass();
        });
    }

    private void showPass() {
        passView.setText(passLabel(pass));
        passView.setContentDescription(getString(R.string.gb_form_pass) + ": " + passLabel(pass));
        int title;
        int body;
        switch (pass) {
            case "double":
                title = R.string.gb_pass_info_double_title;
                body = R.string.gb_pass_info_double_body;
                break;
            case "special":
                title = R.string.gb_pass_info_special_title;
                body = R.string.gb_pass_info_special_body;
                break;
            default:
                title = R.string.gb_pass_info_single_title;
                body = R.string.gb_pass_info_single_body;
                break;
        }
        ((TextView) findViewById(R.id.gform_pass_title)).setText(title);
        ((TextView) findViewById(R.id.gform_pass_body)).setText(body);
        findViewById(R.id.gform_entries_box).setVisibility("special".equals(pass) ? View.VISIBLE : View.GONE);
    }

    private String passLabel(String key) {
        switch (key) {
            case "double": return getString(R.string.gb_passes_double);
            case "special": return getString(R.string.gb_passes_special);
            default: return getString(R.string.gb_passes_single);
        }
    }

    private void step(int delta) {
        int value = SPECIAL_MIN;
        try {
            value = Integer.parseInt(entries.getText().toString().trim());
        } catch (NumberFormatException ignored) {
            // Starts again from the minimum.
        }
        value = Math.max(SPECIAL_MIN, Math.min(SPECIAL_MAX, value + delta));
        entries.setText(String.valueOf(value));
        entries.setSelection(entries.getText().length());
        entries.announceForAccessibility(String.valueOf(value));
    }

    private void save(boolean addAnother, boolean allowDuplicate) {
        if (busy) return;
        hideKeyboard();
        Forms.showAlert(alert, null);
        setError(R.id.gform_name_error, null);
        setError(R.id.gform_phone_error, null);
        setError(R.id.gform_pass_error, null);
        setError(R.id.gform_entries_error, null);
        String nameValue = name.getText().toString().trim();
        if (nameValue.isEmpty()) {
            setError(R.id.gform_name_error, getString(R.string.gb_errors_name));
            name.requestFocus();
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("name", nameValue);
            body.put("phone_number", phone.getText().toString().trim());
            body.put("pass_type", pass);
            if ("special".equals(pass)) body.put("allowed_entries", entries.getText().toString().trim());
            if (allowDuplicate) body.put("allow_duplicate", true);
            if (guestId == 0) body.put("request_key", requestKey);
        } catch (JSONException ignored) {
            // Plain strings cannot fail.
        }
        setBusy(true, addAnother);
        ApiClient.Callback done = result -> {
            if (isFinishing()) return;
            setBusy(false, addAnother);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.ok()) {
                saved(result, addAnother);
                return;
            }
            String duplicate = result.fieldError("duplicate");
            if (result.status == 409 && duplicate != null) {
                confirmDuplicate(result.message(), addAnother);
                return;
            }
            if (result.status == 404) {
                finish();
                return;
            }
            if (result.hasFieldErrors()) {
                setError(R.id.gform_name_error, result.fieldError("name"));
                setError(R.id.gform_phone_error, result.fieldError("phone_number"));
                setError(R.id.gform_pass_error, result.fieldError("pass_type"));
                setError(R.id.gform_entries_error, result.fieldError("allowed_entries"));
            }
            Forms.showAlert(alert, failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.gb_errors_failed));
            ((ScrollView) findViewById(R.id.gf_scroll)).smoothScrollTo(0, 0);
        };
        if (guestId > 0) {
            ApiClient.put(this, GuestActions.path(eventId, guestId), body, token, done);
        } else {
            ApiClient.post(this, GuestActions.path(eventId), body, token, done);
        }
    }

    private void saved(ApiClient.Result result, boolean addAnother) {
        MyEventsActivity.invalidate();
        JSONObject guest = result.data().optJSONObject("guest");
        if (guestId > 0) {
            Intent data = new Intent()
                .putExtra(GuestsActivity.EXTRA_NOTICE, result.message())
                .putExtra(GuestsActivity.EXTRA_GUEST, guest == null ? null : guest.toString());
            setResult(RESULT_OK, data);
            finish();
            return;
        }
        markAdded(result.message());
        if (!addAnother) {
            finish();
            return;
        }
        // Save and add another: a clean form, the same pass type, a new request key.
        requestKey = UUID.randomUUID().toString();
        name.setText("");
        phone.setText("");
        Forms.showAlert(notice, result.message());
        ((ScrollView) findViewById(R.id.gf_scroll)).smoothScrollTo(0, 0);
        name.requestFocus();
    }

    /** The list reloads when the customer goes back, however many guests were added. */
    private void markAdded(String message) {
        addedAny = true;
        Intent data = new Intent().putExtra(GuestsActivity.EXTRA_ADDED, true);
        if (message != null) data.putExtra(GuestsActivity.EXTRA_NOTICE, message);
        setResult(RESULT_OK, data);
    }

    private void confirmDuplicate(String message, boolean addAnother) {
        new AlertDialog.Builder(this)
            .setMessage(message)
            .setNegativeButton(R.string.app_cancel, null)
            .setPositiveButton(R.string.gb_form_save_anyway, (d, w) -> save(addAnother, true))
            .show();
    }

    private void setBusy(boolean value, boolean addAnother) {
        busy = value;
        submit.setEnabled(!value);
        again.setEnabled(!value);
        spinner.setVisibility(value && !addAnother ? View.VISIBLE : View.GONE);
        if (value && !addAnother) {
            submitLabel.setText(R.string.gb_form_saving);
        } else {
            submitLabel.setText(guestId > 0 ? R.string.gb_form_save_changes : R.string.gb_form_save);
        }
        again.setText(value && addAnother ? R.string.gb_form_saving : R.string.gb_form_save_another);
    }

    private void setError(int id, String message) {
        TextView view = findViewById(id);
        view.setText(message);
        view.setVisibility(message == null || message.isEmpty() ? View.GONE : View.VISIBLE);
    }

    private void clearOnType(EditText input, int errorId) {
        input.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int a, int b, int c) {}
            @Override public void onTextChanged(CharSequence s, int a, int b, int c) {}
            @Override public void afterTextChanged(Editable s) {
                if (input.hasFocus()) setError(errorId, null);
            }
        });
    }
}
