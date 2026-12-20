<?php

namespace App\Console\Commands;

use App\Services\CourseRenameService;
use Illuminate\Console\Command;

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
        $events = CourseRenameService::eventsOfRenamedCourses();
        $rows = [];

        foreach ($events as $event) {
            foreach ($event->changes as $field => $rename) {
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
}
