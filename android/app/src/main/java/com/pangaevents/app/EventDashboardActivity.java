package com.pangaevents.app;

import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.ImageView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Workflow 02 Event Dashboard: the event, its figures, the one recommended next action
 * (decided by the backend's EventNextAction) and the Invitation Card, Guests and Share
 * Invitations activities. Guests (Workflow 03) and Invitation Card (Workflow 04) are
 * native; Share Invitations opens the website screen.
 */
public class EventDashboardActivity extends BaseActivity {
    static final String EXTRA_ID = "event_id";
    static final String EXTRA_NOTICE = "notice";
    private static final int EDIT = 51;

    private int eventId;
    private String token;
    private JSONObject event;
    private SwipeRefreshLayout refresh;
    private boolean loading;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        eventId = getIntent().getIntExtra(EXTRA_ID, 0);
        if (token == null || eventId <= 0) {
            sessionEnded();
            return;
        }
        setContentView(R.layout.activity_event_dashboard);
        ((TextView) findViewById(R.id.bar_title)).setText(R.string.ce_dashboard_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> finish());
        View menu = findViewById(R.id.bar_menu);
        menu.setOnClickListener(v -> showOptions());
        refresh = findViewById(R.id.dash_refresh);
        refresh.setColorSchemeColors(getColor(R.color.green_button));
        refresh.setOnRefreshListener(this::load);
        bindStat(R.id.stat_guests, R.string.ce_dashboard_guests);
        bindStat(R.id.stat_entries, R.string.ce_dashboard_entries_short);
        bindStat(R.id.stat_shared, R.string.ce_dashboard_shared);
        bindActivity(R.id.act_invitation, R.drawable.ic_ui_image, R.string.ce_dashboard_invitation_title, R.string.ce_dashboard_invitation_body);
        bindActivity(R.id.act_guests, R.drawable.ic_ui_guests, R.string.ce_dashboard_guests_activity_title, R.string.ce_dashboard_guests_activity_body);
        bindActivity(R.id.act_share, R.drawable.ic_ui_send, R.string.ce_dashboard_share_title, R.string.ce_dashboard_share_body);
        TextView settings = findViewById(R.id.dash_settings);
        sizeStartIcon(settings, 20);
        settings.setOnClickListener(v -> edit());
        String notice = getIntent().getStringExtra(EXTRA_NOTICE);
        if (savedInstanceState == null && notice != null) showNotice(notice);
    }

    @Override
    protected void onResume() {
        super.onResume();
        // Coming back from the website or the edit screen: the next action may have changed.
        load();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode == EDIT && resultCode == RESULT_OK && data != null) {
            showNotice(data.getStringExtra(EXTRA_NOTICE));
        }
    }

    private void load() {
        if (loading) return;
        token = SessionStore.token(this);
        if (token == null) {
            sessionEnded();
            return;
        }
        loading = true;
        ApiClient.get(this, "api/v1/customer/events/" + eventId, token, result -> {
            loading = false;
            refresh.setRefreshing(false);
            findViewById(R.id.dash_loading).setVisibility(View.GONE);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.status == 404) {
                MyEventsActivity.invalidate();
                Toast.makeText(this, R.string.ce_list_no_results_title, Toast.LENGTH_LONG).show();
                finish();
                return;
            }
            if (!result.ok()) {
                if (event == null) {
                    showError(result.networkFailure());
                } else {
                    Toast.makeText(this, result.networkFailure() ? R.string.app_network_error : R.string.ce_dashboard_unavailable, Toast.LENGTH_LONG).show();
                }
                return;
            }
            event = result.data().optJSONObject("event");
            show();
        });
    }

    private void show() {
        findViewById(R.id.dash_error).setVisibility(View.GONE);
        findViewById(R.id.dash_content).setVisibility(View.VISIBLE);
        findViewById(R.id.bar_menu).setVisibility(View.VISIBLE);
        String type = event.isNull("type") ? null : event.optString("type");
        EventTypes.bindCover(this, findViewById(R.id.dash_cover), findViewById(R.id.dash_cover_image), findViewById(R.id.dash_cover_icon), type);
        ((TextView) findViewById(R.id.dash_name)).setText(event.optString("name"));
        TextView typeView = findViewById(R.id.dash_type);
        String typeLabel = event.isNull("type_label") ? null : event.optString("type_label");
        typeView.setText(typeLabel);
        typeView.setVisibility(typeLabel == null ? View.GONE : View.VISIBLE);
        TextView date = findViewById(R.id.dash_date);
        String dateLabel = event.isNull("date_label") ? null : event.optString("date_label");
        String time = event.isNull("time") ? null : event.optString("time");
        date.setText(dateLabel == null ? getString(R.string.ce_list_date_missing) : dateLabel + (time == null ? "" : " · " + time));
        TextView venue = findViewById(R.id.dash_venue);
        String venueName = event.isNull("venue") ? "" : event.optString("venue");
        venue.setText(venueName.isEmpty() ? getString(R.string.ce_list_venue_missing) : venueName);
        sizeStartIcon(date, 17);
        sizeStartIcon(venue, 17);

        JSONObject stats = event.optJSONObject("stats");
        setStat(R.id.stat_guests, stats == null ? 0 : stats.optInt("guests"));
        setStat(R.id.stat_entries, stats == null ? 0 : stats.optInt("expected_entries"));
        setStat(R.id.stat_shared, stats == null ? 0 : stats.optInt("shared"));

        JSONObject next = event.optJSONObject("next");
        View nextCard = findViewById(R.id.dash_next);
        if (next == null) {
            nextCard.setVisibility(View.GONE);
        } else {
            nextCard.setVisibility(View.VISIBLE);
            String activity = next.optString("activity");
            ((ImageView) findViewById(R.id.dash_next_icon)).setImageResource("invitation".equals(activity) ? R.drawable.ic_ui_image
                : "share".equals(activity) ? R.drawable.ic_ui_send : R.drawable.ic_ui_guests);
            ((TextView) findViewById(R.id.dash_next_title)).setText(next.optString("title"));
            ((TextView) findViewById(R.id.dash_next_body)).setText(next.optString("body"));
            TextView button = findViewById(R.id.dash_next_button);
            button.setText(next.optString("button"));
            // Guest and invitation steps open native screens; sharing opens the website.
            button.setOnClickListener(v -> {
                if ("guests".equals(activity)) openGuests();
                else if ("invitation".equals(activity)) openCard();
                else openLink(next.optString("url"));
            });
            nextCard.setContentDescription(next.optString("title") + ". " + next.optString("body"));
        }

        JSONObject links = event.optJSONObject("links");
        // Workflow 04: Invitation Card is native (gallery + on-card editor).
        View cardRow = findViewById(R.id.act_invitation);
        cardRow.setOnClickListener(v -> openCard());
        cardRow.setContentDescription(((TextView) cardRow.findViewById(R.id.act_title)).getText() + ". "
            + ((TextView) cardRow.findViewById(R.id.act_body)).getText());
        View guestsRow = findViewById(R.id.act_guests);
        guestsRow.setOnClickListener(v -> openGuests());
        guestsRow.setContentDescription(((TextView) guestsRow.findViewById(R.id.act_title)).getText() + ". "
            + ((TextView) guestsRow.findViewById(R.id.act_body)).getText());
        setActivityLink(R.id.act_share, links, "share");
        findViewById(R.id.dash_settings).setVisibility(event.optBoolean("can_edit") ? View.VISIBLE : View.GONE);
    }

    private void showError(boolean offline) {
        findViewById(R.id.dash_content).setVisibility(View.GONE);
        View error = findViewById(R.id.dash_error);
        error.setVisibility(View.VISIBLE);
        error.findViewById(R.id.state_art).setVisibility(View.GONE);
        ((ImageView) error.findViewById(R.id.state_icon)).setImageResource(R.drawable.ic_ui_alert);
        ((TextView) error.findViewById(R.id.state_title)).setText(R.string.ce_list_error_title);
        ((TextView) error.findViewById(R.id.state_body)).setText(offline ? R.string.app_network_error : R.string.ce_dashboard_unavailable);
        TextView retry = error.findViewById(R.id.state_action);
        retry.setText(R.string.app_retry);
        retry.setOnClickListener(v -> {
            findViewById(R.id.dash_loading).setVisibility(View.VISIBLE);
            error.setVisibility(View.GONE);
            load();
        });
    }

    private void showOptions() {
        if (event == null) return;
        List<BottomSheet.Option> options = new ArrayList<>();
        List<Runnable> actions = new ArrayList<>();
        if (event.optBoolean("can_edit")) {
            options.add(new BottomSheet.Option(getString(R.string.ce_dashboard_edit), R.drawable.ic_ui_edit, false, false));
            actions.add(this::edit);
        }
        JSONObject links = event.optJSONObject("links");
        if (links != null) {
            options.add(new BottomSheet.Option(getString(R.string.ce_dashboard_rsvp), R.drawable.ic_ui_check, false, false));
            actions.add(() -> openLink(links.optString("rsvp")));
            options.add(new BottomSheet.Option(getString(R.string.ce_dashboard_history), R.drawable.ic_ui_send, false, false));
            actions.add(() -> openLink(links.optString("history")));
        }
        if (event.optBoolean("can_delete")) {
            options.add(new BottomSheet.Option(getString(R.string.ce_dashboard_delete), R.drawable.ic_ui_trash, false, true));
            actions.add(this::confirmDelete);
        }
        BottomSheet.show(this, event.optString("name"), options.toArray(new BottomSheet.Option[0]), index -> actions.get(index).run());
    }

    private void edit() {
        startActivityForResult(new Intent(this, EventFormActivity.class).putExtra(EventFormActivity.EXTRA_ID, eventId), EDIT);
    }

    /** Deleting is permanent, so the event name must be typed, as on the website. */
    private void confirmDelete() {
        EditText input = new EditText(this);
        input.setInputType(InputType.TYPE_CLASS_TEXT);
        input.setHint(R.string.app_delete_type_name);
        input.setSingleLine(true);
        FrameLayout box = new FrameLayout(this);
        int pad = Images.dp(this, 20);
        box.setPadding(pad, Images.dp(this, 4), pad, 0);
        box.addView(input);
        AlertDialog dialog = new AlertDialog.Builder(this)
            .setTitle(R.string.app_delete_confirm_title)
            .setMessage(getString(R.string.cm_event_delete_intro))
            .setView(box)
            .setNegativeButton(R.string.app_cancel, null)
            .setPositiveButton(R.string.app_delete, null)
            .create();
        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String typed = input.getText().toString().trim();
            if (!typed.equalsIgnoreCase(event.optString("name").trim())) {
                input.setError(getString(R.string.cm_event_confirm_mismatch));
                return;
            }
            v.setEnabled(false);
            delete(typed, dialog);
        }));
        dialog.show();
    }

    private void delete(String typed, AlertDialog dialog) {
        JSONObject body = new JSONObject();
        try {
            body.put("confirm_name", typed);
        } catch (JSONException ignored) {
            // A plain string cannot fail.
        }
        ApiClient.delete(this, "api/v1/customer/events/" + eventId, body, token, result -> {
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
            if (result.ok()) {
                dialog.dismiss();
                MyEventsActivity.invalidate();
                Toast.makeText(this, result.message(), Toast.LENGTH_LONG).show();
                finish();
                return;
            }
            String error = result.fieldError("confirm_name");
            Toast.makeText(this, error != null ? error : failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.ce_form_failed), Toast.LENGTH_LONG).show();
        });
    }

    private void openGuests() {
        startActivity(new Intent(this, GuestsActivity.class).putExtra(GuestsActivity.EXTRA_EVENT, eventId));
    }

    private void openCard() {
        startActivity(new Intent(this, CardActivity.class).putExtra(CardActivity.EXTRA_EVENT, eventId));
    }

    private void openLink(String url) {
        if (url == null || url.isEmpty()) return;
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, R.string.app_open_browser_failed, Toast.LENGTH_LONG).show();
        }
    }

    private void showNotice(String message) {
        if (message == null || message.isEmpty()) return;
        Forms.showAlert(findViewById(R.id.dash_notice), message);
    }

    private void bindStat(int id, int label) {
        ((TextView) findViewById(id).findViewById(R.id.stat_label)).setText(label);
    }

    private void setStat(int id, int value) {
        View tile = findViewById(id);
        ((TextView) tile.findViewById(R.id.stat_value)).setText(java.text.NumberFormat.getIntegerInstance().format(value));
        tile.setContentDescription(value + " " + ((TextView) tile.findViewById(R.id.stat_label)).getText());
    }

    private void bindActivity(int id, int icon, int title, int body) {
        View row = findViewById(id);
        ((ImageView) row.findViewById(R.id.act_icon)).setImageResource(icon);
        ((TextView) row.findViewById(R.id.act_title)).setText(title);
        ((TextView) row.findViewById(R.id.act_body)).setText(body);
    }

    private void setActivityLink(int id, JSONObject links, String key) {
        View row = findViewById(id);
        String url = links == null ? null : links.optString(key, null);
        row.setOnClickListener(v -> openLink(url));
        row.setContentDescription(((TextView) row.findViewById(R.id.act_title)).getText() + ". "
            + ((TextView) row.findViewById(R.id.act_body)).getText() + ". " + getString(R.string.app_opens_website));
    }

    private void sizeStartIcon(TextView view, float dp) {
        android.graphics.drawable.Drawable icon = view.getCompoundDrawablesRelative()[0];
        if (icon != null) {
            int size = Images.dp(this, dp);
            icon.setBounds(0, 0, size, size);
            view.setCompoundDrawablesRelative(icon, null, null, null);
        }
    }
}
