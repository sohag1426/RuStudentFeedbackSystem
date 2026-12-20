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

class RenamedCourseEventsCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $department = Department::create(['en_name' => 'Department of CSE']);
        $this->manager = User::factory()->create([
            'department_id' => $department->id,
            'role' => 'DepartmentManager',
            'name' => 'Manager One',
        ]);
        $this->course = Course::create([
            'user_id' => $this->manager->id,
            'department_id' => $department->id,
            'code' => 'CSE101',
            'name' => 'Programming',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);
    }

    public function test_lists_event_with_its_original_course_after_several_renames(): void
    {
        $event = $this->eventAt('2026-01-10 10:00:00');
        $this->renameAt('2026-02-01 10:00:00', ['code' => 'CSE201', 'name' => 'Data Structures']);
        $this->renameAt('2026-03-01 10:00:00', ['code' => 'CSE301', 'name' => 'Algorithms']);
        DB::table('logs')->update(['model_type' => 'App\Models\course']); // as written before August 2026
        $this->backfill();

        $output = $this->runCommand();

        $this->assertMatchesRegularExpression("/\| {$event->id} .*\| code .*\| CSE101 .*\| CSE301 .*\| 2026-02-01 10:00:00 \| Manager One/", $output);
        $this->assertMatchesRegularExpression("/\| {$event->id} .*\| name .*\| Programming .*\| Algorithms /", $output);
        $this->assertStringNotContainsString('CSE201', $output);
        $this->assertStringContainsString('1 event(s) show', $output);
    }

    public function test_ignores_event_created_later_the_same_day_as_the_rename(): void
    {
        $this->renameAt('2026-02-01 10:00:00', ['code' => 'CSE201']);
        $this->eventAt('2026-02-01 10:05:00');

        $this->assertStringContainsString('No affected events found.', $this->runCommand());
    }

    public function test_ignores_course_renamed_back(): void
    {
        $this->eventAt('2026-01-10 10:00:00');
        $this->renameAt('2026-02-01 10:00:00', ['code' => 'CSE201']);
        $this->renameAt('2026-02-02 10:00:00', ['code' => 'CSE101']);
        $this->backfill();

        $this->assertStringContainsString('No affected events found.', $this->runCommand());
    }

    public function test_ignores_event_that_kept_its_own_copy(): void
    {
        $this->eventAt('2026-01-10 10:00:00');
        $this->renameAt('2026-02-01 10:00:00', ['code' => 'CSE201']);

        $this->assertStringContainsString('No affected events found.', $this->runCommand());
    }

    public function test_ignores_filling_in_a_blank_code(): void
    {
        Course::withoutEvents(fn () => $this->course->update(['code' => null]));
        $this->eventAt('2026-01-10 10:00:00');
        $this->renameAt('2026-02-01 10:00:00', ['code' => 'CSE101']);
        $this->backfill();

        $this->assertStringContainsString('No affected events found.', $this->runCommand());
    }

    /**
     * Run the command and fail if it sends anything but reads to the database.
     */
    private function runCommand(): string
    {
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (! preg_match('/^\s*(select|show)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->assertSame(0, Artisan::call('course:renamed-events'));
        $this->assertSame([], $writes);

        return Artisan::output();
    }

    /**
     * Copy the current course onto events, as the migration does for old events.
     */
    private function backfill(): void
    {
        $this->course->refresh();
        DB::table('assessment_events')->update([
            'course_code' => $this->course->code,
            'course_name' => $this->course->name,
        ]);
    }

    private function renameAt(string $time, array $attributes): void
    {
        $this->travelTo($time);
        $this->actingAs($this->manager);
        $this->course->update($attributes);
    }

    private function eventAt(string $time): AssessmentEvent
    {
        $this->travelTo($time);
        $group = StudentGroup::firstOrCreate([
            'department_id' => $this->course->department_id,
            'session' => '2025-2026',
        ], ['user_id' => $this->manager->id, 'name' => 'Group']);

        return AssessmentEvent::create([
            'user_id' => $this->manager->id,
            'department_id' => $this->course->department_id,
            'teacher_id' => $this->manager->id,
            'course_id' => $this->course->id,
            'group_id' => $group->id,
            'start_time' => $time,
            'stop_time' => now()->addDay(),
        ]);
    }
}
