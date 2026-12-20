<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\AssessmentEvent;
use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Course $course): bool
    {
        if ($user->department_id == $course->department_id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the course code.
     * An empty code can be filled in by anyone in the department; after that
     * only the department manager or chair can change it.
     */
    public function updateCode(User $user, Course $course): bool
    {
        if ($user->department_id != $course->department_id) {
            return false;
        }

        return trim((string) $course->code) === '' || $this->managesCourses($user);
    }

    /**
     * Determine whether the user can update the course name.
     * An empty name can be filled in by anyone in the department; after that
     * only the department manager or chair can change it.
     */
    public function updateName(User $user, Course $course): bool
    {
        if ($user->department_id != $course->department_id) {
            return false;
        }

        return trim((string) $course->name) === '' || $this->managesCourses($user);
    }

    /**
     * Determine whether the user can update the course year.
     * Year can only be edited if it is currently null or empty.
     */
    public function updateYear(User $user, Course $course): bool
    {
        if ($user->department_id != $course->department_id) {
            return false;
        }

        $year = $course->year instanceof \App\Enums\Year ? $course->year->value : $course->year;

        return is_null($year) || trim((string) $year) === '';
    }

    /**
     * Determine whether the user can update the course semester.
     * Semester can only be edited if it is currently null or empty.
     */
    public function updateSemester(User $user, Course $course): bool
    {
        if ($user->department_id != $course->department_id) {
            return false;
        }

        $semester = $course->semester instanceof \App\Enums\Semester ? $course->semester->value : $course->semester;

        return is_null($semester) || trim((string) $semester) === '';
    }

    /**
     * Determine whether a specific column can be updated.
     */
    public function updateColumn(User $user, Course $course, string $column): bool
    {
        return match ($column) {
            'code' => $this->updateCode($user, $course),
            'name' => $this->updateName($user, $course),
            'year' => $this->updateYear($user, $course),
            'semester' => $this->updateSemester($user, $course),
            default => false,
        };
    }

    /**
     * Determine whether the user can update the model.
     * Allowed only if in the same department and at least one column is editable.
     */
    public function update(User $user, Course $course): bool
    {
        if ($user->department_id != $course->department_id) {
            return false;
        }

        return $this->updateCode($user, $course)
            || $this->updateName($user, $course)
            || $this->updateYear($user, $course)
            || $this->updateSemester($user, $course);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Course $course): bool
    {
        if (AssessmentEvent::where('department_id', $user->department_id)->where('course_id', $course->id)->exists()) {
            return false;
        }

        if ($user->department_id == $course->department_id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Course $course): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Course $course): bool
    {
        return false;
    }

    /**
     * Determine whether the user's role may correct a course code or name.
     */
    private function managesCourses(User $user): bool
    {
        return in_array($user->role, [
            UserRole::DEPARTMENT_MANAGER->value,
            UserRole::DEPARTMENT_CHAIR->value,
        ], true);
    }
}
