<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The document checklist, editable by counselors: which kinds of document exist,
 * which study levels exist, and which documents each level makes compulsory or optional.
 * Applications and documents keep storing the plain keys ("masters", "cv").
 */
return new class extends Migration {
    private const TYPES = [
        ['passport', 'International Passport', 'Data page of a valid international passport'],
        ['cv', 'CV', 'Up-to-date CV with education and work history'],
        ['waec', 'WAEC Result', 'WAEC, NECO or equivalent secondary school result'],
        ['transcript', 'Academic Transcript', 'Official transcript from previous studies'],
        ['degree_certificate', 'Degree Certificate', 'Certificate for the highest completed degree'],
        ['personal_statement', 'Personal Statement', 'Statement of purpose for this programme'],
        ['reference_letter', 'Reference Letter', 'Academic or professional reference'],
        ['research_proposal', 'Research Proposal', 'Outline of the proposed research'],
        ['english_test', 'English Test Result', 'IELTS, TOEFL, PTE or a waiver letter'],
        ['cas', 'CAS', 'Confirmation of Acceptance for Studies, once the university issues it'],
        ['other', 'Other', 'Anything else that supports the application'],
    ];

    private const POSTGRADUATE = ['passport', 'cv', 'degree_certificate', 'transcript', 'personal_statement', 'reference_letter'];

    private function levels(): array
    {
        return [
            ['foundation', 'Foundation', 'International foundation year, pre-sessional English',
                ['passport', 'waec', 'personal_statement'], ['english_test', 'cv', 'cas']],
            ['bachelors', "Bachelor's", 'BSc, BA, BEng, LLB',
                ['passport', 'waec', 'personal_statement', 'reference_letter'], ['transcript', 'english_test', 'cv', 'cas']],
            ['masters', "Master's", 'MSc, MA, MBA, LLM, MRes',
                self::POSTGRADUATE, ['english_test', 'waec', 'cas']],
            ['mphil', 'MPhil', 'Master of Philosophy, research degree',
                [...self::POSTGRADUATE, 'research_proposal'], ['english_test', 'waec', 'cas']],
            ['doctorate', 'PhD / Doctorate', 'PhD, DPhil, EdD, DBA',
                [...self::POSTGRADUATE, 'research_proposal'], ['english_test', 'waec', 'cas']],
        ];
    }

    public function up(): void
    {
        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('label', 100);
            $table->string('hint')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('study_levels', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('label', 100);
            $table->string('examples')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('study_level_document_type', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained()->cascadeOnDelete();
            $table->string('requirement', 10); // required | optional
            $table->unique(['study_level_id', 'document_type_id']);
        });

        $now = now();
        foreach (self::TYPES as $i => [$key, $label, $hint]) {
            DB::table('document_types')->insert([
                'key' => $key, 'label' => $label, 'hint' => $hint, 'sort_order' => ($i + 1) * 10,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $typeIds = DB::table('document_types')->pluck('id', 'key');

        foreach ($this->levels() as $i => [$key, $label, $examples, $required, $optional]) {
            $levelId = DB::table('study_levels')->insertGetId([
                'key' => $key, 'label' => $label, 'examples' => $examples, 'sort_order' => ($i + 1) * 10,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $rows = [];
            foreach (['required' => $required, 'optional' => $optional] as $requirement => $keys) {
                foreach ($keys as $typeKey) {
                    $rows[] = ['study_level_id' => $levelId, 'document_type_id' => $typeIds[$typeKey], 'requirement' => $requirement];
                }
            }
            DB::table('study_level_document_type')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('study_level_document_type');
        Schema::dropIfExists('study_levels');
        Schema::dropIfExists('document_types');
    }
};
