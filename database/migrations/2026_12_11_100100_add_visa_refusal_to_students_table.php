<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // Null = not asked (students added before this question existed)
            $table->boolean('has_visa_refusal')->nullable()->after('country');
            $table->text('visa_refusal_details')->nullable()->after('has_visa_refusal');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['has_visa_refusal', 'visa_refusal_details']);
        });
    }
};
