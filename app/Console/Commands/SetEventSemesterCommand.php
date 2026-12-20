<?php

namespace App\Console\Commands;

use App\Models\Course;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SetEventSemesterCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'event:set-semester
                            {events* : IDs of the assessment events to fill in or correct}
                            {--dry-run : Show what would change without writing anything}
                            {--force : Skip the confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the year and semester of the given events from their own course code, or from their course if it was not renamed';

    public function handle(): int
    {
        $ids = collect($this->argument('events'))->unique()->values();

        $events = DB::table('assessment_events')
            ->join('courses', 'courses.id', '=', 'assessment_events.course_id')
            ->leftJoin('departments', 'departments.id', '=', 'assessment_events.department_id')
            ->whereIn('assessment_events.id', $ids)
            ->orderBy('assessment_events.id')
            ->get([
                'assessment_events.id',
                'assessment_events.course_code',
                'assessment_events.course_name',
                'assessment_events.year',
                'assessment_events.semester',
                'courses.code as live_code',
                'courses.name as live_name',
                'courses.year as live_year',
                'courses.semester as live_semester',
                'departments.en_name as department',
            ]);

        $problems = $ids->diff($events->pluck('id'))->map(fn ($id) => "Event {$id}: not found")->values();
        $changes = [];

        foreach ($events as $event) {
            $fromCode = Course::yearAndSemesterFromCode((string) $event->course_code);

            // A renamed course describes a different course now, so its year and semester prove nothing.
            $renamed = $event->live_code !== $event->course_code || $event->live_name !== $event->course_name;
            $fromCourse = ! $renamed && $event->live_year && $event->live_semester
                ? [$event->live_year, $event->live_semester]
                : null;

            $target = $fromCode ?? $fromCourse;

            if ($target === null) {
                $problems->push("Event {$event->id}: neither the code {$event->course_code} nor the course gives a year and semester");
            } elseif ($fromCode && $fromCourse && $fromCode !== $fromCourse) {
                $problems->push("Event {$event->id}: the code {$event->course_code} and the course disagree");
            } elseif ($target === [$event->year, $event->semester]) {
                $problems->push("Event {$event->id}: already set to ".implode(', ', $target));
            } else {
                $changes[$event->id] = $target;
            }
        }

        if ($problems->isNotEmpty()) {
            $problems->each(fn ($problem) => $this->error($problem));
            $this->line('Nothing was changed. Remove these events from the list and try again.');

            return self::FAILURE;
        }

        $this->table(['event', 'department', 'code', 'now', 'change to'], $events->map(fn ($event) => [
            $event->id,
            $event->department,
            $event->course_code,
            $event->year || $event->semester ? "{$event->year}, {$event->semester}" : '-',
            implode(', ', $changes[$event->id]),
        ]));

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$events->count()} event(s) would change; nothing was changed.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Set the year and semester of {$events->count()} event(s)?")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        // Query builder on purpose: the model refuses changes to a saved year and semester.
        DB::transaction(function () use ($changes) {
            foreach ($changes as $id => [$year, $semester]) {
                DB::table('assessment_events')->where('id', $id)->update(['year' => $year, 'semester' => $semester]);
            }
        });

        $this->info("Updated {$events->count()} event(s).");

        return self::SUCCESS;
    }
}
