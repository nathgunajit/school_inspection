<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\VskCall;
use App\Verification\CallChecklist;
use App\Verification\VerificationDefinition;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 15-12-2026 (round 34): more Call room questions in groups (classroom, subject & lesson, academic, classroom activity, TLM),
 * the bell's read / unread colours with Clear all and remove one, and the paper-form layout shared by the blank form and
 * the filled inspection report.
 */
class RoundThirtyFourTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    /* ---------------- 1. Call room checklist ---------------- */

    public function test_checklist_codes_are_stable_and_every_one_is_in_one_group(): void
    {
        $codes = array_keys(CallChecklist::QUESTIONS);
        $this->assertSame(array_map(fn ($n) => sprintf('CQ_%02d', $n), range(1, count($codes))), $codes, 'CQ_01… in order, none reused');
        $grouped = collect(CallChecklist::grouped())->flatMap(fn ($g) => array_keys($g[2]))->all();
        $this->assertEqualsCanonicalizing($codes, $grouped);
        $this->assertCount(count($codes), array_unique($grouped));
        foreach (['Classroom', 'Subject & lesson', 'Academic', 'Classroom activity', 'TLM used'] as $title) {
            $this->assertContains($title, array_column(CallChecklist::GROUPS, 0));
        }
        // the Verify page asks them all in its Call checklist group
        $this->assertSame($grouped, array_keys(VerificationDefinition::groupedExtra()['checklist']['questions']));
    }

    public function test_call_room_shows_the_groups_and_saves_a_new_question(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $call = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(), 'room' => VskCall::newRoom(),
            'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id,
            'checklist' => ['CQ_09' => ['a' => 'yes', 'r' => ''], 'CQ_10' => ['a' => 'no', 'r' => '']]]);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()->getContent();
        foreach (CallChecklist::GROUPS as $key => [$title]) {
            $this->assertStringContainsString('data-cl-group="'.$key.'"', $html);
            $this->assertStringContainsString(e($title), $html);
        }
        $this->assertMatchesRegularExpression('~data-cl-group="classroom".*?data-cl-group-n><b>2</b>/4~s', $html);
        $this->assertStringContainsString('<span data-cl-total>'.count(CallChecklist::QUESTIONS).'</span>', $html);
        $this->assertStringContainsString(e(CallChecklist::QUESTIONS['CQ_17'][0]), $html);

        $this->patch(route('vsk-calls.checklist', $call), ['cl' => ['CQ_21' => ['a' => 'yes', 'r' => 'Group reading']]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(['a' => 'yes', 'r' => 'Group reading'], $call->fresh()->checklist['CQ_21']);
    }

    /* ---------------- 2. the bell ---------------- */

    private function alert($user, bool $read = false, string $title = 'Tomorrow: 3 schools'): string
    {
        $id = (string) Str::uuid();
        $user->notifications()->create(['id' => $id, 'type' => 'App\\Notifications\\NextDaySchools',
            'data' => ['title' => $title, 'body' => 'Body', 'icon' => 'bi-calendar-check', 'url' => '/dashboard'], 'read_at' => $read ? now() : null]);

        return $id;
    }

    public function test_read_and_unread_alerts_have_their_own_colours(): void
    {
        $user = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->alert($user, false, 'Unread one');
        $this->alert($user, true, 'Read one');

        $html = $this->actingAs($user)->get(route('alerts.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~class="alert-row is-unread">.*?Unread one~s', $html);
        $this->assertMatchesRegularExpression('~class="alert-row is-read">.*?Read one~s', $html);
        $this->assertStringContainsString(route('alerts.clear'), $html);

        $items = $this->getJson(route('alerts.count', ['items' => 1]))->assertOk()->json('items');
        $this->assertCount(2, $items);
        $this->assertStringContainsString('/alerts/', $items[0]['del']);
        // the bell menu carries Mark all read / Clear all
        $this->get(route('dashboard'))->assertOk()->assertSee('data-alert-clear', false)->assertSee('data-alert-readall', false);
    }

    public function test_remove_one_alert_and_clear_all(): void
    {
        $user = $this->officer(UserLevel::Cluster, $this->cluster);
        $other = $this->officer(UserLevel::Cluster, $this->otherCluster($this->cluster));
        $a = $this->alert($user);
        $this->alert($user);
        $this->alert($user, true);
        $theirs = $this->alert($other);

        $this->actingAs($user);
        $this->deleteJson(route('alerts.destroy', $theirs))->assertNotFound();
        $this->assertSame(1, $other->notifications()->count());

        $this->deleteJson(route('alerts.destroy', $a))->assertOk()->assertJsonPath('count', 1);
        $this->assertSame(2, $user->notifications()->count());

        $this->deleteJson(route('alerts.clear'))->assertOk()->assertJsonPath('removed', 2);
        $this->assertSame(0, $user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
        $this->getJson(route('alerts.count'))->assertJsonPath('count', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'alerts_cleared', 'user_id' => $user->id]);

        // without JS: the forms on the Alerts page go back with a message
        $this->alert($user);
        $this->from(route('alerts.index'))->delete(route('alerts.clear'))->assertRedirect(route('alerts.index'))->assertSessionHas('success');
        $this->postJson(route('alerts.read-all'))->assertOk()->assertJsonPath('count', 0);
    }

    /* ---------------- 3 + 4. paper form: blank and filled ---------------- */

    public function test_report_pdf_is_the_paper_form_filled_in(): void
    {
        $officer = $this->officer(UserLevel::Cluster, $this->cluster);
        $i = $this->startInspection($officer, $this->schoolIn($this->cluster));
        $this->actingAs($officer);
        foreach (['CND_01' => 'semi_pucca', 'CND_02' => 'no', 'TSI_04' => 3, 'TSI_09' => 2, 'GOVR_02' => 'no', 'GOVR_03' => 'Not formed yet', 'GOVR_10' => 'unsatisfactory'] as $code => $v) {
            $this->postJson(route('inspections.answers', $i), ['code' => $code, 'value' => $v])->assertOk();
        }
        $this->postJson(route('inspections.teachers.store', $i), ['teacher_name' => 'Rina Kalita', 'teacher_type' => 'regular', 'reason' => 'MEDL'])->assertOk();

        $data = (new \ReflectionMethod(\App\Http\Controllers\ReportController::class, 'reportData'))->invoke(app(\App\Http\Controllers\ReportController::class), $i->fresh());
        $html = view('inspections.pdf', $data + ['logos' => ['assam' => null, 'ssa' => null], 'generatedAt' => now()])->render();

        // the form's numbering and group headings, the chosen boxes ticked, numbers in their boxes
        $this->assertStringContainsString('<td class="n">1</td><td class="t">Condition of the School</td>', $html);
        $this->assertStringContainsString('<tr class="grp"><td colspan="3">Building &amp; basic facilities</td></tr>', $html);
        $this->assertMatchesRegularExpression('~<td class="no">1\.\d+</td>\s*<td class="q">Type of School Building~', $html);
        $this->assertStringContainsString('<td class="bxc on">✔</td><td class="ol on">Semi Pucca</td>', $html);
        $this->assertStringContainsString('<td class="bxc"></td><td class="ol off">Pucca</td>', $html);
        $this->assertStringContainsString('<td class="bxc on">✔</td><td class="ol on tb">Unsatisfactory</td>', $html);
        $this->assertMatchesRegularExpression('~<td class="nbx">\s*3\s*</td>~', $html);
        // a question whose condition was not met still prints, muted, Not applicable (Type of Boundary Wall, SMC sitting)
        $this->assertMatchesRegularExpression('~<tr class="qr na">.*?Type of Boundary Wall.*?Not applicable~s', $html);
        $this->assertMatchesRegularExpression('~<tr class="qr na">.*?Monthly Sitting of SMC/SMDC.*?Not applicable~s', $html);
        $this->assertStringContainsString('Not formed yet', $html);
        // a question left empty says so
        $this->assertStringContainsString('Not answered', $html);
        // the absent teacher row: the type ticked in its column, the reason code
        $this->assertStringContainsString('Rina Kalita', $html);
        $this->assertStringContainsString('<b>MEDL</b> · Medical Leave (ML)', $html);
        // no blank-form leftovers (stars, writing lines, calculated boxes to add up)
        $this->assertStringNotContainsString('<span class="req">*</span>', $html);
        $this->assertStringNotContainsString('class="calc', $html);
        $this->assertStringContainsString('<td class="n">6</td><td class="t">Photographs of School</td>', $html);
    }
}
