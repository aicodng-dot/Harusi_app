package com.pangaevents.app;

import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.os.Parcelable;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ImageView;
import android.widget.TextView;

import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Workflow 02 home after sign-in: Events (My Events), Help and Account tabs with a
 * bottom navigation bar. Events come from /api/v1/customer/events (same list,
 * order, filters and progress as the website).
 */
public class MyEventsActivity extends BaseActivity implements EventsAdapter.Listener {
    static final String EXTRA_TAB = "tab";
    private static final int SEARCH_DELAY = 350;

    // Last list shown, so returning to the screen or rotating never flashes an empty state.
    private static List<JSONObject> cachedEvents;
    private static String cachedFilter = "all";
    private static String cachedSearch = "";

    private final Handler handler = new Handler(Looper.getMainLooper());
    private final List<JSONObject> events = new ArrayList<>();
    private String token;
    private String filter = "all";
    private String search = "";
    private int page = 1;
    private int lastPage = 1;
    private boolean loading;
    private int requestSerial;
    private String tab = "events";
    private EventsAdapter adapter;
    private RecyclerView list;
    private SwipeRefreshLayout refresh;
    private Parcelable listState;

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
        setContentView(R.layout.activity_home);
        if (savedInstanceState != null) {
            tab = savedInstanceState.getString(EXTRA_TAB, "events");
            listState = savedInstanceState.getParcelable("list");
        } else if (getIntent().getStringExtra(EXTRA_TAB) != null) {
            tab = getIntent().getStringExtra(EXTRA_TAB);
        }
        filter = cachedFilter;
        search = cachedSearch;

        bindAppBars();
        bindNavigation();
        bindEventsTab();
        bindHelpTab();
        bindAccountTab();
        selectTab(tab, false);
    }

    @Override
    protected void onResume() {
        super.onResume();
        token = SessionStore.token(this);
        if (token == null) {
            sessionEnded();
            return;
        }
        // Progress may have changed elsewhere (website, dashboard): refresh quietly.
        load(true, false);
        refreshAccount();
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        outState.putString(EXTRA_TAB, tab);
        if (list != null && list.getLayoutManager() != null) {
            outState.putParcelable("list", list.getLayoutManager().onSaveInstanceState());
        }
    }

    @Override
    protected void onDestroy() {
        super.onDestroy();
        handler.removeCallbacksAndMessages(null);
    }

    @Override
    public void onBackPressed() {
        if (!"events".equals(tab)) {
            selectTab("events", true);
            return;
        }
        super.onBackPressed();
    }

    // ---- App bars and bottom navigation ----------------------------------------------------

    private void bindAppBars() {
        for (int id : new int[] {R.id.tab_events, R.id.tab_help, R.id.tab_account}) {
            View tabView = findViewById(id);
            ((TextView) tabView.findViewById(R.id.appbar_wordmark)).setText(SignInActivity.wordmark(0xFFB9862D));
            tabView.findViewById(R.id.appbar_account).setOnClickListener(v -> selectTab("account", true));
        }
    }

    private void bindNavigation() {
        bindNav(R.id.nav_events, R.drawable.ic_ui_events, R.string.ce_nav_events, "events");
        bindNav(R.id.nav_help, R.drawable.ic_ui_help, R.string.ce_nav_help, "help");
        bindNav(R.id.nav_account, R.drawable.ic_ui_account, R.string.ce_nav_account, "account");
    }

    private void bindNav(int id, int icon, int label, String key) {
        View item = findViewById(id);
        ((ImageView) item.findViewById(R.id.nav_icon)).setImageResource(icon);
        ((TextView) item.findViewById(R.id.nav_label)).setText(label);
        item.setOnClickListener(v -> {
            if (key.equals(tab) && "events".equals(key)) {
                list.smoothScrollToPosition(0);
            }
            selectTab(key, true);
        });
    }

    private void selectTab(String key, boolean animate) {
        tab = key;
        int[][] tabs = {{R.id.tab_events, R.id.nav_events}, {R.id.tab_help, R.id.nav_help}, {R.id.tab_account, R.id.nav_account}};
        String[] keys = {"events", "help", "account"};
        for (int i = 0; i < keys.length; i++) {
            boolean selected = keys[i].equals(key);
            View content = findViewById(tabs[i][0]);
            if (selected && content.getVisibility() != View.VISIBLE && animate && Motion.enabled(this)) {
                content.setAlpha(0f);
                content.animate().alpha(1f).setDuration(160).start();
            }
            content.setVisibility(selected ? View.VISIBLE : View.GONE);
            View nav = findViewById(tabs[i][1]);
            int color = getColor(selected ? R.color.emerald : R.color.w2_nav_idle);
            ((ImageView) nav.findViewById(R.id.nav_icon)).setImageTintList(android.content.res.ColorStateList.valueOf(color));
            TextView label = nav.findViewById(R.id.nav_label);
            label.setTextColor(color);
            nav.findViewById(R.id.nav_indicator).setVisibility(selected ? View.VISIBLE : View.INVISIBLE);
            nav.setSelected(selected);
            nav.setContentDescription(label.getText() + (selected ? " ✓" : ""));
        }
    }

    // ---- Events tab ------------------------------------------------------------------------------

    private void bindEventsTab() {
        list = findViewById(R.id.events_list);
        refresh = findViewById(R.id.events_refresh);
        refresh.setColorSchemeColors(getColor(R.color.green_button));
        refresh.setOnRefreshListener(() -> load(true, true));
        LinearLayoutManager layout = new LinearLayoutManager(this);
        list.setLayoutManager(layout);
        adapter = new EventsAdapter(this, this);
        adapter.setFilter(filter);
        adapter.setSearch(search);
        adapter.setNotice(designNotice(SessionStore.user(this)));
        list.setAdapter(adapter);
        list.addOnScrollListener(new RecyclerView.OnScrollListener() {
            @Override
            public void onScrolled(RecyclerView view, int dx, int dy) {
                if (dy > 0 && !loading && page < lastPage && layout.findLastVisibleItemPosition() >= adapter.getItemCount() - 3) {
                    loadMore();
                }
            }
        });
        if (cachedEvents != null) {
            events.addAll(cachedEvents);
            render(false);
            if (listState != null) layout.onRestoreInstanceState(listState);
        } else {
            adapter.showSkeletons();
        }
    }

    /** Reloads page 1. A quiet refresh keeps the current list on screen until the answer arrives. */
    private void load(boolean quiet, boolean pulled) {
        int serial = ++requestSerial;
        loading = true;
        if (!quiet && events.isEmpty()) adapter.showSkeletons();
        Uri.Builder path = Uri.parse("api/v1/customer/events").buildUpon().appendQueryParameter("page", "1");
        if (!"all".equals(filter)) path.appendQueryParameter("status", filter);
        if (!search.isEmpty()) path.appendQueryParameter("q", search);
        ApiClient.get(this, path.build().toString(), token, result -> {
            if (serial != requestSerial) return;
            loading = false;
            refresh.setRefreshing(false);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (!result.ok()) {
                if (pulled && !events.isEmpty()) {
                    // Pull-to-refresh keeps the list it already shows and says why it did not change.
                    android.widget.Toast.makeText(this, result.networkFailure() ? R.string.app_network_error : R.string.ce_list_error_body, android.widget.Toast.LENGTH_LONG).show();
                } else if (!quiet || events.isEmpty()) {
                    // A new search or filter must never leave the previous results on screen as if they matched.
                    events.clear();
                    cachedEvents = null;
                    adapter.showState(result.networkFailure() ? EventsAdapter.STATE_OFFLINE : EventsAdapter.STATE_ERROR);
                }
                return;
            }
            JSONObject data = result.data();
            page = data.optInt("page", 1);
            lastPage = data.optInt("last_page", 1);
            events.clear();
            JSONArray items = data.optJSONArray("events");
            for (int i = 0; items != null && i < items.length(); i++) {
                events.add(items.optJSONObject(i));
            }
            render(false);
        });
    }

    private void loadMore() {
        int serial = ++requestSerial;
        loading = true;
        adapter.showEvents(events, true);
        Uri.Builder path = Uri.parse("api/v1/customer/events").buildUpon().appendQueryParameter("page", String.valueOf(page + 1));
        if (!"all".equals(filter)) path.appendQueryParameter("status", filter);
        if (!search.isEmpty()) path.appendQueryParameter("q", search);
        ApiClient.get(this, path.build().toString(), token, result -> {
            if (serial != requestSerial) return;
            loading = false;
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.ok()) {
                JSONObject data = result.data();
                page = data.optInt("page", page);
                lastPage = data.optInt("last_page", lastPage);
                JSONArray items = data.optJSONArray("events");
                for (int i = 0; items != null && i < items.length(); i++) {
                    events.add(items.optJSONObject(i));
                }
            }
            render(false);
        });
    }

    private void render(boolean loadingMore) {
        cachedEvents = new ArrayList<>(events);
        cachedFilter = filter;
        cachedSearch = search;
        if (!events.isEmpty()) {
            adapter.showEvents(events, loadingMore);
        } else if (search.isEmpty() && "all".equals(filter)) {
            adapter.showState(EventsAdapter.STATE_EMPTY);
        } else {
            adapter.showState(EventsAdapter.STATE_NO_RESULTS);
        }
    }

    private final Runnable searchRunnable = () -> load(false, false);

    @Override
    public void onSearch(String text) {
        if (text.equals(search)) return;
        search = text;
        adapter.setSearch(text);
        handler.removeCallbacks(searchRunnable);
        handler.postDelayed(searchRunnable, SEARCH_DELAY);
    }

    @Override
    public void onFilter(String value) {
        if (value.equals(filter)) return;
        filter = value;
        adapter.setFilter(value);
        events.clear();
        load(false, false);
    }

    @Override
    public void onNewEvent() {
        startActivity(new Intent(this, EventFormActivity.class));
    }

    @Override
    public void onOpen(JSONObject event) {
        startActivity(new Intent(this, EventDashboardActivity.class).putExtra(EventDashboardActivity.EXTRA_ID, event.optInt("id")));
    }

    @Override
    public void onMenu(JSONObject event, View anchor) {
        boolean closed = !"active".equals(event.optString("status"));
        List<BottomSheet.Option> options = new ArrayList<>();
        List<Runnable> actions = new ArrayList<>();
        options.add(new BottomSheet.Option(getString(R.string.ce_dashboard_title), R.drawable.ic_ui_chevron, false, false));
        actions.add(() -> onOpen(event));
        if (!closed) {
            options.add(new BottomSheet.Option(getString(R.string.ce_dashboard_edit), R.drawable.ic_ui_edit, false, false));
            actions.add(() -> startActivity(new Intent(this, EventFormActivity.class).putExtra(EventFormActivity.EXTRA_ID, event.optInt("id"))));
        }
        BottomSheet.show(this, event.optString("name"), options.toArray(new BottomSheet.Option[0]), index -> actions.get(index).run());
    }

    @Override
    public void onStateAction(String state) {
        if (EventsAdapter.STATE_EMPTY.equals(state)) {
            onNewEvent();
        } else if (EventsAdapter.STATE_NO_RESULTS.equals(state)) {
            filter = "all";
            adapter.setFilter("all");
            search = "";
            adapter.setSearch("");
            recreateHeaderSearch();
            load(false, false);
        } else {
            load(false, false);
        }
    }

    /** Clearing search from the "Show all" action also clears the header field. */
    private void recreateHeaderSearch() {
        RecyclerView.ViewHolder holder = list.findViewHolderForAdapterPosition(0);
        if (holder != null) {
            ((TextView) holder.itemView.findViewById(R.id.header_search)).setText("");
        }
    }

    /** Workflow 01: the design chosen on the landing page, or the saved artwork. */
    private CharSequence designNotice(JSONObject user) {
        if (user == null) return null;
        String design = user.isNull("design_name") ? null : user.optString("design_name");
        if (design != null && !design.isEmpty()) {
            return getString(R.string.landing_chosen) + " · " + design;
        }
        return user.optBoolean("has_artwork") ? getString(R.string.landing_artwork_on_account) : null;
    }

    // ---- Help tab ---------------------------------------------------------------------------------

    private void bindHelpTab() {
        ViewGroup steps = findViewById(R.id.help_steps);
        int[][] stepText = {
            {R.string.help_steps_0_0, R.string.help_steps_0_1}, {R.string.help_steps_1_0, R.string.help_steps_1_1},
            {R.string.help_steps_2_0, R.string.help_steps_2_1}, {R.string.help_steps_3_0, R.string.help_steps_3_1},
            {R.string.help_steps_4_0, R.string.help_steps_4_1}, {R.string.help_steps_5_0, R.string.help_steps_5_1},
        };
        for (int i = 0; i < stepText.length; i++) {
            View row = getLayoutInflater().inflate(R.layout.item_step, steps, false);
            ((TextView) row.findViewById(R.id.step_number)).setText(String.valueOf(i + 1));
            row.findViewById(R.id.step_icon).setVisibility(View.GONE);
            ((TextView) row.findViewById(R.id.step_title)).setText(stepText[i][0]);
            ((TextView) row.findViewById(R.id.step_body)).setText(stepText[i][1]);
            ((ViewGroup.MarginLayoutParams) row.getLayoutParams()).topMargin = Images.dp(this, i == 0 ? 4 : 14);
            steps.addView(row);
        }
        ViewGroup faq = findViewById(R.id.help_faq);
        int[][] questions = {
            {R.string.help_faq_0_0, R.string.help_faq_0_1}, {R.string.help_faq_1_0, R.string.help_faq_1_1},
            {R.string.help_faq_2_0, R.string.help_faq_2_1}, {R.string.help_faq_3_0, R.string.help_faq_3_1},
            {R.string.help_faq_4_0, R.string.help_faq_4_1}, {R.string.help_faq_5_0, R.string.help_faq_5_1},
        };
        for (int[] question : questions) {
            View item = getLayoutInflater().inflate(R.layout.item_faq, faq, false);
            TextView answer = item.findViewById(R.id.faq_answer);
            View plus = item.findViewById(R.id.faq_plus);
            ((TextView) item.findViewById(R.id.faq_question)).setText(question[0]);
            answer.setText(question[1]);
            item.findViewById(R.id.faq_summary).setOnClickListener(v -> {
                boolean open = answer.getVisibility() != View.VISIBLE;
                answer.setVisibility(open ? View.VISIBLE : View.GONE);
                if (Motion.enabled(this)) plus.animate().rotation(open ? 45f : 0f).setDuration(200).start(); else plus.setRotation(open ? 45f : 0f);
            });
            faq.addView(item);
        }
    }

    // ---- Account tab -------------------------------------------------------------------------

    private void bindAccountTab() {
        String current = Lang.current(this);
        TextView sw = findViewById(R.id.account_lang_sw);
        TextView en = findViewById(R.id.account_lang_en);
        sw.setSelected(Lang.SW.equals(current));
        en.setSelected(Lang.EN.equals(current));
        sw.setOnClickListener(v -> changeLanguage(Lang.SW));
        en.setOnClickListener(v -> changeLanguage(Lang.EN));
        TextView profile = findViewById(R.id.account_profile_web);
        underline(profile);
        profile.setOnClickListener(v -> openWebsite("customer/profile"));
        findViewById(R.id.account_sign_out).setOnClickListener(v -> signOut());
        showAccount(SessionStore.user(this));
    }

    private void changeLanguage(String code) {
        if (code.equals(Lang.current(this))) return;
        cachedEvents = null;
        getIntent().putExtra(EXTRA_TAB, "account");
        switchLanguage(code);
    }

    private void refreshAccount() {
        ApiClient.get(this, "api/v1/customer/me", token, result -> {
            if (result.ok()) {
                JSONObject user = result.data().optJSONObject("user");
                SessionStore.updateUser(this, user);
                showAccount(user);
                adapter.setNotice(designNotice(user));
            }
        });
    }

    private void showAccount(JSONObject user) {
        if (user == null) return;
        String name = user.optString("name");
        ((TextView) findViewById(R.id.account_name)).setText(name);
        ((TextView) findViewById(R.id.account_initial)).setText(name.isEmpty() ? "" : name.substring(0, 1).toUpperCase(java.util.Locale.ROOT));
        ((TextView) findViewById(R.id.account_email)).setText(user.optString("email"));
        TextView phone = findViewById(R.id.account_phone);
        String number = user.isNull("phone_number") ? "" : user.optString("phone_number");
        phone.setText(number);
        phone.setVisibility(number.isEmpty() ? View.GONE : View.VISIBLE);
    }

    /** Revokes this device's token on the server, then forgets it locally. */
    private void signOut() {
        View button = findViewById(R.id.account_sign_out);
        if (!button.isEnabled()) return;
        button.setEnabled(false);
        findViewById(R.id.account_sign_out_spinner).setVisibility(View.VISIBLE);
        ApiClient.post(this, "api/v1/customer/logout", null, token, result -> {
            SessionStore.clear(this);
            cachedEvents = null;
            cachedFilter = "all";
            cachedSearch = "";
            startActivity(new Intent(this, SignInActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK));
            finish();
        });
    }

    /** Forgets cached lists so the next screen shows fresh data (after create, edit or delete). */
    static void invalidate() {
        cachedEvents = null;
    }
}
