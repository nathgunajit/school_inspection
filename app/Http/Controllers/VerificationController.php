<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\VskCall;
use App\Services\AuditLogger;
use App\Support\UrlId;
use App\Verification\VerificationDefinition as VD;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 09-12-2026 (user request "inspection verification form against the inspection filled, remarks, extra questions like
 * which TLM"): a VSK user verifies a CRCC's submitted inspection item by item, answers the extra questions and gives a
 * result. Saved as a draft at any time; Submit checks everything (VerificationDefinition::submitErrors()). The author may
 * reopen a submitted verification. The inspection itself is never changed (domain rule 4). Every step is audited.
 */
class VerificationController extends Controller
{
    /** The form (the VSK user's own verification of this inspection, new or saved). */
    public function edit(Request $request, Inspection $inspection)
    {
        $this->authorize('verify', $inspection);
        $user = $request->user();
        $v = InspectionVerification::with('items')->firstOrNew(['inspection_id' => $inspection->id, 'user_id' => $user->id]);
        if ($v->exists && $v->isSubmitted()) {
            return redirect()->route('verifications.show', $v);
        }
        $this->loadFiled($inspection);
        $calls = $this->calls($user->id, $inspection);
        $callKey = is_string($request->query('call')) ? $request->query('call') : null;
        // 09-12-2026 (user request "verify during the call, the form on one side"): opened from "Join & verify", the call
        // still open: the call bar (Rejoin, Phone, WhatsApp, Finish call) and autosave
        $active = $callKey ? $calls->first(fn (VskCall $c) => $c->getRouteKey() === $callKey && $c->isOpen()) : null;
        $auto = $this->autoCall($calls, $inspection, $v, $callKey);
        // 11-12-2026 (round 13, user request "Verify: the previous questions also"): the Call room checklist (CQ_xx) given
        // on the linked call (else this school's latest call with a checklist) starts the unanswered CQ questions
        $cqCall = $auto?->checklist ? $auto : $calls->first(fn (VskCall $c) => $c->checklist && ($c->inspection_id === $inspection->id || (int) $c->school_id === (int) $inspection->school_id));
        $cqPrefill = collect(\App\Verification\CallChecklist::clean($cqCall?->checklist))->map(fn ($r) => $r['a'])->filter()->all();
        // 11-12-2026 (round 14, user request "follow up after the inspection and other school visits, same design"): the
        // answers given in the Call room (vsk_calls.answers) start the unanswered questions and, with none saved, the classes
        $ansCall = $auto?->answers ? $auto : $calls->first(fn (VskCall $c) => $c->answers && ($c->inspection_id === $inspection->id || (int) $c->school_id === (int) $inspection->school_id));
        $asked = VD::asked();
        $cqPrefill += array_filter(array_intersect_key((array) ($ansCall?->answers['extra'] ?? []), $asked), fn ($x) => $x !== null && $x !== [] && $x !== '');
        $obs = $v->exists ? $v->obsRows() : [];
        if (! $obs && ! ($v->exists && $v->extraAnswers())) {
            $obs = VD::cleanObs($ansCall?->answers['obs'] ?? []);
        }

        return view('verifications.form', [
            'cqPrefill' => $cqPrefill,
            'obs' => $obs,
            'groups' => VD::groupedExtra($asked),
            'lastAgreed' => VD::lastAgreed($inspection->school_id, (int) $inspection->officer_id, null, $v->id),
            'inspection' => $inspection,
            'v' => $v,
            // 10-12-2026 (round 6): questions + result only (VD::questionsOnly())
            'sections' => VD::questionsOnly() ? [] : VD::sections($inspection),
            'classes' => VD::questionsOnly() ? [] : VD::classrooms($inspection),
            'tlm' => VD::tlmOptions($inspection),
            // 09-12-2026 (user request "verified on the video call selected automatically, not manually")
            'autoCall' => $auto,
            'activeCall' => $active?->setRelation('crcc', $inspection->officer)->setRelation('vsk', $user),
            'online' => \App\Support\UserPresence::isOnline((int) $inspection->officer_id),
            // 10-12-2026 (round 10, user request "Verify: Schedule a call if not scheduled, else Reschedule; Call / Video call"):
            // this VSK user's next open call with the CRCC about this inspection or its school (any day)
            'openCall' => VskCall::query()->where('vsk_user_id', $user->id)->where('crcc_user_id', $inspection->officer_id)
                ->where('status', VskCall::SCHEDULED)->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))
                ->where(fn ($q) => $q->where('inspection_id', $inspection->id)->orWhere('school_id', $inspection->school_id))
                ->orderBy('scheduled_at')->first(),
        ]);
    }

    /** Save the draft, submit, or reopen (action = save | submit | reopen). */
    public function save(Request $request, Inspection $inspection)
    {
        $this->authorize('verify', $inspection);
        $user = $request->user();
        $action = $request->input('action', 'save');
        abort_unless(in_array($action, ['save', 'submit', 'reopen'], true), 422);
        $v = InspectionVerification::firstOrNew(['inspection_id' => $inspection->id, 'user_id' => $user->id]);

        if ($action === 'reopen') {
            abort_unless($v->exists && $v->isSubmitted(), 404);
            DB::transaction(function () use ($v, $inspection) {
                $v->update(['status' => InspectionVerification::DRAFT, 'submitted_at' => null]);
                AuditLogger::log('inspection_verification_reopened', $v, ['inspection_id' => $inspection->id]);
            });

            return redirect()->route('verifications.edit', $inspection)->with('success', 'Verification reopened. Change it and submit again.');
        }
        abort_if($v->exists && $v->isSubmitted(), 422, 'This verification is submitted. Reopen it first.');

        $this->loadFiled($inspection);
        $sections = VD::questionsOnly() ? [] : VD::sections($inspection);
        $classes = VD::questionsOnly() ? [] : VD::classrooms($inspection);
        [$items, $extra] = $this->readInput($request, $inspection, $sections);
        // 11-12-2026 (round 14): the classes observed (obs:{uid}), asked when a class was shown (VER_15 = yes)
        $obs = ($extra['VER_15'] ?? null) === 'yes' ? VD::cleanObs($request->input('obs')) : [];
        $classAnswers = $this->readClasses($request, $classes);
        if (VD::questionsOnly()) { // 10-12-2026: no item checks or class ratings are read any more
            $items = [];
            $classAnswers = [];
        }
        $result = $request->input('result');
        $result = isset(VD::RESULTS[$result]) ? $result : null;
        $overall = mb_substr(trim((string) $request->input('overall_remark', '')), 0, 2000) ?: null;
        $callKey = $request->input('call');
        $callId = $this->autoCall($this->calls($user->id, $inspection), $inspection, $v, is_string($callKey) ? $callKey : null)?->id;

        $statuses = collect($items)->pluck('status');
        $counts = ['correct_count' => $statuses->filter(fn ($s) => $s === 'correct')->count(),
            'incorrect_count' => $statuses->filter(fn ($s) => $s === 'incorrect')->count()];
        $counts['unchecked_count'] = count(VD::itemKeys($sections)) - $counts['correct_count'] - $counts['incorrect_count'];

        // the draft is always saved first, so nothing typed is lost when Submit finds something missing
        DB::transaction(function () use ($v, $inspection, $user, $items, $extra, $obs, $classAnswers, $result, $overall, $callId, $counts) {
            $new = ! $v->exists;
            $v->fill(['vsk_call_id' => $callId, 'status' => InspectionVerification::DRAFT, 'result' => $result, 'overall_remark' => $overall]
                + (VD::questionsOnly() && ! $new ? [] : $counts))->save();
            // 10-12-2026: questions only: the VER_xx rows are replaced, older item / class rows of a draft are kept
            // 11-12-2026 (round 14): retired questions answered before are kept; the class rows are replaced
            $v->items()->when(VD::questionsOnly(), fn ($q) => $q->where(fn ($w) => $w->whereIn('item_key', array_keys(VD::asked()))
                ->orWhere('item_key', 'like', VD::OBS_PREFIX.'%')))->delete();
            $rows = [];
            foreach ($items as $k => $it) {
                if ($it['status'] || $it['value'] !== null || $it['remark'] !== null) {
                    $rows[] = ['verification_id' => $v->id, 'item_key' => $k] + $it;
                }
            }
            foreach ($extra as $code => $val) {
                if ($val !== null && $val !== []) {
                    $rows[] = ['verification_id' => $v->id, 'item_key' => $code, 'status' => null,
                        'value' => is_array($val) ? json_encode(array_values($val)) : $val, 'remark' => null];
                }
            }
            foreach ($obs as $uid => $row) {
                unset($row['uid']);
                $rows[] = ['verification_id' => $v->id, 'item_key' => VD::OBS_PREFIX.$uid, 'status' => null, 'value' => json_encode($row), 'remark' => null];
            }
            // 09-12-2026: classroom monitoring (mon:{uid} rating + remark, tlm:{uid} the TLM seen)
            foreach ($classAnswers as $uid => $a) {
                if ($a['rating'] !== null || $a['remark'] !== null) {
                    $rows[] = ['verification_id' => $v->id, 'item_key' => 'mon:'.$uid, 'status' => null, 'value' => $a['rating'], 'remark' => $a['remark']];
                }
                if ($a['tlm'] !== null) {
                    $rows[] = ['verification_id' => $v->id, 'item_key' => 'tlm:'.$uid, 'status' => null, 'value' => json_encode($a['tlm']), 'remark' => null];
                }
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                \App\Models\InspectionVerificationItem::insert($chunk);
            }
            AuditLogger::log('inspection_verification_saved', $v, ['inspection_id' => $inspection->id, 'new' => $new] + $counts);
        });

        if ($action === 'save') {
            // 09-12-2026: autosave during the call (verification.js): a small JSON answer, the page stays as it is
            if ($request->wantsJson()) {
                return response()->json(['saved_at' => now()->format('H:i:s'), 'checked' => $counts['correct_count'] + $counts['incorrect_count'] + collect($items)->where('status', 'not_checked')->count()]);
            }

            return redirect()->route('verifications.edit', array_filter(['inspection' => $inspection, 'call' => $request->input('call')]))->with('success', 'Draft saved. Submit when the questions are answered.');
        }

        $errors = VD::submitErrors($sections, $items, $extra, $result, $overall, $classes, $classAnswers);
        if ($errors) {
            return redirect()->route('verifications.edit', array_filter(['inspection' => $inspection, 'call' => $request->input('call')]))->withErrors($errors)

                ->with('error', 'The draft is saved, but it cannot be submitted yet: see the items marked in red.');
        }

        DB::transaction(function () use ($v, $inspection, $result, $counts) {
            $v->update(['status' => InspectionVerification::SUBMITTED, 'submitted_at' => now()]);
            AuditLogger::log('inspection_verification_submitted', $v, ['inspection_id' => $inspection->id, 'result' => $result] + $counts);
        });

        return redirect()->route('verifications.show', $v)->with('success', 'Verification submitted: '.VD::RESULTS[$result].'.');
    }

    /** Read only: everyone who can see the inspection report (the CRCC, higher officers, the State Admin). */
    public function show(Request $request, InspectionVerification $verification)
    {
        $inspection = $verification->inspection;
        $this->authorize('view', $inspection);
        abort_unless($verification->isSubmitted() || $verification->user_id === $request->user()->id, 404);
        $verification->load(['items', 'author:id,name,level,gender,photo_path', 'call']);
        $this->loadFiled($inspection);

        return view('verifications.show', [
            'inspection' => $inspection,
            'v' => $verification,
            // 10-12-2026: class-monitoring rows saved before the rollback that day (read only); the checks / class ratings
            // are shown when the verification has them
            'rows' => $verification->monitorRows(),
            'sections' => $verification->hasLegacyChecks() || ! $verification->monitorRows() ? VD::sections($inspection) : [],
            'classes' => $verification->classAnswers() || ! $verification->monitorRows() ? VD::classrooms($inspection) : [],
            'tlm' => VD::tlmOptions($inspection),
            'canEdit' => $verification->user_id === $request->user()->id && $request->user()->can('verify', $inspection),
        ]);
    }

    /** What the checklist is built from (the report's sources). */
    private function loadFiled(Inspection $inspection): void
    {
        $inspection->loadMissing(['answers', 'absentTeachers', 'classroomObservations.tlmItems', 'evidence.category',
            'school:id,name,udise_code,category_id', 'officer:id,name,level,mobile,gender,photo_path',
            'cluster:id,name,code', 'block:id,name,code', 'district:id,name,code']);
    }

    /**
     * The posted item checks (only the checklist's keys) and extra answers (only shown questions, only allowed values).
     *
     * @return array{0: array<string, array{status:?string, value:?string, remark:?string}>, 1: array<string, mixed>}
     */
    private function readInput(Request $request, Inspection $inspection, array $sections): array
    {
        $clean = fn ($s, int $max) => ($s = trim((string) $s)) === '' ? null : mb_substr($s, 0, $max);
        $in = (array) $request->input('item', []);
        $items = [];
        foreach (VD::itemKeys($sections) as $k) {
            $r = is_array($in[$k] ?? null) ? $in[$k] : [];
            $st = $r['status'] ?? null;
            $st = is_string($st) && isset(VD::STATUSES[$st]) ? $st : null;
            $items[$k] = ['status' => $st,
                'value' => $st === 'incorrect' ? $clean($r['value'] ?? null, VD::VALUE_MAX) : null,
                'remark' => $clean($r['remark'] ?? null, VD::REMARK_MAX)];
        }

        // 11-12-2026 (round 14): shared with the Call room (VD::readExtra()); retired questions are not read
        $extra = VD::readExtra($request->input('extra', []), VD::tlmOptions($inspection), VD::asked());

        return [$items, $extra];
    }

    /**
     * 09-12-2026: the posted classroom monitoring: class[{uid}][rating|remark|tlm][] for the inspection's classes only;
     * ratings from CLASS_RATINGS, TLM ids only those offered on the card (tlm null when the class has no TLM lists).
     *
     * @return array<string, array{rating:?string, remark:?string, tlm:?array<int,int>}>
     */
    private function readClasses(Request $request, array $classes): array
    {
        $in = (array) $request->input('class', []);
        $out = [];
        foreach ($classes as $uid => $c) {
            $r = is_array($in[$uid] ?? null) ? $in[$uid] : [];
            $rating = is_string($r['rating'] ?? null) && isset(VD::CLASS_RATINGS[$r['rating']]) ? $r['rating'] : null;
            $remark = is_string($r['remark'] ?? null) && trim($r['remark']) !== '' ? mb_substr(trim($r['remark']), 0, VD::REMARK_MAX) : null;
            $tlm = $c['lists'] ? array_values(array_intersect(VD::classTlmIds($c), array_map('intval', (array) ($r['tlm'] ?? [])))) : null;
            $out[$uid] = ['rating' => $rating, 'remark' => $remark, 'tlm' => $tlm];
        }

        return $out;
    }

    /** This VSK user's calls with the CRCC (last 30 days and today, not cancelled): where the verification may be linked. */
    private function calls(int $vskId, Inspection $inspection)
    {
        return VskCall::query()->where('vsk_user_id', $vskId)->where('crcc_user_id', $inspection->officer_id)
            ->where('status', '!=', VskCall::CANCELLED)->where('scheduled_at', '>=', now()->subDays(30))
            ->where('scheduled_at', '<=', now()->endOfDay())->latest('scheduled_at')->limit(20)->get();
    }

    /**
     * 09-12-2026 (user request "verified on the video call automatically selected, not manually"): the call this
     * verification was made on, picked by the server: the call it was opened from (Join & verify), else a call about this
     * inspection open now, else the call already saved on the draft, else the latest call about this inspection, else none.
     */
    private function autoCall($calls, Inspection $inspection, InspectionVerification $v, ?string $key): ?VskCall
    {
        $about = $calls->where('inspection_id', $inspection->id);

        return ($key ? $calls->first(fn (VskCall $c) => $c->getRouteKey() === $key) : null)
            ?? $about->first(fn (VskCall $c) => $c->isLive())
            ?? ($v->vsk_call_id ? $calls->firstWhere('id', $v->vsk_call_id) : null)
            ?? $about->first();
    }
}

