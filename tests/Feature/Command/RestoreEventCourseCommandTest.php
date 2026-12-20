<?php

namespace Tests\Feature\Command;

use App\Models\AssessmentEvent;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestoreEventCourseCommandTest extends TestCase
{
    use RefreshDatabase;

    private AssessmentEvent $first;

    private AssessmentEvent $second;

    private AssessmentEvent $later;

    /**
     * Two events, then the course is replaced, then a third event. The old events
     * are left as the production migration left them: showing the new course.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $department = Department::create(['en_name' => 'Islamic Studies']);
        $manager = User::factory()->create(['department_id' => $department->id, 'role' => 'DepartmentManager']);
        $owner = ['user_id' => $manager->id, 'department_id' => $department->id];
        $course = Course::create($owner + [
            'code' => 'BIS-1101', 'name' => 'Quran', 'year' => '1st Year', 'semester' => '2nd Semester',
        ]);
        $group = StudentGroup::create($owner + ['name' => 'Group', 'session' => '2025-2026']);

        $createEvent = fn () => AssessmentEvent::create($owner + [
            'teacher_id' => $manager->id,
            'course_id' => $course->id,
            'group_id' => $group->id,
            'start_time' => now(),
            'stop_time' => now()->addDay(),
        ]);

        $this->travelTo('2026-01-10 10:00:00');
        $this->first = $createEvent();
        $this->second = $createEvent();

        $this->travelTo('2026-02-01 10:00:00');
        $this->actingAs($manager);
        $course->update(['code' => 'BIS-1205', 'name' => 'Hadith']);
        DB::table('assessment_events')->update(['course_code' => 'BIS-1205', 'course_name' => 'Hadith']);

        $this->travelTo('2026-03-01 10:00:00');
        $this->later = $createEvent();
    }

    public function test_restores_only_the_given_events(): void
    {
        $this->artisan('course:restore-event-course', ['events' => [$this->first->id], '--force' => true])->assertExitCode(0);

        $this->assertSame('Quran (BIS-1101)', $this->first->fresh()->course_title);
        $this->assertSame('2nd Semester', $this->first->fresh()->semester->value);
        $this->assertSame('Hadith (BIS-1205)', $this->second->fresh()->course_title);

        // Already restored, so there is nothing left to do for it.
        $this->artisan('course:restore-event-course', ['events' => [$this->first->id], '--force' => true])->assertExitCode(1);
    }

    public function test_dry_run_changes_nothing_and_reports_semester_mismatch(): void
    {
        DB::table('assessment_events')->where('id', $this->second->id)->update(['year' => null, 'semester' => null]);

        Artisan::call('course:restore-event-course', [
            'events' => [$this->first->id, $this->second->id],
            '--dry-run' => true,
        ]);
        $output = Artisan::output();

        $this->assertMatchesRegularExpression('/BIS-1101 +\| 1st Year, 2nd Semester +\| 1st Year, 1st Semester +\| LOOKS WRONG/', $output);
        $this->assertStringContainsString('1 event(s) do not match the original code, 1 have none', $output);
        $this->assertStringContainsString('Dry run: 2 event(s) would be restored', $output);
        $this->assertSame('Hadith (BIS-1205)', $this->first->fresh()->course_title);
    }

    public function test_changes_nothing_when_any_event_is_not_affected(): void
    {
        $this->artisan('course:restore-event-course', [
            'events' => [$this->first->id, $this->later->id],
            '--force' => true,
        ])->assertExitCode(1);

        $this->assertSame('Hadith (BIS-1205)', $this->first->fresh()->course_title);
        $this->assertSame('Hadith (BIS-1205)', $this->later->fresh()->course_title);
    }

    public function test_changes_nothing_when_not_confirmed(): void
    {
        $this->artisan('course:restore-event-course', ['events' => [$this->first->id]])
            ->expectsConfirmation('Restore the course code and name of 1 event(s)?', 'no')
            ->assertExitCode(0);

        $this->assertSame('Hadith (BIS-1205)', $this->first->fresh()->course_title);
    }
}
