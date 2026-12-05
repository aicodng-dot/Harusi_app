package com.pangaevents.app;

import android.content.Intent;
import android.database.Cursor;
import android.net.Uri;
import android.os.Bundle;
import android.provider.OpenableColumns;
import android.view.View;
import android.widget.TextView;

import org.json.JSONObject;

import java.util.Locale;

/** Website "Upload your invitation artwork" (landing/artwork.blade.php): JPG, PNG, WebP or PDF up to 10 MB. */
public class ArtworkActivity extends BaseActivity {
    private static final int PICK = 41;
    private static final long MAX_BYTES = 10L * 1024 * 1024;
    private static final String[] TYPES = {"image/jpeg", "image/png", "image/webp", "application/pdf"};

    private Uri chosen;
    private String chosenName;
    private String chosenType;
    private Forms.Submit submit;
    private TextView status;
    private TextView error;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        if (SessionStore.token(this) == null) {
            // The website sends signed-out visitors to Log In for this page.
            if (SessionStore.expired(this)) {
                sessionEnded();
            } else {
                startActivity(new Intent(this, SignInActivity.class).putExtra(EXTRA_DESIGN, Designs.OWN));
                finish();
            }
            return;
        }
        setContentView(R.layout.activity_artwork);
        PanelHeader.bind(this);
        status = findViewById(R.id.status);
        error = findViewById(R.id.file_error);
        submit = new Forms.Submit(findViewById(R.id.submit), findViewById(R.id.submit_spinner), findViewById(R.id.submit_label), getString(R.string.app_loading));
        findViewById(R.id.choose).setOnClickListener(v -> pick());
        findViewById(R.id.submit).setOnClickListener(v -> upload());
        TextView events = findViewById(R.id.my_events);
        underline(events);
        events.setOnClickListener(v -> {
            startActivity(new Intent(this, MyEventsActivity.class).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP));
            finish();
        });
        JSONObject user = SessionStore.user(this);
        if (user != null && user.optBoolean("has_artwork")) {
            showStatus(getString(R.string.landing_artwork_replace), false);
        }
    }

    private void pick() {
        Intent intent = new Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
            .putExtra(Intent.EXTRA_MIME_TYPES, TYPES);
        startActivityForResult(intent, PICK);
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != PICK || resultCode != RESULT_OK || data == null || data.getData() == null) {
            return;
        }
        error.setVisibility(View.GONE);
        findViewById(R.id.file_field).setSelected(false);
        Uri uri = data.getData();
        String name = null;
        long size = -1;
        try (Cursor cursor = getContentResolver().query(uri, null, null, null, null)) {
            if (cursor != null && cursor.moveToFirst()) {
                int nameIndex = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME);
                int sizeIndex = cursor.getColumnIndex(OpenableColumns.SIZE);
                name = nameIndex >= 0 ? cursor.getString(nameIndex) : null;
                size = sizeIndex >= 0 && !cursor.isNull(sizeIndex) ? cursor.getLong(sizeIndex) : -1;
            }
        }
        String type = getContentResolver().getType(uri);
        if (!allowed(type, name) || size > MAX_BYTES) {
            chosen = null;
            ((TextView) findViewById(R.id.file_name)).setText(R.string.app_no_file);
            fail(getString(R.string.landing_artwork_error));
            return;
        }
        chosen = uri;
        chosenName = name;
        chosenType = type;
        ((TextView) findViewById(R.id.file_name)).setText(name == null ? uri.getLastPathSegment() : name);
    }

    static boolean allowed(String type, String name) {
        String lower = name == null ? "" : name.toLowerCase(Locale.ROOT);
        boolean extension = lower.endsWith(".jpg") || lower.endsWith(".jpeg") || lower.endsWith(".png") || lower.endsWith(".webp") || lower.endsWith(".pdf");
        if (type == null) {
            return extension;
        }
        for (String allowed : TYPES) {
            if (allowed.equals(type)) {
                return true;
            }
        }
        return false;
    }

    private void upload() {
        if (submit.running()) {
            return;
        }
        if (chosen == null) {
            fail(getString(R.string.landing_artwork_error));
            return;
        }
        String token = SessionStore.token(this);
        if (token == null) {
            sessionEnded();
            return;
        }
        if (!submit.start()) {
            return;
        }
        ApiClient.upload(this, "api/v1/customer/artwork", "artwork", chosen, chosenName, chosenType, token, result -> {
            submit.stop();
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.ok()) {
                SessionStore.updateUser(this, result.data().optJSONObject("user"));
                showStatus(result.message(), true);
                chosen = null;
                ((TextView) findViewById(R.id.file_name)).setText(R.string.app_no_file);
                return;
            }
            String fieldError = result.fieldError("artwork");
            fail(fieldError != null ? fieldError
                : failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.app_server_error));
        });
    }

    private void fail(String message) {
        findViewById(R.id.file_field).setSelected(true);
        error.setText(message);
        error.setVisibility(View.VISIBLE);
    }

    private void showStatus(String message, boolean saved) {
        status.setText(message);
        status.setBackgroundResource(saved ? R.drawable.bg_status : 0);
        int pad = saved ? Images.dp(this, 10) : 0;
        status.setPadding(pad, pad, pad, pad);
        status.setVisibility(View.VISIBLE);
    }
}
