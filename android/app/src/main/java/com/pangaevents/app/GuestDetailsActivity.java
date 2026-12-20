package com.pangaevents.app;

import android.content.Intent;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Workflow 03 Guest Details: phone, pass, entries, the existing guest code and QR state,
 * admission counters and history, and the RSVP reply. Edit and Remove are in the app bar
 * menu and below the details. Nothing here issues or rotates a QR code.
 */
public class GuestDetailsActivity extends BaseActivity {
    static final String EXTRA_EVENT = "event_id";
    static final String EXTRA_GUEST_ID = "guest_id";
    private static final int EDIT = 71;

    private int eventId;
    private int guestId;
    private String token;
    private JSONObject guest;
    private boolean canEdit;
    private boolean loading;
    private SwipeRefreshLayout refresh;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        eventId = getIntent().getIntExtra(EXTRA_EVENT, 0);
        guestId = getIntent().getIntExtra(EXTRA_GUEST_ID, 0);
        if (token == null || eventId <= 0 || guestId <= 0) {
            sessionEnded();
            return;
        }
        setContentView(R.layout.activity_guest_details);
        ((TextView) findViewById(R.id.bar_title)).setText(R.string.gb_details_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> finish());
        View menu = findViewById(R.id.bar_menu);
        menu.setContentDescription(getString(R.string.gb_details_options));
        menu.setOnClickListener(v -> showOptions());
        refresh = findViewById(R.id.gd_refresh);
        refresh.setColorSchemeColors(getColor(R.color.green_button));
        refresh.setOnRefreshListener(this::load);
        findViewById(R.id.gd_edit).setOnClickListener(v -> edit());
        findViewById(R.id.gd_remove).setOnClickListener(v -> remove());
        sizeStartIcon(findViewById(R.id.gd_edit));
        sizeStartIcon(findViewById(R.id.gd_remove));
        centerIcon(findViewById(R.id.gd_edit));
        centerIcon(findViewById(R.id.gd_remove));
        load();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != EDIT || resultCode != RESULT_OK || data == null) return;
        JSONObject updated = GuestsActivity.json(data.getStringExtra(GuestsActivity.EXTRA_GUEST));
        String notice = data.getStringExtra(GuestsActivity.EXTRA_NOTICE);
        if (updated != null) {
            guest = updated;
            show();
        }
        Forms.showAlert(findViewById(R.id.gd_notice), notice);
        // The list updates this row in place when the customer goes back.
        setResult(RESULT_OK, new Intent()
            .putExtra(GuestsActivity.EXTRA_GUEST, guest == null ? null : guest.toString())
            .putExtra(GuestsActivity.EXTRA_NOTICE, notice));
    }

    private void load() {
        if (loading) return;
        loading = true;
        ApiClient.get(this, GuestActions.path(eventId, guestId), token, result -> {
            if (isFinishing()) return;
            loading = false;
            refresh.setRefreshing(false);
            findViewById(R.id.gd_loading).setVisibility(View.GONE);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.status == 404) {
                Toast.makeText(this, R.string.gb_error_body, Toast.LENGTH_LONG).show();
                finish();
                return;
            }
            if (!result.ok()) {
                if (guest == null) {
                    showError(result.networkFailure());
                } else {
                    Toast.makeText(this, result.networkFailure() ? R.string.app_network_error : R.string.gb_error_body, Toast.LENGTH_LONG).show();
                }
                return;
            }
            guest = result.data().optJSONObject("guest");
            canEdit = result.data().optBoolean("can_edit");
            show();
        });
    }

    private void show() {
        if (guest == null) return;
        findViewById(R.id.gd_error).setVisibility(View.GONE);
        findViewById(R.id.gd_content).setVisibility(View.VISIBLE);
        findViewById(R.id.bar_menu).setVisibility(canEdit ? View.VISIBLE : View.INVISIBLE);
        ((TextView) findViewById(R.id.gd_initials)).setText(guest.optString("initials"));
        ((TextView) findViewById(R.id.gd_name)).setText(guest.optString("name"));
        String meta = guest.optString("pass_label") + " · " + guest.optString("entries_label");
        if (guest.optBoolean("cancelled")) meta += " · " + getString(R.string.gb_cancelled);
        ((TextView) findViewById(R.id.gd_meta)).setText(meta);

        LinearLayout facts = findViewById(R.id.gd_facts);
        facts.removeAllViews();
        String phone = text(guest, "phone_display");
        addFact(facts, R.drawable.ic_ui_phone, getString(R.string.gb_details_phone), phone == null ? getString(R.string.gb_not_provided) : phone);
        addFact(facts, R.drawable.ic_ui_entries, getString(R.string.gb_details_entries), String.valueOf(guest.optInt("allowed_entries")));
        addFact(facts, R.drawable.ic_ui_qr, getString(R.string.gb_details_code), guest.optString("manual_code"));
        addFact(facts, R.drawable.ic_ui_check, getString(R.string.gb_details_qr),
            getString(guest.optBoolean("qr_active") ? R.string.gb_details_qr_active : R.string.gb_details_qr_inactive));
        String added = text(guest, "added_label");
        if (added != null) addFact(facts, R.drawable.ic_ui_calendar, getString(R.string.gb_details_added), added);

        JSONObject admission = guest.optJSONObject("admission");
        int used = admission == null ? 0 : admission.optInt("used");
        int remaining = admission == null ? 0 : admission.optInt("remaining");
        ((TextView) findViewById(R.id.gd_used)).setText(String.valueOf(used));
        ((TextView) findViewById(R.id.gd_remaining)).setText(String.valueOf(remaining));
        findViewById(R.id.gd_used_box).setContentDescription(used + " " + getString(R.string.gb_details_used));
        findViewById(R.id.gd_remaining_box).setContentDescription(remaining + " " + getString(R.string.gb_details_remaining));
        LinearLayout history = findViewById(R.id.gd_history);
        history.removeAllViews();
        JSONArray items = admission == null ? null : admission.optJSONArray("history");
        if (items == null || items.length() == 0) {
            history.addView(line(getString(R.string.gb_details_no_history), null));
        } else {
            history.addView(subhead(getString(R.string.gb_details_history)));
            for (int i = 0; i < items.length(); i++) {
                JSONObject item = items.optJSONObject(i);
                if (item == null) continue;
                String when = item.optString("at_label");
                String gate = text(item, "gate");
                history.addView(line(gate == null ? when : when + " · " + gate, item.optString("entries_label")));
            }
        }

        LinearLayout rsvp = findViewById(R.id.gd_rsvp);
        rsvp.removeAllViews();
        JSONObject reply = guest.optJSONObject("rsvp");
        if (!guest.optBoolean("rsvp_enabled")) {
            rsvp.addView(line(getString(R.string.gb_details_rsvp_off), null));
        } else if (reply == null) {
            rsvp.addView(line(getString(R.string.gb_details_rsvp_none), null));
        } else {
            TextView answer = subhead(reply.optString("label"));
            answer.setTextColor(getColor("not_attending".equals(reply.optString("response")) ? R.color.alert_error_text : R.color.green_button));
            rsvp.addView(answer);
            if (!reply.isNull("attending_count")) rsvp.addView(line(getString(R.string.gb_details_rsvp_people), String.valueOf(reply.optInt("attending_count"))));
            String when = text(reply, "responded_at");
            if (when != null) rsvp.addView(line(getString(R.string.gb_details_rsvp_when), when));
            String note = text(reply, "note");
            if (note != null) rsvp.addView(line(getString(R.string.gb_details_rsvp_note) + ": " + note, null));
        }

        boolean removable = guest.optBoolean("removable");
        findViewById(R.id.gd_edit).setVisibility(canEdit ? View.VISIBLE : View.GONE);
        findViewById(R.id.gd_remove).setVisibility(canEdit && removable ? View.VISIBLE : View.GONE);
        findViewById(R.id.gd_remove_note).setVisibility(canEdit && !removable ? View.VISIBLE : View.GONE);
    }

    private void showError(boolean offline) {
        findViewById(R.id.gd_content).setVisibility(View.GONE);
        View error = findViewById(R.id.gd_error);
        error.setVisibility(View.VISIBLE);
        ((ImageView) error.findViewById(R.id.state_icon)).setImageResource(R.drawable.ic_ui_alert);
        ((TextView) error.findViewById(R.id.state_title)).setText(R.string.gb_error_title);
        ((TextView) error.findViewById(R.id.state_body)).setText(offline ? R.string.app_network_error : R.string.gb_error_body);
        TextView retry = error.findViewById(R.id.state_action);
        retry.setText(R.string.app_retry);
        retry.setOnClickListener(v -> {
            error.setVisibility(View.GONE);
            findViewById(R.id.gd_loading).setVisibility(View.VISIBLE);
            load();
        });
    }

    private void showOptions() {
        if (guest == null || !canEdit) return;
        List<BottomSheet.Option> options = new ArrayList<>();
        List<Runnable> actions = new ArrayList<>();
        options.add(new BottomSheet.Option(getString(R.string.gb_edit), R.drawable.ic_ui_edit, false, false));
        actions.add(this::edit);
        if (guest.optBoolean("removable")) {
            options.add(new BottomSheet.Option(getString(R.string.gb_remove), R.drawable.ic_ui_trash, false, true));
            actions.add(this::remove);
        }
        BottomSheet.show(this, guest.optString("name"), options.toArray(new BottomSheet.Option[0]), index -> actions.get(index).run());
    }

    private void edit() {
        if (guest == null) return;
        startActivityForResult(new Intent(this, GuestFormActivity.class)
            .putExtra(GuestFormActivity.EXTRA_EVENT, eventId)
            .putExtra(GuestFormActivity.EXTRA_GUEST, guest.toString()), EDIT);
    }

    private void remove() {
        if (guest == null) return;
        GuestActions.confirmRemove(this, eventId, guestId, guest.optString("name"), (message, totals) -> {
            setResult(RESULT_OK, new Intent()
                .putExtra(GuestsActivity.EXTRA_REMOVED, guestId)
                .putExtra(GuestsActivity.EXTRA_NOTICE, message));
            finish();
        });
    }

    private void addFact(LinearLayout parent, int icon, String label, String value) {
        View row = LayoutInflater.from(this).inflate(R.layout.item_guest_fact, parent, false);
        ((ImageView) row.findViewById(R.id.fact_icon)).setImageResource(icon);
        ((TextView) row.findViewById(R.id.fact_label)).setText(label);
        ((TextView) row.findViewById(R.id.fact_value)).setText(value);
        row.setContentDescription(label + ": " + value);
        parent.addView(row);
    }

    private TextView subhead(String value) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextColor(getColor(R.color.emerald));
        view.setTextSize(15);
        view.setTypeface(getResources().getFont(R.font.inter_bold));
        view.setPadding(0, Images.dp(this, 6), 0, Images.dp(this, 4));
        return view;
    }

    private View line(String label, String value) {
        View row = LayoutInflater.from(this).inflate(R.layout.item_guests_summary_row, null, false);
        ((TextView) row.findViewById(R.id.gs_label)).setText(label);
        TextView valueView = row.findViewById(R.id.gs_value);
        valueView.setText(value);
        valueView.setVisibility(value == null ? View.GONE : View.VISIBLE);
        return row;
    }

    private static String text(JSONObject object, String key) {
        return object == null || object.isNull(key) ? null : object.optString(key, null);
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
