# Today's Schools and Inspection Form: Human-Style Test Report

**Round 57 · 16-12-2026 · local server (`C:\xampp`, MySQL `schoolinspection_new`)**

## How the test was run
- **Browsers:** three headless Chrome windows, driven like people: mouse clicks and finger taps, typing one key at a time, the real login sum read and typed, a fake camera and a fake GPS position.
- **Who did what:**
  - **State Admin:** settings, Generate, Assign, Replace / Remove, Unlock.
  - **District Programmer:** Pranjal Bhuyan (KOKRAJHAR).
  - **CRCC:** Arjun Saikia, on a 375 px phone screen: worked the list and filled the form.
  - **Block officer** (spot-check): Nisha Talukdar, Block MIS.
- **Data:**
  - One full inspection was **submitted** (SI/2026/1801/000002, AMLAIGURI LPS, id 12) and kept.
  - A second draft (KUJRABGURI, id 13) was cancelled.
  - The test-only list rows were removed and the rows the test displaced were put back.
  - The State Admin password was set temporarily and restored, and the settings are as they were.
- **Screenshots:** `Product Details/today-inspection-test/`.

## How the flow works
1. **The State Admin or the District Programmer sets up Today's Schools** (Today's Schools Settings):
   - who gets a list (now only Cluster officers), the daily limit (2), priority or random choice, and recent days (30);
   - skip, the next-day alert (16:00) and the reminder (11:00).
   - **Generate now** makes today's lists at once.
   - **Assign schools** puts chosen schools on a lower officer's list for a day.
   - **Replace / Remove** change a pending school.
   - The first inspection started **locks** the list; only the State Admin can **Allow changes**, with a reason.
2. **The officer (CRCC) opens Today's Schools:**
   - Carried schools come first, marked Priority.
   - Each school can be started with **Start** (the location is sent with it) or skipped with a reason.
   - **Start** creates a draft, or reopens the officer's own draft, and locks the day's list.
3. **The form has six steps:** School Condition, Students & Teachers, Absent Teachers, Classroom Observation, School Governance and Photographs, then Review & Submit.
   - Answers are kept on the device and sent when **Next** is pressed.
   - Next lists what is still missing.
   - Rows (absent teachers, classrooms) and photos save at once.
4. **Review:**
   - It lists every missing item with a Fix link.
   - Submit stays locked until everything is complete and the confirmation is ticked.
   - Submitting locks the report, rates it, and marks the school **Visited** on the list.

## Summary
| Severity | Count | Status (round 58, 16-12-2026) |
|---|---|---|
| High | 3 | Fixed (H1 also needs an Apache restart) |
| Medium | 8 | Fixed |
| Low | 12 | Fixed |

See **Round 58: what was fixed** at the end.

## High
### H1. PDF report, declaration form and paper form all fail (500)
- **Steps:**
  1. After Submit, press **Download PDF report**.
  2. Or, on a "No internet" school, press **Download declaration form**.
  3. Or press the paper-form icon on Today's Schools.
- **Expected:** a PDF file. **Actual:** a server error page (HTTP 500) in all three places.
- **Cause:** `ext-gd not loaded`. The QR code library (`chillerlan/php-qrcode`, `QRGdImage.php:87`) needs GD. GD is switched on in `C:\xampp\php\php.ini`, but Apache was not restarted afterwards.
- **Action:**
  1. **Restart Apache** (XAMPP Control Panel → Apache Stop / Start). This also fixes `/register`.
  2. Make `php artisan cache:status` and `deploy.ps1` fail loudly when GD is missing.
  3. Let the PDFs print without the QR code instead of failing.

### H2. On phones, the "Location is off" banner covers Next and Skip, and comes back every minute
- **Steps:** on a phone where the location is blocked, open the form or Today's Schools.
- **Actual:**
  - The orange banner sits over the bottom of the screen and covers the form's **Next** button (screenshot `C3-location-banner.jpg`). Taps land on the banner instead.
  - **Hide** works, but the banner returns within 60 s.
- **Cause:**
  - `resources/js/position-share.js`: `showBanner()` (line 42) runs again from `tick()` every 60 s (line 79) after a hide.
  - The banner is fixed at the bottom, over the wizard's action bar.
- **Action:**
  - Remember Hide for the session (or a day).
  - Place the banner above the action bar / bottom nav (or at the top).
  - Show it at most once per page.

### H3. Next without network opens the browser's "No internet" page
- **Steps:** on a step, turn the network off, change an answer, press **Next**.
- **Actual:**
  - The change is kept on the device ("Saved on this device").
  - The page then goes to the next step and the browser shows its own "No internet" page (`C24-offline-next.jpg`), so the officer is out of the form.
  - After the network came back and the step was opened again, the change was sent correctly (no duplicate).
- **Cause:** `resources/js/wizard.js:1113` (and the step links at 1125) navigate with `window.location = a.href` even when offline. There is no service worker, so step pages cannot load offline.
- **Action:**
  - When the save was kept on the device, or `navigator.onLine` is false, stay on the step.
  - Say "No network: your answers are kept on this phone. Stay on this step until the network is back, or keep filling this step."
  - Later, consider caching the step pages.

## Medium
### M1. The lock note shows template code
- **Where:** Assign schools, on a locked list.
- **What it shows:** "…removed or replaced@if (! auth()->user()->isStateAdmin()) unless the State Administrator allows changes@endif." (`A9-assign-locked.jpg`).
- **Cause:** `resources/views/today/assign.blade.php:27`. `replaced@if` has no space, so Blade does not read it as a directive.
- **Action:** put a space before `@if`, or use `{{ ... ? ... : '' }}`.

### M2. A wrong date in the address gives a server error
- **What happens:** `/today?date=abc` and `/today/assign?officer=9&date=abc` return HTTP 500 (`Could not parse 'abc'`).
- **Cause:** `TodaySchoolsController.php:35` and `:72` use `$request->date('date')`, which throws on bad text.
- **Action:** read the date safely and fall back to today.

### M3. Schools can be assigned years ahead
- **What happens:**
  - A posted date of 2031-01-06 was accepted, and a list row was made for it.
  - The officer's bell said "Your school list for **06 Jan** was changed", with no year.
  - The Assign page's date box also has no upper limit.
- **Cause:** `TodaySchoolsController.php:118` (`date_format` only) and `assign()` (line 72); `DailySchoolListService::assign()` checks only "not in the past".
- **Action:** limit assignments to the same window as the officer's list (up to 7 days ahead) and add `max` to the date box. Show the year in the alert when the date is not this year.

### M4. Skip with a short reason fails without a message
- **Steps:** Skip, type "ab", Save.
- **Actual:** the page reloads, the school is still pending, and nothing is shown. The server needs at least 3 characters.
- **Cause:** `resources/views/today/index.blade.php:127`: the box has no `minlength="3"`, and the skip form shows no `@error('reason')`. Its box is folded away again after the reload.
- **Action:** add `minlength="3"`; show the error and keep that row's skip box open after a refused save.

### M5. "Lists today 8 of 19 officers" counts officers who never get a list
- **What happens:**
  - Only Cluster officers get a list, but the count includes the State, District and Block officers.
  - So the card never reaches "19 of 19", and Generate reports "0 made". The District Programmer sees "4 of 10".
- **Cause:** `app/Jobs/GenerateTodayLists.php:48`: `officers()` uses every inspecting level, not the levels ticked in the settings.
- **Action:** count (and generate for) only the officers whose district setting gives them a list (`DailySchoolListService::appliesTo()`).

### M6. Assigned schools later push automatic schools off the list
- **What happened:**
  1. The State Admin assigned 2 schools; the list then showed 6.
  2. Later, a settings save in the same district refreshed every list. The 2 automatic "Not inspected yet" schools were dropped: the manual rows fill the daily limit of 2, and carried rows are extra.
  3. The officer's list went from 6 to 4 with no alert, and the carried rows were re-made with new ids.
- **Cause:** `DailySchoolListService` refresh, around lines 309–321 (manual rows count against the limit), while `assign()` itself never trims.
- **Action:** decide one rule and use it at assign time too:
  - Either assigned schools are extra (like carried ones),
  - or the assign screen says "this will replace N automatic schools".
  - Either way, alert the officer when a refresh removes schools.

### M7. Phone buttons on Today's Schools are 36 px tall
- **Which buttons:** Route, Start, the paper-form icon and Skip (`btn-sm`) are 36 px on a 375 px screen. The project rule is ≥ 44 px on phones.
- **Where:** `resources/views/today/index.blade.php:110–117`.
- **Action:** drop `btn-sm` on phones, or give `.today-actions .btn` a 44 px minimum height at md and down.

### M8. After coming back online, the step shows the old answer
- **Steps:** change an answer offline, then come back online and reopen the step.
- **Actual:** the first reload showed the **server's old answer** with "1 change saved on this device". The change was sent on the next load.
- **Action:** apply the queued changes to the screen when the page loads, and send them straight away (with a "Sending your saved changes…" note).

## Low
| # | What | Where | Action |
|---|---|---|---|
| L1 | An officer without a list sees "You can still plan your own visits in **Inspection Schedules**". That module was removed in round 31. The District Programmer and Block officers also see a Today's Schools menu item that leads to "not switched on for you". | `today/index.blade.php:40` | Change the text (e.g. "Use Find School to start any inspection"); hide the menu item when no list applies, unless they can Assign. |
| L2 | The step chips renumber after a save: School Governance changes from 5 to 6 and Photographs from 6 to 7 until a reload. | `resources/js/wizard.js:106` (uses the internal step key `n`) | Keep the shown number (e.g. from the chip's own text or a `data-no`). |
| L3 | Settings errors show raw field names: "The max distance km field must be at least 1." | `TodaySchoolsController::updateSettings()` | Add plain messages. |
| L4 | The module card hint reads "Disabled: hidden for every officer…" while it is on. The red * for the alert times sits alone on the next line. | `today/settings.blade.php:32`, alert times | Hint like "Off: hidden for every officer…"; check the star placement. |
| L5 | The CRCC stood at the school but saw "20.1 km away": the distance is from the District office, because the cluster and block have no map point. | `OfficerSchools::startInfo()` | Fill cluster / block office points, or say "from the District office" beside each distance. |
| L6 | The list says "Draft in progress · 99%" while Review says 100%. | list `completion_pct` vs review | Use the same figure. |
| L7 | When the absent list is full, the empty "Add an absent teacher" form stays open (its button greyed). The remarks box has no `maxlength` (520 characters typed, then refused). The message says "The remarks **is** too long". | step 3 | Hide the form and say "All 1 added"; `maxlength="500"`; fix the wording. |
| L8 | A reason box over 2,000 characters kept the earlier "Please write at least 2 characters" message (only possible by pasting through a script, as the box has `maxlength`). | `wizard.js` text checks | Recheck on every input. |
| L9 | A 13-byte file starting with `%PDF` was accepted as a supporting document. | `EvidenceController` | Check that a PDF opens (page count > 0) or has a minimum size. |
| L10 | Assigning only schools already on the list says "Assigned 0 school(s)…" as a success. | `TodaySchoolsController::storeAssign()` | Say "These schools are already on the list". |
| L11 | Login "already signed in" card button reads "Continue as **State**". | login view | "Continue as State Administrator" (the name or role label). |
| L12 | "From Infrastructure Survey" tags are cut off on phones. | step 1 tags | Let the tag wrap or shorten it to "Survey". |

## Not app defects (seen during the test)
- **Local-only errors:** six HTTP 500s with "No application encryption key". This is the Windows Apache env race without a config cache (#16 in the video call report). The config was cached for the rest of the run and cleared afterwards. The server deploy caches it.
- **Passwords:** Sanjay Das (9000000021) no longer has the demo password, and the State Admin no longer uses `Admin@12345`.
- **Test tool limits:**
  - Some finger taps near the fixed bottom bar did not register, so Next and the camera buttons were pressed by script where noted.
  - The fake GPS gives one reading per change, so the camera sometimes needed a new position.
  - A real phone is not affected by either.

## What worked
- **Login and settings:**
  - The login sum: a wrong answer is refused with a new sum.
  - Settings validation, both in the browser and on the server.
  - Module off: the menu, card and routes are hidden (404), and Generate is hidden. Module on restores them.
  - Generate is throttled at 6 a minute.
- **District Programmer:** limited to their own district.
  - A posted other district is ignored.
  - State-only fields are absent, and the module switch is refused (403).
  - Assigning to another district's CRCC is refused (403).
- **Assign:**
  - Outside-area schools, past dates and schools on another officer's list are refused.
  - Replace and Remove work, with a confirmation.
  - The list locks when an inspection starts; Unlock needs a 5-character reason and is recorded.
- **Officer list and start:**
  - Today's Schools on a phone has no sideways scroll; carried rows come first with Priority.
  - Skip with a reason works.
  - Start sends the location; a second Start reopens the same draft (one inspection per school per day).
- **Form checks:**
  - Number rules: decimals, minus and over 1,00,000 are refused.
  - Follow-up questions: boundary wall type and ramp rails; hidden answers are cleared.
  - Server checks: options, hidden codes and the wrong value form.
  - Step 2: the teacher totals cards, and the trained + untrained rule at Next.
  - Step 3: the absent count, the type against step 2, and the name rules.
  - Step 4: an absent teacher cannot be observed; the subject needs 2 or more characters.
  - Step 5: reason boxes appear on No.
- **Photos and documents:**
  - Camera photos carry the location and the stamp.
  - Gallery photos over 2 MB and non-images are refused with clear messages.
  - The declaration needs the signature tick first.
- **Review and submit:**
  - Review has 48 Fix links on an incomplete draft; Submit stays locked until the tick.
  - A double-click Submit made one submission (one audit entry).
  - The report shows "You"; edits after submit are refused (403).
  - The row is marked Visited, and the rating was worked out (87.37 %, Very Good).
- **Cancel draft:** needs a reason; the school goes back to pending.

## Round 58: what was fixed (16-12-2026)
All 23 issues were fixed. Decisions: **assigned schools are extra** (they no longer use the daily limit), and the user restarts Apache themselves for GD.

| # | Fix | Checked |
|---|---|---|
| H1 | `App\Support\QrCode::dataUri()` returns null without GD (the PDF prints without the QR). A PDF that still needs GD (DomPDF images) now shows "The PDF cannot be made right now… (GD)" instead of an error page (`bootstrap/app.php`). `php artisan cache:status` fails with a red line without GD, and `deploy.ps1` stops before going down. **Restart Apache** to load GD. | test; Apache restart pending |
| H2 | The location banner is at the **top** on phones, and Hide is kept for the browser session (`position-share.js`, `.loc-banner`). | browser: top 68–169 px; still hidden after 70 s and after a reload (`r58-today-banner.jpg`) |
| H3 | Offline, Next / Continue / step links stay on the step: "No network: your answers are kept on this phone. Stay on this step until the network is back, then press Next again." (`wizard.js` `go()`) | browser (`r58-offline-next.jpg`) |
| M1 | The lock note no longer shows template code (`today/assign.blade.php`). | test |
| M2 | `?date=abc` (or 2026-02-31) shows today instead of a 500 (`TodaySchoolsController::dateParam()`). | test |
| M3 | Assign accepts today up to 7 days ahead (`DailySchoolListService::ASSIGN_AHEAD_DAYS`, controller rule, date box `max`); the alert shows the year for another year. | test |
| M4 | The skip box needs 3 characters in the browser; a refused reason keeps that row's box open with the message. | test + browser (`r58-skip-error.jpg`) |
| M5 | `GenerateTodayLists::officers()` counts only the levels the settings give a list to (state default or the district's own). | test |
| M6 | Assigned schools are extra, like carried ones: generate / refresh / fill / inactive-drop count only automatic schools. A refresh that removes schools alerts the officer ("by Today's Schools settings"). The list head reads "Daily limit N + assigned + pending from earlier". | test |
| M7 | Route, Start, paper form and Skip are 44 px on phones (`.today-actions`). | browser: all 44 px |
| M8 | A step's queued answers (one batch) are put back on screen after a reload; the pill says "Sending your saved changes…". | browser, with the save blocked (`r58-m8-restored.jpg`) |
| L1 | "Use Find School to start any inspection"; officers who assign see "You have no Today's Schools list of your own" with **Assign schools**; the menu item is hidden for a CRCC who gets no list. | test |
| L2 | Step chips keep their shown number after a save (`data-step-no`). | build |
| L3 | Settings messages use plain names ("maximum distance (km)"). | test |
| L4 | Hint "Off: hidden for every officer…"; the alert time boxes no longer get a stray star. | view |
| L5 | Distances not from the cluster read "19.1 km from the District office". | browser |
| L6 | The draft's `completion_pct` is the real figure (was capped at 99). | tests |
| L7 | A full absent list hides the empty form and says "All N absent teachers added. Use Edit on a row to change it."; "The remarks are too long". | build |
| L8 | A box with a message is checked again when the officer leaves it. | build |
| L9 | A document PDF must start with `%PDF-` and end with `%%EOF` (`EvidenceController::readablePdf()`). | test |
| L10 | Assigning only schools already on the list is a warning, not "Assigned 0 school(s)". | test |
| L11 | "Continue as State Administrator" / the officer's full name. | test |
| L12 | The survey tag reads "Survey" on small phones and may wrap. | build |

Also: `DailyDisplaySetting` reads its rows once per request (`rows()`), so the sidebar check adds no query (`QueryBudgetTest` unchanged).
The browser check made one draft (id 14, THURIBARI LPS); it was cancelled with a reason and the list lock was put back as it was.
