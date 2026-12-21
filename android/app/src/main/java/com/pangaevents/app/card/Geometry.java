package com.pangaevents.app.card;

import java.util.ArrayList;
import java.util.List;

/**
 * Workflow 04 card geometry: the Java mirror of resources/js/card/layout.js and of
 * CardText.php / CardRenderer.php, so a card looks the same on the website, in the app
 * and on every guest's card. Pure functions (no Android types), unit-tested on the JVM.
 */
public final class Geometry {
    private Geometry() {}

    /** Advance width of a line at a font size, in card pixels (letter spacing included). */
    public interface Measure {
        double width(String line, double size);
    }

    /** A text box: position, size, wrapping and fitting rules of one text element. */
    public static final class TextBox {
        public double x, y, w, h, size, min, lh;
        public String align = "center";
        public boolean upper;

        public TextBox(double x, double y, double w, double h, double size, double min, double lh) {
            this.x = x;
            this.y = y;
            this.w = w;
            this.h = h;
            this.size = size;
            this.min = min;
            this.lh = lh;
        }
    }

    public static final class TextLayout {
        public double size;
        public List<String> lines;
        public double[] widths;
        public double lineHeight;
        public double top;
        public double baseline0;
        public boolean overflow;
    }

    /** Greedy word wrap; "\n" starts a new line and a single over-wide word stays whole. */
    public static List<String> wrap(String text, java.util.function.ToDoubleFunction<String> measure, double maxWidth) {
        List<String> lines = new ArrayList<>();
        for (String paragraph : text.split("\n", -1)) {
            List<String> words = new ArrayList<>();
            for (String word : paragraph.trim().split(" +")) {
                if (!word.isEmpty()) words.add(word);
            }
            if (words.isEmpty()) {
                lines.add("");
                continue;
            }
            String line = "";
            for (String word : words) {
                String candidate = line.isEmpty() ? word : line + " " + word;
                if (!line.isEmpty() && measure.applyAsDouble(candidate) > maxWidth) {
                    lines.add(line);
                    line = word;
                } else {
                    line = candidate;
                }
            }
            lines.add(line);
        }
        return lines;
    }

    public static String display(TextBox box, String text) {
        return box.upper ? text.toUpperCase(java.util.Locale.ROOT) : text;
    }

    /** Shrinks the text in steps until it fits its box (never below min), then centres it vertically. */
    public static TextLayout layoutText(TextBox box, double asc, double desc, Measure width, String text) {
        String shown = display(box, text);
        double size = box.size;
        double min = Math.min(size, box.min);
        TextLayout out = new TextLayout();
        while (true) {
            final double current = size;
            List<String> lines = wrap(shown, line -> width.width(line, current), box.w);
            double[] widths = new double[lines.size()];
            double widest = 0;
            for (int i = 0; i < lines.size(); i++) {
                widths[i] = lines.get(i).isEmpty() ? 0 : width.width(lines.get(i), current);
                widest = Math.max(widest, widths[i]);
            }
            boolean fits = lines.size() * size * box.lh <= box.h + 0.5 && widest <= box.w + 0.5;
            out.lines = lines;
            out.widths = widths;
            out.overflow = !fits;
            if (fits || size <= min) break;
            size = Math.max(min, size - Math.max(0.5, size * 0.05));
        }
        out.size = size;
        out.lineHeight = size * box.lh;
        out.top = box.y + (box.h - out.lines.size() * out.lineHeight) / 2;
        out.baseline0 = out.top + (out.lineHeight - (asc + desc) * size) / 2 + asc * size;
        return out;
    }

    public static double lineX(TextBox box, double lineWidth) {
        if ("left".equals(box.align)) return box.x;
        if ("right".equals(box.align)) return box.x + box.w - lineWidth;
        return box.x + (box.w - lineWidth) / 2;
    }

    /** The part of a photo that shows inside its frame, in photo pixels: {k, vw, vh, sx, sy}. */
    public static double[] photoView(double w, double h, double zoom, double fx, double fy, double iw, double ih) {
        double k = Math.max(w / iw, h / ih) * Math.max(1, zoom);
        double vw = w / k;
        double vh = h / k;
        return new double[] {k, vw, vh, clamp(fx * iw - vw / 2, 0, iw - vw), clamp(fy * ih - vh / 2, 0, ih - vh)};
    }

    /** Moves a photo inside its frame by a drag in card pixels (frame rotation included): {fx, fy}. */
    public static double[] panPhoto(double w, double h, double rot, double zoom, double fx, double fy, double iw, double ih, double dx, double dy) {
        double[] local = rotate(dx, dy, -rot);
        double[] v = photoView(w, h, zoom, fx, fy, iw, ih);
        double x = clamp(v[3] - local[0] / v[0], 0, iw - v[1]);
        double y = clamp(v[4] - local[1] / v[0], 0, ih - v[2]);
        return new double[] {(x + v[1] / 2) / iw, (y + v[2] / 2) / ih};
    }

    /** The whole uploaded background covers the card without being stretched: {sx, sy, sw, sh}. */
    public static double[] coverView(double iw, double ih, double w, double h) {
        double k = Math.max(w / iw, h / ih);
        return new double[] {(iw - w / k) / 2, (ih - h / k) / 2, w / k, h / k};
    }

    public static double[] rotate(double x, double y, double degrees) {
        double a = Math.toRadians(degrees);
        return new double[] {x * Math.cos(a) - y * Math.sin(a), x * Math.sin(a) + y * Math.cos(a)};
    }

    public static double normalizeAngle(double degrees) {
        double a = ((((degrees + 180) % 360) + 360) % 360) - 180;
        return a == -180 ? 180 : a;
    }

    /** Is a card point inside a box (its rotation included)? */
    public static boolean contains(double x, double y, double w, double h, double rot, double px, double py, double pad) {
        double[] local = rotate(px - (x + w / 2), py - (y + h / 2), -rot);
        return Math.abs(local[0]) <= w / 2 + pad && Math.abs(local[1]) <= h / 2 + pad;
    }

    /**
     * Resizes from a handle (hx, hy are -1, 0 or 1) with the opposite side staying where it is.
     * ratio keeps the proportions. Returns {x, y, w, h}.
     */
    public static double[] resizeBox(double x, double y, double w0, double h0, double rot, int hx, int hy, double dx, double dy,
                                     double minW, double minH, boolean ratio) {
        double[] local = rotate(dx, dy, -rot);
        double w = Math.max(minW, w0 + hx * local[0]);
        double h = Math.max(minH, h0 + hy * local[1]);
        if (ratio) {
            double grow = hx != 0 && hy != 0 ? (w / w0 + h / h0) / 2 : hx != 0 ? w / w0 : h / h0;
            double k = Math.max(Math.max(minW / w0, minH / h0), grow);
            w = w0 * k;
            h = h0 * k;
        }
        double[] centre = rotate(hx * (w - w0) / 2, hy * (h - h0) / 2, rot);
        return new double[] {x + w0 / 2 + centre[0] - w / 2, y + h0 / 2 + centre[1] - h / 2, w, h};
    }

    /**
     * Snaps a moving box to the card centre and edges. Returns {x, y, guideX, guideY}; a
     * guide is NaN when nothing snapped on that axis.
     */
    public static double[] snap(double x, double y, double w, double h, double cardW, double cardH, double tolerance) {
        double[] sx = snapAxis(x, w, cardW, tolerance);
        double[] sy = snapAxis(y, h, cardH, tolerance);
        return new double[] {sx[0], sy[0], sx[1], sy[1]};
    }

    private static double[] snapAxis(double start, double size, double card, double tolerance) {
        double bestDelta = Double.NaN;
        double bestLine = Double.NaN;
        for (double line : new double[] {card / 2, 0, card}) {
            boolean edge = line == 0 || line == card;
            for (double at : edge ? new double[] {0, size} : new double[] {size / 2}) {
                double delta = line - (start + at);
                if (Math.abs(delta) <= tolerance && (Double.isNaN(bestDelta) || Math.abs(delta) < Math.abs(bestDelta))) {
                    bestDelta = delta;
                    bestLine = line;
                }
            }
        }
        return Double.isNaN(bestDelta) ? new double[] {start, Double.NaN} : new double[] {start + bestDelta, bestLine};
    }

    /** Sample QR modules shared with the GD renderer and the website: never a scannable code. */
    public static boolean sampleQrDark(int r, int c) {
        boolean finder = (r < 8 && c < 8) || (r < 8 && c > 16) || (r > 16 && c < 8);
        return !finder && (r * 7 + c * 13 + r * c) % 5 < 2;
    }

    public static double clamp(double value, double min, double max) {
        return Math.max(min, Math.min(max, value));
    }
}
