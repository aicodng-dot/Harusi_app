package com.pangaevents.app;

import android.content.Context;
import android.content.SharedPreferences;
import android.content.res.Configuration;

import java.util.Locale;

/** Kiswahili / English choice. Kiswahili is the default, as on the website. */
public final class Lang {
    public static final String SW = "sw";
    public static final String EN = "en";
    private static final String PREFS = "language";

    private Lang() {}

    public static String current(Context context) {
        String value = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString("code", SW);
        return EN.equals(value) ? EN : SW;
    }

    public static void set(Context context, String code) {
        SharedPreferences.Editor editor = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit();
        editor.putString("code", EN.equals(code) ? EN : SW).apply();
    }

    /** Returns a context whose resources use the chosen language. */
    public static Context wrap(Context base) {
        Locale locale = new Locale(current(base));
        Locale.setDefault(locale);
        Configuration config = new Configuration(base.getResources().getConfiguration());
        config.setLocale(locale);
        return base.createConfigurationContext(config);
    }
}
