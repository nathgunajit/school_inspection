<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\InspectionClassroomObservation as CO;
use App\Models\MasterValue;
use Tests\TestCase;

/** 05-12-2026 (user request "School Inspection Form - School category wise display the class"): step 4 Class list. */
class ClassroomClassByCategoryTest extends TestCase
{
    private Inspection $i;

    private function draft(): Inspection
    {
        $officer = $this->officer(UserLevel::Cluster);
        $this->actingAs($officer);

        return $this->i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
    }

    private function category(?string $code): void
    {
        $this->i->school->update(['category_id' => $code ? MasterValue::idFor('category', $code) : null]);    }

    private function row(string $class)
    {
        return $this->postJson(route('inspections.classrooms.store', $this->i), [
            'teacher_name' => 'B. Devi', 'class' => $class, 'subject' => 'Mathematics', 'tlm_used' => 'no', 'participation' => 'satisfactory',
        ]);
    }

    private function classOptions(): array
    {
        $html = $this->get(route('inspections.step', [$this->i, 4]))->assertOk()->getContent();
        preg_match('~<select id="c_class".*?</select>~s', $html, $m);
        preg_match_all('~<option value="([IVX]+)">~', $m[0] ?? '', $o);

        return $o[1];
    }

    public function test_the_class_list_follows_the_school_category(): void
    {
        $this->draft();
        foreach (['primary' => ['I', 'II', 'III', 'IV', 'V'], 'upper_primary' => ['VI', 'VII', 'VIII'], 'higher_secondary' => ['XI', 'XII'],
            'sec_hsec' => ['IX', 'X', 'XI', 'XII'], 'primary_upper' => ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII']] as $code => $classes) {
            $this->category($code);
            $this->assertSame($classes, $this->classOptions(), $code);
        }
        $this->category(null);
        $this->assertSame(array_keys(CO::CLASSES), $this->classOptions(), 'no category: every class');
    }

    public function test_a_class_outside_the_category_is_refused(): void
    {
        $this->draft();
        $this->category('primary');
        $this->get(route('inspections.step', [$this->i, 4]))->assertSee('Class I – Class V');
        $this->row('VI')->assertStatus(422)
            ->assertJsonPath('errors.class.0', 'This school has Class I – Class V only (its category). Please select one of those classes.');
        $this->row('III')->assertOk();

        $this->category('upper_primary');
        $this->row('II')->assertStatus(422)->assertJsonValidationErrors('class');
        $this->row('VII')->assertOk();

        $this->category(null);
        $this->row('XII')->assertOk();
    }

    public function test_a_row_saved_earlier_keeps_its_class_when_edited(): void
    {
        $this->draft();
        $this->category('primary');
        $row = $this->i->classroomObservations()->create(['row_uid' => (string) \Illuminate\Support\Str::uuid(), 'teacher_name' => 'B. Devi', 'class' => 'VII',
            'subject' => 'Science', 'tlm_used' => false, 'participation' => 'satisfactory']);
        $base = ['teacher_name' => 'B. Devi', 'subject' => 'Science', 'tlm_used' => 'no', 'participation' => 'not_satisfactory'];
        $this->putJson(route('inspections.classrooms.update', [$this->i, $row]), $base + ['class' => 'VII'])->assertOk();
        $this->assertSame('not_satisfactory', $row->fresh()->participation);
        $this->putJson(route('inspections.classrooms.update', [$this->i, $row]), $base + ['class' => 'VIII'])->assertStatus(422);
    }

    public function test_classes_for_a_category(): void
    {
        $this->draft();
        $this->category('upper_primary');
        $this->assertSame(['VI' => 'Class VI', 'VII' => 'Class VII', 'VIII' => 'Class VIII'], CO::classesFor($this->i->school->fresh()));
        $this->assertSame(CO::CLASSES, CO::classesFor(null));
    }
}
