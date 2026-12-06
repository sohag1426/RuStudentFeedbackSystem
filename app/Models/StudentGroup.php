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
     * Allowed section labels. A fixed list keeps typos ("A", "a ", "Sec-A")
     * from creating look-alike sections.
     *
     * @var array<int, string>
     */
    public const SECTIONS = ['A', 'B', 'C', 'D', 'E', 'F'];

    /**
     * The model's default values for attributes.
     *
     * @var array
     */
    protected $attributes = [
        'session' => null,
        'section' => '',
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
        $name = (string) ($this->session ?? '');

        return $this->section ? $name.' - Section '.$this->section : $name;
    }

    /**
     * Store a missing section as an empty string, never null.
     */
    public function setSectionAttribute($value): void
    {
        $this->attributes['section'] = strtoupper(trim((string) $value));
    }

    /**
     * Explain why a department/session/section combination cannot be used,
     * or return null when it is free.
     *
     * Rules: a session is either one group with no section, or sections only.
     */
    public static function sectionConflict(int $departmentId, string $session, ?string $section, ?int $excludeId = null): ?string
    {
        $section = strtoupper(trim((string) $section));

        $others = static::where('department_id', $departmentId)
            ->where('session', $session)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->pluck('section');

        if ($others->contains($section)) {
            return 'This session'.($section !== '' ? " already has Section {$section}." : ' already has a group.');
        }

        if ($section === '' && $others->isNotEmpty()) {
            return 'This session is split into sections. Choose a section.';
        }

        if ($section !== '' && $others->contains('')) {
            return 'This session already has a group without a section. Edit it and give it a section first.';
        }

        return null;
    }

    /**
     * Other groups of the same department and session (the sibling sections).
     */
    public function siblings(): \Illuminate\Database\Eloquent\Builder
    {
        return static::where('department_id', $this->department_id)
            ->where('session', $this->session)
            ->where('id', '!=', $this->id);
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
