<?php

namespace Tests\Feature\Command;

use App\Models\AssessmentEvent;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SetEventSemesterCommandTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    private StudentGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $department = Department::create(['en_name' => 'Geography']);
        $teacher = User::factory()->create(['department_id' => $department->id, 'role' => 'teacher']);
        $this->owner = ['user_id' => $teacher->id, 'department_id' => $department->id];
        $this->group = StudentGroup::create($this->owner + ['session' => '2025-2026']);
    }

    public function test_fills_blank_and_corrects_wrong_values_from_the_event_code(): void
    {
        $blank = $this->event('GEST-1102');
        $wrong = $this->event('PHY 1231 (SEC A)', event: ['1st Year', '1st Semester']);
        $untouched = $this->event('GEST-1103');

        $this->set([$blank, $wrong])->assertExitCode(0);

        $this->assertSemester('1st Year', '1st Semester', $blank);
        $this->assertSemester('1st Year', '2nd Semester', $wrong);
        $this->assertSemester(null, null, $untouched);
    }

    public function test_uses_the_course_when_the_code_does_not_tell(): void
    {
        $event = $this->event('101', course: ['1st Year', '2nd Semester']);

        $this->set([$event])->assertExitCode(0);

        $this->assertSemester('1st Year', '2nd Semester', $event);
    }

    public function test_ignores_a_course_that_was_renamed(): void
    {
        $unknown = $this->event('101', course: ['1st Year', '2nd Semester']);
        $known = $this->event('GEST 1101', course: ['1st Year', '2nd Semester']);
        $unknown->course->update(['code' => '201']);
        $known->course->update(['code' => 'GEST 1201']);

        $this->set([$unknown])->assertExitCode(1);
        $this->set([$known])->assertExitCode(0);

        $this->assertSemester(null, null, $unknown);
        $this->assertSemester('1st Year', '1st Semester', $known);
    }

    /**
     * @dataProvider unusableEvents
     */
    public function test_changes_nothing_when_any_event_is_unclear(string $code, ?array $course): void
    {
        $good = $this->event('GEST-1102');
        $unclear = $this->event($code, course: $course);

        $this->set([$good, $unclear])->assertExitCode(1);

        $this->assertSemester(null, null, $good);
        $this->assertSemester(null, null, $unclear);
    }

    public static function unusableEvents(): array
    {
        return [
            'three digit code' => ['PAD 211', null],
            'joined subject number' => ['0811101', null],
            'masters code' => ['EEE M1306 (Sec B)', null],
            'code and course disagree' => ['BGEB1204', ['1st Year', '1st Semester']],
        ];
    }

    public function test_dry_run_and_unconfirmed_run_change_nothing(): void
    {
        $event = $this->event('GEST-1102');

        $this->artisan('event:set-semester', ['events' => [$event->id], '--dry-run' => true])->assertExitCode(0);
        $this->artisan('event:set-semester', ['events' => [$event->id]])
            ->expectsConfirmation('Set the year and semester of 1 event(s)?', 'no')
            ->assertExitCode(0);

        $this->assertSemester(null, null, $event);
    }

    private function set(array $events)
    {
        return $this->artisan('event:set-semester', ['events' => collect($events)->pluck('id')->all(), '--force' => true]);
    }

    private function assertSemester(?string $year, ?string $semester, AssessmentEvent $event): void
    {
        $row = DB::table('assessment_events')->find($event->id);
        $this->assertSame([$year, $semester], [$row->year, $row->semester]);
    }

    private function event(string $code, ?array $course = null, ?array $event = null): AssessmentEvent
    {
        $course = Course::create($this->owner + [
            'code' => $code,
            'name' => 'Course '.$code,
            'year' => $course[0] ?? null,
            'semester' => $course[1] ?? null,
        ]);

        $created = AssessmentEvent::create($this->owner + [
            'teacher_id' => $this->owner['user_id'],
            'course_id' => $course->id,
            'group_id' => $this->group->id,
            'start_time' => now(),
            'stop_time' => now()->addDay(),
        ]);

        // Old events were saved without a year and semester.
        DB::table('assessment_events')->where('id', $created->id)->update([
            'year' => $event[0] ?? null,
            'semester' => $event[1] ?? null,
        ]);

        return $created->fresh();
    }
}
