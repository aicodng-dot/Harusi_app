package com.pangaevents.app;

import android.animation.ObjectAnimator;
import android.animation.ValueAnimator;
import android.content.Context;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.ImageView;
import android.widget.ProgressBar;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.recyclerview.widget.RecyclerView;

import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * My Events list. Position 0 is the header (title, New Event, search, filters); it is
 * bound once so typing in the search field keeps focus while the results change.
 */
final class EventsAdapter extends RecyclerView.Adapter<RecyclerView.ViewHolder> {
    interface Listener {
        void onNewEvent();
        void onSearch(String text);
        void onFilter(String filter);
        void onOpen(JSONObject event);
        void onMenu(JSONObject event, View anchor);
        void onStateAction(String state);
    }

    static final String STATE_EMPTY = "empty";
    static final String STATE_NO_RESULTS = "no_results";
    static final String STATE_ERROR = "error";
    static final String STATE_OFFLINE = "offline";

    private static final int HEADER = 0;
    private static final int EVENT = 1;
    private static final int SKELETON = 2;
    private static final int STATE = 3;
    private static final int FOOTER = 4;

    private final Context context;
    private final Listener listener;
    private final boolean motion;
    private final List<Object> rows = new ArrayList<>();
    private String filter = "all";
    private String search = "";
    /** True while the account has no events at all: search and filters have nothing to act on. */
    private boolean noEvents;
    private CharSequence notice;
    private HeaderHolder header;

    EventsAdapter(Context context, Listener listener) {
        this.context = context;
        this.listener = listener;
        this.motion = Motion.enabled(context);
        setHasStableIds(false);
    }

    void setFilter(String filter) {
        this.filter = filter;
        if (header != null) header.bindFilter();
    }

    void setSearch(String search) {
        this.search = search;
    }

    void setNotice(CharSequence notice) {
        this.notice = notice;
        if (header != null) header.bindNotice();
    }

    void showSkeletons() {
        setNoEvents(false);
        List<Object> next = new ArrayList<>();
        for (int i = 0; i < 3; i++) next.add(SKELETON);
        replace(next);
    }

    void showEvents(List<JSONObject> events, boolean loadingMore) {
        setNoEvents(false);
        List<Object> next = new ArrayList<>(events);
        if (loadingMore) next.add(FOOTER);
        replace(next);
    }

    void showState(String state) {
        setNoEvents(STATE_EMPTY.equals(state));
        List<Object> next = new ArrayList<>();
        next.add(new State(state));
        replace(next);
    }

    private void setNoEvents(boolean value) {
        noEvents = value;
        if (header != null) header.bindChrome();
    }

    boolean showsEvents() {
        return !rows.isEmpty() && rows.get(0) instanceof JSONObject;
    }

    private void replace(List<Object> next) {
        int old = rows.size();
        rows.clear();
        rows.addAll(next);
        if (old > 0) notifyItemRangeRemoved(1, old);
        if (!next.isEmpty()) notifyItemRangeInserted(1, next.size());
    }

    @Override
    public int getItemCount() {
        return 1 + rows.size();
    }

    @Override
    public int getItemViewType(int position) {
        if (position == 0) return HEADER;
        Object row = rows.get(position - 1);
        if (row instanceof JSONObject) return EVENT;
        if (row instanceof State) return STATE;
        return Integer.valueOf(SKELETON).equals(row) ? SKELETON : FOOTER;
    }

    @NonNull
    @Override
    public RecyclerView.ViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
        LayoutInflater inflater = LayoutInflater.from(parent.getContext());
        switch (viewType) {
            case HEADER:
                header = new HeaderHolder(inflater.inflate(R.layout.item_events_header, parent, false));
                return header;
            case EVENT:
                return new EventHolder(inflater.inflate(R.layout.item_event_card, parent, false));
            case SKELETON:
                return new SimpleHolder(inflater.inflate(R.layout.item_event_skeleton, parent, false));
            case STATE:
                return new StateHolder(inflater.inflate(R.layout.item_events_state, parent, false));
            default:
                ProgressBar spinner = new ProgressBar(parent.getContext());
                int pad = Images.dp(parent.getContext(), 16);
                spinner.setPadding(pad, pad, pad, pad);
                spinner.setLayoutParams(new RecyclerView.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
                spinner.setIndeterminateTintList(android.content.res.ColorStateList.valueOf(parent.getContext().getColor(R.color.emerald)));
                return new SimpleHolder(spinner);
        }
    }

    @Override
    public void onBindViewHolder(@NonNull RecyclerView.ViewHolder holder, int position) {
        if (holder instanceof EventHolder) {
            ((EventHolder) holder).bind((JSONObject) rows.get(position - 1));
        } else if (holder instanceof StateHolder) {
            ((StateHolder) holder).bind(((State) rows.get(position - 1)).kind);
        } else if (getItemViewType(position) == SKELETON && motion) {
            ObjectAnimator pulse = ObjectAnimator.ofFloat(holder.itemView, View.ALPHA, 1f, 0.45f);
            pulse.setDuration(750);
            pulse.setRepeatMode(ValueAnimator.REVERSE);
            pulse.setRepeatCount(ValueAnimator.INFINITE);
            pulse.start();
            holder.itemView.setTag(pulse);
        }
    }

    @Override
    public void onViewRecycled(@NonNull RecyclerView.ViewHolder holder) {
        Object tag = holder.itemView.getTag();
        if (tag instanceof ValueAnimator) {
            ((ValueAnimator) tag).cancel();
            holder.itemView.setAlpha(1f);
            holder.itemView.setTag(null);
        }
    }

    private static final class State {
        final String kind;

        State(String kind) {
            this.kind = kind;
        }
    }

    private static final class SimpleHolder extends RecyclerView.ViewHolder {
        SimpleHolder(View view) {
            super(view);
        }
    }

    private final class HeaderHolder extends RecyclerView.ViewHolder {
        final TextView noticeView;
        final EditText searchView;
        final View clear;
        final TextView[] chips;
        final String[] keys = {"all", "upcoming", "past"};

        HeaderHolder(View view) {
            super(view);
            noticeView = view.findViewById(R.id.header_notice);
            searchView = view.findViewById(R.id.header_search);
            clear = view.findViewById(R.id.header_search_clear);
            chips = new TextView[] {view.findViewById(R.id.chip_all), view.findViewById(R.id.chip_upcoming), view.findViewById(R.id.chip_past)};
            TextView newEvent = view.findViewById(R.id.header_new_event);
            android.graphics.drawable.Drawable plus = newEvent.getCompoundDrawablesRelative()[0];
            if (plus != null) {
                int size = Images.dp(context, 18);
                plus.setBounds(0, 0, size, size);
                newEvent.setCompoundDrawablesRelative(plus, null, null, null);
            }
            newEvent.setOnClickListener(v -> listener.onNewEvent());
            searchView.setText(search);
            clear.setVisibility(search.isEmpty() ? View.GONE : View.VISIBLE);
            searchView.addTextChangedListener(new TextWatcher() {
                @Override public void beforeTextChanged(CharSequence s, int start, int count, int after) {}
                @Override public void onTextChanged(CharSequence s, int start, int before, int count) {}
                @Override public void afterTextChanged(Editable s) {
                    clear.setVisibility(s.length() == 0 ? View.GONE : View.VISIBLE);
                    listener.onSearch(s.toString().trim());
                }
            });
            searchView.setOnEditorActionListener((v, actionId, event) -> {
                if (actionId == EditorInfo.IME_ACTION_SEARCH) {
                    ((android.view.inputmethod.InputMethodManager) context.getSystemService(Context.INPUT_METHOD_SERVICE))
                        .hideSoftInputFromWindow(v.getWindowToken(), 0);
                    return true;
                }
                return false;
            });
            clear.setOnClickListener(v -> searchView.setText(""));
            for (int i = 0; i < chips.length; i++) {
                final String key = keys[i];
                chips[i].setOnClickListener(v -> listener.onFilter(key));
            }
            bindFilter();
            bindNotice();
            bindChrome();
        }

        /** Same as the website: no search box or filter chips before the first event exists. */
        void bindChrome() {
            int visibility = noEvents ? View.GONE : View.VISIBLE;
            itemView.findViewById(R.id.header_search_box).setVisibility(visibility);
            itemView.findViewById(R.id.header_chips).setVisibility(visibility);
        }

        void bindFilter() {
            for (int i = 0; i < chips.length; i++) {
                boolean selected = keys[i].equals(filter);
                chips[i].setSelected(selected);
                chips[i].setContentDescription(chips[i].getText() + (selected ? " ✓" : ""));
            }
        }

        void bindNotice() {
            noticeView.setVisibility(notice == null ? View.GONE : View.VISIBLE);
            noticeView.setText(notice);
        }
    }

    private final class EventHolder extends RecyclerView.ViewHolder {
        final View cover;
        final ImageView coverImage;
        final ImageView coverIcon;
        final TextView name;
        final TextView type;
        final TextView date;
        final TextView venue;
        final TextView progress;
        final ImageView menu;

        EventHolder(View view) {
            super(view);
            cover = view.findViewById(R.id.card_cover);
            coverImage = view.findViewById(R.id.card_cover_image);
            coverIcon = view.findViewById(R.id.card_cover_icon);
            name = view.findViewById(R.id.card_name);
            type = view.findViewById(R.id.card_type);
            date = view.findViewById(R.id.card_date);
            venue = view.findViewById(R.id.card_venue);
            progress = view.findViewById(R.id.card_progress);
            menu = view.findViewById(R.id.card_menu);
            sizeIcons(date);
            sizeIcons(venue);
        }

        void bind(JSONObject event) {
            String eventName = event.optString("name");
            String typeKey = event.isNull("type") ? null : event.optString("type");
            EventTypes.bindCover(context, cover, coverImage, coverIcon, typeKey);
            name.setText(eventName);
            String typeLabel = event.isNull("type_label") ? null : event.optString("type_label");
            type.setVisibility(typeLabel == null ? View.GONE : View.VISIBLE);
            type.setText(typeLabel);
            String dateLabel = event.isNull("date_label") ? null : event.optString("date_label");
            date.setText(dateLabel == null ? context.getString(R.string.ce_list_date_missing) : dateLabel);
            String venueName = event.isNull("venue") ? "" : event.optString("venue");
            venue.setText(venueName.isEmpty() ? context.getString(R.string.ce_list_venue_missing) : venueName);
            JSONObject state = event.optJSONObject("progress");
            String key = state == null ? "" : state.optString("key");
            progress.setText(state == null ? "" : state.optString("label"));
            progress.setVisibility(state == null ? View.GONE : View.VISIBLE);
            switch (key) {
                case "continue_editing": case "continue_sending": case "share_new_guests": case "manage_event":
                    progress.setBackgroundResource(R.drawable.bg_w2_progress_green);
                    progress.setTextColor(context.getColor(R.color.green_link));
                    break;
                case "send_invitations": case "add_guests":
                    progress.setBackgroundResource(R.drawable.bg_w2_progress_gold);
                    progress.setTextColor(0xFF74500F);
                    break;
                default:
                    progress.setBackgroundResource(R.drawable.bg_w2_progress);
                    progress.setTextColor(0xFF4D524E);
            }
            itemView.setContentDescription(eventName + ". " + (typeLabel == null ? "" : typeLabel + ". ") + date.getText() + ". " + venue.getText() + ". " + progress.getText());
            itemView.setOnClickListener(v -> listener.onOpen(event));
            menu.setContentDescription(context.getString(R.string.ce_list_more, eventName));
            menu.setOnClickListener(v -> listener.onMenu(event, v));
        }

        private void sizeIcons(TextView view) {
            android.graphics.drawable.Drawable icon = view.getCompoundDrawablesRelative()[0];
            if (icon != null) {
                int size = Images.dp(context, 17);
                icon.setBounds(0, 0, size, size);
                view.setCompoundDrawablesRelative(icon, null, null, null);
            }
        }
    }

    private final class StateHolder extends RecyclerView.ViewHolder {
        final ImageView art;
        final View iconBox;
        final ImageView icon;
        final TextView title;
        final TextView body;
        final TextView action;

        StateHolder(View view) {
            super(view);
            art = view.findViewById(R.id.state_art);
            iconBox = view.findViewById(R.id.state_icon_box);
            icon = view.findViewById(R.id.state_icon);
            title = view.findViewById(R.id.state_title);
            body = view.findViewById(R.id.state_body);
            action = view.findViewById(R.id.state_action);
        }

        void bind(String kind) {
            boolean empty = STATE_EMPTY.equals(kind);
            art.setVisibility(empty ? View.VISIBLE : View.GONE);
            iconBox.setVisibility(empty ? View.GONE : View.VISIBLE);
            action.setCompoundDrawablesRelativeWithIntrinsicBounds(empty ? R.drawable.ic_ui_plus : 0, 0, 0, 0);
            if (empty) {
                art.setClipToOutline(true);
                art.setOutlineProvider(new android.view.ViewOutlineProvider() {
                    @Override
                    public void getOutline(View view, android.graphics.Outline outline) {
                        outline.setOval(0, 0, view.getWidth(), view.getHeight());
                    }
                });
                Images.into(art, "categories/wedding.webp", Images.dp(context, 280));
                title.setText(R.string.ce_list_empty_title);
                body.setText(R.string.ce_list_empty_body);
                action.setText(R.string.ce_list_empty_action);
            } else if (STATE_NO_RESULTS.equals(kind)) {
                icon.setImageResource(R.drawable.ic_ui_search);
                title.setText(R.string.ce_list_no_results_title);
                body.setText(search.isEmpty() ? context.getString(R.string.ce_list_no_results_filter) : context.getString(R.string.ce_list_no_results_search, search));
                action.setText(R.string.ce_list_show_all);
            } else {
                icon.setImageResource(R.drawable.ic_ui_alert);
                title.setText(R.string.ce_list_error_title);
                body.setText(STATE_OFFLINE.equals(kind) ? context.getString(R.string.app_network_error) : context.getString(R.string.ce_list_error_body));
                action.setText(R.string.app_retry);
            }
            action.setOnClickListener(v -> listener.onStateAction(kind));
        }
    }
}
