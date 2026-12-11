<?php

/*
| Configurable values marked "Proposed" in PRD Sec 30. Confirm with the Department.
*/
return [
    'draft_expiry_days' => (int) env('INSPECTION_DRAFT_EXPIRY_DAYS', 7),
    // 10-12-2026 (round 6, user request "verify inspection: only the question section; the video call verifies the school"):
    // the VSK Verify form asks only the VER_xx questions and the result (VerificationDefinition::questionsOnly())
    'verify_questions_only' => (bool) env('VERIFY_QUESTIONS_ONLY', true),

    'login' => [
        // Modification V3: lock after 3 wrong attempts for 20 minutes; CAPTCHA from the 3rd attempt
        'captcha_after_failures' => (int) env('LOGIN_CAPTCHA_AFTER', 2),
        // Math CAPTCHA ("7 + 4 = ?") on every login (AppSupportMathCaptcha)
        'math_captcha' => (bool) env('LOGIN_MATH_CAPTCHA', true),
        'lock_after_failures' => (int) env('LOGIN_LOCK_AFTER', 3),
        'lock_minutes' => (int) env('LOGIN_LOCK_MINUTES', 20),
    ],

    'id_proof' => [
        'max_kb' => 2048,                // a JPG / PNG over this is made smaller in the browser (fit 2000 × 1500)
        'max_side_px' => 2000,
        'short_side_px' => 1500,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    // 27-11-2026 photo rule: JPG / JPEG / PNG only, at most max_kb (2 MB). A chosen file over it or of another type is
    // refused with a warning (checkPhotoFile() in resources/js/image-shrink.js); one within it is fitted to max_side × short_side.
    'employee_photo' => [
        'max_kb' => 2048,
        'max_side_px' => 800,            // standard 600 × 800 (portrait) / 800 × 600
        'short_side_px' => 600,
        'mimes' => ['jpg', 'jpeg', 'png'],
    ],

    'evidence' => [
        'max_photos' => 20,              // total incl. mandatory set
        'photo_max_kb' => 2048,          // 27-11-2026: 2 MB; a gallery file over it is refused, camera photos are encoded under it
        'photo_max_side_px' => 1600,     // standard 1600 × 1200 (landscape) / 1200 × 1600 (portrait)
        'photo_short_side_px' => 1200,
        'max_documents' => 5,
        'document_max_kb' => 5120,
        'document_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
        'photo_mimes' => ['image/jpeg'],
        'clamav_binary' => env('CLAMAV_BINARY'), // e.g. C:\ClamAV\clamscan.exe ; null = skip scan
    ],

    // Mandatory photograph categories and minimum count (Modification V1, step 7)
    'mandatory_photos' => [
        'school' => 1,
        'toilet_block' => 1,
        'ict_smart' => 1,
        'classroom_transaction' => 1,
    ],

    'captcha_enabled' => (bool) env('CAPTCHA_ENABLED', true),

    // 08-12-2026 (user request "TLM List hide from this form"): the FLN / ECCE TLM item list on step 4 ("Which TLM / ECCE
    // was used?"), its column on the blank form and the ticked items in the report / PDF. Off: only Use of TLM / ECCE (Yes / No).
    'tlm_items' => (bool) env('TLM_ITEMS', false),

    // Demo accounts panel on the login page (DemoUserSeeder). Never shown when APP_ENV=production.
    'demo_logins' => (bool) env('DEMO_LOGINS', true),

    // 25-11-2026: Admin Settings → Clean Test Data (TestDataCleaner). Local server only: on by default for APP_ENV local /
    // testing, off otherwise; never available in production, whatever this says. When off the page is a 404.
    'test_data_cleanup' => (bool) env('TEST_DATA_CLEANUP', in_array(env('APP_ENV'), ['local', 'testing'], true)),

    // 11-12-2026 (user request "localhost: allow the location for testing"): on the local server the near-school check
    // (StartRadius) and the CRCC "Allow your location" page at sign-in are skipped. On by default only for APP_ENV
    // local; never applies in production, whatever this says (StartRadius::bypassed()).
    'location_bypass' => (bool) env('LOCATION_BYPASS', env('APP_ENV') === 'local'),

    // Load testing only (V5 Step 2, Product Details/LOAD_TEST.md): lifts the per-IP login rate limit. Always off in production.
    'loadtest' => (bool) env('LOADTEST_MODE', false) && env('APP_ENV') !== 'production',

    // New Module 1, Map View: OpenStreetMap tiles through Leaflet (bundled, no CDN).
    // For a self-hosted or commercial tile server set MAP_TILE_URL / MAP_TILE_ATTRIBUTION.
    'map' => [
        'tiles' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAP_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'),
        // 04-12-2026 (user request "attractive layer"): base maps the Map View can switch between (the first is the default).
        // 'labels' = an optional overlay drawn above the imagery (place names, boundaries).
        // 04-12-2026: the first layer is the default for a new user (Voyager: colourful and clean); the choice is remembered
        // 04-12-2026 (later, user request): Google Streets / Satellite / Terrain first (Google Streets is the default for a new
        // user). These are Google's public tile servers without an API key: MAP_GOOGLE_LAYERS=false leaves them out.
        'google_layers' => (bool) env('MAP_GOOGLE_LAYERS', true),
        // 05-12-2026 (user request): the Map View opens on Terrain (OpenTopoMap 'terrain'; Google Terrain removed, later the same day)
        // 11-12-2026 (user request "Default Map View: clean Google Map simple view"): every map opens on Google Simple
        'default_layer' => env('MAP_DEFAULT_LAYER', 'gsimple'),
        // 05-12-2026 (later, user request): Find School and the school page open on Google Streets (Terrain when the Google layers are off)
        // 11-12-2026: Find School, the school page and the VSK Near Map open on Google Simple too
        'school_layer' => env('MAP_SCHOOL_LAYER', 'gsimple'),
        'google' => [
            // 11-12-2026: Google Streets without shops, businesses, other place markers (s.t:2 = POI) and transit (s.t:4)
            'gsimple' => ['label' => 'Google Simple', 'url' => 'https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}&hl=en&apistyle=s.t%3A2%7Cp.v%3Aoff%2Cs.t%3A4%7Cp.v%3Aoff',
                'attribution' => 'Map data &copy; Google', 'maxZoom' => 20, 'subdomains' => ['0', '1', '2', '3']],
            'google' => ['label' => 'Google Streets', 'url' => 'https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}&hl=en',
                'attribution' => 'Map data &copy; Google', 'maxZoom' => 20, 'subdomains' => ['0', '1', '2', '3']],
            // 04-12-2026 (later): Hybrid = satellite with roads and names; Satellite = imagery only
            'ghybrid' => ['label' => 'Google Hybrid', 'url' => 'https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}&hl=en',
                'attribution' => 'Imagery &copy; Google', 'maxZoom' => 20, 'subdomains' => ['0', '1', '2', '3']],
            'gsat' => ['label' => 'Google Satellite', 'url' => 'https://mt{s}.google.com/vt/lyrs=s&x={x}&y={y}&z={z}&hl=en',
                'attribution' => 'Imagery &copy; Google', 'maxZoom' => 20, 'subdomains' => ['0', '1', '2', '3']],
            // 05-12-2026 (user request): Google Terrain (lyrs=p) removed; Terrain = OpenTopoMap below
        ],
        // 04-12-2026 (later): Google roads and place names only (transparent), an overlay switch in the Layers button
        'google_roads' => ['url' => 'https://mt{s}.google.com/vt/lyrs=h&x={x}&y={y}&z={z}&hl=en', 'maxZoom' => 20, 'subdomains' => ['0', '1', '2', '3']],
        'layers' => [
            'voyager' => ['label' => 'Voyager', 'url' => 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png',
                'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>', 'maxZoom' => 19],
            'street' => ['label' => 'Street', 'url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
                'attribution' => env('MAP_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'), 'maxZoom' => 19],
            'light' => ['label' => 'Light', 'url' => 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png',
                'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>', 'maxZoom' => 19],
            'dark' => ['label' => 'Dark', 'url' => 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
                'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>', 'maxZoom' => 19],
            'satellite' => ['label' => 'Satellite', 'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                'attribution' => 'Imagery &copy; Esri, Maxar, Earthstar Geographics', 'maxZoom' => 19,
                'labels' => 'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}'],
            'terrain' => ['label' => 'Terrain', 'url' => 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
                'attribution' => 'Map data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, SRTM | &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)', 'maxZoom' => 17],
        ],
        'center' => [26.2, 92.9],   // Assam
        'zoom' => 7,
        'cache_seconds' => (int) env('MAP_CACHE_SECONDS', 60),
        'heat_auto' => (int) env('MAP_HEAT_AUTO', 2000), // 04-12-2026: the heat map turns on by itself above this many schools in view
        // Boundaries drawn when the files exist. Built from the KML files by `php artisan map:boundaries`.
        // District features match the District Master by property "code" or "name".
        'geojson' => [
            'state' => 'geo/assam-state.geojson',
            'districts' => 'geo/assam-districts.geojson',
            // V6 Module 7: one dissolved outline per KML district, plus index.json (name, slug, bbox)
            'district_dir' => 'geo/districts',
        ],
        // V6 Module 8: road route from the officer's position to a school (OSRM, called from the browser only when
        // the officer presses "Show route"). The public demo server is for light use; point MAP_ROUTING_URL to your own.
        'routing' => [
            'enabled' => (bool) env('MAP_ROUTING', true),
            'url' => rtrim(env('MAP_ROUTING_URL', 'https://router.project-osrm.org'), '/'),
            'profile' => env('MAP_ROUTING_PROFILE', 'driving'),
            'timeout' => 8000, // ms
        ],
    ],

    // New Module 2, inspection scheduling
    'schedule' => [
        'approval_required' => (bool) env('SCHEDULE_APPROVAL_REQUIRED', true), // an officer's own plan needs a higher officer's approval
        'max_per_day' => (int) env('SCHEDULE_MAX_PER_DAY', 8),
        'max_days_ahead' => 92,         // plans can be made up to about 3 months ahead
        'road_factor' => 1.3,           // straight-line km × factor ≈ road km
        'avg_speed_kmh' => 25,          // rural roads, for the estimated travel time
        'visit_minutes' => 60,          // time spent at each school
        'day_start' => '09:30',         // planned start of the day's visits
    ],

    // V14 (25-11-2026): holiday calendar. Weekly off days: 0 = Sunday … 6 = Saturday (Today's schools settings may override)
    'holidays' => [
        'weekly_off' => [0],
        'import_max_kb' => 2048,
    ],

    // V14 item 5: Today's schools. The settings (limit, priorities, …) are in the daily_display_settings table (admin screen);
    // these answers on a school's latest submitted inspection count as open issues ("Issue-based priority").
    'daily_list' => [
        // V16 (27-11-2026): with no scheduler seen, page views run today:notify (at most every 5 minutes)
        'alert_fallback' => (bool) env('TODAY_ALERT_FALLBACK', true),
        // 28-11-2026: a holiday change from tomorrow on takes back lists made ahead and moves the next-day notice on
        'holiday_recheck' => (bool) env('TODAY_HOLIDAY_RECHECK', true),
        'issue_answers' => [
            'CND_03' => ['no'], // Functional Toilet for Girls
            'CND_05' => ['no'], // Functional Toilet for Boys
            'CND_07' => ['no'], // Safe Drinking Water Facility
            'CND_08' => ['no'], // Electricity
            'CND_11' => ['no'], // Adequate Number of Classrooms
            'NET_01' => ['yes'], // Internet / network problem
        ],
    ],

    // V14 item 1: Instruction / Notification / Order letter attachments (private disk, notices/)
    'notice' => [
        'max_kb' => (int) env('NOTICE_MAX_KB', 5120),
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
    ],

    // V6 Module 5: passwords are RSA-encrypted in the browser before submit (App\Services\PasswordCrypto)
    'security' => [
        'encrypt_passwords' => (bool) env('PASSWORD_ENCRYPTION', true),
        // refuse a plain-text password (off in phpunit.xml; also accepted in load-test mode)
        'require_encrypted_password' => (bool) env('PASSWORD_ENCRYPTION_REQUIRED', true),
        'key_dir' => 'keys', // on the private disk: storage/app/private/keys
    ],

    // Modification V9: ratings are still calculated at submit, but not shown to users (report, lists,
    // school page, map, Rating Report) unless RATING_DISPLAY=true. Admin Rating Settings stays available.
    'rating' => [
        'display' => (bool) env('RATING_DISPLAY', false),
    ],

    // 30-11-2026: the red "Latest Notice" strip at the top of the Dashboard, and the notice options that feed it
    // (Show on homepage, Set as Latest Notification), are hidden unless DASHBOARD_TICKER=true.
    'dashboard_ticker' => (bool) env('DASHBOARD_TICKER', false),

    // Inspection Coverage Report: defaults used until the State Admin saves a coverage setting
    // (table coverage_settings). Bands colour the coverage % per area (minimum % => label, colour).
    'coverage' => [
        'period_type' => 'monthly',        // daily | weekly | monthly | quarterly | custom
        'inspection_cycle' => 'quarterly', // monthly | quarterly | half_yearly | yearly
        'verify_radius_m' => 500,          // a visit is verified when a location is within this distance of the school
        'bands' => [75 => ['Good', 'success'], 50 => ['Moderate', 'primary'], 25 => ['Low', 'warning'], 0 => ['Critical', 'danger']],
    ],

    'max_suggestions' => 3,
    'per_page' => 25,
    // 23-11-2026: most schools in one School Master PDF (DomPDF); larger lists need a filter or the Excel export
    'master_pdf_max_rows' => (int) env('MASTER_PDF_MAX_ROWS', 3000),
    // 04-12-2026 (later): My Inspections / Inspections in My Area PDF (≈ 30 ms a row in DomPDF: 1,000 rows ≈ 30-40 s)
    'list_pdf_max_rows' => (int) env('LIST_PDF_MAX_ROWS', 1000),
    // 23-11-2026: password of the protected My Schools Excel sheet (empty = a random one per file, so it stays read-only)
    'excel_password' => env('EXCEL_PROTECT_PASSWORD'),

    // V12 item 6: largest Excel upload (School / Location Master), in KB. A state-wide School Master file is large.
    'import_max_kb' => (int) env('IMPORT_MAX_KB', 51200),
    // Modification V13 item 5: an upload request may run this long (seconds, 0 = no limit) with this much memory
    'import_timeout' => (int) env('IMPORT_TIMEOUT', 0),
    'import_memory' => env('IMPORT_MEMORY', '2048M'),
    // Modification V13 item 4: audit entries older than this are archived to Excel and deleted (monthly, or by the State Admin)
    'audit_retention_days' => (int) env('AUDIT_RETENTION_DAYS', 30),
    'retention_years' => 5,
    // 25-11-2026: a database query slower than this (ms) is written to the log as a warning (0 = off)
    'slow_query_ms' => (int) env('SLOW_QUERY_MS', 1000),
    // 26-11-2026: outside production a lazy-loaded relation (an N+1 query) is written to the log. "throw" makes it
    // an error (used by tests to find them); "off" disables the check.
    'lazy_loading' => env('LAZY_LOADING_CHECK', 'log'),

    // Excel uploads checked but never confirmed are removed after this many hours (exports:purge). Was
    // export_queue.keep_hours (EXPORT_KEEP_HOURS) until the background Downloads page was removed (01-12-2026).
    'import_keep_hours' => (int) env('IMPORT_KEEP_HOURS', env('EXPORT_KEEP_HOURS', 24)),

    // 01-12-2026: Find School ("+ New inspection") map: the officer's nearest schools, at most max pins. The
    // "inside / outside" distance is the visit verification radius of the Coverage settings (admin setting).
    'nearby' => [
        'max' => (int) env('NEARBY_MAX', 60),
    ],
    // 03-12-2026: "open / start only near the school" (On / Off and the radius) is set on Admin Settings → Inspection
    // Rules (SchoolDisplaySetting); the START_RADIUS_CHECK env switch was removed so nothing overrides it.
    // 09-12-2026: VSK (Vidya Samiksha Kendra) video calls with the CRCCs run in Jitsi Meet rooms. The server is set on
    // Admin Settings → Video Call Settings (VideoCallSetting); this is only the first value of that setting. meet.jit.si
    // asks the first person in a room to sign in (the other waits), so the default is a public server without sign-in.
    'vsk' => [
        'jitsi_base' => env('VSK_JITSI_BASE', 'https://meet.element.io'),
    ],
];
