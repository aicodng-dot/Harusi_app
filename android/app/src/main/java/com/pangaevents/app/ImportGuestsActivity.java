package com.pangaevents.app;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.database.Cursor;
import android.net.Uri;
import android.os.Bundle;
import android.provider.OpenableColumns;
import android.view.LayoutInflater;
import android.view.View;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.io.IOException;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.text.NumberFormat;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Workflow 03 Import Guests: an Excel (.xlsx) or CSV file from the system file picker, or
 * a pasted list, is checked by the shared backend (GuestImport). The short preview shows
 * how many guests are valid and which rows are not imported and why; valid guests are
 * imported only when the customer confirms. Rows with problems never block valid ones.
 */
public class ImportGuestsActivity extends BaseActivity {
    static final String EXTRA_EVENT = "event_id";
    private static final int PICK = 81;
    private static final int SAVE_SAMPLE = 82;
    private static final String[] MIME_TYPES = {
        "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        "text/csv", "text/comma-separated-values", "application/csv", "text/plain", "application/vnd.ms-excel",
    };
    private static final ExecutorService IO = Executors.newSingleThreadExecutor();

    private int eventId;
    private String token;
    private boolean pasteMode;
    private boolean busy;
    private Uri file;
    private String fileName;
    private String fileMime;
    private String previewToken;
    private String sampleContent;
    private JSONObject preview;
    private TextView alert;
    private EditText text;
    private CheckBox includePossible;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        eventId = getIntent().getIntExtra(EXTRA_EVENT, 0);
        if (token == null || eventId <= 0) {
            sessionEnded();
            return;
        }
        setContentView(R.layout.activity_import_guests);
        ((TextView) findViewById(R.id.bar_title)).setText(R.string.gb_import_page_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> finish());
        alert = findViewById(R.id.gi_alert);
        text = findViewById(R.id.gi_text);
        includePossible = findViewById(R.id.gi_include_possible);
        findViewById(R.id.gi_tab_file).setOnClickListener(v -> setMode(false));
        findViewById(R.id.gi_tab_paste).setOnClickListener(v -> setMode(true));
        findViewById(R.id.gi_select).setOnClickListener(v -> pickFile());
        findViewById(R.id.gi_sample).setOnClickListener(v -> downloadSample());
        findViewById(R.id.gi_check).setOnClickListener(v -> check());
        findViewById(R.id.gi_confirm).setOnClickListener(v -> confirm());
        findViewById(R.id.gi_start_over).setOnClickListener(v -> startOver());
        includePossible.setOnCheckedChangeListener((b, checked) -> showConfirmLabel());
        sizeStartIcon(findViewById(R.id.gi_select));
        sizeStartIcon(findViewById(R.id.gi_sample));
        centerIcon(findViewById(R.id.gi_select));
        if (savedInstanceState != null) {
            pasteMode = savedInstanceState.getBoolean("paste");
            String saved = savedInstanceState.getString("file");
            if (saved != null) {
                file = Uri.parse(saved);
                fileName = savedInstanceState.getString("file_name");
                fileMime = savedInstanceState.getString("file_mime");
                showSelected();
            }
        }
        setMode(pasteMode);
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        out.putBoolean("paste", pasteMode);
        if (file != null) {
            out.putString("file", file.toString());
            out.putString("file_name", fileName);
            out.putString("file_mime", fileMime);
        }
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (resultCode != RESULT_OK || data == null || data.getData() == null) return;
        if (requestCode == PICK) {
            file = data.getData();
            fileName = displayName(file);
            fileMime = getContentResolver().getType(file);
            Forms.showAlert(alert, null);
            showSelected();
        } else if (requestCode == SAVE_SAMPLE && sampleContent != null) {
            writeSample(data.getData(), sampleContent);
        }
    }

    private void setMode(boolean paste) {
        pasteMode = paste;
        findViewById(R.id.gi_tab_file).setSelected(!paste);
        findViewById(R.id.gi_tab_paste).setSelected(paste);
        findViewById(R.id.gi_file_panel).setVisibility(paste ? View.GONE : View.VISIBLE);
        findViewById(R.id.gi_paste_panel).setVisibility(paste ? View.VISIBLE : View.GONE);
        Forms.showAlert(alert, null);
    }

    private void pickFile() {
        Intent intent = new Intent(Intent.ACTION_OPEN_DOCUMENT)
            .addCategory(Intent.CATEGORY_OPENABLE)
            .setType("*/*")
            .putExtra(Intent.EXTRA_MIME_TYPES, MIME_TYPES);
        try {
            startActivityForResult(intent, PICK);
        } catch (ActivityNotFoundException e) {
            Forms.showAlert(alert, getString(R.string.app_gb_file_unreadable));
        }
    }

    private void showSelected() {
        TextView selected = findViewById(R.id.gi_selected);
        selected.setText(getString(R.string.gb_import_page_selected, fileName == null ? "" : fileName));
        selected.setVisibility(file == null ? View.GONE : View.VISIBLE);
        ((TextView) findViewById(R.id.gi_select)).setText(file == null ? R.string.gb_import_page_select : R.string.gb_import_page_another);
    }

    private String displayName(Uri uri) {
        try (Cursor cursor = getContentResolver().query(uri, new String[] {OpenableColumns.DISPLAY_NAME}, null, null, null)) {
            if (cursor != null && cursor.moveToFirst() && !cursor.isNull(0)) return cursor.getString(0);
        } catch (RuntimeException ignored) {
            // Falls back to the last path segment.
        }
        String segment = uri.getLastPathSegment();
        return segment == null ? "guests.csv" : segment;
    }

    // ----- check (preview) -----

    private void check() {
        if (busy) return;
        hideKeyboard();
        Forms.showAlert(alert, null);
        ApiClient.Callback done = result -> {
            if (isFinishing()) return;
            setChecking(false);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.status == 404) {
                finish();
                return;
            }
            if (!result.ok()) {
                if (result.networkFailure() && !pasteMode && file != null && fileUnreadable()) {
                    Forms.showAlert(alert, getString(R.string.app_gb_file_unreadable));
                } else {
                    String field = result.fieldError("file");
                    Forms.showAlert(alert, field != null ? field : failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.gb_errors_failed));
                }
                scrollTop();
                return;
            }
            showPreview(result.data());
        };
        String path = GuestActions.path(eventId) + "/import/preview";
        if (pasteMode) {
            String value = text.getText().toString();
            if (value.trim().isEmpty()) {
                Forms.showAlert(alert, getString(R.string.gb_import_page_errors_empty));
                return;
            }
            JSONObject body = new JSONObject();
            try {
                body.put("mode", "paste");
                body.put("text", value);
            } catch (JSONException ignored) {
                // Plain strings cannot fail.
            }
            setChecking(true);
            ApiClient.post(this, path, body, token, done);
        } else {
            if (file == null) {
                Forms.showAlert(alert, getString(R.string.gb_import_page_errors_missing));
                return;
            }
            setChecking(true);
            ApiClient.upload(this, path, "file", file, fileName, fileMime, token, done);
        }
    }

    /** The picker's permission can lapse (e.g. after the app was restarted). */
    private boolean fileUnreadable() {
        try (java.io.InputStream in = getContentResolver().openInputStream(file)) {
            return in == null;
        } catch (IOException | SecurityException e) {
            return true;
        }
    }

    private void showPreview(JSONObject data) {
        preview = data;
        previewToken = data.isNull("token") ? null : data.optString("token", null);
        JSONObject counts = data.optJSONObject("counts");
        JSONObject labels = data.optJSONObject("labels");
        int ready = counts == null ? 0 : counts.optInt("ready");
        int possible = counts == null ? 0 : counts.optInt("possible");
        int review = counts == null ? 0 : counts.optInt("review");
        findViewById(R.id.gi_choose).setVisibility(View.GONE);
        findViewById(R.id.gi_preview).setVisibility(View.VISIBLE);
        setHeading(true);
        String source = data.optString("label");
        String rowsLabel = labels == null ? "" : labels.optString("rows");
        ((TextView) findViewById(R.id.gi_source)).setText(source.isEmpty() ? rowsLabel : source + " · " + rowsLabel);
        setStat(R.id.gi_stat_rows, counts == null ? 0 : counts.optInt("rows"), R.string.gb_import_page_rows);
        setStat(R.id.gi_stat_valid, ready, R.string.gb_import_page_valid);
        setStat(R.id.gi_stat_review, review, R.string.gb_import_page_review);

        TextView notice = findViewById(R.id.gi_review_notice);
        String reviewLabel = labels == null || labels.isNull("review") ? null : labels.optString("review");
        if (reviewLabel == null) {
            notice.setVisibility(View.GONE);
        } else {
            notice.setText(reviewLabel + ". " + getString(R.string.gb_import_page_review_notice_body));
            notice.setVisibility(View.VISIBLE);
        }

        LinearLayout problems = findViewById(R.id.gi_problems);
        problems.removeAllViews();
        JSONArray rows = data.optJSONArray("rows");
        addGroup(problems, rows, new String[] {"possible"}, R.string.gb_import_page_possible_title, R.string.gb_import_page_possible_help);
        addGroup(problems, rows, new String[] {"invalid"}, R.string.gb_import_page_invalid_title, 0);
        addGroup(problems, rows, new String[] {"exists", "repeat"}, R.string.gb_import_page_skipped_title, 0);
        int shown = rows == null ? 0 : rows.length();
        if (review > shown) {
            TextView more = new TextView(this);
            more.setText(getString(R.string.gb_import_page_more, NumberFormat.getIntegerInstance().format(review - shown)));
            more.setTextColor(getColor(R.color.muted));
            more.setPadding(0, Images.dp(this, 8), 0, 0);
            problems.addView(more);
        }

        includePossible.setChecked(false);
        includePossible.setVisibility(possible > 0 ? View.VISIBLE : View.GONE);
        boolean nothing = previewToken == null;
        findViewById(R.id.gi_nothing).setVisibility(nothing ? View.VISIBLE : View.GONE);
        findViewById(R.id.gi_confirm).setVisibility(nothing ? View.GONE : View.VISIBLE);
        showConfirmLabel();
        scrollTop();
        findViewById(R.id.gi_heading).sendAccessibilityEvent(android.view.accessibility.AccessibilityEvent.TYPE_VIEW_FOCUSED);
    }

    /** One heading per step: "Add many guests at once", then "Review your list". */
    private void setHeading(boolean review) {
        ((TextView) findViewById(R.id.gi_heading)).setText(review ? R.string.gb_import_page_review_title : R.string.gb_import_page_heading);
        ((TextView) findViewById(R.id.gi_intro)).setText(review ? R.string.gb_import_page_review_intro : R.string.gb_import_page_intro);
        findViewById(R.id.gi_review_title).setVisibility(View.GONE);
    }

    private void addGroup(LinearLayout parent, JSONArray rows, String[] statuses, int title, int help) {
        if (rows == null) return;
        View group = null;
        LinearLayout items = null;
        LayoutInflater inflater = LayoutInflater.from(this);
        for (int i = 0; i < rows.length(); i++) {
            JSONObject row = rows.optJSONObject(i);
            if (row == null || !matches(row.optString("status"), statuses)) continue;
            if (group == null) {
                group = inflater.inflate(R.layout.item_import_group, parent, false);
                ((TextView) group.findViewById(R.id.ig_title)).setText(title);
                if (help != 0) {
                    TextView helpView = group.findViewById(R.id.ig_help);
                    helpView.setText(help);
                    helpView.setVisibility(View.VISIBLE);
                }
                items = group.findViewById(R.id.ig_rows);
                parent.addView(group);
            }
            View item = inflater.inflate(R.layout.item_import_problem, items, false);
            String guest = row.optString("guest");
            ((TextView) item.findViewById(R.id.ip_title)).setText(row.optString("title"));
            TextView guestView = item.findViewById(R.id.ip_guest);
            guestView.setText(guest);
            guestView.setVisibility(guest.isEmpty() ? View.GONE : View.VISIBLE);
            ((TextView) item.findViewById(R.id.ip_reason)).setText(row.optString("reason"));
            item.setContentDescription(row.optString("title") + ". " + guest + ". " + row.optString("reason"));
            items.addView(item);
        }
    }

    private static boolean matches(String status, String[] statuses) {
        for (String value : statuses) {
            if (value.equals(status)) return true;
        }
        return false;
    }

    private void showConfirmLabel() {
        if (preview == null) return;
        JSONObject labels = preview.optJSONObject("labels");
        JSONObject counts = preview.optJSONObject("counts");
        int ready = counts == null ? 0 : counts.optInt("ready");
        boolean withPossible = includePossible.isChecked() && includePossible.getVisibility() == View.VISIBLE;
        String key = withPossible ? "confirm_with_possible" : "confirm";
        String label = labels == null || labels.isNull(key) ? null : labels.optString(key);
        // Only possible duplicates: nothing to import until the customer includes them.
        boolean enabled = ready > 0 || withPossible;
        if (label == null) label = labels == null || labels.isNull("confirm_with_possible") ? "" : labels.optString("confirm_with_possible");
        View confirm = findViewById(R.id.gi_confirm);
        confirm.setEnabled(enabled);
        confirm.setAlpha(enabled ? 1f : 0.5f);
        ((TextView) findViewById(R.id.gi_confirm_label)).setText(label);
        confirm.setContentDescription(label);
    }

    // ----- confirm -----

    private void confirm() {
        if (busy || previewToken == null) return;
        JSONObject body = new JSONObject();
        try {
            body.put("token", previewToken);
            body.put("include_possible", includePossible.isChecked() && includePossible.getVisibility() == View.VISIBLE);
        } catch (JSONException ignored) {
            // Plain values cannot fail.
        }
        setConfirming(true);
        ApiClient.post(this, GuestActions.path(eventId) + "/import/confirm", body, token, result -> {
            if (isFinishing()) return;
            setConfirming(false);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.ok()) {
                MyEventsActivity.invalidate();
                setResult(RESULT_OK, new Intent()
                    .putExtra(GuestsActivity.EXTRA_ADDED, true)
                    .putExtra(GuestsActivity.EXTRA_NOTICE, result.message()));
                finish();
                return;
            }
            if (result.status == 409) {
                // Expired or already imported: check again from the start.
                startOver();
            }
            Forms.showAlert(alert, failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.gb_errors_failed));
            scrollTop();
        });
    }

    private void startOver() {
        preview = null;
        previewToken = null;
        findViewById(R.id.gi_preview).setVisibility(View.GONE);
        findViewById(R.id.gi_choose).setVisibility(View.VISIBLE);
        setHeading(false);
        Forms.showAlert(alert, null);
        scrollTop();
    }

    // ----- sample -----

    private void downloadSample() {
        ApiClient.get(this, GuestActions.path(eventId) + "/import/sample", token, result -> {
            if (isFinishing()) return;
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (!result.ok()) {
                Toast.makeText(this, failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.gb_errors_failed), Toast.LENGTH_LONG).show();
                return;
            }
            sampleContent = result.data().optString("content");
            Intent intent = new Intent(Intent.ACTION_CREATE_DOCUMENT)
                .addCategory(Intent.CATEGORY_OPENABLE)
                .setType(result.data().optString("mime", "text/csv"))
                .putExtra(Intent.EXTRA_TITLE, result.data().optString("filename", "guest-import-template.csv"));
            try {
                startActivityForResult(intent, SAVE_SAMPLE);
            } catch (ActivityNotFoundException e) {
                Toast.makeText(this, R.string.app_open_browser_failed, Toast.LENGTH_LONG).show();
            }
        });
    }

    private void writeSample(Uri target, String content) {
        IO.execute(() -> {
            boolean ok;
            try (OutputStream out = getContentResolver().openOutputStream(target, "wt")) {
                if (out == null) throw new IOException("no stream");
                out.write(content.getBytes(StandardCharsets.UTF_8));
                ok = true;
            } catch (IOException | SecurityException e) {
                ok = false;
            }
            final boolean saved = ok;
            runOnUiThread(() -> Toast.makeText(this, saved ? R.string.app_gb_sample_saved : R.string.gb_errors_failed, Toast.LENGTH_LONG).show());
        });
    }

    // ----- helpers -----

    private void setChecking(boolean value) {
        busy = value;
        findViewById(R.id.gi_check).setEnabled(!value);
        findViewById(R.id.gi_check_spinner).setVisibility(value ? View.VISIBLE : View.GONE);
        ((TextView) findViewById(R.id.gi_check_label)).setText(value ? R.string.gb_import_page_checking : R.string.gb_import_page_check);
    }

    private void setConfirming(boolean value) {
        busy = value;
        findViewById(R.id.gi_confirm).setEnabled(!value);
        findViewById(R.id.gi_confirm_spinner).setVisibility(value ? View.VISIBLE : View.GONE);
        if (value) {
            ((TextView) findViewById(R.id.gi_confirm_label)).setText(R.string.gb_import_page_importing);
        } else {
            showConfirmLabel();
        }
    }

    private void setStat(int id, int value, int label) {
        View tile = findViewById(id);
        String number = NumberFormat.getIntegerInstance().format(value);
        ((TextView) tile.findViewById(R.id.stat_value)).setText(number);
        ((TextView) tile.findViewById(R.id.stat_label)).setText(label);
        tile.setContentDescription(number + " " + getString(label));
    }

    private void scrollTop() {
        ((ScrollView) findViewById(R.id.gi_scroll)).smoothScrollTo(0, 0);
    }

    private void sizeStartIcon(TextView view) {
        android.graphics.drawable.Drawable icon = view.getCompoundDrawablesRelative()[0];
        if (icon != null) {
            int size = Images.dp(this, 20);
            icon.setBounds(0, 0, size, size);
            view.setCompoundDrawablesRelative(icon, null, null, null);
        }
    }
}
