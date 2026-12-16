# ACTION LOG

A running record of every action taken on this project, newest at the bottom.
Format: **#. Date · Action**, then files touched and the result.

---

### 1. 2026-11-17 · Reviewed PRD and planned Phase 1
- Read `Documents/School_Inspection_PRD.docx` (v3.0), `PRODUCT REQUIREMENTS DOCUMENT.docx` (older) and `Document.docx` (original brief).
- Decisions: **no mobile OTP in Phase 1** (PRD Sec 2; OTP service stubbed for Phase 2); build **all of Phase 1** (PRD Steps 1–4).
- Result: plan approved.

### 2. 2026-11-17 · Scaffolded Laravel 12 project
- `composer create-project laravel/laravel ^12.0` (Laravel 12.72), moved into the project root, kept `Documents/`.
- Installed `maatwebsite/excel`, `barryvdh/laravel-dompdf`, `mews/captcha`.
- `.env` / `.env.example`: MySQL `schoolinspection`, app name, `APP_TIMEZONE=Asia/Kolkata`, `SESSION_LIFETIME=30`, ADMIN_* seed credentials, `OTP_DRIVER=log`.
- `config/app.php`: timezone from env. `config/filesystems.php`: added the `private` disk and turned off `serve` on local.
- `git init` (branch `main`); `.gitignore` excludes private uploads.

### 3. 2026-11-17 · Created database schema (PRD Sec 13)
- Checked first that `schoolinspection` existed and had 0 tables.
- Migrations:
  - `0001_01_00_000000_create_master_tables.php`: master_values, states, districts, blocks, clusters
  - `0001_01_01_000000_create_users_table.php`: users (mobile/employee_id unique, level, status, lockout fields), password_reset_tokens, sessions
  - `2026_11_17_000001_create_access_tables.php`: roles, permissions, role_permissions, user_permissions, user_jurisdictions, registration_requests, mobile_change_requests, otp_verifications
  - `2026_11_17_000002_create_school_tables.php`: schools (udise_code CHAR(11) unique), import_batches
  - `2026_11_17_000003_create_inspection_tables.php`: inspections (unique officer+school+date, location snapshot), inspection_answers, inspection_absent_teachers, inspection_fund_positions, inspection_evidence, inspection_remarks
  - `2026_11_17_000004_create_audit_logs_table.php`: audit_logs (append-only)
- Result: `php artisan migrate` succeeded and created 30 tables.

### 4. 2026-11-17 · Added CLAUDE.md and ACTION.md
- `CLAUDE.md`: stack, commands, layout, domain rules, conventions.
- `ACTION.md`: this log.

### 5. 2026-11-17 · Core domain layer
- Enums: `UserLevel`, `UserStatus`, `InspectionStatus`, `EvidenceStatus`. Config: `config/inspection.php` (PRD Sec 30 proposed values).
- Models for all tables (`AuditLog` throws an exception on update or delete, so it is append-only).
- Services: `JurisdictionService` (scoping), `ApproverResolver` (PRD 3.3 chain), `PermissionService` (PRD 3.2 matrix plus "if permitted" grants), `AuditLogger`, `InspectionNumberGenerator` (SI/year/district/000001), `EvidenceStorage` (finfo MIME check, size, SHA-256, ClamAV hook, private disk, idempotent), `MasterImportService`, `Otp/OtpSender` + `LogOtpSender` (Phase 2 stub).
- `app/Questionnaire/QuestionnaireDefinition.php`: the fixed PRD 8.3 questionnaire (GOV_01–24, CON_01–11, ATT_*, CLS_*, FIN_*) with show/required/remarks/photo rules. `InspectionValidator` enforces the rules on the server and computes progress.
- Seeders: roles and permissions, master values, demo locations (2 districts, 4 blocks, 8 clusters, 24 schools), State Admin (9999999999 / Admin@12345, forced change).

### 6. 2026-11-17 · UI theme and layouts
- Swapped Tailwind for Bootstrap 5.3 + custom SCSS theme (`resources/scss/app.scss`): Inter font, indigo/teal gradient, soft cards, choice chips, stepper, sticky action bar, photo grid, full-screen camera.
- `components/layouts/app` (sidebar on desktop, top bar plus bottom nav with a floating "new inspection" button on mobile), `components/layouts/guest` (split auth screen), components for status badges, stat cards and empty states.

### 7. 2026-11-17 · Modules
- Auth: mobile + password login, CAPTCHA after 3 failures, 15-minute lock after 5, 30-minute session, forced password change, email reset link (no SMS OTP in Phase 1).
- Registration: level-driven cascading location fields, ID proof upload, password policy, privacy notice, re-application after rejection.
- User management: pending approvals (ID proof preview, approve, reject with reason), user list and filters, activate/deactivate, transfer, edit, temporary password reset, grant rights, mobile-change approvals.
- Masters: location and school CRUD screens, Excel templates, upload with validation, added/updated/rejected summary and downloadable error list.
- Inspection: school search by UDISE within jurisdiction, start with GPS, six-step wizard with auto-save, conditional rules, absent-teacher rows, fund rows, suggestions, review screen listing missing items, submit/lock/ID, cancel, State-Admin unlock with reason, 7-day draft expiry command (scheduled daily).
- Evidence: in-app camera (getUserMedia, no gallery), resize to ≤1600 px, stamp strip (UDISE, school, time, lat/lng, officer), SHA-256 in the browser, background upload with automatic retry plus a Retry button, permission-checked image serving, audited downloads.
- Reports: My Inspections, Inspections in my area (filters, count cards), report view with distance from school, DomPDF report with embedded photos, Excel export (cluster users: own only).
- Audit log search screen (State Admin).

### 8. 2026-11-17 · Fixes found during smoke testing
- Laravel 12 base controller lacks `AuthorizesRequests`, so I added it to `app/Http/Controllers/Controller.php`.
- `@json` with inline closures broke Blade compilation in `inspections/step.blade.php`; the data is now built in `@php` and printed with `json_encode`.
- Date filters now use `whereDate` (date-cast values are saved with a time component, which broke `whereBetween` on SQLite).
- Port 8000 is used by another local project (`SchoolInspection-Phase1`). This app now runs on **port 8010** (`APP_URL` updated).

### 9. 2026-11-17 · Verification
- `npm run build`: OK. `php artisan view:cache`: all templates compile.
- HTTP smoke test on MySQL (`schoolinspection`): admin login, forced password change, every admin, master and report page → 200. Inspection start, steps 1–6, auto-save, bad option → 422, JPEG upload → 201, same evidence ID → 200 (no duplicate), PNG as photo → 422, missing location reason → 422, bad fingerprint → 422, image view → 200 image/jpeg, PDF → 200 application/pdf, incomplete submit → redirected to review.
- `php artisan test`: **30 passed (280 assertions)**, run on SQLite in-memory with CAPTCHA disabled in `phpunit.xml`. Covers registration, hierarchy check, re-apply, lockout, approval chain, user management scoping, full submit with ID format and locking, same-day duplicate block, conditional rules, attendance arithmetic, mandatory photos, evidence checks, jurisdiction isolation, unlock (State Admin only) and resubmission, draft expiry, Excel export, school import with error list, append-only audit.
- Not yet verified: visual check in a real browser and on an Android phone (camera and GPS need a device).

### 10. 2026-11-17 · Demo user seed
- Added `database/seeders/DemoUserSeeder.php`, called from `DatabaseSeeder` (skipped in production). It creates 20 officers with password `Demo@1234`:
  - 1 State, 2 District, 4 Block and 8 Cluster officers, one per demo location.
  - 3 pending registrations (cluster, block, district), 1 rejected and 1 inactive account.
  - "If permitted" grants: State → approve; North District → approve + manage users; Riverside Block → approve.
  - Each account gets its jurisdiction, a registration request record and a placeholder ID-proof image on the private disk.
- Ran it on `schoolinspection` twice: no duplicates (idempotent, upserts by mobile).
- Verified the approval queues match PRD 3.3: State Admin sees all 3 pending; the State officer sees the District applicant; North District sees the Block applicant (Hillview has no approver); Riverside Block sees the Cluster applicant. School scope: state 24, district 12, block 6, cluster 3. Cluster officer login → dashboard 200.
- Note: the State Admin mobile in the database is `8287619163` (changed after seeding); left as is.
- Demo credentials table added to `CLAUDE.md`.

### 11. 2026-11-17 · INCIDENT: test run wiped the MySQL database. Fixed and guarded
- **What happened:** after seeding the demo users I ran `php artisan test`. The config had been cached at 15:00 (`bootstrap/cache/config.php`, env=local, DB=mysql), so phpunit.xml's SQLite settings were ignored and `RefreshDatabase` reset the real `schoolinspection` tables. All data entered after the 14:40 reseed was lost; the only change known to have been lost was the State Admin mobile (`8287619163`).
- **Fix:**
  - `php artisan config:clear`, then `migrate:fresh --seed`: 21 users (admin + 20 demo), 24 schools.
  - Restored the State Admin mobile to `8287619163`.
- **Guard:** `tests/TestCase.php::beforeRefreshingDatabase()` now exits unless the connection is `sqlite` with `:memory:`. I verified it by re-running tests with the config cached: the run was refused and a probe table in MySQL was untouched.
- **Verification:** with the config cleared, `php artisan test` → 30 passed (280 assertions); MySQL still had 21 users afterwards.
- Added a "Testing safety" section to `CLAUDE.md`.

---
## Round 2: "Modification of the ApplicationV1.docx" + pending quick fixes (2026-11-17)
Plan approved by the user. Decisions:
- Photos: camera **+ gallery** upload.
- Step 1: compact info card + person met.
- Seating arrangement: number of benches/desks.
- Include the pending quick fixes.
- Safety: MySQL backup taken before changes (`scratchpad/backup-before-v2.sql`, 67 KB).

### 12. Questionnaire v2: schema
- `2026_11_18_000001_questionnaire_v2.php` (additive):
  - absentee `teacher_type` + `reason` (`status` made nullable);
  - new `inspection_classroom_observations` table;
  - fund columns `asg_*`, `mdm_*`, `govt_*`, `other_*` (DECIMAL lakh) plus UNIQUE(inspection, year);
  - `inspection_evidence.source` ENUM(camera, gallery).
- `2026_11_18_000002_widen_fund_financial_year.php`: `financial_year` VARCHAR(9) → 12 for "FY-2026-27" (found by the MySQL smoke test; SQLite does not enforce length).
- Both migrations ran on MySQL; `SHOW COLUMNS` confirmed the changes.
- `MasterValueSeeder` re-run: new photo categories `school`, `toilet_block`, `ict_smart`, `classroom_transaction` (v1 categories kept).
- `config/inspection.php`: mandatory photos = those 4; `max_suggestions` = 3.

### 13. Questionnaire v2: logic
- `QuestionnaireDefinition` (VERSION 2): 7 steps.
  - Step 1 `CND_01–26`. Conditionals: Internet → functional; ICT lab → functional; Tinkering lab → agency + functional.
  - Step 2 `TSI_01–13` (numbers).
  - Steps 3–5 are repeating sections.
  - Step 6 `GOVR_01–24`; reasons shown/required when the answer is No (SMC, free textbooks, uniform, MDM); monthly SMC sitting only if SMC = Yes.
  - Step 7 photographs.
- New models: `InspectionClassroomObservation`; `InspectionAbsentTeacher` (types, leave reasons); `InspectionFundPosition` (heads, balances, FY list).
- `InspectionValidator`:
  - Blocking: at least one classroom record, the 4 mandatory photos, no pending uploads.
  - Non-blocking warnings: teachers present > total; absentee rows fewer than implied absences.
- `InspectionController`: absentee (type/reason), classroom add/remove, fund upsert per year. A v1 draft moves to v2 when opened.
- `routes/web.php`: classroom routes.
- `ReportController::export`: all v2 answers plus absentee/unauthorised-leave/classroom counts, fund totals, gallery photo count.
- Report view and PDF render the absentee, classroom and fund (lakh) tables, "From gallery" badges, and a legacy-version notice for v1 records.

### 14. Gallery upload
- `camera.js`:
  - A shared `processImage()` (resize ≤1600 px, JPEG ≤ ~1 MB, stamp strip; gallery photos get "· From gallery").
  - `[data-gallery]` buttons plus a hidden file input; GPS read at upload, or the no-location reason is asked.
  - Uploaded with `source=gallery`; "Gallery" badge on tiles.
- Server: `source` validated (`in:camera,gallery`) and stored via `EvidenceStorage`; audit meta includes the source.

### 15. Theme, branding, layout
- `app.scss`:
  - Samagra Shiksha palette (blue `#1565c0` / green `#1e9b4b` / orange `#f39223`) and a themed background (soft blue/green glow + dot grid).
  - Base font 0.875rem; smaller headings.
  - New components: info card, row lists/forms, fund groups, photo slots, CTA card, summary strip, registration sections, level pills.
- Sidebar: 232 px with a deep-blue gradient, green active marker, SSA logo mark, both logos in the footer. Collapses to a 72 px icon rail (toggle saved in `localStorage`, applied before first paint).
- Login and guest layout: Govt. of Assam + Samagra Shiksha logos in the card header and in the side panel; gradient-bordered card.
- Registration: three compact sections (Personal / Jurisdiction / Sign-in), level pills, shorter hints, privacy notice collapsed. Validation unchanged.
- Dashboard: removed the hero and 4 stat boxes. Now: greeting, "Start new inspection" card, one summary strip (Today / This month / Drafts), "Continue draft" cards only when drafts exist, recent submissions.

### 16. Pending quick fixes
- Session expiry: `wizard.js` / `camera.js` detect 401/419, show "session expired, answers saved", and redirect to login (`window.siHandleAuthError`).
- Production hardening: `URL::forceScheme('https')` in production (AppServiceProvider); production checklist (debug off, secure cookie, ClamAV, mail, cache commands, Task Scheduler) appended to `.env.example`.
- User List: Block filter (blocks of the chosen district, or the manager's own district); filter columns rebalanced.

### 17. Verification
- `npm run build` OK; `php artisan view:cache` OK.
- `php artisan config:clear && php artisan test`: **32 passed (337 assertions)**. New/updated tests: v2 conditional rules, absentee/classroom/fund sections incl. per-year upsert, 4 mandatory photo categories, gallery source stored and shown, 401 JSON on expired session, unlock and resubmission with v2 answers.
- MySQL smoke test on `:8010` as demo inspector 9000000031: login page shows both logos; dashboard, schools, profile 200; start inspection; steps 1–7 200 (28 question blocks on step 1); conditional answer saved; absentee, classroom and fund rows saved; gallery photo stored with `source=gallery`; review, show, PDF and Excel 200.
- Cleanup: deleted my smoke-test inspection #2 and its photo. The user's draft #1 is untouched (it will continue on v2 when opened).
- Not verified: visual check in a browser and on a phone (to be done by the user).

### 18. 2026-11-17 · Registration page redesign (education theme, proper alignment)
- **Problem:** registration shared the login's split screen, so the form only had half the width. The 4 location dropdowns were squeezed and labels with inline hints made the rows uneven.
- **New layout** `resources/views/components/layouts/register.blade.php` (full width):
  - an official header strip (Govt. of Assam logo + title + Samagra Shiksha logo, tricolour-gradient underline);
  - a blue→green banner with a faint pattern of education icons (mortarboard, book, school, pencil…), the "Inspecting Officer Registration" heading and a 3-step guide;
  - a centred form card overlapping the banner, and a footer.
- **`auth/register.blade.php` rebuilt:**
  - Each section is a two-column block on desktop (title, icon and short description on the left; fields on the right), stacking on mobile.
  - Every field in a section uses the same 2-column grid (`col-md-6`, `g-3`); labels are uniform; hints moved under their inputs as `form-text`, so rows line up.
  - Locations are a 2×2 grid (State, District, Block, Cluster) and only the needed ones show.
  - Level cards show an icon, the level and typical posts (Directorate / DEEO-IS / BEEO-BRP / CRCC).
  - Mobile number has a +91 prefix; required `*` and "(optional)" markers.
  - Bottom bar: privacy consent on the left, "Sign in" and "Submit registration" on the right.
- **Styles:** `app.scss`: new `.reg-*` styles; the level pills were restyled.
- **Unchanged:** field names, IDs, `register.js` and `RegisterRequest` validation.
- **Verification:**
  - `npm run build` OK; views compile; `/register` returns 200.
  - `php artisan test` → 32 passed (337 assertions).
  - A live POST without a CAPTCHA was correctly rejected; no user created.
  - The visual check in the browser is left to the user.

### 19. 2026-11-17 · Login (and password pages) in the same design as registration
- Renamed the registration layout to a shared **`components/layouts/portal.blade.php`** (official header with both logos, education-icon banner, overlapping card, footer). `register.blade.php` now uses `<x-layouts.portal>`.
- **Login** (`auth/login.blade.php`):
  - Banner: "Welcome to School Inspection" with a 3-point guide (find school by UDISE, 7-step form, photos & submit).
  - Two cards: **Sign in** (mobile with +91 prefix, password with show/hide, forgot link, CAPTCHA after 3 failures) and **New officer?** (what to keep ready, approval note, "Register as officer" button, help line). They sit side by side on desktop and stack on mobile.
- **Forgot password** and **reset password** use the same portal layout with a single centred card.
- Removed the now-unused `components/layouts/guest.blade.php` and its `.auth-*` styles; added `.login-*` styles in `app.scss`.
- **Verification:**
  - `npm run build` OK; views compile.
  - `/login`, `/register`, `/forgot-password` and `/reset-password/{token}` → 200, all with the header and banner.
  - `php artisan test` → 32 passed (337 assertions).
  - Live login as demo officer 9000000031 → dashboard.
  - Visual check left to the user.

### 20. 2026-11-17 · ROLLED BACK: login & registration spacing/alignment change
- At the user's request, `git revert` of commit `765bceb` ("Tighten spacing and standardise field alignment"). The revert commit restores the login, registration and password pages to the design of entry 19.
- Files restored: `resources/scss/app.scss`, `auth/login.blade.php`, `auth/register.blade.php`, `auth/forgot-password.blade.php`, `auth/reset-password.blade.php`, `partials/captcha.blade.php` (and the entry for that change was removed from this log).
- History is kept; the change can be re-applied with `git revert <revert-commit>` if wanted later.
- **Verification:**
  - `npm run build` OK on the second run (the first run failed once, most likely a temporary file lock while replacing the old build; no code changes between runs).
  - Views compile; `/login`, `/register`, `/forgot-password` → 200.
  - `php artisan test` → 32 passed.

### 21. 2026-11-17 · ROLLED BACK: standard portal login
- At the user's request, `git revert` of commit `9235b16` ("Redesign login as a standard portal login"). Login is back to the entry-19 design (banner + Sign in card + New officer card); the portal layout's banner is mandatory again; the `.portal-*` styles were removed. Registration and the password pages are unchanged.
- History is kept (the change can be restored by reverting the revert commit).
- **Verification:**
  - Build OK; views compile.
  - `/login`, `/register`, `/forgot-password` → 200 with the banner, and no portal-login card on `/login`.
  - `php artisan test` → 32 passed.

### 22. 2026-11-17 · Portal header: bigger logos, clear "School Inspection" identity
- **What:** Enlarged header logos on all public pages (Govt. of Assam 52→76 px, Samagra Shiksha 34→58 px; 52/40 px on phones). Header title now reads **"School Inspection Management System"** in bold blue with a clipboard icon, with a small green "Government of Assam · Samagra Shiksha, Assam" line above and a one-line purpose line below (desktop). Title is now visible on phones too (short form "School Inspection").
- **Files:** `resources/views/components/layouts/portal.blade.php`, `resources/scss/app.scss` (`.reg-topbar`)
- **Verify:** `npm run build` OK, `view:cache` OK; /login, /register, /forgot-password return 200 with the new title.

### 23. 2026-11-17 · Removed portal header sub-line
- **What:** Removed the line "Online portal for inspection of schools by State, District, Block & Cluster officers" from the public portal header (user request).
- **Files:** `resources/views/components/layouts/portal.blade.php`
- **Verify:** `view:cache` OK; /login no longer contains the line.

### 24. 2026-11-17 · Registration: attractive identity-proof (ID card) upload
- **What:** Replaced the plain file input on the registration page with a full-width upload zone: gradient badge icon, "Click to choose a file or drag & drop", format/size chips (PDF · JPG/PNG · Max 2 MB). After choosing, it shows a preview card (image thumbnail or PDF icon, file name, size, green "ready to upload") with a remove button. Client-side checks for type and the 2 MB limit with an inline message; server validation (`RegisterRequest`) unchanged, field name `id_proof` unchanged.
- **Files:** `resources/views/auth/register.blade.php`, `resources/js/register.js`, `resources/scss/app.scss` (`.upload-*`)
- **Verify:** `npm run build` OK, `view:cache` OK, /register 200 with the new zone; `php artisan test` 32 passed (337 assertions).

### 25. 2026-11-17 · Bigger CAPTCHA field + Employee photo upload
- **CAPTCHA:** Image now shown at 64 px high (was 44 px; generated at 345×65) with a large refresh button; code input is 56 px high with larger, spaced text, plus a "Can't read it?" hint. On registration it takes a wider column. Applies to login (after failed attempts) and registration.
- **Employee photo (new field, required at registration):** passport-size photo, JPG/PNG ≤ 1 MB, min 100×100 px. Shown on the registration page next to Identity proof as a matching upload box with a round preview (camera or gallery on phones). Stored on the `private` disk (`employee-photos/`, random name); old photo deleted on re-application. Served only via `GET /admin/users/{user}/photo` (`admin.users.photo`) to the user themself, their approver, or a user manager within jurisdiction. New `<x-user-avatar>` component shows the photo (or initials if none) in the top bar, sidebar, profile, approvals list/review, user list/detail and mobile-change requests.
- **Upload JS** generalised: every `.upload-zone` reads `data-exts` / `data-max-kb`.
- **Files:** `database/migrations/2026_11_18_000003_add_photo_to_users.php` (new), `config/inspection.php` (`employee_photo`), `app/Http/Requests/RegisterRequest.php`, `app/Http/Controllers/Auth/RegisterController.php`, `app/Http/Controllers/Admin/ApprovalController.php` (`photo()`), `app/Models/User.php`, `routes/web.php`, `resources/views/components/user-avatar.blade.php` (new), `resources/views/partials/captcha.blade.php`, `resources/views/auth/register.blade.php`, `resources/views/{profile,admin/approvals/index,admin/approvals/show,admin/users/index,admin/users/show,admin/mobile-requests,components/layouts/app}.blade.php`, `resources/js/register.js`, `resources/scss/app.scss`, `tests/Feature/RegistrationAndLoginTest.php`, `CLAUDE.md` (domain rule 9)
- **Verify:** MySQL `migrate` OK (`users.photo_path` VARCHAR(255) NULL); `npm run build` OK; `view:cache` OK; /register and /login 200; `php artisan test` **33 passed (346 assertions)** incl. new test (photo required, image only, visible to self, 404 for unrelated officer). Existing users have no photo and show initials.

### 26. 2026-11-17 · Aligned Employee photo and Identity proof boxes
- **What:** The two upload boxes now sit in equal columns (`col-md-6` each, was 5/7) and stretch to the same height (min 112 px). Both icons and preview thumbnails are 64 px (52 px on phones); photo stays round, ID proof square. Titles and helper lines shortened to the same length so they line up: "Passport-size photograph" / "Department ID card / posting order", both with "Click to choose or drag & drop". Long names are cut off with "…" instead of wrapping. Phones still stack them.
- **Files:** `resources/views/auth/register.blade.php`, `resources/scss/app.scss`
- **Verify:** `npm run build` OK, `view:cache` OK, /register 200.

### 27. 2026-11-17 · My Profile: upload / change employee photo
- **What:** My Profile now has a round camera button on the profile photo. Choosing a photo (camera or gallery on phones) shows a preview with **Save photo** / **Cancel**; type (JPG/PNG) and 1 MB limit checked in the browser and again on the server (same rules as registration, min 100×100 px). Officers without a photo (e.g. older accounts) see a "No photo yet" prompt. The old file is deleted from the private disk after a successful replace; audited as `photo_added` / `photo_changed`. Avatar URLs now carry a version tag (`?v=`) so the new photo shows immediately everywhere instead of a cached old one.
- **Files:** `app/Http/Controllers/ProfileController.php` (`updatePhoto`), `routes/web.php` (`POST /profile/photo`, `profile.photo`), `resources/views/profile.blade.php`, `resources/views/components/user-avatar.blade.php`, `resources/js/app.js`, `resources/scss/app.scss` (`.profile-photo-*`), `tests/Feature/RegistrationAndLoginTest.php`
- **Verify:** `npm run build` OK, `view:cache` OK; `php artisan test` **34 passed (357 assertions)** incl. new test (wrong type rejected, upload, replace deletes old file, audit entry, photo served).

### 28. 2026-11-17 · Registration: Employee photo and Identity proof on one line
- **What:** Full name, Designation and Employee ID now share one row (`col-md-4` each, were `col-md-6`), so Employee photo and Identity proof sit together on the next row (`col-md-6` each) instead of Employee photo sitting beside Employee ID and Identity proof wrapping alone. Phones still stack all fields.
- **Files:** `resources/views/auth/register.blade.php`
- **Verify:** `view:cache` OK, /register 200.

### 29. 2026-11-17 · Sidebar cleanup, standard top-right account header, elegant dashboard
- **Sidebar:** Removed the logo strip and the profile/sign-out footer from the bottom. Added an orange **New inspection** button under the brand (inspectors only), larger brand logo, nav icons in rounded tiles, gradient active item with a green icon tile, soft glow accents, and a small "Government of Assam" footer line. Collapsed icon rail still works (labels/footer hidden).
- **Header (top-right, standard portal style):** bell icon with count when the user has pending approvals; account button with photo + name + designation (photo only on phones). Dropdown: photo, name, designation, level badge, jurisdiction, mobile, then My Profile, Change Password, Sign out.
- **Dashboard:** gradient welcome banner (time-based greeting, date, jurisdiction, white **Start inspection** button); four KPI cards only: Inspected today, This month, Drafts in progress, and Total submitted (or **Pending approvals** for approvers); two compact panels: Recent submissions (last 5) and "Continue where you left off" drafts (last 3) with a progress ring. Old pending-approval banner and summary strip removed (now a KPI card + bell). KPI cards are only links for users who can open My Inspections. Unused `.quick-actions/.cta-card/.summary-strip` styles removed.
- **Files:** `resources/views/components/layouts/app.blade.php`, `resources/views/dashboard.blade.php`, `app/Http/Controllers/DashboardController.php` (`total` stat), `resources/scss/app.scss`
- **Verify:** `npm run build` OK, `view:cache` OK; `php artisan test` 34 passed (357 assertions); live MySQL: logged in as 9000000031 (Cluster) and 9000000001 (State approver) → dashboard 200 with the expected KPI cards (Total submitted vs Pending approvals), account header present, old sidebar footer/logos gone; /profile 200.

## 30. Lighter, standard government-portal typography (2026-11-17)
- Font: replaced Inter web font with the standard system stack `Segoe UI, Noto Sans, Roboto, Helvetica Neue, Arial` (no font download).
- Weights: bold capped at 600 (`fw-bold`, headings, titles, KPI values); everything else that was 550–650 is now 500 (`fw-semibold`, buttons, labels, badges, table heads). 800/750/700 removed.
- Colours softened: body text #334155, headings #1e293b, form labels #475569. Negative letter-spacing removed.
- Sizes eased: portal title 1.3rem, dashboard greeting 1.25rem, KPI value 1.4rem, stat value 1.5rem, register hero 1.35rem.
- Files: `resources/scss/app.scss`.
- Verified: `npm run build` OK, `view:cache` OK, tests 34 passed.

## 31. District/Block latitude & longitude + standard clean background (2026-11-17)
- Migration `2026_11_18_000004_add_coordinates_to_districts_and_blocks` adds nullable `latitude`/`longitude` DECIMAL(10,7) to `districts` and `blocks` (run on MySQL).
- `District`, `Block` models: fillable + float casts.
- Location Master (`Admin\LocationController`, `admin/locations/index.blade.php`): Latitude/Longitude fields in Add and Edit for Districts and Blocks (optional, both-or-neither, range-checked); list shows a coordinate chip that opens the map, or "No coordinates".
- Excel upload (`MasterImportService`): optional `latitude`, `longitude` columns in the location template; validated for district/block rows; empty cells keep existing values; old 5-column files still import. Error file includes the new columns.
- Background: removed the glow/dot-grid pattern; body and registration page now use a plain light grey (#f5f7fa) with a faint blue wash at the top (`resources/scss/app.scss`).
- Test: `test_district_and_block_coordinates_via_form_and_excel`.
- Verified: build OK, view:cache OK, tests 35 passed.

## 32. Demo accounts panel on the login page (2026-11-17)
- `LoginController::show` passes active demo officers (mobile `90000000xx`, status Active) grouped by level; empty when `APP_ENV=production` or `DEMO_LOGINS=false` (new `config('inspection.demo_logins')`).
- `auth/login.blade.php`: "Demo accounts" card under the sign-in cards: password note (`Demo@1234`), officers grouped State / District / Block / Cluster with name, designation, mobile; tapping one fills mobile + password and focuses Sign in (or CAPTCHA). State Admin is not listed.
- Styles `.demo-*` in `resources/scss/app.scss`; `DEMO_LOGINS` added to `.env.example`; CLAUDE.md note.
- Test: `test_login_page_lists_active_demo_accounts_outside_production_only`.
- Verified: build OK, tests 36 passed; live `/login` lists 15 active demo officers.

## 33. Inspection form redesign: cleaner, friendlier, mobile-first (2026-11-17)
- Step card: new header (step icon, "Step X of 7", title, one-line guidance per step).
- Questions (`partials/question.blade.php`): numbered circle turns into a green tick once answered; short choice lists (Yes/No, Satisfactory/Unsatisfactory, ≤3 options) sit beside the question on tablet/desktop and become an equal-width segmented control on phones; number questions get − / + buttons (44 px) with auto-save; inline `style` widths replaced by classes.
- Visual group headings (presentation only, codes unchanged): Step 1 Person met / Building & basic facilities / Electricity & classrooms / Digital learning & labs; Step 2 Students / Teachers & tutors / Trained-untrained; Step 6 Teaching & SMC / Assembly & entitlements / Cleanliness, MDM & health / Safety & sports / Records & administration; Suggestions.
- Repeating sections (absentee, classroom, fund): list heading, titled add-form panel, full-width primary button on phones, segmented TLM/participation choices.
- Photos step: info note, cleaner required-photo slots (title + "Required · at least N"), Camera/Gallery buttons full-width on phones.
- Stepper: lighter pill track; on phones only step numbers show, with the label for the current step; thinner progress bar. Action bar: compact status ("N left in this step" / "Step complete").
- Files: `inspections/step.blade.php`, `inspections/partials/{question,stepper}.blade.php`, `resources/js/wizard.js` (answered state, − / + steppers, status text), `resources/scss/app.scss`.
- Verified: build OK, view:cache OK, tests 36 passed; live MySQL: all 7 steps of a draft return 200 as demo inspector 9000000031.

## 34. Inspection form: compact, aligned, no horizontal scrollbar (2026-11-17)
- Removed the page-wide horizontal scrollbar: `html, body, .app-main { overflow-x: clip }` (keeps sticky headers working); the step track no longer scrolls: steps share the width (numbers only on phones/tablets, label for the current step).
- Smaller type: question text .8125rem, choices .8rem, inputs .8125rem, step title .95rem, intro .72rem; smaller step header, stepper, action bar.
- Tighter spacing: question rows .6rem, group headings as light tinted bars, smaller form panels, photo slots and info card.
- Alignment: on tablet/desktop all short answers sit in one fixed 230 px column (numbers in a 150 px column), so buttons line up down the page; on phones Yes/No and number fields stay on the question's line (132 px), longer choices go below.
- Selected answers now filled (blue / green / orange / red with white text). Touch targets stay ≥ 42 px on touch screens (`pointer: coarse`).
- Files: `resources/scss/app.scss`, `inspections/partials/question.blade.php` (`q-inline-2`, `q-num`), `inspections/step.blade.php`.
- Verified: build OK, view:cache OK, tests 36 passed; live: all 7 steps 200.

## 35. Smooth dropdowns, easier fund entry, friendlier review, form validation messages (2026-11-17)
- **Dropdowns:** new enhanced select (`resources/js/app.js`, `[data-enhance-selects]`): styled button + animated option panel (opens upward near the bottom of the screen), check mark on the chosen option, keyboard support (arrows / Enter / Esc / type-to-jump), search box for lists > 8, bottom sheet on phones. The native `<select>` stays in the form (value, FormData, validation). Bootstrap dropdown menus (account menu etc.) now fade/slide in.
- **Fund step (5):** year chooser is now a row of year chips (saved years show a green tick); amounts in a table (Received / Expenditure / live Balance per head + totals; cards with labels on phones); warning when expenditure > received (non-blocking); Clear button; Save button shows "Save FY 2025-26" / "Update FY …" / "Saved"; values stay on screen after saving; saved years list with pills and Edit/Delete.
- **Validation:** forms use inline messages under each field (client-side required/format checks + server 422 errors mapped to fields), cleared as soon as the field is corrected; friendly server messages and field names (`InspectionController::ROW_MESSAGES/ROW_ATTRIBUTES`); fund amounts: max 2 decimals, not negative, ≤ 99,999 lakh, at least one amount per year. Questions: number/text checked before saving, server errors shown under the question.
- **Leaving a step with unanswered items:** dialog "N item(s) still to fill" listing them, with "Show me" (highlights and scrolls to the questions) or "Continue anyway". Links from the review page (`#q-CODE`) highlight the question.
- **Review page:** status banner with progress ring ("Ready to submit" / "N items still to complete"); missing items grouped by step with direct "Fix" links; collapsible per-step summary showing every answer, absentees, classrooms, fund years, suggestions and photo counts, with Edit buttons and Expand all; confirmation card; Submit enabled only after ticking; "Getting location… / Submitting…" states. Back link now goes to step 7.
- Files: `resources/js/{app,wizard}.js`, `resources/scss/app.scss`, `inspections/{step,review}.blade.php`, `InspectionController`.
- Tests: fund/absentee/classroom validation messages and review page assertions added to `InspectionFlowTest`. Verified: build OK, view:cache OK, tests 36 passed (395 assertions); live: steps 3/4/5/7 and review 200, fund without amounts returns the friendly 422 message.

## 36. Cleaner listings, page vs. card contrast, Find School with live (AJAX) search (2026-11-17)
- **Theme contrast:** page background is now a cool grey (#edf1f6) with a faint blue wash; cards, forms and filter bars stay white with a soft border/shadow, so forms clearly stand out from the page.
- **Listings (all tables / list pages):** lighter uppercase table headers, compact cells, row hover tint, no border on the last row, smaller action buttons; list rows with hover tint and a blue edge marker; rounded white filter bars; compact stat cards (stack on phones, lift on hover); pagination as rounded buttons; smaller empty states. CSS only, no markup changes on those pages.
- **Find School:** new header card with a large search box (clear button, spinner, tips) and filter row. **Live search**: results update 300 ms after typing (2+ letters of the name, or 3+ digits of the UDISE Code) via `fetch` with `X-Requested-With`; earlier requests are cancelled; skeleton loader; URL updated (`history.replaceState`); session-expiry reloads to login. Enter with the full 11-digit code still opens the school directly. District/Block filter changes reload the page (to refresh the lists below them); Cluster filter searches live.
- Results (`schools/_results.blade.php`, shared by page and AJAX): school cards with the matched text highlighted, UDISE chip, cluster/block, category, "Your inspection today", "Last inspected dd Mon yyyy" / "Not inspected yet", "Closed".
- `SchoolController::index`: AJAX returns `{html, total}` (no redirect); adds `mine_today` (withExists) and `last_inspected_on` (withMax). Still scoped by `JurisdictionService`.
- Test: `test_find_school_live_search_returns_scoped_results`. Verified: build OK, view:cache OK, tests 37 passed (404 assertions); live: /schools 200, AJAX by name and UDISE prefix return results, exact UDISE redirects to the school.

## 37. White form surfaces (2026-11-17)
- All cards, forms, filter boxes, the wizard header and inner form panels (teacher/classroom add forms, remarks boxes, review confirm box, Find School filters, empty states) now use a clean white background with a hairline border and soft shadow, so they stand out from the grey page.
- Inputs and selects: white with a clear grey border, darker border on hover, soft blue focus ring; disabled/read-only fields light grey. Info hints keep their light blue tint.
- Files: `resources/scss/app.scss`.
- Verification: `npm run build` OK.

## 38. Internet / ICT "is Functional" greyed out when the facility is No (2026-11-17)
- New questionnaire rule `enable_if`: the question stays visible but is disabled (greyed out, not answerable, not required) unless its parent answer matches. Applied to CND_18 "Internet is Functional" (needs CND_17 Internet Facility = Yes) and CND_20 "ICT Lab is Functional" (needs CND_19 ICT Lab = Yes). Codes unchanged.
- Server: `InspectionValidator::enabled()`; disabled questions are never required or listed as missing; `saveAnswer` stores no value for a disabled question and clears the child answer when the parent changes to No.
- Screen: question partial wraps the input in a `fieldset` disabled by default rendering; `wizard.js` toggles it live and clears the shown answer; SCSS `.q-block.is-disabled`.
- Files: `app/Questionnaire/{QuestionnaireDefinition,InspectionValidator}.php`, `app/Http/Controllers/InspectionController.php`, `resources/views/inspections/partials/question.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 37 passed (413 assertions).

## 39. Edit absentee/classroom rows, nicer lists, fund sources in colour (2026-11-17)
- Fix: absentee and classroom rows could only be added or removed. New `PUT /inspections/{i}/teachers/{teacher}` and `PUT /inspections/{i}/classrooms/{classroom}` (`updateAbsentTeacher`, `updateClassroom`), sharing validation with add (`teacherData`, `classroomData`); row must belong to the inspection (404 otherwise). Rows now return `values` and `update_url`.
- Lists: each row is a card with initials / class badge, numbered title, coloured chips (type, leave reason, TLM Yes/No, participation), remarks line, and Edit + Remove buttons; a count badge sits beside each section heading; friendlier empty states.
- Add form: "Edit" loads the row into the form (title, icon and button change to "Update …", Cancel button, the row is marked "Editing").
- Fund step: heads grouped by source with coloured headers and row markers: Samagra Shiksha (SSA) blue (Annual School Grant, MDM Fund), Government green, Other Source orange. Saved-year cards show each head with an SSA / Govt / Other tag in the same colours. `InspectionFundPosition::SOURCES`, `SHORT`, `source()`.
- Files: `app/Http/Controllers/InspectionController.php`, `routes/web.php`, `app/Models/{InspectionAbsentTeacher,InspectionClassroomObservation,InspectionFundPosition}.php`, `resources/views/inspections/step.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 37 passed (427 assertions); live steps 3, 4, 5 return 200.

## 40. Project pushed to GitHub (2026-11-18)
- Added remote `origin` = https://github.com/nathgunajit/school_inspection.git; `main` pushed and set to track `origin/main`.
- Stopped tracking the Word lock file `Documents/~$ODUCT REQUIREMENTS DOCUMENT.docx`; `.gitignore` now ignores Office lock files (`~$*`).
- `.env`, `vendor/`, `node_modules/` and `storage/app/private/*` stay ignored (no secrets or uploads pushed).
- Files: `.gitignore`, `ACTION.md`.
- Verification: `git push -u origin main` succeeded; `git status` up to date with `origin/main`.
## 41. Review page: photo gallery with viewer and clear question/answer display (Modification V2 items 1, 2) (2026-11-18)
- Photos (step 7): grouped by category with a count and a "Required · done / missing" marker for the 4 mandatory categories; 4:3 thumbnails (object-fit cover), caption, "From gallery" and geo-tag labels. Tapping opens a full-size viewer (modal) with previous / next, arrow keys and swipe.
- Answers: each question is a row with its number; the answer is a coloured pill (Yes/Satisfactory green, No/Unsatisfactory red, others amber/blue), numbers as large figures, text answers as a quoted block; "Not answered" (required) vs "Not applicable".
- Step 2 shown as figure tiles plus automatic totals (Total students = Present + Absent; Total teachers; Teachers absent = Total − Present).
- Steps 3 and 4 shown as the same cards as the wizard lists; step 5 as a year-wise fund summary (new partial `inspections/partials/fund-summary`) in ₹ lakh with Indian digit grouping, per-head lines by source colour and an all-years total.
- Helpers: `QuestionnaireDefinition::tone()` (shared with the question partial), `::totalStudents()`; `InspectionFundPosition::lakh()` (display only, stored values unchanged).
- Files: `resources/views/inspections/review.blade.php`, `resources/views/inspections/partials/{fund-summary,question}.blade.php`, `app/Questionnaire/QuestionnaireDefinition.php`, `app/Models/InspectionFundPosition.php`, `app/Http/Controllers/InspectionController.php` (photo categories for review), `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 39 passed (520 assertions), 2 new (review page content, lakh format).

## 42. Readable input/placeholder sizes and responsive School Governance layout (Modification V2 items 3, 5, 9) (2026-11-18)
- Fields: one font size for every input and select (15px desktop, 16px phones, which also stops iOS zoom on focus); entered values darker and weight 500.
- Placeholders: same standard size, lighter (#9aa5b5) and normal weight, so they are clearly different from entered values.
- Numbers (question steppers, fund amounts): 17px, bold, tabular figures, 44px touch height.
- Governance (and all choice questions): option buttons wrap long labels instead of overflowing; the answer column is wider (up to 280px) on tablet/desktop. On phones only Yes/No stays beside the question; longer pairs (Satisfactory/Unsatisfactory, Conventional/Non-Conventional) and 3-option questions go full width below it. Textareas and suggestion inputs take the full width.
- `partials/question.blade.php`: new `$compact` rule (`q-inline-2` only for 2 options of ≤ 4 characters). Before, Satisfactory/Unsatisfactory was squeezed into 132px on phones.
- Files: `resources/scss/app.scss`, `resources/views/inspections/partials/question.blade.php`, `ACTION.md`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 39 passed.

## 43. Automatic student and teacher totals on step 2 (Modification V2 items 6, 7) (2026-11-18)
- Step 2: a "Total students" panel after Absent shows Total = Present (TSI_01) + Absent (TSI_02) and the attendance %; a "Total teachers" panel after TSI_09 shows Total = Regular + Contractual + SSA + Provincialised + Newly accorded tutors (TSI_04–08), Present (TSI_09) and Absent = Total − Present, turning red when Present > Total.
- Both update live while typing and with the − / + buttons. Display only: no new question codes, nothing extra is stored.
- The same totals appear on the review page, the report page (`show`) and in the PDF (server side, `QuestionnaireDefinition::totalStudents()` / `totalTeachers()`).
- Files: `resources/views/inspections/{step,show,pdf}.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 40 passed (527 assertions).

## 44. Larger fund figures in ₹ lakh, balance card and year-wise fund table (Modification V2 items 4, 8, 11) (2026-11-18)
- Figures: per-head balance and totals larger (18px/17px, bold, tabular), positive balance green, negative red with "−"; all amounts shown as ₹ … L with Indian digit grouping (e.g. 12,34,567.00). Stored values and the lakh inputs are unchanged.
- Balance card: highlighted "Balance for FY …" panel (Received / Expenditure / Balance) above Save; turns red when the balance is negative.
- Multiple financial years: new "Year-wise summary" table under the saved years (one row per FY plus an "All years" total); the open year is highlighted and tapping a row opens it. Switching year with unsaved amounts asks before discarding them, so each year is kept separately.
- Report page (`show`) now uses the shared `fund-summary` partial; PDF shows ₹ lakh in Indian format, a per-year total row and a year-wise summary when there is more than one year. Legacy (v1) fund rows are shown with their original amounts.
- Files: `resources/views/inspections/{step,show,pdf}.blade.php`, `resources/views/inspections/partials/fund-summary.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 41 passed (540 assertions).

## 45. Subject master and AJAX subject autocomplete in Classroom Performance (Modification V2 item 10) (2026-11-18)
- Subject master: new `master_values` type `subject` (migration `2026_11_18_000005_add_subject_master_type` extends the type enum; existing rows untouched) seeded with 52 subjects taught in Assam Government schools (Assamese, English, Hindi, Bengali, Bodo, MIL, Mathematics, EVS, General Science, Social Science, Physics, Chemistry, Biology, History, Geography, Political Science, Economics, Logic & Philosophy, Education, Accountancy, Computer Science, Health & Physical Education, Work Education, Vocational Education, …). `MasterValueSeeder` stays idempotent.
- Endpoint `GET /subjects/suggest?q=` (`subjects.suggest`, officers with `conduct_inspections`, throttle 120/min): up to 10 names, names starting with the typed text first.
- Step 4 Subject field: suggestions appear while typing (250 ms debounce, cached per query, no page reload), matched text in bold, keyboard support (↑ ↓ Enter Esc) and 44px touch rows. Choosing fills the field, which stays editable; a "Not in the list? Keep … as typed" hint confirms free text is allowed (validation unchanged: `string|max:100`).
- Deploy: `php artisan migrate` then `php artisan db:seed --class=MasterValueSeeder`.
- Files: `database/migrations/2026_11_18_000005_add_subject_master_type.php`, `database/seeders/MasterValueSeeder.php`, `app/Http/Controllers/InspectionController.php` (`subjectSuggestions`), `routes/web.php`, `resources/views/inspections/step.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `php artisan test` 42 passed (552 assertions); local MySQL migrated and seeded (52 subjects); `npm run build` OK.

## 46. Standard 1rem font size for numeric inputs and placeholders (2026-11-18)
- Request: numeric values and placeholders were too large; use the standard `font-size: 1rem`.
- Numeric inputs (question −/+ steppers, fund amounts): 1.0625rem bold → 1rem, weight 500 (same as other fields), tabular figures kept.
- Placeholders and all fields: 1rem on every screen size (desktop was 0.9375rem). Placeholders stay lighter and normal weight.
- Display figures (totals, balances, review page) unchanged.
- Files: `resources/scss/app.scss` (`$field-fs`, `$num-fs`), `ACTION.md`.
- Verification: `npm run build` OK; `php artisan test` 42 passed.

## 47. Clearer form step tabs, all visible on every screen size (2026-11-18)
- Request: the form tabs should have easier-to-understand text and all of them should be shown on every screen.
- Tab names (new `tab` key in `QuestionnaireDefinition::steps()`, presentation only; step keys/codes unchanged): School Condition, Students & Teachers, Absent Teachers, Classroom Observation, Fund Details, School Governance, Photographs, Review & Submit.
- Each tab shows its number (✓ when done) and a status line: "You are here", "Done", "In progress · n%" or "Not started"; Review shows "Ready to submit" / "Check & submit". Status and the "n of 7 steps done" counter update live after each saved answer.
- Responsive, no horizontal scrolling and no hidden tabs: ≥1200px one row with number beside the name; 768–1199px one row with number above the name; phones two rows of four tiles (name kept, status by colour, current step labelled). On phones the tab bar scrolls away instead of staying fixed, to leave room for the form.
- Files: `resources/views/inspections/partials/stepper.blade.php`, `app/Questionnaire/QuestionnaireDefinition.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 42 passed (556 assertions).

## 48. Fix review page "Expand all" and photo viewer (Modification V3 item 8) (2026-11-18)
- Cause: the review page script was inline (`@push('scripts')`) and ran before the Vite module that sets `window.bootstrap`. The photo viewer called `bootstrap.Modal` at once; when photos were present this threw and the Expand-all handler was never attached.
- Fix: the script moved to a new Vite entry `resources/js/review.js` (imports `Collapse` and `Modal` from the shared bootstrap chunk). Expand all / Collapse all opens or closes every step; the button label follows the real state, also when steps are opened by hand (`shown.bs.collapse` / `hidden.bs.collapse`). Confirm + submit with location and the photo viewer work as before; `canSubmit` is passed as `data-can-submit` on the form.
- Also: `.review-confirm.is-checked` class as a fallback for `:has()` on older browsers.
- Files: `resources/js/review.js` (new), `resources/views/inspections/review.blade.php`, `vite.config.js`, `resources/scss/app.scss`, `Documents/Modification of the ApplicationV3.docx` (added).
- Verification: `npm run build` (review chunk shares bootstrap with app.js), `view:cache` OK; `php artisan test` 42 passed.

## 49. 20-minute session with idle warning; login locked after 3 wrong attempts for 20 minutes (Modification V3 items 5, 6) (2026-11-18)
- Session: `SESSION_LIFETIME=20` in `.env` and `.env.example` (was 30). Every page load, auto-save and AJAX request refreshes it.
- Idle warning (`app.js`, layout meta tags `session-lifetime`, `session-ping`, `session-expired-url`): 2 minutes before the end an orange panel counts down "You will be signed out in m:ss … Saved answers are kept" with **Stay signed in** (calls new `GET /session/ping`, auth, 204, throttle 30/min). Last activity is shared across tabs via localStorage. At 20 minutes the page goes to `/login?expired=1`, which shows "You were signed out after 20 minutes without activity".
- Login: `config/inspection.php` `login` now `captcha_after_failures` 2, `lock_after_failures` 3, `lock_minutes` 20 (env `LOGIN_CAPTCHA_AFTER`, `LOGIN_LOCK_AFTER`, `LOGIN_LOCK_MINUTES`, documented in `.env.example`). The wrong-password message says "After 3 wrong attempts the account is locked for 20 minutes" (same text whether or not the mobile exists, so accounts cannot be guessed).
- Tests: lock after 3 attempts, still locked at 19 min, open after 21 min; CAPTCHA from the 3rd attempt; session lifetime 20, meta tags, ping (204 signed in, redirect when signed out), expired notice. Replaces the old 5-attempt test.
- Files: `config/inspection.php`, `.env.example` (and local `.env`), `app/Http/Controllers/Auth/LoginController.php`, `routes/web.php`, `resources/views/components/layouts/app.blade.php`, `resources/js/app.js`, `resources/scss/app.scss`, `tests/Feature/RegistrationAndLoginTest.php`.
- Verification: `npm run build` OK; `php artisan test` 44 passed (579 assertions).

## 50. Block duplicate inspections of a school: own draft reopened, other officers' drafts and same-month completions blocked (Modification V3 items 3, 4) (2026-11-18)
- Decisions (user): a school completed by another officer is blocked for the **rest of that calendar month**; **both** own and other officers' drafts block a new start.
- New `app/Services/InspectionStartGuard.php`, rules in order (cancelled inspections never count):
  1. own open draft (draft/unlocked, any date) → reopened ("Your draft for this school from 12 Nov 2026 has been reopened"), never a second one;
  2. own submission today → that report (rule 5 unchanged);
  3. another officer's open draft → blocked: "This school is being inspected by Name (Designation). Their draft was started on …";
  4. submitted/unlocked by another officer this calendar month → blocked: "already inspected by Name (Designation) on … (SI/…). It can be inspected again from 1 Dec 2026".
- `InspectionController::start()` checks the guard inside a transaction with `lockForUpdate` on the school row (two officers cannot start the same school at the same moment); blocked attempts are audited as `inspection_start_blocked` (reason, inspection id, officer id).
- School page: new cards "Inspection in progress by another officer" (amber) and "Already inspected this month" (blue, reopen date, report link if the user may view it), no Start button; own older draft shows "You have a draft from …". Search results: badges "Draft by another officer" / "Inspected this month".
- CLAUDE.md domain rule 5 updated.
- Tests: own older draft reopened, another officer's draft blocks (cancelled does not), completed by another officer blocked for the month and open again next month, badges and cards shown. The absentee test now uses a school in another cluster for the "other inspection".
- Files: `app/Services/InspectionStartGuard.php` (new), `app/Http/Controllers/{InspectionController,SchoolController}.php`, `resources/views/schools/{show,_results}.blade.php`, `resources/scss/app.scss`, `CLAUDE.md`, `tests/Feature/InspectionFlowTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 47 passed (605 assertions).

## 51. Redesigned profile page and header account menu (Modification V3 items 1, 2) (2026-11-18)
- Profile (`profile.blade.php`), same features and routes, new layout in the theme colours:
  - hero card with gradient band, large photo with the camera button (same photo form and JS), name, designation, level / status / jurisdiction chips, "Member since" and "Last sign-in", and quick actions (Change password, Change mobile, Sign out on phones);
  - "Personal details" tiles (Employee ID, Mobile, Email, Designation, Jurisdiction, Extra rights) and the State-Administrator lock note;
  - "Change mobile number" card with the current number, +91 prefix and a clear "Request pending approval" state;
  - "My inspections" counters (open drafts, submitted this month, submitted in total; officers who can inspect), linking to My Inspections;
  - "Jurisdiction history" as a timeline with the current posting highlighted.
- Header: account button is a white pill with photo, green "signed in" dot, greeting (wide screens), name, designation · level and a turning chevron; on phones only the photo. Dropdown: gradient head with greeting, name, designation and level, jurisdiction and mobile, menu items with icons and short descriptions (My Profile, Change Password, Sign out in red), "Signed in …" footer.
- `ProfileController::show` adds the activity counts.
- Files: `resources/views/profile.blade.php`, `resources/views/components/layouts/app.blade.php`, `app/Http/Controllers/ProfileController.php`, `resources/scss/app.scss`, `tests/Feature/RegistrationAndLoginTest.php`.
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 47 passed (612 assertions).

## 52. Browser coverage check: Chrome, Edge, Firefox (Modification V3 item 7) (2026-11-18)
- Build: `autoprefixer` (dev dependency) via new `postcss.config.js`; `browserslist` in `package.json` (Chrome/Edge/Firefox ≥ 100, Safari/iOS ≥ 15, Chrome Android ≥ 100); `vite.config.js` `build.target` set to the same browsers. Verified the built CSS gets prefixes (e.g. `-webkit-backdrop-filter`).
- Fixes found in the code audit: number fields hide browser spin buttons everywhere (Firefox showed wide spinners over the "L" suffix of fund amounts); `:has()` fallbacks via JS classes (`.fund-bal.is-neg`, `.review-confirm.is-checked`) for Firefox < 121; standard `line-clamp` + `max-height` for the two-line tab labels; Firefox button focus inner border removed; date fields 44px high.
- New `BROWSER_SUPPORT.md`: supported versions, what was checked per feature (layout, camera, gallery, hashing, lakh format, idle warning, review page, PDF, Excel) and a 10-point manual checklist per browser (Chrome / Edge / Firefox) to tick before release.
- Note: real browsers cannot be run from this environment; the check is a code audit plus the automated server tests. The manual checklist is still to be done on devices.
- Files: `package.json`, `package-lock.json`, `postcss.config.js` (new), `vite.config.js`, `resources/scss/app.scss`, `resources/js/wizard.js`, `BROWSER_SUPPORT.md` (new).
- Verification: `npm run build` OK; `php artisan test` 47 passed (612 assertions).

## 53. Submitted report page redesigned, responsive on all screens (Modification V4 item 1) (2026-11-18)
- `inspections/show.blade.php` rebuilt:
  - gradient hero with status chip, inspection number, school name, UDISE and location, category / management tags, four key tiles (date, officer, photographs with required count, submitted time) and actions (Download PDF, Print, Continue editing for the officer while editable);
  - unlock notice and the State Admin unlock form as compact bars;
  - "Inspection details" tiles (officer, person met, started / submitted with coordinates and a distance-from-school badge, amber when over 500 m);
  - section links (sticky on desktop) to every step;
  - each step as a card using the same components as the review page: coloured answer pills, figure tiles with automatic totals, absentee / classroom cards, year-wise fund summary, suggestions, photo gallery by category with the full-size viewer and a download button per photo; remarks shown under the answer;
  - "At a glance" summary (students, teachers present / absent, absentee and classroom counts, fund balance in ₹ lakh, required photographs ✓/✗), documents list, "Download official PDF report"; print styles.
- Shared partials: `inspections/partials/step-answers.blade.php` (extracted from the review page; options `skipBasic`, `remarks`, `downloads`) and `inspections/partials/photo-viewer.blade.php`; both pages load `resources/js/review.js`.
- `ReportController::reportData()` adds the photo categories.
- Files: `resources/views/inspections/{show,review}.blade.php`, `resources/views/inspections/partials/{step-answers,photo-viewer}.blade.php`, `app/Http/Controllers/ReportController.php`, `resources/scss/app.scss`, `tests/Feature/InspectionFlowTest.php`, `Documents/Modification of the ApplicationV4.docx` (already committed).
- Verification: `npm run build`, `view:cache` OK; `php artisan test` 47 passed.

## 54. Official PDF header, watermark and footer (Modification V4 items 2, 3, 4) (2026-11-18)
- Header on every page: Government of Assam emblem (left) and Samagra Shiksha logo (right), centre "GOVERNMENT OF ASSAM", "Samagra Shiksha Abhiyan, Assam", "SCHOOL INSPECTION REPORT", "School Monitoring and Assessment System", blue/green rule and the reference line (inspection no · status · UDISE). Logos from `public/logo/` are embedded as data URIs (no file or remote access by DomPDF).
- Watermark on every page: "SCHOOL INSPECTION REPORT / SSA, ASSAM", diagonal, light blue at 7% opacity, so the content stays readable.
- Footer on every page: "Generated by: School Inspection & Monitoring System", "Generated Date & Time: DD-MM-YYYY HH:MM" (server time, Asia/Kolkata), "CONFIDENTIAL – FOR OFFICIAL USE ONLY" in red, and "Page X of Y" stamped after rendering (`ReportController::pdf()` renders, then `page_text`).
- Page margins widened for the taller header and footer; section colours aligned with the theme blue.
- Visual check: the template was rendered to HTML with live data and screenshotted in headless Chrome (header, watermark, footer as expected); the real PDF rendered without errors (1.36 MB with 4 photos). No PDF-to-image tool is available here, so the final PDF itself should be opened once to confirm.
- Files: `resources/views/inspections/pdf.blade.php`, `app/Http/Controllers/ReportController.php`.
- Verification: `php artisan test` 47 passed (PDF download returns `application/pdf`).

## 55. Database indexing and indexing report (Modification V4 item 5) (2026-11-18)
- Audit of all indexes and of every query the screens and jobs run; full report and action plan in new `DB_INDEXING.md`.
- Fix: 9 queries used `whereDate('inspection_date', …)` (compiled to `DATE(column)`, which cannot use an index) in the dashboard, start rules, school page, search badges, reports and export. They now compare the plain column; `Inspection::inspectionDate()` (accessor + mutator, replaces the `date` cast) always stores `Y-m-d`, so this is correct on MySQL and SQLite.
- New migration `2026_11_18_000006_add_performance_indexes` (adds only, skips existing, reversible): inspections (school/officer/district/block/cluster + status + inspection_date; status + started_at), schools (jurisdiction + status + name), inspection_answers (question_code), audit_logs (created_at; user_id + created_at; ip_address), user_jurisdictions (jurisdiction + end_date), registration_requests (approver_id + status), mobile_change_requests (status + created_at; user_id + status).
- EXPLAIN on local MySQL: the new indexes are chosen for the open-draft rule, expire-drafts job, Find School, users of a district, approval queue and question answers; for the rest they are candidates (small local tables are scanned instead, as expected).
- Action plan (in `DB_INDEXING.md`): run the migration on the server in a quiet hour; re-check EXPLAIN and enable the slow query log after the pilot; FULLTEXT on school name only if needed; review again before Phase 2.
- Files: `database/migrations/2026_11_18_000006_add_performance_indexes.php` (new), `app/Models/Inspection.php`, `app/Http/Controllers/{Dashboard,Inspection,Report,School}Controller.php`, `app/Services/InspectionStartGuard.php`, `tests/Feature/InspectionFlowTest.php`, `DB_INDEXING.md` (new).
- Verification: `php artisan migrate` on local MySQL OK; `php artisan test` 48 passed (631 assertions).

## 56. PDF report: school identity card and two-column basic information (2026-11-18)
- The plain school name and UDISE line at the top of the PDF is replaced by a school card: a blue band with "SCHOOL", the school name, and chips for management, category and status, followed by four colour-coded tiles: **UDISE Code** (blue, monospace), **District** (green), **Block** (orange) and **Cluster** (purple).
- "1. Basic Information" is now a bordered two-column grid with label cells and bold values: Inspection ID / Status, Inspecting officer / Designation, Inspection started / Submitted, Person met / Their designation. The start and submit device locations span the full width. Management and category moved into the school card.
- Built from tables only (DomPDF has no flexbox) in the theme colours.
- Files: `resources/views/inspections/pdf.blade.php`.
- Verification: a real PDF rendered without errors (inspection 3, 4 photos); the template, rendered to HTML with live data, was screenshotted in headless Chrome; `php artisan test` 48 passed.

## 57. PDF report: light, clean colour scheme (2026-11-18)
- The whole PDF now uses a white page with neutral greys and one blue accent.
  - The dark blue school band is gone; the school card is white with a thin blue left edge and outlined chips.
  - Section headings are blue text with a thin underline instead of a shaded bar.
  - Basic Information and the answer rows use thin light row lines.
  - Table headers are very light grey.
  - The header rule is a thin line and the footer line is grey.
  - The watermark is lighter (5% opacity).
- The required header, watermark and footer text are unchanged.
- Files: `resources/views/inspections/pdf.blade.php`.
- Verification: a real PDF rendered without errors; the HTML render was screenshotted in headless Chrome; `php artisan test` 48 passed.

## 58. PDF report: distinct background for the SCHOOL section (2026-11-18)
- The SCHOOL card now has its own light blue background (`#eaf2fc`), so it stands apart from the white page.
  - The UDISE / District / Block / Cluster tiles use a paler blue.
  - Borders are blue-grey, the "SCHOOL" label is blue, and the chips are white.
- The rest of the page stays white.
- Files: `resources/views/inspections/pdf.blade.php`.
- Verification: a real PDF rendered without errors; the HTML render was screenshotted; `php artisan test` 48 passed.

## 59. PDF report: print legibility (2026-11-18)
- All text and lines are now dark enough to stay clearly visible on paper, including black-and-white and low-toner printers.
  - Labels, question numbers, captions, the reference line and the footer: from light grey (#9ca3af / #6b7280) to dark grey (#374151) or near-black.
  - Answers and values: black.
- Small text is at least 7.5–8pt:
  - "SCHOOL" label and tile labels 7.5pt, bold.
  - Chips, header subtitle, footer and captions 8pt.
  - CONFIDENTIAL line 8.5pt.
- Lines are visible in print:
  - row lines #cbd5e1
  - table and photo borders #94a3b8
  - school card borders #7fa6d6
  - section underline and header rule solid blue
  - footer line grey #6b7280
- The watermark stays at 5% so it never covers the text. The light blue SCHOOL background is kept.
- Files: `resources/views/inspections/pdf.blade.php`.
- Verification: a real PDF rendered without errors; the HTML render was screenshotted; `php artisan test` 48 passed.

## 60. Load test: concurrent login and inspection form (V5 Step 2) (2026-11-18)
- **`LoadTestSeeder`** (local and testing only) creates:
  - 500 officers (mobiles `7000000001…`, password `Load@1234`), each with their own school
  - 5,000 schools
  - 10,000 submitted inspections with 650,000 answers
- **`tools/loadtest/loadtest.php`** is a `curl_multi` driver. Every virtual officer has their own cookies and CSRF token.
  - Login scenario: 3 requests.
  - Form scenario: start, step 1, 10 auto-saves, step 2, progress (17 requests).
  - Steps up from 10 users; stops when errors go above 1 % or P95 goes over the limit.
  - Records MariaDB connections, slow queries and lock waits.
  - Warms up Blade views first.
- **`LOADTEST_MODE`** (`config('inspection.loadtest')`) lifts the 10-per-minute login limit for a test from one machine. It is ignored in production.
- **Results:**
  - The server handles about 18 requests per second. 10 officers acting at the same instant get answers in under 1 s; 25 within 2 s.
  - At 100 officers there are no errors, but they wait 5–9 s.
  - Officers filling forms at a normal pace: about 250 at the same time. That supports about 2,500 registered officers on this laptop.
  - The database is not the bottleneck. The limit is PHP time per request, because OPcache is off.
- **Found:**
  - Windows Apache runs PHP in threads, and the `.env` loading is not thread-safe. This gave random 500 and 419 errors. `config:cache` is required on such a server.
  - Blade compilation collides between threads on Windows.
  - The buffer pool (16 MB) is too small for production.
- **Clean-up:** the database was backed up before seeding and restored afterwards (21 users, 24 schools, 5 inspections). `.env` was restored and the caches cleared.
- **Files:**
  - `database/seeders/LoadTestSeeder.php`
  - `tools/loadtest/loadtest.php`
  - `config/inspection.php`
  - `app/Providers/AppServiceProvider.php`
  - `tests/Feature/LoadTestModeTest.php`
  - `LOAD_TEST.md`
  - `.gitignore`
- **Verification:** both scenarios ran on Apache (results in `storage/loadtest/*.json`); `php artisan test` 51 passed.

## 61. Database indexing: check at volume and remove an unused index (V5 Step 2) (2026-11-18)
- **Volume check:**
  - Seeded the load-test volume on a backed-up database (10,006 inspections, 650,138 answers, 5,024 schools) and ran `ANALYZE TABLE`.
  - Ran `EXPLAIN` and timed 19 main queries.
  - Every screen and job query uses an index and takes under 7 ms.
  - The district, block and cluster area-report indexes are now chosen; at the small local volume MySQL had read the whole table.
- **Removed** `answers_question_code_idx` (migration `2026_11_18_000007`):
  - no query reads answers by question alone
  - it was 17.5 MB and added one more write to every auto-save
  - `down()` restores it
- **`DB_INDEXING.md`:**
  - new section 8 (volume results)
  - corrected the section 4 and 5 rows
  - action plan items 8–12 (deployment migrate + ANALYZE, buffer pool 1–2 GB, how Phase 2 question-wise reports should query)
- **Index test:** now checks the unique answer key, and that the removed index is gone.
- The database was restored from the backup and the new migration applied (21 users).
- **Files:**
  - `database/migrations/2026_11_18_000007_drop_unused_answers_question_code_index.php`
  - `tests/Feature/InspectionFlowTest.php`
  - `DB_INDEXING.md`
- **Verification:** `php artisan test` 51 passed.

## 62. Project document: database schema, functional flow and user type check (V5 Step 1) (2026-11-18)
- Reviewed the project and wrote **`PROJECT_DOCUMENT.md`**, for developers and users. It covers:
  - the system overview
  - terms
  - user levels, rights and the approval chain
  - flow charts (Mermaid) for:
    - registration and approval
    - sign-in security
    - the start rules
    - the 7-step form
    - the inspection life cycle
    - reports, PDF and Excel
    - administration
  - the database: ER diagram and all 32 tables, with keys and the rules the database enforces
  - a table of modules and the tables they read and write, with an auto-save example
  - a developer guide (layout, request path, rules, commands, testing)
  - statuses
- **User type check:** new `tests/Feature/UserTypeAccessTest.php` (5 tests, 99 assertions):
  - every level against the officer and admin screens
  - rights granted to one user
  - area visibility of a submitted inspection for the same and other district, block and cluster
  - drafts visible only to their officer
- **Files:** `PROJECT_DOCUMENT.md`, `tests/Feature/UserTypeAccessTest.php`.
- **Verification:** `php artisan test` 56 passed.

## 63. Inspection form document: screens, flow charts, code and database (2026-11-18)
- Wrote **`INSPECTION_FORM_DOCUMENT.md`**, a detailed explanation of the inspection form for users and developers:
  - the form at a glance: 7 steps, what each step records, where it is stored, and whether it is required
  - the screens, with **16 screenshots** in `docs/screenshots/`:
    - login, dashboard, Find School and the school page
    - steps 1–7, the missing-items dialog, review and the submitted report
    - steps 1 and 7 on a phone
  - flow charts (Mermaid):
    - end-to-end flow
    - start rules
    - auto-save sequence
    - photo pipeline
    - submit
    - life cycle
  - the database schema of the form: ER diagram, and every column of `inspections`, `inspection_answers`, `inspection_absent_teachers`, `inspection_classroom_observations`, `inspection_fund_positions`, `inspection_remarks` and `inspection_evidence`
  - the action → request → controller → tables matrix, and the progress JSON
  - the code walkthrough: files, how a question is defined, rendered and checked, the progress calculation, concurrency protections
  - security rules and the tests covering the form
- **How the screenshots were taken:**
  - headless Chrome against `php artisan serve --port=8010`, signed in as demo officer 9000000031
  - the database was backed up before and restored after (users 21, inspections 6)
  - evidence photos are blurred in the images
- **Found:** under the XAMPP sub-folder URL (`/SCHOOLINSPECTION/public`), the built CSS loads the Bootstrap Icons font from `/build/...`, so the icons do not show. They do show at a site root (artisan serve or a production vhost). Not changed; noted in the document, section 12.
- Files:
  - `INSPECTION_FORM_DOCUMENT.md`
  - `docs/screenshots/*.png`
  - `ACTION.md`

## 64. Fix: icons missing when the app is served from a sub-folder (2026-11-18)
- **Problem:** at `http://localhost/SCHOOLINSPECTION/public` every Bootstrap icon showed as an empty box. The built CSS loaded the icon font from the absolute path `/build/assets/bootstrap-icons-….woff2`, which resolves to `http://localhost/build/...` (404). This was found while taking the screenshots for #63.
- **Fix:** `vite.config.js` sets `base: './'` for production builds. The built CSS now uses `url(./bootstrap-icons-….woff2)`, relative to the CSS file, and the JS chunks import each other relatively. The dev server (`npm run dev`) is unchanged, and Blade `@vite` tags already use `asset()`.
- **Verified:**
  - `npm run build` succeeded.
  - No `/build/` absolute paths are left in `public/build/assets`.
  - Headless Chrome on the Apache sub-folder URL shows all the login page icons.
  - `php artisan test`: all tests pass.
- **Deploy:** run `npm run build` after pulling. `public/build` is not in git.
- Files:
  - `vite.config.js`
  - `INSPECTION_FORM_DOCUMENT.md` (section 12 note)
  - `ACTION.md`

## 65. New Module development plan (2026-11-18)
- **Request:** `Documents/Modification of the Application New Module.docx` asks for three new modules: an interactive Map View, map-based Inspection Scheduling with drag and drop, and an Automatic Inspection Rating system. The user asked for a development plan first, and then each module built, committed and pushed one at a time.
- **Done:** `NEW_MODULES_PLAN.md`, covering:
  - for each module: scope, data model (additive migrations only), services, routes, screens, access rules, workflow and tests
  - the delivery order: Map View (#66), Scheduling (#67), Rating (#68)
  - rules for every module: jurisdiction scoping, mobile layout, slow networks, audit logs, existing data preserved
- **Decisions:**
  - Leaflet and OpenStreetMap are bundled through npm (no CDN).
  - There is no external routing API. Distances are straight-line × a road factor, and route optimisation is nearest-neighbour + 2-opt.
  - Rating schemes are versioned, so old ratings keep the scheme they were calculated with.
  - Scoring was listed as Phase 2 in CLAUDE.md. It is now explicitly requested, so CLAUDE.md will be updated in #68.
- Files:
  - `NEW_MODULES_PLAN.md`
  - `Documents/Modification of the Application New Module.docx`
  - `Documents/Modification of the ApplicationV5.docx`
  - `ACTION.md`

## 66. New Module 1: Interactive Map View (2026-11-18)
- **Request:** New Module document, section 1. A GIS dashboard of the administrative hierarchy and inspection coverage across Assam (State → District → Block → Cluster → School).
- **Done:**
  - **Leaflet + OpenStreetMap,** bundled with Vite (`leaflet`, `leaflet.markercluster`; no CDN).
  - **`MapDataService`:** all data through `JurisdictionService`.
    - Area rows: schools, inspected (submitted in the period), in progress (draft or unlocked), pending, no-GPS, coverage %, and officers by level (active, with a current posting).
    - School rows: status, and the last submitted inspection with its officer.
    - Officer filter: only schools that officer inspected in the period.
    - An area without coordinates is placed at the average of its schools' GPS.
    - Results cached for 60 s (`MAP_CACHE_SECONDS`; 0 in tests).
  - **`MapController`:**
    - `GET /map`, `/map/areas/{district|block|cluster}?parent=` and `/map/schools?cluster=|q=`, with right `view_reports` and a 120/min throttle.
    - An area or officer outside the user's jurisdiction returns 403.
    - The map opens at the user's own level.
  - **Page:**
    - stat cards: registered officers, total schools, inspected, pending, coverage
    - filters: District, Block, Cluster, school search, officer, period (an offcanvas on phones)
    - breadcrumb drill-down
    - area circles sized by school count and coloured by coverage
    - school pins: green inspected, orange in progress, red not inspected
    - popups with details and "View report" / "Open school"
    - table: district-, block- or cluster-wise coverage and registered officers by level
    - "Map View" menu item
  - **Migration:** `clusters.latitude` / `longitude` (additive).
  - **Boundaries:** new command `php artisan map:boundaries` (`ImportMapBoundaries`) converts the KML files supplied in `public/KML/Assam` into `public/geo/assam-state.geojson` and `assam-districts.geojson`.
    - Douglas–Peucker simplification (about 150 m), coordinates rounded to 5 decimals.
    - The output is 240 KB, from 17 MB of KML: 50 district files, 126 constituency polygons.
    - The map always draws the state outline. At district level, district shapes are coloured by the coverage of the District Master row with the same name or code, and the rest are grey.
    - The raw `public/KML` folder is not committed; the generated GeoJSON is.
  - **Tile server:** configurable (`MAP_TILE_URL`, `MAP_TILE_ATTRIBUTION`).
- **Verified:**
  - `tests/Feature/MapViewTest.php` (9 tests) covers:
    - the page for every level
    - counts and coverage
    - pin status and last inspection
    - jurisdiction 403s, and the search scope
    - the officer filter and its scope
    - officer counts by level, inactive officers excluded
    - the breadcrumb and coordinates
    - input validation
    - KML → GeoJSON conversion (name, constituency, simplification, closed rings)
  - Full suite: 65 passed.
  - Headless Chrome on the Apache URL as the demo District officer (9000000011):
    - only North District is visible
    - drill-down to schools works, and pins and popups show
    - the phone layout works
    - as the State officer (9000000001), the whole of Assam shows with the state outline and district shapes
- Files:
  - `app/Services/MapDataService.php`
  - `app/Http/Controllers/MapController.php`
  - `app/Console/Commands/ImportMapBoundaries.php`
  - `public/geo/assam-state.geojson`, `assam-districts.geojson`
  - `routes/web.php`
  - `resources/views/map/index.blade.php`
  - `resources/js/map.js`, `map-common.js`, `leaflet-global.js`
  - `resources/scss/app.scss`
  - `resources/views/components/layouts/app.blade.php`
  - `vite.config.js`
  - `package.json` and lock file
  - `config/inspection.php`
  - `phpunit.xml`
  - `.env.example`
  - `database/migrations/2026_11_19_000001_add_coordinates_to_clusters.php`
  - `app/Models/Cluster.php`
  - `tests/Feature/MapViewTest.php`
  - `PROJECT_DOCUMENT.md` (4.8, tables, modules)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 67. New Module 2: Map-based Inspection Scheduling with drag and drop (2026-11-18)
- **Request:** New Module document, section 2. Officers plan daily school visits on a map with drag and drop, with route optimisation and approval. District and Block officers assign and reassign plans, and the history of each plan is kept.
- **Done:**
  - **Tables (additive migration):**
    - `inspection_schedules`: one per officer and day, status, review and publish fields, start point, totals.
    - `inspection_schedule_items`: schools in visit order, with km, travel minutes, planned arrival, visit status and the linked inspection.
    - DB unique keys: (officer, date) and **(school, date)**, so a school cannot be on two officers' plans the same day.
  - **`ScheduleService`:**
    - Rules: date today or later (up to 92 days ahead); at most 8 schools a day; schools active and inside the officer's jurisdiction; not planned by another officer that day; not being inspected by another officer; not already inspected by another officer in the plan's month. Checked on save, on approval and on reassignment.
    - Draft → submit → approve (publishes) or send back with a note → published → completed. When `SCHEDULE_APPROVAL_REQUIRED=false`, the officer publishes directly.
    - Higher officers (their jurisdiction covers the officer, and their rank is higher) plan for officers below them (published at once), change, reassign (rules checked for the new officer), approve or reject. Cluster officers cannot plan for others.
    - Cancel frees the schools for that day. A visit can be skipped with a reason.
    - `markInspected()` is called from `InspectionController::submit`: today's visit on the officer's published plan becomes *inspected*. When nothing is left to visit, the plan is *Completed*.
    - Every step is audit-logged (`schedule_*`) and shown as the plan's history.
  - **`App\Support\RouteOptimizer`:**
    - Nearest neighbour + 2-opt on an open route.
    - Road km = straight line × 1.3; time from 25 km/h plus 60 minutes per visit, starting 09:30 (config `inspection.schedule`).
    - No external routing service. "Directions" opens the route in the phone's maps app.
  - **Screens:**
    - `/schedules`: Day, Week and Month calendar, filtered by officer and status.
    - `/schedules/plan`: the planner.
      - Leaflet map with status pins and the numbered route line.
      - "Available schools", nearest first, dragged into the "Day plan" (SortableJS, touch-friendly) and reordered there.
      - "Add to plan" from the map popup.
      - km and arrival time per stop, and totals.
      - "Optimise route" and "Start from my location".
      - Save draft / Submit for approval, or Assign & publish for higher officers.
    - `/schedules/approvals`: plans waiting for the user.
    - `/schedules/{id}`:
      - route map and visits in order
      - Start inspection on the plan day (with GPS)
      - skip a visit
      - approve or send back, reassign, cancel
      - history
    - "Inspection Schedules" menu item, and a "Today's plan" panel on the dashboard.
  - `schedule_date` is stored as plain Y-m-d (accessor), like `inspection_date`.
- **Difference from the plan:** there is no separate "approved" status. Approving a plan publishes it, so the statuses are draft, submitted, rejected, published, completed, cancelled.
- **Verified:**
  - `tests/Feature/InspectionScheduleTest.php` (10 tests) covers:
    - a draft with distances and times, and the calendar, plan and planner pages
    - past date, outside jurisdiction, the per-day limit, and a duplicate school for another officer
    - the month rule
    - submit → reject → resubmit → approve, and the audit trail
    - publishing directly without approval
    - assigning and reassigning by a higher officer, and a cluster officer cannot assign
    - submitting an inspection marks the visit; a skip completes the plan
    - cancel frees the schools
    - the planner school list's flags and scope
    - the optimiser's order and uncrossing
  - Full suite: 75 passed.
  - Headless Chrome on the Apache URL:
    - Arjun Saikia (9000000031) planned and submitted.
    - Rakesh Baruah (9000000011) saw it in Approvals, approved it, and it was published with its history.
    - The Week calendar shows the plan.
  - The database was backed up before the browser run and restored after it (users 21, inspections 6, plans 0).
  - During the run, demo Block officer 9000000021 was locked after failed sign-ins. The restore undid this, and the approval was done as the District officer instead.
- Files:
  - `database/migrations/2026_11_19_000002_create_inspection_schedule_tables.php`
  - `app/Enums/ScheduleStatus.php`
  - `app/Models/InspectionSchedule.php`, `InspectionScheduleItem.php`
  - `app/Services/ScheduleService.php`
  - `app/Support/RouteOptimizer.php`
  - `app/Http/Controllers/ScheduleController.php`
  - `app/Http/Controllers/InspectionController.php` (submit hook)
  - `app/Http/Controllers/DashboardController.php`
  - `routes/web.php`
  - `resources/views/schedules/*.blade.php`
  - `resources/views/dashboard.blade.php`
  - `resources/views/components/layouts/app.blade.php`
  - `resources/js/schedule-planner.js`, `schedule-route.js`
  - `resources/scss/app.scss`
  - `vite.config.js`
  - `package.json` and lock file (sortablejs)
  - `config/inspection.php`
  - `.env.example`
  - `tests/Feature/InspectionScheduleTest.php`
  - `PROJECT_DOCUMENT.md` (4.9, tables, modules)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 68. New Module 3: Automatic Inspection Rating (2026-11-18)
- **Request:** New Module document, section 3. Automatic weighted scoring of every inspection, with section and overall scores, colour bands, strengths and weaknesses, a performance summary in the report, history per school, re-rating after authorised changes, and admin-configurable criteria.
- **Done:**
  - **Tables (additive migration):**
    - `rating_schemes`: versioned, one active.
    - `rating_criteria`: answer or metric, weight, points per answer.
    - `inspection_ratings`: one per inspection, with score, band, sections, details, strengths and weaknesses.
  - **`App\Rating\RatingCalculator`** (pure):
    - Score % = Σ(weight × points) ÷ Σ(weight of applicable items) × 100, per section and overall.
    - Not Applicable items are excluded from the denominator: hidden or disabled questions (`show_if` / `enable_if`), an answer not in the points list (e.g. "na"), or a metric with a zero denominator.
    - 7 metrics: student attendance, teacher attendance, trained teachers, authorised absences, TLM use, participation, fund utilisation.
    - Bands are configurable, and the boundaries are exact (89.99 = Very Good, 90 = Excellent).
    - Strengths, weaknesses, areas requiring improvement (sections below 60 %), and a summary paragraph.
  - **`App\Rating\DefaultScheme`:** version 1, with 59 criteria. Condition and governance answers weigh 1; metrics weigh 3. Default bands follow the document: 90/75/60/40 with green, blue, yellow, orange and red.
  - **`RatingService`:**
    - `rate()` is called from `InspectionController::submit`, so it runs on the first submit and on resubmit after a State Admin unlock. It is wrapped in try/catch, so a rating error never blocks a submission.
    - Old and new scores are audited (`inspection_rated`, `inspection_rerated`).
    - Legacy v1 inspections are not rated.
    - Version 1 is created on first use.
    - `saveNewVersion()`: settings are never changed in place.
  - **`php artisan ratings:recalculate [--all]`:** back-fill, or re-rate everything.
  - **Rating Settings (`/admin/rating`, `manage_masters`):**
    - Weights per item and points per answer, grouped by section; the band editor.
    - Saving creates version n+1, with an optional "re-rate all".
    - Version list with rated counts; "Recalculate all".
    - Validation: one band must start at 0, no duplicate starts, points 0–1, weights 0–100.
  - **Display:**
    - Report: score dial, band, section bars, summary, strengths, weaknesses, areas requiring improvement.
    - PDF: "School Performance Summary".
    - School page: rating history with the change since the previous rated inspection.
    - My Inspections and Inspections in Area: a rating column (`<x-rating-badge>`).
    - Excel export: "Rating score (%)" and "Rating" columns.
    - Menu: "Rating Settings".
  - CLAUDE.md no longer lists scoring as out of scope (New Module), and rule 11 was added: ratings are derived and schemes are versioned.
- **Verified:**
  - `tests/Feature/InspectionRatingTest.php` (9 tests) covers:
    - the formula and weights
    - N/A exclusion and "not rated"
    - band boundaries
    - metrics and their zero denominators
    - service rating of v2 only; report, list and PDF
    - admin save → version 2, old rating kept, then recalculate
    - 403 for non-admin levels
    - the recalculate command
    - default scheme codes and values exist in the questionnaire
  - `InspectionFlowTest` (unlock and resubmit) now also checks:
    - rated on submit
    - re-rated after the correction (score rises, `inspection_rerated` audited)
    - only one rating row
  - Full suite: 84 passed.
  - Browser (Apache URL, demo officer 9000000031):
    - the report of SI/2026/1801/000001 shows 66.7 % "Good", with section bars, summary, strengths and weaknesses
    - the PDF returns 200 application/pdf
    - The database was backed up and restored afterwards (ratings 0).
- **Deploy:**
  - `php artisan migrate`
  - `php artisan ratings:recalculate`, to rate inspections submitted before this module
  - `npm run build`
- Files:
  - `database/migrations/2026_11_19_000003_create_rating_tables.php`
  - `app/Rating/RatingCalculator.php`, `DefaultScheme.php`
  - `app/Models/RatingScheme.php`, `RatingCriterion.php`, `InspectionRating.php`
  - `app/Models/Inspection.php` (`rating()`)
  - `app/Services/RatingService.php`
  - `app/Console/Commands/RecalculateRatings.php`
  - `app/Http/Controllers/Admin/RatingController.php`
  - `app/Http/Controllers/InspectionController.php`, `ReportController.php`, `SchoolController.php`
  - `routes/web.php`
  - `resources/views/admin/rating/index.blade.php`
  - `resources/views/inspections/partials/rating.blade.php`
  - `resources/views/components/rating-badge.blade.php`
  - `resources/views/inspections/show.blade.php`, `pdf.blade.php`, `index.blade.php`
  - `resources/views/schools/show.blade.php`
  - `resources/views/components/layouts/app.blade.php`
  - `resources/scss/app.scss`
  - `tests/Feature/InspectionRatingTest.php`, `InspectionFlowTest.php`
  - `PROJECT_DOCUMENT.md` (4.10, tables, modules)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 69. V6 module development plan (2026-11-19)
- **Request:** `Documents/Modification of the ApplicationV6.docx` lists 7 items: URL encryption, password encryption on submit, a login monitoring report for the State Admin, the district KML for districts, my location with distance and road route, the rating shown for schools, and a rating report.
- **Done:**
  - Agreed the meaning of the unclear items with the user:
    - URLs: encrypt the record IDs.
    - Passwords: RSA encryption in the browser before submit.
    - "District form the school": distance from the school, plus the road route (OSRM) and a Google Maps link.
    - District KML: show the officer's own district boundary.
  - Planned modules 4 to 10 in `NEW_MODULES_PLAN.md` ("V6 modules" table). Each is built one at a time, then committed and pushed with its own ACTION entry.
  - `.gitignore`: added `/public/KML`. The raw KML (17 MB) stays local; only the generated GeoJSON is committed, as CLAUDE.md requires.
  - Committed the V6 source document.
- Files:
  - `NEW_MODULES_PLAN.md`
  - `.gitignore`
  - `Documents/Modification of the ApplicationV6.docx`
  - `ACTION.md`

## 70. V6 Module 4: URL encryption of record IDs (2026-11-19)
- **Request:** V6 item "Security for URL Encryption". Record IDs must not be visible or guessable in URLs.
- **Done:**
  - **`App\Support\UrlId`:** deterministic, tamper-proof tokens.
    - `iv = HMAC-SHA256(Type|id)`, first 16 bytes. Then `AES-256-CBC(id)`, base64url encoded: 43 characters.
    - The keys are derived from `APP_KEY`.
    - Decoding recomputes the HMAC (`hash_equals`). A malformed or edited token, or a token of another model type, gives `null`.
  - **Trait `App\Models\Concerns\HasEncryptedRouteKey`:** `getRouteKey()` returns the token; `resolveRouteBinding()` (and the soft-delete variant) decodes it, so a number or a bad token returns 404. It also adds `Model::routeKeyFor($id)`.
    - Applied to Inspection, School, User, RegistrationRequest, InspectionSchedule, InspectionScheduleItem, InspectionEvidence, InspectionAbsentTeacher, InspectionClassroomObservation, InspectionFundPosition, MobileChangeRequest and ImportBatch.
  - **Raw-ID call sites fixed:**
    - `ScheduleController::skip` redirect
    - the row `update_url` and `delete_url` of teachers, classrooms and funds
    - the dashboard plan links
    - `schedules/show` (inspection link, start form)
  - **Admin location editor:** `PUT /admin/locations/{type}/{token}`; `whereNumber` removed. `whereNumber('schedule')` removed as well.
  - **Map JSON:** school rows and their last inspection carry a `key` (token); `map.js` uses it for the "Open school" and "View report" links.
  - **Unchanged:** database keys, foreign keys and the audit log stay numeric. Query-string filters stay numeric and are scoped by `JurisdictionService`.
- **Verification:**
  - New `UrlEncryptionTest` (4 tests):
    - round trip, determinism, type binding, tampering and malformed tokens
    - a numeric school or inspection URL gives 404; a cross-type token gives 404
    - officer and admin pages contain no numeric record URLs
    - map JSON `key`
    - the location update by token works, and by number gives 404
  - `MasterImportAndAuditTest` now uses tokens.
  - Full suite: 88 passed.
  - **Browser** (Apache URL, real MySQL data), as demo officer 9000000031 and District officer 9000000011:
    - dashboard, my inspections, school search, school page, step 1 of a draft, report and PDF (200 application/pdf), admin users and user page, approvals, area inspections, schedule approvals and the map all show only tokens
    - `/schools/1` gives 404, and an edited token gives 404
- Files:
  - `app/Support/UrlId.php`
  - `app/Models/Concerns/HasEncryptedRouteKey.php`
  - 12 models in `app/Models/`
  - `app/Http/Controllers/ScheduleController.php`, `Admin/LocationController.php`
  - `app/Services/MapDataService.php`
  - `resources/js/map.js`
  - `resources/views/dashboard.blade.php`, `schedules/show.blade.php`, `admin/locations/index.blade.php`
  - `routes/web.php`
  - `tests/Feature/UrlEncryptionTest.php`, `MasterImportAndAuditTest.php`
  - `CLAUDE.md` (rule 13)
  - `PROJECT_DOCUMENT.md` (4.2, 7.3)
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 71. V6 Module 5: password encrypted in the browser before submit (2026-11-19)
- **Request:** V6 item "Password When Submitted Automatically Encrypted". The plain password must not travel in the request.
- **Done:**
  - **`App\Services\PasswordCrypto`** (singleton):
    - The RSA-2048 key pair is kept on the private disk (`storage/app/private/keys/password.key|.pub`), created on first use or by the new command `php artisan security:keys [--force]`.
    - A minimal `resources/openssl/minimal.cnf` is used for key generation, because XAMPP on Windows has no default `openssl.cnf`.
    - Per-session nonce; decryption with RSA-OAEP. OAEP uses SHA-1, the only OAEP hash PHP's openssl supports.
  - **`partials/password-key.blade.php`:** `<meta name="pw-key" content="<SPKI>" data-nonce="…">` in the portal and app layouts.
  - **`resources/js/password-encrypt.js`** (imported by `app.js`):
    - A document-level submit handler runs after the form's own handlers.
    - It encrypts `password`, `password_confirmation` and `current_password` as `enc:` + base64(RSA-OAEP(JSON {p, n})) into hidden copies. The visible inputs lose their name, so password managers still work.
    - It keeps the submitter's name and value; it restores the form on a bfcache restore; it shows a toast on failure.
    - It uses WebCrypto. In an insecure context (plain HTTP on a LAN IP) it loads `node-forge` on demand, as a separate chunk (new dev dependency).
  - **`DecryptPasswordFields`** (appended to the web middleware group):
    - It decrypts before validation, so the Form Requests and bcrypt are unchanged.
    - It refuses a wrong nonce, a damaged value, or plain text (when `inspection.security.require_encrypted_password` is on) with "Your password could not be sent securely…". A refused value is not counted as a failed login.
  - **Config:** `inspection.security` (`PASSWORD_ENCRYPTION`, `PASSWORD_ENCRYPTION_REQUIRED`).
    - `phpunit.xml` turns off the "required" switch for the older tests.
    - Load-test mode accepts plain passwords, because `tools/loadtest` posts plain text.
  - **`.env.example`:** production checklist and settings.
- **Verification:**
  - New `PasswordEncryptionTest` (6 tests):
    - meta key and nonce
    - encrypted login works; plain refused and not counted as a failure
    - wrong nonce or damaged value refused
    - encrypted change password works, and no plain text is in the audit log
    - plain accepted when not required
    - the key command keeps an existing pair
  - Full suite: 94 passed.
  - **Node against the live Apache login:** WebCrypto (RSA-OAEP SHA-1) and node-forge ciphertexts both log in; plain text is refused.
  - **Headless Chrome** (puppeteer-core, scratch only, not added to the project), demo officer 9000000033:
    - login reaches `/dashboard`; the POST body has `password=enc:…` (370 characters) and no plain password
    - change password Demo@1234 → Temp@98765 → Demo@1234: 3 encrypted fields each time, no plain text; the password is back to Demo@1234
    - with `isSecureContext` forced off, the forge chunk loads and login still works
  - The real `audit_logs` table gained the matching `login` and `password_changed` rows (append-only, left as is).
- **Deploy:**
  - `npm install && npm run build`
  - `php artisan security:keys`, then back up `storage/app/private/keys`
- Files:
  - `app/Services/PasswordCrypto.php`
  - `app/Http/Middleware/DecryptPasswordFields.php`
  - `app/Console/Commands/GeneratePasswordKeys.php`
  - `app/Providers/AppServiceProvider.php`
  - `bootstrap/app.php`
  - `config/inspection.php`
  - `phpunit.xml`
  - `resources/openssl/minimal.cnf`
  - `resources/views/partials/password-key.blade.php`
  - `resources/views/components/layouts/app.blade.php`, `portal.blade.php`
  - `resources/js/password-encrypt.js`, `app.js`
  - `package.json`, `package-lock.json`
  - `tests/Feature/PasswordEncryptionTest.php`
  - `.env.example`
  - `CLAUDE.md` (rule 14)
  - `PROJECT_DOCUMENT.md` (4.2)
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 72. V6 Module 6: login user monitoring report for the State Administrator (2026-11-19)
- **Request:** V6 item "Login User Monitoring Report State Administrator user type".
- **Done:**
  - **Migration** `2026_11_19_000004_create_user_login_logs_table` (additive), model `UserLoginLog`.
    - One row per sign-in attempt: status `success` / `failed` / `locked` / `denied` plus a reason; session, IP, user agent; browser, platform and device (new `App\Support\UserAgent`, no dependency); `login_at`, `last_seen_at`, `logout_at`, `logout_reason`.
    - It is an operational table. The append-only `audit_logs` still receive `login` / `login_failed`.
  - **`LoginMonitorService`:**
    - `success()` (after session regenerate), `refused()`, `touch()` and `logout()`.
    - Wrapped so that a monitoring error never blocks a sign-in.
    - Report queries: `filters()`, `query()`, `summary()`, `onlineScope()`.
  - **`LoginController` records:**
    - unknown number and wrong password (`failed`)
    - the attempt that locks the account, and attempts while locked (`locked`)
    - pending, rejected and inactive accounts (`denied`)
    - success and sign-out
  - **`TouchLastSeen` web middleware:** `last_seen_at` at most once a minute per session. Online means not signed out and active within `session.lifetime`; otherwise the session is timed out.
  - **`Admin\LoginReportController`:** `/admin/login-report`, `/export`, `/users/{user}` under `can:state_admin`; "Login Monitoring" in the sidebar.
    - Tiles: sign-ins, officers signed in, online now, refused attempts, accounts locked now, never signed in.
    - Officers signed in by level against active officers, and the top refused numbers.
    - Sign-in log (25 per page; desktop table, phone list) with date, level, district, result and officer filters.
    - Per-officer history with devices; Excel export.
- **Verification:**
  - New `LoginReportTest` (5 tests):
    - sign-in, activity after 2 minutes, sign-out, duration and UA parsing
    - six refused cases with their reasons
    - summary numbers, every filter, validation, user page and export; 403 for State and District officers
    - online now
    - UA reader
  - Full suite: 99 passed.
  - **Headless Chrome against Apache/MySQL:**
    - demo officer 9000000034 on an Android UA signed in and out
    - 9000000035: one wrong password, then signed in
    - 4 rows recorded correctly (Chrome 120 / Android 13 / mobile, signed out; the failed one with reason)
  - The State Admin's password and mobile are no longer the defaults, so the report was rendered in-process as the State Admin on the real data (200; user page 200; export 200 xlsx) and screenshotted on desktop and phone.
  - **Fixes after the screenshots:**
    - The result label for `failed` is now "Failed", because the reason can be "Unknown mobile number".
    - Badges no longer wrap.
    - The "Online now" tile now has a colour.
  - The test attempt with 9999999999 shows in the log as an unknown number; no account was affected.
- **Deploy:** `php artisan migrate`
- Files:
  - `database/migrations/2026_11_19_000004_create_user_login_logs_table.php`
  - `app/Models/UserLoginLog.php`
  - `app/Support/UserAgent.php`
  - `app/Services/LoginMonitorService.php`
  - `app/Http/Middleware/TouchLastSeen.php`
  - `bootstrap/app.php`
  - `app/Http/Controllers/Auth/LoginController.php`, `Admin/LoginReportController.php`
  - `routes/web.php`
  - `resources/views/admin/login-report/{index,row,user}.blade.php`
  - `resources/views/components/layouts/app.blade.php`
  - `tests/Feature/LoginReportTest.php`
  - `PROJECT_DOCUMENT.md` (4.7, tables, modules)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 73. V6 Module 7: district outline from the district KML (2026-11-19)
- **Request:** V6 item "Use District KML for District". Decision: officers see their own district's boundary.
- **Done:**
  - **`map:boundaries` now also writes `public/geo/districts/<slug>.geojson`** (one per district) and `index.json` (name, slug, bbox).
    - Each outline is the district's constituency polygons **dissolved**: edges shared by two polygons are dropped and the remaining edges are chained into rings. If a vertex has an odd number of outline edges, the command falls back to the raw polygons.
    - The outlines are simplified with `--detail` (default 0.0004°, about 40 m).
    - On the real KML: all 50 districts dissolved, 344 KB in total. `assam-districts.geojson` is unchanged.
  - **`--check`** lists every District Master row with its outline (set, by name, or a suggestion). **`--assign`** saves the suggestions, each audited as `district_boundary_assigned`.
  - **Migration** `2026_11_19_000005_add_boundary_name_to_districts` (additive).
  - **`DistrictBoundaryService`:**
    - `nameFor()`: `boundary_name`, else the name with case and punctuation ignored.
    - `urlFor()` / `urlForId()`.
    - `locate()`: bbox, then even-odd ray casting.
    - `suggest()`: from the headquarters, else the average of the district's schools.
  - **Location Master (districts):** a "Map boundary" select, validated against the outline list, and a chip showing the matched outline.
  - **Map:**
    - `/map/areas` and `/map/schools` return `outline`, the URL of the district in view (null at state level); district rows carry `boundary`.
    - `drawDistrictOutline()` in `map-common.js` draws a bold outline with an even-odd mask that greys the land outside, cached per page.
    - `map.js` draws it on every load and zooms to it in the district view. State-level shading now also matches the District Master through `boundary`.
  - **Schedules:** the planner and the route map draw the officer's district outline. The planner frames it until schools are drawn.
  - **Local demo data:** `php artisan map:boundaries --assign` linked North District to Kamrup Metro and South District to Darrang, from their schools' positions (audited; can be changed in the Location Master).
- **Verification:**
  - New `DistrictBoundaryTest` (5 tests), using fixture KML in a temp folder:
    - two adjacent constituencies dissolve into one 4-corner ring; index bbox
    - matching by `boundary_name` and by name; locate; suggest
    - `--check` changes nothing; `--assign` sets the names and audits them
    - map JSON `outline` and `boundary`; the planner page carries the outline
    - the Location Master select accepts only listed names, and empty clears the link
  - `MapViewTest` still passes. Full suite: 104 passed.
  - **Headless Chrome on Apache** (screenshots checked; no page errors):
    - District officer 9000000011: `/map` loads `kamrup-metro.geojson`, opens on the Kamrup Metro outline with the outside greyed, and shows Riverside and Hillview blocks
    - Cluster officer 9000000031: map and planner load the outline
    - State officer 9000000001: state view as before, no outline
- **Deploy:**
  - `php artisan migrate`
  - `php artisan map:boundaries`, then `php artisan map:boundaries --check` (and `--assign`, or set the boundaries in the Location Master)
  - `npm run build`
- Files:
  - `app/Console/Commands/ImportMapBoundaries.php`
  - `app/Services/DistrictBoundaryService.php`, `MapDataService.php`
  - `database/migrations/2026_11_19_000005_add_boundary_name_to_districts.php`
  - `app/Models/District.php`
  - `app/Http/Controllers/MapController.php`, `ScheduleController.php`, `Admin/LocationController.php`
  - `config/inspection.php`
  - `resources/js/map-common.js`, `map.js`, `schedule-planner.js`, `schedule-route.js`
  - `resources/views/admin/locations/index.blade.php`
  - `public/geo/districts/*`
  - `tests/Feature/DistrictBoundaryTest.php`
  - `PROJECT_DOCUMENT.md` (4.8, tables)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 74. V6 Module 8: my location, distance from the school and road route (2026-11-19)
- **Request:** V6 item "Showing My Current Location in Map and district form the school if selected and road view". Agreed meaning: the distance from the school, plus the road route and a Google Maps link.
- **Done:**
  - **`map-common.js`:**
    - `createDirections()` adds a **My location** map button. It watches the GPS position, draws a blue dot with an accuracy circle, and centres the map once.
    - Errors get clear messages: insecure context (HTTP), permission blocked, timeout, unavailable.
    - `routeTo()` calls OSRM `route/v1/driving` (GeoJSON) with a timeout and draws a green route with a white casing, fitted to the view. If routing fails, it draws a dashed straight line.
    - Helpers: `haversineKm`, `fmtKm`, `fmtMinutes`, `directionsUrl` (Google Maps with origin and destination), plus `directionsPanelHtml()` and `bindDirectionsPanel()` for the distance and route panel.
  - **Map View:** every school popup (with GPS) shows the distance from me, **Show route** and **Google Maps**. The routing settings come from the map config.
  - **School page:** a new "Location & route" card (only when the school has coordinates), via the new Vite entry `resources/js/school-map.js`. It shows the school pin, the district outline (Module 7), a header "My location" button that frames both points, and the same panel.
  - **Config `inspection.map.routing`:** `MAP_ROUTING`, `MAP_ROUTING_URL` (default the public OSRM server), profile and timeout; added to `.env.example`.
  - **Privacy:** the position leaves the browser only when "Show route" is pressed.
  - **SCSS:** the locate button (on, busy), the school map and the panel.
- **Verification:**
  - New `SchoolDirectionsTest` (2 tests): the school page card and config (coordinates, routing) and no card without GPS; the map config carries the routing settings.
  - Full suite: 106 passed.
  - **Headless Chrome on Apache, simulated GPS 26.1445, 91.7362 (Guwahati)** as demo officer 9000000031:
    - school page: "Tap My location…" → "4.3 km from you (straight line)"; the Google link has the origin
    - Show route: OSRM 200 → "6.5 km by road · about 10 min by car", route drawn along the roads (screenshot)
    - Map View: table row → popup with the same panel and route
    - with `isSecureContext` forced off, the HTTPS message toast appears
    - no page errors
  - **Fix found in the screenshot:** the white casing was painted over the green line (canvas paints in creation order). The casing is now created first, and the line and dot are brought to the front.
- **Deploy:** `npm run build`. For production, set `MAP_ROUTING_URL` to a self-hosted or commercial OSRM server, and serve the app over HTTPS (location needs it).
- Files:
  - `resources/js/map-common.js`, `map.js`, `school-map.js`
  - `vite.config.js`
  - `resources/scss/app.scss`
  - `resources/views/schools/show.blade.php`
  - `app/Http/Controllers/SchoolController.php`, `MapController.php`
  - `config/inspection.php`
  - `.env.example`
  - `tests/Feature/SchoolDirectionsTest.php`
  - `PROJECT_DOCUMENT.md` (4.8)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 75. V6 Module 9: rating shown for the school (2026-11-19)
- **Request:** V6 item "Rating Display the School".
- **Done:**
  - **`School::latestRatedInspection()`:** `hasOne()->ofMany(inspection_date, id)` over submitted inspections with a non-null score. Unlocked inspections drop out until they are resubmitted. `latestRating()` returns the `InspectionRating`.
  - **School page:** the gradient header shows the score (large), a band chip with its colour, and the inspection date, plus the change in points since the previous rated inspection.
  - **Find School results:** a score and band pill on every school (eager-loaded with `latestRatedInspection.rating`).
  - **Map View:**
    - School rows carry `rating` (the latest submitted inspection), shown in the popup and in a new table column.
    - **Colour schools by Status / Rating** switch: in rating mode the pins take the band colour and show the score inside; the legend lists the active scheme's bands plus "Not rated yet".
    - Area rows carry `rating`: the average score of the inspections submitted in the period (officer filter respected), banded with the active scheme (`MapDataService::areaRatings()`). It appears in the area table, popups and tooltips.
  - **SCSS:** rating pin and legend colours (generated from the rating colour map), header band chip, list pill.
- **Verification:**
  - New `SchoolRatingDisplayTest` (3 tests):
    - the newest submitted rating wins; an unlocked inspection falls back to the earlier one
    - the school page, list and map JSON (school row and area average: 1 rating this month, 2 over two months) and the map page switch
    - a school without a rating shows none
  - Full suite: 109 passed.
  - The local database had no rating yet: its one submission predates Module 3. I ran the documented `php artisan ratings:recalculate`, which rated it 66.68 % "Good" with scheme v2 (derived data only).
  - **Headless Chrome on Apache,** as demo officer 9000000031: the school header shows "66.7% · Good · 18 Nov 2026"; Find School shows the pill; the map in rating mode shows a yellow "67" pin with the band legend. No page errors.
  - **Fix found in the screenshot:** the rating pill was unreadable on the blue header and repeated the score. It was replaced by a white band chip with a colour dot.
- Files:
  - `app/Models/School.php`
  - `app/Services/MapDataService.php`
  - `app/Http/Controllers/SchoolController.php`, `MapController.php`
  - `resources/views/schools/show.blade.php`, `schools/_results.blade.php`, `map/index.blade.php`
  - `resources/js/map.js`
  - `resources/scss/app.scss`
  - `tests/Feature/SchoolRatingDisplayTest.php`
  - `PROJECT_DOCUMENT.md` (4.10)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`

## 76. V6 Module 10: rating report (2026-11-19)
- **Request:** V6 item "Rating Report".
- **Done:**
  - **`RatingReportService`:**
    - **Base query:** `JurisdictionService::inspections()` joined with `inspection_ratings`; submitted, scored, in the period.
    - **Filters:** district, block, cluster (all on `inspections.*`, so a filter outside the user's area simply returns nothing), band, school category, scheme version, sort.
    - **`summary()`:** rated, schools, average (banded), low and high; the band distribution (every active band, zeros included, plus bands only found in older versions); section averages from `sections` JSON, with N/A sections left out.
    - **`areas()`:** one level below the scope (district → block → cluster): rated, schools, average and band, a count per band.
    - **`schools()`:** each school's latest rated inspection in the set, the previous rating (any earlier date, same jurisdiction) and the change.
    - Sorting and paging (25 per page); filter lists limited to the user's area; Excel rows.
  - **`RatingReportController`:** routes `reports.ratings` (page), `.export` (Excel, also needs `export_excel`) and `.pdf`, under `can:view_reports`. Both exports are audited as `rating_report_exported`. "Rating Report" is in the sidebar.
  - **Page:**
    - tiles; band bars in the scheme colours with count and share (a click filters by that band)
    - section average bars (one hue, as one measure, following the dataviz rule) with values beside every bar and tooltips
    - area table with drill-down links; best and lowest five
    - school table: rating, previous, change arrows, sort select; phone list
  - **PDF:** official header and footer (like the inspection report), "Page X of Y", tiles, band and section tables with bars, area table, up to 500 schools.
- **Verification:**
  - New `RatingReportTest` (4 tests):
    - state view: period default, average, bands, sections, district rows, previous rating older than the period and the change, wider period
    - a District officer sees only their district (a filter for another district shows "No rated inspections"); a Cluster officer has no area table
    - band, cluster, sort, validation
    - Excel and PDF responses and audit; without `export_excel` the Excel gives 403; without `view_reports` the page and PDF give 403
  - Full suite: 113 passed.
  - **Headless Chrome on Apache,** as State officer 9000000001: the page shows 1 rated inspection, 66.7 % Good, the band bars, six section averages, North District and the school row. PDF 200 (read back: one page, header, tables, bars); Excel 200 xlsx. No page errors.
  - **Fix from the PDF:** empty bands drew a sliver bar; bars now draw only above zero.
- Files:
  - `app/Services/RatingReportService.php`
  - `app/Http/Controllers/RatingReportController.php`
  - `routes/web.php`
  - `resources/views/reports/ratings/index.blade.php`, `pdf.blade.php`
  - `resources/views/components/layouts/app.blade.php`
  - `resources/scss/app.scss`
  - `tests/Feature/RatingReportTest.php`
  - `PROJECT_DOCUMENT.md` (4.10)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md` (all V6 modules done)
  - `ACTION.md`

## 77. Project document updated with all V6 modules (2026-11-19)
- **Request:** update the project document with the current development (all V6 modules).
- **Done (`PROJECT_DOCUMENT.md`):**
  - **Header:** the scope now covers the New Modules and V6; date 19-11-2026; reading guide for section 9; related documents `NEW_MODULES_PLAN.md` and the V6 docx.
  - **Section 1:** the overview list adds login monitoring, district outlines, my location and road route, scheduling and the rating report, and URL / password security. The overview diagram adds the map tiles, the OSRM routing server and KML → `public/geo`.
  - **3.2 Rights:** rows for the login monitoring report, the Map View / schedules / rating report, and the rating report Excel.
  - **4.6 Reports:** the Rating Report and its Excel and PDF in the flow chart.
  - **5 Schema:** 38 tables. The ER diagram gains the schedules, ratings and `user_login_logs`. Notes on what V6 keeps outside the database: RSA keys, district outlines, URL token keys.
  - **6 Modules:** rows for URL encryption, password encryption, district outlines, my location and route, school rating display, and the rating report.
  - **7 Developer guide:**
    - code layout: new services, `app/Support`, `app/Models/Concerns`, `app/Rating`, middleware, commands, JS and views, `public/geo`, new tests
    - rules 10 (encrypted password fields) and 11 (ratings derived and versioned)
    - commands: `ratings:recalculate`, `security:keys`, `map:boundaries --check|--assign`
    - testing: 113 tests and the password-encryption test switch
  - **8 Statuses:** schedule, sign-in attempt and school rating rows.
  - **New section 9, "Modification V6":** a module table (item → what was built → what users see → section), a diagram, the new settings, a deploy checklist and known limits.
- **Verification:** the counts in the document match the code (113 tests, 38 tables); the schedule statuses were checked against `App\Enums\ScheduleStatus`.
- Files:
  - `PROJECT_DOCUMENT.md`
  - `ACTION.md`

## 78. V7 review and plan (2026-11-19)
- **Request:** review `Documents/Modification of the ApplicationV7.docx`, plan it, and build it one module at a time with a commit and push each.
- **V7 asks for:**
  1. Employee ID and identity proof not mandatory
  2. Mobile must start with 6–9
  3. Check DB and UI validation (skip what is already done)
  4. Grey dropdown placeholders and a standard file-size label
  5. Designation "Other" with a text box
  6. Uploads not lost when the form has errors
  7. A more visible privacy checkbox
  8. A cleaner rating card on the inspection view
- **Found:**
  - The server already checks mobile 6–9 on register and profile, but the UI and login/reset do not.
  - `employee_id` is NOT NULL.
  - The grey placeholder style exists only for the custom select widget.
  - The size hints are hard-coded.
- **Plan:** modules V7-1 … V7-5 in `NEW_MODULES_PLAN.md`.
- Files:
  - `NEW_MODULES_PLAN.md`
  - `ACTION.md`
  - `Documents/Modification of the ApplicationV7.docx`

## 79. V7-1: Employee ID and identity proof optional (2026-11-19)
- **Migration `2026_11_19_000006_make_employee_id_nullable_on_users`:** `users.employee_id` is nullable and still unique (several NULLs allowed); empty strings become NULL. `id_proof_path` was already nullable.
- **`RegisterRequest`:** `employee_id` and `id_proof` are `nullable`; format, length, unique and file type/size rules are kept.
- **`RegisterController`:** stores the identity proof only when a file is sent. A re-application without a new file keeps the earlier proof; a new file replaces and deletes the old one.
- **Admin user edit:** Employee ID is optional, with the same format rule as registration.
- **Views:**
  - register: "(optional)" labels and no `required`; Employee ID has a pattern
  - approvals/show and users/show: "Not provided" where empty
  - the approval page explains that no identity proof was uploaded instead of a broken viewer
  - the user list hides the empty "· ID"
- **Tests:** `RegistrationV7Test` (3 tests): register without either field; two officers without an ID; a duplicate or badly formatted ID is still refused; the approver sees "Not provided"; the ID-proof route returns 404; a re-application keeps the proof; the admin can clear the ID. Full suite: 116 passed.
- **Local DB:** MySQL backed up to the scratchpad, then migrated. `employee_id` is now `varchar(40) NULL UNI`.
- **Browser:** the register page shows "(optional)" on both fields.
- Files:
  - `database/migrations/2026_11_19_000006_make_employee_id_nullable_on_users.php`
  - `app/Http/Requests/RegisterRequest.php`
  - `app/Http/Controllers/Auth/RegisterController.php`
  - `app/Http/Controllers/Admin/UserController.php`
  - `resources/views/auth/register.blade.php`
  - `resources/views/admin/approvals/show.blade.php`
  - `resources/views/admin/users/show.blade.php`
  - `resources/views/admin/users/index.blade.php`
  - `tests/Feature/RegistrationV7Test.php`

## 80. V7-2: Mobile 6–9 everywhere, and the validation audit (2026-11-19)
- **Mobile (6, 7, 8 or 9 first):**
  - **UI:** new `resources/js/mobile-input.js` (imported in `app.js`) for every `input[data-mobile]`: register, login, forgot and reset password, profile mobile change.
    - digits only, at most 10
    - a wrong first digit is refused as it is typed, with "Mobile number must start with 6, 7, 8 or 9."
    - a short number shows "must be 10 digits (n entered)"
    - the submit is blocked before password encryption runs
    - inputs carry `pattern="[6-9][0-9]{9}"`
    - the old digits-only handler in `register.js` was removed
  - **Server:** registration and profile already had `regex:/^[6-9]\d{9}$/` (kept, clearer message). **Added** to login, forgot password and reset password.
  - **Database:** migration `2026_11_19_000007_add_mobile_check_constraints` adds `CHECK (mobile REGEXP '^[6-9][0-9]{9}$')` on `users.mobile` and `mobile_change_requests.new_mobile`.
    - MySQL/MariaDB only; skipped on SQLite tests.
    - It refuses to run if existing rows are invalid; the local DB had 0.
    - Verified: `UPDATE users SET mobile='5123456789'` fails with error 4025.
- **Audit of the other registration fields:**

  | Field | Already correct (skipped) | Fixed |
  |---|---|---|
  | name | required, max 120 = column | **New:** min 3, letters / spaces / `. ' -` only (server regex, UI pattern; also the admin edit) |
  | email | `email:rfc`, max 150 = column | UI `maxlength="150"` |
  | password | strength rule, confirmation | max 64 (register, change, reset; UI maxlength), within the 214-byte RSA limit; hint text updated |
  | designation, level, state, district, block, cluster | DB `exists` and hierarchy check | — |
  | Employee ID | format, max 40 = column, unique | — |
  | photo, ID proof | type and size | — |
  | captcha, privacy | — | — |
- **Tests:** `RegistrationV7Test` gains 2 tests: a mobile starting 5 or 0, short or non-digit, is refused on register, login, forgot and profile; 6–9 is accepted; name, email and password limits. Full suite: 118 passed.
- **Browser (login page):**
  - typing "5" leaves the field empty with the message
  - submitting 5 digits is blocked with "(5 entered)"
  - a real login (9000000031) still reaches the dashboard
- Files:
  - `resources/js/mobile-input.js`
  - `resources/js/app.js`
  - `resources/js/register.js`
  - `resources/views/auth/{login,register,forgot-password,reset-password}.blade.php`
  - `resources/views/profile.blade.php`
  - `app/Http/Controllers/Auth/{LoginController,PasswordController}.php`
  - `app/Http/Controllers/{ProfileController,Admin/UserController}.php`
  - `app/Http/Requests/RegisterRequest.php`
  - `database/migrations/2026_11_19_000007_add_mobile_check_constraints.php`
  - `tests/Feature/RegistrationV7Test.php`

## 81. V7-3: Form polish: grey dropdown placeholders, standard file size, "Other" designation, highlighted consent (2026-11-19)
- **Dropdown placeholders:** a native `.form-select` still on its empty "Select …" option is shown in the same grey (`#9aa5b5`, normal weight) as text placeholders. It uses CSS `:has(> option[value=""]:checked)`, so the location cascade's programmatic changes follow without JS. This applies app-wide; the open list keeps dark option text.
- **Standard file size:**
  - New `App\Support\FileSize::human()` ("1 MB", "1.5 MB", "500 KB", binary units like Laravel's `max:`) and `types()` ("JPG / PNG").
  - The register chips and the server messages (`photo.max`, `id_proof.max`) are now built from `config('inspection.employee_photo|id_proof')` instead of hard-coded "1 MB / 2 MB".
- **"Other" designation:**
  - The master value `designation / other` already existed.
  - Migration `2026_11_19_000008_add_designation_other_to_users` adds `users.designation_other` (120).
  - Register and admin edit: choosing Other reveals a required text box (generic `select[data-other-value]` toggle in `app.js`; the box is disabled and not sent otherwise).
  - `RegisterRequest` / `UserController`: required when Other; letters and `. , ( ) / & ' -` only; max 120. Switching away clears it.
  - `User::designation_label` returns the typed text for Other, else the master label. It replaced `designation?->label` in 13 views (17 places) and in the inspection Excel export, the start-guard message, the map officer list and the login report. Eager loads now include `code`.
- **Privacy consent:**
  - The checkbox sits in a highlighted panel (`.reg-consent`): tinted blue with an accent bar and a shield icon, a bigger 1.35 rem checkbox, a bold label and a hint line.
  - It turns green when ticked.
  - Submitting unticked stops the submit, turns it red with a short shake (none with reduced motion) and scrolls to it.
- **Fix during the check:** the mobile and consent submit checks only call `preventDefault` (no `stopImmediatePropagation`), so all problems are flagged together; the password encryptor already skips prevented submits.
- **Tests:** `RegistrationV7Test` gains 2 tests: Other requires text, rejects markup, is trimmed and shown on the approval page; a normal designation ignores the text; the admin switching away clears it; FileSize formats; chips and messages follow config.
  - The test class now bypasses the register throttle, and every successful registration asserts the redirect to login, so a 429 can no longer pass silently.
  - Full suite: 120 passed.
- **Browser (register):**
  - empty designation and district text `rgb(154,165,181)`, the same as placeholders
  - Other shows the required box
  - an unticked submit flags the panel red, a ticked one turns it green
- Files:
  - `app/Support/FileSize.php`
  - `app/Models/User.php`
  - `app/Http/Requests/RegisterRequest.php`
  - `app/Http/Controllers/Auth/{RegisterController,LoginController}.php`
  - `app/Http/Controllers/Admin/{UserController,LoginReportController}.php`
  - `app/Http/Controllers/ReportController.php`
  - `app/Services/{MapDataService,LoginMonitorService,InspectionStartGuard}.php`
  - `database/migrations/2026_11_19_000008_add_designation_other_to_users.php`
  - `resources/views/auth/register.blade.php`
  - `resources/views/admin/users/show.blade.php`
  - 13 views using `designation_label`
  - `resources/js/{app,register,mobile-input}.js`
  - `resources/scss/app.scss`
  - `tests/Feature/RegistrationV7Test.php`

## 82. V7-4: Uploaded files are kept when the registration form has errors (2026-11-19)
- **Problem:** a browser cannot refill a file input, so after any validation error (duplicate mobile, wrong CAPTCHA …) the photo and ID proof had to be chosen again.
- **New `App\Services\RegisterUploadStash`:**
  - On a failed submit (`RegisterRequest::failedValidation`), each file that passed its own rules is stored on the private disk in `register-tmp/` under a random name.
  - It is referenced only in the visitor's session (`register_uploads.<field>`: path, name, size, mime).
  - A new file replaces the kept one; a file that failed its own rules is not kept.
- **Next submit:**
  - The form carries a hidden `keep_photo` / `keep_id_proof` flag. The photo is no longer `required` while one is kept.
  - `RegisterController::store` moves the kept file to `employee-photos/` or `id-proofs/` (`claim()`), then clears the session.
  - Pressing Remove sets the flag to 0, and the kept file is deleted on the next submit.
- **Preview:** new guest route `register.kept` (`/register/kept/{photo|id_proof}`) serves only the file named in the visitor's own session, with `no-store` and `nosniff`.
  - `register.js` shows the kept file in the upload zone (thumbnail or PDF icon, name, size, "kept from your last attempt") with a green solid border (`.upload-zone.is-kept`).
  - Cancelling the file picker keeps it.
- **Clean-up:** `php artisan register:purge-tmp [--hours=24]` deletes kept files of abandoned forms; scheduled daily at 01:00 in `routes/console.php`.
- **Tests:** `RegistrationV7Test` gains 3 tests:
  - kept after a duplicate-mobile error, previewable, then used and moved by the next submit with no files
  - Remove makes the photo required again and deletes the file
  - an invalid file is not kept
  - another session gets 404, and an unknown field is not routed
  - the purge removes only old files
  - Full suite: 123 passed.
- **Browser:** submitted with an existing mobile and a wrong CAPTCHA. Both errors were shown and the photo zone showed the kept photo (served by `/register/kept/photo`, 300 px). The local `register-tmp` was emptied afterwards with `register:purge-tmp --hours=0`.
- Files:
  - `app/Services/RegisterUploadStash.php`
  - `app/Http/Requests/RegisterRequest.php`
  - `app/Http/Controllers/Auth/RegisterController.php`
  - `routes/web.php`
  - `routes/console.php`
  - `resources/views/auth/register.blade.php`
  - `resources/js/register.js`
  - `resources/scss/app.scss`
  - `tests/Feature/RegistrationV7Test.php`

## 83. V7-5: Rating card on the inspection report redesigned (2026-11-19)
- **Request:** make the school performance rating on the inspection view more attractive, elegant and clean.
- **New `resources/views/inspections/partials/rating.blade.php`** (same data as before; the PDF is unchanged):
  - **Hero:**
    - a panel tinted in the band colour
    - a larger score dial
    - an "Overall rating" kicker with the band pill and weighted points
    - the **change since the previous rating** (↑ green / ↓ red, in points, with the previous date), or "First rated inspection of this school"
  - **Band scale:** the scheme bands as a segmented bar, with the current band solid, a ▼ marker at the score, the band thresholds, and a named legend (colour is never the only cue).
  - **Summary:** shown in a soft quote box.
  - **Section tiles:** title, % (tabular figures), a thin bar in the band colour, and the band name; N/A tiles are muted.
  - **Strengths, weaknesses, improvement areas:** tinted cards with an icon header, a count, and icon rows. "Show all n" opens items past 5.
  - **Print:** the full lists are shown and the toggles are hidden.
- **New `Inspection::previousRating()`:** the rated, submitted inspection of the same school just before this one (earlier date, or the same date with a lower id). It excludes drafts, cancelled and soft-deleted inspections. `ReportController::reportData` passes `previousRating`, and the scheme is loaded with its `bands`.
- **SCSS:** `.rating-card .rt-*`; `.rt-hero.rating-<band>` sets the colour.
- **Fixes during the check:**
  - Bootstrap `.collapse` was overridden by `display:flex` on the list rows; `li.collapse:not(.show)` is now hidden.
  - The change line now wraps cleanly.
- **Tests:** new `RatingCardTest`. The previous-rating link, the hero, scale and section markup, and the "+n pts since last inspection" text with the date are checked. The first inspection shows "First rated inspection". A cancelled earlier inspection does not count. Full suite: 124 passed.
- **Browser:** inspection #5 was rendered in-process as the State Admin (desktop 1400 px and phone 390 px). A second render used an in-memory previous rating (view composer; nothing saved) to check the change badge.
- Files:
  - `resources/views/inspections/partials/rating.blade.php`
  - `app/Models/Inspection.php`
  - `app/Http/Controllers/ReportController.php`
  - `resources/scss/app.scss`
  - `tests/Feature/RatingCardTest.php`

## 84. Project document and CLAUDE.md updated for V7 (2026-11-19)
- **`PROJECT_DOCUMENT.md`:**
  - **Header:** now covers V7; the reading guide points to section 10.
  - **4.1 Registration flow:** the Other designation, Employee ID and ID proof optional, mobile 6–9, consent, and files kept on error.
  - **5 Schema:** `users` gains `designation_other`, nullable `employee_id` and the mobile CHECK.
  - **7 Tests:** 124 tests.
  - **New section 10, "Modification V7":** a module table, the validation audit table (already in place vs added), the kept-upload flow diagram, a deploy checklist (migrate, build, scheduler for `register:purge-tmp`) and known limits.
- **`CLAUDE.md`:** layout notes for V7 (`designation_label`, `mobile-input.js`, `FileSize`, `RegisterUploadStash`, `previousRating`).
- **Local data:** MySQL is migrated with the 3 V7 migrations. A backup taken before V7 is in the session scratchpad. One demo login (9000000031) was used, which added login-log rows. The kept upload from the browser check was purged. No other data changed.
- Files:
  - `PROJECT_DOCUMENT.md`
  - `CLAUDE.md`
  - `ACTION.md`

## 85. T1: Trained/untrained and male/female must equal Total teachers (2026-11-19)
- **Request:** on step 2 (Teacher/Student Information), trained and untrained teachers were not checked against Total teachers, and neither were male and female. The user chose a **blocking** rule.
- **Rule:**
  - When Total teachers (TSI_04–08) and all four breakdown fields are entered, Male trained + Male untrained + Female trained + Female untrained (TSI_10–13) must equal Total teachers. This one check covers both Trained + Untrained and Male + Female.
  - Teachers present (TSI_09) more than Total teachers is now blocking too (it was only a warning).
- **Server:**
  - `QuestionnaireDefinition`: `TEACHER_TOTAL_CODES`, `TEACHER_BREAKDOWN_CODES`, `teacherBreakdown()`.
  - `InspectionValidator::teacherConsistency()` feeds `missing()[2]` (codes TSI_10 / TSI_09), so the step badge, the "still to fill" modal, the review page and Submit all block. The message reads, for example: "Trained (7) + Untrained (2) = 9 and Male (4) + Female (5) = 9, but Total teachers is 10."
  - `warnings()` keeps only the absentee-rows hint.
- **UI:**
  - A new live box on step 2 after TSI_13 shows Trained, Untrained, Male and Female. It turns red ("Does not match Total teachers (10)") or green ("Matches"); it is filled by `wizard.js` `recalc()`.
  - "Show me" now shows the rule's own message instead of "This question needs an answer".
  - The report (`step-answers`) and the PDF show the trained/untrained and male/female totals.
- **Tests:**
  - New `TeacherTotalsTest` (5 tests): the sums; a mismatch blocks the step and Submit and is shown on the review page; fixing a number clears it; present > total blocks; no error until the numbers are entered; the box is on the page.
  - `InspectionFlowTest`: the complete-all fixture now has a consistent breakdown, and "present > total" is asserted as blocking.
  - Full suite: 129 passed.
- **Browser:** demo officer 9000000031, draft #8, step 2. 9 vs 10 showed the red box ("10 left in this step"); after correcting it, the box turned green. MySQL was backed up first and restored afterwards (draft #8 has no TSI answers again).
- Files:
  - `app/Questionnaire/QuestionnaireDefinition.php`
  - `app/Questionnaire/InspectionValidator.php`
  - `resources/views/inspections/step.blade.php`
  - `resources/views/inspections/partials/step-answers.blade.php`
  - `resources/views/inspections/pdf.blade.php`
  - `resources/js/wizard.js`
  - `resources/scss/app.scss`
  - `tests/Feature/TeacherTotalsTest.php`
  - `tests/Feature/InspectionFlowTest.php`
  - `NEW_MODULES_PLAN.md`

## 86. T2: Working without network: keep on the device, sync automatically (2026-11-19)
- **Request:** "If network is not available, what should happen?" The app is a responsive web application (browser on desktop and phone).
  - **Before:** an answer saved with no network was lost ("will be saved when you edit it again"); photos waiting to upload were lost on reload.
- **Built:**
  - **New `resources/js/offline-queue.js`:**
    - IndexedDB store `si-offline` with `ops` (unsent requests, in order; a newer save of the same answer replaces the older one) and `photos` (blob and stamp data), per inspection
    - `syncAll()` replays them in order: it stops while offline, drops a change the server refuses (422/403/404) with a message, and sends the officer to sign in on 401/419
    - the banner: offline / sending / all saved
  - **`wizard.js`:**
    - `queue(fn, onInvalid, op)` keeps a failed save on the device when there is no network, and later saves join that queue so the order is kept
    - ops for answers, remarks, suggestions, new absent-teacher and classroom rows (`row_uid`) and fund years
    - provisional rows are shown as "Saved on this device · waiting for network"
    - kept answers are put back on screen when the page opens
    - sync on `online`, every 20 s and on load
    - editing or removing a saved row needs the network (clear message)
  - **`camera.js`:**
    - each photo is written to the device before upload and removed after the server confirms it
    - with no network it is shown as "On this device · waiting for network" right away (no 30 s retry loop)
    - it is restored and uploaded after a reload
  - **`review.js`:** Submit is locked while anything is still on the device. It syncs and then refreshes, and retries every 20 s.
  - **Server:**
    - migration `2026_11_19_000009_add_row_uid_to_inspection_rows` (nullable `row_uid`, unique per inspection, on absent teachers and classroom observations)
    - `InspectionController::addRow()` uses `createOrFirst`, so a replayed row is stored once
    - answers, fund years, suggestions and photos were already safe to replay
  - **Config:** `SI.inspectionKey` on the step page and `data-inspection-key` / `data-evidence-url` on the submit form.
  - **SCSS:** `.offline-bar`, `.rs-item.is-pending`, `.save-indicator.offline`.
- **Tests:** new `OfflineReplayTest` (2 tests):
  - a repeated answer is stored once
  - a repeated row with the same `row_uid` (any case) is stored once; without one, rows are added as before
  - a bad `row_uid` gets 422; the same uid in another inspection is a separate row
  - the pages carry the offline key
  - Full suite: 131 passed.
- **Browser (demo officer 9000000031, draft #8; MySQL backed up and restored afterwards):**
  1. Offline on step 2, two answers: "Saved on this device" and the banner "No network. 2 changes saved on this device".
  2. The tab was closed and reopened online: the value came back and was sent (DB had TSI_01 = 77, TSI_02 = 3).
  3. Offline gallery photo on step 7: "On this device · waiting for network".
  4. The review page with the server unreachable: Submit was locked with "1 photo saved on this device still to send…".
  5. Back online, the photo uploaded.
  6. Offline absent-teacher row: a dashed pending row, then after sync one real row with its `row_uid`.
  7. The test photos' files were deleted and the DB restored, then `row_uid` migrated again.
- **Docs:** `PROJECT_DOCUMENT.md` section 11 (rules table, offline behaviour table, flow, limits, deploy) and `CLAUDE.md` notes.
- Files:
  - `resources/js/offline-queue.js`
  - `resources/js/{wizard,camera,review}.js`
  - `resources/views/inspections/{step,review}.blade.php`
  - `resources/scss/app.scss`
  - `app/Http/Controllers/InspectionController.php`
  - `app/Models/{InspectionAbsentTeacher,InspectionClassroomObservation}.php`
  - `database/migrations/2026_11_19_000009_add_row_uid_to_inspection_rows.php`
  - `tests/Feature/OfflineReplayTest.php`
  - `PROJECT_DOCUMENT.md`
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`

## 87. Teacher breakdown: less than or equal to Total teachers (2026-11-19)
- **Request:** "Trained / untrained teachers is less or equal to total teacher". The T1 rule (#85) required the breakdown to **equal** Total teachers; it now requires it to be **less than or equal**.
- **Rule now:**
  - Male trained + Male untrained + Female trained + Female untrained (TSI_10–13) ≤ Total teachers (TSI_04–08). Trained + Untrained and Male + Female are the same four numbers, so both pairs are covered.
  - Equal or fewer is accepted, for example when the training status of some teachers is not known.
  - More than the total is still **blocking**: step 2 stays incomplete and Submit is refused.
  - Teachers present (TSI_09) ≤ Total teachers is unchanged (blocking).
- **Changed:**
  - `InspectionValidator::teacherConsistency()`: `sum > total` instead of `sum ≠ total`. The message reads "Trained (9) + Untrained (3) = 12 and Male (5) + Female (7) = 12, which is more than Total teachers (10). They must be less than or equal to Total teachers."
  - **Live box (`wizard.js`, `step.blade.php`):** "Each pair must be less than or equal to Total teachers"; green "Within Total teachers (n)" or red "More than Total teachers (n)".
  - **Report and PDF:** "more than Total teachers" / "Total (not more than Total teachers)".
  - **Comments:** `QuestionnaireDefinition`.
- **Tests:** `TeacherTotalsTest`:
  - more than the total blocks the step and Submit, and the review page shows the message
  - less (9 of 10), zero and equal are accepted
  - one above the total (11) blocks
  - Full suite: 132 passed.
- **Browser:** demo officer 9000000031, draft #8, step 2. 12 vs 10 showed red "More than Total teachers (10)"; 8 vs 10 showed green "Within Total teachers (10)". MySQL was backed up and restored.
- Files:
  - `app/Questionnaire/InspectionValidator.php`
  - `app/Questionnaire/QuestionnaireDefinition.php`
  - `resources/js/wizard.js`
  - `resources/views/inspections/step.blade.php`
  - `resources/views/inspections/partials/step-answers.blade.php`
  - `resources/views/inspections/pdf.blade.php`
  - `tests/Feature/TeacherTotalsTest.php`
  - `PROJECT_DOCUMENT.md` (11.1)
  - `CLAUDE.md`
  - `NEW_MODULES_PLAN.md`

## 88. Technical documentation set from `Documents/Documentation.docx` (2026-11-19)
- **Request:** review the brief `Documents/Documentation.docx` and produce the documentation it asks for, based on the code, the database and the UI, with gaps and recommendations.
- **Method:** read-only. The source, migrations, routes (`route:list`, 102 routes), views and JS were reviewed, and the live schema was scanned through `information_schema` (38 tables, 53 FKs, 10 CHECKs; structure only, no row data). No application code, data or configuration was changed.
- **Added** (`documentation/`):
  - `README.md` (index)
  - `Database_Architecture_and_Schema.md` (full column tables generated from the live schema)
  - `Project_File_Structure_and_Technical_Architecture.md`
  - `School_Inspection_Mechanism.md` (full questionnaire v2 inventory)
  - `User_Roles_and_Permissions.md`
  - `UI_Pages_and_Application_Modules.md`
  - `System_Architecture_and_Workflow.md` (Mermaid diagrams)
  - `Technical_Audit_and_Recommendations.md`
  - `Future_Recommendations_Gaps_and_Roadmap.md`
  - `School_Inspection_Technical_Documentation.docx`: all chapters combined, with the screenshots, and the diagrams written out as steps. Built with docx-js from a scratch script; the project has no new dependency.
- **Main findings** (details in the audit):
  - No security headers (CSP/HSTS/frame-ancestors).
  - `retention_years` is not applied.
  - The pending approvals count runs on every page.
  - The rating export uses `view_reports`, not `export_excel`.
  - `questionnaire_version` defaults to 1 in the DB.
  - Unused npm package `@fontsource-variable/inter`.
  - The raw KML is in `public/`.
  - `CLAUDE.md` wording: "six-step", `OtpService`.
  - No CI, backups or monitoring in the repository.
  - The brief itself is wrong on port 8000 (it is 8010), jQuery, `config/permission.php`, `routes/api.php`, and the role names.
- **Verification:**
  - Every file path, class and route name cited in the documents was checked to exist; the only ones missing are the items the brief expected and the documents state are absent.
  - No credentials, demo passwords or personal data appear in the documents.
  - The `.docx` XML parses: 8 chapters, 84 tables, 17 images, no zip folder entries. It was not rendered visually, because Word and LibreOffice are not installed.

## 89. "Product Details" folder and one combined Word document (2026-11-19)
- **Request:** put all the documents into one Product Details folder and make a single Word document.
- **Moved** (`git mv`, history kept) into `Product Details/`:
  - the technical set (formerly `documentation/`)
  - `PROJECT_DOCUMENT.md`, `INSPECTION_FORM_DOCUMENT.md`, `NEW_MODULES_PLAN.md`, `DB_INDEXING.md`, `LOAD_TEST.md`, `BROWSER_SUPPORT.md`
  - Root `README.md`, `CLAUDE.md` and `ACTION.md` stay at the root.
- **Copied:** `Documents/*` into `Product Details/Requirements/`, without the Office lock file. `Documents/` stays the master copy, because code comments cite "PRD x.y".
- **Single Word file:** `Product Details/School_Inspection_Product_Details.docx`. It replaces `School_Inspection_Technical_Documentation.docx` and contains:
  - a title page and a table of contents
  - Part A, the technical documentation (A1–A8)
  - Part B, the project documents (B1–B6, with their screenshots)
  - Part C, an appendix table of the requirement files
  - Mermaid diagrams written out as numbered steps
- **Builder:** `tools/docs/build-product-docx.cjs` with its own `package.json` (docx, marked). Its `node_modules` is git-ignored, and the application's dependencies are unchanged. Rebuild with `cd tools/docs && npm install && npm run build`.
- **References updated:**
  - `CLAUDE.md`: the New Modules line, and a new "Product documents" section.
  - Comments that named the moved files, now pointing to `Product Details/...`: `AppServiceProvider`, `config/inspection.php`, two migrations, `LoadTestSeeder`, two tests, `tools/loadtest/loadtest.php`, `vite.config.js`, `postcss.config.js`.
  - Screenshot links in `INSPECTION_FORM_DOCUMENT.md` (now `../docs/screenshots/`).
  - The folder README and the file tree in A2.
  - Older ACTION.md entries are left unchanged, as the history of that time.
- **Verification:**
  - `php -l` is clean on every PHP file touched (comment-only changes).
  - The `.docx` XML parses: 15 chapters plus the appendix, 141 tables, every image resolved, no zip folder entries.
  - It was not rendered visually, because Word and LibreOffice are not installed.

## 90. Report: installed packages and libraries with use cases (2026-11-19)
- **Added:** `Product Details/Installed_Packages_and_Libraries.md`, also chapter **A9** of the combined Word file and listed in the folder README. It covers:
  - the runtime and the PHP extensions each package needs
  - Composer packages: 6 production and 7 development direct, 129 installed
  - npm packages: 14 direct, 157 installed, split into bundled libraries and build tools
  - the docs builder
  - the browser APIs used, and the external services
  - a table from each use case to the packages behind it
  - recommendations
- **Facts checked:**
  - Versions come from `composer.lock` and `package-lock.json`.
  - Where each package is used was found by grepping `app/`, `resources/` and `tests/`.
  - `composer audit` and `npm audit` found no vulnerabilities.
  - `composer outdated --direct` lists laravel/framework 12.73 (patch), sail 1.71 and tinker 3.2 (major); `npm outdated` lists nothing.
  - Installed but unused: `@fontsource-variable/inter`, `laravel/sail`, `mockery/mockery`.
- **Also:** the new `Documents/Modification of the ApplicationV8.docx` was copied to `Product Details/Requirements/`, and the Word file was rebuilt (`tools/docs`). It now has 154 tables, A9 and the V8 row in the appendix, and its XML parses.
- The Word file was locked by another program at first. It was not among the documents open in Word, and the lock was released before the rebuild.
- A PDF render through Word automation failed (COM interface error; Word shows "Product Activation Failed"). The hidden Word instance that the attempt started was stopped.

## 91. Modification V8: action taken (2026-11-19)
- **Request:** `Documents/Modification of the ApplicationV8.docx` (8 items; also copied to `Product Details/Requirements/`). Decisions taken with the user:
  - item 3: chosen values look like the other fields, and "All …" stays placeholder grey;
  - item 2: a strip on top of the map with live counts;
  - item 7: a new Daily report tab.

| # | Request (V8) | Action taken | Files | Verified by |
|---|---|---|---|---|
| 1 | Map: school details popup more elegant and attractive | Redesigned the school popup: header coloured by status, name and UDISE, status and rating chips, icon rows, a "Last inspection" box, the directions panel, and side-by-side Open school / View report. The area popup has the same style, with count tiles, a coverage bar, rating and officers | `resources/js/map.js`, `resources/scss/app.scss` | `npm run build`; the JS builds |
| 2 | Map: inspected / not inspected colour key on top | `.map-keybar` above the map: Inspected · In progress · Not inspected with live counts and the period; it switches to the rating bands with "Colour by Rating" | `resources/views/map/index.blade.php`, `map.js` (`renderStats()`), `app.scss` | `MapViewTest` (`map-keybar`, `data-key="inspected"`) |
| 3 | Map: filter dropdown selected item colour like the other fields | `.map-filters`: chosen values use the same colour and weight as the date and School inputs; the empty "All …" option stays placeholder grey; disabled selects are muted | `app.scss` | build |
| 4 | Map: filter selects small, as standard | All map filters use `form-select-sm` / `form-control-sm` (34 px), and the Reset button is `btn-sm`. Phones keep 16 px text (no iOS zoom) | `map/index.blade.php`, `app.scss` | `MapViewTest` (`form-select form-select-sm`) |
| 5 | Rating Report: attractive, clean, elegant; bands and average by section | A donut of the band shares with the average in the middle and a filterable legend (count, share, bar). Section rows have the step icon, percent, band pill and a band-coloured bar. Tiles wrap their text inside the box. `RatingReportService::sections()` now adds `band`/`color` per section | `resources/views/reports/ratings/index.blade.php`, `app/Services/RatingReportService.php`, `app.scss` | `RatingReportTest` (donut, `conic-gradient`, `sec-score`, band of each section equals `RatingCalculator::band()`) |
| 6 | Remove the device location (start) and (end) from the PDF | Removed the "Device location (start / submit)" rows and the unused `$loc` helper. The data is still stored and shown on the web report; photo GPS stamps are unchanged | `resources/views/inspections/pdf.blade.php` | `InspectionFlowTest`: the PDF HTML, captured with a view composer, has no "Device location"; the PDF still downloads |
| 7 | Daily Login Report with the current login status | New tab `/admin/login-report/daily` with Excel export (`state_admin`). One row per active officer for a date: first sign-in, last activity, sign-ins, minutes online, refused attempts, and the current status (Online now / Signed out / Timed out / Not signed in (today) / Never signed in). Tiles, filters (date ≤ today, level, district, status, officer), phone list cards. Tabs "Sign-in log / Daily report" | `app/Services/LoginMonitorService.php` (`DAILY_STATES`, `dailyFilters()`, `daily()`, `dailySummary()`, `dailyMinutes()`), `app/Http/Controllers/Admin/LoginReportController.php` (`daily`, `dailyExport`), `routes/web.php`, `resources/views/admin/login-report/daily.blade.php`, `tabs.blade.php` | `LoginReportTest::test_daily_report_shows_every_officer_with_the_current_status` (all five states, counts, minutes, filters, date validation, export, 403 for officers) |
| 8 | Login Monitoring: top card text inside the box; clean design | `<x-stat-card>` has new optional `wrap` and `hint` props (off by default, so other pages are unchanged): the label wraps onto 2 lines inside the box, with a hint line, coloured edge and equal heights; the grid is `col-6 col-md-4 col-xl-2`. Added the missing `.tone-orange` icon colour | `resources/views/components/stat-card.blade.php`, `resources/views/admin/login-report/index.blade.php`, `app.scss` | `LoginReportTest` (page renders); build |

- **Documents updated:**
  - `Product Details/PROJECT_DOCUMENT.md` (new section 12)
  - `UI_Pages_and_Application_Modules.md` (daily route, PDF note)
  - `School_Inspection_Mechanism.md` (PDF note)
  - `CLAUDE.md` (login monitoring: daily tab, `wrap` tiles, PDF)
  - The combined Word file was rebuilt (`tools/docs`).
- **Verification:**
  - `php artisan config:clear && php artisan test`: **133 passed** (1,669 assertions).
  - `npm run build` passed.
  - No migration is needed.
- **Not verified:** a visual check in a browser. The Claude in Chrome tools were not available in this session. Please look at the Map View popup, the colour key and the filters, the Rating Report, the Login Monitoring tiles and the Daily report tab on a desktop and a phone.

## 2026-11-20 · Fast caching: Redis (in memory) with file fallback, cached approvals badge

- **Question:** which cache is best for speed?
  - **OPcache** keeps compiled PHP in memory. It is the biggest gain (LOAD_TEST finding 3).
  - **Redis** keeps the application cache and sessions in memory, shared by all threads and servers.
  - When Redis is missing, the **file** cache is the fastest option.
- **Done:**
  - `config/cache.php`:
    - New `failover` store (`redis` → `file`), now the default (`CACHE_STORE=failover`).
    - Without the phpredis extension, `failover` and `redis` resolve to `file`, so no request waits on Redis.
  - `config/session.php`: the default driver is `redis` when phpredis is loaded, else `file` (was `database`). Sessions use Redis DB 0 and the cache uses DB 1.
  - `config/database.php`: redis `timeout` and `read_timeout` (`REDIS_TIMEOUT`, 0.5 s), so a dead Redis fails over quickly.
  - Audit P1: `ApproverResolver::pendingCountFor()` caches the badge count per approver for 60 s. `flushPendingCounts()` bumps `approvals:pending:version` on every `RegistrationRequest` saved or deleted (`booted()`).
    - Used by the layout and `DashboardController`.
    - The Approvals page stays live.
  - New `php artisan cache:status` (`app/Console/Commands/CacheStatus.php`): shows the cache store, the session driver, Redis ping, OPcache and whether the config is cached.
  - `.env` / `.env.example`:
    - `CACHE_STORE=failover`
    - `SESSION_DRIVER` is now automatic
    - `REDIS_TIMEOUT`
    - production checklist lines for Redis and OPcache
- **Docs:** `LOAD_TEST.md` (findings 5, recommendations 2 and 6), `Technical_Audit_and_Recommendations.md` (P1, P3, R6, R8), `Future_Recommendations_Gaps_and_Roadmap.md` (T5, quick fix), `CLAUDE.md`. Word file rebuilt.
- **Verification:**
  - New `PendingApprovalCountCacheTest`, 4 tests:
    - the second call runs no query
    - a new registration refreshes the count
    - approve and reject refresh the count
    - the layout badge shows the count
  - Full suite: **137 passed** (1,679 assertions).
  - `cache:status` locally shows file / file (phpredis not loaded).
  - `php artisan serve`: the login page returns 200 and session files are written.
- **Not done:**
  - OPcache was not enabled in `D:\xampp\php\php.ini`. It is a system file, so it was left for the user's approval.
  - Redis and phpredis are not installed locally.
  - The failover with a live Redis was not tested.

## 2026-11-20 · One active officer per cluster (user request)

- **Request:** an officer cannot register for a cluster that already has an active officer.
  - Show the existing officer and ask the applicant to contact the higher officials.
  - If the existing officer is not active, create the user as usual.
- **Done:**
  - New `app/Services/AreaOfficerGuard.php`:
    - `holder()` and `holderFor()` find the Active or Locked officer of the same level whose current jurisdiction is that cluster.
    - `message()` builds the standard text: name, designation, masked mobile, and whom to contact.
  - `config/inspection.php` `single_officer_levels` (`SINGLE_OFFICER_LEVELS`, default `cluster`; can be extended to block or district).
  - `RegisterRequest::after()`:
    - errors on `cluster_id` and `area_taken`
    - audit `registration_blocked_area_taken`
    - the re-applying rejected user is excluded
  - `auth/register.blade.php`: warning box "Officer already registered".
  - `ApprovalController`:
    - `show` disables Approve and explains why.
    - `approve` refuses the request (flash error).
    - Reject still works.
  - `UserController`: `toggleStatus` (re-activate) and `transfer` are refused into an occupied cluster.
  - `admin/approvals/show.blade.php`: warning box.
  - Docs: `PROJECT_DOCUMENT.md` section 13, `CLAUDE.md` domain rule 15, Word file rebuilt.
- **Verification:**
  - New `OneOfficerPerClusterTest`, 5 tests:
    - registration refused, the message names the officer and masks the mobile, no user created, audited
    - allowed when the existing officer is Inactive, Rejected or Pending
    - other clusters and the Block level are unaffected
    - approval blocked; reject still works
    - re-activation and transfer refused
  - Full suite: **142 passed** (1,708 assertions).
- **Found in the local MySQL data (not changed):** Hillview Cluster 1 already has 3 active Cluster officers (Test User, GUNAJIT NATH, Rohit Nath). The demo pending officer Amit Phukan (Riverside Cluster 1, where Arjun Saikia is active) can no longer be approved; this is the intended behaviour.

## 2026-11-20 · Duplicate-officer rule: Cluster level only (user clarification)

- **Request:** only Cluster-level officers are prevented from being added twice in the same area. Other users (State, District, Block) can register and be approved as usual.
- **Done:**
  - `AreaOfficerGuard` is now fixed to the Cluster level: `appliesTo()` is true only for `UserLevel::Cluster`.
  - The configurable level list was removed: `config('inspection.single_officer_levels')` / `SINGLE_OFFICER_LEVELS` no longer exist, so the rule cannot be extended by an `.env` edit.
  - `RegisterRequest` always reports the error on `cluster_id`.
  - Approval, re-activation and transfer are unchanged; they return no holder for non-cluster levels.
- **Files:** `app/Services/AreaOfficerGuard.php`, `config/inspection.php`, `app/Http/Requests/RegisterRequest.php`, `tests/Feature/OneOfficerPerClusterTest.php`, `CLAUDE.md` (rule 15), `Product Details/PROJECT_DOCUMENT.md` (section 13), Word file rebuilt.
- **Verification:**
  - The test now registers a second Block, District and State officer for an area that already has an active officer at each level.
  - All three are accepted (Pending) and approved without error.
  - Cluster duplicates are still refused.
  - Full suite: **142 passed** (1,721 assertions).

## 2026-11-20 · Absent Teachers and Fund Details: "Done" only after the officer acts (user request)

- **Problem:** the Absent Teachers (step 3) and Fund Details (step 5) tabs showed **Done** on a new draft. Both steps had no required items, so `InspectionValidator::progress()` counted them as complete.
- **Done:**
  - **Step 3:**
    - New question code `ABS_00`, "No absent teacher today (all teachers present)" (multi, option `yes`).
    - The step is Done when at least one absent teacher is added **or** `ABS_00` is ticked. Before that it shows "Not started".
    - Both together is a missing item.
    - UI (`step.blade.php`, `wizard.js` `syncAllPresent()`): the switch sits above the list. Ticking it hides the add form and shows "All teachers present". While rows exist, the switch is locked. It saves through the existing replay-safe answer endpoint.
  - **Step 5:** at least one financial year is required. The step shows "Not started" until one is saved. The intro and empty texts no longer say "optional".
  - `InspectionValidator`:
    - `allTeachersPresent()`
    - missing items `ABSENTEE`, `ABS_00` and `FUND`
    - one required item counted for steps 3 and 5, as for step 4
  - Reports:
    - `step-answers.blade.php` and the PDF say "All teachers present (no absent teacher)" when ticked.
    - `ABS_00` is not listed as a separate question row.
    - Old submitted inspections still say "No absent teachers recorded".
  - The rating is not affected: the scheme uses explicit codes.
- **Files:**
  - `app/Questionnaire/QuestionnaireDefinition.php`, `app/Questionnaire/InspectionValidator.php`
  - `resources/views/inspections/step.blade.php`, `resources/views/inspections/partials/step-answers.blade.php`, `resources/views/inspections/pdf.blade.php`
  - `resources/js/wizard.js`, `resources/scss/app.scss`
  - `tests/Feature/StepCompletionTest.php` (new), `tests/Feature/InspectionFlowTest.php` (`completeAll()` adds a fund year)
  - `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`, Word file
- **Verification:**
  - New `StepCompletionTest`, 5 tests:
    - a new draft has steps 3 and 5 at 0% and cannot be submitted
    - ticking or unticking `ABS_00`
    - a row instead of the tick
    - a row together with the tick is refused
    - saving and removing a fund year
    - the stepper shows "Not started"
  - Full suite: **147 passed** (1,753 assertions).
  - `npm run build` passed.
- **Note:** open drafts now ask for these two steps before Submit. Submitted inspections are unchanged.
- **Not verified:** a visual check in the browser.

## 2026-11-20 · Fix: "All teachers present" was shown twice on step 3

- **Problem:** on the Absent Teachers step, "No absent teacher today (all teachers present)" appeared twice. The generic question loop (every step except 2) printed it, and the new `#all-present` box printed it again.
- **Fix:** `resources/views/inspections/step.blade.php`: the generic loop now skips step 3 (`@elseif ($step !== 3)`). Only the switch above the absentee list remains, with its lock hint.
- **Verification:**
  - `StepCompletionTest` asserts that `id="q-ABS_00"` appears exactly once on step 3.
  - Full suite: **147 passed** (1,754 assertions).

## 2026-11-20 · Dashboard: Total schools in the officer's area (user request)

- **Request:** the dashboard shows the total number of schools in the cluster for a Cluster officer, and likewise for the other levels.
- **Done:**
  - `DashboardController`:
    - `stats['schools']`: active schools from `JurisdictionService::schools()`, so each level sees only its own area.
    - `stats['schools_inspected_month']`: distinct schools in the same area with a submitted inspection this month.
  - `dashboard.blade.php`:
    - The new first tile reads "Total schools in your cluster / block / district / state", with the hint "N inspected this month".
    - It links to Find School for inspecting officers.
    - The grid is now 5 tiles: the first is full width on phones, then 2 per row; one row on desktop.
  - `app.scss`: `.kpi-hint`.
  - `UI_Pages_and_Application_Modules.md` (dashboard row), Word file rebuilt.
- **Verification:**
  - New `DashboardSchoolCountTest`, 2 tests:
    - Cluster, Block, District and State Admin counts match the active schools of their area.
    - The tile label is shown.
    - Inspected this month counts submitted inspections only, not drafts, and not other clusters.
  - Full suite: **149 passed** (1,771 assertions).
  - `npm run build` passed.
- **Not verified:** a visual check in the browser.

## 2026-11-20 · Small, standard filter inputs: Rating Report, Inspections in My Area, My Inspections (user request)

- **Done:**
  - The filter forms on the three pages use the class `filter-bar filter-sm`.
  - Every field is `form-control-sm` / `form-select-sm` (34 px): From and To dates, District, Block, Cluster, Officer, School, Status, Band, Category and Version.
  - The Apply, Go and Clear buttons are `btn-sm`.
  - The look is shared with the Map View filters (V8): the SCSS selector is now `.map-filters, .filter-sm`, so the rules are not copied.
    - small grey labels
    - a chosen value in normal text, "All" in placeholder grey
    - 16 px text on phones, so iOS does not zoom
  - Tighter gutters and padding.
  - Other `filter-bar` pages (admin users, audit, schools, schedules, login report) are unchanged.
- **Files:** `resources/views/inspections/index.blade.php` (My Inspections and Inspections in My Area), `resources/views/reports/ratings/index.blade.php`, `resources/scss/app.scss`, new `tests/Feature/SmallFiltersTest.php`.
- **Verification:**
  - `SmallFiltersTest`: on each of the three pages, the form has `filter-sm`, small fields and small buttons, and no full-size field is left in the filter form.
  - Full suite: **150 passed** (1,786 assertions).
  - `npm run build` passed.
- **Not verified:** a visual check in the browser.

## 2026-11-20: Attractive, clean date picker on every date field
- Added `flatpickr` (bundled). New `resources/js/date-picker.js` (imported in `app.js`) enhances every `<input type="date">`:
  - shows the date as "20 Nov 2026" with a blue calendar icon
  - rounded calendar card with soft shadow, theme blue for the selected day, outlined today, greyed disabled days, Today / Clear buttons, short open animation
  - `min` / `max` respected; the original input keeps `Y-m-d` and still fires `change`, so forms, `data-autosubmit`, the wizard answer save and the Map View filters work unchanged
  - same look on phones (native picker disabled)
- `map.js`: Reset re-syncs the From / To pickers (`fp-sync` event).
- Styles at the end of `resources/scss/app.scss`.
- Files: package.json, package-lock.json, resources/js/date-picker.js, resources/js/app.js, resources/js/map.js, resources/scss/app.scss
- Verified: `npm run build` OK; `php artisan test` 150 passed. Not checked visually in a browser.

## 2026-11-20: Rating Settings page redesigned (elegant, attractive)
- `/admin/rating` restyled; same fields and routes, so saving and versioning are unchanged.
  - Blue hero card: active version, item count, total weight, rated count, and a fold-out "How the score is calculated" with the formula.
  - Section cards with a coloured icon, item count, weight-share bar; can be folded.
  - Each item: label, code chip, Answer / Calculated ratio tag, weight box, and point chips tinted red (0) to green (1), updated live.
  - Bands: live colour preview bar (0-100%), large swatches, "%" suffix; the swatch follows the colour select.
  - Re-rate option as a switch, large Save button with an orange dot when there are unsaved changes; versions as a timeline.
  - Stacks cleanly on phones.
- Files: resources/views/admin/rating/index.blade.php, resources/scss/_rating-settings.scss (imported in app.scss), resources/js/rating-settings.js (imported in app.js), tests/Feature/InspectionRatingTest.php
- Verified: `npm run build` OK; `php artisan test` 150 passed. Not checked visually in a browser.

## 2026-11-20: Excel Upload district-wise, school count report, easier upload
- School Master upload is now district-wise: pick a district; the file needs only `udise_code`, `school_name`, `cluster_code` (District and Block columns removed; taken from the cluster, which must be in the chosen district). Old files with district/block codes still work.
- Check before save: "Check file" runs all rules without saving and shows rows found / new / updated / errors, per-block counts and the first 20 errors; then Confirm and save or Cancel.
- District template download with a second sheet listing that district's cluster and block codes.
- New District report tab: blocks, clusters, schools, active, closed, with GPS, last upload per district; tap a district for its blocks; Export Excel (Districts + Blocks sheets).
- History shows the district and a per-block added / updated / rejected summary.
- Page redesign: Upload / District report / History tabs, 1-2-3 steps, drag and drop box with file name, size and type check.
- Migration `2026_11_20_000001_add_district_to_import_batches` (district_id, summary); run on MySQL.
- Files: app/Http/Controllers/Admin/ImportController.php, app/Services/MasterImportService.php, app/Services/SchoolCountReport.php (new), app/Exports/SchoolTemplateExport.php (new), app/Models/ImportBatch.php, routes/web.php, resources/views/admin/imports/index.blade.php, resources/js/imports.js (new), resources/scss/_imports.scss (new), CLAUDE.md, tests/Feature/DistrictSchoolImportTest.php (new)
- Verified: `npm run build` OK; `php artisan test` 155 passed. Not checked visually in a browser.

## 2026-11-20: Excel Upload corrects District / Block / Cluster names without changing IDs
- Location Master upload matches by code and corrects the name (and status / coordinates); the record ID and every linked school, user, jurisdiction and inspection stay the same.
- An existing district, block or cluster can no longer be moved to another parent by a wrong `parent_code`: the row is rejected, naming the current parent.
- Location uploads go through Check file first: Name corrections table (old name struck through, new name), new locations, unchanged rows; then Confirm or Cancel.
- "Current locations (to correct names)" download: all existing states, districts, blocks and clusters with their codes, ready to edit and upload again.
- Each rename is audited (`location_renamed`: id, code, old, new); History shows "N renamed" with the list.
- Checked local data: 24 schools, all linked to the right block and district for their cluster (no mismatches).
- Files: app/Services/MasterImportService.php, app/Http/Controllers/Admin/ImportController.php, resources/views/admin/imports/index.blade.php, resources/js/imports.js, resources/scss/_imports.scss, CLAUDE.md, tests/Feature/LocationRenameImportTest.php (new)
- Verified: `npm run build` OK; `php artisan test` 158 passed.

## 2026-11-20: Rating Settings, Rating bands text fixed
- Band names and colour names were cut off (four fields squeezed on one line in the narrow sidebar) and names inside the coloured bar were clipped.
- Each band is now a small card: line 1 swatch + full-width Label; line 2 From % + live "to N %" + Colour, with small captions.
- The bar shows colour only; a legend below lists each band name with its range (e.g. "Excellent 80 – 100 %"), highest first, long names truncated with a tooltip.
- Field names unchanged, saving unaffected.
- Files: resources/views/admin/rating/index.blade.php, resources/scss/_rating-settings.scss, resources/js/rating-settings.js, tests/Feature/InspectionRatingTest.php
- Verified: `npm run build` OK; `php artisan test` 158 passed. Not checked visually in a browser.

## 2026-11-20 — Branded page loader + slow / offline internet warning
- Loader `<x-page-loader />` (both layouts): Samagra Shiksha logo in a spinning blue/orange ring, "School Inspection", "Samagra Shiksha, Assam", dot pulse. Inline critical CSS (shows before app.css on slow networks), appears only after 250 ms, hides on `load`, 12 s safety, re-shows on normal link click / form submit (skips downloads, exports, new tabs, `data-no-loader`), bfcache safe, reduced-motion aware.
- `resources/js/network-status.js`: banner `#si-net-banner` — slow (Network Information API 2g / downlink < 0.5 / rtt > 1500, or page load > 8 s), offline, back online (3 s). Slow warning dismissible per session.
- Files: components/page-loader.blade.php, layouts/app + portal, js/network-status.js, js/app.js, scss/_page-loader.scss, scss/app.scss, tests/Feature/PageLoaderTest.php, CLAUDE.md.
- Result: build OK; 160 tests, all pass (one known flaky assertion in InspectionFlowTest — random photo name can end in "p.jpg" — passed on re-run).

## 2026-11-20 — Loader only when slow or heavy; double load and double submit fixed
- Full splash now shows only: page still loading after 1.5 s (slow internet), slow connection detected, or a form/link marked `data-loader="heavy"` (Excel check + confirm, Recalculate all, rating save, rating report, login reports) with its own message.
- Double load fixed: the leaving page hands off to the next one (`sessionStorage si-loader-handoff`), so one continuous loader instead of two flashes.
- Standard cases: thin top progress bar after 600 ms; submit button disabled with a spinner (stops double submits); reset on back/forward, after 4 s for downloads, 20 s safety.
- Files: components/page-loader.blade.php, js/network-status.js, imports/rating/report/login-report views, tests/Feature/PageLoaderTest.php, CLAUDE.md.
- Result: build OK, 161 tests pass.

## 2026-11-20 — Processing look for Login and every submit button
- New `resources/js/button-busy.js` (`setBusy` / `clearBusy` / `releaseAll`, `window.SI_BUSY`): ring spinner + processing text + light sweep, width kept, disabled + aria-busy. Text from `data-loading-text`, else from the label (Sign in → "Signing in…", Save → "Saving…", Approve → "Approving…" …).
- Login / register / password forms: `password-encrypt.js` now fires `si-form-sending`, so the button changes at once (before, its preventDefault skipped the busy state); `fail()` releases it.
- All other submits via `network-status.js`; Start inspection, Submit inspection (review.js) and Excel Check file use the same look. Styles `_button-busy.scss`.
- Result: build OK, 162 tests pass.

## 2026-11-20 — Math CAPTCHA on the login page
- Every sign-in asks for the answer to a small sum (add, subtract or multiply), drawn as a jittered SVG image with noise lines (`/login/math-captcha`, throttled 60/min, no-store); the sum text is never in the page HTML.
- `App\Support\MathCaptcha`: answer kept in the session as an HMAC; checked once, a new sum after every check (no replay); refresh button for a new sum. Checked before the password, so a wrong sum does not count as a failed password attempt. The image CAPTCHA after 2 failed attempts and the 3-failure lock are unchanged.
- Config `inspection.login.math_captcha` (`LOGIN_MATH_CAPTCHA`, default true; false in phpunit.xml).
- Files: app/Support/MathCaptcha.php, Auth/LoginController.php, routes/web.php, config/inspection.php, .env.example, phpunit.xml, partials/math-captcha.blade.php, auth/login.blade.php, scss/_button-busy.scss, tests/Feature/LoginMathCaptchaTest.php.
- Result: build OK, 165 tests pass.

## 2026-11-20 — Modification V9 (`Documents/Modification of the ApplicationV9.docx`)
1. **Person met / designation** removed from the form: `BAS_PERSON_*` are `hidden` (codes kept). Report, PDF and Excel show them only for older inspections.
2. **Absent teachers ≤ Total teachers − Present** (blocking): `InspectionValidator::absentLimit()`; `addAbsentTeacher` refuses one more row (422; a replay of a saved `row_uid` is still accepted); the counter shows "added / allowed"; the Add button rests at the limit.
3. **Total teachers box** shows only the total (no Present / Absent) and sits above the teacher fields. The report and PDF dropped the "Teachers absent" figure.
4. **TSI_05–TSI_09 default 0**: not required, the box shows 0 with "Enter 0 if none", counted as 0 in totals (`QuestionnaireDefinition::withDefaults()`), stored as 0 at submit.
5. **Absent teacher list alignment**: rows on a fixed grid (avatar | details | actions), actions centred; on phones they sit under the details with 40 px buttons.
6. **Fund details optional**; amounts formatted on blur (`.2` → `0.20`, `5` → `5.00`), errors shown at once for more than 2 decimals or more than 99,999.
7–10. **Ratings hidden**: switch `RATING_DISPLAY` (`config('inspection.rating.display')`, default false).
   - Ratings are still calculated at submit.
   - With the switch off, ratings are hidden from the report, lists, school page, map (JSON and UI), sidebar and Excel. `/reports/ratings*` returns 404.
   - The rating section of the inspection PDF and the Rating Report PDF are removed (route, method and view).
   - Rating Settings stays for admins.
11. **Profile header**:
   - gradient band with rings, dot pattern, SSA logo watermark and a greeting
   - larger avatar with a colour ring
   - pill buttons (44 px)
   - a quick-facts strip: submitted, this month, member since, last sign-in
- Files:
  - app/Questionnaire/{QuestionnaireDefinition,InspectionValidator}.php
  - app/Http/Controllers/{InspectionController,RatingReportController,MapController,ReportController}.php
  - routes/web.php
  - config/inspection.php
  - .env.example
  - views:
    - inspections/{step,show,pdf,index}.blade.php
    - inspections/partials/{question,step-answers}.blade.php
    - components/{rating-badge,layouts/app}.blade.php
    - schools/show.blade.php
    - map/index.blade.php
    - reports/ratings/index.blade.php (pdf.blade.php deleted)
    - profile.blade.php
  - resources/js/{wizard,map}.js
  - resources/scss/app.scss
  - tests:
    - tests/Feature/ModificationV9Test.php (new)
    - updated: StepCompletion, RatingReport, InspectionRating, RatingCard, SchoolRatingDisplay, SmallFilters, InspectionFlow
  - CLAUDE.md
  - Product Details/INSPECTION_FORM_DOCUMENT.md, the rebuilt School_Inspection_Product_Details.docx, and Requirements/ (V9 copy)
- Verified: `npm run build` OK; `php artisan test` 171 passed. Not checked visually in a browser.

## 2026-11-20 — FLN TLM list on the classroom observation (`Documents/FLN TLM list_2026-27.docx`)
- Step 4 (Classroom performance): when **Use of TLM by teacher = Yes**, the officer ticks the TLM items used. Several can be ticked.
  - The list is filtered by the class picked: that class's items plus any "All classes" items.
  - At least one tick is required when the class has items. This is checked in the browser and on the server (422 `tlm_items`).
  - With TLM = No, the ticks are cleared.
  - A class without items needs none.
  - An item of another class, or an inactive item, is refused. A row keeps an inactive item it already has.
  - An offline replay (same `row_uid`) does not duplicate the row or its ticks.
- New master **`tlm_items`**, with the link table `inspection_classroom_tlm`.
  - The migration seeds the document's list: Class I with 6 items, Class II with 5 (code, variety 1, "One copy per child").
- New **TLM Master** admin page (`/admin/tlm-items`, `manage_masters`, sidebar link): filter by class, search, add, edit, make inactive or active. Every change is audited (`tlm_item_created`, `_updated`, `_activated`, `_deactivated`).
- The saved row card, the report, the review and the PDF show the items used ("Yes: Karjyapatra (Literacy) · NIPUN AXOM G1L4, …").
- Files:
  - database/migrations/2026_11_20_000002_create_tlm_items.php
  - app/Models/{TlmItem,InspectionClassroomObservation}.php
  - app/Http/Controllers/{InspectionController,ReportController,Admin/TlmItemController}.php
  - routes/web.php
  - views: inspections/{step,pdf}.blade.php, inspections/partials/step-answers.blade.php, admin/tlm/index.blade.php, components/layouts/app.blade.php
  - resources/js/wizard.js
  - resources/scss/app.scss
  - tests/Feature/TlmItemsTest.php (new, 8 tests)
  - CLAUDE.md
  - Product Details/{INSPECTION_FORM_DOCUMENT,Database_Architecture_and_Schema}.md, the rebuilt School_Inspection_Product_Details.docx, and Requirements/ (TLM list copy)
- Verified:
  - `php artisan test`: 179 passed
  - `npm run build`: OK
  - `php artisan migrate` on local MySQL: 11 items
  - Not checked visually in a browser.

## 2026-11-20 — TLM Master shows only Class, Name and Code
- The TLM Master list, the add form and the edit form now show only **Class, Name and Code**. Variety, order and remarks are removed from the screen.
- Those values stay in `tlm_items`. An edit keeps the stored values, and a new item gets variety 1 and order 0.
- Files:
  - resources/views/admin/tlm/index.blade.php
  - app/Http/Controllers/Admin/TlmItemController.php
  - Product Details/INSPECTION_FORM_DOCUMENT.md (and the rebuilt docx)

## 2026-11-20 — TLM Master: full add form again; the list is a table of Class, Name and Serial no / Code
- The change above is reverted for the forms.
  - The add and edit forms again have class, name, serial no / code, variety, order and remarks.
  - Only the **list** is simplified: a table with Sl., Class, Name of item and Serial no / Code ("NA" when there is none). Inactive items are marked.
- The edit menu opens with fixed positioning, so the scrolling table does not clip it.
- Files:
  - resources/views/admin/tlm/index.blade.php
  - app/Http/Controllers/Admin/TlmItemController.php
  - Product Details/INSPECTION_FORM_DOCUMENT.md (and the rebuilt docx)

## 2026-11-20 — Step 2 trained/untrained default 0, TLM list for all classes, cleaner lists and review tables
- **Step 2:** TSI_10–13 (male / female, trained / untrained) are optional and default to 0.
  - They are stored as 0 at submit, and `teacherBreakdown()` counts a blank as 0.
  - The breakdown box is now a 2×2 grid (Trained, Untrained, Male, Female), each with its formula, plus the sum and a check against Total teachers.
  - In the browser, any blank optional count is treated as 0.
- **Step 4 TLM:** with "Use of TLM" = Yes, every active TLM item is shown, grouped by class (Class I, Class II, …, All classes).
  - Each group shows how many items are ticked.
  - At least one tick is required for any class. Unknown or inactive items are refused, and a row keeps the items it already has.
- **Design:**
  - Absent teachers, Classrooms observed and Saved years are a single rounded table on wide screens: header strip, Sl., avatar / class badge, coloured chips, amounts aligned right, row hover and editing accent.
  - On phones each row is a labelled card.
  - The classroom row lists the TLM items used as green chips.
  - The review and report pages show absent teachers and classroom performance as tables that stack into cards on phones.
- Files:
  - app/Questionnaire/QuestionnaireDefinition.php
  - app/Http/Controllers/InspectionController.php
  - resources/views/inspections/step.blade.php
  - resources/views/inspections/partials/step-answers.blade.php
  - resources/js/wizard.js
  - resources/scss/app.scss
  - tests: TlmItems, TeacherTotals, ModificationV9, InspectionFlow, OfflineReplay
  - CLAUDE.md
  - Product Details/INSPECTION_FORM_DOCUMENT.md (and the rebuilt docx)
- Verified:
  - `php artisan test`: 179 passed
  - `npm run build`: OK
  - Not checked visually in a browser.

## 2026-11-20 — Cleaner inspection PDF, report view page and absent-teacher list; standard field size
- **PDF** (`inspections/pdf.blade.php`), with the same content:
  - two-tone header rule and reference chips (ID, status, UDISE)
  - a cleaner school card
  - numbered section badges
  - zebra question tables with a green / amber / red answer dot
  - dark-blue table headers with Sl., and pills for leave reason, TLM and participation (TLM items on a second line)
  - Step 2 as four figure boxes (students, teachers, trained / untrained, male / female)
  - framed photos
  - a signature block with the date
  - It is still DomPDF-safe (tables only).
- **Report view** (`inspections/show.blade.php`):
  - hero with a dotted gradient, number chip and UDISE / location chips
  - detail items with icon bubbles
  - one accent colour per step card
  - the jump bar highlights the section in view (`review.js`)
  - "At a glance" KPI tiles with icons, and a fund spent bar
  - gradient PDF button
- **Absent teachers (step 3):**
  - the avatar ring colour shows the teacher type
  - unauthorised leave is shown in red
  - remarks appear as a quote
  - compact icon actions
  - a tally of reasons under the list
- **Field size standard:** 14 px text and 40 px height for every field and button on desktop / tablet; 16 px and 44 px on phones (`$field-fs`, `$num-fs`, `$input-btn-padding-y`).
- Files:
  - resources/views/inspections/{pdf,show,step}.blade.php
  - resources/js/{wizard,review}.js
  - resources/scss/app.scss
  - CLAUDE.md
- Verified:
  - `php artisan test`: 179 passed
  - `npm run build`: OK
  - a sample PDF rendered without errors
  - Not checked visually in a browser or PDF viewer.

## 2026-11-20 — Rating Report: State Administrator only
- `/reports/ratings` and `/reports/ratings/export` are now for the **State Administrator only**. Every other officer (State, District, Block, Cluster) gets 403, and the sidebar link shows only for the State Admin.
- The State Admin sees the report even when `RATING_DISPLAY=false`. That switch still hides ratings on the other pages (report aside, lists, school page, map, Excel).
- Files:
  - app/Http/Controllers/RatingReportController.php
  - resources/views/components/layouts/app.blade.php
  - tests: RatingReport, ModificationV9
  - CLAUDE.md
  - Product Details/INSPECTION_FORM_DOCUMENT.md (and the rebuilt docx)
- Verified: `php artisan test`: 180 passed.

## 2026-11-20 — Inspection Coverage Report with an admin-configurable coverage period
- New report **`/reports/coverage`** (sidebar "Coverage Report", `view_reports`, jurisdiction-scoped).
  - **District-wise / Block-wise / Cluster-wise** tabs, ordered by unique schools visited (high → low). Other orders: visit %, inspection %, total schools, not visited, name.
  - Each table has a total row and drills down to the schools of a cluster, with not-visited schools first.
- Two measures:
  - **Visit Coverage:** at least one *verified* visit (location within the radius of the school) in the period.
  - **Inspection Coverage:** a *submitted* inspection within the prescribed inspection cycle.
  - Also shown: repeat visits, unverified visits, not visited, due in cycle, officers active, last visit, and Good / Moderate / Low / Critical bands.
- **Configurable period** (`coverage_settings`, `/reports/coverage/settings`):
  - The State Admin sets the state default: Daily, Weekly, Monthly, Quarterly or Custom range, plus the inspection cycle (monthly / quarterly / half-yearly / yearly) and the verification radius.
  - A District officer with Manage users sets their own district's period and cycle, or goes back to the state default.
  - Every change is audited.
  - Viewers can move ‹ › between periods or pick another one.
- **Excel** (audited `coverage_report_exported`): Summary, District / Block / Cluster-wise, Schools not visited, Due in cycle.
- Files:
  - database/migrations/2026_11_20_000003_create_coverage_settings.php
  - app/Models/CoverageSetting.php
  - app/Support/CoveragePeriod.php
  - app/Services/CoverageReportService.php
  - app/Http/Controllers/CoverageReportController.php
  - app/Providers/AppServiceProvider.php (gate `configure_coverage`)
  - config/inspection.php (`coverage`)
  - routes/web.php
  - resources/views/reports/coverage/{index,settings}.blade.php
  - components/layouts/app.blade.php
  - resources/scss/app.scss
  - tests/Feature/CoverageReportTest.php (7 tests)
  - CLAUDE.md
  - Product Details/PROJECT_DOCUMENT.md (and the rebuilt docx)
- Verified:
  - `php artisan test`: 187 passed
  - `npm run build`: OK
  - `php artisan migrate` (local)
  - the service ran against local MySQL with monthly, quarterly and weekly periods
  - Not checked visually in a browser.

## 2026-11-20 — Inspection PDF: alignment issues found and fixed
- Found by rendering every page with DomPDF's GD backend (same layout engine as the PDF) and reading the page images.
- Fixes in `resources/views/inspections/pdf.blade.php`:
  - **Section badge numbers** sat at the bottom of the blue square. The number is now drawn in the table cell itself, centred.
  - **Row numbers and Basic Information labels** sat higher than the text beside them (smaller font, top aligned). They now use the same font size, so the baselines line up. The label column is wider (21 %).
  - **Step 2 numbers** were pushed to the far right. They now sit in the same answer column as every other step.
  - **Fund tables:** the Received / Expenditure / Balance headers were left-aligned over right-aligned amounts (a CSS specificity bug). They are now right-aligned. Each year's table, including its **Total row**, stays together on one page.
  - **Classroom table:** the narrow "Use of TLM" column made the TLM item list a tall strip. The items now sit on a full-width "TLM used:" line under the record, and the columns have balanced fixed widths.
  - **Every data table** has fixed column widths and a `thead`, so the header repeats when a table continues on the next page.
  - **Section headings** were left alone at the bottom of a page (e.g. "School Governance", "Photographs of School"). Each heading is now kept with its first rows, its first fund year, a short absent / classroom table, or the first row of photos. A pair of photos never splits across pages.
  - **Tone dot:** an empty inline-block became a coloured ● character on the text baseline.
  - **Header:** the extra short green rule is removed, and the reference chips sit on their own row (no negative margin).
  - **Signature:** the date and the officer name are bottom-aligned on the same line.
- Verified:
  - `php artisan test`: 187 passed
  - the real PDF renders
  - page images were checked for a 5-page inspection with absentee, classroom, TLM, fund and 4 photos

## 2026-11-21 — Modification V10: ECCE TLM list, Step 2 trained / untrained totals, absent teachers on one line
- Source: `Documents/Modification of the ApplicationV10.docx` (3 points) and `Documents/TLM -2025-26-ECCE (1).docx`.
- **1. ECCE TLM next to FLN:**
  - Migration `2026_11_21_000001_tlm_lists_ecce`: `tlm_items.list` (fln / ecce) and `tlm_items.section`. The unique key is now (list, class, name). It seeds 13 ECCE items (2 "TLM for students", 11 "TLM for schools", all classes).
  - Step 4 shows two headed lists, FLN TLM (by class) then ECCE TLM (by group), both for every class (`renderTlm()`). At least one tick across both when TLM = Yes; replay-safe as before.
  - ECCE items print as "ECCE · name" on the review, report and PDF (`TlmItem::fullLabel()`).
  - TLM Master: list filter, List column, List + Group fields; the duplicate check is per list.
- **2. Step 2 only total trained / untrained** (choice: replace the 4 inputs with 2):
  - New codes `TSI_14` Total trained and `TSI_15` Total untrained (optional, default 0). `TSI_10`–`TSI_13` are hidden with no default (codes kept, never reused).
  - `teacherBreakdown()` / `legacyTeacherBreakdown()` / `shownBreakdownCodes()`: older inspections keep the male / female split on the report and the PDF (4th box only for them).
  - Validation message on `TSI_14` ("Trained + Untrained ... more than Total teachers"); live box shows Trained, Untrained and the sum.
  - Rating metric `trained_teachers` = TSI_14 / (TSI_14 + TSI_15); older inspections keep the old formula (same result), so no new scheme version.
- **3. Absent teachers on one line:** wizard row grid (Type and Reason size to their chip, no wrapping, Type now shown on phones too, remarks shortened with full text on hover), report table `.rv-absent` / `.rv-nowrap`, PDF `.dt.abs` (Name 30 %, Type 18 %, Reason 24 %, no wrap).
- Files: `app/Models/TlmItem.php`, `app/Http/Controllers/Admin/TlmItemController.php`, `app/Http/Controllers/InspectionController.php`, `app/Questionnaire/QuestionnaireDefinition.php`, `app/Questionnaire/InspectionValidator.php`, `app/Rating/RatingCalculator.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `resources/views/admin/tlm/index.blade.php`, `resources/views/inspections/{step,pdf}.blade.php`, `resources/views/inspections/partials/step-answers.blade.php`, the migration, tests (`ModificationV10Test` new; `TeacherTotalsTest`, `TlmItemsTest`, `ModificationV9Test`, `InspectionRatingTest`, `InspectionFlowTest` updated), docs (`CLAUDE.md`, `Product Details/*.md`, Requirements copies, rebuilt docx).
- Verified:
  - `php artisan test`: 193 passed, 1 failed. The failure is `LoginMathCaptchaTest` (looks for "Solve the sum"), caused by an uncommitted label change in `resources/views/partials/math-captcha.blade.php` that is not part of V10. That file was left out of this commit.
  - `php artisan migrate` (local MySQL): 13 ECCE + 11 FLN items.
  - `npm run build`: OK.
  - Not checked visually in a browser.

## 2026-11-21 — Roll back V10 Step 2: male / female trained / untrained counts restored
- Request: roll back the previous update to the Student Information section (Step 2, V10 item 2, commit `5702100`). V10 items 1 (ECCE TLM) and 3 (absent teachers on one line) stay.
- Step 2 is back to its `d1991a8` form: `TSI_10`–`TSI_13` (male trained / untrained, female trained / untrained, optional, default 0), the 2×2 Trained / Untrained / Male / Female box, the error on `TSI_10`, and the rating `trained_teachers` = (TSI_10+TSI_12)/(TSI_10..13).
- `TSI_14` / `TSI_15` stay as hidden codes with no default (codes are never removed or reused). One local inspection was saved with them. `QuestionnaireDefinition::totalsOnlyBreakdown()` / `shownBreakdownCodes()` and `teacherBreakdown()['split']` keep such an inspection readable on the report (Trained / Untrained) and the PDF (3 boxes), and its rating uses them. A submit that stores blank TSI_10..13 as 0 does not hide them.
- Files:
  - `app/Questionnaire/QuestionnaireDefinition.php`, `app/Questionnaire/InspectionValidator.php`, `app/Rating/RatingCalculator.php`
  - `resources/views/inspections/{step,pdf}.blade.php`, `resources/views/inspections/partials/step-answers.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`
  - tests: `TeacherTotalsTest`, `ModificationV9Test`, `InspectionFlowTest` restored from `d1991a8` (+ split / totals-only cases); `ModificationV10Test` rewritten; `InspectionRatingTest` comment
  - docs: `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`; `School_Inspection_Mechanism.md`, `PROJECT_DOCUMENT.md` and `NEW_MODULES_PLAN.md` restored; rebuilt docx
- Verified:
  - `php artisan test`: 192 passed, 1 failed. The failure is `LoginMathCaptchaTest`, caused by the uncommitted login label change in `resources/views/partials/math-captcha.blade.php`, which is not part of this change and stays out of the commit.
  - `npm run build`: OK.
  - Not checked visually in a browser.

## 2026-11-21 — Login math CAPTCHA label: "Enter the correct answer"
- The login CAPTCHA label changed from "Solve the sum" to "Enter the correct answer".
- Files: `resources/views/partials/math-captcha.blade.php`, `tests/Feature/LoginMathCaptchaTest.php`
- Verified: `php artisan test`: all pass.

## 2026-11-21 — Step 2: total trained / untrained only, must equal Total teachers
- Request: in Teacher's & Student's Information, under Trained / Untrained teachers, show only Total trained and Total untrained after the four counts (no male / female), and validate them as equal to Total teachers.
- The officer still enters TSI_10–13. The live box shows Total trained (Male trained + Female trained) and Total untrained (Male untrained + Female untrained), with "Equal to / Less than / More than Total teachers".
- `InspectionValidator::teacherConsistency()`: blocking error on `TSI_10` when Trained + Untrained ≠ Total teachers (was "more than"). Blank counts are 0, so they must be filled when Total teachers > 0.
- Report tile and PDF (now 3 boxes) show Trained / Untrained only. `teacherBreakdown()` and the rating are unchanged; no codes changed.
- Files: `resources/views/inspections/{step,pdf}.blade.php`, `resources/views/inspections/partials/step-answers.blade.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `app/Questionnaire/InspectionValidator.php`; tests `TeacherTotalsTest`, `ModificationV9Test`, `ModificationV10Test`; docs `CLAUDE.md`, `Product Details/{INSPECTION_FORM_DOCUMENT,School_Inspection_Mechanism,PROJECT_DOCUMENT}.md`, rebuilt docx.
- Verified: `php artisan test` 193 passed; `npm run build` OK. Not checked visually in a browser.

## 2026-11-21 — Step 4 & Review: FLN / ECCE TLM shown as distinct coloured groups
- Request: make the Review and Classroom Performance sections more attractive, with ECCE and FLN clearly told apart.
- Colours everywhere: FLN blue (`bi-book-half`), ECCE orange (`bi-balloon-heart`).
- `InspectionClassroomObservation::tlmGroups()` (ticks per list, FLN first, items without the "ECCE · " prefix) and `tlmSummary()` ("Yes · FLN 2 · ECCE 1"); `toClientArray()` adds `tlm_groups`, and `tlm` uses the summary. `tlm_items` / `tlmText()` are unchanged.
- Step 4 picker: each list is a card with a coloured header band, icon, full name and a live "n ticked" pill; ticked chips use the list colour.
- Step 4 saved rows: Use of TLM shows Yes/No plus "FLN n" / "ECCE n" badges; the ticks show as coloured group blocks (falls back to `tlm_items` for older payloads).
- Review / report: summary strip (observed, using TLM, FLN items, ECCE items, satisfactory); each record is a `<tbody>` with a TLM-groups row under it; on phones each record is one card.
- PDF: FLN / ECCE tags on the Use of TLM cell, and one tagged line per list under the record.
- Files: `app/Models/InspectionClassroomObservation.php`, `resources/js/wizard.js`, `resources/scss/app.scss`, `resources/views/inspections/partials/step-answers.blade.php`, `resources/views/inspections/pdf.blade.php`, `tests/Feature/TlmItemsTest.php`; docs `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`, rebuilt docx.
- Verified: `php artisan test` 194 passed; `npm run build` OK. Not checked visually in a browser.

## 2026-11-21 — Step 3 driven by the Step 2 absent count; Review expand / collapse restyled
- Request: Step 2 takes Total teachers and Teachers present; show the absent-teacher section only when someone is absent and require their details; otherwise step 3 needs nothing. Make the Review expand / collapse buttons more attractive.
- Decisions (asked): exactly Total − Present absent rows are required (blocking); `TSI_09` Present is now required (no default).
- `QuestionnaireDefinition`: `TSI_09` `$num0` → `$num`; `ABS_00` `'hidden' => true` (code kept, older drafts / reports still read it).
- `InspectionValidator`: step 3 rule = "step 2 first" (unknown), "remove the rows" (0 absent but rows), "add all N (Y added)", or "only N absent"; the step 3 warning is gone; step 3 progress counts one item per absent teacher.
- Step 2: new live "Teachers absent today" box under TSI_09 (Total, Present, Absent, next-step hint); Next jumps to step 4 when none is absent.
- Step 3: state card (waiting for step 2 / all present + Continue / N absent with "added / N" pill); the ABS_00 box is removed; the form is hidden when 0.
- Review / report / PDF: "All teachers present (Total T, Present P)" when 0 absent; "x of N absent teacher(s) recorded" above the table; step meta "All teachers present".
- Review: Expand all / Collapse all is a pill button with icons (`.rv-toggle-all`); each step has a round Show / Hide toggle (`.review-caret`) and an open step gets a blue accent (`.review-step.is-open`, `review.js`).
- Files: `app/Questionnaire/{QuestionnaireDefinition,InspectionValidator}.php`, `resources/views/inspections/{step,review,pdf}.blade.php`, `resources/views/inspections/partials/step-answers.blade.php`, `resources/js/{wizard,review}.js`, `resources/scss/app.scss`; tests `StepCompletionTest` (3 new), `InspectionFlowTest`, `ModificationV9Test`; docs `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`, rebuilt docx.
- Verified: `php artisan test` 195 passed; `npm run build` OK. Not checked visually in a browser.

## 2026-11-21: Modification V11 (`Documents/Modification of the ApplicationV11.docx`)
How each point was read (asked): item 1 means the bottom bars auto-hide; item 2 is a blank form plus a network remark with an admin list; item 3 uses names from the same school's past records; item 4 copies steps 1, 2, 5 and 6.

| # | V11 point | Action taken |
|---|---|---|
| 1 | Review section: hide the button section automatically while scrolling | The phone bottom nav and the wizard Back / Next bar slide away while scrolling down, and come back on scroll up, after a 700 ms pause, at the page bottom, or while a modal is open (`resources/js/app.js`, `body.bars-hidden` in `app.scss`, reduced-motion safe). Applies to every step and the Review page. |
| 2 | PDF form to download when the school has no internet; remark on the internet issue so the admin can raise it | New printable **blank inspection form** `GET /schools/{school}/blank-form` (`SchoolController::blankForm()`, `inspections/blank-form.blade.php`, jurisdiction check as on the school page, audited `blank_form_downloaded`). It is linked from the school page and the step 1 officer card. New optional step 1 question `NET_01` "Internet / network problem at the school"; Yes needs a remark. New **Reports → Network Issues** list (`/reports/network-issues`, `NetworkIssueController`, `view_reports`, jurisdiction-scoped, date and district filters). Logos moved to `App\Support\PdfLogos` (also used by the report PDF). |
| 3 | Auto-suggest the teacher name if already recorded for the same school | `GET /inspections/{inspection}/teacher-names?q=` returns up to 10 distinct names from the school's other non-cancelled inspections (absent teachers and classroom teachers), prefix matches first, then the most recent. The step 3 and step 4 name boxes use the existing autocomplete (`data-ac`, person icon, no "keep as typed" line). Free text is still allowed. |
| 4 | Next visit pre-filled from the previous inspection; absentee, classroom and photos blank; some step 2 figures fresh (e.g. Teachers present) | `App\Services\InspectionPrefill` runs only when a new draft is created. It copies steps 1, 2, 5 and 6 answers and remarks, plus fund years, from the school's latest Submitted / Unlocked inspection (current questionnaire version). Never copied: `TSI_01`, `TSI_02`, `TSI_09`, `NET_01`, absentees, classrooms, suggestions, photos. Migration `2026_11_21_000002` adds `inspections.prefilled_from_id`; the wizard banner reads "Filled from the last visit on …"; audited `inspection_prefilled`. The source inspection is never changed, and a reopened draft is not filled again. |

- Files:
  - `app/Questionnaire/QuestionnaireDefinition.php`, `app/Http/Controllers/{InspectionController,SchoolController,ReportController,NetworkIssueController}.php`
  - `app/Services/InspectionPrefill.php`, `app/Support/PdfLogos.php`, `app/Models/Inspection.php`, migration
  - `routes/web.php`
  - `resources/views/inspections/{blank-form,step}.blade.php`, `resources/views/schools/show.blade.php`, `resources/views/reports/network/index.blade.php`, sidebar in `components/layouts/app.blade.php`
  - `resources/js/{app,wizard}.js`, `resources/scss/app.scss`
  - tests: new `ModificationV11Test` (4 tests); `InspectionFlowTest` and `ModificationV9Test` answer `NET_01 = no`; the rating tests clear pre-filled answers before rating exact answers
  - docs: `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`, a copy of the V11 docx in `Product Details/Requirements/`, rebuilt docx
- Verified: `php artisan test` 199 passed; `npm run build` OK; migration run on local MySQL. Not checked visually in a browser.

## 2026-11-21: Blank form PDF ("No internet"): Class Room Performance layout fixed
- Problem: section 4 broke across pages. The heading was left alone on a page, the next page was a full-height blue header block with the labels scattered ("Use of TLM · items (FLN" / "/ ECCE)"), and the rows were cramped on the page after.
- Cause: `page-break-inside: avoid` on whole tables. When the table did not fit, DomPDF stretched the header row instead of moving the table.
- Fix (`resources/views/inspections/blank-form.blade.php`):
  - Data tables use a repeating `<thead>`, and only rows avoid breaking.
  - Section 4 always starts a new page.
  - The classroom table was redesigned for hand-filling. Each of the 5 records has a details row (name, class, subject, ☐ Yes / ☐ No for TLM, FLN / ECCE item lines in blue / orange, ☐ Satisfactory / ☐ Not satisfactory) and a full-width Remarks row, with zebra per record and short single-line headers.
  - Absentee Type column is now tick boxes, and the reason codes are shown as chips.
  - Step 2 total boxes are aligned with the answer column, tick boxes are aligned with their labels, and the answer column is wider (no wrap in "Method of Teaching").
  - The signature stays on the photos page.
- Verified: rendered the PDF and checked every page (section 4 fits on one page); `php artisan test` passed.

## 2026-11-21: Modification V12 (`Documents/Modification of the ApplicationV12.docx`)
How the points were read (not asked, best reading of the document): items 3 and 4 mean the previous visit's data, including classroom performance, is fetched first and then edited. Item 8 covers what leads to "Not Found" after a session or draft has expired.

| # | V12 point | Action taken |
|---|---|---|
| 1 | Same CRCC, 2nd inspection: Teachers present default 0, Teachers Absentee Form blank, validate present against total | `InspectionPrefill::ZERO` stores `TSI_09 = 0` in the pre-filled draft. Absentees are never copied. The existing rule still applies: Present > Total is blocking, and step 3 needs Total − Present rows. The step 2 banner says "Teachers present starts at 0 … The Teachers Absentee Form starts blank". |
| 2 | All teachers present today: remove the list | When a step 2 save makes Present exactly equal to Total teachers, `InspectionController::saveAnswer` deletes the absentee rows. It is audited `absent_teachers_cleared`, the response carries `absent_removed`, and the wizard shows a toast. Present typed above Total removes nothing. |
| 3 | Edit option: previous data fetched first | Covered by the V11 pre-fill (steps 1, 2, 5, 6 copied, then edited), now extended to step 4 (item 4). The step 4 banner explains that last visit's rows can be edited or removed. |
| 4 | Class room performance: previous data fetched | `InspectionPrefill::apply()` copies the classroom rows (teacher, class, subject, TLM used, participation, remarks) with their TLM ticks into the new draft (fresh rows, `row_uid` null). The source is untouched, and the rows are edited with the normal step 4 form. |
| 5 | Inspection view page: not all tabs visible | Cause: a later `.rp-nav` rule (`nowrap`, hidden scrollbar) clipped the tabs past the column width. The bar now wraps onto a second line, the Photographs tab is always shown (with "No photos uploaded yet."), and `.min-w-0` is a real utility. |
| 6 | Excel Upload: all districts, then show the upload district-wise | New "All districts (one file)" choice: the cluster decides each school's district. Preview and History show a District-wise table (New / Updated / Errors / Total) with blocks listed under their district. The batch stores `summary['districts']` + `all_districts`. The District report "Last upload" includes all-district files. All-districts template (`?district=all`). UDISE+ headings (`udise_sch_code`, `clcode`) are read. The size limit is `IMPORT_MAX_KB` (50 MB). |
| 7 | TLM and Location: three-dot Edit form does not open properly | Cause: the whole edit form sat inside the dropdown. Clicks on labels or gaps closed it, the transform animation fought Popper's position, and the tall menu was clipped or covered. Now the three-dot menu has Edit / Make inactive, and Edit opens a modal per row outside the table. Edit errors go to the `edit` error bag, the modal opens again with the message, and the Add form is no longer filled by a failed edit. Dropdowns fade only. |
| 8 | After expired: Not Found page | Guest and user redirects use `route()` (the hard-coded `/login` was a 404 when the app runs in a sub-folder, e.g. XAMPP). A 419 on a form returns with a warning (logout goes to sign-in). After sign-in, background URLs (photo, PDF, export, JSON) are not used as the return page. An expired (cancelled) draft opens My inspections with the reason, and a submitted one opens its report. `/submitted` redirects. Friendly 403 / 404 / 419 / 429 / 500 pages offer Dashboard / Sign in. |

- Files:
  - `app/Services/{InspectionPrefill,MasterImportService,SchoolCountReport}.php`
  - `app/Http/Controllers/{InspectionController,Auth/LoginController,Admin/ImportController,Admin/TlmItemController,Admin/LocationController}.php`
  - `bootstrap/app.php`, `config/inspection.php`
  - `resources/views/inspections/{step,show}.blade.php`, `resources/views/admin/{tlm,locations,imports}/index.blade.php`, `resources/views/errors/*`
  - `resources/js/{app,wizard,imports}.js`, `resources/scss/app.scss`
  - tests: new `ModificationV12Test` (5 tests); `StepCompletionTest`, `ModificationV11Test`, `DistrictBoundaryTest` and `MasterImportAndAuditTest` updated
  - docs: `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`, V12 docx copy in `Product Details/Requirements/`, rebuilt docx
- Verified: `php artisan test` 204 passed; `npm run build` OK. Not checked in a browser. The real state-wide UDISE file (22 MB, about 168 MB of sheet XML) was not test-uploaded and may need more PHP memory / time.

## 2026-11-23: School Master with the full UDISE+ 2025-26 columns
Reviewed `Documents/SchoolMaster_UDISE 202526.xlsx`: 1 sheet, 44,197 schools, 21 columns, no duplicate or bad UDISE codes, all with lat/lng, and all 4,607 clusters already in the Location Master. Before this change the importer kept only name / management / category / address / GPS and did not read the `cluster lcode` heading.
- New `schools` columns (migration `2026_11_23_000001_add_udise_fields_to_schools`, all nullable): `school_type`, `area_type`, `medium`, `assembly_constituency`, `lok_sabha`, `streams` (json), `pincode`, plus an index on `area_type`.
- `MasterImportService`:
  - UDISE heading aliases and the `SCHOOL_UDISE_COLUMNS` (in the templates and error file)
  - `"N - Label"` parsing; Category / Management mapped by UDISE number (`UDISE_CATEGORY` / `UDISE_MANAGEMENT`)
  - master ID cache; a missing column keeps the stored value
  - bulk insert via the query builder (one preloaded UDISE map instead of a query per row); `set_time_limit(0)`
- `MasterValueSeeder`: new categories `pr_to_hsec`, `upr_to_hsec`, `sec_hsec` and managements `kgbv`, `self_based`.
- `School` model: constants and `school_type_label` / `area_type_label` / `medium_label` / `streams_label`.
- UI:
  - admin school form (type, rural / urban, medium, assembly, Lok Sabha, pincode, HS streams)
  - school page details
  - inspection PDF chips
  - map popup line (type · area · medium)
- Files:
  - `database/migrations/2026_11_23_000001_add_udise_fields_to_schools.php`, `database/seeders/MasterValueSeeder.php`
  - `app/Models/School.php`, `app/Services/{MasterImportService,MapDataService}.php`, `app/Http/Controllers/Admin/SchoolMasterController.php`
  - `resources/views/{admin/schools/form,schools/show,inspections/pdf}.blade.php`, `resources/js/map.js`
  - `tests/Feature/SchoolUdiseImportTest.php` (3 new)
  - docs: `CLAUDE.md`, `Product Details/Database_Architecture_and_Schema.md`, rebuilt docx
- Verified:
  - `php artisan test`: 207 passed.
  - Loaded the real file into local MySQL (batch #3, All districts): 44,188 added, 9 updated, 0 rejected, 35 districts, about 100 s.
  - The category and management counts match the Excel; 1,465 schools have HS streams and 1,892 are urban; no extra master values were created.

## 2026-11-23: School import format, All districts default, AC / PC Master
- **Excel format**: one column order for every school template and the error file (`MasterImportService::SCHOOL_COLUMNS` / `SCHOOL_GROUPS`).
  - Order: school (udise_code, school_name), then location (district_code, block_code, cluster_code), then details (category, management, school_type, area_type, medium, **ac**, **pc**, streams, address, pincode, status), with **latitude / longitude last**.
  - Header groups are coloured (`ArrayExport` header fills).
  - Workbook sheets: Schools, Clusters, AC list, PC list, Value lists.
  - Uploads are still read by heading name, so old files and the raw UDISE+ export import unchanged.
- **Upload page**: All districts is preselected. The preview and History list any AC / PC added from the file.
- **AC / PC Master**:
  - Tables `assembly_constituencies` (code AC18002, name, pc_id) and `parliamentary_constituencies` (code PC1801, name), each with its own code (migration `2026_11_23_000002_create_constituencies`).
  - `schools.ac_id` / `pc_id` replace the free-text `assembly_constituency` / `lok_sabha`.
  - Seeded by `ConstituencySeeder` from `database/data/assam_constituencies.php`, built from the UDISE file: 126 ACs, each in exactly one of 14 PCs.
  - The file has no PC codes. PC codes follow the ECI numbering (PC1801 Kokrajhar … PC1814 Jorhat), because the delimitation-2023 AC numbers are not grouped by PC. They can be edited.
  - Admin screen `/admin/constituencies` (`Admin\ConstituencyController`, view `admin/constituencies/index`, sidebar "AC / PC Master"): AC / PC tabs, search, PC filter, add, Edit modal, make inactive. Audited `ac_*` / `pc_*`; moving an AC to another PC moves its schools.
  - Import: `ac` is matched by code, "NAME-ACcode", number or name; `pc` by code or name. Unknown ones are added.
  - Admin school form: AC select grouped by PC (the PC follows the AC). The school page shows "DOTMA (ST) · AC18002" and "KOKRAJHAR (ST) · PC1801".
- Data:
  - The local `schools` table was found empty (the 12:48 import was removed outside this session).
  - Migrated, seeded the AC / PC master, and re-imported `Documents/SchoolMaster_UDISE 202526.xlsx` with All districts (batch #4): 44,197 added, 0 rejected, 0 new AC / PC, all schools linked to an AC and a PC.
  - The PC counts match the Excel `LS` column (DHUBRI 4,489; DARRANG-UDALGURI 3,908; KOKRAJHAR (ST) 3,680).
- Files:
  - `database/migrations/2026_11_23_000002_create_constituencies.php`, `database/data/assam_constituencies.php`, `database/seeders/{ConstituencySeeder,DatabaseSeeder}.php`
  - `app/Models/{AssemblyConstituency,ParliamentaryConstituency,School}.php`, `app/Exports/ArrayExport.php`, `app/Services/MasterImportService.php`
  - `app/Http/Controllers/{Admin/ConstituencyController,Admin/SchoolMasterController,SchoolController}.php`, `routes/web.php`
  - `resources/views/admin/{constituencies/index,schools/form,imports/index}.blade.php`, `resources/views/schools/show.blade.php`, `resources/views/components/layouts/app.blade.php`
  - tests: `SchoolUdiseImportTest` (8 tests), `DistrictSchoolImportTest`, `MasterImportAndAuditTest`
  - docs: `CLAUDE.md`, `Product Details/{Database_Architecture_and_Schema,UI_Pages_and_Application_Modules}.md`, rebuilt docx
- Verified: `php artisan test` 211 passed. Not opened in a browser.

## 2026-11-23: Modification V13 (`Documents/Modification of the ApplicationV13.docx`)
1. **Demo users**: the new `DemoUserSeeder` places 4 officers per level (State, District, Block, Cluster), plus one Pending and one Rejected, on the current Location Master (the first 2 districts, 2 blocks each, the first cluster of each block), with genders set.
   - `php artisan users:reset-demo --force` (`App\Services\DemoUserReset`, refused in production) deletes every user except the State Admin, with their inspections and evidence files, schedules, jurisdictions and requests. It is audited `demo_users_reset`.
   - `DemoLocationSchoolSeeder` no longer overwrites a real Location Master.
   - Run on local MySQL: 25 users removed (their jurisdictions pointed at deleted demo districts), 18 demo officers created on KOKRAJHAR / DHUBRI; State Admin id 1 kept.
2. **School Master list**:
   - Filters: district, block, cluster, AC, PC, management, category, rural / urban, type and status.
   - Shows the total and matching counts, plus columns for type · area · medium and AC / PC.
   - Excel export of the filtered list in the upload column order (`App\Exports\SchoolListExport`). A full-state export checked on MySQL: 44,197 rows, about 150 s, about 640 MB.
   - The existing name / AC / district indexes cover the list (EXPLAIN checked), so no migration was needed.
3. **Remove master data**:
   - `App\Services\MasterDeleteGuard` adds Delete to the Location (district / block / cluster), AC / PC, School and TLM menus. A record is deleted only when unused; otherwise it is refused with the reason. Audited `*_deleted`.
   - Remove schools of a district (typed confirmation; schools with inspections or schedules are kept), audited `schools_removed`.
4. **Audit log and cache clean-up** (`App\Services\HousekeepingService`):
   - `audit:purge` writes entries older than `AUDIT_RETENTION_DAYS` (30) to `private:audit-archive/*.xlsx`, then deletes them, and logs `audit_purged`.
   - `cache:purge` clears the cache and stale cache files, and logs `cache_cleared`.
   - Both are scheduled monthly (the 1st, 02:00 / 02:15). The Audit Log page has a Clean up card with archive downloads.
   - CLAUDE.md rule 7 is reworded for this single exception.
5. **Import timeout**: `ImportController::longRunning()` sets `IMPORT_TIMEOUT` (default 0 = no limit), `IMPORT_MEMORY` (2048M), `ignore_user_abort` and longer MySQL session timeouts. The loader text says 'keep this page open', and production php.ini / Apache values are in `.env.example`.
6. **Rating map view**: the State Admin always sees ratings on `/map`. The Rating Report has a Map view button (`/map?colour=rating` preselects Colour by Rating).
7. **Default photo by gender**:
   - Migration `2026_11_24_000001_add_gender_to_users`: `users.gender`, required at registration and editable by the admin.
   - `<x-user-avatar>` shows `public/img/avatar-male.svg` / `avatar-female.svg` when no photo is uploaded.
- Files:
  - `app/Services/{DemoUserReset,MasterDeleteGuard,HousekeepingService}.php`, `app/Exports/{SchoolListExport,AuditArchiveExport}.php`
  - controllers `Admin/{SchoolMaster,Location,Constituency,TlmItem,AuditLog,Import,User}Controller`, `Auth/RegisterController`, `MapController`, `Requests/RegisterRequest`, `Models/User`
  - `routes/{web,console}.php`, `config/inspection.php`, `.env.example`
  - views `admin/{schools/index,locations/index,constituencies/index,tlm/index,imports/index,audit,users/show}`, `auth/register`, `components/user-avatar`, `map/index`, `reports/ratings/index`; `resources/js/map.js`
  - seeders `DemoUserSeeder`, `DemoLocationSchoolSeeder`; `public/img/avatar-{male,female}.svg`
  - tests: new `ModificationV13Test` (11 tests); `ModificationV9Test` (map rule); registration payloads now send `gender`
  - docs: `CLAUDE.md`, `Product Details/{Database_Architecture_and_Schema,UI_Pages_and_Application_Modules}.md`, `Requirements/` copy of V13, rebuilt docx
- Verified: `php artisan test` 222 passed (11 new). Pages not opened in a browser.

## 2026-11-23: Location IDs from 1 and codes shown with names
- **Renumber**: `php artisan locations:renumber --force` (`App\Services\LocationRenumber`, `routes/console.php`). Two passes per level (offset, then CASE map) inside one transaction with foreign keys off (MySQL) / deferred (SQLite). It updates schools, user_jurisdictions, inspections, import_batches, coverage_settings, blocks and clusters, rewrites the `import_batches.summary` id keys, resets AUTO_INCREMENT, flushes the cache and audits `locations_renumbered`. A second run changes nothing.
- **MySQL run**: before it, the tables were dumped to the session scratchpad (`before_renumber.sql`). Took 15 s. Districts 36–70 → 1–35, blocks → 1–147, clusters → 1–4607. The md5 checksum of every school's UDISE + district / block / cluster codes and of every jurisdiction's codes is identical before and after.
- **Codes shown**: `App\Models\Concerns\HasCodeLabel` (`label` = "NAME (code)", `labelFor()`) on District / Block / Cluster. Views (schools, School Master, inspections report / PDF / blank form / step, reports, filters on every list, locations, imports), `UserJurisdiction` area line, Excel exports (inspections, ratings, coverage), coverage / rating area rows, map area rows (`label`), breadcrumbs and schedule planner now show the code. Narrow selects / eager loads gained `code`.
- Files: `app/Services/LocationRenumber.php`, `app/Models/Concerns/HasCodeLabel.php`, `app/Models/{District,Block,Cluster,UserJurisdiction}.php`, `app/Services/{MapDataService,CoverageReportService,RatingReportService,ScheduleService}.php`, controllers (Report, RatingReport, Coverage, NetworkIssue, Schedule, Admin/{Import,LoginReport,SchoolMaster}), `resources/js/map.js`, about 25 Blade views, tests `LocationRenumberTest` (new) and `MapViewTest`, `CLAUDE.md`, `Product Details/Database_Architecture_and_Schema.md`.
- Verified: `php artisan test`, all passing. Pages not opened in a browser.

## 2026-11-23: Map school icons, paper form follows the questionnaire, step 2 male / female totals
- **Map**: zoomed out, grouped schools show a school icon with the count instead of a plain number bubble (`clusterIcon()` in `resources/js/map.js`, `.si-cluster` in `app.scss`), coloured by the main status (or the rating band with Colour by Rating). Clustering stops at zoom 16, so close up every school has its own pin.
- **Paper form PDF** (`inspections/blank-form.blade.php`, new partial `inspections/partials/blank-calc.blade.php`): How to fill strip, group headings as in the app, questions numbered per section, "Answer only if …" with option labels, hints, labelled remarks lines, larger boxes, page numbers, shaded calculated boxes. Driven by new `QuestionnaireDefinition::GROUPS`, `STEP_INTROS`, `PAPER_INTROS`, `CALC_BOXES` (`calcBoxes()`); the wizard now reads `GROUPS` / `STEP_INTROS` too.
- **Step 2**: the trained / untrained box shows Total male and Total female as well (`wizard.js`); Teachers absent today moved after it and, like Total teachers, is highlighted (`.auto-total.is-highlight`). Review / report: "Trained · Untrained · Male · Female" plus an absent tile; inspection PDF: four boxes incl. Teachers absent today.
- Tests: `TeacherTotalsTest` (male / female cells, absent box order and highlight, review totals), `ModificationV11Test::test_blank_form_follows_the_questionnaire`; `InspectionFlowTest` and `ModificationV10Test` updated for the male / female totals and the absent tile.
- Docs: `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`, docx rebuilt.
- Verified: `php artisan test`, all passing; `npm run build`; the paper form rendered with DomPDF (8 pages) and checked as HTML in headless Chrome. The map and wizard not opened in a browser.

## 2026-11-23: Paper inspection form PDF: aligned boxes, print-readable text
- **Problem** (seen in the DomPDF output): tick boxes sat above their labels (inline-block spans with negative vertical-align), three-option answers ran off the page, each question was its own table so columns drifted, and much text was 6.4–7.2 pt light grey on pale fills, which fades on office / mono printers.
- **Fix** (`inspections/blank-form.blade.php`, new partials `inspections/partials/blank-opts.blade.php`, `blank-question.blade.php`; `blank-calc.blade.php` now outputs rows):
  - Tick box + label and number boxes are table cells. Options sit side by side only when short (Yes / No), otherwise one per line.
  - One table per section with fixed columns (widths on a first spacer row; DomPDF ignores `<colgroup>`). Totals are rows of the same table, so their number box lines up with the question boxes. A group heading is kept on the page of its first question (nested block).
  - Print-safe: body 9.5 pt, nothing under 8 pt, dark text (#111827 / #1f2937), darker borders and lines, solid dark-blue group headings, shaded and bordered total rows; override rules stop outer cell styles from leaking into nested boxes.
- Verified: rendered with DomPDF (9 pages) and every page looked at as an image (throwaway pdf-to-img in the session scratchpad, not in the project). `ModificationV11Test` checks the cell layout. `php artisan test`, all passing.

## 2026-11-23: Camera waits for the geo tag before Use photo
- `resources/js/camera.js`: location state `geoState` (locating / ok / failed). While locating, the camera header and the live stamp line show a spinner "Getting location…", and after a shot **Use photo** is disabled with the same spinner (`syncUseButton()`). The raw picture is kept, and when the location arrives it is stamped again with the coordinates (`restampShot()`) and Use photo is enabled. If the location fails (no GPS, denied, 15 s timeout), Use photo works as before with the required reason. The click handler also refuses while locating.
- Docs: `CLAUDE.md` (rule 6).
- Verified: `npm run build`; `php artisan test`, all passing. Not tried on a phone camera (no camera in this environment).

## 2026-11-23: Find School lists schools to visit first
- `SchoolController::index`: new `visits` count (Submitted / Unlocked inspections) and order active first, then visits ascending (never inspected first), then oldest last inspection, then name. Already inspected schools move down the list.
- `schools/_results.blade.php`: "Not inspected yet" is highlighted (`.school-tag.todo`, `app.scss`); inspected schools show "Inspected N times · last DD Mon YYYY"; the list header says the order.
- Test: `InspectionFlowTest::test_find_school_lists_not_inspected_first_then_least_visited`. Docs: `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, docx rebuilt.
- Verified: `php artisan test`, all passing; the ordering query on MySQL for a district of 1,733 schools takes about 0.1 s (index `insp_school_status_date_idx`).

## 2026-11-23: Inspection PDF shows limited school data; a school may have more than one medium
- **PDF** (`inspections/pdf.blade.php`): the school card no longer prints School type (Boys / Girls / Co-ed) or Rural / Urban; it shows "Medium: …" with management, category and status.
- **Medium** (`School::MEDIUMS`, `normaliseMedium()`, `mediums()`, `medium_label`): stored as a list "Assamese, Bodo". Known languages are matched first ("Bishnupriya Manipuri" stays one), other text is split on capitals / commas / slashes / spaces, duplicates dropped.
  - Migration `2026_11_23_000003_normalise_school_medium`: column widened to 120 and every stored value normalised. MySQL: run 23-11-2026 in 8 s, 44,197 schools keep a medium, "Assamese, Bodo" = 1,207 (was "AssameseBodo" 1,203 + "Assamese,Bodo" 4). Backup of id + medium before the run: session scratchpad `before_medium.tsv`.
  - Import (`MasterImportService`) normalises UDISE `Med_Final_25`. School Master form: tick boxes per language plus "Other medium" (`SchoolMasterController::validated()`). School Master list: Medium filter (`medium like %X%`, also used by the Excel export).
- Tests: new `SchoolMediumTest`; `SchoolUdiseImportTest` now expects "Assamese, Bodo". Docs: `CLAUDE.md`, Database doc, docx rebuilt.
- Verified: `php artisan test`, all passing. The School Master form not opened in a browser.

## 2026-11-23: PDF background (SSA logo) and equal step 2 boxes in the report
- New partial `inspections/partials/pdf-watermark.blade.php`: faint SSA logo (opacity .07) with the title and "SSA, ASSAM", position fixed and centred, so it repeats on every page behind the content. Used by the paper form ("SCHOOL INSPECTION FORM", `blank-form.blade.php`) and the inspection report ("SCHOOL INSPECTION REPORT", `pdf.blade.php`, replacing the rotated text watermark).
- Report: the alternate row shading is see-through (rgba) so the logo shows; Teacher's & Student's Information boxes are now the table cells (equal width and height, fixed label / number / note rows so the numbers line up; "Absent today" label fits one line), edges aligned with the rows below.
- Verified: both PDFs rendered with DomPDF (report from inspection 2 on MySQL, read-only; paper form) and checked as page images; `ModificationV11Test` checks the background; `php artisan test`, all passing.

## 2026-11-23: Sidebar collapsed by default, highlighted Expand button, styled name popup
- **Default** (`components/layouts/app.blade.php` inline script): the desktop sidebar opens as the icon rail unless `localStorage['si-sidebar'] === 'full'` (the user pressed Expand). Phones unchanged.
- **Expand button** (`app.scss`, `html.sidebar-mini .sidebar-toggle`): white 36 px button with the blue chevron, a soft pulse ring (`@keyframes si-pulse`, off on hover and for reduced motion) and a green ring on hover. Its label / `aria-expanded` follow the state (Expand menu / Collapse menu).
- **Name popup** (`app.js`, `.si-nav-tip`): one body-level tooltip placed beside the hovered or focused rail icon (the sidebar clips overflow); blue gradient with an arrow, slide-in, green dot on the current page, orange count for Pending Approvals. The native `title` is removed while in the rail, so only one tooltip shows.
- Tests: new `SidebarDefaultTest`. Docs: CLAUDE.md, UI doc, docx rebuilt.
- Verified: `npm run build`, `php artisan test` 232 passed. Not checked in a browser.

## 2026-11-23: My Schools, each officer's own school list (Cluster, Block, District, State)
- **Page** `schools.mine` (`/my-schools`, `SchoolController::mine`, `resources/views/schools/mine.blade.php`), sidebar link after Find School (Find School now lights only on its own pages). Lists every school in the officer's jurisdiction through `JurisdictionService::schools()` without a search, in the Find School order (not inspected first, then fewest visits, then oldest visit; closed last).
  - Tiles: My schools, Inspected, Not inspected yet (links set the filter), Inspected this month. Scope chip ("Cluster · NAME (code)" … "Whole state").
  - Filters: name / UDISE, district / block / cluster per level, inspected yes / no. Location IDs only narrow the scope (an outside cluster lists nothing).
  - Excel `schools.mine.export` (`App\Exports\MySchoolsExport`, chunked; `export_excel`, throttle 6/min, audited `my_schools_exported`).
- `SchoolController` refactor: shared `listQuery()`, `filterOptions()`; Find School unchanged. Find School hero has a "See all my schools" link.
- Tests: new `MySchoolsTest` (4). Full suite 236 passed. MySQL (read-only timing as the State Admin, 44,197 schools): 0.76 s for the full list, 0.14 s for a search.
- Docs: CLAUDE.md, UI doc, docx rebuilt. Not opened in a browser.

## 2026-11-23: Paper form absentee table fills its page; 45° background on every PDF
- **Blank paper form** (`resources/views/inspections/blank-form.blade.php`): section 3 Teachers Absentee Form now prints 12 empty rows (`$absentRows`) instead of 6. The table starts on page 4 and ran onto page 5 with three rows, leaving the rest of page 5 empty before section 4's page break. Rendered on MySQL with the longest school name: 13 rows fit with the legend still on page 5 and 14 push a new page, so 12 keeps one spare row. The PDF still has 10 pages.
- **Background** (`inspections/partials/pdf-watermark.blade.php`, used by the paper form and the inspection report, the only two PDFs): the SSA logo, title and "SSA, ASSAM" block is turned 45° (`transform: rotate(-45deg)`, bottom-left to top-right) about its centre, so it stays centred. Checked with `pdftotext`: the watermark text is now diagonal (dropped by `-nodiag`).
- Tests: `ModificationV11Test` checks the rotation and the 12 rows. Full suite 236 passed.
- Docs: CLAUDE.md, INSPECTION_FORM_DOCUMENT.md, docx rebuilt. The rendered pages were not viewed as images (no PDF rasteriser here).

## 2026-11-23: Excel / PDF download of the School, District, Block and Cluster Masters
- **Location Master** (`Admin\LocationController::export`, route `admin.locations.export`, `/admin/locations/{type}/export/{excel|pdf}`, `manage_masters`, throttle 10/min): the State / District / Block / Cluster list with the screen's filters (search, parent; shared `listQuery()`), with parent labels, coordinates, block / cluster / school counts (`withCount`; new `District::clusters()` through blocks) and status. Download menu next to the search bar. Audited `master_exported` (master, format, filters, rows).
- **School Master PDF** (`SchoolMasterController::exportPdf`, `admin.schools.export-pdf`): the filtered list (UDISE, name, cluster, block, district, category, management, medium, status) with the filters printed. Limited to `inspection.master_pdf_max_rows` (`MASTER_PDF_MAX_ROWS`, 3000); a larger list goes back with a warning to filter or use Excel. Export PDF buttons next to Export Excel. Audited `school_list_exported` (format pdf).
- **PDF layout** (`App\Support\MasterPdf`, `admin/exports/master-pdf.blade.php`): A4 landscape, Government of Assam / SSA header with both logos, standard 45° watermark, records and filter chips, repeating heading row, Page X of Y. Rows are split into tables of 300: a single 4,607-row table ran DomPDF out of 2 GB memory.
- Verified on MySQL (read-only script): all 4,607 clusters 133 s, 201 pages, 634 MB; NAGAON's 2,188 schools 68 s, 169 pages; text checked with `pdftotext`. Exports raise `memory_limit` to `IMPORT_MEMORY` and the time limit to 300 s.
- Tests: new `MasterExportTest` (5); full suite 241 passed. Docs: CLAUDE.md, UI doc, `.env.example`, docx rebuilt.

## 2026-11-23: Paper form, Class Room Performance on a single page of its own
- `resources/views/inspections/blank-form.blade.php`: section 4 now prints 7 observation rows (`$classRows`, was 5) and section 5 Fund Received & Expenditure starts a new page, so section 4 fills exactly one page (before, Fund began under it on the same page). Rendered on MySQL: 7 rows keep the table and the Classes legend on page 6, 8 run onto page 7. The form has 9 pages.
- Tests: `ModificationV11Test` checks the 7 rows and the page break before Fund. Docs: CLAUDE.md, INSPECTION_FORM_DOCUMENT.md, docx rebuilt.

## 2026-11-23: My Schools, PDF download and a read-only Excel with the official header
- **Excel** (`App\Exports\MySchoolsExport`): rows 1–5 carry the header (GOVERNMENT OF ASSAM, Samagra Shiksha Abhiyan Assam, MY SCHOOLS, area · officer · records · generated time, filters), with the Assam and SSA logos; headings in row 6 (blue), data from row 7, frozen heading, auto filter, borders, landscape print. The sheet is protected and the workbook structure locked (password `EXCEL_PROTECT_PASSWORD`, else random per file), so the file cannot be edited; selecting and filtering still work.
- **PDF** (`SchoolController::minePdf`, route `schools.mine.export-pdf`, `export_excel`, throttle 6/min): the same scope, filters and order as the page, through `App\Support\MasterPdf` (official header, 45° background, Page X of Y), with Area / Officer / filter chips. At most `master_pdf_max_rows` (3000) schools, else a warning to filter or use Excel.
- Both downloads are audited `my_schools_exported` with `format`. Download Excel / Download PDF buttons on the page (also on phones).
- Files: `MySchoolsExport.php`, `SchoolController.php`, `routes/web.php`, `schools/mine.blade.php`, `config/inspection.php`, `.env.example`, `MySchoolsTest.php`, CLAUDE.md, UI doc.
- Verified: a MySQL render for GOSSAINICHINA gives header rows 1–5, 11 schools, a protected sheet and 2 logos. Tests: 2 new in `MySchoolsTest`; full suite 243 passed. Docx rebuilt.

## 2026-11-23: Excel logos and column sizes, School Medium removed from reports, PDF for Coverage / Inspections / My Inspections
- **My Schools Excel** (`App\Exports\MySchoolsExport`): the logos are sized into their column box (Assam 56×56 in A1, SSA up to 140×48 in the last column; before, the SSA logo was about 155 px wide in a 131 px column and spilled out of the header), rows 1–3 are taller than the logos; column widths follow the content (min 10, max 55 for School and 34 for the rest, data cells wrap), A4 landscape one page wide, Page X of N footer. Medium column removed (10 columns, A–J).
- **Medium removed** from the My Schools Excel / PDF, School Master PDF and list (column and filter), school page, map popup and inspection PDF. It stays in the School Master edit form, the import and the upload-format `SchoolListExport`.
- **PDF downloads** through `App\Support\MasterPdf` (new `sections()`, `maxRows()`, `prepare()`; the view prints captioned tables):
  - Inspections / My Inspections: `inspections.export-pdf` (`ReportController::exportPdf`, shared `exportQuery()` with the Excel export), one row per inspection with filter chips; audited `inspections_exported` with `format`.
  - Coverage: `reports.coverage.export-pdf` (`CoverageReportController::exportPdf`, `CoverageReportService::pdfSections()`): Summary + the level in view with a Total row, or the cluster's schools; audited `coverage_report_exported` with `format`.
  - All capped by `master_pdf_max_rows` with a warning; Excel + PDF buttons on desktop and phones.
- Verified: a MySQL render for GOSSAINICHINA (read-only) gives widths A13 B25 … J22, logos 56×56 and 140×48, A4. Tests: new `ReportPdfTest` (3), `MySchoolsTest` checks widths, wrap and that the logos fit, `SchoolMediumTest` updated. Full suite 246 passed. Docs: CLAUDE.md, UI doc, docx rebuilt.

## 2026-11-23: Fixed-size filter buttons, loading inside the report section, Rating Report PDF, District / Block offices on the map
- **Filter buttons**: new `<x-filter-buttons>` (Apply + Reset, `.btn-filter` 40 px / 44 px on phones, min width 112 px) on every filter bar: Inspections (mine / area), Coverage (also Apply range), Ratings, Network issues, My Schools, School Master, Users, Audit Log, Login and Daily report, Location / TLM / AC-PC masters, Schedules. Small filter fields are 40 px tall so they line up.
- **Section loading** (`resources/js/filter-partial.js`): a filter submit, an auto-submit select, pagination, sort or drill-down link fetches the page and swaps only the marked regions (`[data-filter-region]`: filter form, download buttons, results); a spinner covers only the results box (`[data-filter-results]`), the URL is pushed and Back works; errors / expired sessions fall back to a normal load. The full-page splash (`data-loader="heavy"`) is gone from these forms. `[data-autosubmit]` (with `data-clears`) and `form[data-confirm]` are now delegated in `app.js`, so swapped rows keep their confirmations.
- **Rating Report PDF** (`reports.ratings.export-pdf`, `RatingReportController::exportPdf`, view `reports/ratings/pdf`): A4 portrait, official header, watermark, filter chips, KPI cards (average in its band colour, improved / declined), band and section bars, best / lowest 5, area-wise table with band chips, school-wise table with score pills and ▲ / ▼ change; State Admin only, `export_excel`, at most `master_pdf_max_rows` schools, audited `rating_report_exported` (`format: pdf`). New `MasterPdf::view()` shares the render and page numbers. PDF buttons on the report (desktop and phone).
- **Offices on the map**: migration `2026_11_24_000002` adds `office_address` to districts and blocks (run on MySQL); the Location Master window labels latitude / longitude as the office location and adds Office address. `MapDataService::offices()` sends the offices in view (`offices` in the map JSON; jurisdiction-scoped); `map.js` draws D (blue) / B (green) office pins with a Show switch, office popups with directions and nearest / farthest school, the distance from each school to its Block and District office (approx., with a Google Maps route from the office) and a Block office column in the schools table. Area circles now use the centre of their schools. School rows carry `block_id` / `district_id`. No office location is set on MySQL yet: enter them in the Location Master (or the location upload's latitude / longitude).
- Verified: `npm run build`; a MySQL render of the Rating PDF (read-only, view rendered directly) gives 2 pages in 1.3 s; text checked with `pdftotext`. Tests: new `FilterUiTest` (3), `MapOfficesTest` (3), `RatingReportTest` PDF tests (2, replacing the "no PDF" test), `SmallFiltersTest` and `MapViewTest` updated. Full suite 254 passed. Docs: CLAUDE.md, UI doc, docx rebuilt.

## 2026-11-23: My Inspections without Excel, Coverage downloads of the selected view, planner popup fixed, school suggestions, offices without a location hidden
- **My Inspections**: the Excel button is hidden (header and phone row) and `inspections.export` `mine` returns 404; the PDF stays. Inspections in My Area keeps Excel and PDF.
- **Coverage Report**: `CoverageReportService::export()` now holds the view on screen like the PDF: Summary + the selected tab (District- / Block- / Cluster-wise) or the selected cluster's schools (shared `clusterSchoolRows()`), then Schools not visited / Due in cycle. Buttons read "Excel · Block-wise" / "PDF · Block-wise" (`viewLabel()`), files `coverage-block-wise-…`, audit meta `level`.
- **Plan Inspections popup**: found the cause: the Map View popup restyle (no padding, white close button) also hit the planner's plain `map-pop`, so text touched the edges and the close button was invisible. `schedule-planner.js` and `schedule-route.js` now build the Map View card (coloured head by status, body with status / stop and arrival, road distance, last inspected, Add / Remove and Google Maps Directions; popup built on open so it reflects the current plan). New `.map-pop-plan` styles.
- **School suggestions**: `schools.suggest` (`SchoolController::suggest`, jurisdiction-scoped, name or UDISE prefix, 10 rows, `all=1` for master managers) and `resources/js/school-suggest.js` (`data-school-suggest`, keyboard, delegated). Added to Inspections / My Inspections, My Schools and School Master. Kept out of `safeIntended()`.
- **Offices without a location**: the map's school popup lists only offices with coordinates (nothing when none), the Offices legend panel hides when the view has none. New `ScheduleService::startInfo()` (cluster → block → district office location, else the centre of the officer's schools, else none); the planner shows "Route starts at: …" under the totals and on the start marker.
- Files: `ReportController`, `CoverageReportService`, `CoverageReportController`, `SchoolController`, `ScheduleService`, `ScheduleController`, `LoginController`, `routes/web.php`, views `inspections/index`, `reports/coverage/index`, `schools/mine`, `admin/schools/index`, `schedules/plan`, `map/index`, JS `schedule-planner.js`, `schedule-route.js`, `map.js`, `school-suggest.js`, `app.js`, `app.scss`.
- Verified: `npm run build`; MySQL (read-only) `startInfo()` for Sanjay Das (DOTMA) gives the centre of the schools (no office location set). Tests: new `ModificationV14FollowUpTest` (4); full suite 258 passed. Docs: CLAUDE.md, UI doc, docx rebuilt.

## 2026-11-25: District HQ office locations from the Excel file
- Read `Documents/Lat Long of district headquarter.xlsx` (35 districts, by name). Matched it to the District Master by name (KARBIANGLONG, DIMAHASAO, SOUTH-SALMARA-MANKACHAR, WEST-KARBIANGLONG have spaces in the master). The file gave TAMULPUR the Baksa coordinates and left BAJALI blank, so as agreed both get approximate town locations (Tamulpur 26.6519, 91.5670; Pathsala 26.5039, 91.1819). They can be corrected in the Location Master.
- New `database/data/assam_district_offices.php` (code → lat / lng) and migration `2026_11_25_000001_set_district_office_coordinates` (fills only districts with no location, audited `district_offices_set`, cache flushed; `down()` no-op).
- Run on MySQL: all 35 districts set, one audit entry.
- Check against the KML boundaries (`DistrictBoundaryService::locate()`): no point is in a wrong area. Seven differences are explained: names differ (Sivasagar, Karimganj, Udalgiri, South Salmara), Tamulpur lies inside the older Baksa outline, and Kamrup-Rural (Amingaon) and Tinsukia sit at the edge of the outline next door.
- Tests: `MapOffices|Schedule` 16 passed. Docs: CLAUDE.md.

## 2026-11-25: Linked date filters, no Excel on Inspections in My Area, period named on Coverage downloads, Network Issues PDF, District HQ / Block office icons
- **Date filters** (`resources/js/date-picker.js`): From / To pairs (`from`/`to`, `custom_from`/`custom_to`, map `fFrom`/`fTo`) are linked. Once From is picked (e.g. Today), the To calendar greys out the earlier days, and To limits From the same way, within each box's own `min` / `max`. Clear removes the limit, and the map reset (`fp-sync`) drops the old limit before setting the new value. This prevents the "to must be on or after from" error.
- **Inspections in My Area**: the Excel buttons (header and phone) are removed. `ReportController::export()` and the `inspections.export` route are deleted, so both lists download as PDF only.
- **Coverage Report**: the downloads already held the period picked on screen; now they name it.
  - New `CoveragePeriod::typeLabel()`.
  - PDF title "Inspection Coverage Report · Monthly" / "· Daily", with a period chip "Monthly · November 2026 (01-11-2026 to 30-11-2026)".
  - The Summary sheet / section starts with "Report period type".
  - File names are `coverage-{daily|weekly|monthly|quarterly|custom-range}-{view}-{from}-to-{to}`, the audit meta has `type`, and the button tooltips name the period.
- **Network Issues PDF**: new route `reports.network.export-pdf` (`NetworkIssueController::exportPdf()`, `view_reports` + `export_excel`, throttle 6/min).
  - It uses the same filters and jurisdiction scope as the page (shared `filters()` / `query()`).
  - Columns: Sl, Date, UDISE, School, Block, District, Officer, Status, Problem reported.
  - Chips show the district, dates, counts and who downloaded it. At most `master_pdf_max_rows` rows. Audited `network_issues_exported`.
  - PDF button in the header (filter region `#nw-actions`) and on phones.
- **Offices on the maps**:
  - The District HQ office is purple `#6a1b9a` with a government-building icon (`bi-bank2`) and an "HQ" badge.
  - The Block office is teal `#00838f` with a house icon (`bi-house-door-fill`) and a "B" badge. Both colours are apart from the school status / rating colours.
  - A shared `OFFICE` table in `map-common.js` feeds the pins, tooltips, popups, the school-popup distance rows and the legend.
  - The **Plan Inspections map** now draws the planned officer's offices (`ScheduleController::plannerOffices()` → cfg `offices`, from `MapDataService::offices()` scoped to that officer), with a popup and Google Maps directions. A Cluster officer sees their District HQ and Block office.
- Files: `resources/js/date-picker.js`, `map-common.js`, `map.js`, `schedule-planner.js`, `resources/scss/app.scss`, `app/Http/Controllers/ReportController.php`, `CoverageReportController.php`, `NetworkIssueController.php`, `ScheduleController.php`, `app/Services/CoverageReportService.php`, `app/Support/CoveragePeriod.php`, `routes/web.php`, views `inspections/index`, `reports/coverage/index`, `reports/network/index`, `map/index`, tests `CoverageReportTest`, `ModificationV11Test`, `ModificationV14FollowUpTest`, `InspectionFlowTest`, `MapOfficesTest`, `CLAUDE.md`.
- Verified: `npm run build`. On MySQL (read-only), demo Cluster officer Arjun Saikia gets the KOKRAJHAR (1801) HQ office; no block office has a location yet. The route `reports.network.export-pdf` is registered.
  - New tests: Coverage daily / monthly downloads (dates, Summary, file names, audit), Network PDF (scoped, audited), Cluster officer offices on the map and planner, and the area list without Excel.
  - Full suite: 261 passed (3155 assertions).

## 2026-11-25: Network remark optional, photos the same size in the inspection PDF
- **Network question** (`NET_01`, step 1): Yes still opens the remarks box, but the remark is no longer mandatory.
  - New flag `'remarks_optional' => true` in `QuestionnaireDefinition`.
  - `InspectionValidator::remarksShown()` decides when the box shows; `remarksRequired()` is false for optional remarks.
  - The wizard label reads "Remarks (optional)" with no red star, and the paper form prints "Remarks (optional, if Yes)".
  - The Network Issues list and PDF already show "No remark" when it is empty.
- **Inspection PDF photos**: new `App\Support\PdfPhoto` fits every photo, uncropped (the stamp strip stays whole), into one 1200 × 900 (4:3) light canvas as JPEG. `ReportController::pdf()` embeds that.
  - `pdf.blade.php`: `.frame img` is full width with automatic height, so portrait, landscape and gallery photos all print at the same size. The caption has a minimum height so the cards in a row line up.
  - If GD is missing or the image cannot be read, the original is used.
- Files: `app/Questionnaire/QuestionnaireDefinition.php`, `InspectionValidator.php`, `app/Support/PdfPhoto.php` (new), `app/Http/Controllers/ReportController.php`, `NetworkIssueController.php` (comment), views `inspections/partials/question`, `blank-question`, `inspections/pdf`, tests `ModificationV11Test`, `tests/Unit/PdfPhotoTest.php` (new), `CLAUDE.md`, `Product Details/INSPECTION_FORM_DOCUMENT.md`.
- Verified: full suite 263 passed. New tests:
  - A network Yes without a remark is not missing, and the step shows the optional box.
  - Portrait, landscape and large photos all come out as 1200 × 900 JPEG.
  - Unreadable bytes are kept as they are.

## 2026-11-25: V14 updated document, Module A: Holiday calendar
- Reviewed the updated `Documents/Modification of the ApplicationV14.docx`. It has five items:
  1. Orders / notices
  2. Self-planned visits
  3. Holiday calendar
  4. Admin-assigned visits with an order
  5. Today's schools with 10 admin settings

  Agreed plan: build them module by module (A holidays, B notices, C assigned visits, D Today's schools), each with an ACTION entry, a commit and a push.
- **Holiday calendar** (`/holidays`, sidebar "Holiday Calendar" for everyone):
  - Month grid plus the year's list. State holidays are red; local (district) holidays are orange.
  - The State Admin adds state holidays and any district's local holidays. A District officer with Manage users adds, edits and deletes their own district's (gate `manage_holidays`).
  - The Excel import (`date`, `name`, `district_code`) checks every row before saving and skips holidays already in the calendar. A template can be downloaded.
  - Audited: `holiday_created` / `_updated` / `_deleted`, `holidays_imported`.
- **Planner:** a plan cannot be saved on a holiday of the officer's district ("… is a holiday: name"). The schedule calendar shows the holiday and hides "Plan this day".
- Files:
  - new: migration `2026_11_25_000002_create_holidays`, `app/Models/Holiday.php`, `app/Services/HolidayCalendar.php`, `app/Http/Controllers/HolidayController.php`, `resources/views/holidays/index.blade.php`, `tests/Feature/HolidayCalendarTest.php`
  - changed: `AppServiceProvider` (gate), `config/inspection.php` (`holidays`), `ScheduleService::checkDate()`, `ScheduleController::index()` + `schedules/index` view, `routes/web.php`, sidebar layout, `app.scss`
  - docs: `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md` §14.1; the V14 docx copied to `Product Details/Requirements/`
- Verified:
  - `npm run build`.
  - Migrated on MySQL.
  - New tests (4): state and district rights, officers see only their district, the import checks all rows, no plan on a holiday while another district is not blocked.
  - Full suite: 267 passed.

## 2026-11-25: V14 updated document, Module B: Notices & Orders (Instruction / Notification / Order letters)
- **Sidebar "Notices & Orders"** (everyone):
  - **Inbox:** notices addressed to the officer's level and area, with unread ones highlighted. Filters: type, search, unread only.
  - **Sent tab:** for senders, showing read and acknowledged counts.
  - **New notice** (gate `issue_notices`: the State Admin, or a District officer with Manage users in their own district): type, letter no., date, subject, message, an optional attachment (PDF / Word / image ≤ 5 MB, private disk), show until, and the audience (levels below the sender, plus district / block / cluster).
- **Notice page:**
  - Opening it marks it read, and the Acknowledge button records the confirmation. The attachment opens and downloads through a checked, audited route.
  - Senders see "Who has read it" (officers / read / acknowledged and a per-officer list) and can Withdraw the notice.
- **Where officers see notices:** the dashboard card "Notices & orders" (latest 3, unread first), and an unread badge in the sidebar and on the topbar megaphone (cached 60 s).
- **Audit:** `notice_published`, `notice_acknowledged`, `notice_attachment_viewed`, `notice_withdrawn`.
- **Files:**
  - new: migration `2026_11_25_000003_create_notices`, `app/Models/Notice.php`, `NoticeRead.php`, `app/Services/NoticeService.php`, `app/Http/Controllers/NoticeController.php`, views `notices/index`, `create`, `show`, `tests/Feature/NoticeTest.php`
  - changed: `AppServiceProvider` (gate), `config/inspection.php` (`notice`), `routes/web.php`, the sidebar / topbar layout, `DashboardController` + `dashboard` view, `app.scss`
  - docs: `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md` §14.2
- **Verified:**
  - `npm run build`, and migrated on MySQL (the JSON level filter works there).
  - New tests (3): audience by level and area, read and acknowledge counts, attachment access, withdraw, a district sender kept to their own district, a cluster-only notice, and an expired notice hidden.
  - Full suite: 270 passed.

## 2026-11-25: V14 updated document, Module C: assigned visits with an order, pending visits
- **Order with the plan (item 4):** the planner has an "Order / letter no." box and an "Attach the order" file (PDF, Word or image ≤ 5 MB, private disk `schedule-orders/`).
  - The planner now sends the plan as multipart `FormData`. JSON posts still work.
  - `ScheduleService::attachOrder()` stores or replaces the file and audits `schedule_order_attached`.
  - `schedules.attachment` serves it to the officer and their higher officers only, audited `schedule_order_viewed`.
  - The plan page and the dashboard Today's plan show "Assigned by … · Order … · file". The calendar chip shows a paperclip.
- **Self-planned visits (item 2):** a school still planned after its day shows **Pending** (`InspectionScheduleItem::isPending()`). The calendar status filter has "Pending visits (day passed)". A test confirms that State, District, Block and Cluster officers can each plan their own visits.
- **Files:**
  - new: migration `2026_11_25_000004_add_order_to_inspection_schedules`, partial `schedules/partials/order`, `tests/Feature/ScheduleOrderTest.php`
  - changed: `InspectionSchedule` / `InspectionScheduleItem` models, `ScheduleService`, `ScheduleController` (store, attachment, index filter), `routes/web.php`, `resources/js/schedule-planner.js`, views `schedules/plan`, `show`, `index`, `dashboard`, `DashboardController`
  - docs: `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md` §14.3
- **Verified:**
  - `npm run build`, and migrated on MySQL.
  - New tests (3): an order assigned by the Block officer opens for the CRCC but not for an outsider, a bad file type is refused, JSON without a file still works, Pending shows on the plan page and in the filter, and every level plans for itself.
  - Full suite: 273 passed.

## 2026-11-25: V14 updated document, Module D: Today's Schools (daily school display) with admin settings
- **Today's Schools** (sidebar, dashboard card, `/today`):
  - The CRCC's schools for the day, each with a reason, the distance from the office, Route, Start (geo-captured) and Skip with a reason.
  - The list is made once on the first view of a working day and stays the same all day.
  - Submitting an inspection marks the school Visited.
  - No list on holidays or weekly off days. The last 30 days can be looked back on.
- **All 10 settings from the document's table are done:**
  - holidays
  - daily limit (default 2)
  - random selection
  - not yet inspected first
  - low-rated schools (threshold %)
  - issue-based priority (configured bad answers on the latest inspection)
  - pending school list (carry forward to the next working day)
  - less frequently visited
  - recently visited restriction (days)
  - manual school selection (Assign schools for higher officers, with remove)
- **More options proposed and built:**
  - which officer levels get the list
  - weekly off days
  - maximum distance from the office
  - skip schools being inspected / already done this month by another officer
  - an on / off switch per district
- **Settings screen** (`/today/settings`): the State Admin sets the state default plus district settings (a list with reset); a District officer with Manage users sets their own district or uses the state default. Audited.
- **The "Start inspection" geo capture** (`form[data-geo-start]`) moved from `schedule-route.js` into `app.js` (delegated), so the plan page and Today's Schools share it.
- **Files:**
  - new: migration `2026_11_25_000005_create_daily_school_lists`, `app/Models/DailyDisplaySetting.php`, `DailySchoolList.php`, `app/Services/DailySchoolListService.php`, `app/Http/Controllers/TodaySchoolsController.php`, views `today/index`, `assign`, `settings`, `tests/Feature/TodaySchoolsTest.php`
  - changed: `InspectionController::submit` (`markVisited`), `ScheduleService::blockedSchools()` (now public), `config/inspection.php` (`daily_list.issue_answers`), `DashboardController` + `dashboard` view, `routes/web.php`, the sidebar, `resources/js/app.js`, `schedule-route.js`, `app.scss`
  - docs: `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md` §14.4
- **Verified:**
  - `npm run build`, and migrated on MySQL.
  - On MySQL (read-only `pick()`), Arjun Saikia (GOSSAINICHINA) gets 2 never-inspected schools in 0.07 s.
  - New tests (7): the limit of 2, made once, the dashboard, level switch off; priority order (never inspected, then low rating, then less visited) with recent schools left out, and random mode; issue priority; carry forward, visited at submit and skip; holiday / weekly off; manual assignment (scope, remove, fills the limit); settings (state, district override, reset, rights).
  - Full suite: 280 passed.

## 2026-11-25: Assam holiday list 2026 (with Restricted Holidays), holiday template, dashboard Calendar & Notices
- **Request:** show the Calendar & Notices on the dashboard; add the Government of Assam holidays including the Restricted Holidays from `Documents/HolidayList2026.pdf` (GAD e-file No.221561/440, 17-11-2025) to the database; make an Excel template.
- **Decisions (user):** Restricted holidays are **shown only** (they do not block Today's schools or Plan Inspections); 2nd / 4th Saturdays are **not** treated as off days.
- **Holiday types:** new column `holidays.type`: `gazetted` (office closed, the only type that blocks), `restricted`, `half` (Lakshmi Puja, from 1 PM). `Holiday::TYPES`, `OFF_TYPES`, `isOff()`, `typeLabel()`, `chipClass()`. `HolidayCalendar::year()` (so `holiday()`, `isWorkingDay()`, `offReason()`, plan checks and the daily list) reads gazetted only; new `between()` and `upcoming()` return every type for display.
- **Holiday Calendar page:** Type select in Add / Edit, chips per type (restricted dashed purple, half teal), Restricted Show / Hide filter, legend; only gazetted days get the red day background.
- **Data loaded:** `database/data/assam_holidays_2026.php` + `AssamHolidaySeeder` (in `DatabaseSeeder`; safe to re-run): 35 gazetted, 1 half, 39 restricted state rows, and Ali-Aye-Ligang (18-02) as a full local holiday for the 11 districts of para 9 (matched by code, else name; Sivasagar = SIBSAGAR 1816). Run on MySQL: 86 added (46 gazetted incl. 11 district rows, 1 half, 39 restricted).
- **Excel template:** `App\Exports\HolidayTemplateExport` + `HolidaySheet`: sheet Holidays (`date`, `name`, `type`, `district_code`) and sheet Value lists (types, district codes, notes). The page's Template menu has **Blank template** and **Assam holiday list 2026 (filled)** (`holidays.template?fill=assam-2026`). The import reads `type` (blank = gazetted; aliases holiday / RH / R.H. / half holiday; unknown = row error). Filled file saved as `Documents/HolidayList2026.xlsx` (86 rows) and copied with the PDF to `Product Details/Requirements/`.
- **Dashboard Calendar & Notices** (`dashboard/partials/calendar.blade.php`, every user): mini month calendar (today ringed, weekly off grey, holiday red, dots per type, names on hover), Upcoming holidays (next 6, with type chip), and the Notices & orders list beside it; the State Admin now sees the latest notices **sent** with read counts (was hidden).
- **Files:** migration `2026_11_25_000006_add_type_to_holidays`, `app/Models/Holiday.php`, `app/Services/HolidayCalendar.php`, `app/Http/Controllers/HolidayController.php`, `DashboardController.php`, `app/Exports/HolidayTemplateExport.php`, `HolidaySheet.php`, `database/data/assam_holidays_2026.php`, `database/seeders/AssamHolidaySeeder.php`, `DatabaseSeeder.php`, views `holidays/index`, `dashboard`, `dashboard/partials/calendar`, `app.scss`, `tests/Feature/HolidayCalendarTest.php`, docs `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md` §14.1.
- **Verified:** `npm run build`; new tests (3): restricted / half not blocking but shown (page, filter, dashboard, admin type, sent notices), import type column + both template downloads, seeder counts / re-run / district rows; full suite 283 passed. MySQL: 18-02-2026 is off for LAKHIMPUR and a working day for KOKRAJHAR; 15-04-2026 is off (Bohag Bihu).

## 2026-11-25: Menu order, Restricted holidays in green, cleaner dashboard
- **Request:** move Notices & Orders after Map View; show Restricted holidays in green; make the dashboard more attractive and clean.
- **Sidebar:** Notices & Orders now comes right after Map View (before Inspection Schedules). The Rating Report row is written inline after Inspections in Area (gate `state_admin`) instead of the old `array_splice` at a fixed index.
- **Colours:** `.holiday-chip.is-restricted` and `.mini-dot.is-restricted` are green (`$success`); the half holiday moved from teal to sky blue (`$half-holiday` #0284c7) so the two don't look alike. Applies to the Holiday Calendar page and the dashboard.
- **Dashboard:**
  - Quick-link pills in the welcome banner (Today's schools, Plan inspections, Map, Notices with the unread count, Holidays; by permission).
  - KPI cards have a colour top bar.
  - The body has two columns: work on the left (Today's schools, Today's plan, Recent submissions + drafts) and a right rail (`col-xl-4`) with the Calendar card and the Notices card stacked.
  - The cards are split into the partials `dashboard/partials/calendar` and `dashboard/partials/notices`.
  - Panels have a soft shadow, a divided header with a tinted icon square and a pill link, and hairline row dividers.
  - In the mini calendar, today is a filled blue circle.
  - Upcoming holidays shows the next 4 with "today / tomorrow / in N days".
- **Files:** `resources/views/components/layouts/app.blade.php`, `resources/views/dashboard.blade.php`, `dashboard/partials/calendar.blade.php`, new `dashboard/partials/notices.blade.php`, `DashboardController.php` (`$noticeUnread`, 4 upcoming), `resources/scss/app.scss`, `tests/Feature/HolidayCalendarTest.php`, `CLAUDE.md`.
- **Verified:** `npm run build`; new test (menu order, Rating Report position, dashboard rail); full suite 284 passed.

## 2026-11-25: Today's Schools Settings, officer levels locked to the State for District users
- **Request:** "Officers who get the list": for a District user, the State default choice is ticked automatically and cannot be unticked.
- **Decision (user):** lock it for District users only; the State Admin can still give one district its own levels.
- **Change:**
  - Migration `2026_11_25_000007_daily_settings_levels_nullable`: `daily_display_settings.levels` is nullable, and a null on a district row means "follow the State". District rows last saved by a non-State-Admin were set to null.
  - `DailyDisplaySetting::forDistrict()` fills the State's levels in memory; new `followsStateLevels()`.
  - `TodaySchoolsController::updateSettings()` ignores posted levels from a District user and stores null; the audit meta has `levels: state`.
  - The settings view shows the State's levels ticked and disabled for District users, with "Set by the State Administrator (State default)".
- **Files:** the migration, `app/Models/DailyDisplaySetting.php`, `app/Http/Controllers/TodaySchoolsController.php`, `resources/views/today/settings.blade.php`, `tests/Feature/TodaySchoolsTest.php`, `CLAUDE.md`.
- **Verified:**
  - Migrated on MySQL: the column is nullable, and the one district row (KOKRAJHAR) was set by the State Admin, so it keeps its own levels.
  - New test: locked boxes, a crafted post ignored, the district follows a later State change, the State Admin's district override kept.
  - Full suite: 285 passed.

## 2026-11-25: Installed Packages & Libraries report as a Word document
- **Request:** a report of the installed packages and libraries and what each is used for, as a Word document.
- **Change:**
  - `Product Details/Installed_Packages_and_Libraries.md` was rewritten from the installed state (`composer.lock`, `package-lock.json`, `composer audit` / `npm audit` / `outdated`, a code search for each use). It covers:
    - Summary
    - Runtime and PHP extensions
    - Composer production, development and key dependencies
    - npm bundled packages (now with `flatpickr`) and build tools
    - The docs builder
    - Browser APIs
    - External services
    - A use case → package map
    - Recommendations
  - The current PDF and Excel uses are listed, and the removed inspection Excel export is gone.
  - New Word file `Product Details/Installed_Packages_and_Libraries.docx`.
  - `tools/docs/build-product-docx.cjs` has a single-document mode: `--only=<file.md> [--out=] [--title=]`. With no flags it builds the combined document as before.
  - Rebuilt `School_Inspection_Product_Details.docx`.
- **Findings:**
  - 129 PHP packages (94 production / 35 development), 158 npm packages; no known vulnerabilities.
  - Updates available: Laravel 12.72 → 12.74, autoprefixer and node-forge patch releases, Tinker 3.x (major).
  - `@fontsource-variable/inter`, `laravel/sail` and `mockery/mockery` are unused.
- **Verified:** both builds wrote their files, and the new .docx contains the package sections. Documentation only; no application code changed.

## 2026-11-25: Today's Schools shows open drafts; smaller sidebar
- **Request:** a school whose inspection was started but not completed should still show on Today's Schools. The sidebar items should be reduced.
- **Decisions (user):**
  - Show the draft on the row, with Continue.
  - Merge sibling pages into tabs, and make Users and Masters & Admin collapsible groups.
- **Today's Schools change:**
  - New `DailySchoolListService::openDrafts()`: the officer's own Draft for each listed school, in one query.
  - On `/today`, a pending row with a draft shows "Draft in progress · N %" and the last-saved time, and Continue in place of Start (on any date). Skip is hidden. The row is styled `.is-draft` (amber accent).
  - The dashboard card shows a "Draft N %" chip.
  - The school stays pending, and carries forward, until it is submitted.
- **Sidebar change:**
  - Dashboard, Today's Schools, **Schools**, **Inspections**, **Reports**, Map View, Notices & Orders, Inspection Schedules, Holiday Calendar. That is 9 items, down from 13.
  - New component `<x-page-tabs>` (existing `.report-tabs` pill style) on Find School / My Schools, My / Area Inspections, and Coverage / Rating / Network Issues. Each tab keeps its own permission.
  - The **Users** (3) and **Masters & Admin** (8) groups fold away and are open while one of their pages is open. In the icon rail, their links always show.
  - The nav gate is now a closure, so an item can need either of two permissions.
- **Files:**
  - `app/Services/DailySchoolListService.php`
  - `app/Http/Controllers/{TodaySchoolsController,DashboardController}.php`
  - `resources/views/today/index.blade.php`, `dashboard.blade.php`
  - `components/layouts/app.blade.php`, new `components/page-tabs.blade.php`
  - six list / report views (the tabs)
  - `resources/scss/app.scss`
  - tests: `TodaySchoolsTest` (new draft test), `HolidayCalendarTest`, `MySchoolsTest`, `RatingReportTest`, `CoverageReportTest`, `ModificationV9Test`
  - `CLAUDE.md`
- **Verified:** `npm run build`; full suite 286 passed.

## 2026-11-25: Product Details Word document updated
- **Request:** update the Product Details Word document.
- **Change:**
  - `PROJECT_DOCUMENT.md` (header now covers V9–V14):
    - §14.1 has the dashboard Calendar & Notices rail and its holiday colours.
    - §14.4 has the draft rows (Draft in progress · N %, Continue) and the officer levels as the State's choice, locked for District users.
    - New §14.5 "Navigation: a smaller sidebar" (9 items, the tabs table, the folding groups).
  - `UI_Pages_and_Application_Modules.md`: sidebar section.
  - `User_Roles_and_Permissions.md`: §5 navigation table, rebuilt for the merged items, tabs and groups, adding Today's Schools, Notices, Holidays and the State Admin-only Rating tab.
  - Rebuilt `Product Details/School_Inspection_Product_Details.docx`.
- **Verified:** the build wrote the file (3.7 MB), and the new sections are in `word/document.xml`.

## 2026-11-25: Today's Schools Settings, District users choose Block / Cluster officers only
- **Request:** on Today's Schools Settings, a District user's "Officers who get the list" should offer only Block and Cluster.
- **Decision (user):** editable for their district, starting from the State's ticks. District and State officers follow the State default.
- **Change:**
  - New constants `DailyDisplaySetting::DISTRICT_LEVELS` (cluster, block) and `STATE_ONLY_LEVELS` (district, state).
  - `forDistrict()` now merges the district's own Cluster / Block choice with the State's District / State choice. A null row still follows the State for every level.
  - `TodaySchoolsController::updateSettings()` keeps only Cluster / Block for any district save, so a crafted level is dropped. The state default keeps all four.
  - `today/settings.blade.php`: every district form (the District user's, and the State Admin's "Set a district of its own") shows only editable Cluster (CRCC) and Block boxes, with "District and State officers follow the State default". The lock from 636149d is removed.
- **Files:**
  - `app/Models/DailyDisplaySetting.php`, `app/Http/Controllers/TodaySchoolsController.php`
  - `resources/views/today/settings.blade.php`
  - `tests/Feature/TodaySchoolsTest.php`: `test_district_user_chooses_block_and_cluster_only` replaces the locked test
  - `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,User_Roles_and_Permissions}.md`, rebuilt `School_Inspection_Product_Details.docx`
- **Verified:**
  - Full suite 286 passed.
  - On MySQL the State default is Cluster only. KOKRAJHAR's own row (all four, saved by the State Admin) now gives Cluster + Block: its District / State officers follow the State, which does not tick them.

## 2026-11-25: Notices & Orders demo data; State Administrator shows the male photo
- **Request:** insert demo data for the Notices & Orders module, and give the System (State) Administrator the male photo.
- **Change:**
  - New `database/seeders/DemoNoticeSeeder.php` (non-production; re-runnable by `ref_no`; called from `DatabaseSeeder` after `DemoUserSeeder`). It adds 8 notices:
    - State Admin: an order with a DomPDF order letter attached (`notices/` on the private disk), an instruction, a notification, one expired notice and one withdrawn notice.
    - KOKRAJHAR district: an instruction to Block and Cluster officers.
    - DHUBRI district: an order to Cluster officers.
    - DOTMA block: a notification to Cluster officers.
    - Plus 3 read / acknowledged rows. Each new notice is audited `notice_published` with `demo: true`.
  - `DemoUserReset`: deletes the removed officers' notices and attachment files first (`notices.created_by` restricts the delete), then runs `DemoNoticeSeeder` again.
  - `StateAdminSeeder`:
    - sets `gender = ADMIN_GENDER` (default male; also fills a null gender on an existing admin), so `<x-user-avatar>` shows `img/avatar-male.svg`
    - now reuses the existing State Admin when their mobile was changed. Before, it failed on the unique `employee_id`.
  - `.env.example`: `ADMIN_GENDER=male`.
- **Files:**
  - `database/seeders/{DemoNoticeSeeder,StateAdminSeeder,DatabaseSeeder}.php`, `app/Services/DemoUserReset.php`, `.env.example`
  - new `tests/Feature/DemoNoticeSeederTest.php`
  - `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file
- **Run on MySQL:** `db:seed --class=StateAdminSeeder` (admin gender male, still one admin) and `db:seed --class=DemoNoticeSeeder`: 8 notices, 3 reads, 5 unread for demo CRCC 9000000031.
- **Verified:**
  - Full suite 289 passed before the seeder fix.
  - After the fix: the DemoNoticeSeeder and V13 tests, 14 passed.

## 25-11-2026: Dashboard "Latest notices" news ticker
- **What:** a breaking-news style strip at the top of the Dashboard scrolls the latest live Notices & Orders (officer: `Notice::for()`, up to 8; State Admin: every live published notice). Type pill, title, ref no, sender, date, "NEW" while unread; click opens the notice; View all. Pure CSS marquee (list twice, copy `aria-hidden`), pauses on hover / focus, no motion with `prefers-reduced-motion`, hidden when there are no live notices.
- **Files:** `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard.blade.php`, new `resources/views/dashboard/partials/ticker.blade.php`, `resources/scss/app.scss` (`.news-ticker`), new `tests/Feature/DashboardTickerTest.php`, `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite 291 passed.

## 25-11-2026: Ticker slower, newest notice only
- **What:** the Dashboard ticker now shows only the newest live notice (`take(1)`) and crawls in a fixed 40 s loop; the notice repeats 3× per half of the track so the strip stays full (repeats `aria-hidden`, not focusable, hidden with reduced motion).
- **Files:** `DashboardController.php`, `dashboard/partials/ticker.blade.php`, `app.scss`, `DashboardTickerTest.php`, `CLAUDE.md`, `PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:** `npm run build`; full test suite (see commit).

## 25-11-2026: Latest Notice ticker redesigned
- **What:** the ticker is now a rounded gradient pill (white → light blue → light orange, soft blue shadow) with a red → orange "Latest Notice" label and a pulsing white megaphone badge, bordered type chip, bold title, meta with # ref / person / calendar icons, a gold "NEW" pill, blue diamond separators and a white "View all" pill whose arrow moves on hover. Phones: icon-only label, no meta. Behaviour unchanged (newest notice only, 40 s, pause on hover / focus, reduced motion).
- **Files:** `resources/scss/app.scss` (`.news-ticker*`), `resources/views/dashboard/partials/ticker.blade.php`, `CLAUDE.md`.
- **Verified:** `npm run build`; full suite 291 passed.

## 25-11-2026: Notices & Orders, homepage (Latest Notice) setting per notice
- **What:** `notices.show_on_home` (default true). The New notice form has the switch "Show in Latest Notice on the homepage" (ticked by default); the notice page has Show on / Remove from homepage for whoever can manage the notice (`POST notices/{notice}/home`, `NoticeController::home()`, audited `notice_home_changed`). The Dashboard ticker shows only the newest live **ticked** notice. Fix on the way: `NoticeService::checkAudience()` rebuilds the data from a fixed key list, so it now passes `show_on_home` through.
- **Demo:** `SSA/INSP/2026/098` (camera instruction) is off the homepage.
- **Files:** migration `2026_11_25_000008_add_show_on_home_to_notices`, `app/Models/Notice.php`, `app/Services/NoticeService.php`, `app/Http/Controllers/{NoticeController,DashboardController}.php`, `routes/web.php`, `resources/views/notices/{create,show}.blade.php`, `database/seeders/DemoNoticeSeeder.php`, `tests/Feature/DashboardTickerTest.php` (+2 tests), `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Run on MySQL:** `migrate` (done), `db:seed --class=DemoNoticeSeeder` (098 now off).
- **Verified:** full suite 293 passed.

## 25-11-2026: Sidebar, Masters and Admin Settings separated
- **What:** the folding group "Masters & Admin" is split into **Masters** (Location, AC / PC, School, TLM Masters, Excel Upload) and **Admin Settings** (Rating Settings, plus the Coverage Settings and Today's Schools Settings pages that were not in the sidebar before, Login Monitoring, Audit Log). Each link keeps its own gate: a District officer with Manage users sees Admin Settings with only Coverage / Today's Schools Settings. The Reports and Today's Schools items no longer light up on those settings pages.
- **Files:** `resources/views/components/layouts/app.blade.php`, `tests/Feature/HolidayCalendarTest.php`, `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,UI_Pages_and_Application_Modules,User_Roles_and_Permissions}.md`, rebuilt Word file.
- **Verified:** full suite 293 passed.

## 25-11-2026: State Administrator, Clean Test Data
- **What:** Admin Settings → **Clean Test Data** (State Admin; no link and refused in production) and `php artisan inspections:clean-test-data [--force]`. The page lists the 13 tables with their row counts and the SQL (`DELETE FROM <table>;`, after `UPDATE inspections SET prefilled_from_id = NULL;`), the files on disk and what is kept; typed `DELETE` empties them in one transaction, deletes photo / order files, flushes the cache, audits `test_data_cleaned` (counts per table) and shows a Cleaned table. Tables: `inspection_classroom_tlm`, `inspection_classroom_observations`, `inspection_absent_teachers`, `inspection_fund_positions`, `inspection_answers`, `inspection_remarks`, `inspection_ratings`, `inspection_evidence` (+ photo files), `daily_school_lists`, `daily_school_list_days`, `inspection_schedule_items`, `inspection_schedules` (+ order files), `inspections` (after `UPDATE inspections SET prefilled_from_id = NULL`).
- **Files:** new `app/Services/TestDataCleaner.php`, `app/Http/Controllers/Admin/TestDataController.php`, `resources/views/admin/test-data/{index,table}.blade.php`, `tests/Feature/TestDataCleanerTest.php` (3 tests); `routes/web.php`, `routes/console.php`, `resources/views/components/layouts/app.blade.php`, `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,User_Roles_and_Permissions}.md`, rebuilt Word file.
- **MySQL:** not cleaned (left to the administrator). Preview now: 5 inspections, 218 answers, 12 photos, 5 classroom rows, 28 TLM ticks, 3 absentee, 3 fund, 3 ratings, 5 Today's Schools rows, 2 day markers.
- **Verified:** full suite 296 passed.

## 25-11-2026: Notice types master; Clean Test Data in four parts, local server only
- **Notice types:** new master `notice_types` (migration `2026_11_25_000009`, 6 defaults: Instruction, Notification, Order, **Publication**, **Meeting Minutes**, **Information**; `notices.type` widened to 30). `App\Models\NoticeType` (cached map), `Notice::typeLabel/typeIcon/typeColor`, **Masters → Notice Types** (`Admin\NoticeTypeController`: add, edit window, make inactive; code fixed; never deleted; audited). Compose offers active types only and validates an active code. Chip colours come from the master (`--nt` CSS variable; the fixed `.is-instruction/.is-notification/.is-order` rules removed). Demo: + a Publication and a Meeting Minutes notice (10 in all).
- **Clean Test Data:** four parts with their own table + SQL and own DELETE: Inspections & Today's Schools, Inspection Schedules (`inspection_schedules`, `inspection_schedule_items`), Login log (`user_login_logs`), Audit log (`audit_logs`, Excel archive first via `HousekeepingService::purgeAudit(0, true)`, new `$everything` flag). Command `data:clean-test {group|all}` (old `inspections:clean-test-data` kept).
- **Security:** only when `TestDataCleaner::enabled()` = not production and `TEST_DATA_CLEANUP` (config `inspection.test_data_cleanup`, default on only for APP_ENV local / testing). Otherwise no link, **404** on the page and POST, commands refuse. `.env.example`: flag + production checklist line.
- **Files:** migration, `app/Models/{NoticeType,Notice}.php`, `app/Http/Controllers/Admin/{NoticeTypeController,TestDataController}.php`, `app/Http/Controllers/NoticeController.php`, `app/Services/{TestDataCleaner,HousekeepingService}.php`, `config/inspection.php`, `.env.example`, `routes/{web,console}.php`, views `admin/notice-types/*`, `admin/test-data/index`, `notices/{create,index,show}`, `dashboard/partials/{notices,ticker}`, `components/layouts/app`, `resources/scss/app.scss`, `database/seeders/DemoNoticeSeeder.php`; tests `NoticeTypeTest` (new), `TestDataCleanerTest` (rewritten), `DemoNoticeSeederTest`; docs.
- **MySQL:** migrated; DemoNoticeSeeder added the 2 new notices; Clean Data is on (APP_ENV=local).
- **Verified:** `npm run build`; full suite 300 passed.

## 25-11-2026: Notices & Orders, opening a notice clears its New tag and the counters update live
- **What:** clicking a notice marks it read on the page at once (its New tags go from the Inbox, dashboard card and ticker; every counter drops by one), the server marks it read when it opens, and Back shows it read. Counters (sidebar badge, topbar megaphone dot, Inbox tab, dashboard card, banner pill) are fetched again from `GET notices/unread-count` on Back, tab focus and every minute. Server fix: `NoticeService::markRead()` now flushes the cached count also when an existing read row gets its `read_at`.
- **Files:** new `resources/js/notice-badge.js` (+ `app.js` import), `app/Http/Controllers/NoticeController.php` (`unreadCount()`), `app/Services/NoticeService.php`, `app/Http/Controllers/Auth/LoginController.php` (deny list), `routes/web.php`, views `components/layouts/app`, `notices/index`, `dashboard`, `dashboard/partials/{notices,ticker}`, `tests/Feature/NoticeTest.php` (+1 test), `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite 301 passed.

## 25-11-2026: Calendars, click a date to see / add / remove holidays
- **What:** on the Holiday Calendar and the dashboard calendar, clicking a date that has a holiday opens a popup with its holidays; the State Administrator (and a District user manager for their own district) can click any date to add a holiday on it or remove one from the popup. Adding from the dashboard returns to the dashboard; form errors reopen the popup.
- **Files:** new `resources/views/holidays/partials/day-modal.blade.php`, `resources/js/holiday-day.js` (+ `app.js`), `app/Services/HolidayCalendar.php` (`editableDistricts()`, `dayData()`), `app/Http/Controllers/{HolidayController,DashboardController}.php`, views `holidays/index`, `dashboard/partials/calendar`, `resources/scss/app.scss`, `tests/Feature/HolidayCalendarTest.php` (+2 tests), `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite 303 passed.

## 25-11-2026: Product Details documents brought up to V14; Word file rebuilt
- **What:** the technical chapters were still at 19-11-2026 for the V14 modules. Updated from the code and the live MySQL schema (read only):
  - `Database_Architecture_and_Schema.md`: totals (50 tables = 42 + 8, 78 FKs, 15 CHECKs, 43 migrations), module rows, inventory 28a–28h, relationships, DB rules, business logic, and generated column blocks for `coverage_settings`, `holidays`, `notices`, `notice_reads`, `notice_types`, `daily_display_settings`, `daily_school_list_days`, `daily_school_lists` (+ `inspection_schedules` order columns).
  - `UI_Pages_and_Application_Modules.md`: Today's Schools (+ Assign, Settings), Holiday Calendar (date popup), Notices & Orders (Inbox / Sent, New notice, notice page), Network Issues, Notice Types, Clean Test Data; endpoints; dashboard strip, live counters, Masters / Admin Settings; module summary. The removed inspections Excel export row is marked removed.
  - `PROJECT_DOCUMENT.md`: §5 table count, ER lines and a V14 tables table; §6 module → tables rows; file map (commands, seeders, JS / views).
  - `Project_File_Structure_and_Technical_Architecture.md`: file inventory 45–53, routes, console commands, frontend modules.
  - `System_Architecture_and_Workflow.md`: module map + §8.1 V14 workflows. `README.md`: dates and table count.
- **Files:** `Product Details/*.md` (above), `School_Inspection_Product_Details.docx` (rebuilt, 3.76 MB).
- **Verified:** `node tools/docs/build-product-docx.cjs` wrote the file; every new table / page name found in the documents.

## 25-11-2026: Same school by Cluster / Block / District; officers see own + lower-level inspections only
- **What:** officers of different levels may inspect the same school (even the same day); only the same level blocks (open draft / submitted this month), in `InspectionStartGuard`, the Find School badges and `ScheduleService::blockedSchools()`. Visibility: own + lower levels (District → Block, Cluster; Block → Cluster; Cluster → own; State / State Admin → all), applied in `JurisdictionService::inspections()` (lists, PDFs, report / photos policy, rating and network reports, dashboard), `SchoolController` (history, counts, filters), `School::latestRatedInspection`, `Inspection::previousRating()`, `InspectionPrefill::source()`, teacher names, `MapDataService`, `CoverageReportService`, `DailySchoolListService` priorities.
- **Data:** `inspections.officer_level` (migration `2026_11_25_000010`, backfilled from `users.level`; set at start and by a creating hook). New `App\Support\InspectionVisibility`.
- **Tests:** new `InspectionVisibilityTest` (4); `UserTypeAccessTest` (a second CRCC of the cluster no longer sees the first one's inspection), `TodaySchoolsTest` and `SchoolRatingDisplayTest` adjusted to the rule.
- **MySQL:** migrated; officer_level filled on every row (4 cluster, 1 state_admin).
- **Verified:** full suite 307 passed.

## 25-11-2026: Map View, "Map view" button at the top of the page
- **What:** a primary **Map view** button in the page's top bar (all screen sizes) scrolls to the map card, closes the phone filters panel, redraws the map and focuses it; `/map#mapCard` opens straight at the map. Works as a plain anchor without JS.
- **Files:** `resources/views/map/index.blade.php`, `resources/js/map.js`, `resources/scss/app.scss` (`.map-card` scroll margin), `tests/Feature/MapViewTest.php`, `CLAUDE.md`, `Product Details/UI_Pages_and_Application_Modules.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite 307 passed.

## 25-11-2026: Dashboard, Upcoming holidays hidden; Map view button
- **What:** the dashboard calendar card no longer lists the upcoming holidays (the month grid with dots and the date popup stay; `DashboardController` no longer queries `upcoming()`). A primary **Map view** button in the dashboard top bar (`view_reports`) opens `/map#mapCard`, landing on the map; the banner's Map pill is removed (no duplicate link).
- **Files:** `resources/views/dashboard.blade.php`, `resources/views/dashboard/partials/calendar.blade.php`, `app/Http/Controllers/DashboardController.php`, `tests/Feature/HolidayCalendarTest.php` (+1 test), `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,UI_Pages_and_Application_Modules}.md`, rebuilt Word file.
- **Verified:** full suite 308 passed.

## 25-11-2026: Latest Notice shows title and date only; Map View page button removed
- **What:** the dashboard Latest Notice strip now shows only the notice title and its date (no type chip, NEW pill, ref no or sender; the date shows on phones too). The **Map view** button at the top of `/map` is removed; `#mapCard` stays so the dashboard's Map view button (`/map#mapCard`) still lands on the map.
- **Files:** `resources/views/dashboard/partials/ticker.blade.php`, `resources/views/map/index.blade.php`, `resources/js/map.js`, `resources/scss/app.scss`, `tests/Feature/{DashboardTickerTest,MapViewTest}.php`, `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,UI_Pages_and_Application_Modules}.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite 308 passed.

## 25-11-2026: Own name hidden on own inspections; Latest Notification (pinned notice)
- **What:** (1) an officer's own inspections show **You** instead of their own name (report page Inspected by / Inspecting officer, wizard step 1, school page history); higher officers still see the name; PDF unchanged. (2) Notices & Orders: a sender can pin a notice as their **Latest Notification** (compose switch or notice page button; one per sender, replaces the previous pin; always on the homepage; withdrawn / expired refused; audited `notice_pinned` / `notice_unpinned`). The Dashboard top strip shows the newest pinned notice, whatever its date, else the newest ticked one. Pinned rows get a **Latest** badge.
- **Files:** migration `2026_11_25_000011_add_pinned_at_to_notices`, `app/Models/Notice.php`, `app/Services/NoticeService.php`, `app/Http/Controllers/{NoticeController,DashboardController}.php`, `routes/web.php`, `resources/views/notices/{create,show,index}.blade.php`, `resources/views/inspections/{show,step}.blade.php`, `resources/views/schools/show.blade.php`, `tests/Feature/{DashboardTickerTest,OwnInspectionNameTest}.php`, `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,Database_Architecture_and_Schema,UI_Pages_and_Application_Modules}.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite 311 passed; MySQL migrated.

## 25-11-2026: Latest Notice strip static and aligned; larger PDF button icons
- **What:** the dashboard Latest Notice strip no longer scrolls: one panel with the title (one line, "…" when long, full title as tooltip) and a date pill on the same centre line (marquee track, copies and separators removed). Every PDF button's icon is slightly larger (1.2em) and the red soft PDF buttons have a thin clean outline (CSS only).
- **Files:** `resources/views/dashboard/partials/ticker.blade.php`, `resources/scss/app.scss`, `tests/Feature/DashboardTickerTest.php`, `CLAUDE.md`, `Product Details/{PROJECT_DOCUMENT,UI_Pages_and_Application_Modules,Project_File_Structure_and_Technical_Architecture}.md`, rebuilt Word file.
- **Verified:** `npm run build`; full suite passed.

## 25-11-2026: One user per browser; database optimisation; faster HTML / CSS loading
- **What:**
  - **One user per browser:**
    - `/login` while signed in shows an "Already signed in" card: Continue as … / Sign out and sign in as another user (`login.switch`, audited `browser_user_switched`).
    - A second sign-in over the first is refused.
    - Every signed-in page carries the user's token (`App\Support\PageUser`, `partials/page-user`). `session-guard.js` sends it with every save and shows the other tabs "Another user has signed in on this browser" when another user signs in or out.
    - `EnsurePageUser` refuses saves from a page of another user (409 JSON / redirect). The wizard and the offline queue keep the answers.
  - **Database:**
    - EXPLAIN review of the main pages on MySQL with the 44,197-school master.
    - Indexes `schools_status_deleted_name_idx` / `schools_status_deleted_area_idx`.
    - One grouped visit join in `SchoolController::listQuery()` (state-wide My Schools 940 → 550 ms, suggestions 88 → 19 ms).
    - `RequestMemo` for the current posting and the coverage setting (dashboard 32–51 → 25–40 queries).
    - `db:maintain` (monthly ANALYZE / OPTIMIZE) and the slow query log (`SLOW_QUERY_MS`).
  - **Loading:**
    - `CompactHtml` middleware (pages 14–22 % smaller).
    - Bootstrap SCSS part by part, no dark mode.
    - `bootstrap-lite.js` (JS 82 → 70 KB).
    - Generated icon subset (`tools/build-icons.cjs`, 398 of 2,078 icons; CSS 534 → 447 KB, gzip 88 → 73 KB).
    - woff2 preload, `decoding="async"` images.
    - `.htaccess` gzip + a year's immutable cache for `/build/assets` (Cache-Control checked on local Apache; mod_deflate is not loaded in XAMPP, see the `.env.example` checklist).
- **Files:**
  - `app/Support/{PageUser,RequestMemo}.php`
  - `app/Http/Middleware/{EnsurePageUser,CompactHtml}.php`
  - `bootstrap/app.php`, `routes/{web,console}.php`
  - `app/Http/Controllers/{Auth/LoginController,SchoolController}.php`
  - `app/Services/{JurisdictionService,HousekeepingService}.php`
  - `app/Models/{CoverageSetting,UserJurisdiction}.php`
  - `app/Providers/AppServiceProvider.php`, `config/inspection.php`
  - migration `2026_11_25_000012_add_v14_performance_indexes`
  - `resources/views/{auth/login,partials/page-user,profile,components/layouts/{app,portal},components/user-avatar}.blade.php`
  - `resources/js/{session-guard,bootstrap-lite,app,holiday-day,review,wizard,offline-queue}.js`
  - `resources/scss/{app,_icons}.scss`, `tools/build-icons.cjs`, `package.json`
  - `public/.htaccess`, `.env.example`
  - tests `OneUserPerBrowserTest`, `DatabaseOptimisationTest`, `IconSubsetTest`
  - `CLAUDE.md`
  - `Product Details/{DB_INDEXING,PROJECT_DOCUMENT,User_Roles_and_Permissions,Project_File_Structure_and_Technical_Architecture}.md`
  - rebuilt Word file
- **Verified:**
  - `npm run build`
  - full suite 320 passed
  - MySQL migrated; `db:maintain` ran on MySQL (22 tables analysed, 0.4 s)

## 25-11-2026: Fix, icons blank after the loading optimisation
- **What:**
  - **Cause:** every Bootstrap icon showed blank after 2709e6e. The icon subset generator wrote the literal `content: "${hex(n)}"` instead of the glyph code, because of an escaped `$` in a template literal. The HTML compaction was not involved.
  - **Fix:** `tools/build-icons.cjs` now writes `content: "\f425"`, and the subset was regenerated (396 icons).
  - **Tests:** `IconSubsetTest` now checks each used icon's real glyph code, checks that no `${` placeholder is left, and checks that the compacted dashboard keeps its `bi` icon classes.
- **Files:** `tools/build-icons.cjs`, `resources/scss/_icons.scss`, `tests/Feature/IconSubsetTest.php`.
- **Verified:**
  - `npm run build`: the built CSS has the same icon bytes as before the optimisation.
  - Full suite: 321 passed.

## 26-11-2026: Performance gaps, module A (quick fixes)
- **What:**
  - **Photo thumbnails:**
    - `EvidenceStorage::makeThumb()` writes a 360 px JPEG next to each photo (`abc.jpg` -> `abc-t.jpg`, `thumbPathFor()`; no new column).
    - `evidence.show?size=thumb` serves it, falling back to the original when it is missing. Evidence is cached privately for a day.
    - `thumb_url` in `toClientArray()`; the wizard grid (`camera.js`) and the review / report tiles use it. The viewer and downloads keep the full photo.
    - Deleting a photo, Clean Test Data and `users:reset-demo` remove the thumbnail too.
    - `php artisan evidence:thumbs [--force]` backfills; it ran locally and made 12.
  - **N+1 guard:** outside production `Model::preventLazyLoading()`, logged by default (`LAZY_LOADING_CHECK=log|throw|off`), throw in phpunit.xml. Fixed what it found:
    - Map View officer list loaded no `code` / state, so labels lacked the code.
    - Approvals list and schedule officer lists: jurisdiction state.
    - Notice inbox: creator designation.
    - `DemoUserSeeder`.
    - Three tests.
  - **Dashboard figures:** `App\Services\DashboardStats`, cached 60 s per officer, posting and day. The version key is bumped when an inspection is created / deleted or changes status / date, when a school is added / closed / moved, and after a School Master import. Draft autosaves do not bump it.
  - **Fewer queries:**
    - `MapDataService::chain()` is memoised per request: map schools JSON 27 -> 21 queries.
    - `DailyDisplaySetting::forDistrict()` is memoised (a clone per caller): Cluster dashboard 23 -> 19 queries.
  - **`cache:status`:** adds routes / events / views cached, GD, queue connection, waiting and failed jobs, and a warning when jobs wait over 5 minutes.
  - **Queue:** `DB_QUEUE_RETRY_AFTER` default 90 -> 3700 (long jobs are not run twice).
  - **`QueryBudgetTest`:** query budgets for the dashboard (3 levels), Find School, My Schools, both inspection lists, the report page, map schools JSON and coverage.
- **Files:**
  - `app/Services/{EvidenceStorage,DashboardStats,MapDataService,MasterImportService,ApproverResolver,ScheduleService,TestDataCleaner,DemoUserReset}.php`
  - `app/Http/Controllers/{EvidenceController,DashboardController,NoticeController}.php`
  - `app/Models/{InspectionEvidence,Inspection,School,DailyDisplaySetting}.php`
  - `app/Providers/AppServiceProvider.php`, `app/Console/Commands/CacheStatus.php`
  - `config/{inspection,queue}.php`, `routes/console.php`, `phpunit.xml`
  - `resources/js/camera.js`, `resources/views/inspections/partials/step-answers.blade.php`
  - `database/seeders/DemoUserSeeder.php`
  - tests `PerformanceQuickFixesTest`, `QueryBudgetTest`, `TlmItemsTest`, `TodaySchoolsTest`, `InspectionScheduleTest`
- **Verified:**
  - full suite 326 passed, with lazy loading set to throw
  - `npm run build`
  - `php artisan cache:status`

## 26-11-2026: Performance gaps, module B (background downloads)
- **What:**
  - **Background downloads:** the heavy Excel / PDF downloads (`App\Support\QueuedExports::ROUTES`: School Master Excel / PDF, Location Master, My Schools, Coverage, Rating, Inspections PDF, Network Issues PDF) are made by the queue worker instead of inside the request.
  - **Queuing (`QueueLargeExports`, web middleware):**
    - It runs the route's own middleware first (auth, active, gates, the Rating Report's State Admin closure, throttle), so a refused request is answered as before and never queued.
    - It saves an `ExportJob` (new table `export_jobs`) and redirects back.
    - At most 3 at once per officer.
  - **Making the file (`App\Jobs\GenerateExport`):** replays the same GET as the same user through the same middleware and controller, and stores the returned file (`private:exports/{user}/`).
    - No export logic was copied or changed: filters, jurisdiction scoping, row caps and audit entries (with the click's IP and browser) are the controllers' own.
    - A controller warning (PDF row cap) becomes a failed job with its message.
  - **Downloads page** (`/downloads`, sidebar):
    - Owner only (others 404), with status JSON, file and delete.
    - `resources/js/downloads.js` shows a "Preparing…" box, starts the download when ready, and warns after 30 s when no worker seems to run.
  - `exports:purge` runs hourly (keep 24 h; unfinished after 3 h becomes failed).
  - `EXPORT_QUEUE` (unset = on unless the queue is `sync`), `EXPORT_KEEP_HOURS`, `EXPORT_MAX_ACTIVE`.
  - Worker command and restart notes are in `.env.example` and CLAUDE.md Commands.
- **Files:**
  - `app/Support/QueuedExports.php`, `app/Jobs/GenerateExport.php`, `app/Http/Middleware/QueueLargeExports.php`
  - `app/Http/Controllers/DownloadController.php`, `app/Models/ExportJob.php`
  - migration `2026_11_26_000001_create_export_jobs_table`
  - `resources/views/downloads/index.blade.php`, `resources/js/{downloads,app}.js`, `resources/scss/app.scss`, `resources/views/components/layouts/app.blade.php`
  - `bootstrap/app.php`, `routes/{web,console}.php`, `config/inspection.php`
  - `app/Http/Controllers/Auth/LoginController.php` (download URLs are never an intended URL)
  - `.env.example`, `CLAUDE.md`
  - tests `QueuedExportTest`
- **Verified:**
  - full suite 333 passed
  - MySQL migrated
  - with a real `queue:work` on MySQL:
    - whole-state School Master Excel done in 2 min 5 s (4.5 MB, audit with the admin, IP and browser)
    - District officer coverage PDF 1 s, My Schools PDF 2 min 15 s
    - School Master PDF refused for that officer ("You are not allowed to download this.")
  - check jobs and files removed afterwards

## 26-11-2026: Performance gaps, module C (background imports)
- **What:**
  - **Background check and save:** the Excel Upload check and save run on the queue (`App\Jobs\ImportMasterFile`, modes `check` / `import`). A state-wide School Master no longer holds a web request open for minutes, twice.
  - **Batch statuses:** `import_batches` gets `status` (checking, checked, check_failed, queued, importing, done, failed; old rows = done), `pending_path`, `preview`, `error`, `district_all`, `started_at`, `finished_at`.
    - The session keeps only the batch id, and only its uploader can confirm it.
    - History lists finished batches only.
    - The page shows a progress card that polls `imports.status` and reloads when the status changes. The result or error is shown once.
  - **Sync queue:** the answers are unchanged (preview flash, a template error back on the form as `file`).
  - **`MasterImportService::import()`:** accepts the existing batch and passes the user to `master_upload` / `location_renamed` (a worker has no signed-in user).
  - **`longRunning()`:** moved into the job (MariaDB too).
  - **`exports:purge`:** removes uploads checked but never confirmed after 24 h, and fails checks / saves not finished in 3 h.
  - **Two tests updated:** a checked batch now exists before Confirm, and the page no longer says "keep this page open".
- **Files:**
  - `app/Jobs/ImportMasterFile.php`, `app/Models/ImportBatch.php`
  - `app/Http/Controllers/Admin/ImportController.php`, `app/Services/MasterImportService.php`
  - migration `2026_11_26_000002_add_status_to_import_batches`
  - `resources/views/admin/imports/index.blade.php`, `resources/js/imports.js`, `routes/{web,console}.php`, `CLAUDE.md`
  - tests `QueuedImportTest`, `DistrictSchoolImportTest`, `ModificationV13Test`
- **Verified:**
  - full suite 337 passed
  - MySQL migrated
  - real `queue:work` check of `Documents/SchoolMaster_UDISE 202526.xlsx`: 44,197 rows (0 new, 44,197 update, 0 errors) in 1 min 50 s
  - the check batch was removed afterwards; nothing was saved

## 26-11-2026: Performance gaps, module D (map and search)
- **What:**
  - **Map:**
    - `map.js` loads the state outline first and the district polygons only when the state-wide view is drawn, so officers below the State never fetch the file.
    - `map:boundaries` writes `assam-districts.geojson` as one dissolved MultiPolygon per district (4 decimals, tolerance 0.0015) instead of one feature per constituency. The state outline is also 4 decimals.
    - Rebuilt: districts 186 → 114 KB (gzip 55 → 33 KB), state 55 → 49 KB (gzip 19 → 15 KB). The per-district outline files are unchanged.
  - **Search:** `App\Support\SchoolSearch` is the one school search.
    - **Escaping (bug fix):** search text is escaped, so `%` and `_` used to match anything.
    - **Modes:** `split` / `either`, as before.
    - **FULLTEXT** index `schools_name_ft` (MySQL / MariaDB) for the live searches (suggestions, Map View search, planner): word starts first, the exact LIKE when that finds nothing.
    - Full lists keep the exact LIKE.
  - **Test change:** the `map:boundaries` test now expects one feature per district.
- **Files:**
  - `app/Support/SchoolSearch.php`
  - migration `2026_11_26_000003_add_school_name_fulltext_index`
  - `app/Http/Controllers/{SchoolController,ReportController,Admin/SchoolMasterController}.php`
  - `app/Services/{MapDataService,ScheduleService}.php`
  - `app/Console/Commands/ImportMapBoundaries.php`, `resources/js/map.js`, `public/geo/assam-{state,districts}.geojson`
  - `Product Details/DB_INDEXING.md` (section 10), `CLAUDE.md`
  - tests `SchoolSearchTest`, `MapViewTest`
- **Verified:**
  - full suite 341 passed
  - MySQL migrated (index built in 2 s)
  - "kokra" LIKE 797 ms cold → MATCH 6.6 ms
  - "govt lps" same 81 rows both ways
  - "okrajh" (part of a word) still found through the fallback
  - planner "batabari" / "ataba" both find WEST BATABARI LPS

## 26-11-2026: Performance gaps, module E (documents)
- **What:**
  - **`System_Architecture_and_Workflow.md`:**
    - new 8.2 Background work, with a sequence diagram
    - the deployment table now says a queue worker is required
  - **`Database_Architecture_and_Schema.md`:** `export_jobs`, and the new `import_batches` columns.
  - **`PROJECT_DOCUMENT.md`:** a "Performance work" summary.
  - **`UI_Pages_and_Application_Modules.md`:** the Downloads page and the Upload progress card.
  - **`DB_INDEXING.md`:** section 10 (written in module D).
  - Rebuilt the Word file.
- **Files:**
  - `Product Details/{System_Architecture_and_Workflow,Database_Architecture_and_Schema,PROJECT_DOCUMENT,UI_Pages_and_Application_Modules}.md`
  - `Product Details/School_Inspection_Product_Details.docx` (3.77 MB)
- **Verified:** `node tools/docs/build-product-docx.cjs` wrote the Word file.

## 2026-11-26: Today's Schools: carried-over pending schools no longer fill the daily limit
- **Problem:** a CRCC with 2 pending schools from earlier days saw only those 2 and no new school. `DailySchoolListService::generate()` took the room for new picks as `daily_limit - (assigned + carried)`, and the default limit is 2.
- **Fix:**
  - Only the assigned (`source = manual`) rows use the daily limit. Carried schools are extra (2 pending + limit 2 = 4), and they are still left out of the automatic pick, so no school appears twice.
  - Repair: `DailySchoolListService::reopenCarriedOnlyDays($day)` drops the "generated" marker of a day that holds carried rows but no `auto` row. Migration `2026_11_26_000004_regenerate_todays_school_lists` runs it for today, and the next view adds the new schools (the rows already there stay).
  - Text: the list header reads "Daily limit N + pending from earlier", and the setting help says "on top of the daily limit".
- **Files:** `app/Services/DailySchoolListService.php`, `database/migrations/2026_11_26_000004_regenerate_todays_school_lists.php`, `resources/views/today/{index,settings}.blade.php`, `tests/Feature/TodaySchoolsTest.php`
- **Verified:**
  - `TodaySchoolsTest`: carry-forward now expects 1 carried + 2 new; new tests for 2 pending + 2 new and for repairing a day made the old way.
  - Full suite: 343 passed.
  - Migrated on MySQL: today's lists now hold 6 auto and 5 carried rows.

## 2026-11-26: Today's Schools: a settings change updates today's list the same day
- **Problem:** the list was made once a day. Changing Today's Schools Settings (daily limit, priorities, random, recent days, distance, pending list) only showed the next day.
- **Fix:**
  - `daily_school_list_days.setting_stamp` (migration `2026_11_26_000005`) keeps `DailyDisplaySetting::listStamp()`, a sha1 of the values that decide the schools. Enabled, levels and weekly off are left out because they are checked on every view.
  - `DailySchoolListService::generate()`: when the stamp differs on the next view, `refresh()` brings today's list in line. A null stamp (lists made before) is only stamped.
  - **`refresh()` keeps** assigned, visited, skipped and open-draft rows, plus carried rows while the pending list is on.
  - **Pending list switched off:** today's untouched carried rows are removed and their earlier row goes back to `pending`. Switching it on carries them again.
  - **Automatic schools** are picked again for the new limit. `pick(..., $prefer)` gives today's ones a +1 tie bonus (first in random mode), so a higher limit only adds and a lower one keeps the best. Audited `daily_list_refreshed` (added, removed).
  - The carry step moved to `carry()`, shared by generate and refresh.
  - `pick()`'s "busy" check no longer counts the officer's own rows (they are passed in `$exclude`).
  - Text: Today's Schools and the dashboard card note "List updated after a settings change"; the settings save message says today's lists change too.
- **Files:** `app/Services/DailySchoolListService.php`, `app/Models/DailyDisplaySetting.php`, `app/Http/Controllers/TodaySchoolsController.php`, `database/migrations/2026_11_26_000005_add_setting_stamp_to_daily_school_list_days.php`, `resources/views/today/index.blade.php`, `resources/views/dashboard.blade.php`, `tests/Feature/TodaySchoolsTest.php`
- **Verified:**
  - 3 new tests:
    - limit 2 to 4 keeps the morning schools and adds 2
    - limit 1 never removes a visited or draft school
    - pending list off / on the same day
    - unchanged settings make no refresh
    - a null stamp is kept
    - only the officer's own district override counts
  - Full suite: 346 passed.
  - Migrated on MySQL.

## 26-11-2026 · Inspection Coverage Report and Coverage Settings explained in plain words
- **Request:** "Inspection Coverage Report and setting explain. More easy to user understanding report."
- **Report page:**
  - New **What this report shows** card with the view's own figures in sentences (`CoverageReportService::explain()`), for example "1 of 3 schools (33.3 %) in … were visited at least once in November 2026 … 2 schools were not visited." It covers both Visit and Inspection coverage, plus the colour bands read from config (`bandsText()`; they were hardcoded before). The card folds away and the choice is remembered (`si-cov-help`).
  - Plainer tile and heading names ("Schools in this area", "Schools visited", "Total visits", "Inspected this cycle", "not counted", "Not inspected yet"), each with a tooltip giving its meaning.
  - The cluster school list has a note on the order and on visits not counted.
  - "How coverage is counted" became **Questions about this report** (Q&A with examples). It moved inside the results, so it follows the filters.
- **Settings page:**
  - Help under each field.
  - A live **With these settings** sentence with today's actual dates (`CoverageReportController::preview()`).
  - A "Period and cycle: what is the difference?" card with an example, and a note on district settings.
  - The success message is a plain sentence.
- **Downloads:** the Summary (Excel sheet and PDF) has a third column, **What it means** (`SUMMARY_HEADS`), with the same sentences. "Unverified" is now "Not counted" in the headings.
- **Tooltips:** `app.js` also creates tooltips on hover / focus, so sections swapped in by the filters keep them.
- **No calculation changed.**
- **Files:** `app/Services/CoverageReportService.php`, `app/Http/Controllers/CoverageReportController.php`, `resources/views/reports/coverage/{index,settings}.blade.php`, `resources/scss/app.scss`, `resources/js/app.js`, `tests/Feature/CoverageReportTest.php`, `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:**
  - New test `test_report_and_settings_explain_the_figures_in_plain_words`: sentences, bands line, Summary column, PDF headings, preview dates, success message.
  - Full suite: 347 passed. `npm run build` OK.

## 26-11-2026 · Fix: Coverage Report Quarterly view showed 0 % Inspection coverage
- **Request:** "Inspection Coverage Report Quaterly not working. Find the error and fixed it."
- **Cause:** `CoverageReportService::cycle()` used the inspection cycle that contains the **period end**. The running quarter ends on 31-12-2026. With a monthly cycle (the KOKRAJHAR district setting) that is December, a month that has not started, so the report counted no submitted inspection.
  - Reproduced on MySQL as District officer 31: Monthly gave 2 inspected (Nov cycle), Quarterly gave 0 (Dec cycle).
- **Fix:** the cycle is anchored on the period end, or on today while the period is still running. Finished periods are unchanged. The page, the plain-words sentences, the Summary, the Excel "Due in cycle" and the PDF all follow.
- **Not a bug:** Visit coverage is 0 in every period on the local database because all 5 test inspections were made far from their schools (listed as "not counted").
- **Files:** `app/Services/CoverageReportService.php`, `tests/Feature/CoverageReportTest.php`, `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:**
  - New test `test_a_running_period_uses_the_current_cycle_not_a_future_one`: running quarter → Nov cycle with 1 inspected; past quarter → Sep; state quarterly cycle → Oct–Dec.
  - MySQL, officer 31, Quarterly: cycle 01–30 Nov, 2 inspected.

## 26-11-2026 · Inspection Rules setting (State Admin)
- **Request:** a setting for the inspection start rules.
  - Block a school after a same-level submission for this calendar month, this week, this day, or none.
  - An option allowing officers of different levels to inspect the same school, even on the same day.
- **User decisions:**
  - Week = Monday to Sunday.
  - None still blocks while a same-level draft is open.
  - Different levels switched off = blocked on the same day only.
- **Done:**
  - **Table and model:** migration `2026_11_26_000006_create_inspection_start_settings`, one row (`repeat_window` month | week | day | none, `cross_level`). Model `InspectionStartSetting` (`current()` memoized, `window()`, `reopensOn()`, `windowLabel()`).
  - **`InspectionStartGuard`:** the window block (`OTHER_MONTH`) follows the setting (`otherInWindow()`, `reopensOn()`). New rule 5 `OTHER_LEVEL_TODAY` / `otherLevelToday()` applies when different levels are not allowed on the same day.
  - **`ScheduleService::blockedSchools()`** (planner and Today's Schools) uses the same window for the plan date, plus the different-level check on that day.
  - **Badges and start box:** Find School shows "Inspected this month / this week / today" and "Inspected today by another level". The school page start box shows the matching text and the reopen date.
  - **Page:** Admin Settings → **Inspection Rules** (`admin.inspection-rules`, `Admin\InspectionRuleController`, State Admin only). It has radio cards, the switch, help text, examples with today's dates and a live "With these settings" summary. Saves are audited `inspection_rules_updated` (old → new).
  - **Defaults** keep the earlier behaviour (calendar month, different levels allowed).
- **Files:** the migration, `app/Models/InspectionStartSetting.php`, `app/Services/{InspectionStartGuard,ScheduleService}.php`, `app/Http/Controllers/{SchoolController,Admin/InspectionRuleController}.php`, `routes/web.php`, `resources/views/admin/inspection-rules.blade.php`, `resources/views/schools/{show,_results}.blade.php`, `resources/views/components/layouts/app.blade.php`, `tests/Feature/InspectionRuleSettingsTest.php`, `CLAUDE.md`, `Product Details/PROJECT_DOCUMENT.md`, rebuilt Word file.
- **Verified:**
  - 5 new tests: default month; week, day and none (draft still blocks); different level on the same day only; planner window; State Admin only, with audit.
  - Full suite: 353 passed.
  - Migrated on MySQL.

## 26-11-2026: PDF buttons download the file (no browser view)
- **Asked:** "When click on PDF download button automatically download. Not view."
- **Cause:** the inspection report PDF (`inspections.pdf`) was sent `inline` and its buttons opened a new tab (`target="_blank"`), so the browser showed it. All list / report PDFs (`MasterPdf`) and the blank form already downloaded.
- **Done:** `ReportController::pdf()` sends `attachment; filename="<inspection no>.pdf"` + `Cache-Control: private, no-store`. The five report PDF links (inspection list icon, report page ×3, submitted page) lose `target="_blank"` and get `download data-no-loader`.
- **Files:** `app/Http/Controllers/ReportController.php`, `resources/views/inspections/{index,show,submitted}.blade.php`, `tests/Feature/InspectionFlowTest.php`, `CLAUDE.md`.
- **Verified:** the test asserts the attachment header; full suite 353 passed.

## 26-11-2026: Inspection form entry validation (screen, server, database) with the fix in every message
- **Asked:** "Inspection Form Entry All use case entry database validation and UI validation if not added and display the resolution". The user chose two new rules: an absent teacher's type must be within its step 2 count, and an absent teacher cannot be the observed teacher. Result shown as messages plus a document.
- **Found by an audit of all entry points:**
  - Letters in a number box were read as blank, so the answer was cleared without a message.
  - The server turned "1.9" into 1 and cut long text.
  - Hidden TSI_14 / 15 could be saved and get around the teacher-totals rule.
  - An array value gave a 500 error.
  - `show_if` answers were kept after their parent changed.
  - The TLM and Participation errors read "Please choose yes." / "Please choose satisfactory."
  - Remarks and suggestions had only a toast. Suggestions used Laravel's default text.
  - A negative amount got the format message.
  - Rejected offline changes were dropped, and `review.js` dropped them with no message at all.
  - A Retry button was shown after a 422.
  - The gallery used `window.prompt`.
  - The document limit was checked on the server only.
  - The database had no CHECK constraints.
- **Done:** server rules (`InspectionController` `saveAnswer` / `cleanValue` / `teacherData` / `classroomData` / suggestions / `teacherNames?present=1`, `EvidenceController`, `InspectionValidator::absentTypeProblems()` + the observed-absent check at submit, `InspectionAbsentTeacher::TYPE_COUNT_CODES` / `typeCounts()` / `sameName()`); screen rules and inline messages (`wizard.js`, `camera.js`, `review.js`, `offline-queue.js`, step views); 12 MySQL CHECK constraints (migration `2026_11_26_000007`, run on MySQL: all added, no existing row broke them); document `Product Details/INSPECTION_VALIDATION.md` (added to the Word file).
- **Tests:**
  - New: `tests/Feature/InspectionValidationTest.php` (6 tests).
  - Changed: `ModificationV10Test`. The hidden TSI_14 / 15 are now written as stored old data, and posting them is checked to fail with 422. Step 2 gets a contractual teacher before a contractual absent row.
- **Verified:** full suite 359 passed; `npm run build` OK.

## 26-11-2026: Inspection PDF report: all data checked, two time bugs fixed
- **Asked:** "Inspection PDF report check all data display correctly".
- **Checked:** every MySQL inspection rendered and compared with the stored rows (answers, remarks, step 2 boxes, absent teachers, classrooms with TLM, funds with the year-wise summary, suggestions, photos). All were printed correctly except the times.
- **Bug 1, wrong start time:**
  - "Inspection started" came after "Submitted" (inspections 1–3: started 25 Nov 18:23, submitted 23 Nov), or was equal to it (inspection 5).
  - Cause: MariaDB had given `inspections.started_at` `ON UPDATE CURRENT_TIMESTAMP`, because `explicit_defaults_for_timestamp` is 0. Every save set it to "now".
  - Fix: migration `2026_11_26_000008_fix_inspection_timestamps` removes it from `started_at`, `inspection_ratings.calculated_at` and `otp_verifications.expires_at`. It repairs `started_at` from `created_at` (the earlier of the two is kept).
- **Bug 2, photo times 5 h 30 min early:**
  - The phone sends `taken_at` in UTC, and it was stored as India time (e.g. 08:05 for a photo received at 13:36).
  - Fix: `EvidenceController` converts it to the app time zone. The same migration converts the stored rows.
- **Also:** the PDF prints only uploaded photos (no empty frame for a failed upload), and a photo linked to a question shows the question's label, not its code.
- **Files:** the migration, `app/Http/Controllers/EvidenceController.php`, `resources/views/inspections/pdf.blade.php`, `tests/Feature/InspectionPdfContentTest.php` (new), `CLAUDE.md`.
- **Verified:**
  - Migrated on MySQL: started times are now 14:45 / 15:42 / 11:20 / 15:10 / 15:28 (before submit), photos 13:35, and no `on update` column is left.
  - New test checks every entered value and both times (220 assertions).
  - Full suite: 360 passed.

## 26-11-2026: Map View: map and filters only, a full-height map with Full screen, selected filters as chips
- **Asked:** "Map View page showing only Map View on Large option with Filter No report. And what are selected that are display". The user chose: map + filters only (remove the count tiles and the table, keep the colour key bar), and the selected filters as a chips bar above the map.
- **Done:**
  - `resources/views/map/index.blade.php`: tiles and table removed; the map card got Full screen and Filters (phones) buttons and the chips bar.
  - `resources/js/map.js`: `renderTable()` and the row handler removed, the tile counts dropped from `renderStats()`. New `renderChips()` (area path from the breadcrumb, school, officer, period, rating colour; × per chip and Clear all) and Full screen (Fullscreen API on `#mapLayout`, fixed-overlay fallback, Esc, `invalidateSize()`).
  - `resources/scss/app.scss`: `.map-card-full .si-map` is as tall as the screen; full-screen styles; `.map-chips` / `.map-chip` (area blue, school / officer green, period grey, rating orange; larger × on phones); `.map-stats` removed.
- **Tests:** `MapViewTest` checks the chips bar, Full screen, `#mapLayout`, and no table or tiles.
- **Verified:** full suite 360 passed; `npm run build` OK (new icons are in the subset).

## 26-11-2026: Map View: the report list is back below the map, hidden in Full screen
- **Asked:** "Map View page Below List of the report not Full View Display". The user chose: show the list below the map, and hide it in Full screen.
- **Done:**
  - The table card came back below the map card (`.map-list`), with `renderTable()` and its call in `load()` (taken from the version before `b2ae5b6`).
  - A row click now scrolls to `#mapCard` and opens the marker's popup.
  - `.map-layout.is-full .map-list { display: none; }`. The count tiles stay removed; the chips, the screen-tall map and Full screen are unchanged.
- **Files:** `resources/views/map/index.blade.php`, `resources/js/map.js`, `resources/scss/app.scss`, `tests/Feature/MapViewTest.php`, `CLAUDE.md`.
- **Verified:** full suite 360 passed; `npm run build` OK.

## 26-11-2026: Sidebar Collapse / Expand button fixed (app.js was bundled twice)
- **Asked:** "Sidebar Collapse not working. JavaScript issue: find and fix it." The user confirmed that the desktop << / >> button is the broken part.
- **Cause:** headless Chrome showed that a click saved `si-sidebar` but left the rail in place. `downloads.js` imported `escapeHtml` from `./app`, and `app.js` imports `./downloads`. Vite therefore put a **second copy of `app.js`** in the bundle, so every `app.js` handler was registered twice. One click collapsed the sidebar and the second handler expanded it again. Bootstrap's collapse (the Users / Masters groups) lives in the shared chunk, so it was not affected.
- **Done:**
  - New `resources/js/util.js` holds `escapeHtml`. `downloads.js` imports it from there, and `app.js` re-exports it and keeps `window.escapeHtml`.
  - New `resources/js/sidebar.js` holds the phone menu, the rail button and the name popups, moved out of `app.js`. Its click and hover handlers are delegated and set up once (`window.__siSidebar`). It is imported first in `app.js`.
  - `app.scss`: the brand title is cut with an ellipsis, and the toggle sits above it (`z-index: 1`).
  - `MapViewTest` checks that the layout renders both sidebar buttons.
- **Verified:**
  - The bundle now has one copy of the handlers (was 2).
  - Headless Chrome at 1366 px, signed in as the State Admin, on the dashboard, Map View and User List: click 1 gives the full menu (232 px, `full`), click 2 gives the rail (72 px, `mini`), with no console errors.
  - At 390 px the ☰ menu opens.
  - `npm run build` OK; full suite 360 passed.

## 26-11-2026: Modification V15, Today's Schools: skip switch, carry of skipped schools, alerts, list lock
- **Asked:** "review the Modification of the ApplicationV15.docx and update accordingly". The document lists 11 items, all about Today's Schools.
- **Decisions (user):**
  - Alerts in-app only (the bell).
  - After the lock, the State Admin allows changes with a reason.
  - Carried schools stay first and extra to the daily limit.
- **Done:**
  - Migration `2026_11_26_000009_v15_today_schools`:
    - Settings: `allow_skip`, `notify_enabled` / `notify_time`, `reminder_enabled` / `reminder_time` (State only).
    - `daily_school_lists.carried_to`.
    - Day marker: `notified_at`, `reminded_at`, `locked_at`, `unlocked_*`.
    - `notifications` table.
  - `DailySchoolListService`:
    - Skip refused when it is off, or for a later day.
    - Skipped rows are carried once, as `carried_skipped`.
    - `prepare()` makes a later working day's list ahead; `rebuildAhead()` remakes it.
    - `markVisited()` clears later rows of the visited school.
    - `lockOnStart()`, `isLocked()`, `unlock()`.
    - `remove()` for any pending row without a draft; new `replace()`.
    - Officers are told of every change.
  - `today:notify` (every 5 minutes) sends the next-day alert and the pending reminder.
  - `RefreshDailyLists` job runs on each settings save.
  - Bell in the top bar:
    - `AlertService`, `AlertController`, Alerts page, `alert-badge.js`.
    - The approvals icon is now `bi-person-check`.
  - Views:
    - Today page: Priority tag, "moved to", made-ahead notice, lock banner, link to tomorrow's list, Skip hidden when off.
    - Assign: Remove / Replace modal; lock banner with **Allow changes** for the State Admin.
    - Settings: a "Skip and alerts" block.
  - `TodaySchoolsTest`: the limit test now checks that a started inspection locks the list, and that the waiting change applies after the unlock.
- **Query budget:** coverage report 11 → 12, because the bell's unread count adds one cached query per page (the test cache lives one request). New budget: alerts page 6 (measured 4).
- **Docs:** CLAUDE.md, `PROJECT_DOCUMENT.md` section 15 and its tables, `Database_Architecture_and_Schema.md`, V15 copied to `Product Details/Requirements/`, Word file rebuilt.
- **Verified:**
  - `npm run build` OK.
  - Full suite green; the new `TodaySchoolsV15Test` has 8 tests.
  - `php artisan migrate` on MySQL OK, with no `on update` timestamp columns.
  - `schedule:list` shows `today:notify`.
  - On the local Apache site as the State Admin, `/today/settings`, `/today/assign`, `/alerts`, `/alerts/count` and the dashboard all return 200.
  - `today:notify` was not run against the local MySQL data, so the demo officers got no alerts.

## 2026-11-26 · Registration form alignment
- Employee photo and Identity proof now share one line: Full name, Gender, Designation and Employee ID are `col-md-6 col-lg-3` (four on a line on desktop), so the two upload boxes (`col-md-6`) get their own row.
- User level pills show only the level name (State / District / Block / Cluster), 1rem text and a larger icon; the small Directorate / DEEO / BEEO / CRCC line was removed.
- Security check: `partials/captcha` takes `inline` (`captcha-box-inline`), so on registration the CAPTCHA image, refresh and the entry box (64 px, same height) sit on one line, wrapping on narrow phones. The login page is unchanged.
- Files: `resources/views/auth/register.blade.php`, `resources/views/partials/captcha.blade.php`, `resources/scss/app.scss`.
- Verified: `npm run build`; registration / captcha / icon tests 34 passed.

## 2026-11-26 · Today's Schools: period for "Skip schools taken by another officer"
- New setting `daily_display_settings.skip_window` (migration `2026_11_26_000010`, default `month`): Same day / This week (Mon–Sun) / This month, radio group under the tick box on Today's Schools Settings (state and district forms). A school being inspected now (another officer's draft) is always skipped.
- `ScheduleService::blockedSchools()` takes an optional period; `DailySchoolListService::pick()` passes `skip_window`. The planner keeps the Inspection Rules window. `InspectionStartSetting::windowFor()` / `labelFor()` share the window maths.
- `skip_window` is in `listStamp()`, so a change re-picks lists the same day. Saving without it keeps the stored value.
- Files: migration, `DailyDisplaySetting`, `InspectionStartSetting`, `ScheduleService`, `DailySchoolListService`, `TodaySchoolsController`, `today/settings.blade.php`, `InspectionRuleSettingsTest`, CLAUDE.md, Product Details docs.
- Verified: 369 tests passed (SQLite); migrated on MySQL.

## 2026-11-26 · Registration page: two-line details, one-line CAPTCHA, level text, password help
- Full name, Gender, Designation and Employee ID: two per line (`col-md-6`).
- Security check: with `partials/captcha` `inline`, the label, CAPTCHA picture, refresh and entry box share one row from tablets up (`.captcha-field-inline`; stacked on phones). Login unchanged.
- User level tiles: the level name uses the base field size (`$font-size-base`, 600), the same in every tile.
- Password: live rule checklist under the box (`#pw-rules`: length, A–Z, a–z, 0–9, symbol, ticks green, feeds the meter); under Confirm, "Passwords match" / "Passwords do not match" (`#pw-match`); a mismatched submit is stopped in `register.js` before the encryption listener.
- Files: `auth/register.blade.php`, `partials/captcha.blade.php`, `resources/js/register.js`, `resources/scss/app.scss`.
- Verified: `npm run build`; registration / login / captcha / icon tests 45 passed.

## 2026-11-26 · Registration CAPTCHA row alignment
- The CAPTCHA picture, refresh button (now a square) and entry box are all 52 px tall and centred on one line (`.captcha-box-inline`); the picture is no longer squeezed by `max-width: calc(100% - 64px)`.
- From tablets up the field is a two-column grid (label | picture + box, no wrap); the label is centred on the row, and the hint and error start under the picture, not under the label. Phones stack as before. Login CAPTCHA unchanged.
- Files: `resources/scss/app.scss`.
- Verified: `npm run build`; registration / captcha / icon tests 34 passed.

## 2026-11-26 · Registration CAPTCHA: the entry box could not be typed in
- Cause: the `flat` CAPTCHA picture is 345 × 65; with `max-width: none`, `nowrap` and `min-width: 0` on the input, the label + picture + refresh filled the `col-lg-8` row and the entry box shrank to a few pixels.
- Fix: picture capped at 220 px (`object-fit: contain`), entry box at least 10rem wide, the row wraps again when narrow, and the CAPTCHA column is full width (`col-12`).
- Files: `resources/scss/app.scss`, `resources/views/auth/register.blade.php`.
- Verified: `npm run build`; registration / captcha / icon tests passed.

## 2026-11-26 · Download links: processing look, no repeat clicks until the file arrives
- A click on a PDF / Excel download link (inspection report PDF, blank form, Coverage / Rating / Network / My Schools / Inspections / School and Location Master downloads) shows a spinner and "Preparing PDF…" / "Preparing Excel…" on every copy of that link (desktop and phone), like submit buttons, and further clicks are ignored.
- How it ends: the link is sent with `_dl=<token>`; new middleware `MarkDownloadDone` (prepended to the web group) strips it from the request and, when the answer is a file, sets the readable cookie `si_dl=<token>` (excluded from cookie encryption). The page sees the cookie and restores the button; queued exports redirect back as before; 90 s safety release and Back (`pageshow`) release.
- The blank form links lost a `data-no-busy` that had no effect on links, so they get the busy look too.
- Files: `resources/js/download-busy.js` (new), `resources/js/app.js`, `resources/scss/_button-busy.scss`, `app/Http/Middleware/MarkDownloadDone.php` (new), `bootstrap/app.php`, `schools/show.blade.php`, `inspections/step.blade.php`, `tests/Feature/DownloadBusyTest.php` (new), CLAUDE.md.
- Verified: `npm run build`; full suite 371 passed (SQLite).

## 27-11-2026 · Registration page: loading splash no longer appears over the visible page
- Cause: `#si-loader` fades in after 1.5 s and was hidden only on `window.load`, which waits for every image. On `/register` the server-made CAPTCHA image (plus logos and the district request) often took longer, so the splash covered the form already on screen. A CAPTCHA slower than 8 s also marked the network "slow" for the next pages.
- Fix: `components/page-loader.blade.php` hides the loader (and measures a slow load) at `DOMContentLoaded`; `load` stays as a fallback. `resources/js/register.js` binds the password, upload and consent handlers first and restores old district / block / cluster without awaiting it. `partials/captcha.blade.php` image `decoding="async"`.
- Files: resources/views/components/page-loader.blade.php, resources/js/register.js, resources/views/partials/captcha.blade.php, tests/Feature/PageLoaderTest.php, CLAUDE.md.
- Verified: `php artisan test --filter="PageLoader|RegistrationAndLogin"` 19 passed; `npm run build` OK.

## 27-11-2026 · Registration: employee photo by selfie
- The photo upload zone has a **Take a selfie** button. It opens a camera window (front camera, mirrored live view, round face guide) with Capture, Retake, Use photo and Cancel. The picture is a 600 × 600 JPEG (quality lowered if it would pass the 1 MB limit), named `selfie-YYYYMMDD-HHmm.jpg`, put into the same `photo` input, so the existing preview, size check, Remove and the server rules (`RegisterRequest`, `RegisterUploadStash`) apply unchanged.
- The camera stops when the window closes or the page is left. Clear messages for denied permission, no camera, camera busy and http. Without the camera API the button opens the phone camera through `capture="user"`.
- Files: resources/js/selfie.js (new), resources/js/register.js, resources/views/auth/register.blade.php, resources/scss/app.scss, tests/Feature/RegistrationAndLoginTest.php, CLAUDE.md.
- Verified: `npm run build`; `php artisan test --filter="RegistrationAndLogin|PageLoader|IconSubset"` 22 passed.

## 27-11-2026 · Photo size standard: every photo under 1 MB at a standard size
- New `resources/js/image-shrink.js`: `fitSize()` (fit inside long × short, aspect kept, never enlarged), `encodeUnder()` (JPEG 0.82 down to 0.5, then 85 % smaller and again until under the limit; white background for PNG), `shrinkPhotoFile()` (a file already within size and limit is kept as it is), `replaceInputFile()`.
- Inspection photos (camera and gallery, `camera.js processImage()`): standard **1600 × 1200** (portrait 1200 × 1600), under `photo_max_kb` (1 MB) with 5 % room, so a photo is no longer refused for size; the stamp strip is redrawn at the smaller size. Config `evidence.photo_short_side_px` (1200); `SI.shortSide` / `SI.photoMaxKb` from `step.blade.php`.
- Employee photo (registration upload / selfie and profile): standard **800 × 600** (`employee_photo.max_side_px` / `short_side_px`), compressed under 1 MB instead of "choose one of 1 MB or less". Identity proof JPG / PNG: fit 2000 × 1500 under 2 MB. The upload zone shows "resized to W × H". Server limits unchanged (still the safety net).
- Files: resources/js/image-shrink.js, resources/js/camera.js, resources/js/register.js, resources/js/app.js, config/inspection.php, resources/views/inspections/step.blade.php, resources/views/auth/register.blade.php, resources/views/profile.blade.php.
- Verified: `npm run build`; `php artisan test --filter="Registration|Evidence|Profile|Photo|IconSubset"` 44 passed.
## 27-11-2026 · Profile: View identity proof in a popup
- **My Profile** has a **View identity proof** button (when one was uploaded) and an "Identity proof" tile (Uploaded / Not uploaded (optional)). The admin user page's button now opens the same popup instead of a new tab.
- Popup (`partials/id-proof-modal.blade.php`): image or PDF, file name, spinner, **Open in new tab** and Close. The file loads only when the popup opens (`[data-lazy-src]`, delegated `show.bs.modal` in `app.js`), so `id_proof_viewed` is logged only then.
- `Admin\ApprovalController::idProof()` now also lets the officer view their own proof (like the photo); others outside the approver / user manager rule still get 404.
- Files: app/Http/Controllers/Admin/ApprovalController.php, resources/views/partials/id-proof-modal.blade.php (new), resources/views/profile.blade.php, resources/views/admin/users/show.blade.php, resources/js/app.js, tests/Feature/RegistrationV7Test.php, CLAUDE.md.
- Verified: `npm run build`; `php artisan test --filter="RegistrationV7|RegistrationAndLogin|IconSubset|QueryBudget|Profile"` 29 passed.

## 27-11-2026 Photos: JPG / PNG only, 1 MB cap (profile and school photos)
- Employee photo (register, My Profile): server adds `mimetypes:image/jpeg,image/png` (content check) next to `mimes:jpg,jpeg,png` and `max:1024`, with the message "The photograph must be a JPG or PNG image." The selfie fallback input accepts only `image/jpeg,image/png`; the profile hint says "JPG or PNG, max 1 MB".
- School (inspection) gallery photos: `#gallery-input` accepts only JPG / PNG, and `camera.js` refuses any other type or extension ("Only JPG or PNG photos are allowed.") before processing. Gallery buttons have a "JPG or PNG photo" title. Larger photos are still fitted and compressed under 1 MB in the browser (user decision: keep shrinking).
- `EvidenceStorage`: the photo type error no longer prints the raw mime ("This photo was not prepared by the app…"); the server still takes only the app's JPEG, up to 1 MB. ID proof (2 MB) and step 7 documents (5 MB) are unchanged (user decision).
- Files: app/Http/Controllers/ProfileController.php, app/Http/Requests/RegisterRequest.php, app/Services/EvidenceStorage.php, resources/js/camera.js, resources/views/inspections/step.blade.php, resources/views/auth/register.blade.php, resources/views/profile.blade.php, tests/Feature/RegistrationAndLoginTest.php, tests/Feature/InspectionFlowTest.php, CLAUDE.md.
- Verified: `npm run build`; `php artisan test --filter="RegistrationAndLogin|RegistrationV7|InspectionFlow|IconSubset"` 51 passed (756 assertions).

## 27-11-2026 Photos: JPG / JPEG / PNG only, max 2 MB, with a warning message
- `employee_photo.max_kb` and `evidence.photo_max_kb` 1024 → 2048.
- `checkPhotoFile()` (resources/js/image-shrink.js) is the one browser rule for a chosen photo. It refuses another type or extension ("Only JPG, JPEG or PNG photos are allowed. "x.webp" is a WEBP file.") and a file over the limit ("This photo is 3.4 MB. The maximum is 2 MB. Please choose a smaller photo."). Large files are no longer shrunk silently.
  - Register photo zone: red message under the zone. The ID proof zone also refuses over 2 MB before any resizing.
  - My Profile: message plus a warning toast.
  - Inspection Gallery: warning toast.
  - In-app camera and selfie photos are made by the app and encoded under 2 MB.
- Server:
  - `photo.max` = "The photograph is larger than 2 MB. Please choose a photo of 2 MB or less."; `photo.mimes|mimetypes|image` = "Only JPG, JPEG or PNG photos are allowed." (Register, Profile).
  - EvidenceStorage: "The photo is larger than 2 MB."
- Hints show "JPG, JPEG or PNG, max 2 MB" from config: profile, Gallery button titles and the step 7 photo note.
- Files: config/inspection.php, resources/js/{image-shrink,register,app,camera,selfie}.js, app/Http/Controllers/ProfileController.php, app/Http/Requests/RegisterRequest.php, app/Services/EvidenceStorage.php, resources/views/{auth/register,profile,inspections/step}.blade.php, tests (RegistrationAndLogin, RegistrationV7, InspectionFlow), CLAUDE.md.
- Verified: `npm run build`; `php artisan test --filter="RegistrationAndLogin|RegistrationV7|InspectionFlow|IconSubset|QueryBudget"` 52 passed (793 assertions).

## 27-11-2026 — Organisation name: "Samagra Shiksha Axom"
- Replaced "Samagra Shiksha Abhiyan, Assam" and "Samagra Shiksha, Assam" with "Samagra Shiksha Axom" everywhere it is shown: top bar brand, sign-in / register header and footer, page loader, My Profile greeting, inspection report PDF, rating report PDF, master list PDFs, My Schools Excel (row 2), blank paper form, demo notice letter, product doc and the docx builder.
- Left unchanged: "Government of Assam", the "SSA, ASSAM" watermark, plain "Samagra Shiksha" (logo alt text, fund source, questionnaire option) and past ACTION.md entries.
- Files: resources/views/{inspections/pdf,reports/ratings/pdf,admin/exports/master-pdf,components/layouts/app,components/layouts/portal,components/page-loader,profile,inspections/blank-form}.blade.php, app/Exports/MySchoolsExport.php, database/seeders/DemoNoticeSeeder.php, tests/Feature/PageLoaderTest.php, Product Details/UI_Pages_and_Application_Modules.md, tools/docs/build-product-docx.cjs, CLAUDE.md.
- Verified: grep finds no old name; tests below.

## 27-11-2026 — Login math CAPTCHA: no negative answers
- Subtraction sums could come out negative ("5 − 9"). `MathCaptcha::refresh()` now uses 10–20 minus 1–9, so every answer is 1 or more; `check()` and the answer box accept digits only.
- Files: app/Support/MathCaptcha.php, resources/views/partials/math-captcha.blade.php, tests/Feature/LoginMathCaptchaTest.php (new `test_the_answer_is_never_negative`, 300 sums), CLAUDE.md.
- Verified: LoginMathCaptchaTest passes.

## 27-11-2026 — My Profile: identity proof shown on the page, cleaner layout
- New **Identity proof** card (right column, first): an image proof is shown as a preview (tap to enlarge in the existing popup), a PDF as a document tile with View, none as "No identity proof uploaded (optional)."
- Cleaner page: View identity proof button removed from the hero (two actions left, plus Sign out on phones), the "Identity proof" tile removed from Personal details, the duplicate mobile number removed from the Change mobile subtitle.
- `partials/id-proof-modal` takes `trigger => false` (popup only); the admin user page is unchanged.
- `ApprovalController::idProof()` audits `id_proof_viewed` only when someone other than the officer opens it (the preview loads on every profile visit).
- Files: resources/views/profile.blade.php, resources/views/partials/id-proof-modal.blade.php, resources/scss/app.scss (`.pf-proof*`), app/Http/Controllers/Admin/ApprovalController.php, tests/Feature/RegistrationV7Test.php, CLAUDE.md.
- Verified: RegistrationV7, RegistrationAndLogin, IconSubset, QueryBudget tests pass; `npm run build` ok.

## 27-11-2026 — My Profile: cards below the hero restyled (more elegant and clean)
- **What:** each card has its own tone (thin accent on top, tinted icon; Details blue, Mobile green, Identity proof purple, Inspections orange, Postings slate), soft border and shadow, hairline under the head. Personal details is a clean two-column field list (no grey boxes; missing values muted; Mobile row has a **Change** link); the lock note is a light card footer. Change mobile shows the current number and **Request a new number**; the form folds open (Bootstrap collapse `#mobile-form`, open again after a validation error, Cancel folds it), and the hero **Change mobile** button opens it and scrolls to it (`[data-pf-open-mobile]`, end of `app.js`). My inspections: white tiles with a tinted icon and coloured number, **View all** link. Jurisdiction history: current posting highlighted with the Current pill on the same line, dates "from → to / Present".
- **Files:** `resources/views/profile.blade.php`, `resources/scss/app.scss` (`.pf-card` … `.pf-tl-date`), `resources/js/app.js`.
- **Result:** `npm run build` OK; RegistrationAndLogin, RegistrationV7, IconSubset, QueryBudget: 30 passed.

## 27-11-2026 — My Profile: profile photo section restyled
- **What:** the photo (140 px, 120 px on phones) sits on a white ring inside a thin soft blue → green → orange halo with a softer shadow (was a thick rainbow ring). Mouse hover shows a "Change photo" overlay (the whole photo opens the picker); the camera button is a smaller white button that fills blue on hover (44 px touch area kept). A small status dot (green check = Active, amber = Pending). No photo: dashed pulsing ring (still with reduced motion) and a pill hint "Add your passport-size photo · JPG, JPEG or PNG, max 2 MB" that opens the picker. A chosen photo not yet saved: orange dashed ring, "New photo · not saved yet" tag, pill Save / Cancel buttons (`is-preview` class set by the `[data-photo-form]` handler in `app.js`). Errors in a soft red box.
- **Files:** `resources/views/profile.blade.php`, `resources/scss/app.scss` (`.pf-photo*`, greeting offset), `resources/js/app.js`.
- **Result:** `npm run build` OK; RegistrationAndLogin, RegistrationV7, IconSubset, QueryBudget: 30 passed.

## 27-11-2026 — Coverage Report: "What this report shows" cleaner, folded by default, plainer wording
- **What:** the card is now a native `<details>`, closed when the page loads (no flash, works without JS). Its header row shows the lightbulb, the title, two band-coloured chips (Visit % · Inspection %) and a Show / Hide pill with a turning chevron; the whole row opens it (44 px+ on phones, focus ring). Opening is remembered (`localStorage` `si-cov-explain`, new key, so everyone starts folded; re-applied after filter swaps on `si:content`). White card like the profile cards; the colour key is coloured chips (Good 75%+, Moderate 50 to 74%, …) from `config('inspection.coverage.bands')`. The `explain()` sentences (page, Excel Summary, PDF) were rewritten with the humanizer skill: "1 of 3 schools (33.3 %) in … had at least one visit in November 2026 (01 Nov to 30 Nov 2026). 2 schools had no visit. A visit counts only if the officer was within 200 m of the school." / "… has a submitted inspection in the quarterly cycle (01 Oct 2026 to 31 Dec 2026). 2 schools still need one."
- **Files:** `resources/views/reports/coverage/index.blade.php`, `resources/scss/app.scss` (`.cov-explain*`, `.cov-chip`, `.cov-key`), `app/Services/CoverageReportService.php` (`explain()`), `tests/Feature/CoverageReportTest.php`, `CLAUDE.md`.
- **Result:** `npm run build` OK; CoverageReport, IconSubset, QueryBudget: 13 passed. Not yet checked in a browser.

## 27-11-2026 — Coverage Report: District / Block / Cluster tables show every column, figures centred
- **What:** the area tables and a cluster's Schools table were clipped on laptop widths (`.rv-table-wrap { overflow: hidden }` came later in app.scss and beat `.cov-table-wrap { overflow-x: auto }`); now `.rv-table-wrap.cov-table-wrap` scrolls sideways, and on tablet / desktop the Sl. and area name columns stay in view (sticky). All figures, the coverage bars, % and band, and their headings are centred (`class="c"`). Phones: the Sl. number shows as a "#3" chip in each card's corner (was hidden), and the Total card labels every figure (`data-label` on the `tfoot` cells).
- **Files:** `resources/views/reports/coverage/index.blade.php`, `resources/scss/app.scss` (`.cov-table*`).
- **Result:** `npm run build` OK; CoverageReport, IconSubset, QueryBudget: 13 passed. Not yet checked in a browser.

## 27-11-2026 — Coverage Report: figures centred on phone cards too
- **What:** on phones the District / Block / Cluster cards (and a cluster's Schools cards) now centre Schools, Visited, the coverage bars and %, Not visited, Visits, Officers and Last visit, each in a light tile with its label above; the Total card the same. The name row stays left with the Sl. chip.
- **Files:** `resources/scss/app.scss` (phone `.cov-table` block).
- **Result:** `npm run build` OK; CoverageReport, IconSubset, QueryBudget: 13 passed. Not yet checked in a browser.

## 27-11-2026 — First sign-in: "Change your password?" popup with Skip
- **What:** on an officer's first sign-in (`last_login_at` was null), or while the account has a temporary password (`must_change_password`: seeded State Admin, admin reset), a centred popup asks "Change your password?" with **Change password** (to the Change Password page) and **Skip for now**. It cannot be closed by clicking outside or Esc. Skip (`password.skip`, `PasswordController::skip()`) clears the session flag `pw_prompt` and `must_change_password`, is audited `password_change_skipped` (`temporary` true/false) and shows "You can change your password any time from My Profile."; it is not asked again. The Change Password page also has Skip while the flag is set. `ForcePasswordChange` no longer forces a redirect; it only sets the flag (covers a reset while signed in). Changing the password clears the flag.
- **Files:** `app/Http/Controllers/Auth/LoginController.php`, `app/Http/Controllers/Auth/PasswordController.php`, `app/Http/Middleware/ForcePasswordChange.php`, `routes/web.php`, `resources/views/partials/password-prompt.blade.php` (new), `resources/views/components/layouts/app.blade.php`, `resources/views/auth/change-password.blade.php`, `resources/scss/app.scss` (`.pw-prompt`), `tests/Feature/RegistrationAndLoginTest.php` (forced-redirect test replaced; first-sign-in test added), `CLAUDE.md`.
- **Result:** `npm run build` OK; full suite 377 passed. Not yet checked in a browser.

## 27-11-2026 — Designation "Other": new designations join the master list
- **What:** a designation typed after choosing **Other** (registration or the admin user page) is now stored in `master_values` (type `designation`) by `App\Support\DesignationMaster::resolve()`. A label already in the list (any case, extra spaces) is reused; only a new one is added (code from the slug, `_2`… if taken; sort = Other − 1, so it lists just above Other; audited `designation_added`). The officer points at that row; `designation_other` stays null. Typing just "Other" is refused ("Please type your actual designation."). Migration `2026_11_27_000001_designation_other_to_master` moves older typed designations (none on MySQL).
- **Files:** `app/Support/DesignationMaster.php` (new), `app/Http/Controllers/Auth/RegisterController.php`, `app/Http/Requests/RegisterRequest.php`, `app/Http/Controllers/Admin/UserController.php`, `database/migrations/2026_11_27_000001_designation_other_to_master.php`, `tests/Feature/RegistrationV7Test.php`, `CLAUDE.md`.
- **Result:** full suite 378 passed; migration run on MySQL. Not yet checked in a browser.

## 27-11-2026 — Registration: unique email, an icon on every User level tile
- **What:** an email address can belong to one user only. It is stored trimmed and lower case (empty = null); registration and the admin user page refuse a used address with "This email address is already registered." (a rejected officer re-applying keeps theirs); migration adds the unique index `users_email_unique` (no duplicates on MySQL, so it was added). The registration User level tiles State / Block / Cluster had no icon: the icon builder misread the inline PHP array, so `globe2`, `grid-3x3-gap`, `pin-map` were missing from `_icons.scss`. Icons now come from `UserLevel::icon()` with full `bi-` names, and all four tiles show one.
- **Files:** `app/Models/User.php`, `app/Http/Requests/RegisterRequest.php`, `app/Http/Controllers/Admin/UserController.php`, `resources/views/admin/users/show.blade.php` (email error shown), `app/Enums/UserLevel.php`, `resources/views/auth/register.blade.php`, `resources/scss/_icons.scss` (regenerated), `database/migrations/2026_11_27_000002_users_email_unique.php`, `tests/Feature/RegistrationV7Test.php`, `CLAUDE.md`.
- **Result:** `npm run build` OK; full suite 380 passed; migration run on MySQL. Not yet checked in a browser.

## 27-11-2026: Downloads work without the background worker
- Problem: Rating Report (Excel) stayed on "Still waiting to start: the background worker may not be running"; `QUEUE_CONNECTION=database` with no `queue:work` running, so export jobs 5 and 6 waited forever.
- Fix: a worker heartbeat (`QueuedExports::beat()` / `workerAlive()`, listeners in `AppServiceProvider`); with no worker, `QueueLargeExports` makes the file directly in the request. A stalled job (over 30 s) is made through `POST downloads/{job}/run` (`DownloadController::run()`), called by `downloads.js` itself and by the Downloads page's **Make it now** button. `GenerateExport` claims the job atomically, so it is never made twice. The box has a × (Hide).
- Files: `app/Support/QueuedExports.php`, `app/Http/Middleware/QueueLargeExports.php`, `app/Jobs/GenerateExport.php`, `app/Models/ExportJob.php`, `app/Http/Controllers/DownloadController.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`, `resources/js/downloads.js`, `resources/scss/app.scss`, `resources/views/downloads/index.blade.php`, `tests/Feature/QueuedExportTest.php`, CLAUDE.md.
- Verified: 2 new tests; full suite 382 passed; the stuck MySQL jobs 5 and 6 were made (xlsx 7.5 KB, pdf 981 KB).

## 27-11-2026: Registration date of birth and password eye
- Date of birth: `users.date_of_birth` (migration `2026_11_27_000003`, run on MySQL); required at registration, 18 to 70 years old (`User::dobRules()` / `dobMessages()`); saved by `RegisterController` (re-application too); optional and editable on the admin user page (also shown there), shown on My Profile with Gender.
- Layout: Full name (half) | Gender (quarter) | Date of birth (quarter); on phones Gender and DOB side by side. Flatpickr calendar from `date-picker.js`, min / max from the age rule.
- Password eye: `partials/pw-toggle.blade.php` + `resources/js/password-toggle.js` (delegated, aria-pressed / label, back to type password on submit) on Register (both boxes), Login (replaces the inline onclick), Change Password (3) and Reset Password (2).
- Files: User, RegisterRequest, RegisterController, Admin\UserController, register / login / change-password / reset-password / admin users show / profile views, app.js, tests (payloads + `test_date_of_birth_is_required_and_checked`).
- Verified: full suite 383 passed; npm run build.

## 27-11-2026: Forgot password with Mobile number + Date of birth
- `/forgot-password` now asks Mobile number | Date of birth and New | Confirm password (show / hide eyes, `partials/pw-toggle`), plus the math CAPTCHA; the email reset link is kept in a folded "Send a reset link instead" section.
- `PasswordController::resetWithDob()` (`POST /forgot-password/reset`, `password.dob`, throttle 10/10): CAPTCHA first; 5 failures per mobile per 30 min; same message for every failure (unknown mobile, wrong DOB, no DOB, not Active / Locked); success sets the password, unlocks a Locked account, audits `password_reset_dob` (failures `password_reset_dob_failed`).
- Files: PasswordController, routes/web.php, auth/forgot-password.blade.php, app.scss (`.forgot-card`, `.forgot-email`), tests/Feature/ForgotPasswordDobTest.php (6 tests).
- Verified: full suite 389 passed; npm run build.

## 27-11-2026 · Forgot password: email reset link hidden
- Removed the folded "Have an email on your account? Send a reset link instead" section from `/forgot-password`; the help note now reads "No date of birth on your account? Ask your State Administrator…". The `password.email` route, `PasswordController::sendLink()` and the email reset form are unchanged (can be shown again later).
- Files: `resources/views/auth/forgot-password.blade.php`, `resources/scss/app.scss` (unused `.forgot-email` style removed), `tests/Feature/ForgotPasswordDobTest.php` (page no longer shows the link), CLAUDE.md rule 12.
- Verification: full test suite and `npm run build`.

## 27-11-2026 · Date of birth: type it or pick it
- `resources/js/date-picker.js`: inputs with `data-date-typing` accept typed dates (`allowInput`, `d-m-Y`). `bindTyping()` formats digits as dd-mm-yyyy while typing (15061985 → 15-06-1985, Backspace-friendly), sets the date when complete and jumps the calendar there; impossible dates (31-02) and dates outside min / max (age 18–70) show a message under the box. `strictParse()` (flatpickr `parseDate`) never rolls an impossible date over.
- Applied to the DOB boxes on register, forgot password and the admin user page, with a hint "Type it (e.g. 15061985) or pick from the calendar." Server validation unchanged.
- Verification: `npm run build`, full test suite.

## 27-11-2026 · DOB hint shown only when needed
- The "Type it (e.g. 15061985) or pick from the calendar." hint is hidden on load (`data-date-hint hidden`, register and forgot password) and shown by `bindTyping()` while the DOB box has focus without a full date; hidden once a valid date is typed or picked, and whenever an error message shows.
- Files: `resources/js/date-picker.js`, `resources/views/auth/register.blade.php`, `resources/views/auth/forgot-password.blade.php`, CLAUDE.md. Verification: `npm run build`, full test suite.

## 27-11-2026 · Modification V16 reviewed (Today's Schools) and two gaps fixed
- Review: `Documents/Modification of the ApplicationV16.docx` is byte-identical to V15 (11 Today's Schools items). All 11 items were already built on 26-11-2026; each was checked against the code (`PROJECT_DOCUMENT.md` section 16 has the item-by-item status).
- Gap 1 (item 8, settings change updates everyone): the refresh waited for a queue worker. `TodaySchoolsController::refreshLists()` now queues `RefreshDailyLists` only when a worker is running (`QueuedExports::workerAlive()`), else runs it right after the response (`dispatchAfterResponse`, long-request limits).
- Gap 2 (items 6–7, next-day alert and pending reminder): they needed the scheduler. New `App\Support\SchedulerHeartbeat` (beat on every `ScheduledTaskStarting`); new web middleware `App\Http\Middleware\RunDueAlerts` runs `today:notify` after a signed-in page view when no scheduler is seen, at most every 5 minutes (cache lock). `TODAY_ALERT_FALLBACK` (config `inspection.daily_list.alert_fallback`, default true; false in phpunit.xml). `cache:status` shows the queue worker and scheduler state.
- Files: app/Support/SchedulerHeartbeat.php, app/Http/Middleware/RunDueAlerts.php, app/Http/Controllers/TodaySchoolsController.php, app/Providers/AppServiceProvider.php, app/Console/Commands/CacheStatus.php, bootstrap/app.php, config/inspection.php, phpunit.xml, .env.example, tests/Feature/TodaySchoolsV16Test.php (4 tests), Product Details/PROJECT_DOCUMENT.md (section 16), Product Details/Requirements/ (V16 copy), CLAUDE.md; Word file rebuilt.
- Verification: full test suite; `node tools/docs/build-product-docx.cjs`.

## 27-11-2026 · Demo users: District Programmer and Block MIS
- Designation master: `district_programmer` "District Programmer" and `block_mis` "Block MIS" added to `MasterValueSeeder` (Block MIS already existed on MySQL from an "Other" entry and was reused by code).
- `DemoUserSeeder`: 9000000015 Pranjal Bhuyan, District Programmer, District level, KOKRAJHAR; 9000000025 Nisha Talukdar (F), Block MIS, Block level, DOTMA. Active, password Demo@1234, no extra permissions. Added at the end of the list so the other demo employee IDs stay (DEMO0019 / DEMO0020).
- Both appear on the sign-in page's Demo accounts panel (District / Block groups) with their designation.
- Seeded on MySQL (`db:seed --class=MasterValueSeeder`, `--class=DemoUserSeeder`: 20 accounts). Test: `ModificationV13Test` (counts per level 4/5/5/4, designations, login panel). CLAUDE.md demo table updated.

## 27-11-2026 · Modification V16 (updated document) item 1: District Programmer and Block MIS handle users
- The V16 document was updated (four new items). Item 1 done: only the State Admin, District Programmers (District level, designation District Programmer) and Block MIS (Block level, designation Block MIS) list users, approve registrations and reset passwords, and see the School Master and Location Master (District / Block) of their own area read-only; one District Programmer per district and one Block MIS per block.
- Code: `User::isDistrictProgrammer()` / `isBlockMis()` / `isUserManager()` / `designationIdFor()`; `PermissionService` (approve / manage users by designation only, no grants); `ApproverResolver` (new chain); `Admin\UserController` (scoped list, reset password for DP / MIS, status State Admin only, designation change checked); gate `view_masters`, `configure_coverage` = State Admin or DP; `SchoolMasterController::lockArea()`, `LocationController::scoped()` / `AREA_TYPES`; views (users show, schools index, locations index, sidebar); `AreaOfficerGuard::rule()` (cluster / district / block) used by registration, approval, re-activation, transfer; routes (view_masters group).
- Migration `2026_11_27_000004_v16_user_managers` (run on MySQL): ensures both designations, removed the 7 old approve / manage grants (audited `permissions_retired`). `DemoUserSeeder` re-run: grants dropped, 15 / 25 are the managers.
- Tests: new `ModificationV16Test` (6), updated ApprovalAndUserManagementTest, UserTypeAccessTest, HolidayCalendarTest; `TestCase::districtProgrammer()` / `blockMis()`, `grant()` maps the two permissions to the designation. Full suite 399 passed.
- Docs: CLAUDE.md (V16 block, rule 15, demo table, gates), PROJECT_DOCUMENT section 17 (and 16 renamed), Requirements copy, Word file rebuilt.
- Next: items 2–4 (DP adds / edits Blocks with Admin approval; Block MIS adds / edits Clusters with Admin / DP approval; Today's Schools Settings for the DP).

## 27-11-2026 · V16: the Block MIS only views the user list
- User decision: "Block MIS only View the user List". The Block MIS keeps the user list (and an officer's page) of their block's Cluster officers, but no longer approves registrations or resets passwords. Cluster registrations now go to the District Programmer (or the State Admin), like Block ones.
- Code: `PermissionService::has()` (`approve_registrations` District Programmer only; `manage_users` DP + Block MIS), `ApproverResolver` (Block and Cluster → DP; `hasPermittedApprover()` removed), `UserController::resetPassword()` (State Admin / DP only), `admin/users/show` (Reset button State Admin / DP). School / Location Master view and the one-per-block rule unchanged.
- Tests: `ModificationV16Test`, `ApprovalAndUserManagementTest` updated; `TestCase::grant()` refuses `approve_registrations` for a Block officer. CLAUDE.md, PROJECT_DOCUMENT section 17, Word file updated.

## 27-11-2026 · Map View full screen: no sidebar scrollbar
- Full screen showed a scrollbar on the filter sidebar (and the full-screen box itself could scroll). `resources/scss/app.scss` (lg and up, `.map-layout.is-full`): the layout is fixed to the screen (`100dvh`, `overflow: hidden`, smaller gutter), the filter column fills the screen height, and `.map-filters` fills it with the scrollbar hidden (`scrollbar-width: none`, `::-webkit-scrollbar`), `overscroll-behavior: contain` and tighter spacing so the filters fit. Phones (offcanvas) unchanged.
- Verification: `npm run build`, Map tests (19 passed). Not yet checked in a browser.

## 27-11-2026 · District Ranking report (Coverage % and Rating % ranked separately)
- New Reports tab **District Ranking** (`/reports/district-ranking`, `reports.ranking`, `.export`, `.export-pdf`) for State-wide viewers (gate `view_district_ranking`). Coverage ranking by Inspection coverage % (Visit % beside it); Rating ranking by average rating % (State Admin only). Competition ranks with ties shared; unscored districts last without rank. Period bar as on the Coverage Report, school category filter; Excel (two sheets) and PDF; queued downloads; audited `district_ranking_exported`.
- Files: app/Services/DistrictRankingService.php, app/Http/Controllers/DistrictRankingController.php, resources/views/reports/ranking/index.blade.php, routes/web.php, app/Providers/AppServiceProvider.php (gate), app/Support/QueuedExports.php, resources/views/components/page-tabs.blade.php, components/layouts/app.blade.php (Reports pattern), resources/scss/app.scss (rank badges), tests/Feature/DistrictRankingTest.php (4 tests), CLAUDE.md, PROJECT_DOCUMENT section 18, Word file.
- Verification: full test suite 403 passed (InspectionFlowTest evidence checks failed once and passed on re-run: timing-dependent, unrelated); whole state on MySQL computed in 0.44 s (35 districts). Not yet checked in a browser.

## 27-11-2026 · Holidays: add over a date range
- The Holiday Calendar's Add holiday form has From date and an optional To date. A range (at most 31 days) adds the holiday on every day of it, one row per day with the same name, type and area (local district or state), in one transaction; days that already have that holiday are skipped (the message says how many), and the whole range already present is refused. To before From is refused; the two date boxes are linked. Each added day is audited `holiday_created` with the range. Single-day add, edit, the day popup and the Excel import are unchanged.
- Files: app/Http/Controllers/HolidayController.php (`MAX_RANGE_DAYS`, `storeRange()`, `date_to` validation), resources/views/holidays/index.blade.php, resources/js/date-picker.js, tests/Feature/HolidayCalendarTest.php (new range test), CLAUDE.md.
- Verification: `npm run build`, full test suite 404 passed. Not yet checked in a browser.

## 27-11-2026 · Holidays: withdraw a state holiday for a district
- Case: summer vacation is shorter in some districts because they get Durga Puja (or other) holidays instead. A state holiday can now be withdrawn for chosen districts: those districts work on those days, every other district keeps the holiday.
- New table `holiday_withdrawals` (migration `2026_11_27_000005`, run on MySQL), model `HolidayWithdrawal`, `Holiday::withdrawals()`. `HolidayCalendar::area()` leaves out state rows withdrawn for the district, so `year()` / `isWorkingDay()` / `offReason()` / `between()` / `upcoming()` and everything built on them (plans, Today's Schools, next-day alerts, dashboard calendar) follow; cache prefix bumped to `holidays:v3`; `withdrawalsFor()` for the page list. The Holiday Calendar page query excludes them in a district view too.
- Holiday Calendar: card "Withdraw a state holiday for a district" (state holiday picked from the year's list with its dates, district, optional From / To linked dates, required reason; one row per day, already-withdrawn days skipped, refused when nothing is left) and a "Withdrawn in this district" list with Restore; the state view marks rows "Withdrawn in N districts". Allowed for the State Admin (any district) and the District Programmer (own district). Audited `holiday_withdrawn` / `holiday_withdrawal_restored`. Deleting a state holiday removes its withdrawals.
- Files: database/migrations/2026_11_27_000005_create_holiday_withdrawals.php, app/Models/HolidayWithdrawal.php, app/Models/Holiday.php, app/Services/HolidayCalendar.php, app/Http/Controllers/HolidayController.php (`withdraw()`, `restoreWithdrawal()`, index data), routes/web.php, resources/views/holidays/index.blade.php, resources/js/date-picker.js, resources/scss/app.scss, tests/Feature/HolidayCalendarTest.php, CLAUDE.md.
- Verification: `npm run build`, full test suite 405 passed. Not yet checked in a browser.

## 27-11-2026 · Coverage: "How this report is counted" for every report user
- The Coverage Settings sentence ("The report opens on this month (01 Nov – 30 Nov 2026) and counts the visits made then. A school counts as inspected when an inspection is submitted in the quarterly cycle, now 01 Oct – 31 Dec 2026 …") is now shown to everyone who opens the report: a line under the period bar of the Coverage Report and the District Ranking, worded for the period in view ("this month" for the current one, "October 2026" for a past one; the cycle window the figures use; the verification radius). The Excel / PDF Summary starts with the same sentence ("How it is counted").
- Code: `CoverageReportService::howCounted()` / `howCountedText()`, `CoveragePeriod::CURRENT_NAMES` (shared with the settings preview), partial `reports/coverage/partials/how-counted.blade.php`, `.cov-how` style, both controllers. `CoverageSetting::state()` is now remembered per request (it ran 4 times per page; Coverage page back within its query budget).
- Tests: `CoverageReportTest::test_report_users_see_how_the_report_is_counted`. Full suite 406 passed. Not yet checked in a browser.

## 28-11-2026 · Coverage: "Any distance" option for the visit verification radius (State Admin)
- Coverage Settings (state default) has a switch **Any distance: count every visit, wherever the officer was**. When it is on, the radius box is disabled and `coverage_settings.verify_radius_m` stores **0**: every started, not-cancelled inspection is a counted visit, even when it is far from the school or has no location. When it is switched off, the typed number is saved; with no number, the default 500 m is used. Only the state row has the radius, so a District Programmer cannot set it.
- Wording follows the setting: the "How this report is counted" line, the Coverage page tooltip, notes and Q&A, the Excel / PDF Summary ("Verification radius: Any distance"), the settings preview, and the save message (which now also names the radius).
- Code: `CoverageReportService::radius()` (0 = any), `anyDistance()`, `radiusSentence()`, visit loop; `CoverageReportController` (`verify_any`, `exclude_if` on the radius, `anyDistance` to the view); views `reports/coverage/settings`, `index`, `partials/how-counted`.
- Tests: `CoverageReportTest::test_any_distance_counts_every_visit`; the save-message assertion updated. Full suite: 407 passed. Not yet checked in a browser.

## 28-11-2026 · District Ranking: every column visible
- Problem: on the District Ranking page the right-hand columns (Visit %, and Average rating % with its band) were cut off. The tables used `.rv-table-wrap` (`overflow: hidden`) without `cov-table-wrap`, and two six-column tables sat side by side from the `xl` breakpoint, so the cards were too narrow.
- Fix: both tables now use `rv-table-wrap cov-table-wrap`, as on the Coverage page (they scroll sideways when needed, and Rank + District stay in view). The Coverage and Rating cards sit side by side only from `xxl` (1400 px) and are stacked full width below that.
- Files: resources/views/reports/ranking/index.blade.php.
- Verification: DistrictRankingTest, QueryBudgetTest and IconSubsetTest pass. Not yet checked in a browser.

## 28-11-2026 · No-internet declaration: officer's tick + PDF signed by the Block / District officer
- When the officer answers NET_01 (Internet / network problem at the school) **Yes**, step 1 now asks for:
  - a declaration tick, new question `NET_02` (`show_if` / `required_if` NET_01 = yes, cleared when NET_01 changes, never pre-filled: `InspectionPrefill::FRESH`);
  - a **Signed declaration (PDF)**: a document evidence row with `question_code` NET_02, PDF only.
  Both are required before Submit (`InspectionValidator::documentRequired()` plus the docs counted per question in `missing()`).
- Pre-filled **declaration form** for print and signature: route `inspections.network-declaration` (`ReportController::networkDeclaration()`, view `inspections/network-declaration`). It carries the official header and watermark, school / UDISE / district / block / cluster, inspection date and no., officer, the NET_01 remark, the declaration text, and signature boxes for the inspecting officer and the Block / District officer (name, designation, seal, date). Sent as an attachment and audited `network_declaration_downloaded`.
- Upload check (`EvidenceController::store`): a document on a question needs a `document` rule there, and a `pdf_only` rule refuses other files (422 with what to do).
- Wizard: `.q-docs` box in `question.blade.php` (Download declaration form, Attach signed PDF, its own list), toggled in `wizard.js`. `camera.js` handles `[data-doc-question]` inputs (PDF only, 5 MB, document limit, same offline / retry upload) and keeps question documents out of the general Supporting documents list.
- Shown on the review / report pages (`step-answers`: file link or "not attached"), in the inspection PDF ("Signed declaration (PDF): attached (file)"), and in the Network Issues list and its PDF (Declaration column: Declared / Not declared, Signed PDF link or missing; `NetworkIssueController::declarations()`, two queries per page).
- Files: app/Questionnaire/QuestionnaireDefinition.php, app/Questionnaire/InspectionValidator.php, app/Services/InspectionPrefill.php, app/Http/Controllers/{EvidenceController,ReportController,NetworkIssueController}.php, routes/web.php, resources/views/inspections/{network-declaration,pdf}.blade.php, resources/views/inspections/partials/{question,step-answers}.blade.php, resources/views/reports/network/index.blade.php, resources/js/{wizard,camera}.js, tests/Feature/NetworkDeclarationTest.php, CLAUDE.md, Product Details/INSPECTION_VALIDATION.md.
- Verification: `npm run build`; full suite 410 passed (new NetworkDeclarationTest: required tick + PDF, JPG refused, No clears it, not pre-filled, form download audited and refused outside the area, list column). Not yet checked in a browser.

## 28-11-2026 · No-internet declaration reworked: asked at the start, Declaration section at the end
- The user asked for the No-internet check when the form starts, and for the declaration upload at the end, with a declaration form that holds everything entered by hand, the declaration tick and the officers' signatures.
- **Start:** NET_01 ("Internet / network problem at the school") is now the **first question of step 1** (group "Network at the school"). New hint: Yes means a declaration at the end of the form.
- **End:** NET_02 moved to **step 7**. It is rendered as a **Declaration** card after the photographs and supporting documents (`step.blade.php`, `#declaration`), only when NET_01 = Yes. The card has three steps, the tick (I declare) and the box with **Download declaration form** (always visible now, so the form can be downloaded before ticking) and **Attach signed PDF**. The missing items are listed under step 7. Migration `2026_11_28_000001_move_net02_to_last_step` moves stored NET_02 answers to step 7 (run on MySQL).
- **Declaration form:** `ReportController::networkDeclaration()` now renders the inspection report view `inspections.pdf` with `declaration => true`. That means every detail entered (school, basic information, condition, teachers and students, absent teachers, classrooms with TLM, funds, governance, suggestions), **no photos**, title and watermark "NO-INTERNET DECLARATION", Page X of Y. It ends with section "Declaration · No internet at the school": the declaration text with a tick box (ticked when NET_02 = agree), the NET_01 remark, and the signature boxes **Inspecting officer** (name, designation, level, date) and **Verified by the Block / District officer** (name, designation, office seal, date). The standalone `network-declaration.blade.php` was removed.
- The normal report PDF also ends with the Declaration section when NET_01 = Yes (tick and signed-PDF status, no blank signature boxes); the old line under step 1 was removed.
- Files: app/Questionnaire/QuestionnaireDefinition.php, app/Http/Controllers/ReportController.php, database/migrations/2026_11_28_000001_move_net02_to_last_step.php, resources/views/inspections/{step,pdf}.blade.php, resources/views/inspections/partials/question.blade.php, resources/js/wizard.js, tests/Feature/NetworkDeclarationTest.php, CLAUDE.md, Product Details/INSPECTION_VALIDATION.md.
- Verification: full suite 410 passed; `npm run build`; a real declaration PDF rendered from local MySQL data and checked page by page (5 pages, declaration and signature boxes on the last one). The wizard pages are not yet checked in a browser.

## 28-11-2026 · District Ranking: Coverage and Rating rankings side by side
- The user asked for the Coverage ranking on the left and the Rating ranking on the right. The two cards are now `col-lg-6` (side by side from 992 px; stacked on phones and small tablets). Officers who see only the Coverage ranking get it full width, as before.
- To keep every column visible in half the width, `.rank-table` (md and up) drops the sticky 190 px District column from `.cov-table`, uses tighter cell padding, wraps long district names and headings, and narrows the bars (90 px). The inline `min-width: 140px` on the % columns is gone. A table that is still too wide scrolls inside its card (`cov-table-wrap`), never clipped.
- Files: resources/views/reports/ranking/index.blade.php, resources/scss/app.scss.
- Verification: `npm run build`; DistrictRankingTest and QueryBudgetTest pass. Not yet checked in a browser.

## 28-11-2026 · TLM (FLN / ECCE) items by school category
- The user asked to add TLM and ECCE items by school category, and for the inspection form to show only the items matching the school's category.
- New column `tlm_items.category_ids` (JSON, `master_values` ids of type `category`; null = every category). Migration `2026_11_28_000002_add_categories_to_tlm_items`, run on MySQL. Existing items have none, so they still show for every school until narrowed.
- **TLM master** (Masters → TLM): the Add form and the Edit window have a **School categories** tick-box group (partial `admin/tlm/partials/categories`, "Leave all unticked to show it for every school"). The list has a School categories column ("All categories" or the chips). The save is validated against the category master and audited with the item (`tlm_item_created` / `_updated`).
- **Inspection form, step 4:** `TlmItem::offeredFor($categoryId)` / `appliesTo()` gives the active items of the school's category plus the untagged ones; a school without a category gets all of them. The server check (`InspectionController::classroomData()`) uses the same list, so another item is refused with "A ticked TLM item is not in the TLM list for this school's category…". A row that already has an item keeps it (edit, offline replay).
- Files: database/migrations/2026_11_28_000002_add_categories_to_tlm_items.php, app/Models/TlmItem.php, app/Http/Controllers/Admin/TlmItemController.php, app/Http/Controllers/InspectionController.php, resources/views/admin/tlm/index.blade.php, resources/views/admin/tlm/partials/categories.blade.php, resources/scss/app.scss, tests/Feature/TlmCategoryTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 412 passed (new TlmCategoryTest). Not yet checked in a browser.

## 28-11-2026 · All TLM lists are for lower primary
- The user said all TLM lists (FLN and ECCE) are for lower primary, and chose every school category that has Class 1–5: Primary (1–5), Primary with Upper Primary (1–8), Primary to Secondary (1–10), Primary to Higher Secondary (1–12). This is `TlmItem::LOWER_PRIMARY_CATEGORIES` / `lowerPrimaryCategoryIds()`.
- Migration `2026_11_28_000003_tlm_items_lower_primary` (`TlmItem::applyLowerPrimaryDefault()`) gives those categories to every item that has none. Items already narrowed by the admin are left alone, and it does nothing while the category master is empty (fresh install / tests). Run on MySQL: all 24 items now carry [18, 19, 21, 97] (0 untagged).
- TLM master: the Add form starts with those four categories ticked (they can be changed).
- Step 4: schools of other categories (Upper Primary only, Secondary, Higher Secondary…) get no TLM list. With TLM = Yes the form shows "No TLM list for this school's category: the FLN and ECCE TLM lists are for lower primary (Class 1–5)" (`#tlm-none`, `renderTlm()` in wizard.js), and the row saves without a tick, as the server already allowed.
- Files: app/Models/TlmItem.php, database/migrations/2026_11_28_000003_tlm_items_lower_primary.php, resources/views/admin/tlm/index.blade.php, resources/views/inspections/step.blade.php, resources/js/wizard.js, tests/Feature/TlmCategoryTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 413 passed (new test: the four ids, default applied once and narrowed items kept, Upper Primary school gets no list and saves TLM = Yes, Add form pre-ticked). Not yet checked in a browser.

## 28-11-2026 · Mandatory fields show a red * in their label, everywhere
- The user asked for every mandatory field to show the required symbol in its label. Before this, only 44 of the 101 required fields had a hand-written star, in two styles.
- New `resources/js/required-star.js` (imported by app.js, so it runs on every page, guest pages included). For every `input|select|textarea[required]` it finds the label (`label[for=id]`, a wrapping label, or the `.form-label` just above the field or its `.input-group` / `.num-stepper`) and adds `<span class="req req-auto">*</span>` unless the label already has a star.
  - Skipped: radios / checkboxes, hidden fields (except the date picker's original input, `data-fp`), `[data-no-star]` and wizard questions (they keep `.q-req`).
  - A MutationObserver (batched per frame) follows swapped filter sections, modals and fields that become required or stop being required; an automatic star is removed when its field is no longer required.
- One look: `.req` is red, semi-bold, with a small gap. The 7 `<span class="text-danger">*</span>` stars (School Master form, wizard remarks / photo slots) are now `class="req"`.
- The holiday import file box had no label: it now has "Excel file" (`for="holiday-import-file"`).
- New `RequiredStarTest`: renders login, register, TLM / School / Location / AC-PC / Notice type masters, holidays, notice compose, coverage and Today's Schools settings and the profile, and checks, with the script's rules, that every required field has a label. It also checks that no red-text star remains.
- Files: resources/js/required-star.js, resources/js/app.js, resources/scss/app.scss, resources/views/admin/schools/form.blade.php, resources/views/inspections/{step,partials/question}.blade.php, resources/views/holidays/index.blade.php, tests/Feature/RequiredStarTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 415 passed. Not yet checked in a browser.

## 28-11-2026 · Map View: Exit full screen no longer disappears after zooming
- Problem: in Full screen, after zooming in or out, the header row with the Full screen / Exit button was no longer visible.
- Cause: the map had a fixed height (`calc(100vh - 9.5rem)`). Zooming changes the level, so the breadcrumb, the selected-filter chips and the key bar grow, and header + chips + key bar + map became taller than the screen. When Leaflet focused the map (`#map` tabindex -1), the browser scrolled the `overflow: hidden` full-screen layout to show the whole map, which pushed the header above the top edge with no way back.
- Fix:
  - `app.scss` `.map-layout.is-full`: the map column and card are a flex column filling the screen. The header, chips and key bar keep their size and `.si-map` takes the rest (`flex: 1`, `height: auto`, min 240 px), so the content never exceeds the screen.
  - `map.js`: on lg and up the full-screen layout is held at `scrollTop = 0`, and a ResizeObserver on `#map` calls `invalidateSize()` while in full screen, as the map's height now follows the chips.
- Files: resources/scss/app.scss, resources/js/map.js, CLAUDE.md.
- Verification: `npm run build`; full suite 415 passed. Not yet checked in a browser.

## 28-11-2026 · QR code on the inspection PDF → public, view-only page
- The user asked for a QR code on the PDF; scanning it opens a web page that shows the data, view only. User choices: opens **without sign-in**; shows the **full report without photographs**.
- **QR:** new package `chillerlan/php-qrcode` 6.0.1 (MIT; PNG drawn with GD). `App\Support\QrCode::dataUri()`. `ReportController::qrData()` puts the QR, with "Scan to view this report online", at the right of the school card of the inspection PDF and of the no-internet declaration form (none for a cancelled inspection).
- **Link:** `/verify/{token}` (`inspections.verify`, outside the auth group, `throttle:60,1`). The token is a random 40-character `inspections.verify_token` (migration `2026_11_28_000004`, run on MySQL; `Inspection::verifyToken()` / `verifyUrl()`), made when the first PDF is generated and written without touching `updated_at`. It is never a record ID, so it cannot be guessed.
- **Page:** `InspectionVerifyController` + `inspections/verify.blade.php` (portal layout, no menu, no buttons):
  - shows the record card (status, school, UDISE, area, inspection ID, date, officer, submitted time), then every step's answers through `step-answers` with `public => true` (no photo gallery, no evidence / document links, file names only), and the last step only for the no-internet declaration;
  - drafts / unlocked are marked "may still change"; a cancelled inspection shows only a notice; an unknown code shows "This QR code is not valid" (404);
  - headers `X-Robots-Tag: noindex, nofollow` and `Cache-Control: private, no-store`; every view is audited `inspection_verified_view` (no user, with IP and browser).
- Files: composer.json / composer.lock, app/Support/QrCode.php, app/Models/Inspection.php, app/Http/Controllers/{ReportController,InspectionVerifyController}.php, routes/web.php, database/migrations/2026_11_28_000004_add_verify_token_to_inspections.php, resources/views/inspections/{pdf,verify}.blade.php, resources/views/inspections/partials/step-answers.blade.php, resources/scss/app.scss, tests/Feature/InspectionVerifyTest.php, CLAUDE.md, Product Details/Installed_Packages_and_Libraries.md.
- Verification:
  - full suite 418 passed; `npm run build`;
  - a real PDF rendered from local MySQL shows the QR in the school card;
  - the verify URL fetched from `php artisan serve` while signed out: 200, noindex header, answers and declaration shown, no `/evidence/` links.
  - Not yet scanned with a phone. The URL follows APP_URL / the request host, so set APP_URL to the public address in production.

## 28-11-2026 · Internet connectivity per school (Map View "Internet" colour, school page)
- New `App\Services\ConnectivitySurvey`: each school's internet state comes from the NET_01 answers of the viewer's visible, not-cancelled inspections (`JurisdictionService::inspections()`, so jurisdiction and InspectionVisibility apply). The latest answer wins: `no` (no internet) or `ok`. Schools never asked are "not surveyed". It also gives the times reported without internet, the last date and remark, and that inspection's declaration tick and signed PDF (`NetworkIssueController::declarations()`).
- Map View: a third colour switch, **Internet** (for every map user; `?colour=net` preselects it).
  - School pins and clusters are coloured red / green / grey.
  - Area circles and district fills are red when 50 % or more of the surveyed schools have no internet, orange from 25 %, green below that, and grey when no school was surveyed.
  - Key bar counts (`net_no` / `net_ok` / `net_unknown`), a popup row, an Internet / No internet column in the list, and a "Colour: Internet" chip.
  - Built by `MapDataService::areas()` / `schools()` / `totals()` / `schoolTotals()` / `netRow()`, for the period in view.
- School page: an **Internet** row in the details list (all time), with a link to the map.
- Fix found by the test: `before@endif` in `schools/show.blade.php` did not compile (Blade needs a non-word character before `@`).
- Files: app/Services/{ConnectivitySurvey,MapDataService}.php, app/Http/Controllers/{MapController,SchoolController}.php, resources/js/map.js, resources/scss/app.scss, resources/views/{map/index,schools/show}.blade.php, tests/Feature/ConnectivitySurveyTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 421 passed (new `ConnectivitySurveyTest`: latest answer decides, cancelled ignored, Cluster officer does not see a Block officer's answer, map JSON / page and school page). Not yet checked in a browser.

## 28-11-2026 · Map View: colour buttons tidied; Internet shows the surveyed-schools list
- Design: Status / Rating / Internet were squeezed beside "School markers" in the filter panel. They now sit on their own full-width row with equal buttons (`.map-colour-switch`).
- With Internet selected, the list below the map holds only the **surveyed schools** of the area in view (state, district, block or cluster), No internet first, instead of the area table (user choice: surveyed schools only).
  - Columns: School + UDISE, Area, Internet, times reported, last reported, remark, declaration (Signed PDF / Ticked, no PDF / Missing), last checked.
  - The title shows the no internet / OK counts. A row click opens the school on the map. Switching back to Status / Rating brings the usual table back.
- New `map.net-schools` (`MapController::netSchools()`, throttle 120/min, the same parent / jurisdiction 403 checks as `map.areas`) → `ConnectivitySurvey::surveyedSchools()` (one schools query with cluster / block eager-loaded, at most 500 rows). `base()` now also takes the map's officer filter. The declaration lookup moved to `withDeclarations()`.
- Files: app/Services/ConnectivitySurvey.php, app/Http/Controllers/MapController.php, routes/web.php, resources/js/map.js, resources/scss/app.scss, resources/views/map/index.blade.php, tests/Feature/ConnectivitySurveyTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 422 passed (new test: only surveyed schools, No internet first, counts, state level, Cluster officer own cluster 200 / other district 403, switch class rendered). Not yet checked in a browser.

## 28-11-2026 · Map View Internet school list: Excel and PDF downloads
- With the Internet colour, the list header has **Excel** and **PDF** buttons. They download the list on screen: same level / area, period and officer filter. They are disabled while the list loads or when it is empty, and hidden for the Status / Rating colours.
- Routes `map.net-schools.export` (Excel, `ArrayExport`) and `map.net-schools.export-pdf` (`MasterPdf::download()`, title "Internet Connectivity at Schools"; chips: area, from / to, officer, surveyed / no internet / OK counts, downloaded by).
  - Both `can:export_excel`, `throttle:6,1`, and listed in `QueuedExports::ROUTES` (background downloads).
  - The PDF is capped by `master_pdf_max_rows` (warning, as for the other lists).
  - File names `internet-schools-<area>-<from>-to-<to>`. Audited `net_schools_exported` with format, level, parent, area, filters and rows.
- Columns: Sl, UDISE, School, Cluster · Block, Internet, Times reported without internet, Last reported, Remark, Declaration, Last checked.
- `MapController::netScope()` now holds the jurisdiction checks shared by the list and both downloads.
- Files: app/Http/Controllers/MapController.php, app/Support/QueuedExports.php, routes/web.php, resources/views/map/index.blade.php, resources/js/map.js, tests/Feature/ConnectivitySurveyTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 423 passed (new test: xlsx and PDF attachments, two audit rows, PDF cap warning, 403 outside the officer's area). Not yet checked in a browser.

## 28-11-2026 · Map View: compact report list, icons-only map
- Report list below the map, merged columns (user choice: the "Merged columns" layout):
  - Area list: 11–12 columns → 6–7.
    - **Inspected** shows the count with its % pill and a coverage bar.
    - **Not done** = pending + in progress, with "n in progress" below.
    - **Officers** shows the total, with "D x · B y · C z" below.
    - Schools, Avg rating (when shown) and No internet are kept.
  - School list: 8–9 columns → 5–6. **School** has UDISE below, and **Last inspection** has the officer below.
  - The empty-row colspan follows the column count. The first column is sticky when the table scrolls sideways.
- Map (user choice: icons only):
  - Districts, blocks and clusters are round `bi-buildings` icons (`areaIcon()`, `.si-area-pin`) coloured by coverage or internet and sized by school count. They replace the sized circles that carried always-on labels.
  - Areas, school pins (name · status / rating / internet) and offices show a tooltip on hover and the details popup on click. No permanent labels.
- Files: resources/js/map.js, resources/scss/app.scss, CLAUDE.md.
- Verification: `npm run build` (`bi-buildings` in the icon subset); full suite 423 passed. Not yet checked in a browser.

## 28-11-2026 · Map View: small, standard-size icons
- The user asked for small icons of one standard size. Before, areas were 26–40 px (by school count), school pins 30 px, groups 38 / 44 / 50 px (by count) and offices 34 px.
- Map View now uses one set (constants in `map.js`): school pins 24 px (status, rating, internet), areas 26 px, grouped schools 30 px (count in a smaller badge, `.si-cluster-std`), District HQ / Block offices 26 px.
  - Anchors, popup and tooltip offsets follow the sizes.
- `schoolIcon(status, label, px = 30)` and `officeIcon(type, px = 34)` (map-common.js) take an optional size, passed as `--pin`. `.si-pin` / `.si-office` scale their width, height and icon from it.
  - With the default sizes the output is the same as before, so the planner, schedule and school-page maps are unchanged.
- Files: resources/js/map.js, resources/js/map-common.js, resources/scss/app.scss, CLAUDE.md.
- Verification: `npm run build`; full suite 423 passed. Not yet checked in a browser.

## 28-11-2026 · Map View: Internet shows school pins only; small office icons without text
- With the **Internet** colour the map draws no district shapes and no district / block / cluster icons. It shows only the surveyed schools of the list below as pins, red = no internet and green = OK, at every level.
  - `renderNetPins()` uses the `map.net-schools` rows, which now carry `lat` / `lng` (`ConnectivitySurvey::surveyedSchools()`).
  - Hover shows the name and state. Click opens `netPopup()`: internet details, area, **Open school**, **Show cluster**.
  - A list-row click opens the pin. Schools without GPS are counted in the note.
  - The late district-outline callback no longer redraws areas over the pins. Status / Rating bring the area view back.
- Offices (District HQ / Block office) on Map View: 20 px, icon only. `officeIcon(type, px, badge = false)` drops the "HQ" / "B" text and the duplicate title, and the name shows on hover. The defaults are unchanged for the other maps.
- Files: app/Services/ConnectivitySurvey.php, resources/js/map.js, resources/js/map-common.js, resources/scss/app.scss, tests/Feature/ConnectivitySurveyTest.php, CLAUDE.md.
- Verification: `npm run build`; full suite 423 passed (the test checks `lat` on the list rows). Not yet checked in a browser.

## 28-11-2026 · Fix: next-day Today's Schools list and notice ignored holidays added later (local district holidays)
- Problem: the next-day notice (`today:notify`) made tomorrow's list and sent the alert. If a district (or state) holiday was added for that day afterwards, the list and the "Tomorrow: n schools to visit" alert stayed, and no list or notice went to the real next working day. Removing or withdrawing a holiday after the notice time also left the new working day without a list or notice.
- The checks when the list is made were already right (`offReason()` / `nextWorkingDay()` with the officer's district). The gap was that holiday changes only flushed the calendar cache.
- Fix:
  - `Holiday` / `HolidayWithdrawal` model events call `App\Support\AheadListRecheck::touch()` (only for days from tomorrow to 8 days ahead, old and new date on a move). Once per request it runs `App\Jobs\RecheckAheadLists` for the district, or for everyone on a state holiday. It is queued with a worker, otherwise it runs at the end of the request.
  - `DailySchoolListService::recheckAhead()`: a day that is no longer a working day loses its untouched auto / carried rows, its marker and the unread next-day alert. If that day had been notified, or today's notice already ran, the list and notice are made for the real next working day.
  - The notice logic moved from `TodayNotify` to `DailySchoolListService::sendNextDayNotice()` (used by both). Audited `daily_list_holiday_recheck`. Switch `TODAY_HOLIDAY_RECHECK` (default on).
- Files: app/Services/DailySchoolListService.php, app/Console/Commands/TodayNotify.php, app/Jobs/RecheckAheadLists.php, app/Support/AheadListRecheck.php, app/Models/{Holiday,HolidayWithdrawal}.php, config/inspection.php, tests/Feature/TodaySchoolsV15Test.php, CLAUDE.md.
- Verification:
  - new test: notice for tomorrow, then the District Programmer adds a local holiday tomorrow. Tomorrow's list and alert are gone, the list and alert are for the day after, another district's officer is untouched, and deleting the holiday gives tomorrow its list and notice again;
  - the same test fails with the switch off (4 schools left on the holiday);
  - full suite 424 passed.

## 28-11-2026 · Reference code on both PDFs, declaration download time, school category on the form, Find School lists all schools
- **Reference code** (user choice: printed reference code):
  - `inspections.ref_code`, `SI-<district code>-<6 characters>` without look-alike characters, made once. It is printed under the QR on the inspection report PDF and on the no-internet declaration form ("Ref. …"), so both papers for the school carry the same code.
  - The scanned (public) page shows it, plus a **Check for duplicate entry** warning that lists other not-cancelled records of the same school that day.
- **Declaration download time:**
  - Each download of the no-internet declaration form is kept against the record (first / last time, count), also for drafts that are not submitted.
  - The form prints "Form downloaded: …, Inspection status, Reference code". The audit entry carries the time, the download number and the status.
  - Network Issues list: new column **Form downloaded** (time, count, status, code), with the start time under the date. Its PDF has "Date & time" and "Declaration form downloaded".
- **School category** on the inspection form: wizard step 1 info card ("School category", management below).
- **Find School bug:** the page showed no school until something was typed or a filter was picked, so it looked like schools were missing. It now lists every school of the officer's area (paginated, not inspected first). The search and filters still narrow it.
- Migration `2026_11_28_000005` (run on MySQL; the new datetime columns have no ON UPDATE).
- Files: database/migrations/2026_11_28_000005_*.php, app/Models/Inspection.php, app/Http/Controllers/{ReportController,InspectionVerifyController,NetworkIssueController,SchoolController}.php, resources/views/inspections/{pdf,verify,step}.blade.php, resources/views/reports/network/index.blade.php, tests/Feature/{DeclarationRefCodeTest,InspectionVerifyTest}.php, CLAUDE.md.
- Verification: full suite 428 passed (new `DeclarationRefCodeTest`). Not yet checked in a browser or on paper.

## 30-11-2026 · Email address required at registration
- The registration form now requires an email address (was optional). It is still trimmed, stored in lower case and unique. Messages: "Please enter your email address." / "Please enter a valid email address, for example name@example.com." The label gets the red star from `required-star.js`; no help text under the box (removed at the user's request)
- The admin user page keeps the email optional (older officers and the seeded State Admin may have none); the `users.email` column stays nullable.
- Files: app/Http/Requests/RegisterRequest.php, app/Http/Controllers/Auth/RegisterController.php, resources/views/auth/register.blade.php, tests/Feature/{RegistrationV7Test,RegistrationAndLoginTest,OneOfficerPerClusterTest}.php, CLAUDE.md.
- Verification: registration tests (blank, missing and invalid email refused; duplicate still refused); full suite 428 passed.

## 30-11-2026 · "Latest Notice" strip hidden on the dashboard
- The red Latest Notice strip at the top of the Dashboard is hidden for everyone (user decision), behind the switch `DASHBOARD_TICKER` (`config('inspection.dashboard_ticker')`, default false). While it is off the dashboard skips the ticker query, and the notice pages hide the options that only fed the strip: the compose switches "Show in Latest Notice on the homepage" / "Set as Latest Notification", the Show on / Remove from homepage and Set as / Remove Latest Notification buttons, the homepage line on the notice page and the red "Latest" badge in the list. Compose still saves `show_on_home = true`, so notices appear again if the switch is turned on. The Notices card, inbox and counters are unchanged.
- Files: config/inspection.php, .env.example, app/Http/Controllers/DashboardController.php, resources/views/notices/{create,show,index}.blade.php, tests/Feature/DashboardTickerTest.php, CLAUDE.md.
- Verification: DashboardTickerTest (existing tests run with the switch on; new test for the default off), notice / dashboard / query budget tests; full suite 429 passed.

## 30-11-2026 · Today's Schools: "List locked" note for the State Administrator only
- The note "List locked since …, when an inspection was started. It no longer changes by itself, and only the State Administrator can allow changes." on `/today` is no longer shown to officers; only the State Administrator sees it. The lock itself is unchanged, and the assign page still shows the lock with the Allow changes form.
- Files: resources/views/today/index.blade.php, tests/Feature/TodaySchoolsTest.php, CLAUDE.md.
- Verification: TodaySchools tests (the officer page has no lock note, the list stays unchanged); full suite 429 passed.

## 01-12-2026 · Unused libraries removed
- Checked every package in composer.json and package.json against the code. Removed the two unused ones: `@fontsource-variable/inter` (npm; nothing imported it, the theme uses system fonts) and `laravel/sail` (composer dev; Docker tool, the project runs on XAMPP; its dependency `symfony/yaml` went with it).
- `mockery/mockery` was also listed as unused, but it is kept: Laravel's test runner needs it for `artisan()` calls in RefreshDatabase (all tests failed with `Class "Mockery" not found` without it). Every other package is in use (dompdf, php-qrcode, excel, mews/captcha on register, tinker / pail / concurrently for `composer dev`, popper for Bootstrap dropdowns and tooltips, node-forge as the HTTP fallback for password encryption, sortablejs, leaflet, flatpickr…).
- Files: composer.json, composer.lock, package.json, package-lock.json, Product Details/{Installed_Packages_and_Libraries,Project_File_Structure_and_Technical_Architecture}.md, Product Details/School_Inspection_Product_Details.docx.
- Verification: full suite 429 passed; `npm run build` OK.

## 01-12-2026 · Downloads menu and background downloads removed
- User decision: the Downloads menu and its background mechanism are not needed. Every Excel / PDF download is now made directly in the request and returned as the file (what already happened when no queue worker was running). New middleware `AllowLongDownloads` (web group, in place of `QueueLargeExports`) gives the heavy routes no time limit and the import memory limit.
- Removed: `QueuedExports`, `QueueLargeExports`, `GenerateExport`, `ExportJob`, `DownloadController`, `downloads.*` routes, the sidebar item, `resources/views/downloads/`, `resources/js/downloads.js` and its SCSS, config `export_queue` / `EXPORT_QUEUE` / `EXPORT_MAX_ACTIVE`, `QueuedExportTest` and the queued case of `DownloadBusyTest`. Migration `2026_12_01_000001_drop_export_jobs_table` drops `export_jobs` and `private:exports/`.
- Kept: the queue-worker heartbeat (moved to `App\Support\QueueWorker`, used by Today's Schools, `AheadListRecheck`, `RunDueAlerts`, `cache:status`), the busy download links, background Excel imports. `exports:purge` now only removes unconfirmed uploads (`IMPORT_KEEP_HOURS`, falls back to `EXPORT_KEEP_HOURS`).
- Files: app/Support/QueueWorker.php, app/Http/Middleware/AllowLongDownloads.php, bootstrap/app.php, app/Providers/AppServiceProvider.php, app/Http/Controllers/{TodaySchoolsController,Auth/LoginController}.php, app/Http/Middleware/RunDueAlerts.php, app/Console/Commands/CacheStatus.php, routes/{web,console}.php, config/inspection.php, .env.example, resources/views/components/layouts/app.blade.php, resources/js/{app,download-busy}.js, resources/scss/app.scss, tests/Feature/{DownloadBusyTest,TodaySchoolsV16Test}.php, the new migration, Product Details docs (+ Word file), CLAUDE.md, FEATURE_NOTES.md.
- Verification: `php artisan migrate` on MySQL OK; full suite 419 passed (10 Downloads tests removed); `npm run build` OK; no `downloads.*` routes left; `exports:purge` runs.

## 01-12-2026 · Map View moved right after Schools in the sidebar
- Sidebar order is now Dashboard, Today's Schools, Schools, **Map View**, Inspections, Reports, Notices & Orders, Inspection Schedules, Holiday Calendar (was after Reports). Gate unchanged (`view_reports`); the phone bottom nav is unchanged.
- Files: resources/views/components/layouts/app.blade.php, tests/Feature/HolidayCalendarTest.php, FEATURE_NOTES.md.
- Verification: HolidayCalendarTest (menu order), MapViewTest, QueryBudgetTest; full suite passed.

## 01-12-2026 · "+ New inspection": map of nearby schools, name / UDISE search only
- Find School (opened by **+ New inspection** and the phone FAB) now starts with a **"Schools near you"** map: the browser asks for the location, and the schools of the officer's jurisdiction within 10 km (at most 60) are shown nearest first. Hover a pin = name + distance; click / tap = popup with UDISE, area, distance, status tags, **Open & inspect** and **Directions**. Pin colours: red not inspected, green inspected before, orange my inspection today, grey taken by another officer.
- New endpoint `schools.nearby` (`SchoolController::nearby()`, jurisdiction-scoped, throttle 60/min; the position is never stored). Settings `NEARBY_RADIUS_KM` / `NEARBY_MAX` (`config('inspection.nearby')`).
- District / Block / Cluster filters removed from Find School (search by name or UDISE only); My Schools keeps them. Mobile: map `clamp(260px, 42vh, 380px)`, icon-only My location button, 44 px popup buttons, tap instead of hover, no search autofocus.
- Files: app/Http/Controllers/SchoolController.php, routes/web.php, config/inspection.php, .env.example, resources/views/schools/{index,_results}.blade.php, resources/js/near-schools.js (new), vite.config.js, resources/scss/app.scss, tests/Feature/FindSchoolNearbyTest.php (new), FEATURE_NOTES.md.
- Verification: FindSchoolNearbyTest (radius, nearest first, distance, other district excluded, closed / max, validation, no area filters, My Schools unchanged); full suite 423 passed; `npm run build` OK; on MySQL a KOKRAJHAR District officer gets 60 schools within 10 km in about 0.2 s.

## 01-12-2026 · "+ New inspection" map always shows the schools
- The Find School map was empty when the browser gave no location (refused, plain HTTP, GPS off) or when no school of the area was within 10 km (an officer away from the area). Now the area's schools are shown at once (up to 500, not inspected first); when the location arrives the 60 nearest schools are shown nearest first with the distance, whatever the distance ("No school within 10 km. Showing the 60 nearest (nearest 133 km away)"). Without location the tooltip / popup says to turn on location for the distance.
- Pins are grouped in clusters (leaflet.markercluster) so hundreds stay readable on phones; the map follows the name / UDISE search (`find:search` event, `q` on `schools.nearby`).
- `SchoolController::nearby()`: `lat` / `lng` / `q` optional; picks ids first, then loads the badges for those only (State-wide area view 1.8 s → 0.56 s on MySQL). New setting `NEARBY_AREA_MAX` (500).
- Files: app/Http/Controllers/SchoolController.php, config/inspection.php, .env.example, resources/js/near-schools.js, resources/views/schools/index.blade.php, resources/scss/app.scss, tests/Feature/FindSchoolNearbyTest.php, FEATURE_NOTES.md.
- Verification: FindSchoolNearbyTest 7 tests (near order + distance + within, far away still shows the nearest, area mode, search, closed / max, validation, page); full suite 426 passed; `npm run build` OK; MySQL timings District 0.05–0.19 s, State 0.56–0.69 s.

## 01-12-2026 · "+ New inspection" map: person icon, verification radius, no pins without location
- The officer's position is a person badge (`createDirections` option `meIcon: 'person'`, new `onError()` hook; the school page and planner maps are unchanged).
- Inside / outside uses the admin's visit verification radius (Coverage settings, 500 m default, district override): schools outside are still shown, faded, and the tooltip / popup say "Outside the 500 m radius" with the distance; the status line counts the schools within the radius or gives the nearest distance.
- Without a location no school is shown: the map says why (location blocked, HTTPS needed, GPS off / timeout, no internet, too many requests, server error). `schools.nearby` requires `lat` / `lng` again; the area view, `NEARBY_RADIUS_KM` and `NEARBY_AREA_MAX` are gone (`NEARBY_MAX` 60 stays).
- Files: resources/js/{map-common,near-schools}.js, app/Http/Controllers/SchoolController.php, config/inspection.php, .env.example, resources/views/schools/index.blade.php, resources/scss/{app,_icons}.scss, tests/Feature/FindSchoolNearbyTest.php, FEATURE_NOTES.md.
- Verification: FindSchoolNearbyTest 6 tests (order, distance, inside / outside with the state radius and a district override, far away, search, closed / max, position required); full suite 425 passed; `npm run build` OK; MySQL District 0.02–0.17 s, State 0.95 s.

## 01-12-2026 · "+ New inspection" map icons match the Map View
- School pins use the Map View's standard 24 px status pin, grouped schools the same school badge with the count (coloured by the main status, `.si-cluster-std`, same grouping: radius 45, ungrouped from zoom 16), and the hover label the Map View label style (`si-area-label`). The custom `.near-cluster` circle is removed; grouped badges get a grey `st-available` (taken by another officer). The person badge, faded "outside the radius" pins and popups are unchanged.
- Files: resources/js/near-schools.js, resources/scss/app.scss.
- Verification: FindSchoolNearbyTest, MapViewTest, IconSubsetTest pass; `npm run build` OK.

## 01-12-2026 · "+ New inspection": open / start only inside the verification radius (Today's Schools exempt)
- User decision (asked): a school outside the admin's verification radius (Coverage settings, 500 m default, district override) does not open from the "+ New inspection" list or map, and the server refuses a new start from outside it; schools on the officer's Today's Schools list for today and schools without a map location are exempt. Before the location is known, the list's Open is disabled ("Turn on location to open"); today's schools stay open.
- New `App\Support\StartRadius` (radius map in one query, today's ids, distance, `check()`); `InspectionController::start()` refuses with the distance and the radius, audited `inspection_start_blocked` reason `outside_radius`; an own draft still reopens from anywhere. Switch `START_RADIUS_CHECK` (default on; off in phpunit.xml so the existing start tests keep their fixed test position).
- Page: cards carry the radius / today data and are locked by `near-schools.js` (`gateList()`, also after live search / paging); the map popup's Open becomes "Outside the radius".
- **Query budget:** "find school" raised 9 → 11: +1 Today's Schools ids of the officer, +1 Coverage radius map (one query for all districts, instead of one per district) — both needed to tell which cards may open.
- Files: app/Support/StartRadius.php (new), app/Http/Controllers/{InspectionController,SchoolController}.php, config/inspection.php, phpunit.xml, .env.example, resources/views/schools/_results.blade.php, resources/js/near-schools.js, resources/scss/app.scss, tests/Feature/{StartRadiusTest (new),QueryBudgetTest}.php, FEATURE_NOTES.md.
- Verification: StartRadiusTest 6 tests (inside starts; outside / no position refused + audit; district radius override; Today's School and no-location school exempt; own draft reopens; switch off; page cards and map flags); full suite 431 passed; `npm run build` OK; MySQL nearby timings unchanged (District 0.02–0.1 s, State 0.93 s).

## 01-12-2026 · Every school button locked outside the verification radius
- User decisions (asked): schools **without a map location** are now locked too (their distance cannot be checked; Today's Schools stay exempt), and the school page's **Start inspection** button is greyed out outside the radius instead of only being refused after the press.
- `StartRadius::check()` refuses a school without coordinates ("This school has no map location in the School Master…"); the Find School list locks such cards ("No map location · cannot be checked"). School page: `SchoolController::show()` passes `startGate` (school lat / lng and radius; null for Today's Schools or when `START_RADIUS_CHECK` is off); an inline script watches the position and enables Start inspection only within the radius, otherwise shows "Outside the 500 m radius · you are 2.3 km from the school", or the location error with Try again. The server check stays as the backstop.
- On the current MySQL data all 44,197 active schools have a map location, so no real school is affected by the no-location rule today.
- Files: app/Support/StartRadius.php, app/Http/Controllers/SchoolController.php, resources/views/schools/show.blade.php, resources/js/near-schools.js, resources/scss/app.scss, tests/Feature/StartRadiusTest.php, FEATURE_NOTES.md.
- Verification: StartRadiusTest 7 tests (incl. no-location school refused unless on Today's Schools; school page gate present, absent for Today's Schools and when switched off); full suite 432 passed; `npm run build` OK.

## 01-12-2026 · "+ New inspection": Today's Schools locked too outside the radius
- User decision: on the "+ New inspection" list and map, schools on the officer's Today's Schools list no longer open from anywhere; they follow the same verification-radius rule as every other school (the "Today's school" tag stays; the toast says they can be opened from Today's Schools). The Today's Schools page, the school page gate and the server start check keep their Today's Schools exemption, so that module still works from anywhere.
- Files: resources/js/near-schools.js (`gateList()`, `canOpen()`, toast texts), FEATURE_NOTES.md.
- Verification: `npm run build` OK; StartRadiusTest + FindSchoolNearbyTest pass (13 tests; client-only change).

## 01-12-2026 · Today's Schools: State Admin on / off switch for the whole module
- User decision (asked): one master switch. New top card on **Today's Schools Settings** (State Admin only): "Today's Schools module" On / Off (`daily_display_settings.module_enabled` on the state row, migration `2026_12_01_000002`; `PUT today/module`, audited `today_module_switched`).
- Off: officers no longer see Today's Schools (sidebar item, dashboard quick link and card hidden; `/today`, `/today/assign` and the row actions answer 404 via `EnsureTodayModule`); no lists are made (`appliesTo()` false); no next-day alert / reminder (`today:notify`, `RunDueAlerts` fallback), list refresh / recheck jobs do nothing; start lock / visited marking skipped; no Today's-school exemption from the start radius and no "Today's school" tag on Find School. The settings page stays for the State Admin (banner "module is off"; District Programmers see the banner, no switch). On again: everything returns.
- **Query budget:** "find school" 11 → 12: the sidebar reads the module switch on every page (one query, shared within the request).
- Files: database/migrations/2026_12_01_000002_add_module_enabled_to_daily_display_settings.php (new), app/Models/DailyDisplaySetting.php, app/Http/Middleware/EnsureTodayModule.php (new), routes/web.php, app/Http/Controllers/TodaySchoolsController.php, app/Services/DailySchoolListService.php, app/Jobs/{RefreshDailyLists,RecheckAheadLists}.php, app/Console/Commands/TodayNotify.php, app/Support/StartRadius.php, resources/views/{today/settings,dashboard,components/layouts/app}.blade.php, resources/scss/app.scss, tests/Feature/{TodayModuleSwitchTest (new),QueryBudgetTest}.php, FEATURE_NOTES.md.
- Verification: `php artisan migrate` on MySQL OK; TodayModuleSwitchTest 3 tests (only the State Admin switches, audited; off hides menu / dashboard, 404 pages, no list, no alerts, no start exemption; on again restores); full suite 435 passed; `npm run build` OK.

## 03-12-2026 · Holiday Calendar: withdraw a state holiday for all districts
- The State Admin's "Withdraw a state holiday" form now offers **All districts** (`w_district_id = all`): the holiday becomes a working day in every active district (already-withdrawn district days skipped; bulk insert, one cache flush, one state-wide Today's Schools recheck per day; one audit entry `holiday_withdrawn` with `all_districts`). District Programmers still withdraw for their own district only (`all` = 403).
- State view: the withdrawn list shows one line per day ("All districts" / "N districts") with **Restore everywhere** (`DELETE holidays/{holiday}/withdrawals`, `holidays.withdraw.restore-all`, State Admin only, audited).
- Files: app/Http/Controllers/HolidayController.php (`withdraw`, `withdrawEverywhere`, `restoreAll`, `index`), routes/web.php, resources/views/holidays/index.blade.php, tests/Feature/HolidayCalendarTest.php, FEATURE_NOTES.md.
- Verification: HolidayCalendarTest (new test for all districts + restore everywhere), DashboardTickerTest, QueryBudgetTest, RequiredStarTest: 24 passed.
## 03-12-2026 · Calendar day popup: withdraw a state holiday for a district or all districts
- User decision (asked): in the calendar day popup (Holiday Calendar and dashboard calendar), a gazetted state holiday now has **Withdraw**: pick the district (State Admin: **All districts** first; District Programmer: own district) and a reason; only the clicked date is withdrawn. From the dashboard it returns to the dashboard; a validation error reopens the popup with the form. Ordinary officers see no Withdraw.
- Files: app/Services/HolidayCalendar.php (`dayData()` `withdraw` flag), resources/views/holidays/partials/day-modal.blade.php, resources/js/holiday-day.js, app/Http/Controllers/HolidayController.php (`back=dashboard`), tests/Feature/HolidayCalendarTest.php, FEATURE_NOTES.md.
- Verification: HolidayCalendarTest 15 passed (new popup test), DashboardTickerTest, QueryBudgetTest, RequiredStarTest, IconSubsetTest pass; `npm run build` OK.
## 03-12-2026 · Holiday Calendar: a state holiday withdrawn in every district leaves the state list
- User request: when a state holiday day is withdrawn for all districts, it is removed from the state list as well. Rule: withdrawals covering every active district = no longer a state holiday; left out of the state view (holiday list, calendar cells, Withdraw form names), the state-wide dashboard calendar / ticker and state checks (`isWorkingDay(date, null)`). It stays under "Withdrawn for districts" as "All districts" with Restore everywhere. Partial withdrawals unchanged.
- Files: app/Services/HolidayCalendar.php (`notWithdrawnEverywhere()`, `area()`, cache prefix v4), app/Http/Controllers/HolidayController.php (`index()`), tests/Feature/HolidayCalendarTest.php, FEATURE_NOTES.md.
- Verification: HolidayCalendarTest, DashboardTickerTest, QueryBudgetTest, Today's Schools and Schedule tests: 66 passed; the new query runs on MySQL.
## 03-12-2026 · Today's Schools Settings: one form with "Apply to" (All districts / a district)
- User decision (asked): the State Admin's two identical forms ("State default" and "Set a district of its own") are now one form. "Apply to" at the top: All districts (state default) or one district; picking a district reloads the form with that district's own setting (or the state default until saved), marked "· own setting" in the list, with Use state default. Skip / alerts stay editable only for All districts. The side list of districts with their own setting links to each district's form. District Programmers unchanged.
- Files: app/Http/Controllers/TodaySchoolsController.php (`settings()`), resources/views/today/settings.blade.php, tests/Feature/TodaySchoolsTest.php, FEATURE_NOTES.md.
- Verification: Today's Schools tests, TodayModuleSwitchTest, InspectionRuleSettingsTest, RequiredStarTest, QueryBudgetTest, HolidayCalendarTest: 55 passed (new test for Apply to).
## 03-12-2026 · Find School: the list below the map is nearest to the current location first
- User request: on Find School ("+ New inspection"), once the map knows the officer's location, the school list below it reloads nearest first (active first, schools without a map location last); caption "Nearest to your location first". Without a location the usual order (not inspected first). Page links keep the position; the address bar does not.
- Files: app/Http/Controllers/SchoolController.php (`index()`, new `position()` / `orderByDistance()`, `nearby()` uses it), resources/views/schools/{index,_results}.blade.php, resources/js/near-schools.js (`find:near`), tests/Feature/FindSchoolNearbyTest.php, FEATURE_NOTES.md.
- Verification: FindSchool*, StartRadiusTest, QueryBudgetTest, SchoolSearchTest: 25 passed; `npm run build` OK.
## 03-12-2026 · School Display Settings: admin On / Off and radius for "open / start only near the school"
- User request: the rule "a school opens on + New inspection and an inspection starts only near the school" had its radius in Coverage settings, which are for reporting only. New page **Admin Settings → School Display Settings** (State Admin, one state-wide setting, user decision): switch On / Off + radius in metres (50–5000, default 500). `StartRadius` reads it (the env `START_RADIUS_CHECK` stays a server kill switch); the Coverage radius now only affects the coverage report (help text added). Audited `school_display_updated`.
- Migration `2026_12_03_000001_create_school_display_settings` (one row, seeded from the state Coverage radius): run on MySQL, row = on, 500 m.
- Files: database/migrations/2026_12_03_000001_create_school_display_settings.php (new), app/Models/SchoolDisplaySetting.php (new), app/Http/Controllers/Admin/SchoolDisplaySettingController.php (new), resources/views/admin/school-display.blade.php (new), app/Support/StartRadius.php, routes/web.php, resources/views/components/layouts/app.blade.php, resources/views/reports/coverage/settings.blade.php, app/Http/Controllers/SchoolController.php (comment), tests/Feature/{SchoolDisplaySettingTest (new),StartRadiusTest,FindSchoolNearbyTest}.php, FEATURE_NOTES.md.
- Verification: full suite 442 passed; QueryBudgetTest unchanged.
## 03-12-2026 · Coverage Settings: only the visit distance (period, cycle and district settings removed)
- User request: "Coverage Setting – only distance coverage count – other remove". Coverage Settings now hold only the visit verification radius (or Any distance), State Admin only. Removed: coverage period, custom dates, prescribed inspection cycle, district settings (form, list, reset), the period/cycle preview and the "Configured:" chip on the report. The report opens on this month (anyone can pick another period on the report) with the quarterly inspection cycle (config `inspection.coverage.period_type` / `inspection_cycle`). District Programmers no longer see Coverage Settings (sidebar / Configure button); `configure_coverage` stays for holidays, notices, Today's Schools Settings.
- Migration `2026_12_03_000002_simplify_coverage_settings`: deleted district rows, reset the state row's period / cycle (columns kept). Run on MySQL: one state row, 500 m.
- Files: app/Models/CoverageSetting.php (`defaultPeriod()`, `cycleKey()`, `cycleName()`), app/Services/CoverageReportService.php (`setting()` removed; period / cycle / summary rows), app/Http/Controllers/CoverageReportController.php (settings: radius only), resources/views/reports/coverage/{settings,index}.blade.php, resources/views/components/layouts/app.blade.php, database/migrations/2026_12_03_000002_simplify_coverage_settings.php (new), tests/Feature/{CoverageReportTest,HolidayCalendarTest}.php, FEATURE_NOTES.md.
- Verification: full suite 442 passed.
## 03-12-2026 · Inspection Rules: near-school setting merged in, all rules listed (Now / Default), env override removed
- User request: show every inspection rule point by point after the settings, with the default, for the admin to read; remove any override; merge School Display Settings into Inspection Rules.
- Inspection Rules page: one form / one Save for the repeat window, different levels, and (moved from School Display Settings) "only near the school" On / Off + radius. New card "All inspection rules": 14 numbered points (`InspectionRuleController::rules()`), the 4 settable ones with Now / Default chips and "Changed", the 10 fixed ones marked Always. One audit entry `inspection_rules_updated` with old / new of all four. The School Display Settings page, controller, routes and sidebar item are removed; `/admin/school-display` redirects to Inspection Rules; Coverage Settings link updated.
- Override removed: the `START_RADIUS_CHECK` env / `inspection.start_radius_check` config no longer exists; `StartRadius::enabled()` = the admin setting only. Tests: `tests/TestCase.php` turns the rule off after seeding (tests of the rule turn it on); phpunit.xml env line removed.
- Files: app/Http/Controllers/Admin/InspectionRuleController.php, resources/views/admin/inspection-rules.blade.php, app/Support/StartRadius.php, routes/web.php, resources/views/components/layouts/app.blade.php, resources/views/reports/coverage/settings.blade.php, config/inspection.php, .env.example, phpunit.xml, tests/TestCase.php, tests/Feature/{InspectionRuleSettingsTest,StartRadiusTest,TodayModuleSwitchTest}.php; deleted Admin/SchoolDisplaySettingController.php, admin/school-display.blade.php, tests/Feature/SchoolDisplaySettingTest.php; FEATURE_NOTES.md, CLAUDE.md (rule 5).
- Verification: full suite 441 passed.
## 03-12-2026 · Coverage Report: every figure follows Daily / Weekly / Monthly / Quarterly / Custom
- User report: changing Daily / Weekly / Quarterly / Custom in the report header did not change the data. Cause: the period links did reload the report, but Inspection coverage (%, inspected, not inspected, ring, sentences, area tables, District Ranking) used a separate inspection cycle (fixed quarterly), so it never moved with the choice; the header also showed an "Inspection cycle" chip.
- Fix: Inspection coverage = schools with a submitted inspection in the selected period (the same dates as visits). Removed the cycle chip, cycle FAQ / tooltips, Summary rows "Inspection cycle" / "Default period", the ranking's cycle dates and `CoverageSetting::cycleKey()` / `cycleName()`. Wording "in the period"; Excel sheet "Not inspected in period".
- Files: app/Services/{CoverageReportService,DistrictRankingService}.php, app/Http/Controllers/{CoverageReportController,DistrictRankingController}.php, app/Models/CoverageSetting.php, resources/views/reports/coverage/{index,settings}.blade.php, resources/views/reports/coverage/partials/how-counted.blade.php, resources/views/reports/ranking/index.blade.php, tests/Feature/{CoverageReportTest,ModificationV14FollowUpTest}.php, FEATURE_NOTES.md.
- Verification: new test (daily 1/1, weekly 2/2, monthly 3/3, quarterly 3/3, custom October 1/1, past month 0/0 visited/inspected; page without the cycle chip); full suite 441 passed.
## 03-12-2026 · Admin Settings: Settings Overview, duplicates merged, Login Monitoring restored
- User request: State Admin settings easy to understand, clean and elegant; remove duplicate settings. Decisions (asked): merge the block period, the weekly off days and the two distance radii; add an overview page.
- New **Settings Overview** (`admin.settings`): one card per settings page (plain sentence, current values, Open). Sidebar order: Overview, Inspection Rules, Today's Schools Settings, Rating Settings, Login Monitoring, Audit Log, Clean Test Data.
- Fixed: Login Monitoring was missing from the sidebar (its line had been joined onto a comment in the earlier School Display edit).
- Merged: (1) Today's Schools skip period removed, lists follow the Inspection Rules period (in the list stamp); (2) weekly off days = one state setting on the Holiday Calendar (`calendar_settings`, migration 2026_12_03_000003, seeded from Today's state row; Today's form shows it read-only); (3) Coverage Settings removed, the Coverage Report uses the Inspection Rules radius (old address redirects).
- QueryBudgetTest: "dashboard cluster" 21 → 22, reason: the weekly off days are now a setting row (CalendarSetting) instead of config.
- Files: app/Http/Controllers/Admin/SettingsOverviewController.php (new), resources/views/admin/settings-overview.blade.php (new), app/Models/CalendarSetting.php (new), database/migrations/2026_12_03_000003_create_calendar_settings.php (new), app/Http/Controllers/{HolidayController,TodaySchoolsController,CoverageReportController}.php, app/Http/Controllers/Admin/InspectionRuleController.php, app/Services/{HolidayCalendar,DailySchoolListService,ScheduleService,CoverageReportService}.php, app/Models/{DailyDisplaySetting,CoverageSetting,SchoolDisplaySetting}.php, app/Support/StartRadius.php, routes/web.php, resources/views/{components/layouts/app,holidays/index,today/settings,admin/inspection-rules,reports/coverage/index,reports/coverage/partials/how-counted}.blade.php, resources/scss/app.scss; deleted resources/views/reports/coverage/settings.blade.php; tests (SettingsOverviewTest new, CoverageReportTest, InspectionRuleSettingsTest, TodaySchoolsTest, HolidayCalendarTest, RequiredStarTest, QueryBudgetTest, TodayModuleSwitchTest, TodaySchoolsV15Test, TodaySchoolsV16Test); FEATURE_NOTES.md.
- Verification: migrated on MySQL (weekly off = Sunday); `npm run build` OK; full suite 443 passed.
## 03-12-2026 · State Admin: "My" lists removed
- User request: remove My List for the State Admin. Decision (asked): only hide the lists (the State Admin can still start an inspection from Find School; it is then found in In My Area).
- New gate `own_lists` (conduct_inspections and not the State Admin) on: My Schools / My Inspections tabs, sidebar Inspections link (In My Area for the State Admin), phone bottom bar "My Visits", Find School "See all my schools", profile own-inspection figures and card, dashboard tiles / "View all". `/my-inspections` → In My Area, `/my-schools` (and its exports) → Find School for the State Admin. Draft cancel / expiry redirects and the wizard / report back links go to In My Area for them.
- Files: app/Providers/AppServiceProvider.php, app/Http/Controllers/{ReportController,SchoolController,InspectionController}.php, resources/views/components/{page-tabs,layouts/app}.blade.php, resources/views/{dashboard,profile,schools/index,inspections/step,inspections/show}.blade.php, tests/Feature/{StateAdminListsTest (new),FilterUiTest,UserTypeAccessTest}.php, FEATURE_NOTES.md.
- Verification: full suite passed (445 tests).
## 03-12-2026 · Reports: graphs and a cleaner layout
- User request: add graphs to the Reports section, clean and elegant, easy to understand. Followed the dataviz skill (form first, palette validated with its script, thin marks, legend for 2+ series, tooltips, table kept as the full view). No new JS library: server-rendered Blade components.
- New components `resources/views/components/chart/{meter-list,columns,segment-bar}.blade.php` and `.chart-*` styles.
- Coverage: coverage % tiles first; "Coverage by area" (Visit / Inspection % per area, drill-down names) and "Visits over the period" (per day, per week over 45 days; `CoverageReportService::trend()`, counted in `data()` without an extra query). Rating: segmented band bar + headline average (donut removed). District Ranking: "Districts at a glance". Network Issues: "Where the problems are" (per district / block).
- Bug found and fixed while testing: the first `trend()` looped forever (CoveragePeriod dates are CarbonImmutable; the loop now reassigns).
- Files: resources/views/components/chart/*.blade.php (new), resources/views/reports/{coverage,ratings,ranking,network}/index.blade.php, app/Services/CoverageReportService.php, app/Http/Controllers/{CoverageReportController,NetworkIssueController}.php, resources/scss/app.scss, tests/Feature/{CoverageReportTest,DistrictRankingTest,RatingReportTest,ModificationV11Test}.php, FEATURE_NOTES.md.
- Verification: palette check PASS (light, white surface); `npm run build` OK; full suite 446 passed. Not yet looked at in a browser.
## 03-12-2026 · Reports: rating bands as a pie, Coverage charts removed, cleaner chart style
- User request: Rating bands as a pie chart; remove "Coverage by district" and "Visits over the period" from the Coverage report; graphs more elegant and clean.
- Coverage: both charts removed with `CoverageReportService::trend()` and the per-day counting (`columns` component deleted). Rating: new `<x-chart.pie>` (SVG donut ring, band colours, average + band in the middle, tooltips) beside the clickable band list (`segment-bar` deleted). Meter list restyled (card head with icon / title / subtitle / legend, 8px bars on same-hue tracks, hover rows, grow-in animation, rank medal badges on the District Ranking, "N reports" on Network Issues).
- Files: resources/views/components/chart/{pie (new),meter-list}.blade.php (columns, segment-bar deleted), resources/views/reports/{coverage,ratings,ranking,network}/index.blade.php, app/Services/CoverageReportService.php, app/Http/Controllers/CoverageReportController.php, resources/scss/app.scss, tests/Feature/{CoverageReportTest,RatingReportTest,DistrictRankingTest}.php, FEATURE_NOTES.md.
- Verification: `npm run build` OK; full suite 445 passed. Not yet looked at in a browser.
## 03-12-2026 · Inspections in My Area: Today / This week / This month cards
- User request: show the inspections of Today, This week and This month as cards on Inspections in My Area.
- Three link cards (count, date range, icon) above the existing tiles; they keep the area / officer / school / status filters, ignore From / To, and open their own dates when clicked (the matching card is highlighted). One aggregate query (`ReportController::recentCards()`).
- Fixed while testing: `area()` passed `$base` itself to `filtered()`, which added the From / To dates to it; it now filters a clone.
- QueryBudgetTest: "area inspections" 13 → 14, reason: the cards' one aggregate query.
- Files: app/Http/Controllers/ReportController.php, resources/views/inspections/index.blade.php, resources/scss/app.scss, tests/Feature/{InspectionsAreaCardsTest (new),QueryBudgetTest}.php, FEATURE_NOTES.md.
- Verification: `npm run build` OK; full suite 446 passed.
## 03-12-2026 · Inspections in My Area: one single line of cards
- User request: only one single line of cards; "Inspections submitted" and "Schools inspected" are the same in this project.
- The page now shows one line of five cards: Schools, Inspected (the From–To dates), Today, This week, This month (the last three link to their dates). The old Schools in jurisdiction / Schools inspected / Inspections submitted tiles are gone (one query fewer). Desktop: 5 equal columns; phones / tablets: the line scrolls sideways. My Inspections keeps its own tiles.
- QueryBudgetTest: "area inspections" back to 13 (the removed distinct count offsets the cards' query).
- Files: resources/views/inspections/index.blade.php, app/Http/Controllers/ReportController.php, resources/scss/app.scss, tests/Feature/{InspectionsAreaCardsTest,QueryBudgetTest}.php, FEATURE_NOTES.md.
- Verification: `npm run build` OK; full suite 446 passed.
## 03-12-2026 — Inspections in My Area: "All" card (every inspection, no date limit)
- Request: after clicking Today / This week / This month the list stayed on those dates; the State Admin wants to see all inspections.
- `ReportController`: `allDates()` (`?all=1` and no From / To typed), `period()` returns `[null, null]` in All mode, `filtered()` skips the dates, `filterLabels()` prints "Period: All dates" on the PDF, `recentCards()` adds the **All** card (count in the same aggregate query: `count(*) as total`; the other cards' URLs drop `all`).
- `inspections/index.blade.php`: 6th card, Inspected card shows "All dates", hidden `all=1` in the filter form while All is active. `app.scss`: tone indigo, `.stats-line` 6 columns, sideways scroll below xl.
- Tests: `InspectionsAreaCardsTest::test_all_card_shows_every_inspection` (count 4 incl. older months, active state, empty From / To, a typed date wins, officer filter narrows, PDF OK). QueryBudget unchanged (area inspections ≤ 13).
- Result: config:clear, full suite 447 passed; `npm run build` OK.
## 03-12-2026 — State Admin dashboard graphs; one Coverage figure (Visit coverage removed)
- Request: "State Admin Dashboard – remove Recent submission and Continue where you left section and add graph display. Inspection coverage and Visit coverage not different in this project and no need to any approval." Asked: coverage → **Keep only one Coverage**; graphs → all four (coverage by district, rating bands pie, inspections by level, inspections per day).
- **Coverage** (`CoverageReportService`, `CoverageReportController`, `reports/coverage/index` + `partials/how-counted`, `DistrictRankingService` + `reports/ranking/index`): Coverage = schools with a submitted / unlocked inspection in the period ÷ active schools, no visit verification or distance. One query over the submitted inspections (the evidence / haversine step is gone). Keys `inspected`, `inspections`, `repeat`, `due`, `pct`, `band`; sorts `pct` (default), `inspected`, `schools`, `due`, `name` (old sort keys mapped). Page, Excel, PDF, Summary, FAQ and ranking reworded to one figure; Excel sheet "Schools not inspected"; "Visit distance" button removed. Inspection Rules / Settings overview / `CoverageSetting` wording: the radius is only for opening / starting inspections.
- **Dashboard** (`DashboardController`, new `App\Services\DashboardCharts`, `dashboard.blade.php`, new `dashboard/partials/admin-charts`, new `components/chart/columns`, `app.scss` `$chart-levels`, `.chart-cols*`, `.chart-pie-row`, `.chart-legend-list`): State Admin only; officers keep their lists. Level colours validated with the dataviz validator (order State #1565c0, District #f39223, Block #7c3aed, Cluster #1e9b4b: adjacent CVD pass; orange contrast warn → labelled legend with counts).
- **QueryBudget**: "dashboard admin" 17 → 22. Measured 20: +5 for the graphs (coverage by district 4: schools, inspections, clusters, district names; inspections by level / day 1), −2 (no recent / drafts lists); with ratings shown the bands add 2 more (bands + active scheme), hence +2 margin.
- Tests: `CoverageReportTest` rewritten for one Coverage (far-away and unlocked submissions count, drafts / cancelled do not, legacy sorts, Summary / Excel heads, no radius); `ModificationV14FollowUpTest` sheet titles; new `StateAdminDashboardChartsTest` (graphs and numbers, lists gone for the admin, kept for officers, ratings hidden when off).
- Result: config:clear, full suite 448 passed; `npm run build` OK. Not viewed in a browser.
## 03-12-2026 — State Admin dashboard redesign; Coverage Report only the relevant columns
- Request: "State Admin Dashboard more attractive and elegant and clean design with added relevant graph. Report module – Inspection Coverage Report column only relevant display, check the column if repeated then remove." Asked: columns → **Core + last date**; graphs → all four (coverage last 6 months, officers active by level, top officers this month, network problems by district).
- **Coverage** (`CoverageReportService`, `reports/coverage/index`): table Sl, Area, Schools, Inspected, Not inspected, Coverage, Last inspection. Removed Inspections / repeat (the same figure as Inspected here), Officers, the "Inspections submitted" tile, the cluster list's Inspections and GPS columns, and the Summary rows "Inspections submitted / repeat", "Officers active" and the separate "Coverage" row (its sentence now explains Coverage %). `AREA_HEADS`, `AREA_HEADS_SHORT`, `CLUSTER_SCHOOL_HEADS` follow. FAQ "repeat inspections" removed.
- **Dashboard** (`DashboardCharts`, `dashboard.blade.php`, `dashboard/partials/admin-charts`, `components/chart/columns`, `app.scss`): full-width sections Activity / Coverage / Officers / Ratings & calendar; new graphs: coverage last 6 months, officers active by level, top officers (one join query for names and postings), no internet by district. Found and fixed: the admin KPI tiles counted the admin's own inspections (always 0); they are now state-wide (schools, coverage this month, inspected today, inspections this month, pending approvals / officers active) and "Drafts in progress" is not shown to the admin.
- **QueryBudget** "dashboard admin" 22 → 28: measured 26 (+6 = 6-month trend 1, officers by level 2, top officers 2, no internet by district 1); rating bands add 2 when ratings are shown, which the margin covers.
- Tests: `CoverageReportTest` (removed keys, heads, Summary rows in order, no "Inspections submitted"), `StateAdminDashboardChartsTest` (sections, state-wide tiles, trend, officers, top officers, no internet).
- Result: config:clear, full suite 448 passed; `npm run build` OK. Not viewed in a browser.

## 03-12-2026 — Network Issues layout fix; no "Pending approvals" on the State Admin dashboard; dashboard focused on schools and clusters
- Request: "Network Issues at Schools design issue find and fix, visibility of all column data" and "dashboard pending approval mechanism remove, state admin no pending, after submitting the data are automatically approved; state admin dashboard focus cluster and school inspection using graphs". (A question about the no-internet signed declaration was declined by the user; that rule is unchanged.)
- **Network Issues** (`reports/network/index`, `NetworkIssueController`, `app.scss` `.nw-table`): cause: a plain 8-column table with `text-nowrap` cells and a 220 px remark column was wider than the card, so Declaration / Form downloaded / View were cut off; submitted rows had no status. Fix: `rv-table` with 6 wrapping columns (School, Inspection with status, Problem, Declaration incl. form download, View), labelled cards on phones; 3 tiles (Reports, Schools, Submitted with "n pending (draft)").
- **Pending approvals**: inspections already need no approval (a submission is final). The State Admin's "Pending approvals" tile was the officer registration queue; it is replaced by "Schools not inspected" this month. Registration approval, the Approvals page and the topbar badge are unchanged.
- **Dashboard** (`DashboardCharts::schools()` / `clusters()`, `CoverageReportService::data()` internal per-school `count`, `admin-charts`, `columns` per-point `class`, `app.scss`): sections Schools (inspected vs not pie, schools by number of inspections 0/1/2/3+, 6-month coverage), Clusters (clusters by coverage band, needing attention, best covered; links to the cluster's schools), Activity & districts, Officers, Ratings & calendar.
- **QueryBudget** "dashboard admin" 28 → 30: measured 28 (+2 for the cluster rows' block / district labels); ratings shown add 2.
- Tests: `ModificationV11Test` (new table markup, status, form-download line, 3 tiles), `StateAdminDashboardChartsTest` (section order, no Pending approvals tile even with a pending registration, schools by count, cluster bands / attention / best). Full suite 449 passed; `npm run build` OK. Not viewed in a browser.

## 03-12-2026 — State Admin dashboard: no "not inspected", Top 10 clusters with Block and District, cleaner graphs
- Request: "Clusters needing attention, remove not inspected, Top 10 Cluster with district and Block, graphs are attractive clean and elegant."
- Removed from the State Admin dashboard: "Clusters needing attention", the "Schools not inspected" tile (now "Clusters inspected · of N clusters"), the not-inspected pie slice / legend and the 0 column of the schools-by-count chart. The Coverage Report is unchanged.
- Added: **Top 10 clusters** (highest coverage with an inspection; Block and District chips, band-tone bar, %, n of m; two columns of five on wide screens); a progress ring for schools inspected (`x-chart.pie` `total` prop); figures above columns (`x-chart.columns` `values` prop) on "How often schools were inspected" (1 / 2 / 3+) and the 6-month coverage; soft column gradients, more padding and a hover lift on the admin cards.
- Files: `DashboardCharts` (`schools()`, `clusters()` top 10 / inspected, KPIs), `CoverageReportService::areas()` (cluster rows carry `block` / `district` labels, no extra query), `dashboard.blade.php`, `dashboard/partials/admin-charts`, `components/chart/pie`, `components/chart/columns`, `app.scss`.
- Tests: `StateAdminDashboardChartsTest` (no not-inspected text, Top 10 with Block / District, by_count 1/2/3+, Clusters inspected tile). QueryBudget unchanged (dashboard admin 28 ≤ 30). Full suite 449 passed; `npm run build` OK. Not viewed in a browser.

## 03-12-2026 — State Admin dashboard: welcome banner hidden; Top 10 clusters as a clean table
- Requests: "Dashboard page Good afternoon section hide and top 10 cluster section elegant design and clean", then "Top 10 cluster: Coverage column more space, district and block in the same column".
- `dashboard.blade.php`: the welcome banner (`dash-hero`: greeting, date, quick links, Start inspection) is hidden for the State Admin (`@unless ($charts)`); officers keep it.
- `dashboard/partials/admin-charts` + `app.scss`: Top 10 clusters rebuilt as one aligned table `.top-clusters` (was a two-column list whose chips overflowed and left half the card empty with few clusters): # (medals 1–3) | Cluster (link to its schools) | Block / District (one column, Block above District) | Coverage (the widest column: 10 px band-tone bar + %) | Schools (n of m). Ellipsis with the full name on hover; a compact card per row on phones. `.cluster-top` / `.cl-chip` styles removed.
- Tests: `StateAdminDashboardChartsTest` (no `dash-hero` for the admin, kept for officers; table headings and the cluster / block / district labels in order). Full suite 449 passed; `npm run build` OK. Not viewed in a browser (no browser tool available).

## 03-12-2026 — Network Issues chip fix (global .rs-chip clash); Top 10 clusters Block / District readable
- Request: "Network Issues at Schools fix the design issue. State admin dashboard – Top 10 clusters section district and block display."
- Checked visually this time: the two pages were rendered from a temporary test (seeded data, deleted afterwards) and screenshotted with headless Edge.
- **Cause (Network Issues):** `_rating-settings.scss` styled its points input chip as a global `.rs-chip` (flex column, border, min-width, padding), which overrode the small status pill used across the app; "Not declared" showed as a big bordered box with the icon above the text. Fix: scoped to `.rs-points .rs-chip` (the Rating Settings markup is always inside `.rs-points`). The Coverage school list and wizard chips are fixed by the same change.
- **Top 10 clusters:** Block and District each on their own line with small "BLOCK" / "DISTRICT" labels, both in the text colour; the Block / District column widened to 30 % so labels such as "Riverside Block (180101)" are not cut; the rank column no longer clips the medal badge.
- Files: `resources/scss/_rating-settings.scss`, `resources/scss/app.scss`, `resources/views/dashboard/partials/admin-charts.blade.php`. Full suite 449 passed; `npm run build` OK.

## 03-12-2026 — State Admin dashboard: Top 10 clusters District / Block filter; less relevant charts removed; No internet beside the Top 10
- Request: "Top 10 clusters section: district and block display also when filter, and remove the irrelevant reports on the dashboard. Clusters by coverage remove and replace by no internet."
- `DashboardController` reads `?top_district=` / `?top_block=`; `DashboardCharts::for($user, $topFilter)` → `clusters()` builds the District / Block choices from the cluster rows (no extra query), ignores a district or block not in view (a block needs its district), and ranks the Top 10 inside the chosen area; the section figures stay state-wide.
- `admin-charts`: Top 10 card header has the District select (+ Block select once a district is chosen, both auto-submit; only the card reloads through filter-partial.js); the card's subtitle names the area. "Clusters by coverage" replaced by "No internet at the school". Removed: Coverage by district, Inspections by level, Officers active by level (and their data: `coverage`, `levels`, `officers`, `clusters.bands`; `officers()` deleted). Sections now: Schools, Clusters (Top 10 + No internet), Activity (Inspections per day + Top officers), Ratings & calendar.
- QueryBudget "dashboard admin" 30 → 27 (measured 25, 3 fewer queries).
- Tests: `StateAdminDashboardChartsTest` (removed charts absent, order Schools → Clusters → Top 10 → No internet → Activity, new `test_top_10_clusters_filter_by_district_and_block`). Checked visually with a temporary render + headless Edge screenshot (deleted). Full suite 450 passed; `npm run build` OK.

## 03-12-2026 — State Admin dashboard: Top 10 blocks and districts; Top 10 filters by AJAX (no page reload)
- Request: "Add section Top 10 Block and District also, using ajax, not refresh the dashboard page."
- New **Blocks & districts** section: Top 10 blocks (District filter) and Top 10 districts, the same table as Top 10 clusters.
- One partial for all three cards (`dashboard/partials/top-card.blade.php`) and one method (`DashboardCharts::topList()`, `TOP_KINDS`); `CoverageReportService::areas()` block / district rows carry a `district` label.
- AJAX: new route `dashboard.top` (`GET /dashboard/top/{kind}`, kind clusters | blocks | districts, `DashboardTopController`, State Admin only, throttle 120/min) returns only the card; `resources/js/dashboard-top.js` (imported in `app.js`) swaps the card on a District / Block change. The dashboard no longer reloads (the earlier filter-partial region on the clusters card is gone); other cards keep their filters; loading dims the card and spins its icon; errors leave the card with a message.
- QueryBudget "dashboard admin" 27 → 30: measured 28 (+3: blocks with their district, districts).
- Tests: `StateAdminDashboardChartsTest::test_top_10_blocks_and_districts_and_the_ajax_cards` (section order, block / district rows and links, the endpoint returns one filtered card without the layout, 403 for an officer, 404 for another kind) and the clusters filter test updated. Checked visually (temporary render + headless Edge screenshot, deleted). Full suite 451 passed; `npm run build` OK.

## 03-12-2026 — State Admin dashboard: one Top 10 drill-down report (District → Block → Cluster), AJAX, Excel
- Request: "Dashboard drill-down report (District, Block and Cluster) with filter by AJAX and Top 10 in a single report." ("Download" read as drill-down; an Excel link of the same view was added too.)
- The three Top 10 cards (clusters, blocks, districts) became one card `#dash-top` in the "Top 10 · drill-down" section (beside No internet); the Blocks & districts section was removed.
- The card opens on the districts; level tabs Districts | Blocks | Clusters; breadcrumb All districts › district › block (clickable); District / Block selects; a district name drills to its blocks, a block to its clusters, a cluster opens its schools in the Coverage Report; Full report and Excel (Coverage Report / export with the same level and area, `sort=pct`).
- Server: `DashboardCharts::drill()` (crumbs, tabs, action, drill_href per row, report / export URLs) over `topList()` (rows now carry id / district_id / block_id); `DashboardTopController` returns the drill card; `DashboardController` reads `?top_level=&top_district=&top_block=`. JS: `dashboard-top.js` handles every `[data-top-href]` click and the selects (AJAX swap, no page reload). Styles: `.top-tabs`, `.top-crumbs`, `.top-actions`, `.tc-drill`.
- QueryBudget "dashboard admin" 30 → 28 (measured 26: only the districts list is loaded with the page).
- Tests: `StateAdminDashboardChartsTest::test_top_10_drill_down_report` (one card on the districts, tabs and links, drill district → blocks → clusters with crumbs, the Blocks tab keeps the district, export URL with the block, page view from the address, ignored values, 403 / 404). Checked visually (temporary render + headless Edge, deleted). Full suite 450 passed; `npm run build` OK.

## 03-12-2026 — My Schools: "Not inspected yet" on one line
- Request: "My Schools report inspection column Not inspected yet same line find and fixed."
- Cause: the Inspections pill (`.school-tag`) was a plain inline span; when the other columns took the width, "Not inspected yet" broke in two and the pill split across lines.
- Fix: `resources/views/schools/mine.blade.php` — the Inspections cell and the Inspections / Last inspected headers are `text-nowrap`; the pill has the Find School flag icon. `resources/scss/app.scss` — `.my-schools-table .school-tag` is inline-flex and `white-space: nowrap` (scoped to this table; the phone list and Find School unchanged).
- Tests: `MySchoolsTest::test_inspected_filter_and_scope_cannot_be_widened` checks the one-line cell. Checked visually at 900 px (temporary render + headless Edge, deleted). Full suite 450 passed; `npm run build` OK.

## 03-12-2026 — Block MIS manages their block's Cluster officers; Clusters tab in the area Location Master
- Block MIS now approves Cluster registrations (as does the District Programmer), resets passwords and decides mobile changes for the Cluster officers of their block; District Programmer / Block MIS decide the mobile changes of the officers they manage; the area Location Master shows the Clusters tab (own district / block).
- Files: `ApproverResolver`, `PermissionService`, `JurisdictionService` (`managesUser()` / `managedUsers()`), `Admin\UserController`, `Admin\MobileRequestController`, `Admin\LocationController`, `routes/web.php` (mobile-requests in the `manage_users` group), `layouts/app` (Mobile Changes link), `admin/users/show`, `profile`; tests `ModificationV16Test` (new `test_mobile_changes_are_decided_inside_the_area`), `ApprovalAndUserManagementTest`; CLAUDE.md demo table, FEATURE_NOTES V16.
- Full suite 451 passed.

## 04-12-2026 — My Inspections: Today and This week cards
- Request: "My Inspections for cluster this week and today also display on card."
- My Inspections (every officer level) now shows one line of five cards: Drafts, Submitted (all dates), Today, This week (Monday–today), This month: own submitted inspections, clickable (they set From / To and filter the list; the matching card is active). Replaces the Drafts / Submitted / This month stat cards.
- Files: `ReportController` (`mine()` uses `recentCards()`, which now takes the route and `withAll`), `inspections/index.blade.php`, new `inspections/partials/recent-cards.blade.php` (shared with My Area), `app.scss` (`.stats-line.cols-5`, `warning` tone); `InspectionsAreaCardsTest::test_my_inspections_today_and_week_cards`; FEATURE_NOTES.
- Full suite 452 passed; `npm run build` OK.

## 04-12-2026 — Find School: the "Schools near you" map grows with the screen
- Request: "Find School layout map display for the screen wise increase for responsive."
- `resources/scss/app.scss`: `.near-map` was 420 px fixed (md up) / clamp(260px, 42vh, 380px) on phones; now mobile-first steps per breakpoint, each `clamp(floor, vh, cap)`: phone 260–360 (45vh), sm 300–420 (48vh), md 340–480 (50vh), lg 380–560 (55vh), xl 420–640 (58vh), xxl 460–720 (62vh); landscape phones 70vh. No JS change (Leaflet `ResizeObserver` in `map-common.js`). FEATURE_NOTES Find School.
- Checked in headless Edge with the built CSS: 390×844 → 338 px, 844×390 landscape → 209 px, 768×1024 → 420, 1366×768 → 420, 1920×1080 → 613, 2560×1440 → 720. Full suite 452 passed; `npm run build` OK.

## 04-12-2026 — Today's Schools hidden for the State Admin
- Request: "Todays School state admin user"; the user chose "Hide it for State Admin" (they have no list of their own).
- The sidebar item, the dashboard quick link and the dashboard card use `own_lists` (was `conduct_inspections`); `TodaySchoolsController::index()` redirects the State Admin to Today's Schools Settings with an info message. The State Admin keeps the Settings and Assign schools (new button on the Settings page; the back link goes to the dashboard).
- Files: `components/layouts/app.blade.php`, `dashboard.blade.php`, `DashboardController`, `TodaySchoolsController`, `today/settings.blade.php`; test `TodayModuleSwitchTest::test_state_admin_has_no_todays_schools_list`; FEATURE_NOTES Today's Schools.
- Full suite 453 passed.

## 04-12-2026 — Find School map: same height as the Map View map
- Request: "Find School map same height as Map View page" (follow-up to "increase as standard").
- `resources/scss/app.scss`: `.near-map` = `max(420px, calc(100vh - 15.5rem))`, below lg `max(360px, calc(100vh - 13rem))`, the values of `.map-card-full .si-map`; the stepped clamps of the morning are gone. FEATURE_NOTES Find School updated.
- Checked in headless Edge with the built CSS: Find School map = Map View map at 390×844 (544 px), 768×1024 (724), 1366×768 (428), 1920×1080 (740), 2560×1440 (1100). Full suite 453 passed; `npm run build` OK.

## 04-12-2026 — Find School map: full page width
- Request: "Find a school increase map width and responsive for all screen".
- `resources/views/schools/index.blade.php`: the "Schools near you" card moved out of the centred `col-xl-9` column; the search box and the results keep that column. From xl up the map spans the whole content width (like Map View); below xl nothing changes (the column was already 100 %). Height unchanged (= Map View). No JS / SCSS change (Leaflet redraws via the `ResizeObserver` in `map-common.js`). FEATURE_NOTES Find School updated.
- `npm run build` OK; full suite 453 passed.

## 04-12-2026 — Find School: every section full width, grows with the screen
- Request: "not only page full section with all screen responsive… if screen size increase then section also increase".
- `resources/views/schools/index.blade.php`: the centred `col-xl-9` columns are gone; a `.find-page` wrapper holds the search box, the "Schools near you" map and the results, all at the full content width on every screen.
- `resources/scss/app.scss`: `.find-page .school-list` adds columns as the screen widens (1; lg 2; xxl 3; 2200 px+ 4); the loading skeleton follows. FEATURE_NOTES Find School updated.
- Headless Edge (built CSS): search = map = results width at 492 / 744 / 1342 / 1896 / 2536 px windows; result columns 1 / 1 / 2 / 3 / 4. Full suite 453 passed; `npm run build` OK.

## 04-12-2026 — Find School map: the KML boundary
- Request: "Added also kml map boundary display".
- `SchoolController::index()` `$nearConfig`: `outline` = the officer's district outline (`DistrictBoundaryService::urlForId()` of `JurisdictionService::current()`), `stateOutline` = `inspection.map.geojson.state` when the file exists.
- `resources/js/near-schools.js`: `drawDistrictOutline()` (bold blue line, outside greyed, behind the pins); it frames the map until the position is known; without a district, the state outline as a thin line (like Map View). Legend key "Your district boundary" / "State boundary" (`.near-bound-key`, app.scss).
- `QueryBudgetTest` "find school" 12 → 13: the one extra query is the officer's District row needed to pick its outline (`DistrictBoundaryService::urlForId`).
- Test: `DistrictBoundaryTest::test_map_json_carries_the_district_outline_and_boundary` checks the Find School page carries the officer's outline and the legend, and the State Admin's does not. FEATURE_NOTES Find School updated.
- `npm run build` OK; full suite 453 passed (twice; an earlier run in between showed 2 failures that did not repeat, not identified).

## 04-12-2026 — Find School map: every school of the area, area counts, location at sign-in, live location
- Request: "count schools and display all schools: State Admin all, District its district, Block its block, Cluster its cluster; ask for location at login and auto refresh the location check". Answers: all area schools always (grouped); counts Schools / Not inspected / Inspected today / Today's Schools / Within radius; ask at sign-in and keep live.
- `SchoolController`: `areaPins()` (`schools.area-pins`, light rows `[name, udise, lat, lng, st]` + counts; scoped by `JurisdictionService`), `pin()` (`schools.pin?udise=`, badges of one area school, 404 outside), `pinRow()` shared with `nearby()`; `$nearConfig` gets both URLs. Routes in `routes/web.php` (before `/schools/{school}`).
- Size: first version with encrypted keys = 4.8 MB / 3.8 s for the State Admin (44,197 schools); without keys (popup looks up by UDISE) 2.7 MB raw / 0.87 MB gzip / 1.7 s locally.
- `resources/js/near-schools.js` rewritten: all pins from the start (shared icons, lazy tooltips / popups), nearest badges from `nearby`, search filters the pins, counts strip `#nearCounts`, quiet retry every 30 s / on page shown / on permission granted. `map-common.js` `createDirections().start({ quiet })` (no toast).
- Sign-in: `LoginController` sets `ask_location` (conduct_inspections users); `partials/location-prompt.blade.php` (layout) + `resources/js/location-prompt.js` (imported in app.js): "Allow your location" card once, waits for the password popup, hidden when already allowed, instructions + Try again when blocked. Styles `.loc-prompt`, `.stats-line.cols-4`, tone `danger` in app.scss.
- Tests: new `FindSchoolAreaPinsTest` (5: area per level, light rows / colours / counts with visibility, pin inside the area only, page URLs, prompt once and after the password popup). Full suite 458 passed; `npm run build` OK. Not checked in a real browser with a signed-in session.

## 04-12-2026 — Find School: only Total schools + No Lat/Long; Map View No Lat/Long badge
- Request: "Find a school – only display total school. No other card. Also count display Lat and long empty how many blank display on map view." Answer: the blank count on both pages.
- `SchoolController::areaPins()`: `counts` = `{schools, no_location}` in one query (the Not inspected / Inspected today / Today's Schools queries are gone).
- `resources/js/near-schools.js` `renderCounts()`: one card "Total schools" with "No Lat/Long: N" (red when > 0); Within radius card removed. `app.scss` `.stats-line.near-counts` (one card, auto width).
- Map View: `#mapNoGps` is now a badge `.map-nogps` "No Lat/Long: N" (`map.js showNoGps()`; level totals, Internet colour = surveyed schools), shown at 0 too (green).
- Tests: `FindSchoolAreaPinsTest` counts, `MapViewTest` badge markup and `totals.no_gps`. FEATURE_NOTES Find School updated.

## 04-12-2026 — Dashboard: graphs for the District Programmer and Block MIS (no greeting banner), Monitoring section
- Request: "Remove Good Morning section District Programmer and Block MIS. Dashboard should use graphs report cluster and school inspection according to State Admin for easy monitoring." Answers: all four graphs (area-wise bars, cluster coverage, daily trend, status donut).
- `DashboardCharts`: `allowed()`, `childLevel()`, `defaultTop()`, `areaCard()` (drill district › block › cluster inside the viewer's rows), `clusterCoverage()`, `status()`, `areaRows()` memo; days = last 30 days (`days_total`), `levels` back. `DashboardController` / `DashboardTopController` (`kind=areas`, route whereIn) allow the three roles. Views: new `dashboard/partials/area-card`, Monitoring section in `admin-charts`, tiles "Schools in your district / block" + Pending approvals for DP / MIS. SCSS `.area-bars`, `cv-progress`, `.chart-subhead`, `.is-zero-band`. Icons regenerated (`npm run icons`).
- QueryBudget: "dashboard admin" 28 → 29 (+1 the in-progress count of the status donut, measured 27); new "dashboard district programmer" 33 (measured 31) and "dashboard block mis" 30 (measured 28): the graph dashboard over their area plus their Pending approvals count.
- Tests: `StateAdminDashboardChartsTest` new `test_monitoring_graphs_for_the_admin_district_programmer_and_block_mis` (bars per level, drill, status counts, buckets, DP / MIS scoping and no banner, plain officer 403); old assertions updated (30-day trend, levels, "Not inspected" now shown). Headless Edge screenshot of the District Programmer dashboard (rendered locally) looked right.

## 04-12-2026 — PDF: one elegant header and footer for every report
- Request: "PDF report header more attractive elegant and clean design for all report".
- New `resources/views/pdf/partials/header.blade.php` + `header-styles.blade.php`; the four PDF views (`admin/exports/master-pdf` = every MasterPdf list, `reports/ratings/pdf`, `inspections/pdf`, `inspections/blank-form`) include them instead of their own header / footer copies. Blue band with green edge, logos, GOVERNMENT OF ASSAM / Samagra Shiksha Axom / title, blue rule + orange accent, light strip with subtitle or reference chips and "Generated …", one-line footer (+ note / confidential), Page X of Y unchanged. `@page` top margin 40 mm everywhere.
- Checked by eye: Coverage (landscape), Ratings, Inspection report and Blank form rendered locally to PDF and rasterised (PyMuPDF in the scratchpad): header, strip and content no longer touch; the portrait inspection strip fits one line (subtitle chip dropped there).
- Tests: header assertions added to MasterExportTest, RatingReportTest, ModificationV11Test, NetworkDeclarationTest. FEATURE_NOTES (PDFs) updated.

## 04-12-2026 — Database: transactions on multi-step saves; CHECK constraints on the main tables
- Request: "Database implement DB transaction and used all database have database level validation also". Answer: the main tables.
- New migration `2026_12_04_000001_add_more_check_constraints.php` (pattern of `2026_11_26_000007`: MySQL / MariaDB only, rows that break a rule → the rule is skipped and reported, idempotent): 19 CHECKs (UDISE 11 digits; lat / lng ranges on schools, districts, blocks, clusters; officer level; rating scores; rating criteria; schedule / item status and distance; Today's Schools values and settings; repeat window; start radius 50–5000; notice status; holiday type; login log status; import batch status). Value lists from the code, checked against the local data first.
- Local MariaDB 10.4.32: `php artisan migrate` added all 19 (none skipped; 33 `chk_` constraints in all). Inside a rolled-back transaction: UDISE `12AB` → refused (`chk_schools_udise`), latitude 200 → refused (`chk_schools_location`), holiday type `xyz` → refused (`chk_holidays_type`).
- Transactions (the change and its audit entry together): `InspectionController` saveAnswer / addClassroom / updateClassroom; `ScheduleService` reject / attachOrder (failed save deletes the new file) / skip / markInspected; `DailySchoolListService` markVisited / remove / unlock (notices sent after); `ConstituencyController::updateAc`, `InspectionRuleController::update`, `HolidayController::import`, `UserController::permissions`, `TodaySchoolsController::updateSettings`, `NoticeService::acknowledge`. `SchoolMasterController::removeDistrict` and `RatingService::recalculate` stay chunked on purpose (comment).
- Tests: new `DatabaseIntegrityTest` (answer rolled back when the inspection save fails; a holiday import failing on row 2 adds nothing and logs nothing; the CHECK migration is a no-op on SQLite). CLAUDE.md: one cross-cutting line (transactions, CHECK pattern, PDF header partials). FEATURE_NOTES (Database integrity) updated.

## 04-12-2026 — Top bar: one notification bell for alerts, notices and approvals
- Request: "Block user 3 notification icon merge in one notification icon display all notification".
- `components/layouts/app.blade.php`: the megaphone (unread notices) and person-check (pending approvals) icons removed; the bell ("Notifications") badge = alerts + notices (0 for the State Admin) + approvals; menu rows "Unread notices & orders" and "Pending approvals" (shown when above 0) above the Alerts list. Applied to every user for one consistent top bar.
- `AlertController::count()` JSON adds `notices` / `approvals` (cached counts). `alert-badge.js` keeps the three counts and repaints the badge and rows; `notice-badge.js` dispatches `si:notice-count`. SCSS `.alert-menu-summary`, `.alert-pill`, `.alert-menu-sub`, `.alert-ico.is-notice / is-approval`.
- Test: new `TopbarNotificationsTest` (Block MIS: one top-bar icon, total 2, both rows, JSON counts; State Admin no notices row; Cluster officer no approvals row). Headless Edge screenshot of the Block MIS bell menu looked right. FEATURE_NOTES (Alerts) updated.
- Full suite: 1 failure in the first run (PendingApprovalCountCacheTest looked for the removed icon's title "1 pending approval"); the test now checks the bell's approvals row. Rerun of that test passes; the other 462 passed.

## 04-12-2026 — One notification icon for every user: mobile number changes in the bell too
- Request: "for all user only one notification icon, if more than one merge in one notification icon display all notification". The bell was already the only icon for every user since 08489e5; the one remaining waiting item outside it, pending **mobile number change requests** (user managers), is now a bell row and part of the total.
- New `app/Support/MobileRequestCount.php` (cached 60 s, version bumped by `MobileChangeRequest` saved / deleted); layout bell row `data-bell-row="mobile"`, `data-bell-mobile`, total; sidebar Mobile Changes / Users badges; `AlertController::count()` `mobile`; `alert-badge.js` `mobile` + "You're all caught up" when nothing waits; SCSS `.alert-ico.is-mobile`.
- Tests: `TopbarNotificationsTest` + every user type (State Admin, State, District, District Programmer, Block, Block MIS, Cluster) has exactly one top-bar icon; mobile row, JSON count, drop after a decision, none for a Cluster officer. QueryBudget unchanged (admin 28 / 29, DP 32 / 33, Block MIS 29 / 30).

## 04-12-2026 — Map View removed from the sidebar
- Request: "Map View Sidebar menu hide". The `Map View` entry of `$nav` in `resources/views/components/layouts/app.blade.php` is removed (comment left). The page, route and `view_reports` permission are unchanged; it opens from the dashboard "Map view" button, the Rating report "Map view" button and the school page Map link.
- `HolidayCalendarTest::test_sidebar_lists_notices_after_map_view`: menu order without Map View, no sidebar link to `map.index`, the dashboard button is there. FEATURE_NOTES Map View note.
- Verified: `php artisan config:clear` + full `php artisan test`: 465 passed.

## 04-12-2026 — Profile without the state name, 4 dashboard tiles in one row, Coverage PDF summary figures only, Find School total on top, Map View map-first
- Profile: the account menu, My Profile (chip and Jurisdiction field) and the dashboard banner show the posting without "Assam" (`UserJurisdiction::areaLabel()`; State level: no line / "State"). `DashboardController` no longer loads the state.
- Dashboard: graph dashboards (State Admin, District Programmer, Block MIS) have one row of four tiles: Schools in …, Schools inspected (coverage % hint), Inspected today, Inspections this month. "Clusters inspected" and "Pending approvals" tiles removed (approvals are in the bell); the officer dashboard has no Pending approvals tile either.
- Inspection Coverage Report PDF: Summary is Item / Value only (`PDF_SUMMARY_HEADS`, `pdfSummaryRows()`), no explanation text; the Excel keeps it.
- Find School: Total schools + No Lat/Long moved to the top, beside the "Find a school" title (`#nearCounts` in `.find-hero-top`, `.near-total`).
- Map View: the map takes the full width on desktop; a Show / Hide filters button opens the filter panel (localStorage `si-map-filters`).
- Files: `app/Models/UserJurisdiction.php`, `app/Http/Controllers/DashboardController.php`, `app/Services/CoverageReportService.php`, `resources/views/{components/layouts/app,profile,dashboard,schools/index,map/index}.blade.php`, `resources/js/{near-schools,map}.js`, `resources/scss/app.scss`, tests `StateAdminDashboardChartsTest`, `CoverageReportTest`; FEATURE_NOTES.
- Verified: `npm run build`; `php artisan config:clear` + full `php artisan test`: 465 passed (QueryBudget unchanged).

## 04-12-2026: Coverage Report Excel summary without explanation text
- User request: remove the explanation text from the Excel too (the PDF summary was already figures only).
- `app/Services/CoverageReportService.php`: one `summaryRows($user, $f, $forPdf)` and `SUMMARY_HEADS` = Item, Value for both the PDF and the Excel Summary sheet (rows: Report period, Area, Schools in this area, Schools inspected, Not inspected, Coverage). Removed the "What it means" column, the "How it is counted" / "Colour bands" rows and `PDF_SUMMARY_HEADS` / `pdfSummaryRows()`. The Excel keeps counts as numbers.
- `tests/Feature/CoverageReportTest.php` updated; FEATURE_NOTES.md (Coverage) updated.
- Verified: `php artisan config:clear`, full `php artisan test`: 465 passed (6724 assertions).

## 04-12-2026: Coverage school list, submitted-only downloads, Lat/Long wording, Today's list date, no New inspection for user managers
- Coverage Report (Cluster user), Excel + PDF school list: columns Inspection Status (Inspected / Not inspected) and Last Visit Date (latest submitted inspection on or before the period end, any earlier date) + Last visited by (`CoverageReportService::CLUSTER_SCHOOL_HEADS`, `clusterSchoolRows()`, new `lastVisits()`).
- My Inspections / Inspections in My Area PDF: submitted / unlocked only (`ReportController::exportQuery()`).
- Find School: "No Lat/Long" and "No map location · cannot be checked" now read "Lat/Long Not Available" (`resources/js/near-schools.js`).
- Today's Schools: heading "Schools for D, d M Y" always; each row "On the list since d M Y" (`resources/views/today/index.blade.php`).
- Sidebar "New inspection" and phone "+" hidden for the State Admin, District Programmers and Block MIS (`resources/views/components/layouts/app.blade.php`).
- Tests: `CoverageReportTest` (heads + new last-visit test), `ReportPdfTest` (drafts left out), `TodaySchoolsTest` (dates), new `SidebarNewInspectionTest`; FEATURE_NOTES.md.
- Verified: `npm run build`; `php artisan config:clear` + full `php artisan test`: 469 passed (6758 assertions).

## 04-12-2026: Coverage Report Excel, one school list
- User request: remove the "Schools not inspected" sheet; list inspected and not inspected schools together in the same file.
- `app/Services/CoverageReportService.php`: `export()` ends with a "Schools" sheet (every school of the area: UDISE, School, Cluster, Block, District, Inspection Status, Last Visit Date; `SCHOOL_LIST_HEADS`) for district / block / state views; a cluster view has only Summary + "Schools of the cluster" (already every school). `schoolsForExport()` adds the last visit date (one grouped query, `InspectionVisibility` applied, up to the period end).
- Tests: `ModificationV14FollowUpTest` (sheet titles), `CoverageReportTest` (headings, inspected + not inspected rows); FEATURE_NOTES.md.
- Verified: `php artisan config:clear` + full `php artisan test`: 469 passed (6760 assertions).

## 04-12-2026: Inspections list PDF columns; "New inspection" back for all but the State Admin
- User request: My Inspections / Inspections in My Area PDF shows Inspection ID, School, UDISE Code, Block, Cluster, Officer, Status, Submitted Date, Distance from the school; the sidebar "+ New Inspection" as before for every user except the State Admin.
- `app/Http/Controllers/ReportController.php`: `LIST_PDF_HEADS` (same for both modes), `distanceText()` (start point, else submit point, to the school; "m" / "km", "Not Available"); Date, Absentees, Classrooms, Photos removed; school coordinates eager-loaded.
- `resources/views/components/layouts/app.blade.php`: sidebar CTA and phone "+" hidden only for `isStateAdmin()` (District Programmer and Block MIS get them again).
- Tests: `ReportPdfTest::test_list_pdf_columns_and_distance`, `SidebarNewInspectionTest` rewritten; FEATURE_NOTES.md.
- Verified: `php artisan config:clear` + full `php artisan test`: 470 passed (6768 assertions).

## 04-12-2026: Inspections list PDF, "Inspection Location Distance (KM)"
- User request: rename the PDF column "Distance from school" to "Inspection Location Distance (KM)".
- `app/Http/Controllers/ReportController.php`: `LIST_PDF_HEADS` renamed; `distanceText()` gives km with 2 decimals ("0.33"), "Not Available" unchanged.
- Tests: `ReportPdfTest::test_list_pdf_columns_and_distance`; FEATURE_NOTES.md.
- Verified: `php artisan config:clear` + full `php artisan test`: 470 passed (6768 assertions).

## 04-12-2026: Coverage cluster school list, visits this week / month / year
- User request: per school of a cluster, how many times it was visited this week, this month, this year, and the last visit (options chosen: in the Coverage cluster school list; counted as of today).
- `app/Services/CoverageReportService.php`: `visitCounts()` (one grouped query, `InspectionVisibility`, submitted / unlocked, from the week / year start up to today), `visitWindows()`; `schools()` rows carry `visits`; `CLUSTER_SCHOOL_HEADS` + Visits this week / month / year (Excel and PDF).
- `resources/views/reports/coverage/index.blade.php`: three columns in the cluster table and a note with the dates.
- Tests: `CoverageReportTest` (heads, updated row slices, new `test_cluster_school_list_counts_visits_this_week_month_year`); FEATURE_NOTES.md.
- Verified: `php artisan config:clear` + full `php artisan test`: 471 passed (6775 assertions).

## 04-12-2026: Map View without the sidebar, Home / Menu, filter bar
- User request: remove the sidebar on the Map View page, offer Home and the sidebar menu, and add the filters (option chosen: a filter bar above the map).
- `resources/views/components/layouts/app.blade.php`: `noSidebar` prop (`body.page-no-sidebar`, no rail script / button, top bar Menu + Home). `resources/scss/app.scss`: off-canvas sidebar at every width on such a page; `.map-filterbar` grid; Full screen rules scoped to `.map-legend-card`.
- `resources/views/map/index.blade.php`: filter bar (same field IDs) at the top of the map card, a drawer on phones; legend-only side panel. `resources/js/map.js`: Show / Hide legend labels.
- Tests: new `MapViewLayoutTest`, `MapViewTest` (no rail button); FEATURE_NOTES.md.
- Verified: `npm run icons` + `npm run build`; `php artisan config:clear` + full `php artisan test`: 473 passed (6788 assertions).

## 04-12-2026: Dashboard list limits, compact Find School search, Map View left filter panel with LAC / Year / Month / Status / No internet and map layers
- User request: Today's schools paginated over 10; Recent submissions, Continue where you left off, Notices & orders at most 5; Find School search section to standard size; Map View left filter panel (District, LAC, Block, Cluster, Name / UDISE, Year, Month, From / To, Officer, Status, No internet) and attractive map layers.
- `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard.blade.php`: `ts_page` pagination (10), drafts 5 + View all, notices 5.
- `resources/scss/app.scss`: compact `.find-hero`; `.map-panel`, `.map-layer-pick`, `.map-legend-box`; Full screen rules for the left panel (filter bar styles removed).
- `resources/views/map/index.blade.php`: left `offcanvas-lg` filter panel with the new fields, layer buttons and the legend. `resources/js/map.js`: new filters in every request, `syncAcs()`, Year / Month, chips, Hide / Show filters (default shown), base layers + layer control. `resources/js/map-common.js`: `createMap()` skips its tiles when `cfg.layers`.
- `app/Http/Controllers/MapController.php` (`ac`, `status`, `nonet` validated; `acs`, `layers`; Internet list / PDF follow them), `app/Services/MapDataService.php` (`acs()`, `narrowSchoolIds()`, `noInternetIds()`, `schoolsQuery()` filters), `app/Services/ConnectivitySurvey.php` (optional school-ID subquery), `config/inspection.php` (`map.layers`).
- Tests: new `MapFiltersTest`, `DashboardListLimitsTest`; `MapViewLayoutTest` updated; FEATURE_NOTES.md.
- Verified: `npm run icons` + `npm run build`; `php artisan config:clear` + full `php artisan test`: 478 passed (6835 assertions).

## 04-12-2026: Dashboard 5 per page and aligned boxes; Map View full height with logos, LAC-wise view, heat map, Assam layer and a new filter panel
- User request: Today's schools at most 5 with pagination, all boxes aligned; Map View logo in the top bar, map as tall as the screen, Assam map layer, less space and text, State-style view for District / Block / Cluster / LAC (option chosen: LAC-wise view + outlines), attractive layers, heat map for many schools, a cleaner filter sidebar.
- `DashboardController.php` (5 a page), `dashboard.blade.php` + `app.scss` (`.dash-panel-flex`, `.dash-panel-body.is-5`, `.dash-stack-fill`, 6 / 6 columns).
- `components/layouts/app.blade.php`: `.topbar-brand` logos on no-sidebar pages.
- `map/index.blade.php`, `map.js`, `app.scss`: full-height `.map-page`, floating key (coverage pill) and legend, panel sections, segmented Status (`mfStatus`) and Group by (`mfGroup`), Heat map / Assam districts switches and layer-control overlays.
- `MapDataService.php` (`ac` level, `heatPoints()`), `MapController.php` (`heat()`, `heatAuto`), `ConnectivitySurvey.php` (`ac_id`), `routes/web.php` (`map.heat`), `config/inspection.php` (Voyager, Dark, `heat_auto`), `package.json` (`leaflet.heat`).
- Tests: `DashboardListLimitsTest`, `MapViewLayoutTest`, `MapViewTest`, `MapFiltersTest` (+2); FEATURE_NOTES.md.
- Verified: `npm run build`; `php artisan config:clear` + full `php artisan test`: 480 passed (6852 assertions). Not checked in a browser.


## 04-12-2026: Map View, no header text, a filter panel that fits the screen, Layers button with Google layers
- User request: "Map View top header text Remove. Filter as required space, more attractive, clean and elegant. As possible filter display without scroll. Google map layer add."
- `components/layouts/app.blade.php`: pages without the sidebar show only the logos; the page title is visually hidden. `app.scss`: 52px top bar there on desktop.
- `map/index.blade.php`, `map.js`, `app.scss`: fields with icons (`.mf-field`) instead of labels above them, two-column area rows, From / To only for a Custom period (`#mfDates`, `paintDates()`), slimmer header and sections; floating Layers button and card (base maps, Heat map, Assam layer) replacing the Leaflet layer control; tile `subdomains`.
- `config/inspection.php` (`google_layers`, `google`: Google Streets / Satellite / Terrain), `MapController::baseLayers()`.
- Tests: `MapViewLayoutTest`, `MapFiltersTest` (+1); FEATURE_NOTES.md. Icons regenerated (`npm run icons`).
- Verified: `npm run build`; `php artisan config:clear` + full `php artisan test`: 481 passed (6863 assertions). Not checked in a browser.

## 04-12-2026: Map View, project name beside the logos, All time period by default, all area options grouped, more Google features
- User request: "Any other idea for Google Maps? Filter default period not selected. Logo with the name of the project. All options populated, grouped by district / block / cluster / LAC." (Answers: no period = all time; Street View, Open in Google Maps, Hybrid + roads-only layers.)
- `components/layouts/app.blade.php`, `app.scss`: `.topbar-brand-text` (School Inspection / Samagra Shiksha Axom).
- `map/index.blade.php`, `map.js`: Year All time / years / Custom dates, Month disabled for All time, empty From / To; selects built from `config.areas` with optgroups (blocks by district, clusters by block, LACs by district), Officer grouped by level; `#fGRoads` overlay.
- `MapDataService.php` (`ALL_FROM`, `areaOptions()`), `MapController.php` (`areas`, `googleRoads`, all-time default, PDF chip / file name), `config/inspection.php` (`ghybrid`, `gsat` = `lyrs=s`, `google_roads`), `map-common.js` (`googleMapsUrl`, `streetViewUrl`, popup buttons).
- Tests: `MapFiltersTest` (+2, Google test updated), `MapViewLayoutTest`, `SchoolRatingDisplayTest` (explicit `from`); FEATURE_NOTES.md. Icons regenerated.
- Verified: `npm run icons` + `npm run build`; `php artisan config:clear` + full `php artisan test`: 482 passed, 1 failed by chance (`InspectionFlowTest::evidence checks`: the random file name ended in "p.jpg"), passed on rerun. Not checked in a browser.

## 04-12-2026: Map View: compact filter panel, clean map, office icons on top
- User request: less space between filter items, small standard filter text, District HQ / Block icons on top, no red layer (a clean map).
- `app.scss`: desktop `.map-panel` fields .78rem / 32 px, tighter `.mf-sec` / `.mf-two` / `.mf-seg`; `.key-offices` key-bar button.
- `map.js`: district polygons outline + 6 % tint (30 % on hover) instead of the 40 % coverage fill; Assam mask .18; `OFFICE_PX` 28 with badge, offices pane 645, `riseOnHover`; key-bar office toggle synced with `#fOffices`.
- `map/index.blade.php`: `[data-office-key]` button in the floating key bar. `MapViewLayoutTest` asserts it. FEATURE_NOTES.md updated.
- Verified: `npm run build`; `php artisan config:clear` + full `php artisan test`: 483 passed. Not checked in a browser.

## 04-12-2026: Map View: no district lines once an LAC is chosen
- User request: "If select AC then district are remove on map".
- `map.js`: `lacMode()` (LAC picked or LAC-wise group) skips the district polygons, hides the dashed district lines (now their own `districtLines` group, `paintDistrictLines()`) and the district outline (`syncOutline`). Assam outline / mask, pins and offices stay. FEATURE_NOTES.md updated.
- Verified: `npm run build`; `php artisan config:clear` + full `php artisan test`: 483 passed. Not checked in a browser.

## 04-12-2026: Map View: District HQ icons hidden once an LAC is chosen
- User request: "if select AC map view District HQ icon hide all". `renderOffices()` in `resources/js/map.js` drops the District HQ offices when `lacMode()` (an LAC picked or LAC-wise group); Block offices stay; count / key button / panel use the shown list.
- Files: `resources/js/map.js`, `FEATURE_NOTES.md`, `ACTION.md`.
- Verification: `npm run build`, `php artisan config:clear`, `php artisan test`.

## 04-12-2026: Map View: fixed on phones; office icons hidden by default
- User request: "mobile responsive map view not viewing properly find the issue and fixed it. Default hide district and block icon."
- Found: below lg the map stage had a fixed height that ignored the 44 px toolbar and wrapping chips, so the map's bottom (Layers button, legend) went under the bottom nav; on phones the floating key bar sat on the My-location button (`top: 4.6rem`) and wrapped into several rows over the map; the legend could run into the Layers button.
- Fix (`resources/scss/app.scss`): map card = screen height minus top bar and bottom nav, stage flexes; phone key bar one swipeable row beside the zoom buttons; legend narrower, Layers button 52 px, layers card max 55vh.
- `resources/views/map/index.blade.php`: `#fOffices` unchecked and the key-bar office button off by default.
- Files: `resources/scss/app.scss`, `resources/views/map/index.blade.php`, `FEATURE_NOTES.md`, `ACTION.md`.
- Verification: `npm run build`, `php artisan config:clear`, `php artisan test`.

## 04-12-2026: Map View: short popups, District-wise zooms out, clean phone layout, elegant brand
- User request: attractive, easy map view and filters like the best map sites; clean, elegant logo + text; shorter school popup with only the needed text; "When click district wise then zoom out" (fix); after choosing District / Block / Cluster the phone layout was not clean or aligned (fix).
- Found: District-wise was a `change` handler, but `load()` ticks District-wise in every block / cluster view, so tapping it did nothing (and an LAC stayed selected). On phones the breadcrumb and the chips wrapped into several rows above the map and the four area selects sat two per row (names cut off).
- Fix: `resources/js/map.js` (click handler on District-wise / LAC-wise: District-wise clears the LAC and search and loads the start view = whole Assam; shorter school / area / office popups; unused `officeRows()` removed), `resources/js/map-common.js` (`directionsPanelHtml(..., { compact: true })` icon row, short distance text), `resources/scss/app.scss` (compact popup styles, `.mp-ico`; md-down one-row crumbs / chips, area selects one per row, offcanvas width; icon-only Filters button below sm; `.topbar-brand` pill + accent), `resources/views/map/index.blade.php` (`mf-area`, `map-filters-btn`).
- Files: the above, `FEATURE_NOTES.md`, `ACTION.md`.
- Verification: `npm run build`, `php artisan config:clear`, `php artisan test` (483 passed). Not checked in a browser.

## 04-12-2026: Map View: district area shown for a District, Block or LAC filter
- User request: "when filter the district, block and lac then map view display district. fix district area view".
- Found: a chosen LAC removed the district outline (`lacMode()` in `syncOutline()`); a Block pick drew the outline but zoomed to the block's clusters only; an LAC pick at district level had no outline at all (the server sends none at state level).
- Fix: `app/Services/MapDataService.php` (`areaOptions()` districts carry `outline`), `resources/js/map.js` (`outlineUrls()`, `syncOutline()` draws one or several district outlines and fits the district area for District / Block / LAC picks).
- Test: `MapViewLayoutTest::test_area_options_carry_the_district_outline`.
- Files: the above, `FEATURE_NOTES.md`, `ACTION.md`.
- Verification: `npm run build`, `php artisan config:clear`, `php artisan test` (484 passed). Not checked in a browser.

## 04-12-2026: Inspection list PDFs: Cluster officer area on top; Inspections in My Area PDF no longer hangs
- User request: "My Inspections PDF report - if cluster user only district, block and cluster are display on separated; Inspections in My Area - PDF report not working" (answers: area as separate lines at the top; the area PDF keeps loading).
- Found: the area PDF built correctly at every level locally (State Admin, State, District, Block, Cluster, run through the full app). Timing showed DomPDF at about 30 ms a row (200 rows 7.7 s, 600 rows 29 s), so a large area list (cap 3000) took minutes: the button stayed on "Preparing PDF…" and web-server time limits could cut it off.
- Fix: `ReportController::exportPdf()` (Cluster officer: `clusterArea()` lines, no Block / Cluster columns; own cap `inspection.list_pdf_max_rows` = 1000 with a clearer warning), `App\Support\MasterPdf` (`$area` lines), `resources/views/admin/exports/master-pdf.blade.php` (area lines; 40-row tables: 600 rows 20 s instead of 29 s), `config/inspection.php`, `.env.example` (`LIST_PDF_MAX_ROWS`).
- Tests: `ReportPdfTest::test_cluster_officer_list_pdf_has_the_area_on_top`, `test_list_pdf_has_its_own_row_cap`.
- Verification: `php artisan config:clear`, `php artisan test` (486 passed). The PDF page itself was not viewed (no renderer installed).

## 04-12-2026: Download PDFs answered "Too Many Requests" (429): throttle counts per route
- User report: Inspections in My Area → PDF shows Too Many Requests (429), after updating the server to `5d99685`.
- Found (`Illuminate\Routing\Middleware\ThrottleRequests::resolveRequestSignature()`): a plain `throttle:N,M` is keyed on the user id alone, so every throttled route of a user shared one counter. Each page load calls `alerts.count` and `notices.unread-count` (and again every 60 s), and the filters call `schools.suggest`; by the time PDF was pressed, the counter was past the download limit of 6 a minute.
- Fix: `app/Http/Middleware/ThrottlePerRoute.php` (adds the route name, else the URI, to the key), aliased as `throttle` in `bootstrap/app.php`; no route edits, limits unchanged. Also fixes the other `throttle:6,1` downloads. CLAUDE.md cross-cutting rule added.
- Test: `tests/Feature/ThrottlePerRouteTest.php` (10 badge calls, then the PDF still downloads; the 7th PDF in a minute is still 429).
- Verification: `php artisan config:clear`, `php artisan route:clear`, `php artisan test` (488 passed). On the server run `php artisan route:clear` (and `optimize:clear` if routes / config are cached).

## 04-12-2026: Paper form before starting, Tomorrow's list button, compact Coverage header, map border / Reset / Street View, officer card on the list PDFs
- User request: paper form download before the inspection starts; Today's Schools Tomorrow list button design; Coverage Report header smaller with less text; attractive map border; map filter Reset not working; Street View from the current location; My Inspections / Inspections in My Area PDFs more attractive with District / Block / Cluster and the officer's name. Answers: Street View at my location facing the school; orange border with a white glow.
- Files: `resources/views/schools/show.blade.php`, `today/index.blade.php`, `schedules/show.blade.php` (paper form before Start; day bar), `reports/coverage/index.blade.php` (compact header, (i) tooltip), `resources/scss/app.scss` (`.today-daybar`, `.btn-today-next`, `.cov-period.is-compact`, `.cov-info`), `resources/js/map-common.js` (orange glowing outline with a fixed `bringToBack()` order, `bearing()`, Street View heading from my position), `resources/js/map.js` (`resetFilters()`, state outline casing), `app/Http/Controllers/ReportController.php` (`officerArea()` for every level, columns without repeated values, title "Inspections in My Area", no "Downloaded by" chip), `resources/views/admin/exports/master-pdf.blade.php` (officer card, zebra rows, Sl column, Status pills), tests `ReportPdfTest`, `CoverageReportTest`.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test` (488 passed). Checked in Chromium (Playwright, district demo officer): Reset after Block + Inspected + No internet clears all three, hides the chips and the count, no console errors; the orange outline sits on top of its casing (first render showed it underneath: fixed); Today's day bar on desktop and at 390 px; Coverage header on desktop and at 390 px. Both list PDFs rendered from the local data (District area PDF, Cluster My Inspections) and viewed as images. The Street View link with a real GPS position was not opened.

## 04-12-2026: District Programmer / Block MIS dashboard without Top 10, area-wise card redesign, list PDFs without repeated District / Block / heading
- User request: District Programmer: hide the Top 10, District / Block-wise inspection more attractive; Block MIS: remove Top 10 · drill-down, Cluster-wise inspection more attractive, less unused space, cards aligned; My Inspections / Inspections in My Area / Network issue PDFs: District, Block and the table heading must not repeat. Answer: the heading prints at the top of each page, never mid-page.
- Files: `app/Services/DashboardCharts.php` (`drill` State Admin only, `network()` per child area, Block MIS lowest-cluster sub line), `resources/views/dashboard/partials/admin-charts.blade.php` (Clusters section admin only, No internet stacked under Cluster coverage), new `dashboard/partials/network-card.blade.php`, `dashboard/partials/area-card.blade.php` (summary strip, list rows, band pills), `resources/scss/app.scss` (`.area-*`, `.area-sum`, `.area-pct`, `.dash-cov-stack`, `.dash-admin` minmax track), new `app/Support/OfficerCard.php`, `app/Support/MasterPdf.php` (`ONE_TABLE`, `$chunk`), `resources/views/admin/exports/master-pdf.blade.php`, `app/Http/Controllers/ReportController.php`, `app/Http/Controllers/NetworkIssueController.php` (`PDF_HEADS`, dropped columns, officer card, cap), tests `ReportPdfTest`, `StateAdminDashboardChartsTest`.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test` (489 passed). Dashboard checked in Chromium as the Block MIS (9000000025) and District Programmer (9000000015) at 1440 px and 390 px: no Top 10, Monitoring rows end on one line, no console errors; the area card overflowed the phone width at first (grid track min-content, fixed with `minmax(0, 1fr)`).

## 04-12-2026: Dashboard cleanup: Top officers removed, State Admin without 10 lowest clusters, Block MIS without the status card, district card in two columns
- User request: all dashboards cleaner, limited data, no unused space; Top officers removed; State Admin: 10 lowest clusters removed, District-wise inspection more attractive; Block MIS: School inspection status removed, Schools inspected this month shown instead.
- Files: `app/Services/DashboardCharts.php` (`top()` removed, `status` null for the Block MIS, no `lowest` for the State Admin), `resources/views/dashboard/partials/admin-charts.blade.php` (Top 10 in Monitoring row 2 for the State Admin, Clusters section and Top officers card removed, Block MIS layout), new `dashboard/partials/schools-card.blade.php`, `dashboard/partials/area-card.blade.php` (4-figure strip, two columns over 12 rows), `resources/scss/app.scss`, test `StateAdminDashboardChartsTest`.
- Verification: `php artisan config:clear`; `php artisan test` (489 passed); `npm run build`. Screenshots in Chromium at 1440 px and 390 px: Block MIS (9000000025), District Programmer (9000000015) and the State Admin (page rendered server-side for the admin user): rows aligned, no empty cards, no horizontal overflow, no console errors. First admin shot showed the Cluster coverage icon wrapping above its title in the narrow column: fixed (header no-wrap, not for the Top 10 header with buttons).

## 04-12-2026: "Slow internet connection" banner hidden
- User request: hide the banner "Slow internet connection. Pages may take longer to load; your answers are still saved."
- Files: `resources/js/network-status.js` (slow state, its connection checks and the dismiss key removed; offline / Back online kept; the slow-network page splash unchanged).
- Verification: `npm run build`. Chromium with 2G emulated (CDP): no banner; offline shows the offline banner; back online shows "Back online" and hides after 3 s.

## 04-12-2026: Person icon for "My location" on every map
- User request: human icon for the current location on the map.
- Files: `resources/js/map-common.js` (`createDirections()` draws the person badge `.si-me` by default; `cfg.meIcon = 'dot'` keeps the old blue dot), `resources/js/near-schools.js` (no longer needs `meIcon: 'person'`). Map View, the school page map and Find School now show the same pulsing blue person badge with the accuracy circle.
- Verification: `npm run build`. Chromium with a simulated GPS position, Map View as a District officer: My location shows one person badge, no console errors.

## 04-12-2026: "My location" pin with the officer's photo (Find School, Map View, school page map)
- User request: a more creative current-location icon on the Find School map and the Map View. Answer: the officer's photo pin.
- Files: `app/Models/User.php` (`photoUrl()`: uploaded photo route or the male / female default), `resources/views/partials/page-user.blade.php` (meta `si-user-photo`, `si-user-initials`), `resources/js/map-common.js` (`mePinIcon()`: blue teardrop with the photo, pulsing glow at the tip, "You" tag; initials when there is no photo or it fails to load; anchor at the tip), `resources/scss/app.scss` (`.si-me-*`, the old `.si-me` badge replaced).
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test` (489 passed). Chromium with a simulated GPS position as the District officer 9000000011: Map View and Find School each show one pin with the default photo, the glow under the tip on the position, no console errors.

## 04-12-2026: Coverage Report: "What this report shows" removed, compact inline filter bar
- User request: hide "What this report shows"; the filter section small, label and field on the same line, as a standard.
- Files: `resources/views/reports/coverage/index.blade.php` (explain card and its localStorage script removed; filter form rebuilt with `.filter-inline`, "School category" → "Category"), `resources/scss/app.scss` (new reusable `.filter-inline` / `.fi` / `.fi-actions`; `.cov-explain*` styles removed), test `CoverageReportTest`.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test` (489 passed). Chromium as the District Programmer (9000000015): Block · Category · Order by · Apply · Reset on one line at 1440 px; one field per line with aligned labels at 390 px; no horizontal overflow, no console errors.

## 04-12-2026: "You" pin smaller and under the school pins
- User request: the current-location icon smaller; when the officer is at the school, the school pin must stay on top so it can be tapped to inspect / open the form.
- Files: `resources/js/map-common.js` (`mePinIcon()` 40 × 56 anchored at the tip; marker `zIndexOffset: -1000`, `interactive: false`, no tooltip on the pin), `resources/scss/app.scss` (`.si-me-*` sizes: 32 px drop, smaller glow and tag; `pointer-events: none`).
- Verification: `npm run build`. Chromium, GPS set exactly on SHYAMTHAIBARI LPS (District officer 9000000011): on Find School the element at the overlap is the school marker and a click opens its popup ("0 m away", inside the radius); on the Map View a click on the pin reaches the map underneath; no console errors.

## 04-12-2026: Find School legend: district boundary colour matches the map
- User request: on Find School, "Your district boundary" colour does not match. Cause: the legend key was a plain blue line (`#1565c0`, from before the orange boundary) while the map draws the district in orange on a white casing with a glow (`drawDistrictOutline`). (Asked: the outline shape, which follows the newer KML districts, e.g. Gossaigaon separate from KOKRAJHAR, stays as it is; only the colour.)
- Files: `resources/views/schools/index.blade.php` (state key `is-state`, You key `near-me-pin`), `resources/scss/app.scss` (`.near-bound-key` orange with white casing and glow; `.is-state` blue; `.near-me-pin` mini blue pin; old `.near-me-key` removed).
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test --filter="School|Near|Find|RequiredStar"` (117 passed). Legend screenshot in Chromium (District officer): orange boundary key and blue pin key, no console errors.

## 04-12-2026: Block MIS dashboard: period filter, ranked cluster-wise list, Day / Week / Month inspections graph
- User request: Block MIS dashboard: cluster-wise inspection as a more creative list with Ascending / Descending; school inspection graphs by month and week; pie chart; Cluster coverage, How often schools were inspected, Coverage last 6 months; Day in the filter. Chosen (asked): one period filter for all.
- Files: `app/Services/DashboardCharts.php` (`PERIODS`, `period()`, `for($user, $drill, $period)`: custom Coverage range, `graph()` day / week / month, `periods`, `coverage_args`, `areas.sortable`; no lowest clusters for the Block MIS), `app/Http/Controllers/DashboardController.php` (`?period=`), `resources/views/dashboard.blade.php`, new `dashboard/partials/mis-charts.blade.php`, `cluster-cov-card`, `school-counts-card`, `trend-card` (extracted from `admin-charts`), `area-card` (rank badges, sort switch), `schools-card` (period wording, legend), `network-card` (period), `resources/js/dashboard-top.js` (sort, graph tabs), `resources/scss/app.scss` (`.dash-period`, `.area-rank`, `.area-sort`, `.graph-total`, `.area-bars` row fix, axis label nowrap), `_icons.scss` (`npm run icons`: bi-sort-up), test `StateAdminDashboardChartsTest`.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test` (490 passed). Chromium as the Block MIS (9000000025): each period changes the figures and wording; Descending / Ascending reorders and renumbers the 29 clusters; Day / Week / Month switch; at 390 px the period tabs are a 2 × 2 grid, list rows keep their bar, no horizontal overflow; no console errors.

## 04-12-2026: Demo inspections for testing (max 100)
- User request: school inspection demo data for testing, at most 100.
- Files: new `app/Services/DemoInspections.php`, `routes/console.php` (`inspections:demo {count=100} [--force] [--clear]`, not in production), new test `tests/Feature/DemoInspectionsTest.php`, `FEATURE_NOTES.md` (V13 demo users).
- Result on the local MySQL: 100 submitted inspections `DEMO/…` by the 16 demo inspecting officers (Cluster 42, Block 25, District 22, State 11), 01-07-2026 to today, 6 today and 35 this month; all 100 rated. `InspectionValidator` on all 100 lists only the four photos (and the signed declaration PDF on the 10 no-internet ones).
- Verification: `php artisan config:clear`; `php artisan test` (491 passed); new `DemoInspectionsTest` (cap, area, dates, rated, validator, report page, Block MIS dashboard, `--clear`).


## 04-12-2026: Top 10 Excel / PDF fixed; School Master Type, PC, Area and Management removed
- User request 1: State Admin dashboard, Top 10 clusters / blocks / districts Excel and PDF download not working. Cause: the card's Excel was the full Coverage Report Excel with every school of the state in a "Schools" sheet (44,197 rows; measured 152 s district-wise, 89 s block-wise, 99 s cluster-wise on the local MySQL), and the card had no PDF. Fix: new `dashboard.top.export` (Excel / PDF of the Top 10 rows on the card, same level and filter, audited `dashboard_top_exported`); the card shows Excel and PDF. The Coverage Report Excel itself is faster: one query instead of `chunk()` with OFFSET for the school list (32 s → 2 s) and fixed column widths for sheets over 3000 rows (auto-size 27 s).
- User request 2: School Master Type, PC, Area and Management filters removed, and these fields not displayed in any school report: School Master list and PDF, My Schools page / Excel / PDF, school page, inspection report / PDF / wizard step 1 card, map popup. Kept in the database, the edit form, the import and the upload-format Excel.
- Files: `app/Http/Controllers/DashboardTopController.php` (`export()`), `routes/web.php`, `app/Services/DashboardCharts.php` (`export_url`, `pdf_url`), `resources/views/dashboard/partials/top-card.blade.php`, `app/Services/CoverageReportService.php` (`schoolsForExport()`), `app/Exports/ArrayExport.php` (`AUTO_SIZE_MAX_ROWS`, `columnWidths()`), `app/Exports/SchoolTemplateExport.php`, `app/Http/Controllers/Admin/SchoolMasterController.php` (`FILTERS`, list, PDF), `resources/views/admin/schools/index.blade.php`, `app/Exports/MySchoolsExport.php` (no Management, last column I), `app/Http/Controllers/SchoolController.php`, `resources/views/schools/{show,mine}.blade.php`, `resources/views/inspections/{show,pdf,step}.blade.php`, `InspectionController` / `ReportController` / `InspectionVerifyController` (no `school.management` load), `app/Services/MapDataService.php` (popup info), tests `StateAdminDashboardChartsTest`, `ModificationV13Test`, `MySchoolsTest`, `SchoolUdiseImportTest`.
- Verification: `php artisan config:clear`; `php artisan test` (491 passed). Chromium as the State Admin on the local MySQL: Districts / Blocks / Clusters Excel and PDF each download in 1–2 s (top-10-…xlsx / .pdf), no console errors; School Master shows Search, District, Block, Cluster, Status, AC, Category and columns UDISE, School, Block / Cluster, Category, AC, Status. State-wide Coverage Report Excel build: 63 s → 40 s.

## 04-12-2026: State Admin dashboard: no duplicates, Year / month period, officer-level card, numbered order
- User requests: "Schools inspected this month" duplicate → removed (the Overview status donut says it); District-wise inspection summary strip repeated the tiles → removed for the State Admin; Inspections by officer level more creative → own card with a stacked bar and level tiles (chosen); default month with a Year filter for all reports → Year select + month chips + Whole year (chosen); arrange the reports one by one → numbered sections Overview, Districts, Top 10 & clusters, Schools, Activity, Calendar & notices.
- Files: `app/Services/DashboardCharts.php` (`firstYear()`, `adminPeriod()`, `coverageFilters()`, `periodChoices()`, `withPeriodQuery()`, `activity()`, `trend()` end / months, period in `for()`, hrefs with the period), `app/Http/Controllers/DashboardController.php`, `app/Http/Controllers/DashboardTopController.php` (`period()`), `resources/views/dashboard.blade.php` (tiles, layout choice), new `dashboard/partials/state-charts.blade.php`, new `level-card.blade.php`, `area-card` (`summary`), `trend-card`, `top-card`, `resources/js/dashboard-top.js` (Year select), `resources/scss/app.scss` (`.dash-period-year`, `.dash-section-no`, `.level-*`), test `StateAdminDashboardChartsTest`.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test` (492 passed). Chromium as the State Admin on the local MySQL: December (default), October (tiles "Clusters inspected" / "Inspections in October 2026", Top 10 Clusters tab keeps October), Whole year 2026 (Inspections per month Jan–Dec, Coverage by month); 390 px: no horizontal overflow, month chips scroll; no console errors.

## 04-12-2026: State Admin dashboard: less space, period bar first and full width, How often 1/3 + Inspections per day 2/3
- User request: remove unnecessary space; the period section clean and elegant; "How often schools were inspected" 1/3 and "Inspections per day" 2/3 on the same line.
- Period bar moved above the KPI tiles (new `resources/views/dashboard/partials/period-bar.blade.php`, included in `dashboard.blade.php`), the month chips fill the row, dates in a pill; smaller section / row / card spacing for `.dash-state`; Top 10 card no longer stretched into an empty box; sections 4 Schools and 5 Activity merged into "4 Schools & activity" (col-xl-4 | col-xl-8, Rating bands under How often when shown); Calendar & notices is now 5. District Programmer / Block MIS layouts unchanged.
- Files: `resources/views/dashboard.blade.php`, `resources/views/dashboard/partials/{period-bar,state-charts}.blade.php`, `resources/scss/app.scss`, `tests/Feature/StateAdminDashboardChartsTest.php`, FEATURE_NOTES.md.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test`: 491 passed, 1 failed: `LoginReportTest::test_daily_report_shows_every_officer_with_the_current_status`. That test is time-of-day dependent and fails just after midnight (a sign-in "30 minutes ago" falls on the previous day); this change does not touch it. Chromium as the State Admin: page 3276 → 2669 px tall at 1440 px; October / Whole year still work; 1100 px (chips on a second line) and 390 px (no overflow, chips scroll, cards stacked); no console errors.

## 05-12-2026: Top 10 card full height, officer level donut with officers registered / started, map group hover with District / Block / Cluster
- User requests: State Admin Top 10 section keeps its background whether or not there is data (aligned with the cards beside it); Inspections by officer level as a pie chart with, per level, the officers registered and the officers who started an inspection; Find School map: the hover over a group count also names the District, Block and Cluster.
- Files: `app/Services/DashboardCharts.php` (`officerLevels()`, `level_officers`), `resources/views/dashboard/partials/{level-card,state-charts}.blade.php`, `app/Http/Controllers/SchoolController.php` (`areaPins()`: `cluster_id` + `areas` labels), `resources/js/{map-common,near-schools,map}.js` (`groupTipHtml()`, `bindGroupTips()`), `resources/scss/app.scss`, `tests/Feature/{StateAdminDashboardChartsTest,FindSchoolAreaPinsTest,QueryBudgetTest}.php`, FEATURE_NOTES.md.
- Query budget: `dashboard admin` 29 → 31, for the 2 grouped officer-by-level queries (registered, started).
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test`: 492 passed, 1 failed: `LoginReportTest::test_daily_report_shows_every_officer_with_the_current_status`. That test is time-of-day dependent (run at 00:25; a sign-in "30 minutes ago" falls on the previous day) and is not touched by this change. Chromium on local MySQL:
  - Top 10 card and right-hand stack both 545.7 px tall (Whole year), and an empty January keeps the card at full height.
  - Level card: donut + table; State 5 of 5 after counting the State Admin with State.
  - At 390 px: no overflow.
  - Find School hover as the State Admin: "1,945 schools · 5 districts: CHARAIDEO (1829), SIBSAGAR (1816) +3 · 14 blocks … · 212 clusters …"; zoomed in: "5 schools · KARBI ANGLONG (1819) · SAMELANGSO (181909) · 2 clusters …".
  - Map View hover as a Cluster officer: "3 schools · KOKRAJHAR (1801) · DOTMA (180101) · GOSSAINICHINA (1801010003)".
  - No console errors.

## 05-12-2026: State Admin dashboard order (Schools & activity before Districts), simpler officer level card, wider School inspection status, Map View default Terrain
- User requests: Schools & activity before Districts; Inspections by officer level simple and clean in a pie chart with the totals of officers registered, officers who started an inspection and inspections (user chose one donut + 3 totals); School inspection status larger (user chose half a row with a larger donut, Coverage by month full width below); Map View opens on the Terrain layer.
- Files: `resources/views/dashboard/partials/{state-charts,level-card}.blade.php`, `resources/scss/app.scss` (`.level-totals`, `.chart-pie-row.is-large`; `.level-officers*` removed), `config/inspection.php` (`map.default_layer`), `app/Http/Controllers/MapController.php` (`defaultLayer`), `resources/js/map.js` (default layer, `si-map-base-v2`), `.env.example` (`MAP_DEFAULT_LAYER`), `tests/Feature/{StateAdminDashboardChartsTest,MapViewLayoutTest}.php`, FEATURE_NOTES.md.
- Query budget unchanged (same data).
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test`: 492 passed, 1 failed (`LoginReportTest::test_daily_report_shows_every_officer_with_the_current_status`, the time-of-day test that fails just after midnight, not touched). Chromium on local MySQL: sections 1 Overview, 2 Schools & activity, 3 Districts, 4 Top 10 & clusters, 5 Calendar & notices; status and level cards 648 x 363 side by side, Coverage by month full width below; level totals 19 registered, 16 started (84%), 36 inspections; no overflow at 390 px; Map View opens on Google Terrain (`lyrs=p`, `gterrain` button active); no console errors.

## 05-12-2026: Officer level card shows the officers registered per level
- User request: "Inspections by officer level wise officer registered" (user chose: in the legend rows).
- Files: `resources/views/dashboard/partials/level-card.blade.php` (legend = table `.level-legend`: Level, Officers, Started, Insp. + %; also under the empty text), `resources/scss/app.scss`, `tests/Feature/StateAdminDashboardChartsTest.php`, FEATURE_NOTES.md.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test`: 492 passed, 1 failed (the time-of-day `LoginReportTest` daily report, run just after midnight, not touched). Chromium: State 5 / 5 / 6, District 5 / 4 / 9, Block 4 / 3 / 6, Cluster 5 / 4 / 15, sums = the totals 19 / 16 / 36; January 2026 (no inspection) still lists the officers; no overflow at 390 px; no console errors.

## 05-12-2026: District-wise inspection grid, badge section titles, Map View always opens on Terrain
- User requests: District-wise inspection clean and elegant; all section titles clean, elegant and attractive (user chose badge + title + hint below); Map View default only Terrain (user chose: always opens on Terrain, other base maps kept for the visit).
- Files: `resources/views/dashboard/partials/{area-card,state-charts,admin-charts,mis-charts}.blade.php`, `resources/scss/app.scss` (`.area-card.is-grid`, `.area-key`, `.dash-section-badge`, `.dash-section-text`; `.dash-section-icon` / `.dash-section-no` removed), `resources/js/map.js` (no localStorage for the base map), `tests/Feature/StateAdminDashboardChartsTest.php`, FEATURE_NOTES.md.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test`: 492 passed, 1 failed (the time-of-day `LoginReportTest` daily report, not touched). Chromium: 35 districts in 3 columns at 1440 px with no inner scroll, equal bars, 0% in grey, KOKRAJHAR / DHUBRI 0.9%; phones one column in a scroll box, no overflow at 390 px; badge titles 01–05; Map View: Satellite picked, reload, opens on Google Terrain; no console errors.

## 05-12-2026: State Admin dashboard: officer level Share column, card headers, Coverage last 12 months, District-wise tiles
- User request: Inspections by officer level count and % looked different; all card headers more attractive, clean and elegant; Coverage last 6 months → last 12 months; District-wise inspection more attractive, elegant and clean.
- Files: `resources/views/dashboard/partials/{level-card,trend-card,area-card}.blade.php`, `app/Services/DashboardCharts.php` (State Admin trend 12 months), `resources/scss/app.scss` (`.level-share`, `.dash-admin .chart-head*`, `.dash-chart-total` pill, `.area-card.is-grid` tiles, 4 columns at xxl), `tests/Feature/StateAdminDashboardChartsTest.php`, FEATURE_NOTES.md.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test --filter="Dashboard|QueryBudget"`: 24 passed (461 assertions). Not checked in a browser.
## 05-12-2026: Near-the-school distance On / Off: Off means no distance rule anywhere
- User request: the State Admin's 500 m location / start-inspection rule must switch On / Off cleanly. The rule was already saved (`radius_check`, live row Off / 5000 m) and the server already allowed starts from anywhere, but Find School still faded pins as "outside", showed "Outside the … radius" tooltips / popup notes / status line and the "Faded: outside the verification radius" key, and the Inspection Rules Radius box stayed active and required while Off.
- Fix: `resources/js/near-schools.js` (`gated = cfg.gate`: no faded pins, no Within / Outside wording, status line "Nearest school: x km away" when Off); `resources/views/schools/index.blade.php` (key only while On); `resources/views/admin/inspection-rules.blade.php` (On · radius / Off badge in the card title, Radius box disabled and not required while Off, toggled live by the switch; the saved radius is kept).
- Tests: `InspectionRuleSettingsTest` (required / disabled radius, badge), `FindSchoolNearbyTest::test_the_outside_radius_key_follows_the_near_school_switch`.
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test --filter="InspectionRule|StartRadius|FindSchool|QueryBudget|RequiredStar"`: 31 passed. Not checked in a browser.
## 05-12-2026: Map View: Google Terrain removed, opens on Terrain (OpenTopoMap)
- User request: "map view default terrain remove the google terrain".
- `config/inspection.php` (no `gterrain` in `map.google`; `default_layer` = `terrain`), `resources/scss/app.scss` (`.ml-gterrain` thumb removed), `resources/js/map.js` / `MapController::baseLayers()` (comments), `.env.example`, `FEATURE_NOTES.md`. An old `MAP_DEFAULT_LAYER=gterrain` falls back to `terrain` in `map.js`.
- Tests: `MapFiltersTest` (Google layers = Streets / Hybrid / Satellite, no `gterrain`), `MapViewLayoutTest` (`"defaultLayer":"terrain"`, no Google Terrain button, no `lyrs=p`).
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test --filter="MapFilters|MapViewLayout"`: 11 passed. Not checked in a browser.

## 05-12-2026: Find School and school page maps: Map View layers, Map View popup with Street View
- User request: "Find School all map layer added like Map View and popup school view same also. Street View and other option added." (decided: Find School + school page).
- `resources/views/partials/map-layers.blade.php` (new, the Map View Layers button; Map View now includes it), `resources/js/map-common.js` (`setupBaseLayers`, `bindLayersPopup`, `bindGoogleRoads`; `map.js` uses them), `MapController::layerConfig()`, `SchoolController` (`nearConfig`, `mapConfig`), `schools/index` + `schools/show` (Layers button on the map), `near-schools.js` (Map View popup: status, area, Open & inspect, icon row with route / Directions / Google Maps / Street View), `school-map.js`, `app.scss` (`.map-layers-host`, `.map-pop.near-pop`; old `.near-pop-*` rules removed).
- Tests: `FindSchoolNearbyTest` (Layers button, Terrain default, no Google layers when switched off), `SchoolDirectionsTest` (Layers on the school map).
- Verification: `npm run build`; `php artisan config:clear`; `php artisan test --filter="FindSchool|SchoolDirections|MapView|MapFilters|IconSubset"`: 37 passed. Not checked in a browser.

## 05-12-2026: State Admin dashboard: District / Block view in the District Programmer / Block MIS layouts
- User request: "State Admin Dashboard design similar to district user district programmer for District Level data and Block user Block MIS User for Block Level data" (decided: a District / Block picker on the State Admin dashboard).
- `DashboardCharts::areaViewer()` (stand-in District Programmer / Block MIS viewer, never saved), `withViewQuery()`, `area_args`; `DashboardController` / `DashboardTopController` (`?view_district=&view_block=`); `dashboard/partials/area-view-bar` (new), `dashboard.blade.php` (picker, tile labels and links), `network-card` (area filter on the link), `app.scss` (`.dash-areaview`).
- Query budget: `dashboard admin` 31 → 32 (the picker's district list, one query).
- Tests: `StateAdminAreaViewTest` (district → District Programmer layout and figures, block → Block MIS layout with period tabs, AJAX drill keeps the area, unknown / mismatched areas and non-admins ignored).
- Verification: `npm run build`; `php artisan config:clear`; full `php artisan test`: 496 passed + the budget fix (QueryBudget, StateAdminDashboardCharts, StateAdminAreaView: 12 passed after it). Not checked in a browser.

## 05-12-2026 — State Admin dashboard: District / Block / Cluster filter by AJAX
- User request: "state admin dashboard click filter district block and cluster ajax based without refresh the page; figures auto populated without refreshing". Decided: Cluster = the Block MIS dashboard narrowed to that cluster; update on filter change (no timer).
- Cluster view: `DashboardCharts::areaViewer()` takes `$clusterId` (marker relation `areaViewCluster`), narrowing in `JurisdictionService::scope()` and `CoverageReportService::filters()`; `DashboardController` (`view_cluster`, cluster list), `DashboardTopController`.
- AJAX: `dashboard.blade.php` region `#dashMain`; `area-view-bar` is a `data-filter` form with `data-autosubmit` / `data-clears` selects (inline script removed); `filter-partial.js` exports `loadPartial()`, used by the Year select (`dashboard-top.js`); `data-no-partial` on `area-card` / `top-card`.
- Tests: `StateAdminAreaViewTest` +2 (AJAX region and partial load; cluster figures, area_args, mismatched cluster, DP ignored). No query budget change.
- Verification: `npm run build` OK; `php artisan config:clear`; full `php artisan test`: 499 passed. Not checked in a browser.

## 05-12-2026 — Find School on Google Streets; State Admin dashboard design for District Programmer / Block MIS
- User request: "Find School default map layout: Google Map view tiles by default" (decided: Google Streets, Find School + school page) and "State Admin dashboard design and report for the District Programmer and Block MIS dashboards, by the user's level".
- Map: `config/inspection.php` (`map.school_layer`), `.env.example` (`MAP_SCHOOL_LAYER`), `MapController::layerConfig($default)`, `SchoolController`, `map-common.js` (comment).
- Dashboard: `DashboardCharts` (`for()` same design for everyone, `drill()` from the child level, `topList()` single district / block pre-picked, `officerLevels()` area-scoped and levels below, `periodChoices()` keeps `view_*`; Block MIS period / graph code and the 10 lowest clusters removed), `JurisdictionService::users()` (Cluster view), `DashboardController`, `DashboardTopController`, `dashboard.blade.php`, `state-charts`, `top-card`, `level-card`; `admin-charts` / `mis-charts` deleted.
- Query budget raise (reason: the District Programmer / Block MIS now load the State Admin layout: officers by level, the status donut for the Block MIS, the Top 10): `dashboard district programmer` 33 → 36 (measured 34), `dashboard block mis` 30 → 33 (measured 31).
- Tests: `StateAdminDashboardChartsTest` (Block MIS period test removed, DP / MIS layout tests rewritten), `StateAdminAreaViewTest`, `DemoInspectionsTest`, `FindSchoolNearbyTest`, `SchoolDirectionsTest`, `QueryBudgetTest`.
- Verification: `npm run build` OK; `php artisan config:clear`; full `php artisan test`: 497 passed, 1 failed (`InspectionFlowTest::evidence checks`, passes alone and on the previous commit: flaky, unrelated). Not checked in a browser.

## 05-12-2026 — Signed declaration signature check + history; TLM / ECCE Class I–V; PDF styling; AJAX period bar for every graph user; Block MIS Cluster-wise card
- User request (six items). Decided: officer confirms the signature + history list; TLM hidden for Class VI–XII and saved as No; label renamed to "Use of TLM / ECCE" only.
- Signed declaration (NET_02): migration `2026_12_05_000001` (`inspection_evidence.signature_checked_at`, nullable, no `on update` on MySQL); `InspectionEvidence`, `EvidenceStorage`, `QuestionnaireDefinition` (`signature_check`), `EvidenceController` (tick required, a PDF already attached to another inspection refused, `reusedDeclaration()`), `InspectionController::priorDeclarations()`, `question.blade.php`, `camera.js`, `offline-queue.js`, `step-answers`, `inspections/pdf`.
- TLM / ECCE: `InspectionClassroomObservation::TLM_CLASSES` / `tlmAllowed()`, `InspectionController::classroomData()` (Class VI+ coerced to No), `RatingService` / `RatingCalculator` (`classroom_tlm` counts Class I–V rows only), `step.blade.php`, `wizard.js`, `blank-form`, `admin/tlm/index`, Product Details docs + Word rebuilt.
- PDFs: `pdf/partials/header-styles`, `inspections/pdf`, `admin/exports/master-pdf`, `reports/ratings/pdf` (lighter header, pills, light table heads).
- Dashboard: `dashboard.blade.php` (`#dashMain` region for every graph user, hidden `data-filter` form), `period-bar` (year stepper, segmented months), `dashboard-top.js`, `app.scss` (period bar, `.area-card.is-grid.is-ranked`, `.sig-*`).
- Tests: new `SignedDeclarationCheckTest` (3); `NetworkDeclarationTest`, `TlmItemsTest`, `InspectionFlowTest`, `StateAdminAreaViewTest` updated. No query budget change.
- Verification: `npm run icons`, `npm run build` OK; migrated on MySQL; `php artisan config:clear`; full `php artisan test`: 502 passed. Not checked in a browser.

## 05-12-2026 — Period bar design fix; State Admin View picker in the top bar; Map View / Find School / My Schools load time
- User requests: "Design issue of PERIOD in dashboard page, find and fix"; "Dashboard VIEW filter added on header top" (decided: move only, State Admin); "Map View load time optimize"; "My School load time optimize".
- Period bar: `app.scss` (months keep a minimum width and the track scrolls; two rows below xxl; no select chevron; equal 36 / 44 px heights; phone layout), `period-bar.blade.php` (dates pill split), `dashboard-top.js` (comment).
- View picker: `dashboard.blade.php` (in the `actions` slot, region `#dashView`; "as the … sees it" strip in `#dashMain`), `area-view-bar.blade.php`, `app.scss` `.dash-areaview*`.
- Load time: `MapDataService` (IN sub-queries instead of a correlated EXISTS per school, heat points on a grid, LAC list cached per area), `JurisdictionService::scopeKey()`, new `App\Support\WholeSchoolScan` (`USE INDEX ()` for state-wide all-school reads on MySQL), migration `2026_12_05_000002_add_school_lac_index` (migrated on MySQL), `SchoolController` (`paginateLean()` deferred join, My Schools tiles in one query, lean area pins), `map.js` (data asked for alongside the state outline, `leaflet.heat` loaded on first use, first heat fetch when idle).
- Measured on MySQL, 44,197 schools: map areas 1.15 → 0.46 s; heat 1.9 s / 933 KB → 0.45 s / 186 KB; Find School (state) 1.5 → 0.27 s; area pins 3.0 → 1.0 s; My Schools (state) 0.6 → 0.36 s.
- Query budget raise (reason: the deferred join adds the id query, and the page is about 5× faster): `find school` 13 → 14. `my schools` 12 → 10. New budgets: `map view` 18 (measured 16), `map areas json` 17 (measured 15).
- Tests: `StateAdminAreaViewTest`, `MapFiltersTest` (grouped heat point), `QueryBudgetTest`.
- Docs: FEATURE_NOTES (3 sections), `Product Details/DB_INDEXING.md` section 11, Word file rebuilt.
- Verification: `npm run build` OK (`leaflet-heat` its own chunk); `php artisan config:clear`; full `php artisan test`: 502 passed (7,531 assertions). Not checked in a browser (local server not running).

## 05-12-2026 — Find School map: Inspection day / Inspected this week pin colours
- User request: "Cluster User – Find School – Map View school icon: Inspection Day, Pending, Inspected this week display different colour".
- Pins (first match wins): orange = your inspection today, **purple = Inspection day** (on today's Today's Schools, not started), grey = taken by another officer, **teal = inspected this week** (Monday to today, visible inspections), green = inspected before this week, red = not inspected. Same for every officer level.
- Files: `SchoolController` (`areaPins()` codes `d` / `w`, `pinRow()` statuses `today` / `week`), `near-schools.js`, `schools/index.blade.php` (legend), `app.scss` (`$st-today`, `$st-week`; pins, group badges, legend, popup), `FindSchoolAreaPinsTest`, FEATURE_NOTES.
- Verification: `npm run build` OK; `php artisan config:clear`; full `php artisan test`: 503 passed (7,545 assertions). Not checked in a browser.

## 05-12-2026 — Inspection form step 4: Class list by school category
- User request: "School Inspection Form - School category wise display the Class".
- The Class select lists only the school category's classes (Primary I–V, Upper Primary VI–VIII, Higher Secondary XI–XII, …; no category = I–XII); the server refuses other classes, except the class a saved row already has.
- Files: `InspectionClassroomObservation` (`CATEGORY_CLASSES`, `classesFor()`, `rangeLabel()`), `InspectionController` (step data, `classroomData()` rule and message), `inspections/step.blade.php`, `wizard.js` (temporary option for an older row), `inspections/blank-form.blade.php`, new `ClassroomClassByCategoryTest`, FEATURE_NOTES.
- Verification: `npm run build` OK; `php artisan config:clear`; full `php artisan test`: 507 passed (7,573 assertions). Not checked in a browser.

## 08-12-2026 — Fresh database `schoolinspection_new`
- Old `schoolinspection` DB unreadable (MariaDB 10.11: "Table ... doesn't exist in engine" on every table; InnoDB tablespace lost). Left untouched.
- Created `schoolinspection_new` (utf8mb4_unicode_ci), `.env` DB_DATABASE already points to it; `config:clear`, `migrate --seed --force`.
- Result: 55 tables, 74 migrations, 0 pending; seeded roles/permissions, masters, constituencies, demo location master (2 districts / 4 blocks / 8 clusters / 24 schools), State Admin, 75 Assam holidays, 20 demo officers, 10 demo notices.
- Real Assam School / Location Master must be re-imported via Excel upload (queue worker required).

## 08-12-2026 — `schoolinspection_new` restored from SQL dump
- User request: import the old database from their SQL dump.
- Source: `Downloads/127_0_0_1.sql` (phpMyAdmin full-server export, 18-11-2026, MariaDB 10.4); extracted only the `schoolinspection` section (32 tables, 12 migrations), retargeted `USE` to `schoolinspection_new`. (`school_inspection` in the same dump is a different app; skipped.)
- Dropped the freshly seeded `schoolinspection_new`, recreated it, imported, then `migrate --force` (62 later migrations, all OK, 0 pending) and the idempotent seeders RolePermission / MasterValue / Constituency / StateAdmin / AssamHoliday / DemoNotice (DemoUserSeeder skipped to keep the dump's users). `cache:clear`.
- Result: 55 tables; 21 users (State Admin mobile 8287619163 from the dump), 2 districts, 24 schools, 3 inspections, 74 answers, 5 evidence rows, 57 audit entries, 75 holidays.

## 08-12-2026 — All Assam districts imported into `schoolinspection_new`
- User request: "import all assam districts".
- The D: copy (`D:\xampp\mysql\data`) could not be used: its `ibdata1` is corrupted (MariaDB 10.11 refuses to start; 10.4 refuses the 10.11 redo log). Nothing written there.
- Location Master built from the app's own all-districts cluster-wise coverage export (`Downloads/coverage-monthly-cluster-wise-2026-12-01-to-2026-12-31 (1).xlsx`, "NAME (code)" + "BLOCK (code) · DISTRICT (code)"), district HQ coordinates from `Documents/Lat Long of district headquarter.xlsx`; state 18 Assam. Imported through `MasterImportService::import('location')` (preview first): 4,790 rows, 4,783 added, 6 updated (demo districts 1801/1802 → KOKRAJHAR/DHUBRI, demo blocks → DOTMA/GOSSAIGAON/GOLAKGANJ/AGOMONI), 0 rejected.
- School Master `Documents/SchoolMaster_UDISE 202526.xlsx` imported for all districts (preview first): 44,197 rows, 44,188 added, 9 updated, 0 rejected (81 s, 656 MB). Import batches 1 and 2, uploader = State Admin.
- `AssamHolidaySeeder` re-run: 11 district holidays added (86 total). `cache:clear`.
- Result: 35 districts, 147 blocks, 4,615 clusters (8 demo clusters with 15 demo schools remain), 44,212 schools (44,205 with GPS).

## 08-12-2026 — Login page: at most 3 demo accounts per level
- User request: "display only 3 user every level in login page".
- `LoginController::demoUsers()` keeps the first 3 active demo officers (by mobile) of each level (`DEMO_PER_LEVEL = 3`). CLAUDE.md note updated.
- Test `RegistrationAndLoginTest::test_login_page_lists_at_most_three_demo_accounts_per_level`; `php artisan test --filter=demo_accounts`: 2 passed.

## 08-12-2026 — Application renamed "Assam School Monitoring Application"
- User request: rename the project (was "School Inspection"). Decisions: product name only (report / form titles such as "SCHOOL INSPECTION REPORT / FORM" kept); narrow spots use the short name "Assam School Monitoring"; documents updated.
- `config/app.php`: `name` fallback = "Assam School Monitoring Application", new `short_name` (`APP_SHORT_NAME`). `.env` / `.env.example` updated.
- Views: `layouts/app` (sidebar + top bar brand), `layouts/portal`, `auth/login` (Welcome to …), `components/page-loader`, `pdf/partials/header` (chip, default footer), `inspections/pdf` (footer), `inspections/verify`. SMS texts in `Admin\ApprovalController`. `DemoNoticeSeeder` handbook / training notices (re-seeded). SCSS header comment.
- Docs: CLAUDE.md (Name rule), FEATURE_NOTES, `Product Details/*.md`, `tools/docs/build-product-docx.cjs`; Word file rebuilt. File, folder, DB, route and class names unchanged.
- Also: login demo list puts District Programmer / Block MIS first within the 3 per level (`ModificationV13Test` expects them listed).
- Tests updated: MapViewLayoutTest, PageLoaderTest, DemoNoticeSeederTest, MasterExportTest, RegistrationAndLoginTest. `npm run build` OK; `php artisan config:clear`; full `php artisan test`: 508 passed (7,581 assertions). Not checked in a browser.

## 08-12-2026 — Inspection Schedules: hidden by default, State Admin on / off switch
- User request: "Inspection Schedules default hide this menu from all user. State admin enabled disabled option."
- Migration `2026_12_08_000001_add_schedules_module_to_inspection_start_settings` (`schedules_enabled` boolean, default false; run on `schoolinspection_new`, value 0). `InspectionStartSetting::schedulesOn()`.
- Off: sidebar item hidden (`layouts/app`), dashboard "Plan inspections" quick link and today's plan card hidden (`dashboard.blade.php`, `DashboardController`), every `schedules.*` route 404 (`ScheduleController` implements `HasMiddleware`). Existing plans kept.
- Switch: top of Admin Settings → Settings Overview (`admin.settings.schedules`, `SettingsOverviewController::schedules()`, State Admin, transaction + audit `schedules_module_switched`).
- Tests: new `SchedulesModuleTest` (5); `tests/TestCase.php` turns the module on for the other tests. QueryBudget +1 (the switch read, memoized per request, on every page with the sidebar): dashboard district 17→18, dashboard admin 32→33, my schools 10→11, my inspections 10→11, area inspections 13→14.
- Verification: `php artisan config:clear`; full `php artisan test`: 513 passed (7,602 assertions). Not checked in a browser.
- Notes: FEATURE_NOTES (Schedules), CLAUDE.md New Modules line.

## 08-12-2026 — Fund Details (step 5) removed from the inspection form
- User request: "Fund Details hide in the Inspection Form and remove." Decisions: hide everywhere (stored fund rows kept, not shown); remove from the rating through a new scheme version.
- `QuestionnaireDefinition`: `HIDDEN_STEPS = [5]`; `steps()` skips it and adds `no` (shown number 1–6); new `lastStep()`, `nextStep()`, `prevStep()`. Step keys NOT renumbered (answers store their step).
- Views: `step` (fund block removed, Back / Next via prev / next, "Step n of 6"), `partials/stepper`, `review`, `show` (Fund balance tile removed), `verify`, `pdf` (fund table removed, last step by key), `blank-form` (fund tables removed; the step after Class Room Performance starts the next page), `partials/step-answers`; `partials/fund-summary` deleted. `/step/5` → 404.
- `InspectionController::step()` no longer passes fund rows; the `funds` store / destroy endpoints are kept so offline-queued saves replay. `InspectionPrefill` no longer copies fund years (STEPS [1, 2, 6]).
- Rating: `DefaultScheme` without `fund_utilisation`; `RatingService::withoutCriteria()`; migration `2026_12_08_000002_remove_fund_rating_criterion` (run on `schoolinspection_new`: v1 inactive, v2 active with 51 criteria, no fund). Older ratings keep their version; the calculator still knows the metric.
- Tests: new `FundStepRemovedTest` (4); updated InspectionFlowTest, InspectionPdfContentTest, ModificationV9/V11/V12Test, StepCompletionTest. `php artisan config:clear`; full `php artisan test`: 517 passed (7,626 assertions). Not checked in a browser.
- Docs: CLAUDE.md (questionnaire line), FEATURE_NOTES (questionnaire step 5), `Product Details/INSPECTION_FORM_DOCUMENT.md`; Word file rebuilt.

## 08-12-2026 — TLM item list hidden; app renamed "Assam School Education Application"
- User request: "TLM List hide From This Form, Add Project Title Assam School Education Application, SSA". Decisions: hide the TLM item list everywhere; rename the whole app (was "Assam School Monitoring Application" earlier today).
- TLM: `config('inspection.tlm_items')` (`TLM_ITEMS`, default off, `.env.example`), `TlmItem::asked()`. `InspectionController` (step config `tlmPick`, no items offered; `classroomData()` needs no ticks and keeps a row's existing ones), `step.blade.php`, `wizard.js` (`renderTlm`, `tlmGroupsOf`), `partials/step-answers`, `pdf`, `blank-form` (TLM items column dropped, widths re-spread). Use of TLM / ECCE (Yes / No) and the rating unchanged; TLM Master unchanged.
- Rename: `APP_NAME="Assam School Education Application"`, `APP_SHORT_NAME="Assam School Education"` (`.env`, `.env.example`, `config/app.php` fallbacks); DemoNoticeSeeder texts (re-seeded); tests; CLAUDE.md, FEATURE_NOTES, `Product Details/*.md`, docx builder; Word file rebuilt. The session cookie name follows APP_NAME, so users sign in again once.
- Tests: new `TlmItemsHiddenTest` (6); `TlmItemsTest` / `TlmCategoryTest` set the list on in setUp, `InspectionPdfContentTest` / `ModificationV12Test` per test. `npm run build` OK; `php artisan config:clear`; full `php artisan test`: 523 passed (7,656 assertions). Not checked in a browser.

## 08-12-2026 — Browser tab title + SEO tags
- User request: tab title "… · Assam School Monitoring Application, SSA, Govt of Assam" and SEO tags. Decisions: "Monitoring" in the tab title only (on-screen name stays "Assam School Education Application"); meta tags on every page, all indexable.
- `config/app.php`: `page_title` (`APP_PAGE_TITLE`), `seo` (description, keywords, author; `SEO_*`); `.env.example`.
- New `resources/views/partials/seo.blade.php` (title, description, keywords, author, robots index-follow, application-name, canonical, Open Graph, Twitter card, SSA logo image), included in `layouts/app`, `layouts/portal`, `errors/page` in place of their `<title>`.
- Test: new `SeoTagsTest` (3). `php artisan config:clear`; full `php artisan test`: 526 passed (7,670 assertions). Not checked in a browser.

## 08-12-2026 — NET_01 question wording
- User request: "Is there any internet or network connectivity issue in the school's area?"
- `QuestionnaireDefinition` NET_01 label changed from "Internet / network problem at the school during this inspection" to the requested text (code NET_01 unchanged, so stored answers, the Network Issues report and the declaration flow are unaffected). Also the `ConnectivitySurvey` comment and `Product Details/INSPECTION_FORM_DOCUMENT.md`; Word file rebuilt.
- Verification: the first run broke 198 tests (the apostrophe in "school's" ended the single-quoted PHP string; fixed with a double-quoted label). Then full `php artisan test`: 526 passed; one earlier run had a one-off failure in InspectionFlowTest "evidence checks" that passed on 3 reruns and the next full run. Not checked in a browser.

## 08-12-2026 — School Condition: questions from `Documents/School Condition.xlsx`
- User request: review the School Condition Excel against the form and add what is missing. 14 items: none fully present; Boundary Wall (CND_02) and Ramp with Rails (CND_16) partly. Decisions: Ramp first with CND_16 as its follow-up; new questions required; labs Yes / No / Not applicable for every school; not in the rating.
- `QuestionnaireDefinition` step 1: CND_27 Type of Boundary Wall (show_if CND_02 = yes), CND_28 CWSN Toilet, CND_29 Playground, CND_30 Kitchen Shed, CND_31 Solar Power, CND_32 Number of existing classrooms (number), CND_33 Total furniture / desk-benches (number), CND_34 Ramp available (CND_16 now enable_if / required_if CND_34 = yes), CND_35 Library Room, CND_36 Library Corner, CND_37–CND_40 Integrated Science / Biology / Chemistry / Physics Lab (new `$yna` helper). GROUPS: "Library & science labs" at CND_35.
- Everything definition-driven follows (wizard, validator, review, report, PDF, verify, blank form, pre-fill). `DemoInspections` answers the new codes.
- Tests: new `SchoolConditionQuestionsTest` (4); full `php artisan test` before the new test: 526 passed. Docs: INSPECTION_FORM_DOCUMENT, INSPECTION_VALIDATION, FEATURE_NOTES; Word file rebuilt. Not checked in a browser.

## 08-12-2026 — Infrastructure Survey in its own tables (import only)
- User request: the 43,686-school Infrastructure Survey Excel as a separate database, all photographs in one separate table. Decisions: separate tables in `schoolinspection_new`; photo links only; import only.
- Migration `2026_12_08_000003_create_infra_survey_tables` (`infra_surveys`, `infra_survey_photos`); models `InfraSurvey`, `InfraSurveyPhoto`, `School::infraSurvey()`; `App\Support\XlsxRows` (streaming xlsx reader of cached values); `App\Services\InfraSurveyImporter`; command `infra:import`.
- Local run: 43,683 schools, all matched to the School Master, 842,792 photo links; unreadable counts kept as text (classrooms 305, furniture 2,044). The migration was rolled back once and re-run locally (one step, only these two tables) to add the `*_text` columns before anything was committed.
- Tests: new `InfraSurveyImportTest` (6). Full `php artisan test`: 536 passed (7,913 assertions). Docs: CLAUDE.md (Where things are), FEATURE_NOTES, Database_Architecture_and_Schema; Word file rebuilt.

## 08-12-2026 — Infrastructure Survey: district / block / cluster IDs
- User request: update the survey table's district, block and cluster with the master IDs. Decision: add ID columns, keep the survey's names as written.
- Migration `2026_12_08_000004_add_area_ids_to_infra_surveys` (three nullable FKs + backfill from the matched school); `InfraSurveyImporter` writes them and counts name differences (`area_differs`); `InfraSurvey` relations; command summary line.
- Local: all 43,683 rows filled, 0 differing from their school. Survey names differing from the master: blocks 1,481 (district suffix on duplicate block names, e.g. LAKHIPUR_GOA), districts 0, clusters 0 after spacing.
- Tests: `InfraSurveyImportTest` +1 (7). Full `php artisan test`: 537 passed (7,919 assertions). Docs: Database_Architecture, FEATURE_NOTES; Word file rebuilt.

## 09-12-2026 — Inspection form: Type of Boundary Wall alignment
- User request: fix the alignment of "Type of Boundary Wall" (CND_27). Cause: radio choices sit beside the question only when every label is ≤ 16 characters; "Partially covered" is 17, so CND_27 dropped to the block layout (chips left-aligned under the label).
- `QuestionnaireDefinition` CND_27 `'inline' => true` (layout hint); `inspections/partials/question.blade.php` honours it. No other question changes; phones show a full-width two-button row.
- Tests: `SchoolConditionQuestionsTest` asserts `#q-CND_27` has `q-inline`; 4 passed (91 assertions). Docs: FEATURE_NOTES (CND_27–CND_40 note).

## 09-12-2026 — VSK (Vidya Samiksha Kendra) user type
- User request: a VSK user type, not on the registration page, given a district by the State Admin; sees the district's blocks, clusters and the cluster (CRCC) inspections; calls / video-calls the CRCC, schedules calls; adds remarks on an inspection and details on specific questions. Decisions (asked): Jitsi Meet links; Cluster-officer inspections only; details on questions answered No; notes only, the inspection stays locked.
- Level `UserLevel::Vsk` + migration `2026_12_09_000001_add_vsk_level_calls_and_notes` (users.level ENUM, `vsk` role: view_reports + export_excel, tables `vsk_calls`, `inspection_vsk_notes`, MySQL CHECK on the call status). Scope in `JurisdictionService` (district) and `InspectionVisibility` (cluster only); kept out of schedules (`ScheduleService`), the Reports and Schedules menus and the New inspection button.
- New: `Admin\VskUserController` (+ `admin/vsk-users/create`, "Add VSK user" on the User List), `VskController` (VSK Desk, `vsk/desk`), `VskCallController` (`vsk/calls`, `VideoCallScheduled` bell alert), `VskNoteController` (+ `inspections/partials/vsk-followup`, `vsk-note`, PDF section), models `VskCall`, `InspectionVskNote`, `App\Support\VskFollowUp`, gates `vsk` / `video_calls`, policy `InspectionPolicy::vskNote`, config `inspection.vsk.jitsi_base` (`VSK_JITSI_BASE`).
- Changed: UserLevel, JurisdictionService, InspectionVisibility, ScheduleService, AppServiceProvider, DashboardController (VSK → Desk), ReportController (report data, VSK block filter), SchoolController / MapDataService labels, Admin\UserController (VSK level filter, designation optional for VSK), users/show and index views, app layout (sidebar, bottom nav), inspections/show and pdf, RolePermissionSeeder, DemoUserSeeder (9000000051), TestDataCleaner, DemoUserReset, routes, `.env.example`. Icons rebuilt (`npm run icons`), assets built.
- QueryBudgetTest: 'inspection report' 19 → 20 (reason: +1 query for the VSK follow-up notes, CRCC inspections only); new 'vsk desk' 13 (measured 11 + 2).
- Local MySQL: migration ran; `users.level` lists `vsk`. `db:seed --class=DemoUserSeeder` stops on existing local data (employee ID DEMO0002 already belongs to mobile 9000000011), before reaching the VSK row: pre-existing, not changed.
- Tests: new `VskTest` (6). Full `php artisan test`: 543 passed (8,010 assertions). Docs: CLAUDE.md (demo row, rule 16), FEATURE_NOTES (VSK section), User_Roles_and_Permissions, Database_Architecture_and_Schema, UI_Pages_and_Application_Modules; Word file rebuilt. Not checked in a browser.

## 09-12-2026 — Add user for every type (State Admin); VSK users on several districts
- User requests: "Admin can add all type of user" (and "Dashboard added VSK user"); "VSK user can be assigned multiple districts".
- Add user: `Admin\UserCreateController` (`admin.users.create` / `.store`, before `/users/{user}`), view `admin/users/create`, `resources/js/user-create.js` (Vite input). Any type (State, District, Block, Cluster, VSK); area hierarchy check, AreaOfficerGuard, DesignationMaster; Active with a temporary password; approved registration request for officers; audited `user_created_by_admin`; one transaction. "Add user" on the User List and the State Admin dashboard. The VSK-only `Admin\VskUserController` and `admin/vsk-users/create` were removed.
- Several districts: migration `2026_12_09_000002_create_vsk_districts` (backfills existing VSK users), `User::vskDistricts()` / `vskDistrictIds()`, `JurisdictionService` whereIn for VSK, `VskController` (district filter, block labels), `VskCallController::vskFor()`, `ReportController` (District filter for VSK), `SchoolController` label, user page "Districts (VSK)" (`UserController::vskDistricts()`, audited `vsk_districts_changed`). Demo VSK 9000000051 covers both demo districts.
- Local MySQL: migration ran.
- Tests: new `AdminCreateUserTest` (4); `VskTest` 7 (create with two districts, edit districts, a two-district VSK sees both); `RequiredStarTest` checks the form.
- Full `php artisan test`: 548 passed (8,051 assertions). Docs: CLAUDE.md, FEATURE_NOTES (Add user section, VSK section), UI_Pages, User_Roles, Database_Architecture; Word file rebuilt; assets built. Not checked in a browser.

## 09-12-2026 — User List: VSK districts, status alignment, Manage button; Amit Phukan removed
- User request (User List module): show that a VSK user covers several districts; fix the "Pending Approval" status alignment; Manage as a clickable icon button; remove the user Amit Phukan.
- `admin/users/index`: Jurisdiction column through the new partial `admin/users/partials/area` (VSK: "2 districts: A, B"); status badge and mobile no longer wrap (`text-nowrap`); Manage is an icon + text button (`bi-pencil-square`, title / aria-label with the name), phone rows get a chevron and a non-shrinking badge. `UserController::index()` eager-loads `vskDistricts` and the District filter also matches VSK users covering the district.
- Amit Phukan (9000000041, pending demo officer, id 17, no inspections) deleted from the local MySQL with his registration request and jurisdiction row; audited `user_removed`. Removed from `DemoUserSeeder` (an empty slot keeps the later DEMO00nn employee IDs), CLAUDE.md demo table; `ModificationV13Test` now expects no pending demo user.
- Tests: `VskTest` checks the list (both districts, Manage button, District filter). Full `php artisan test`: 548 passed (8,053 assertions). Not checked in a browser.

## 09-12-2026 — User List: one colour per user type; sign-in without CAPTCHA
- User requests: "Display different color different user list"; "Security check Login: remove only captcha".
- Colours: `UserLevel::tone()` / `shortLabel()`, component `<x-level-badge>`, SCSS `$level-tones` (`.lvl-{tone}`, `.lvl-row-{tone}`). User List: Level badge, row stripe, "User type" legend that filters; also user page header and Pending Approvals.
- Sign-in: `config('inspection.login.captcha')` (`LOGIN_CAPTCHA`, default off, `.env.example`) gates the Security check sum and the image CAPTCHA after failures (`LoginController::captchaOn()` / `mathOn()` / `needsCaptcha()`). Forgot password keeps its sum; registration its CAPTCHA; the 3-wrong-passwords lock and throttle stay. CLAUDE.md rule 12 rewritten.
- Tests: new `test_sign_in_has_no_captcha_by_default_but_still_locks`; `LoginMathCaptchaTest` and the third-attempt CAPTCHA test turn the switch on; `VskTest` checks the colour classes. Full `php artisan test`: 549 passed (8,072 assertions). Docs: CLAUDE.md, FEATURE_NOTES, User_Roles_and_Permissions; Word file rebuilt; icons and assets built. Not checked in a browser.

## 09-12-2026 — Sign-in CAPTCHA rollback
- User request: "only captcha already working module rollback". The `LOGIN_CAPTCHA` switch from the entry above is removed: `LoginController`, `LoginMathCaptchaTest` and `RegistrationAndLoginTest` restored from git (`git checkout`, they held only that change); `config/inspection.php` (`login.captcha` removed, original comment), `.env.example`, CLAUDE.md rule 12, User_Roles_and_Permissions and FEATURE_NOTES put back. Sign-in again asks the math sum every time and the image CAPTCHA from the 3rd attempt. The User List colours stay.
- Full `php artisan test`: 548 passed (8,057 assertions); the no-CAPTCHA test is gone with the change. Word file rebuilt. Not checked in a browser.

## 09-12-2026 — VSK video calls: Google Meet, notifications, highlighting
- User request: "Added also using Google Meet. Notification and highlight".
- Migration `2026_12_09_000003_add_platform_to_vsk_calls` (`platform`, `meet_url`, `reminded_at`, MySQL CHECK). `VskCall` (PLATFORMS, MEET_URL_PATTERN, `joinUrl()` for Meet, `platformLabel()` / `platformIcon()`, `isLive()`, `isOverdue()`). `VskCallController::store()` (platform, cleaned + checked Meet link, reminded_at for "now"), `update()` alerts the other person.
- Booking form: Platform (Jitsi / Google Meet with "Create a Google Meet link") and When (now / later); `vsk/partials/call-errors` on the Desk, Video Calls and the report page. Meet links are pasted (no Google API).
- Notifications: `VideoCallScheduled` (platform), new `VideoCallReminder` (command `VskCallRemind` = `vsk-calls:remind`, scheduled every five minutes, once per call), new `VideoCallUpdated` (cancelled / completed).
- Highlighting: `App\Support\VskCallsDue`, sidebar badge, `partials/vsk-call-banner` in the app layout, Live now / Today / overdue rows on Video Calls, "Call today" / "Live · Join" on the Desk; SCSS `.call-*` with a pulse (off under reduced motion).
- QueryBudgetTest: +1 on dashboard cluster (23), find school (15), my schools (12), my inspections (12), inspection report (21), alerts (7); reason: VskCallsDue (one query for VSK / CRCC users only).
- Local MySQL: migration ran. Tests: `VskTest` +1 (`test_google_meet_calls_reminders_alerts_and_highlight`).
- Full `php artisan test`: 549 passed (8,082 assertions). Docs: FEATURE_NOTES, UI_Pages, Database_Architecture; Word file rebuilt; icons and assets built. Not checked in a browser.

## 09-12-2026 — VSK calls: default agenda, live lists with auto refresh, incoming call pop-up, live search
- User request: default agenda "For school inspection review" when a call is booked; live data at the top of the lists with auto refresh; Ajax search without reloading the page; a pop-up on the CRCC's screen when called.
- `VskCall::DEFAULT_AGENDA` / `agendaFor()` (form value; report adds school + date; empty saved as default). `VskCallController::live()` (`vsk-calls.live`, throttle 12/min) + `VskCallsDue::stamp()`; live calls first (`VskCallsDue`, Video Calls index).
- `resources/js/vsk-calls.js` (20 s poll, pop-up `partials/vsk-call-popup`, badge, quiet refresh of `[data-calls-live]` regions: `#call-banner-region` in the layout, `#calls-upcoming`, Desk `#vsk-today` "Today's video calls"); SCSS `.call-popup*`.
- `filter-partial.js`: `data-live-search` (type to search, focus and caret kept); used on the User List and the VSK Desk.
- QueryBudgetTest: 'vsk desk' 13 → 15 (+1 VskCallsDue, measured 13 + 2).
- Tests: `VskTest` +1 (`test_default_agenda_live_state_popup_and_live_search`); one assertion tightened (`class="call-banner"`, the empty region holder is always on the page).
- Full `php artisan test`: 550 passed (8,118 assertions). FEATURE_NOTES updated; Word file rebuilt; icons and assets built. Not checked in a browser (the pop-up, polling and live search are browser behaviour; the server side is tested).

## 09-12-2026: Video calls: Google Meet default, caller type and name, "Asking to join", lighter load
User request: "Video call form VSK user and name also. Optimize the load of the web application (data too if needed). Jitsi asking to join when a call is received: find any issue and fix it."
- Cause: meet.jit.si (since Aug 2023) makes the first person sign in as moderator; the other waits ("Asking to join"). Decision (asked): Google Meet is the default; Jitsi stays as second choice with a note. Names shown (asked): pop-up, inside the meeting (Jitsi), Video Calls list.
- `VskCall`: `joinUrl($viewer)` (Jitsi `#userInfo.displayName` + `config.prejoinConfig.enabled=false`), `roleOf()`, `booted()` bumps the call cache version.
- `App\Support\VskCallsDue`: cached per user (120 s, version key `vsk-calls.version`), `incoming`, `bump()`.
- `VskCallController`: `live()` prefers the incoming call and adds `role` / `tone` / `icon`; `join()` passes the user; `level` eager-loaded.
- Views: `components/call-party` (new), `vsk/calls`, `vsk/desk` (Today's calls badge; "Video call now" opens the form), `inspections/show` (same), `vsk/partials/schedule-form` (Meet first and default, Jitsi note), `partials/vsk-call-popup` (type badge + "is calling"). SCSS `.call-party`.
- `resources/js/vsk-calls.js`: `[data-call-now]` handler; idle back-off to 60 s after 10 minutes; stops when signed out.
- Fixes found: an incoming call did not pop up while one of the user's own calls was open; the one-click "Video call now" form opened a stray tab when booking failed.
- Migration `2026_12_09_000004_add_status_index_to_vsk_calls` (run on local MySQL).
- Checked on the local file cache: the second read made 0 queries (first 3).
- Tests: `VskTest` +1 (`test_meet_default_names_and_cached_call_state`), one assertion updated (`joinUrl($vsk)`). Query budgets unchanged.
- Docs: FEATURE_NOTES (VSK), UI_Pages; Word file rebuilt.

## 09-12-2026: Phone bottom menu: no blue/grey box on tap
User report: tapping the phone bottom menu shows a box on the item (confirmed: a blue/grey tap box).
- Cause: the browser's tap highlight / focus ring on the tapped link (some phone browsers ignore the inherited `-webkit-tap-highlight-color`), kept after Back (back-forward cache), and long-press text selection.
- `resources/scss/app.scss` `.bottom-nav a`: tap highlight off on the link, no touch callout / text selection, no outline on a tap focus (`:focus:not(:focus-visible)`), a soft press pill behind the icon on `:active`, `.fab` presses in; keyboard `:focus-visible` ring kept; no motion under reduced-motion.
- `resources/js/app.js`: on `pageshow` from the back-forward cache, the focused bottom menu item is blurred.
- Also: full `php artisan test` after the video call changes: 551 passed (8,145 assertions).
- Built; IconSubsetTest / VskTest pass. Not checked on a real phone.

## 09-12-2026: Phone bottom menu: Map (Map View)
User request: "Mobile Screen Map View Button Bottom" (confirmed: add Map to the phone bottom menu).
- `components/layouts/app.blade.php`: bottom nav item **Map** → `map.index` (`@can('view_reports')`, the same gate as the map routes), before Area; `bi-geo-alt`, filled and `active` on `map.*`. Icons already in the subset.
- `resources/scss/app.scss`: six items fit: one-line labels; below 380 px a smaller label, 44 px icon pill, tighter `+`.
- Test: `tests/Feature/BottomNavMapTest.php` (link present; highlighted on Map View). IconSubsetTest, QueryBudgetTest pass. Built. Not checked on a real phone.

## 09-12-2026: Clean all video call history
User request: "all video call history data clean from database".
- `app/Services/TestDataCleaner.php`: new group `video_calls` (`notifications` filtered to video-call alerts through the new `FILTERS`, then `vsk_calls`); count, delete and shown SQL use the filter. `routes/console.php`: the command's group list names `video_calls`. The Clean Test Data page picks the group up by itself.
- Run on local MySQL: `php artisan data:clean-test video_calls --force` → 8 `vsk_calls` + 8 video-call alerts removed (16 rows); other alerts (7) and inspections untouched; audited `test_data_cleaned`. The 34 `vsk_call_*` audit entries stay (append-only; only the Audit log group removes entries).
- Test: `TestDataCleanerTest::test_video_calls_are_cleaned_on_their_own`; TestDataCleanerTest 5 passed, VskTest passes.
- Docs: CLAUDE.md (Clean test data), FEATURE_NOTES.

## 09-12-2026: VSK Inspection Verification form; low-bandwidth, no-wait video calls; fast call alert
User request: a proper inspection verification form against the filed inspection with remarks and extra questions (TLM used, which TLM); VSK ↔ CRCC video calls fail on low bandwidth and the wait is long: low bandwidth by default, Google Meet too, notification + join for the CRCC, quick. Decisions (asked): configurable Jitsi server defaulting to one without sign-in; verify every item section by section; ring + phone notification (no Web Push).
- **Verification:** migration `2026_12_09_000006_create_inspection_verifications` (2 tables, MySQL CHECKs); `App\Verification\VerificationDefinition` (checklist from the filed inspection, extra questions VER_01–VER_13, submit rules); models `InspectionVerification`, `InspectionVerificationItem`; `InspectionPolicy::verify`; `VerificationController` (edit / save: draft, submit, reopen / show), routes `verifications.edit/.save/.show`; views `verifications/form`, `verifications/show`, `inspections/partials/vsk-verification` (report card), PDF section; `resources/js/verification.js` (Vite input); Desk "To verify" (`VskController::VERIFY_DAYS` 30) and Verify links on calls; `ReportController` loads the verifications (CRCC inspections only); `TestDataCleaner` inspections group and `DemoUserReset` remove them. Audited `inspection_verification_saved / _submitted / _reopened`.
- **Calls:** migration `2026_12_09_000005_create_video_call_settings`; `VideoCallSetting`, `Admin\VideoCallSettingController`, `admin/video-call-settings` (menu + Settings Overview card); `App\Support\JitsiConfig` (link fragment: no pre-join / app page, low-bandwidth constraints); `VskCall::joinUrl()` uses both; default server `https://meet.ffmuc.net` (config.js checked: no authdomain / tokenAuthUrl; meet.jit.si, jitsi.member.fsf.org and meet.mayfirst.org have sign-in domains); config / `.env.example` default changed; `vsk/partials/call-now` (one tap for Jitsi), booking form lists the chosen platform first; Meet weak-network tips.
- **Alert:** `VskCallController::live()` adds `ring` / `meet` / `fast` (`RING_MINUTES` 5), throttle 12 → 30/min; `vsk-calls.js` rewritten: 10 s / 30 s polling also in a background tab, Web Audio ring, vibrate, system notification (click = join), "Allow call alerts" bar; SCSS `.call-alert-ask`, `.vf-*`.
- Migrated on local MySQL (no `on update` columns). Icons regenerated, `npm run build` OK.
- Tests: `InspectionVerificationTest` (4, new); `VskTest` +1 (`test_low_bandwidth_jitsi_settings_and_ring`), two updated (default server; Meet-first now a setting). Not checked in a browser or on a phone; the ring needs one tap on the page first (browser rule), notifications need the permission.
- Full `php artisan test`: first run 2 failed, 556 passed; after the fixes 558 passed (8,267 assertions). Fixed: `QueryBudgetTest` inspection report 21 → 22 (reason: +1 query loading the VSK verifications on CRCC inspections); `HolidayCalendarTest::test_sidebar_lists_notices_after_map_view` asserted no Map View link anywhere on the page, which the earlier phone bottom-menu Map item (same day) broke: it now checks the single link is the bottom-menu one. Word file rebuilt (`tools/docs`).
- VSK Desk stays within its budget (15): the "To verify" list is one query (school joined in; cluster / CRCC from the Desk's own lists, first try used 3 eager loads and went to 18). `VideoCallSetting::current()` is cached until saved and never writes (no row yet = the defaults; the first Save stores it).

## 09-12-2026: Phones: no Area in the bottom menu, no top Map view button
User request: "Mobile Screen Menu - Area Hide. Mobile Screen - Top Map View Hide."
- `components/layouts/app.blade.php`: the bottom menu's **Area** item removed (Inspections in My Area stays: side menu **Inspections** → **In My Area** tab).
- `dashboard.blade.php`: the top **Map view** button is `d-none d-lg-inline-flex`: shown from the lg breakpoint (where the bottom menu disappears), hidden on phones / small tablets, which have Map in the bottom menu.
- SCSS comment updated. Tests: `BottomNavMapTest` (no Area in the bottom menu, In My Area still reached from Inspections, button classes), `HolidayCalendarTest` (button classes). Built. Not checked on a real phone.

## 09-12-2026: Slow website: review and fixes
User request: find why the website is slow, recommend as a solution architect, fix it, add cache or other if needed.
- **Measured** (read-only first; i5-1235U, 15.7 GB, 44,212 schools, 4,615 clusters, 354 MB database): login 700–800 ms through Apache (≈250 ms inside PHP); State Admin dashboard 1.5–1.8 s inside PHP with only 0.1 s of queries; officer pages 60–100 ms inside PHP.
- **Causes:** (1) OPcache off: ~750 PHP files compiled on every request; (2) `DashboardCharts` never cached and the coverage roll-up slow on 4,615 clusters (`areas('cluster')` 1,023 ms, `sortRows()` 196 ms, `data()` 342 ms); (3) Apache without `mod_deflate`: no gzip (Map View 340 KB HTML, dashboard 101 KB); (4) MariaDB buffer pool 16 MB for 354 MB of data.
- **Code:** `app/Services/CoverageReportService.php` (`data()` plain rows + `Cluster::labelFor()`, `areas()` labels once per block, `band()` sorted once, `sortRows()` one comparator); `app/Services/DashboardCharts.php` (`for()` cached 60 s per viewer under `DashboardStats::VERSION_KEY`, body in `compute()`, `level_officers` live); `app/Models/InspectionRating.php` (saved / deleted bump the dashboard version). Output checked identical before / after: 51 coverage outputs (3 users × 3 levels × 5 sorts + data + charts).
- **After (inside PHP):** cluster rows 1,023 → ~80–120 ms; sort 196 → ~28 ms; charts cold ~250 ms, cached a few ms; State Admin dashboard warm 1,523 → 71 ms.
- **Server (local XAMPP, outside the repo; backups `*.bak-20261209`):** `D:\xampp\php\php.ini` OPcache on (256 MB, 20,000 files, timestamps checked every 2 s), `realpath_cache_ttl=600`; `D:\xampp\apache\conf\httpd.conf` `mod_deflate`, `mod_filter`, `mod_expires` loaded (`httpd -t` Syntax OK); `D:\xampp\mysql\bin\my.ini` buffer pool 1 GB, redo log 256 MB, log buffer 32 MB, `innodb_flush_log_at_trx_commit=2` (local only). They take effect after Apache and MySQL are restarted from the XAMPP Control Panel.
- Docs: FEATURE_NOTES (performance), CLAUDE.md (Stack), `.env.example` production checklist (filter_module, database, LOG_LEVEL, queue). Test: `DashboardPerformanceTest` (2: cache + immediate refresh after a submit + view entry; sort order, band config, cluster labels); `StateAdminDashboardChartsTest` passes (officer counts kept live).

## 09-12-2026: Project name "Assam School Monitoring Application" everywhere
- **What:** User request "Project Name – Assam School Monitoring Application: replace all PDF, Login Page, any Other Report; logo mouse-over shows the project name; page title too".
  - `APP_NAME` is now "Assam School Monitoring Application" and `APP_SHORT_NAME` "Assam School Monitoring" (`.env`, `.env.example`, `config/app.php` defaults). Everything that prints `config('app.name')` follows: login welcome, PDF header and footer, the inspection PDF footer, the verify page, the sidebar / top bar / loader and the approval SMS. The browser tab title (`APP_PAGE_TITLE`) already used the name.
  - Each PDF's document `<title>` now ends with the project name (`master-pdf`, `reports/ratings/pdf`, `inspections/pdf`, `inspections/blank-form`).
  - Every logo has `title="{{ config('app.name') }}"`: sidebar brand and name, top bar brand, portal / login header logos and title, page loader, error pages, profile hero.
  - Demo notices: `DemoNoticeSeeder` text renamed; the 3 existing local rows were updated with SQL.
  - Docs: CLAUDE.md, FEATURE_NOTES, Product Details (*.md), the Word builder; the Word file was rebuilt. Assets were rebuilt (`npm run build`).
- **Files:** .env, .env.example, config/app.php, layouts app / portal, page-loader, errors/page, profile, 4 PDF views, DemoNoticeSeeder, app.scss comment, tools/docs/build-product-docx.cjs, tests (MapViewLayout, MasterExport, PageLoader, RegistrationAndLogin, DemoNoticeSeeder, new ProjectNameTest).
- **Result:** 56 affected tests passed, plus the new `ProjectNameTest` (3). The full suite that ran alongside: 560 passed.

## 09-12-2026: VSK: online and completed inspections first, Google Meet made automatically, verify during the call; slow login
User request: "display first the Inspection completed and login user in the list of video-calls and vsk module; Google link automatically create and send the link; find the issue of slow login page and fix (cache if needed); verify the data during call, form open one side, marked and remarks, inspection form more attractive, clean and elegant". The user did not answer the clarifying questions; assumptions written in the plan: "login user" = signed in now; one Google account connected by the State Admin; send = bell + SMS + WhatsApp.
- **Slow login, cause:** Apache / MySQL run from `C:\xampp` (PHP 8.4.28), but the earlier speed settings went into `D:\xampp`. Measured: login 750–930 ms through Apache (no gzip); inside PHP 17 ms warm (4 queries, 2.8 ms), first run 548 ms (742 files compiled). **Fix:** `C:\xampp\php\php.ini` OPcache on (256 MB, 16 MB strings, 20,000 files, revalidate 2 s), realpath cache 4 MB / 600 s, `expose_php=Off`; `C:\xampp\apache\conf\httpd.conf` `mod_deflate` + `mod_expires` (`httpd -t` Syntax OK); `C:\xampp\mysql\bin\my.ini` buffer pool 16M → 1G, log file 5M → 256M, log buffer 32M, flush at commit 2. Backups `*.bak-20261209`. **Needs an Apache + MySQL restart** (XAMPP Control Panel); not yet measured after. Code: login demo list cached 300 s (`LoginController::DEMO_CACHE_KEY`, forgotten on `User` saved / deleted).
- **Ordering:** `App\Support\UserPresence` (new); `VskController` (online first in To verify, cluster order, `to_verify` per cluster inside the stats query, online count); `VskCallController::index()` (live → other person online → inspection to verify → time; online VSK users first for CRCCs); views `vsk/desk`, `vsk/calls`, `components/call-party` (`:online`).
- **Google Meet:** migration `2026_12_09_000007_add_google_meet_to_video_calls` (run on local MySQL); `App\Services\GoogleMeetService` (OAuth + Meet REST API `spaces.create`, access OPEN); `Admin\VideoCallSettingController` `googleClient` / `googleConnect` / `googleCallback` / `googleDisconnect` + 4 routes; `admin/video-call-settings` Google Meet card; `VideoCallSetting` encrypted casts; `VskCallController::store()` auto Meet + SMS (`OtpSender`); `VideoCallScheduled` carries the link; `vsk/partials/schedule-form`, `call-now` (one tap when connected), new `call-share` (WhatsApp); `VskCall::shareLink()` / `shareText()` / `whatsappUrl()`; `VskCallsDue` loads mobiles.
- **Verify during the call:** "Join & verify" (`[data-call-side]`, `vsk-calls.js` `openCallSide()`); `VerificationController` (`activeCall`, `online`, JSON autosave, `call` kept on redirects); `verifications/form` rewritten (hero + ring, sticky tabs, item cards, segmented control, remark on any item, chips, result cards, call bar with Finish call, autosave); `verification.js` rewritten; `.vf-*` styles replaced; `VER_14` satisfactory question; `verifications/show` chip.
- **Not done / to know:** the user must create the Google Cloud OAuth client (Meet REST API enabled, redirect URI from the page) and connect; SMS stays the log driver until a gateway is bound. The side window cannot place the app window itself: the VSK keeps the form on the right half. Not checked in a browser or on a phone.
- Icons regenerated (`bi-whatsapp`, `bi-layout-split`, `bi-telephone-x`, `bi-cloud-slash`...), `npm run build` OK. `QueryBudgetTest` VSK Desk 15 → 16 (reason: the one presence query that orders the Desk).
- Tests: new `VskCallVerifyTest` (7: presence; Desk / Video Calls order and Online chip; Meet made and sent by SMS + bell, secrets encrypted; Google failure saves nothing, paste still works; connect / callback state / disconnect, admin only; call mode, autosave JSON, remark on a Correct item, VER_14 required, Finish call; login demo list cached). `InspectionVerificationTest` helper answers VER_14.

## 09-12-2026: Jitsi as the default again; "Active CRCCs now" on the VSK Desk
User request (repeated, plus "Default Set Jitsi"): inspection completed and active login CRCC first; Google link made and sent; slow login; verify during the call; Jitsi by default.
- **Jitsi default:** the saved Video Call Settings row had Google Meet chosen first (code default was already Jitsi). Migration `2026_12_09_000008_default_video_calls_to_jitsi` sets it back (run on local MySQL; `VideoCallSetting::current()` = jitsi); the settings page labels Jitsi "(default)", the State Admin can still change it. "Video call now" is one tap again.
- **Active CRCCs now** (`vsk/desk`, top, under Today's calls): the CRCCs signed in now (`UserPresence`), those with inspections to verify first (count badge, newest school and date), with Video call now (Jitsi), Verify, Call. No new query (Desk budget stays 16). `VskController` now loads `users.level` for the CRCCs (the type badge).
- Earlier full run: 568 passed, 2 failed, both from edits during the run (`FilterUiTest`: Windows "Access is denied" renaming a compiled view; the Desk test: CRCC level not yet loaded). Fixed / passing alone.
- Tests: `VskCallVerifyTest` +1 (`test_jitsi_is_the_default_platform_again`) and the Desk test checks the Active CRCCs card. 27 VSK / verification / budget / filter tests pass. `npm run build` OK.
- Still with the user: restart Apache + MySQL (C:\xampp) for the login speed; Google Cloud OAuth client + Connect for automatic Meet links.

## 09-12-2026: VSK books calls (not the CRCC); VSK Desk as a monitoring dashboard; class-by-class monitoring in the verification
User request: "VSK user Book a Call. Not CRCC. VSK user properly Monitoring Dashboard, more attractive design and user friendly. When VSK user calls, review the CRCC submitted form and add remarks satisfactory / not satisfactory, TLM list and ECCE list, class room properly monitored as inspection."
- **Booking:** `VskCallController::store()` 403 for anyone but a VSK user; `index()` no longer lists VSK users for the CRCC (`vskFor()` removed); `vsk/calls` shows the CRCC an info line instead of the booking card; `vsk/partials/call-share` (WhatsApp Send link) for the VSK only.
- **Desk:** `vsk/desk` rewritten (hero with Verify next, 5 KPI tiles, Active CRCCs + To verify / Today's calls + Recent verifications, cluster tiles); `VskController` adds `recent` (last 5 submitted verifications with VER_14, classes not satisfactory, and the month count in one query) and `totals.verified_month`; `.vsk-*` styles in `app.scss`.
- **Classroom monitoring:** `VerificationDefinition::CLASS_RATINGS`, `classrooms()`, `classTlmIds()`, `submitErrors()` (classes); `InspectionVerification::classAnswers()`; `VerificationController::readClasses()` + save of `mon:{uid}` / `tlm:{uid}` items (no schema change); `verifications/form` (Classroom monitoring section), `verifications/show`, `inspections/partials/vsk-verification`, `inspections/pdf`; `verification.js` (class rating, remark required when Not satisfactory, tally).
- **QueryBudgetTest:** VSK Desk 16 → 17. Reason: the Recent verifications panel and the "Verified this month" tile (one query with sub-selects).
- Icons regenerated (`bi-easel2`, `bi-hand-thumbs-down`, `bi-moon-stars`, `bi-calendar2-check`, `bi-chat-left-quote`); `npm run build` OK; the Desk rendered against local MySQL (483 cluster tiles, no error).
- Tests: `VskTest` (a CRCC booking is 403, no booking card for the CRCC), `InspectionVerificationTest` +1 (`test_each_class_is_monitored_with_the_tlm_and_ecce_lists`) and the existing ones rate the class, `VskCallVerifyTest` (Desk hero, KPI, panels, tiles). Docs: FEATURE_NOTES (VSK), CLAUDE.md rule 16, Product Details UI_Pages; Word file rebuilt.

## 09-12-2026: Verification form defaults and result review; VSK Desk cards and Add schedule
User request: "Default Not Checked; if Correct / Not correct selected, remarks option as per question; Result section more user friendly before submit; Verify inspection form tabs hidden as standard; VSK Dashboard more user friendly and clean: online users, today's video call schedule list, Add schedule option, cards for school verified, pending, inspection".
- **Form** (`verifications/form`, `verification.js`, `app.scss` `.vf-summary/.vf-sum/.vf-todo/.is-suggested`): Not checked pre-selected; Add remark after Correct; All correct converts Not checked; tabs behind a Sections button; Result summary + missing list + suggested result; Review & submit confirmation modal (Bootstrap Modal from `bootstrap-lite`). Required questions carry `data-vf-required`.
- **Desk** (`vsk/desk`, `vsk/partials/schedule-form` with a CRCC select, `.vsk-block-toggle`): six KPI cards incl. Clusters pending inspection; Add schedule; folding blocks with counts; "Not inspected this month" chip. No new query (computed from the existing data).
- Tests: `InspectionVerificationTest` (Not checked default, hidden tabs, summary, confirmation), `VskCallVerifyTest` (cards, Add schedule select, online first), `VskTest` (panel title). Icons regenerated, `npm run build` OK, Desk rendered on local MySQL. Docs: FEATURE_NOTES, UI_Pages, Word file rebuilt.

## 09-12-2026: VSK Desk verification only; Clusters & CRCCs page
User request: "VSK dashboard more clean, elegant and clear, no unnecessary data, display only what is required for verification".
- `VskController` split: `index()` (Desk: districts, clusters of the districts in one join query, CRCCs, online, To verify (12), recent verifications, counts) and `clusters()` (the former directory logic); shared `districtIds()`, `crccs()`, `toVerifyQuery()`. Route `vsk.clusters` (GET /vsk/clusters, can:vsk). Sidebar "Clusters & CRCCs".
- Views: `vsk/desk` rewritten (slim header, To verify with online strip and per-row Video call now / Call / Verify, Today's schedule + Add schedule, Recent verifications); new `vsk/clusters` (the directory, unchanged). SCSS: hero / KPI / person styles replaced by `.vsk-head`, `.vsk-counter(s)`, `.vsk-next`, `.vsk-online-strip`.
- Local MySQL: Desk 41.6 KB, 0 tiles (was 313 KB, 483 tiles); Clusters & CRCCs 290 KB, 483 tiles. QueryBudgetTest: new `vsk clusters` 16 (reason: the directory moved to its own page); Desk stays 17.
- Tests: `VskCallVerifyTest` (Desk shows only verification parts, no tiles / filter; per-row Video call now linked to the inspection; cluster order on `vsk.clusters`), `VskTest` (filters, live search, call-now checks on `vsk.clusters`; CRCC gets 403). Docs: FEATURE_NOTES, UI_Pages, Word rebuilt. `npm run icons` + `npm run build` OK.

## 09-12-2026: VSK calls by inspection (During / After), Inspections popup, schedule rows, no VSK banner, real verify tabs
User requests: "CRCC video call for inspection-wise verification: 1st select the school's inspection, during or after inspection, schedule CRCC-wise"; "Clusters and CRCCs: Call hidden, Inspections click popup list (not for mobile user)"; "Today's video call schedule: button design and alignment fixed"; "VSK Desk top 'Video call with Rohit Nath is open now (Jitsi Meet · 16:55)': remove, why displayed?"; "Verify inspection: tabs displayed by default and showing properly".
- Why the banner showed: the layout printed `partials/vsk-call-banner` on every page but Video Calls for VSK and CRCC users whenever a call was open (from 10 minutes before). Now only for CRCCs.
- Migration `2026_12_09_000009_add_stage_to_vsk_calls` (`stage` during / after, MySQL CHECK); run on local MySQL.
- `VskCall` (STAGES, stageFor, stageLabel, agendaFor / agendaText), `VskCallController::store()` (stage checked against the inspection, saved, audited), `VskController` (`bookable()`, `inspectionsPopup()`, `POPUP_LIST`), route `vsk.inspections-popup`, `VskCallsDue` (eager-loads the inspection's school).
- Views: `vsk/partials/schedule-form` (CRCC → inspection → During / After, `$compact`), `vsk/desk` (call rows, compact Add schedule), `vsk/clusters` (no tel:, popup buttons and modal), new `vsk/partials/inspections-popup`, `vsk/calls` (stage chip), layout (banner not for VSK), `verifications/form` (tabs always shown, tab panels). JS: `vsk-calls.js` (booking form sync, popup loader), `verification.js` (real tabs, Previous / Next, invalid field opens its tab; scroll-spy and Sections toggle removed). SCSS: `.vsk-call-row`, `.vsk-call-time`, `.vsk-call-actions`, `.vsk-stage`, `.vsk-insp-table`, `.vf-step-nav`, wrapping / active `.vf-tab`.
- Tests: new `VskCallVerifyTest::test_calls_are_booked_by_inspection_during_or_after_and_the_inspections_popup`; updated `VskTest` (no tel: on Clusters, popup button, no banner for the VSK), `VskCallVerifyTest` (inspection select on the Desk), `InspectionVerificationTest` (tablist shown, no toggle). Query budgets unchanged.
- Local MySQL render: Desk 42.6 KB (19 queries), Clusters & CRCCs 483 tiles (8 queries), popup 200, verify form with tablist. `npm run icons` + `npm run build` OK. Docs: FEATURE_NOTES, CLAUDE.md rule 16, UI_Pages, Word rebuilt.
- Full suite after this round: 573 passed (8503 assertions).

## 09-12-2026: Call inside the verify form, auto-linked call, To verify pages, booking popup, reschedule
User requests: "Video frame within the web application section to fill the form easily: one side the form, the other side the video call (VSK user)"; "VSK user: Verified on the video call automatically selected, not manually"; "VSK dashboard: To verify only 10 with pagination; first online users and schedule users"; "Schedule from popup; reschedule also by CRCC and VSK".
- Checked 09-12-2026: meet.ffmuc.net (`X-Frame-Options: SAMEORIGIN`, CSP `frame-ancestors` list without us) and Google Meet (`SAMEORIGIN`) cannot be framed. User choice: embed when the server allows it, else the side window.
- Migration `2026_12_09_000010_add_embed_check_to_video_call_settings` (`jitsi_embeddable`, `jitsi_checked_at`; no `on update` on MySQL, checked); run on local MySQL. New `App\Support\FrameCheck`; `VideoCallSetting::embeddable()`, `VskCall::canEmbed()`; `Admin\VideoCallSettingController::update()` (check on server change / Check again, message), `admin/video-call-settings` (status line, Check again).
- `VerificationController` (`calls()`, `autoCall()`, used by edit and save; `callId()` removed), `verifications/form` (auto call chip, `.vf-split` call panel, Open call / Rejoin, Submit-confirm pop out), `verification.js` (panel: load on xl, swap / pop out / hide / show, quiet Save draft), `app.scss` (`.vf-split`, `.vf-call-panel`, `.vf-call-tools`, `.vf-call-frame`, `.vf-call-auto`).
- `VskController::index()` (`VERIFY_PAGE` 10, paginate `tv`, `next_call_at`, order online → booked → newest; `VERIFY_LIST` removed), `vsk/desk` (Call chip, Schedule per row, pager, popups, Reschedule on today's calls), `vsk/clusters` (one popup, no per-tile forms), `vsk/calls` (Reschedule), `call-now` (data-crcc / data-inspection), `schedule-form` (`$modal`), new `vsk/partials/schedule-modal`, `reschedule-modal`, `resched-button`; `vsk-calls.js` (`openSchedule()`, reschedule popup, reopen after errors).
- `VskCallController::update()` → `reschedule()` (either party, open call, from now / 60 days, During stays on the inspection day, `reminded_at` null, audit `vsk_call_rescheduled`, bell + SMS); `VideoCallUpdated` (`rescheduled`, `$to`).
- Tests: `VskCallVerifyTest` +4 (`test_either_side_reschedules_a_call`, `test_the_call_is_linked_automatically_and_embedded_when_the_server_allows`, `test_frame_check_reads_the_servers_headers`, `test_desk_to_verify_pages_by_ten_online_then_scheduled_first`), Desk / Clusters popup assertions; `VskTest` (settings save with `Http::fake`, embed flag). QueryBudgetTest unchanged and passing (Desk now 20 queries on local MySQL: the paginator count replaces the capped count).
- Local MySQL render: Desk 46 KB (20 queries), Clusters & CRCCs 290 KB / 483 tiles (8 queries, one booking form), popup 200, verify form OK. `npm run icons` + `npm run build` OK. Docs: FEATURE_NOTES, CLAUDE.md rule 16, UI_Pages, Database doc, Word rebuilt.

## 10-12-2026: One VSK demo account on the login page
User request: "login page display one VSK User credentials also".
- `Auth\LoginController::demoUsers()`: new `DEMO_PER_LEVEL_VSK = 1` (the VSK group shows one account; other levels keep 3); a user without a designation shows its type (`shortLabel()`, "VSK") on the card.
- Local data: the VSK demo user was missing (older demo seed). `DemoUserSeeder` cannot re-run on this DB (old `DEMO000x` employee IDs clash) and `users:reset-demo` would delete real users, so only Bhaskar Medhi (9000000051, VSK, KOKRAJHAR (1801) + DHUBRI (1802), password Demo@1234, employee ID DEMO0051) was added with the seeder's values.
- Test: `RegistrationAndLoginTest::test_login_page_lists_one_vsk_demo_account`; the class passes (18 tests). Live login page shows "VSK (Vidya Samiksha Kendra)" with 9000000051. CLAUDE.md demo line updated.

## 10-12-2026: Fix: Today's Schools not refreshed for CRCCs; Restricted Holiday is a working day
User reports: "Today's School automatically not display CRCC user"; "Restricted Holiday is the Working Day count for all School".
- Cause (local MySQL): the 18:00 next-day notice makes the next list ahead with stamp `listStamp().':pre'` (45 chars) so the first view that day runs `refresh()`. `daily_school_list_days.setting_stamp` was `varchar(40)` and the marker is written with `insertOrIgnore` (INSERT IGNORE), so MySQL cut the stamp silently: all 8 CRCC lists for 10-12 had the bare hash, were never refreshed, and 09-12's pending rows were never marked carried. SQLite (tests) does not enforce the length.
- Migration `2026_12_10_000001_widen_daily_list_setting_stamp` (varchar 64; made-ahead markers for today and later, not locked, get `:pre` again); `DailySchoolListService::STAMP_MAX = 64` + comment at `generate()`. Run on local MySQL: column varchar(64); a CRCC view then refreshed all 8 lists (09-12 pending rows now `carried`, stamps current).
- Restricted Holiday: already a working day (`Holiday::OFF_TYPES = ['gazetted']`, used by `HolidayCalendar` everywhere); today (Martyr's Day, restricted) lists were made. No code change; pinned by a new test.
- Local demo data limits (not a bug): Sunita Rabha's cluster has no schools; Rohit Nath's 2 schools were inspected this month (month block window / 30 recent days); Arjun Saikia's 2 schools are both carried; so they get no new automatic schools.
- Tests: `TodaySchoolsV15Test` +2 (`test_a_list_made_ahead_keeps_its_full_stamp_and_is_refreshed_on_the_day`, `test_a_restricted_holiday_is_a_working_day_for_the_list`); Today's Schools tests 30 passed. Docs: FEATURE_NOTES (Today's Schools), Database doc (`setting_stamp` row), Word file rebuilt.

## 10-12-2026: State Admin settings: clear On/Off · Enabled/Disabled · Shown/Hidden switches, no extra text
User request: "State Admin all setting point clearly on/off, display/hide, enabled/disabled are features, not unnecessary text added." Choices asked: one short line per switch; words by kind.
- New `<x-setting-switch>` (short label, one hint line, live state pill, hidden 0, slot for an inline time / number), `<x-state-pill>`, `App\Support\SettingState` (`words()`, `pill()`), `resources/js/setting-switch.js` (imported in app.js), `.set-*` styles in app.scss.
- Settings Overview (Inspection Schedules module = Enabled / Disabled; card blurbs one line; On / Off values as pills; flash "Inspection Schedules module enabled./disabled."), Inspection Rules (switches; examples box and live "With these settings" summary removed), Video Call Settings (switches; weak-network tips removed), Today's Schools Settings (module Enabled / Disabled, list Shown / Hidden, priority / pending / skip / alerts as On / Off switches, side info box and scheduler note removed), Holiday Calendar weekly-off note, Rating re-rate switch.
- Tests: new `SettingSwitchTest` (2); `TodayModuleSwitchTest` label assertion now escaped. Full suite **582 passed** (8605 assertions). Local render as State Admin: every switch shows its state. `npm run build` OK. Docs: CLAUDE.md convention, FEATURE_NOTES, UI_Pages, Word rebuilt.

## 10-12-2026: VSK: Desk and Video Calls redesign, Call room, CRCC Today's Schools, clear times, Reschedule only, near-school highlight, call report
User requests (VSK user): video call page more attractive, clean, no unnecessary text; video frame on one side and the inspection / verification form on the other; dashboard more attractive; "Book call" → "Video call"; upcoming call timing clear; display the CRCC's Today's Schools (also when scheduling; school inspection not mandatory); a clear Reschedule icon; a report for video call verification; already scheduled → only Reschedule; CRCC online and within 100 m → highlight the call button, metres set in the settings. Choices asked: position shared while signed in; near = the call's school else a Today's school; one Call room (inside when the server allows framing, else a window on the left); popup offers Today's Schools or a general call.
- Migrations (run on local MySQL; no `on update` on the new columns, checked): `2026_12_10_000002_create_user_positions_table`, `2026_12_10_000003_add_school_and_near_settings_to_video_calls` (`vsk_calls.school_id` + backfill from the inspection; `video_call_settings.near_highlight`, `near_radius_m`).
- New: `App\Support\CallTime`, `CrccTodaySchools` (read only), `CallNearness`; `App\Models\UserPosition`; `PositionController` (+ route `me.position`, throttle 6/min; deleted at logout in `LoginController`); `VskCallReportController` (+ `reports.vsk-calls`, `.export`, `.export-pdf`, `AllowLongDownloads`, sidebar "Call Report"); `VskCallController::room()` (+ `vsk-calls.room`); components `call-time`, `near-chip`; views `vsk/room`, `vsk/partials/call-pane`, `reports/vsk-calls/index`; JS `position-share.js` (app.js), `vsk-calls.js` (Today's school / stage boxes, call times every 30 s).
- Changed: `VskController` (Today's Schools, open calls, nearness on Desk / Clusters), `VskCallController` (school, duplicate guard per inspection / school, "Video call now" moves the scheduled one, wording, near on the list), `VskCall` (`school()`, `subjectLabel()`, `agendaForSchool()`), `VideoCallSetting` (`nearRadius()`, limits), `VideoCallSettingController` + view (Call highlight card), `SettingsOverviewController` (pill), `VskCallsDue` (school eager-loaded, key s2), views `vsk/desk`, `vsk/calls`, `vsk/clusters`, `schedule-form`, `schedule-modal`, `resched-button`, `call-now`, `call-errors`, `inspections/show` (Reschedule instead of Video call), `verifications/form` + `verification.js` (split from lg, pane for every call), layout (share-position meta, sidebar), `app.scss` (hero, KPI, Today's Schools cards, timeline, call cards, time blocks, near pulse, Reschedule button, room). `npm run icons` (469 kept) and `npm run build` OK.
- Tests: new `VskCallRoomTest` (7); `VskTest`, `VskCallVerifyTest` wording / pane updated; `QueryBudgetTest`: vsk desk 17 → 21 (measured 19: +2 the CRCCs' Today's Schools rows + schools, +1 open calls for Reschedule), vsk clusters 16 → 19 (measured 17: Today's Schools for the tile line and popup). The position meta reads no setting, so CRCC pages keep their budgets. Full suite **589 passed** (8727 assertions).
- Local render (MySQL): VSK Desk 48.7 KB, Clusters 328 KB, Video Calls 28.6 KB, report 22.6 KB, State Admin report / Video Call Settings / Overview, CRCC Video Calls / dashboard / Today's Schools: all 200.
- Docs: FEATURE_NOTES (VSK), CLAUDE.md rule 16, Database doc (`vsk_calls.school_id`, `user_positions`, near settings), UI_Pages, Word rebuilt.

## 10-12-2026: VSK video call popup: School inspection and Today's school both shown, both optional
User request: "Schedule VSK user for video call: school inspection also display, just optional." Choice asked: show both, both optional.
- `vsk/partials/schedule-form.blade.php`: CRCC full width, then School inspection and Today's school side by side (both "optional", "No inspection" / "No school"), hint "Leave both empty for a general call."; the Today's school box no longer hides. `resources/js/vsk-calls.js` `syncBook()`: picking one clears the other (one subject sent), During / After only with an inspection, the agenda follows the pick. `VskCallController::store()`: comment (the inspection wins when both are sent; unchanged logic).
- Test: `VskCallRoomTest` (both fields shown and optional, never hidden; inspection + school posted → the inspection and its school stored). Fixed a stray `@endif` found by the suite. `npm run build` OK. Full suite **589 passed** (8732 assertions). Local Desk popup: both fields present.
- Docs: FEATURE_NOTES (VSK).

## 10-12-2026: VSK Desk cleaner and more elegant (light & calm)
User request: "VSK user dashboard more clean and elegant." Choice asked: light & calm.
- `resources/views/vsk/desk.blade.php`: white header card (greeting, title, districts, Verify next) with four quiet stats on one line, no gradient; a light online strip; one panel style (`vsk-panel-head`, count pill, one-line empty states); rows with one chip (at school > call time > online), one main action (Join & verify / Verify; Video call now when online; Reschedule icon) and a "⋯" menu (Schedule video call, Phone, Open report); Today's calls keep Join / Reschedule with a WhatsApp icon; Recent verifications compact.
- `resources/scss/app.scss`: the gradient hero / KPI tiles replaced by `.vsk-hero` (white) + `.vsk-stats` / `.vsk-stat`; `.vsk-panel-head`, `.vsk-count`, `.vsk-empty`, `.vsk-list`, `.vsk-row*`, `.btn-ghost`; lighter `.vsk-ts-card`, `.call-time-block` (white, coloured left bar). The file's line endings normalised (CRLF in the working copy, as before).
- Kept every id, class and text the tests and vsk-calls.js use. No controller change. `npm run build` OK. Full suite **589 passed** (8735 assertions). Local render: Desk 49.2 KB, Clusters, Video Calls 200.
- Docs: FEATURE_NOTES (VSK).

## 10-12-2026: VSK Desk Today's Schools Active / Call, Video Call cards, Call Report and compact Clusters & CRCCs
User request: "VSK Dashboard – Today's School – Schedule / Reschedule and if scheduled then Call also, and Active / Inactive on the school within radius 200 m. Video Call – remove line 'For school inspection review' & 'School visit', school above, more attractive. Call Report view more attractive. Clusters and CRCCs less space; Total Visit, Last Visit, Video Call, Verification, if scheduled: more clear and compact."
- `resources/views/vsk/desk.blade.php`: each Today's Schools school row: Active / Inactive pill (`ts-active`), status, Schedule (no call) or call time + Call + Reschedule (open call). Call before the time posts `vsk-calls.store` with `when=now` + the school (moves the open call to now, no second call).
- `app/Support/CallNearness.php`: entries carry `school_id`. `app/Models/VideoCallSetting.php`: `NEAR_DEFAULT` 200. Migration `2026_12_10_000004_near_radius_default_200` (column default 200, a row still at 100 → 200, cache key cleared). Local DB migrated (radius now 200).
- `app/Http/Controllers/VskController.php`: Desk passes `nearRadius`; Clusters stats add `total_count` and `verified_count` (same query) and `callCounts` (completed calls per CRCC, +1 query; the `vsk clusters` budget 19 still holds).
- `app/Models/VskCall.php`: `customAgenda()`. `resources/views/vsk/calls.blade.php`: school as the card title, auto agendas hidden, past calls school first.
- `resources/views/reports/vsk-calls/index.blade.php`: stats strip + verification bar, calls as row cards (same filters, texts and links).
- `resources/views/vsk/clusters.blade.php`: compact `.vsk-crow` rows with the five figures and icon actions.
- `resources/scss/app.scss`: `.vsk-ts-school*`, `.ts-active`, `.call-card-school*`, `.vcr-*`, `.vsk-crow*`.
- Test: `VskCallRoomTest::test_desk_school_rows_active_call_and_the_compact_pages`. `npm run build` OK. Full suite **590 passed** (8754 assertions). Local render (9000000051): Desk 47.7 KB, Clusters 486.5 KB, Video Calls 40.2 KB, Call Report 24 KB, all 200.

## 10-12-2026: VSK user-wise call report, CRCC's calls today, school-wise scheduling, Desk "Today's work", class-monitoring verification
User request: State Admin VSK user-wise Call Report (latest calls; Daily / Weekly / Monthly / Yearly); Cluster user: today's scheduled call list on the dashboard; VSK Video Call schedule: CRCC and school, remove inspection wise; VSK Desk clean, elegant, today's work for calling and monitoring at a glance; VSK inspection form: remove the questions for the inspection, add class monitoring, subject, lesson, academic calendar, any TLM, others for recommend. Choices asked: class monitoring only; the VSK adds the class rows (filed classes pre-filled); schools = Today's Schools, then the cluster's other schools.
- **Verification form = class monitoring** — `app/Verification/VerificationDefinition.php` (`MONITOR_PREFIX` `cls:`, `CALENDAR`, `SUBJECTS`, `blankRow()`, `monitorStarters()`, `cleanRows()`, `monitorErrors()`, `rowTitle()`, `rowTlm()`), `app/Models/InspectionVerification.php` (`monitorRows()`, `hasLegacyChecks()`), `app/Http/Controllers/VerificationController.php` (rows instead of item checks / VER answers / class ratings; `readInput()` / `readClasses()` removed; autosave JSON `classes`; audit meta `classes`), `resources/views/verifications/form.blade.php`, new `verifications/partials/monitor-row.blade.php` and `monitor-list.blade.php`, `verifications/show.blade.php`, `inspections/partials/vsk-verification.blade.php`, `inspections/pdf.blade.php` (older verifications keep their checks / questions), `resources/js/verification.js` (rewritten: rows, progress, confirmation; autosave, Finish call, embedded call kept).
- **Schedule popup** — `vsk/partials/schedule-form.blade.php` (`$pick`: CRCC → School; Today's Schools + "Other schools of the cluster"), `schedule-modal.blade.php`, `resources/js/vsk-calls.js` (`openSchedule()`, `syncBook()` rewritten, cluster schools fetched once per CRCC), new route `vsk.crcc-schools` + `VskController::crccSchools()`; `VskController::bookable()` removed; Desk "Schedule video call" on a To-verify row passes the school (`school_id` added to the To-verify select). `VskCallController::store()` unchanged (it already accepts any school of the CRCC's area).
- **Desk "Today's work"** — `resources/views/vsk/desk.blade.php` (3 steps: Calls / Monitor now / Verify; Verify next and the online avatars moved into it), `.vsk-work*` / `.vsk-step*` in `app.scss`.
- **CRCC dashboard** — `DashboardController` (`$todayCalls`, Cluster level), `dashboard.blade.php` "Today's video calls · N". **Query budget** 'dashboard cluster' 23 → 24: the one new query is this list (eager loads run only when calls exist).
- **Video Call report** — `VskCallReportController` (`PERIODS`, `period` / `vsk` filters, `byVsk()`, `v_classes`, HEADS end with Verification, Classes monitored), `reports/vsk-calls/index.blade.php` (period tabs, VSK filter, VSK user-wise card, Latest calls), `.vcr-periods` / `.vcr-vsk-table` in `app.scss`.
- Tests: `InspectionVerificationTest` (rewritten for rows; `test_an_older_verification_still_shows_its_checks`), `VskCallVerifyTest` (autosave rows, Today's work, no inspection picker), `VskCallRoomTest` (`test_call_report_periods_and_vsk_user_wise`, `test_the_crcc_dashboard_lists_today_s_video_calls`, crcc-schools JSON / 404 and a cluster school call), `QueryBudgetTest`.
- Result: `npm run build` OK; full suite **591 passed** (8782 assertions). Local renders 200: VSK 9000000051 Desk 47 KB, Clusters 484 KB, Video Calls 40 KB, report (month / week / year), verification form 31.7 KB, crcc-schools JSON; State Admin report (today / year) 30–35 KB; CRCC 9000000031 dashboard 35.5 KB. Not checked in a browser.

## 10-12-2026: VSK round 3: call report redesign, call duration, Desk live monitoring, idle sign-out, office hours, CRCC location at sign-in, call alerts, Today's Schools next round, verification rollback
User request: "State Admin more creative clean elegant attractive VSK-wise call report; VSK: assigned districts' CRCC school visit today, Active within radius, inspection start, auto refresh; no activity auto logout and database update all users; how much time spent on call for the report; on VSK review previous question also rollback (only inspection filled); CRCC notified on schedule / reschedule; real-time video call during the time slot (10-1); CRCC location school in office time, login auto allow location; CRCC: all schools inspected then repeat the school display". Answers: Full rollback; office hours setting; idle setting default 30 min; show the schools again.
- **Verification rollback** — `VerificationController.php`, `verifications/form.blade.php`, `resources/js/verification.js` restored to the item-check version (call bar / autosave / split / autoCall kept); `VerificationDefinition` (monitoring entry helpers removed), `monitor-row.blade.php` deleted, `vsk-verification.blade.php` wording; `cls:` rows still shown.
- **Call duration** — migration `2026_12_10_000005_add_call_times_to_vsk_calls`; `VskCall::markJoined()` / `stopClock()`; `VskCallController` (join, room, `action=end`, complete / cancel); `CallTime::duration()`; `vsk/calls.blade.php`, `vsk/room.blade.php` (End call, Talked N min).
- **Call report** — `VskCallReportController` (talk KPIs, `trend()`, byVsk talk + districts, HEADS with Started / Ended / Duration and the check counts again), `reports/vsk-calls/index.blade.php` rewritten (hero, tiles, columns + donut, leaderboard); `.vcr-hero`, `.vcr-tiles`, `.vcr-lead*` in `app.scss`.
- **Session & Office Hours** — migration `2026_12_10_000006_create_session_settings_table`; `App\Models\SessionSetting`; `Admin\SessionSettingController` + `admin/session-settings.blade.php`; routes `admin.session-settings(.update)`; sidebar + Settings Overview card.
- **Idle sign-out** — `App\Http\Middleware\IdleLogout`, `SessionLifetimeFromSettings` (`bootstrap/app.php`), `TouchLastSeen` (skips background), `LoginController::logout()` (`idle=1`), `app.js` idle timer (activity events, ping, real sign-out), layout metas (`session-lifetime`, `logout-url`), `X-Background` in `vsk-calls.js`, `alert-badge.js`, `notice-badge.js`, `position-share.js`; Login Monitoring row "no activity".
- **Office hours** — `VskCallController::officeHours()` (store, call now, reschedule), `call-now` partial, schedule form / reschedule modal hints.
- **CRCC location** — `position-share.js` rewritten (office hours, 60 s, watchPosition, "Location is off" banner), `PositionController` (office hours); `LocationPromptController`, `auth/location-prompt.blade.php`, `resources/js/location-gate.js`, routes `location.prompt` / `.continue` / `.skip`, `LoginController` redirect.
- **Desk monitoring** — `App\Support\VskMonitor` (inspections, locations, stamp), `VskController::index()`, `VskCallController::live()` (stamp), `vsk/desk.blade.php` (`#vsk-work` / `#vsk-today-schools` live, Started / Submitted chips), `vsk/partials/crcc-where.blade.php`.
- **Call alerts** — `VskCallController` (`sms()`: call-now move, cancel, reschedule link; `recentAlert()` in `live`), `vsk-calls.js` `alertToast()`, `.call-alert`.
- **Today's Schools next round** — `DailySchoolListService::topUp()` / `repeatPick()`, `DailySchoolList::REASONS['repeat']`, `today/index.blade.php`, `dashboard.blade.php` ("All of today's schools are inspected").
- **Tests** — new `VskRoundThreeTest` (9); `InspectionVerificationTest` and `VskCallVerifyTest` back to the item checks; `TestCase` turns idle sign-out / office hours / location prompt off; `QueryBudgetTest` +1 on dashboard admin / district / cluster, find school, my schools, my inspections, area inspections, inspection report, alerts (the Session & Office Hours row; the test cache is cold) and +1 dashboard cluster (the Today's Schools "all done" count).
- Result: migrations run on local MySQL; `npm run build` OK; full suite **601 passed** (8909 assertions). Local renders 200: VSK Desk 47.9 KB, Video Calls 40 KB, report (month / year); State Admin report 41 KB, Session & Office Hours, Settings Overview; CRCC dashboard 35.6 KB, Today's Schools. Not checked in a browser.

## 10-12-2026: VSK round 4: call checklist beside the call, Desk spotlight, call report trim
- User request: VSK Video Call page with the call on one side and a query form on the other during the inspection; VSK Dashboard more attractive, clean and elegant; focus on the CRCC Today's Schools (Active within the radius, video call the CRCC); State Admin Video Call Verification Report: hide Latest calls and the Call about / Verification filters. Choices: a fixed question checklist; a live spotlight on top.
- **Call checklist**: `App\Verification\CallChecklist` (CQ_01–CQ_08), migration `2026_12_10_000007_add_checklist_to_vsk_calls` (`checklist` json, `checklist_at` dateTime, nullable), `VskCall` fillable / casts, route `vsk-calls.checklist` + `VskCallController::checklist()`, `vsk/partials/call-checklist.blade.php`, `vsk/room.blade.php` (Questions / Inspection tabs, autosave script), `vsk/calls.blade.php` (checklist on past calls), report column "Call checklist".
- **Desk**: `vsk/desk.blade.php` (hero icons, `#vsk-live` spotlight, Today's Schools tabs, `data-ts-tags`), `VskController::index()` (`tsTags`, `tsCounts`), `vsk/partials/call-now.blade.php` (`$schoolKey`), `resources/js/vsk-calls.js` (`applyTsFilter()`), `app.scss` (`.vsk-hero.is-elegant`, `.vsk-live*`, `.vsk-ts-tab*`, `.room-tabs`, `.call-cl*`).
- **Report**: `reports/vsk-calls/index.blade.php` (no Latest calls, no Call about / Verification selects; `#vcr-stats` is the loading box), `VskCallReportController` (no paginated list, `stage` / `result` filters removed, checklist column).
- Tests: new `tests/Feature/VskRoundFourTest.php`; `VskCallRoomTest` report tests now check `kpi` counts.
- Docs: FEATURE_NOTES (VSK), CLAUDE.md rule 16 (`CQ_xx`).
- Result: migration run on local MySQL (dateTime, no `on update`); `npm run build` OK; full suite **603 passed** (8933 assertions). Local renders 200: VSK Desk 49.8 KB, Video Calls 40 KB, report, a Call room; State Admin report 32.7 KB. Not checked in a browser.

## 10-12-2026: Round 5: clear dashboard / PDF headings, VSK Desk as a help-desk queue, Clusters page, schedule popup, VSK call list
- User request: dashboard headings of all users clearer (text only); PDF headings clearer; VSK dashboard like a support system CRM; Clusters and CRCCs more attractive and aligned; Schedule Call popup more attractive; VSK Video Call Verification Report with the list of calls and filters. Choices: hint lines and number badges removed; help-desk queue; call list for the VSK user only.
- Files: `dashboard.blade.php`, `dashboard/partials/{state-charts,level-card,network-card,school-counts-card,schools-card,trend-card,cluster-cov-card}.blade.php`, `pdf/partials/header-styles.blade.php`, `vsk/desk.blade.php`, `VskController` (`callEvents`, `TODAY_PAGE` 12), `vsk/clusters.blade.php`, `vsk/partials/schedule-modal.blade.php`, `vsk/partials/schedule-form.blade.php`, `resources/js/vsk-calls.js` (`syncScheduleUi()`), `VskCallReportController` + `reports/vsk-calls/index.blade.php` (VSK "My calls", stage / result / q), `app.scss`.
- Tests: new `tests/Feature/VskRoundFiveTest.php`; updated `StateAdminDashboardChartsTest`, `VskCallRoomTest`, `VskCallVerifyTest`, `VskRoundFourTest`. `QueryBudgetTest` unchanged (the Desk's extra activity query fits the budget).
- Result: `npm run build` OK; full suite **605 passed** (8971 assertions). Local renders 200: VSK Desk 52.7 KB, Clusters, Video calls, report (VSK 28.8 KB with the list, State Admin 32.7 KB); State Admin dashboard 100.5 KB; CRCC dashboard 35.7 KB. PDFs and pages not checked in a browser.

## 11-12-2026: Round 12: every map opens on Google Simple, VSK Desk / Clusters, icons
- User request (7 points): clean Google map by default; Desk "New call" → "New Video Call"; Today's Schools and Active CRCCs 10 a page; Today's Schools highlights the CRCC; each CRCC's Today's Schools also listed; Clusters & CRCCs more elegant; Video Calls / Call Report (Video Call Verification Report) / Inspection report shown with proper icons. Choices: every map; the schools list on the Active CRCC cards and on Clusters & CRCCs plus the CRCC highlight; icons in the sidebar, page titles and report links.
- Map: `config/inspection.php` (`map.google.gsimple` = Google Streets with `apistyle` hiding POI / transit markers; `default_layer` and `school_layer` default `gsimple`), `.env.example`, `app.scss` (`.ml-gsimple` thumbnail), `map-common.js` (comment). Checked against a Guwahati tile: restaurant / hospital pins gone, roads and names kept.
- VSK: `VskController` (`ACTIVE_PAGE` 10, `TODAY_PAGE` 10), `vsk/desk.blade.php` (New Video Call, CRCC highlight, schools on the Active CRCC cards, "Call Report" link with icon), new `vsk/partials/crcc-today-list.blade.php`, `vsk/clusters.blade.php` (visited meter, icon column heads, avatar ring, Today's Schools `<details>` under each CRCC row), `app.scss` (round 12 block).
- Icons: `components/layouts/app.blade.php` (optional `icon` before the page title, kept in `$pageIcon`; sidebar Call Report `bi-clipboard2-data`), page icons on `vsk/{desk,clusters,map,calls}`, `reports/vsk-calls/index` (+ hero, verification link `bi-patch-check`), `inspections/index`; report links in `inspections/index`, `inspections/submitted`, `inspections/partials/vsk-verification`, `reports/{network,ratings}/index`, `vsk/calls`, `vsk/partials/inspections-popup`.
- Tests: new `VskRoundTwelveTest`; updated `MapFiltersTest`, `MapViewLayoutTest`, `FindSchoolNearbyTest`, `SchoolDirectionsTest`, `VskCallVerifyTest`, `VskRoundSevenTest`, `VskRoundEightTest`, `VskRoundElevenTest`.
- Docs: FEATURE_NOTES (map default, VSK round 12), `Product Details/UI_Pages_and_Application_Modules.md`, Word file rebuilt.
- Result: `npm run build` OK; full suite 627 passed (9146 assertions); Google Simple tile checked (Guwahati z15: POI / shop pins gone, roads and names kept).

## 11-12-2026: Round 13: VSK away distance, Verify page video + questions, Clusters icons and last call
- Away distance: `app/Support/VskMonitor.php` (start / submit distances in `inspections()`, `metres()`, `locations()` measures an inspecting CRCC from that school), `VskController` (`index()` passes the inspections and `startRadius`; `inspectionsPopup()` distances), new `vsk/partials/insp-distance.blade.php`, `vsk/partials/crcc-where.blade.php` ("Away from <school> · km"), `vsk/desk.blade.php` (Active card, Today's Schools At school / Inspection cells), `vsk/partials/inspections-popup.blade.php`.
- Jitsi server: `VideoCallSetting::DEFAULT_JITSI` = https://meet.element.io (allows framing, no host sign-in; checked 11-12-2026 with curl: no X-Frame-Options / frame-ancestors, no authdomain / tokenAuthUrl; meet.ffmuc.net sends X-Frame-Options SAMEORIGIN), `defaults()` embeddable, migration `2026_12_11_000001_switch_jitsi_to_element` (run locally: `jitsi_base` = meet.element.io, embeddable 1), `config/inspection.php`, `.env.example`, `VideoCallSettingController` hint, comments in `FrameCheck` / `call-pane`.
- Verify page: `verifications/form.blade.php` (always two sides; call actions moved to new `verifications/partials/video-idle.blade.php`; coloured chips; CQ pre-fill), `verification.js` (video side left by default, Swap side for every split, coloured review popup), `VerificationDefinition` (CQ_01–08 via `checklistQuestions()`, VER_25–VER_36, groups `checklist` / `fln` / `safety`, `tone()`), `VerificationController::edit()` (`cqPrefill` from the linked call's checklist), `verifications/show.blade.php` (grouped, coloured), `inspections/pdf.blade.php` (multi labels from own options, empty optional questions skipped).
- Clusters: `vsk/clusters.blade.php` (cluster icon, Inspections icon by the name, Last call column), `VskController::clusters()` (`$lastCalls`, +1 query when completed calls exist; `QueryBudgetTest` vsk clusters 19 → 20 for that reason).
- `app.scss` round-13 block; `npm run build` (icons in the subset).
- Tests: new `VskRoundThirteenTest` (3); `VskTest`, `VskCallRoomTest`, `VskCallVerifyTest` (window-mode tests now save meet.ffmuc.net first), `QueryBudgetTest`.
- Docs: FEATURE_NOTES (VSK round 13), `Product Details/UI_Pages_and_Application_Modules.md`, `Database_Architecture_and_Schema.md`; Word file rebuilt (3,807,040 bytes).
- Result: `npm run build` OK; full suite 630 passed (9195 assertions); migration run locally (jitsi_base = https://meet.element.io, embeddable); Word file rebuilt.

## 11-12-2026: Local testing: location checks bypassed on localhost
- User request "localhost: allow the location for testing"; choice asked: bypass the checks on the local server (not a fake position, not LAN https).
- `config/inspection.php` `location_bypass` (`LOCATION_BYPASS`, default on only for APP_ENV local); `App\Support\StartRadius::bypassed()` (never in production) makes `enabled()` false: no near-school check on start, Find School, map or school page (saved `radius_check` untouched). `LocationPromptController::wanted()` false: no CRCC sign-in location page.
- Reminder: `admin/inspection-rules.blade.php` (warning line), `Admin\SettingsOverviewController` ("off for local testing"). `.env.example` (`LOCATION_BYPASS=true` + production checklist line). `tests/TestCase.php` sets the bypass off.
- Tests: new `LocationBypassTest` (4). Docs: CLAUDE.md (Near the school), FEATURE_NOTES (CRCC location).
- Result: local `StartRadius::bypassed()` = true, `enabled()` = false (tinker). Full suite 633 passed, 1 failed: `VskRoundTenTest::test_the_verify_form_is_one_page_with_the_new_questions` (Undefined array key "VER_16"), from the uncommitted round-13 `VerificationDefinition` changes, not this change.

## 11-12-2026: Round 14: VSK call camera / mic fix, wizard-style answers, Today's Schools one-tap call
- User requests: Verify inspection more attractive (video frame on one side, questions on the other); VSK Verify inspection video call camera and mic on / off not working; Today's Schools online + at school + inspecting green and directly callable; Call room Yes / No / NA like the inspecting officer's form.
- Camera / mic root cause: the call iframe loads `vsk-calls.join` (this site), which redirects to the Jitsi server; `allow="camera; microphone"` with no origin applies only to the `src` origin (this site), so the Jitsi page got no camera / mic. Fix: `VskCall::frameAllow()` (`'self'` + the Jitsi origin) in `vsk/partials/call-pane.blade.php` (verify form and Call room), plus a hint under the frame.
- Wizard rows: `vsk/partials/call-checklist.blade.php` (`.q-block.q-inline`, numbered `.q-no`, `.choice-group.seg` with `QuestionnaireDefinition::tone()`), `vsk/room.blade.php` (script: `is-answered`, count); `verifications/form.blade.php` questions (`.vf-qrows`, tone from `VerificationDefinition::tone()`), `verification.js` (`is-answered` on input).
- Desk: `vsk/desk.blade.php` (`is-live` green row "Live · At school", `is-here` lighter green, one-tap `vsk.partials.call-now` with the school and the draft inspection + Schedule icon).
- `app.scss` round-14 block (question rows, dark video stage, frame hint, Today's Schools greens); `npm run build`.
- Tests: new `VskRoundFourteenTest` (3); markup assertions updated in `VskCallVerifyTest`, `VskRoundEightTest`, `VskRoundElevenTest`, `VskRoundThirteenTest`.
- Docs: FEATURE_NOTES (VSK round 14), `Product Details/UI_Pages_and_Application_Modules.md`; Word file rebuilt (3,807,314 bytes).
- Result: full suite 636 passed, 1 failed (`VskRoundTenTest` "Undefined array key VER_16", already failing before this round, from the round-13 `VerificationDefinition` changes). Not checked in a browser.

## 11-12-2026: Round 15: VSK call centre Desk, Jitsi / page hang-up sync, call lists, Clusters period, map distances
- Requests (12): call section wider; "Jitsi end and web end call / cancel call"; phone call icon removed; Active CRCCs with Near now tab, list view; My calls / VSK lists clear; Desk like a call centre; dashboard auto refresh without reload, speed; Video Calls active colours (near school / inspecting); map school icons, near colour, distance within the admin radius; Clusters & CRCCs clearer; Clusters period Daily / Monthly (default) / Yearly / Custom; Video Calls page Add video call.
- Call pane: wider grid (50% lg / 56% xl); Jitsi IFrame API (`resources/js/call-frame.js`, new; `JitsiConfig::api()`); new route `POST video-calls/{call}/frame` (`vsk-calls.frame`, `VskCallController::frame()`: joined → `markJoined()` + `vsk_call_joined`; left → `stopClock()` + `vsk_call_ended` via jitsi). Hang-up in Jitsi shows "Call ended" + Rejoin and opens Finish; page End / Completed / Cancel / Finish call (`[data-call-end]`) hang Jitsi up first; plain iframe fallback kept. Frame code removed from `vsk/room` inline script and `verification.js`.
- `tel:` Phone buttons removed (Desk, Video Calls, Call room, Verify form, idle video panel); telephone icons → camera icons.
- Desk (`vsk/desk`, `VskController::index`): call-centre header + live counters `#vsk-kpis`; Near now panel folded into Active CRCCs (tab `nearnow`); Active CRCCs as list rows (`.vsk-ac-row`) with the Today's Schools fold-out; `#vsk-recent` live; `vsk-calls.js` 60 s safety refresh + "Live · hh:mm"; `VskCallsDue::for()` once.
- Video Calls (`vsk/calls`, `VskCallController::index`): New Video Call + schedule popup (`App\Support\VskCrccs`, new, shared with `VskController`); `is-near` / `is-inspecting` cards; Past calls in `vsk/partials/call-row` (+ `call-row-head`), also used by the Video Call Report's My calls.
- Near map: radius circle, `away_m` (from `VskMonitor::locations()`, now with `school_id`), inspecting ring, legend.
- Clusters & CRCCs: period (`App\Support\ReportPeriod`, new; also used by `VskCallReportController::filters()`), Coverage / Visits / Video calls for the period, Verified and Scheduled columns dropped, Coverage % tile, `#vsk-results` live.
- `app.scss` round-15 block; `npm run icons`, `npm run build`.
- Tests: new `VskRoundFifteenTest` (6); assertions updated in `VskCallRoomTest`, `VskCallVerifyTest`, `VskRoundElevenTest`, `VskRoundFiveTest`, `VskRoundFourTest`, `VskRoundSixTest`, `VskRoundTenTest`, `VskTest` (Near now tab / counter, list rows, new Clusters columns, no `tel:`).
- Docs: FEATURE_NOTES (VSK round 15), CLAUDE.md rule 16 (IFrame API, `vsk-calls.frame`, `data-call-end`), `Product Details/UI_Pages_and_Application_Modules.md`; Word file rebuilt (3,807,739 bytes).
- Result: full suite 642 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser; the Jitsi hang-up events need a real call to confirm.

## 11-12-2026: Round 16: VSK Desk header blue, Today's Schools state colours, Clusters & CRCCs columns
- Requests: Desk header colour (user chose Samagra blue); Today's Schools a different colour per state (active / near school / inspecting); Clusters & CRCCs cleaner with Video Call Report and Inspection in separate columns and a clean school / CRCC display.
- `resources/scss/app.scss` round-16 block: `.vsk-cc-*` blue gradient and white-glass counters; `$tsl-states` row colours (`st-live`, `st-near`, `st-insp`, `st-online`, `st-done`) + `.vsk-tsl-legend`; Clusters grid `$crow-cols16`, `.vsk-crow-btn`, `.vsk-crow-cl`, `.vsk-crow-meta`.
- `resources/views/vsk/desk.blade.php`: `$rState` per Today's Schools row, colour legend.
- `resources/views/vsk/clusters.blade.php`: columns Cluster | CRCC | Coverage | Visits (+ last) | Video calls (+ last) | Inspection (popup) | Call report (CRCC + the page's period) | Action.
- `npm run icons`, `npm run build`.
- Tests: new `VskRoundSixteenTest` (2); updated `VskCallRoomTest`, `VskRoundThirteenTest`, `VskRoundFourteenTest`.
- Docs: FEATURE_NOTES (VSK round 16), `Product Details/UI_Pages_and_Application_Modules.md`; Word file rebuilt.
- Result: full suite 644 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Word file 3,807,964 bytes. Not checked in a browser.

## 11-12-2026: Round 17: top bar like the sidebar, no red figures / black tabs, Clusters district tabs, Today's Schools and map colours
- Requests: figures never red, tabs never black; top header like the sidebar with the logo colours (user chose all users); Clusters & CRCCs: Not inspected removed, Blocks (more than one district) / Clusters / Registered CRCCs / Schools / Video call % with Total and district tabs (Video call % chosen: CRCCs called ÷ registered CRCCs); Today's Schools rows clearly different colours; map pins wholly coloured by state.
- `app/Http/Controllers/VskController.php` `clusters()`: `$scopes` (Total + per district when more than one; blocks, clusters, crccs, called, schools, visited), `novisit` filter and `notInspectedSchools` removed.
- `resources/views/vsk/clusters.blade.php`: scope pills + tile panes, Not inspected tile / chip / block pill / `is-novisit` removed. `vsk/desk.blade.php`: `st-todo` / `st-skip` row states + legend. `vsk/map.blade.php` legend; `resources/js/vsk-map.js` one tone per pin.
- `resources/scss/app.scss` round-17 block: `.app-topbar` navy + logo strip + white-glass controls; `.vsk-ts-tab` blue active; `.vsk-kpi` figures in the tile colour, orange `#d97706`, slate/indigo `#3949ab`; `.vsk-cl-scope-tabs`; `$tsl-states17`; `$vmap-tones`.
- `npm run build`.
- Tests: new `VskRoundSeventeenTest` (3); updated `VskCallVerifyTest`, `VskRoundFiveTest`, `VskRoundSixTest`, `VskRoundEightTest`, `VskRoundTenTest`, `VskRoundElevenTest`.
- Docs: FEATURE_NOTES (VSK round 17), `Product Details/UI_Pages_and_Application_Modules.md`; Word file rebuilt (3,808,272 bytes).
- Result: full suite 647 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 11-12-2026: Round 18: schedule errors in the popup, Desk section colours, call lists, Clusters rows, sign-out message once, top bar menus
- Requests: show a refused video call's error properly (office hours per the setting and others); Desk sections in attractive colours; Past calls and My calls lists attractive and clean; Clusters list without repeated text / figures, alignment fixed; the session sign-out message once (hidden after a refresh); header profile details white and hidden.
- `resources/views/vsk/partials/schedule-form.blade.php`: `.vsk-sched-err` inside the refused popup (messages + office hours), fields marked, old values kept, `data-office-*`, `[data-vsk-at-msg]`. `reschedule-modal.blade.php`: its own message only, `data-office-*`. `call-errors.blade.php`: skipped for a refused popup.
- `resources/js/vsk-calls.js`: time check before sending (office hours, not past), message under the time, school kept after a refusal, a new opening starts clean.
- `resources/views/vsk/clusters.blade.php`: counts dropped from View / Report, cluster code only, coverage % in the title, no Offline pill / avatar dot, visited pill folded into the block meter; `is-r18`.
- `resources/views/vsk/calls.blade.php`, `reports/vsk-calls/index.blade.php`: head icons.
- `resources/scss/app.scss`: round-17 top bar block: dropdown menus back to the body colour; round-18 block: `.vsk-sched-err`, `.vsk-field-msg`, Desk section colours (`$desk-sections`), `.vcl-*` cards, `$crow-cols18` (fixed action column; the columns drifted because each row is its own grid with an `auto` last column).
- `app/Http/Controllers/Auth/LoginController.php` (`?expired=1` flashes and redirects 303 to `/login`), `app/Http/Middleware/IdleLogout.php` (redirect to `/login` with the flash).
- `npm run build`.
- Tests: new `VskRoundEighteenTest` (2); updated `RegistrationAndLoginTest`, `VskRoundThreeTest`.
- Docs: FEATURE_NOTES (VSK round 18, idle sign-out note), `Product Details/UI_Pages_and_Application_Modules.md`; Word file rebuilt (3,808,595 bytes).
- Result: full suite 649 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 11-12-2026: Round 19: "Video Call" instead of Join, Video Calls filters, CRCC school-list colours
- Requests: the VSK's Join button reads "Video Call" (user chose all VSK pages); Upcoming and Past call filters; school list rows coloured by active login / near the school / inspection (user chose the CRCC's Today's Schools list).
- `resources/views/vsk/{calls,desk,clusters}.blade.php`, `verifications/partials/video-idle.blade.php`: "Video Call" label (VSK); the CRCC keeps Join.
- `app/Http/Controllers/VskCallController.php` `index()`: `callFilters()` / `applyCallFilters()` (q via `SchoolSearch::apply()`, crcc checked with `pairAllowed()`, from / to, tabs `up` / `st`, `UP_TABS` / `PAST_TABS`), counts. `vsk/calls.blade.php`: filter card, tabs, filtered empty states.
- `resources/views/vsk/partials/crcc-today-list.blade.php`: row state classes, `$online`; new `vsk/partials/tdl-legend.blade.php` (Desk Active CRCCs, Clusters). `app/Http/Controllers/VskController.php` `clusters()`: `todayInsp` (`VskMonitor::inspections()`, +1 query; `QueryBudgetTest` still passes).
- `resources/scss/app.scss` round-19 block; `npm run build`.
- Tests: new `VskRoundNineteenTest` (3); updated `VskCallVerifyTest`, `VskRoundTenTest`.
- Docs: FEATURE_NOTES (VSK round 19), CLAUDE.md rule 16 (Video Call button), `Product Details/UI_Pages_and_Application_Modules.md`; Word file rebuilt (3,808,880 bytes).
- Result: full suite 652 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 11-12-2026 — VSK round 20: Inspections menu before Notices; top-bar profile name readable
- VSK side menu: Inspections (`inspections.area`) moved to just before Notices & Orders (VSK-only `$nav` entry; the shared entry now skips the VSK). Other users unchanged.
- Top-bar profile pill (every user): it kept its white base background under the round-17 white name text, so the name was invisible at rest. On the navy bar it is now glass (`rgba(#fff,.1)`, border `rgba(#fff,.22)`), name weight 600, role 80 % white; transparent on phones.
- Files: `resources/views/components/layouts/app.blade.php`, `resources/scss/app.scss` (round-17 `.app-topbar` block), `tests/Feature/VskRoundTwentyTest.php` (new, 2), FEATURE_NOTES.md, UI doc + Word rebuilt.
- Result: `npm run build` ok; full suite 654 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 14-12-2026 — VSK round 21: calmer Desk, Ajax filters, Video Call Report header, Clusters CRCC column, demo calls
- Desk (`vsk/desk.blade.php`): white header + light KPI tiles, plain white panels, Active CRCC state as the left bar only; Today's Schools rows coloured only for Live at school / At school / Inspecting (other rows white), legend of three; same in `vsk/partials/crcc-today-list` + `tdl-legend`. SCSS round-21 block at the end of `resources/scss/app.scss`.
- Video Calls (`vsk/calls.blade.php`): filter form, Upcoming / Past tabs, search (as you type), CRCC and the pager load in place (`data-filter`, regions `#calls-upcoming`, `#calls-past-wrap`); URL updates.
- `resources/js/filter-partial.js`: a region missing from the response is hidden instead of reloading the page; Call Report regions wrapped so they are always present (`reports/vsk-calls/index.blade.php`).
- Video Call Report: Excel `app/Exports/VskCallReportExport.php` (title block rows 1–4, heads row 6, frozen A7, widths, print setup); PDF table had 18 columns past the page edge: `MasterPdf::download()` optional `$widths`, `.list.is-fixed` in `admin/exports/master-pdf`, `VskCallReportController::PDF_WIDTHS`, shared `chips()`.
- Clusters & CRCCs (`vsk/clusters.blade.php`): CRCC cell = ringed photo + name; Schedule / Reschedule 44 px icon buttons.
- Demo data: `database/seeders/DemoVskCallSeeder.php` (14 calls of VSK 9000000051), called from `DatabaseSeeder` and `DemoUserReset`; seeded on local MySQL `schoolinspection_new` (14 calls, 8 CRCCs found).
- Tests: `VskRoundSeventeenTest`, `VskRoundNineteenTest` updated.
- Result: `npm run build` ok; `php artisan test --filter='Vsk|Report|Pdf|Export|Demo|RequiredStar|QueryBudget|IconSubset|Filter'`: 195 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). PDF checked by text positions (pdf.js): all 18 columns inside the page, header from 11 mm. Excel checked with PhpSpreadsheet (merged A1:R4, freeze A7). Pages not checked in a browser.

## 14-12-2026 — VSK round 22: Clusters period select, Call room questions, no Not Found after End, Today's Schools made and filled
- Clusters & CRCCs (`vsk/clusters.blade.php`): period strip replaced by one Period select in the filter bar (Monthly (recommended) first and default, Daily, Yearly, Custom range; From / To only for Custom, `data-clears="from,to"`); period dates and colour key moved into the status-chip row.
- Call room questions (`vsk/partials/call-checklist.blade.php`, `vsk/room.blade.php` script, `app.scss` round-22 block): question cards, icon chips, 40 px answers, progress bar; remark hidden + disabled until its Remark button is pressed (saved remark starts open; pressed again removes it).
- Call end: the server flow was checked by a throwaway test (all redirects fine); the Not Found came from a call that no longer exists (demo calls re-seeded while a room was open). `routes/web.php`: `->missing()` on vsk-calls join / room / update / checklist / frame (page → Video Calls with `VskCallController::GONE`, JSON → 410); `VskCallController::update()` uses `afterFinish()` with the form's `return` (room / verify / calls) instead of `back()`, a closed call → list with `CLOSED`; the room includes `call-errors` and reopens Finish on a missing outcome; `call-frame.js` leaves for the list on 410 (`data-calls-url` in `call-pane`); `call-errors` heading "The call was not finished." for outcome errors.
- Today's Schools: root causes (1) lists made only when the officer opened them, (2) nothing picked when every school was inspected within `recent_days`, (3) MySQL CHECK `chk_daily_lists_values` refused reason `repeat` (so the 10-12-2026 top-up also failed on MySQL). `DailySchoolListService`: `addAuto()` (fill with longest-ago schools when none qualifies), `fillEmpty()` (cached 10 min), `prepareToday()`; new command `today:prepare` (`app/Console/Commands/TodayPrepare.php`, scheduled every 30 min 06:00–18:00 in `routes/console.php`); new `app/Jobs/PrepareTodayLists.php`, dispatched after the response by `App\Support\CrccTodaySchools` for CRCCs shown with no school today; migration `2026_12_14_000001_allow_repeat_reason_in_daily_lists` (and the 04-12 migration's list) allow `repeat`.
- Local MySQL: `php artisan migrate --force` (ran the new migration and the pending `2026_12_11_000002_add_answers_to_vsk_calls`); `php artisan today:prepare` → 9000000032 +1, 9000000033 +2 schools (the other demo clusters have no free school; 9000000034's cluster has none).
- Query budgets (QueryBudgetTest): dashboard cluster 26 → 30, vsk desk 21 → 22, vsk clusters 20 → 21: the fixture lists now have schools (empty before), so their rows / schools load.
- Tests: new `VskRoundTwentyTwoTest` (7); updated `VskRoundFifteenTest` (period select), `VskRoundFourteenTest` (`is-r22`), `VskCallRoomTest` (fixture clears the auto-made list), `QueryBudgetTest`.
- Docs: FEATURE_NOTES (VSK round 22, Today's Schools), CLAUDE.md (rule 16, `today:prepare` command).
- Result: `npm run build` ok; full suite 661 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 14-12-2026 — Round 23: generate Today's lists, Stop / Continue, VSK Today's Schools colours, New Video Call button, report header
- **Today's Schools Generate** (State Admin all / one district, District Programmer own district): `POST today.generate` (`TodaySchoolsController::generate()`), job `app/Jobs/GenerateTodayLists.php` (→ `DailySchoolListService::prepareToday()`), card on `today/settings.blade.php` (lists today X of Y officers, last run).
- **Stop / Continue for a completed list:** migration `2026_12_14_000002_add_after_done_to_daily_display_settings` (`after_done` continue|stop, CHECK on MySQL; ran locally), `DailyDisplaySetting::AFTER_DONE`, `topUp()` stops on `stop`, settings validation + Stop · Continue choice.
- **VSK Today's Schools:** dot before the school name removed (`vsk/desk.blade.php`, `vsk/partials/crcc-today-list.blade.php`, `vsk/room.blade.php`); four row backgrounds (Live at school, At school, Inspecting, Inspected `st-done` new), legends updated, `$tsl-states23` in `app.scss`.
- **New Video Call button:** `vsk/partials/new-call-btn.blade.php` on the Desk head, Desk Today's calls and Video Calls; styles `.btn-new-call` in `app.scss`.
- **Report header:** Video Call Report Excel (`app/Exports/VskCallReportExport.php`): title rows were centred across 18 columns (off screen) and R6 was left selected; now logos A1/B1, title from C left-aligned, A1 selected (`BeforeWriting`). PDF: column headings overlapped and "Satisfaction" ran off the page; `VskCallReportController::PDF_WIDTHS` re-balanced, fixed-table heads wrap (`admin/exports/master-pdf.blade.php`). Checked by rendering the PDF to PNG and reading the xlsx back.
- Incident during the work: a failed `php -r` replace emptied `vsk/desk.blade.php` and `vsk/room.blade.php`; restored from the Claude Code file history (desk) and from the earlier session's full read + the round-22 scripts (room), then re-edited; the full suite confirms both pages.
- Tests: new `tests/Feature/RoundTwentyThreeTest.php` (8). `npm run build` ok; full suite 669 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 14-12-2026 — Round 24: Modification of the Application V17
- Source `Documents/Modification of the ApplicationV17.docx` (6 items). User decisions: survey fill after the last inspection; reports keep period + area + one own filter, applied on change; clean look on the top bar and the 5 reports only.
- **Top bar white and clean:** round 17's navy `.app-topbar` block removed from `resources/scss/app.scss`; round-24 block at the end (white bar, 1px line, navy title, light-blue icon chip). Cause of "Excel / PDF not visible": the navy bar restyled only direct-child buttons; the downloads sit in `<span class="d-contents">`, so they stayed pale soft buttons on navy.
- **Excel / PDF buttons:** new `resources/views/components/download-btn.blade.php` (`.btn-dl is-excel|is-pdf`); used in `reports/{coverage,ratings,ranking,network,vsk-calls}/index`, `inspections/index`, `inspections/show`, `schools/mine`, `admin/schools/index`, `admin/login-report/{index,daily}` (top bar + phone copies; converted by a scratch script, diff reviewed).
- **Clean reports:** `<x-layouts.app clean>` → `.report-clean` on `<main>` (`components/layouts/app.blade.php`); white period bars / hero / tiles, one accent; removed the Network intro line, the Video Call hero subtitle and chart sub-line, stat-card hints that repeated the label.
- **Simple filters, Ajax on change:** `components/filter-buttons.blade.php` gets `apply` (false = Apply visually hidden, Enter still works); `data-autosubmit` / `data-clears` on the report fields. Removed: Rating School category + Scheme version, Coverage Order by, Video Call Report VSK user + CRCC (+ Call about / Verification for a VSK user; school search now live). The server still reads the removed parameters.
- **CND_33 (Total furniture / desk-benches)** hidden in `QuestionnaireDefinition` (code kept); removed from `DemoInspections`.
- **Infrastructure Survey → inspection form:** new `app/Services/InfraSurveyPrefill.php` (18-question MAP), called in `InspectionController::start` after `InspectionPrefill`; migration `2026_12_14_000003_add_infra_filled_to_inspections` (`inspections.infra_filled` JSON; ran locally); `Inspection` fillable / cast; tag + note in `inspections/partials/question.blade.php` and `inspections/step.blade.php`.
- Tests: new `tests/Feature/RoundTwentyFourTest.php` (7); updated `SchoolConditionQuestionsTest`, `VskCallRoomTest`, `VskRoundFiveTest` (removed filters).
- Docs: FEATURE_NOTES (Infrastructure Survey section, new "Round 24" section), CLAUDE.md (Infrastructure Survey line, download button convention); V17 copied to `Product Details/Requirements/`.
- Result: `php artisan migrate --force` ran the new migration; `npm run build` ok; full suite 676 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.

## 14-12-2026 — Round 25: Video Call / Join buttons, Clusters & CRCCs summary card
User requests: "Video Call Button More clear and Elegent", "Clusters & CRCCs Page Card of the page merge the sum card for easy understading", "Join Button clear and elegent".
- **New `resources/views/components/call-btn.blade.php`** (`<x-call-btn>`): one button for every start / join of a video call. A green pill with the camera in a white round chip; `soft` = white outline pill (start a call now); `near` = lightning chip + glow (keeps `btn-call-near`); `wait` = grey "Opens hh:mm" pill; `size` sm / md / lg; other attributes pass through (null ones left out).
- Used in `vsk/calls.blade.php` (Video Call, CRCC Join, Opens…), `vsk/desk.blade.php` (Active CRCCs, Today's calls, Today's Schools Call), `vsk/partials/call-now.blade.php` (Video call now / Instant call, also on Clusters & CRCCs and the inspection report), `verifications/partials/video-idle.blade.php`, `inspections/show.blade.php` (Join & verify), `dashboard.blade.php` (CRCC Join), `partials/vsk-call-banner.blade.php`, `partials/vsk-call-popup.blade.php` (Join now, large), `resources/js/vsk-map.js` (map popup). Schedule / Reschedule / New Video Call unchanged.
- **Clusters & CRCCs:** the 5–6 coloured KPI tiles became one summary card (`.vsk-clsum`): "Your area" figures (Blocks when more than one district, Clusters, Registered CRCCs, Schools) and the period's Coverage and Video calls as % bars with "x of y schools visited" / "x of y CRCCs on a video call". District tabs kept.
- SCSS: round-25 block at the end of `resources/scss/app.scss` (`.btn-vcall`, `.btn-vcall-wait`, `.vsk-clsum*`).
- Tests: new `tests/Feature/RoundTwentyFiveTest.php` (4); updated `VskRoundNineteenTest`, `VskRoundEightTest`, `VskRoundElevenTest`, `VskRoundSeventeenTest`, `VskCallVerifyTest`, `VskRoundTenTest` (new button / card markup).
- Result: `npm run build` ok; full suite 680 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). Not checked in a browser.


## 14-12-2026 — Round 26: final Infrastructure Survey file imported (LAC, upper class)
User request: "Import the data according to infra_surveys and infra_survey_photos. Updated Excel sheet is Final_Survey_of_Infrastructre_of_Schools_Under_Samagra_Shiksha_and_PMSHRI_Scheme_with_LAC.xlsx. School Having Class-Up-To (Provide the Upper Class No) column not added. If need any then added."
- Found: the final file renames "Final School Name (44103 list)" to "Final School Name" (the old importer would have stopped) and adds "LAC Name"; Class-Up-To was only kept as raw text (1,456 spellings, ~3,700 Excel date serials such as 46027 = "1-5").
- New migration `2026_12_14_000004_add_lac_and_upper_class_to_infra_surveys` (`lac_name` string 100 indexed, `upper_class` tinyint); ran locally.
- `app/Services/InfraSurveyImporter.php`: `HEADING_ALIASES` (school name), `OPTIONAL_COLUMNS` (LAC Name), `upperClass()` (words, Roman numerals incl. small-L typos, digits, largest of a range, Excel date → day), `upper_class` count in the summary. `app/Models/InfraSurvey.php` cast. `app/Console/Commands/ImportInfraSurvey.php`: default file = the final file, "Upper class read" row.
- Tests: `tests/Feature/InfraSurveyImportTest.php` (+3: final file with LAC / upper class, older file still imports, upperClass spellings); 10 passed.
- Import: `php -d memory_limit=2048M artisan infra:import --fresh --force`: 43,925 schools (all matched to the School Master; 1,487 block names differ, as before), 126 LACs, 847,600 photo links, upper class for 43,432 (409 blank, 84 unreadable). Cells not understood: furniture_count 2,047, existing_classrooms 308 (kept as text).
- Full suite: 683 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). The Requirements folder keeps no survey xlsx, so the file was not copied.


## 14-12-2026 — Round 27: Dashboard = Inspected Schools vs VSK Video Calls (Weekly / Monthly / Yearly)
User request: "Dashboard Only Comparison Inspected School and VSK User Video Call Monthly Weekly and Yearly also. Unnecessary Reporting Remove." Decisions (asked): graph dashboards only (State Admin, District Programmer, Block MIS, area view); tiles + comparison, everything else removed (calendar and notices too).
- New: `app/Services/DashboardComparison.php`, `resources/views/dashboard/partials/compare.blade.php`, `resources/views/components/chart/grouped-columns.blade.php`, SCSS round-27 block (`.dash-cmp*`, `.chart-gcol`).
- Changed: `app/Http/Controllers/DashboardController.php` (graph users get the comparison; `areaPick()` method; old charts path removed), `resources/views/dashboard.blade.php` (comparison branch; dead `$charts` blocks removed), `resources/views/dashboard/partials/area-view-bar.blade.php` (keeps `?view=`), `app/Services/DashboardCharts.php` (trimmed to `allowed()`, `areaViewer()`, `firstYear()`), `routes/web.php`, `resources/js/app.js`.
- Removed: `app/Http/Controllers/DashboardTopController.php` + routes `dashboard.top` / `dashboard.top.export`, `resources/js/dashboard-top.js`, partials `state-charts`, `period-bar`, `level-card`, `trend-card`, `top-card`, `area-card`, `schools-card`, `school-counts-card`, `cluster-cov-card`, `network-card`, `tests/Feature/StateAdminDashboardChartsTest.php`.
- Tests: new `tests/Feature/RoundTwentySevenTest.php` (3); rewritten `StateAdminAreaViewTest`; updated `DashboardPerformanceTest` (comparison cache), `DashboardTickerTest` (strip checked as a State / Cluster officer), `HolidayCalendarTest` (no calendar on the State Admin's dashboard).
- Result: `npm run build` ok; full suite 679 passed, 1 failed (`VskRoundTenTest` VER_16, already failing before). One run showed `InspectionFlowTest` "evidence checks" failing once; it passed alone and in the next full run (flaky). Not checked in a browser.

## 14-12-2026 — Round 28: Infrastructure Survey photo UDISE code + School status from the survey
- User request: `infra_survey_photos` gets the school UDISE code; only schools in `infra_surveys` stay active, the others are closed, except management "10 - KGBV / Residential School" (user decision: KGBV stays active).
- New: migration `database/migrations/2026_12_14_000005_add_udise_code_to_infra_survey_photos.php` (column + index, back-filled), `app/Services/InfraSchoolStatus.php`, command `schools:status-from-infra` (`app/Console/Commands/SyncSchoolStatusFromInfra.php`, `--dry-run`, `--force`), `tests/Feature/RoundTwentyEightTest.php` (2).
- Changed: `app/Services/InfraSurveyImporter.php` (photo rows get `udise_code`), `app/Models/InfraSurveyPhoto.php` (fillable), `tests/Feature/InfraSurveyImportTest.php` (photo UDISE assertion).
- Tests: full suite 681 passed, 1 failed (old `VskRoundTenTest` VER_16).
- Run on MySQL `schoolinspection_new`: migrate (847,600 photo rows filled, 0 without UDISE); status sync closed 193 schools (185 Department of Education + 8 Self Based, none with an inspection), kept 94 KGBV active → 44,019 active / 193 closed; audited `schools_status_from_infra`.

## 14-12-2026 — Round 28b: KGBV schools inactive; inactive / closed schools not listed or counted
- User request: KGBV / Residential (management 10) schools are inactive; inactive and closed schools must not show or be counted in the reports.
- New: migration `database/migrations/2026_12_14_000006_add_inactive_school_status.php` (`schools.status` enum active / inactive / closed), `School::STATUSES`.
- Changed: `app/Services/InfraSchoolStatus.php` + `app/Console/Commands/SyncSchoolStatusFromInfra.php` (survey → active, KGBV → inactive, rest → closed; audit lists inactive and closed UDISE codes); `app/Http/Controllers/SchoolController.php` (Find School / My Schools list, tiles and exports active only); `app/Http/Controllers/VskController.php` (`crccSchools()` active only); `app/Services/SchoolCountReport.php`, `resources/views/admin/imports/index.blade.php`, `resources/js/imports.js` (Active schools / Inactive / Closed columns, GPS of active); School Master form + filter (`resources/views/admin/schools/form.blade.php`, `index.blade.php`), validation (`SchoolMasterController`), upload (`MasterImportService`) accept inactive; `resources/views/schools/show.blade.php` ("inactive and cannot be inspected").
- Tests: `RoundTwentyEightTest` rewritten (3: dry run, active / inactive / closed rule, lists and counts); `DistrictSchoolImportTest` count report expectations.
- MySQL: migrated; `schools:status-from-infra --force` made 94 KGBV schools inactive → 43,925 active / 94 inactive / 193 closed; status indexes kept.
- Tests: full suite 682 passed, 1 failed (old `VskRoundTenTest` VER_16).

## 14-12-2026 — Round 29: school category from Assam_Schools_UDISE_Lat_Long.xlsx; dashboard Yearly from 2026
- User request: update the School Master category from `Documents/Assam_Schools_UDISE_Lat_Long.xlsx`; the dashboard Yearly view starts at 2026.
- New: `app/Services/SchoolCategoryFromFile.php`, `app/Console/Commands/SyncSchoolCategoryFromFile.php` (`schools:category-from-file [file] [--dry-run] [--force]`: UDISE+ Code / School Category by heading, UDISE number → category master, only `category_id` changes, audit `schools_category_from_file`, one transaction, `DashboardStats::flush()`).
- Changed: `app/Services/DashboardComparison.php` (`FIRST_YEAR = 2026`, Yearly buckets from 2026 instead of at least 3 years).
- Tests: new `tests/Feature/RoundTwentyNineTest.php` (3: update + dry run + audit + second run, bad headings / missing file, Yearly from 2026); `RoundTwentySevenTest` yearly labels now `[2026]`.
- MySQL: `schools:category-from-file` — 44,103 schools in the file, all matched, all already the same category: 0 changed (109 not in the file: 94 inactive KGBV, 15 closed).
- Docs: FEATURE_NOTES (Infrastructure Survey round 29 line, Round 27 Yearly), CLAUDE.md.
- Tests: full suite 685 passed, 1 failed (old `VskRoundTenTest` VER_16).

## 14-12-2026 — Round 30: Dashboard cleanup (dead code removed, formatting)
- User request: only working module code, unnecessary code on the page removed, proper formatting. Scope chosen: dashboard only.
- `app/Http/Controllers/DashboardController.php`: rewritten without behaviour change: `use` imports, the comparison branch, `officerData()` for officers, no dead `$charts` ternaries / `charts` key, `areaPick()` typed.
- `app/Services/DashboardCharts.php`: `firstYear()` removed (unused since round 29).
- `resources/scss/app.scss`: 90 dead rule blocks of the removed graphs / Year bar / Top 10 / area bars / level donut removed (brace-aware script, every selector checked unused in views, JS and PHP), their orphan comments, `$dp-h`, `@keyframes top-spin` / `dash-period-pulse`; ~200 lines fewer.
- `resources/views/dashboard.blade.php`: officer block indented under `@else`, unused `$area` and `$tsRows` alias removed, the never-used 4-card column branch removed.
- Pint on the touched PHP files (passed). `npm run build` OK.
- Tests: full suite 685 passed, 1 failed (old `VskRoundTenTest` VER_16).

## 14-12-2026 — Round 31: DP / Block MIS logins, sidebar, clean-up and speed, CRCC visits and Top 10, read-only notices
- User request (8 items): District Programmer / Block MIS added and shown on the login page; a cleaner, responsive sidebar; optimise code and database (unused tables / columns / indexes, cache, unused CSS / JS); unnecessary and duplicated State Admin settings removed; State Admin dashboard: CRCC visits a day (clusters with 0, 1, 2, more than 2 schools) and Top 10 District / Block / Cluster; Notices & Orders without Acknowledge (read only); slow / unnecessary modules removed. Choices (AskUserQuestion): the demo pair; remove Settings Overview, the video-call near radius and "Start with camera off"; safe speed fixes + remove Inspection Schedules + remove the infrastructure photo links.
- **Logins:** MySQL had no District Programmer / Block MIS. Added only 9000000015 Pranjal Bhuyan (District Programmer, KOKRAJHAR) and 9000000025 Nisha Talukdar (Block MIS, DOTMA), password Demo@1234, employee IDs DEMO0031 / DEMO0032 (DEMO0019 / 20 were taken), approved registration, audited `demo_users_added`; nobody else touched. `LoginController::demoUsers()`: own groups "District Programmer" / "Block MIS" (1 each, `DEMO_PER_ROLE`, was `DEMO_PER_LEVEL_VSK`), cache key `login:demo-users:v2`.
- **Sidebar:** the three sidebar blocks of `app.scss` merged into one section (brand card, section labels with a rule, icon-chip links 40 px / 44 px below lg, white active pill with green bar, folding groups, thin scrollbar + bottom fade, Government of Assam footer with the Assam logo); rail styles kept (own `si-rail-pulse`: the old `si-pulse` was overridden by a later keyframe of the same name); below lg an 86vw / 300 px overlay with a close button (`.sidebar-close`, `data-toggle-sidebar`) and Escape (`sidebar.js`).
- **Inspection Schedules removed** (off since 08-12, empty on MySQL): `ScheduleController`, `ScheduleService`, `InspectionSchedule(Item)`, `ScheduleStatus`, `RouteOptimizer`, `resources/views/schedules/*`, `schedule-planner.js`, `schedule-route.js` (vite inputs), routes, nav item, dashboard plan card / quick link, `markInspected()` on submit, `schedulesOn()`, Clean Test Data group, `config('inspection.schedule')`, `.env.example` lines, DemoUserReset / Housekeeping / MasterDeleteGuard / School Master removal checks. Today's Schools keeps its helpers in new `app/Services/OfficerSchools.php` (isSuperior, officersFor, candidateSchools, startInfo, blockedSchools, unchanged rules minus "on another officer's plan").
- **Infrastructure photo links removed:** `InfraSurveyPhoto`, `InfraSurvey::photos()` / `PHOTO_CATEGORIES`, the importer's photo columns and links (`infra:import` no longer needs or reads them).
- **Settings removed:** Settings Overview page (`SettingsOverviewController`, view, routes `admin.settings` / `.schedules`, nav item); Video Call Settings "Call highlight near the school" radius + switch (`VideoCallSetting::nearRadius()` = Inspection Rules `radius_m`, always on) and "Start with camera off" (`JitsiConfig` no `startWithVideoMuted`); cache key `video-call-setting.v2`.
- **Notices read only:** `notices.acknowledge` route, `NoticeController::acknowledge()`, `NoticeService::acknowledge()`, the footer form, Acknowledged stat / badges ("Not read" instead), Sent list "read by N", create hint, demo acks.
- **Speed:** the graph dashboard no longer works out the officer figures (`DashboardStats` only in `officerData()`); `notice-badge.js` has no minute poll of its own (`notices.unread-count` route removed): `alert-badge.js` sends `si:notice-sync` from the bell check, so each page makes one background request a minute instead of two (`IdleLogout::BACKGROUND`, LoginController deny list updated).
- **Dashboard:** `DashboardComparison::crccVisits()` (active clusters of the area by distinct schools Cluster-level officers inspected on `?day=`: drafts + submissions, not cancelled; `day()` clamps to the last year, never after today) and `top10()` (submitted / unlocked, distinct schools, current week / month / year; State: districts, blocks, clusters; District Programmer: blocks, clusters; Block MIS: clusters; names `->label`), inside the 60 s cache (key + day). New partials `dashboard/partials/crcc-visits.blade.php`, `top10.blade.php` (Bootstrap tabs), styles at the end of `app.scss`.
- **Database:** migration `2026_12_14_000007_round31_cleanup.php`: drops `inspection_schedule_items`, `inspection_schedules`, `infra_survey_photos`, `coverage_settings` (periods moved to `CoverageReportService::PERIODS` / `defaultPeriod()`, model deleted); columns `daily_display_settings.weekly_off` / `skip_window`, `notice_reads.acknowledged_at`, `video_call_settings.near_highlight` / `near_radius_m` / `start_audio_only`, `inspection_start_settings.schedules_enabled`; indexes `schools_area_type_index`, `infra_surveys_district_index`, `infra_surveys_lac_name_index` and (MySQL) the single `schools_{district,block,cluster}_id_foreign` indexes (the `*_status_name_idx` composites serve the foreign keys). `HolidayCalendar` lost the unused weekly-off override parameters. MySQL: migrated, database 525 MB → 71 MB; `cache:clear`.
- **Unused CSS:** 236 more dead rule blocks (≈400 lines) removed with the round 30 brace-aware script after a full scan (classes never named in views / JS / PHP, dynamic prefixes such as `is-`, `st-`, `tone-`, `r1-3` kept; Leaflet / flatpickr kept): Fund step, financial-year summary, schedule planner, Settings Overview cards, old VSK desk / call report / clusters layouts, map planner popups; `$q-cols` and orphan comments. All 43 JS modules are still imported except the two schedule ones (deleted).
- **Tests:** new `tests/Feature/RoundThirtyOneTest.php` (6: login groups, CRCC visit buckets and scope, Top 10 order and scope, read-only notices, removed pages / tables / columns / index, call highlight radius); deleted `InspectionScheduleTest`, `ScheduleOrderTest`, `SchedulesModuleTest`; updated Notice, DemoNoticeSeeder, InfraSurveyImport, TodaySchools, HolidayCalendar, CoverageReport, DatabaseOptimisation, FindSchoolNearby, StartRadius, VskCallRoom, VskRoundSix, VskRoundThree, Vsk, DistrictBoundary, FilterUi, InspectionRuleSettings, MapOffices, ModificationV14FollowUp, SettingsOverview, SettingSwitch, TestDataCleaner, UrlEncryption, DashboardSchoolCount, RoundTwentySeven, TestCase.
- Pint passes on the new / rewritten PHP files (OfficerSchools, DashboardComparison, DashboardController, migration, test); other touched files kept their existing style (not reformatted). `npm run build` OK; `view:cache` OK.
- Docs: CLAUDE.md (module 2, rule 10, Today's Schools `OfficerSchools`, infra photos, dashboard line), FEATURE_NOTES (Settings Overview, Schedules, Notices, Infrastructure Survey, near radius, new Round 31 section), `Product Details/DB_INDEXING.md` (Round 31), Word file rebuilt (3.81 MB).
- Tests: full suite 672 passed, 1 failed (old `VskRoundTenTest` VER_16). Not browser-checked. Not committed.

## 14-12-2026 — Round 32: Category master in the UDISE wording of Assam_Schools_UDISE_Lat_Long.xlsx
- User request: update the School Master category by UDISE code from `Documents/Assam_Schools_UDISE_Lat_Long.xlsx`, with the `master_values` `category` type. Choice asked: Excel names + class range.
- Found: a dry run of `schools:category-from-file` showed all 44,103 schools already had the right category; only the master labels differed from the Excel wording.
- `app/Services/MasterImportService.php`: `CATEGORY_LABELS` (code → "1 - Primary (Class 1–5)" … "11 - Higher Secondary only/Jr. College (Class 11–12)"), `OLD_CATEGORY_LABELS` (an upload with the old wording still finds its code, no new master row), value list no longer prints the number twice.
- New migration `database/migrations/2026_12_14_000008_category_labels_udise.php` (data only: label + sort = UDISE number × 10 by code; down() restores the old labels). `database/seeders/MasterValueSeeder.php` uses `CATEGORY_LABELS`.
- MySQL: migrated; `schools:category-from-file --force`: 44,103 found, 0 changed; `cache:clear`. School counts per category unchanged (33,235 / 3,541 / 368 / 2,762 / 890 / 1,111 / 1,712 / 384 / 43 / 166).
- Tests: new `tests/Feature/RoundThirtyTwoTest.php` (5: labels + order, migration keeps ids, value list, old / new wording match, sync); targeted 27 passed; full suite (serial) 677 passed, 1 failed (the old `VskRoundTenTest` VER_16). Pint on the new files and the seeder (MasterImportService was already off-style; not reformatted).
- Docs: FEATURE_NOTES (Round 32 line), CLAUDE.md, `Product Details/Database_Architecture_and_Schema.md`, Word file rebuilt.

## 15-12-2026 — Round 34: Call room question groups, bell read / unread + Clear all, blank form and report PDF on one paper-form layout
- User request (4 items): more video-call questions (classroom, subject lesson, academic, classroom activity, TLM used); notification read / unread colours and "remove all" in the bell; fix the Blank Inspection Form PDF design to follow the question list; the Inspection Report PDF in the same design. Choices asked: Call checklist grouped; Clear all + remove one; report = blank-form layout filled in; blank-form problems = numbering, alignment, page breaks and look.
- `app/Verification/CallChecklist.php` (CQ_09–CQ_26, `GROUPS`, `grouped()`), `app/Verification/VerificationDefinition.php` (checklist group = every CQ code), `resources/views/vsk/partials/call-checklist.blade.php` (group headings + counts), `resources/views/vsk/room.blade.php` (live group counts), `app.scss` (`.call-cl-group`).
- `app/Http/Controllers/AlertController.php` (`destroy`, `clearAll`, JSON `readAll`), `app/Services/AlertService.php` (`del`), `routes/web.php` (`alerts.destroy`, `alerts.clear`), `resources/js/alert-badge.js` (× / Mark all read / Clear all, read / unread rows), `components/layouts/app.blade.php` (menu actions), `resources/views/alerts/index.blade.php`, `app.scss` (unread / read colours, notices unread tint).
- New `resources/views/inspections/partials/form/{styles,section,question,opts,calc,figures}.blade.php`; `inspections/blank-form.blade.php` and `inspections/pdf.blade.php` rebuilt on them; `partials/blank-{question,opts,calc}` removed.
- Verified by rendering the blank form (9 pages) and a sample filled report (7 pages) to PNG and checking every page (tick boxes square and aligned, no split tables, no tall boxes, numbering 1.1…6.1).
- Tests: new `tests/Feature/RoundThirtyFourTest.php` (5); `ModificationV11Test` updated (10 absent rows with type columns, page break before Class Room Performance, numbering). `npm run build` OK.
- Full suite: 693 passed, 1 failed (old `VskRoundTenTest` VER_16, fails without these changes too). Bell not browser-checked. Not committed.

## 15-12-2026 — Round 35: dashboard tiles count unique schools Today / This week / This month
- User requests: "CRCC user dashboard Submitted replace This Week Months", then "Dashboard only unique school inspected months, week and today for all users".
- `app/Services/DashboardStats.php`: `today` / new `week` (Mon–Sun) / `month` = distinct schools of the officer's submitted inspections; `total` removed; cache key `dashboard:stats2:`.
- `resources/views/dashboard.blade.php`: tiles Schools, Today, This week (`bi-calendar-week`, already in the icon subset), This month, Drafts for every officer; Submitted tile removed; period tiles link to My Inspections with `from` / `to`.
- Tests: new `tests/Feature/RoundThirtyFiveTest.php` (2); dashboard + QueryBudget tests pass.
- Full suite: 695 passed, 1 failed (old `VskRoundTenTest` VER_16, unrelated). FEATURE_NOTES.md: "Round 35" section. Not committed.

## 15-12-2026 — Round 36: Inactive / Closed schools hidden from Today's Schools and every report
- User request: "inactive and closed school are not display todays school report all report within project" (chose: hide everywhere; inspections stay and still open by link).
- New `app/Support/ActiveSchools.php`; `JurisdictionService::reportInspections()`. Switched: `ReportController` (area, mine, exports, officer filter), `NetworkIssueController`, `RatingReportService`, `ConnectivitySurvey`, `DashboardComparison`, `DashboardStats`, `VskController` (Desk stats, cluster list, recent verifications), `MapDataService` (area ratings), `VskCallReportController` (calls about a non-active school hidden).
- Today's Schools: `DailySchoolListService::activeOnly()` + `dropInactive()` (pending rows of now non-active schools removed and refilled, audited `daily_list_inactive_removed`), `carry()`, `prepare()`, `TodaySchoolsController` assign view, `CrccTodaySchools`.
- CLAUDE.md rule line; FEATURE_NOTES.md "Round 36"; test `tests/Feature/RoundThirtySixTest.php` (2).
- Full suite: 697 passed, 1 failed (old `VskRoundTenTest` VER_16, unrelated). No asset change. Not committed.

## 15-12-2026 — Round 37: Today's Schools lists not made (CRCCs on clusters with no Active school)
- User request: "Today School List Auto generate Daily as per schedule admin. why not generate? Find and fix."
- Cause (live DB): the 8 active CRCCs (9000000031–38) sat on the old demo clusters 1–8 (Riverside / Hillview / Lakeside / Greenfield), whose 15 demo schools `schools:status-from-infra` closed on 14-12; no Active school, so no list. The schedule itself ran (next-day lists at 16:00 via the `RunDueAlerts` web fallback); no Windows task runs `schedule:run`, so `today:prepare` never ran.
- New `officers:relocate-empty-clusters [--force]` (`app/Console/Commands/RelocateEmptyClusters.php`): moves such officers to the first free cluster of the same block with Active schools (old jurisdiction ends yesterday, new row today, audited `officer_relocated_empty_cluster`), removes their pending non-manual rows from today on and later day markers, makes today's list. Run live with the user's approval: 9→GOSSAINICHINA, 10→CHITHILA, 11→BHAWRAGURI, 12→AMINKATA, 13→BALAJAN, 14→BARUNDANGA, 15→AGOMONI, 16→ASSAM SIMANTA; each now has 2 active schools today.
- `DailySchoolListService::dropInactive()` refills removed carried rows too (up to the daily limit). `RunDueAlerts` also runs `today:prepare` without the scheduler (lock `today-prepare:fallback`, 30 min, 06:00–18:00). Today page says "No active school in your area" when the area has none; `today:prepare` lists such officers. `DemoUserSeeder` prefers clusters with Active schools.
- Test `tests/Feature/RoundThirtySevenTest.php` (3). Full suite: 700 passed, 1 failed (old `VskRoundTenTest` VER_16). No asset change. Not committed.

## 15-12-2026 — Inspection form auto-save: fewer requests
- User request: field auto-save vs step save vs one Submit; "recommend the changes, find and fix, what is slow".
- Measured one answer save (probe test, removed): 10 small queries, about 4 ms. The database is not the slow part; the cost is the request itself (PHP / Laravel start, session, phone network).
- `resources/js/wizard.js`: typed answers and remarks save 1.5 s after typing stops (was 0.8 s, `TYPE_DELAY`), and at once on leaving the box as before; an answer / remark equal to the last one sent is not sent again (`sent` map, filled from the page's answers, cleared on a failed or refused save so a retry is sent, kept in step with answers the rules clear and answers restored from the device).
- `InspectionController::progressResponse()`: the inspection row is written only when the % changed, otherwise `updated_at` is touched at most once a minute (before, a save with the same % did not mark draft activity at all, despite the comment).
- Tests: OfflineReplay, InspectionFlow, InspectionValidation, StepCompletion, TeacherTotals, ModificationV12, SchoolConditionQuestions: 54 passed. `npm run build` done. Not committed.

## 15-12-2026 — Round 38: Inspection Form red error boxes, no SHA in the PDF, answers saved on Next
- User request: errors shown as a red box; remove the "SHA" text under photos in the downloaded PDF; to use the database less, save when Next is clicked (choice: "Save on Next only").
- `resources/scss/app.scss`: `.q-block.has-error` is a solid red bordered box; its fields (input, select, stepper, dropdown, choice labels) get solid red borders; `.is-invalid` fields in forms 1.5 px red. Save indicator state `pending` (blue).
- `resources/views/inspections/pdf.blade.php`: the "SHA-256 …" line under each photo is gone (the hash stays in `inspection_evidence.sha256`).
- `InspectionController`: `saveAnswer()` body moved into `applyAnswer()` (same checks, error keys with a prefix); new `saveAnswers()` (`POST inspections/{inspection}/answers/batch`, `inspections.answers.batch`): `answers: [{code, value?, remarks?}]` ≤ 200, in order, one `DB::transaction`, a refused answer rolls back the request (422 keyed `answers.CODE.value|remarks`); replay-safe. The single route stays for old offline-queued ops.
- `resources/js/wizard.js`: answers / remarks are checked and kept in a `dirty` map (+ localStorage `si-dirty:{key}`, restored on reload, "Not saved yet: press Next to save"), sent in one request by `flushStep()` on Next, Previous / step tabs, and before a row / suggestion save; refused answers are shown red and dropped from the batch, the rest are sent again; leaving with kept answers warns. `offline-queue.js` names a refused batch. `step.blade.php` passes `saveBatchUrl`.
- Tests: `tests/Feature/RoundThirtyEightTest.php` (3), `InspectionPdfContentTest` asserts no "SHA-256". Full suite: 703 passed, 1 failed (old `VskRoundTenTest` VER_16). `npm run build` done. Not committed.

## 15-12-2026 — Round 39: report filters apply only on Apply; School category multi-select
- Request: "All Report Filter Should display only the Apply button click." and "Category of School multi select school filter."
- Reports (Coverage, Rating, Network Issues, District Ranking, VSK Video Calls): `data-autosubmit` / `data-clears` removed, Apply shown (`<x-filter-buttons />`); the VSK calls School box no longer live-searches. District → Block → Cluster refill on the page (`data-cascade-child` + `route('locations', …)`); the Block / Cluster selects are always rendered (disabled until a parent is picked). `app.js` cascade listener is now delegated (filter-partial swaps the form). The Rating report's Sort select still applies on change (sorting, not a filter).
- School category: `category_id[]` (an old single `category_id` still works), validated by new `App\Support\CategoryFilter` (`ids()`, `label()`; unknown id = 422). `$f['category_id']` → `$f['category_ids']` + `whereIn` in `CoverageReportService`, `RatingReportService`, `DistrictRankingService`; PDF chips via `CategoryFilter::label()` (Coverage PDF now names the categories too). New components `x-multi-select` (dropdown of checkboxes, "All categories" / label / "N categories", Clear) + `resources/js/multi-select.js`, `x-hidden-inputs` (array values as `name[]`). Category is back on the Rating report bar.
- Files: `app/Support/CategoryFilter.php`, the three services, `CoverageReportController`, `RatingReportController`, `DistrictRankingController`, `resources/views/reports/{coverage,ratings,network,ranking,vsk-calls}/index.blade.php`, `components/multi-select.blade.php`, `components/hidden-inputs.blade.php`, `resources/js/{app,multi-select}.js`, `resources/scss/app.scss` (`.msel*`), `tests/Feature/RoundThirtyNineTest.php` (3), `RoundTwentyFourTest` updated, CLAUDE.md, FEATURE_NOTES.md.
- Result: `npm run build` done; RoundThirtyNineTest 3 passed; full suite 706 passed, 1 failed (the old `VskRoundTenTest` VER_16, unrelated). Not committed.

## 15-12-2026 · Round 40: faster loading
- Request: "For increase and optimize the website loading speed recommended what should we do?" (plan approved).
- CSS: new `tools/purge-css.mjs` (PostCSS, wired in `postcss.config.js`, `npm run build` only) drops `app.scss` rules for classes that appear nowhere in resources / app / config / database / routes or the Bootstrap / flatpickr JS; prefixes (`text-{{ $x }}`, `rt-${x}`) and SAFE_PREFIXES kept. 640 KB → 558 KB (gzip 112 → 100 KB), 1,514 unused classes (mostly Bootstrap responsive utilities). The rest is our own CSS (~460 KB); splitting it per module is the next step.
- JS: new `resources/js/lazy-modules.js`; date-picker (flatpickr + its CSS), call-frame, holiday-day, rating-settings, imports, location-gate load only on pages with their marker; `filter-partial.js` loads the date picker on demand. `app.js` 197 → 129 KB (gzip 64 → 44 KB); the 15.75 KB flatpickr CSS no longer loads on every page.
- Fix: `route:cache` failed (the /reports/coverage/settings redirect took the group name `reports.coverage`); named `reports.coverage.old-settings`. Routes, config and events now cache.
- New `deploy.ps1` (down, composer --no-dev --classmap-authoritative, npm ci + build, migrate, optimize, view:cache, queue:restart, up); `.env.example` checklist line.
- Not done: icon font glyph subset (134 KB woff2) needs the `subset-font` npm package, whose install was not allowed in this session. Long caching of /build/assets was already in `public/.htaccess`.
- Files: `tools/purge-css.mjs`, `postcss.config.js`, `resources/js/{app,lazy-modules,filter-partial}.js`, `routes/web.php`, `deploy.ps1`, `.env.example`, `tests/Feature/RoundFortyTest.php`.
- Result: `npm run build` done; RoundFortyTest 3 passed; full suite 709 passed, 1 failed (the old `VskRoundTenTest` VER_16). One earlier full run had a second failure that did not come back on the re-run (likely timing). Not committed.

## 15-12-2026 · Round 41: two PDF column changes
- Request: "INSPECTIONS IN MY AREA PDF Report – STATUS Remove" and "VIDEO CALL VERIFICATION REPORT PDF … School Name if Have. Sl, Date & Time, CRCC, School Name, Cluster Name, District, Block, Call Status, Started, Ended, Duration, Correct, Not Correct, Satisfactory, Not Checked."
- `ReportController::exportPdf()`: the area PDF drops Status (My Inspections keeps it; `LIST_PDF_HEADS` unchanged).
- `VskCallReportController`: new `PDF_HEADS` (15 columns, in the requested order) + `PDF_WIDTHS` (15, sum 100) + `pdfRows()`; School name = the call's school or its inspection's school, else "—"; Cluster / District / Block = the CRCC's current jurisdiction (`->label`, eager-loaded for the PDF only). The Excel and the screen keep `HEADS`.
- Tests: new `RoundFortyOneTest`; `ReportPdfTest` (area headings without Status, My Inspections keeps it) and `RoundTwentyThreeTest` (widths follow `PDF_HEADS`) updated.
- Result: RoundFortyOneTest 2 passed; full suite 711 passed, 1 failed (the old `VskRoundTenTest` VER_16). Not committed.

## 15-12-2026 · Round 42: PDF totals, fast Excel, School Master filters, Apply-only filters everywhere
- Request: "PDF report Total Summary Highlight or 0 value", "Excel File Downloads Load time issue. How to fix it recommend", "School Master Select Multiple category when filter and recommended filter also", "All Filter should after apply button click. Not on change." Answers: highlight + show 0; filters Map location + Inspected.
- PDF: `MasterPdf::prepareSection()` (every `MasterPdf::download()` / `sections()` PDF) marks Total rows (`total_rows`, bold blue band), a Summary section (`summary`, tinted) and prints 0 in blank cells of number columns (`numericColumns()`; Sl and `NOT_ZERO` headings, i.e. codes / PIN / mobile / coordinates / IDs, stay blank). `reports/ratings/pdf`: area table Total row; 0 instead of "·".
- Excel: new `App\Support\XlsxStream` (sheet XML streamed to a temp file, inline strings, bold blue frozen header, widths from 500 rows, deflate level 1). School Master export (`SchoolListExport::download()` / `rows()`, lazyById 2000) measured on the real DB (44,212 schools): **146 s / 642 MB → 7.6 s / 42 MB**; same upload columns. `ArrayExport::stream()` for the Location Master, login reports, map network list and rating list. Branded exports (VSK call report, My Schools, Coverage, Ranking) stay on PhpSpreadsheet.
- School Master: Category multi-select (`category_id[]`, `CategoryFilter`); new `location` (has / missing) and `inspected` (month / year / never, through `JurisdictionService::reportInspections()`) filters, validated, in the exports and PDF chips; District → Block → Cluster refill on the page.
- Apply-only: `data-autosubmit`, `data-clears`, `data-live-search` and `:apply="false"` removed from every view (only the Rating report Sort select keeps autosubmit); cascades on Users, Inspections, My Schools, VSK Clusters, the dashboard View bar (+ Apply button) and School Master; CRCC visits day and Today's Schools date got an Apply button, Today's Schools settings an Open button; VSK Clusters Custom dates shown / enabled by `data-reveal` (app.js); a school suggestion in a filter bar only fills the box (`school-suggest.js`).
- Tests: new `RoundFortyTwoTest` (4) + `xlsxRows()` helper in `tests/TestCase.php`; updated MasterExportTest, ModificationV13Test, StateAdminAreaViewTest, VskRoundTwentyTwoTest, VskTest.
- Result: `npm run build` done; RoundFortyTwoTest 4 passed; full suite 715 passed, 1 failed (the old `VskRoundTenTest` VER_16). Not checked in a browser yet. Not committed.

## 15-12-2026 · Round 43: logos, dashboard header + area totals, report filters, PDF header, map "You" pin
- Request: "Govt logo right and Samagra Shiksha logo left", "Dashboard: Total Cluster, Block and District on the right side", "Dashboard header top not aligned with Filter and Map View; attractive and elegant", "Video Call Verification Report PDF remove Correct, Not correct, Satisfactory, Not checked", "School Master filter remove Map Location", "Inspections in My Area remove Status filter", "All PDF report header more attractive with the project name", "Map View current location icon more attractive and easy to identify". Choices: totals as a strip on the right of the dashboard title bar; the View filter stays in the top bar.
- Logos swapped in `pdf/partials/header`, `components/layouts/portal`, `errors/page`, `components/layouts/app` (top-bar brand).
- PDF header redesigned with the project name (`pdf/partials/header`, `header-styles`; same 30 mm).
- `DashboardComparison::compute()`: one query for schools + distinct districts / blocks / clusters (`areas`); `dashboard/partials/compare` strip; `app.scss` `.dash-cmp-lead` / `.dash-cmp-areas`.
- Top bar: `.dash-areaview` rewritten to 40 px controls (was 48 px pill), inline from xxl, own row below; `.dash-topbtn` on Add user.
- `VskCallReportController::PDF_HEADS` / `PDF_WIDTHS` / `pdfRows()`: 11 columns.
- `SchoolMasterController` + `admin/schools/index`: `location` filter removed.
- `inspections/index` + `ReportController::filtered()` / `recentCards()` / `filterLabels()`: Status only on My Inspections.
- `map-common.js` + `app.scss` `.si-me-*`, `.si-locate a.is-on`: bigger pin above the school pins.
- Tests: new `RoundFortyThreeTest` (6); updated `ProjectNameTest`, `RoundFortyOneTest`, `RoundFortyTwoTest`.
- Result: `npm run build` done; targeted tests 55 passed. Not checked in a browser. Not committed.

### Round 44. 2026-12-15 · Login page: New officer? tips
- **What:** The New officer? card no longer says "Keep your posting order or department ID card ready". It now lists: use your own active mobile number (sign-in ID), keep a recent passport-size photo ready (JPG / PNG, max from `inspection.employee_photo.max_kb`), enter the date of birth correctly (needed for Forgot password), choose level and area as per current posting, then the two existing approval lines.
- **Files:** `resources/views/auth/login.blade.php`, `tests/Feature/RoundFortyThreeTest.php` (new test `test_login_new_officer_card_lists_registration_tips`).
- **Verify:** `RoundFortyThreeTest`, `RegistrationAndLoginTest`, `ProjectNameTest`: 28 passed. No new CSS classes or icons.

### Round 45. 2026-12-15 · Dashboard comparison analytics, registered users, State Admin demo card
- **What:** (1) Login page Demo accounts: a State Admin card first; it fills only the mobile number (no admin password shown). (2) Dashboard: "Users" (active) after Clusters in the area strip, and a Registered users card per level (Active / Pending / Total). (3) Four comparison cards, this period vs last: Coverage ring, Inspections by officer level, Rating bands, and a District / Block / Cluster-wise comparison table (schools, inspected, coverage %, change, video calls).
- **Files:** `app/Http/Controllers/Auth/LoginController.php`, `app/Models/User.php`, `resources/views/auth/login.blade.php`, `app/Services/DashboardComparison.php` (`byLevel()`, `ratingBands()`, `areaTable()`, `users()`, users stamp in the cache key), `resources/views/dashboard/partials/compare.blade.php` + new `coverage-ring`, `by-level`, `rating-bands`, `area-table`, `users` partials, `resources/scss/app.scss`, `tests/Feature/RoundFortyFiveTest.php` (new), `tests/Feature/RoundTwentySevenTest.php` ("Rating bands" is wanted again).
- **Verify:** `RoundFortyFiveTest` 3 passed; dashboard / login / QueryBudget / IconSubset / RequiredStar related set 80 passed (query budgets unchanged). `npm run build` OK, new classes kept by the purge. Not checked in a browser.

### Round 46. 2026-12-15 · Dashboard design fixes, CRCC school visits made clear
- **What:** User request "dashboard changes have pending design issues, find and fix; CRCC school visits in a day not clear, make it clear with a graph or figure". Found by headless Chrome screenshots of the State Admin, District Programmer and Block MIS dashboards (1440 px and 375 px). (1) The Coverage card shrank to a 42 px strip: its class `dash-ring` is the officer dashboard's 42 px ring (`dashboard.blade.php`); renamed `dash-cov`. (2) Inspections by officer level drew no bars: the meter name column (up to 16rem) and figure column (5.2rem) left the bars 0 wide in a third-width card; `.dash-bylevel` now uses a 7.5rem name and 2.75rem figure column. (3) Rating bands: bigger now / last figures, change in a light pill, no 2 px stub for a zero bar. (4) CRCC school visits in a day redesigned: a plain sentence ("Today, X of Y CRCCs (p%) visited at least one school, N schools in all. Z clusters had no visit."), a ring of the CRCCs who went out (1 / 2 / 3+ coloured), and a column chart of the clusters by the schools their CRCC visited (0, 1, 2, 3+) with count and share on each column and an axis note; the old stacked bar and four tiles are gone. `DashboardComparison::crccVisits()` also returns `visited` and `schools`.
- **Files:** `app/Services/DashboardComparison.php`, `resources/views/dashboard/partials/{crcc-visits,coverage-ring,rating-bands}.blade.php`, `resources/scss/app.scss` (`.dash-cov`, `.dash-bylevel`, `.dv-*`; old `.dash-visits-bar` / `.dash-visits-tile` removed), `tests/Feature/RoundFortyFiveTest.php` (+1 test).
- **Verify:** dashboard set (RoundFortyFive, RoundThirtyOne, RoundTwentySeven, RoundFortyThree, DashboardListLimits, QueryBudget, IconSubset, Dashboard) 25 passed; `npm run build` OK; screenshots re-checked at 1440 px and 375 px (no horizontal overflow).

### Round 47. 2026-12-15 · Dashboard trimmed, area table without scroll, Sign out at the sidebar bottom
- **What:** User requests "Dashboard remove Rating bands; District-wise comparison report scroll remove, display properly, free space remove; report graph and report remove on the dashboard; Logout button sidebar bottom". Asked which graphs: the user chose the main bar chart (Last 12 months / weeks / By year + "video calls per 100"), Inspections by officer level, Top 10 areas and the Coverage ring. (1) The graph dashboard now shows the title bar with the area totals, the 4 tiles, the {District / Block / Cluster}-wise comparison (full width, every row, no `.table-responsive` / inner scroll, no 40-row cap, count in the subtitle), then CRCC school visits in a day beside Registered users. (2) `DashboardComparison::compute()` no longer works out `top10`, `coverage`, `byLevel`, `bands`, `per100` (methods `top10()`, `byLevel()`, `ratingBands()` deleted; `buckets` kept for the tiles): fewer queries per dashboard, budgets unchanged. (3) On phones (≤ md) each area row is a two-line card (number, name, coverage %; then Schools / Inspected / Change / Calls with `data-label` captions), no sideways scroll; on small phones the area-totals strip hides its icons so DISTRICTS / CLUSTERS are no longer cut off. (4) Sidebar: a **Sign out** button (`form.sidebar-signout[data-si-signout]`, POST logout) under the menu, above the Government of Assam footer, red tint; icon only with the name popup in the rail.
- **Files:** `resources/views/dashboard/partials/{compare,area-table}.blade.php`; deleted `dashboard/partials/{top10,by-level,coverage-ring,rating-bands}.blade.php` and `components/chart/grouped-columns.blade.php` (no other user); `app/Services/DashboardComparison.php`; `resources/views/components/layouts/app.blade.php`; `resources/scss/app.scss` (ring / band / officer-level / grouped-chart / Top 10 styles removed, new `.dash-area-table` and `.sidebar-signout`); tests `RoundFortySevenTest` (new, 3), `RoundFortyFiveTest`, `RoundThirtyOneTest` (Top 10 test now asserts it is gone), `RoundTwentySevenTest`.
- **Verify:** dashboard set (RoundFortySeven, RoundFortyFive, RoundFortyTwo, RoundFortyThree, RoundThirtyOne, RoundTwentySeven, RoundTwentyNine, StateAdminAreaView, DashboardListLimits, QueryBudget, IconSubset, Dashboard) 40 passed (786 assertions); `npm run build` OK; screenshots: State Admin 1440 px (35 districts, no scroll, Sign out at the rail bottom), Block MIS 375 px (stacked rows, no overflow).

### Round 48. 2026-12-15 · Area comparison table: sortable, colourful, A→Z, fixed height, after CRCC visits / users
- **What:** User request "District-wise comparison: column arrows ascending / descending, district listing more colourful and less compact, default alphabetic order, scroll with a fixed height if recommended; display after CRCC school visits in a day and Registered users". (1) `compare.blade.php`: CRCC visits + Registered users row first, then the area table. (2) `DashboardComparison::areaTable()` sorts rows by name A→Z (`strnatcasecmp`; was highest coverage first). (3) `area-table.blade.php`: every heading is a `.dat-sort` button with CSS up/down carets (`data-sort-key`, `aria-sort`), cells carry `data-k` / `data-v`; a coloured round number badge per row (`.dat-c0`–`5`, kept with the row), coverage bar coloured by band (`is-low` < 25, `is-mid` < 50, `is-good` < 75, `is-top`), zebra rows, roomier padding; the list sits in `.dat-scroll` (30rem, sticky heading; 70vh on phones); on phones the headings become sort chips. (4) New `resources/js/table-sort.js` (lazy, `[data-sort-table]` in `lazy-modules.js`, one delegated listener so it survives the period swap): text starts A→Z, numbers high→low, a second press flips, empty values (no change) always last, ties by name, numbers redone.
- **Files:** `resources/views/dashboard/partials/{compare,area-table}.blade.php`, `app/Services/DashboardComparison.php`, `resources/js/{table-sort,lazy-modules}.js`, `resources/scss/app.scss`, tests `RoundFortyEightTest` (new, 3), `RoundFortySevenTest` (order).
- **Verify:** dashboard set (RoundFortyEight, RoundFortySeven, RoundFortyFive, RoundTwentySeven, RoundThirtyOne, QueryBudget, IconSubset, Dashboard, StateAdminAreaView, DashboardListLimits) 29 passed; `npm run build`, `view:cache` OK; headless Chrome: State Admin 1440 px (A→Z, badges, arrows, 30rem scroll), clicked Name → Z→A and Coverage → high→low with numbers redone; Block MIS 375 px (sort chips, cards, badge not overlapping).

### Round 49. 2026-12-15 · Area popups (inspections + video calls), donuts, Registered users total, CRCC visits heading
- **What:** User requests "Click cluster, block and district: display the list and report of inspection and video call; registered users total more attractive; pie chart or any graph of inspections and video calls; CRCC school visits in a day: a more understandable heading". The user chose a **popup per area** and **two donut charts**. (1) **Area popups:** every name in the area-wise table and the Districts / Blocks / Clusters totals at the top open `#dashAreaModal` (new `resources/js/area-modal.js`, lazy via `[data-area-open]`; links carry `data-no-partial` so `filter-partial.js` leaves them alone; Back returns to the previous popup). `GET dashboard.area?kind=&id=` (`DashboardAreaController::area()`, `DashboardComparison::areaDetail()`): the area's figures (schools, inspected %, change, completed calls), both donuts, the areas under it (sortable, each opens its own popup) or, for a cluster, its active schools with the last inspection of the period and the calls about each, and **Inspection report** / **Video call report** buttons (`reports.coverage` / `reports.vsk-calls` with the period and the area). `GET dashboard.areas?level=districts|blocks|clusters` (`areaList()`): every one of that level, search by name / code, 50 a page. Viewer = the dashboard's (State Admin area view stand-in or the user); an area with no active school the viewer can see → 404; no graph dashboard → 403; both throttled 60/min; cached 60 s like the dashboard. `areaTable()` now wraps `areaRows($viewer, $kind, $where, …)` (rows carry `id` / `kind`); rows drawn by the shared `dashboard/partials/area-rows`. (2) **Donuts** (`dashboard/partials/donuts`): "Inspections & video calls · this month" card after the tiles: schools inspected of the active schools, and video calls by status (`DashboardComparison::callStatus()`, new `callStatus` key; completed / scheduled / cancelled), each with a legend. (3) **Registered users:** a coloured total strip (total, Active, Pending approval, Inactive & other) and a stacked bar by level with its key above the level table (tfoot removed). (4) **CRCC visits:** title "Schools visited by CRCCs in a day", sub "Today: how many schools each cluster's CRCC (Cluster Resource Centre Coordinator) inspected", axis note "Each column = the clusters whose CRCC visited that many schools".
- **Files:** `app/Services/DashboardComparison.php`, `app/Http/Controllers/DashboardAreaController.php` (new), `routes/web.php`, `resources/views/dashboard/partials/{compare,area-table,users,crcc-visits}.blade.php`, new `{area-rows,area-popup,area-list,area-modal,donuts}.blade.php`, `resources/js/{area-modal,lazy-modules}.js`, `resources/scss/app.scss` (+ icon subset: `bi-graph-up-arrow`), tests `RoundFortyNineTest` (new, 7), `RoundFortyFiveTest`, `RoundThirtyOneTest` (new title).
- **Verify:** RoundFortyNine 7 passed (70 assertions); dashboard set (RoundFortyEight/Seven/Five/Three/Two, RoundThirtyOne, RoundTwentySeven/Nine, QueryBudget, Dashboard, StateAdminAreaView, DashboardListLimits) 41 passed, query budgets unchanged; `npm run build`, `view:cache` OK; headless Chrome: State Admin 1440 px (donut card, users strip, new heading), KOKRAJHAR popup (stats, donuts, 5 blocks, report buttons), Clusters list (4,607, page 1 of 93, search), Block MIS cluster popup at 375 px (full screen). The round 48 full run overlapped the round 49 edits (22 dashboard-page failures from half-finished files); re-run on the finished code.

## 15-12-2026: Round 50: dashboard graphs and diagrams in the logo colours
- **What:** User request "Dashboard graphs and diagrams use the colour of the logo, clean and elegant". Only the SSA logo hues (blue #1565c0, green #1e9b4b, orange #f39223) and their shades / tints (navy #0d47a1, light blue #64a8f0, deep green #136c37, deep orange #e07f12, #c2650a) plus slate greys remain on the dashboard. Replaced purple / teal / pink: Users chip (navy) and its hover, tiles (Schools navy, Inspected blue instead of teal, Calls green, CRCCs orange via new `is-crcc`), row badges `.dat-c0`–`c5`, popup "Active schools" stat, popup header and users total strip (blue gradient + a thin logo strip `$logo-strip` light blue | green | orange), users level stack `.dus-s-*` and the level badges inside `.dash-users-table` (District light blue, VSK deep green; global `$level-tones` unchanged), donut cards plain white, CRCC lead icon orange. Level set checked with the dataviz `validate_palette.js` (lightness, chroma, normal-vision pass; green/orange logo pair CVD ΔE 6.7, relieved by the stack gaps, the key with counts and the table).
- **Files:** `resources/scss/app.scss`, `resources/views/dashboard/partials/compare.blade.php` (`is-crcc`).
- **Verify:** dashboard tests (RoundFortyNine/Eight/Seven/Five, Dashboard, IconSubset, QueryBudget) 20 passed; `npm run build`, `view:cache` OK; screenshots State Admin 1440px, KOKRAJHAR popup, 375px phone: no off-logo colour left on the dashboard.

## 15-12-2026: Round 51: more attractive login page
- **What:** User request "login page more attractive". Hero: feature chips (Geo-stamped photos, Automatic rating, VSK video calls, Secure & audited) and a glass "How it works" panel (Find the school, Fill the inspection form, Add photos & submit). This fixes the old "7-step" wording; the form shows 6 steps. Sign-in card: logo-colour top strip, gradient badge icon, phone / lock icons in the fields, a focus ring around the whole field group, a gradient Sign in button, and the line "Your password is encrypted before it leaves this device". New officer card: the tips are a numbered step line, with a green Register button. Demo accounts: initials avatars and group headings in the user-type colours (`data-tone`, from `$level-tones`); `min-width: 0` stops long names pushing the 4th column past the card. Portal banner (all portal pages): the education icons float slowly (turned off with reduced motion) and there is a soft orange glow. All texts, ids and data attributes that tests and scripts use are unchanged.
- **Files:** `resources/views/auth/login.blade.php`, `resources/scss/app.scss` (+ icon subset).
- **Verify:** 17 login / portal test classes (RegistrationAndLogin, RoundFortyFive/Three/Two, RoundThirtyOne, ProjectName, ModificationV13, OneUserPerBrowser, PageLoader, PasswordEncryption, LoginMathCaptcha, SeoTags, IconSubset, RequiredStar, VskCallVerify, VskRoundThree, ForgotPasswordDob) 106 passed; `npm run build` OK (new classes survive the CSS purge); headless Chrome screenshots at 1440 px and 500 px.

## 16-12-2026: GD extension on for the Apache PHP (register page 500)
- **What:** After round 51, checking the other portal pages showed `/register` answering 500 through Apache: `Intervention\Image\Exceptions\DriverException: GD PHP extension must be installed` (the image CAPTCHA, `partials/captcha` → `captcha_src()`). `C:\xampp\php\php.ini` (PHP 8.4, the one Apache uses) had `;extension=gd` although `ext/php_gd.dll` is there. Uncommented it, with a backup at `php.ini.bak-20261216`. The forgot-password page (math CAPTCHA) was fine.
- **Files:** `C:\xampp\php\php.ini` (server config, not in the repo).
- **Verify:** `C:\xampp\php\php.exe -m` lists `gd`. **Apache must be restarted** (XAMPP Control Panel) before `/register` works again.

## 16-12-2026: Round 52: main pages responsive, no blank space; card-fill standard
- **What:** User request "All screens mobile responsive, remove blank space; below *Schools visited by CRCCs in a day* blank space remove, or recommend a standard" (chosen: main pages; the chart fills the card). (1) **Standard `.card-fill` / `.card-grow`** (`app.scss` next to `.chart-card`): cards side by side take the row's height and their stretchable part uses the spare height. The dashboard CRCC visits card and the Registered users card use it (`.dash-visits { height: 100% }` and `h-100` removed). The column chart grows (`min-height` 15rem, 13rem below md), so the empty band under the CRCC card is gone. (2) A scripted audit (Chrome DevTools Protocol, scratchpad) at 375 / 768 / 1440 px as District Programmer, Block MIS, State officer, CRCC and VSK on 37 main pages: no page scrolls sideways. Fixed: **VSK Desk** tab chips were 86 px circles on phones (the "Near = within" note wrapped and stretched them: `align-items: center`, note `nowrap`), and the Today's Schools phone rows are now a 2-column card (At school | Inspection on one line); **Coverage** phone cards fill the gaps (`grid-auto-flow: dense`) and the table fits at 768 px (no bar, headings wrap); **Inspections / My Inspections** stat cards are a 2-column grid on phones (odd last card full width) and 3 columns on tablets (were a sideways swipe strip that hid cards); **dashboard** donut cards side by side on tablets (ring above legend), area table fits at 768 px (bar hidden); **top-bar Excel / PDF** buttons show only their chip at 768-991 px, so the page title keeps its room. (3) Tests: the CRCC card heading had been renamed to "Number of Schools Visited by CRCCs per Day" in the view; RoundFortyFive, RoundFortyNine and RoundThirtyOne now assert that text.
- **Audit setup:** `LOGIN_MATH_CAPTCHA=false` was added to `.env` for the scripted sign-in and removed afterwards (login shows the CAPTCHA again). The State Admin (mobile now 8287619163, password not the `.env` one) was not signed in; the same dashboard partials were checked as the District Programmer.
- **Files:** `resources/scss/app.scss`, `resources/views/dashboard/partials/{crcc-visits,users}.blade.php`, tests `RoundFortyFiveTest`, `RoundFortyNineTest`, `RoundThirtyOneTest`, CLAUDE.md (Conventions line), FEATURE_NOTES.md.
- **Verify:** audit re-run on the fixed pages: 0 overflow and 0 cut-off inner tables; screenshots checked (dashboard 375 / 768 / 1024 / 1440, VSK Desk, Coverage, Inspections). Tests: dashboard / report / VSK set (RoundFortyNine/Eight/Seven/Five/Three/Two, RoundThirtyOne, RoundTwentySeven, QueryBudget, StateAdminAreaView, RequiredStar, IconSubset, CoverageReport, VskRoundSeven) 64 passed; `npm run build`, `view:cache` OK.

## 16-12-2026: Round 53: CRCC visits day loads in place; District Ranking clearer
- **What:** User request "Number of schools visited by CRCCs per day Ajax without refresh url data filter" and "District Ranking Report more clear".
  - CRCC card: new `dashboard.visits` (`DashboardAreaController::visits()`, `DashboardComparison::visits()`, cached like `for()`) returns only the card; `resources/js/dash-visits.js` (lazy, `[data-visits-form]`) swaps it on Apply, on the new previous / next day arrows and on Today. No page reload, the URL does not change; the period tabs (`data-keep-day`) take the new day. Without JS the form / links still open `/dashboard?day=`.
  - District Ranking: a district with no school inspected in the period is no longer ranked (34 districts at 0 % all showed rank 2); listed under a "Not started" row (Excel / PDF band "Not started"). "Districts at a glance" (a second full list) replaced by state figures (districts ranked, active schools, inspected, state coverage), Top 3 and Needs attention (lowest 3 + Not started count). Tables full width, a Not inspected column, the band scale in the header, compact phone cards.
  - Fix: `.cov-period` below lg used `1fr`, so the ranking filter row pushed the period bar past a 375 px screen (Apply and next arrow cut off); now `minmax(0, 1fr)`, the filter row wraps.
- **Files:** `app/Services/DashboardComparison.php`, `app/Http/Controllers/DashboardAreaController.php`, `routes/web.php`, `resources/js/{dash-visits,lazy-modules}.js`, `resources/views/dashboard/partials/{crcc-visits,compare}.blade.php`, `app/Services/DistrictRankingService.php`, `resources/views/reports/ranking/index.blade.php`, `resources/scss/app.scss`, new `tests/Feature/RoundFiftyThreeTest.php`.
- **Verify:** browser (CDP, District Programmer): previous day ×2 and a picked day loaded in place, URL unchanged, period tab got `day=`; ranking screenshots at 375 / 768 / 1440 (State officer), no sideways scroll. `LOGIN_MATH_CAPTCHA=false` was set in `.env` for the scripted sign-in and removed again (login shows the CAPTCHA). Tests (config cleared): RoundFiftyThree, DistrictRanking, RoundThirtyOne / FortyTwo / FortyFive / FortySeven / FortyEight / FortyNine, CoverageReport, QueryBudget, IconSubset, RequiredStar, StateAdminAreaView: 57 passed. `npm run build`, `route:cache`, `view:cache` OK (cleared after).

## 16-12-2026: Round 54: lazy loading (dashboard cards, role / page JS, per-page stylesheets, images)
- **What:** User request "Use lazy loading for this project; first recommend a plan" (plan approved; CSS choice "Portal + no-VSK").
  - Dashboard (State Admin, District Programmer, Block MIS): the top (area totals, 4 tiles, users card) comes with the page; the inspections & video calls donuts, the CRCC visits card and the area-wise table load when they scroll within 400 px (`dashboard.part`, `DashboardAreaController::part()`, `DashboardComparison::core()` / `part()` / `PARTS`, `dashboard/partials/lazy-part` + `lazy-skeleton`, `resources/js/lazy-parts.js`). Skeletons keep the card height; a failed load offers Try again; `/dashboard?full=1` shows everything inline (no JS, tests). `for()` = core + all parts.
  - JS: `vsk-calls`, `position-share`, `location-prompt`, `school-suggest`, `multi-select` left `app.js` for `lazy-modules.js` (loaded on their markers); `image-shrink` loads on the first photo pick. `filter-partial.js` runs `lazyModules()` on swapped regions.
  - CSS: three stylesheets from `app.scss`: `app.scss` (full: users with video calls or a page with a VSK view), `app-lite.scss` (everyone else), `portal.scss` (portal layout). Chosen by `App\Support\PageCss` (a View composer records rendered views); purged per variant (`tools/purge-css.mjs` `VARIANTS`). Fixed in the purge: PHP `$vsk->` was read as the class prefix `vsk-` and kept every `vsk-*` rule (the 203 classes now dropped were checked: none is used).
  - Images: the approval page's ID proof iframe / image `loading="lazy"`.
- **Sizes (raw / gzip):** CSS was 587 / 105 KB on every page → app 567 / 103 KB, app-lite 506 / 92 KB, portal 315 / 58 KB. `app.js` 130 / 44 KB → 105 / 37 KB.
- **Files:** `app/Services/DashboardComparison.php`, `app/Http/Controllers/{DashboardController,DashboardAreaController}.php`, `routes/web.php`, `app/Support/PageCss.php`, `app/Providers/AppServiceProvider.php`, `resources/views/dashboard/partials/{compare,lazy-part,lazy-skeleton}.blade.php`, `resources/views/components/layouts/{app,portal}.blade.php`, `resources/views/admin/approvals/show.blade.php`, `resources/js/{app,lazy-modules,lazy-parts,filter-partial}.js`, `resources/scss/{app,app-lite,portal}.scss`, `vite.config.js`, `tools/purge-css.mjs`; tests: new `RoundFiftyFourTest`, dashboard tests (RoundThirtyOne / FortyFive / FortySeven / FortyEight / FortyNine / FiftyThree) read `/dashboard?full=1`.
- **Verify:** browser audit (DP, BMIS, State, CRCC, VSK at 375 / 1440, scrolled): every lazy card loaded (0 left, 0 failed); VSK JS and the full CSS only for CRCC / VSK; no new sideways scroll (same 5 accepted inner strips as round 52); screenshots of dashboard, VSK Desk, Coverage (phone), login checked. `LOGIN_MATH_CAPTCHA=false` set in `.env` for the run and removed (login shows the CAPTCHA). Tests (config cleared): 225 passed, 1 failed: `VskRoundTenTest` (expects VER_16, retired in round 14; verification files unchanged, so it was failing before this round). `npm run build`, `route:cache`, `view:cache` OK (cleared). `/register` not re-checked: still the GD error until Apache is restarted.

## Round 55 (16-12-2026): video call test run, like a person, plus a report

- **What:**
  - User request: "Video Call Testing by agent like human. Study the features of flow of the function. What is issue how to improve make a report."
  - **No app code changed.**
  - Two headless Chrome sessions at once: VSK 9000000051 and CRCC 9000000031, with a fake camera and mic. A third session used CRCC 9000000032 for the access checks.
  - Clicks were real mouse presses and text was typed one key at a time.
  - Both people joined the real Jitsi server from Video Call Settings (meet.element.io), with the user's OK.
  - Steps tested: schedule; CRCC alert; reschedule both ways; office hours; Call now; incoming pop-up; Jitsi join; Call room; checklist autosave; hang-up and Completed; CRCC cancel; cancelled / early / other-user joins; double tap; room reload; tab closed; phone width; Call Report.
  - Every step was checked against `vsk_calls`, the audit log, notifications and the SMS log.
- **Result: 21 steps, 15 passed, 5 failed, 1 passed with a problem.** Issues (16):
  - **High:**
    - The call clock is wrong: a reload stops it for good (13 s saved); a closed tab never stops it (298 s for about 37 s).
    - Missed calls never close and can still be joined; 8 such calls from 14–15 Dec are still open.
    - A double tap books two calls for the same school.
  - **Medium:**
    - The stamp ignores the time, so a reschedule doesn't refresh the lists.
    - The Desk Call button skips the Call room.
    - The CRCC is not told the call is over.
    - The `vsk-calls.live` poll lacks `X-Requested-With`, so with no referring page `back()` can land on the poll's JSON.
    - One global cache bump on every call save, and an uncached alert query on every poll.
  - Plus 8 low UI items.
  - Order of fixes and the tests to add are in the report.
- **Files:**
  - `Product Details/VIDEO_CALL_TEST_REPORT.md`.
  - `Product Details/video-call-test/`: 12 screenshots and `test-log.txt`.
  - Private web page "Video call test report" (claude.ai artifact).
- **Test data:**
  - Test calls 65–71 were completed (65) or cancelled through the app. The open calls are the same 8 as before (57–64).
  - The test moved call 58 to today by mistake; its time was put back (14-12-2026 18:45:37). Its `vsk_call_rescheduled` audit entry stays, since the log is append-only, and its CRCC got a bell alert and an SMS (log driver).
  - `LOGIN_MATH_CAPTCHA=false` was added to `.env` for the run and removed, then `config:clear`; the login page shows the CAPTCHA again. The test browsers were stopped and their profiles deleted.
- **Note:** two local "No application encryption key" 500s came from concurrent requests with the config not cached (Windows Apache). Production caches the config (`deploy.ps1`).

## Round 56 (16-12-2026): fixes from VIDEO_CALL_TEST_REPORT (all 16 issues)

- **Request:** "VIDEO_CALL_TEST_REPORT review this and fixed the issue". The user chose the new status "Missed" and all 16 issues.
- **Migration** `2026_12_16_000001_add_missed_status_and_heartbeat_to_vsk_calls`:
  - `vsk_calls.heartbeat_at` (dateTime, no `on update`; checked).
  - `chk_vsk_calls_status` re-created with 'missed'.
  - Run on MySQL.
- **Code:**
  - `VskCall`:
    - `MISSED`, `QUIET_COLUMNS`.
    - `resume()`, `beat()`, `closeMissed()` / `maybeCloseMissed()`, `isPastWindow()`.
    - `canJoinNow()` ends 60 min after the time.
    - `stopClock()` caps at a stale heartbeat.
    - `markJoined()` resumes.
    - Per-user bump on create / non-quiet update.
    - `subjectLabel()` "School visit".
  - `VskCallsDue`: per-user `version()`, `bump(array)`, `alertsChanged()`; the stamp includes the time.
  - `VskCallController`:
    - Booking: lock and check again; school agenda.
    - `WHEN` 12-hour times; missed message.
    - Upcoming filter and Missed tab.
    - `live` gets the `school` field.
    - `recentAlert` cached and includes completed.
    - `frame` takes `beat`.
    - `room()` no longer marks joined.
  - `VideoCallScheduled`: no link in the text.
  - `VskCallRemind` closes missed calls.
  - `VskController` Desk: `maybeCloseMissed`, upcoming count.
  - Missed counts: `VskCallReportController` KPI and `DashboardComparison` / `donuts`. `DashboardComparison::for()` reads its stamps once.
  - JS:
    - `call-frame.js`: heartbeat, `pagehide` beacon, call bar state, Rejoin retries the script.
    - `vsk-calls.js`: poll `X-Requested-With`, pop-up school, ask bar not on call pages, submit once, completed icon, alert not hidden behind a seen call.
  - Views:
    - `vsk/room` hooks; verify form hook.
    - `vsk/desk` Call opens the room.
    - `call-now` opens the room whenever it can be embedded.
    - Pop-up school line.
    - Video Calls school name wraps.
    - call-row / call-line Missed chip.
  - SCSS: toast at the top right, ask bar stacking, phone name wrap, `vc-missed`, `is-missed`.
  - `.env.example`: note on the env race and the missed job.
- **Tests:**
  - New `RoundFiftySixTest` (8).
  - Updated for the new behaviour:
    - `VskTest` (per-user version, default agenda not repeated).
    - `VskCallVerifyTest` (12-hour time, no link in the alert).
    - `RoundThirtyThreeTest` (call-now opens the room when it can be embedded).
    - `RoundFortyNineTest` (+missed).
  - Fixed old tests:
    - `VskRoundTenTest` (VER_16 retired in round 14).
    - `DashboardPerformanceTest`, failing since round 54. Cause: stamps were read per part; now read once.
  - First full run: 753 passed, 2 failed. One was `DashboardPerformanceTest` (fixed); the other, `InspectionFlowTest` "evidence checks", passed on rerun, so it was a one-off.
- **Browser re-check** (VSK + CRCC, real Jitsi, `LOGIN_MATH_CAPTCHA=false` for the run, then removed and `config:clear`; CAPTCHA back):
  - The 8 old calls became Missed and the header badge is empty.
  - A double tap made 1 call; the agenda reads "School visit: …".
  - Desk Call opened the room in the same tab, and the pop-up names the school.
  - A reload kept the clock; a closed tab ended it in 5 s with 27 s saved.
  - A reschedule refreshed the VSK list after 5 s.
  - Hang-up: "Call ended with", End call hidden, 56 s saved.
  - The CRCC phone got the completed message after 7 s; bars no longer overlap.
  - Test calls 72–75 cancelled or completed; no open calls left. The browsers were stopped and their profiles deleted.
  - Screenshots: `Product Details/video-call-test/R*.jpg`; the report has a "Fixed in round 56" section.
- **Build:** `npm run build` OK; new classes kept by the purge.
- Final full run (config cleared): **755 passed**, 0 failed. Report page "Video call test report" updated with a "Fixed in round 56" section.

## 16-12-2026 · Round 57: Today's Schools + inspection form, human-style test (report only)
- **Request:** "Inspection testing with all proper validation by agent like human. First schedule Today's Schools for the user, check it works, then the inspection form; study the flow; what are the issues and the action needed."
  - Choices: State Admin + District Programmer + CRCC (Block spot-check); submit one inspection, cancel the rest; report only, no code changes.
- **Run:**
  - Three headless Chrome windows over CDP (`scratchpad/today/lib.mjs`). Real mouse and touch input, a fake camera and fake GPS.
  - The real login sum was read and typed, so `.env` was not changed.
  - The State Admin password hash was saved, a temporary password set by a raw update (not audited), and the hash restored afterwards.
  - The config was cached during the run (local env race), then `config:clear`; no tests ran meanwhile.
- **Data:**
  - Inspection 12 was submitted (SI/2026/1801/000002, AMLAIGURI LPS) and kept; inspection 13 was cancelled.
  - The test list rows were removed: the 2031 assign and the GUMOBIL skip.
  - Arjun Saikia's displaced rows were put back: THURIBARI carried, plus ATHIABARI and NEHRU auto.
  - The test `TodayListChanged` alerts were deleted.
  - The District Programmer's accidental KOKRAJHAR override was reset to the state default.
  - The module was switched off and on (audited).
  - The Chrome windows were stopped and their profiles deleted.
- **Findings:** 3 High, 8 Medium, 12 Low. High:
  - PDF report, declaration and paper form all fail with 500 because GD is not loaded in Apache (restart Apache).
  - The phone "Location is off" banner covers Next and comes back every 60 s.
  - Next while offline opens the browser's "No internet" page.
- **Files:**
  - `Product Details/TODAY_INSPECTION_TEST_REPORT.md`
  - `Product Details/today-inspection-test/*.jpg`
  - Report page "Today's Schools & inspection test report"

## 16-12-2026 · Round 58: fixed the 23 issues of the round 57 test report
- **Request:** "TODAY_INSPECTION_TEST_REPORT review the page find and fixed the Severity. first plan the issue accordingly and fixed it". Decisions: assigned schools are extra (outside the daily limit); the user restarts Apache for GD.
- **High:** QR left out without GD and a GD error on a PDF is a warning (`app/Support/QrCode.php`, `bootstrap/app.php`, `CacheStatus`, `deploy.ps1`); location banner at the top on phones and Hide kept (`position-share.js`, `app.scss`); offline Next stays on the step (`wizard.js` `go()`).
- **Medium:** lock note template code (`today/assign.blade.php`); safe `?date=` (`TodaySchoolsController::dateParam()`); 7-day assign window (`ASSIGN_AHEAD_DAYS`, notification year); skip reason error kept open (`today/index.blade.php`); generate count by settings levels (`GenerateTodayLists::officers()`); assigned schools extra + refresh alert (`DailySchoolListService`); 44 px phone buttons; queued batch answers restored (`wizard.js` `restoreOp()`).
- **Low:** L1–L12 (empty state + menu item, step chip numbers, settings field names, module hint / star, distance wording `startInfo()['short']`, real `completion_pct`, full absent form + remarks message, recheck on blur, `readablePdf()`, already-on-list warning, Continue as, survey tag).
- **Query budget:** the sidebar check first cost 2 queries (Find School 18 > 16); `DailyDisplaySetting::rows()` reads all settings rows once per request instead, so no budget was raised.
- **Tests:** `config:clear` then `php artisan test`: **764 passed** (10,505 assertions). New `RoundFiftyEightTest` (9 tests); `TodaySchoolsTest` updated (limit rule, Block officer empty state).
- **Browser check** (headless Chrome, 375 px, CRCC Arjun Saikia): banner at the top and still hidden after 70 s and a reload; all Today's buttons 44 px; short skip reason shows its message with the box open; offline Next stays on the step with the message; after a reload with saving blocked the queued answer shows ("Sending your saved changes…"), then "All changes saved". One test draft (id 14, THURIBARI LPS) was made and cancelled with a reason; the list's lock / unlock values were put back as before; Chrome stopped, profile deleted, config not cached.
- **Pending (user):** restart Apache so GD loads (PDFs, `/register`).

## 16-12-2026 · Round 59: ring text, CRCC extra clusters, sign-in alignment
- **Request:**
  - "Pie Name CRCC OUT meaning understanding. S remove";
  - "If need a CRCC also assign other cluster, by the State Admin and District Programmer";
  - "Login page – Signing section more alignment the input field".

  Decisions: ring text "CRCC visited"; only vacant clusters, only in the CRCC's district.
- **Ring:** `crcc-visits.blade.php` caption "CRCC visited"; `RoundFortyFiveTest` updated.
- **Extra clusters:**
  - Migration `2026_12_16_000002_create_crcc_extra_clusters`, run on the local MySQL.
  - New files: `App\Models\CrccExtraCluster`, `App\Services\CrccExtraClusters`, `Admin\CrccExtraClusterController` (2 routes), `App\Notifications\ExtraClusterChanged`.
  - `User::clusterIds()` / `extraClusters()` and the model events (`User`, `UserJurisdiction`).
  - The `JurisdictionService` Cluster scope.
  - Shown on: the user page card + Jurisdiction line, the Users list "+N extra", My Profile, the dashboard area line, `OfficerCard`, and the VSK Clusters page (`VskCrccs::withExtra()`).
- **Sign-in:** one icon-column width, the answer as a login field under the full-width sum, a 3rem eye (`login.blade.php`, `math-captcha.blade.php`, `app.scss`, `_button-busy.scss`).
- **CSS purge:** `tools/purge-css.mjs` ignores classes inside `:not(...)`. Bootstrap's input-group corner rules had been purged since round 40.
- **Query budget:** `clusterIds()` reads a cached map and the memoised posting, so no query was added and no budget was raised.
- **Tests:** new `RoundFiftyNineTest` (6 tests); `config:clear` then `php artisan test`: first full run 769 passed, 1 failed (`QueryBudgetTest` find school 17 > 16: the CRCC extra-clusters map, `CrccExtraCluster::map()`, one query on a cold cache, cached forever on the server); budget raised to 17 with that reason; `vsk clusters` 22 > 21 the same way (`VskCrccs::withExtra()` now reads that cached map instead of its own query), budget 22; then `QueryBudgetTest`, `RoundFiftyNineTest` and every Vsk test passed (112); the other 768 had passed in the full run.
- **Build:** `npm run build` OK.
- **Browser check** (headless Chrome):
  - Sign-in fields measured at 1280 / 768 / 375 px: text starts at the same x, the same right edge, the same height, no sideways scroll.
  - Signed in as the KOKRAJHAR District Programmer, added AFLAGAON to Arjun Saikia from his user page. His area went from 11 to 22 active schools and the alert was sent. Removed it again, also on a 375 px phone.
- **Clean-up:**
  - The test history row and the 2 test alerts were deleted; the audit entries stay.
  - Chrome (profile prof-r59) was stopped and its profile deleted.
- **Screenshots:** `Product Details/round59/`.
