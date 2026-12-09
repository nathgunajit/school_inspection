<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\InspectionVskNote;
use App\Models\VskCall;
use App\Services\AuditLogger;
use App\Support\UrlId;
use App\Support\VskFollowUp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * 09-12-2026: VSK follow-up notes on a CRCC inspection: a general remark, or the detail of a question the CRCC answered
 * No. Stored in inspection_vsk_notes; the inspection's answers and remarks are never touched (domain rule 4).
 * A VSK user edits / deletes only their own notes. Every change is audited.
 */
class VskNoteController extends Controller
{
    public function store(Request $request, Inspection $inspection)
    {
        $this->authorize('vskNote', $inspection);
        $data = $request->validate([
            'question_code' => ['nullable', 'string', Rule::in(array_keys(VskFollowUp::questions($inspection->answerMap())))],
            'body' => ['required', 'string', 'min:3', 'max:'.InspectionVskNote::BODY_MAX],
            'call' => ['nullable', 'string', 'max:200'],
        ], ['question_code.in' => 'Details can be added only to questions answered No.', 'body.required' => 'Please write the note.']);

        $callId = null;
        if (! empty($data['call'])) {
            $callId = UrlId::decode(VskCall::class, $data['call']);
            abort_unless($callId && VskCall::whereKey($callId)->where('vsk_user_id', $request->user()->id)->exists(), 404);
        }

        DB::transaction(function () use ($request, $inspection, $data, $callId) {
            $note = InspectionVskNote::create([
                'inspection_id' => $inspection->id, 'user_id' => $request->user()->id, 'vsk_call_id' => $callId,
                'question_code' => $data['question_code'] ?? null, 'body' => trim($data['body']),
            ]);
            AuditLogger::log('vsk_note_saved', $note, ['inspection_id' => $inspection->id, 'question_code' => $note->question_code, 'new' => true]);
        });

        return redirect()->to(route('inspections.show', $inspection).'#rp-vsk')->with('success', 'Follow-up note saved.');
    }

    public function update(Request $request, InspectionVskNote $note)
    {
        $this->authorizeOwn($request, $note);
        $data = $request->validate(['body' => ['required', 'string', 'min:3', 'max:'.InspectionVskNote::BODY_MAX]]);

        DB::transaction(function () use ($note, $data) {
            $before = $note->body;
            $note->update(['body' => trim($data['body'])]);
            AuditLogger::log('vsk_note_saved', $note, ['inspection_id' => $note->inspection_id, 'question_code' => $note->question_code, 'before' => $before]);
        });

        return redirect()->to(route('inspections.show', $note->inspection).'#rp-vsk')->with('success', 'Follow-up note updated.');
    }

    public function destroy(Request $request, InspectionVskNote $note)
    {
        $this->authorizeOwn($request, $note);
        $inspection = $note->inspection;

        DB::transaction(function () use ($note) {
            AuditLogger::log('vsk_note_deleted', $note, ['inspection_id' => $note->inspection_id, 'question_code' => $note->question_code, 'body' => $note->body]);
            $note->delete();
        });

        return redirect()->to(route('inspections.show', $inspection).'#rp-vsk')->with('success', 'Follow-up note deleted.');
    }

    private function authorizeOwn(Request $request, InspectionVskNote $note): void
    {
        abort_unless($note->user_id === $request->user()->id, 403);
        $this->authorize('vskNote', $note->inspection);
    }
}
