# UI Pages and Application Modules

19-11-2026, navigation updated 25-11-2026. The routes come from `php artisan route:list`, the views from the `view()` calls in the controllers, and the menu rules from `resources/views/components/layouts/app.blade.php`. Screenshots are in `docs/screenshots/`. They were taken at Modification V5 and show the inspection screens; newer screens (Map, Schedules, Rating) have no screenshot yet.

"Role" means the gate needed. All officer levels have `conduct_inspections`, `view_reports` and `export_excel` by default (see `User_Roles_and_Permissions.md`).

---

## 1. Page inventory

### 1.1 Guest pages (layout `components/layouts/portal.blade.php`)
| Page | Route | Controller@method | Blade view | Role | Main functionality |
|---|---|---|---|---|---|
| Login | `GET /login` | `Auth\LoginController@show` / `@login` | `auth/login` | guest | Mobile + password, CAPTCHA after 2 failures, lockout message, demo officers panel (non-production) |
| Register | `GET /register` | `Auth\RegisterController@show` / `@store` | `auth/register` | guest | Officer self-registration: level, cascading area, designation/Other, photo, ID proof, kept uploads |
| Forgot password | `GET /forgot-password` | `Auth\PasswordController@forgot` / `@sendLink` | `auth/forgot-password` | guest | Email reset link by mobile number |
| Reset password | `GET /reset-password/{token}` | `Auth\PasswordController@resetForm` / `@reset` | `auth/reset-password` | guest | New password |

### 1.2 Officer pages (layout `components/layouts/app.blade.php`)
| Page | Route | Controller@method | Blade view | Role | Main functionality |
|---|---|---|---|---|---|
| Dashboard | `/dashboard` | `DashboardController` | `dashboard` | any active | Stat cards (total schools in the officer's cluster / block / district / state with schools inspected this month, today, month, total, drafts), continue drafts, recent reports, today's plan, pending approvals |
| Profile | `/profile` | `ProfileController@show` (+ `updatePhoto`, `requestMobileChange`) | `profile` | any | Details, postings history, photo change, mobile change request |
| Change password | `/password/change` | `Auth\PasswordController@edit` / `@update` | `auth/change-password` | any | Forced on first login |
| Find School | `/schools` | `SchoolController@index` | `schools/index` (+ `schools/_results` for AJAX) | `conduct_inspections` | Search by UDISE/name in the jurisdiction; status and rating badges |
| My Schools | `/my-schools` | `SchoolController@mine` (+ `mineExport` Excel, `minePdf` PDF) | `schools/mine` | `conduct_inspections` (downloads: `export_excel`) | 23-11-2026: every school in the officer's own cluster / block / district / state, not inspected first; tiles, filters; Excel download with the official header (Govt of Assam / SSA, logos, area, officer, filters) on a protected, read-only sheet (columns sized to the content, long text wraps, A4 landscape print, logos inside the header), and a PDF download (official header, background, page numbers; at most `MASTER_PDF_MAX_ROWS` schools) |
| School page | `/schools/{key}` | `SchoolController@show` | `schools/show` | `conduct_inspections` | Master data, map with directions, history, latest rating, Start inspection |
| Inspection step | `/inspections/{key}/step/{1-7}` | `InspectionController@step` | `inspections/step` (+ partials `stepper`, `question`, `camera`, `photo-viewer`, `fund-summary`) | officer of the draft | Wizard step with autosave, rows, photos, offline indicator |
| Review | `/inspections/{key}/review` | `InspectionController@review` | `inspections/review` | officer | Missing items by step, answers, confirm and Submit |
| Submitted | `/inspections/{key}/submitted` | `InspectionController@submitted` | `inspections/submitted` | officer / viewer | Confirmation with the inspection number |
| Inspection report | `/inspections/{key}` | `ReportController@show` | `inspections/show` (+ `step-answers`, `rating`) | officer or area viewer | Full report, photos, rating card, PDF button, unlock (State Admin) |
| Inspection PDF | `/inspections/{key}/pdf` | `ReportController@pdf` | `inspections/pdf` | same | DomPDF. Since V8 the device location at start/submit is not printed |
| My Inspections | `/my-inspections` | `ReportController@mine` | `inspections/index` (`mode=mine`) | `conduct_inspections` | Own inspections, filters, Excel and PDF (23-11-2026) |
| Inspections in Area | `/inspections` | `ReportController@area` | `inspections/index` (`mode=area`) | `view_reports` | Area list: district/block/cluster/officer/status/school/date filters, Excel and PDF (23-11-2026) |
| ~~Excel export~~ | removed | — | — | — | Since V14 (23-11 / 25-11-2026) My Inspections and Inspections in My Area download as PDF only (the `inspections.export` route and `ReportController::export()` are removed) |
| PDF list | `/export-pdf/{mine\|area}` | `ReportController@exportPdf` | `admin/exports/master-pdf` | `export_excel` | 23-11-2026: one row per inspection (ID, date, school, cluster, block, officer, status, absentees, classrooms, photos, submitted), the filters as chips; at most `MASTER_PDF_MAX_ROWS` rows |
| Inspection Coverage Report | `/reports/coverage` (+ `/export` Excel, `/export-pdf` PDF, `/settings`) | `CoverageReportController` | `reports/coverage/index`, `settings` | `view_reports` (downloads: `export_excel`) | Visit / inspection coverage per district, block or cluster; the PDF (23-11-2026) prints the summary and the level in view (or a cluster's schools) |
| Rating Report | `/reports/ratings` (+ `/export` Excel, `/export-pdf` PDF) | `RatingReportController@index` (+ `export`, `exportPdf`) | `reports/ratings/index`, `reports/ratings/pdf` | State Admin only (downloads: `export_excel`) | Summary, bands, sections, areas, schools latest vs previous; V13 **Map view** button (`/map?colour=rating`, ratings always shown to the State Admin); 23-11-2026 designed A4 PDF (KPI cards, band / section bars, best and lowest, area-wise and school-wise tables) |
| Map View | `/map` | `MapController@index` (+ JSON `areas/{level}`, `schools`) | `map/index` | `view_reports` | Drill-down map, colour by status/rating, district outline, directions; 23-11-2026 District (D) / Block (B) office markers from the Location Master office location, with the distance from each school to its offices  `/map#mapCard` (the dashboard's Map view button) opens with the map in view (25-11-2026) |
| Schedules calendar | `/schedules` | `ScheduleController@index` | `schedules/index` | `view_reports` | Plans by day for the officers in the area |
| Plan a day | `/schedules/plan` | `ScheduleController@plan` (+ JSON `plan/schools`, `POST /schedules`) | `schedules/plan` | `view_reports` | Choose officer, date, schools; drag to order; route estimate; save / submit / publish |
| Plan details | `/schedules/{key}` | `ScheduleController@show` | `schedules/show` | `view_reports` + `canView` | Visits, route map, approve/reject/cancel/reassign, skip a visit |
| Plan approvals | `/schedules/approvals` | `ScheduleController@approvals` | `schedules/approvals` | higher officers | Plans waiting for approval |
| Today's Schools (V14) | `/today` (+ `rows/{key}/skip`, `rows/{key}` delete) | `TodaySchoolsController@index` (+ `skip`, `remove`) | `today/index` | `conduct_inspections` | The officer's schools for the day (made once on the first view: assigned, carried over, then picked by priority); Start / Continue an open draft, Not visited with a reason, distance from the office |
| Assign schools (V14) | `/today/assign` (+ POST) | `TodaySchoolsController@assign` / `@storeAssign` | `today/assign` | `view_reports`, superiors only | A higher officer picks an officer and a day and ticks schools for them |
| Today's Schools Settings (V14) | `/today/settings` (+ PUT) | `TodaySchoolsController@settings` / `@updateSettings` | `today/settings` | `manage_holidays` | State default and district settings: on / off, daily limit, officer levels (a district chooses Block / Cluster only), priority rules, recent-visit and distance limits, weekly off |
| Holiday Calendar (V14) | `/holidays` (+ store, update, destroy, `template`, `import`) | `HolidayController` | `holidays/index` (+ partial `holidays/partials/day-modal`) | any (editing: `manage_holidays`) | Month grid and year list. **Click a date:** a popup lists its holidays; holiday managers add a holiday on that date or remove one there. Excel template / import |
| Notices & Orders (V14) | `/notices` (Inbox / Sent) | `NoticeController@index` | `notices/index` | any (Sent: `issue_notices`) | Inbox with New tags and filters (type, unread); Sent with read counts |
| New notice (V14) | `/notices/create` (+ POST) | `NoticeController@create` / `@store` | `notices/create` | `issue_notices` | Type (from the Notice Types master), ref no, date, subject, message, attachment, show until, audience levels and area, "Show in Latest Notice on the homepage" |
| Notice page (V14) | `/notices/{key}` (+ `acknowledge`, `attachment`, `home`, `withdraw`) | `NoticeController@show` | `notices/show` | audience or sender | Opening marks it read; Acknowledge; attachment; read report, Show on / Remove from homepage and Withdraw for the sender |
| Network Issues (V11) | `/reports/network-issues` (+ `/export-pdf`) | `NetworkIssueController@index` / `@exportPdf` | `reports/network/index` | `view_reports` | Schools that reported a network problem (NET_01), filtered list and PDF |

| VSK Desk (09-12-2026) | `/vsk` | `VskController@index` | `vsk/desk` | `vsk` | The VSK user's district: blocks → clusters → CRCC with Call (tel:), Video call now, Schedule; CRCC inspections this month and a link to them. Since 09-12-2026 (later): CRCCs online now and clusters with completed inspections to verify first (Online chip, "N to verify"); Today's calls with **Join & verify** (call in a side window, the form here) and **Send link** (WhatsApp) |
| Clusters & CRCCs (09-12-2026, later) | `/vsk/clusters` | `VskController@clusters` | `vsk/clusters` | `vsk` | The cluster directory moved off the Desk: search, district / block filter, folding blocks, cluster tiles (CRCC, online, to verify, this month, next call; Video call now / Schedule / Inspections). Since 09-12-2026 (later): no phone Call; Inspections opens a popup list; Schedule asks the CRCC's inspection and During / After |
| VSK Inspections popup (09-12-2026, later) | `/vsk/inspections-popup?cluster=` or `?block=` | `VskController@inspectionsPopup` | `vsk/partials/inspections-popup` | `vsk` | HTML for the Clusters & CRCCs popup: the last 25 CRCC inspections of the area (date, school, CRCC, status, Verified / To verify, Verify / Report, Open the full list) |
| VSK Desk redesign (09-12-2026, later; since then verification only: header counters, To verify, today's schedule, recent verifications) | `/vsk` | `VskController@index` | `vsk/desk` | `vsk` | Monitoring dashboard: hero (Verify next), KPI cards (online, calls today, schools verified, pending verification, inspections, clusters pending inspection), Add schedule (CRCC select), folding blocks, Active CRCCs now + To verify, Today's video calls + Recent verifications, cluster tiles. Only the VSK books calls (a CRCC posting a booking gets 403) |
| Inspection Verification (09-12-2026) | `/inspections/{inspection}/verify` (GET form, PUT save / submit / reopen), `/verifications/{verification}` | `VerificationController` | `verifications/form` (09-12-2026, later: Classroom monitoring section, each class Satisfactory / Not satisfactory with the FLN / ECCE TLM seen and a remark), `verifications/show` | `vsk` + policy `verify` (form); report viewers (read only) | The CRCC's filed inspection section by section, each item Correct / Not correct / Not checked (correct value + remark), "All correct" per section; verification questions (VER_01–13: CRCC at school, TLM used → which TLM, MDM, registers, photos, action agreed); result and overall remark. Shown on the report (VSK Verification card), the PDF and the Desk's To verify list |
| VSK booking / reschedule popups, call inside the verify form (09-12-2026, later) | Desk, Clusters & CRCCs, Video Calls, `/inspections/{inspection}/verify?call=` | `VskCallController@update` (`action=reschedule`), `VerificationController@edit` | `vsk/partials/schedule-modal`, `reschedule-modal`, `resched-button`, `verifications/form` | `vsk` (book), `video_calls` (reschedule) | One booking popup per page (CRCC → inspection → During / After); Reschedule by the VSK or the CRCC; Desk To verify 10 a page (online, then booked calls first); the verify form links the call automatically and, when the Jitsi server allows framing (Video Call Settings check), shows the call next to the form (swap side, pop out, hide) |
| Video Call Settings: Google Meet (09-12-2026, later) | `/admin/video-call-settings/google` (PUT client, POST connect, GET callback, DELETE disconnect) | `Admin\VideoCallSettingController` | `admin/video-call-settings` | `state_admin` | OAuth client ID / secret (secret encrypted), Connect / Disconnect one Google account; every Google Meet call then gets its own open Meet link automatically (Meet REST API) |
| Video Call Settings (09-12-2026) | `/admin/video-call-settings` | `Admin\VideoCallSettingController` | `admin/video-call-settings` | `state_admin` | Jitsi server (no host sign-in, default meet.element.io since 11-12-2026, framed inside the Verify page; was meet.ffmuc.net), platform chosen first, low bandwidth on / off, video height, camera off at start (On / Off pills) |
| VSK pages (10-12-2026) | `/vsk`, `/video-calls`, `/video-calls/{call}/room`, `/reports/video-calls` (+ `/export`, `/export-pdf`), POST `/me/position` | `VskController`, `VskCallController@room`, `VskCallReportController`, `PositionController` | `vsk/desk`, `vsk/calls`, `vsk/room`, `reports/vsk-calls/index` | `vsk`, `video_calls`, `view_reports` | Desk: hero with Verify next and KPI tiles, online strip, CRCC Today's Schools cards, Today's calls timeline, To verify, Recent verifications. Video Calls: call cards with a big time block ("Today · 3:30 PM · in 25 min"), one main action, Reschedule, More. "Video call" (never "Book"); the inspection is optional (a Today's school or a general call); once scheduled only Reschedule. Call room: the call on one side (inside, or its own window), the CRCC's inspection (read only, live) or verification form on the other. The call button glows green with "At school · 45 m" when the CRCC is online and within the Video Call Settings radius (default 100 m). Video Call Verification report (Excel / PDF) |
| Video Calls (09-12-2026) | `/video-calls` (+ `/{call}/join`, PATCH `/{call}`) | `VskCallController` | `vsk/calls` | `video_calls` (VSK, Cluster) | Upcoming calls with Join (Jitsi Meet by default since the Video Call Settings: no sign-in, low bandwidth, name filled in; or Google Meet; from 10 minutes before); an incoming call rings and shows a phone notification, the other person's type badge (VSK / CRCC) and name, highlighted Live now / Today / overdue; complete with outcome / cancel, past calls; a CRCC books a call with the district's VSK. Bell alerts: booked, 15-minute reminder (`vsk-calls:remind`), cancelled, completed; a green banner on every page while a call is open |
| VSK follow-up (09-12-2026) | on the inspection report; POST `/inspections/{inspection}/vsk-notes`, PUT / DELETE `/vsk-notes/{note}` | `VskNoteController` | `inspections/partials/vsk-followup` | policy `vskNote` | General remark and details on questions answered No; also in the PDF |
| VSK Desk and Clusters, round 12 (11-12-2026) | `/vsk`, `/vsk/clusters` | `VskController@index` / `@clusters` | `vsk/desk`, `vsk/clusters`, `vsk/partials/crcc-today-list` | `vsk` | Header button **New Video Call**; Active CRCCs and Today's Schools **10 a page**; the Today's Schools table highlights the CRCC (status ring, bold name, At school / Online / Offline); each Active CRCC card and each CRCC row on Clusters & CRCCs lists the CRCC's Today's Schools (the school they are at marked **Here**); Clusters blocks show a visited meter and icon column heads. Page titles of the VSK pages, Video Calls, the Video Call Verification Report and Inspections carry an icon |
| VSK round 13 (11-12-2026) | `/vsk`, `/vsk/clusters`, `/inspections/{inspection}/verify`, `/verifications/{verification}` | `VskController`, `VerificationController` | `vsk/desk`, `vsk/clusters`, `vsk/partials/insp-distance`, `vsk/partials/crcc-where`, `verifications/form`, `verifications/partials/video-idle`, `verifications/show` | `vsk` | Desk: a CRCC inspecting a school but outside the radius reads **Away from <school> · 1.4 km** (live position), and every inspection shows **Started N m from school / N km away** (start position; red beyond the Inspection Rules radius), also in the Clusters inspections popup; distances only. Verify page: the video on one side (inside the page on meet.element.io; without a call the CRCC with Video call now / Schedule call / Phone), the questions on the other (Swap side); the Call room checklist CQ_01–CQ_08 first (pre-filled from the linked call), new expert groups Learning levels (FLN) and Safety, inclusion & community, VER_25–VER_36; every answer coloured (Yes green, No red, Partly amber, N/A grey). Clusters rows: cluster icon, Inspections icon by the name, **Last call** column (date, length, Call Report of that day for the CRCC, the verification made on it, checklist) |
| VSK round 14 (11-12-2026) | `/vsk`, `/vsk/calls/{call}/room`, `/inspections/{inspection}/verify` | `VskController`, `VskCallController`, `VerificationController` | `vsk/desk`, `vsk/room`, `vsk/partials/call-pane`, `vsk/partials/call-checklist`, `verifications/form` | `vsk` | The call inside the page can use the camera and mic (the frame allows the Jitsi server). Call room questions and the Verify questions look like the inspection form: numbered rows, the number becomes a tick, Yes green / No red / Partly amber. Today's Schools: a CRCC online, at the school and inspecting is a green row (Live · At school) with a one-tap Instant call; online at the school, lighter green |
| VSK round 15 (11-12-2026) | `/vsk`, `/vsk/clusters`, `/vsk/map`, `/video-calls`, `/video-calls/{call}/room`, `/video-calls/{call}/frame`, `/reports/video-calls` | `VskController`, `VskCallController`, `VskCallReportController` | `vsk/desk`, `vsk/calls`, `vsk/clusters`, `vsk/map`, `vsk/room`, `vsk/partials/call-pane`, `vsk/partials/call-row`, `reports/vsk-calls/index`, `verifications/form` | `vsk`, `video_calls` | Wider call side; hanging up in Jitsi stops the call time and opens Finish, and ending on the page hangs Jitsi up (Jitsi IFrame API). No phone buttons. The Desk looks like a call centre: live counters, Active CRCCs as a list with a Near now tab, panels refresh by themselves. Video Calls: New Video Call, green (at school) and amber (inspecting) cards. Call lists in aligned columns. Near map: radius circle, Away distances. Clusters & CRCCs: Daily / Monthly / Yearly / Custom period, Coverage instead of Verified / Scheduled |
| VSK round 16 (11-12-2026) | `/vsk`, `/vsk/clusters` | `VskController` | `vsk/desk`, `vsk/clusters` | `vsk` | The Desk header is Samagra blue. Today's Schools rows are coloured by state (green live at school, teal at school, amber inspecting, blue online, violet submitted) with a legend. Clusters & CRCCs: separate Cluster and CRCC columns (name, mobile, designation, status), Visits and Video calls with the last date, and Inspection (popup) and Call report (for the period) in their own columns |
| VSK round 17 (11-12-2026) | every page top bar; `/vsk`, `/vsk/clusters`, `/vsk/map` | `VskController` | `components/layouts/app` (styles), `vsk/desk`, `vsk/clusters`, `vsk/map` | all / `vsk` | The top bar takes the sidebar's navy with a logo-colour strip and white-glass buttons (all users). VSK tabs are blue (never black) and figures never red. Clusters & CRCCs: tiles Blocks (more than one district), Clusters, Registered CRCCs, Schools, Coverage %, Video call % with Total / district tabs; Not inspected removed. Today's Schools: every row tinted by state (incl. To visit, Not visited). Map: the whole pin coloured by state |
| VSK round 18 (11-12-2026) | `/vsk`, `/vsk/calls`, `/reports/vsk-calls`, `/vsk/clusters`, `/login`; every page top bar | `VskController`, `LoginController`, `IdleLogout` | `vsk/partials/schedule-form`, `reschedule-modal`, `call-errors`, `call-row`, `vsk/clusters` | `vsk`, all | A refused video call shows its message inside the popup (amber, with office hours) and keeps the choices; the time is checked before sending. Desk sections in their own colours; Past calls / My calls as cards; Clusters rows without repeated figures and with aligned columns. The idle sign-out message shows once. The profile and bell menus are readable again |
| VSK round 19 (11-12-2026) | `/vsk-calls`, `/vsk`, `/vsk/clusters`, verify page | `VskCallController`, `VskController` | `vsk/calls`, `vsk/desk`, `vsk/clusters`, `vsk/partials/crcc-today-list`, `tdl-legend`, `verifications/partials/video-idle` | `vsk` | The VSK's Join button reads "Video Call" everywhere (the CRCC keeps Join). Video Calls has a filter bar (search, CRCC, From–To) and tabs: Upcoming All / Today / This week / Live, Past All / Completed / Cancelled. The CRCC's school lists on the Desk and Clusters are coloured by state with one colour key |
| VSK round 20 (11-12-2026) | every page (sidebar, top bar) | — | `components/layouts/app` | `vsk` / all | The VSK side menu lists Inspections just before Notices & Orders (after Video Calls and Call Report). The top-bar profile pill is glass on the navy bar, so the name and role are readable at rest |
| Round 33 (14-12-2026) | `/reports/video-calls` (+ `?district_id / block_id / cluster_id / crcc`), every capped PDF export, `/video-calls/{call}/room`, POST `/video-calls` (`open=room`) | `VskCallReportController`, `ReportController`, `VskCallController`, `App\Support\DownloadCheck` | `reports/vsk-calls/index`, `reports/vsk-calls/partials/call-line`, `vsk/partials/call-now`, `vsk/partials/call-checklist`, `components/download-btn` | `view_reports` / `vsk` | **Video Call report drill-down** for every user: District → Block → Cluster → CRCC → calls from the viewer's own level, breadcrumb, four tiles, one table per level (Calls, Completed %, Talk time, Verified), Ajax; charts, hero and district select removed, VSK user-wise collapsible; the path is checked against the area (404). **Too-large PDF** answers a toast (X-Download-Check: 422 / 204), no page reload. **Near the school** the VSK's Instant call opens the Call room in the same tab. **Ask the CRCC**: progress ring, All Yes, Next, cards tinted by the answer. |
| All maps, default base map (11-12-2026) | Map View, Find School, school page, VSK Near Map | `MapController::layerConfig()` | `partials/map-layers` | — | Open on **Google Simple**: Google Streets without shop, business and transit markers (`gsimple`, `MAP_DEFAULT_LAYER` / `MAP_SCHOOL_LAYER`); the Layers button still switches base maps |

### 1.3 Administration pages
| Page | Route | Controller@method | Blade view | Role | Main functionality |
|---|---|---|---|---|---|
| Add user (09-12-2026) | `/admin/users/create` (POST `/admin/users`) | `Admin\UserCreateController@create` / `store` | `admin/users/create` | `state_admin` | Any user type (State, District, Block, Cluster, VSK); officer areas chained, VSK one or more districts; Active at once with a temporary password changed at the first sign-in; same area rules as registration |
| Pending Approvals | `/admin/approvals` | `Admin\ApprovalController@index` | `admin/approvals/index` | `approve_registrations` | Registrations this approver may decide |
| Approval detail | `/admin/approvals/{key}` | `@show` (+ `approve`, `reject`) | `admin/approvals/show` | same | Applicant details, photo, ID proof; approve or reject with a reason |
| User List | `/admin/users` | `Admin\UserController@index` | `admin/users/index` | `manage_users` | Filters by name, level, status, district, block |
| User detail | `/admin/users/{key}` | `@show` (+ `update`, `status`, `transfer`, `reset-password`, `permissions`) | `admin/users/show` | `manage_users` (transfer/reset/grants: State Admin) | Edit, activate/deactivate, transfer, reset password, grants |
| Mobile Changes | `/admin/mobile-requests` | `Admin\MobileRequestController@index` / `decide` | `admin/mobile-requests` | `state_admin` | Approve or reject mobile changes |
| Location Master | `/admin/locations/{type?}` | `Admin\LocationController` | `admin/locations/index` | `manage_masters` | Districts, blocks, clusters: add and edit, codes, coordinates; Delete when unused (V13); Download menu: the filtered list as Excel or PDF with block / cluster / school counts (`{type}/export/{excel|pdf}`, 23-11-2026) |
| AC / PC Master | `/admin/constituencies` (`?tab=pc`) | `Admin\ConstituencyController` | `admin/constituencies/index` | `manage_masters` | Assembly (AC) and Parliamentary (PC) constituencies with their codes: list, search, add, Edit modal, make inactive, Delete when unused (V13) |
| School Master | `/admin/schools`, `/create`, `/{key}/edit` (+ `schools-export`, `destroy`, `schools-remove-district`) | `Admin\SchoolMasterController` | `admin/schools/index`, `admin/schools/form` | `manage_masters` | V13: list with district / block / cluster, AC, PC, management, category, area and type filters and a count; Excel export of the filtered list in the upload order; Export PDF of the filtered list (up to 3,000 schools, `schools-export-pdf`, 23-11-2026); Delete when the school has no inspection or schedule; form |
| Excel Upload | `/admin/imports` | `Admin\ImportController` | `admin/imports/index` | `manage_masters` | Templates (Schools sheet: school, location, details, lat / lng last; plus Clusters, AC list, PC list, Value lists), upload (All districts by default), batch history, error file; District report with **Remove schools of a district** (typed confirmation, V13) |
| Rating Settings | `/admin/rating` | `Admin\RatingController` | `admin/rating/index` | `manage_masters` | Weights, points, bands; save as a new version; recalculate |
| Login Monitoring | `/admin/login-report` | `Admin\LoginReportController` | `admin/login-report/index`, `row`, `user`, `tabs` | `state_admin` | Logins, refusals, devices, top refused mobiles; per-user history; Excel |
| Daily login report (V8) | `/admin/login-report/daily` (+ `/export`) | `Admin\LoginReportController@daily` / `@dailyExport` | `admin/login-report/daily` | `state_admin` | One row per active officer for a date: first sign-in, last activity, sign-ins, time online, refused attempts and the **current status** (Online now / Signed out / Timed out / Not signed in / Never signed in); Excel |
| Audit Log | `/admin/audit` (+ `purge`, `cache`, `archive/{file}`) | `Admin\AuditLogController` | `admin/audit` | `state_admin` | Filterable audit trail. V13 Clean up card: archive to Excel and delete entries older than N days, Clear cache, archive downloads (also automatic on the 1st of each month) |
| Notice Types (V14) | `/admin/notice-types` (+ store, update, `status`) | `Admin\NoticeTypeController` | `admin/notice-types/index` (+ `fields`) | `manage_masters` | Letter types with icon, colour and use count; add, edit (window), make inactive; never deleted |
| Clean Test Data (local server only) | `/admin/test-data` (+ `clean`) | `Admin\TestDataController` | `admin/test-data/index` (+ `table`) | `state_admin`, only when `TestDataCleaner::enabled()` (else 404) | Four parts (Inspections & Today's Schools, Inspection Schedules, Login log, Audit log) with their tables, row counts and SQL; typed DELETE per part |

### 1.4 Non-page endpoints used by the UI (JSON / files)
- `/locations/{type}`: cascading dropdowns, public, throttled.
- `/session/ping`: keeps the session alive.
- `/inspections/{key}/answers`, `progress`, `teachers`, `classrooms`, `funds`, `suggestions`: autosave and rows.
- `/inspections/{key}/evidence` and `/evidence/{key}`: upload, serve and delete files.
- `/subjects/suggest`: subject autocomplete.
- `/school-suggest`: school name / UDISE suggestions (`school-suggest.js`).
- `/notices/unread-count`: the unread count for the live counters (`notice-badge.js`; JSON, no-store).
- `/notices/{key}/attachment`, `/schedules/{key}/attachment`: private letter files.
- `/admin/users/{key}/photo` and `id-proof`: private files.
- `/register/kept/{field}`: preview of a kept upload.
- `/captcha/*`: CAPTCHA image.
- `/up`: health check.

---

## 2. Screenshots

| Screen | File |
|---|---|
| Login | `docs/screenshots/01-login.png` |
| Dashboard | `docs/screenshots/02-dashboard.png` |
| Find School | `docs/screenshots/03-find-school.png` |
| School page | `docs/screenshots/04-school-detail.png` |
| Steps 1–7 | `docs/screenshots/05-step1-condition.png` … `11-step7-photos.png` |
| Missing items | `docs/screenshots/12-missing-items.png` |
| Review | `docs/screenshots/13-review.png` |
| Report | `docs/screenshots/14-report.png` |
| Mobile step 1, mobile photos | `docs/screenshots/15-mobile-step1.png`, `16-mobile-photos.png` |

---

## 3. Layout, header, footer and navigation

- **Sidebar** (`aside.app-sidebar`):
  - SSA logo and "Assam School Monitoring · Samagra Shiksha Axom" (`config('app.short_name')`).
  - A green "New inspection" button.
  - Since 25-11-2026 a **smaller menu** of 9 items: Dashboard, Today's Schools, Schools (tabs Find School | My Schools), Inspections (tabs My Inspections | In My Area), Reports (tabs Coverage | Rating | Network Issues), Map View, Notices & Orders (unread count), Inspection Schedules, Holiday Calendar. The tabs are the component `<x-page-tabs>` at the top of those pages.
  - Under *Administration*, the folding groups **Users**, **Masters** and **Admin Settings** (Bootstrap collapse, open while one of their pages is open). Everything is filtered by permission.
  - The note "Government of Assam".
  - Since 23-11-2026 it opens as an icon rail by default (the highlighted white Expand button opens it, and `localStorage` `si-sidebar = full` keeps it open). Hovering a rail icon shows a styled name popup (`.si-nav-tip`, with the badge count where there is one). On phones it is an off-canvas drawer.
- **Top bar:** menu button (mobile), a back button where a page sets one, the page title, an unread notices megaphone (V14), a pending approvals bell with count, and the account dropdown. The dropdown shows the avatar, designation, level, jurisdiction, My Profile, Change Password and Sign out.
- **Bottom navigation (phones):** Home · My Visits · "+" (new inspection) · Area · Profile.
- **Footer:** there is no global footer; the sidebar note acts as one.
- **Session:** an idle warning before the 20-minute expiry, with "Stay signed in".
- **Flash messages:** `partials/flash` (success, info, warning, error).
- **Dashboard (V14):** a **Latest Notice** strip above the banner shows, without scrolling, the title (one line) and the date pill of the pinned or newest notice ticked for the homepage; PDF buttons across the app show a slightly larger PDF icon; the right rail has the month calendar (click a date for its holidays; no Upcoming holidays list since 25-11-2026) and the Notices & orders card; a **Map view** button in the top bar opens `/map#mapCard`. A notice pinned as **Latest Notification** (New notice switch or the notice page button, one per sender) shows there whatever its date. On an officer's own inspections the report page and school history show **You** instead of their name.
- **Live counters (V14):** the unread notice counts (sidebar, topbar, Inbox tab, dashboard card, banner pill) drop at once when a notice is opened and are checked again on Back, tab focus and every minute (`notice-badge.js`).
- **Settings switches (10-12-2026):** every State Admin on/off setting is one row: a short name, at most one short hint, the switch and a state pill that changes at once: **Enabled / Disabled** for modules (Inspection Schedules, Today's Schools), **Shown / Hidden** for the Today's Schools list, **On / Off** for rules and options. Settings Overview cards show the same pills. No explanation paragraphs or example boxes (`<x-setting-switch>`, `<x-state-pill>`).
- **Masters / Admin Settings (25-11-2026):** Masters = Location, AC / PC, School, TLM, Notice Types, Excel Upload; Admin Settings = Rating, Coverage, Today's Schools Settings, Login Monitoring, Audit Log, and Clean Test Data on a local server.

## 4. Design system (`resources/scss/app.scss`)

| Token | Value |
|---|---|
| Primary (Samagra blue) | `#1565c0` |
| Success / accent (Samagra green) | `#1e9b4b` |
| Warning (Samagra orange) | `#f39223` |
| Danger | `#d93025` |
| Info | `#0288d1` |
| Secondary (slate) | `#64748b` |
| Page background / text | `#edf1f6` / `#334155`; headings `#1e293b` |
| Font | System stack: Segoe UI, Noto Sans, Roboto, Helvetica Neue, Arial |
| Base size | `0.875rem`; h1 1.375rem … h6 0.875rem; weights 500/600 |
| Radius | `.625rem` (sm `.5rem`, lg `.875rem`, xl `1.125rem`) |
| Shadows | Soft, two-layer (`$box-shadow-sm`, `$box-shadow`) |
| Icons | Bootstrap Icons |

**Components and patterns:**
- **Cards:** white on a grey page, `stat-card` with a toned icon.
- **Badges:** `<x-status-badge>` (draft = warning, submitted = success, unlocked = info, cancelled = secondary); `<x-rating-badge>` coloured by band (green, blue, yellow, orange, red).
- **Tables:** responsive; on phones lists become cards.
- **Forms:** touch targets ≥ 44 px, large Yes/No toggle buttons, coloured answer tones (good/mid/bad).
- **Wizard:** a stepper with completion %, one step per screen on mobile.
- **Empty states:** `<x-empty-state>`.
- **Avatars:** `<x-user-avatar>` (private photo or initials).
- **Pagination:** Bootstrap 5, 25 rows.
- **Filter bars (23-11-2026):** `<x-filter-buttons>` gives every filter the same Apply / Reset size (40 px, 44 px on phones). Report and list filters load inside the results section only (`filter-partial.js`): a spinner covers the results box, the URL updates and Back works.
- **School search suggestions (V14, 23-11-2026):** the school boxes on Inspections, My Inspections, My Schools and School Master suggest schools by name or UDISE Code as you type (`school-suggest.js`, `schools.suggest`, only schools in your jurisdiction); picking one filters the list.
- **Downloads (V14):** My Inspections offers PDF only. The Coverage Report Excel / PDF hold the selected view (the District-, Block- or Cluster-wise tab, or a cluster's schools), named on the buttons.
- **Plan Inspections map (V14):** school popups use the Map View card (status, stop and arrival time, distance, last inspected, Add / Remove, Directions); the route start is shown ("Route starts at: Block office …", or the centre of the schools when no office location is set). Offices without a location are not shown on the Map View.

**Responsive behaviour:** mobile-first; sidebar → drawer; bottom nav; the camera is full screen on phones; maps are full height.

---

## 5. Module-wise functionality summary

| Module | Pages | Status |
|---|---|---|
| Authentication | Login, Register, Forgot/Reset, Change password | Implemented |
| Dashboard | Dashboard | Implemented (personal, no charts) |
| Schools | Find School, My Schools (own jurisdiction list, 23-11-2026), School page | Implemented |
| Inspection | Steps 1–7, Review, Submitted, Report, PDF | Implemented |
| Reports | My Inspections, Inspections in Area (PDF), Coverage, Rating, Network Issues | Implemented |
| Rating (New Module 3) | Rating card, Rating Report, Rating Settings | Implemented |
| Map View (New Module 1) | Map View, school map, directions | Implemented |
| Scheduling (New Module 2) | Calendar, Plan, Plan details, Approvals | Implemented |
| User administration | Approvals, User List/detail, Mobile changes | Implemented |
| Masters | Location, AC / PC, School, TLM, Notice Types, Excel Upload | Implemented |
| Holiday Calendar (V14) | Holiday Calendar (date popup with add / remove), dashboard calendar | Implemented |
| Notices & Orders (V14) | Inbox / Sent, New notice, Notice page, Latest Notice strip, live counters | Implemented |
| Today's Schools (V14) | Today's Schools, Assign schools, Settings | Implemented |
| Test data (local only) | Clean Test Data | Implemented (never in production) |
| Monitoring | Login Monitoring, Audit Log | Implemented |
| Settings | `config/inspection.php` + `.env`; screens: Rating, Coverage and Today's Schools Settings | Partial (no general settings UI) |
| Help / user manual in app | None | Not implemented |


## Downloads (26-11-2026)

| Item | Detail |
|---|---|
| Route | `downloads.index` (`/downloads`), sidebar "Downloads" (every signed-in user) |
| Shows | The officer's own background downloads of the last 24 hours: title, time, status (waiting, preparing, ready, failed with the reason), file name and size, until when it is kept |
| Actions | Download (ready files), Remove |
| Live | `resources/js/downloads.js` polls `downloads.status`; a "Preparing…" box shows on every page while a file is being made, and the file downloads by itself when ready; a hint appears when nothing starts within 30 s (no worker) |
| Excel Upload | Shows a progress card while a file is checked or saved in the background, then the preview or the result |
