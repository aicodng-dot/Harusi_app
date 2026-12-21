package com.pangaevents.app.card;

import static org.junit.Assert.assertArrayEquals;
import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

import java.util.Arrays;

/** The same card rules as tests/js/card.test.mjs, so the app, the website and guest cards agree. */
public class GeometryTest {
    private static final double E = 1e-6;
    // Every character is half the font size wide, which makes expected sizes easy to work out.
    private static final Geometry.Measure HALF = (line, size) -> line.length() * size * 0.5;

    private static Geometry.TextBox text(double w, double h) {
        return new Geometry.TextBox(0, 0, w, h, 20, 10, 1);
    }

    @Test
    public void wrapsAtWordsKeepsLineBreaksAndNeverCutsALongWord() {
        assertEquals(Arrays.asList("Amina na", "Juma"), Geometry.wrap("Amina na  Juma", String::length, 8));
        assertEquals(Arrays.asList("a", "", "b"), Geometry.wrap("a\n\nb", String::length, 8));
        assertEquals(Arrays.asList("Mwanaisha", "ni"), Geometry.wrap("Mwanaisha ni", String::length, 4));
    }

    @Test
    public void longTextShrinksToFitStopsAtItsSmallestSizeAndIsFlagged() {
        assertEquals(20, Geometry.layoutText(text(100, 40), 0.9, 0.2, HALF, "Amina").size, E);
        Geometry.TextLayout shrunk = Geometry.layoutText(text(120, 20), 0.9, 0.2, HALF, "Mwanaisha-Abdallah");
        assertTrue(shrunk.size < 20 && shrunk.size >= 10 && !shrunk.overflow);
        StringBuilder longText = new StringBuilder();
        for (int i = 0; i < 60; i++) longText.append('x');
        Geometry.TextLayout tooLong = Geometry.layoutText(text(100, 40), 0.9, 0.2, HALF, longText.toString());
        assertEquals(10, tooLong.size, E);
        assertTrue(tooLong.overflow);
    }

    @Test
    public void textIsCentredVerticallyOnTheServerBaseline() {
        Geometry.TextLayout layout = Geometry.layoutText(text(100, 40), 0.8, 0.2, HALF, "Amina");
        assertEquals(10, layout.top, E);
        assertEquals(10 + 0.8 * 20, layout.baseline0, E);
        Geometry.TextBox upper = text(100, 40);
        upper.upper = true;
        assertEquals("AMINA", Geometry.display(upper, "Amina"));
    }

    @Test
    public void aPhotoKeepsItsProportionsAndNeverLeavesItsFrameEmpty() {
        double[] v = Geometry.photoView(100, 100, 1, 0.5, 0.5, 400, 200);
        assertEquals(1, v[1] / v[2], E);
        assertEquals(100, v[3], E);
        double[] moved = Geometry.panPhoto(100, 100, 0, 1, 0.5, 0.5, 400, 200, 10000, 0);
        assertEquals(0, Geometry.photoView(100, 100, 1, moved[0], moved[1], 400, 200)[3], E);
        double[] cover = Geometry.coverView(400, 200, 100, 100);
        assertEquals(200, cover[2], E);
        assertEquals(100, cover[0], E);
    }

    @Test
    public void resizingKeepsTheOppositeCornerStillAlsoWhenRotated() {
        for (double rot : new double[] {0, 30, 90}) {
            double[] start = {100, 100, 80, 40};
            double[] end = Geometry.resizeBox(100, 100, 80, 40, rot, 1, 1, 25, 10, 12, 12, false);
            assertArrayEquals(corner(start, rot), corner(end, rot), E);
        }
        double[] kept = Geometry.resizeBox(0, 0, 80, 40, 0, 1, 1, 80, 0, 12, 12, true);
        assertEquals(2, kept[2] / kept[3], E);
        assertTrue(Geometry.contains(0, 0, 100, 10, 90, 50, 50, 0));
        assertFalse(Geometry.contains(0, 0, 100, 10, 90, 95, 5, 0));
        assertEquals(-90, Geometry.normalizeAngle(270), E);
        assertEquals(180, Geometry.normalizeAngle(-180), E);
    }

    private static double[] corner(double[] b, double rot) {
        double a = Math.toRadians(rot);
        double lx = -b[2] / 2;
        double ly = -b[3] / 2;
        return new double[] {b[0] + b[2] / 2 + lx * Math.cos(a) - ly * Math.sin(a), b[1] + b[3] / 2 + lx * Math.sin(a) + ly * Math.cos(a)};
    }

    @Test
    public void movingNearTheMiddleSnapsAndShowsAGuide() {
        double[] s = Geometry.snap(452, 10, 100, 50, 1000, 1000, 6);
        assertEquals(450, s[0], E);
        assertEquals(10, s[1], E);
        assertEquals(500, s[2], E);
        assertTrue(Double.isNaN(s[3]));
    }

    @Test
    public void sampleQrIsNeverAScannableCode() {
        assertFalse(Geometry.sampleQrDark(0, 0));
        assertFalse(Geometry.sampleQrDark(3, 20));
        assertFalse(Geometry.sampleQrDark(20, 3));
    }
}
