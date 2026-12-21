# Workflow 04 completion report: Invitation Card

Date: 2026-12-21. Status: complete in source and tested locally. Committed locally as `1625199` (2026-12-22); not pushed, not deployed, not tried on a real phone.

## Result

**27 of 27 supplied designs are fully editable** on the website and in the native Android app. Choosing a design opens that complete design in the editor. No design is a flattened picture: every wording, photo place and colour shape is a separate item that can be changed.

The customer's 11 steps (open the event, tap Invitation Card, see the 27 designs, tap one, change the names, change a photo, move a wording, change a colour, save, get the next step) were run on every design on both platforms.

## The 27 designs

Text, Photos and Shapes are the number of separate items on the card. Eight designs have no photo in the original, so the photo step does not apply to them.

| Card | Design | Original size | Built size | Text | Photos | Shapes | Website | Android |
|---|---|---|---|---|---|---|---|---|
| 1 | silver-moments | 1135×1600 | 1135×1600 | 13 | 3 | 3 | PASS | PASS |
| 2 | lily-script | 1136×1600 | 1136×1600 | 12 | 0 | 3 | PASS | PASS |
| 3 | apricot-vows | 1241×934 | 1241×934 | 26 | 1 | 5 | PASS | PASS |
| 4 | sapphire-lace | 1241×945 | 1241×945 | 23 | 1 | 2 | PASS | PASS |
| 5 | golden-lilies | 1143×1600 | 1143×1600 | 21 | 0 | 1 | PASS | PASS |
| 6 | ivory-botanicals | 892×1296 | 892×1296 | 26 | 0 | 0 | PASS | PASS |
| 7 | copper-leaves | 845×1183 | 845×1183 | 16 | 0 | 0 | PASS | PASS |
| 8 | garden-portrait | 1204×1600 | 1204×1600 | 14 | 1 | 5 | PASS | PASS |
| 9 | garnet-mandala | 1123×1567 | 1123×1567 | 23 | 1 | 5 | PASS | PASS |
| 10 | pampas-roses | 627×943 | 627×943 | 24 | 1 | 0 | PASS | PASS |
| 11 | harbour-evening | 1599×1599 | 1599×1599 | 24 | 1 | 5 | PASS | PASS |
| 12 | champagne-piano | 1166×1349 | 1166×1349 | 23 | 1 | 5 | PASS | PASS |
| 14 | blue-porcelain | 1272×1012 | 1272×1012 | 21 | 1 | 4 | PASS | PASS |
| 15 | white-orchids | 1040×1302 | 1040×1302 | 24 | 0 | 3 | PASS | PASS |
| 16 | gilded-soiree | 1600×1080 | 1600×1080 | 24 | 1 | 4 | PASS | PASS |
| 18 | rose-sendoff | 930×1302 | 930×1302 | 19 | 1 | 4 | PASS | PASS |
| 19 | copper-kitchen | 1600×1193 | 1600×1193 | 24 | 1 | 2 | PASS | PASS |
| 20 | pearl-promise | 1600×1259 | 1600×1259 | 20 | 1 | 0 | PASS | PASS |
| 21 | terracotta-pampas | 1121×1600 | 1121×1600 | 23 | 0 | 3 | PASS | PASS |
| 22 | sage-arch | 1058×1600 | 1058×1600 | 19 | 1 | 0 | PASS | PASS |
| 24 | blush-gala | 1131×1600 | 1131×1600 | 21 | 1 | 1 | PASS | PASS |
| 25 | peach-peonies | 1066×1600 | 1066×1600 | 24 | 3 | 4 | PASS | PASS |
| 26 | amber-roses | 1129×1600 | 1129×1600 | 18 | 1 | 6 | PASS | PASS |
| 27 | umber-bloom | 1332×1599 | 1332×1599 | 20 | 0 | 5 | PASS | PASS |
| 28 | evening-gold | 1500×1266 | 1500×1266 | 20 | 1 | 5 | PASS | PASS |
| 29 | sage-heirloom | 2400×3360 | 2400×3360 | 28 | 1 | 5 | PASS | PASS |
| 30 | pressed-petals | 1240×1748 | 1240×1748 | 21 | 0 | 2 | PASS | PASS |

Cards 13, 17 and 23 were not supplied.

## Compared with the originals

- Each design was drawn with the final code and placed next to its original. Size, layout, artwork and colours match.
- **Fonts are not all identical.** The originals use fonts that cannot be redistributed. Open-licence look-alikes are used instead; the difference shows most in handwriting styles, for example "save the date" on `ivory-botanicals`.
- Real names and phone numbers were replaced with sample wording, and the "Powered by" mark was removed. The people in the photos are kept from the supplied designs, as the brief asked ("Preserve original sample images"); customers replace them with their own photos.
- Cards that had no QR code or guest-name place now have them, because every guest card needs both.
- The comparison pictures contain the original families' details, so they stay in a local folder that git ignores: `.screenshot-work/workflow-04/comparison/`.

## What works

| Part | What it does |
|---|---|
| Website | Gallery of 27 designs, full-size preview, editor (type on the card, move, resize, rotate, layers, fonts, colours, photo replace and crop, undo and redo), automatic draft, own artwork upload, save, next step |
| Android | The same with native screens; no WebView. Photos come from the system photo picker, without storage permission |
| Shared backend | One card document for both. 8 website routes and 8 `/api/v1` routes, one draft per event (`invitation_design_drafts`), one saved design. The server checks every document |

## Website and Android together

Checked with one account on both platforms:

- A card saved on the website opens in the app, and a card saved in the app shows on the website.
- An unfinished app draft is restored on the website.
- When the other device saved a newer version, the app says so and overwrites nothing. "Open the newer version" and "Keep mine" both work.
- The app was also checked in English.

## Test results

| Check | Result |
|---|---|
| Full PHPUnit suite | 3,108 tests, 75,931 assertions. 3,107 passed; one link-list test did not know the new Invitation Card address. It was updated and its file passes (19 tests) |
| JavaScript tests | 10 of 10 |
| Website build | Passed |
| Website, 27 designs | 27 of 27, by mouse and keyboard, no browser errors |
| Android, 27 designs | 27 of 27, on the final app |
| Android unit tests | 20 of 20 |
| Android lint | 0 errors (11 before, fixed without hiding any), 425 warnings |
| Android build | Passed: `android/app/build/outputs/apk/debug/app-debug.apk` (13.1 MB, debug build) |

On the website every step was done with the mouse, the keyboard and the browser's file chooser, including Save Invitation. Each of the 5 parallel runs reached its first design from the event's Invitation Card button; later designs were reached through "Change design", then "All designs", because the event already had a saved card. A second website check typed into every wording on every design, recoloured every shape, and checked that undo returns to the design exactly as it opened. On Android every step was done by touch, with the system photo picker. Android was tested on an emulator (Pixel 8 profile, 4 GB memory); on a 2 GB emulator Android sometimes closed the app while the photo picker was open, and the draft was restored on reopening.

Screenshots: `.screenshot-work/workflow-04/` (`comparison/`, and `android/` with each design opened, edited and saved).

## Limits

- No real phone has been used. The checks in [REAL_PHONE_TEST_CHECKLIST](REAL_PHONE_TEST_CHECKLIST.md) are still open.
- The APK is a debug build that points to a test address. A release needs the real domain and the owner's signing key.
- The new migrations have not been run on the real database. See [deployment](DEPLOYMENT_CPANEL.md#workflows-0104-and-scanner-release--2026-12-21).
- Lint warnings (425) were not worked through.
- **Own photos on 10 designs.** On `amber-roses`, `blush-gala`, `champagne-piano`, `evening-gold`, `garnet-mandala`, `harbour-evening`, `pampas-roses`, `rose-sendoff`, `sage-arch` and `sage-heirloom` the sample person is blended into the artwork. A customer's own photo keeps its background and shows as a rectangle with soft edges, and wording over it may need moving or recolouring. There is no automatic background removal. The other 9 designs with photos have a normal photo frame.
