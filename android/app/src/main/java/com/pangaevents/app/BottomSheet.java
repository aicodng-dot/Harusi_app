package com.pangaevents.app;

import android.app.Activity;
import android.app.Dialog;
import android.graphics.Color;
import android.graphics.drawable.ColorDrawable;
import android.view.Gravity;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.Window;
import android.view.WindowManager;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.TextView;

/** A native bottom sheet listing choices (event type, event options). */
final class BottomSheet {
    interface Picked {
        void picked(int index);
    }

    static final class Option {
        final String label;
        final int icon;
        final boolean selected;
        final boolean danger;

        Option(String label, int icon, boolean selected, boolean danger) {
            this.label = label;
            this.icon = icon;
            this.selected = selected;
            this.danger = danger;
        }
    }

    private BottomSheet() {}

    static Dialog show(Activity activity, String title, Option[] options, Picked picked) {
        Dialog dialog = new Dialog(activity);
        dialog.requestWindowFeature(Window.FEATURE_NO_TITLE);
        View sheet = LayoutInflater.from(activity).inflate(R.layout.sheet_options, null, false);
        TextView heading = sheet.findViewById(R.id.sheet_title);
        heading.setText(title);
        LinearLayout items = sheet.findViewById(R.id.sheet_items);
        for (int i = 0; i < options.length; i++) {
            Option option = options[i];
            View row = LayoutInflater.from(activity).inflate(R.layout.item_sheet_option, items, false);
            ImageView icon = row.findViewById(R.id.option_icon);
            TextView label = row.findViewById(R.id.option_label);
            label.setText(option.label);
            if (option.icon != 0) {
                icon.setImageResource(option.icon);
            } else {
                icon.setVisibility(View.GONE);
            }
            if (option.danger) {
                int red = activity.getColor(R.color.alert_error_text);
                label.setTextColor(red);
                icon.setImageTintList(android.content.res.ColorStateList.valueOf(red));
            }
            row.findViewById(R.id.option_check).setVisibility(option.selected ? View.VISIBLE : View.GONE);
            row.setSelected(option.selected);
            final int index = i;
            row.setOnClickListener(v -> {
                dialog.dismiss();
                picked.picked(index);
            });
            items.addView(row);
        }
        dialog.setContentView(sheet);
        Window window = dialog.getWindow();
        if (window != null) {
            window.setBackgroundDrawable(new ColorDrawable(Color.TRANSPARENT));
            window.setLayout(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            window.setGravity(Gravity.BOTTOM);
            window.addFlags(WindowManager.LayoutParams.FLAG_DIM_BEHIND);
            window.setDimAmount(0.45f);
            window.setWindowAnimations(Motion.enabled(activity) ? R.style.SheetAnimation : 0);
        }
        dialog.show();
        return dialog;
    }
}
