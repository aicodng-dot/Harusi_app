package com.pangaevents.app;

import java.nio.charset.StandardCharsets;

/**
 * Client-side checks matching the website forms. The backend re-validates every
 * field with the same shared rules; these only give immediate feedback.
 */
public final class FormRules {
    public static final int NAME_MAX = 120;
    public static final int EMAIL_MAX = 160;
    public static final int PASSWORD_MIN = 8;
    public static final int PASSWORD_MAX_BYTES = 72;
    public static final int IDENTIFIER_MAX = 255;

    private FormRules() {}

    public static boolean blank(String value) {
        return value == null || value.trim().isEmpty();
    }

    /** register.name_error: 1..120 characters, no control characters. */
    public static boolean validName(String value) {
        if (value == null || value.isEmpty() || value.codePointCount(0, value.length()) > NAME_MAX) {
            return false;
        }
        for (int i = 0; i < value.length(); i++) {
            char c = value.charAt(i);
            if (c < 0x20 || c == 0x7F) {
                return false;
            }
        }
        return !value.trim().isEmpty();
    }

    /** register.email_error: present, at most 160 characters, shaped like an address (server is authoritative). */
    public static boolean plausibleEmail(String value) {
        if (value == null) {
            return false;
        }
        String email = value.trim();
        int at = email.indexOf('@');
        return !email.isEmpty() && email.length() <= EMAIL_MAX && at > 0 && at == email.lastIndexOf('@')
            && at < email.length() - 1 && email.indexOf(' ') < 0;
    }

    /** register.password_error: at least 8 characters, at most 72 bytes, no NUL. */
    public static boolean validNewPassword(String value) {
        return value != null && value.length() >= PASSWORD_MIN && value.indexOf('\0') < 0
            && value.getBytes(StandardCharsets.UTF_8).length <= PASSWORD_MAX_BYTES;
    }

    public static boolean withinIdentifierLimit(String value) {
        return value != null && value.length() <= IDENTIFIER_MAX;
    }
}
