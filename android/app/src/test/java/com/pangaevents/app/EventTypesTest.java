package com.pangaevents.app;

import static org.junit.Assert.assertArrayEquals;
import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertNotEquals;
import static org.junit.Assert.assertNull;

import org.junit.Test;

/** Event types must match the backend (app/Support/EventTypes.php). */
public class EventTypesTest {
    @Test
    public void creatableTypesMatchTheBackendInOrder() {
        assertArrayEquals(new String[] {"wedding", "send_off", "kitchen_party", "corporate", "anniversary"}, EventTypes.CREATABLE);
    }

    @Test
    public void everyKnownTypeHasALabelAndUnknownTypesHaveNone() {
        for (String type : EventTypes.CREATABLE) {
            assertNotEquals(type, 0, EventTypes.label(type));
        }
        assertEquals(R.string.ce_types_other, EventTypes.label("other"));
        assertEquals(0, EventTypes.label("birthday"));
        assertEquals(0, EventTypes.label(null));
    }

    @Test
    public void coversUseTheWebsitePhotosOrFallBackToTheIcon() {
        assertEquals("categories/wedding.webp", EventTypes.coverAsset("wedding"));
        assertEquals("categories/send_off.webp", EventTypes.coverAsset("send_off"));
        assertEquals("categories/kitchen_party.webp", EventTypes.coverAsset("kitchen_party"));
        assertEquals("categories/other_celebration.webp", EventTypes.coverAsset("other"));
        assertNull(EventTypes.coverAsset("corporate"));
        assertNull(EventTypes.coverAsset("anniversary"));
        assertNull(EventTypes.coverAsset(null));
        assertEquals(R.drawable.ic_ui_corporate, EventTypes.icon("corporate"));
        assertEquals(R.drawable.ic_ui_weddings, EventTypes.icon(null));
    }
}
