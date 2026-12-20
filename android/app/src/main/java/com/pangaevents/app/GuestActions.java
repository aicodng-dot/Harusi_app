package com.pangaevents.app;

import android.app.AlertDialog;
import android.widget.Toast;

import org.json.JSONException;
import org.json.JSONObject;

/** Guest actions shared by the Guests list and Guest Details: removing a guest after a confirmation. */
final class GuestActions {
    interface Removed {
        void removed(String message, JSONObject totals);
    }

    private GuestActions() {}

    static String path(int eventId) {
        return "api/v1/customer/events/" + eventId + "/guests";
    }

    static String path(int eventId, int guestId) {
        return path(eventId) + "/" + guestId;
    }

    /**
     * Asks before removing, as the website does. The backend refuses guests who were
     * already admitted (their QR code and check-ins are kept) and events held offline.
     */
    static void confirmRemove(BaseActivity activity, int eventId, int guestId, String name, Removed done) {
        AlertDialog dialog = new AlertDialog.Builder(activity)
            .setTitle(R.string.gb_remove_dialog_title)
            .setMessage(activity.getString(R.string.gb_remove_dialog_body, name))
            .setNegativeButton(R.string.gb_remove_dialog_cancel, null)
            .setPositiveButton(R.string.gb_remove_dialog_confirm, null)
            .create();
        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            v.setEnabled(false);
            remove(activity, eventId, guestId, dialog, done);
        }));
        dialog.show();
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setTextColor(activity.getColor(R.color.alert_error_text));
    }

    private static void remove(BaseActivity activity, int eventId, int guestId, AlertDialog dialog, Removed done) {
        String token = SessionStore.token(activity);
        if (token == null) {
            dialog.dismiss();
            activity.sessionEnded();
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("confirm", true);
        } catch (JSONException ignored) {
            // A plain boolean cannot fail.
        }
        ApiClient.delete(activity, path(eventId, guestId), body, token, result -> {
            if (activity.isFinishing()) return;
            if (result.unauthenticated()) {
                dialog.dismiss();
                activity.sessionEnded();
                return;
            }
            dialog.dismiss();
            if (result.ok()) {
                MyEventsActivity.invalidate();
                done.removed(result.message(), result.data().optJSONObject("totals"));
                return;
            }
            Toast.makeText(activity, activity.failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.gb_errors_failed), Toast.LENGTH_LONG).show();
        });
    }
}
