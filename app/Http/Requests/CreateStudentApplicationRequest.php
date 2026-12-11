<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use App\Services\DocumentChecklist;
use Illuminate\Validation\Validator;
use App\Http\Requests\Documents\StoreDocumentsRequest;
use App\Http\Requests\Concerns\HasVisaRefusalFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateStudentApplicationRequest extends FormRequest
{
    use HasVisaRefusalFields;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'email' => 'required|email',
            'course_id' => 'nullable|exists:advisor_db.courses,id',
            'course_name' => 'nullable|string',
            'class_of_degree' => 'required|string|max:255',
            ...$this->visaRefusalRules(),
            'study_level' => ['required', Rule::in(app(DocumentChecklist::class)->activeLevelKeys())],
            'schools_of_choice' => 'required|array',
            'country_of_preference' => 'required|array',
            'additional_notes' => 'nullable|string',
            'signature' => 'nullable|string',
            'application_documents' => 'nullable|array',
            'application_documents.*' => 'file|mimes:jpg,jpeg,png,pdf,doc,docx|max:10240',
            'documents' => ['nullable', 'array', 'max:20'],
            'documents.*.file' => StoreDocumentsRequest::FILE_RULES,
            'documents.*.type' => ['required', Rule::in(app(DocumentChecklist::class)->activeTypeKeys())],
            'documents.*.label' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** Every compulsory document for the chosen study level must be attached. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $checklist = app(DocumentChecklist::class);
                $level = (string)$this->input('study_level');
                if ($validator->errors()->hasAny(['study_level', 'documents', 'documents.*'])) {
                    return;
                }

                $attached = array_column((array)$this->input('documents', []), 'type');
                $missing = array_diff($checklist->requirementsFor($level)['required'], $attached);

                if ($missing) {
                    $names = implode(', ', array_map(fn(string $type) => $checklist->typeLabel($type), $missing));
                    $validator->errors()->add('documents', "Attach the compulsory documents for a {$checklist->levelLabel($level)} application: {$names}.");
                }
            },
        ];
    }

    public function messages(): array
    {
        return StoreDocumentsRequest::fileMessages('documents.*.file') + $this->visaRefusalMessages() + [
            'study_level.required' => 'Choose the study level the student is applying for.',
            'study_level.in' => 'That study level is not available.',
            'documents.*.type.required' => 'Choose what kind of document each file is.',
            'email.required' => 'Email is required',
            'email.email' => 'Email must be a valid email address',
            'course_id.exists' => 'Please select a valid course',
            'class_of_degree.required' => 'Class of degree is required',
            'class_of_degree.string' => 'Class of degree must be a string',
            'class_of_degree.max' => 'Class of degree must not exceed 255 characters',
            'schools_of_choice.required' => 'Schools of choice is required',
            'schools_of_choice.array' => 'Schools of choice must be an array',
            'country_of_preference.required' => 'Country of preference is required',
            'country_of_preference.array' => 'Country of preference must be an array',
            'additional_notes.string' => 'Additional notes must be a string',
            'application_documents.array' => 'Application documents must be an array',
            'application_documents.*.file' => 'Each application document must be a file',
            'application_documents.*.uploaded' => 'The file failed to upload. The server accepts files up to ' . ini_get('upload_max_filesize') . ' each',
            'application_documents.*.mimes' => 'Application documents must be a file of type: jpg, jpeg, png, pdf, doc, docx',
            'application_documents.*.max' => 'Each application document must not exceed 10MB in size',
        ];
    }
}
