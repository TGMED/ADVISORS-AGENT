<?php

namespace Tests\Feature;

use App\Models\ApplicationDocument;
use App\Models\StudentApplications;
use App\Models\Students;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ApplicationDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;
    private User $otherAgent;
    private User $counselor;
    private StudentApplications $application;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $this->agent = User::factory()->create();
        $this->otherAgent = User::factory()->create();
        $this->counselor = User::factory()->counselor()->create();
        $this->application = $this->makeApplication($this->agent, 'Chidi', 'Okafor');
    }

    private function makeApplication(User $agent, string $firstName, string $lastName): StudentApplications
    {
        // Students and applications take agent_id from the logged-in user when created
        $this->actingAs($agent, 'api');

        $student = Students::factory()->create(['first_name' => $firstName, 'last_name' => $lastName, 'bdm_officer_id' => null]);

        return StudentApplications::factory()->create([
            'student_id' => $student->id,
            'bdm_officer_id' => null,
            'course_id' => null,
            'application_documents' => null,
        ]);
    }

    private function upload(User $user, array $documents, ?StudentApplications $application = null)
    {
        $application ??= $this->application;

        return $this->actingAs($user, 'api')
            ->post("/api/applications/{$application->id}/documents", ['documents' => $documents], ['Accept' => 'application/json']);
    }

    private function pdf(string $name = 'scan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 120, 'application/pdf');
    }

    public function test_uploads_are_named_after_the_student_and_document_type(): void
    {
        $response = $this->upload($this->agent, [
            ['file' => $this->pdf('IMG_2041.pdf'), 'type' => 'cv'],
            ['file' => $this->pdf('page1.pdf'), 'type' => 'transcript'],
            ['file' => $this->pdf('page2.pdf'), 'type' => 'transcript'],
            ['file' => $this->pdf('bank.pdf'), 'type' => 'other', 'label' => 'Bank Statement'],
        ]);

        $response->assertOk();
        $this->assertSame([
            'Okafor_Chidi_CV.pdf',
            'Okafor_Chidi_Academic_Transcript.pdf',
            'Okafor_Chidi_Academic_Transcript_2.pdf',
            'Okafor_Chidi_Bank_Statement.pdf',
        ], array_column($response->json('data.documents'), 'file_name'));

        // Stored privately, not on the public disk
        $document = ApplicationDocument::first();
        $this->assertSame('local', $document->disk);
        Storage::disk('local')->assertExists($document->path);
        $this->assertSame('IMG_2041.pdf', $document->original_name);
    }

    public function test_upload_rejects_unknown_types_and_disallowed_files(): void
    {
        $this->upload($this->agent, [['file' => $this->pdf(), 'type' => 'selfie']])
            ->assertUnprocessable()->assertJsonValidationErrors('documents.0.type');

        $this->upload($this->agent, [['file' => UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload'), 'type' => 'cv']])
            ->assertUnprocessable()->assertJsonValidationErrors('documents.0.file');
    }

    public function test_file_is_served_inline_for_preview_and_as_attachment_for_download(): void
    {
        $this->upload($this->agent, [['file' => $this->pdf(), 'type' => 'cv']]);
        $document = ApplicationDocument::first();

        $preview = $this->actingAs($this->agent, 'api')->get("/api/documents/{$document->id}/file");
        $preview->assertOk();
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Okafor_Chidi_CV.pdf', $preview->headers->get('Content-Disposition'));

        $download = $this->actingAs($this->agent, 'api')->get("/api/documents/{$document->id}/file?download=1");
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));
    }

    public function test_agent_can_rename_retype_replace_and_delete(): void
    {
        $this->upload($this->agent, [['file' => $this->pdf(), 'type' => 'other']]);
        $document = ApplicationDocument::first();
        $oldPath = $document->path;

        $this->actingAs($this->agent, 'api')
            ->patchJson("/api/documents/{$document->id}", ['type' => 'personal_statement'])
            ->assertOk()
            ->assertJsonPath('data.documents.0.file_name', 'Okafor_Chidi_Personal_Statement.pdf');

        $this->actingAs($this->agent, 'api')
            ->post("/api/documents/{$document->id}/replace", ['file' => UploadedFile::fake()->image('statement.png')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.documents.0.file_name', 'Okafor_Chidi_Personal_Statement.png');
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($document->fresh()->path);

        $newPath = $document->fresh()->path;
        $this->actingAs($this->agent, 'api')->deleteJson("/api/documents/{$document->id}")->assertOk();
        $this->assertDatabaseCount('application_documents', 0);
        Storage::disk('local')->assertMissing($newPath);
    }

    public function test_another_agent_cannot_see_or_touch_the_documents(): void
    {
        $this->upload($this->agent, [['file' => $this->pdf(), 'type' => 'cv']]);
        $document = ApplicationDocument::first();
        $as = $this->actingAs($this->otherAgent, 'api');

        $as->getJson("/api/applications/{$this->application->id}/documents")->assertNotFound();
        $as->getJson("/api/applications/{$this->application->id}/documents/download")->assertNotFound();
        $as->getJson("/api/documents/{$document->id}/file")->assertNotFound();
        $as->patchJson("/api/documents/{$document->id}", ['label' => 'x'])->assertNotFound();
        $as->deleteJson("/api/documents/{$document->id}")->assertNotFound();
        $this->upload($this->otherAgent, [['file' => $this->pdf(), 'type' => 'cv']])->assertNotFound();

        $this->assertDatabaseCount('application_documents', 1);
    }

    public function test_counselor_can_view_and_download_but_not_change_documents(): void
    {
        $this->upload($this->agent, [['file' => $this->pdf(), 'type' => 'cv']]);
        $document = ApplicationDocument::first();
        $as = $this->actingAs($this->counselor, 'api');

        $as->getJson("/api/applications/{$this->application->id}/documents")->assertOk()->assertJsonCount(1, 'data.documents');
        $as->get("/api/documents/{$document->id}/file")->assertOk();
        $as->get("/api/applications/{$this->application->id}/documents/download")->assertOk();

        $as->patchJson("/api/documents/{$document->id}", ['label' => 'x'])->assertForbidden();
        $as->deleteJson("/api/documents/{$document->id}")->assertForbidden();
        $this->upload($this->counselor, [['file' => $this->pdf(), 'type' => 'cv']])->assertForbidden();
    }

    public function test_download_all_zips_every_file_with_readable_names(): void
    {
        $this->upload($this->agent, [
            ['file' => $this->pdf(), 'type' => 'cv'],
            ['file' => $this->pdf(), 'type' => 'waec'],
        ]);
        // A legacy document whose file is not on this server
        $this->application->documents()->create([
            'type' => 'other', 'label' => 'Document', 'original_name' => 'x.pdf',
            'disk' => 'public', 'path' => 'uploads/gone.pdf', 'mime_type' => 'application/pdf', 'size' => 0,
        ]);

        $response = $this->actingAs($this->agent, 'api')->get("/api/applications/{$this->application->id}/documents/download");
        $response->assertOk();
        $this->assertStringContainsString("Okafor_Chidi_Application_{$this->application->id}_Documents.zip", $response->headers->get('Content-Disposition'));

        $zip = new ZipArchive();
        $zip->open($response->getFile()->getPathname());
        $entries = array_map(fn($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        sort($entries);
        $this->assertSame(['MISSING_FILES.txt', 'Okafor_Chidi_CV.pdf', 'Okafor_Chidi_WAEC_Result.pdf'], $entries);
        $this->assertStringContainsString('Okafor_Chidi_Document.pdf', $zip->getFromName('MISSING_FILES.txt'));
        $zip->close();
    }

    private function applicationPayload(array $overrides = []): array
    {
        return $overrides + [
            'email' => 'ada.eze@example.test',
            'first_name' => 'Ada',
            'last_name' => 'Eze',
            'gender' => 'Female',
            'phone_number' => '08012345678',
            'country' => 'Nigeria',
            'birth_date' => '2000-01-01',
            'class_of_degree' => 'Second Class Upper',
            'study_level' => 'foundation',
            'has_visa_refusal' => '0',
            'schools_of_choice' => [1],
            'country_of_preference' => [1],
        ];
    }

    public function test_creating_an_application_stores_its_typed_documents(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        // Foundation: passport, WAEC result and personal statement are compulsory
        $response = $this->actingAs($this->agent, 'api')->post('/api/applications', $this->applicationPayload([
            'documents' => [
                ['file' => $this->pdf('passport.pdf'), 'type' => 'passport'],
                ['file' => $this->pdf('waec.pdf'), 'type' => 'waec'],
                ['file' => $this->pdf('statement.pdf'), 'type' => 'personal_statement'],
                ['file' => $this->pdf('my cv final.pdf'), 'type' => 'cv'],
            ],
        ]), ['Accept' => 'application/json']);

        $response->assertOk();
        $application = StudentApplications::latest('id')->first();
        $this->assertSame('foundation', $application->study_level);
        $this->assertNull($application->application_documents);

        $this->actingAs($this->agent, 'api')->getJson("/api/applications/{$application->id}/documents")
            ->assertJsonPath('data.documents.0.file_name', 'Eze_Ada_International_Passport.pdf')
            ->assertJsonPath('data.documents.3.file_name', 'Eze_Ada_CV.pdf')
            ->assertJsonPath('data.study_level_label', 'Foundation')
            ->assertJsonPath('data.requirements.required', ['passport', 'waec', 'personal_statement']);
    }

    public function test_an_application_cannot_be_submitted_without_its_compulsory_documents(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $response = $this->actingAs($this->agent, 'api')->post('/api/applications', $this->applicationPayload([
            'study_level' => 'doctorate',
            'documents' => [['file' => $this->pdf(), 'type' => 'cv']],
        ]), ['Accept' => 'application/json']);

        $response->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->assertStringContainsString('Research Proposal', $response->json('errors.documents.0'));
        $this->assertStringNotContainsString('CV', $response->json('errors.documents.0'));
        $this->assertDatabaseMissing('student_applications', ['study_level' => 'doctorate']);

        $this->actingAs($this->agent, 'api')->post('/api/applications', $this->applicationPayload(['study_level' => '']), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('study_level');
    }

    public function test_requirements_list_each_level_and_older_applications_keep_the_original_checklist(): void
    {
        $levels = collect($this->getJson('/api/document-requirements')->assertOk()->json('data.levels'))->keyBy('value');

        $this->assertSame(['foundation', 'bachelors', 'masters', 'mphil', 'doctorate'], $levels->keys()->all());
        $this->assertContains('research_proposal', $levels['doctorate']['required']);
        $this->assertNotContains('research_proposal', $levels['masters']['required']);

        // $this->application has no study level, as applications made before this change
        $this->actingAs($this->agent, 'api')->getJson("/api/applications/{$this->application->id}/documents")
            ->assertJsonPath('data.study_level', null)
            ->assertJsonPath('data.requirements.required', ['cv', 'cas', 'waec', 'transcript', 'personal_statement']);
    }

    public function test_missing_file_returns_a_clear_404(): void
    {
        $document = $this->application->documents()->create([
            'type' => 'other', 'label' => 'Document', 'original_name' => 'x.pdf',
            'disk' => 'public', 'path' => 'uploads/gone.pdf', 'mime_type' => 'application/pdf', 'size' => 0,
        ]);

        $this->actingAs($this->agent, 'api')->getJson("/api/documents/{$document->id}/file")
            ->assertNotFound()
            ->assertJsonPath('error.message', 'This file is missing on the server. Upload it again to replace it.');

        $this->actingAs($this->agent, 'api')->getJson("/api/applications/{$this->application->id}/documents")
            ->assertJsonPath('data.documents.0.file_exists', false);
    }
}
