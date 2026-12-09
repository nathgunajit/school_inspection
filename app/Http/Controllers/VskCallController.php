<?php

namespace App\Http\Controllers;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\User;
use App\Models\VskCall;
use App\Notifications\VideoCallScheduled;
use App\Services\AuditLogger;
use App\Services\JurisdictionService;
use App\Support\UrlId;
use Illuminate\Http\Request;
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

    public function __construct(private JurisdictionService $j) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $mine = VskCall::query()->where(fn ($q) => $q->where('vsk_user_id', $user->id)->orWhere('crcc_user_id', $user->id));
        $with = ['vsk:id,name,level,gender,photo_path', 'crcc:id,name,level,mobile,gender,photo_path', 'crcc.currentJurisdiction.cluster:id,name,code',
            'inspection:id,school_id,inspection_date', 'inspection.school:id,name,udise_code'];

        return view('vsk.calls', [
            // 09-12-2026: calls open now at the top, then by time
            'upcoming' => $mine->clone()->where('status', VskCall::SCHEDULED)->with($with)->orderBy('scheduled_at')->get()
                ->sortBy(fn (VskCall $c) => [$c->isLive() ? 0 : 1, $c->scheduled_at->timestamp])->values(),
            'past' => $mine->clone()->where('status', '!=', VskCall::SCHEDULED)->with($with)->latest('scheduled_at')
                ->paginate(config('inspection.per_page'))->withQueryString(),
            // a CRCC books with a VSK user of their district
            'vskUsers' => $user->level === UserLevel::Cluster ? $this->vskFor($user) : collect(),
        ]);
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
            'stamp' => \App\Support\VskCallsDue::stamp($due),
            'live' => $live ? [
                'key' => $live->getRouteKey(),
                'with' => (string) $other?->name,
                'role' => VskCall::roleOf($other), // 09-12-2026: "VSK" / "CRCC", in the user-type colour
                'tone' => $other?->level?->tone() ?? 'cluster',
                'icon' => $other?->level?->icon() ?? 'bi-person',
                'platform' => $live->platformLabel(),
                'time' => $live->scheduled_at->format('H:i'),
                'agenda' => (string) $live->agenda,
                'incoming' => $live->created_by !== $user->id,
                'join' => route('vsk-calls.join', $live),
                'meet' => $live->platform === 'meet',
                // 09-12-2026: ring (sound + system notification) for the other person's call: just booked, or its time has come
                'ring' => $live->created_by !== $user->id && ($live->created_at?->gt(now()->subMinutes(self::RING_MINUTES))
                    || now()->between($live->scheduled_at->copy()->subMinute(), $live->scheduled_at->copy()->addMinutes(self::RING_MINUTES))),
            ] : null,
            // 09-12-2026: vsk-calls.js checks every 10 s while the user has an open call today, else every 30 s
            'fast' => $due['today'] > 0,
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        $user = $request->user();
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
            // 09-12-2026: Jitsi (a room made here) or Google Meet (a link the booker pastes)
            'platform' => ['nullable', Rule::in(array_keys(VskCall::PLATFORMS))],
            'meet_url' => ['nullable', 'required_if:platform,meet', 'string', 'max:200', 'regex:'.VskCall::MEET_URL_PATTERN],
        ], ['scheduled_at.after_or_equal' => 'Choose a time from now on.', 'scheduled_at.before' => 'Book a call within the next 60 days.',
            'scheduled_at.required_if' => 'Choose the date and time of the call.',
            'meet_url.required_if' => 'Paste the Google Meet link (use "Create a Google Meet link" to make one).',
            'meet_url.regex' => 'This is not a Google Meet link. It looks like https://meet.google.com/abc-defg-hij.']);
        $platform = $data['platform'] ?? 'jitsi';
        $data['agenda'] = filled($data['agenda'] ?? null) ? trim($data['agenda']) : VskCall::DEFAULT_AGENDA; // 09-12-2026

        $other = ($id = UrlId::decode(User::class, $data['with'])) ? User::with('currentJurisdiction')->find($id) : null;
        [$vsk, $crcc] = $user->level === UserLevel::Vsk ? [$user, $other] : [$other, $user];
        if (! $other || ! $this->pairAllowed($vsk, $crcc)) {
            throw ValidationException::withMessages(['with' => 'You can call only the CRCCs of your district (or, as a CRCC, the VSK of your district).']);
        }

        $inspection = null;
        if (! empty($data['inspection'])) {
            $inspection = ($iid = UrlId::decode(Inspection::class, $data['inspection'])) ? Inspection::find($iid) : null;
            abort_unless($inspection && $inspection->officer_id === $crcc->id && $this->j->coversInspection($vsk, $inspection), 404);
        }

        $now = $data['when'] === 'now';
        $call = DB::transaction(function () use ($user, $vsk, $crcc, $inspection, $data, $now, $platform) {
            $call = VskCall::create([
                'vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $inspection?->id,
                'scheduled_at' => $now ? now() : \Illuminate\Support\Carbon::parse($data['scheduled_at']),
                'room' => VskCall::newRoom(), 'platform' => $platform, 'meet_url' => $platform === 'meet' ? $data['meet_url'] : null,
                'status' => VskCall::SCHEDULED, 'agenda' => $data['agenda'] ?? null, 'created_by' => $user->id,
                'reminded_at' => $now ? now() : null, // a call made now needs no reminder
            ]);
            AuditLogger::log('vsk_call_scheduled', $call, ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $inspection?->id,
                'scheduled_at' => $call->scheduled_at->toDateTimeString(), 'now' => $now, 'platform' => $platform]);
            $target = $user->id === $vsk->id ? $crcc : $vsk;
            $target->notify(new VideoCallScheduled($call->id, $call->scheduled_at->format('d M, H:i'), $user->name, $now, $call->platformLabel()));

            return $call;
        });

        return $now ? redirect()->route('vsk-calls.join', $call)
            : back()->with('success', 'Video call booked for '.$call->scheduled_at->format('d-m-Y H:i').'. '.($user->id === $vsk->id ? $crcc->name : $vsk->name).' has been alerted.');
    }

    /** Open the call (Jitsi room or Google Meet; the two people on the call only, from JOIN_EARLY_MINUTES before the time). */
    public function join(Request $request, VskCall $call)
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);
        if (! $call->canJoinNow()) {
            return redirect()->route('vsk-calls.index')->with('error', $call->isOpen()
                ? 'The call opens '.VskCall::JOIN_EARLY_MINUTES.' minutes before '.$call->scheduled_at->format('d-m-Y H:i').'.'
                : 'This call is '.strtolower(VskCall::STATUSES[$call->status] ?? $call->status).'.');
        }
        AuditLogger::log('vsk_call_joined', $call);

        return redirect()->away($call->joinUrl($user)); // Jitsi: the name and type filled in, no name screen
    }

    /** Complete (VSK user, with the outcome) or cancel (either side) a booked call. */
    public function update(Request $request, VskCall $call)
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['complete', 'cancel'])],
            'outcome' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => $request->input('action') === 'complete')],
        ], ['outcome.required' => 'Write what was discussed and agreed.']);
        abort_unless($call->isOpen(), 422, 'This call is already closed.');
        abort_if($data['action'] === 'complete' && $user->id !== $call->vsk_user_id, 403);

        DB::transaction(function () use ($call, $data, $user) {
            $done = $data['action'] === 'complete';
            $done
                ? $call->update(['status' => VskCall::COMPLETED, 'completed_at' => now(), 'outcome' => $data['outcome']])
                : $call->update(['status' => VskCall::CANCELLED, 'cancelled_at' => now(), 'outcome' => $data['outcome'] ?? $call->outcome]);
            AuditLogger::log($done ? 'vsk_call_completed' : 'vsk_call_cancelled', $call);
            // 09-12-2026: the other person is told (completed: the CRCC, with the outcome)
            $call->otherParty($user)?->notify(new \App\Notifications\VideoCallUpdated($done ? 'completed' : 'cancelled',
                $call->scheduled_at->format('d M, H:i'), $user->name, filled($data['outcome'] ?? null) ? mb_substr($data['outcome'], 0, 300) : null));
        });

        return back()->with('success', $data['action'] === 'complete' ? 'Call marked as completed.' : 'Call cancelled.');
    }

    /** A VSK user (active, VSK level) and a CRCC (active Cluster officer) posted inside the VSK user's district. */
    private function pairAllowed(?User $vsk, ?User $crcc): bool
    {
        return $vsk && $crcc && $vsk->id !== $crcc->id
            && $vsk->level === UserLevel::Vsk && $vsk->isActive()
            && $crcc->level === UserLevel::Cluster && $crcc->isActive()
            && $this->j->contains($vsk, $this->j->current($crcc));
    }

    /** The active VSK users whose districts hold the CRCC's cluster. */
    private function vskFor(User $crcc)
    {
        $districtId = $this->j->current($crcc)?->district_id;

        return $districtId ? User::query()->where('level', UserLevel::Vsk->value)->where('status', 'active')
            ->where(fn ($w) => $w->whereHas('currentJurisdiction', fn ($q) => $q->where('district_id', $districtId))
                ->orWhereHas('vskDistricts', fn ($q) => $q->where('districts.id', $districtId))) // 09-12-2026: several districts
            ->orderBy('name')->get(['id', 'name', 'level', 'mobile', 'gender', 'photo_path']) : collect();
    }
}
