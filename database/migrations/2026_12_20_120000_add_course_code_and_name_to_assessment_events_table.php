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
     * Each event keeps its own copy of the course code and name, so editing a
     * course later does not change past events and reports.
     */
    public function up(): void
    {
        Schema::table('assessment_events', function (Blueprint $table) {
            $table->string('course_code')->nullable()->after('course_id');
            $table->string('course_name')->nullable()->after('course_code');
        });

        // Existing events can only be given the course's current code and name.
        DB::table('assessment_events')->update([
            'course_code' => DB::raw('(select code from courses where courses.id = assessment_events.course_id)'),
            'course_name' => DB::raw('(select name from courses where courses.id = assessment_events.course_id)'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assessment_events', function (Blueprint $table) {
            $table->dropColumn(['course_code', 'course_name']);
        });
    }
};
