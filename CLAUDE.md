# CLAUDE.md

Guidance for Claude Code (and developers) working in this repository.

## Project
**Assam School Monitoring Application, Phase 1.** Inspecting officers at State, District, Block and Cluster level register themselves and are approved by a higher officer. They pick schools by UDISE code, fill a fixed six-step questionnaire, capture geo-stamped photos with the in-app camera, and submit locked reports.
- **Name** (09-12-2026, user request; was "School Inspection", then "Assam School Education Application"): **Assam School Monitoring Application** from `config('app.name')` (`APP_NAME`: login welcome, PDF header / footer and PDF document titles, logo hover titles) and `config('app.short_name')` (`APP_SHORT_NAME`, "Assam School Monitoring": sidebar, top bar, loader, SMS). Every logo shows the project name on mouse-over (`title`). Never hard-code the name. Report / form titles ("SCHOOL INSPECTION REPORT / FORM") keep their wording. **Browser tab title** (08-12-2026): "<page> · Assam School Monitoring Application, SSA, Govt of Assam" from `config('app.page_title')` (`APP_PAGE_TITLE`), printed with the SEO tags (description, keywords, author, robots index-follow, canonical, Open Graph, Twitter card with the SSA logo; `config('app.seo')`) by `partials/seo` in the app, portal and error layouts. Never hand-write a `<title>` in a layout.
- Spec: `Documents/School_Inspection_PRD.docx` (v3.0). The section numbers quoted in code comments (e.g. "PRD 8.2") refer to it.
- Paper form screenshots: `Documents/*.png`.
- Phase 2 (review, configurable questionnaire, offline, dashboards, notifications) is **out of scope**. Don't build it, but don't block it either.
- **New Modules** (`Documents/Modification of the Application New Module.docx`, plan in `Product Details/NEW_MODULES_PLAN.md`): 1 Map View (done), 2 map-based Inspection Scheduling (done; **off by default** since 08-12-2026, State Admin switch on Settings Overview), 3 Automatic Inspection Rating (done). These are requested now, even where they overlap Phase 2 (e.g. scoring).

## Stack
- Laravel 12, PHP 8.2 (XAMPP at `D:\xampp\php`), MySQL database **`schoolinspection`** (root, no password locally)
- Blade + Bootstrap 5 + custom SCSS theme (`resources/scss`), vanilla JS modules (`resources/js`), built with Vite
- `maatwebsite/excel` (import/export), `barryvdh/laravel-dompdf` (PDF), `mews/captcha`
- Cache and sessions:
  - Cache store `failover` (Redis, then file). Sessions use Redis when the phpredis extension is loaded, otherwise files. Without phpredis (plain XAMPP), both resolve to `file` (`config/cache.php`, `config/session.php`).
  - `php artisan cache:status` shows what is in use.
  - The pending-approvals badge uses `ApproverResolver::pendingCountFor()`: cached for 60 s, and a version key is bumped whenever a `RegistrationRequest` is saved or deleted.
  - Turn OPcache on in production (`.env.example` checklist). Locally (09-12-2026) XAMPP has OPcache on, Apache gzip (`mod_deflate`) and a 1 GB MariaDB buffer pool; before that every request compiled ~750 PHP files and nothing was compressed.
  - The dashboard charts (`DashboardCharts::for()`) are cached 60 s under `DashboardStats::VERSION_KEY`: a new figure that depends on something other than inspections, schools or ratings must bump it or stay outside the cache (like `level_officers`).

## Commands
```bash
php artisan serve --port=8010     # http://127.0.0.1:8010 (port 8000 is used by another local project)
npm run dev                       # Vite dev server (or: npm run build)
php artisan migrate --seed        # schema + roles, permissions, masters, State Admin, demo data
php artisan test                  # feature tests (use sqlite in-memory, see phpunit.xml)
php artisan inspections:expire-drafts   # cancels drafts older than config('inspection.draft_expiry_days')
php -d memory_limit=2048M artisan queue:work --timeout=3600 --tries=1   # REQUIRED: Excel uploads (School / Location Master) are checked and saved by it; downloads are direct since 01-12-2026
```
Default State Admin login: mobile `9999999999` / `Admin@12345` (from `.env` ADMIN_*). **Add user** (09-12-2026, `admin.users.create`, `Admin\UserCreateController`): the State Admin adds a user of any type (State, District, Block, Cluster, VSK) directly, Active with a temporary password; officers can still register. **First sign-in password popup** (27-11-2026): the first sign-in (`last_login_at` null) or a temporary password (`must_change_password`, seeded admin / admin reset) sets the session flag `pw_prompt` (`LoginController`, `ForcePasswordChange` no longer redirects); `partials/password-prompt` (app layout, static `data-reopen` modal) offers **Change password** or **Skip for now** (`password.skip`, `PasswordController::skip()`: clears the flag and `must_change_password`, audited `password_change_skipped` with `temporary`); the Change Password page offers Skip too. Not asked again. Since 25-11-2026 the admin has `gender` = `ADMIN_GENDER` (default male), so the male default photo shows until one is uploaded; `StateAdminSeeder` reuses the existing State Admin even when their mobile was changed.

Demo officers (`DemoUserSeeder`, non-production only; password `Demo@1234` for all). Since V13 they are placed on the **current Location Master**: the first two districts by code, the first two blocks of each and the first cluster of each block. On the real Assam master that means KOKRAJHAR / DHUBRI.
- `php artisan users:reset-demo --force` (refused in production) deletes **every user except the State Administrator**, with their inspections (and evidence files), schedules, jurisdictions and requests, and then seeds these accounts. It is audited `demo_users_reset`.
- `php artisan db:seed --class=DemoUserSeeder` re-runs safely.
- **Clean test data** (25-11-2026, State Admin, **local server only**): **Admin Settings → Clean Test Data** (`admin.test-data.index` / `.clean`, `Admin\TestDataController`) or `php artisan data:clean-test {inspections|schedules|video_calls|login_logs|audit_logs|all} [--force]` (`inspections:clean-test-data` = `inspections`). `App\Services\TestDataCleaner::GROUPS`, each its own card with its tables, row counts and SQL and its own typed `DELETE`: **inspections** (`inspection_classroom_tlm`, `inspection_classroom_observations`, `inspection_absent_teachers`, `inspection_fund_positions`, `inspection_answers`, `inspection_remarks`, `inspection_ratings`, `inspection_evidence` + photo files, `daily_school_lists`, `daily_school_list_days`, `inspections`, after `UPDATE inspections SET prefilled_from_id = NULL`), **schedules** (`inspection_schedule_items`, `inspection_schedules` + order files), **video_calls** (09-12-2026: `vsk_calls` and the video-call bell alerts, `notifications` `type LIKE '%VideoCall%'` only, via `TestDataCleaner::FILTERS`; inspections, notes and audit entries stay), **login_logs** (`user_login_logs`), **audit_logs** (`audit_logs` through `HousekeepingService::purgeAudit(0, true)`: Excel archive first, every entry up to now). `Cache::flush()`; audited `test_data_cleaned` (group, per-table counts). **Availability:** `TestDataCleaner::enabled()` = not production **and** `config('inspection.test_data_cleanup')` (`TEST_DATA_CLEANUP`, default on only for APP_ENV local / testing). When off, the sidebar link is hidden, the routes answer **404** (controller `HasMiddleware`) and the commands refuse.
- Active demo officers are listed on the login page (tap to fill), **at most 3 per level** (`LoginController::DEMO_PER_LEVEL`, District Programmer / Block MIS first, then lowest mobile, 08-12-2026), unless `APP_ENV=production` or `DEMO_LOGINS=false`.
- `DemoLocationSchoolSeeder` (North / South District) skips itself when more than two districts exist.

| Mobile | Name | Level / jurisdiction | Notes |
|---|---|---|---|
| 9000000001–04 | Ananya Sharma (F), Bikash Kalita, Chandana Bora (F), Dipankar Saikia | State | inspectors (since V16 nobody but the State Admin approves District registrations) |
| 9000000011–12 | Rakesh Baruah, Meera Kalita (F) | District · KOKRAJHAR (1801) | inspectors |
| 9000000013–14 | Nabajit Deka, Rupali Das (F) | District · DHUBRI (1802) | inspectors |
| 9000000015 | Pranjal Bhuyan | District · KOKRAJHAR (1801) | **District Programmer** (V16): lists KOKRAJHAR's Block / Cluster officers, approves Block and Cluster registrations, resets passwords, sees the district's School / Location Master; Coverage / Today's Schools / Holiday settings |
| 9000000021–24 | Sanjay Das, Priya Gogoi (F), Imran Hussain, Deepa Bora (F) | Block · DOTMA, GOSSAIGAON, GOLAKGANJ, AGOMONI | inspectors |
| 9000000025 | Nisha Talukdar (F) | Block · DOTMA | **Block MIS** (V16): lists DOTMA's Cluster officers, approves their registrations, resets their passwords and decides their mobile changes (03-12-2026); sees DOTMA's School / Location Master (District / Block / Cluster) |
| 9000000031–34 | Arjun Saikia, Kavita Deka (F), Rohit Nath, Sunita Rabha (F) | Cluster · GOSSAINICHINA, BHAWRAGURI, BALAJAN, AGOMONI | inspectors |
| 9000000044 | Gita Barman (F) | Cluster | Rejected (can re-apply) |
| 9000000051 | Bhaskar Medhi | **VSK** · KOKRAJHAR (1801) + DHUBRI (1802) | VSK Desk, CRCC inspections only, calls / video calls, follow-up notes (09-12-2026) |

## Where things are
Full per-module notes (what each feature does, files, routes, settings, dates) are in **`FEATURE_NOTES.md`**. It is not loaded automatically: **read the section for the module you are changing before you change it** (search its name, route or class).
- `app/Enums/` (UserLevel, UserStatus, InspectionStatus, EvidenceStatus); `app/Services/` (business logic); `app/Support/` (helpers); `app/Http/Controllers/{Auth,Admin,...}`, `app/Policies/`, `app/Http/Middleware/`; `config/inspection.php` (the configurable "Proposed" values, PRD 30)
- Questionnaire: `app/Questionnaire/QuestionnaireDefinition.php` (fixed, Version 2; 7 step keys, **6 shown** since 08-12-2026: step 5 Fund Details hidden by `HIDDEN_STEPS`, use `nextStep()` / `prevStep()` / `lastStep()` and `['no']`, never `$step ± 1` or `count($steps)` as the last step; drives rendering, `InspectionValidator`, the blank form). Validation rules: `Product Details/INSPECTION_VALIDATION.md`
- Wizard / offline: `resources/js/wizard.js`, `offline-queue.js`, `camera.js`, `review.js`; pre-fill `InspectionPrefill`
- Map View `MapController` + `map.js` / `map-common.js`; Schedules `ScheduleController` / `ScheduleService`; Rating `app/Rating/`, `RatingService`; Today's Schools `TodaySchoolsController` / `DailySchoolListService`; Holidays `HolidayCalendar`; Notices `NoticeService`; Coverage / Ranking / Network reports under `app/Services/*Report*`
- Masters and imports: `Admin\*Controller`, `MasterImportService`, `ImportMasterFile` job; heavy downloads `App\Http\Middleware\AllowLongDownloads`, `MasterPdf`
- Infrastructure Survey (08-12-2026, separate from inspections): `infra_surveys` (one row per school by UDISE, `school_id`) and `infra_survey_photos` (one row per Google Drive link, `category`); `php -d memory_limit=1024M artisan infra:import [file] [--fresh --force]` (`InfraSurveyImporter`, streaming reader `App\Support\XlsxRows`). Import only, no screens yet.

## Cross-cutting rules (every task)
- Inspection queries shown to a user go through `JurisdictionService::inspections()` / `App\Support\InspectionVisibility` (own + lower levels only).
- School name / UDISE search: `App\Support\SchoolSearch` (`apply()` exact, `live()` for live lists), never a hand-written `like`.
- Show District / Block / Cluster names with `->label` ("KOKRAJHAR (1801)"), never a bare `->name`; selects must load `code`.
- Heavy downloads: write a normal controller method and add its route name to `AllowLongDownloads::ROUTES` (made in the request, no time limit); exports never read `session()` and take filters from the query string. PDFs go through `MasterPdf`, are always `Content-Disposition: attachment`, and links have `download data-no-loader`.
- Filter forms end with `<x-filter-buttons />`; school search boxes use `data-school-suggest`; result regions use `data-filter-region` (`filter-partial.js`).
- JS: import Bootstrap plugins only from `resources/js/bootstrap-lite.js`, never `from 'bootstrap'`; never import from `./app` in a module `app.js` imports (shared helpers in `util.js`). A new icon must be in the generated subset (`npm run icons`, `IconSubsetTest`).
- Anything that deletes evidence files deletes `EvidenceStorage::withThumbs($paths)`.
- Lazy loading throws in tests (N+1 guard): eager-load what a list prints. `QueryBudgetTest` caps main pages; raise a budget only with a reason in ACTION.md.
- Multi-step writes and their audit entry go in one `DB::transaction` (04-12-2026). A new CHECK constraint follows migration `2026_12_04_000001` (MySQL only, skip a rule existing rows break). PDF views include `pdf/partials/header-styles` + `pdf/partials/header` (one header and footer for every report).
- A new NOT NULL timestamp column on MySQL must not get `on update` (check `information_schema.COLUMNS.EXTRA`). Stored times are Asia/Kolkata.
- Any new wizard save endpoint must be safe to replay (`row_uid`, offline queue).
- Settings that change Today's Schools picks go into `DailyDisplaySetting::listStamp()`.
- `throttle:N,M` counts **per route** per user (04-12-2026, `App\Http\Middleware\ThrottlePerRoute`, aliased in `bootstrap/app.php`). Laravel's own key was the user id alone, so the badge polls used up the 6/min of the downloads (429). Tests that skip throttling must name `ThrottlePerRoute::class`.

## Domain rules (do not break)
1. **Jurisdiction scoping.** Every school, user or inspection query a non-admin can reach goes through `JurisdictionService`. Never trust location IDs from the client.
   - **Own name hidden** (25-11-2026): on the viewer's own inspections the report page, wizard step 1 card and school page history print **You** (`officer_id === auth()->id()`); the PDF and the photo stamp keep the name.
   - **Inspection visibility** (25-11-2026): inside the area, an officer sees **their own inspections and those of lower levels only** (District: Block + Cluster; Block: Cluster; Cluster: own). Nobody sees the same or a higher level; State officers and the State Admin see all. `App\Support\InspectionVisibility` (`levelsBelow()`, `apply()`, `sql()` for raw SQL) works on `inspections.officer_level` (the officer's level kept at start, migration `2026_11_25_000010`, also filled by the `Inspection` creating hook). `JurisdictionService::inspections()` applies it, so lists, list PDFs, the report / PDF / photos policy, rating and network reports and dashboard counts follow it; it is also applied to the school page history and counts (`SchoolController`), `School::latestRatedInspection` and `Inspection::previousRating()` (viewer = `auth()->user()`), the next-visit pre-fill (`InspectionPrefill::source()`, the new inspection's officer), teacher-name suggestions, the map (`MapDataService`), coverage (`CoverageReportService`) and the Today's Schools priorities (the officer). Any new inspection query shown to a user must use it.
2. **Users cannot change their own level or jurisdiction.** Transfers end the old `user_jurisdictions` row and create a new one.
3. **Question codes** (e.g. `GOVR_02`) are stable identifiers stored with each answer. Never rename or reuse a code.
4. **Submitted inspections are locked.** Only the State Admin can unlock, and only with a reason; every unlock is audited.
5. **One inspection per officer, per school, per day** (DB unique key). Starting goes through `InspectionStartGuard` (Modification V3):
   - The officer's own open draft (any date) is reopened, never duplicated.
   - Another officer's open draft blocks the school ("being inspected by …"), **but only an officer of the same level** (25-11-2026).
   - A school submitted by another officer **of the same level** is blocked for the rest of the **block window**.
   - Officers of different levels (Cluster, Block, District…) may inspect the same school, even the same day (`InspectionVisibility::sameLevel()` in `InspectionStartGuard`, its Find School badge closures and `ScheduleService::blockedSchools()`). A school is still on one plan and one Today's Schools list per day.
   - **Inspection Rules** (26-11-2026, State Admin, **Admin Settings → Inspection Rules**):
     - Code: `admin.inspection-rules` / `.update`, `Admin\InspectionRuleController`; one row in `inspection_start_settings` (`App\Models\InspectionStartSetting::current()`, memoized per request). Audited `inspection_rules_updated`.
     - `repeat_window` sets the block window: `month` (default, the calendar month), `week` (Mon–Sun), `day` or `none`. `window()` / `reopensOn()` / `windowLabel()` give the dates and the wording.
     - **None** removes only the block after a submission; a same-level open draft still blocks.
     - `cross_level` (default on): switched off, an inspection (draft or submitted, not cancelled) by an officer of **another level on the same day** blocks the school for that day (`OTHER_LEVEL_TODAY`, `InspectionStartGuard::otherLevelToday()`, the Find School badge `other_level_today`, and the planner / Today's Schools check in `blockedSchools()`).
     - The guard constant `OTHER_MONTH` keeps its name for the window block. Use `otherInWindow()` (`otherThisMonth()` is an alias).
     - **Near the school** (03-12-2026, same page, same Save): `radius_check` (default on) + `radius_m` (default 500, 50–5000) in `school_display_settings` (`SchoolDisplaySetting::current()`), read only by `App\Support\StartRadius`. No env / config override (`START_RADIUS_CHECK` removed); `tests/TestCase.php` turns it off for tests. Not the Coverage Settings distance (coverage report only).
     - The page lists every rule point by point with **Now / Default** (`InspectionRuleController::rules()`, `DEFAULTS`). A new inspection rule goes into that list too.
   - Cancelled inspections never block.
   - Blocked attempts are audited (`inspection_start_blocked`).
6. **Evidence lives on the `private` disk** under random names. It is served only through a controller that checks permission. Photos come from the in-app camera **or the phone gallery** (Modification V1). Both go through the same browser pipeline: resize to ≤1600 px, JPEG, stamp strip, SHA-256. Gallery photos are stored with `source = gallery` and labelled "From gallery" in the report and PDF. In the inspection PDF every photo prints at the same size (25-11-2026): `App\Support\PdfPhoto` fits each one, uncropped, into a 1200 × 900 (4:3) light canvas as JPEG (`ReportController::pdf()`), because DomPDF has no object-fit. An upload with the same `evidence_uid` is idempotent. Since 23-11-2026 the camera (`resources/js/camera.js`, `geoState`) shows "Getting location…" while the location loads and keeps **Use photo** disabled; a photo taken meanwhile is stamped again when the location arrives (`restampShot()`), and only a failed location falls back to the required no-location reason.
7. **The audit log is append-only.** Use `AuditLogger::log()`; never update or delete rows (the `AuditLog` model refuses both).
   - The single exception (Modification V13) is `HousekeepingService::purgeAudit()`, run by `audit:purge` or by the State Admin.
   - It first writes the entries older than `audit_retention_days` to an Excel archive (`private:audit-archive/`), then deletes them, and logs `audit_purged`.
   - A schedule's history (`InspectionSchedule::history()`) loses entries older than the cutoff; the archive keeps them.
8. **Server time** is the source of truth for inspection date and time.
   - **Stored times are in the application time zone** (Asia/Kolkata), 26-11-2026:
     - The phone sends a photo's `taken_at` in UTC (`toISOString`). `EvidenceController` converts it before saving.
     - MariaDB / MySQL with `explicit_defaults_for_timestamp` OFF add `ON UPDATE CURRENT_TIMESTAMP` to the first NOT NULL TIMESTAMP of a table. That rewrote `inspections.started_at` on every save. Migration `2026_11_26_000008` removed it (also from `inspection_ratings.calculated_at` and `otp_verifications.expires_at`) and repaired the data.
     - A new NOT NULL timestamp column needs a check on MySQL: `information_schema.COLUMNS.EXTRA` must not say `on update`.
9. **Employee photo** (`users.photo_path`, required at registration, JPG/JPEG/PNG ≤ 2 MB) and the identity proof live on the `private` disk. The photo is served only via `admin.users.photo` (self, approver or user manager in jurisdiction); render it with `<x-user-avatar :user="..." />`. Since 27-11-2026 employee photos and school (gallery) photos are **JPG / JPEG / PNG only, at most 2 MB** (server `mimes` + `mimetypes` + `max`, picker `accept`). A chosen file of another type or over 2 MB is refused with a warning by `checkPhotoFile()` in `resources/js/image-shrink.js` (register, profile, gallery); it is not shrunk silently. Since 27-11-2026 the officer may also view their own identity proof (`admin.users.id-proof`). **My Profile shows it on the page** (Identity proof card: an image preview that opens the popup, a PDF tile with View, or "No identity proof uploaded"; the partial is included with `trigger => false`); the admin user page keeps the View identity proof button and popup (`partials/id-proof-modal`, loaded on open through `[data-lazy-src]` in `app.js`). Only views by someone other than the officer are audited `id_proof_viewed`.
10. **Schedules** (New Module 2): one plan per officer per day and a school on at most one plan per day (DB unique keys). Only the officer or a higher officer covering them may change a plan; every step is audited.
11. **Ratings** are derived data: never edit `inspection_ratings` by hand. A scheme is never changed in place; saving settings creates a new version, so each rating keeps the scheme it was calculated with.
12. Login asks a math CAPTCHA every time (`AppSupportMathCaptcha`, `LOGIN_MATH_CAPTCHA`; off in phpunit.xml, tests enable it with `config([...math_captcha => true])`). Answers are always positive whole numbers (27-11-2026: subtraction is 10–20 minus 1–9; the answer box takes digits only). Phase 1 has **no OTP**. **Forgot password** (27-11-2026, `/forgot-password`): Mobile number + Date of birth + New / Confirm password (eyes) reset it directly (`password.dob`, `PasswordController::resetWithDob()`, throttle 10/10 min): math CAPTCHA first, 5 failed tries per mobile per 30 min (`RateLimiter` `pw-dob:{mobile}`), one message for every failure ("The mobile number and date of birth do not match an active account."), only Active / Locked users with a `date_of_birth` (a Locked one is unlocked), audited `password_reset_dob` / `password_reset_dob_failed`. The "Send a reset link instead" email option is **hidden from the page** (27-11-2026); its route `password.email` / `sendLink()` and the reset form still work. Officers without a DOB ask the State Admin. `OtpService` exists with a log driver, ready for Phase 2.
13. **Record IDs in URLs are encrypted** (V6 Module 4). Route-bound models use `App\Models\Concerns\HasEncryptedRouteKey`, which issues `App\Support\UrlId` tokens; a numeric or edited ID returns 404.
    - Pass the model, or `Model::routeKeyFor($id)`, to `route()`, never a raw `$x->school_id`.
    - JSON for JS carries a `key` field for URL placeholders (`__ID__`).
    - A new route-bound model must use the trait.
    - Query-string filters (`?cluster=`) stay numeric and are scoped by `JurisdictionService`.
14. **Passwords are RSA-encrypted in the browser** (V6 Module 5).
    - `resources/js/password-encrypt.js` handles every form with `password`, `password_confirmation` or `current_password`.
    - The global web middleware `DecryptPasswordFields` decrypts them before validation (`App\Services\PasswordCrypto`, keys from `php artisan security:keys` in `storage/app/private/keys`).
    - Plain text is refused unless `PASSWORD_ENCRYPTION_REQUIRED=false` (as in phpunit.xml) or load-test mode is on.
    - In tests, post `app(PasswordCrypto::class)->encryptForSession($pw)` after a GET, which creates the nonce.
    - Never submit a password form with `form.submit()`: it skips the submit event, so the password is not encrypted.
15. **One active officer per cluster** (Cluster level), and since V16 (27-11-2026) **one District Programmer per district and one Block MIS per block** (`AreaOfficerGuard::rule()` / `holder($level, $loc, $except, $designationId)`). Other State, District and Block officers are not limited and may share an area.
    - Active or Locked officers hold the area. Pending, Rejected and Inactive officers do not.
    - Also checked when the admin changes a designation to District Programmer / Block MIS; "Other" typed as an existing designation counts as it at registration.
    - Checked at registration, approval, re-activation and transfer.
    - The message names the existing officer with a masked mobile.
16. **VSK users** (09-12-2026, `UserLevel::Vsk`, FEATURE_NOTES "VSK"): added by the State Admin only (**Users → Add user**, never registered), on **one or more districts** (`vsk_districts` + the jurisdiction row; scope through `User::vskDistrictIds()`); they see **only Cluster-officer (CRCC) inspections** of it (`InspectionVisibility`), never inspect or plan, and their follow-up notes / video calls / **verifications** live in `inspection_vsk_notes` / `vsk_calls` / `inspection_verifications` (+ `_items`, codes `VER_xx` stable like question codes): they never change the inspection. The Jitsi server and low-bandwidth link settings come from `VideoCallSetting` (Admin Settings → Video Call Settings), not the env. A new loop over levels that means "inspecting officers" uses `UserLevel::officerLevels()`, not `cases()`.

## Conventions
- Validate with Form Requests and authorize with policies/gates; keep controllers thin and put logic in services.
- Mobile-first UI: touch targets ≥ 44px, one wizard step per screen on mobile, bottom nav on phones. Reuse the components in `resources/views/components`.
- Field size standard: every input, select, number stepper and button is **14 px text and 40 px tall** on desktop / tablet. Phones (md and down) use 16 px and 44 px (iOS zoom guard and touch targets). This comes from `$field-fs`, `$num-fs` and `$input-btn-padding-y` in `app.scss`, so don't add per-page font sizes for fields.
- Organisation name (27-11-2026): always "Samagra Shiksha Axom" (was "Samagra Shiksha, Assam" / "Samagra Shiksha Abhiyan, Assam") in headers, PDFs, Excel and the UI.
- Theme: Samagra Shiksha palette (blue `#1565c0`, green `#1e9b4b`, orange `#f39223`), base font 0.875rem. Logos are in `public/logo/` (`ASSAM GOVT LOGO.png`, `SSA LOGO.png`). The sidebar opens as an icon rail **by default** (23-11-2026; `localStorage` `si-sidebar = full` keeps it open after the user presses the highlighted Expand button). Rail icons show a styled name popup (`.si-nav-tip`, because `.app-sidebar` clips overflow), not the browser title. Since 26-11-2026 the phone menu, the rail button and the popups live in `resources/js/sidebar.js` (delegated handlers, set up once).
- **Never import from `./app`** in a module that `app.js` imports. Shared helpers go in `resources/js/util.js` (`escapeHtml`). `downloads.js` imported `./app`; Vite bundled `app.js` twice, every handler ran twice, and the sidebar button folded and unfolded on one click (fixed 26-11-2026).
- Production: see the checklist at the bottom of `.env.example`. With `APP_ENV=production`, URLs are forced to HTTPS.
- Lists paginate at 25 rows.
- **Mandatory fields** (28-11-2026): put `required` on the field and give it a label (`for=id`, a wrapping `<label>`, or a `.form-label` just above it / above its `.input-group`); `resources/js/required-star.js` adds the red `*` (`.req.req-auto`) to that label, and removes it when the field stops being required (MutationObserver: swapped sections, modals, conditional fields). Radios / checkboxes, `[data-no-star]` and wizard questions (`.q-req`) are skipped; a label that already has `.req` keeps it. Don't hand-write new stars, and use `class="req"` (not `text-danger`) where one exists. `RequiredStarTest` renders the main forms and fails when a required field has no label.

## Testing safety
- Tests must run on in-memory SQLite only. `tests/TestCase.php` aborts if the connection is anything else.
- **Never run `php artisan test` while the config is cached.** A cached config makes phpunit.xml be ignored, and RefreshDatabase would wipe MySQL. Run `php artisan config:clear` first.

## Product documents
All product and technical documents live in **`Product Details/`**:
- the technical set (database, architecture, mechanism, roles, UI, diagrams, audit, roadmap)
- `PROJECT_DOCUMENT.md`, `INSPECTION_FORM_DOCUMENT.md`, `NEW_MODULES_PLAN.md`, `DB_INDEXING.md`, `LOAD_TEST.md`, `BROWSER_SUPPORT.md`
- `Requirements/`: copies of `Documents/`, which stays the master copy
- the combined Word file `School_Inspection_Product_Details.docx`

When a document changes, rebuild the Word file.

## ACTION log
After completing each meaningful action (feature, migration, fix, config change), append an entry to **`ACTION.md`**: date, what was done, files touched, result or verification.

New feature / module notes go into **`FEATURE_NOTES.md`** (the right module section), not into this file; add a line here only for a rule every task needs.
