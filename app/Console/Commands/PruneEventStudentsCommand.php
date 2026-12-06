<?php

namespace App\Console\Commands;

use App\Models\AssessmentEventStudent;
use App\Models\AssessmentStatus;
use App\Models\StudentGroup;
use App\Models\StudentGroupMember;
use Illuminate\Console\Command;

class PruneEventStudentsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'student-group:prune-event-students
                            {group : ID of the student group}
                            {--dry-run : Show what would be deleted without writing anything}
                            {--force : Skip the confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete assessment_event_students rows of a group whose student is not a member of that group';

    public function handle(): int
    {
        $groupId = (int) $this->argument('group');
        $group = StudentGroup::find($groupId);

        if (! $group) {
            $this->error("Group not found: {$groupId}");

            return self::FAILURE;
        }

        $memberIds = StudentGroupMember::where('group_id', $groupId)->pluck('student_id');

        if ($memberIds->isEmpty()) {
            $this->error('The group has no members; refusing to delete every event student.');

            return self::FAILURE;
        }

        $this->table(['id', 'name', 'session', 'department_id', 'members'], [
            [$group->id, $group->name, $group->session, $group->department_id, $memberIds->count()],
        ]);

        $stale = fn () => AssessmentEventStudent::where('group_id', $groupId)
            ->whereNotIn('student_id', $memberIds);

        $rows = $stale()->orderBy('event_id')->orderBy('student_id')
            ->get(['id', 'event_id', 'student_id', 'name']);

        if ($rows->isEmpty()) {
            $this->info('Nothing to delete.');

            return self::SUCCESS;
        }

        $this->table(['id', 'event_id', 'student_id', 'name'], $rows->map->only(['id', 'event_id', 'student_id', 'name']));
        $this->table(['event_id', 'rows to delete'], $rows->groupBy('event_id')
            ->map(fn ($r, $eventId) => [$eventId, $r->count()])->values());

        $submitted = AssessmentStatus::query()
            ->where(function ($q) use ($rows) {
                foreach ($rows->groupBy('event_id') as $eventId => $r) {
                    $q->orWhere(fn ($w) => $w->where('event_id', $eventId)
                        ->whereIn('student_id', $r->pluck('student_id')));
                }
            })->count();

        if ($submitted > 0) {
            $this->warn("{$submitted} of these students already submitted feedback. Their assessments stay in the scores.");
        }

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$rows->count()} rows would be deleted; nothing was changed.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Delete {$rows->count()} rows from assessment_event_students?")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        // Query-builder delete skips model observers on purpose: this is a data fix.
        $deleted = $stale()->delete();

        $this->info("Deleted {$deleted} rows.");
        $this->line('Next: php artisan report:generate --event=<ID> for each affected event (feedback_percentage).');

        return self::SUCCESS;
    }
}
