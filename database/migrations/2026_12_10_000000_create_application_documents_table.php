<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration {
    private const MIME_BY_EXTENSION = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function up(): void
    {
        Schema::create('application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_application_id')->constrained('student_applications')->cascadeOnDelete();
            $table->string('type', 50)->index();
            $table->string('label', 100)->nullable();
            $table->string('original_name');
            $table->string('disk', 20);
            $table->string('path');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->importLegacyDocuments();
    }

    /**
     * Copy the paths kept in student_applications.application_documents (JSON) into rows.
     * Legacy files stay where they are, on the public disk; the JSON column is left untouched.
     */
    private function importLegacyDocuments(): void
    {
        $disk = Storage::disk('public');

        DB::table('student_applications')
            ->whereNotNull('application_documents')
            ->select(['id', 'application_documents', 'created_at', 'updated_at'])
            ->orderBy('id')
            ->chunk(200, function ($applications) use ($disk) {
                $rows = [];
                foreach ($applications as $application) {
                    $paths = json_decode($application->application_documents, true);
                    if (!is_array($paths)) {
                        continue;
                    }

                    foreach ($paths as $path) {
                        if (!is_string($path) || $path === '') {
                            continue;
                        }

                        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                        $rows[] = [
                            'student_application_id' => $application->id,
                            'type' => 'other',
                            // Legacy files only have random stored names, so call them "Document"
                            // (downloads become Doe_Jane_Document.pdf, _2, ...) until an agent sets a type.
                            'label' => 'Document',
                            'original_name' => basename($path),
                            'disk' => 'public',
                            'path' => $path,
                            'mime_type' => self::MIME_BY_EXTENSION[$extension] ?? null,
                            'size' => $disk->exists($path) ? $disk->size($path) : 0,
                            'uploaded_by' => null, // not recorded for legacy uploads
                            'created_at' => $application->created_at,
                            'updated_at' => $application->updated_at,
                        ];
                    }
                }

                if ($rows) {
                    DB::table('application_documents')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_documents');
    }
};
