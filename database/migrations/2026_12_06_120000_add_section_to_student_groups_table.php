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
        $duplicates = DB::table('student_groups')
            ->select('department_id', 'session', DB::raw('COUNT(*) as total'), DB::raw('GROUP_CONCAT(id) as ids'))
            ->whereNotNull('session')
            ->groupBy('department_id', 'session')
            ->having('total', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $list = $duplicates->map(fn ($d) => "dept {$d->department_id} / {$d->session}: groups {$d->ids}")->implode('; ');

            throw new RuntimeException('Merge duplicate student groups first (student-group:merge). '.$list);
        }

        Schema::table('student_groups', function (Blueprint $table) {
            $table->string('section', 20)->default('')->after('session');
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
