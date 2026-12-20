<?php

namespace Tests\Feature\Teacher;

use App\Models\Department;
use App\Models\StudentGroup;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentGroupTest extends TestCase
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

    public function test_student_group_session_defaults_to_null()
    {
        $group = new StudentGroup;
        $this->assertNull($group->session);

        $savedGroup = StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Batch 2023',
        ]);

        $this->assertNull($savedGroup->session);
        $this->assertDatabaseHas('student_groups', [
            'id' => $savedGroup->id,
            'session' => null,
        ]);
    }

    public function test_teacher_can_view_student_groups_with_session()
    {
        StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Batch 2023',
            'session' => '2025-2026',
        ]);

        $response = $this->actingAs($this->teacher)->get(route('student_groups.index'));
        $response->assertStatus(200);
        $response->assertSee('2025-2026');
        $response->assertDontSee('Batch 2023'); // the name is no longer shown
    }

    public function test_teacher_can_render_create_page_with_sessions()
    {
        $response = $this->actingAs($this->teacher)->get(route('student_groups.create'));
        $response->assertStatus(200);
        $response->assertSee('Select Session');

        $sessions = SessionService::getSessions();
        foreach ($sessions as $session) {
            $response->assertSee($session);
        }
    }

    public function test_session_is_mandatory_during_create()
    {
        $response = $this->actingAs($this->teacher)->post(route('student_groups.store'), [
            'name' => 'Batch 2024',
            'session' => '',
        ]);

        $response->assertSessionHasErrors('session');
        $this->assertDatabaseMissing('student_groups', [
            'name' => 'Batch 2024',
        ]);
    }

    public function test_teacher_can_create_student_group_with_session()
    {
        $response = $this->actingAs($this->teacher)->post(route('student_groups.store'), [
            'session' => '2026-2027',
        ]);

        $response->assertRedirect(route('student_groups.index'));
        $this->assertDatabaseHas('student_groups', [
            'session' => '2026-2027',
            'section' => '',
            'department_id' => $this->department->id,
        ]);
    }

    public function test_teacher_cannot_create_duplicate_student_group()
    {
        $this->group(['session' => '2025-2026']);

        $this->actingAs($this->teacher)->post(route('student_groups.store'), ['session' => '2025-2026'])
            ->assertSessionHasErrors(['section' => 'This session already has a group.']);

        $this->assertEquals(1, StudentGroup::where('department_id', $this->department->id)->count());
    }

    public function test_session_is_either_one_group_or_sections_only()
    {
        $this->group(['session' => '2024-2025']);
        $this->group(['session' => '2025-2026', 'section' => 'A']);
        $this->actingAs($this->teacher);

        $this->post(route('student_groups.store'), ['session' => '2024-2025', 'section' => 'A'])
            ->assertSessionHasErrors('section');
        $this->post(route('student_groups.store'), ['session' => '2025-2026'])
            ->assertSessionHasErrors('section');
        $this->post(route('student_groups.store'), ['session' => '2025-2026', 'section' => 'A'])
            ->assertSessionHasErrors(['section' => 'This session already has Section A.']);
        $this->assertEquals(2, StudentGroup::where('department_id', $this->department->id)->count());

        $this->post(route('student_groups.store'), ['session' => '2025-2026', 'section' => 'B'])
            ->assertRedirect(route('student_groups.index'));
        $this->assertEquals(3, StudentGroup::where('department_id', $this->department->id)->count());
    }

    public function test_student_group_policy_blocks_existing_session()
    {
        StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Existing Group',
            'session' => '2025-2026',
        ]);

        $this->assertFalse($this->teacher->can('create', [StudentGroup::class, '2025-2026']));
        $this->assertFalse($this->teacher->can('createForSession', [StudentGroup::class, '2025-2026']));
        $this->assertTrue($this->teacher->can('create', [StudentGroup::class, '2027-2028']));
        $this->assertTrue($this->teacher->can('createForSession', [StudentGroup::class, '2027-2028']));
    }

    public function test_teacher_cannot_update_student_group_to_another_groups_session()
    {
        $this->group(['session' => '2024-2025']);
        $group2 = $this->group(['session' => '2025-2026']);

        $this->actingAs($this->teacher)->put(route('student_groups.update', $group2), ['session' => '2024-2025'])
            ->assertSessionHasErrors(['section' => 'This session already has a group.']);

        $this->assertEquals('2025-2026', $group2->fresh()->session);
    }

    public function test_teacher_can_render_edit_page_with_session()
    {
        $group = StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Batch 2023',
            'session' => '2024-2025',
        ]);

        $response = $this->actingAs($this->teacher)->get(route('student_groups.edit', $group));
        $response->assertStatus(200);
        $response->assertSee('2024-2025');
    }

    public function test_session_is_mandatory_during_edit()
    {
        $group = StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Batch 2023',
            'session' => '2024-2025',
        ]);

        $response = $this->actingAs($this->teacher)->put(route('student_groups.update', $group), [
            'name' => 'Batch 2023 Updated',
            'session' => '',
        ]);

        $response->assertSessionHasErrors('session');
        $group->refresh();
        $this->assertEquals('Batch 2023', $group->name);
        $this->assertEquals('2024-2025', $group->session);
    }

    public function test_teacher_can_update_student_group_session()
    {
        $group = $this->group(['name' => 'Batch 2023', 'session' => '2024-2025']);

        $this->actingAs($this->teacher)->put(route('student_groups.update', $group), [
            'name' => 'Batch 2023 Updated',
            'session' => '2025-2026',
            'section' => 'B',
        ])->assertRedirect(route('student_groups.index'));

        $group->refresh();
        $this->assertEquals('2025-2026', $group->session);
        $this->assertEquals('B', $group->section);
        $this->assertEquals('Batch 2023', $group->name); // kept, but no longer editable
    }

    public function test_display_name_uses_session_and_section()
    {
        $group = new StudentGroup(['name' => 'Batch A', 'session' => '2026-2027']);
        $this->assertEquals('2026-2027', $group->display_name);

        $group->section = 'b';
        $this->assertEquals('2026-2027 - Section B', $group->display_name);
    }

    public function test_display_name_is_empty_without_a_session()
    {
        $group = new StudentGroup(['name' => 'Old Legacy Group', 'session' => null]);

        $this->assertSame('', $group->display_name);
    }

    public function test_cannot_create_student_group_when_null_session_exists_in_department()
    {
        StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Legacy Group With Null Session',
            'session' => null,
        ]);

        $this->assertTrue(StudentGroup::hasNullSession($this->department->id));
        $this->assertFalse($this->teacher->can('create', StudentGroup::class));

        // GET create page is blocked and redirected
        $response = $this->actingAs($this->teacher)->get(route('student_groups.create'));
        $response->assertRedirect(route('student_groups.index'));
        $response->assertSessionHas('info');

        // POST store is blocked and redirected
        $storeResponse = $this->actingAs($this->teacher)->post(route('student_groups.store'), [
            'name' => 'New Group Attempt',
            'session' => '2026-2027',
        ]);
        $storeResponse->assertRedirect(route('student_groups.index'));
        $storeResponse->assertSessionHas('info');

        $this->assertDatabaseMissing('student_groups', [
            'name' => 'New Group Attempt',
        ]);

        // Index page hides the Create button and shows warning alert
        $indexResponse = $this->actingAs($this->teacher)->get(route('student_groups.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertDontSee('Create Student Group');
        $indexResponse->assertSee('Action required:');
    }

    public function test_can_create_student_group_once_null_session_is_resolved()
    {
        $group = StudentGroup::create([
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
            'name' => 'Legacy Group',
            'session' => null,
        ]);

        $this->assertTrue(StudentGroup::hasNullSession($this->department->id));

        // Assign a session to the legacy group
        $group->session = '2024-2025';
        $group->save();

        $this->assertFalse(StudentGroup::hasNullSession($this->department->id));
        $this->assertTrue($this->teacher->can('create', StudentGroup::class));

        // Now creating a new student group with a different session works
        $response = $this->actingAs($this->teacher)->post(route('student_groups.store'), [
            'session' => '2026-2027',
        ]);

        $response->assertRedirect(route('student_groups.index'));
        $this->assertDatabaseHas('student_groups', [
            'session' => '2026-2027',
            'department_id' => $this->department->id,
        ]);
    }

    private function group(array $attributes): StudentGroup
    {
        return StudentGroup::create($attributes + [
            'user_id' => $this->teacher->id,
            'department_id' => $this->department->id,
        ]);
    }
}
