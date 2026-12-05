package com.pangaevents.app;

import android.content.Context;
import android.content.res.AssetManager;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.os.Handler;
import android.os.Looper;
import android.util.LruCache;
import android.widget.ImageView;

import java.io.IOException;
import java.io.InputStream;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** Decodes the bundled website artwork at the size it is shown, off the main thread. */
public final class Images {
    public interface Loaded {
        void loaded(Bitmap bitmap);
    }

    private static final ExecutorService DECODER = Executors.newFixedThreadPool(3);
    private static final Handler MAIN = new Handler(Looper.getMainLooper());
    private static final LruCache<String, Bitmap> CACHE = new LruCache<String, Bitmap>((int) (Runtime.getRuntime().maxMemory() / 8)) {
        @Override
        protected int sizeOf(String key, Bitmap value) {
            return value.getByteCount();
        }
    };

    private Images() {}

    /** Loads an asset into the view, sampled so its longest needed side is about maxSidePx. */
    public static void into(ImageView view, String asset, int maxSidePx) {
        into(view, asset, maxSidePx, null);
    }

    public static void into(ImageView view, String asset, int maxSidePx, Loaded loaded) {
        String key = asset + "@" + maxSidePx;
        view.setTag(R.id.image_request, key);
        Bitmap cached = CACHE.get(key);
        if (cached != null) {
            view.setImageBitmap(cached);
            if (loaded != null) {
                loaded.loaded(cached);
            }
            return;
        }
        AssetManager assets = view.getContext().getApplicationContext().getAssets();
        DECODER.execute(() -> {
            Bitmap bitmap = decode(assets, asset, maxSidePx);
            if (bitmap != null) {
                CACHE.put(key, bitmap);
            }
            MAIN.post(() -> {
                if (key.equals(view.getTag(R.id.image_request)) && bitmap != null) {
                    view.setImageBitmap(bitmap);
                    if (loaded != null) {
                        loaded.loaded(bitmap);
                    }
                }
            });
        });
    }

    static Bitmap decode(AssetManager assets, String asset, int maxSidePx) {
        try {
            BitmapFactory.Options bounds = new BitmapFactory.Options();
            bounds.inJustDecodeBounds = true;
            try (InputStream in = assets.open(asset)) {
                BitmapFactory.decodeStream(in, null, bounds);
            }
            BitmapFactory.Options options = new BitmapFactory.Options();
            options.inSampleSize = sampleSize(bounds.outWidth, bounds.outHeight, maxSidePx);
            try (InputStream in = assets.open(asset)) {
                return BitmapFactory.decodeStream(in, null, options);
            }
        } catch (IOException | OutOfMemoryError e) {
            return null;
        }
    }

    static int sampleSize(int width, int height, int maxSidePx) {
        int sample = 1;
        int longest = Math.max(width, height);
        while (maxSidePx > 0 && longest / (sample * 2) >= maxSidePx) {
            sample *= 2;
        }
        return sample;
    }

    public static int dp(Context context, float dp) {
        return Math.round(dp * context.getResources().getDisplayMetrics().density);
    }
}
