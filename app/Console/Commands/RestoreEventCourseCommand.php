<?php

namespace App\Console\Commands;

use App\Enums\Semester;
use App\Enums\Year;
use App\Services\CourseRenameService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RestoreEventCourseCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'course:restore-event-course
                            {events* : IDs of the assessment events to restore}
                            {--dry-run : Show what would be restored without writing anything}
                            {--force : Skip the confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restore the course code and name the given events were created with, from the change logs';

    public function handle(): int
    {
        if (! Schema::hasColumn('assessment_events', 'course_name')) {
            $this->error('Run the migrations first: events do not have their own course code and name yet.');

            return self::FAILURE;
        }

        $ids = collect($this->argument('events'))->unique()->values();
        $affected = CourseRenameService::eventsOfRenamedCourses()->filter(fn ($event) => $event->changes !== []);

        $unknown = $ids->reject(fn ($id) => ctype_digit((string) $id) && $affected->has((int) $id));
        if ($unknown->isNotEmpty()) {
            $this->error('Nothing to restore for event '.$unknown->implode(', ').'. See course:renamed-events. Nothing was changed.');

            return self::FAILURE;
        }

        $events = $affected->only($ids->map(fn ($id) => (int) $id)->all());

        $this->table(['event', 'department', 'field', 'shown now', 'restore to'], $events->flatMap(
            fn ($event) => collect($event->changes)->map(
                fn ($rename, $field) => [$event->id, $event->department, $field, $event->{$field}, $rename->original]
            )->values()
        ));

        $this->reportSemesters($events);

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$events->count()} event(s) would be restored; nothing was changed.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Restore the course code and name of {$events->count()} event(s)?")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        // Query builder on purpose: the model refuses changes to course_code and course_name.
        DB::transaction(function () use ($events) {
            foreach ($events as $event) {
                $values = [];
                foreach ($event->changes as $field => $rename) {
                    $values['course_'.$field] = $rename->original;
                }

                DB::table('assessment_events')->where('id', $event->id)->update($values);
            }
        });

        $this->info("Restored {$events->count()} event(s).");

        return self::SUCCESS;
    }

    /**
     * Compare each event's year and semester with the ones its original code points to.
     */
    private function reportSemesters($events): void
    {
        $rows = $events->map(function ($event) {
            $code = isset($event->changes['code']) ? $event->changes['code']->original : $event->code;
            $expected = $this->yearAndSemesterFromCode((string) $code);

            return [
                $event->id,
                $code,
                "{$event->year}, {$event->semester}",
                $expected ? implode(', ', $expected) : '-',
                match (true) {
                    ! $event->year || ! $event->semester => 'not set',
                    $expected === null => "can't tell",
                    $expected === [$event->year, $event->semester] => 'ok',
                    default => 'LOOKS WRONG',
                },
            ];
        })->values();

        $this->table(['event', 'original code', 'event year, semester', 'from code', 'result'], $rows);

        $wrong = $rows->where(4, 'LOOKS WRONG')->count();
        $unset = $rows->where(4, 'not set')->count();
        $this->warn("Year or semester: {$wrong} event(s) do not match the original code, {$unset} have none. This command does not change them.");
    }

    /**
     * Read the year and semester from a four digit course number: BIS-1205 is 1st Year, 2nd Semester.
     */
    private function yearAndSemesterFromCode(string $code): ?array
    {
        if (! preg_match('/(?<!\d)([1-4])([1-3])\d{2}\D*$/', $code, $m)) {
            return null;
        }

        return [Year::cases()[$m[1] - 1]->value, Semester::cases()[$m[2] - 1]->value];
    }
}
