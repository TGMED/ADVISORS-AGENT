<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('student_applications', function (Blueprint $table) {
            // Nullable: applications made before study levels existed have none
            $table->string('study_level', 30)->nullable()->after('course_name');
        });
    }

    public function down(): void
    {
        Schema::table('student_applications', function (Blueprint $table) {
            $table->dropColumn('study_level');
        });
    }
};
