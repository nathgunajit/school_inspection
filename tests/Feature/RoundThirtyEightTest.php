<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\InspectionAnswer;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 15-12-2026 (round 38): the answers of a step are saved together when the officer presses Next
 * (inspections.answers.batch), in one transaction: one refused answer saves nothing of the request.
 */
class RoundThirtyEightTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    private function draft(): Inspection
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->actingAs($officer);

        return $i;
    }

    private function stored(Inspection $i, string $code, string $col = 'value'): mixed
    {
        return InspectionAnswer::where('inspection_id', $i->id)->where('question_code', $code)->first()?->{$col};
    }

    public function test_a_step_is_saved_in_one_request(): void
    {
        $i = $this->draft();

        $this->postJson(route('inspections.answers.batch', $i), ['answers' => [
            ['code' => 'CND_17', 'value' => 'yes'],
            ['code' => 'CND_18', 'value' => 'yes'],
            ['code' => 'TSI_04', 'value' => ' 7 '],
            ['code' => 'NET_01', 'value' => 'yes', 'remarks' => 'Weak signal'],
        ]])->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['pct', 'steps', 'missing']);

        $this->assertSame('yes', $this->stored($i, 'CND_18'));
        $this->assertSame(7, $this->stored($i, 'TSI_04'));
        $this->assertSame('Weak signal', $this->stored($i, 'NET_01', 'remarks'));

        // parent says No in the same request: the child it disables is cleared, and a child sent after it is not kept
        $this->postJson(route('inspections.answers.batch', $i), ['answers' => [
            ['code' => 'CND_17', 'value' => 'no'],
            ['code' => 'CND_18', 'value' => 'yes'],
        ]])->assertOk();
        $this->assertSame('no', $this->stored($i, 'CND_17'));
        $this->assertNull($this->stored($i, 'CND_18'));

        // the same request sent again (replayed from the phone) gives the same result
        $this->postJson(route('inspections.answers.batch', $i), ['answers' => [['code' => 'TSI_04', 'value' => '7']]])->assertOk();
        $this->assertSame(7, $this->stored($i, 'TSI_04'));
    }

    public function test_one_refused_answer_saves_nothing_of_the_request(): void
    {
        $i = $this->draft();

        $this->postJson(route('inspections.answers.batch', $i), ['answers' => [
            ['code' => 'TSI_04', 'value' => '12'],
            ['code' => 'CND_02', 'value' => 'maybe'],
            ['code' => 'NET_01', 'value' => 'yes', 'remarks' => str_repeat('r', 2001)],
        ]])->assertStatus(422)
            ->assertJsonPath('errors', fn ($e) => isset($e['answers.CND_02.value'], $e['answers.NET_01.remarks']))
            ->assertJsonPath('errors', fn ($e) => $e['answers.CND_02.value'][0] === 'Choose one of the options shown.');

        $this->assertNull($this->stored($i, 'TSI_04'));
        $this->assertNull($this->stored($i, 'NET_01'));

        // a wrong shape is a 422, never a server error
        $this->postJson(route('inspections.answers.batch', $i), ['answers' => 'x'])->assertStatus(422);
        $this->postJson(route('inspections.answers.batch', $i), ['answers' => [['value' => 'yes']]])->assertStatus(422);
        $this->postJson(route('inspections.answers.batch', $i), ['answers' => array_fill(0, 201, ['code' => 'TSI_04', 'value' => 1])])->assertStatus(422);
    }

    public function test_only_the_inspecting_officer_can_save_and_the_single_save_still_works(): void
    {
        $i = $this->draft();
        $this->postJson(route('inspections.answers', $i), ['code' => 'TSI_04', 'value' => 5])->assertOk();
        $this->assertSame(5, $this->stored($i, 'TSI_04'));

        $this->actingAs($this->officer(UserLevel::Cluster));
        $this->postJson(route('inspections.answers.batch', $i), ['answers' => [['code' => 'TSI_04', 'value' => 9]]])->assertForbidden();
        $this->assertSame(5, $this->stored($i, 'TSI_04'));
    }
}
