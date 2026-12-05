package com.pangaevents.app;

import android.app.Activity;
import android.content.Intent;

import org.json.JSONObject;

/** What happens after the backend accepts a sign-in or a new account. */
final class Account {
    private Account() {}

    /** Stores the token securely and opens the destination the website would choose. */
    static void signedIn(Activity activity, ApiClient.Result result, boolean remember) {
        JSONObject data = result.data();
        SessionStore.save(activity, data.optString("access_token"), data.optString("expires_at"), data.optJSONObject("user"), remember);
        Class<?> destination = "artwork".equals(data.optString("destination")) ? ArtworkActivity.class : MyEventsActivity.class;
        Intent intent = new Intent(activity, destination).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        activity.startActivity(intent);
        activity.finish();
    }

    static boolean signedIn(Activity activity) {
        return SessionStore.token(activity) != null;
    }
}
