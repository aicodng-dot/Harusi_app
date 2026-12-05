package com.pangaevents.app;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Matrix;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.Gravity;
import android.view.LayoutInflater;
import android.view.MotionEvent;
import android.view.View;
import android.view.ViewGroup;
import android.view.animation.DecelerateInterpolator;
import android.widget.FrameLayout;
import android.widget.GridLayout;
import android.widget.HorizontalScrollView;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/** The website landing page (landing/index.blade.php), built from native views. */
public class LandingActivity extends BaseActivity {
    public static final String EXTRA_SHOW = "show_landing";
    public static final String EXTRA_SECTION = "section";

    private static final int GALLERY_INTERVAL = 5000;
    private static final int DEMO_INTERVAL = 1450;

    // feature_items order: edit, guests, send, qr, rsvp, download, events
    private static final int[] FEATURE_ICONS = {R.drawable.ic_edit, R.drawable.ic_guests, R.drawable.ic_send, R.drawable.ic_qr,
        R.drawable.ic_rsvp, R.drawable.ic_download, R.drawable.ic_events};
    private static final int[][] FEATURES = {
        {R.string.landing_feature_items_edit_0, R.string.landing_feature_items_edit_1},
        {R.string.landing_feature_items_guests_0, R.string.landing_feature_items_guests_1},
        {R.string.landing_feature_items_send_0, R.string.landing_feature_items_send_1},
        {R.string.landing_feature_items_qr_0, R.string.landing_feature_items_qr_1},
        {R.string.landing_feature_items_rsvp_0, R.string.landing_feature_items_rsvp_1},
        {R.string.landing_feature_items_download_0, R.string.landing_feature_items_download_1},
        {R.string.landing_feature_items_events_0, R.string.landing_feature_items_events_1},
    };
    private static final int[][] DEMO_STATES = {
        {R.string.landing_demo_states_edit_0, R.string.landing_demo_states_edit_1, R.string.landing_demo_states_edit_2, R.string.landing_demo_states_edit_3},
        {R.string.landing_demo_states_guests_0, R.string.landing_demo_states_guests_1, R.string.landing_demo_states_guests_2, R.string.landing_demo_states_guests_3},
        {R.string.landing_demo_states_send_0, R.string.landing_demo_states_send_1, R.string.landing_demo_states_send_2, R.string.landing_demo_states_send_3},
        {R.string.landing_demo_states_qr_0, R.string.landing_demo_states_qr_1, R.string.landing_demo_states_qr_2, R.string.landing_demo_states_qr_3},
        {R.string.landing_demo_states_rsvp_0, R.string.landing_demo_states_rsvp_1, R.string.landing_demo_states_rsvp_2, R.string.landing_demo_states_rsvp_3},
        {R.string.landing_demo_states_download_0, R.string.landing_demo_states_download_1, R.string.landing_demo_states_download_2, R.string.landing_demo_states_download_3},
        {R.string.landing_demo_states_events_0, R.string.landing_demo_states_events_1, R.string.landing_demo_states_events_2, R.string.landing_demo_states_events_3},
    };
    private static final int[] STEP_ICONS = {R.drawable.ic_account, R.drawable.ic_edit, R.drawable.ic_guests};
    private static final int[][] STEPS = {
        {R.string.landing_steps_account_0, R.string.landing_steps_account_1},
        {R.string.landing_steps_edit_0, R.string.landing_steps_edit_1},
        {R.string.landing_steps_guests_0, R.string.landing_steps_guests_1},
    };
    private static final int[][] QUESTIONS = {
        {R.string.landing_questions_0_0, R.string.landing_questions_0_1},
        {R.string.landing_questions_1_0, R.string.landing_questions_1_1},
        {R.string.landing_questions_2_0, R.string.landing_questions_2_1},
        {R.string.landing_questions_3_0, R.string.landing_questions_3_1},
    };
    private static final int[] PRICING = {R.string.landing_pricing_items_0, R.string.landing_pricing_items_1,
        R.string.landing_pricing_items_2, R.string.landing_pricing_items_3};

    private final Handler handler = new Handler(Looper.getMainLooper());
    private boolean motion;
    private boolean signedIn;
    private boolean menuOpen;
    private ScrollView scroll;
    private HorizontalScrollView galleryScroll;
    private LinearLayout galleryTrack;
    private TextView galleryCount;
    private boolean galleryTouched;
    private boolean galleryScheduled;
    private boolean galleryAll;
    private boolean resumed;
    private boolean choosing;
    private final List<View> demoItems = new ArrayList<>();
    private int demoSelected;
    private boolean demoRunning;
    private final List<View> reveals = new ArrayList<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        signedIn = SessionStore.token(this) != null;
        // Returning authenticated customer: resume My Events directly.
        if (signedIn && savedInstanceState == null && !getIntent().getBooleanExtra(EXTRA_SHOW, false)) {
            startActivity(new Intent(this, MyEventsActivity.class));
            finish();
            return;
        }
        setContentView(R.layout.activity_landing);
        motion = Motion.enabled(this);
        scroll = findViewById(R.id.scroll);

        bindHeader();
        bindHero();
        bindOccasions();
        bindGallery();
        bindFeatures();
        bindSteps();
        bindDemo();
        bindFaqs();
        bindPricing();
        bindFooter();
        bindReveals(savedInstanceState == null);

        String section = getIntent().getStringExtra(EXTRA_SECTION);
        if (section != null && savedInstanceState == null) {
            scroll.post(() -> scrollToSection(section, false));
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        String section = intent.getStringExtra(EXTRA_SECTION);
        if (section != null) {
            scrollToSection(section, true);
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        resumed = true;
        choosing = false;
        scheduleGallery();
    }

    @Override
    protected void onPause() {
        super.onPause();
        resumed = false;
        handler.removeCallbacks(galleryTick);
        galleryScheduled = false;
    }

    @Override
    protected void onDestroy() {
        super.onDestroy();
        handler.removeCallbacksAndMessages(null);
    }

    // ---- Header and navigation -------------------------------------------------

    private void bindHeader() {
        PanelHeader.bind(this);
        findViewById(R.id.brand).setOnClickListener(v -> {
            closeMenu();
            scroll.smoothScrollTo(0, 0);
        });
        TextView signin = findViewById(R.id.header_signin);
        signin.setVisibility(signedIn ? View.GONE : View.VISIBLE);
        signin.setOnClickListener(v -> startActivity(new Intent(this, SignInActivity.class)));
        findViewById(R.id.menu_toggle).setOnClickListener(v -> {
            if (menuOpen) closeMenu(); else openMenu();
        });

        GridLayout links = findViewById(R.id.nav_links);
        String[][] items = {
            {"designs", getString(R.string.landing_designs)}, {"features", getString(R.string.landing_features)},
            {"how", getString(R.string.landing_how)}, {"faqs", getString(R.string.landing_faqs)},
            {"contact", getString(R.string.landing_contact)},
        };
        for (String[] item : items) {
            TextView link = new TextView(this);
            link.setText(item[1]);
            link.setTextColor(getColor(R.color.white));
            link.setTextSize(14.4f);
            link.setTypeface(getResources().getFont(R.font.inter_bold));
            link.setGravity(Gravity.CENTER_VERTICAL);
            link.setMinHeight(Images.dp(this, 44));
            link.setPadding(Images.dp(this, 2), 0, Images.dp(this, 2), 0);
            link.setBackgroundResource(R.drawable.btn_text_ripple_light);
            GridLayout.LayoutParams params = new GridLayout.LayoutParams(GridLayout.spec(GridLayout.UNDEFINED), GridLayout.spec(GridLayout.UNDEFINED, 1f));
            params.width = 0;
            link.setLayoutParams(params);
            link.setOnClickListener(v -> {
                closeMenu();
                scrollToSection(item[0], true);
            });
            links.addView(link);
        }
        bindStart(findViewById(R.id.nav_start), signedIn ? R.string.landing_events : R.string.landing_register, true);
    }

    private void openMenu() {
        menuOpen = true;
        View nav = findViewById(R.id.site_nav);
        ImageView toggle = findViewById(R.id.menu_toggle);
        toggle.setImageResource(R.drawable.ic_close);
        toggle.setContentDescription(getString(R.string.landing_close));
        nav.setVisibility(View.VISIBLE);
        if (motion) {
            nav.setAlpha(0f);
            nav.setTranslationY(-Images.dp(this, 8));
            nav.animate().alpha(1f).translationY(0f).setDuration(200).setInterpolator(new DecelerateInterpolator()).start();
        }
    }

    private void closeMenu() {
        if (!menuOpen) return;
        menuOpen = false;
        View nav = findViewById(R.id.site_nav);
        ImageView toggle = findViewById(R.id.menu_toggle);
        toggle.setImageResource(R.drawable.ic_menu);
        toggle.setContentDescription(getString(R.string.landing_menu));
        if (motion) {
            nav.animate().alpha(0f).setDuration(150).withEndAction(() -> nav.setVisibility(View.GONE)).start();
        } else {
            nav.setVisibility(View.GONE);
        }
    }

    @Override
    public void onBackPressed() {
        if (menuOpen) {
            closeMenu();
            return;
        }
        super.onBackPressed();
    }

    private void scrollToSection(String section, boolean smooth) {
        int id;
        switch (section) {
            case "designs": id = R.id.designs; break;
            case "features": id = R.id.features; break;
            case "how": id = R.id.how; break;
            case "faqs": id = R.id.faqs; break;
            case "contact": id = R.id.contact; break;
            case "product-preview": id = R.id.demo; break;
            default: return;
        }
        View target = findViewById(id);
        reveal(target, false);
        int y = Math.max(0, target.getTop() - Images.dp(this, 12));
        if (smooth && motion) scroll.smoothScrollTo(0, y); else scroll.scrollTo(0, y);
    }

    /** Create Account for visitors, My Events once signed in (same as the website). */
    private void bindStart(TextView button, int label, boolean icon) {
        button.setText(label);
        if (icon) {
            button.setCompoundDrawablesRelativeWithIntrinsicBounds(R.drawable.ic_account, 0, 0, 0);
            sizeCompound(button, 18);
            centerIcon(button);
        }
        button.setOnClickListener(v -> {
            closeMenu();
            if (signedIn) {
                startActivity(new Intent(this, MyEventsActivity.class));
            } else {
                startActivity(new Intent(this, RegisterActivity.class));
            }
        });
    }

    private void sizeCompound(TextView view, float dp) {
        android.graphics.drawable.Drawable[] drawables = view.getCompoundDrawablesRelative();
        int size = Images.dp(this, dp);
        for (android.graphics.drawable.Drawable drawable : drawables) {
            if (drawable != null) drawable.setBounds(0, 0, size, size);
        }
        view.setCompoundDrawablesRelative(drawables[0], drawables[1], drawables[2], drawables[3]);
    }

    // ---- Hero -------------------------------------------------------------------

    private void bindHero() {
        // .hero { border-radius: 0 0 2rem 2rem; overflow: hidden } clips the photo too.
        findViewById(R.id.hero).setClipToOutline(true);
        GridLayout benefits = findViewById(R.id.hero_benefits);
        int[][] items = {{R.drawable.ic_edit, R.string.landing_beautiful}, {R.drawable.ic_guests, R.string.landing_manage},
            {R.drawable.ic_qr, R.string.landing_qr}, {R.drawable.ic_send, R.string.landing_share}};
        int gap = Images.dp(this, 7.2f);
        for (int i = 0; i < items.length; i++) {
            TextView pill = (TextView) getLayoutInflater().inflate(R.layout.item_benefit, benefits, false);
            pill.setText(items[i][1]);
            pill.setCompoundDrawablesRelativeWithIntrinsicBounds(items[i][0], 0, 0, 0);
            sizeCompound(pill, 18.4f);
            GridLayout.LayoutParams params = new GridLayout.LayoutParams(GridLayout.spec(i / 2), GridLayout.spec(i % 2, 1f));
            params.width = 0;
            params.setMargins(i % 2 == 0 ? 0 : gap / 2, i < 2 ? 0 : gap, i % 2 == 0 ? gap / 2 : 0, 0);
            params.setGravity(Gravity.FILL);
            benefits.addView(pill, params);
        }

        TextView start = findViewById(R.id.hero_start);
        bindStart(start, signedIn ? R.string.landing_events : R.string.landing_register, true);
        TextView watch = findViewById(R.id.hero_watch);
        watch.setCompoundDrawablesRelativeWithIntrinsicBounds(R.drawable.ic_play, 0, 0, 0);
        sizeCompound(watch, 21.6f);
        centerIcon(watch);
        watch.setOnClickListener(v -> {
            scrollToSection("product-preview", true);
            if (motion) startDemo();
        });

        ImageView photo = findViewById(R.id.hero_image);
        int width = getResources().getDisplayMetrics().widthPixels;
        Images.into(photo, width > 900 ? "hero-1360.webp" : "hero-720.webp", width, bitmap -> cropHero(photo));
        photo.addOnLayoutChangeListener((v, l, t, r, b, ol, ot, or, ob) -> {
            if (photo.getDrawable() != null) cropHero(photo);
        });

        if (motion) {
            // .hero-copy > * { animation: enter .56s ease-out both } with staggered delays.
            ViewGroup copy = findViewById(R.id.hero_copy);
            for (int i = 0; i < copy.getChildCount(); i++) {
                View child = copy.getChildAt(i);
                child.setAlpha(0f);
                child.setTranslationY(Images.dp(this, 11));
                child.animate().alpha(1f).translationY(0f).setStartDelay(80L * i).setDuration(560)
                    .setInterpolator(new DecelerateInterpolator()).start();
            }
            // .hero-image img { animation: photo-enter 1.1s }: settle from a slight zoom.
            photo.setScaleX(1.035f);
            photo.setScaleY(1.035f);
            photo.animate().scaleX(1f).scaleY(1f).setDuration(1100).setInterpolator(new DecelerateInterpolator()).start();
        }
    }

    /** object-fit: cover; object-position: 50% 46%. */
    private void cropHero(ImageView view) {
        if (view.getDrawable() == null || view.getWidth() == 0) return;
        float bw = view.getDrawable().getIntrinsicWidth();
        float bh = view.getDrawable().getIntrinsicHeight();
        float vw = view.getWidth();
        float vh = view.getHeight();
        float scale = Math.max(vw / bw, vh / bh);
        Matrix matrix = new Matrix();
        matrix.setScale(scale, scale);
        matrix.postTranslate((vw - bw * scale) * 0.5f, (vh - bh * scale) * 0.46f);
        view.setImageMatrix(matrix);
    }

    private void bindOccasions() {
        ViewGroup bar = findViewById(R.id.occasions);
        int[][] items = {{R.drawable.ic_weddings, R.string.landing_weddings}, {R.drawable.ic_send_offs, R.string.landing_send_offs},
            {R.drawable.ic_kitchen, R.string.landing_kitchen}, {R.drawable.ic_corporate, R.string.landing_corporate},
            {R.drawable.ic_anniversary, R.string.landing_anniversary}};
        for (int[] item : items) {
            TextView view = (TextView) getLayoutInflater().inflate(R.layout.item_occasion, bar, false);
            view.setText(item[1]);
            view.setCompoundDrawablesRelativeWithIntrinsicBounds(item[0], 0, 0, 0);
            sizeCompound(view, 21.6f);
            bar.addView(view);
        }
    }

    // ---- Gallery ------------------------------------------------------------------

    private void bindGallery() {
        galleryScroll = findViewById(R.id.gallery_scroll);
        galleryTrack = findViewById(R.id.gallery_track);
        galleryCount = findViewById(R.id.gallery_count);
        galleryCount.setText(getString(R.string.landing_design_total, String.valueOf(Designs.CARDS.length)));

        int screen = getResources().getDisplayMetrics().widthPixels;
        int wrap = screen - Images.dp(this, 32.8f);
        int gap = Images.dp(this, 12);
        int cardWidth = Math.round((wrap - Images.dp(this, 24)) / 2.38f);
        int imageHeight = Images.dp(this, 197);
        for (int i = 0; i < Designs.CARDS.length; i++) {
            View card = buildCard(galleryTrack, i, cardWidth, imageHeight);
            LinearLayout.LayoutParams params = (LinearLayout.LayoutParams) card.getLayoutParams();
            params.width = cardWidth;
            params.setMarginEnd(i == Designs.CARDS.length - 1 ? 0 : gap);
            galleryTrack.addView(card, params);
        }
        galleryScroll.setOnScrollChangeListener((v, x, y, ox, oy) -> updateGalleryCount());
        galleryScroll.post(this::updateGalleryCount);
        galleryScroll.setOnTouchListener((v, event) -> {
            if (event.getActionMasked() == MotionEvent.ACTION_DOWN) {
                galleryTouched = true;
                handler.removeCallbacks(galleryTick);
                galleryScheduled = false;
            }
            return false;
        });

        TextView toggle = findViewById(R.id.gallery_toggle);
        toggle.setOnClickListener(v -> setGalleryAll(!galleryAll));
        TextView upload = findViewById(R.id.gallery_upload);
        sizeCompound(upload, 15.2f);
        upload.setOnClickListener(v -> {
            if (signedIn) {
                startActivity(new Intent(this, ArtworkActivity.class));
            } else {
                startActivity(new Intent(this, RegisterActivity.class).putExtra(EXTRA_DESIGN, Designs.OWN));
            }
        });
    }

    private View buildCard(ViewGroup parent, int index, int width, int imageHeight) {
        Designs.Card design = Designs.CARDS[index];
        View card = LayoutInflater.from(this).inflate(R.layout.item_gallery_card, parent, false);
        FrameLayout frame = card.findViewById(R.id.card_frame);
        frame.getLayoutParams().height = imageHeight;
        ImageView image = card.findViewById(R.id.card_image);
        image.setMaxWidth(width);
        image.setMaxHeight(imageHeight - Images.dp(this, 6));
        image.setClipToOutline(true);
        image.setContentDescription(getString(R.string.landing_preview, design.name));
        Images.into(image, design.thumb(), Math.max(width, imageHeight));
        frame.setContentDescription(getString(R.string.landing_preview, design.name));
        frame.setOnClickListener(v -> openPreview(index));
        TextView use = card.findViewById(R.id.card_use);
        use.setContentDescription(getString(R.string.landing_use) + " · " + design.name);
        use.setOnClickListener(v -> choose(design.slug));
        return card;
    }

    private void setGalleryAll(boolean all) {
        galleryAll = all;
        ((TextView) findViewById(R.id.gallery_toggle)).setText(all ? R.string.landing_carousel : R.string.landing_all);
        findViewById(R.id.gallery_toolbar).setVisibility(all ? View.GONE : View.VISIBLE);
        galleryScroll.setVisibility(all ? View.GONE : View.VISIBLE);
        GridLayout grid = findViewById(R.id.gallery_grid);
        if (all && grid.getChildCount() == 0) {
            int wrap = getResources().getDisplayMetrics().widthPixels - Images.dp(this, 32.8f);
            int columnGap = Images.dp(this, 12);
            int cardWidth = (wrap - columnGap) / 2;
            int imageHeight = Images.dp(this, 201);
            for (int i = 0; i < Designs.CARDS.length; i++) {
                View card = buildCard(grid, i, cardWidth, imageHeight);
                GridLayout.LayoutParams params = new GridLayout.LayoutParams(GridLayout.spec(i / 2), GridLayout.spec(i % 2, 1f));
                params.width = 0;
                params.setMargins(i % 2 == 0 ? 0 : columnGap / 2, i < 2 ? 0 : Images.dp(this, 20), i % 2 == 0 ? columnGap / 2 : 0, 0);
                grid.addView(card, params);
            }
        }
        grid.setVisibility(all ? View.VISIBLE : View.GONE);
        if (motion && all) {
            grid.setAlpha(0f);
            grid.animate().alpha(1f).setDuration(250).start();
        }
        scrollToSection("designs", true);
        scheduleGallery();
    }

    /** "Designs 1–2 of 27": the cards whose centres are inside the track. */
    private void updateGalleryCount() {
        int left = galleryScroll.getScrollX();
        int right = left + galleryScroll.getWidth() - galleryScroll.getPaddingEnd();
        int first = -1;
        int last = -1;
        for (int i = 0; i < galleryTrack.getChildCount(); i++) {
            View card = galleryTrack.getChildAt(i);
            int centre = card.getLeft() + card.getWidth() / 2 + galleryScroll.getPaddingStart();
            if (centre >= left && centre <= right) {
                if (first < 0) first = i + 1;
                last = i + 1;
            }
        }
        if (first < 0) return;
        String range = first == last ? String.valueOf(first) : first + "–" + last;
        String label = getString(R.string.landing_design_range, range, String.valueOf(Designs.CARDS.length));
        if (!label.contentEquals(galleryCount.getText())) {
            galleryCount.setText(label);
        }
    }

    private final Runnable galleryTick = new Runnable() {
        @Override
        public void run() {
            galleryScheduled = false;
            if (!galleryCanAdvance()) return;
            View first = galleryTrack.getChildAt(0);
            View second = galleryTrack.getChildAt(1);
            int step = second.getLeft() - first.getLeft();
            int end = galleryTrack.getWidth() - (galleryScroll.getWidth() - galleryScroll.getPaddingStart() - galleryScroll.getPaddingEnd());
            int x = galleryScroll.getScrollX();
            int next = x + step <= end ? x + step : (x < end - 2 ? end : 0);
            galleryScroll.smoothScrollTo(next, 0);
            galleryScheduled = true;
            handler.postDelayed(this, GALLERY_INTERVAL);
        }
    };

    /** The website advances the carousel only while it is on screen and untouched. */
    private boolean galleryCanAdvance() {
        return motion && resumed && !galleryAll && !galleryTouched && galleryInView() && galleryTrack.getChildCount() > 1;
    }

    private void scheduleGallery() {
        handler.removeCallbacks(galleryTick);
        galleryScheduled = galleryTrack != null && galleryCanAdvance();
        if (galleryScheduled) {
            handler.postDelayed(galleryTick, GALLERY_INTERVAL);
        }
    }

    private boolean galleryInView() {
        if (galleryScroll == null || galleryScroll.getHeight() == 0) return false;
        int[] location = new int[2];
        galleryScroll.getLocationOnScreen(location);
        int[] scrollLocation = new int[2];
        scroll.getLocationOnScreen(scrollLocation);
        int top = Math.max(location[1], scrollLocation[1]);
        int bottom = Math.min(location[1] + galleryScroll.getHeight(), scrollLocation[1] + scroll.getHeight());
        return bottom - top >= galleryScroll.getHeight() / 2;
    }

    private void openPreview(int index) {
        startActivity(new Intent(this, DesignPreviewActivity.class).putExtra(DesignPreviewActivity.EXTRA_INDEX, index));
    }

    /** "Use This Design": sign-up with the design, or save it to the account and open My Events. */
    void choose(String slug) {
        if (!signedIn) {
            startActivity(new Intent(this, RegisterActivity.class).putExtra(EXTRA_DESIGN, slug));
            return;
        }
        chooseSignedIn(this, slug);
    }

    static void chooseSignedIn(BaseActivity activity, String slug) {
        String token = SessionStore.token(activity);
        if (token == null) {
            activity.sessionEnded();
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("design", slug);
        } catch (JSONException ignored) {
            // A plain string cannot fail.
        }
        ApiClient.post(activity, "api/v1/customer/design", body, token, result -> {
            if (result.unauthenticated()) {
                activity.sessionEnded();
                return;
            }
            if (!result.ok()) {
                String message = result.fieldError("design");
                Toast.makeText(activity, message != null ? message
                    : activity.failureMessage(result, R.string.login_throttled, R.string.login_throttled_generic, R.string.app_server_error), Toast.LENGTH_LONG).show();
                return;
            }
            SessionStore.updateUser(activity, result.data().optJSONObject("user"));
            activity.startActivity(new Intent(activity, MyEventsActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK));
            activity.finish();
        });
    }

    // ---- Features, steps -----------------------------------------------------------

    private void bindFeatures() {
        ViewGroup strip = findViewById(R.id.features);
        for (int i = 0; i < 3; i++) {
            View article = getLayoutInflater().inflate(R.layout.item_feature, strip, false);
            ((ImageView) article.findViewById(R.id.feature_icon)).setImageResource(FEATURE_ICONS[i]);
            ((TextView) article.findViewById(R.id.feature_title)).setText(FEATURES[i][0]);
            ((TextView) article.findViewById(R.id.feature_body)).setText(FEATURES[i][1]);
            strip.addView(article);
        }
    }

    private void bindSteps() {
        ViewGroup list = findViewById(R.id.how_steps);
        for (int i = 0; i < STEPS.length; i++) {
            View step = getLayoutInflater().inflate(R.layout.item_step, list, false);
            ((TextView) step.findViewById(R.id.step_number)).setText(String.valueOf(i + 1));
            ((ImageView) step.findViewById(R.id.step_icon)).setImageResource(STEP_ICONS[i]);
            ((TextView) step.findViewById(R.id.step_title)).setText(STEPS[i][0]);
            ((TextView) step.findViewById(R.id.step_body)).setText(STEPS[i][1]);
            step.setContentDescription((i + 1) + ". " + getString(STEPS[i][0]) + ". " + getString(STEPS[i][1]));
            if (i > 0) ((LinearLayout.LayoutParams) step.getLayoutParams()).topMargin = Images.dp(this, 14.4f);
            list.addView(step);
        }
        bindStart(findViewById(R.id.how_start), signedIn ? R.string.landing_events : R.string.landing_start, false);
    }

    // ---- Product walkthrough ----------------------------------------------------------

    private void bindDemo() {
        ImageView art = findViewById(R.id.demo_image);
        art.setContentDescription(getString(R.string.landing_preview, "Amina & Juma"));
        art.setClipToOutline(true);
        art.setOutlineProvider(new android.view.ViewOutlineProvider() {
            @Override
            public void getOutline(View view, android.graphics.Outline outline) {
                outline.setRoundRect(0, 0, view.getWidth(), view.getHeight(), Images.dp(LandingActivity.this, 5.6f));
            }
        });
        Images.into(art, "designs/ivory-botanicals-thumb.webp", Images.dp(this, 300));
        ViewGroup items = findViewById(R.id.demo_items);
        for (int i = 0; i < FEATURES.length; i++) {
            View item = getLayoutInflater().inflate(R.layout.item_demo, items, false);
            ((ImageView) item.findViewById(R.id.demo_icon)).setImageResource(FEATURE_ICONS[i]);
            ((TextView) item.findViewById(R.id.demo_title)).setText(FEATURES[i][0]);
            ((TextView) item.findViewById(R.id.demo_body)).setText(FEATURES[i][1]);
            items.addView(item);
            demoItems.add(item);
        }
        findViewById(R.id.demo_toggle).setOnClickListener(v -> {
            if (demoRunning) {
                stopDemo();
                return;
            }
            if (demoSelected == FEATURES.length - 1) demoSelected = 0;
            startDemo();
        });
        stopDemo();
    }

    private final Runnable demoTick = new Runnable() {
        @Override
        public void run() {
            demoSelected = (demoSelected + 1) % FEATURES.length;
            showDemo();
            if (demoSelected == FEATURES.length - 1) {
                stopDemo();
            } else {
                handler.postDelayed(this, DEMO_INTERVAL);
            }
        }
    };

    private void startDemo() {
        if (demoRunning) return;
        demoRunning = true;
        ((ImageView) findViewById(R.id.demo_toggle_icon)).setImageResource(R.drawable.ic_close);
        ((TextView) findViewById(R.id.demo_toggle_label)).setText(R.string.landing_demo_pause);
        findViewById(R.id.demo_toggle).setContentDescription(getString(R.string.landing_demo_pause));
        showDemo();
        handler.postDelayed(demoTick, DEMO_INTERVAL);
    }

    private void stopDemo() {
        demoRunning = false;
        handler.removeCallbacks(demoTick);
        ((ImageView) findViewById(R.id.demo_toggle_icon)).setImageResource(R.drawable.ic_play);
        ((TextView) findViewById(R.id.demo_toggle_label)).setText(R.string.landing_demo_play);
        findViewById(R.id.demo_toggle).setContentDescription(getString(R.string.landing_demo_play));
    }

    private void showDemo() {
        for (int i = 0; i < demoItems.size(); i++) {
            demoItems.get(i).setBackgroundResource(i == demoSelected ? R.drawable.bg_demo_item_current : R.drawable.bg_demo_item);
        }
        View screen = findViewById(R.id.demo_screen);
        ((ImageView) findViewById(R.id.demo_screen_icon)).setImageResource(FEATURE_ICONS[demoSelected]);
        ((TextView) findViewById(R.id.demo_screen_title)).setText(FEATURES[demoSelected][0]);
        ((TextView) findViewById(R.id.demo_label_1)).setText(DEMO_STATES[demoSelected][0]);
        ((TextView) findViewById(R.id.demo_value_1)).setText(DEMO_STATES[demoSelected][1]);
        ((TextView) findViewById(R.id.demo_label_2)).setText(DEMO_STATES[demoSelected][2]);
        ((TextView) findViewById(R.id.demo_value_2)).setText(DEMO_STATES[demoSelected][3]);
        boolean editing = demoSelected == 0;
        FrameLayout.LayoutParams params = (FrameLayout.LayoutParams) screen.getLayoutParams();
        params.gravity = editing ? Gravity.BOTTOM | Gravity.CENTER_HORIZONTAL : Gravity.CENTER;
        screen.setLayoutParams(params);
        findViewById(R.id.demo_image).setForeground(editing ? getDrawable(R.drawable.bg_demo_editing) : null);
        screen.setVisibility(View.VISIBLE);
        screen.setContentDescription(getString(FEATURES[demoSelected][0]) + ". " + getString(DEMO_STATES[demoSelected][0]) + ": "
            + getString(DEMO_STATES[demoSelected][1]) + ". " + getString(DEMO_STATES[demoSelected][2]) + ": " + getString(DEMO_STATES[demoSelected][3]));
        if (motion) {
            // .demo-screen { animation: enter .38s ease both }
            screen.setAlpha(0f);
            screen.setTranslationY(Images.dp(this, 11));
            screen.animate().alpha(1f).translationY(0f).setDuration(380).start();
        }
    }

    // ---- FAQs, pricing, footer ------------------------------------------------------------

    private void bindFaqs() {
        ViewGroup list = findViewById(R.id.faq_list);
        for (int[] question : QUESTIONS) {
            View item = getLayoutInflater().inflate(R.layout.item_faq, list, false);
            TextView title = item.findViewById(R.id.faq_question);
            TextView answer = item.findViewById(R.id.faq_answer);
            View plus = item.findViewById(R.id.faq_plus);
            View summary = item.findViewById(R.id.faq_summary);
            title.setText(question[0]);
            answer.setText(question[1]);
            summary.setContentDescription(getString(question[0]));
            summary.setOnClickListener(v -> toggleFaq(summary, answer, plus));
            list.addView(item);
        }
    }

    private void toggleFaq(View summary, TextView answer, View plus) {
        boolean open = answer.getVisibility() != View.VISIBLE;
        answer.setVisibility(open ? View.VISIBLE : View.GONE);
        summary.setActivated(open);
        if (motion) {
            plus.animate().rotation(open ? 45f : 0f).setDuration(200).start();
            if (open) {
                answer.setAlpha(0f);
                answer.setTranslationY(Images.dp(this, 11));
                answer.animate().alpha(1f).translationY(0f).setDuration(230).start();
            }
        } else {
            plus.setRotation(open ? 45f : 0f);
        }
        if (open) answer.announceForAccessibility(answer.getText());
    }

    private void bindPricing() {
        ViewGroup list = findViewById(R.id.pricing_items);
        for (int item : PRICING) {
            View row = getLayoutInflater().inflate(R.layout.item_pricing, list, false);
            ((TextView) row.findViewById(R.id.pricing_item)).setText(item);
            list.addView(row);
        }
        TextView action = findViewById(R.id.pricing_action);
        String email = BuildConfig.SUPPORT_EMAIL;
        if (!email.isEmpty()) {
            action.setText(R.string.landing_pricing_contact);
            action.setOnClickListener(v -> mail(email, getString(R.string.landing_pricing_email_subject)));
        } else {
            action.setText(R.string.landing_pricing_browse);
            action.setOnClickListener(v -> scrollToSection("designs", true));
        }
        bindStart(findViewById(R.id.closing_start), signedIn ? R.string.landing_events : R.string.landing_create_invitation, false);
    }

    private void bindFooter() {
        ((TextView) findViewById(R.id.footer_wordmark)).setText(SignInActivity.wordmark(getColor(R.color.bright)));
        TextView contact = findViewById(R.id.footer_contact);
        String email = BuildConfig.SUPPORT_EMAIL;
        if (!email.isEmpty()) {
            contact.setText(email);
            underline(contact);
            contact.setOnClickListener(v -> mail(email, null));
        } else {
            contact.setText(R.string.landing_contact_body);
        }
        ViewGroup links = findViewById(R.id.footer_links);
        Object[][] items = {
            {R.string.landing_designs, (View.OnClickListener) v -> scrollToSection("designs", true)},
            {R.string.landing_faqs, (View.OnClickListener) v -> scrollToSection("faqs", true)},
            {R.string.landing_privacy, (View.OnClickListener) v -> openWebsite("privacy")},
            {R.string.landing_terms, (View.OnClickListener) v -> openWebsite("terms")},
        };
        for (Object[] item : items) {
            TextView link = new TextView(this);
            link.setText((Integer) item[0]);
            link.setTextColor(getColor(R.color.footer_text));
            link.setTextSize(16f);
            link.setTypeface(getResources().getFont(R.font.inter_regular));
            link.setMinHeight(Images.dp(this, 44));
            link.setGravity(Gravity.CENTER_VERTICAL);
            link.setBackgroundResource(R.drawable.btn_text_ripple_light);
            underline(link);
            link.setOnClickListener((View.OnClickListener) item[1]);
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            params.setMarginEnd(Images.dp(this, 12.8f));
            links.addView(link, params);
        }
    }

    private void mail(String email, String subject) {
        Intent intent = new Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:" + email));
        if (subject != null) intent.putExtra(Intent.EXTRA_SUBJECT, subject);
        try {
            startActivity(intent);
        } catch (ActivityNotFoundException e) {
            Toast.makeText(this, R.string.app_open_browser_failed, Toast.LENGTH_LONG).show();
        }
    }

    // ---- Scroll reveal ------------------------------------------------------------------

    /** .will-reveal: sections fade and rise in once 8% of them is on screen. */
    private void bindReveals(boolean fresh) {
        ViewGroup content = findViewById(R.id.content);
        for (int i = 0; i < content.getChildCount(); i++) {
            View child = content.getChildAt(i);
            if ("reveal".equals(child.getTag())) {
                reveals.add(child);
                if (motion && fresh) {
                    child.setAlpha(0f);
                    child.setTranslationY(Images.dp(this, 12.8f));
                }
            }
        }
        scroll.setOnScrollChangeListener((v, x, y, ox, oy) -> {
            checkReveals();
            if (!galleryInView()) {
                galleryTouched = false;
            }
            scheduleGalleryIfIdle();
        });
        scroll.post(this::checkReveals);
    }

    private void scheduleGalleryIfIdle() {
        if (galleryCanAdvance()) {
            if (!galleryScheduled) scheduleGallery();
        } else if (galleryScheduled) {
            handler.removeCallbacks(galleryTick);
            galleryScheduled = false;
        }
    }

    private void checkReveals() {
        int viewportBottom = scroll.getScrollY() + scroll.getHeight();
        for (View view : new ArrayList<>(reveals)) {
            int visible = viewportBottom - view.getTop();
            if (visible >= view.getHeight() * 0.08f) {
                reveal(view, true);
            }
        }
    }

    private void reveal(View view, boolean animate) {
        if (!reveals.remove(view)) return;
        if (motion && animate) {
            view.animate().alpha(1f).translationY(0f).setDuration(420).setInterpolator(new DecelerateInterpolator()).start();
        } else {
            view.setAlpha(1f);
            view.setTranslationY(0f);
        }
    }

}
