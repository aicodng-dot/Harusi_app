package com.pangaevents.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

import java.io.File;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/** The Android catalogue must stay identical to the website's app/Support/LandingDesigns.php. */
public class DesignsTest {
    @Test
    public void catalogueMatchesTheWebsiteInOrderNameOccasionAndSize() throws Exception {
        File php = new File("../../app/Support/LandingDesigns.php");
        assertTrue("website catalogue not found at " + php.getAbsolutePath(), php.isFile());
        String source = new String(Files.readAllBytes(php.toPath()), StandardCharsets.UTF_8);
        Matcher matcher = Pattern.compile("'([a-z-]+)' => \\['([a-z_]+)', '([^']+)', (\\d+), (\\d+)\\]").matcher(source);
        int index = 0;
        while (matcher.find()) {
            Designs.Card card = Designs.CARDS[index++];
            assertEquals(matcher.group(1), card.slug);
            assertEquals(matcher.group(2), card.occasion);
            assertEquals(matcher.group(3), card.name);
            assertEquals(Integer.parseInt(matcher.group(4)), card.width);
            assertEquals(Integer.parseInt(matcher.group(5)), card.height);
        }
        assertEquals(Designs.CARDS.length, index);
        assertEquals(27, index);
    }

    @Test
    public void everyDesignHasItsWebsiteArtworkBundled() {
        for (Designs.Card card : Designs.CARDS) {
            assertTrue(card.thumb(), new File("src/main/assets/" + card.thumb()).isFile());
            assertTrue(card.full(), new File("src/main/assets/" + card.full()).isFile());
        }
        assertTrue(new File("src/main/assets/hero-720.webp").isFile());
        assertTrue(new File("src/main/assets/hero-1360.webp").isFile());
    }

    @Test
    public void onlyCatalogueSlugsOrOwnAreValidChoices() {
        assertTrue(Designs.isValidChoice("peach-peonies"));
        assertTrue(Designs.isValidChoice("pressed-petals"));
        assertTrue(Designs.isValidChoice(Designs.OWN));
        assertFalse(Designs.isValidChoice("unknown"));
        assertFalse(Designs.isValidChoice(null));
        assertEquals("Pendo & Jonas", Designs.find("pressed-petals").name);
    }
}
