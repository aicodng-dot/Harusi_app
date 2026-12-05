package com.pangaevents.app;

import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

/** Client checks mirror the website/backend registration rules. */
public class FormRulesTest {
    @Test
    public void namesFollowTheRegistrationRule() {
        assertTrue(FormRules.validName("Amina Mushi"));
        assertFalse(FormRules.validName(""));
        assertFalse(FormRules.validName("   "));
        assertFalse(FormRules.validName("Line\nBreak"));
        assertFalse(FormRules.validName("Tab\there"));
        assertTrue(FormRules.validName(repeat("a", 120)));
        assertFalse(FormRules.validName(repeat("a", 121)));
    }

    @Test
    public void passwordsNeedEightCharactersAndAtMostSeventyTwoBytes() {
        assertFalse(FormRules.validNewPassword("short12"));
        assertTrue(FormRules.validNewPassword("correct-horse"));
        assertTrue(FormRules.validNewPassword(repeat("p", 72)));
        assertFalse(FormRules.validNewPassword(repeat("p", 73)));
        // 30 two-byte characters = 60 bytes: allowed; 40 = 80 bytes: refused.
        assertTrue(FormRules.validNewPassword(repeat("é", 30)));
        assertFalse(FormRules.validNewPassword(repeat("é", 40)));
        assertFalse(FormRules.validNewPassword("password\0x"));
    }

    @Test
    public void emailShapeAndLengthOnlyTheServerIsAuthoritative() {
        assertTrue(FormRules.plausibleEmail("amina@example.test"));
        assertTrue(FormRules.plausibleEmail(" amina@example.test "));
        assertFalse(FormRules.plausibleEmail("amina"));
        assertFalse(FormRules.plausibleEmail("@example.test"));
        assertFalse(FormRules.plausibleEmail("a@b@c"));
        assertFalse(FormRules.plausibleEmail("a b@example.test"));
        assertFalse(FormRules.plausibleEmail(repeat("a", 150) + "@example.test"));
    }

    @Test
    public void blankAndIdentifierLimits() {
        assertTrue(FormRules.blank(null));
        assertTrue(FormRules.blank("  "));
        assertFalse(FormRules.blank("0712345678"));
        assertTrue(FormRules.withinIdentifierLimit(repeat("i", 255)));
        assertFalse(FormRules.withinIdentifierLimit(repeat("i", 256)));
    }

    private static String repeat(String value, int times) {
        StringBuilder builder = new StringBuilder();
        for (int i = 0; i < times; i++) builder.append(value);
        return builder.toString();
    }
}
