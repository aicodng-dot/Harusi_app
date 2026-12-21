package com.pangaevents.app.card;

import android.content.Context;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Typeface;
import android.os.Handler;
import android.os.Looper;
import android.util.LruCache;
import android.widget.ImageView;

import com.pangaevents.app.BuildConfig;
import com.pangaevents.app.R;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URI;
import java.net.URL;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.HashSet;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Fonts and pictures a design needs, fetched from the shared backend and kept on the device:
 * the same font files the website and the guest-card renderer use, the templates' artwork,
 * and the event's private uploads (read with the customer's token).
 */
public final class CardAssets {
    public interface Ready {
        void ready();
    }

    /** One font file of the library with its line metrics. */
    public static final class Face {
        public final String file;
        public final String url;
        public final double asc;
        public final double desc;
        volatile Typeface typeface;
        volatile boolean failed;

        Face(JSONObject json) {
            file = json.optString("file");
            url = json.optString("url");
            asc = json.optDouble("asc", 0.8);
            desc = json.optDouble("desc", 0.2);
        }

        public Typeface typeface() {
            return typeface;
        }
    }

    public static final class Font {
        public final String key;
        public final String label;
        public final String kind;
        public final Map<String, Face> files = new LinkedHashMap<>();

        Font(JSONObject json) {
            key = json.optString("key");
            label = json.optString("label");
            kind = json.optString("kind");
            JSONObject files = json.optJSONObject("files");
            for (String weight : new String[] {"regular", "bold", "italic"}) {
                JSONObject face = files == null ? null : files.optJSONObject(weight);
                if (face != null) this.files.put(weight, new Face(face));
            }
        }

        public Face face(String weight) {
            Face face = files.get(weight);
            return face != null ? face : files.get("regular");
        }
    }

    /** A decoded picture with the size of the original file (it may be decoded smaller). */
    public static final class Picture {
        public final Bitmap bitmap;
        public final int width;
        public final int height;

        Picture(Bitmap bitmap, int width, int height) {
            this.bitmap = bitmap;
            this.width = width;
            this.height = height;
        }
    }

    private static final ExecutorService NETWORK = Executors.newFixedThreadPool(4);
    private static final Handler MAIN = new Handler(Looper.getMainLooper());
    private static final int MAX_SIDE = 2400;

    private final Context context;
    private final String token;
    private final int eventId;
    private final Map<String, Font> fonts = new LinkedHashMap<>();
    private final LruCache<String, Picture> pictures;
    private final Set<String> loading = new HashSet<>();
    private final Set<String> failedPictures = new HashSet<>();
    private final Map<String, List<Runnable>> waiting = new HashMap<>();
    private final List<Font> ordered = new ArrayList<>();
    private String assetBase = "";
    private String libraryVersion = "";
    private Ready onReady;

    public CardAssets(Context context, String token, int eventId) {
        this.context = context.getApplicationContext();
        this.token = token;
        this.eventId = eventId;
        int budget = (int) Math.min(Runtime.getRuntime().maxMemory() / 4, 160L * 1024 * 1024);
        pictures = new LruCache<String, Picture>(budget) {
            @Override
            protected int sizeOf(String key, Picture value) {
                return value.bitmap.getByteCount();
            }
        };
    }

    public void setOnReady(Ready ready) {
        onReady = ready;
    }

    public void library(JSONObject library) {
        assetBase = library.optString("asset_base");
        libraryVersion = library.optString("version");
        JSONArray list = library.optJSONArray("fonts");
        fonts.clear();
        ordered.clear();
        for (int i = 0; list != null && i < list.length(); i++) {
            JSONObject json = list.optJSONObject(i);
            if (json == null) continue;
            Font font = new Font(json);
            fonts.put(font.key, font);
            ordered.add(font);
        }
    }

    public List<Font> fonts() {
        return ordered;
    }

    public Font font(String key) {
        Font font = fonts.get(key);
        if (font == null) font = fonts.get("playfair");
        if (font == null && !ordered.isEmpty()) font = ordered.get(0);
        return font;
    }

    /** The face for an element, started loading if it is not on the device yet. */
    public Face face(String fontKey, String weight) {
        Font font = font(fontKey);
        if (font == null) return null;
        Face face = font.face(weight);
        if (face != null) load(face);
        return face;
    }

    public void load(Face face) {
        if (face.typeface != null || face.failed) return;
        String key = "font:" + face.file;
        synchronized (loading) {
            if (!loading.add(key)) return;
        }
        NETWORK.execute(() -> {
            File file = new File(new File(context.getFilesDir(), "card-fonts"), face.file + ".ttf");
            Typeface typeface = null;
            try {
                if (!file.isFile() || file.length() == 0) download(face.url, false, file);
                typeface = Typeface.createFromFile(file);
            } catch (IOException | RuntimeException e) {
                //noinspection ResultOfMethodCallIgnored
                file.delete();
            }
            final Typeface loaded = typeface;
            MAIN.post(() -> {
                synchronized (loading) {
                    loading.remove(key);
                }
                face.typeface = loaded;
                face.failed = loaded == null;
                finished(key);
            });
        });
    }

    /** URL of a picture a document uses: a template file, or a private upload of this event. */
    public String url(JSONObject doc, JSONObject src) {
        if (src == null) return null;
        if ("up".equals(src.optString("t"))) {
            return BuildConfig.API_BASE_URL + "api/v1/customer/events/" + eventId + "/card/photos/" + src.optString("id");
        }
        return local(assetBase + "/" + doc.optString("template") + "/" + src.optString("f", "background.jpg") + "?v=" + libraryVersion);
    }

    /** The picture if it is on hand; otherwise starts loading it and returns null. */
    public Picture picture(String url) {
        if (url == null) return null;
        Picture picture = pictures.get(url);
        if (picture != null) return picture;
        synchronized (failedPictures) {
            if (failedPictures.contains(url)) return null;
        }
        String key = "picture:" + url;
        synchronized (loading) {
            if (!loading.add(key)) return null;
        }
        boolean isPrivate = url.contains("/card/photos/");
        NETWORK.execute(() -> {
            Picture decoded = null;
            File file = cacheFile(url);
            try {
                if (!file.isFile() || file.length() == 0) download(url, isPrivate, file);
                decoded = decode(file, MAX_SIDE);
            } catch (IOException | OutOfMemoryError e) {
                //noinspection ResultOfMethodCallIgnored
                file.delete();
            }
            final Picture result = decoded;
            MAIN.post(() -> {
                synchronized (loading) {
                    loading.remove(key);
                }
                if (result != null) {
                    pictures.put(url, result);
                } else {
                    synchronized (failedPictures) {
                        failedPictures.add(url);
                    }
                }
                finished(key);
            });
        });
        return null;
    }

    public boolean failed(String url) {
        synchronized (failedPictures) {
            return failedPictures.contains(url);
        }
    }

    /** Runs then when the picture is decoded (or failed); at once if it is already here. */
    public void whenPicture(String url, Runnable then) {
        if (picture(url) != null || failed(url)) {
            then.run();
            return;
        }
        String key = "picture:" + url;
        List<Runnable> list = waiting.get(key);
        if (list == null) {
            list = new ArrayList<>();
            waiting.put(key, list);
        }
        list.add(then);
    }

    /** Thumbnail or preview of a template into an image view (cached on the device). */
    public void into(ImageView view, String absoluteUrl, int maxSide) {
        String url = local(absoluteUrl);
        view.setTag(R.id.image_request, url);
        Picture cached = pictures.get(url + "@" + maxSide);
        if (cached != null) {
            view.setImageBitmap(cached.bitmap);
            return;
        }
        view.setImageDrawable(null);
        NETWORK.execute(() -> {
            Picture decoded = null;
            File file = cacheFile(url);
            try {
                if (!file.isFile() || file.length() == 0) download(url, false, file);
                decoded = decode(file, maxSide);
            } catch (IOException | OutOfMemoryError e) {
                //noinspection ResultOfMethodCallIgnored
                file.delete();
            }
            final Picture result = decoded;
            MAIN.post(() -> {
                if (result == null) return;
                pictures.put(url + "@" + maxSide, result);
                if (url.equals(view.getTag(R.id.image_request))) view.setImageBitmap(result.bitmap);
            });
        });
    }

    private void finished(String key) {
        List<Runnable> list = waiting.remove(key);
        if (list != null) {
            for (Runnable runnable : list) runnable.run();
        }
        if (onReady != null) onReady.ready();
    }

    /** Server URLs carry the website's host; the app always talks to its own configured server. */
    public static String local(String absolute) {
        try {
            URI uri = new URI(absolute);
            String path = uri.getRawPath() == null ? "" : uri.getRawPath();
            String query = uri.getRawQuery() == null ? "" : "?" + uri.getRawQuery();
            return new URL(new URL(BuildConfig.API_BASE_URL), path + query).toString();
        } catch (Exception e) {
            return absolute;
        }
    }

    private File cacheFile(String url) {
        File dir = new File(context.getCacheDir(), "card-pictures");
        return new File(dir, Integer.toHexString(url.hashCode()) + "-" + Integer.toHexString(url.length()) + ".img");
    }

    private void download(String url, boolean withToken, File target) throws IOException {
        File dir = target.getParentFile();
        if (dir != null && !dir.isDirectory() && !dir.mkdirs()) throw new IOException("cache folder");
        HttpURLConnection connection = (HttpURLConnection) new URL(url).openConnection();
        try {
            connection.setConnectTimeout(15000);
            connection.setReadTimeout(30000);
            connection.setInstanceFollowRedirects(false);
            if (withToken && token != null) connection.setRequestProperty("Authorization", "Bearer " + token);
            if (connection.getResponseCode() != 200) throw new IOException("HTTP " + connection.getResponseCode());
            File partial = new File(target.getPath() + ".part");
            try (InputStream in = connection.getInputStream(); OutputStream out = new FileOutputStream(partial)) {
                byte[] buffer = new byte[16 * 1024];
                int read;
                while ((read = in.read(buffer)) != -1) out.write(buffer, 0, read);
            }
            if (!partial.renameTo(target)) throw new IOException("cache write");
        } finally {
            connection.disconnect();
        }
    }

    static Picture decode(File file, int maxSide) {
        BitmapFactory.Options bounds = new BitmapFactory.Options();
        bounds.inJustDecodeBounds = true;
        BitmapFactory.decodeFile(file.getPath(), bounds);
        if (bounds.outWidth <= 0 || bounds.outHeight <= 0) return null;
        BitmapFactory.Options options = new BitmapFactory.Options();
        int sample = 1;
        int longest = Math.max(bounds.outWidth, bounds.outHeight);
        while (longest / (sample * 2) >= maxSide) sample *= 2;
        options.inSampleSize = sample;
        Bitmap bitmap = BitmapFactory.decodeFile(file.getPath(), options);
        return bitmap == null ? null : new Picture(bitmap, bounds.outWidth, bounds.outHeight);
    }
}
