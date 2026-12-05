package com.pangaevents.app;

import android.text.Editable;
import android.text.InputType;
import android.text.TextWatcher;
import android.view.View;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.ProgressBar;
import android.widget.TextView;

/** Field and submit-button states shared by the account screens. */
public final class Forms {
    private Forms() {}

    /** One labelled input: its outlined container, the input and the error line below it. */
    public static final class Field {
        public final View container;
        public final EditText input;
        public final TextView error;

        public Field(View container, EditText input, TextView error) {
            this.container = container;
            this.input = input;
            this.error = error;
            input.setOnFocusChangeListener((v, focused) -> container.setActivated(focused));
            input.addTextChangedListener(new TextWatcher() {
                @Override public void beforeTextChanged(CharSequence s, int start, int count, int after) {}
                @Override public void onTextChanged(CharSequence s, int start, int before, int count) {}
                @Override public void afterTextChanged(Editable s) {
                    if (container.isSelected() && error != null && error.getVisibility() == View.VISIBLE) {
                        clear();
                    }
                }
            });
        }

        public String text() {
            return input.getText().toString();
        }

        /** Marks the field invalid; a null message only outlines it (as for wrong credentials). */
        public void fail(String message) {
            container.setSelected(true);
            if (error != null && message != null) {
                error.setText(message);
                error.setVisibility(View.VISIBLE);
                input.setContentDescription(message);
            }
        }

        public void clear() {
            container.setSelected(false);
            if (error != null) {
                error.setVisibility(View.GONE);
            }
            input.setContentDescription(null);
        }
    }

    /** The busy state of a submit button: spinner, "…ing" label, no repeated submissions. */
    public static final class Submit {
        private final View button;
        private final ProgressBar spinner;
        private final TextView label;
        private final CharSequence idle;
        private final CharSequence busy;
        private boolean running;

        public Submit(View button, ProgressBar spinner, TextView label, CharSequence busy) {
            this.button = button;
            this.spinner = spinner;
            this.label = label;
            this.idle = label.getText();
            this.busy = busy;
        }

        /** Returns false when a submission is already running. */
        public boolean start() {
            if (running) {
                return false;
            }
            running = true;
            button.setEnabled(false);
            spinner.setVisibility(View.VISIBLE);
            label.setText(busy);
            button.setContentDescription(busy);
            return true;
        }

        public void stop() {
            running = false;
            button.setEnabled(true);
            spinner.setVisibility(View.GONE);
            label.setText(idle);
            button.setContentDescription(null);
        }

        public boolean running() {
            return running;
        }
    }

    /** Show / hide password, keeping the cursor at the end. */
    public static void bindPasswordToggle(ImageButton toggle, EditText input, String show, String hide) {
        toggle.setContentDescription(show);
        toggle.setOnClickListener(v -> {
            boolean hidden = (input.getInputType() & InputType.TYPE_TEXT_VARIATION_PASSWORD) == InputType.TYPE_TEXT_VARIATION_PASSWORD;
            android.graphics.Typeface typeface = input.getTypeface();
            input.setInputType(InputType.TYPE_CLASS_TEXT | (hidden ? InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD : InputType.TYPE_TEXT_VARIATION_PASSWORD));
            input.setTypeface(typeface);
            input.setSelection(input.getText().length());
            toggle.setImageResource(hidden ? R.drawable.ic_auth_eye_off : R.drawable.ic_auth_eye);
            toggle.setContentDescription(hidden ? hide : show);
            toggle.setActivated(hidden);
        });
    }

    public static String deviceName() {
        String name = (android.os.Build.MANUFACTURER + " " + android.os.Build.MODEL).trim();
        return name.length() > 100 ? name.substring(0, 100) : (name.isEmpty() ? "Android" : name);
    }

    public static void showAlert(TextView alert, CharSequence message) {
        if (message == null || message.length() == 0) {
            alert.setVisibility(View.GONE);
            return;
        }
        alert.setText(message);
        alert.setVisibility(View.VISIBLE);
        alert.announceForAccessibility(message);
    }
}
