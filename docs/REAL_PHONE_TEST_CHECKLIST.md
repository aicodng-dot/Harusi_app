# Real-phone test checklist (fix list release)

**Status: NOT YET RUN.** None of these checks has been done on a real phone; mark each one only after actually doing it.

Run every check on **one Android phone (Chrome)** and **one iPhone (Safari)**. Use the **staging site on its real HTTPS domain**, not an IP address.

## Before you start

- A test event with 4 test guests that use **your own team's phone numbers**:
  - Guest A: Single pass, number saved in the sending phone's contacts.
  - Guest B: Double pass, number **not** saved in contacts.
  - Guest C: Special/Family pass (for example 5 people).
  - Guest D: no phone number.
- Set a support phone on the event (Event details).
- WhatsApp is installed on the sending phone, and that phone has a SIM that can send SMS.
- Write down the phone model, OS version and browser for each run.

## Checklist

Mark each row with ✅ (works), ❌ (failed: add a screenshot and what happened) or n/a.

| # | Check | How | Expected | Android | iPhone |
|---|---|---|---|---|---|
| 1 | Sign in first | Open the site in a fresh browser | Launch screen once, then **Sign in** (not Sign up) | | |
| 2 | Start sending | Event → Continue Invitation → **WhatsApp** | Opens the sending screen at the first guest; guest name and phone are correct | | |
| 3 | WhatsApp, saved number | Guest A → Send | WhatsApp opens the chat with A and the message is pre-filled. Press Send in WhatsApp | | |
| 4 | WhatsApp, **unsaved** number | Guest B → Send | WhatsApp opens a chat with B even though B is not in contacts | | |
| 5 | Link is tappable | In the WhatsApp chat on the **receiving** phone, tap the link | The link is blue/underlined and opens B's own invitation over https | | |
| 6 | Next guest on return | After sending, go back to the browser | Moves to the next guest **once** and shows "Opened for <name> · Undo" | | |
| 7 | Undo within 6 s | Tap Undo straight away | Back to the previous guest, with "Did you send it?" | | |
| 8 | Undo disappears | Return again and wait 7 s | The Undo bar is gone and you stay on the next guest | | |
| 9 | Opened ≠ sent | Open WhatsApp, **don't** send, go back; check the guest list / Share page | That guest shows "Sharing started", **not** sent | | |
| 10 | Confirm sent | Go back to that guest → "Did you send it?" → Yes | Guest now counts as sent | | |
| 11 | Previous guest | Tap ‹ Back on the sending screen | Shows the earlier guest; nothing is skipped or repeated | | |
| 12 | SMS | Start an **SMS** run → Send for guest C | Messages opens with C's number and the text; press Send there. One plain SMS (not MMS), at most 2 parts | | |
| 13 | SMS link | On the receiving phone, tap the link in the SMS | Tappable; opens C's invitation | | |
| 14 | Guest without a phone | Guest D in a run | Left out of the run, or shown as "no phone" with only Skip / share-menu options; never sent to anyone | | |
| 15 | Invitation page | Open A's link (logged out) | Card loads; A's name, event details, RSVP; **"Need help?"** shows the support number; Call and WhatsApp buttons work | | |
| 16 | RSVP | On B's page, answer Yes, 2 people | Saved; the owner sees it under RSVP | | |
| 17 | Download card | Guest → card → Download PNG and PDF; Guests → select 3 → Download ZIP | Files save and open in the phone's gallery / files app | | |
| 18 | Card after a design change | Change a colour in the editor → open a guest card | Shows the new design; **QR unchanged** | | |
| 19 | Scan QR | Gate scanner: scan A's card (from the phone screen and from a printout) | Admitted once; a second scan is refused as already used. Double pass: 2 admissions, then refused | | |
| 20 | Photo / design upload | Card → Upload my own design: a camera photo, a screenshot and a PDF | Preview shows the design with the guest name and QR; "Use this card" saves it | | |
| 21 | HEIC (iPhone) | Upload a HEIC photo straight from the iPhone Photos app | Works (iOS Safari usually converts it to JPEG); if refused, note the exact message | | |
| 22 | HEIC on Android | Upload a .heic file in Android Chrome | Usually refused with "can't read this file"; this is a known limit, not a failure. Note what happens | | |
| 23 | Layout | Rotate the phone; try the smallest phone you have | No sideways scrolling; buttons can be tapped | | |
| 24 | Slow network | Chrome DevTools "Slow 4G", or a weak signal | Sending screen shows "Preparing…" until the card is ready; no double send | | |

## Afterwards

- Cancel or delete the test guests, or archive the test event.
- Send the filled table, with screenshots of any ❌, to the developer.
- Phone-based sending cannot be automated: the customer always taps Send inside WhatsApp or Messages.
