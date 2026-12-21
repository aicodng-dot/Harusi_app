package com.pangaevents.app.card;

import android.content.ContentResolver;
import android.content.Context;
import android.database.Cursor;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.Matrix;
import android.graphics.pdf.PdfRenderer;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.util.Arrays;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Customer pictures and PDFs for the editor (the Android mirror of resources/js/card/files.js):
 * proportions never change, small files are sent untouched, and a PDF becomes its first page.
 * The server checks the real file contents again before storing anything.
 */
public final class CardFiles {
    public static final long MAX_BYTES = 10L * 1024 * 1024;
    private static final String[] ACCEPTED = {"image/jpeg", "image/png", "image/webp"};
    private static final ExecutorService WORK = Executors.newSingleThreadExecutor();
    private static final Handler MAIN = new Handler(Looper.getMainLooper());

    private CardFiles() {}

    /** A file ready to upload. */
    public static final class Prepared {
        public final Uri uri;
        public final String name;
        public final String mime;
        public final int pages;

        Prepared(Uri uri, String name, String mime, int pages) {
            this.uri = uri;
            this.name = name;
            this.mime = mime;
            this.pages = pages;
        }
    }

    /** error is null on success, otherwise one of: type, size, dimensions, pdf. */
    public interface Done {
        void done(Prepared prepared, String error);
    }

    public static void prepareImage(Context context, Uri uri, int maxSide, Done done) {
        Context app = context.getApplicationContext();
        WORK.execute(() -> {
            Prepared prepared = null;
            String error;
            try {
                prepared = image(app, uri, maxSide);
                error = null;
            } catch (PrepareException e) {
                error = e.getMessage();
            }
            finish(done, prepared, error);
        });
    }

    /** Own design: an image (longest side up to 4096 px) or the first page of a PDF. */
    public static void prepareArtwork(Context context, Uri uri, Done done) {
        Context app = context.getApplicationContext();
        WORK.execute(() -> {
            Prepared prepared = null;
            String error;
            try {
                String mime = app.getContentResolver().getType(uri);
                String name = name(app, uri);
                boolean pdf = "application/pdf".equals(mime) || (name != null && name.toLowerCase(java.util.Locale.ROOT).endsWith(".pdf"));
                prepared = pdf ? pdf(app, uri, 2400) : image(app, uri, 4096);
                error = null;
            } catch (PrepareException e) {
                error = e.getMessage();
            }
            finish(done, prepared, error);
        });
    }

    private static void finish(Done done, Prepared prepared, String error) {
        MAIN.post(() -> done.done(prepared, error));
    }

    private static final class PrepareException extends Exception {
        PrepareException(String code) {
            super(code);
        }
    }

    private static Prepared image(Context context, Uri uri, int maxSide) throws PrepareException {
        ContentResolver resolver = context.getContentResolver();
        String mime = resolver.getType(uri);
        BitmapFactory.Options bounds = new BitmapFactory.Options();
        bounds.inJustDecodeBounds = true;
        try (InputStream in = resolver.openInputStream(uri)) {
            if (in == null) throw new PrepareException("type");
            BitmapFactory.decodeStream(in, null, bounds);
        } catch (IOException | SecurityException e) {
            throw new PrepareException("type");
        }
        int w = bounds.outWidth;
        int h = bounds.outHeight;
        if (w <= 0 || h <= 0) throw new PrepareException("type");
        if (Math.min(w, h) < 300) throw new PrepareException("dimensions");
        long size = size(context, uri);
        if (mime != null && Arrays.asList(ACCEPTED).contains(mime) && size > 0 && size <= MAX_BYTES && Math.max(w, h) <= maxSide) {
            return new Prepared(uri, name(context, uri), mime, 1);
        }
        double k = Math.min(1, maxSide / (double) Math.max(w, h));
        int tw = Math.max(1, (int) Math.round(w * k));
        int th = Math.max(1, (int) Math.round(h * k));
        BitmapFactory.Options options = new BitmapFactory.Options();
        int sample = 1;
        while (w / (sample * 2) >= tw && h / (sample * 2) >= th) sample *= 2;
        options.inSampleSize = sample;
        Bitmap decoded;
        try (InputStream in = resolver.openInputStream(uri)) {
            decoded = in == null ? null : BitmapFactory.decodeStream(in, null, options);
        } catch (IOException | SecurityException | OutOfMemoryError e) {
            decoded = null;
        }
        if (decoded == null) throw new PrepareException("type");
        Bitmap out = Bitmap.createBitmap(tw, th, Bitmap.Config.ARGB_8888);
        Canvas canvas = new Canvas(out);
        canvas.drawColor(Color.WHITE);
        Matrix matrix = new Matrix();
        matrix.setScale(tw / (float) decoded.getWidth(), th / (float) decoded.getHeight());
        canvas.drawBitmap(decoded, matrix, new android.graphics.Paint(android.graphics.Paint.FILTER_BITMAP_FLAG));
        decoded.recycle();
        return new Prepared(jpeg(context, out), "invitation.jpg", "image/jpeg", 1);
    }

    private static Prepared pdf(Context context, Uri uri, int side) throws PrepareException {
        File copy = new File(context.getCacheDir(), "card-upload.pdf");
        try (InputStream in = context.getContentResolver().openInputStream(uri); OutputStream out = new FileOutputStream(copy)) {
            if (in == null) throw new PrepareException("pdf");
            long total = 0;
            byte[] buffer = new byte[64 * 1024];
            int read;
            while ((read = in.read(buffer)) != -1) {
                total += read;
                if (total > 40L * 1024 * 1024) throw new PrepareException("size");
                out.write(buffer, 0, read);
            }
        } catch (IOException | SecurityException e) {
            throw new PrepareException("pdf");
        }
        try (ParcelFileDescriptor descriptor = ParcelFileDescriptor.open(copy, ParcelFileDescriptor.MODE_READ_ONLY);
             PdfRenderer renderer = new PdfRenderer(descriptor)) {
            int pages = renderer.getPageCount();
            if (pages < 1) throw new PrepareException("pdf");
            Bitmap bitmap;
            try (PdfRenderer.Page page = renderer.openPage(0)) {
                double k = side / (double) Math.max(page.getWidth(), page.getHeight());
                int w = Math.max(1, (int) Math.round(page.getWidth() * k));
                int h = Math.max(1, (int) Math.round(page.getHeight() * k));
                bitmap = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888);
                bitmap.eraseColor(Color.WHITE);
                Matrix matrix = new Matrix();
                matrix.setScale(w / (float) page.getWidth(), h / (float) page.getHeight());
                page.render(bitmap, null, matrix, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY);
            }
            return new Prepared(jpeg(context, bitmap), "invitation.jpg", "image/jpeg", pages);
        } catch (IOException | SecurityException | OutOfMemoryError e) {
            throw new PrepareException("pdf");
        } finally {
            //noinspection ResultOfMethodCallIgnored
            copy.delete();
        }
    }

    private static Uri jpeg(Context context, Bitmap bitmap) throws PrepareException {
        File file = new File(context.getCacheDir(), "card-upload.jpg");
        try {
            for (int quality : new int[] {94, 85, 75}) {
                try (OutputStream out = new FileOutputStream(file)) {
                    bitmap.compress(Bitmap.CompressFormat.JPEG, quality, out);
                }
                if (file.length() <= MAX_BYTES) return Uri.fromFile(file);
            }
        } catch (IOException e) {
            throw new PrepareException("type");
        } finally {
            bitmap.recycle();
        }
        throw new PrepareException("size");
    }

    private static String name(Context context, Uri uri) {
        try (Cursor cursor = context.getContentResolver().query(uri, new String[] {OpenableColumns.DISPLAY_NAME}, null, null, null)) {
            if (cursor != null && cursor.moveToFirst()) return cursor.getString(0);
        } catch (RuntimeException ignored) {
            // A provider without names: the server does not rely on it.
        }
        return "invitation";
    }

    private static long size(Context context, Uri uri) {
        try (Cursor cursor = context.getContentResolver().query(uri, new String[] {OpenableColumns.SIZE}, null, null, null)) {
            if (cursor != null && cursor.moveToFirst() && !cursor.isNull(0)) return cursor.getLong(0);
        } catch (RuntimeException ignored) {
            // Unknown size: the file is converted, which also limits it.
        }
        return -1;
    }
}
