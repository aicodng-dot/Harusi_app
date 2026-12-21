package com.pangaevents.app.card;

import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.ColorMatrix;
import android.graphics.ColorMatrixColorFilter;
import android.graphics.LinearGradient;
import android.graphics.Paint;
import android.graphics.Path;
import android.graphics.PorterDuff;
import android.graphics.PorterDuffXfermode;
import android.graphics.Rect;
import android.graphics.RectF;
import android.graphics.Shader;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.HashMap;
import java.util.HashSet;
import java.util.List;
import java.util.Map;
import java.util.Set;

/**
 * Draws a Workflow 04 design document on a Canvas with the rules of CardRenderer.php and
 * resources/js/card/painter.js, so what the customer edits in the app is what the website
 * shows and what guests receive.
 */
public final class CardPainter {
    private static final int FADE_STOPS = 8;
    private static final int PAPER = 0xFFF4F1EA;

    private final CardAssets assets;
    private final Paint text = new Paint(Paint.ANTI_ALIAS_FLAG | Paint.SUBPIXEL_TEXT_FLAG);
    private final Paint ruler = new Paint(Paint.ANTI_ALIAS_FLAG | Paint.SUBPIXEL_TEXT_FLAG);
    private final Paint fill = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint bitmapPaint = new Paint(Paint.ANTI_ALIAS_FLAG | Paint.FILTER_BITMAP_FLAG);
    private final Map<String, Double> widths = new HashMap<>();
    private final Map<String, Layer> layers = new HashMap<>();

    private static final class Layer {
        final String key;
        final Bitmap bitmap;

        Layer(String key, Bitmap bitmap) {
            this.key = key;
            this.bitmap = bitmap;
        }
    }

    public CardPainter(CardAssets assets) {
        this.assets = assets;
        ruler.setTextSize(100);
    }

    /** Forget measured widths (a font finished loading). */
    public void fontsChanged() {
        widths.clear();
    }

    private double advance(CardAssets.Face face, String value) {
        String key = face.file + "|" + value;
        Double width = widths.get(key);
        if (width == null) {
            ruler.setTypeface(face.typeface());
            width = (double) ruler.measureText(value) / 100.0;
            if (widths.size() > 8000) widths.clear();
            widths.put(key, width);
        }
        return width;
    }

    public static Geometry.TextBox box(JSONObject el) {
        Geometry.TextBox box = new Geometry.TextBox(el.optDouble("x"), el.optDouble("y"), el.optDouble("w"), el.optDouble("h"),
            el.optDouble("size", 24), el.optDouble("min", 12), el.optDouble("lh", 1.2));
        box.align = el.optString("align", "center");
        box.upper = el.optBoolean("upper");
        return box;
    }

    /** Line layout of a text element (null until its font is on the device). */
    public Geometry.TextLayout layout(JSONObject el, String value) {
        CardAssets.Face face = assets.face(el.optString("font"), el.optString("weight", "regular"));
        if (face == null || face.typeface() == null) return null;
        final double ls = el.optDouble("ls", 0);
        Geometry.Measure measure = (line, size) -> {
            if (line.isEmpty()) return 0;
            if (ls == 0) return advance(face, line) * size;
            double sum = 0;
            int count = 0;
            for (int i = 0; i < line.length(); ) {
                int cp = line.codePointAt(i);
                String ch = new String(Character.toChars(cp));
                sum += advance(face, ch);
                count++;
                i += Character.charCount(cp);
            }
            return sum * size + ls * size * (count - 1);
        };
        return Geometry.layoutText(box(el), face.asc, face.desc, measure, value);
    }

    /** Paints the whole card at scale (screen pixels per card pixel). Returns ids whose text overflows. */
    public Set<String> paint(Canvas canvas, JSONObject doc, float scale, Map<String, String> values) {
        Set<String> overflow = new HashSet<>();
        float w = (float) doc.optDouble("w");
        float h = (float) doc.optDouble("h");
        canvas.save();
        canvas.scale(scale, scale);
        fill.setShader(null);
        fill.setColor(PAPER);
        canvas.drawRect(0, 0, w, h, fill);
        JSONObject bg = doc.optJSONObject("bg");
        CardAssets.Picture background = bg == null ? null : assets.picture(assets.url(doc, bg.optJSONObject("src")));
        if (background != null) {
            double[] v = Geometry.coverView(background.width, background.height, w, h);
            drawPart(canvas, background, v[0], v[1], v[2], v[3], new RectF(0, 0, w, h));
        }
        String tint = bg == null || bg.isNull("tint") ? null : bg.optString("tint", null);
        double tintA = bg == null ? 0 : bg.optDouble("tintA", 0);
        if (tint != null && tintA > 0) {
            fill.setColor(color(tint, Color.TRANSPARENT));
            fill.setAlpha((int) Math.round(255 * Math.min(1, tintA)));
            canvas.drawRect(0, 0, w, h, fill);
            fill.setAlpha(255);
        }
        for (JSONObject el : CardDoc.drawOrder(doc)) {
            canvas.save();
            double rot = el.optDouble("rot", 0);
            float cx = (float) (el.optDouble("x") + el.optDouble("w") / 2);
            float cy = (float) (el.optDouble("y") + el.optDouble("h") / 2);
            if (rot != 0) canvas.rotate((float) rot, cx, cy);
            switch (el.optString("type")) {
                case "text":
                    String value = el.optString("text");
                    if (CardDoc.isGuest(el)) value = CardDoc.fillGuest(value, values);
                    if (text(canvas, el, value)) overflow.add(el.optString("id"));
                    break;
                case "photo":
                    photo(canvas, doc, el, scale);
                    break;
                case "shape":
                    shape(canvas, el);
                    break;
                default:
                    sampleQr(canvas, el);
            }
            canvas.restore();
        }
        canvas.restore();
        return overflow;
    }

    /** Draws the part of a picture given in original-file pixels into dst. */
    private void drawPart(Canvas canvas, CardAssets.Picture picture, double sx, double sy, double sw, double sh, RectF dst) {
        double kx = picture.bitmap.getWidth() / (double) picture.width;
        double ky = picture.bitmap.getHeight() / (double) picture.height;
        Rect src = new Rect((int) Math.round(sx * kx), (int) Math.round(sy * ky), (int) Math.round((sx + sw) * kx), (int) Math.round((sy + sh) * ky));
        canvas.drawBitmap(picture.bitmap, src, dst, bitmapPaint);
    }

    private boolean text(Canvas canvas, JSONObject el, String value) {
        if (value.trim().isEmpty()) return false;
        CardAssets.Face face = assets.face(el.optString("font"), el.optString("weight", "regular"));
        Geometry.TextLayout layout = layout(el, value);
        if (face == null || layout == null) return false;
        float x0 = (float) el.optDouble("x");
        float y0 = (float) el.optDouble("y");
        float w = (float) el.optDouble("w");
        float h = (float) el.optDouble("h");
        String bg = el.isNull("bg") ? null : el.optString("bg", null);
        double bgA = el.optDouble("bgA", 0);
        if (bg != null && bgA > 0) {
            fill.setShader(null);
            fill.setColor(color(bg, Color.WHITE));
            fill.setAlpha((int) Math.round(255 * Math.min(1, bgA)));
            float r = Math.min(w, h) * 0.2f;
            canvas.drawRoundRect(new RectF(x0, y0, x0 + w, y0 + h), r, r, fill);
            fill.setAlpha(255);
        }
        text.setTypeface(face.typeface());
        text.setTextSize((float) layout.size);
        text.setColor(color(el.optString("color"), Color.BLACK));
        Geometry.TextBox box = box(el);
        double ls = el.optDouble("ls", 0);
        for (int i = 0; i < layout.lines.size(); i++) {
            String line = layout.lines.get(i);
            double x = Geometry.lineX(box, layout.widths[i]);
            float y = (float) (layout.baseline0 + i * layout.lineHeight);
            if (ls == 0) {
                canvas.drawText(line, (float) x, y, text);
                continue;
            }
            for (int j = 0; j < line.length(); ) {
                int cp = line.codePointAt(j);
                String ch = new String(Character.toChars(cp));
                if (cp != ' ') canvas.drawText(ch, (float) x, y, text);
                x += advance(face, ch) * layout.size + ls * layout.size;
                j += Character.charCount(cp);
            }
        }
        return layout.overflow;
    }

    private void photo(Canvas canvas, JSONObject doc, JSONObject el, float scale) {
        JSONObject src = el.optJSONObject("src");
        if (src == null) return;
        String url = assets.url(doc, src);
        CardAssets.Picture picture = assets.picture(url);
        float x = (float) el.optDouble("x");
        float y = (float) el.optDouble("y");
        float w = (float) el.optDouble("w");
        float h = (float) el.optDouble("h");
        if (picture == null) {
            fill.setShader(null);
            fill.setColor(0xFFE9E4DA);
            canvas.drawRect(x, y, x + w, y + h, fill);
            return;
        }
        // Layers are cached at screen resolution, capped so a zoomed photo never exhausts memory.
        float k = Math.min(scale, 2400f / Math.max(w, h));
        int pw = Math.max(1, Math.round(w * k));
        int ph = Math.max(1, Math.round(h * k));
        JSONArray fade = el.optJSONArray("fade");
        String key = url + "|" + pw + "x" + ph + "|" + el.optDouble("zoom", 1) + "|" + el.optDouble("fx", 0.5) + "|" + el.optDouble("fy", 0.5)
            + "|" + el.optString("shape", "rect") + "|" + el.optDouble("radius", 0) + "|" + (fade == null ? "" : fade.toString()) + "|" + el.optBoolean("gray")
            + "|" + System.identityHashCode(picture.bitmap);
        String id = el.optString("id");
        Layer layer = layers.get(id);
        if (layer == null || !layer.key.equals(key)) {
            if (layer != null) layer.bitmap.recycle();
            layer = new Layer(key, photoLayer(el, picture, pw, ph));
            layers.put(id, layer);
        }
        canvas.drawBitmap(layer.bitmap, null, new RectF(x, y, x + w, y + h), bitmapPaint);
    }

    private Bitmap photoLayer(JSONObject el, CardAssets.Picture picture, int w, int h) {
        Bitmap bitmap = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888);
        Canvas c = new Canvas(bitmap);
        double[] v = Geometry.photoView(el.optDouble("w"), el.optDouble("h"), el.optDouble("zoom", 1), el.optDouble("fx", 0.5), el.optDouble("fy", 0.5),
            picture.width, picture.height);
        Paint paint = new Paint(bitmapPaint);
        if (el.optBoolean("gray")) {
            ColorMatrix matrix = new ColorMatrix();
            matrix.setSaturation(0);
            paint.setColorFilter(new ColorMatrixColorFilter(matrix));
        }
        double kx = picture.bitmap.getWidth() / (double) picture.width;
        double ky = picture.bitmap.getHeight() / (double) picture.height;
        Rect src = new Rect((int) Math.round(v[3] * kx), (int) Math.round(v[4] * ky), (int) Math.round((v[3] + v[1]) * kx), (int) Math.round((v[4] + v[2]) * ky));
        c.drawBitmap(picture.bitmap, src, new RectF(0, 0, w, h), paint);
        Paint mask = new Paint(Paint.ANTI_ALIAS_FLAG);
        mask.setXfermode(new PorterDuffXfermode(PorterDuff.Mode.DST_IN));
        String shape = el.optString("shape", "rect");
        if (!"rect".equals(shape)) {
            mask.setColor(Color.BLACK);
            c.drawPath(shapePath(shape, el.optDouble("radius", 0), w, h), mask);
        }
        JSONArray fade = el.optJSONArray("fade");
        if (fade != null && fade.length() == 4) {
            double left = fade.optDouble(0, 0), top = fade.optDouble(1, 0), right = fade.optDouble(2, 0), bottom = fade.optDouble(3, 0);
            double[][] sides = {{left, 0, 0, left * w, 0}, {right, w, 0, w - right * w, 0}, {top, 0, 0, 0, top * h}, {bottom, 0, h, 0, h - bottom * h}};
            int[] colors = new int[FADE_STOPS + 1];
            float[] stops = new float[FADE_STOPS + 1];
            for (int i = 0; i <= FADE_STOPS; i++) {
                float t = i / (float) FADE_STOPS;
                stops[i] = t;
                colors[i] = Color.argb(Math.round(255 * t * t * (3 - 2 * t)), 0, 0, 0);
            }
            for (double[] side : sides) {
                if (side[0] <= 0) continue;
                mask.setShader(new LinearGradient((float) side[1], (float) side[2], (float) side[3], (float) side[4], colors, stops, Shader.TileMode.CLAMP));
                c.drawRect(0, 0, w, h, mask);
            }
            mask.setShader(null);
        }
        return bitmap;
    }

    static Path shapePath(String shape, double radius, float w, float h) {
        Path path = new Path();
        switch (shape) {
            case "circle":
                path.addCircle(w / 2f, h / 2f, Math.min(w, h) / 2f, Path.Direction.CW);
                break;
            case "oval":
                path.addOval(new RectF(0, 0, w, h), Path.Direction.CW);
                break;
            case "rounded":
                float r = (float) (radius * Math.min(w, h));
                path.addRoundRect(new RectF(0, 0, w, h), r, r, Path.Direction.CW);
                break;
            default:
                // Arch: a half circle on top of a rectangle.
                path.arcTo(new RectF(0, 0, w, w), 180, 180, false);
                path.lineTo(w, Math.max(h, w / 2f));
                path.lineTo(0, Math.max(h, w / 2f));
                path.close();
        }
        return path;
    }

    private void shape(Canvas canvas, JSONObject el) {
        float x = (float) el.optDouble("x");
        float y = (float) el.optDouble("y");
        float w = (float) el.optDouble("w");
        float h = (float) el.optDouble("h");
        String stroke = el.isNull("stroke") ? null : el.optString("stroke", null);
        String fillColor = el.isNull("fill") ? null : el.optString("fill", null);
        float inset = stroke != null && el.optDouble("strokeW", 0) > 0 ? (float) el.optDouble("strokeW") : 0;
        boolean circle = "circle".equals(el.optString("shape"));
        double radius = el.optDouble("radius", 0);
        fill.setShader(null);
        if (inset > 0) {
            fill.setColor(color(stroke, Color.BLACK));
            shapeAt(canvas, circle, radius, x, y, w, h, 0);
        }
        if (fillColor != null) {
            fill.setColor(color(fillColor, Color.BLACK));
            shapeAt(canvas, circle, radius, x, y, w, h, inset);
        }
    }

    private void shapeAt(Canvas canvas, boolean circle, double radius, float x, float y, float w, float h, float pad) {
        float iw = Math.max(0, w - 2 * pad);
        float ih = Math.max(0, h - 2 * pad);
        if (circle) {
            canvas.drawOval(new RectF(x + w / 2 - iw / 2, y + h / 2 - ih / 2, x + w / 2 + iw / 2, y + h / 2 + ih / 2), fill);
        } else {
            float r = (float) Math.max(0, radius * Math.min(w, h) - pad);
            canvas.drawRoundRect(new RectF(x + pad, y + pad, x + pad + iw, y + pad + ih), r, r, fill);
        }
    }

    private void sampleQr(Canvas canvas, JSONObject el) {
        float x = (float) el.optDouble("x");
        float y = (float) el.optDouble("y");
        float w = (float) el.optDouble("w");
        fill.setShader(null);
        fill.setColor(Color.WHITE);
        canvas.drawRect(x, y, x + w, y + w, fill);
        float m = w / 33f;
        for (int r = 0; r < 25; r++) {
            for (int c = 0; c < 25; c++) {
                if (Geometry.sampleQrDark(r, c)) module(canvas, x, y, m, c, r, 1.02f, 0xFF111111);
            }
        }
        int[][] finders = {{0, 0}, {18, 0}, {0, 18}};
        for (int[] f : finders) {
            module(canvas, x, y, m, f[0], f[1], 7, 0xFF111111);
            module(canvas, x, y, m, f[0] + 1, f[1] + 1, 5, Color.WHITE);
            module(canvas, x, y, m, f[0] + 2, f[1] + 2, 3, 0xFF111111);
        }
    }

    private void module(Canvas canvas, float x, float y, float m, int c, int r, float n, int color) {
        fill.setColor(color);
        canvas.drawRect(x + (4 + c) * m, y + (4 + r) * m, x + (4 + c + n) * m, y + (4 + r + n) * m, fill);
    }

    /** Frees cached photo layers of elements that are no longer on the card. */
    public void trim(List<JSONObject> els) {
        Set<String> ids = new HashSet<>();
        for (JSONObject el : els) ids.add(el.optString("id"));
        layers.entrySet().removeIf(entry -> {
            if (ids.contains(entry.getKey())) return false;
            entry.getValue().bitmap.recycle();
            return true;
        });
    }

    public static int color(String value, int fallback) {
        if (value == null || !value.matches("#[0-9a-fA-F]{6}")) return fallback;
        return 0xFF000000 | Integer.parseInt(value.substring(1), 16);
    }
}
