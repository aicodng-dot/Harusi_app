# PangaEvents for Android (native)

Native Java + XML app. No WebView, no Kotlin and no cross-platform framework. The only
libraries are AndroidX RecyclerView and SwipeRefreshLayout (since Workflow 02), plus JUnit for
local unit tests.

| Workflow | Screens |
|---|---|
| 01 Landing and accounts | `LandingActivity`, `DesignPreviewActivity`, `SignInActivity`, `RegisterActivity`, `ForgotPasswordActivity`, `ResetPasswordActivity`, `ArtworkActivity` |
| 02 Events | `MyEventsActivity`, `EventFormActivity`, `EventDashboardActivity` (one recommended next step, shared with the website) |
| 03 Guests | `GuestsActivity`, `GuestFormActivity`, `GuestDetailsActivity`, `ImportGuestsActivity` |
| 04 Invitation card | `CardActivity` with the `card/` package (see below) |

The app uses the website's backend and database through `/api/v1/customer/*`
(see `routes/api.php`). Accounts are shared: a website account signs in here and an
app account signs in on the website.

## Requirements

- Android Studio with JBR 21, Gradle 9.3.1 (wrapper included), Android SDK 36.
- Min SDK 26 (Android 8.0): font resources need it without AndroidX.

## Configuration (`gradle.properties`)

| Property | Used for |
|---|---|
| `pangaeventsDevUrl` | Debug builds. Default `http://10.0.2.2:8772/` (the computer, seen from the emulator). |
| `pangaeventsUrl` | Release builds. Must be the deployed `https://` origin with a trailing slash. |
| `pangaeventsSupportEmail` | Same value as the website's `PANGAEVENTS_SUPPORT_EMAIL`; empty shows the website's placeholder. |

Cleartext HTTP is allowed only in debug builds and only to `10.0.2.2` / `localhost`.

## Local testing against a development server

The device API refuses plain HTTP. For a local server only, set both
`APP_ENV=local` and `DEVICE_API_ALLOW_LOCAL_HTTP=true` on that server (never in production),
then serve Laravel on the port in `pangaeventsDevUrl`:

```
cd public
C:\xampp\php\php.exe -d variables_order=EGPCS -S 127.0.0.1:8772 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
```

Use a cloned database for tests, not the live one.

## Build and test

```
gradlew assembleDebug          # app/build/outputs/apk/debug/app-debug.apk
gradlew testDebugUnitTest      # catalogue parity, form rules, event types, card geometry
adb install -r app/build/outputs/apk/debug/app-debug.apk
```

Backend tests for the app API: `tests/Feature/CustomerAppApiTest.php` and
`tests/Feature/Invitations/InvitationCardWorkspaceTest.php` (card API, website ↔ app conflicts).

## Invitation card editor (Workflow 04)

`CardActivity` is the native version of the website's card workspace (`resources/js/card/`). Both
edit the same "schema 2" document through `/api/v1/customer/events/{event}/card/*` (templates,
show, draft, discard, save, photos, artwork, image), so a draft started on one opens on the other.

- `card/Geometry.java` ports the shared text layout and handle maths from `resources/js/card/layout.js`
  (same wrapping, shrink-to-fit and baselines as `CardText.php`); `GeometryTest` mirrors `tests/js/card.test.mjs`.
- `card/CardDoc.java` holds document rules (QR always present, square, upright and on the card; guest
  parts drawn last; undo/redo history). `card/CardPainter.java` draws the card on a `Canvas`.
- `card/CardEditorView.java` handles touch (tap, drag, resize, rotate, pinch, crop) and exposes each
  card part to accessibility as `card_part_<id>`.
- `card/CardAssets.java` downloads library fonts and pictures; `card/CardFiles.java` prepares photos
  and own artwork (a PDF's first page via `PdfRenderer`).
- Drafts save automatically (1.2 s after a change, with a device copy until the server has it);
  Save Invitation stores the design and offers the next step.

## Keeping parity with the website

- Text: `res/values*/strings_web.xml` are generated from `lang/en` and `lang/sw`.
  After changing those files run `C:\xampp\php\php.exe android\tools\generate_strings.php`.
- Designs: `Designs.java` must match `app/Support/LandingDesigns.php` (a unit test checks it);
  artwork is copied from `public/assets/workflow-01/` into `app/src/main/assets/`.
- Icons are converted from the website's SVG components; fonts are the website's
  Playfair Display files and static instances of its Inter variable font.

## Sessions and security

- Sign-in issues a Sanctum bearer token with customer-only abilities
  (`customer:read`, `customer:write`, `customer:logout`), valid 24 hours like device tokens.
- The token is encrypted with an AES-GCM key held in the Android Keystore; passwords are never stored.
  "Remember me" unchecked keeps the session in memory only. Backups exclude it.
- Sign-out revokes the token on the server. A password reset revokes all of the account's tokens.

## Password-reset links

The reset email links to `https://<host>/reset-password/<token>?email=...`. The app declares
that link (`ResetPasswordActivity`). For Android to open it in the app without asking, publish
`/.well-known/assetlinks.json` for the release signing key on the production host; until then
it opens on the website, which works the same way.
