package com.pangaevents.app;

import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.res.ColorStateList;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.MediaStore;
import android.text.Editable;
import android.text.InputFilter;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.inputmethod.InputMethodManager;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.SeekBar;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.recyclerview.widget.GridLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.pangaevents.app.card.CardAssets;
import com.pangaevents.app.card.CardDoc;
import com.pangaevents.app.card.CardEditorView;
import com.pangaevents.app.card.CardFiles;
import com.pangaevents.app.card.CardPainter;
import com.pangaevents.app.card.Geometry;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Set;

/**
 * Workflow 04 Invitation Card workspace in the app: the 27 designs, and tapping one opens it
 * straight in the on-card editor with the event's details. Same documents, drafts, Save,
 * conflict answers and uploads as the website (CardDesigns on the backend); the website and
 * the app never overwrite each other's changes silently.
 */
public class CardActivity extends BaseActivity implements CardEditorView.Host {
    static final String EXTRA_EVENT = "event_id";
    private static final int PICK_PHOTO = 71;
    private static final int PICK_ARTWORK = 72;
    private static final String PREFS = "card_drafts";
    private static final String[] PALETTE = {"#1f2328", "#ffffff", "#092d25", "#c6a36a", "#7a1f3d", "#b4552d", "#1c3f94", "#8a6d3b"};
    private static final String[] TEXT_ROLES = {"heading", "subheading", "host", "invite", "titles", "occasion", "guest_name", "names", "bride", "groom",
        "honoree", "amp", "date", "weekday", "day", "month", "year", "time", "venue", "church", "reception", "dress", "colors_label", "contact_label",
        "contacts", "rsvp", "note", "quote", "label", "pass", "entries", "code", "custom", "photo", "shape", "qr", "background"};
    private static final int[] ROLE_NAMES = {R.string.ic_roles_heading, R.string.ic_roles_subheading, R.string.ic_roles_host, R.string.ic_roles_invite,
        R.string.ic_roles_titles, R.string.ic_roles_occasion, R.string.ic_roles_guest_name, R.string.ic_roles_names, R.string.ic_roles_bride,
        R.string.ic_roles_groom, R.string.ic_roles_honoree, R.string.ic_roles_amp, R.string.ic_roles_date, R.string.ic_roles_weekday, R.string.ic_roles_day,
        R.string.ic_roles_month, R.string.ic_roles_year, R.string.ic_roles_time, R.string.ic_roles_venue, R.string.ic_roles_church, R.string.ic_roles_reception,
        R.string.ic_roles_dress, R.string.ic_roles_colors_label, R.string.ic_roles_contact_label, R.string.ic_roles_contacts, R.string.ic_roles_rsvp,
        R.string.ic_roles_note, R.string.ic_roles_quote, R.string.ic_roles_label, R.string.ic_roles_pass, R.string.ic_roles_entries, R.string.ic_roles_code,
        R.string.ic_roles_custom, R.string.ic_roles_photo, R.string.ic_roles_shape, R.string.ic_roles_qr, R.string.ic_roles_background};

    private final Handler handler = new Handler(Looper.getMainLooper());
    private final Runnable draftRunnable = () -> sendDraft(false, null);
    private final Runnable hideToast = () -> findViewById(R.id.card_toast).setVisibility(View.GONE);

    private int eventId;
    private String token;
    private String path;
    private CardAssets assets;
    private CardPainter painter;
    private CardEditorView canvas;
    private LinearLayout tools;
    private LinearLayout sheetView;

    private JSONObject library;
    private final Map<String, JSONObject> templates = new HashMap<>();
    private final List<JSONObject> templateList = new ArrayList<>();
    private JSONObject state;
    private boolean canEdit;
    private boolean loaded;

    private JSONObject doc;
    private CardDoc.History history;
    private String selected;
    private String sheet;
    private boolean preview;
    private boolean zoomedForText;
    private int version;
    private int baseVersion;
    private Integer revision;
    private JSONObject saved;
    private boolean pending;
    private boolean sending;
    private boolean sendAgain;
    private boolean saving;
    private String photoPurpose;
    private String photoTarget;
    private String filter = "all";
    private DesignsAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        token = SessionStore.token(this);
        eventId = getIntent().getIntExtra(EXTRA_EVENT, 0);
        if (token == null || eventId <= 0) {
            sessionEnded();
            return;
        }
        path = "api/v1/customer/events/" + eventId + "/card";
        setContentView(R.layout.activity_card);
        assets = new CardAssets(this, token, eventId);
        painter = new CardPainter(assets);
        assets.setOnReady(() -> {
            painter.fontsChanged();
            if (canvas != null) canvas.invalidate();
        });
        canvas = findViewById(R.id.card_canvas);
        canvas.bind(this, painter, assets);
        tools = findViewById(R.id.card_tools);
        sheetView = findViewById(R.id.card_sheet);
        ((TextView) findViewById(R.id.bar_title)).setText(R.string.ic_gallery_title);
        findViewById(R.id.bar_back).setOnClickListener(v -> galleryBack());
        findViewById(R.id.card_back).setOnClickListener(v -> leave());
        findViewById(R.id.card_undo).setOnClickListener(v -> restore(history.undo()));
        findViewById(R.id.card_redo).setOnClickListener(v -> restore(history.redo()));
        findViewById(R.id.card_save).setOnClickListener(v -> saveInvitation(version, false));
        findViewById(R.id.card_preview).setOnClickListener(v -> togglePreview());
        RecyclerView list = findViewById(R.id.card_designs);
        int columns = getResources().getConfiguration().screenWidthDp >= 600 ? 3 : 2;
        GridLayoutManager grid = new GridLayoutManager(this, columns);
        grid.setSpanSizeLookup(new GridLayoutManager.SpanSizeLookup() {
            @Override
            public int getSpanSize(int position) {
                return position == 0 ? columns : 1;
            }
        });
        list.setLayoutManager(grid);
        adapter = new DesignsAdapter(columns);
        list.setAdapter(adapter);
        load();
    }

    /** Gallery and editor are stacked panels, so the screen is padded as a whole. */
    @Override
    protected boolean padHeaderForStatusBar() {
        return false;
    }

    // ----- Loading ----------------------------------------------------------------------------

    private void load() {
        findViewById(R.id.card_loading).setVisibility(View.VISIBLE);
        final JSONObject[] answers = new JSONObject[2];
        ApiClient.Callback both = result -> {
            if (isFinishing()) return;
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (!result.ok()) {
                findViewById(R.id.card_loading).setVisibility(View.GONE);
                toast(failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.ic_error), getString(R.string.app_retry), this::load);
                return;
            }
            JSONObject data = result.data();
            if (data.has("templates")) answers[0] = data;
            else answers[1] = data;
            if (answers[0] != null && answers[1] != null && !loaded) {
                loaded = true;
                findViewById(R.id.card_loading).setVisibility(View.GONE);
                start(answers[0], answers[1]);
            }
        };
        ApiClient.get(this, path + "/templates", token, both);
        ApiClient.get(this, path, token, both);
    }

    private void start(JSONObject lib, JSONObject show) {
        library = lib;
        assets.library(lib);
        templates.clear();
        templateList.clear();
        JSONArray list = lib.optJSONArray("templates");
        for (int i = 0; list != null && i < list.length(); i++) {
            JSONObject item = list.optJSONObject(i);
            if (item == null) continue;
            templates.put(item.optString("id"), item);
            templateList.add(item);
        }
        state = show.optJSONObject("state");
        if (state == null) state = new JSONObject();
        canEdit = show.optBoolean("can_edit");
        version = state.optInt("version");
        JSONObject draft = state.optJSONObject("draft");
        baseVersion = draft != null ? draft.optInt("base_version") : version;
        revision = draft != null ? draft.optInt("revision") : null;
        JSONObject savedState = state.optJSONObject("saved");
        saved = savedState == null ? null : savedState.optJSONObject("document");
        applyReadOnly();
        adapter.refresh();

        JSONObject local = canEdit ? readBackup() : null;
        JSONObject current = draft != null ? draft.optJSONObject("document") : saved;
        if ("gallery".equals(state.optString("open")) && local == null) {
            if (current != null) openDocument(current);
            showGallery();
            return;
        }
        if (current != null) openDocument(current);
        if (draft != null && local == null) {
            toast(getString(draft.optBoolean("stale") ? R.string.ic_draft_stale : R.string.ic_draft_restored), getString(R.string.ic_draft_discard), this::discard);
        }
        JSONObject localDoc = local == null ? null : local.optJSONObject("doc");
        if (localDoc != null && CardDoc.same(localDoc, current)) {
            pending = false;
            backup(); // It did reach the server: the copy on this device is no longer needed.
        } else if (localDoc != null) {
            // Changes that never reached the server (closed offline). Another device may have moved on.
            Integer localRevision = local.isNull("revision") ? null : local.optInt("revision");
            boolean unchanged = (localRevision == null ? revision == null : localRevision.equals(revision)) && local.optInt("baseVersion") == baseVersion;
            Runnable keepLocal = () -> {
                openDocument(localDoc);
                scheduleDraft(0);
                toast(getString(R.string.ic_draft_restored), null, null);
            };
            if (unchanged) {
                keepLocal.run();
            } else {
                ask(getString(R.string.ic_conflict_title), getString(R.string.ic_conflict_draft), null, new String[] {getString(R.string.ic_conflict_load), getString(R.string.ic_conflict_keep)},
                    answer -> {
                        if (answer == 1) keepLocal.run();
                        else clearBackup();
                    });
            }
        }
        if (doc == null) showGallery();
        else showEditor();
    }

    private void applyReadOnly() {
        int edit = canEdit ? View.VISIBLE : View.GONE;
        findViewById(R.id.card_dock).setVisibility(edit);
        findViewById(R.id.card_save).setVisibility(edit);
        findViewById(R.id.card_undo).setVisibility(edit);
        findViewById(R.id.card_redo).setVisibility(edit);
        findViewById(R.id.card_readonly).setVisibility(canEdit ? View.GONE : View.VISIBLE);
    }

    // ----- Screens -----------------------------------------------------------------------------

    private void showGallery() {
        hideKeyboard();
        findViewById(R.id.card_gallery).setVisibility(View.VISIBLE);
        findViewById(R.id.card_editor).setVisibility(View.GONE);
        adapter.refresh();
    }

    private void showEditor() {
        findViewById(R.id.card_gallery).setVisibility(View.GONE);
        findViewById(R.id.card_editor).setVisibility(View.VISIBLE);
        canvas.invalidate();
    }

    private boolean galleryShown() {
        return findViewById(R.id.card_gallery).getVisibility() == View.VISIBLE;
    }

    private void galleryBack() {
        if (doc != null) showEditor();
        else leave();
    }

    @Override
    protected boolean onBack() {
        if (!loaded) {
            return false;
        } else if (galleryShown()) {
            galleryBack();
        } else if (preview) {
            togglePreview();
        } else if (selected != null) {
            select(null, null);
        } else {
            leave();
        }
        return true;
    }

    /** Back to the event; an unsent change gets a moment to reach the server (the device copy covers the rest). */
    private void leave() {
        if (!pending) {
            finish();
            return;
        }
        final boolean[] done = {false};
        Runnable go = () -> {
            if (done[0]) return;
            done[0] = true;
            if (!isFinishing()) finish();
        };
        handler.postDelayed(go, 2000);
        sendDraft(false, go);
    }

    @Override
    protected void onStop() {
        super.onStop();
        if (pending && !isFinishing()) sendDraft(false, null);
    }

    @Override
    protected void onDestroy() {
        handler.removeCallbacksAndMessages(null);
        super.onDestroy();
    }

    // ----- CardEditorView.Host -------------------------------------------------------------

    @Override
    public JSONObject doc() {
        return doc;
    }

    @Override
    public String selected() {
        return selected;
    }

    @Override
    public String sheet() {
        return sheet;
    }

    @Override
    public boolean editable() {
        return canEdit;
    }

    @Override
    public boolean preview() {
        return preview;
    }

    /** Replaces values of one element (live); commit() makes it an undoable, saved change. */
    @Override
    public void patch(String id, JSONObject values) {
        JSONObject el = CardDoc.find(doc, id);
        if (el == null) return;
        CardDoc.merge(el, values);
        if (CardDoc.isQr(el)) CardDoc.clampQr(el, doc.optDouble("w"), doc.optDouble("h"));
        else CardDoc.keepReachable(el, doc.optDouble("w"), doc.optDouble("h"));
        canvas.invalidate();
    }

    @Override
    public String describe(JSONObject el) {
        String name = nameOf(el);
        return "text".equals(el.optString("type")) ? name + ": " + el.optString("text") : name;
    }

    @Override
    public void gestureEnded(String type) {
        history.settle();
        commit(null);
        if (("resize".equals(type) || "rotate".equals(type) || "pinch".equals(type)) && sheet != null && !"edit".equals(sheet)) refreshDock();
    }

    @Override
    public void tapped(String id, boolean onText) {
        if (id == null || "bg".equals(id)) {
            select(id, null);
            return;
        }
        select(id, onText ? "edit" : id.equals(selected) ? sheet : null);
    }

    // ----- Changing the document ---------------------------------------------------------------

    private JSONObject find() {
        return doc == null ? null : CardDoc.find(doc, selected);
    }

    private void commit(String key) {
        if (history == null || !history.push(doc, key)) return;
        afterChange();
    }

    private void change(JSONObject values, String key) {
        patch(selected, values);
        commit(key);
    }

    private void change(String field, Object value, String key) {
        JSONObject values = new JSONObject();
        CardDoc.put(values, field, value);
        change(values, key);
    }

    private void afterChange() {
        findViewById(R.id.card_undo).setEnabled(history.canUndo());
        findViewById(R.id.card_redo).setEnabled(history.canRedo());
        findViewById(R.id.card_undo).setAlpha(history.canUndo() ? 1f : 0.35f);
        findViewById(R.id.card_redo).setAlpha(history.canRedo() ? 1f : 0.35f);
        scheduleDraft(1200);
        canvas.invalidate();
    }

    private void restore(JSONObject next) {
        if (next == null) return;
        doc = next;
        if (selected != null && !"bg".equals(selected) && find() == null) selected = null;
        if ("edit".equals(sheet) || selected == null) sheet = null;
        refreshDock();
        afterChange();
    }

    private void select(String id, String sheetToOpen) {
        if (!canEdit) return;
        if (history != null) history.settle();
        if ("edit".equals(sheet) && !"edit".equals(sheetToOpen)) hideKeyboard();
        selected = id;
        sheet = sheetToOpen;
        refreshDock();
        bringCloser();
        JSONObject el = find();
        if (el != null) canvas.setContentDescription(getString(R.string.ic_editor_selected, nameOf(el)));
        canvas.invalidate();
    }

    /** Touch screens: a small text is brought closer while it is being typed, and back after. */
    private void bringCloser() {
        JSONObject el = find();
        if (el == null || !"text".equals(el.optString("type")) || !"edit".equals(sheet)) {
            if (zoomedForText) canvas.resetZoom();
            zoomedForText = false;
            return;
        }
        if (!zoomedForText && canvas.zoom() > 1) return; // The customer's own zoom stays.
        canvas.post(() -> {
            canvas.focusOn(el);
            zoomedForText = canvas.zoom() > 1;
        });
    }

    private void addElement(JSONObject el, String sheetToOpen) {
        if (el == null || CardDoc.els(doc).length() >= CardDoc.MAX_ELEMENTS) return;
        CardDoc.els(doc).put(el);
        history.settle();
        commit(null);
        select(el.optString("id"), sheetToOpen);
    }

    private void removeSelected() {
        JSONObject el = find();
        if (el == null || !CardDoc.canRemove(el)) return;
        List<JSONObject> rest = new ArrayList<>();
        for (JSONObject item : CardDoc.list(doc)) {
            if (item != el) rest.add(item);
        }
        CardDoc.setEls(doc, rest);
        painter.trim(rest);
        selected = null;
        sheet = null;
        commit(null);
        refreshDock();
        bringCloser();
        toast(getString(R.string.ic_tools_remove) + ": " + nameOf(el), getString(R.string.ic_editor_undo), () -> restore(history.undo()));
    }

    /** Resizing text means its letters grow with the box, around the middle. */
    private JSONObject scaleText(JSONObject el, double size) {
        double k = size / el.optDouble("size");
        double w = el.optDouble("w") * k;
        double h = el.optDouble("h") * k;
        JSONObject values = new JSONObject();
        CardDoc.put(values, "size", size);
        CardDoc.put(values, "min", el.optDouble("min") * k);
        CardDoc.put(values, "w", w);
        CardDoc.put(values, "h", h);
        CardDoc.put(values, "x", el.optDouble("x") + (el.optDouble("w") - w) / 2);
        CardDoc.put(values, "y", el.optDouble("y") + (el.optDouble("h") - h) / 2);
        return values;
    }

    private String nameOf(JSONObject el) {
        String key = "text".equals(el.optString("type")) ? el.optString("role") : el.optString("type");
        for (int i = 0; i < TEXT_ROLES.length; i++) {
            if (TEXT_ROLES[i].equals(key)) return getString(ROLE_NAMES[i]);
        }
        return getString(R.string.ic_roles_custom);
    }

    // ----- Tools ---------------------------------------------------------------------------------

    private void refreshDock() {
        if (doc == null) return;
        JSONObject el = find();
        tools.removeAllViews();
        for (View tool : toolsFor(el)) {
            if (tool != null) tools.addView(tool);
        }
        sheetView.removeAllViews();
        boolean usable = sheet != null && (el != null || "bg".equals(selected) || "designs".equals(sheet) || "add-shape".equals(sheet));
        if (!usable) sheet = null;
        List<View> parts = usable ? buildSheet(el) : new ArrayList<>();
        if (!usable && selected == null && canEdit) {
            parts.add(note(getString(R.string.ic_editor_tap_hint), true));
        } else if (!usable && el != null && (CardDoc.isQr(el) || CardDoc.isGuest(el))) {
            parts.add(note(guestNote(el), true));
        }
        for (View part : parts) {
            if (part != null) sheetView.addView(part);
        }
        sheetView.setVisibility(parts.isEmpty() ? View.GONE : View.VISIBLE);
    }

    private String guestNote(JSONObject el) {
        if (CardDoc.isQr(el)) return getString(R.string.ic_guest_qr);
        switch (el.optString("role")) {
            case "guest_name":
                return getString(R.string.ic_guest_guest_name);
            case "pass":
                return getString(R.string.ic_guest_pass);
            case "entries":
                return getString(R.string.ic_guest_entries);
            default:
                return getString(R.string.ic_guest_code);
        }
    }

    private TextView tool(int icon, int label, Runnable action, boolean pressed, boolean danger) {
        TextView view = new TextView(this, null, 0, R.style.Card_Tool);
        view.setText(label);
        view.setCompoundDrawablesRelativeWithIntrinsicBounds(0, icon, 0, 0);
        view.setSelected(pressed);
        if (danger) {
            int red = getColor(R.color.field_error);
            view.setTextColor(red);
            view.setCompoundDrawableTintList(ColorStateList.valueOf(red));
        }
        view.setOnClickListener(v -> action.run());
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.setMarginEnd(Images.dp(this, 2));
        view.setLayoutParams(params);
        return view;
    }

    private TextView sheetTool(String name, int icon, int label) {
        return tool(icon, label, () -> toggleSheet(name), name.equals(sheet), false);
    }

    private void toggleSheet(String name) {
        sheet = name.equals(sheet) ? null : name;
        if (!"edit".equals(sheet)) hideKeyboard();
        history.settle();
        refreshDock();
        bringCloser();
        canvas.invalidate();
    }

    private List<View> toolsFor(JSONObject el) {
        List<View> out = new ArrayList<>();
        if ("bg".equals(selected)) {
            out.add(sheetTool("color", R.drawable.ic_card_color, R.string.ic_tools_tint));
            out.add(tool(R.drawable.ic_card_replace, R.string.ic_tools_replace_background, this::replaceBackground, false, false));
            JSONObject src = doc.optJSONObject("bg") == null ? null : doc.optJSONObject("bg").optJSONObject("src");
            if (src != null && "up".equals(src.optString("t")) && templates.containsKey(doc.optString("template"))) {
                out.add(tool(R.drawable.ic_card_undo, R.string.ic_tools_restore_background, () -> {
                    JSONObject bg = new JSONObject();
                    JSONObject tpl = new JSONObject();
                    CardDoc.put(tpl, "t", "tpl");
                    CardDoc.put(bg, "src", tpl);
                    CardDoc.put(bg, "tint", JSONObject.NULL);
                    CardDoc.put(bg, "tintA", 0);
                    CardDoc.put(doc, "bg", bg);
                    commit(null);
                    refreshDock();
                }, false, false));
            }
            return out;
        }
        if (el == null) {
            out.add(sheetTool("designs", R.drawable.ic_card_design, R.string.ic_editor_change_design));
            out.add(tool(R.drawable.ic_card_text, R.string.ic_editor_add_text, () -> addElement(CardDoc.newText(doc, getString(R.string.ic_editor_new_text)), "edit"), false, false));
            out.add(tool(R.drawable.ic_card_photo, R.string.ic_editor_add_photo, () -> pickPhoto("add"), false, false));
            out.add(sheetTool("add-shape", R.drawable.ic_card_shape, R.string.ic_editor_add_shape));
            out.add(tool(R.drawable.ic_card_background, R.string.ic_tools_background, () -> select("bg", null), false, false));
            return out;
        }
        if (CardDoc.isQr(el)) {
            out.add(sheetTool("size", R.drawable.ic_card_size, R.string.ic_tools_size));
            return out;
        }
        String type = el.optString("type");
        if ("text".equals(type)) {
            if (!CardDoc.isGuest(el)) out.add(sheetTool("edit", R.drawable.ic_card_edit, R.string.ic_tools_edit));
            out.add(sheetTool("font", R.drawable.ic_card_font, R.string.ic_tools_font));
            out.add(sheetTool("color", R.drawable.ic_card_color, R.string.ic_tools_color));
            out.add(sheetTool("size", R.drawable.ic_card_size, R.string.ic_tools_size));
            out.add(sheetTool("align", R.drawable.ic_card_align, R.string.ic_tools_align));
        } else if ("photo".equals(type)) {
            out.add(tool(R.drawable.ic_card_replace, R.string.ic_tools_replace, () -> pickPhoto("replace"), false, false));
            out.add(sheetTool("crop", R.drawable.ic_card_crop, R.string.ic_tools_crop));
            out.add(sheetTool("shape", R.drawable.ic_card_shape, R.string.ic_tools_shape));
            out.add(sheetTool("size", R.drawable.ic_card_size, R.string.ic_tools_resize));
            out.add(sheetTool("rotate", R.drawable.ic_card_rotate, R.string.ic_tools_rotate));
        } else {
            out.add(sheetTool("color", R.drawable.ic_card_color, R.string.ic_tools_color));
            out.add(sheetTool("size", R.drawable.ic_card_size, R.string.ic_tools_resize));
            out.add(sheetTool("rotate", R.drawable.ic_card_rotate, R.string.ic_tools_rotate));
        }
        out.add(sheetTool("more", R.drawable.ic_card_more, R.string.ic_editor_more));
        out.add(tool(R.drawable.ic_card_remove, R.string.ic_tools_remove, this::removeSelected, false, true));
        return out;
    }

    // ----- Panels ------------------------------------------------------------------------------

    private TextView choice(String label, boolean pressed, Runnable action) {
        TextView view = new TextView(this, null, 0, R.style.Card_Choice);
        view.setText(label);
        view.setSelected(pressed);
        view.setOnClickListener(v -> action.run());
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, Images.dp(this, 40));
        params.setMarginEnd(Images.dp(this, 8));
        view.setLayoutParams(params);
        return view;
    }

    private View row(View... children) {
        HorizontalScrollView scroll = new HorizontalScrollView(this);
        scroll.setHorizontalScrollBarEnabled(false);
        LinearLayout line = new LinearLayout(this);
        line.setOrientation(LinearLayout.HORIZONTAL);
        line.setGravity(Gravity.CENTER_VERTICAL);
        line.setPadding(0, Images.dp(this, 2), 0, Images.dp(this, 6));
        for (View child : children) {
            if (child != null) line.addView(child);
        }
        scroll.addView(line);
        return scroll;
    }

    private TextView note(String text, boolean centred) {
        TextView view = new TextView(this);
        view.setText(text);
        view.setTextColor(getColor(R.color.muted));
        view.setTextSize(13.5f);
        view.setTypeface(getResources().getFont(R.font.inter_regular));
        view.setPadding(0, Images.dp(this, 2), 0, Images.dp(this, 6));
        if (centred) view.setGravity(Gravity.CENTER_HORIZONTAL);
        return view;
    }

    private interface Slide {
        void changed(double value);
    }

    private interface Show {
        String show(double value);
    }

    private View slider(String label, double min, double max, double step, double value, Show show, Slide slide) {
        LinearLayout line = new LinearLayout(this);
        line.setOrientation(LinearLayout.HORIZONTAL);
        line.setGravity(Gravity.CENTER_VERTICAL);
        line.setMinimumHeight(Images.dp(this, 48));
        TextView name = note(label, false);
        name.setPadding(0, 0, Images.dp(this, 8), 0);
        TextView out = note(show.show(value), false);
        out.setMinWidth(Images.dp(this, 48));
        out.setGravity(Gravity.END);
        SeekBar bar = new SeekBar(this);
        int steps = (int) Math.max(1, Math.round((max - min) / step));
        bar.setMax(steps);
        bar.setProgress((int) Math.round((Math.max(min, Math.min(max, value)) - min) / step));
        bar.setContentDescription(label);
        bar.setProgressTintList(ColorStateList.valueOf(getColor(R.color.green_button)));
        bar.setThumbTintList(ColorStateList.valueOf(getColor(R.color.green_button)));
        bar.setOnSeekBarChangeListener(new SeekBar.OnSeekBarChangeListener() {
            @Override
            public void onProgressChanged(SeekBar seekBar, int progress, boolean fromUser) {
                if (!fromUser) return;
                double v = min + progress * step;
                out.setText(show.show(v));
                slide.changed(v);
            }

            @Override
            public void onStartTrackingTouch(SeekBar seekBar) {
                // Nothing to prepare: each move is applied as it happens.
            }

            @Override
            public void onStopTrackingTouch(SeekBar seekBar) {
                history.settle();
            }
        });
        line.addView(name);
        line.addView(bar, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        line.addView(out);
        return line;
    }

    private static String percent(double value) {
        return Math.round(value * 100) + "%";
    }

    private interface Pick {
        void pick(String color, String mergeKey);
    }

    private View colorRow(String current, Pick apply, View extra) {
        Set<String> colors = new LinkedHashSet<>();
        for (JSONObject el : CardDoc.list(doc)) {
            String type = el.optString("type");
            String value = "text".equals(type) ? el.optString("color", null) : "shape".equals(type) && !el.isNull("fill") ? el.optString("fill", null) : null;
            if (value != null && value.matches("#[0-9a-fA-F]{6}")) colors.add(value.toLowerCase(Locale.ROOT));
        }
        for (String color : PALETTE) colors.add(color);
        List<View> views = new ArrayList<>();
        views.add(extra);
        int count = 0;
        for (String color : colors) {
            if (count++ >= 16) break;
            views.add(swatch(color, color.equalsIgnoreCase(current), () -> {
                apply.pick(color, null);
                refreshDock();
                canvas.invalidate();
            }));
        }
        views.add(choice(getString(R.string.ic_tools_custom_color), false, () -> customColor(current, apply)));
        return row(views.toArray(new View[0]));
    }

    private View swatch(String color, boolean pressed, Runnable action) {
        View view = new View(this);
        GradientDrawable dot = new GradientDrawable();
        dot.setShape(GradientDrawable.OVAL);
        dot.setColor(CardPainter.color(color, Color.WHITE));
        dot.setStroke(Images.dp(this, pressed ? 3 : 1), pressed ? getColor(R.color.green_button) : 0x33000000);
        view.setBackground(dot);
        view.setContentDescription(color + (pressed ? " ✓" : ""));
        view.setOnClickListener(v -> action.run());
        int size = Images.dp(this, 36);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(size, size);
        params.setMarginEnd(Images.dp(this, 8));
        view.setLayoutParams(params);
        return view;
    }

    /** Custom colour: hue, strength and brightness, applied live as one undo step. */
    private void customColor(String current, Pick apply) {
        float[] hsv = new float[3];
        Color.colorToHSV(CardPainter.color(current, 0xFFC6A36A), hsv);
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        int pad = Images.dp(this, 20);
        box.setPadding(pad, Images.dp(this, 8), pad, 0);
        View sample = new View(this);
        box.addView(sample, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, Images.dp(this, 44)));
        Runnable[] update = new Runnable[1];
        update[0] = () -> {
            int color = Color.HSVToColor(hsv);
            sample.setBackgroundColor(color);
            apply.pick(String.format(Locale.ROOT, "#%06x", color & 0xFFFFFF), "custom-color");
        };
        sample.setBackgroundColor(Color.HSVToColor(hsv));
        box.addView(slider("H", 0, 359, 1, hsv[0], v -> String.valueOf(Math.round(v)), v -> { hsv[0] = (float) v; update[0].run(); }));
        box.addView(slider("S", 0, 1, 0.01, hsv[1], CardActivity::percent, v -> { hsv[1] = (float) v; update[0].run(); }));
        box.addView(slider("V", 0, 1, 0.01, hsv[2], CardActivity::percent, v -> { hsv[2] = (float) v; update[0].run(); }));
        new AlertDialog.Builder(this)
            .setTitle(R.string.ic_tools_custom_color)
            .setView(box)
            .setPositiveButton(R.string.ic_editor_done, null)
            .setOnDismissListener(d -> {
                history.settle();
                refreshDock();
            })
            .show();
    }

    private List<View> buildSheet(JSONObject el) {
        List<View> out = new ArrayList<>();
        switch (sheet) {
            case "edit":
                buildEdit(el, out);
                break;
            case "font":
                buildFont(el, out);
                break;
            case "color":
                buildColor(el, out);
                break;
            case "size":
                buildSize(el, out);
                break;
            case "align": {
                String[] aligns = {"left", "center", "right"};
                int[] labels = {R.string.ic_tools_left, R.string.ic_tools_center, R.string.ic_tools_right};
                List<View> views = new ArrayList<>();
                for (int i = 0; i < aligns.length; i++) {
                    String align = aligns[i];
                    views.add(choice(getString(labels[i]), align.equals(el.optString("align")), () -> {
                        change("align", align, null);
                        refreshDock();
                    }));
                }
                out.add(row(views.toArray(new View[0])));
                break;
            }
            case "crop":
                out.add(slider(getString(R.string.ic_tools_zoom), 1, 8, 0.01, el.optDouble("zoom", 1), CardActivity::percent,
                    v -> change("zoom", v, "zoom:" + el.optString("id"))));
                out.add(note(getString(R.string.ic_tools_crop_hint), false));
                break;
            case "shape": {
                String[] shapes = {"rect", "rounded", "circle", "oval", "arch"};
                int[] labels = {R.string.ic_tools_shapes_rect, R.string.ic_tools_shapes_rounded, R.string.ic_tools_shapes_circle, R.string.ic_tools_shapes_oval, R.string.ic_tools_shapes_arch};
                List<View> views = new ArrayList<>();
                for (int i = 0; i < shapes.length; i++) {
                    String shape = shapes[i];
                    views.add(choice(getString(labels[i]), shape.equals(el.optString("shape")), () -> {
                        JSONObject values = new JSONObject();
                        CardDoc.put(values, "shape", shape);
                        CardDoc.put(values, "radius", "rounded".equals(shape) ? 0.12 : 0);
                        change(values, null);
                        refreshDock();
                    }));
                }
                out.add(row(views.toArray(new View[0])));
                break;
            }
            case "rotate":
                out.add(slider(getString(R.string.ic_tools_rotate), -180, 180, 1, Math.round(el.optDouble("rot", 0)), v -> Math.round(v) + "°",
                    v -> change("rot", v, "rot:" + el.optString("id"))));
                out.add(row(choice(getString(R.string.ic_tools_straighten), el.optDouble("rot", 0) == 0, () -> {
                    change("rot", 0, null);
                    refreshDock();
                })));
                break;
            case "more":
                buildMore(el, out);
                break;
            case "designs":
                buildDesigns(out);
                break;
            case "add-shape": {
                String[] shapes = {"circle", "rect"};
                int[] labels = {R.string.ic_tools_decor_circle, R.string.ic_tools_decor_rect};
                List<View> views = new ArrayList<>();
                for (int i = 0; i < shapes.length; i++) {
                    String shape = shapes[i];
                    views.add(choice(getString(labels[i]), false, () -> addElement(CardDoc.newShape(doc, shape, "#c6a36a"), "color")));
                }
                out.add(row(views.toArray(new View[0])));
                break;
            }
            default:
                break;
        }
        return out;
    }

    private void buildEdit(JSONObject el, List<View> out) {
        LinearLayout line = new LinearLayout(this);
        line.setOrientation(LinearLayout.HORIZONTAL);
        line.setGravity(Gravity.CENTER_VERTICAL);
        EditText area = new EditText(this);
        area.setText(el.optString("text"));
        area.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE | InputType.TYPE_TEXT_FLAG_CAP_SENTENCES);
        area.setMaxLines(4);
        area.setFilters(new InputFilter[] {new InputFilter.LengthFilter(CardDoc.MAX_TEXT)});
        area.setHint(R.string.ic_tools_type_here);
        area.setContentDescription(getString(R.string.ic_tools_edit) + ": " + nameOf(el));
        area.setBackgroundResource(R.drawable.bg_w2_input);
        area.setPadding(Images.dp(this, 12), Images.dp(this, 8), Images.dp(this, 12), Images.dp(this, 8));
        area.setTextSize(16);
        TextView warning = note(getString(R.string.ic_warnings_overflow), false);
        warning.setTextColor(getColor(R.color.field_error));
        warning.setVisibility(canvas.overflow().contains(el.optString("id")) ? View.VISIBLE : View.GONE);
        String id = el.optString("id");
        area.addTextChangedListener(new TextWatcher() {
            @Override
            public void beforeTextChanged(CharSequence s, int start, int count, int after) {
                // Only the result matters.
            }

            @Override
            public void onTextChanged(CharSequence s, int start, int before, int count) {
                // Applied after the change.
            }

            @Override
            public void afterTextChanged(Editable s) {
                if (!id.equals(selected) || s.toString().equals(CardDoc.find(doc, id).optString("text"))) return;
                JSONObject values = new JSONObject();
                CardDoc.put(values, "text", s.toString());
                CardDoc.put(values, "edited", true);
                CardDoc.put(values, "sample", false);
                change(values, "type:" + id);
                Geometry.TextLayout layout = painter.layout(CardDoc.find(doc, id), s.toString());
                warning.setVisibility(layout != null && layout.overflow ? View.VISIBLE : View.GONE);
            }
        });
        TextView done = new TextView(this, null, 0, R.style.Card_Choice);
        done.setText(R.string.ic_editor_done);
        done.setBackgroundResource(R.drawable.btn_w2_primary);
        done.setTextColor(Color.WHITE);
        done.setOnClickListener(v -> toggleSheet("edit"));
        LinearLayout.LayoutParams areaParams = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1);
        areaParams.setMarginEnd(Images.dp(this, 8));
        line.addView(area, areaParams);
        line.addView(done, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, Images.dp(this, 44)));
        line.setPadding(0, 0, 0, Images.dp(this, 6));
        out.add(line);
        out.add(warning);
        area.post(() -> {
            area.requestFocus();
            if (el.optBoolean("sample") && !el.optBoolean("edited")) area.selectAll();
            else area.setSelection(area.getText().length());
            ((InputMethodManager) getSystemService(INPUT_METHOD_SERVICE)).showSoftInput(area, InputMethodManager.SHOW_IMPLICIT);
        });
    }

    private void buildFont(JSONObject el, List<View> out) {
        CardAssets.Font current = assets.font(el.optString("font"));
        List<View> weights = new ArrayList<>();
        String[] names = {"regular", "bold", "italic"};
        int[] labels = {R.string.ic_tools_weights_regular, R.string.ic_tools_weights_bold, R.string.ic_tools_weights_italic};
        Set<String> files = new LinkedHashSet<>();
        for (int i = 0; current != null && i < names.length; i++) {
            CardAssets.Face face = current.face(names[i]);
            if (face == null || !files.add(face.file)) continue;
            String weight = names[i];
            weights.add(choice(getString(labels[i]), weight.equals(el.optString("weight")), () -> {
                change("weight", weight, null);
                refreshDock();
            }));
        }
        out.add(row(weights.toArray(new View[0])));
        List<View> fonts = new ArrayList<>();
        for (String kind : new String[] {"serif", "script", "sans"}) {
            for (CardAssets.Font font : assets.fonts()) {
                if (!kind.equals(font.kind)) continue;
                TextView option = choice(font.label, font.key.equals(el.optString("font")), () -> {
                    JSONObject values = new JSONObject();
                    CardDoc.put(values, "font", font.key);
                    CardDoc.put(values, "weight", "regular");
                    change(values, null);
                    refreshDock();
                });
                CardAssets.Face face = font.face("regular");
                if (face != null) {
                    assets.load(face);
                    Typeface typeface = face.typeface();
                    if (typeface != null) option.setTypeface(typeface);
                    option.setTextSize("script".equals(kind) ? 18 : 15);
                }
                fonts.add(option);
            }
        }
        out.add(row(fonts.toArray(new View[0])));
    }

    private void buildColor(JSONObject el, List<View> out) {
        if ("bg".equals(selected)) {
            JSONObject bg = doc.optJSONObject("bg");
            String tint = bg == null || bg.isNull("tint") ? null : bg.optString("tint", null);
            Pick pick = (color, merge) -> {
                JSONObject next = doc.optJSONObject("bg");
                CardDoc.put(next, "tint", color == null ? JSONObject.NULL : color);
                double alpha = next.optDouble("tintA", 0);
                CardDoc.put(next, "tintA", color == null ? 0 : alpha > 0 ? alpha : 0.2);
                canvas.invalidate();
                commit(merge);
            };
            out.add(colorRow(tint, pick, choice(getString(R.string.ic_tools_no_tint), tint == null, () -> {
                pick.pick(null, null);
                refreshDock();
            })));
            if (tint != null) {
                out.add(slider(getString(R.string.ic_tools_size), 0.05, 0.6, 0.01, bg.optDouble("tintA", 0.2), CardActivity::percent, v -> {
                    CardDoc.put(doc.optJSONObject("bg"), "tintA", v);
                    canvas.invalidate();
                    commit("tint");
                }));
            }
            out.add(note(getString(R.string.ic_tools_tint_hint), false));
            return;
        }
        String key = "shape".equals(el.optString("type")) ? "fill" : "color";
        String current = el.isNull(key) ? null : el.optString(key, null);
        String id = el.optString("id");
        out.add(colorRow(current, (color, merge) -> change(key, color, merge == null ? null : merge + ":" + id), null));
    }

    private void buildSize(JSONObject el, List<View> out) {
        String id = el.optString("id");
        double w = doc.optDouble("w");
        double h = doc.optDouble("h");
        if ("text".equals(el.optString("type"))) {
            double max = Math.round(Math.max(el.optDouble("size") * 1.5, Math.min(w, h) * 0.25));
            out.add(slider(getString(R.string.ic_tools_size), 8, max, 1, Math.round(el.optDouble("size")), v -> String.valueOf(Math.round(v)),
                v -> change(scaleText(CardDoc.find(doc, id), v), "size:" + id)));
            return;
        }
        JSONObject start = CardDoc.copy(el);
        boolean qr = CardDoc.isQr(el);
        double min = qr ? CardDoc.qrMin(w, h) : 12;
        double max = qr ? Math.min(w, h) * 0.6 : Math.max(w, h) * 1.2;
        out.add(slider(getString(R.string.ic_tools_size), min, Math.max(max, start.optDouble("w")), 1, Math.round(start.optDouble("w")), v -> percent(v / w), v -> {
            double sw = start.optDouble("w");
            double sh = start.optDouble("h");
            double nh = sh * v / sw;
            JSONObject values = new JSONObject();
            CardDoc.put(values, "w", v);
            CardDoc.put(values, "h", nh);
            CardDoc.put(values, "x", start.optDouble("x") + (sw - v) / 2);
            CardDoc.put(values, "y", start.optDouble("y") + (sh - nh) / 2);
            change(values, "size:" + id);
        }));
        if (qr) out.add(note(getString(R.string.ic_guest_qr), false));
    }

    private void buildMore(JSONObject el, List<View> out) {
        String id = el.optString("id");
        JSONObject template = templates.get(doc.optString("template"));
        JSONObject original = template == null ? null : CardDoc.find(template.optJSONObject("document"), id);
        JSONObject copy = CardDoc.duplicate(doc, id);
        boolean guest = CardDoc.isGuest(el);
        out.add(row(
            copy == null ? null : choice(getString(R.string.ic_tools_duplicate), false, () -> addElement(copy, null)),
            guest ? null : choice(getString(R.string.ic_tools_forward), false, () -> {
                CardDoc.reorder(doc, id, 1);
                commit(null);
            }),
            guest ? null : choice(getString(R.string.ic_tools_backward), false, () -> {
                CardDoc.reorder(doc, id, -1);
                commit(null);
            }),
            "text".equals(el.optString("type")) ? choice(getString(R.string.ic_tools_rotate), false, () -> toggleSheet("rotate")) : null,
            original == null ? null : choice(getString(R.string.ic_tools_reset), false, () -> {
                patch(id, CardDoc.copy(original));
                commit(null);
                refreshDock();
            })));
        if (guest) out.add(note(guestNote(el), false));
    }

    private void buildDesigns(List<View> out) {
        List<View> thumbs = new ArrayList<>();
        View[] current = new View[1];
        int height = Images.dp(this, 92);
        for (JSONObject item : templateList) {
            ImageView thumb = new ImageView(this);
            thumb.setScaleType(ImageView.ScaleType.FIT_CENTER);
            thumb.setBackgroundResource(R.drawable.bg_card_thumb);
            int pad = Images.dp(this, 3);
            thumb.setPadding(pad, pad, pad, pad);
            String id = item.optString("id");
            thumb.setSelected(id.equals(doc.optString("template")));
            thumb.setContentDescription(item.optString("name") + (thumb.isSelected() ? " ✓" : ""));
            int width = (int) Math.round(height * item.optDouble("width", 1) / Math.max(1, item.optDouble("height", 1)));
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(width + 2 * pad, height + 2 * pad);
            params.setMarginEnd(Images.dp(this, 8));
            thumb.setLayoutParams(params);
            assets.into(thumb, item.optString("thumb"), 360);
            thumb.setOnClickListener(v -> applyDesign(id));
            if (thumb.isSelected()) current[0] = thumb;
            thumbs.add(thumb);
        }
        View strip = row(thumbs.toArray(new View[0]));
        if (current[0] != null) strip.post(() -> ((HorizontalScrollView) strip).smoothScrollTo(Math.max(0, current[0].getLeft() - strip.getWidth() / 2 + current[0].getWidth() / 2), 0));
        out.add(strip);
        out.add(row(choice(getString(R.string.ic_editor_all_designs), false, this::showGallery),
            choice(getString(R.string.ic_gallery_upload), false, this::pickArtwork)));
        JSONArray parked = doc.optJSONArray("parked");
        if (parked != null && parked.length() > 0) {
            out.add(note(getString(R.string.ic_switch_parked), false));
            List<View> items = new ArrayList<>();
            for (int i = 0; i < parked.length(); i++) {
                JSONObject item = parked.optJSONObject(i);
                if (item == null) continue;
                String label = "photo".equals(item.optString("role")) ? getString(R.string.ic_roles_photo) : shorten(item.optString("text"));
                final int index = i;
                TextView option = choice(label, false, () -> addParked(index));
                option.setContentDescription(getString(R.string.ic_switch_parked_add) + ": " + label);
                items.add(option);
            }
            out.add(row(items.toArray(new View[0])));
        }
    }

    private static String shorten(String text) {
        String flat = text.replaceAll("\\s+", " ").trim();
        return flat.length() > 40 ? flat.substring(0, 40) + "…" : flat;
    }

    // ----- Designs ---------------------------------------------------------------------------------

    /** Opens a document as a fresh editing session (undo starts here). */
    private void openDocument(JSONObject next) {
        doc = CardDoc.copy(next);
        history = new CardDoc.History(doc);
        selected = null;
        sheet = null;
        canvas.resetZoom();
        findViewById(R.id.card_undo).setEnabled(false);
        findViewById(R.id.card_redo).setEnabled(false);
        findViewById(R.id.card_undo).setAlpha(0.35f);
        findViewById(R.id.card_redo).setAlpha(0.35f);
        refreshDock();
        showEditor();
    }

    /** Puts another design in place as one undoable change. */
    private void replaceDocument(JSONObject next, String message) {
        if (doc == null) {
            openDocument(next);
            scheduleDraft(0);
            return;
        }
        String keep = "designs".equals(sheet) ? "designs" : null;
        doc = next;
        selected = null;
        sheet = keep;
        canvas.resetZoom();
        history.settle();
        commit(null);
        refreshDock();
        showEditor();
        if (message != null) toast(message, getString(R.string.ic_switch_undo), () -> restore(history.undo()));
    }

    private void applyDesign(String id) {
        JSONObject template = templates.get(id);
        if (template == null || !canEdit) return;
        if (doc != null && id.equals(doc.optString("template"))) {
            showEditor();
            return;
        }
        JSONObject document = template.optJSONObject("document");
        if (document == null) return;
        replaceDocument(doc != null ? CardDoc.switchDesign(doc, document) : CardDoc.copy(document), doc != null ? getString(R.string.ic_switch_done) : null);
    }

    private void addParked(int index) {
        JSONArray parked = doc.optJSONArray("parked");
        JSONObject item = parked == null ? null : parked.optJSONObject(index);
        if (item == null) return;
        Runnable remove = () -> {
            JSONArray rest = new JSONArray();
            for (int i = 0; i < parked.length(); i++) {
                if (i != index) rest.put(parked.opt(i));
            }
            CardDoc.put(doc, "parked", rest);
        };
        if ("photo".equals(item.optString("role"))) {
            JSONObject src = item.optJSONObject("src");
            String url = assets.url(doc, src);
            assets.whenPicture(url, () -> {
                CardAssets.Picture picture = assets.picture(url);
                if (picture == null || src == null) return;
                remove.run();
                addElement(CardDoc.newPhoto(doc, src.optString("id"), picture.width, picture.height), null);
            });
        } else {
            remove.run();
            addElement(CardDoc.newText(doc, item.optString("text")), null);
        }
    }

    private void togglePreview() {
        preview = !preview;
        TextView button = findViewById(R.id.card_preview);
        button.setText(preview ? R.string.ic_editor_preview_close : R.string.ic_editor_preview);
        findViewById(R.id.card_dock).setVisibility(preview || !canEdit ? View.GONE : View.VISIBLE);
        if (preview) {
            hideKeyboard();
            selected = null;
            sheet = null;
            refreshDock();
            bringCloser();
        }
        canvas.invalidate();
    }

    // ----- Messages --------------------------------------------------------------------------------

    private void toast(String text, String actionLabel, Runnable action) {
        View box = findViewById(R.id.card_toast);
        ((TextView) findViewById(R.id.card_toast_text)).setText(text);
        TextView button = findViewById(R.id.card_toast_action);
        button.setVisibility(actionLabel == null ? View.GONE : View.VISIBLE);
        button.setText(actionLabel);
        button.setOnClickListener(v -> {
            box.setVisibility(View.GONE);
            if (action != null) action.run();
        });
        box.setVisibility(View.VISIBLE);
        handler.removeCallbacks(hideToast);
        handler.postDelayed(hideToast, actionLabel != null ? 6000 : 3500);
    }

    private void status(String text) {
        TextView view = findViewById(R.id.card_status);
        view.setText(text);
        view.setVisibility(text == null || text.isEmpty() ? View.GONE : View.VISIBLE);
    }

    private interface Answer {
        void answer(int index);
    }

    /** One question; the answer is the index of the chosen button, or -1 when closed. */
    private void ask(String title, String body, String note, String[] actions, Answer answer) {
        final boolean[] answered = {false};
        AlertDialog.Builder builder = new AlertDialog.Builder(this).setTitle(title).setMessage(note == null || note.isEmpty() ? body : body + "\n\n" + note);
        builder.setPositiveButton(actions[0], (d, w) -> {
            answered[0] = true;
            answer.answer(0);
        });
        if (actions.length > 1) {
            builder.setNegativeButton(actions[1], (d, w) -> {
                answered[0] = true;
                answer.answer(1);
            });
        }
        if (actions.length > 2) {
            builder.setNeutralButton(actions[2], (d, w) -> {
                answered[0] = true;
                answer.answer(2);
            });
        }
        builder.setOnDismissListener(d -> {
            if (!answered[0]) answer.answer(-1);
        });
        builder.show();
    }

    // ----- Drafts and saving -------------------------------------------------------------------------

    private SharedPreferences prefs() {
        return getSharedPreferences(PREFS, MODE_PRIVATE);
    }

    private JSONObject readBackup() {
        String value = prefs().getString("event_" + eventId, null);
        if (value == null) return null;
        try {
            return new JSONObject(value);
        } catch (JSONException e) {
            return null;
        }
    }

    private void clearBackup() {
        prefs().edit().remove("event_" + eventId).apply();
    }

    private void backup() {
        if (!pending || doc == null) {
            clearBackup();
            return;
        }
        JSONObject copy = new JSONObject();
        CardDoc.put(copy, "doc", doc);
        CardDoc.put(copy, "revision", revision == null ? JSONObject.NULL : revision);
        CardDoc.put(copy, "baseVersion", baseVersion);
        prefs().edit().putString("event_" + eventId, copy.toString()).apply();
    }

    private void scheduleDraft(int delay) {
        if (!canEdit) return;
        pending = true;
        backup();
        handler.removeCallbacks(draftRunnable);
        handler.postDelayed(draftRunnable, delay);
    }

    private void sendDraft(boolean force, Runnable then) {
        handler.removeCallbacks(draftRunnable);
        if (!pending || doc == null) {
            if (then != null) then.run();
            return;
        }
        if (sending) {
            sendAgain = true;
            if (then != null) handler.postDelayed(() -> sendDraft(force, then), 400);
            return;
        }
        sending = true;
        final String sent = doc.toString();
        JSONObject body = new JSONObject();
        CardDoc.put(body, "document", CardDoc.copy(doc));
        CardDoc.put(body, "base_version", baseVersion);
        CardDoc.put(body, "revision", revision == null ? JSONObject.NULL : revision);
        CardDoc.put(body, "force", force);
        status(getString(R.string.ic_draft_saving));
        ApiClient.put(this, path + "/draft", body, token, result -> {
            sending = false;
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            if (result.ok()) {
                revision = result.data().optInt("revision");
                pending = doc != null && !doc.toString().equals(sent);
                backup();
                status(getString(R.string.ic_draft_saved));
                if (pending || sendAgain) {
                    sendAgain = false;
                    if (pending) scheduleDraft(1200);
                }
                if (then != null) then.run();
            } else if (result.status == 409 && result.data().optJSONObject("draft") != null) {
                resolveDraft(result.data().optJSONObject("draft"), then);
            } else if (result.networkFailure() || result.serverError()) {
                status(getString(R.string.ic_draft_offline));
                handler.postDelayed(draftRunnable, 15000);
                if (then != null) then.run();
            } else {
                status(failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.ic_error));
                if (result.throttled()) handler.postDelayed(draftRunnable, Math.max(5, result.retryAfterSeconds) * 1000L);
                if (then != null) then.run();
            }
        });
    }

    private void resolveDraft(JSONObject theirs, Runnable then) {
        ask(getString(R.string.ic_conflict_title), getString(R.string.ic_conflict_draft), null,
            new String[] {getString(R.string.ic_conflict_load), getString(R.string.ic_conflict_keep)}, answer -> {
                JSONObject document = theirs.optJSONObject("document");
                if (answer == 0 && document != null) {
                    revision = theirs.optInt("revision");
                    baseVersion = theirs.optInt("base_version");
                    pending = false;
                    backup();
                    status("");
                    openDocument(document);
                    if (then != null) then.run();
                } else {
                    pending = true;
                    sendDraft(true, then);
                }
            });
    }

    private void saveInvitation(int expected, boolean confirmed) {
        if (saving || doc == null) return;
        if ("edit".equals(sheet)) toggleSheet("edit");
        List<JSONObject> samples = CardDoc.sampleTexts(doc);
        if (!samples.isEmpty() && !confirmed) {
            Set<String> texts = new LinkedHashSet<>();
            for (JSONObject el : samples) {
                if (texts.size() < 5) texts.add(el.optString("text").replaceAll("\\s+", " "));
            }
            ask(getString(R.string.ic_editor_save), getString(R.string.ic_warnings_sample_text), String.join(" · ", texts),
                new String[] {getString(R.string.ic_warnings_review), getString(R.string.ic_warnings_save_anyway)}, answer -> {
                    if (answer == 1) saveInvitation(expected, true);
                    else if (answer == 0) select(samples.get(0).optString("id"), "edit");
                });
            return;
        }
        if (sending) {
            handler.postDelayed(() -> saveInvitation(expected, true), 300);
            return;
        }
        handler.removeCallbacks(draftRunnable);
        saving = true;
        TextView button = findViewById(R.id.card_save);
        button.setText(R.string.ic_editor_saving);
        button.setEnabled(false);
        final String sent = doc.toString();
        final JSONObject sentDoc = CardDoc.copy(doc);
        JSONObject body = new JSONObject();
        CardDoc.put(body, "document", sentDoc);
        CardDoc.put(body, "version", expected);
        ApiClient.post(this, path, body, token, result -> {
            saving = false;
            button.setText(R.string.ic_editor_save);
            button.setEnabled(true);
            if (result.unauthenticated()) {
                sessionEnded();
                return;
            }
            JSONObject data = result.data();
            if (result.ok()) {
                version = data.optInt("version");
                baseVersion = version;
                revision = null;
                saved = sentDoc;
                pending = doc != null && !doc.toString().equals(sent);
                backup();
                status("");
                finished(data);
            } else if (result.status == 409) {
                JSONObject theirs = data.optJSONObject("saved");
                String[] actions = theirs != null ? new String[] {getString(R.string.ic_conflict_load), getString(R.string.ic_conflict_keep)} : new String[] {getString(R.string.ic_conflict_keep)};
                ask(getString(R.string.ic_conflict_title), getString(R.string.ic_conflict_saved), null, actions, answer -> {
                    if (theirs != null && answer == 0) {
                        version = theirs.optInt("version");
                        baseVersion = version;
                        openDocument(theirs.optJSONObject("document"));
                        scheduleDraft(0);
                    } else if (answer >= 0) {
                        if (theirs != null) {
                            saveInvitation(theirs.optInt("version"), true);
                        } else {
                            ApiClient.get(this, path, token, latest -> {
                                JSONObject st = latest.data().optJSONObject("state");
                                saveInvitation(st == null ? version : st.optInt("version"), true);
                            });
                        }
                    }
                });
            } else {
                toast(result.networkFailure() ? getString(R.string.ic_draft_offline)
                    : failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.ic_error), null, null);
                scheduleDraft(5000);
            }
        });
    }

    /** After saving: the shared next step (EventNextAction), keep editing, or back to the event. */
    private void finished(JSONObject data) {
        JSONObject next = data.optJSONObject("next");
        if (next == null) next = new JSONObject();
        JSONArray warnings = data.optJSONArray("warnings");
        boolean small = warnings != null && warnings.toString().contains("qr_small");
        String body = next.optString("body", next.optString("title"));
        final JSONObject action = next;
        ask(getString(R.string.ic_next_title), body, small ? getString(R.string.ic_warnings_qr_small) : null,
            new String[] {next.optString("button", getString(R.string.ic_next_back)), getString(R.string.ic_next_keep_editing), getString(R.string.ic_next_back)}, answer -> {
                if (answer == 0) openNext(action);
                else if (answer == 2) finish();
            });
    }

    private void openNext(JSONObject next) {
        String activity = next.optString("activity");
        if ("guests".equals(activity)) {
            startActivity(new Intent(this, GuestsActivity.class).putExtra(GuestsActivity.EXTRA_EVENT, eventId));
        } else if ("invitation".equals(activity)) {
            showEditor();
        } else {
            String url = next.optString("url");
            if (url.isEmpty()) return;
            try {
                startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(CardAssets.local(url))));
            } catch (ActivityNotFoundException e) {
                toast(getString(R.string.app_open_browser_failed), null, null);
            }
        }
    }

    private void discard() {
        ApiClient.delete(this, path + "/draft", null, token, result -> {
            if (!result.ok()) {
                toast(getString(R.string.ic_error), null, null);
                return;
            }
            handler.removeCallbacks(draftRunnable);
            pending = false;
            revision = null;
            baseVersion = version;
            backup();
            status("");
            if (saved != null) {
                openDocument(saved);
            } else {
                doc = null;
                showGallery();
            }
        });
    }

    // ----- Photos and own artwork ------------------------------------------------------------------------

    private void pickPhoto(String purpose) {
        photoPurpose = purpose;
        photoTarget = selected;
        // The system photo picker returns as soon as one photo is tapped; any type it offers that the device can
        // decode is converted to JPEG before upload, so it needs no type filter.
        Intent intent = Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
            ? new Intent(MediaStore.ACTION_PICK_IMAGES).setType("image/*")
            : new Intent(Intent.ACTION_GET_CONTENT).setType("image/*").addCategory(Intent.CATEGORY_OPENABLE)
                .putExtra(Intent.EXTRA_MIME_TYPES, new String[] {"image/jpeg", "image/png", "image/webp"});
        try {
            startActivityForResult(intent, PICK_PHOTO);
        } catch (ActivityNotFoundException e) {
            toast(getString(R.string.ic_error), null, null);
        }
    }

    private void pickArtwork() {
        Intent intent = new Intent(Intent.ACTION_GET_CONTENT).setType("*/*").addCategory(Intent.CATEGORY_OPENABLE)
            .putExtra(Intent.EXTRA_MIME_TYPES, new String[] {"image/jpeg", "image/png", "image/webp", "application/pdf"});
        try {
            startActivityForResult(intent, PICK_ARTWORK);
        } catch (ActivityNotFoundException e) {
            toast(getString(R.string.ic_error), null, null);
        }
    }

    private void askUpload() {
        ask(getString(R.string.ic_upload_title), getString(R.string.ic_upload_body), getString(R.string.ic_upload_flat),
            new String[] {getString(R.string.ic_upload_choose)}, answer -> {
                if (answer == 0) pickArtwork();
            });
    }

    private void replaceBackground() {
        if (!templates.containsKey(doc.optString("template"))) pickArtwork();
        else pickPhoto("background");
    }

    @Override
    @SuppressWarnings("deprecation")
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (resultCode != RESULT_OK || data == null || data.getData() == null) return;
        Uri uri = data.getData();
        if (requestCode == PICK_PHOTO) uploadPhoto(uri);
        else if (requestCode == PICK_ARTWORK) uploadArtwork(uri);
    }

    private String uploadError(String code) {
        switch (code) {
            case "dimensions":
                return getString(R.string.ic_upload_errors_dimensions);
            case "size":
                return getString(R.string.ic_upload_errors_size);
            case "pdf":
                return getString(R.string.ic_upload_errors_pdf);
            default:
                return getString(R.string.ic_upload_errors_type);
        }
    }

    private String uploadFailure(ApiClient.Result result, String field) {
        String error = result.fieldError(field);
        if (error != null) return error;
        return failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.ic_error);
    }

    private void uploadPhoto(Uri uri) {
        final String purpose = photoPurpose;
        final String target = photoTarget;
        status(getString(R.string.ic_upload_working));
        CardFiles.prepareImage(this, uri, 2400, (prepared, error) -> {
            if (error != null) {
                status("");
                toast(uploadError(error), null, null);
                return;
            }
            ApiClient.upload(this, path + "/photos", "photo", prepared.uri, prepared.name, prepared.mime, token, result -> {
                if (result.unauthenticated()) {
                    sessionEnded();
                    return;
                }
                if (!result.ok()) {
                    status("");
                    toast(uploadFailure(result, "photo"), null, null);
                    return;
                }
                JSONObject photo = result.data();
                JSONObject src = new JSONObject();
                CardDoc.put(src, "t", "up");
                CardDoc.put(src, "id", photo.optString("id"));
                String url = assets.url(doc, src);
                assets.whenPicture(url, () -> {
                    status("");
                    if (doc == null) return;
                    if ("add".equals(purpose)) {
                        addElement(CardDoc.newPhoto(doc, photo.optString("id"), photo.optDouble("width", 1000), photo.optDouble("height", 1000)), "crop");
                    } else if ("background".equals(purpose)) {
                        CardDoc.put(doc.optJSONObject("bg"), "src", src);
                        commit(null);
                        refreshDock();
                    } else if (CardDoc.find(doc, target) != null) {
                        JSONObject values = new JSONObject();
                        CardDoc.put(values, "src", src);
                        CardDoc.put(values, "zoom", 1);
                        CardDoc.put(values, "fx", 0.5);
                        CardDoc.put(values, "fy", 0.5);
                        patch(target, values);
                        commit(null);
                        select(target, "crop");
                    }
                });
            });
        });
    }

    private void uploadArtwork(Uri uri) {
        toast(getString(R.string.ic_upload_working), null, null);
        CardFiles.prepareArtwork(this, uri, (prepared, error) -> {
            if (error != null) {
                toast(uploadError(error), null, null);
                return;
            }
            ApiClient.upload(this, path + "/artwork", "artwork", prepared.uri, prepared.name, prepared.mime, token, result -> {
                if (result.unauthenticated()) {
                    sessionEnded();
                    return;
                }
                if (!result.ok()) {
                    toast(uploadFailure(result, "artwork"), null, null);
                    return;
                }
                JSONObject artwork = result.data().optJSONObject("document");
                if (artwork == null) return;
                replaceDocument(doc != null ? CardDoc.switchDesign(doc, artwork) : artwork, null);
                toast(prepared.pages > 1 ? getString(R.string.ic_upload_pdf_pages, String.valueOf(prepared.pages)) : getString(R.string.ic_upload_flat), null, null);
            });
        });
    }

    // ----- Gallery --------------------------------------------------------------------------------------

    private void showFull(JSONObject item) {
        ZoomImageView image = new ZoomImageView(this);
        image.setBackgroundColor(0xFF111111);
        image.setContentDescription(item.optString("name"));
        assets.into(image, item.optString("preview"), 2000);
        AlertDialog dialog = new AlertDialog.Builder(this, android.R.style.Theme_Black_NoTitleBar_Fullscreen)
            .setView(image)
            .setPositiveButton(R.string.ic_gallery_use, (d, w) -> applyDesign(item.optString("id")))
            .setNegativeButton(R.string.ic_gallery_close, null)
            .create();
        dialog.show();
        if (!canEdit && dialog.getButton(AlertDialog.BUTTON_POSITIVE) != null) dialog.getButton(AlertDialog.BUTTON_POSITIVE).setVisibility(View.GONE);
    }

    private final class DesignsAdapter extends RecyclerView.Adapter<RecyclerView.ViewHolder> {
        private final int columns;
        private final List<JSONObject> shown = new ArrayList<>();

        DesignsAdapter(int columns) {
            this.columns = columns;
        }

        @SuppressWarnings("NotifyDataSetChanged")
        void refresh() {
            shown.clear();
            for (JSONObject item : templateList) {
                if ("all".equals(filter) || filter.equals(item.optString("category"))) shown.add(item);
            }
            notifyDataSetChanged();
        }

        @Override
        public int getItemViewType(int position) {
            return position == 0 ? 0 : 1;
        }

        @Override
        public int getItemCount() {
            return library == null ? 0 : shown.size() + 1;
        }

        @NonNull
        @Override
        public RecyclerView.ViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            int layout = viewType == 0 ? R.layout.item_card_header : R.layout.item_card_design;
            return new RecyclerView.ViewHolder(LayoutInflater.from(parent.getContext()).inflate(layout, parent, false)) { };
        }

        @Override
        public void onBindViewHolder(@NonNull RecyclerView.ViewHolder holder, int position) {
            View view = holder.itemView;
            if (position == 0) {
                bindHeader(view);
                return;
            }
            JSONObject item = shown.get(position - 1);
            ImageView image = view.findViewById(R.id.design_image);
            RecyclerView list = findViewById(R.id.card_designs);
            int width = (list.getWidth() - list.getPaddingStart() - list.getPaddingEnd()) / columns - Images.dp(CardActivity.this, 24);
            if (width <= 0) width = Images.dp(CardActivity.this, 150);
            ViewGroup.LayoutParams params = image.getLayoutParams();
            params.height = (int) Math.round(width * item.optDouble("height", 1600) / Math.max(1, item.optDouble("width", 1131)));
            image.setLayoutParams(params);
            image.setBackgroundColor(CardPainter.color(item.optString("color"), 0xFFF4F1EA));
            assets.into(image, item.optString("thumb"), 480);
            ((TextView) view.findViewById(R.id.design_name)).setText(item.optString("name"));
            view.findViewById(R.id.design_badge).setVisibility(item.optBoolean("preferred") ? View.VISIBLE : View.GONE);
            boolean current = doc != null && item.optString("id").equals(doc.optString("template"));
            view.setSelected(current);
            view.setContentDescription(item.optString("name") + (current ? " ✓" : ""));
            view.setOnClickListener(v -> {
                if (canEdit) applyDesign(item.optString("id"));
                else showFull(item);
            });
            view.findViewById(R.id.design_view).setOnClickListener(v -> showFull(item));
        }

        private void bindHeader(View view) {
            view.findViewById(R.id.gallery_legacy).setVisibility(state != null && state.optBoolean("legacy") ? View.VISIBLE : View.GONE);
            View upload = view.findViewById(R.id.gallery_upload);
            upload.setVisibility(canEdit ? View.VISIBLE : View.GONE);
            upload.setOnClickListener(v -> askUpload());
            LinearLayout filters = view.findViewById(R.id.gallery_filters);
            filters.removeAllViews();
            String[] keys = {"all", "wedding", "send_off", "other"};
            int[] labels = {R.string.ic_gallery_filters_all, R.string.ic_gallery_filters_wedding, R.string.ic_gallery_filters_send_off, R.string.ic_gallery_filters_other};
            for (int i = 0; i < keys.length; i++) {
                String key = keys[i];
                filters.addView(choice(getString(labels[i]), key.equals(filter), () -> {
                    filter = key;
                    refresh();
                }));
            }
            ((TextView) view.findViewById(R.id.gallery_count)).setText(getString(R.string.ic_gallery_count, String.valueOf(shown.size())));
        }
    }
}
