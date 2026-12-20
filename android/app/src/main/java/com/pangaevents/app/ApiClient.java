package com.pangaevents.app;

import android.content.ContentResolver;
import android.content.Context;
import android.net.Uri;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Minimal JSON client for the shared Laravel backend's /api/v1/customer endpoints.
 * Every call runs off the main thread and reports back on it.
 */
public final class ApiClient {
    public interface Callback {
        void done(Result result);
    }

    /** One API answer. status 0 means the server could not be reached. */
    public static final class Result {
        public final int status;
        public final JSONObject body;
        public final int retryAfterSeconds;

        Result(int status, JSONObject body, int retryAfterSeconds) {
            this.status = status;
            this.body = body == null ? new JSONObject() : body;
            this.retryAfterSeconds = retryAfterSeconds;
        }

        public boolean ok() { return status >= 200 && status < 300; }
        public boolean networkFailure() { return status == 0; }
        public boolean unauthenticated() { return status == 401; }
        public boolean throttled() { return status == 429; }
        public boolean serverError() { return status >= 500; }

        public JSONObject data() {
            JSONObject data = body.optJSONObject("data");
            return data == null ? new JSONObject() : data;
        }

        public String message() {
            return body.optString("message", "");
        }

        /** First validation message for a field, or null. */
        public String fieldError(String field) {
            JSONObject errors = body.optJSONObject("errors");
            JSONArray list = errors == null ? null : errors.optJSONArray(field);
            return list == null || list.length() == 0 ? null : list.optString(0, null);
        }

        public boolean hasFieldErrors() {
            JSONObject errors = body.optJSONObject("errors");
            return errors != null && errors.length() > 0;
        }
    }

    private static final ExecutorService EXECUTOR = Executors.newCachedThreadPool();
    private static final Handler MAIN = new Handler(Looper.getMainLooper());
    private static final int CONNECT_TIMEOUT = 15000;
    private static final int READ_TIMEOUT = 30000;

    private ApiClient() {}

    public static void get(Context context, String path, String token, Callback callback) {
        run(context, "GET", path, null, token, callback);
    }

    public static void post(Context context, String path, JSONObject body, String token, Callback callback) {
        run(context, "POST", path, body == null ? new JSONObject() : body, token, callback);
    }

    public static void put(Context context, String path, JSONObject body, String token, Callback callback) {
        run(context, "PUT", path, body == null ? new JSONObject() : body, token, callback);
    }

    public static void delete(Context context, String path, JSONObject body, String token, Callback callback) {
        run(context, "DELETE", path, body == null ? new JSONObject() : body, token, callback);
    }

    private static void run(Context context, String method, String path, JSONObject body, String token, Callback callback) {
        final String language = Lang.current(context);
        EXECUTOR.execute(() -> {
            Result result;
            HttpURLConnection connection = null;
            try {
                connection = open(path, method, token, language);
                if (body != null) {
                    body.put("language", language);
                    byte[] bytes = body.toString().getBytes(StandardCharsets.UTF_8);
                    connection.setDoOutput(true);
                    connection.setRequestProperty("Content-Type", "application/json; charset=utf-8");
                    connection.setFixedLengthStreamingMode(bytes.length);
                    try (OutputStream out = connection.getOutputStream()) {
                        out.write(bytes);
                    }
                }
                result = read(connection);
            } catch (IOException | JSONException e) {
                result = new Result(0, null, 0);
            } finally {
                if (connection != null) {
                    connection.disconnect();
                }
            }
            final Result answer = result;
            MAIN.post(() -> callback.done(answer));
        });
    }

    /** Multipart upload of one file field (the website's artwork form). */
    public static void upload(Context context, String path, String field, Uri file, String fileName, String mime, String token, Callback callback) {
        final String language = Lang.current(context);
        final ContentResolver resolver = context.getContentResolver();
        EXECUTOR.execute(() -> {
            Result result;
            HttpURLConnection connection = null;
            String boundary = "PangaEvents" + UUID.randomUUID().toString().replace("-", "");
            try (InputStream in = resolver.openInputStream(file)) {
                if (in == null) {
                    throw new IOException("unreadable file");
                }
                connection = open(path, "POST", token, language);
                connection.setDoOutput(true);
                connection.setChunkedStreamingMode(64 * 1024);
                connection.setRequestProperty("Content-Type", "multipart/form-data; boundary=" + boundary);
                try (OutputStream out = connection.getOutputStream()) {
                    String safeName = fileName == null ? "artwork" : fileName.replace("\"", "").replace("\r", "").replace("\n", "");
                    write(out, "--" + boundary + "\r\nContent-Disposition: form-data; name=\"language\"\r\n\r\n" + language + "\r\n");
                    write(out, "--" + boundary + "\r\nContent-Disposition: form-data; name=\"" + field + "\"; filename=\"" + safeName
                        + "\"\r\nContent-Type: " + (mime == null ? "application/octet-stream" : mime) + "\r\n\r\n");
                    byte[] buffer = new byte[16 * 1024];
                    int read;
                    while ((read = in.read(buffer)) != -1) {
                        out.write(buffer, 0, read);
                    }
                    write(out, "\r\n--" + boundary + "--\r\n");
                }
                result = read(connection);
            } catch (IOException | SecurityException | JSONException e) {
                result = new Result(0, null, 0);
            } finally {
                if (connection != null) {
                    connection.disconnect();
                }
            }
            final Result answer = result;
            MAIN.post(() -> callback.done(answer));
        });
    }

    private static HttpURLConnection open(String path, String method, String token, String language) throws IOException {
        HttpURLConnection connection = (HttpURLConnection) new URL(BuildConfig.API_BASE_URL + path).openConnection();
        connection.setRequestMethod(method);
        connection.setConnectTimeout(CONNECT_TIMEOUT);
        connection.setReadTimeout(READ_TIMEOUT);
        connection.setUseCaches(false);
        connection.setInstanceFollowRedirects(false);
        connection.setRequestProperty("Accept", "application/json");
        connection.setRequestProperty("X-App-Language", language);
        connection.setRequestProperty("User-Agent", "PangaEvents-Android/" + BuildConfig.VERSION_NAME + " (Android " + Build.VERSION.RELEASE + ")");
        if (token != null) {
            connection.setRequestProperty("Authorization", "Bearer " + token);
        }
        return connection;
    }

    private static Result read(HttpURLConnection connection) throws IOException, JSONException {
        int status = connection.getResponseCode();
        InputStream stream = status >= 400 ? connection.getErrorStream() : connection.getInputStream();
        String text = "";
        if (stream != null) {
            try (InputStream in = stream; ByteArrayOutputStream out = new ByteArrayOutputStream()) {
                byte[] buffer = new byte[8192];
                int read;
                while ((read = in.read(buffer)) != -1) {
                    out.write(buffer, 0, read);
                }
                text = out.toString("UTF-8");
            }
        }
        JSONObject body = null;
        if (!text.trim().isEmpty()) {
            try {
                body = new JSONObject(text);
            } catch (JSONException e) {
                // A non-JSON answer (proxy page, HTML error) is a server failure for the app.
                return new Result(status >= 500 ? status : 502, null, 0);
            }
        }
        int retryAfter = 0;
        String header = connection.getHeaderField("Retry-After");
        if (header != null) {
            try {
                retryAfter = Integer.parseInt(header.trim());
            } catch (NumberFormatException ignored) {
                retryAfter = 0;
            }
        }
        return new Result(status, body, retryAfter);
    }

    private static void write(OutputStream out, String text) throws IOException {
        out.write(text.getBytes(StandardCharsets.UTF_8));
    }
}
