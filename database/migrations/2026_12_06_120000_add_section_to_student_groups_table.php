<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A group is identified by department + session + section. An empty
     * section means "the department does not split this session".
     */
    public function up(): void
    {
        Schema::table('student_groups', function (Blueprint $table) {
            $table->string('section', 20)->default('')->after('session');
        });

        // Departments that already hold several groups for one session get
        // their groups labelled A, B, C... in ascending id order. Groups that
        // are true duplicates must be merged beforehand (student-group:merge).
        $sections = range('A', 'F');

        $groups = DB::table('student_groups')
            ->whereNotNull('session')
            ->orderBy('id')
            ->get(['id', 'department_id', 'session'])
            ->groupBy(fn ($g) => $g->department_id.'|'.$g->session);

        foreach ($groups as $key => $siblings) {
            if ($siblings->count() < 2) {
                continue;
            }

            if ($siblings->count() > count($sections)) {
                throw new RuntimeException("Too many groups for one session ({$key}); merge them first.");
            }

            foreach ($siblings->values() as $i => $group) {
                DB::table('student_groups')->where('id', $group->id)->update(['section' => $sections[$i]]);
            }
        }

        Schema::table('student_groups', function (Blueprint $table) {
            $table->unique(['department_id', 'session', 'section'], 'student_groups_dept_session_section_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_groups', function (Blueprint $table) {
            $table->dropUnique('student_groups_dept_session_section_unique');
            $table->dropColumn('section');
        });
    }
};
