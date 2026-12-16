<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\InspectionEvidence;
use App\Models\MasterValue;
use App\Questionnaire\QuestionnaireDefinition;
use App\Services\AuditLogger;
use App\Services\EvidenceStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Photograph and document evidence (PRD 9). */
class EvidenceController extends Controller
{
    public function __construct(private EvidenceStorage $storage) {}

    public function store(Request $request, Inspection $inspection)
    {
        // Server checks: logged in, inspection is the user's and still open (PRD 9.6)
        $this->authorize('update', $inspection);
        $cfg = config('inspection.evidence');

        $data = $request->validate([
            'file' => ['required', 'file'],
            'evidence_uid' => ['required', 'uuid'],
            'kind' => ['required', 'in:photo,document'],
            'source' => ['nullable', 'in:camera,gallery'],
            // 26-11-2026: a photo says what it shows (a category, or the question it belongs to)
            'category' => [$request->input('kind') === 'photo' ? 'required_without:question_code' : 'nullable', 'nullable', Rule::exists('master_values', 'code')->where('type', 'photo_category')],
            'question_code' => ['nullable', 'string', 'max:20'],
            'caption' => ['nullable', 'string', 'max:150'],
            'taken_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(10)->toDateTimeString()], // a phone clock a little ahead is allowed
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'no_location_reason' => [$request->input('kind') === 'photo' ? 'required_without:latitude' : 'nullable', 'nullable', 'string', 'max:255'],
            'sha256' => ['nullable', 'regex:/^[a-f0-9]{64}$/i'],
            'signature_checked' => ['nullable', 'boolean'],
        ], [
            'no_location_reason.required_without' => 'Location is not available: please enter a reason.',
            'category.required_without' => 'Choose what the photo shows (the photo type), then save it again.',
            'category.exists' => 'This photo type is not in the list. Choose one of the photo types shown.',
            'taken_at.before_or_equal' => "The photo time is in the future. Check the phone's date and time, then take the photo again.",
            'file.required' => 'No file was received. Choose or take the photo again.',
        ]);

        // Idempotent retry: sending the same evidence ID again never creates a duplicate
        $existing = InspectionEvidence::where('evidence_uid', $data['evidence_uid'])->where('inspection_id', $inspection->id)->first();
        if ($existing) {
            return response()->json($existing->load('category')->toClientArray());
        }

        $question = ! empty($data['question_code']) ? QuestionnaireDefinition::find($data['question_code']) : null;
        if (! empty($data['question_code']) && ! $question) {
            throw ValidationException::withMessages(['question_code' => 'This photo belongs to a question that is not in the form. Reload the page and take it again.']);
        }
        // 16-12-2026 (round 58, test report L9): a PDF must be a whole, readable file (a 13-byte "%PDF" file was accepted)
        if ($data['kind'] === 'document' && $request->file('file')?->getMimeType() === 'application/pdf' && ! self::readablePdf($request->file('file'))) {
            throw ValidationException::withMessages(['file' => 'This file is not a readable PDF. Save or scan it again as PDF, then attach it.']);
        }
        // 28-11-2026: a document attached to a question (NET_02 signed declaration) must be one the question asks for
        if ($question && $data['kind'] === 'document') {
            $rule = $question['document'] ?? null;
            if (! is_array($rule)) {
                throw ValidationException::withMessages(['question_code' => 'This question does not take a document. Attach it under Supporting documents instead.']);
            }
            if (! empty($rule['pdf_only']) && $request->file('file')?->getMimeType() !== 'application/pdf') {
                throw ValidationException::withMessages(['file' => 'Attach the signed declaration as a PDF file. Scan the signed paper as PDF, then attach it again.']);
            }
            // 05-12-2026 (user request): the officer confirms the signature matches their earlier signed declarations, and
            // a signed PDF already attached to another inspection cannot be attached again
            if (! empty($rule['signature_check'])) {
                if (! $request->boolean('signature_checked')) {
                    throw ValidationException::withMessages(['signature_checked' => 'Tick that you checked the signature before attaching the signed declaration.']);
                }
                $data['signature_checked_at'] = now();
                $reused = self::reusedDeclaration($inspection, $data['question_code'], hash_file('sha256', $request->file('file')->getRealPath()));
                if ($reused) {
                    throw ValidationException::withMessages(['file' => 'This signed PDF was already attached to the inspection of '.($reused->inspection?->school?->name ?? 'another school')
                        .' on '.($reused->inspection?->inspection_date?->format('d-m-Y') ?? 'an earlier day').'. Attach the declaration signed for this inspection.']);
                }
            }
        }

        // 26-11-2026: the count is checked with the inspection row locked, so two uploads at once cannot pass the limit
        $evidence = DB::transaction(function () use ($inspection, $data, $cfg, $request) {
            Inspection::whereKey($inspection->id)->lockForUpdate()->first();
            if ($data['kind'] === 'photo' && $inspection->photos()->count() >= $cfg['max_photos']) {
                throw ValidationException::withMessages(['file' => "You already added {$cfg['max_photos']} photographs, the most allowed. Remove one to add another."]);
            }
            if ($data['kind'] === 'document' && $inspection->documents()->count() >= $cfg['max_documents']) {
                throw ValidationException::withMessages(['file' => "You already added {$cfg['max_documents']} documents, the most allowed. Remove one to add another."]);
            }

            return $this->storeFile($inspection, $request, $data);
        });

        AuditLogger::log('evidence_uploaded', $evidence, ['inspection_id' => $inspection->id, 'kind' => $evidence->kind, 'source' => $evidence->source, 'sha256' => $evidence->sha256]
            + ($evidence->signature_checked_at ? ['signature_checked' => true] : []));

        return response()->json($evidence->load('category')->toClientArray(), 201);
    }

    private function storeFile(Inspection $inspection, Request $request, array $data): InspectionEvidence
    {
        return $this->storage->store($inspection, $request->user(), $request->file('file'), [
            'evidence_uid' => $data['evidence_uid'],
            'kind' => $data['kind'],
            'source' => $data['kind'] === 'photo' ? ($data['source'] ?? 'camera') : 'gallery',
            'sha256' => $data['sha256'] ?? null,
            'category_id' => isset($data['category']) ? MasterValue::idFor('photo_category', $data['category']) : null,
            'question_code' => $data['question_code'] ?? null,
            'caption' => $data['caption'] ?? null,
            // 26-11-2026: the phone sends UTC (toISOString); store it in the application time zone, like every other time
            'taken_at' => isset($data['taken_at']) ? \Illuminate\Support\Carbon::parse($data['taken_at'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'accuracy' => $data['accuracy'] ?? null,
            'no_location_reason' => isset($data['latitude']) ? null : ($data['no_location_reason'] ?? null),
            'signature_checked_at' => $data['signature_checked_at'] ?? null,
        ]);
    }

    /** 05-12-2026: the same signed declaration file (by fingerprint) on another, not cancelled, inspection. */
    public static function reusedDeclaration(Inspection $inspection, string $questionCode, string $sha256): ?InspectionEvidence
    {
        return InspectionEvidence::with('inspection.school:id,name')
            ->where('question_code', $questionCode)->where('kind', 'document')->where('sha256', $sha256)
            ->where('inspection_id', '!=', $inspection->id)
            ->whereHas('inspection', fn ($q) => $q->where('status', '!=', \App\Enums\InspectionStatus::Cancelled))
            ->first();
    }

    /** Retake / delete before submission only (PRD 9.2, 9.8). */
    public function destroy(InspectionEvidence $evidence)
    {
        $evidence->loadMissing('inspection');
        $this->authorize('update', $evidence->inspection);
        $this->storage->delete($evidence);
        AuditLogger::log('evidence_deleted', $evidence->inspection, ['evidence_uid' => $evidence->evidence_uid]);

        return response()->json(['ok' => true]);
    }

    /** Every view checks permission; there are no public links (PRD 9.8). */
    public function show(Request $request, InspectionEvidence $evidence)
    {
        $evidence->loadMissing('inspection', 'category');
        $this->authorize('view', $evidence->inspection);
        $disk = Storage::disk(EvidenceStorage::DISK);
        abort_unless($evidence->storage_path && $disk->exists($evidence->storage_path), 404);

        $download = $request->boolean('download');
        if ($download) {
            AuditLogger::log('evidence_downloaded', $evidence, ['inspection_id' => $evidence->inspection_id]);
        }

        // Grids and lists ask for ?size=thumb (360 px); the viewer and downloads get the original
        $path = $evidence->storage_path;
        $mime = $evidence->mime;
        if (! $download && $request->query('size') === 'thumb' && $evidence->kind === 'photo') {
            $thumb = EvidenceStorage::thumbPathFor($path);
            if ($disk->exists($thumb)) {
                [$path, $mime] = [$thumb, 'image/jpeg'];
            }
        }

        $name = ($evidence->category?->code ?? $evidence->kind).'-'.$evidence->evidence_uid.'.'.pathinfo($path, PATHINFO_EXTENSION);

        // Stored evidence never changes, so the browser may keep it for a day (still private to this user)
        return $disk->response($path, $name, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** Round 58 (test report L9): starts with %PDF- and has the end marker %%EOF near the end (a cut or fake file has not). */
    public static function readablePdf(\Illuminate\Http\UploadedFile $file): bool
    {
        $size = (int) $file->getSize();
        if ($size < 32 || ! ($h = @fopen($file->getRealPath(), 'rb'))) {
            return false;
        }
        $head = fread($h, 5);
        fseek($h, max(0, $size - 2048));
        $tail = stream_get_contents($h);
        fclose($h);

        return $head === '%PDF-' && str_contains((string) $tail, '%%EOF');
    }
}
