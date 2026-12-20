package com.pangaevents.app;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.widget.TextView;
import android.widget.Toast;

import androidx.annotation.NonNull;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Workflow 03 Guests: the event's guest list with search, pass filters, Add Guest and
 * Import Guests, read page by page from the shared backend (GuestBook). Guests can be
 * managed at any time; the recommended next action comes from EventNextAction.
 */
public class GuestsActivity extends BaseActivity implements GuestsAdapter.Listener {
    static final String EXTRA_EVENT = "event_id";
    static final String EXTRA_NOTICE = "notice";
    static final String EXTRA_GUEST = "guest";
    static final String EXTRA_REMOVED = "removed_id";
    static final String EXTRA_ADDED = "added";
    private static final int FORM = 61;
    private static final int DETAILS = 62;
    private static final int IMPORT = 63;
    private static final int SEARCH_DELAY = 350;

    private final Handler handler = new Handler(Looper.getMainLooper());
    private final Runnable searchRunnable = () -> load(1);
    private int eventId;
    private String token;
    private GuestsAdapter adapter;
    private SwipeRefreshLayout refresh;
    private LinearLayoutManager layout;
    private String search = "";
    private String filter = "all";
    private int page;
    private int lastPage = 1;
    private int request;
    private boolean loading;
    private boolean loaded;
    private boolean canEdit;
    private JSONObject next;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        eventId = getIntent().getIntExtra(EXTRA_EVENT, 0);
        if (token == null || eventId <= 0) {
            sessionEnded();
            return;
        }
        if (savedInstanceState != null) {
            search = savedInstanceState.getString("search", "");
            filter = savedInstanceState.getString("filter", "all");
        }
        setContentView(R.layout.activity_guests);
        ((TextView) findViewById(R.id.bar_title)).setText(R.string.gb_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> finish());
        refresh = findViewById(R.id.guests_refresh);
        refresh.setColorSchemeColors(getColor(R.color.green_button));
        refresh.setOnRefreshListener(() -> load(1));
        RecyclerView list = findViewById(R.id.guests_list);
        layout = new LinearLayoutManager(this);
        list.setLayoutManager(layout);
        adapter = new GuestsAdapter(this, this);
        list.setAdapter(adapter);
        list.setItemAnimator(null);
        list.addOnScrollListener(new RecyclerView.OnScrollListener() {
            @Override
            public void onScrolled(@NonNull RecyclerView view, int dx, int dy) {
                if (dy > 0 && !loading && page < lastPage && layout.findLastVisibleItemPosition() >= adapter.getItemCount() - 5) {
                    load(page + 1);
                }
            }
        });
        refresh.setRefreshing(true);
        load(1);
    }

    @Override
    protected void onSaveInstanceState(@NonNull Bundle out) {
        super.onSaveInstanceState(out);
        out.putString("search", search);
        out.putString("filter", filter);
    }

    @Override
    protected void onDestroy() {
        handler.removeCallbacks(searchRunnable);
        super.onDestroy();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (resultCode != RESULT_OK || data == null || adapter == null) return;
        String notice = data.getStringExtra(EXTRA_NOTICE);
        JSONObject guest = json(data.getStringExtra(EXTRA_GUEST));
        int removed = data.getIntExtra(EXTRA_REMOVED, 0);
        if (requestCode == DETAILS && removed > 0) {
            adapter.remove(removed);
            adapter.setNotice(notice);
            refreshTotals();
        } else if (requestCode == DETAILS && guest != null) {
            // Edited from the details screen: same place in the list.
            adapter.update(guest.optInt("id"), guest);
            if (notice != null) adapter.setNotice(notice);
            refreshTotals();
        } else if (requestCode == FORM && guest != null && !data.getBooleanExtra(EXTRA_ADDED, false)) {
            adapter.update(guest.optInt("id"), guest);
            adapter.setNotice(notice);
            refreshTotals();
        } else {
            // New guests (added or imported): they take their alphabetical place.
            adapter.setNotice(notice);
            refresh.setRefreshing(true);
            load(1);
        }
    }

    // ----- loading -----

    private void load(int wanted) {
        token = SessionStore.token(this);
        if (token == null) {
            sessionEnded();
            return;
        }
        if (wanted > 1 && loading) return;
        handler.removeCallbacks(searchRunnable);
        loading = true;
        final int mine = ++request;
        if (wanted > 1) adapter.setLoadingMore(true);
        ApiClient.get(this, query(wanted), token, result -> {
            if (mine != request || isFinishing()) return;
            loading = false;
            refresh.setRefreshing(false);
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
                if (wanted > 1) {
                    adapter.setLoadingMore(false);
                    Toast.makeText(this, result.networkFailure() ? R.string.app_network_error : R.string.gb_error_body, Toast.LENGTH_LONG).show();
                } else if (loaded) {
                    Toast.makeText(this, result.networkFailure() ? R.string.app_network_error : R.string.gb_error_body, Toast.LENGTH_LONG).show();
                } else {
                    adapter.showState(result.networkFailure() ? GuestsAdapter.STATE_OFFLINE : GuestsAdapter.STATE_ERROR);
                }
                return;
            }
            JSONObject data = result.data();
            page = data.optInt("page", 1);
            lastPage = Math.max(1, data.optInt("last_page", 1));
            canEdit = data.optBoolean("can_edit");
            next = data.optJSONObject("next");
            JSONObject event = data.optJSONObject("event");
            adapter.setHeader(event == null ? "" : event.optString("name"), data.optJSONObject("totals"), next, canEdit, filter, search);
            List<JSONObject> items = rows(data.optJSONArray("guests"));
            if (wanted > 1) {
                adapter.append(items);
            } else {
                boolean everything = search.isEmpty() && "all".equals(filter);
                adapter.replace(items, everything ? GuestsAdapter.STATE_EMPTY : GuestsAdapter.STATE_NO_RESULTS);
            }
            loaded = true;
        });
    }

    /** After an edit or a removal: new totals and next action, without moving the list. */
    private void refreshTotals() {
        MyEventsActivity.invalidate();
        ApiClient.get(this, GuestActions.path(eventId) + "?page=1", token, result -> {
            if (isFinishing() || !result.ok()) return;
            next = result.data().optJSONObject("next");
            adapter.setTotals(result.data().optJSONObject("totals"), next, true);
        });
    }

    private String query(int wanted) {
        Uri.Builder builder = Uri.parse(GuestActions.path(eventId)).buildUpon().appendQueryParameter("page", String.valueOf(wanted));
        if (!search.isEmpty()) builder.appendQueryParameter("q", search);
        if (!"all".equals(filter)) builder.appendQueryParameter("pass", filter);
        return builder.build().toString();
    }

    private static List<JSONObject> rows(JSONArray array) {
        List<JSONObject> items = new ArrayList<>();
        if (array == null) return items;
        for (int i = 0; i < array.length(); i++) {
            JSONObject item = array.optJSONObject(i);
            if (item != null) items.add(item);
        }
        return items;
    }

    static JSONObject json(String text) {
        if (text == null) return null;
        try {
            return new JSONObject(text);
        } catch (JSONException e) {
            return null;
        }
    }

    // ----- listener -----

    @Override
    public void onAdd() {
        startActivityForResult(new Intent(this, GuestFormActivity.class).putExtra(GuestFormActivity.EXTRA_EVENT, eventId), FORM);
    }

    @Override
    public void onImport() {
        startActivityForResult(new Intent(this, ImportGuestsActivity.class).putExtra(ImportGuestsActivity.EXTRA_EVENT, eventId), IMPORT);
    }

    @Override
    public void onNext() {
        if (next == null) return;
        String url = next.isNull("url") ? null : next.optString("url", null);
        if (url == null || url.isEmpty()) return;
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, R.string.app_open_browser_failed, Toast.LENGTH_LONG).show();
        }
    }

    @Override
    public void onSearch(String text) {
        search = text;
        handler.removeCallbacks(searchRunnable);
        handler.postDelayed(searchRunnable, SEARCH_DELAY);
    }

    @Override
    public void onFilter(String value) {
        if (value.equals(filter)) return;
        filter = value;
        refresh.setRefreshing(true);
        load(1);
    }

    @Override
    public void onOpen(int position, JSONObject guest) {
        startActivityForResult(new Intent(this, GuestDetailsActivity.class)
            .putExtra(GuestDetailsActivity.EXTRA_EVENT, eventId)
            .putExtra(GuestDetailsActivity.EXTRA_GUEST_ID, guest.optInt("id")), DETAILS);
    }

    @Override
    public void onMore(int position, JSONObject guest) {
        List<BottomSheet.Option> options = new ArrayList<>();
        List<Runnable> actions = new ArrayList<>();
        options.add(new BottomSheet.Option(getString(R.string.gb_view), R.drawable.ic_ui_guests, false, false));
        actions.add(() -> onOpen(position, guest));
        if (canEdit) {
            options.add(new BottomSheet.Option(getString(R.string.gb_edit), R.drawable.ic_ui_edit, false, false));
            actions.add(() -> startActivityForResult(new Intent(this, GuestFormActivity.class)
                .putExtra(GuestFormActivity.EXTRA_EVENT, eventId)
                .putExtra(GuestFormActivity.EXTRA_GUEST, guest.toString()), FORM));
            options.add(new BottomSheet.Option(getString(R.string.gb_remove), R.drawable.ic_ui_trash, false, true));
            int id = guest.optInt("id");
            actions.add(() -> GuestActions.confirmRemove(this, eventId, id, guest.optString("name"), (message, totals) -> {
                adapter.remove(id);
                adapter.setNotice(message);
                refreshTotals();
            }));
        }
        BottomSheet.show(this, guest.optString("name"), options.toArray(new BottomSheet.Option[0]), index -> actions.get(index).run());
    }

    @Override
    public void onStateAction(String state) {
        if (GuestsAdapter.STATE_EMPTY.equals(state)) {
            onAdd();
            return;
        }
        if (GuestsAdapter.STATE_NO_RESULTS.equals(state)) {
            search = "";
            filter = "all";
        }
        refresh.setRefreshing(true);
        load(1);
    }
}
