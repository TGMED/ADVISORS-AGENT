<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use App\Services\DocumentChecklist;
use App\Http\Requests\Documents\StoreDocumentsRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentApplicationRequest extends FormRequest
{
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
            'course_id' => 'nullable|exists:advisor_db.courses,id',
            'first_name' => 'nullable|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'gender' => 'nullable|string|in:Male,Female,Other',
            'country' => 'nullable|string|max:255',
            'class_of_degree' => 'nullable|string|max:255',
            'study_level' => ['nullable', Rule::in(app(DocumentChecklist::class)->activeLevelKeys())],
            'schools_of_choice' => 'nullable|array',
            'country_of_preference' => 'nullable|array',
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
}
