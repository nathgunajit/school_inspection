<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\InspectionEvidence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 05-12-2026 (user request "No Internet PDF upload after the signature with the officer matching checked, and history
 * check the matching signature as previous record"): the officer ticks that the signature matches their earlier signed
 * declarations (listed in the upload box), and a signed PDF already attached to another inspection is refused.
 */
class SignedDeclarationCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    private function pdf(string $body = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('signed.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n%".($body ?: Str::random(12)));
    }

    private function attach(Inspection $i, UploadedFile $file, array $extra = ['signature_checked' => 1])
    {
        return $this->postJson(route('evidence.store', $i), ['file' => $file, 'evidence_uid' => (string) Str::uuid(), 'kind' => 'document', 'question_code' => 'NET_02'] + $extra);
    }

    public function test_the_signature_check_is_required_and_kept(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->actingAs($officer);

        $this->attach($i, $this->pdf(), [])->assertStatus(422)->assertJsonValidationErrors('signature_checked');
        $res = $this->attach($i, $this->pdf())->assertCreated();
        $this->assertNotNull($res->json('signature_checked_at'));
        $this->assertNotNull(InspectionEvidence::where('inspection_id', $i->id)->value('signature_checked_at'));

        // a replay of the same upload (offline queue) returns the saved file, no check again
        $uid = (string) Str::uuid();
        $file = $this->pdf();
        $this->postJson(route('evidence.store', $i), ['file' => $file, 'evidence_uid' => $uid, 'kind' => 'document', 'question_code' => 'NET_02', 'signature_checked' => 1])->assertCreated();
        $this->postJson(route('evidence.store', $i), ['file' => $this->pdf(), 'evidence_uid' => $uid, 'kind' => 'document', 'question_code' => 'NET_02'])->assertOk();

        // a supporting document (no question) needs no signature check
        $this->postJson(route('evidence.store', $i), ['file' => $this->pdf(), 'evidence_uid' => (string) Str::uuid(), 'kind' => 'document'])->assertCreated();
    }

    public function test_a_signed_pdf_of_another_inspection_is_refused_and_listed_as_history(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $cluster = $officer->currentJurisdiction->cluster;
        $first = $this->startInspection($officer, $this->schoolIn($cluster));
        $this->actingAs($officer);
        $this->attach($first, $this->pdf('same-file'))->assertCreated();

        // the first one was an earlier day's inspection, submitted
        $first->update(['status' => \App\Enums\InspectionStatus::Submitted, 'submitted_at' => now()->subDay(), 'inspection_date' => now()->subDay()]);
        $otherSchool = \App\Models\School::where('cluster_id', $cluster->id)->where('id', '!=', $first->school_id)->orderBy('id')->first();
        $this->assertNotNull($otherSchool, 'a second school in the cluster');
        $second = $this->startInspection($officer, $otherSchool);
        $this->assertNotSame($first->id, $second->id);
        $this->attach($second, $this->pdf('same-file'))->assertStatus(422)->assertJsonValidationErrors('file')
            ->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, 'already attached to the inspection of'));
        $this->attach($second, $this->pdf('a-new-file'))->assertCreated();

        // the upload box (last step) lists the officer's earlier signed declaration to compare with
        $this->answer($second, 'NET_01', 'yes');
        $step = $this->get(route('inspections.step', [$second, 7]))->assertOk()
            ->assertSee('data-sig-confirm="NET_02"', false)->assertSee('Your earlier signed declarations')->assertSee('Signature checked');
        $this->assertSame([$first->id], $step->viewData('priorDeclarations')->pluck('inspection_id')->all());

        // another officer sees none of them
        $other = (new Inspection)->forceFill(['id' => $second->id, 'officer_id' => $this->admin()->id]);
        $this->assertCount(0, \App\Http\Controllers\InspectionController::priorDeclarations($other));
    }

    public function test_the_report_shows_the_signature_check(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->actingAs($officer);
        $this->answer($i, 'NET_01', 'yes');
        $this->answer($i, 'NET_02', ['agree']);
        $this->attach($i, $this->pdf())->assertCreated();
        InspectionEvidence::create([
            'evidence_uid' => (string) Str::uuid(), 'inspection_id' => $i->id, 'kind' => 'document', 'question_code' => 'NET_02', 'original_name' => 'old.pdf',
            'mime' => 'application/pdf', 'size_bytes' => 10, 'storage_path' => 'x/old.pdf', 'sha256' => str_repeat('a', 64), 'status' => 'uploaded', 'uploaded_by' => $officer->id,
        ]);

        $this->get(route('inspections.show', $i))->assertOk()->assertSee('Signature checked by the officer')->assertSee('Signature check: not recorded');
    }

    private function answer(Inspection $i, string $code, mixed $value)
    {
        return $this->postJson(route('inspections.answers', $i), ['code' => $code, 'value' => $value])->assertOk();
    }
}
