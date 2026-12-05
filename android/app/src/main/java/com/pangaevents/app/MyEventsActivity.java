package com.pangaevents.app;

import android.content.Intent;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.DateFormat;
import java.text.ParseException;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;

/**
 * The authenticated destination (website customer.home) as far as Workflow 01
 * reaches: the account's design or artwork, its authorized events (read-only)
 * and sign-out. Event management belongs to later workflows.
 */
public class MyEventsActivity extends BaseActivity {
    private String token;
    private boolean loading;
    private boolean signingOut;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        if (token == null) {
            if (SessionStore.expired(this)) {
                sessionEnded();
            } else {
                startActivity(new Intent(this, LandingActivity.class).putExtra(LandingActivity.EXTRA_SHOW, true));
                finish();
            }
            return;
        }
        setContentView(R.layout.activity_my_events);
        RecoveryHeader.bind(this, v -> openLanding(false));
        findViewById(R.id.header_back).setVisibility(View.INVISIBLE);
        findViewById(R.id.sign_out).setOnClickListener(v -> signOut());
        findViewById(R.id.retry).setOnClickListener(v -> load());
        showUser(SessionStore.user(this));
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (token != null && !signingOut) {
            load();
        }
    }

    private void load() {
        if (loading) {
            return;
        }
        token = SessionStore.token(this);
        if (token == null) {
            sessionEnded();
            return;
        }
        loading = true;
        findViewById(R.id.retry).setVisibility(View.GONE);
        Forms.showAlert(findViewById(R.id.alert_error), null);
        if (((ViewGroup) findViewById(R.id.events)).getChildCount() == 0) {
            findViewById(R.id.loading).setVisibility(View.VISIBLE);
        }
        ApiClient.get(this, "api/v1/customer/me", token, result -> {
            loading = false;
            findViewById(R.id.loading).setVisibility(View.GONE);
            if (result.unauthenticated() || result.status == 403) {
                sessionEnded();
                return;
            }
            if (!result.ok()) {
                Forms.showAlert(findViewById(R.id.alert_error), result.networkFailure()
                    ? getString(R.string.app_network_error)
                    : getString(R.string.events_error_title) + ". " + getString(R.string.events_error_body));
                findViewById(R.id.retry).setVisibility(View.VISIBLE);
                return;
            }
            JSONObject data = result.data();
            JSONObject user = data.optJSONObject("user");
            SessionStore.updateUser(this, user);
            showUser(user);
            if (data.optBoolean("events_unavailable")) {
                Forms.showAlert(findViewById(R.id.alert_error), getString(R.string.events_error_title) + ". " + getString(R.string.events_error_body));
                findViewById(R.id.retry).setVisibility(View.VISIBLE);
                return;
            }
            showEvents(data.optJSONArray("events"));
        });
    }

    private void showUser(JSONObject user) {
        if (user == null) {
            return;
        }
        ((TextView) findViewById(R.id.signed_in)).setText(getString(R.string.events_signed_in, user.optString("name")));
        View notice = findViewById(R.id.design_notice);
        TextView text = findViewById(R.id.design_text);
        TextView action = findViewById(R.id.design_action);
        underline(action);
        String designName = user.isNull("design_name") ? null : user.optString("design_name");
        if (designName != null && !designName.isEmpty()) {
            text.setText(getString(R.string.landing_chosen) + " · " + designName);
            action.setText(R.string.landing_change);
            action.setOnClickListener(v -> openLanding(true));
            notice.setVisibility(View.VISIBLE);
        } else if (user.optBoolean("has_artwork")) {
            text.setText(R.string.landing_artwork_on_account);
            action.setText(R.string.landing_artwork_manage);
            action.setOnClickListener(v -> startActivity(new Intent(this, ArtworkActivity.class)));
            notice.setVisibility(View.VISIBLE);
        } else {
            notice.setVisibility(View.GONE);
        }
    }

    private void showEvents(JSONArray events) {
        ViewGroup list = findViewById(R.id.events);
        list.removeAllViews();
        int count = events == null ? 0 : events.length();
        findViewById(R.id.empty).setVisibility(count == 0 ? View.VISIBLE : View.GONE);
        LayoutInflater inflater = getLayoutInflater();
        for (int i = 0; i < count; i++) {
            JSONObject event = events.optJSONObject(i);
            View row = inflater.inflate(R.layout.item_event, list, false);
            ((TextView) row.findViewById(R.id.event_name)).setText(event.optString("name"));
            ((TextView) row.findViewById(R.id.event_status)).setText(statusLabel(event.optString("status")));
            String date = event.isNull("date") ? null : event.optString("date");
            ((TextView) row.findViewById(R.id.event_date)).setText(date == null || date.isEmpty() ? getString(R.string.events_date_missing) : formatDate(date));
            String venue = event.isNull("venue") ? null : event.optString("venue");
            ((TextView) row.findViewById(R.id.event_venue)).setText(venue == null || venue.isEmpty() ? getString(R.string.events_venue_missing) : venue);
            list.addView(row);
        }
    }

    private String statusLabel(String status) {
        switch (status) {
            case "ongoing": return getString(R.string.events_statuses_ongoing);
            case "completed": return getString(R.string.events_statuses_completed);
            case "archived": return getString(R.string.events_statuses_archived);
            case "cancelled": return getString(R.string.events_statuses_cancelled);
            default: return getString(R.string.events_statuses_upcoming);
        }
    }

    private String formatDate(String isoDate) {
        try {
            Date date = new SimpleDateFormat("yyyy-MM-dd", Locale.US).parse(isoDate);
            return DateFormat.getDateInstance(DateFormat.LONG, new Locale(Lang.current(this))).format(date);
        } catch (ParseException e) {
            return isoDate;
        }
    }

    /** Revokes this device's token on the server, then forgets it locally. */
    private void signOut() {
        if (signingOut) {
            return;
        }
        signingOut = true;
        findViewById(R.id.sign_out).setEnabled(false);
        findViewById(R.id.sign_out_spinner).setVisibility(View.VISIBLE);
        ApiClient.post(this, "api/v1/customer/logout", null, token, result -> {
            // Signed out locally in every case; offline, the server token simply expires.
            SessionStore.clear(this);
            startActivity(new Intent(this, SignInActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK));
            finish();
        });
    }

    private void openLanding(boolean designs) {
        Intent intent = new Intent(this, LandingActivity.class).putExtra(LandingActivity.EXTRA_SHOW, true);
        if (designs) {
            intent.putExtra(LandingActivity.EXTRA_SECTION, "designs");
        }
        startActivity(intent);
    }
}
