<?php

namespace App\Console\Commands;

use App\Models\AssessmentEvent;
use App\Models\AssessmentEventStudent;
use App\Models\StudentGroup;
use App\Models\StudentGroupMember;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeStudentGroupCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'student-group:merge
                            {from : ID of the student group to remove}
                            {into : ID of the student group that takes over}
                            {--dry-run : Show what would change without writing anything}
                            {--force : Skip the confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Move events, event students and members from one student group into another, then delete the source group';

    public function handle(): int
    {
        $fromId = (int) $this->argument('from');
        $intoId = (int) $this->argument('into');

        if ($fromId === $intoId) {
            $this->error('The source and target groups must be different.');

            return self::FAILURE;
        }

        $from = StudentGroup::find($fromId);
        $into = StudentGroup::find($intoId);

        if (! $from || ! $into) {
            $this->error('Group not found: '.(! $from ? $fromId : $intoId));

            return self::FAILURE;
        }

        $this->table(['', 'id', 'name', 'session', 'department_id'], [
            ['from (deleted)', $from->id, $from->name, $from->session, $from->department_id],
            ['into', $into->id, $into->name, $into->session, $into->department_id],
        ]);

        if ($from->department_id !== $into->department_id) {
            $this->error('The groups belong to different departments. Aborting.');

            return self::FAILURE;
        }

        if ($from->session !== $into->session) {
            $this->warn('The groups have different sessions.');
        }

        $targetStudentIds = StudentGroupMember::where('group_id', $intoId)->pluck('student_id');
        $movableMembers = StudentGroupMember::where('group_id', $fromId)
            ->whereNotIn('student_id', $targetStudentIds)
            ->count();
        $totalMembers = StudentGroupMember::where('group_id', $fromId)->count();

        $eventCount = AssessmentEvent::where('group_id', $fromId)->count();
        $eventStudentCount = AssessmentEventStudent::where('group_id', $fromId)->count();

        $this->table(['What', 'Count'], [
            ['assessment_events to repoint', $eventCount],
            ['assessment_event_students to repoint', $eventStudentCount],
            ['members to move', $movableMembers],
            ['members already in target (dropped)', $totalMembers - $movableMembers],
        ]);

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Merge group {$fromId} into {$intoId} and delete {$fromId}?")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        // Query-builder updates skip model observers on purpose: this is a data fix.
        DB::transaction(function () use ($fromId, $intoId, $targetStudentIds) {
            AssessmentEvent::where('group_id', $fromId)->update(['group_id' => $intoId]);
            AssessmentEventStudent::where('group_id', $fromId)->update(['group_id' => $intoId]);

            StudentGroupMember::where('group_id', $fromId)
                ->whereNotIn('student_id', $targetStudentIds)
                ->update(['group_id' => $intoId]);

            // Safety net: the foreign keys cascade, so never delete while events remain.
            if (AssessmentEvent::where('group_id', $fromId)->exists()) {
                throw new \RuntimeException('Events still reference the source group; rolled back.');
            }

            // Remaining duplicate members cascade away with the group.
            StudentGroup::whereKey($fromId)->delete();
        });

        $this->info("Merged group {$fromId} into {$intoId} and deleted {$fromId}.");
        $this->line('Next: php artisan report:generate --all (refreshes group_average/highest/lowest).');

        return self::SUCCESS;
    }
}
