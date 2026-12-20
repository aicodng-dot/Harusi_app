package com.pangaevents.app;

import android.text.Editable;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.recyclerview.widget.RecyclerView;

import org.json.JSONObject;

import java.text.NumberFormat;
import java.util.ArrayList;
import java.util.List;

/**
 * Guests list rows: one header (count, Add / Import, next action, search, pass filters),
 * the guests or one state card, a loading row while the next page loads and the
 * expandable pass summary at the end.
 */
final class GuestsAdapter extends RecyclerView.Adapter<RecyclerView.ViewHolder> {
    interface Listener {
        void onAdd();
        void onImport();
        void onNext();
        void onSearch(String text);
        void onFilter(String filter);
        void onOpen(int position, JSONObject guest);
        void onMore(int position, JSONObject guest);
        void onStateAction(String state);
    }

    static final String STATE_EMPTY = "empty";
    static final String STATE_NO_RESULTS = "no_results";
    static final String STATE_ERROR = "error";
    static final String STATE_OFFLINE = "offline";
    static final String[] FILTERS = {"all", "single", "double", "special"};

    private static final int HEADER = 0;
    private static final int GUEST = 1;
    private static final int STATE = 2;
    private static final int LOADING = 3;
    private static final int FOOTER = 4;

    private final BaseActivity activity;
    private final Listener listener;
    private final List<JSONObject> guests = new ArrayList<>();
    private JSONObject totals;
    private JSONObject next;
    private String eventName = "";
    private String filter = "all";
    private String search = "";
    private String notice;
    private String state;
    private boolean canEdit;
    private boolean loadingMore;
    private boolean summaryOpen;
    private boolean ready;

    GuestsAdapter(BaseActivity activity, Listener listener) {
        this.activity = activity;
        this.listener = listener;
    }

    // ----- data -----

    void setHeader(String eventName, JSONObject totals, JSONObject next, boolean canEdit, String filter, String search) {
        this.eventName = eventName == null ? "" : eventName;
        this.totals = totals;
        this.next = next;
        this.canEdit = canEdit;
        this.filter = filter;
        this.search = search;
        // The caller follows with replace() or append(), which redraws.
    }

    void setTotals(JSONObject totals, JSONObject next, boolean replaceNext) {
        this.totals = totals;
        if (replaceNext) this.next = next;
        notifyItemChanged(0, "header");
        if (hasFooter()) notifyItemChanged(getItemCount() - 1);
    }

    void setNotice(String notice) {
        this.notice = notice;
        notifyItemChanged(0, "header");
    }

    void replace(List<JSONObject> items, String emptyState) {
        guests.clear();
        guests.addAll(items);
        state = items.isEmpty() ? emptyState : null;
        loadingMore = false;
        ready = true;
        notifyDataSetChanged();
    }

    void append(List<JSONObject> items) {
        int start = 1 + guests.size();
        boolean hadLoading = loadingMore;
        loadingMore = false;
        if (hadLoading) notifyItemRemoved(start);
        guests.addAll(items);
        notifyItemRangeInserted(start, items.size());
    }

    void showState(String state) {
        guests.clear();
        this.state = state;
        loadingMore = false;
        ready = true;
        notifyDataSetChanged();
    }

    void setLoadingMore(boolean loading) {
        if (loadingMore == loading || guests.isEmpty()) return;
        loadingMore = loading;
        notifyDataSetChanged();
    }

    /** Keeps the list where it is: the edited guest is replaced in place. */
    void update(int guestId, JSONObject row) {
        int index = indexOf(guestId);
        if (index < 0) return;
        guests.set(index, row);
        notifyItemChanged(1 + index);
    }

    void remove(int guestId) {
        int index = indexOf(guestId);
        if (index < 0) return;
        guests.remove(index);
        if (guests.isEmpty()) {
            state = search.isEmpty() && "all".equals(filter) ? STATE_EMPTY : STATE_NO_RESULTS;
            notifyDataSetChanged();
        } else {
            notifyItemRemoved(1 + index);
        }
    }

    int guestCount() {
        return guests.size();
    }

    private int indexOf(int guestId) {
        for (int i = 0; i < guests.size(); i++) {
            if (guests.get(i).optInt("id") == guestId) return i;
        }
        return -1;
    }

    private boolean hasFooter() {
        return ready && !loadingMore && !guests.isEmpty();
    }

    // ----- adapter -----

    @Override
    public int getItemCount() {
        if (!ready) return 1;
        int count = 1 + (state != null ? 1 : guests.size());
        if (loadingMore || hasFooter()) count++;
        return count;
    }

    @Override
    public int getItemViewType(int position) {
        if (position == 0) return HEADER;
        if (state != null) return STATE;
        if (position <= guests.size()) return GUEST;
        return loadingMore ? LOADING : FOOTER;
    }

    @NonNull
    @Override
    public RecyclerView.ViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int type) {
        LayoutInflater inflater = LayoutInflater.from(parent.getContext());
        switch (type) {
            case HEADER: return new HeaderHolder(inflater.inflate(R.layout.item_guests_header, parent, false));
            case GUEST: return new GuestHolder(inflater.inflate(R.layout.item_guest, parent, false));
            case STATE: return new StateHolder(inflater.inflate(R.layout.item_events_state, parent, false));
            case LOADING: return new SimpleHolder(inflater.inflate(R.layout.item_guests_loading, parent, false));
            default: return new FooterHolder(inflater.inflate(R.layout.item_guests_footer, parent, false));
        }
    }

    @Override
    public void onBindViewHolder(@NonNull RecyclerView.ViewHolder holder, int position) {
        if (holder instanceof HeaderHolder) {
            ((HeaderHolder) holder).bind();
        } else if (holder instanceof GuestHolder) {
            ((GuestHolder) holder).bind(guests.get(position - 1));
        } else if (holder instanceof StateHolder) {
            ((StateHolder) holder).bind();
        } else if (holder instanceof FooterHolder) {
            ((FooterHolder) holder).bind();
        }
    }

    private static String number(int value) {
        return NumberFormat.getIntegerInstance().format(value);
    }

    private static String text(JSONObject object, String key) {
        return object == null || object.isNull(key) ? null : object.optString(key, null);
    }

    // ----- holders -----

    private final class HeaderHolder extends RecyclerView.ViewHolder {
        final TextView eventView;
        final TextView count;
        final TextView expected;
        final TextView noticeView;
        final View actions;
        final View nextBox;
        final EditText searchView;
        final View clear;
        final TextView[] chips;

        HeaderHolder(View view) {
            super(view);
            eventView = view.findViewById(R.id.gh_event);
            count = view.findViewById(R.id.gh_count);
            expected = view.findViewById(R.id.gh_expected);
            noticeView = view.findViewById(R.id.gh_notice);
            actions = view.findViewById(R.id.gh_actions);
            nextBox = view.findViewById(R.id.gh_next);
            searchView = view.findViewById(R.id.gh_search);
            clear = view.findViewById(R.id.gh_search_clear);
            chips = new TextView[] {view.findViewById(R.id.gh_chip_all), view.findViewById(R.id.gh_chip_single),
                view.findViewById(R.id.gh_chip_double), view.findViewById(R.id.gh_chip_special)};
            sizeIcon(view.findViewById(R.id.gh_add));
            sizeIcon(view.findViewById(R.id.gh_import));
            BaseActivity.centerIcon(view.findViewById(R.id.gh_add));
            BaseActivity.centerIcon(view.findViewById(R.id.gh_import));
            view.findViewById(R.id.gh_add).setOnClickListener(v -> listener.onAdd());
            view.findViewById(R.id.gh_import).setOnClickListener(v -> listener.onImport());
            view.findViewById(R.id.gh_next_button).setOnClickListener(v -> listener.onNext());
            searchView.addTextChangedListener(new TextWatcher() {
                @Override public void beforeTextChanged(CharSequence s, int a, int b, int c) {}
                @Override public void onTextChanged(CharSequence s, int a, int b, int c) {}

                @Override
                public void afterTextChanged(Editable s) {
                    clear.setVisibility(s.length() > 0 ? View.VISIBLE : View.GONE);
                    String value = s.toString().trim();
                    if (!value.equals(search)) {
                        search = value;
                        listener.onSearch(value);
                    }
                }
            });
            searchView.setOnEditorActionListener((v, actionId, event) -> {
                if (actionId == EditorInfo.IME_ACTION_SEARCH) {
                    activity.hideKeyboard();
                    return true;
                }
                return false;
            });
            clear.setOnClickListener(v -> searchView.setText(""));
            for (int i = 0; i < chips.length; i++) {
                final String key = FILTERS[i];
                chips[i].setOnClickListener(v -> listener.onFilter(key));
            }
        }

        void bind() {
            eventView.setText(eventName);
            int total = totals == null ? 0 : totals.optInt("guests");
            count.setText(total == 1 ? activity.getString(R.string.app_gb_count_one) : activity.getString(R.string.app_gb_count_many, number(total)));
            int entries = totals == null ? 0 : totals.optInt("expected");
            expected.setText(activity.getString(R.string.gb_expected) + ": " + number(entries));
            expected.setVisibility(ready ? View.VISIBLE : View.INVISIBLE);
            count.setVisibility(ready ? View.VISIBLE : View.INVISIBLE);
            Forms.showAlert(noticeView, notice);
            actions.setVisibility(canEdit ? View.VISIBLE : View.GONE);

            String nextTitle = text(next, "title");
            if (nextTitle == null) {
                nextBox.setVisibility(View.GONE);
            } else {
                nextBox.setVisibility(View.VISIBLE);
                ((TextView) nextBox.findViewById(R.id.gh_next_title)).setText(nextTitle);
                ((TextView) nextBox.findViewById(R.id.gh_next_body)).setText(text(next, "body"));
                ((TextView) nextBox.findViewById(R.id.gh_next_button)).setText(text(next, "button"));
            }

            if (!searchView.getText().toString().trim().equals(search)) {
                searchView.setText(search);
            }
            // Same as the website: no search box or filters before the first guest exists.
            boolean any = total > 0;
            itemView.findViewById(R.id.gh_search_box).setVisibility(any ? View.VISIBLE : View.GONE);
            itemView.findViewById(R.id.gh_chips_scroll).setVisibility(any ? View.VISIBLE : View.GONE);
            for (int i = 0; i < chips.length; i++) {
                boolean selected = FILTERS[i].equals(filter);
                chips[i].setSelected(selected);
                chips[i].setContentDescription(chips[i].getText() + (selected ? " ✓" : ""));
            }
        }

        private void sizeIcon(TextView view) {
            android.graphics.drawable.Drawable icon = view.getCompoundDrawablesRelative()[0];
            if (icon != null) {
                int size = Images.dp(activity, 20);
                icon.setBounds(0, 0, size, size);
                view.setCompoundDrawablesRelative(icon, null, null, null);
            }
        }
    }

    private final class GuestHolder extends RecyclerView.ViewHolder {
        final TextView initials;
        final TextView name;
        final TextView phone;
        final TextView pass;
        final TextView entries;

        GuestHolder(View view) {
            super(view);
            initials = view.findViewById(R.id.guest_initials);
            name = view.findViewById(R.id.guest_name);
            phone = view.findViewById(R.id.guest_phone);
            pass = view.findViewById(R.id.guest_pass);
            entries = view.findViewById(R.id.guest_entries);
            view.setOnClickListener(v -> {
                int position = getBindingAdapterPosition();
                if (position > 0 && position <= guests.size()) listener.onOpen(position, guests.get(position - 1));
            });
            // Secondary actions (Edit, Remove) are in a menu: long press, or the
            // accessibility action TalkBack offers on the row.
            view.setOnLongClickListener(v -> {
                int position = getBindingAdapterPosition();
                if (position <= 0 || position > guests.size()) return false;
                v.performHapticFeedback(android.view.HapticFeedbackConstants.LONG_PRESS);
                listener.onMore(position, guests.get(position - 1));
                return true;
            });
        }

        void bind(JSONObject guest) {
            String guestName = guest.optString("name");
            initials.setText(guest.optString("initials"));
            name.setText(guestName);
            String masked = text(guest, "phone_masked");
            phone.setText(masked == null ? activity.getString(R.string.gb_not_provided) : masked);
            phone.setAlpha(masked == null ? 0.7f : 1f);
            pass.setText(guest.optString("pass_label"));
            
            String entriesLabel = guest.optString("entries_label");
            if (guest.optBoolean("cancelled")) entriesLabel += " · " + activity.getString(R.string.gb_cancelled);
            entries.setText(entriesLabel);
            itemView.setContentDescription(guestName + ". " + phone.getText() + ". " + pass.getText() + ", " + entriesLabel);
            itemView.setAccessibilityDelegate(new View.AccessibilityDelegate() {
                @Override
                public void onInitializeAccessibilityNodeInfo(View host, android.view.accessibility.AccessibilityNodeInfo info) {
                    super.onInitializeAccessibilityNodeInfo(host, info);
                    info.addAction(new android.view.accessibility.AccessibilityNodeInfo.AccessibilityAction(
                        android.view.accessibility.AccessibilityNodeInfo.ACTION_LONG_CLICK, activity.getString(R.string.gb_more, guestName)));
                }
            });
        }
    }

    private final class StateHolder extends RecyclerView.ViewHolder {
        StateHolder(View view) {
            super(view);
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            RecyclerView.LayoutParams lp = new RecyclerView.LayoutParams(params);
            int side = Images.dp(activity, 16);
            lp.setMargins(side, Images.dp(activity, 12), side, 0);
            view.setLayoutParams(lp);
        }

        void bind() {
            ImageView icon = itemView.findViewById(R.id.state_icon);
            TextView title = itemView.findViewById(R.id.state_title);
            TextView body = itemView.findViewById(R.id.state_body);
            TextView action = itemView.findViewById(R.id.state_action);
            action.setVisibility(View.VISIBLE);
            switch (state) {
                case STATE_EMPTY:
                    icon.setImageResource(R.drawable.ic_ui_guests);
                    title.setText(R.string.gb_empty_title);
                    body.setText(R.string.gb_empty_body);
                    action.setText(R.string.gb_add);
                    action.setVisibility(canEdit ? View.VISIBLE : View.GONE);
                    break;
                case STATE_NO_RESULTS:
                    icon.setImageResource(R.drawable.ic_ui_search);
                    title.setText(R.string.gb_no_results_title);
                    body.setText(R.string.gb_no_results_body);
                    action.setText(R.string.gb_show_all);
                    break;
                case STATE_OFFLINE:
                    icon.setImageResource(R.drawable.ic_ui_alert);
                    title.setText(R.string.gb_error_title);
                    body.setText(R.string.app_network_error);
                    action.setText(R.string.app_retry);
                    break;
                default:
                    icon.setImageResource(R.drawable.ic_ui_alert);
                    title.setText(R.string.gb_error_title);
                    body.setText(R.string.gb_error_body);
                    action.setText(R.string.app_retry);
                    break;
            }
            final String current = state;
            action.setOnClickListener(v -> listener.onStateAction(current));
        }
    }

    private final class FooterHolder extends RecyclerView.ViewHolder {
        FooterHolder(View view) {
            super(view);
            view.findViewById(R.id.gf_toggle).setOnClickListener(v -> {
                summaryOpen = !summaryOpen;
                bind();
            });
        }

        void bind() {
            LinearLayout grid = itemView.findViewById(R.id.gf_grid);
            itemView.findViewById(R.id.gf_chevron).setRotation(summaryOpen ? 270 : 90);
            View toggle = itemView.findViewById(R.id.gf_toggle);
            toggle.setContentDescription(activity.getString(R.string.gb_view_pass_summary) + (summaryOpen ? " ▲" : " ▼"));
            grid.setVisibility(summaryOpen ? View.VISIBLE : View.GONE);
            grid.removeAllViews();
            if (!summaryOpen || totals == null) return;
            String[][] rows = {
                {"single", activity.getString(R.string.gb_summary_single)},
                {"double", activity.getString(R.string.gb_summary_double)},
                {"special", activity.getString(R.string.gb_summary_special)},
                {"special_people", activity.getString(R.string.gb_summary_special_people)},
                {"checked_in", activity.getString(R.string.gb_summary_checked_in)},
                {"remaining", activity.getString(R.string.gb_summary_remaining)},
                {"unused", activity.getString(R.string.gb_summary_unused)},
                {"partial", activity.getString(R.string.gb_summary_partial)},
                {"full", activity.getString(R.string.gb_summary_full)},
                {"cancelled", activity.getString(R.string.gb_summary_cancelled)},
            };
            LayoutInflater inflater = LayoutInflater.from(activity);
            for (String[] row : rows) {
                if ("cancelled".equals(row[0]) && totals.optInt("cancelled") == 0) continue;
                View line = inflater.inflate(R.layout.item_guests_summary_row, grid, false);
                ((TextView) line.findViewById(R.id.gs_label)).setText(row[1]);
                ((TextView) line.findViewById(R.id.gs_value)).setText(number(totals.optInt(row[0])));
                grid.addView(line);
            }
        }
    }

    private static final class SimpleHolder extends RecyclerView.ViewHolder {
        SimpleHolder(View view) {
            super(view);
        }
    }
}
