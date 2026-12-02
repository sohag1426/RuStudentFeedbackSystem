<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentGroup extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'student_groups';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<string>|bool
     */
    protected $guarded = [];

    /**
     * The model's default values for attributes.
     *
     * @var array
     */
    protected $attributes = [
        'session' => null,
    ];

    /**
     * The attributes that should be hidden for serialization.
     * The name column is kept in the database but no longer used.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'name',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'display_name',
    ];

    /**
     * Get the department.
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'id')->withDefault();
    }

    /**
     * Get the members of the student group.
     */
    public function members(): HasMany
    {
        return $this->hasMany(StudentGroupMember::class, 'group_id', 'id');
    }

    /**
     * Get the user who created the student group.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->withDefault();
    }

    /**
     * Get the assessment events for this student group.
     */
    public function assessmentEvents(): HasMany
    {
        return $this->hasMany(AssessmentEvent::class, 'group_id', 'id');
    }

    /**
     * Get the display name for the student group.
     */
    public function getDisplayNameAttribute(): string
    {
        return (string) ($this->session ?? '');
    }

    /**
     * Scope a query to only include student groups eligible for assessment events:
     * non-empty session and at least 1 student member.
     */
    public function scopeEligibleForAssessment($query)
    {
        return $query->whereNotNull('session')
            ->where('session', '!=', '')
            ->has('members');
    }

    /**
     * Alias for scopeEligibleForAssessment.
     */
    public function scopeReadyForAssessment($query)
    {
        return $this->scopeEligibleForAssessment($query);
    }

    /**
     * Determine whether the student group is eligible for assessment events.
     */
    public function isEligibleForAssessment(): bool
    {
        $hasSession = ! empty($this->session) && trim((string) $this->session) !== '';
        $hasStudents = $this->relationLoaded('members') ? $this->members->isNotEmpty() : $this->members()->exists();

        return $hasSession && $hasStudents;
    }

    /**
     * Alias for isEligibleForAssessment.
     */
    public function isReadyForAssessment(): bool
    {
        return $this->isEligibleForAssessment();
    }

    /**
     * Determine whether a student group already exists for the given department and session.
     */
    public static function existsForSession(int $departmentId, string $session, ?int $excludeId = null): bool
    {
        $query = static::where('department_id', $departmentId)
            ->where('session', $session);

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    /**
     * Determine whether any student group in the database (or department) has a null or empty session.
     */
    public static function hasNullSession(?int $departmentId = null): bool
    {
        $query = static::where(function ($q) {
            $q->whereNull('session')
                ->orWhere('session', '');
        });

        if ($departmentId !== null) {
            $query->where('department_id', $departmentId);
        }

        return $query->exists();
    }
}
