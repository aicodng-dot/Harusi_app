package com.pangaevents.app.card;

import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.DashPathEffect;
import android.graphics.Paint;
import android.graphics.Rect;
import android.graphics.RectF;
import android.os.Bundle;
import android.util.AttributeSet;
import android.view.MotionEvent;
import android.view.View;
import android.view.accessibility.AccessibilityEvent;
import android.view.accessibility.AccessibilityNodeInfo;
import android.view.accessibility.AccessibilityNodeProvider;

import org.json.JSONObject;

import java.util.ArrayList;
import java.util.Collections;
import java.util.HashSet;
import java.util.List;
import java.util.Map;
import java.util.Set;

/**
 * The card being edited: drawn with CardPainter at the size that fits the screen, with the
 * selection frame, handles and alignment guides on top. Touch works like the website editor:
 * tap to select, drag the selected part, corner handles resize, the round handle rotates,
 * two fingers resize and turn the selected part (or zoom the card), and in Crop the photo
 * moves inside its frame.
 */
public class CardEditorView extends View {
    /** What the screen around the card provides. */
    public interface Host {
        JSONObject doc();

        String selected();

        String sheet();

        boolean editable();

        boolean preview();

        /** Live change of one element (clamped); not yet an undo step. */
        void patch(String id, JSONObject values);

        /** A drag, resize, rotation or pinch ended: make it one undoable change. */
        void gestureEnded(String type);

        /** A tap: element id, "bg" for the background, or null to clear the selection. */
        void tapped(String id, boolean onText);

        /** Spoken name of a part, such as "Names: Amina & Juma". */
        String describe(JSONObject el);
    }

    private static final String[] HANDLE_KEYS = {"nw", "ne", "sw", "se", "e", "w", "n", "s"};
    private static final int[][] HANDLE_DIRS = {{-1, -1}, {1, -1}, {-1, 1}, {1, 1}, {1, 0}, {-1, 0}, {0, -1}, {0, 1}};

    private Host host;
    private CardPainter painter;
    private CardAssets assets;
    private Set<String> overflow = new HashSet<>();
    private final Paint shadow = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint frame = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint handleFill = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint handleLine = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint guide = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final float density;

    // View zoom (two fingers on the card with nothing selected), as on the website.
    private float zoom = 1;
    private float panX;
    private float panY;
    private float scale = 1;
    private float left;
    private float top;
    private float base = 1;

    private Gesture gesture;
    private double guideX = Double.NaN;
    private double guideY = Double.NaN;

    private static final class Gesture {
        String type;
        String handle;
        JSONObject el;
        JSONObject target;
        boolean moved;
        float fromX;
        float fromY;
        double cardX;
        double cardY;
        float viewZoom;
        float viewX;
        float viewY;
        float distance;
        double angle;
        float midX;
        float midY;
        int firstId;
        int secondId = -1;
    }

    public CardEditorView(Context context) {
        this(context, null);
    }

    public CardEditorView(Context context, AttributeSet attrs) {
        super(context, attrs);
        density = getResources().getDisplayMetrics().density;
        shadow.setColor(0x33000000);
        shadow.setShadowLayer(10 * density, 0, 3 * density, 0x33000000);
        frame.setStyle(Paint.Style.STROKE);
        frame.setStrokeWidth(2 * density);
        frame.setColor(0xFF1E7A57);
        handleFill.setColor(Color.WHITE);
        handleLine.setStyle(Paint.Style.STROKE);
        handleLine.setStrokeWidth(2 * density);
        handleLine.setColor(0xFF1E7A57);
        guide.setStyle(Paint.Style.STROKE);
        guide.setStrokeWidth(1.5f * density);
        guide.setColor(0xFFD6336C);
        guide.setPathEffect(new DashPathEffect(new float[] {6 * density, 4 * density}, 0));
        setFocusable(true);
    }

    public void bind(Host host, CardPainter painter, CardAssets assets) {
        this.host = host;
        this.painter = painter;
        this.assets = assets;
    }

    // ----- Accessibility: every part of the card is its own item (TalkBack, switch access, UI tests) -----

    private final AccessibilityNodeProvider parts = new AccessibilityNodeProvider() {
        @Override
        public AccessibilityNodeInfo createAccessibilityNodeInfo(int virtualId) {
            JSONObject doc = host == null ? null : host.doc();
            if (virtualId == View.NO_ID) {
                AccessibilityNodeInfo info = AccessibilityNodeInfo.obtain(CardEditorView.this);
                onInitializeAccessibilityNodeInfo(info);
                List<JSONObject> order = doc == null ? new ArrayList<>() : CardDoc.drawOrder(doc);
                for (int i = 0; i < order.size(); i++) info.addChild(CardEditorView.this, i);
                return info;
            }
            List<JSONObject> order = doc == null ? new ArrayList<>() : CardDoc.drawOrder(doc);
            if (virtualId < 0 || virtualId >= order.size()) return null;
            JSONObject el = order.get(virtualId);
            AccessibilityNodeInfo info = AccessibilityNodeInfo.obtain(CardEditorView.this, virtualId);
            info.setParent(CardEditorView.this);
            info.setPackageName(getContext().getPackageName());
            info.setClassName("android.widget.Button");
            info.setContentDescription(host.describe(el));
            info.setViewIdResourceName(getContext().getPackageName() + ":id/card_part_" + el.optString("id"));
            Rect bounds = partBounds(el);
            Rect visible = new Rect(0, 0, getWidth(), getHeight());
            boolean shown = !host.preview() && visible.intersect(bounds);
            info.setBoundsInParent(shown ? visible : new Rect());
            int[] at = new int[2];
            getLocationOnScreen(at);
            Rect screen = new Rect(shown ? visible : new Rect());
            screen.offset(at[0], at[1]);
            info.setBoundsInScreen(screen);
            info.setVisibleToUser(shown);
            info.setEnabled(true);
            info.setSelected(el.optString("id").equals(host.selected()));
            if (host.editable()) {
                info.setClickable(true);
                info.addAction(AccessibilityNodeInfo.AccessibilityAction.ACTION_CLICK);
            }
            return info;
        }

        @Override
        public boolean performAction(int virtualId, int action, Bundle arguments) {
            JSONObject doc = host == null ? null : host.doc();
            if (doc == null) return false;
            if (virtualId == View.NO_ID) return performAccessibilityAction(action, arguments);
            List<JSONObject> order = CardDoc.drawOrder(doc);
            if (virtualId < 0 || virtualId >= order.size() || action != AccessibilityNodeInfo.ACTION_CLICK || !host.editable()) return false;
            JSONObject el = order.get(virtualId);
            host.tapped(el.optString("id"), "text".equals(el.optString("type")) && !CardDoc.isGuest(el));
            sendAccessibilityEvent(AccessibilityEvent.TYPE_VIEW_CLICKED);
            return true;
        }
    };

    @Override
    public AccessibilityNodeProvider getAccessibilityNodeProvider() {
        return parts;
    }

    /** On-screen box around a part (its rotation included). */
    private Rect partBounds(JSONObject el) {
        double x = el.optDouble("x"), y = el.optDouble("y"), w = el.optDouble("w"), h = el.optDouble("h"), rot = el.optDouble("rot", 0);
        double minX = Double.MAX_VALUE, minY = Double.MAX_VALUE, maxX = -Double.MAX_VALUE, maxY = -Double.MAX_VALUE;
        for (int[] c : new int[][] {{-1, -1}, {1, -1}, {-1, 1}, {1, 1}}) {
            double[] p = Geometry.rotate(c[0] * w / 2, c[1] * h / 2, rot);
            double px = left + (x + w / 2 + p[0]) * scale;
            double py = top + (y + h / 2 + p[1]) * scale;
            minX = Math.min(minX, px);
            minY = Math.min(minY, py);
            maxX = Math.max(maxX, px);
            maxY = Math.max(maxY, py);
        }
        return new Rect((int) Math.floor(minX), (int) Math.floor(minY), (int) Math.ceil(maxX), (int) Math.ceil(maxY));
    }

    public Set<String> overflow() {
        return overflow;
    }

    public void resetZoom() {
        zoom = 1;
        panX = 0;
        panY = 0;
        invalidate();
    }

    /** Brings a small text closer while it is being typed (as the website does on phones). */
    public void focusOn(JSONObject el) {
        JSONObject doc = host == null ? null : host.doc();
        if (doc == null || el == null) return;
        measure(doc);
        float z = (float) Math.max(1, Math.min(5, Math.min(15 * density / (el.optDouble("size") * base), (getWidth() - 56 * density) / (el.optDouble("w") * base))));
        zoom = z;
        panX = (float) (-(el.optDouble("x") + el.optDouble("w") / 2 - doc.optDouble("w") / 2) * base * z);
        panY = (float) (-(el.optDouble("y") + el.optDouble("h") / 2 - doc.optDouble("h") / 2) * base * z);
        invalidate();
    }

    public float zoom() {
        return zoom;
    }

    private void measure(JSONObject doc) {
        float pad = 14 * density;
        float dw = (float) doc.optDouble("w");
        float dh = (float) doc.optDouble("h");
        base = Math.max(0.02f, Math.min((getWidth() - pad * 2) / dw, (getHeight() - pad * 2) / dh));
        if (zoom <= 1) {
            zoom = 1;
            panX = 0;
            panY = 0;
        }
        scale = base * zoom;
        float w = dw * scale;
        float h = dh * scale;
        float limitX = Math.max(0, (w - getWidth()) / 2 + pad);
        float limitY = Math.max(0, (h - getHeight()) / 2 + pad);
        panX = Math.max(-limitX, Math.min(limitX, panX));
        panY = Math.max(-limitY, Math.min(limitY, panY));
        left = (getWidth() - w) / 2 + panX;
        top = (getHeight() - h) / 2 + panY;
    }

    @Override
    protected void onDraw(Canvas canvas) {
        super.onDraw(canvas);
        JSONObject doc = host == null ? null : host.doc();
        if (doc == null || getWidth() == 0) return;
        measure(doc);
        float w = (float) doc.optDouble("w") * scale;
        float h = (float) doc.optDouble("h") * scale;
        canvas.drawRect(left, top, left + w, top + h, shadow);
        canvas.save();
        canvas.translate(left, top);
        canvas.clipRect(0, 0, w, h);
        Map<String, String> values = CardDoc.guestValues(doc.optString("lang"));
        overflow = painter.paint(canvas, doc, scale, values);
        canvas.restore();
        if (host.preview()) return;
        drawSelection(canvas);
        if (!Double.isNaN(guideX)) canvas.drawLine(left + (float) guideX * scale, top, left + (float) guideX * scale, top + h, guide);
        if (!Double.isNaN(guideY)) canvas.drawLine(left, top + (float) guideY * scale, left + w, top + (float) guideY * scale, guide);
    }

    private JSONObject selectedElement() {
        return host == null || host.doc() == null ? null : CardDoc.find(host.doc(), host.selected());
    }

    private List<String> handlesFor(JSONObject el) {
        List<String> out = new ArrayList<>();
        if ("crop".equals(host.sheet())) return out;
        float w = (float) el.optDouble("w") * scale;
        float h = (float) el.optDouble("h") * scale;
        String type = el.optString("type");
        if (Math.min(w, h) < 34 * density) {
            out.add("se");
        } else {
            Collections.addAll(out, "nw", "ne", "sw", "se");
        }
        if (!"qr".equals(type)) {
            if (h >= 22 * density || "text".equals(type)) Collections.addAll(out, "e", "w");
            if (!"text".equals(type) && w >= 70 * density && h >= 70 * density) Collections.addAll(out, "n", "s");
            out.add("rotate");
        }
        return out;
    }

    /** Screen position of a handle of the selected element. */
    private float[] handlePoint(JSONObject el, String key) {
        double x = el.optDouble("x");
        double y = el.optDouble("y");
        double w = el.optDouble("w");
        double h = el.optDouble("h");
        double rot = el.optDouble("rot", 0);
        double lx;
        double ly;
        if ("rotate".equals(key)) {
            boolean below = top + (y + h) * scale + 48 * density < getHeight();
            lx = 0;
            ly = below ? h / 2 + 30 * density / scale : -h / 2 - 30 * density / scale;
        } else {
            int[] dir = dir(key);
            lx = dir[0] * (w / 2 + 2 / scale);
            ly = dir[1] * (h / 2 + 2 / scale);
        }
        double[] p = Geometry.rotate(lx, ly, rot);
        return new float[] {left + (float) ((x + w / 2 + p[0]) * scale), top + (float) ((y + h / 2 + p[1]) * scale)};
    }

    private static int[] dir(String key) {
        for (int i = 0; i < HANDLE_KEYS.length; i++) {
            if (HANDLE_KEYS[i].equals(key)) return HANDLE_DIRS[i];
        }
        return new int[] {0, 0};
    }

    private void drawSelection(Canvas canvas) {
        JSONObject el = selectedElement();
        if (el == null) return;
        float x = (float) el.optDouble("x") * scale + left;
        float y = (float) el.optDouble("y") * scale + top;
        float w = (float) el.optDouble("w") * scale;
        float h = (float) el.optDouble("h") * scale;
        canvas.save();
        canvas.rotate((float) el.optDouble("rot", 0), x + w / 2, y + h / 2);
        frame.setColor(overflow.contains(el.optString("id")) ? 0xFFC2410C : 0xFF1E7A57);
        frame.setPathEffect("crop".equals(host.sheet()) ? new DashPathEffect(new float[] {5 * density, 4 * density}, 0) : null);
        canvas.drawRect(new RectF(x - 2, y - 2, x + w + 2, y + h + 2), frame);
        canvas.restore();
        float r = 7 * density;
        for (String key : handlesFor(el)) {
            float[] p = handlePoint(el, key);
            if ("rotate".equals(key)) {
                canvas.drawCircle(p[0], p[1], r + 2 * density, handleFill);
                canvas.drawCircle(p[0], p[1], r + 2 * density, handleLine);
                canvas.drawArc(new RectF(p[0] - r * 0.55f, p[1] - r * 0.55f, p[0] + r * 0.55f, p[1] + r * 0.55f), -60, 270, false, handleLine);
            } else {
                canvas.drawCircle(p[0], p[1], r, handleFill);
                canvas.drawCircle(p[0], p[1], r, handleLine);
            }
        }
    }

    private double[] toCard(float sx, float sy) {
        return new double[] {(sx - left) / scale, (sy - top) / scale};
    }

    /** The element under a card point: small texts on top of photos first, near misses still count. */
    private JSONObject hit(double x, double y) {
        List<JSONObject> order = CardDoc.drawOrder(host.doc());
        Collections.reverse(order);
        double pad = 8 * density / scale;
        JSONObject firstExact = null;
        for (JSONObject el : order) {
            if (contains(el, x, y, 0)) {
                if (!"photo".equals(el.optString("type"))) return el;
                if (firstExact == null) firstExact = el;
            }
        }
        for (JSONObject el : order) {
            if (!"photo".equals(el.optString("type")) && contains(el, x, y, pad)) return el;
        }
        return firstExact;
    }

    private static boolean contains(JSONObject el, double x, double y, double pad) {
        return Geometry.contains(el.optDouble("x"), el.optDouble("y"), el.optDouble("w"), el.optDouble("h"), el.optDouble("rot", 0), x, y, pad);
    }

    @Override
    public boolean onTouchEvent(MotionEvent event) {
        JSONObject doc = host == null ? null : host.doc();
        if (doc == null || host.preview()) return false;
        int action = event.getActionMasked();
        switch (action) {
            case MotionEvent.ACTION_DOWN:
                getParent().requestDisallowInterceptTouchEvent(true);
                start(event);
                return true;
            case MotionEvent.ACTION_POINTER_DOWN:
                if (gesture != null && event.getPointerCount() == 2) startPinch(event);
                return true;
            case MotionEvent.ACTION_MOVE:
                move(event);
                return true;
            case MotionEvent.ACTION_POINTER_UP:
                if (gesture != null && "pinch".equals(gesture.type)) {
                    finishMoved("pinch");
                    gesture = new Gesture();
                    gesture.type = "done";
                    gesture.moved = true;
                }
                return true;
            case MotionEvent.ACTION_UP:
                end(false);
                return true;
            case MotionEvent.ACTION_CANCEL:
                end(true);
                return true;
            default:
                return super.onTouchEvent(event);
        }
    }

    private void start(MotionEvent event) {
        float sx = event.getX();
        float sy = event.getY();
        double[] p = toCard(sx, sy);
        JSONObject el = selectedElement();
        String handle = null;
        if (el != null && host.editable()) {
            float best = 24 * density;
            for (String key : handlesFor(el)) {
                float[] hp = handlePoint(el, key);
                float d = (float) Math.hypot(hp[0] - sx, hp[1] - sy);
                if (d <= best) {
                    best = d;
                    handle = key;
                }
            }
        }
        JSONObject target = host.editable() ? hit(p[0], p[1]) : null;
        boolean onSelected = el != null && contains(el, p[0], p[1], 10 * density / scale);
        Gesture g = new Gesture();
        g.handle = handle;
        g.target = target;
        g.fromX = sx;
        g.fromY = sy;
        g.cardX = p[0];
        g.cardY = p[1];
        g.viewZoom = zoom;
        g.viewX = panX;
        g.viewY = panY;
        g.firstId = event.getPointerId(0);
        // Only the selected part moves, so a stray swipe never shifts the design.
        if (handle != null) {
            g.type = "rotate".equals(handle) ? "rotate" : "resize";
            g.el = CardDoc.copy(el);
        } else if ("crop".equals(host.sheet()) && onSelected) {
            g.type = "crop";
            g.el = CardDoc.copy(el);
        } else if (onSelected && host.editable()) {
            g.type = "move";
            g.el = CardDoc.copy(el);
        } else {
            g.type = "pan";
        }
        gesture = g;
    }

    private void startPinch(MotionEvent event) {
        JSONObject el = selectedElement();
        Gesture g = new Gesture();
        g.type = "pinch";
        g.moved = true;
        g.firstId = event.getPointerId(0);
        g.secondId = event.getPointerId(1);
        float ax = event.getX(0), ay = event.getY(0), bx = event.getX(1), by = event.getY(1);
        g.distance = Math.max(1, (float) Math.hypot(ax - bx, ay - by));
        g.angle = Math.atan2(by - ay, bx - ax);
        g.el = el != null && host.editable() ? CardDoc.copy(el) : null;
        g.viewZoom = zoom;
        g.viewX = panX;
        g.viewY = panY;
        g.midX = (ax + bx) / 2;
        g.midY = (ay + by) / 2;
        gesture = g;
    }

    private void move(MotionEvent event) {
        Gesture g = gesture;
        if (g == null || "done".equals(g.type)) return;
        if ("pinch".equals(g.type)) {
            pinch(event);
            return;
        }
        int index = event.findPointerIndex(g.firstId);
        if (index < 0) return;
        float px = event.getX(index) - g.fromX;
        float py = event.getY(index) - g.fromY;
        if (!g.moved && Math.hypot(px, py) < 6 * density) return;
        if (!g.moved && "move".equals(g.type) && g.el != null && !g.el.optString("id").equals(host.selected())) {
            host.tapped(g.el.optString("id"), false);
        }
        g.moved = true;
        double dx = px / scale;
        double dy = py / scale;
        JSONObject start = g.el;
        JSONObject doc = host.doc();
        JSONObject values = new JSONObject();
        switch (g.type) {
            case "pan":
                panX = g.viewX + px;
                panY = g.viewY + py;
                invalidate();
                return;
            case "move": {
                double[] s = Geometry.snap(start.optDouble("x") + dx, start.optDouble("y") + dy, start.optDouble("w"), start.optDouble("h"),
                    doc.optDouble("w"), doc.optDouble("h"), 6 * density / scale);
                guideX = s[2];
                guideY = s[3];
                CardDoc.put(values, "x", s[0]);
                CardDoc.put(values, "y", s[1]);
                break;
            }
            case "crop": {
                CardAssets.Picture picture = assets.picture(assets.url(doc, start.optJSONObject("src")));
                if (picture == null) return;
                double[] f = Geometry.panPhoto(start.optDouble("w"), start.optDouble("h"), start.optDouble("rot", 0), start.optDouble("zoom", 1),
                    start.optDouble("fx", 0.5), start.optDouble("fy", 0.5), picture.width, picture.height, dx, dy);
                CardDoc.put(values, "fx", f[0]);
                CardDoc.put(values, "fy", f[1]);
                break;
            }
            case "rotate": {
                double cx = start.optDouble("x") + start.optDouble("w") / 2;
                double cy = start.optDouble("y") + start.optDouble("h") / 2;
                double[] p = toCard(event.getX(index), event.getY(index));
                double turn = Math.toDegrees(Math.atan2(p[1] - cy, p[0] - cx) - Math.atan2(g.cardY - cy, g.cardX - cx));
                double rot = Geometry.normalizeAngle(start.optDouble("rot", 0) + turn);
                double right = Math.round(rot / 45) * 45;
                CardDoc.put(values, "rot", Math.abs(rot - right) < 4 ? Geometry.normalizeAngle(right) : Math.round(rot * 10) / 10.0);
                break;
            }
            case "resize": {
                int[] d = dir(g.handle);
                boolean corner = d[0] != 0 && d[1] != 0;
                boolean qr = "qr".equals(start.optString("type"));
                double min = qr ? CardDoc.qrMin(doc.optDouble("w"), doc.optDouble("h")) : 14;
                double[] next = Geometry.resizeBox(start.optDouble("x"), start.optDouble("y"), start.optDouble("w"), start.optDouble("h"), start.optDouble("rot", 0),
                    d[0], d[1], dx, dy, min, qr ? min : 8, corner && !"shape".equals(start.optString("type")));
                CardDoc.put(values, "x", next[0]);
                CardDoc.put(values, "y", next[1]);
                CardDoc.put(values, "w", next[2]);
                CardDoc.put(values, "h", next[3]);
                if ("text".equals(start.optString("type")) && corner) {
                    double k = next[2] / start.optDouble("w");
                    CardDoc.put(values, "size", Math.max(6, start.optDouble("size") * k));
                    CardDoc.put(values, "min", Math.max(6, start.optDouble("min") * k));
                }
                break;
            }
            default:
                return;
        }
        host.patch(start.optString("id"), values);
    }

    private void pinch(MotionEvent event) {
        Gesture g = gesture;
        int a = event.findPointerIndex(g.firstId);
        int b = event.findPointerIndex(g.secondId);
        if (a < 0 || b < 0) return;
        float ax = event.getX(a), ay = event.getY(a), bx = event.getX(b), by = event.getY(b);
        float k = (float) Math.hypot(ax - bx, ay - by) / g.distance;
        JSONObject el = g.el;
        if (el != null && "crop".equals(host.sheet())) {
            JSONObject values = new JSONObject();
            CardDoc.put(values, "zoom", Math.max(1, Math.min(8, el.optDouble("zoom", 1) * k)));
            host.patch(el.optString("id"), values);
        } else if (el != null) {
            double turn = Math.toDegrees(Math.atan2(by - ay, bx - ax) - g.angle);
            double w = Math.max(12, el.optDouble("w") * k);
            double h = Math.max(8, el.optDouble("h") * k);
            double rot = Math.abs(turn) > 6 && !"qr".equals(el.optString("type")) ? Geometry.normalizeAngle(Math.round(el.optDouble("rot", 0) + turn)) : el.optDouble("rot", 0);
            JSONObject values = new JSONObject();
            CardDoc.put(values, "w", w);
            CardDoc.put(values, "h", h);
            CardDoc.put(values, "x", el.optDouble("x") + (el.optDouble("w") - w) / 2);
            CardDoc.put(values, "y", el.optDouble("y") + (el.optDouble("h") - h) / 2);
            CardDoc.put(values, "rot", rot);
            if ("text".equals(el.optString("type"))) {
                CardDoc.put(values, "size", Math.max(6, el.optDouble("size") * k));
                CardDoc.put(values, "min", Math.max(6, el.optDouble("min") * k));
            }
            host.patch(el.optString("id"), values);
        } else {
            float mx = (ax + bx) / 2;
            float my = (ay + by) / 2;
            zoom = Math.max(1, Math.min(6, g.viewZoom * k));
            panX = g.viewX * k + mx - g.midX;
            panY = g.viewY * k + my - g.midY;
            invalidate();
        }
    }

    private void finishMoved(String type) {
        guideX = Double.NaN;
        guideY = Double.NaN;
        if (!"pan".equals(type) && !"done".equals(type)) host.gestureEnded(type);
        invalidate();
    }

    private void end(boolean cancelled) {
        Gesture g = gesture;
        gesture = null;
        guideX = Double.NaN;
        guideY = Double.NaN;
        if (g == null) return;
        if ("done".equals(g.type)) {
            invalidate();
            return;
        }
        if (cancelled && g.el != null) {
            host.patch(g.el.optString("id"), g.el);
            invalidate();
            return;
        }
        if (g.moved) {
            finishMoved(g.type);
            return;
        }
        if (!host.editable()) return;
        JSONObject target = g.target;
        // Handles can lie over a neighbour (the groom just under a selected bride): a still tap there selects that part.
        if (g.handle != null && (target == null || target.optString("id").equals(host.selected()))) return;
        if (target != null) {
            host.tapped(target.optString("id"), "text".equals(target.optString("type")) && !CardDoc.isGuest(target));
        } else {
            host.tapped(host.selected() != null ? null : "bg", false);
        }
        performClick();
    }

    @Override
    public boolean performClick() {
        return super.performClick();
    }
}
