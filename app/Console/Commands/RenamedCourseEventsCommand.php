<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RenamedCourseEventsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'course:renamed-events';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List assessment events whose course was renamed after the event was created (read-only)';

    public function handle(): int
    {
        $renames = $this->renames();

        // Before the course_code/course_name migration, events show the live course.
        $source = Schema::hasColumn('assessment_events', 'course_name') ? 'assessment_events.course_' : 'courses.';

        // Query builder on purpose: the model's created_at accessor drops the time.
        $events = DB::table('assessment_events')
            ->join('courses', 'courses.id', '=', 'assessment_events.course_id')
            ->leftJoin('departments', 'departments.id', '=', 'assessment_events.department_id')
            ->whereIn('assessment_events.course_id', $renames->keys())
            ->orderBy('assessment_events.course_id')
            ->orderBy('assessment_events.id')
            ->get([
                'assessment_events.id',
                'assessment_events.course_id',
                'assessment_events.created_at',
                'departments.en_name as department',
                $source.'code as code',
                $source.'name as name',
            ]);

        $rows = [];

        foreach ($events->whereNotNull('created_at') as $event) {
            foreach (['code', 'name'] as $field) {
                // The first rename after the event holds the value the event was created with.
                $rename = $renames[$event->course_id]->first(
                    fn ($r) => $r->field === $field && $r->created_at > $event->created_at
                );

                if ($rename && $rename->original !== trim((string) $event->{$field})) {
                    $rows[] = [
                        $event->id,
                        $event->created_at,
                        $event->department,
                        $event->course_id,
                        $field,
                        $rename->original,
                        $event->{$field},
                        $rename->created_at,
                        $rename->user ?? 'unknown',
                    ];
                }
            }
        }

        if ($rows) {
            $this->table(
                ['event', 'event created', 'department', 'course', 'field', 'when created', 'shown now', 'renamed at', 'renamed by'],
                $rows
            );
            $this->warn(count(array_unique(array_column($rows, 0))).' event(s) show a different course code or name than when they were created.');
        } else {
            $this->info('No affected events found.');
        }

        $undated = $events->whereNull('created_at');
        if ($undated->isNotEmpty()) {
            $this->warn('Not checked, no creation time: event '.$undated->pluck('id')->implode(', '));
        }

        $this->line('Only renames recorded in the change logs can be found. Nothing was changed.');

        return self::SUCCESS;
    }

    /**
     * Get the logged course code and name changes, oldest first, keyed by course id.
     */
    private function renames(): Collection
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
