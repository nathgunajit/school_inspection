<?php

namespace App\Http\Controllers;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\User;
use App\Models\VskCall;
use App\Notifications\VideoCallScheduled;
use App\Notifications\VideoCallUpdated;
use App\Services\AuditLogger;
use App\Services\GoogleMeetService;
use App\Services\JurisdictionService;
use App\Services\Otp\OtpSender;
use App\Support\UrlId;
use App\Support\UserPresence;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 09-12-2026: video calls between a VSK user and a CRCC (Cluster officer) of the VSK user's district, in Jitsi Meet
 * rooms (config inspection.vsk.jitsi_base). Either side books a call (now or later); the other side gets a bell alert.
 * Only the two people on a call see or join it. The VSK user records the outcome; either may cancel. All audited.
 */
class VskCallController extends Controller
{
    /** 09-12-2026: an incoming call rings for this many minutes after it is booked / after its time. */
    public const RING_MINUTES = 5;

    /** 14-12-2026 (round 22): a call that no longer exists (routes/web.php ->missing()). */
    public const GONE = 'This video call is no longer available (it was removed or replaced).';

    /** 14-12-2026 (round 22): an action on a call that is already completed or cancelled. */
    public const CLOSED = 'This video call is already closed.';

    /** 16-12-2026 (round 56): how a call's time is written in alerts and SMS (12-hour, like the rest of the app). */
    public const WHEN = 'D d M, h:i A';

    /** 16-12-2026 (round 56): the message when a call's join window has passed (it becomes Missed). */
    public const MISSED_MSG = 'This call was missed (its time has passed). Schedule a new one.';

    public function __construct(private JurisdictionService $j) {}

    public function index(Request $request)
    {
        $user = $request->user();
        VskCall::maybeCloseMissed(); // 16-12-2026 (round 56): calls whose time passed leave Upcoming as Missed
        $mine = VskCall::query()->where(fn ($q) => $q->where('vsk_user_id', $user->id)->orWhere('crcc_user_id', $user->id));
        $with = ['vsk:id,name,level,mobile,gender,photo_path', 'crcc:id,name,level,mobile,gender,photo_path', 'crcc.currentJurisdiction.cluster:id,name,code',
            'inspection:id,school_id,inspection_date', 'inspection.school:id,name,udise_code', 'school:id,name,udise_code'];

        // 11-12-2026 (round 19, user request "Upcoming and Past call filter also"): search (school name / UDISE, the other
        // person's name / mobile), the CRCC (VSK), From–To (past), tabs Upcoming All / Today / This week / Live and Past
        // All / Completed / Cancelled; everything from the query string, scoped to the user's own calls
        $f = $this->callFilters($request, $user);
        $mine->tap(fn ($q) => $this->applyCallFilters($q, $f, $user));

        // 16-12-2026 (round 56): only calls still joinable or to come (a past one is Missed, in Past calls)
        $upcoming = $mine->clone()->where('status', VskCall::SCHEDULED)->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))
            ->with($with)->orderBy('scheduled_at')->get();
        $upTests = [
            'today' => fn (VskCall $c) => $c->scheduled_at->isToday(),
            'week' => fn (VskCall $c) => $c->scheduled_at->lte(now()->endOfWeek()),
            'live' => fn (VskCall $c) => $c->isLive(),
        ];
        $upCounts = ['all' => $upcoming->count()] + collect($upTests)->map(fn ($t) => $upcoming->filter($t)->count())->all();
        if ($f['up'] !== 'all') {
            $upcoming = $upcoming->filter($upTests[$f['up']])->values();
        }
        // 10-12-2026 (user request "online and within 100 m: highlight the call"): the VSK user sees which CRCCs are at the call's school
        $near = $user->level === UserLevel::Vsk ? \App\Support\CallNearness::for($upcoming->pluck('crcc_user_id'),
            $upcoming->filter(fn (VskCall $c) => $c->school_id && $c->scheduled_at->isToday())->unique('crcc_user_id')
                ->mapWithKeys(fn (VskCall $c) => [$c->crcc_user_id => $c->school_id])->all()) : [];
        // 09-12-2026 (user request "completed inspections and signed-in users first"): who is online now, and which linked
        // (completed) inspections the call's VSK user has not verified yet
        $online = UserPresence::onlineIds($upcoming->map(fn (VskCall $c) => $c->vsk_user_id === $user->id ? $c->crcc_user_id : $c->vsk_user_id));
        $verified = $upcoming->whereNotNull('inspection_id')->isEmpty() ? collect() : InspectionVerification::query()
            ->whereIn('inspection_id', $upcoming->pluck('inspection_id')->filter()->unique())
            ->where('status', InspectionVerification::SUBMITTED)->get(['inspection_id', 'user_id'])
            ->map(fn ($v) => $v->inspection_id.':'.$v->user_id)->flip();
        $toVerify = fn (VskCall $c) => $c->inspection_id && ! $verified->has($c->inspection_id.':'.$c->vsk_user_id);
        $otherId = fn (VskCall $c) => $c->vsk_user_id === $user->id ? $c->crcc_user_id : $c->vsk_user_id;

        // 11-12-2026 (round 15, user requests "Video Calls page: add video call also" and "active user background colour: near
        // school and inspection started"): a VSK user gets New Video Call (the Desk's popup, CRCCs of their districts) and
        // each card knows whether its CRCC is inspecting now (a draft today)
        $vskExtra = ['choices' => collect(), 'todayLists' => collect(), 'inspecting' => collect()];
        if ($user->level === UserLevel::Vsk && $user->vskDistrictIds()) {
            $clusters = \App\Support\VskCrccs::clusters($user->vskDistrictIds());
            $crccs = \App\Support\VskCrccs::crccs($clusters->keys());
            $crccOnline = UserPresence::onlineIds($crccs->pluck('id'));
            $vskExtra['choices'] = \App\Support\VskCrccs::choices($crccs, $clusters, $crccOnline);
            $vskExtra['todayLists'] = \App\Support\CrccTodaySchools::for($crccs->pluck('id'));
            $vskExtra['inspecting'] = \App\Support\VskMonitor::inspections($upcoming->pluck('crcc_user_id')->unique())['by_crcc']
                ->filter(fn ($i) => $i->status === \App\Enums\InspectionStatus::Draft);
        }

        $past = $mine->clone()->where(fn ($q) => $q->where('status', '!=', VskCall::SCHEDULED)
                ->orWhere('scheduled_at', '<', now()->subMinutes(VskCall::OVERDUE_MINUTES))) // round 56: not closed yet = missed
            ->when($f['from'], fn ($q, $d) => $q->where('scheduled_at', '>=', $d.' 00:00:00'))
            ->when($f['to'], fn ($q, $d) => $q->where('scheduled_at', '<', Carbon::parse($d)->addDay()->toDateString().' 00:00:00'));
        $byStatus = $past->clone()->reorder()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');
        $pastCounts = ['all' => (int) $byStatus->sum()] + collect(self::PAST_TABS)->except('all')->map(fn ($l, $k) => (int) ($byStatus[$k] ?? 0))->all();

        return view('vsk.calls', $vskExtra + [
            // live calls, then the other person online, then a completed inspection still to verify, then by time
            'upcoming' => $upcoming->sortBy(fn (VskCall $c) => [$c->isLive() ? 0 : 1, isset($online[$otherId($c)]) ? 0 : 1,
                $toVerify($c) ? 0 : 1, $c->scheduled_at->timestamp])->values(),
            'online' => $online,
            'near' => $near,
            'toVerify' => $upcoming->filter($toVerify)->pluck('id')->flip(),
            'past' => $past->clone()->when($f['st'] !== 'all', fn ($q) => $q->where('status', $f['st']))->with($with)->latest('scheduled_at')
                ->paginate(config('inspection.per_page'))->withQueryString(),
            'filters' => $f,
            'upCounts' => $upCounts,
            'pastCounts' => $pastCounts,
        ]);
    }

    /** Video Calls tabs (round 19). */
    public const UP_TABS = ['all' => 'All', 'today' => 'Today', 'week' => 'This week', 'live' => 'Live'];

    public const PAST_TABS = ['all' => 'All', VskCall::COMPLETED => 'Completed', VskCall::CANCELLED => 'Cancelled', VskCall::MISSED => 'Missed'];

    /**
     * 11-12-2026 (round 19): the Video Calls filters from the query string. Never trusted: the CRCC must be one the user may
     * call (pairAllowed), dates are read leniently (a bad date is dropped, From after To are swapped), tabs fall back to All.
     *
     * @return array{q: string, crcc: ?int, crcc_key: string, from: ?string, to: ?string, up: string, st: string, on: bool}
     */
    private function callFilters(Request $request, User $user): array
    {
        $date = function ($v) {
            try {
                return is_string($v) && $v !== '' ? Carbon::parse($v)->toDateString() : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $f = ['q' => mb_substr(trim((string) $request->query('q', '')), 0, 100), 'crcc' => null, 'crcc_key' => '',
            'from' => $date($request->query('from')), 'to' => $date($request->query('to')),
            'up' => array_key_exists((string) $request->query('up'), self::UP_TABS) ? (string) $request->query('up') : 'all',
            'st' => array_key_exists((string) $request->query('st'), self::PAST_TABS) ? (string) $request->query('st') : 'all'];
        if ($f['from'] && $f['to'] && $f['from'] > $f['to']) {
            [$f['from'], $f['to']] = [$f['to'], $f['from']];
        }
        if ($user->level === UserLevel::Vsk && is_string($key = $request->query('crcc')) && $key !== ''
            && ($id = UrlId::decode(User::class, $key)) && ($crcc = User::with('currentJurisdiction')->find($id)) && $this->pairAllowed($user, $crcc)) {
            $f['crcc'] = $crcc->id;
            $f['crcc_key'] = $key;
        }
        $f['on'] = $f['q'] !== '' || $f['crcc'] || $f['from'] || $f['to'];

        return $f;
    }

    private function applyCallFilters($q, array $f, User $user): void
    {
        if ($f['crcc']) {
            $q->where('crcc_user_id', $f['crcc']);
        }
        if ($f['q'] !== '') {
            $term = $f['q'];
            $like = '%'.\App\Support\SchoolSearch::escape($term).'%';
            $q->where(fn ($w) => $w->whereHas('school', fn ($s) => \App\Support\SchoolSearch::apply($s, $term))
                ->orWhereHas('inspection.school', fn ($s) => \App\Support\SchoolSearch::apply($s, $term))
                ->orWhereHas($user->level === UserLevel::Vsk ? 'crcc' : 'vsk', fn ($u) => $u->whereRaw("users.name LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("users.mobile LIKE ? ESCAPE '!'", [$like])));
        }
    }

    /**
     * 09-12-2026: the signed-in user's call state for vsk-calls.js (polled every 10–30 s): today's open calls, the call open
     * now (with "incoming" when the other person booked it, so the pop-up shows) and a stamp that changes whenever
     * today's calls change (the lists then refresh themselves).
     */
    public function live(Request $request)
    {
        $user = $request->user();
        $due = \App\Support\VskCallsDue::for($user);
        $live = $due['incoming'] ?? $due['live']; // 09-12-2026: an incoming call wins, even when one of mine is open too
        $other = $live?->otherParty($user);

        return response()->json([
            'today' => $due['today'],
            // 10-12-2026: a VSK user's Desk also reloads when their CRCCs come online / move / start or submit an inspection
            'stamp' => \App\Support\VskCallsDue::stamp($due).($user->level === UserLevel::Vsk ? '-'.\App\Support\VskMonitor::stamp($user) : ''),
            'live' => $live ? [
                'key' => $live->getRouteKey(),
                'with' => (string) $other?->name,
                'role' => VskCall::roleOf($other), // 09-12-2026: "VSK" / "CRCC", in the user-type colour
                'tone' => $other?->level?->tone() ?? 'cluster',
                'icon' => $other?->level?->icon() ?? 'bi-person',
                'platform' => $live->platformLabel(),
                'time' => $live->scheduled_at->format('H:i'),
                'agenda' => (string) ($live->customAgenda() ?? ''),
                // 16-12-2026 (round 56): the pop-up names the school the call is about
                'school' => ($s = $live->school ?? $live->inspection?->school) ? $s->name.' ('.$s->udise_code.')' : '',
                'incoming' => $live->created_by !== $user->id,
                'join' => route('vsk-calls.join', $live),
                'meet' => $live->platform === 'meet',
                // 09-12-2026: ring (sound + system notification) for the other person's call: just booked, or its time has come
                'ring' => $live->created_by !== $user->id && ($live->created_at?->gt(now()->subMinutes(self::RING_MINUTES))
                    || now()->between($live->scheduled_at->copy()->subMinute(), $live->scheduled_at->copy()->addMinutes(self::RING_MINUTES))),
            ] : null,
            // 09-12-2026: vsk-calls.js checks every 10 s while the user has an open call today, else every 30 s
            'fast' => $due['today'] > 0,
            // 10-12-2026 (user request "CRCC: if the video call is scheduled or rescheduled, notify the user"): the newest
            // unread video call alert of the last 10 minutes, shown once as a pop-up on any page (vsk-calls.js)
            'alert' => $this->recentAlert($user),
        ])->header('Cache-Control', 'no-store');
    }

    private function recentAlert(User $user): ?array
    {
        // 16-12-2026 (round 56): cached per user (every poll ran this query); forgotten when a call alert is sent
        $a = \Illuminate\Support\Facades\Cache::remember(\App\Support\VskCallsDue::ALERT_KEY.$user->id, \App\Support\VskCallsDue::ALERT_SECONDS, fn () => ['a' => $this->newestAlert($user)])['a'];

        return $a && ($a['at'] ?? 0) >= now()->subMinutes(10)->timestamp ? \Illuminate\Support\Arr::except($a, 'at') : null;
    }

    private function newestAlert(User $user): ?array
    {
        $n = $user->unreadNotifications()->whereIn('type', [\App\Notifications\VideoCallScheduled::class, VideoCallUpdated::class])
            ->where('created_at', '>=', now()->subMinutes(10))->latest()->first(['id', 'data', 'created_at']);
        // 16-12-2026 (round 56): "completed" too (the CRCC is told the call is over, with the outcome)
        if (! $n || ! in_array($n->data['kind'] ?? '', ['video_call_scheduled', 'video_call_now', 'video_call_rescheduled', 'video_call_cancelled', 'video_call_completed'], true)) {
            return null;
        }

        return ['id' => $n->id, 'kind' => $n->data['kind'], 'title' => (string) ($n->data['title'] ?? ''), 'body' => (string) ($n->data['body'] ?? ''),
            'url' => route('alerts.open', $n->id), 'at' => $n->created_at->timestamp]; // marks it read, then opens Video Calls
    }

    /**
     * 14-12-2026 (round 33): a "now" call asked with open=room (the near-school Instant call) opens in the Call room when the
     * call can be shown in the page (Jitsi, embeddable); otherwise the join page as before.
     */
    private function openInRoom(array $data, VskCall $call): bool
    {
        return ($data['open'] ?? null) === 'room' && $call->canEmbed();
    }

    public function store(Request $request, GoogleMeetService $google, OtpSender $sms)
    {
        $user = $request->user();
        // 09-12-2026 (user request "VSK user books a call, not the CRCC"): only a VSK user books; the CRCC joins / cancels
        abort_unless($user->level === UserLevel::Vsk, 403, 'Video calls are booked by the VSK.');
        if (is_string($link = $request->input('meet_url')) && trim($link) !== '') {
            // a pasted Meet link may carry ?authuser=0 / ?pli=1 or capitals
            $request->merge(['meet_url' => strtolower(rtrim(explode('?', trim($link))[0], '/'))]);
        }
        $data = $request->validate([
            'with' => ['required', 'string', 'max:200'],
            'when' => ['required', Rule::in(['now', 'later'])],
            'scheduled_at' => ['required_if:when,later', 'nullable', 'date', 'after_or_equal:'.now()->subMinutes(5)->format('Y-m-d H:i'), 'before:'.now()->addDays(60)->toDateString()],
            'agenda' => ['nullable', 'string', 'max:500'],
            'inspection' => ['nullable', 'string', 'max:200'],
            'school' => ['nullable', 'string', 'max:200'], // 10-12-2026: a school of the CRCC's Today's Schools (no inspection)
            'stage' => ['nullable', Rule::in(array_keys(VskCall::STAGES))], // 09-12-2026: during / after the inspection
            // 09-12-2026: Jitsi (a room made here) or Google Meet (made automatically when a Google account is connected on
            // Video Call Settings, else a link the booker pastes)
            'platform' => ['nullable', Rule::in(array_keys(VskCall::PLATFORMS))],
            'meet_url' => ['nullable', Rule::requiredIf(fn () => $request->input('platform') === 'meet' && ! $google->connected()), 'string', 'max:200', 'regex:'.VskCall::MEET_URL_PATTERN],
            // 14-12-2026 (round 33, user request "VSK user: if near the school, call the CRCC directly"): the near-school
            // Instant call opens the in-page Call room at once (same tab) instead of the join page in a new tab
            'open' => ['nullable', Rule::in(['room'])],
        ], ['scheduled_at.after_or_equal' => 'Choose a time from now on.', 'scheduled_at.before' => 'Book a call within the next 60 days.',
            'scheduled_at.required_if' => 'Choose the date and time of the call.',
            'meet_url.required' => 'Paste the Google Meet link (use "Create a Google Meet link" to make one).',
            'meet_url.regex' => 'This is not a Google Meet link. It looks like https://meet.google.com/abc-defg-hij.']);
        $platform = $data['platform'] ?? 'jitsi';
        $data['agenda'] = filled($data['agenda'] ?? null) ? trim($data['agenda']) : VskCall::DEFAULT_AGENDA; // 09-12-2026

        $other = ($id = UrlId::decode(User::class, $data['with'])) ? User::with('currentJurisdiction')->find($id) : null;
        [$vsk, $crcc] = [$user, $other];
        if (! $other || ! $this->pairAllowed($vsk, $crcc)) {
            throw ValidationException::withMessages(['with' => 'You can call only the CRCCs of your district.']);
        }

        $inspection = null;
        if (! empty($data['inspection'])) {
            $inspection = ($iid = UrlId::decode(Inspection::class, $data['inspection'])) ? Inspection::find($iid) : null;
            abort_unless($inspection && $inspection->officer_id === $crcc->id && $this->j->coversInspection($vsk, $inspection), 404);
        }
        // 09-12-2026 (user request "inspection-wise: during inspection or after inspection"): during = the CRCC's open draft,
        // after = the submitted inspection; not given = taken from the inspection
        $stage = null;
        if ($inspection) {
            $allowed = VskCall::stageFor($inspection);
            $stage = $data['stage'] ?? $allowed;
            if (! $allowed || $stage !== $allowed) {
                throw ValidationException::withMessages(['inspection' => match (true) {
                    ! $allowed => 'This inspection was cancelled. Choose another inspection.',
                    $stage === 'during' => 'This inspection is already submitted: choose "After inspection".',
                    default => 'This inspection is not submitted yet: choose "During inspection".',
                }]);
            }
        }

        // 10-12-2026 (user request "the school inspection not mandatory; display the CRCC's Today's Schools"): the call is
        // about the inspection's school, or a school of the CRCC's area (picked from their Today's Schools), or none. Both are
        // optional and shown side by side; when both are sent the inspection wins (the school is used only without one)
        $schoolId = $inspection?->school_id;
        if (! $inspection && ! empty($data['school'])) {
            $sid = UrlId::decode(\App\Models\School::class, $data['school']);
            $schoolId = $sid && $this->j->schools($crcc)->where('schools.id', $sid)->exists() ? $sid : null;
            if (! $schoolId) {
                throw ValidationException::withMessages(['school' => 'Choose a school of the CRCC\'s area.']);
            }
        }
        $when = $data['when'] === 'now' ? now() : Carbon::parse($data['scheduled_at']);
        // 10-12-2026 (user request "real-time video call during the time slot, like 10-1"): only in the office hours
        $this->officeHours($when, $data['when'] === 'now' ? 'with' : 'scheduled_at');
        // 10-12-2026 (user request "already scheduled: no schedule, only reschedule"): one open call of this VSK user with the
        // CRCC per inspection, and per school of their Today's Schools (general calls are not limited)
        $openQuery = fn () => VskCall::query()->where('vsk_user_id', $vsk->id)->where('crcc_user_id', $crcc->id)
            ->where('status', VskCall::SCHEDULED)->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))
            ->when($inspection, fn ($q) => $q->where('inspection_id', $inspection->id), fn ($q) => $q->whereNull('inspection_id')->where('school_id', $schoolId))
            ->orderBy('scheduled_at')->first();
        $open = $inspection || $schoolId ? $openQuery() : null;
        if ($inspection === null && $schoolId && in_array(trim((string) $request->input('agenda')), ['', VskCall::DEFAULT_AGENDA], true)) {
            // 16-12-2026 (round 56): a school call's default agenda names the school ("School visit: …")
            $data['agenda'] = VskCall::agendaForSchool((string) \App\Models\School::whereKey($schoolId)->value('name'));
        }
        // 16-12-2026 (round 56, test report: two quick taps made two calls for one school): the check for an open call and
        // the booking run while the CRCC's row is locked, so a second request waits and then sees the first call
        $lock = fn () => User::whereKey($crcc->id)->lockForUpdate()->value('id');
        if ($open && $data['when'] === 'now') {
            // "Video call now" about something already scheduled: that call is moved to now and opened (no second call)
            $from = $open->scheduled_at->copy();
            DB::transaction(function () use ($open, $from, $user, $crcc) {
                $open->update(['scheduled_at' => now(), 'reminded_at' => now()]);
                AuditLogger::log('vsk_call_rescheduled', $open, ['from' => $from->toDateTimeString(), 'to' => now()->toDateTimeString(), 'reason' => 'Video call now']);
                \App\Support\VskCallsDue::alertsChanged($crcc->id);
                $crcc->notify(new VideoCallUpdated('rescheduled', $from->format(self::WHEN), $user->name, null, now()->format(self::WHEN)));
            });
            // 10-12-2026 (user request "CRCC: notify on schedule / reschedule"): the SMS too, with the link
            $this->sms($sms, $crcc, 'Video call with '.$user->name.' moved to now (was '.$from->format(self::WHEN).'). Join: '.$open->shareLink().' '.config('app.short_name'));

            return redirect()->route($this->openInRoom($data, $open) ? 'vsk-calls.room' : 'vsk-calls.join', $open); // round 33
        }
        if ($open) {
            throw ValidationException::withMessages(['with' => 'A video call with '.$crcc->name.' is already scheduled for '
                .\App\Support\CallTime::label($open->scheduled_at).'. Use Reschedule to change it.']);
        }

        // 09-12-2026 (user request "Google Meet link created automatically"): no link pasted and a Google account connected:
        // Google makes the Meet now (before the transaction, so no database lock waits on Google)
        $meet = ['url' => $platform === 'meet' ? ($data['meet_url'] ?? null) : null, 'space' => null];
        if ($platform === 'meet' && ! $meet['url']) {
            try {
                $meet = $google->createSpace();
            } catch (\RuntimeException $e) {
                report($e);
                throw ValidationException::withMessages(['meet_url' => 'The Google Meet link could not be made automatically ('.$e->getMessage().'). Paste a Meet link, or choose Jitsi Meet.']);
            }
        }

        $now = $data['when'] === 'now';
        $target = $user->id === $vsk->id ? $crcc : $vsk;
        $call = DB::transaction(function () use ($user, $vsk, $crcc, $target, $inspection, $stage, $data, $now, $platform, $meet, $schoolId, $when, $lock, $openQuery) {
            // round 56: under the lock, the open call is looked up again (a request that came in meanwhile booked it)
            $lock();
            if (($inspection || $schoolId) && ($dup = $openQuery())) {
                throw ValidationException::withMessages(['with' => 'A video call with '.$crcc->name.' is already scheduled for '
                    .\App\Support\CallTime::label($dup->scheduled_at).'. Use Reschedule to change it.']);
            }
            $call = VskCall::create([
                'vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $inspection?->id, 'school_id' => $schoolId, 'stage' => $stage,
                'scheduled_at' => $when,
                'room' => VskCall::newRoom(), 'platform' => $platform, 'meet_url' => $meet['url'], 'google_space' => $meet['space'],
                'status' => VskCall::SCHEDULED, 'agenda' => $data['agenda'] ?? null, 'created_by' => $user->id,
                'reminded_at' => $now ? now() : null, // a call made now needs no reminder
            ]);
            AuditLogger::log('vsk_call_scheduled', $call, ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $inspection?->id, 'school_id' => $schoolId, 'stage' => $stage,
                'scheduled_at' => $call->scheduled_at->toDateTimeString(), 'now' => $now, 'platform' => $platform, 'meet_auto' => (bool) $meet['space']]);
            // the bell alert carries the link (09-12-2026)
            \App\Support\VskCallsDue::alertsChanged($target->id);
            $target->notify(new VideoCallScheduled($call->id, $call->scheduled_at->format(self::WHEN), $user->name, $now, $call->platformLabel(), $call->shareLink()));

            return $call;
        });

        // 09-12-2026 (user request "send the link"): SMS to the other person (App\Services\Otp\OtpSender: the log driver until
        // an SMS gateway is bound). A failed SMS never stops the call.
        try {
            $sms->send($target->mobile, $call->shareText($user));
        } catch (\Throwable $e) {
            report($e);
        }


        return $now ? redirect()->route($this->openInRoom($data, $call) ? 'vsk-calls.room' : 'vsk-calls.join', $call) // round 33
            : back()->with('success', 'Video call scheduled for '.\App\Support\CallTime::label($call->scheduled_at).'. '.($user->id === $vsk->id ? $crcc->name : $vsk->name).' has been alerted.');
    }

    /** Open the call (Jitsi room or Google Meet; the two people on the call only, from JOIN_EARLY_MINUTES before the time). */
    public function join(Request $request, VskCall $call)
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);
        if (! $call->canJoinNow()) {
            return redirect()->route('vsk-calls.index')->with('error', match (true) {
                $call->isPastWindow() || $call->status === VskCall::MISSED => self::MISSED_MSG, // round 56
                $call->isOpen() => 'The call opens '.VskCall::JOIN_EARLY_MINUTES.' minutes before '.$call->scheduled_at->format('d-m-Y h:i A').'.',
                default => 'This call is '.strtolower(VskCall::STATUSES[$call->status] ?? $call->status).'.',
            });
        }
        AuditLogger::log('vsk_call_joined', $call);
        $call->markJoined($user); // 10-12-2026: time on the call

        return redirect()->away($call->joinUrl($user)); // Jitsi: the name and type filled in, no name screen
    }

    /**
     * 10-12-2026 (user request "VSK: video frame on one side, the inspection / verification form on the other"): the Call
     * room of the VSK user who owns an open call. A submitted inspection: the verify form with the call beside it
     * (verifications.edit ?call=). Otherwise one page with the call on one side and, on the other, the CRCC's inspection
     * being filled now (read only, refreshed every 30 s; it switches to the verify form once submitted) or, without an
     * inspection, the school and the CRCC's Today's Schools.
     */
    public function room(Request $request, VskCall $call)
    {
        $user = $request->user();
        abort_unless($user->id === $call->vsk_user_id, 403);
        if (! $call->isOpen() || $call->isPastWindow()) {
            return redirect()->route('vsk-calls.index')->with('info', $call->isPastWindow() || $call->status === VskCall::MISSED ? self::MISSED_MSG
                : 'This call is '.strtolower(VskCall::STATUSES[$call->status] ?? $call->status).'.');
        }
        $call->load(['crcc:id,name,level,mobile,gender,photo_path', 'crcc.currentJurisdiction.cluster:id,name,code', 'school:id,name,udise_code', 'inspection']);
        $inspection = $call->inspection;
        if ($inspection && ! $this->j->coversInspection($user, $inspection)) {
            abort(404);
        }
        if ($inspection && in_array($inspection->status, [\App\Enums\InspectionStatus::Submitted, \App\Enums\InspectionStatus::Unlocked], true)) {
            return redirect()->route('verifications.edit', ['inspection' => $inspection, 'call' => $call->getRouteKey()]);
        }
        $report = $inspection && $inspection->status === \App\Enums\InspectionStatus::Draft
            ? app(ReportController::class)->reportData($inspection) : null;
        $today = \App\Support\CrccTodaySchools::for([$call->crcc_user_id])->get($call->crcc_user_id, collect());
        // 16-12-2026 (round 56): opening the room no longer counts as joined (the call may never load); the frame's
        // "joined" event (call-frame.js) or vsk-calls.join (plain frame, side window) marks it

        return response()->view('vsk.room', [
            'call' => $call,
            'report' => $report,
            'today' => $today,
            'online' => UserPresence::isOnline($call->crcc_user_id),
            'near' => \App\Support\CallNearness::for([$call->crcc_user_id], $call->school_id ? [$call->crcc_user_id => $call->school_id] : [], collect([$call->crcc_user_id => $today]))[$call->crcc_user_id] ?? null,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * 11-12-2026 (round 15, user request "Jitsi end and web end call cancel call"): the call frame inside the page (Jitsi
     * IFrame API, resources/js/call-frame.js) reports joined (the time on the call starts) and left (hung up in Jitsi: the
     * clock stops; the page then opens Finish). The two people on the call only; not on a closed call. JSON.
     */
    public function frame(Request $request, VskCall $call)
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);
        // 16-12-2026 (round 56): "beat" every 60 s while the call is on (a vanished browser is counted only up to its last
        // heartbeat); "left" also comes from pagehide (sendBeacon) when the tab is closed or reloaded; "joined" again
        // resumes a stopped clock (VskCall::markJoined() / resume())
        $event = $request->validate(['event' => ['required', Rule::in(['joined', 'beat', 'left'])]])['event'];
        abort_unless($call->isOpen(), 422, 'This call is already closed.');

        if ($event === 'beat') {
            if (! $call->ended_at) {
                $call->beat();
            }
        } elseif ($event === 'joined') {
            $was = $call->{$user->id === $call->vsk_user_id ? 'vsk_joined_at' : 'crcc_joined_at'};
            $call->markJoined($user);
            if (! $was) {
                AuditLogger::log('vsk_call_joined', $call, ['via' => 'frame']);
            }
        } else {
            $call->stopClock();
            if ($call->isDirty()) {
                DB::transaction(function () use ($call) {
                    $call->save();
                    AuditLogger::log('vsk_call_ended', $call, ['duration_seconds' => $call->duration_seconds, 'via' => 'jitsi']);
                });
            }
        }

        return response()->json([
            'event' => $event,
            'ended' => (bool) $call->ended_at,
            'duration' => $call->duration_seconds !== null ? \App\Support\CallTime::duration($call->duration_seconds) : null,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * 10-12-2026 (user request "video call on one side, a query form on the other during the inspection"): save the call
     * checklist (App\Verification\CallChecklist). The VSK user of the call only, not on a cancelled call. The whole
     * checklist is sent each time, so a repeated save is harmless; only the first save is audited (autosave).
     */
    public function checklist(Request $request, VskCall $call)
    {
        $user = $request->user();
        abort_unless($user->id === $call->vsk_user_id, 403);
        abort_if($call->status === VskCall::CANCELLED, 422, 'This call is cancelled.');
        $first = $call->checklist_at === null;
        $call->forceFill(['checklist' => \App\Verification\CallChecklist::clean($request->input('cl')), 'checklist_at' => now()]);
        DB::transaction(function () use ($call, $first) {
            $call->save();
            if ($first) {
                AuditLogger::log('vsk_call_checklist_saved', $call, ['answered' => \App\Verification\CallChecklist::summary($call->checklist)]);
            }
        });

        return $request->expectsJson()
            ? response()->json(['saved_at' => $call->checklist_at->format('h:i A'), 'summary' => \App\Verification\CallChecklist::summary($call->checklist)])
            : back()->with('success', 'Checklist saved.');
    }

    /** Complete (VSK user, with the outcome), cancel or reschedule (either side) a booked call. */
    public function update(Request $request, VskCall $call, OtpSender $sms)
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);
        if ($request->input('action') === 'reschedule') {
            return $this->reschedule($request, $call, $sms);
        }
        // 10-12-2026 (user request "how much time spent on the call"): End call stops the clock; the call stays open for the
        // outcome / verification
        if (! $call->isOpen() && in_array($request->input('action'), ['end', 'complete', 'cancel'], true)) {
            // 14-12-2026 (round 22): ended / finished twice (two tabs, a slow click): the list, not an error page
            abort_if($request->expectsJson(), 422, self::CLOSED);

            return redirect()->route('vsk-calls.index')->with('info', self::CLOSED);
        }
        if ($request->input('action') === 'end') {
            $call->stopClock();
            if ($call->isDirty()) {
                DB::transaction(function () use ($call) {
                    $call->save();
                    AuditLogger::log('vsk_call_ended', $call, ['duration_seconds' => $call->duration_seconds]);
                });
            }

            return $this->afterFinish($request, $call, 'end')->with('success', $call->duration_seconds !== null ? 'Call ended · '.\App\Support\CallTime::duration($call->duration_seconds).' on the call.' : 'Call ended.');
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['complete', 'cancel'])],
            'outcome' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => $request->input('action') === 'complete')],
        ], ['outcome.required' => 'Write what was discussed and agreed.']);
        abort_if($data['action'] === 'complete' && $user->id !== $call->vsk_user_id, 403);

        DB::transaction(function () use ($call, $data, $user) {
            $done = $data['action'] === 'complete';
            $call->stopClock(); // 10-12-2026: time on the call (if someone joined)
            $done
                ? $call->update(['status' => VskCall::COMPLETED, 'completed_at' => now(), 'outcome' => $data['outcome']])
                : $call->update(['status' => VskCall::CANCELLED, 'cancelled_at' => now(), 'outcome' => $data['outcome'] ?? $call->outcome]);
            AuditLogger::log($done ? 'vsk_call_completed' : 'vsk_call_cancelled', $call, ['duration_seconds' => $call->duration_seconds]);
            // 09-12-2026: the other person is told (completed: the CRCC, with the outcome)
            \App\Support\VskCallsDue::alertsChanged($call->otherParty($user)?->id);
            $call->otherParty($user)?->notify(new \App\Notifications\VideoCallUpdated($done ? 'completed' : 'cancelled',
                $call->scheduled_at->format(self::WHEN), $user->name, filled($data['outcome'] ?? null) ? mb_substr($data['outcome'], 0, 300) : null));
        });

        if ($data['action'] === 'cancel') { // 10-12-2026: the other person gets an SMS too
            $this->sms($sms, $call->otherParty($user), 'Video call with '.$user->name.' on '.$call->scheduled_at->format(self::WHEN).' is cancelled. '.config('app.short_name'));
        }

        return $this->afterFinish($request, $call, $data['action'])->with('success', $data['action'] === 'complete' ? 'Call marked as completed.' : 'Call cancelled.');
    }

    /**
     * 14-12-2026 (round 22, user request "video call End then Not Found"): where End / Completed / Cancel lead, named by
     * the form (return = room | verify | calls) instead of back() (the previous URL could be a background request or a
     * page of a call that is gone). room: End stays in the Call room, a finished call goes to Video Calls. verify: the
     * verify form of the call's inspection. calls / none: the Video Calls page the form was on (its filters), else the list.
     */
    private function afterFinish(Request $request, VskCall $call, string $action): \Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        $to = (string) $request->input('return', '');
        if ($to === 'room' && $action === 'end' && $user->id === $call->vsk_user_id && $call->isOpen()) {
            return redirect()->route('vsk-calls.room', $call);
        }
        if ($to === 'verify' && $call->inspection_id && $user->id === $call->vsk_user_id && ($insp = Inspection::find($call->inspection_id))) {
            return redirect()->route('verifications.edit', array_filter(['inspection' => $insp, 'call' => $call->isOpen() ? $call->getRouteKey() : null]));
        }
        $list = route('vsk-calls.index');
        $prev = url()->previous();

        return redirect()->to($to !== 'room' && $to !== 'verify' && str_starts_with($prev, $list) ? $prev : $list);
    }

    /**
     * 09-12-2026 (user request "schedule should reschedule also, by the CRCC and the VSK"): either person on an open call
     * moves it to another date and time (from now, within 60 days). A call held during the inspection stays on the
     * inspection day (the draft is that day's). The reminder is sent again; the other person is alerted (bell, SMS).
     */
    private function reschedule(Request $request, VskCall $call, OtpSender $sms)
    {
        $user = $request->user();
        abort_unless($call->isOpen(), 422, 'This call is already closed.');
        $data = $request->validate([
            'scheduled_at' => ['required', 'date', 'after_or_equal:'.now()->subMinutes(5)->format('Y-m-d H:i'), 'before:'.now()->addDays(60)->toDateString()],
            'reason' => ['nullable', 'string', 'max:300'],
        ], ['scheduled_at.required' => 'Choose the new date and time.', 'scheduled_at.after_or_equal' => 'Choose a time from now on.',
            'scheduled_at.before' => 'Book a call within the next 60 days.']);
        $to = Carbon::parse($data['scheduled_at']);
        $this->officeHours($to, 'scheduled_at'); // 10-12-2026
        $from = $call->scheduled_at->copy();
        if ($to->equalTo($from)) {
            throw ValidationException::withMessages(['scheduled_at' => 'Choose a different time.']);
        }
        if ($call->stage === 'during' && $call->inspection_id) {
            $day = Inspection::whereKey($call->inspection_id)->value('inspection_date');
            if ($day && ! $to->isSameDay(Carbon::parse($day))) {
                throw ValidationException::withMessages(['scheduled_at' => 'A call during the inspection stays on the inspection day ('.Carbon::parse($day)->format('d-m-Y').'). Book a new call "After inspection" for another day.']);
            }
        }
        $reason = filled($data['reason'] ?? null) ? trim($data['reason']) : null;
        $other = $call->otherParty($user);

        DB::transaction(function () use ($call, $to, $from, $reason, $user, $other) {
            $call->update(['scheduled_at' => $to, 'reminded_at' => null]);
            AuditLogger::log('vsk_call_rescheduled', $call, ['from' => $from->toDateTimeString(), 'to' => $to->toDateTimeString(), 'reason' => $reason]);
            \App\Support\VskCallsDue::alertsChanged($other?->id);
            $other?->notify(new VideoCallUpdated('rescheduled', $from->format(self::WHEN), $user->name, $reason, $to->format(self::WHEN)));
        });
        // 10-12-2026: with the join link
        $this->sms($sms, $other, 'Video call with '.$user->name.' moved from '.$from->format(self::WHEN).' to '.$to->format(self::WHEN).'. Join: '.$call->shareLink().' '.config('app.short_name'));

        return back()->with('success', 'Call moved to '.$to->format('d-m-Y H:i').'. '.($other?->name ?? 'The other person').' has been alerted.');
    }

    /**
     * 10-12-2026 (user request "video calls during the time slot, like 10-1"): with the office hours on (Session & Office
     * Hours), a call is scheduled / moved / made now only inside them.
     */
    private function officeHours(Carbon $at, string $field): void
    {
        if (! \App\Models\SessionSetting::inOfficeHours($at)) {
            throw ValidationException::withMessages([$field => 'Video calls are made in office hours, '.\App\Models\SessionSetting::officeLabel().'. Choose a time in them.']);
        }
    }

    /** An SMS to the other person; a failed SMS never stops anything. */
    private function sms(OtpSender $sms, ?User $to, string $text): void
    {
        try {
            if ($to?->mobile) {
                $sms->send($to->mobile, $text);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** A VSK user (active, VSK level) and a CRCC (active Cluster officer) posted inside the VSK user's district. */
    private function pairAllowed(?User $vsk, ?User $crcc): bool
    {
        return $vsk && $crcc && $vsk->id !== $crcc->id
            && $vsk->level === UserLevel::Vsk && $vsk->isActive()
            && $crcc->level === UserLevel::Cluster && $crcc->isActive()
            && $this->j->contains($vsk, $this->j->current($crcc));
    }
}
