package com.pangaevents.app.card;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.HashSet;
import java.util.Iterator;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;

/**
 * Workflow 04 design document operations: the Java mirror of resources/js/card/document.js
 * and CardDocument.php. A document is the JSON object the backend stores
 * ({schema, template, w, h, lang, bg, els, parked}); the server validates it again.
 */
public final class CardDoc {
    public static final int MAX_ELEMENTS = 60;
    public static final int MAX_TEXT = 500;
    private static final int MAX_PARKED = 20;
    private static final String[] GUEST_ROLES = {"guest_name", "pass", "entries", "code"};
    private static final String[] UNMAPPED = {"label", "custom"};

    private CardDoc() {}

    public static JSONObject copy(JSONObject value) {
        try {
            return new JSONObject(value.toString());
        } catch (JSONException e) {
            throw new IllegalStateException(e);
        }
    }

    public static boolean same(JSONObject a, JSONObject b) {
        return a != null && b != null && a.toString().equals(b.toString());
    }

    public static JSONArray els(JSONObject doc) {
        JSONArray els = doc.optJSONArray("els");
        return els == null ? new JSONArray() : els;
    }

    public static List<JSONObject> list(JSONObject doc) {
        JSONArray els = els(doc);
        List<JSONObject> out = new ArrayList<>();
        for (int i = 0; i < els.length(); i++) {
            JSONObject el = els.optJSONObject(i);
            if (el != null) out.add(el);
        }
        return out;
    }

    public static JSONObject find(JSONObject doc, String id) {
        if (id == null) return null;
        for (JSONObject el : list(doc)) {
            if (id.equals(el.optString("id"))) return el;
        }
        return null;
    }

    public static void setEls(JSONObject doc, List<JSONObject> els) {
        put(doc, "els", new JSONArray(els));
    }

    public static boolean isGuest(JSONObject el) {
        if (!"text".equals(el.optString("type"))) return false;
        String role = el.optString("role");
        for (String guest : GUEST_ROLES) {
            if (guest.equals(role)) return true;
        }
        return false;
    }

    public static boolean isQr(JSONObject el) {
        return "qr".equals(el.optString("type"));
    }

    /** Parts every guest's card needs: the QR code can never be removed. */
    public static boolean canRemove(JSONObject el) {
        return !isQr(el);
    }

    /** Smallest QR side in card pixels (same rule as CardDocument::qrMin). */
    public static double qrMin(double w, double h) {
        double shortest = Math.min(w, h);
        return Math.min(Math.round(shortest * 0.9), Math.max(130, Math.round(shortest * 0.1)));
    }

    /** Square, readable, upright and fully on the card. */
    public static void clampQr(JSONObject el, double w, double h) {
        double side = Math.min(Math.min(w, h), Math.max(qrMin(w, h), Math.min(Math.min(el.optDouble("w"), el.optDouble("h")), Math.min(w, h))));
        put(el, "w", side);
        put(el, "h", side);
        put(el, "rot", 0);
        put(el, "x", Geometry.clamp(el.optDouble("x"), 0, w - side));
        put(el, "y", Geometry.clamp(el.optDouble("y"), 0, h - side));
    }

    /** Keeps at least a grabbable part of every other element on the card. */
    public static void keepReachable(JSONObject el, double w, double h) {
        double ew = el.optDouble("w");
        double eh = el.optDouble("h");
        double mx = Math.min(ew / 2, w * 0.06);
        double my = Math.min(eh / 2, h * 0.06);
        put(el, "x", Math.max(mx - ew, Math.min(w - mx, el.optDouble("x"))));
        put(el, "y", Math.max(my - eh, Math.min(h - my, el.optDouble("y"))));
    }

    /** Sample guest values shown while designing (the real ones are added per guest). */
    public static Map<String, String> guestValues(String lang) {
        Map<String, String> values = new LinkedHashMap<>();
        values.put("{guest}", "en".equals(lang) ? "Guest Name" : "Jina la Mgeni");
        values.put("{pass}", "Single");
        values.put("{entries}", "1");
        values.put("{code}", "DEMO");
        return values;
    }

    public static String fillGuest(String text, Map<String, String> values) {
        String out = text;
        for (Map.Entry<String, String> entry : values.entrySet()) {
            out = out.replace(entry.getKey(), entry.getValue());
        }
        return out;
    }

    /**
     * Moves a design onto another template: the new layout and size, with edited wording and
     * uploaded photos carried over by role. What has no place is parked, never dropped.
     */
    public static JSONObject switchDesign(JSONObject doc, JSONObject template) {
        JSONObject next = copy(template);
        List<Object> parked = new ArrayList<>();
        JSONArray before = doc.optJSONArray("parked");
        for (int i = 0; before != null && i < before.length(); i++) parked.add(before.opt(i));
        Map<String, List<String>> edited = new LinkedHashMap<>();
        List<JSONObject> photos = new ArrayList<>();
        for (JSONObject el : list(doc)) {
            String type = el.optString("type");
            if ("text".equals(type)) {
                if (isGuest(el)) continue;
                String role = el.optString("role");
                boolean unmapped = UNMAPPED[0].equals(role) || UNMAPPED[1].equals(role);
                if (unmapped) {
                    if ("custom".equals(role) || el.optBoolean("edited")) parked.add(item(role, el.optString("text")));
                } else if (el.optBoolean("edited")) {
                    List<String> texts = edited.get(role);
                    if (texts == null) {
                        texts = new ArrayList<>();
                        edited.put(role, texts);
                    }
                    texts.add(el.optString("text"));
                }
            } else if ("photo".equals(type)) {
                JSONObject src = el.optJSONObject("src");
                if (src != null && "up".equals(src.optString("t"))) photos.add(src);
            }
        }
        for (JSONObject el : list(next)) {
            String type = el.optString("type");
            List<String> texts = edited.get(el.optString("role"));
            if ("text".equals(type) && texts != null && !texts.isEmpty()) {
                put(el, "text", texts.remove(0));
                put(el, "edited", true);
                put(el, "sample", false);
            } else if ("photo".equals(type) && !photos.isEmpty()) {
                put(el, "src", copy(photos.remove(0)));
                put(el, "zoom", 1);
                put(el, "fx", 0.5);
                put(el, "fy", 0.5);
            }
        }
        for (Map.Entry<String, List<String>> entry : edited.entrySet()) {
            for (String text : entry.getValue()) parked.add(item(entry.getKey(), text));
        }
        for (JSONObject src : photos) {
            JSONObject photo = new JSONObject();
            put(photo, "role", "photo");
            put(photo, "src", copy(src));
            parked.add(photo);
        }
        JSONArray kept = new JSONArray();
        for (int i = Math.max(0, parked.size() - MAX_PARKED); i < parked.size(); i++) kept.put(parked.get(i));
        put(next, "parked", kept);
        return next;
    }

    private static JSONObject item(String role, String text) {
        JSONObject item = new JSONObject();
        put(item, "role", role);
        put(item, "text", text);
        return item;
    }

    public static String uniqueId(JSONObject doc, String prefix) {
        Set<String> ids = new HashSet<>();
        for (JSONObject el : list(doc)) ids.add(el.optString("id"));
        int n = 1;
        while (ids.contains(prefix + "_" + n)) n++;
        return prefix + "_" + n;
    }

    public static JSONObject newText(JSONObject doc, String text) {
        double w0 = doc.optDouble("w");
        double h0 = doc.optDouble("h");
        double size = Math.round(Math.min(w0, h0) * 0.05);
        double w = Math.round(w0 * 0.6);
        double h = Math.round(size * 1.6);
        JSONObject el = new JSONObject();
        put(el, "id", uniqueId(doc, "text"));
        put(el, "type", "text");
        put(el, "x", (w0 - w) / 2);
        put(el, "y", (h0 - h) / 2);
        put(el, "w", w);
        put(el, "h", h);
        put(el, "rot", 0);
        put(el, "role", "custom");
        put(el, "text", text);
        put(el, "font", "playfair");
        put(el, "weight", "regular");
        put(el, "size", size);
        put(el, "color", "#222222");
        put(el, "align", "center");
        put(el, "lh", 1.2);
        put(el, "ls", 0);
        put(el, "upper", false);
        put(el, "min", Math.max(6, Math.round(size * 0.6)));
        put(el, "sample", false);
        put(el, "edited", true);
        put(el, "bg", JSONObject.NULL);
        put(el, "bgA", 0);
        return el;
    }

    public static JSONObject newPhoto(JSONObject doc, String uploadId, double iw, double ih) {
        double side = Math.min(doc.optDouble("w"), doc.optDouble("h")) * 0.4;
        double k = side / Math.max(iw, ih);
        double w = Math.round(iw * k);
        double h = Math.round(ih * k);
        JSONObject el = new JSONObject();
        JSONObject src = new JSONObject();
        put(src, "t", "up");
        put(src, "id", uploadId);
        put(el, "id", uniqueId(doc, "photo_new"));
        put(el, "type", "photo");
        put(el, "x", (doc.optDouble("w") - w) / 2);
        put(el, "y", (doc.optDouble("h") - h) / 2);
        put(el, "w", w);
        put(el, "h", h);
        put(el, "rot", 0);
        put(el, "src", src);
        put(el, "zoom", 1);
        put(el, "fx", 0.5);
        put(el, "fy", 0.5);
        put(el, "shape", "rect");
        put(el, "radius", 0);
        put(el, "fade", new JSONArray().put(0).put(0).put(0).put(0));
        put(el, "gray", false);
        return el;
    }

    public static JSONObject newShape(JSONObject doc, String shape, String color) {
        double side = Math.round(Math.min(doc.optDouble("w"), doc.optDouble("h")) * 0.12);
        JSONObject el = new JSONObject();
        put(el, "id", uniqueId(doc, "shape"));
        put(el, "type", "shape");
        put(el, "x", (doc.optDouble("w") - side) / 2);
        put(el, "y", (doc.optDouble("h") - side) / 2);
        put(el, "w", side);
        put(el, "h", side);
        put(el, "rot", 0);
        put(el, "shape", shape);
        put(el, "fill", color);
        put(el, "stroke", JSONObject.NULL);
        put(el, "strokeW", 0);
        put(el, "radius", 0);
        return el;
    }

    /** A copy beside the original. Guest parts and the QR code exist once per card. */
    public static JSONObject duplicate(JSONObject doc, String id) {
        JSONObject el = find(doc, id);
        if (el == null || isQr(el) || isGuest(el) || els(doc).length() >= MAX_ELEMENTS) return null;
        double gap = Math.round(Math.min(doc.optDouble("w"), doc.optDouble("h")) * 0.03);
        JSONObject copy = copy(el);
        put(copy, "id", uniqueId(doc, el.optString("type")));
        put(copy, "x", el.optDouble("x") + gap);
        put(copy, "y", el.optDouble("y") + gap);
        if ("text".equals(copy.optString("type"))) {
            put(copy, "role", "custom");
            put(copy, "edited", true);
            put(copy, "sample", false);
        }
        return copy;
    }

    /** Drawing order: guest parts are drawn after everything else and the QR code last. */
    public static List<JSONObject> drawOrder(JSONObject doc) {
        List<JSONObject> base = new ArrayList<>();
        List<JSONObject> guests = new ArrayList<>();
        List<JSONObject> qr = new ArrayList<>();
        for (JSONObject el : list(doc)) {
            if (isQr(el)) qr.add(el);
            else if (isGuest(el)) guests.add(el);
            else base.add(el);
        }
        base.addAll(guests);
        base.addAll(qr);
        return base;
    }

    /** Moves an element one visible step up (+1) or down (-1) among the parts it can pass. */
    public static void reorder(JSONObject doc, String id, int step) {
        List<JSONObject> els = list(doc);
        int from = -1;
        for (int i = 0; i < els.size(); i++) {
            if (id.equals(els.get(i).optString("id"))) from = i;
        }
        if (from < 0 || isQr(els.get(from)) || isGuest(els.get(from))) return;
        int to = from + step;
        while (to >= 0 && to < els.size() && (isQr(els.get(to)) || isGuest(els.get(to)))) to += step;
        if (to < 0 || to >= els.size()) return;
        JSONObject el = els.remove(from);
        els.add(to, el);
        setEls(doc, els);
    }

    public static List<JSONObject> sampleTexts(JSONObject doc) {
        List<JSONObject> out = new ArrayList<>();
        for (JSONObject el : list(doc)) {
            if ("text".equals(el.optString("type")) && el.optBoolean("sample") && !el.optBoolean("edited")) out.add(el);
        }
        return out;
    }

    /** Copies every key of values onto el. */
    public static void merge(JSONObject el, JSONObject values) {
        Iterator<String> keys = values.keys();
        while (keys.hasNext()) {
            String key = keys.next();
            put(el, key, values.opt(key));
        }
    }

    public static void put(JSONObject object, String key, Object value) {
        try {
            object.put(key, value instanceof Double ? tidy((Double) value) : value);
        } catch (JSONException e) {
            throw new IllegalArgumentException(e);
        }
    }

    public static void put(JSONObject object, String key, double value) {
        put(object, key, (Object) value);
    }

    /** Card coordinates keep a tenth of a pixel; whole numbers are stored as integers. */
    private static Object tidy(double value) {
        if (Double.isNaN(value) || Double.isInfinite(value)) return 0;
        double rounded = Math.round(value * 1000) / 1000.0;
        return rounded == Math.rint(rounded) && Math.abs(rounded) < 1e9 ? (Object) (long) rounded : (Object) rounded;
    }

    /** Undo/redo of whole documents; quick repeats of one action (typing, sliding) are one step. */
    public static final class History {
        private final int limit;
        private final List<String> stack = new ArrayList<>();
        private int at;
        private String key;

        public History(JSONObject doc) {
            this(doc, 60);
        }

        public History(JSONObject doc, int limit) {
            this.limit = limit;
            reset(doc);
        }

        public void reset(JSONObject doc) {
            stack.clear();
            stack.add(doc.toString());
            at = 0;
            key = null;
        }

        public boolean push(JSONObject doc, String mergeKey) {
            String value = doc.toString();
            if (value.equals(stack.get(at))) return false;
            if (mergeKey != null && mergeKey.equals(key) && at > 0 && at == stack.size() - 1) {
                stack.set(at, value);
                return true;
            }
            while (stack.size() > at + 1) stack.remove(stack.size() - 1);
            stack.add(value);
            while (stack.size() > limit) stack.remove(0);
            at = stack.size() - 1;
            key = mergeKey;
            return true;
        }

        /** Ends a run of merged changes, so the next one is its own step. */
        public void settle() {
            key = null;
        }

        public boolean canUndo() {
            return at > 0;
        }

        public boolean canRedo() {
            return at < stack.size() - 1;
        }

        public JSONObject undo() {
            if (!canUndo()) return null;
            key = null;
            at--;
            return parse(stack.get(at));
        }

        public JSONObject redo() {
            if (!canRedo()) return null;
            key = null;
            at++;
            return parse(stack.get(at));
        }

        private static JSONObject parse(String value) {
            try {
                return new JSONObject(value);
            } catch (JSONException e) {
                throw new IllegalStateException(e);
            }
        }
    }
}
