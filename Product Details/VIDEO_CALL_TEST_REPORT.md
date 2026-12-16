# Video call test report (VSK ↔ CRCC)

**Date:** 16-12-2026, 11:43–12:00 IST · **Round 55** · Local server (`http://localhost/SCHOOLINSPECTION/public`)

## Who and how

- **People:** VSK Bhaskar Medhi (9000000051) and CRCC Arjun Saikia (9000000031). A second CRCC, Kavita Deka (9000000032), was used for the access checks.
- **Browsers:** two headless Chrome windows open at the same time, with a fake camera and microphone.
- **Like a person:** every click was a real mouse press at the middle of the button, and text was typed one key at a time.
- **Video:** the call really ran on the Jitsi server set in Video Call Settings, `meet.element.io`, which allows embedding.
- **Settings:** office hours 10:00 AM – 8:00 PM; Google Meet was not connected.
- **Checks after each step:** the database (`vsk_calls`, the audit entries `vsk_call_*`, bell alerts) and the SMS log were compared with what the screens showed.
- **No app code was changed.** The test calls (65–71) were completed or cancelled at the end. The 8 older open calls (57–64) were left as they were.

## How the feature works

```
VSK Desk / Video Calls ──Schedule popup──▶ POST vsk-calls.store ──▶ vsk_calls (scheduled) + bell + SMS to the CRCC
        │                                        │ checks: office hours · CRCC of the VSK's districts · one open call per school
        │                                        ▼
        │                     CRCC browser polls vsk-calls.live every 10–30 s
        │                     → toast "Video call booked", sidebar badge, pop-up + ring when it is time
        │
        ├─"Call" / "Video call now"──▶ the call is moved to now ─▶ VSK: Jitsi (new tab) or the Call room
        │                                                         CRCC: pop-up "Join now" ─▶ join ─▶ Jitsi tab
        ▼
Call room (VSK): Jitsi in the page (IFrame API) + "Ask the CRCC" checklist (autosave)
        │ joined / left → POST vsk-calls.frame → clock (started_at / ended_at / duration_seconds)
        ▼
Finish call: End call · Completed (outcome) · Cancel ─▶ audit + bell to the other person ─▶ Call Report
Either side: Reschedule (office hours, alert + SMS) · the CRCC can Cancel (with a reason)
```

## What was tested

| # | Step | Result | Proof |
|---|---|---|---|
| A | The VSK schedules a call for 1:00 PM from the Desk (Today's Schools → Schedule) | Pass. The CRCC's toast came after **6 s**, the badge showed 1, and the call was on both Video Calls pages. | A2, A4 |
| B1 | The CRCC reschedules to 1:30 PM with a reason | Pass. Saved and audited, the VSK got a toast and an SMS. | B2 |
| B2 | The VSK's open Video Calls page updates by itself | **Fail.** After 45 s it still showed the old time; only the toast said it had moved. | B2 |
| B3 | Reschedule outside office hours (9:00 PM) | Pass. Refused in the browser and on the server. | log |
| C1 | The VSK presses **Call** on the school row, so the call moves to now | Pass, but Jitsi opened **in a new tab**, not in the Call room. | log |
| C2 | The CRCC gets an incoming call pop-up | Pass. It came after **9 s** on desktop and 1 s on phone, with the VSK badge and name. | C1, F6 |
| C3 | Both people in the same Jitsi room | Pass. 2 participants, names "Bhaskar Medhi (VSK)" and "Arjun Saikia (CRCC)", `started_at` set. | C3 |
| D1 | The VSK opens the Call room | Pass. The call is in the page, with the Questions tab beside it. | D2 |
| D2 | Checklist answers autosave | Pass. "Saved 11:49 AM", `checklist_at` set. | D3 |
| D3 | Hang up inside Jitsi | Pass. The finish panel opened after 2 s; time on the call recorded as 90 s, which matches. | D4 |
| D4 | Completed with an outcome | Pass. Status is completed, the outcome was saved, and the audit trail is complete (scheduled, rescheduled ×2, joined ×2, checklist saved, ended, completed). | log |
| D5 | The CRCC is told the call is finished | **Fail.** The CRCC stays alone in Jitsi, and no toast appeared within 40 s. | log |
| E | The CRCC cancels a call with a reason | Pass. Status is cancelled, and the VSK got a bell alert and a toast (shown in another open tab). | E1 |
| F1 | The CRCC opens the join link of a cancelled call | Pass. "This call is cancelled." | log |
| F2 | The CRCC joins 5 hours early | Pass. "The call opens 10 minutes before 16-12-2026 17:00." | log |
| F3 | Another CRCC opens the join or room link | Pass. 403 on both. | log |
| F4 | Two quick taps book the same school | **Fail.** Two open calls for THURIBARI LPS at 4:00 PM. | F6 phone list |
| F5 | The VSK reloads the Call room during a call | **Fail.** The clock stopped for good at **13 s**, though the call went on. | log |
| F6 | The VSK closes the room tab without hanging up, then the CRCC leaves | **Fail.** The clock never stopped: **298 s** recorded for a call of about 37 s. | log |
| F7 | Phone width (375 px) for the CRCC | Pass. The pop-up and cards fit, but long school names are cut ("THURIB…"). | F6 |
| G | Video Call report | Opens for the VSK and the State officer. A report link with a bad filter, opened without a referring page, landed on the raw JSON of `/video-calls/live`. | H |

## Issues found

### High

1. **The time on the call is wrong** (Call Report talk time cannot be trusted).
   - Reloading or leaving the Call room makes Jitsi report "left", so the clock stops for good. Rejoining does not start it again: `markJoined()` skips once `ended_at` is set. Measured: 13 s recorded for a call that went on.
   - Closing the tab sends nothing, so the clock runs until someone presses Finish. Measured: 298 s recorded for about 37 s of talk.
   - The CRCC side never reports "left", because the CRCC is in a plain Jitsi tab.
   - Code: `resources/js/call-frame.js` (`onLeft`), `VskCallController::frame()`, `VskCall::markJoined()` / `stopClock()`.
2. **Missed calls never close.**
   - 8 calls from 14–15 Dec are still "scheduled". They sit at the top of the VSK's Upcoming list, above today's call, marked "Missed?", and still show a **Video Call** button that works: `canJoinNow()` has no end time.
   - The header badge says "Video calls 8" while the Desk says "Calls today 0". It is easy to reschedule the wrong call; this happened once during the test and was put back.
3. **Double booking.**
   - The server check "one open call per school" has no lock, and the Schedule button is not disabled after the first tap. Two taps made two calls for the same school (`VskCallController::store()`).

### Medium

4. **A reschedule does not refresh the other person's list.**
   - `VskCallsDue::stamp()` is built from id, status and live only, not the time, so the open Video Calls page or Desk keeps the old time. Only the toast says it moved.
5. **Two different ways to start a call.**
   - The Desk's school-row **Call** button posts "now" with `target=_blank`, so the VSK goes straight to Jitsi in a new tab: no Call room, no checklist, no time on the call from the page.
   - Video Calls → **Video Call** opens the Call room. If the VSK then opens the room as well, they are in the same call twice.
   - The near-school Instant call already uses `open=room`; the Desk Call button does not.
6. **The CRCC is not told the call is over.**
   - After the VSK finishes, the CRCC stays alone in Jitsi.
   - The "completed" alert is not one of the kinds the toast shows (`recentAlert()` lists scheduled, now, rescheduled and cancelled).
7. **A refused form can land on raw JSON.**
   - The `vsk-calls.live` poll has no `X-Requested-With` header, so Laravel saves it as the user's "previous page".
   - When there is no referring page (a bookmark, a typed link, a `rel=noreferrer` link), `back()` (validation errors, reschedule, `afterFinish()`) sends the user to `/video-calls/live` and shows JSON. Reproduced with a report link.
8. **Load as more users come on.**
   - Every save of any call bumps one global cache version, so every VSK and CRCC rebuilds their call list. That includes each checklist autosave, joins and frame events (`VskCall::booted()` → `VskCallsDue::bump()`).
   - Every poll (every 10 s per open tab) also runs an unread-alert query (`recentAlert()`) that is not cached.

### Low

9. A call about a school is labelled **"General call"** in the Call room bar, because `subjectLabel()` only looks at the stage (D2).
10. The agenda stays "For school inspection review" for a school visit (popup, SMS, incoming pop-up), and the incoming pop-up does not name the school (C1).
11. The toast prints the full join link and a 24-hour time ("16 Dec, 13:00"), while the rest of the app says "1:00 PM" (A4).
12. Bottom bars collide:
    - "Allow call alerts", "Allow your location" and the call toast overlap (A4).
    - On the phone the alerts bar sits over the incoming call pop-up (F6).
    - In the Call room the alerts bar covers the N/A buttons (D3).
13. After hang-up the room bar still says "On call with" and still offers **End call** (D4).
14. On phones the school name on Video Calls cards is cut to a few letters (F6).
15. If the Jitsi script fails to load once, Rejoin keeps using the plain frame for that page, because the failed load is remembered (`loadScript()` in `call-frame.js`).
16. Local only: two "No application encryption key" 500 errors happened while several requests ran at once and the config was not cached (Windows Apache and `.env`). The server deploy caches the config (`deploy.ps1` → `php artisan optimize`), so production is not affected.

## What to improve (recommended order)

| # | Fix | Where | Effort |
|---|---|---|---|
| 1 | **Clock from heartbeats.** The Call room posts a heartbeat every 60 s while the call is on, and `pagehide` sends "left" with `sendBeacon`. "Left" during a reload or a rejoin no longer ends the call for good: `markJoined()` clears `ended_at` while the call is open. Duration runs up to the last heartbeat. | `call-frame.js`, `VskCallController::frame()`, `VskCall` | M |
| 2 | **Close missed calls.** A scheduled command marks open calls more than 60 min past as missed. Join ends with `isLive()`. Upcoming shows only today and later, with a separate **Missed** tab; header and Desk counts agree. | `VskCall`, new command, `vsk/calls`, `VskCallsDue` | M |
| 3 | **No double booking.** Lock the CRCC + school row inside the transaction (`lockForUpdate`) and disable the Schedule button after the first tap. | `VskCallController::store()`, `schedule-form` | S |
| 4 | Put `scheduled_at` in `VskCallsDue::stamp()`, so a reschedule refreshes the lists. | `VskCallsDue` | S |
| 5 | The Desk **Call** button sends `open=room` and no new tab when the call can be embedded, like the Instant call. | `vsk/desk.blade.php` (Today's Schools row) | S |
| 6 | Show "completed" as a toast to the CRCC (with the outcome). Optionally give the CRCC an in-app call page too, so their join and leave are known. | `recentAlert()`, `vsk-calls.js` | S / M |
| 7 | Add `X-Requested-With: XMLHttpRequest` to the `vsk-calls.js` poll (and to any other background GET), so it never becomes the "previous page". | `vsk-calls.js` | S |
| 8 | Bump only the two people's cache keys, skip the bump for checklist-only saves, and keep the unread-alert check in the cached data (or check it every 60 s). | `VskCallsDue`, `VskCall::booted()`, `live()` | M |
| 9 | Small UI fixes: issues 9–15 (school label, agenda, toast text and time, bar stacking, room bar after hang-up, phone school names, Rejoin script retry). | views, SCSS, JS | S |

Tests to add with the fixes: a reload does not end the clock; a missed call cannot be joined after 60 min; two parallel bookings make one call; a reschedule changes the stamp; the poll is not stored as the previous URL.

## Screenshots

All files are in `Product Details/video-call-test/`.

| | |
|---|---|
| ![](video-call-test/A2-vsk-schedule-popup.jpg) A2 · the VSK schedules | ![](video-call-test/A4-crcc-alert-toast.jpg) A4 · the CRCC toast; bars overlap |
| ![](video-call-test/B2-vsk-sees-reschedule.jpg) B2 · missed 14 Dec calls on top; the list was not refreshed | ![](video-call-test/C1-crcc-incoming-popup.jpg) C1 · the incoming pop-up (no school name) |
| ![](video-call-test/C3-crcc-jitsi-tab.jpg) C3 · the CRCC in Jitsi with the VSK | ![](video-call-test/D2-vsk-call-room.jpg) D2 · Call room ("General call" for a school call) |
| ![](video-call-test/D3-vsk-checklist.jpg) D3 · checklist autosaved | ![](video-call-test/D4-vsk-after-hangup.jpg) D4 · after hang-up: finish panel; "End call" still shown |
| ![](video-call-test/F6-crcc-phone-popup.jpg) F6 · phone pop-up under the alerts bar | ![](video-call-test/F6-crcc-phone-video-calls.jpg) F6 · phone list: two THURIBARI calls (double tap) |
| ![](video-call-test/E1-crcc-cancel-form.jpg) E1 · the CRCC cancels with a reason | ![](video-call-test/H-lands-on-poll-json.jpg) H · landed on the poll's JSON |

The step-by-step log is in `video-call-test/test-log.txt`.

## Fixed in round 56 (16-12-2026)

All 16 issues were worked on. The user chose a new status **"Missed"** for calls whose time has passed. Each fix was checked by `tests/Feature/RoundFiftySixTest.php` and again in the browser (`video-call-test/R*.jpg`).

| # | Issue | Fix | Checked again |
|---|---|---|---|
| 1 | Time on the call was wrong | The Call room sends a heartbeat every 60 s. A closed tab sends "left" (`sendBeacon`). Joining again resumes the clock. A browser that vanished is counted only up to its last heartbeat. Opening the room no longer counts as joined. Column `vsk_calls.heartbeat_at`. | Reload: the clock went on. Closed tab: ended within 5 s, with 27 s saved for a 27 s call. Hang-up: 56 s. |
| 2 | Missed calls never closed | New status **Missed** (MySQL CHECK updated). `VskCall::closeMissed()` runs from `vsk-calls:remind` every 5 min, and from the Desk / Video Calls pages when there is no scheduler. Join ends 60 min after the time. Upcoming lists only calls still to come. A Past tab "Missed", plus Missed counts in the Call Report and the dashboard donut. | The 8 calls of 14–15 Dec became Missed; Upcoming 0; header badge empty (R1). |
| 3 | Double booking | The booking runs while the CRCC's row is locked, and the open call is checked again inside the lock. The Schedule / Call buttons are disabled after the first tap. | Two requests at the same moment made 1 call. |
| 4 | Reschedule did not refresh the list | The list stamp includes the call time. | The VSK list showed the new time by itself after 5 s (R6). |
| 5 | Two ways into a call | The Desk Call button, and every Jitsi "Video call now" when the server allows embedding, opens the Call room in the same tab. | The Desk Call opened the room in the same tab (R3). |
| 6 | The CRCC was not told the call was over | The "completed" alert (with the outcome) shows as a pop-up message. | Shown on the CRCC's phone after 7 s (R7). |
| 7 | A refused form could land on JSON | The `vsk-calls.js` poll sends `X-Requested-With`, so it is never kept as the "previous page". | — |
| 8 | Load | The call cache is per user, and only the two people of a changed call are refreshed. Checklist, heartbeat and reminder saves change nothing. The newest alert is cached 30 s and refreshed when one is sent. The dashboard reads its stamps once (8 queries down to 2). | Tests |
| 9 | "General call" on a school call | `subjectLabel()` gives School visit. | The room bar shows "School visit". |
| 10 | Agenda / pop-up without the school | The default agenda becomes "School visit: SCHOOL". The incoming pop-up and the system notification name the school. | R3 |
| 11 | Link and 24-hour time in the alert | The link is no longer printed in the alert text (the SMS keeps it). Times look like "Wed 16 Dec, 04:30 PM". | R6 |
| 12 | Bars on top of each other | The message pop-up sits at the top right. "Allow call alerts" is hidden while a popup is open and on the Call room / verify pages, and sits above the location banner. | R7, R8 |
| 13 | Bar after hang-up | It says "Call ended with", and End call is hidden (it comes back on Rejoin). | R7 |
| 14 | School names cut on phones | They wrap to two lines. | R8 |
| 15 | Rejoin after a failed Jitsi script | The failed load is forgotten, so Rejoin tries again. | — |
| 16 | Local "No application encryption key" 500 | No code change: it comes from Windows Apache without a config cache. Noted in `.env.example`; the server always runs with a cached config (`deploy.ps1`). | — |

Also fixed:
- An alert no longer waits behind an incoming call that was already seen.
- Two old tests were updated:
  - `VskRoundTenTest`: VER_16 was retired in round 14.
  - `DashboardPerformanceTest`: the query count, after round 54.
