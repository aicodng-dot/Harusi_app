package com.pangaevents.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class SupportTest {
    @Test
    public void imageSamplingNeverDecodesFarAboveTheDisplayedSize() {
        assertEquals(1, Images.sampleSize(400, 566, 600));
        assertEquals(2, Images.sampleSize(1066, 1600, 600));
        assertEquals(4, Images.sampleSize(2400, 3360, 800));
        assertEquals(1, Images.sampleSize(2400, 3360, 0));
    }

    @Test
    public void tokenExpiryParsesTheBackendIsoTimestampInUtc() {
        assertEquals(1796507306000L, SessionStore.parseIso("2026-12-05T21:48:26.000000Z"));
        assertEquals(0L, SessionStore.parseIso(null));
        assertEquals(0L, SessionStore.parseIso("not a date"));
    }

    @Test
    public void artworkTypesMatchTheWebsiteUploadRule() {
        assertTrue(ArtworkActivity.allowed("image/jpeg", "card.jpg"));
        assertTrue(ArtworkActivity.allowed("application/pdf", "card.pdf"));
        assertTrue(ArtworkActivity.allowed(null, "card.WEBP"));
        assertFalse(ArtworkActivity.allowed("image/gif", "card.gif"));
        assertFalse(ArtworkActivity.allowed(null, "script.php"));
    }
}
