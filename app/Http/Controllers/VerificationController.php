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

        return view('verifications.form', [
            'inspection' => $inspection,
            'v' => $v,
            'sections' => VD::sections($inspection),
            'tlm' => VD::tlmOptions($inspection),
            // the calls with this CRCC (last 30 days and today), to link the verification to the call it was made on
            'calls' => VskCall::query()->where('vsk_user_id', $user->id)->where('crcc_user_id', $inspection->officer_id)
                ->where('status', '!=', VskCall::CANCELLED)->where('scheduled_at', '>=', now()->subDays(30))
                ->where('scheduled_at', '<=', now()->endOfDay())->latest('scheduled_at')->limit(20)->get(),
            'callKey' => $request->query('call'),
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
        $sections = VD::sections($inspection);
        [$items, $extra] = $this->readInput($request, $inspection, $sections);
        $result = $request->input('result');
        $result = isset(VD::RESULTS[$result]) ? $result : null;
        $overall = mb_substr(trim((string) $request->input('overall_remark', '')), 0, 2000) ?: null;
        $callId = $this->callId($request, $inspection);

        $statuses = collect($items)->pluck('status');
        $counts = ['correct_count' => $statuses->filter(fn ($s) => $s === 'correct')->count(),
            'incorrect_count' => $statuses->filter(fn ($s) => $s === 'incorrect')->count()];
        $counts['unchecked_count'] = count(VD::itemKeys($sections)) - $counts['correct_count'] - $counts['incorrect_count'];

        // the draft is always saved first, so nothing typed is lost when Submit finds something missing
        DB::transaction(function () use ($v, $inspection, $user, $items, $extra, $result, $overall, $callId, $counts) {
            $new = ! $v->exists;
            $v->fill(['vsk_call_id' => $callId, 'status' => InspectionVerification::DRAFT, 'result' => $result, 'overall_remark' => $overall] + $counts)->save();
            $v->items()->delete();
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
            foreach (array_chunk($rows, 200) as $chunk) {
                \App\Models\InspectionVerificationItem::insert($chunk);
            }
            AuditLogger::log('inspection_verification_saved', $v, ['inspection_id' => $inspection->id, 'new' => $new] + $counts);
        });

        if ($action === 'save') {
            return redirect()->route('verifications.edit', $inspection)->with('success', 'Draft saved. Submit when every item is checked.');
        }

        $errors = VD::submitErrors($sections, $items, $extra, $result, $overall);
        if ($errors) {
            return redirect()->route('verifications.edit', $inspection)->withErrors($errors)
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
            'sections' => VD::sections($inspection),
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

        $raw = (array) $request->input('extra', []);
        $extra = [];
        $tlm = VD::tlmOptions($inspection);
        foreach (VD::extra() as $code => $q) {
            $val = $raw[$code] ?? null;
            $extra[$code] = match ($q['type']) {
                'radio' => is_string($val) && isset($q['options'][$val]) ? $val : null,
                'multi' => array_values(array_intersect(array_map('strval', (array) $val), array_keys($tlm))),
                'date' => is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) && strtotime($val) ? $val : null,
                'textarea' => $clean(is_string($val) ? $val : null, VD::REMARK_MAX),
                default => $clean(is_string($val) ? $val : null, VD::VALUE_MAX),
            };
        }
        foreach (VD::extra() as $code => $q) {
            if (! VD::shown($q, $extra)) {
                $extra[$code] = null; // a hidden question keeps no answer
            }
        }

        return [$items, $extra];
    }

    /** The call this verification was made on: one of this VSK user's calls with the CRCC, or none. */
    private function callId(Request $request, Inspection $inspection): ?int
    {
        $key = $request->input('call');
        if (! is_string($key) || $key === '') {
            return null;
        }
        $id = UrlId::decode(VskCall::class, $key);

        return $id && VskCall::whereKey($id)->where('vsk_user_id', $request->user()->id)->where('crcc_user_id', $inspection->officer_id)->exists() ? $id : null;
    }
}
