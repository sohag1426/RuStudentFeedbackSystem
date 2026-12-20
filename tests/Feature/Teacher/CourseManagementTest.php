<?php

namespace Tests\Feature\Teacher;

use App\Enums\Semester;
use App\Enums\Year;
use App\Models\AssessmentEvent;
use App\Models\Course;
use App\Models\Department;
use App\Models\Log;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected $department;

    protected $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::create([
            'en_name' => 'Computer Science & Engineering',
        ]);

        $this->teacher = User::factory()->create([
            'department_id' => $this->department->id,
            'role' => 'teacher',
        ]);
    }

    public function test_teacher_can_view_courses()
    {
        Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Intro to Programming',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $response = $this->actingAs($this->teacher)->get(route('courses.index'));
        $response->assertStatus(200);
        $response->assertSee('CSE101');
        $response->assertSee('1st Year');
        $response->assertSee('1st Semester');
    }

    public function test_teacher_can_render_create_page_with_years_and_semesters()
    {
        $response = $this->actingAs($this->teacher)->get(route('courses.create'));
        $response->assertStatus(200);
        $response->assertSee('Select Year');
        $response->assertSee('Select Semester');

        foreach (Year::cases() as $year) {
            $response->assertSee($year->value);
        }
        foreach (Semester::cases() as $semester) {
            $response->assertSee($semester->value);
        }
    }

    public function test_teacher_can_create_course()
    {
        $response = $this->actingAs($this->teacher)->post(route('courses.store'), [
            'code' => 'CSE102',
            'name' => 'Data Structures',
            'year' => '1st Year',
            'semester' => '2nd Semester',
        ]);

        $response->assertRedirect(route('courses.index'));
        $this->assertDatabaseHas('courses', [
            'code' => 'CSE102',
            'name' => 'Data Structures',
            'year' => '1st Year',
            'semester' => '2nd Semester',
            'department_id' => $this->department->id,
        ]);
    }

    public function test_year_and_semester_are_required_to_create_course()
    {
        $response = $this->actingAs($this->teacher)->post(route('courses.store'), [
            'code' => 'CSE102',
            'name' => 'Data Structures',
            'year' => '',
            'semester' => '',
        ]);

        $response->assertSessionHasErrors(['year', 'semester']);
        $this->assertDatabaseMissing('courses', [
            'code' => 'CSE102',
        ]);
    }

    public function test_teacher_cannot_create_duplicate_course_code()
    {
        Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Original Course',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $response = $this->actingAs($this->teacher)->post(route('courses.store'), [
            'code' => 'CSE101',
            'name' => 'Another Course',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $response->assertRedirect(route('courses.index'));
        $response->assertSessionHas('info', 'Duplicate Course Code');
    }

    public function test_teacher_cannot_edit_fully_populated_course()
    {
        $course = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Original Name',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        // Accessing edit page is blocked with 403
        $response = $this->actingAs($this->teacher)->get(route('courses.edit', $course));
        $response->assertStatus(403);

        // Attempting to update is blocked with 403
        $response = $this->actingAs($this->teacher)->put(route('courses.update', ['course' => $course]), [
            'code' => 'CSE102',
            'name' => 'Updated Name',
            'year' => '2nd Year',
            'semester' => '2nd Semester',
        ]);
        $response->assertStatus(403);

        $course->refresh();
        $this->assertEquals('CSE101', $course->code);
        $this->assertEquals('Original Name', $course->name);
    }

    public function test_teacher_can_render_edit_page_when_course_has_null_columns()
    {
        $course = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Old Name',
            'year' => null,
            'semester' => null,
        ]);

        $response = $this->actingAs($this->teacher)->get(route('courses.edit', $course));
        $response->assertStatus(200);
        $response->assertSee('Select Year');
        $response->assertSee('Select Semester');
        $response->assertSee('disabled', false); // disabled for locked code/name
    }

    public function test_teacher_can_update_only_null_columns_on_course()
    {
        $course = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Old Name',
            'year' => null,
            'semester' => null,
        ]);

        // Trying to tamper with code or name is blocked with 403
        $tamperResponse = $this->actingAs($this->teacher)->put(route('courses.update', ['course' => $course]), [
            'code' => 'CSE999',
            'name' => 'Old Name',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);
        $tamperResponse->assertStatus(403);

        // Valid update of only the null columns
        $response = $this->actingAs($this->teacher)->put(route('courses.update', ['course' => $course]), [
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $response->assertRedirect(route('courses.index'));
        $course->refresh();
        $this->assertEquals('CSE101', $course->code);
        $this->assertEquals('Old Name', $course->name);
        $this->assertEquals('1st Year', $course->year->value);
        $this->assertEquals('1st Semester', $course->semester->value);
    }

    public function test_course_column_policies_block_non_null_fields()
    {
        $fullyPopulated = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Old Name',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $this->assertFalse($this->teacher->can('updateCode', $fullyPopulated));
        $this->assertFalse($this->teacher->can('updateName', $fullyPopulated));
        $this->assertFalse($this->teacher->can('updateYear', $fullyPopulated));
        $this->assertFalse($this->teacher->can('updateSemester', $fullyPopulated));
        $this->assertFalse($this->teacher->can('update', $fullyPopulated));

        $partiallyPopulated = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE102',
            'name' => 'Partial Course',
            'year' => null,
            'semester' => null,
        ]);

        $this->assertFalse($this->teacher->can('updateCode', $partiallyPopulated));
        $this->assertFalse($this->teacher->can('updateName', $partiallyPopulated));
        $this->assertTrue($this->teacher->can('updateYear', $partiallyPopulated));
        $this->assertTrue($this->teacher->can('updateSemester', $partiallyPopulated));
        $this->assertTrue($this->teacher->can('update', $partiallyPopulated));
    }

    public function test_courses_index_view_displays_change_logs_buttons()
    {
        $course = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Intro to Programming',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $response = $this->actingAs($this->teacher)->get(route('courses.index'));
        $response->assertStatus(200);
        $response->assertSee(route('courses.change-logs'));
        $response->assertSee(route('courses.course-change-logs', $course));
        $response->assertSee('Change Logs');
    }

    public function test_teacher_can_view_course_change_logs()
    {
        $course = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Intro to Programming',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        Log::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'topic' => 'course created',
            'log' => 'Code: CSE101 Name: Intro to Programming',
            'model_type' => Course::class,
            'model_id' => $course->id,
        ]);

        $response = $this->actingAs($this->teacher)->get(route('courses.change-logs'));
        $response->assertStatus(200);
        $response->assertSee('Course Change Logs');
        $response->assertSee('course created');
        $response->assertSee('Code: CSE101 Name: Intro to Programming');
        $response->assertSee($this->teacher->name);
        $response->assertSee(route('courses.index'));
    }

    public function test_teacher_can_view_single_course_change_logs()
    {
        $course = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Intro to Programming',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        Log::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'topic' => 'course code updated',
            'log' => 'Original: CSE100 New: CSE101',
            'model_type' => Course::class,
            'model_id' => $course->id,
        ]);

        $response = $this->actingAs($this->teacher)->get(route('courses.course-change-logs', $course));
        $response->assertStatus(200);
        $response->assertSee('Change Logs: CSE101');
        $response->assertSee('course code updated');
        $response->assertSee('Original: CSE100 New: CSE101');
        $response->assertSee($this->teacher->name);
        $response->assertSee(route('courses.index'));
        $response->assertSee(route('courses.change-logs'));
    }

    public function test_teacher_cannot_view_change_logs_of_course_from_another_department()
    {
        $otherDepartment = Department::create([
            'en_name' => 'Electrical & Electronic Engineering',
        ]);

        $otherCourse = Course::create([
            'user_id' => $this->teacher->id,
            'department_id' => $otherDepartment->id,
            'code' => 'EEE101',
            'name' => 'Circuit Analysis',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);

        $response = $this->actingAs($this->teacher)->get(route('courses.course-change-logs', $otherCourse));
        $response->assertStatus(403);
    }

    /**
     * @dataProvider courseManagerRoles
     */
    public function test_manager_and_chair_can_correct_used_course_without_changing_past_events(string $role)
    {
        $user = $this->userWithRole($role);
        $course = $this->populatedCourse();
        $oldEvent = $this->eventFor($course);

        $this->assertSame('CSE101', $oldEvent->fresh()->course_code);
        $this->assertSame('Intro to Programing', $oldEvent->fresh()->course_name);

        $this->actingAs($user)->get(route('courses.edit', $course))
            ->assertStatus(200)
            ->assertSee('already used in 1 assessment event(s)')
            ->assertSee(route('courses.create'));

        $this->actingAs($user)->put(route('courses.update', $course), [
            'code' => 'CSE1101',
            'name' => 'Intro to Programming',
        ])->assertRedirect(route('courses.index'));

        $course->refresh();
        $this->assertSame('CSE1101', $course->code);
        $this->assertSame('Intro to Programming', $course->name);
        $this->assertSame('1st Semester', $course->semester->value);

        $this->assertSame('Intro to Programing (CSE101)', $oldEvent->fresh()->course_title);
        $this->assertSame('Intro to Programming (CSE1101)', $this->eventFor($course)->fresh()->course_title);

        $this->actingAs($user)->get(route('assessment_events.index'))
            ->assertSee('Intro to Programing (CSE101)')
            ->assertSee('Intro to Programming (CSE1101)');

        $this->assertDatabaseHas('logs', [
            'user_id' => $user->id,
            'topic' => 'course code updated',
            'log' => 'Original: CSE101 New: CSE1101',
            'model_id' => $course->id,
        ]);
    }

    /**
     * @dataProvider courseManagerRoles
     */
    public function test_manager_and_chair_cannot_move_course_to_another_semester(string $role)
    {
        $course = $this->populatedCourse();

        $this->actingAs($this->userWithRole($role))->put(route('courses.update', $course), [
            'code' => 'CSE201',
            'name' => 'Data Structures',
            'semester' => '2nd Semester',
        ])->assertStatus(403);

        $course->refresh();
        $this->assertSame('CSE101', $course->code);
        $this->assertSame('1st Semester', $course->semester->value);
    }

    public static function courseManagerRoles(): array
    {
        return [
            'manager' => ['DepartmentManager'],
            'chair' => ['DepartmentChair'],
        ];
    }

    public function test_manager_can_change_only_the_letter_case_of_a_name()
    {
        $course = $this->populatedCourse();

        $this->actingAs($this->userWithRole('DepartmentManager'))->put(route('courses.update', $course), [
            'code' => 'cse101',
            'name' => 'INTRO TO PROGRAMING',
        ])->assertRedirect(route('courses.index'))->assertSessionMissing('info');

        $this->assertSame('INTRO TO PROGRAMING', $course->fresh()->name);
    }

    public function test_manager_cannot_reuse_another_course_code()
    {
        $course = $this->populatedCourse();
        $other = $this->populatedCourse(['code' => 'CSE102', 'name' => 'Data Structures']);

        $this->actingAs($this->userWithRole('DepartmentManager'))->put(route('courses.update', $other), [
            'code' => $course->code,
            'name' => $other->name,
        ])->assertSessionHas('info', 'Duplicate Course Code');

        $this->assertSame('CSE102', $other->fresh()->code);
    }

    public function test_manager_cannot_edit_course_of_another_department()
    {
        $otherDepartment = Department::create(['en_name' => 'Physics']);
        $course = $this->populatedCourse(['department_id' => $otherDepartment->id]);
        $manager = $this->userWithRole('DepartmentManager');

        $this->actingAs($manager)->get(route('courses.edit', $course))->assertStatus(403);
        $this->actingAs($manager)->put(route('courses.update', $course), [
            'code' => 'PHY101',
            'name' => 'Optics',
        ])->assertStatus(403);
    }

    public function test_event_course_code_and_name_cannot_be_changed_after_creation()
    {
        $event = $this->eventFor($this->populatedCourse())->fresh();
        $event->update(['course_code' => 'X', 'course_name' => 'Y']);

        $this->assertSame('Intro to Programing (CSE101)', $event->fresh()->course_title);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'department_id' => $this->department->id,
            'role' => $role,
        ]);
    }

    private function populatedCourse(array $attributes = []): Course
    {
        return Course::create($attributes + [
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'code' => 'CSE101',
            'name' => 'Intro to Programing',
            'year' => '1st Year',
            'semester' => '1st Semester',
        ]);
    }

    private function eventFor(Course $course): AssessmentEvent
    {
        $group = StudentGroup::firstOrCreate([
            'department_id' => $this->department->id,
            'session' => '2025-2026',
        ], [
            'user_id' => $this->teacher->id,
            'name' => 'Group',
        ]);

        return AssessmentEvent::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'teacher_id' => $this->teacher->id,
            'course_id' => $course->id,
            'group_id' => $group->id,
            'start_time' => now()->subDay(),
            'stop_time' => now()->addDay(),
        ]);
    }
}
