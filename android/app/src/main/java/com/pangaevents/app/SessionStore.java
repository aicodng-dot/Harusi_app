package com.pangaevents.app;

import android.content.Context;
import android.content.SharedPreferences;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;

import org.json.JSONException;
import org.json.JSONObject;

import java.nio.charset.StandardCharsets;
import java.security.KeyStore;
import java.text.ParseException;
import java.text.SimpleDateFormat;
import java.util.Locale;
import java.util.TimeZone;

import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/**
 * The signed-in customer's bearer token, encrypted with an AES-GCM key that never
 * leaves the Android Keystore. Passwords are never stored.
 */
public final class SessionStore {
    private static final String PREFS = "session";
    private static final String KEY_ALIAS = "pangaevents_session";
    private static final String KEYSTORE = "AndroidKeyStore";

    // "Remember me" unchecked: the session lives only while the app process does,
    // like the website's session cookie without the persistent remember cookie.
    private static String memoryToken;
    private static long memoryExpires;
    private static String memoryUser;

    private SessionStore() {}

    public static void save(Context context, String token, String expiresAt, JSONObject user, boolean remember) {
        clear(context);
        if (!remember) {
            memoryToken = token;
            memoryExpires = parseIso(expiresAt);
            memoryUser = user == null ? null : user.toString();
            return;
        }
        try {
            Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
            cipher.init(Cipher.ENCRYPT_MODE, key());
            byte[] sealed = cipher.doFinal(token.getBytes(StandardCharsets.UTF_8));
            prefs(context).edit()
                .putString("token", Base64.encodeToString(sealed, Base64.NO_WRAP))
                .putString("iv", Base64.encodeToString(cipher.getIV(), Base64.NO_WRAP))
                .putLong("expires", parseIso(expiresAt))
                .putString("user", user == null ? null : user.toString())
                .apply();
        } catch (Exception e) {
            // Without secure storage the app simply stays signed out.
            clear(context);
        }
    }

    /** The token, or null when signed out, expired or unreadable. */
    public static String token(Context context) {
        if (memoryToken != null) {
            return memoryExpires > System.currentTimeMillis() ? memoryToken : null;
        }
        SharedPreferences prefs = prefs(context);
        String sealed = prefs.getString("token", null);
        String iv = prefs.getString("iv", null);
        if (sealed == null || iv == null) {
            return null;
        }
        if (prefs.getLong("expires", 0L) <= System.currentTimeMillis()) {
            return null;
        }
        try {
            Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
            cipher.init(Cipher.DECRYPT_MODE, key(), new GCMParameterSpec(128, Base64.decode(iv, Base64.NO_WRAP)));
            return new String(cipher.doFinal(Base64.decode(sealed, Base64.NO_WRAP)), StandardCharsets.UTF_8);
        } catch (Exception e) {
            clear(context);
            return null;
        }
    }

    /** True when a token was stored but has passed its server-issued expiry. */
    public static boolean expired(Context context) {
        if (memoryToken != null) {
            return memoryExpires <= System.currentTimeMillis();
        }
        SharedPreferences prefs = prefs(context);
        return prefs.getString("token", null) != null && prefs.getLong("expires", 0L) <= System.currentTimeMillis();
    }

    public static JSONObject user(Context context) {
        String json = memoryToken != null ? memoryUser : prefs(context).getString("user", null);
        if (json == null) {
            return null;
        }
        try {
            return new JSONObject(json);
        } catch (JSONException e) {
            return null;
        }
    }

    public static void updateUser(Context context, JSONObject user) {
        if (user != null && memoryToken != null) {
            memoryUser = user.toString();
        } else if (user != null && prefs(context).getString("token", null) != null) {
            prefs(context).edit().putString("user", user.toString()).apply();
        }
    }

    public static void clear(Context context) {
        memoryToken = null;
        memoryUser = null;
        memoryExpires = 0L;
        prefs(context).edit().clear().apply();
    }

    private static SharedPreferences prefs(Context context) {
        return context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    private static SecretKey key() throws Exception {
        KeyStore store = KeyStore.getInstance(KEYSTORE);
        store.load(null);
        if (store.containsAlias(KEY_ALIAS)) {
            return ((KeyStore.SecretKeyEntry) store.getEntry(KEY_ALIAS, null)).getSecretKey();
        }
        KeyGenerator generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE);
        generator.init(new KeyGenParameterSpec.Builder(KEY_ALIAS, KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .build());
        return generator.generateKey();
    }

    /** Parses the backend's ISO-8601 UTC expiry (e.g. 2026-12-05T21:48:26.000000Z). */
    static long parseIso(String value) {
        if (value == null) {
            return 0L;
        }
        String trimmed = value.length() >= 19 ? value.substring(0, 19) : value;
        SimpleDateFormat format = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.US);
        format.setTimeZone(TimeZone.getTimeZone("UTC"));
        try {
            return format.parse(trimmed).getTime();
        } catch (ParseException e) {
            return 0L;
        }
    }
}
