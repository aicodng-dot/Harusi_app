package com.pangaevents.app;

import android.content.Context;
import android.content.res.ColorStateList;
import android.view.View;
import android.widget.ImageView;

/**
 * Customer event types (app/Support/EventTypes.php) with their labels and covers.
 * Covers are the website's category photos (public/assets/reference_ui/04_Choose_Event_Type);
 * corporate events and anniversaries show their category icon, as on the website.
 */
final class EventTypes {
    static final String[] CREATABLE = {"wedding", "send_off", "kitchen_party", "corporate", "anniversary"};

    private EventTypes() {}

    static int label(String type) {
        switch (type == null ? "" : type) {
            case "wedding": return R.string.ce_types_wedding;
            case "send_off": return R.string.ce_types_send_off;
            case "kitchen_party": return R.string.ce_types_kitchen_party;
            case "corporate": return R.string.ce_types_corporate;
            case "anniversary": return R.string.ce_types_anniversary;
            case "other": return R.string.ce_types_other;
            default: return 0;
        }
    }

    static int icon(String type) {
        switch (type == null ? "" : type) {
            case "send_off": return R.drawable.ic_ui_send_offs;
            case "kitchen_party": return R.drawable.ic_ui_kitchen;
            case "corporate": return R.drawable.ic_ui_corporate;
            case "anniversary": return R.drawable.ic_ui_anniversary;
            default: return R.drawable.ic_ui_weddings;
        }
    }

    static String coverAsset(String type) {
        switch (type == null ? "" : type) {
            case "wedding": return "categories/wedding.webp";
            case "send_off": return "categories/send_off.webp";
            case "kitchen_party": return "categories/kitchen_party.webp";
            case "other": return "categories/other_celebration.webp";
            default: return null;
        }
    }

    /** Fills a cover frame: photo when the category has one, otherwise the icon on brand colours. */
    static void bindCover(Context context, View frame, ImageView image, ImageView icon, String type) {
        frame.setClipToOutline(true);
        String asset = coverAsset(type);
        if (asset != null) {
            frame.setBackgroundResource(R.drawable.bg_w2_cover);
            icon.setVisibility(View.GONE);
            image.setVisibility(View.VISIBLE);
            Images.into(image, asset, Images.dp(context, 160));
        } else {
            boolean anniversary = "anniversary".equals(type);
            frame.setBackgroundResource(anniversary ? R.drawable.bg_w2_cover_icon_rose : R.drawable.bg_w2_cover_icon);
            image.setImageDrawable(null);
            image.setVisibility(View.GONE);
            icon.setVisibility(View.VISIBLE);
            icon.setImageResource(icon(type));
            icon.setImageTintList(ColorStateList.valueOf(context.getColor(anniversary ? R.color.w2_rose_icon : R.color.bright)));
        }
    }
}
