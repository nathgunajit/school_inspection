<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\LocationLookupController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\CoverageReportController;
use App\Http\Controllers\NetworkIssueController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\RatingReportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\TodaySchoolsController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\VskCallController;
use App\Http\Controllers\VskController;
use App\Http\Controllers\VskNoteController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

// Cascading location dropdowns (used by registration, so public; read-only names and codes)
Route::get('/locations/{type}', LocationLookupController::class)->whereIn('type', ['districts', 'blocks', 'clusters'])
    ->middleware('throttle:120,1')->name('locations');

// 28-11-2026: the QR on the inspection PDF opens this public, view-only page (random code, never a record ID)
Route::get('/verify/{token}', [\App\Http\Controllers\InspectionVerifyController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('inspections.verify');

/* ---------------- Guest ---------------- */
// 25-11-2026, one user per browser: the sign-in page is open while signed in too; it then shows who is signed in
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
Route::post('/login/switch', [LoginController::class, 'switchUser'])->middleware('auth')->name('login.switch');
Route::middleware('guest')->group(function () {
    Route::get('/login/math-captcha', [LoginController::class, 'mathCaptcha'])->middleware('throttle:60,1')->name('login.math-captcha');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/kept/{field}', [RegisterController::class, 'keptUpload'])->whereIn('field', ['photo', 'id_proof'])->name('register.kept');
    Route::get('/forgot-password', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendLink'])->middleware('throttle:5,10')->name('password.email');
    Route::post('/forgot-password/reset', [PasswordController::class, 'resetWithDob'])->middleware('throttle:10,10')->name('password.dob'); // 27-11-2026
    Route::get('/reset-password/{token}', [PasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])->name('password.update');
});

/* ---------------- Authenticated ---------------- */
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    // "Stay signed in" from the idle warning: any authenticated request refreshes the 20-minute session
    Route::get('/session/ping', fn () => response()->noContent())->middleware('throttle:30,1')->name('session.ping');
    // 10-12-2026: a CRCC's phone shares its last position (VSK "near the school" call highlight)
    Route::post('/me/position', [\App\Http\Controllers\PositionController::class, 'store'])->middleware('throttle:6,1')->name('me.position');
    // 10-12-2026: a CRCC signing in during office hours allows the location first (LocationPromptController)
    Route::get('/location', [\App\Http\Controllers\LocationPromptController::class, 'show'])->name('location.prompt');
    Route::get('/location/continue', [\App\Http\Controllers\LocationPromptController::class, 'continue'])->name('location.continue');
    Route::post('/location/skip', [\App\Http\Controllers\LocationPromptController::class, 'skip'])->name('location.skip');
    Route::get('/password/change', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [PasswordController::class, 'update'])->name('password.change.update');
    Route::post('/password/skip', [PasswordController::class, 'skip'])->name('password.skip'); // 27-11-2026: first-sign-in popup

    Route::middleware('password.fresh')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        // 15-12-2026 (round 49): the dashboard's area popups (one district / block / cluster; every one of a level)
        Route::get('/dashboard/area', [\App\Http\Controllers\DashboardAreaController::class, 'area'])->middleware('throttle:60,1')->name('dashboard.area');
        Route::get('/dashboard/areas', [\App\Http\Controllers\DashboardAreaController::class, 'areas'])->middleware('throttle:60,1')->name('dashboard.areas');
        // 16-12-2026 (round 53): the CRCC visits card of one day, loaded in place (dash-visits.js)
        Route::get('/dashboard/visits', [\App\Http\Controllers\DashboardAreaController::class, 'visits'])->middleware('throttle:120,1')->name('dashboard.visits');
        // 16-12-2026 (round 54): the dashboard's lower cards, loaded on scroll (lazy-parts.js)
        Route::get('/dashboard/part', [\App\Http\Controllers\DashboardAreaController::class, 'part'])->middleware('throttle:120,1')->name('dashboard.part');
        // 14-12-2026 (round 27): the dashboard Top 10 endpoints (dashboard.top, dashboard.top.export) removed with the graphs
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        Route::post('/profile/mobile', [ProfileController::class, 'requestMobileChange'])->name('profile.mobile');
        Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo');
        // V14: school name / UDISE auto-suggestions for every school search box (jurisdiction-scoped)
        Route::get('/school-suggest', [SchoolController::class, 'suggest'])->middleware('throttle:120,1')->name('schools.suggest');

        // Schools & inspections
        Route::middleware('can:conduct_inspections')->group(function () {
            Route::get('/schools', [SchoolController::class, 'index'])->name('schools.index');
            Route::get('/schools/nearby', [SchoolController::class, 'nearby'])->middleware('throttle:60,1')->name('schools.nearby'); // 01-12-2026: Find School map
            Route::get('/schools/area-pins', [SchoolController::class, 'areaPins'])->middleware('throttle:30,1')->name('schools.area-pins'); // 04-12-2026
            Route::get('/schools/pin', [SchoolController::class, 'pin'])->middleware('throttle:120,1')->name('schools.pin'); // 04-12-2026
            Route::get('/my-schools', [SchoolController::class, 'mine'])->name('schools.mine'); // 23-11-2026: own jurisdiction list
            Route::get('/my-schools/export', [SchoolController::class, 'mineExport'])->middleware(['can:export_excel', 'throttle:6,1'])->name('schools.mine.export');
            Route::get('/my-schools/export-pdf', [SchoolController::class, 'minePdf'])->middleware(['can:export_excel', 'throttle:6,1'])->name('schools.mine.export-pdf');
            Route::get('/schools/{school}', [SchoolController::class, 'show'])->name('schools.show');
            Route::get('/schools/{school}/blank-form', [SchoolController::class, 'blankForm'])->middleware('throttle:30,1')->name('schools.blank-form'); // V11
            Route::post('/schools/{school}/inspections', [InspectionController::class, 'start'])->name('inspections.start');
            Route::get('/my-inspections', [ReportController::class, 'mine'])->name('inspections.mine');
            Route::get('/subjects/suggest', [InspectionController::class, 'subjectSuggestions'])->middleware('throttle:120,1')->name('subjects.suggest');
        });

        Route::prefix('inspections/{inspection}')->group(function () {
            Route::get('/step/{step}', [InspectionController::class, 'step'])->whereNumber('step')->name('inspections.step');
            Route::post('/answers', [InspectionController::class, 'saveAnswer'])->name('inspections.answers');
            Route::post('/answers/batch', [InspectionController::class, 'saveAnswers'])->name('inspections.answers.batch'); // round 38: a step's answers, saved on Next
            Route::get('/progress', [InspectionController::class, 'progress'])->name('inspections.progress');
            Route::get('/teacher-names', [InspectionController::class, 'teacherNames'])->middleware('throttle:120,1')->name('inspections.teacher-names'); // V11
            Route::post('/teachers', [InspectionController::class, 'addAbsentTeacher'])->name('inspections.teachers.store');
            Route::put('/teachers/{teacher}', [InspectionController::class, 'updateAbsentTeacher'])->name('inspections.teachers.update');
            Route::delete('/teachers/{teacher}', [InspectionController::class, 'removeAbsentTeacher'])->name('inspections.teachers.destroy');
            Route::post('/classrooms', [InspectionController::class, 'addClassroom'])->name('inspections.classrooms.store');
            Route::put('/classrooms/{classroom}', [InspectionController::class, 'updateClassroom'])->name('inspections.classrooms.update');
            Route::delete('/classrooms/{classroom}', [InspectionController::class, 'removeClassroom'])->name('inspections.classrooms.destroy');
            Route::post('/funds',[InspectionController::class, 'addFund'])->name('inspections.funds.store');
            Route::delete('/funds/{fund}', [InspectionController::class, 'removeFund'])->name('inspections.funds.destroy');
            Route::post('/suggestions', [InspectionController::class, 'saveSuggestions'])->name('inspections.suggestions');
            Route::get('/review', [InspectionController::class, 'review'])->name('inspections.review');
            Route::post('/submit', [InspectionController::class, 'submit'])->name('inspections.submit');
            Route::get('/submitted', [InspectionController::class, 'submitted'])->name('inspections.submitted');
            Route::post('/cancel', [InspectionController::class, 'cancel'])->name('inspections.cancel');
            Route::post('/unlock', [InspectionController::class, 'unlock'])->name('inspections.unlock');
            Route::post('/evidence', [EvidenceController::class, 'store'])->middleware('throttle:uploads')->name('evidence.store');
            Route::get('/', [ReportController::class, 'show'])->name('inspections.show');
            Route::get('/pdf', [ReportController::class, 'pdf'])->name('inspections.pdf');
            Route::get('/network-declaration', [ReportController::class, 'networkDeclaration'])->middleware('throttle:30,1')->name('inspections.network-declaration'); // 28-11-2026
        });

        Route::get('/evidence/{evidence}', [EvidenceController::class, 'show'])->name('evidence.show');
        Route::delete('/evidence/{evidence}', [EvidenceController::class, 'destroy'])->name('evidence.destroy');

        Route::get('/inspections', [ReportController::class, 'area'])->middleware('can:view_reports')->name('inspections.area');
        // 09-12-2026: VSK (Vidya Samiksha Kendra): the Desk (blocks, clusters, CRCCs) and follow-up notes on CRCC inspections
        Route::middleware('can:vsk')->group(function () {
            Route::get('/vsk', [VskController::class, 'index'])->name('vsk.desk');
            Route::get('/vsk/clusters', [VskController::class, 'clusters'])->name('vsk.clusters'); // 09-12-2026: the directory, off the Desk
            Route::get('/vsk/inspections-popup', [VskController::class, 'inspectionsPopup'])->name('vsk.inspections-popup'); // 09-12-2026: Clusters & CRCCs popup
            Route::get('/vsk/crcc/{user}/schools', [VskController::class, 'crccSchools'])->middleware('throttle:60,1')->name('vsk.crcc-schools'); // 10-12-2026: schedule popup
            // 10-12-2026 (round 6): the Near map (schools of the CRCCs' day, a CRCC within the radius on the school's pin)
            Route::get('/vsk/map', [VskController::class, 'map'])->name('vsk.map');
            Route::get('/vsk/map/data', [VskController::class, 'mapData'])->middleware('throttle:30,1')->name('vsk.map-data');
            Route::post('/inspections/{inspection}/vsk-notes', [VskNoteController::class, 'store'])->middleware('throttle:60,1')->name('vsk-notes.store');
            Route::put('/vsk-notes/{note}', [VskNoteController::class, 'update'])->middleware('throttle:60,1')->name('vsk-notes.update');
            Route::delete('/vsk-notes/{note}', [VskNoteController::class, 'destroy'])->name('vsk-notes.destroy');
            // 09-12-2026: Inspection Verification of a CRCC inspection (form, save draft / submit / reopen)
            Route::get('/inspections/{inspection}/verify', [VerificationController::class, 'edit'])->name('verifications.edit');
            Route::put('/inspections/{inspection}/verify', [VerificationController::class, 'save'])->middleware('throttle:60,1')->name('verifications.save');
        });
        // 09-12-2026: a submitted verification, read only (everyone who can see the inspection)
        Route::get('/verifications/{verification}', [VerificationController::class, 'show'])->name('verifications.show');
        // 09-12-2026: video calls between VSK users and CRCCs (Jitsi Meet rooms), now or scheduled
        Route::middleware('can:video_calls')->prefix('video-calls')->name('vsk-calls.')->group(function () {
            // 14-12-2026 (round 22, user request "video call End then Not Found"): a call removed or replaced (e.g. demo calls
            // seeded again) never shows Not Found: a page goes to Video Calls with a message, a background call gets 410
            $gone = fn (\Illuminate\Http\Request $r) => $r->expectsJson()
                ? response()->json(['message' => VskCallController::GONE, 'gone' => true], 410)
                : redirect()->route('vsk-calls.index')->with('info', VskCallController::GONE);
            Route::get('/', [VskCallController::class, 'index'])->name('index');
            Route::get('/live', [VskCallController::class, 'live'])->middleware('throttle:30,1')->name('live'); // 09-12-2026: pop-up / ring / auto refresh (every 10 s, several tabs)
            Route::post('/', [VskCallController::class, 'store'])->middleware('throttle:20,1')->name('store');
            Route::get('/{call}/join', [VskCallController::class, 'join'])->name('join')->missing($gone);
            Route::get('/{call}/room', [VskCallController::class, 'room'])->name('room')->missing($gone); // 10-12-2026: call + inspection / verification side by side
            Route::patch('/{call}', [VskCallController::class, 'update'])->name('update')->missing($gone);
            // 10-12-2026: the call checklist beside the call (autosaved while the VSK user types)
            Route::patch('/{call}/checklist', [VskCallController::class, 'checklist'])->middleware('throttle:60,1')->name('checklist')->missing($gone);
            Route::post('/{call}/frame', [VskCallController::class, 'frame'])->middleware('throttle:60,1')->name('frame')->missing($gone); // 11-12-2026 (round 15): Jitsi joined / hung up
        });
        // Inspection Coverage Report (District / Block / Cluster wise) and its configurable coverage period
        Route::prefix('reports/coverage')->name('reports.coverage')->group(function () {
            Route::get('/', [CoverageReportController::class, 'index'])->middleware('can:view_reports')->name('');
            Route::get('/export', [CoverageReportController::class, 'export'])->middleware(['can:view_reports', 'can:export_excel', 'throttle:6,1'])->name('.export'); // 14-12-2026 (round 33): throttled like the PDF
            Route::get('/export-pdf', [CoverageReportController::class, 'exportPdf'])->middleware(['can:view_reports', 'can:export_excel', 'throttle:6,1'])->name('.export-pdf');
            // 03-12-2026: Coverage Settings removed (the report uses the Inspection Rules radius); the old address opens those rules
            Route::get('/settings', fn () => redirect()->route('admin.inspection-rules'))->middleware('can:state_admin')->name('.old-settings'); // 15-12-2026 (round 40): own name, or `route:cache` fails (it took the group's "reports.coverage")
        });
        // Modification V11 item 2: network / internet problems reported at schools
        Route::get('/reports/network-issues', [NetworkIssueController::class, 'index'])->middleware('can:view_reports')->name('reports.network');
        Route::get('/reports/network-issues/export-pdf', [NetworkIssueController::class, 'exportPdf'])
            ->middleware(['can:view_reports', 'can:export_excel', 'throttle:6,1'])->name('reports.network.export-pdf'); // 25-11-2026
        // 10-12-2026: Video Call Verification report (VSK own calls; State all; others their area's CRCCs)
        Route::get('/reports/video-calls', [\App\Http\Controllers\VskCallReportController::class, 'index'])->middleware('can:view_reports')->name('reports.vsk-calls');
        Route::get('/reports/video-calls/export', [\App\Http\Controllers\VskCallReportController::class, 'export'])
            ->middleware(['can:view_reports', 'can:export_excel', 'throttle:6,1'])->name('reports.vsk-calls.export');
        Route::get('/reports/video-calls/export-pdf', [\App\Http\Controllers\VskCallReportController::class, 'exportPdf'])
            ->middleware(['can:view_reports', 'can:export_excel', 'throttle:6,1'])->name('reports.vsk-calls.export-pdf');
        // 27-11-2026: District Ranking (Coverage % and Rating % ranked separately), State-wide viewers
        Route::middleware(['can:view_reports', 'can:view_district_ranking'])->prefix('reports/district-ranking')->name('reports.ranking')->group(function () {
            Route::get('/', [\App\Http\Controllers\DistrictRankingController::class, 'index'])->name('');
            Route::get('/export', [\App\Http\Controllers\DistrictRankingController::class, 'export'])->middleware(['can:export_excel', 'throttle:6,1'])->name('.export');
            Route::get('/export-pdf', [\App\Http\Controllers\DistrictRankingController::class, 'exportPdf'])->middleware(['can:export_excel', 'throttle:6,1'])->name('.export-pdf');
        });
        // V6 Module 10: rating report
        Route::middleware('can:view_reports')->prefix('reports/ratings')->name('reports.ratings')->group(function () {
            Route::get('/', [RatingReportController::class, 'index'])->name('');
            Route::get('/export', [RatingReportController::class, 'export'])->middleware(['can:export_excel', 'throttle:6,1'])->name('.export'); // 14-12-2026 (round 33)
            Route::get('/export-pdf', [RatingReportController::class, 'exportPdf'])->middleware(['can:export_excel', 'throttle:6,1'])->name('.export-pdf');
        });
        // 25-11-2026: the Inspections Excel download is gone (My Inspections in V14, My Area now); the PDF stays
        Route::get('/export-pdf/{mode}', [ReportController::class, 'exportPdf'])->middleware(['can:export_excel', 'throttle:6,1'])->name('inspections.export-pdf');

        /* ---------------- Map View (New Module 1) ---------------- */
        Route::middleware('can:view_reports')->prefix('map')->name('map.')->group(function () {
            Route::get('/', [MapController::class, 'index'])->name('index');
            Route::get('/areas/{level}', [MapController::class, 'areas'])->middleware('throttle:120,1')->name('areas');
            Route::get('/schools', [MapController::class, 'schools'])->middleware('throttle:120,1')->name('schools');
            Route::get('/heat', [MapController::class, 'heat'])->middleware('throttle:60,1')->name('heat'); // 04-12-2026: heat map
            Route::get('/net-schools', [MapController::class, 'netSchools'])->middleware('throttle:120,1')->name('net-schools'); // 28-11-2026
            Route::get('/net-schools/export', [MapController::class, 'netSchoolsExport'])->middleware(['can:export_excel', 'throttle:6,1'])->name('net-schools.export');
            Route::get('/net-schools/export-pdf', [MapController::class, 'netSchoolsPdf'])->middleware(['can:export_excel', 'throttle:6,1'])->name('net-schools.export-pdf');
        });

        /* ---------------- V14 (25-11-2026): holiday calendar ---------------- */
        Route::prefix('holidays')->name('holidays.')->group(function () {
            Route::get('/', [HolidayController::class, 'index'])->name('index');
            Route::middleware('can:manage_holidays')->group(function () {
                Route::post('/', [HolidayController::class, 'store'])->name('store');
                Route::get('/template', [HolidayController::class, 'template'])->name('template');
                Route::post('/import', [HolidayController::class, 'import'])->middleware('throttle:10,1')->name('import');
                // 27-11-2026: a state holiday withdrawn for one district (that district works those days), and restore
                Route::post('/withdraw', [HolidayController::class, 'withdraw'])->middleware('throttle:30,1')->name('withdraw');
                Route::delete('/withdraw/{withdrawal}', [HolidayController::class, 'restoreWithdrawal'])->name('withdraw.destroy');
                // 03-12-2026: the state's weekly off days (State Admin; checked in the controller)
                Route::put('/weekly-off', [HolidayController::class, 'weeklyOff'])->name('weekly-off');
                // 03-12-2026: restore a withdrawn state holiday day in every district (State Admin)
                Route::delete('/{holiday}/withdrawals', [HolidayController::class, 'restoreAll'])->name('withdraw.restore-all');
                Route::put('/{holiday}', [HolidayController::class, 'update'])->name('update');
                Route::delete('/{holiday}', [HolidayController::class, 'destroy'])->name('destroy');
            });
        });

        /* ---------------- V14 item 5: Today's schools (daily school display) ---------------- */
        Route::prefix('today')->name('today.')->group(function () {
            // 01-12-2026: the State Admin's master switch; off = every page but the settings answers 404
            Route::put('/module', [TodaySchoolsController::class, 'module'])->middleware('can:state_admin')->name('module');
            Route::get('/settings', [TodaySchoolsController::class, 'settings'])->middleware('can:manage_holidays')->name('settings');
            Route::put('/settings', [TodaySchoolsController::class, 'updateSettings'])->middleware('can:manage_holidays')->name('settings.update');
            // 14-12-2026 (round 23): State Admin / District Programmer make today's lists now
            Route::post('/generate', [TodaySchoolsController::class, 'generate'])->middleware(['can:manage_holidays', 'throttle:6,1'])->name('generate');
        });
        Route::prefix('today')->name('today.')->middleware(\App\Http\Middleware\EnsureTodayModule::class)->group(function () {
            Route::get('/', [TodaySchoolsController::class, 'index'])->middleware('can:conduct_inspections')->name('index');
            Route::post('/rows/{row}/skip', [TodaySchoolsController::class, 'skip'])->name('skip');
            Route::delete('/rows/{row}', [TodaySchoolsController::class, 'remove'])->name('remove');
            Route::post('/rows/{row}/replace', [TodaySchoolsController::class, 'replace'])->middleware('can:view_reports')->name('replace'); // V15 item 9
            Route::post('/unlock', [TodaySchoolsController::class, 'unlock'])->middleware('can:state_admin')->name('unlock');           // V15 item 11
            Route::get('/assign', [TodaySchoolsController::class, 'assign'])->middleware('can:view_reports')->name('assign');
            Route::post('/assign', [TodaySchoolsController::class, 'storeAssign'])->middleware(['can:view_reports', 'throttle:30,1'])->name('assign.store');
        });

        /* ---------------- V15 (26-11-2026): in-app alerts (the bell) ---------------- */
        Route::prefix('alerts')->name('alerts.')->group(function () {
            Route::get('/', [\App\Http\Controllers\AlertController::class, 'index'])->name('index');
            Route::get('/count', [\App\Http\Controllers\AlertController::class, 'count'])->middleware('throttle:120,1')->name('count');
            Route::get('/{alert}/open', [\App\Http\Controllers\AlertController::class, 'open'])->name('open');
            Route::post('/read-all', [\App\Http\Controllers\AlertController::class, 'readAll'])->name('read-all');
            // 15-12-2026 (round 34, user request "top notification bell: remove all from the list"): Clear all + remove one
            Route::delete('/', [\App\Http\Controllers\AlertController::class, 'clearAll'])->middleware('throttle:30,1')->name('clear');
            Route::delete('/{alert}', [\App\Http\Controllers\AlertController::class, 'destroy'])->middleware('throttle:120,1')->name('destroy');
        });

        /* ---------------- V14 item 1: Instruction / Notification / Order letters ---------------- */
        Route::prefix('notices')->name('notices.')->group(function () {
            Route::get('/', [NoticeController::class, 'index'])->name('index');
            Route::middleware('can:issue_notices')->group(function () {
                Route::get('/create', [NoticeController::class, 'create'])->name('create');
                Route::post('/', [NoticeController::class, 'store'])->middleware('throttle:20,1')->name('store');
                Route::post('/{notice}/withdraw', [NoticeController::class, 'withdraw'])->name('withdraw');
                Route::post('/{notice}/home', [NoticeController::class, 'home'])->name('home'); // 25-11-2026: homepage Latest Notice
                Route::post('/{notice}/pin', [NoticeController::class, 'pin'])->name('pin'); // 25-11-2026: Latest Notification
            });
            Route::get('/{notice}', [NoticeController::class, 'show'])->name('show');
            Route::get('/{notice}/attachment', [NoticeController::class, 'attachment'])->name('attachment');
        });

        // 14-12-2026 (round 31, user request): the Inspection Schedules module (New Module 2) was removed

        /* ---------------- Administration ---------------- */
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::middleware('can:approve_registrations')->group(function () {
                Route::get('/approvals', [Admin\ApprovalController::class, 'index'])->name('approvals.index');
                Route::get('/approvals/{registration}', [Admin\ApprovalController::class, 'show'])->name('approvals.show');
                Route::post('/approvals/{registration}/approve', [Admin\ApprovalController::class, 'approve'])->name('approvals.approve');
                Route::post('/approvals/{registration}/reject', [Admin\ApprovalController::class, 'reject'])->name('approvals.reject');
            });
            Route::get('/users/{user}/id-proof', [Admin\ApprovalController::class, 'idProof'])->name('users.id-proof');
            Route::get('/users/{user}/photo', [Admin\ApprovalController::class, 'photo'])->name('users.photo');

            Route::middleware('can:manage_users')->group(function () {
                Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
                // 09-12-2026: the State Admin adds a user of any type (before /users/{user}, so "create" is not read as a user key)
                Route::middleware('can:state_admin')->group(function () {
                    Route::get('/users/create', [Admin\UserCreateController::class, 'create'])->name('users.create');
                    Route::post('/users', [Admin\UserCreateController::class, 'store'])->name('users.store');
                    Route::put('/users/{user}/vsk-districts', [Admin\UserController::class, 'vskDistricts'])->name('users.vsk-districts');
                });
                Route::get('/users/{user}', [Admin\UserController::class, 'show'])->name('users.show');
                Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
                Route::patch('/users/{user}/status', [Admin\UserController::class, 'toggleStatus'])->name('users.status');
                Route::post('/users/{user}/transfer', [Admin\UserController::class, 'transfer'])->name('users.transfer');
                Route::post('/users/{user}/reset-password', [Admin\UserController::class, 'resetPassword'])->name('users.reset-password');
                Route::put('/users/{user}/permissions', [Admin\UserController::class, 'permissions'])->name('users.permissions');
                // 16-12-2026 (round 59): vacant clusters of the district as a CRCC's extra charge (State Admin, District Programmer)
                Route::post('/users/{user}/extra-clusters', [Admin\CrccExtraClusterController::class, 'store'])->middleware('throttle:20,1')->name('users.extra-clusters.store');
                Route::delete('/users/{user}/extra-clusters/{extra}', [Admin\CrccExtraClusterController::class, 'destroy'])->middleware('throttle:20,1')->name('users.extra-clusters.destroy');
                // 03-12-2026: the District Programmer / Block MIS decide the mobile changes of the officers they manage
                Route::get('/mobile-requests', [Admin\MobileRequestController::class, 'index'])->name('mobile-requests.index');
                Route::post('/mobile-requests/{mobileRequest}', [Admin\MobileRequestController::class, 'decide'])->name('mobile-requests.decide');
            });

            Route::middleware('can:state_admin')->group(function () {
                Route::get('/audit', [Admin\AuditLogController::class, 'index'])->name('audit.index');
                // Modification V13 item 4: audit / cache clean-up
                Route::post('/audit/purge', [Admin\AuditLogController::class, 'purge'])->middleware('throttle:5,1')->name('audit.purge');
                Route::post('/audit/cache', [Admin\AuditLogController::class, 'clearCache'])->middleware('throttle:5,1')->name('audit.cache');
                Route::get('/audit/archive/{file}', [Admin\AuditLogController::class, 'archive'])->name('audit.archive');
                // 25-11-2026: clean the test inspection data (refused in production)
                Route::get('/test-data', [Admin\TestDataController::class, 'index'])->name('test-data.index');
                Route::post('/test-data/clean', [Admin\TestDataController::class, 'clean'])->middleware('throttle:3,1')->name('test-data.clean');
                // V6 Module 6: login user monitoring
                Route::get('/login-report', [Admin\LoginReportController::class, 'index'])->name('login-report.index');
                Route::get('/login-report/export', [Admin\LoginReportController::class, 'export'])->middleware('throttle:6,1')->name('login-report.export'); // 14-12-2026 (round 33)
                // Modification V8 item 7: daily login report with the current login status
                Route::get('/login-report/daily', [Admin\LoginReportController::class, 'daily'])->name('login-report.daily');
                Route::get('/login-report/daily/export', [Admin\LoginReportController::class, 'dailyExport'])->middleware('throttle:6,1')->name('login-report.daily.export'); // 14-12-2026 (round 33)
                Route::get('/login-report/users/{user}', [Admin\LoginReportController::class, 'user'])->name('login-report.user');
                // 26-11-2026: inspection start rules (repeat block window, different levels on the same day)
                Route::get('/inspection-rules', [Admin\InspectionRuleController::class, 'edit'])->name('inspection-rules');
                Route::put('/inspection-rules', [Admin\InspectionRuleController::class, 'update'])->name('inspection-rules.update');
                // 09-12-2026: VSK ↔ CRCC video calls: Jitsi server (no host sign-in), platform chosen first, low bandwidth
                Route::get('/video-call-settings', [Admin\VideoCallSettingController::class, 'edit'])->name('video-call-settings');
                Route::put('/video-call-settings', [Admin\VideoCallSettingController::class, 'update'])->name('video-call-settings.update');
                // 10-12-2026: sign-out when idle (every user) and the office hours (video calls, the CRCC's location)
                Route::get('/session-settings', [Admin\SessionSettingController::class, 'edit'])->name('session-settings');
                Route::put('/session-settings', [Admin\SessionSettingController::class, 'update'])->name('session-settings.update');
                // 09-12-2026: Google Meet links made automatically: the OAuth client, connect / disconnect one Google account
                Route::put('/video-call-settings/google', [Admin\VideoCallSettingController::class, 'googleClient'])->name('video-call-settings.google.client');
                Route::post('/video-call-settings/google/connect', [Admin\VideoCallSettingController::class, 'googleConnect'])->name('video-call-settings.google');
                Route::get('/video-call-settings/google/callback', [Admin\VideoCallSettingController::class, 'googleCallback'])->name('video-call-settings.google.callback');
                Route::delete('/video-call-settings/google', [Admin\VideoCallSettingController::class, 'googleDisconnect'])->name('video-call-settings.google.disconnect');

                // 03-12-2026: the old School Display Settings address (merged into Inspection Rules)
                Route::get('/school-display', fn () => redirect()->route('admin.inspection-rules'));
                // 14-12-2026 (round 31, user request): the Settings Overview page was removed (it repeated the sidebar list)
            });

            // V16 item 1 (27-11-2026): the Location and School Master lists and downloads, also for District Programmers / Block MIS (own area, read-only)
            Route::middleware('can:view_masters')->group(function () {
                Route::get('/locations/{type?}', [Admin\LocationController::class, 'index'])->name('locations.index');
                Route::get('/locations/{type}/export/{format}', [Admin\LocationController::class, 'export'])->whereIn('format', ['excel', 'pdf'])->middleware('throttle:10,1')->name('locations.export');
                Route::get('/schools', [Admin\SchoolMasterController::class, 'index'])->name('schools.index');
                Route::get('/schools-export', [Admin\SchoolMasterController::class, 'export'])->name('schools.export');
                Route::get('/schools-export-pdf', [Admin\SchoolMasterController::class, 'exportPdf'])->middleware('throttle:10,1')->name('schools.export-pdf');
            });

            Route::middleware('can:manage_masters')->group(function () {
                Route::post('/locations/{type}', [Admin\LocationController::class, 'store'])->name('locations.store');
                Route::put('/locations/{type}/{id}', [Admin\LocationController::class, 'update'])->name('locations.update');
                Route::delete('/locations/{type}/{id}', [Admin\LocationController::class, 'destroy'])->name('locations.destroy'); // V13
                Route::get('/schools/create', [Admin\SchoolMasterController::class, 'create'])->name('schools.create');
                Route::post('/schools', [Admin\SchoolMasterController::class, 'store'])->name('schools.store');
                Route::get('/schools/{school}/edit', [Admin\SchoolMasterController::class, 'edit'])->name('schools.edit');
                Route::put('/schools/{school}', [Admin\SchoolMasterController::class, 'update'])->name('schools.update');
                // Modification V13: list export, delete an unused school, remove a district's unused schools
                Route::delete('/schools/{school}', [Admin\SchoolMasterController::class, 'destroy'])->name('schools.destroy');
                Route::post('/schools-remove-district', [Admin\SchoolMasterController::class, 'removeDistrict'])->name('schools.remove-district');
                // AC / PC Master (Assembly and Parliamentary constituencies)
                Route::get('/constituencies', [Admin\ConstituencyController::class, 'index'])->name('constituencies.index');
                Route::post('/constituencies/{type}', [Admin\ConstituencyController::class, 'store'])->whereIn('type', ['ac', 'pc'])->name('constituencies.store');
                Route::put('/constituencies/ac/{ac}', [Admin\ConstituencyController::class, 'updateAc'])->name('constituencies.ac.update');
                Route::put('/constituencies/pc/{pc}', [Admin\ConstituencyController::class, 'updatePc'])->name('constituencies.pc.update');
                Route::delete('/constituencies/ac/{ac}', [Admin\ConstituencyController::class, 'destroyAc'])->name('constituencies.ac.destroy'); // V13
                Route::delete('/constituencies/pc/{pc}', [Admin\ConstituencyController::class, 'destroyPc'])->name('constituencies.pc.destroy');
                // FLN TLM master (classroom observation, step 4)
                Route::get('/tlm-items', [Admin\TlmItemController::class, 'index'])->name('tlm.index');
                Route::post('/tlm-items', [Admin\TlmItemController::class, 'store'])->name('tlm.store');
                Route::put('/tlm-items/{tlmItem}', [Admin\TlmItemController::class, 'update'])->name('tlm.update');
                Route::delete('/tlm-items/{tlmItem}', [Admin\TlmItemController::class, 'destroy'])->name('tlm.destroy'); // V13
                // 25-11-2026: Notices & Orders letter types
                Route::get('/notice-types', [Admin\NoticeTypeController::class, 'index'])->name('notice-types.index');
                Route::post('/notice-types', [Admin\NoticeTypeController::class, 'store'])->name('notice-types.store');
                Route::put('/notice-types/{noticeType}', [Admin\NoticeTypeController::class, 'update'])->name('notice-types.update');
                Route::patch('/notice-types/{noticeType}/status', [Admin\NoticeTypeController::class, 'status'])->name('notice-types.status');
                // Rating Settings (New Module 3)
                Route::get('/rating', [Admin\RatingController::class, 'index'])->name('rating.index');
                Route::post('/rating', [Admin\RatingController::class, 'update'])->name('rating.update');
                Route::post('/rating/recalculate', [Admin\RatingController::class, 'recalculate'])->middleware('throttle:5,1')->name('rating.recalculate');

                Route::get('/imports', [Admin\ImportController::class, 'index'])->name('imports.index');
                Route::post('/imports', [Admin\ImportController::class, 'store'])->name('imports.store');
                Route::get('/imports/template/{type}', [Admin\ImportController::class, 'template'])->name('imports.template');
                // District-wise School Master upload: check (dry run) then confirm; district school counts
                Route::post('/imports/preview', [Admin\ImportController::class, 'preview'])->name('imports.preview');
                Route::post('/imports/confirm', [Admin\ImportController::class, 'confirm'])->name('imports.confirm');
                Route::post('/imports/cancel', [Admin\ImportController::class, 'cancel'])->name('imports.cancel');
                Route::get('/imports/status', [Admin\ImportController::class, 'status'])->middleware('throttle:120,1')->name('imports.status'); // 26-11-2026
                Route::get('/imports/district-blocks', [Admin\ImportController::class, 'district'])->name('imports.district');
                Route::get('/imports/report/export', [Admin\ImportController::class, 'report'])->name('imports.report');
                Route::get('/imports/{batch}/errors', [Admin\ImportController::class, 'errors'])->name('imports.errors');
            });
        });
    });
});
