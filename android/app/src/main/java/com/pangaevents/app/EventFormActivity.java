package com.pangaevents.app;

import android.app.DatePickerDialog;
import android.app.TimePickerDialog;
import android.content.Intent;
import android.os.Bundle;
import android.text.format.DateFormat;
import android.view.View;
import android.widget.EditText;
import android.widget.ProgressBar;
import android.widget.TextView;

import org.json.JSONException;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Locale;
import java.util.UUID;

/**
 * Workflow 02 New Event / Edit Event: type, name, date, time and location with native
 * pickers. One request key per form makes retries and repeated taps create one event.
 */
public class EventFormActivity extends BaseActivity {
    static final String EXTRA_ID = "event_id";

    private int eventId;
    private String requestKey;
    private String type = "";
    private String date = "";
    private String time = "";
    private boolean keepOther;
    private boolean busy;
    private String token;
    private TextView typeView;
    private TextView dateView;
    private TextView timeView;
    private EditText nameView;
    private EditText venueView;
    private TextView alert;
    private View submit;
    private ProgressBar spinner;
    private TextView submitLabel;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        if (token == null) {
            sessionEnded();
            return;
        }
        setContentView(R.layout.activity_event_form);
        eventId = getIntent().getIntExtra(EXTRA_ID, 0);
        boolean editing = eventId > 0;

        ((TextView) findViewById(R.id.bar_title)).setText(editing ? R.string.ce_form_edit_title : R.string.ce_form_create_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> finish());
        typeView = findViewById(R.id.form_type);
        dateView = findViewById(R.id.form_date);
        timeView = findViewById(R.id.form_time);
        nameView = findViewById(R.id.form_name);
        venueView = findViewById(R.id.form_venue);
        alert = findViewById(R.id.form_alert);
        submit = findViewById(R.id.form_submit);
        spinner = findViewById(R.id.form_submit_spinner);
        submitLabel = findViewById(R.id.form_submit_label);
        submitLabel.setText(editing ? R.string.ce_form_save : R.string.ce_form_create);
        findViewById(R.id.form_hint).setVisibility(editing ? View.GONE : View.VISIBLE);
        for (TextView view : new TextView[] {typeView, dateView, timeView, venueView}) {
            sizeEndIcon(view);
        }

        clearOnEdit(nameView, R.id.form_name_error);
        clearOnEdit(venueView, R.id.form_venue_error);
        typeView.setOnClickListener(v -> chooseType());
        dateView.setOnClickListener(v -> chooseDate());
        timeView.setOnClickListener(v -> chooseTime());
        submit.setOnClickListener(v -> save());
        venueView.setOnEditorActionListener((v, actionId, event) -> {
            hideKeyboard();
            return false;
        });

        if (savedInstanceState != null) {
            requestKey = savedInstanceState.getString("request_key");
            type = savedInstanceState.getString("type", "");
            date = savedInstanceState.getString("date", "");
            time = savedInstanceState.getString("time", "");
            keepOther = savedInstanceState.getBoolean("keep_other");
            showValues();
        } else if (editing) {
            loadEvent();
        } else {
            requestKey = UUID.randomUUID().toString();
        }
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        outState.putString("request_key", requestKey);
        outState.putString("type", type);
        outState.putString("date", date);
        outState.putString("time", time);
        outState.putBoolean("keep_other", keepOther);
    }

    private void loadEvent() {
        setBusy(true);
        ApiClient.get(this, "api/v1/customer/events/" + eventId, token, result -> {
            setBusy(false);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (!result.ok()) {
                Forms.showAlert(alert, result.networkFailure() ? getString(R.string.app_network_error) : getString(R.string.ce_dashboard_unavailable));
                return;
            }
            JSONObject event = result.data().optJSONObject("event");
            if (event == null) return;
            type = event.isNull("type") ? "" : event.optString("type");
            keepOther = "other".equals(type);
            nameView.setText(event.optString("name"));
            venueView.setText(event.isNull("venue") ? "" : event.optString("venue"));
            date = event.isNull("date") ? "" : event.optString("date");
            time = event.isNull("time") ? "" : event.optString("time");
            showValues();
            if (!event.optBoolean("can_edit")) {
                Forms.showAlert(alert, getString(R.string.ce_form_closed));
                submit.setVisibility(View.GONE);
            }
        });
    }

    private void showValues() {
        int label = EventTypes.label(type);
        typeView.setText(label == 0 ? "" : getString(label));
        dateView.setText(date.isEmpty() ? "" : displayDate(date));
        timeView.setText(time.isEmpty() ? "" : displayTime(time));
    }

    private void chooseType() {
        String[] types = keepOther ? concat(EventTypes.CREATABLE, "other") : EventTypes.CREATABLE;
        BottomSheet.Option[] options = new BottomSheet.Option[types.length];
        for (int i = 0; i < types.length; i++) {
            options[i] = new BottomSheet.Option(getString(EventTypes.label(types[i])), EventTypes.icon(types[i]), types[i].equals(type), false);
        }
        BottomSheet.show(this, getString(R.string.ce_form_type), options, index -> {
            type = types[index];
            showValues();
            clearError(typeView, R.id.form_type_error);
        });
    }

    private void chooseDate() {
        Calendar calendar = Calendar.getInstance();
        if (!date.isEmpty()) {
            String[] parts = date.split("-");
            calendar.set(Integer.parseInt(parts[0]), Integer.parseInt(parts[1]) - 1, Integer.parseInt(parts[2]));
        }
        DatePickerDialog picker = new DatePickerDialog(this, (view, year, month, day) -> {
            date = String.format(Locale.US, "%04d-%02d-%02d", year, month + 1, day);
            showValues();
            clearError(dateView, R.id.form_date_error);
        }, calendar.get(Calendar.YEAR), calendar.get(Calendar.MONTH), calendar.get(Calendar.DAY_OF_MONTH));
        if (eventId == 0) {
            picker.getDatePicker().setMinDate(System.currentTimeMillis() - 1000);
        }
        picker.show();
    }

    private void chooseTime() {
        int hour = 17;
        int minute = 0;
        if (!time.isEmpty()) {
            hour = Integer.parseInt(time.substring(0, 2));
            minute = Integer.parseInt(time.substring(3, 5));
        }
        new TimePickerDialog(this, (view, h, m) -> {
            time = String.format(Locale.US, "%02d:%02d", h, m);
            showValues();
            clearError(timeView, R.id.form_time_error);
        }, hour, minute, DateFormat.is24HourFormat(this)).show();
    }

    private void save() {
        if (busy) return;
        hideKeyboard();
        Forms.showAlert(alert, null);
        for (int[] field : new int[][] {{R.id.form_type, R.id.form_type_error}, {R.id.form_name, R.id.form_name_error}, {R.id.form_date, R.id.form_date_error}, {R.id.form_time, R.id.form_time_error}, {R.id.form_venue, R.id.form_venue_error}}) {
            clearError(findViewById(field[0]), field[1]);
        }
        // Immediate checks for empty fields; the backend applies the full shared rules.
        boolean valid = true;
        if (type.isEmpty()) valid = fail(typeView, R.id.form_type_error, getString(R.string.ce_form_errors_type));
        if (nameView.getText().toString().trim().isEmpty()) valid = fail(nameView, R.id.form_name_error, getString(R.string.ce_form_errors_name_required));
        if (date.isEmpty()) valid = fail(dateView, R.id.form_date_error, getString(R.string.ce_form_errors_date_required));
        if (time.isEmpty()) valid = fail(timeView, R.id.form_time_error, getString(R.string.ce_form_errors_time_required));
        if (venueView.getText().toString().trim().isEmpty()) valid = fail(venueView, R.id.form_venue_error, getString(R.string.ce_form_errors_location_required));
        if (!valid) {
            Forms.showAlert(alert, getString(R.string.ce_form_check_fields));
            return;
        }

        JSONObject body = new JSONObject();
        try {
            body.put("event_type", type);
            body.put("event_name", nameView.getText().toString().trim());
            body.put("event_date", date);
            body.put("event_time", time);
            body.put("venue_name", venueView.getText().toString().trim());
            if (eventId == 0) body.put("request_key", requestKey);
        } catch (JSONException ignored) {
            // Plain values cannot fail.
        }
        setBusy(true);
        ApiClient.Callback done = result -> {
            setBusy(false);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.ok()) {
                MyEventsActivity.invalidate();
                JSONObject event = result.data().optJSONObject("event");
                int id = event == null ? eventId : event.optInt("id");
                if (eventId == 0) {
                    // A new event opens its dashboard; back returns to My Events.
                    startActivity(new Intent(this, EventDashboardActivity.class)
                        .putExtra(EventDashboardActivity.EXTRA_ID, id)
                        .putExtra(EventDashboardActivity.EXTRA_NOTICE, result.message()));
                } else {
                    setResult(RESULT_OK, new Intent().putExtra(EventDashboardActivity.EXTRA_NOTICE, result.message()));
                }
                finish();
                return;
            }
            boolean fields = false;
            fields |= showServerError(result, "event_type", typeView, R.id.form_type_error);
            fields |= showServerError(result, "event_name", nameView, R.id.form_name_error);
            fields |= showServerError(result, "event_date", dateView, R.id.form_date_error);
            fields |= showServerError(result, "event_time", timeView, R.id.form_time_error);
            fields |= showServerError(result, "venue_name", venueView, R.id.form_venue_error);
            // Everything entered stays in place; the same request key is reused on retry.
            Forms.showAlert(alert, fields ? getString(R.string.ce_form_check_fields)
                : failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.ce_form_failed));
        };
        if (eventId == 0) {
            ApiClient.post(this, "api/v1/customer/events", body, token, done);
        } else {
            ApiClient.put(this, "api/v1/customer/events/" + eventId, body, token, done);
        }
    }

    private boolean showServerError(ApiClient.Result result, String field, View view, int errorId) {
        String message = result.fieldError(field);
        if (message == null) return false;
        fail(view, errorId, message);
        return true;
    }

    private boolean fail(View view, int errorId, String message) {
        view.setSelected(true);
        TextView error = findViewById(errorId);
        error.setText(message);
        error.setVisibility(View.VISIBLE);
        return false;
    }

    private void clearError(View view, int errorId) {
        view.setSelected(false);
        findViewById(errorId).setVisibility(View.GONE);
    }

    /** A corrected field drops its error as soon as the customer types. */
    private void clearOnEdit(EditText input, int errorId) {
        input.addTextChangedListener(new android.text.TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int start, int count, int after) {}
            @Override public void onTextChanged(CharSequence s, int start, int before, int count) {}
            @Override public void afterTextChanged(android.text.Editable s) {
                if (input.isSelected()) clearError(input, errorId);
            }
        });
    }

    private void setBusy(boolean value) {
        busy = value;
        submit.setEnabled(!value);
        spinner.setVisibility(value ? View.VISIBLE : View.GONE);
        boolean editing = eventId > 0;
        submitLabel.setText(value ? (editing ? R.string.ce_form_saving : R.string.ce_form_creating) : (editing ? R.string.ce_form_save : R.string.ce_form_create));
    }

    private String displayDate(String iso) {
        try {
            java.util.Date parsed = new SimpleDateFormat("yyyy-MM-dd", Locale.US).parse(iso);
            return java.text.DateFormat.getDateInstance(java.text.DateFormat.MEDIUM, new Locale(Lang.current(this))).format(parsed);
        } catch (java.text.ParseException e) {
            return iso;
        }
    }

    private String displayTime(String value) {
        Calendar calendar = Calendar.getInstance();
        calendar.set(Calendar.HOUR_OF_DAY, Integer.parseInt(value.substring(0, 2)));
        calendar.set(Calendar.MINUTE, Integer.parseInt(value.substring(3, 5)));
        return DateFormat.getTimeFormat(this).format(calendar.getTime());
    }

    private void sizeEndIcon(TextView view) {
        android.graphics.drawable.Drawable icon = view.getCompoundDrawablesRelative()[2];
        if (icon != null) {
            int size = Images.dp(this, 22);
            icon.setBounds(0, 0, size, size);
            view.setCompoundDrawablesRelative(null, null, icon, null);
        }
    }

    private static String[] concat(String[] values, String extra) {
        String[] out = java.util.Arrays.copyOf(values, values.length + 1);
        out[values.length] = extra;
        return out;
    }
}
