<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CourseRenameService
{
    /**
     * Get the events of every renamed course, keyed by event id (read-only).
     *
     * Each event carries `changes`: for "code" and/or "name", the value the event
     * was created with when that differs from what the event shows now.
     */
    public static function eventsOfRenamedCourses(): Collection
    {
        $renames = self::renames();

        // Before the course_code/course_name migration, events show the live course.
        $source = Schema::hasColumn('assessment_events', 'course_name') ? 'assessment_events.course_' : 'courses.';

        // Query builder on purpose: the model's created_at accessor drops the time.
        return DB::table('assessment_events')
            ->join('courses', 'courses.id', '=', 'assessment_events.course_id')
            ->leftJoin('departments', 'departments.id', '=', 'assessment_events.department_id')
            ->whereIn('assessment_events.course_id', $renames->keys())
            ->orderBy('assessment_events.course_id')
            ->orderBy('assessment_events.id')
            ->get([
                'assessment_events.id',
                'assessment_events.course_id',
                'assessment_events.created_at',
                'assessment_events.year',
                'assessment_events.semester',
                'departments.en_name as department',
                $source.'code as code',
                $source.'name as name',
            ])
            ->each(function ($event) use ($renames) {
                $event->changes = [];

                foreach ($event->created_at ? ['code', 'name'] : [] as $field) {
                    // The first rename after the event holds the value the event was created with.
                    $rename = $renames[$event->course_id]->first(
                        fn ($r) => $r->field === $field && $r->created_at > $event->created_at
                    );

                    if ($rename && $rename->original !== trim((string) $event->{$field})) {
                        $event->changes[$field] = $rename;
                    }
                }
            })
            ->keyBy('id');
    }

    /**
     * Get the logged course code and name changes, oldest first, keyed by course id.
     */
    private static function renames(): Collection
    {
        // Match on topic, not model_type: older rows use 'App\Models\course'.
        return DB::table('logs')
            ->leftJoin('users', 'users.id', '=', 'logs.user_id')
            ->whereIn('logs.topic', ['course code updated', 'course name updated'])
            ->whereNotNull('logs.model_id')
            ->orderBy('logs.created_at')
            ->orderBy('logs.id')
            ->get(['logs.model_id', 'logs.topic', 'logs.log', 'logs.created_at', 'users.name as user'])
            ->map(function ($log) {
                $log->field = $log->topic === 'course code updated' ? 'code' : 'name';
                $log->original = preg_match('/^Original: (.*?) New: /s', $log->log, $m) ? trim($m[1]) : '';

                return $log;
            })
            // A blank original means the field was filled in, not renamed.
            ->filter(fn ($log) => $log->original !== '')
            ->groupBy('model_id');
    }
}
