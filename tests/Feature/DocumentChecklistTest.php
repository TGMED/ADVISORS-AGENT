<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use App\Models\StudyLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentChecklistTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;
    private User $counselor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->agent = User::factory()->create();
        $this->counselor = User::factory()->counselor()->create();
    }

    private function masters(): StudyLevel
    {
        return StudyLevel::where('key', 'masters')->firstOrFail();
    }

    private function mastersRequirements(): array
    {
        return $this->masters()->documentTypes()->pluck('requirement', 'key')->all();
    }

    private function createMastersApplication(array $types)
    {
        return $this->actingAs($this->agent, 'api')->post('/api/applications', [
            'email' => 'tobi.adeyemi@example.test', 'first_name' => 'Tobi', 'last_name' => 'Adeyemi',
            'gender' => 'Male', 'phone_number' => '08031234567', 'country' => 'Nigeria', 'birth_date' => '1998-03-14',
            'class_of_degree' => 'Second Class Upper', 'study_level' => 'masters', 'has_visa_refusal' => '0',
            'schools_of_choice' => [1], 'country_of_preference' => [1],
            'documents' => array_map(fn($type) => ['file' => UploadedFile::fake()->create("$type.pdf", 50, 'application/pdf'), 'type' => $type], $types),
        ], ['Accept' => 'application/json']);
    }

    public function test_counselor_changes_apply_to_new_applications_straight_away(): void
    {
        $required = array_keys(array_filter($this->mastersRequirements(), fn($r) => $r === 'required'));
        $this->createMastersApplication($required)->assertOk();

        // Counselor makes the research proposal compulsory for Master's
        $this->actingAs($this->counselor, 'api')
            ->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['requirements' => $this->mastersRequirements() + ['research_proposal' => 'required']])
            ->assertOk();

        $this->assertContains('research_proposal', $this->getJson('/api/document-requirements')->json('data.levels.2.required'));

        $response = $this->createMastersApplication($required);
        $response->assertUnprocessable();
        $this->assertStringContainsString('Research Proposal', $response->json('errors.documents.0'));
    }

    public function test_counselor_can_add_a_document_type_and_require_it(): void
    {
        $this->actingAs($this->counselor, 'api')
            ->postJson('/api/admin/document-types', ['label' => 'Bank Statement', 'hint' => 'Last 6 months'])
            ->assertOk();

        $this->assertDatabaseHas('document_types', ['key' => 'bank_statement', 'label' => 'Bank Statement', 'is_active' => true]);

        $this->actingAs($this->counselor, 'api')
            ->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['requirements' => ['bank_statement' => 'required']])
            ->assertOk()
            ->assertJsonPath('data.levels.2.requirements', ['bank_statement' => 'required']);

        $this->createMastersApplication(['bank_statement'])->assertOk();
    }

    public function test_retired_types_and_levels_are_hidden_from_new_applications(): void
    {
        $cv = DocumentType::where('key', 'cv')->first();
        $this->actingAs($this->counselor, 'api')->patchJson("/api/admin/document-types/{$cv->id}", ['is_active' => false])->assertOk();
        $this->actingAs($this->counselor, 'api')->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['is_active' => false])->assertOk();

        $form = $this->getJson('/api/document-requirements')->json('data');
        $this->assertNotContains('cv', array_column($form['types'], 'value'));
        $this->assertNotContains('masters', array_column($form['levels'], 'value'));

        $this->createMastersApplication(['cv'])->assertUnprocessable()->assertJsonValidationErrors(['study_level', 'documents.0.type']);
    }

    public function test_guard_rails(): void
    {
        $other = DocumentType::where('key', 'other')->first();
        $this->actingAs($this->counselor, 'api')->patchJson("/api/admin/document-types/{$other->id}", ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');

        StudyLevel::where('key', '!=', 'masters')->update(['is_active' => false]);
        $this->actingAs($this->counselor, 'api')->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');

        $this->actingAs($this->counselor, 'api')->postJson('/api/admin/document-types', ['label' => 'CV'])
            ->assertUnprocessable()->assertJsonValidationErrors('label');

        $this->actingAs($this->counselor, 'api')->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['requirements' => ['cv' => 'sometimes']])
            ->assertUnprocessable();
    }

    public function test_agents_cannot_edit_the_checklist(): void
    {
        $this->actingAs($this->agent, 'api')->getJson('/api/admin/document-checklist')->assertForbidden();
        $this->actingAs($this->agent, 'api')->postJson('/api/admin/document-types', ['label' => 'Selfie'])->assertForbidden();
        $this->actingAs($this->agent, 'api')->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['requirements' => []])->assertForbidden();
        $this->assertDatabaseMissing('document_types', ['label' => 'Selfie']);
    }

    public function test_requirement_changes_are_audited_with_who_made_them(): void
    {
        $this->actingAs($this->counselor, 'api')
            ->patchJson("/api/admin/study-levels/{$this->masters()->id}", ['requirements' => ['cv' => 'required']])
            ->assertOk();

        $this->assertDatabaseHas('audits', [
            'event' => 'requirements_updated',
            'auditable_type' => StudyLevel::class,
            'auditable_id' => $this->masters()->id,
            'user_id' => $this->counselor->id,
        ]);
    }

    public function test_new_application_records_the_visa_answer_without_overwriting_other_agents_students(): void
    {
        $required = array_keys(array_filter($this->mastersRequirements(), fn($r) => $r === 'required'));
        $documents = fn() => array_map(fn($type) => ['file' => UploadedFile::fake()->create("$type.pdf", 50, 'application/pdf'), 'type' => $type], $required);
        $apply = fn(User $agent, string $email, array $visa) => $this->actingAs($agent, 'api')->post('/api/applications', $visa + [
            'email' => $email, 'first_name' => 'Kelechi', 'last_name' => 'Eze', 'gender' => 'Male', 'phone_number' => '0807' . random_int(1000000, 9999999),
            'country' => 'Nigeria', 'birth_date' => '1999-11-02', 'class_of_degree' => 'First Class', 'study_level' => 'masters',
            'schools_of_choice' => [1], 'country_of_preference' => [1], 'documents' => $documents(),
        ], ['Accept' => 'application/json']);

        // The form posts multipart, so the answer arrives as "1"/"0"; unanswered is rejected
        $apply($this->agent, 'kelechi@example.test', [])->assertUnprocessable()->assertJsonValidationErrors('has_visa_refusal');
        $apply($this->agent, 'kelechi@example.test', ['has_visa_refusal' => '1'])->assertUnprocessable()->assertJsonValidationErrors('visa_refusal_details');

        $apply($this->agent, 'kelechi@example.test', ['has_visa_refusal' => '1', 'visa_refusal_details' => 'Canada, 2024: study permit refused'])->assertOk();
        $student = \App\Models\Students::where('email', 'kelechi@example.test')->first();
        $this->assertTrue($student->has_visa_refusal);
        $this->assertSame('Canada, 2024: study permit refused', $student->visa_refusal_details);

        // The same agent's later answer replaces it
        $apply($this->agent, 'kelechi@example.test', ['has_visa_refusal' => '0', 'visa_refusal_details' => 'left over'])->assertOk();
        $this->assertFalse($student->fresh()->has_visa_refusal);
        $this->assertNull($student->fresh()->visa_refusal_details);

        // Another agent applying for the same student cannot overwrite the recorded answer
        $otherAgent = User::factory()->create();
        $apply($otherAgent, 'kelechi@example.test', ['has_visa_refusal' => '1', 'visa_refusal_details' => 'made up'])->assertOk();
        $this->assertFalse($student->fresh()->has_visa_refusal);
    }

    public function test_new_students_answer_the_visa_refusal_question(): void
    {
        $student = fn(array $extra) => $extra + [
            'first_name' => 'Ngozi', 'last_name' => 'Obi', 'phone_number' => '0809' . random_int(1000000, 9999999), 'email' => uniqid('ngozi') . '@example.test',
            'gender' => 'female', 'birth_date' => '2001-07-22', 'country' => 'Nigeria',
        ];
        $as = $this->actingAs($this->agent, 'api');

        $as->postJson('/api/students', $student([]))->assertUnprocessable()->assertJsonValidationErrors('has_visa_refusal');
        $as->postJson('/api/students', $student(['has_visa_refusal' => true]))->assertUnprocessable()->assertJsonValidationErrors('visa_refusal_details');

        $as->postJson('/api/students', $student(['has_visa_refusal' => true, 'visa_refusal_details' => 'UK, 2023: insufficient funds']))
            ->assertOk()->assertJsonPath('data.has_visa_refusal', true);

        // A phone number already on file is a clear error, not a crash
        $as->postJson('/api/students', $student(['phone_number' => \App\Models\Students::first()->phone_number, 'has_visa_refusal' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors('phone_number');

        // Details typed before switching the answer to "no" are not kept
        $as->postJson('/api/students', $student(['has_visa_refusal' => false, 'visa_refusal_details' => 'typed by mistake']))
            ->assertOk()->assertJsonPath('data.has_visa_refusal', false)->assertJsonPath('data.visa_refusal_details', null);
    }
}
